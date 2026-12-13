<?php

declare(strict_types=1);

namespace App\Surveillance;

use App\Couverture\SuiviCouverture;
use App\Entity\Appareil;
use App\Entity\EvenementAppareil;
use App\Entity\Lieu;
use App\Reglages\Reglages;
use App\Repository\AppareilRepository;
use App\TempsReel\Diffuseur;
use App\Security\AppareilUtilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Surveillance des téléphones d'écoute.
 *
 *  - signal() : reçu chaque minute pendant l'écoute (et une fois à l'arrêt). Il met à jour l'état, la batterie,
 *    la file hors ligne et l'alerte locale, et enregistre les transitions (démarrage, arrêt, retour du signal).
 *  - detecterInactifs() : lancé chaque minute par le worker. Un appareil en écoute qui n'a pas envoyé de signal
 *    depuis le délai réglé devient « inactif ».
 *
 * Chaque transition crée un EvenementAppareil et est publiée en temps réel (Mercure) au backoffice.
 */
final class SurveillanceAppareils
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly AppareilRepository $appareils,
        private readonly Reglages $reglages,
        private readonly Diffuseur $diffuseur,
        private readonly ?Security $securite = null,
        private readonly ?SuiviCouverture $couverture = null,
    ) {
    }

    /** Appareil de cet identifiant, créé s'il n'existe pas encore ; refusé s'il a été désactivé. */
    public function appareil(string $identifiant, ?string $modele, ?string $versionAppli): Appareil
    {
        // Un téléphone enrôlé ne parle qu'en son nom : son jeton ne vaut pas pour un autre identifiant.
        $user = $this->securite?->getUser();
        if ($user instanceof AppareilUtilisateur && $user->getIdentifiantAppareil() !== $identifiant) {
            throw new AccessDeniedHttpException('Ce jeton appartient à un autre appareil.');
        }
        $appareil = $this->appareils->findOneBy(['identifiant' => $identifiant]);
        if ($appareil === null) {
            $appareil = new Appareil($identifiant);
            $appareil->setNom($modele);
            $this->em->persist($appareil);
        }
        if (!$appareil->isActif()) {
            throw new AccessDeniedHttpException('Cet appareil a été désactivé par un administrateur.');
        }
        $appareil->setModele($modele ?? $appareil->getModele());
        $appareil->setVersionAppli($versionAppli ?? $appareil->getVersionAppli());

        return $appareil;
    }

    /**
     * Rattache l'appareil au lieu d'où il écoute. Un téléphone enrôlé (jeton propre) est fixé à son lieu :
     * il ne peut ni en changer ni envoyer pour un autre, seul un administrateur le déplace (page Appareils).
     * Enrôlé avec un code sans lieu, c'est son premier lieu qui le fixe. Un agent, lui, choisit librement.
     */
    public function affecter(Appareil $appareil, Lieu $lieu): void
    {
        $actuel = $appareil->getLieu();
        if ($actuel !== null && $actuel->getId() !== $lieu->getId() && $this->estJetonAppareil()) {
            throw new AccessDeniedHttpException(\sprintf('Ce téléphone est affecté à « %s ». Seul un administrateur peut le changer de lieu.', $actuel->getNom()));
        }
        $appareil->setLieu($lieu);
    }

    /** Lieu imposé au téléphone enrôlé qui appelle, null pour un agent (ou un téléphone pas encore fixé). */
    public function lieuImpose(): ?Lieu
    {
        $user = $this->securite?->getUser();
        if (!$user instanceof AppareilUtilisateur) {
            return null;
        }

        return $this->appareils->find($user->getAppareilId())?->getLieu();
    }

    public function estJetonAppareil(): bool
    {
        return $this->securite?->getUser() instanceof AppareilUtilisateur;
    }

    public function signal(SignalAppareil $s, \DateTimeImmutable $maintenant): Appareil
    {
        $appareil = $this->appareil($s->identifiant, $s->modele, $s->versionAppli);
        // Le signal n'est qu'informatif : un téléphone enrôlé déplacé par l'administrateur garde l'affectation
        // du serveur (la réponse lui donne son nouveau lieu) au lieu d'être refusé.
        $lieu = $s->lieuId !== null ? $this->em->find(Lieu::class, $s->lieuId) : null;
        if ($lieu instanceof Lieu && ($appareil->getLieu() === null || !$this->estJetonAppareil())) {
            $appareil->setLieu($lieu);
        }
        $signalPrecedent = $appareil->getDernierSignal();
        $etaitActif = $appareil->getEtat() === Appareil::ACTIF;
        $appareil->signalerContact($maintenant, $s->latitude, $s->longitude);
        $alerteChangee = $appareil->recevoirSignal($maintenant, $s->batteriePct, $s->enCharge, $s->fileAttente, $s->niveauDb, $s->alerte);
        $appareil->definirSante($s->temperatureC, $s->reseau, $s->niveauMoyenDb);

        $evenements = [];
        $ancien = $appareil->passerA($s->ecouteActive ? Appareil::ACTIF : Appareil::ARRETE, $maintenant);
        if ($ancien !== null) {
            $ou = $appareil->getLieu() ? ' à '.$appareil->getLieu()->getNom() : '';
            $evenements[] = match (true) {
                !$s->ecouteActive => new EvenementAppareil($appareil, EvenementAppareil::ARRETE, \sprintf('%s : écoute arrêtée par l\'agent%s.', $appareil->libelle(), $ou), $maintenant),
                $ancien === Appareil::INACTIF => new EvenementAppareil($appareil, EvenementAppareil::RETABLI, \sprintf('%s : signal rétabli après %s%s.', $appareil->libelle(), self::duree($signalPrecedent, $maintenant, $s), $ou), $maintenant),
                default => new EvenementAppareil($appareil, EvenementAppareil::DEMARRE, \sprintf('%s : écoute démarrée%s.', $appareil->libelle(), $ou), $maintenant),
            };
        }
        if ($alerteChangee) {
            $evenements[] = $s->alerte !== null && trim($s->alerte) !== ''
                ? new EvenementAppareil($appareil, EvenementAppareil::ALERTE, \sprintf('%s : %s', $appareil->libelle(), $appareil->getAlerteLocale()), $maintenant)
                : new EvenementAppareil($appareil, EvenementAppareil::ALERTE_LEVEE, \sprintf('%s : problème résolu, l\'écoute fonctionne normalement.', $appareil->libelle()), $maintenant);
        }
        foreach ($evenements as $e) {
            $this->em->persist($e);
        }
        $this->em->flush();
        foreach ($evenements as $e) {
            $this->publier($e);
        }

        // Couverture du lieu : la minute du signal, et tout l'intervalle depuis le précédent s'il est récent
        // (les signaux arrivent toutes les ~60 s : pas de trou artificiel entre deux minutes).
        if ($s->ecouteActive && $appareil->getLieu()?->getId() !== null) {
            $continu = $etaitActif && $signalPrecedent !== null && $maintenant->getTimestamp() - $signalPrecedent->getTimestamp() <= self::CONTINUITE_S;
            $this->couverture?->marquer($appareil->getLieu()->getId(), $continu ? $signalPrecedent : $maintenant, $maintenant);
        }

        return $appareil;
    }

    /** Deux signaux de vie plus proches que ça : l'écoute a été continue entre les deux. */
    private const CONTINUITE_S = 150;

    /** @return list<EvenementAppareil> les appareils passés à l'état inactif */
    public function detecterInactifs(\DateTimeImmutable $maintenant): array
    {
        $delai = $this->reglages->delaiInactiviteMinutes();
        /** @var list<Appareil> $perdus */
        $perdus = $this->em->createQuery(
            'SELECT a FROM App\Entity\Appareil a WHERE a.actif = true AND a.etat = :actif AND a.dernierSignal < :limite'
        )->setParameters(['actif' => Appareil::ACTIF, 'limite' => $maintenant->modify("-$delai minutes")])->getResult();

        $evenements = [];
        foreach ($perdus as $a) {
            $dernier = $a->getDernierSignal();
            \assert($dernier !== null);
            $a->passerA(Appareil::INACTIF, $maintenant);
            $minutes = (int) round(($maintenant->getTimestamp() - $dernier->getTimestamp()) / 60);
            $evenements[] = $e = new EvenementAppareil($a, EvenementAppareil::INACTIF, \sprintf(
                '%s%s : aucun signal depuis %d min (téléphone éteint, appli arrêtée ou réseau coupé).',
                $a->libelle(), $a->getLieu() ? ' ('.$a->getLieu()->getNom().')' : '', $minutes,
            ), $maintenant);
            $this->em->persist($e);
        }
        $this->em->flush();
        foreach ($evenements as $e) {
            $this->publier($e);
        }

        return $evenements;
    }

    /** Enregistre et publie un événement hors signal de vie (enrôlement, révocation). Fait le flush. */
    public function journaliser(Appareil $appareil, string $type, string $message, \DateTimeImmutable $quand): EvenementAppareil
    {
        $e = new EvenementAppareil($appareil, $type, $message, $quand);
        $this->em->persist($e);
        $this->em->flush();
        $this->publier($e);

        return $e;
    }

    private function publier(EvenementAppareil $e): void
    {
        $a = $e->getAppareil();
        $this->diffuseur->publier(Diffuseur::SUJET_APPAREILS, [
            'id' => $e->getId(),
            'type' => $e->getType(),
            'niveau' => $e->getNiveau(),
            'message' => $e->getMessage(),
            'date' => $e->getCreatedAt()->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
            'appareil' => [
                'id' => $a->getId(),
                'nom' => $a->libelle(),
                'etat' => $a->getEtat(),
                'lieu' => $a->getLieu()?->getNom(),
            ],
        ]);
    }

    /** Durée de la coupure (depuis le dernier signal reçu), et ce que le téléphone a gardé en file pendant ce temps. */
    private static function duree(?\DateTimeImmutable $depuis, \DateTimeImmutable $maintenant, SignalAppareil $s): string
    {
        $min = $depuis ? max(1, intdiv($maintenant->getTimestamp() - $depuis->getTimestamp(), 60)) : 0;
        $texte = $min >= 120 ? \sprintf('%d h %02d', intdiv($min, 60), $min % 60) : "$min min";

        return $s->fileAttente ? \sprintf('%s (%d fenêtres gardées hors ligne)', $texte, $s->fileAttente) : $texte;
    }
}
