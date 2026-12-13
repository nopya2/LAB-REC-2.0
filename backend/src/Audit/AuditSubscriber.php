<?php

declare(strict_types=1);

namespace App\Audit;

use App\Entity\Appareil;
use App\Entity\AvisRedevance;
use App\Entity\AyantDroit;
use App\Entity\Bareme;
use App\Entity\BaremeVersion;
use App\Entity\CleRepartition;
use App\Entity\Lieu;
use App\Entity\Oeuvre;
use App\Entity\Paiement;
use App\Entity\Reglage;
use App\Entity\Repartition;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Events;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Journal d'audit : chaque création, modification ou suppression d'une donnée métier est tracée (qui, quand,
 * quoi, valeurs avant/après). Les données de mesure (détections, diffusions, empreintes) ne sont pas tracées.
 *
 * Les changements sont relevés au onFlush puis écrits au postFlush en SQL direct, pour connaître les
 * identifiants des créations sans déclencher un nouveau flush.
 */
#[AsDoctrineListener(event: Events::onFlush)]
#[AsDoctrineListener(event: Events::postFlush)]
final class AuditSubscriber
{
    /** Entités tracées → libellé. */
    private const ENTITES = [
        Bareme::class => 'Barème',
        BaremeVersion::class => 'Version de barème',
        Lieu::class => 'Lieu',
        Oeuvre::class => 'Œuvre',
        AyantDroit::class => 'Ayant droit',
        CleRepartition::class => 'Clé de répartition',
        AvisRedevance::class => 'Avis',
        Paiement::class => 'Paiement',
        Repartition::class => 'Répartition',
        Reglage::class => 'Réglage',
        User::class => 'Utilisateur',
        Appareil::class => 'Appareil',
    ];

    /** Champs jamais recopiés dans le journal. */
    private const MASQUES = ['password'];

    /** Champs techniques ignorés (changent à chaque calcul ou heartbeat). */
    private const IGNORES = ['dernierContact', 'derniereLatitude', 'derniereLongitude', 'calculeLe', 'createdAt', 'modifieLe', 'nbEmpreintes', 'indexeeLe', 'statutIndexation', 'messageIndexation', 'plainPassword'];

    /** @var list<array{action:string,entite:object,classe:string,id:?string,libelle:?string,changements:array<string,array{0:mixed,1:mixed}>}> */
    private array $enAttente = [];

    public function __construct(private readonly Security $security)
    {
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $em = $args->getObjectManager();
        $uow = $em->getUnitOfWork();

        foreach ($uow->getScheduledEntityInsertions() as $e) {
            if ($this->suivie($e)) {
                $changements = [];
                foreach ($uow->getEntityChangeSet($e) as $champ => [, $apres]) {
                    if ($apres !== null && !$this->ignore($champ)) {
                        $changements[$champ] = [null, $this->valeur($champ, $apres)];
                    }
                }
                $this->ajouter('creation', $e, $em, $changements);
            }
        }
        foreach ($uow->getScheduledEntityUpdates() as $e) {
            if ($this->suivie($e)) {
                $changements = [];
                foreach ($uow->getEntityChangeSet($e) as $champ => [$avant, $apres]) {
                    if (!$this->ignore($champ) && $this->valeur($champ, $avant) !== $this->valeur($champ, $apres)) {
                        $changements[$champ] = [$this->valeur($champ, $avant), $this->valeur($champ, $apres)];
                    }
                }
                if ($changements !== []) {
                    $this->ajouter('modification', $e, $em, $changements);
                }
            }
        }
        foreach ($uow->getScheduledEntityDeletions() as $e) {
            if ($this->suivie($e)) {
                $this->ajouter('suppression', $e, $em, []);
            }
        }
    }

