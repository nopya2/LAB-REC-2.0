<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Appareil;
use App\Entity\CleRepartition;
use App\Entity\Diffusion;
use App\Entity\Oeuvre;
use App\Reglages\Reglages;
use App\Statistiques\Fuseau;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Notifications du backoffice, calculées à la demande à partir de l'état des données :
 * appareils à nommer ou silencieux, œuvres non reconnaissables, activité du jour, redevances (retards, avis à émettre,
 * répartition à valider, clés incomplètes).
 *
 * Chaque notification a un identifiant stable : le backoffice garde localement ceux déjà lus.
 * Un identifiant change quand la situation change (ex. nouveau silence), ce qui la refait apparaître.
 */
#[IsGranted('ROLE_AGENT')]
final class NotificationsController extends AbstractController
{
    private const SILENCE = '-24 hours';
    private const OUBLI = '-30 days';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Reglages $reglages,
        private readonly Fuseau $fuseau,
    ) {
    }

    #[Route('/api/notifications', name: 'notifications', methods: ['GET'])]
    public function __invoke(): JsonResponse
    {
        $admin = $this->isGranted('ROLE_ADMIN');
        $maintenant = new \DateTimeImmutable();
        $n = [];

        if ($admin) {
            /** @var Appareil[] $nouveaux */
            $nouveaux = $this->em->createQuery('SELECT a FROM App\Entity\Appareil a WHERE a.nom IS NULL AND a.actif = true ORDER BY a.createdAt DESC')
                ->setMaxResults(10)->getResult();
            foreach ($nouveaux as $a) {
                $n[] = $this->notif(
                    'appareil-nouveau-'.$a->getId(), 'info', 'ti-device-mobile-plus', 'Nouvel appareil',
                    \sprintf('%s a envoyé ses premières empreintes. Donnez-lui un nom.', $a->getModele() ?? substr($a->getIdentifiant(), 0, 8)),
                    $a->getCreatedAt(), '/appareils',
                );
            }
        }

        // Surveillance temps réel : appareils dont le signal de vie est perdu, problèmes signalés par les téléphones.
        /** @var Appareil[] $inactifs */
        $inactifs = $this->em->createQuery('SELECT a FROM App\Entity\Appareil a WHERE a.actif = true AND a.etat = :inactif ORDER BY a.etatDepuis DESC')
            ->setParameter('inactif', Appareil::INACTIF)->setMaxResults(20)->getResult();
        foreach ($inactifs as $a) {
            $depuis = $a->getEtatDepuis() ?? $maintenant;
            $signal = $a->getDernierSignal();
            $n[] = $this->notif(
                'appareil-inactif-'.$a->getId().'-'.$depuis->format('YmdHi'), 'erreur', 'ti-device-mobile-off', 'Appareil inactif',
                \sprintf('%s%s ne donne plus signe de vie depuis %s.', $a->libelle(), $a->getLieu() ? ' ('.$a->getLieu()->getNom().')' : '',
                    $signal ? $this->fuseau->local($signal)->format('d/m à H:i') : 'longtemps'),
                $depuis, '/appareils',
            );
        }
        /** @var Appareil[] $alertes */
        $alertes = $this->em->createQuery('SELECT a FROM App\Entity\Appareil a WHERE a.actif = true AND a.etat = :actif AND a.alerteLocale IS NOT NULL')
            ->setParameter('actif', Appareil::ACTIF)->setMaxResults(20)->getResult();
        foreach ($alertes as $a) {
            $n[] = $this->notif(
                'appareil-alerte-'.$a->getId().'-'.substr(md5((string) $a->getAlerteLocale()), 0, 8), 'alerte', 'ti-microphone-off', 'Problème d\'écoute',
                \sprintf('%s : %s', $a->libelle(), $a->getAlerteLocale()),
                $a->getDernierSignal() ?? $maintenant, '/appareils',
            );
        }

        // Téléphones d'une version sans signal de vie : seule la date du dernier envoi est connue.
        /** @var Appareil[] $silencieux */
        $silencieux = $this->em->createQuery('SELECT a FROM App\Entity\Appareil a WHERE a.actif = true AND a.etat = :inconnu AND a.dernierContact < :silence AND a.dernierContact > :oubli ORDER BY a.dernierContact ASC')
            ->setParameter('inconnu', Appareil::INCONNU)
            ->setParameter('silence', $maintenant->modify(self::SILENCE))
            ->setParameter('oubli', $maintenant->modify(self::OUBLI))
            ->setMaxResults(10)->getResult();
        foreach ($silencieux as $a) {
            $contact = $a->getDernierContact();
            \assert(null !== $contact);
            $jours = max(1, intdiv($maintenant->getTimestamp() - $contact->getTimestamp(), 86400));
            $n[] = $this->notif(
                'appareil-silencieux-'.$a->getId().'-'.$contact->format('YmdHi'), 'alerte', 'ti-device-mobile-off', 'Appareil silencieux',
                \sprintf('%s n\'a rien envoyé depuis %d jour%s%s.', $a->libelle(), $jours, $jours > 1 ? 's' : '',
                    $a->getLieu() ? ' ('.$a->getLieu()->getNom().')' : ''),
                $contact->modify('+24 hours'), '/appareils',
            );
        }

        $this->redevances($n, $admin, $maintenant);

        if ($admin) {
            /** @var Oeuvre[] $erreurs */
            $erreurs = $this->em->createQuery('SELECT o FROM App\Entity\Oeuvre o WHERE o.statutIndexation = :s ORDER BY o.createdAt DESC')
                ->setParameter('s', Oeuvre::STATUT_ERREUR)->setMaxResults(10)->getResult();
            foreach ($erreurs as $o) {
                $n[] = $this->notif(
                    'oeuvre-erreur-'.$o->getId().'-'.substr(md5((string) $o->getMessageIndexation()), 0, 8), 'erreur', 'ti-music-x', 'Indexation en échec',
                    \sprintf('« %s » : %s', $o->getTitre(), $o->getMessageIndexation() ?? 'erreur inconnue.'),
                    $o->getIndexeeLe() ?? $o->getCreatedAt(), '/catalogue',
                );
            }

            $sansAudio = (int) $this->em->createQuery('SELECT COUNT(o.id) FROM App\Entity\Oeuvre o WHERE o.statutIndexation = :s')
                ->setParameter('s', Oeuvre::STATUT_SANS_AUDIO)->getSingleScalarResult();
            if ($sansAudio > 0) {
                $n[] = $this->notif(
                    'oeuvres-sans-audio-'.$sansAudio, 'info', 'ti-file-music', 'Catalogue à compléter',
                    \sprintf('%d œuvre%s sans fichier audio : elle%s ne peu%s pas être reconnue%s.', $sansAudio, $sansAudio > 1 ? 's' : '', $sansAudio > 1 ? 's' : '', $sansAudio > 1 ? 'vent' : 't', $sansAudio > 1 ? 's' : ''),
                    $maintenant, '/catalogue',
                );
            }
        }

        // Activité du jour (heure locale) : diffusions confirmées seulement, comme les statistiques.
        $minuit = $this->fuseau->local($maintenant)->setTime(0, 0)->setTimezone(new \DateTimeZone('UTC'));
        $aujourdhui = (int) $this->em->createQuery('SELECT COUNT(d.id) FROM App\Entity\Diffusion d WHERE d.debut >= :minuit AND d.nbDetections >= :min')
            ->setParameter('minuit', $minuit)->setParameter('min', $this->reglages->detectionsMin())->getSingleScalarResult();
        if ($aujourdhui > 0) {
            /** @var Diffusion|null $derniere */
            $derniere = $this->em->createQuery('SELECT d FROM App\Entity\Diffusion d WHERE d.debut >= :minuit AND d.nbDetections >= :min ORDER BY d.debut DESC')
                ->setParameter('minuit', $minuit)->setParameter('min', $this->reglages->detectionsMin())->setMaxResults(1)->getOneOrNullResult();
            $n[] = $this->notif(
                'diffusions-'.$this->fuseau->local($maintenant)->format('Ymd'), 'succes', 'ti-playlist', 'Diffusions du jour',
                \sprintf('%d diffusion%s comptée%s aujourd\'hui%s.', $aujourdhui, $aujourdhui > 1 ? 's' : '', $aujourdhui > 1 ? 's' : '',
                    $derniere ? \sprintf(', la dernière : « %s » à %s', $derniere->getOeuvre()->getTitre(), $derniere->getLieu()->getNom()) : ''),
                $derniere?->getFin() ?? $maintenant, '/diffusions',
            );
        }

        usort($n, fn (array $a, array $b) => strcmp($b['date'], $a['date']));

        return $this->json(['notifications' => $n]);
    }

    /**
     * Redevances : avis en retard (tous), avis à émettre, répartition en brouillon et clés incomplètes (administrateur).
     * L'identifiant intègre les chiffres : une nouvelle situation refait apparaître la notification.
     *
     * @param list<array<string, string>> $n
     */
    private function redevances(array &$n, bool $admin, \DateTimeImmutable $maintenant): void
    {
        $db = $this->em->getConnection();

        $retard = $db->fetchAssociative(
            "SELECT COUNT(*) AS n, COALESCE(SUM(GREATEST(0, montant_total_centimes + penalites_centimes - montant_paye_centimes)), 0) AS reste,
                    MAX(date_echeance) AS echeance
             FROM avis_redevance WHERE statut = 'en_retard'"
        ) ?: ['n' => 0];
        if ((int) $retard['n'] > 0) {
            $nb = (int) $retard['n'];
            $n[] = $this->notif(
                'avis-retard-'.$nb.'-'.$retard['reste'], 'alerte', 'ti-alert-triangle', 'Avis en retard',
                \sprintf('%d avis en retard de paiement : %s FCFA restent dus, pénalités comprises.', $nb, self::montant((int) $retard['reste'])),
                new \DateTimeImmutable((string) $retard['echeance'].' +1 day'), '/redevances/avis?statut=en_retard',
            );
        }

        if (!$admin) {
            return;
        }

        $aEmettre = $db->fetchAssociative(
            "SELECT COUNT(*) AS n, COALESCE(SUM(montant_total_centimes), 0) AS total, MAX(id) AS dernier, MAX(calcule_le) AS calcule
             FROM avis_redevance WHERE statut = 'a_emettre'"
        ) ?: ['n' => 0];
        if ((int) $aEmettre['n'] > 0) {
            $nb = (int) $aEmettre['n'];
            $n[] = $this->notif(
                'avis-a-emettre-'.$nb.'-'.$aEmettre['dernier'], 'info', 'ti-file-invoice', 'Avis à émettre',
                \sprintf('%d avis calculé%s, pour %s FCFA, attend%s vérification et émission.', $nb, $nb > 1 ? 's' : '', self::montant((int) $aEmettre['total']), $nb > 1 ? 'ent' : ''),
                new \DateTimeImmutable((string) $aEmettre['calcule']), '/redevances/avis?statut=a_emettre',
            );
        }

        $brouillon = $db->fetchAssociative(
            "SELECT id, nb_paiements, montant_net_centimes, created_at FROM repartition WHERE statut = 'brouillon' ORDER BY created_at DESC LIMIT 1"
        );
        if ($brouillon !== false) {
            $n[] = $this->notif(
                'repartition-brouillon-'.$brouillon['id'].'-'.$brouillon['montant_net_centimes'], 'info', 'ti-arrows-split-2', 'Répartition à valider',
                \sprintf('Un brouillon de répartition (%d paiement%s, net %s FCFA) attend sa validation.', (int) $brouillon['nb_paiements'], (int) $brouillon['nb_paiements'] > 1 ? 's' : '', self::montant((int) $brouillon['montant_net_centimes'])),
                new \DateTimeImmutable((string) $brouillon['created_at']), '/redevances/repartitions',
            );
        }

        // Seulement les œuvres déjà diffusées : leurs sommes partiraient au compte d'attente.
        $incompletes = (int) $db->fetchOne(
            'SELECT COUNT(*) FROM oeuvre o
             WHERE EXISTS (SELECT 1 FROM diffusion d WHERE d.oeuvre_id = o.id)
               AND COALESCE((SELECT SUM(c.part_centiemes) FROM oeuvre_ayant_droit c WHERE c.oeuvre_id = o.id), 0) <> :total',
            ['total' => CleRepartition::TOTAL],
        );
        if ($incompletes > 0) {
            $n[] = $this->notif(
                'cles-incompletes-'.$incompletes, 'alerte', 'ti-chart-pie', 'Clés de répartition incomplètes',
                \sprintf('%d œuvre%s diffusée%s sans clés à 100 %% : leur part reste au compte d\'attente.', $incompletes, $incompletes > 1 ? 's' : '', $incompletes > 1 ? 's' : ''),
                $maintenant, '/cles',
            );
        }
    }

    /** Centimes → « 12 345 » (espace fine insécable, comme le backoffice). */
    private static function montant(int $centimes): string
    {
        return number_format(round($centimes / 100), 0, ',', "\u{202F}");
    }

    /** @return array<string, string> */
    private function notif(string $id, string $niveau, string $icone, string $titre, string $texte, \DateTimeInterface $date, string $lien): array
    {
        return [
            'id' => $id,
            'niveau' => $niveau,
            'icone' => $icone,
            'titre' => $titre,
            'texte' => $texte,
            'date' => \DateTimeImmutable::createFromInterface($date)->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
            'lien' => $lien,
        ];
    }
}
