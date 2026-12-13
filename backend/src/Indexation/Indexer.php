<?php

declare(strict_types=1);

namespace App\Indexation;

use App\Entity\Oeuvre;
use App\Fingerprint\FingerprintConfig;
use App\Fingerprint\Fingerprinter;
use App\Repository\EmpreinteRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Calcule et enregistre les empreintes d'une oeuvre à partir de son fichier audio. */
final class Indexer
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly EmpreinteRepository $empreintes,
        private readonly AudioDecoder $decoder,
        private readonly LoggerInterface $logger,
        #[Autowire('%app.audio_dir%')] private readonly string $dossierAudio,
    ) {
    }

    public function cheminAudio(Oeuvre $oeuvre): ?string
    {
        return $oeuvre->getFichierAudio() !== null ? $this->dossierAudio.'/'.$oeuvre->getFichierAudio() : null;
    }

    /** Décode le fichier de l'oeuvre (ffmpeg) puis l'indexe. */
    public function indexer(Oeuvre $oeuvre): void
    {
        $chemin = $this->cheminAudio($oeuvre);
        if ($chemin === null) {
            $oeuvre->setStatutIndexation(Oeuvre::STATUT_SANS_AUDIO);
            $this->em->flush();

            return;
        }
        $oeuvre->setStatutIndexation(Oeuvre::STATUT_EN_COURS);
        $this->em->flush();

        try {
            $this->indexerEchantillons($oeuvre, $this->decoder->decoder($chemin));
        } catch (\Throwable $e) {
            $this->logger->error('Échec d\'indexation de l\'oeuvre {id} : {msg}', ['id' => $oeuvre->getId(), 'msg' => $e->getMessage()]);
            if ($this->em->isOpen()) {
                $oeuvre->setStatutIndexation(Oeuvre::STATUT_ERREUR, mb_substr($e->getMessage(), 0, 1000));
                $this->em->flush();
            }
            throw $e;
        }
    }

    /**
     * Indexe des échantillons déjà décodés (PCM mono 11 025 Hz) : remplace les empreintes existantes.
     *
     * @param list<float> $samples
     */
    public function indexerEchantillons(Oeuvre $oeuvre, array $samples): int
    {
        $t0 = microtime(true);
        $duree = count($samples) / FingerprintConfig::SAMPLE_RATE;
        if ($duree < 5) {
            throw new \RuntimeException(sprintf('Audio trop court (%.1f s).', $duree));
        }
        $hashes = (new Fingerprinter())->fingerprint($samples);
        unset($samples);

        $this->em->wrapInTransaction(function () use ($oeuvre, $hashes, $duree, $t0) {
            $this->empreintes->supprimerPourOeuvre((int) $oeuvre->getId());
            $this->empreintes->insererEnMasse($oeuvre, $hashes);
            $oeuvre->setDureeSecondes(round($duree, 2));
            $oeuvre->setNbEmpreintes(count($hashes));
            $oeuvre->setIndexeeLe(new \DateTimeImmutable());
            $oeuvre->setStatutIndexation(Oeuvre::STATUT_INDEXEE, sprintf('%d empreintes, %.0f s d\'audio, calculées en %.1f s.', count($hashes), $duree, microtime(true) - $t0));
            $this->em->flush();
        });
        $this->logger->info('Oeuvre {id} indexée : {n} empreintes.', ['id' => $oeuvre->getId(), 'n' => count($hashes)]);

        return count($hashes);
    }
}