    public function postFlush(PostFlushEventArgs $args): void
    {
        if ($this->enAttente === []) {
            return;
        }
        $entrees = $this->enAttente;
        $this->enAttente = [];
        $em = $args->getObjectManager();
        $conn = $em->getConnection();
        $utilisateur = $this->security->getUser()?->getUserIdentifier() ?? 'système';
        $maintenant = (new \DateTimeImmutable())->format('Y-m-d H:i:s');
        foreach ($entrees as $x) {
            $id = $x['id'] ?? $this->identifiant($x['entite'], $em);
            $conn->insert('journal_audit', [
                'date' => $maintenant,
                'utilisateur' => mb_substr($utilisateur, 0, 180),
                'action' => $x['action'],
                'entite' => $x['classe'],
                'entite_id' => $id,
                'libelle' => $x['libelle'] === null ? null : mb_substr($x['libelle'], 0, 255),
                'changements' => json_encode($x['changements'], \JSON_UNESCAPED_UNICODE | \JSON_PRESERVE_ZERO_FRACTION | \JSON_INVALID_UTF8_SUBSTITUTE),
            ]);
        }
    }

    /** @param array<string, array{0:mixed,1:mixed}> $changements */
    private function ajouter(string $action, object $e, EntityManagerInterface $em, array $changements): void
    {
        $this->enAttente[] = [
            'action' => $action,
            'entite' => $e,
            'classe' => (new \ReflectionClass($e))->getShortName(),
            // Après une suppression, l'identifiant n'est plus lisible : on le relève maintenant.
            'id' => $action === 'creation' ? null : $this->identifiant($e, $em),
            'libelle' => $this->libelle($e),
            'changements' => $changements,
        ];
    }

    private function suivie(object $e): bool
    {
        foreach (self::ENTITES as $classe => $_) {
            if ($e instanceof $classe) {
                return true;
            }
        }

        return false;
    }

    private function ignore(string $champ): bool
    {
        return \in_array($champ, self::IGNORES, true);
    }

    private function identifiant(object $e, EntityManagerInterface $em): ?string
    {
        $ids = $em->getUnitOfWork()->getEntityIdentifier($e);

        return $ids === [] ? null : implode('-', array_map('strval', $ids));
    }

    private function libelle(object $e): ?string
    {
        return match (true) {
            $e instanceof Bareme => $e->getCode().' — '.$e->getNom(),
            $e instanceof BaremeVersion => $e->getLibelle(),
            $e instanceof Lieu => $e->getNom(),
            $e instanceof Oeuvre => $e->getTitre().' — '.$e->getArtiste(),
            $e instanceof AyantDroit => $e->getNom(),
            $e instanceof CleRepartition => $e->getOeuvre()->getTitre().' : '.$e->getAyantDroit()->getNom().' ('.$e->getRole().', '.$e->getPart().' %)',
            $e instanceof AvisRedevance => ($e->getNumero() ?? 'avis à émettre').' — '.$e->getLieu()->getNom().' — '.$e->getPeriodeDebut()->format('Y-m'),
            $e instanceof Paiement => ($e->getAvis()->getNumero() ?? '').' — '.$e->getMontantUnites().' '.$e->getAvis()->getDevise(),
            $e instanceof Repartition => 'Encaissements du '.$e->getEncaisseDu()->format('d/m/Y').' au '.$e->getEncaisseAu()->format('d/m/Y'),
            $e instanceof Reglage => $e->getCle(),
            $e instanceof User => $e->getUserIdentifier(),
            $e instanceof Appareil => $e->getNom() ?? $e->getIdentifiant(),
            default => null,
        };
    }

    private function valeur(string $champ, mixed $v): mixed
    {
        if (\in_array($champ, self::MASQUES, true)) {
            return $v === null ? null : '•••';
        }

        return match (true) {
            $v === null, \is_scalar($v) => $v,
            $v instanceof \DateTimeInterface => $v->format('H:i:s') === '00:00:00' ? $v->format('Y-m-d') : $v->format('Y-m-d H:i:s'),
            \is_array($v) => $v,
            \is_object($v) && method_exists($v, 'getId') => (new \ReflectionClass($v))->getShortName().'#'.$v->getId(),
            default => get_debug_type($v),
        };
    }
}
