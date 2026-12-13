<?php

declare(strict_types=1);

namespace App\Command;

use App\Demo\BarSimulator;
use App\Demo\Rng;
use App\Demo\SongSynth;
use App\Fingerprint\FingerprintConfig;
use App\Fingerprint\Fingerprinter;
use App\Indexation\AudioDecoder;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Génère les vecteurs de test partagés entre le serveur (PHP) et le téléphone (Kotlin) :
 * le module android/fingerprint vérifie qu'il produit les mêmes pics et hashes que PHP
 * sur le même WAV, et qu'il reconnaît l'extrait contre les références indexées par PHP.
 */
#[AsCommand(name: 'app:empreinte:vecteurs', description: 'Régénère docs/test-vectors (à faire après toute modification de l\'algorithme).')]
final class VecteursCommand extends Command
{
    public const SONG = 7;
    public const DECOYS = [3, 11];
    public const DEBUT_S = 17.3;

    public function __construct(#[Autowire('%kernel.project_dir%/../docs/test-vectors')] private readonly string $dossier)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('dossier', null, InputOption::VALUE_REQUIRED, 'Dossier de sortie');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dir = $input->getOption('dossier') ?: $this->dossier;
        @mkdir($dir, 0775, true);
        $fp = new Fingerprinter();
        $sr = FingerprintConfig::SAMPLE_RATE;

        foreach ([self::SONG, ...self::DECOYS] as $seed) {
            $h = $fp->fingerprint(SongSynth::song($seed, 45));
            self::ecrire("$dir/reference-$seed.txt", $h);
            $io->writeln(sprintf('reference-%d.txt : %d hashes', $seed, count($h)));
        }

        $pcm = SongSynth::song(self::SONG, 45);
        $debut = (int) (self::DEBUT_S * $sr);
        $extrait = BarSimulator::record(array_slice($pcm, $debut, 12 * $sr), 0.0, new Rng(2026));
        AudioDecoder::ecrireWav("$dir/query.wav", $extrait);
        // Recalculé à partir du WAV relu : exactement l'entrée que verra le test Kotlin.
        $relu = AudioDecoder::lireWav("$dir/query.wav");
        $peaks = $fp->peaks($relu);
        self::ecrire("$dir/query-peaks.txt", $peaks);
        self::ecrire("$dir/query-hashes.txt", Fingerprinter::hashPeaks($peaks));
        file_put_contents("$dir/query.properties", sprintf("song=%d\nstartFrame=%d\nstartSeconds=%.4f\nsnrDb=0\nalgoVersion=%d\n", self::SONG, (int) round($debut / FingerprintConfig::HOP), $debut / $sr, FingerprintConfig::ALGO_VERSION));
        $io->success(sprintf('query.wav (12 s, SNR 0 dB, extrait à %.1f s du titre %d) : %d pics, %d hashes → %s', self::DEBUT_S, self::SONG, count($peaks), count(Fingerprinter::hashPeaks($peaks)), $dir));

        return Command::SUCCESS;
    }

    /** @param list<array{0:int,1:int}> $lignes */
    private static function ecrire(string $f, array $lignes): void
    {
        file_put_contents($f, implode("\n", array_map(static fn (array $l) => $l[0].' '.$l[1], $lignes))."\n");
    }
}
