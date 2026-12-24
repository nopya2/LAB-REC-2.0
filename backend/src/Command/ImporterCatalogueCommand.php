<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Oeuvre;
use App\Indexation\ConvertisseurVideo;
use App\Indexation\Indexer;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(name: 'app:catalogue:importer', description: 'Importe et indexe tous les fichiers audio ou vidéo d\'un dossier, nommés « Artiste - Titre.mp3 ».')]
final class ImporterCatalogueCommand extends Command
{
    private const EXTENSIONS_AUDIO = ['mp3', 'wav', 'm4a', 'aac', 'ogg', 'oga', 'flac', 'opus', 'wma'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Indexer $indexer,
        private readonly ConvertisseurVideo $convertisseur,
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
        $extensions = array_merge(self::EXTENSIONS_AUDIO, ConvertisseurVideo::EXTENSIONS);
        $fichiers = array_values(array_filter(
            glob($dossier.'/*') ?: [],
            static fn (string $f) => is_file($f) && \in_array(strtolower(pathinfo($f, PATHINFO_EXTENSION)), $extensions, true),
        ));
        if ($fichiers === []) {
            $io->warning("Aucun fichier audio ou vidéo dans $dossier");

            return Command::SUCCESS;
        }
        @mkdir($this->dossierAudio, 0775, true);
        foreach ($fichiers as $f) {
            $base = pathinfo($f, PATHINFO_FILENAME);
            [$artiste, $titre] = str_contains($base, ' - ') ? array_map('trim', explode(' - ', $base, 2)) : ['Inconnu', $base];
            $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
            $video = ConvertisseurVideo::estVideo($ext);
            $o = (new Oeuvre())->setTitre($titre)->setArtiste($artiste);
            $this->em->persist($o);
            $this->em->flush();
            $nom = sprintf('%d-%s.%s', $o->getId(), bin2hex(random_bytes(6)), $video ? ConvertisseurVideo::EXTENSION_SORTIE : $ext);
            try {
                // Une vidéo n'est jamais copiée : seule sa piste audio est stockée.
                $video ? $this->convertisseur->versAudio($f, $this->dossierAudio.'/'.$nom) : copy($f, $this->dossierAudio.'/'.$nom);
                $o->setFichierAudio($nom, basename($f));
                $this->indexer->indexer($o);
                $io->writeln(sprintf('<info>✔</info> %s — %s : %s', $artiste, $titre, $o->getMessageIndexation()));
            } catch (\Throwable $e) {
                $io->writeln(sprintf('<error>✘</error> %s : %s', basename($f), $e->getMessage()));
            }
        }

        return Command::SUCCESS;
    }
}
