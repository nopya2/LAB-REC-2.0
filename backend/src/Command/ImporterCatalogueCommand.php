<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Oeuvre;
use App\Indexation\Indexer;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(name: 'app:catalogue:importer', description: 'Importe et indexe tous les fichiers audio d\'un dossier, nommés « Artiste - Titre.mp3 ».')]
final class ImporterCatalogueCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Indexer $indexer,
        #[Autowire('%app.audio_dir%')] private readonly string $dossierAudio,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('dossier', InputArgument::REQUIRED, 'Dossier contenant les fichiers audio');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dossier = rtrim((string) $input->getArgument('dossier'), '/\\');
        $fichiers = glob($dossier.'/*.{mp3,MP3,wav,WAV,m4a,ogg,flac}', GLOB_BRACE) ?: [];
        if ($fichiers === []) {
            $io->warning("Aucun fichier audio dans $dossier");

            return Command::SUCCESS;
        }
        @mkdir($this->dossierAudio, 0775, true);
        foreach ($fichiers as $f) {
            $base = pathinfo($f, PATHINFO_FILENAME);
            [$artiste, $titre] = str_contains($base, ' - ') ? array_map('trim', explode(' - ', $base, 2)) : ['Inconnu', $base];
            $o = (new Oeuvre())->setTitre($titre)->setArtiste($artiste);
            $this->em->persist($o);
            $this->em->flush();
            $nom = sprintf('%d-%s.%s', $o->getId(), bin2hex(random_bytes(6)), strtolower(pathinfo($f, PATHINFO_EXTENSION)));
            copy($f, $this->dossierAudio.'/'.$nom);
            $o->setFichierAudio($nom, basename($f));
            try {
                $this->indexer->indexer($o);
                $io->writeln(sprintf('<info>✔</info> %s — %s : %s', $artiste, $titre, $o->getMessageIndexation()));
            } catch (\Throwable $e) {
                $io->writeln(sprintf('<error>✘</error> %s : %s', basename($f), $e->getMessage()));
            }
        }

        return Command::SUCCESS;
    }
}
