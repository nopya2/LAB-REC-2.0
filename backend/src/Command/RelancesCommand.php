<?php

declare(strict_types=1);

namespace App\Command;

use App\Redevance\GestionAvis;
use App\Redevance\Periode;
use App\Statistiques\Fuseau;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:redevances:relances', description: 'Met à jour les statuts (en retard) et les pénalités des avis en cours (tâche planifiée chaque jour).')]
final class RelancesCommand extends Command
{
    public function __construct(private readonly GestionAvis $gestion, private readonly Fuseau $fuseau)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('date', null, InputOption::VALUE_REQUIRED, 'Date du jour à utiliser (AAAA-MM-JJ), pour rejouer un calcul');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $jour = $input->getOption('date') !== null ? Periode::jour((string) $input->getOption('date')) : $this->fuseau->aujourdhui();
        $n = $this->gestion->relancer($jour);
        (new SymfonyStyle($input, $output))->success(\sprintf('Statuts et pénalités à jour au %s : %d avis passé(s) en retard.', $jour->format('d/m/Y'), $n));

        return Command::SUCCESS;
    }
}
