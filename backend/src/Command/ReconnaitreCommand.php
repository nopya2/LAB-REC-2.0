<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Oeuvre;
use App\Fingerprint\FingerprintConfig;
use App\Fingerprint\Fingerprinter;
use App\Indexation\AudioDecoder;
use App\Reconnaissance\Reconnaisseur;
use App\Reglages\Reglages;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:reconnaitre', description: 'Reconnaît un enregistrement (ex. capté par un téléphone) contre le catalogue indexé, fenêtre par fenêtre.')]
final class ReconnaitreCommand extends Command
{
    public function __construct(
        private readonly AudioDecoder $decoder,
        private readonly Reconnaisseur $reconnaisseur,
        private readonly Reglages $reglages,
        private readonly EntityManagerInterface $em,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('fichier', InputArgument::REQUIRED, 'Fichier audio (tout format lisible par ffmpeg)')
            ->addOption('fenetre', null, InputOption::VALUE_REQUIRED, 'Durée d\'une fenêtre (s)', '12')
            ->addOption('pas', null, InputOption::VALUE_REQUIRED, 'Pas entre deux fenêtres (s)', '6');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $chemin = (string) $input->getArgument('fichier');
        $samples = str_ends_with(strtolower($chemin), '.wav') ? $this->wavOuFfmpeg($chemin) : $this->decoder->decoder($chemin);
        $sr = FingerprintConfig::SAMPLE_RATE;
        $fen = (int) ((float) $input->getOption('fenetre') * $sr);
        $pas = (int) ((float) $input->getOption('pas') * $sr);
        $fp = new Fingerprinter();
        $seuils = $this->reglages->seuils();
        $lignes = [];
        for ($debut = 0; $debut + min($fen, count($samples)) <= count($samples); $debut += $pas) {
            $q = $fp->fingerprint(array_slice($samples, $debut, $fen));
            $d = $this->reconnaisseur->reconnaitre(array_column($q, 0), array_column($q, 1), $seuils);
            $titre = '—';
            if ($d->estReconnu()) {
                $o = $this->em->find(Oeuvre::class, $d->retenu->oeuvreId);
                $titre = $o ? $o->getTitre().' — '.$o->getArtiste() : '#'.$d->retenu->oeuvreId;
            }
            $lignes[] = [
                sprintf('%5.1f s', $debut / $sr), count($q), $d->score, $d->scoreSecond,
                number_format($d->confiance, 2), $d->estReconnu() ? sprintf('%.1f s', $d->retenu->offsetSeconds()) : '', $titre, $d->motif,
            ];
            if ($fen >= count($samples)) {
                break;
            }
        }
        $io->table(['Fenêtre', 'Hashes', 'Score', '2e', 'Confiance', 'Position', 'Oeuvre', 'Motif'], $lignes);
        $io->note(sprintf('Seuils : score ≥ %d et ≥ %.1f × le 2e.', $seuils->scoreMin, $seuils->margeMin));

        return Command::SUCCESS;
    }

    /** @return list<float> */
    private function wavOuFfmpeg(string $chemin): array
    {
        try {
            return AudioDecoder::lireWav($chemin);
        } catch (\RuntimeException) {
            return $this->decoder->decoder($chemin);
        }
    }
}
