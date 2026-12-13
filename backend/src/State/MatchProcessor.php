<?php

declare(strict_types=1);

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\MatchRequest;
use App\ApiResource\MatchResponse;
use App\Comptage\DiffusionCounter;
use App\Entity\Appareil;
use App\Entity\Detection;
use App\Entity\Lieu;
use App\Entity\Oeuvre;
use App\Fingerprint\FingerprintConfig;
use App\Reconnaissance\Decision;
use App\Reconnaissance\Reconnaisseur;
use App\Reglages\Reglages;
use App\Repository\AppareilRepository;
use App\Repository\DetectionRepository;
use App\Repository\DiffusionRepository;
use App\Repository\LieuRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/** @implements ProcessorInterface<MatchRequest, MatchResponse> */
final class MatchProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Reconnaisseur $reconnaisseur,
        private readonly Reglages $reglages,
        private readonly LieuRepository $lieux,
        private readonly AppareilRepository $appareils,
        private readonly DetectionRepository $detections,
        private readonly DiffusionRepository $diffusions,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): MatchResponse
    {
        \assert($data instanceof MatchRequest);
        $t0 = hrtime(true);

        if ($data->algoVersion !== FingerprintConfig::ALGO_VERSION) {
            throw new UnprocessableEntityHttpException(sprintf('Version d\'algorithme %d non prise en charge (serveur : %d). Mettez l\'appli à jour.', (int) $data->algoVersion, FingerprintConfig::ALGO_VERSION));
        }
        if (count($data->hashes) !== count($data->offsets)) {
            throw new UnprocessableEntityHttpException('hashes et offsets doivent avoir la même longueur.');
        }
        $lieu = $this->lieux->find($data->lieuId);
        if (!$lieu instanceof Lieu || !$lieu->isActif()) {
            throw new UnprocessableEntityHttpException("Lieu {$data->lieuId} introuvable ou inactif.");
        }
        $captureLe = \DateTimeImmutable::createFromInterface($data->capturedAt)->setTimezone(new \DateTimeZone('UTC'));
        // Précision à la seconde (colonne sans micro-secondes) : clé d'idempotence stable.
        $captureLe = $captureLe->setTime((int) $captureLe->format('H'), (int) $captureLe->format('i'), (int) $captureLe->format('s'));

        $appareil = $this->appareil($data, $lieu, $captureLe);

        $existante = $this->detections->findOneBy(['appareil' => $appareil, 'captureLe' => $captureLe]);
        if ($existante !== null) {
            return $this->depuisDetection($existante, $t0);
        }

        $seuils = $this->reglages->seuils();
        $decision = $this->reconnaisseur->reconnaitre($data->hashes, $data->offsets, $seuils);
        $oeuvre = $decision->estReconnu() ? $this->em->find(Oeuvre::class, $decision->retenu->oeuvreId) : null;

        try {
            $resultat = $this->em->wrapInTransaction(function () use ($data, $lieu, $appareil, $captureLe, $decision, $oeuvre) {
                $detection = new Detection(
                    $lieu, $appareil, $captureLe, $data->dureeSecondes, $oeuvre,
                    $decision->score, $decision->confiance,
                    $oeuvre ? $decision->retenu->offsetSeconds() : null,
                    count($data->hashes), $data->latitude, $data->longitude,
                );
                $comptage = null;
                if ($oeuvre !== null) {
                    $comptage = (new DiffusionCounter($this->diffusions))->enregistrer(
                        $oeuvre, $lieu, $appareil, $captureLe, $data->dureeSecondes,
                        $decision->score, $decision->confiance, $this->reglages->comptage(),
                    );
                    $this->em->flush();
                    $detection->setDiffusion($comptage->diffusion);
                }
                $this->em->persist($detection);
                $this->em->flush();

                return $comptage;
            });
        } catch (UniqueConstraintViolationException) {
            // Deux envois simultanés de la même fenêtre : le premier a gagné. L'EntityManager
            // est fermé après l'erreur ; l'appli réessaie et reçoit alors le résultat enregistré.
            throw new ConflictHttpException('Cette fenêtre est déjà en cours de traitement, réessayez.');
        }

        $r = $this->reponse($decision, $oeuvre, count($data->hashes));
        if ($resultat !== null) {
            $d = $resultat->diffusion;
            $r->diffusion = [
                'id' => (int) $d->getId(),
                'debut' => $d->getDebut()->format(\DATE_ATOM),
                'fin' => $d->getFin()->format(\DATE_ATOM),
                'nbDetections' => $d->getNbDetections(),
                'nouvelle' => $resultat->nouvelle,
            ];
        }
        $r->dureeTraitementMs = (int) ((hrtime(true) - $t0) / 1e6);

        return $r;
    }

    private function appareil(MatchRequest $data, Lieu $lieu, \DateTimeImmutable $quand): Appareil
    {
        $appareil = $this->appareils->findOneBy(['identifiant' => $data->appareilId]);
        if ($appareil === null) {
            $appareil = new Appareil($data->appareilId);
            $appareil->setNom($data->modele);
            $this->em->persist($appareil);
        }
        if (!$appareil->isActif()) {
            throw new AccessDeniedHttpException('Cet appareil a été désactivé par un administrateur.');
        }
        $appareil->setModele($data->modele ?? $appareil->getModele());
        $appareil->setVersionAppli($data->versionAppli ?? $appareil->getVersionAppli());
        $appareil->setLieu($lieu);
        $appareil->signalerContact($quand, $data->latitude, $data->longitude);
        $this->em->flush();

        return $appareil;
    }

    private function reponse(Decision $decision, ?Oeuvre $oeuvre, int $nbHashes): MatchResponse
    {
        $seuils = $this->reglages->seuils();
        $r = new MatchResponse();
        $r->reconnu = $oeuvre !== null;
        $r->score = $decision->score;
        $r->scoreSecond = $decision->scoreSecond;
        $r->confiance = $decision->confiance;
        $r->motif = $decision->motif;
        $r->nbHashes = $nbHashes;
        $r->seuils = ['scoreMin' => $seuils->scoreMin, 'margeMin' => $seuils->margeMin];
        if ($oeuvre !== null) {
            $r->oeuvre = ['id' => (int) $oeuvre->getId(), 'titre' => $oeuvre->getTitre(), 'artiste' => $oeuvre->getArtiste(), 'isrc' => $oeuvre->getIsrc()];
            $r->decalageSecondes = round($decision->retenu->offsetSeconds(), 2);
        }

        return $r;
    }

    private function depuisDetection(Detection $det, int $t0): MatchResponse
    {
        $r = new MatchResponse();
        $o = $det->getOeuvre();
        $r->reconnu = $o !== null;
        $r->score = $det->getScore();
        $r->confiance = $det->getConfiance();
        $r->decalageSecondes = $det->getDecalageSecondes();
        $r->nbHashes = $det->getNbHashes();
        $r->dejaTraite = true;
        $r->motif = $o !== null ? 'reconnu (déjà traité)' : 'non reconnu (déjà traité)';
        if ($o !== null) {
            $r->oeuvre = ['id' => (int) $o->getId(), 'titre' => $o->getTitre(), 'artiste' => $o->getArtiste(), 'isrc' => $o->getIsrc()];
        }
        if (($d = $det->getDiffusion()) !== null) {
            $r->diffusion = [
                'id' => (int) $d->getId(),
                'debut' => $d->getDebut()->format(\DATE_ATOM),
                'fin' => $d->getFin()->format(\DATE_ATOM),
                'nbDetections' => $d->getNbDetections(),
                'nouvelle' => false,
            ];
        }
        $s = $this->reglages->seuils();
        $r->seuils = ['scoreMin' => $s->scoreMin, 'margeMin' => $s->margeMin];
        $r->dureeTraitementMs = (int) ((hrtime(true) - $t0) / 1e6);

        return $r;
    }
}
