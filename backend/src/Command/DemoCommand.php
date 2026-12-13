<?php

declare(strict_types=1);

namespace App\Command;

use App\Demo\SongSynth;
use App\Entity\Oeuvre;
use App\Indexation\AudioDecoder;
use App\Indexation\Indexer;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Catalogue de démonstration sans fichier protégé : des morceaux synthétiques sont créés,
 * indexés, et écrits en WAV dans public/demo/ pour être joués près du téléphone.
 */
#[AsCommand(name: 'app:demo:generer', description: 'Crée et indexe des morceaux synthétiques, et les écrit en WAV dans public/demo/ (à jouer près du téléphone).')]
final class DemoCommand extends Command
{
    public const TITRES = [
        ['Soleil de Libreville', 'Les Synthés de l\'Estuaire'], ['Okoumé Groove', 'DJ Prototype'], ['Rives de l\'Ogooué', 'Orchestre Numérique'],
        ['Mbolo Test', 'Les Algorithmes'], ['Komo Sinus', 'Fréquence Pure'], ['Nuit à Akanda', 'Le Spectrogramme'],
        ['Port-Gentil Funk', 'Les Transformées'], ['Mont-Bouët Express', 'Hash & Pics'], ['Bord de Mer Blues', 'Trame 256'], ['Owendo Danse', 'Les Échantillons'],
    ];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Indexer $indexer,
        #[Autowire('%kernel.project_dir%/public/demo')] private readonly string $dossier,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('nb', null, InputOption::VALUE_REQUIRED, 'Nombre de morceaux (1 à 10)', '6')
            ->addOption('duree', null, InputOption::VALUE_REQUIRED, 'Durée de chaque morceau (s)', '120');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $nb = max(1, min(10, (int) $input->getOption('nb')));
        $duree = max(20.0, (float) $input->getOption('duree'));
        @mkdir($this->dossier, 0775, true);
        for ($i = 0; $i < $nb; ++$i) {
            [$titre, $artiste] = self::TITRES[$i];
            $o = $this->em->getRepository(Oeuvre::class)->findOneBy(['titre' => $titre, 'artiste' => $artiste])
                ?? (new Oeuvre())->setTitre($titre)->setArtiste($artiste)->setAlbum('Démo LAB REC')
                    ->setIsrc(sprintf('GAL%02d26%05d', 0, $i + 1));
            $this->em->persist($o);
            $this->em->flush();
            $pcm = SongSynth::song(100 + $i, $duree);
            $n = $this->indexer->indexerEchantillons($o, $pcm);
            $fichier = sprintf('%s/%02d-%s.wav', $this->dossier, $i + 1, preg_replace('/[^a-z0-9]+/', '-', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $titre) ?: 'morceau')));
            AudioDecoder::ecrireWav($fichier, $pcm);
            $io->writeln(sprintf('<info>✔</info> %s — %s : %d empreintes → %s', $titre, $artiste, $n, basename($fichier)));
        }
        $io->success("Morceaux écrits dans $this->dossier (servis sous /demo/). Jouez-en un près du téléphone en écoute.");

        return Command::SUCCESS;
    }
}
