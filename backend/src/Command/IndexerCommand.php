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
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:indexer', description: 'Calcule (synchrone) les empreintes d\'une oeuvre, ou de toutes celles qui ont un fichier audio.')]
final class IndexerCommand extends Command
{
    public function __construct(private readonly EntityManagerInterface $em, private readonly Indexer $indexer)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('id', InputArgument::OPTIONAL, 'Identifiant de l\'oeuvre')
            ->addOption('toutes', null, InputOption::VALUE_NONE, 'Ré-indexe toutes les oeuvres ayant un fichier audio (après changement d\'ALGO_VERSION)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $repo = $this->em->getRepository(Oeuvre::class);
        if ($input->getOption('toutes')) {
            $ids = array_map(static fn (Oeuvre $o) => $o->getId(), array_filter($repo->findAll(), static fn (Oeuvre $o) => $o->getFichierAudio() !== null));
        } elseif ($input->getArgument('id')) {
            $ids = [(int) $input->getArgument('id')];
        } else {
            $io->error('Donnez un identifiant ou --toutes.');

            return Command::INVALID;
        }
        $erreurs = 0;
        foreach ($ids as $id) {
            $this->em->clear();
            $o = $repo->find($id);
            if ($o === null) {
                $io->warning("Oeuvre $id introuvable.");
                continue;
            }
            try {
                $this->indexer->indexer($o);
                $io->writeln(sprintf('<info>✔</info> #%d %s — %s : %s', $id, $o->getTitre(), $o->getArtiste(), $o->getMessageIndexation()));
            } catch (\Throwable $e) {
                ++$erreurs;
                $io->writeln(sprintf('<error>✘</error> #%d %s : %s', $id, $o->getTitre(), $e->getMessage()));
            }
        }

        return $erreurs === 0 ? Command::SUCCESS : Command::FAILURE;
    }
}
