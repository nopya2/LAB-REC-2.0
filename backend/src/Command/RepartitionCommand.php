<?php

declare(strict_types=1);

namespace App\Command;

use App\Redevance\Periode;
use App\Redevance\RepartitionService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:repartition:calculer', description: 'Répartit aux ayants droit les paiements encaissés entre deux dates (brouillon, ou validé avec --valider).')]
final class RepartitionCommand extends Command
{
    public function __construct(private readonly RepartitionService $service)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('du', null, InputOption::VALUE_REQUIRED, 'Première date de paiement (AAAA-MM-JJ)')
            ->addOption('au', null, InputOption::VALUE_REQUIRED, 'Dernière date de paiement (AAAA-MM-JJ)')
            ->addOption('valider', null, InputOption::VALUE_NONE, 'Valide la répartition (les paiements ne seront plus redistribués)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if ($input->getOption('du') === null || $input->getOption('au') === null) {
            $io->error('Options --du et --au obligatoires.');

            return Command::INVALID;
        }
        $r = $this->service->creer(Periode::jour((string) $input->getOption('du')), Periode::jour((string) $input->getOption('au')), null);
        if ($input->getOption('valider')) {
            $this->service->valider($r);
        }
        $f = static fn (float $v) => number_format($v, 0, ',', ' ').' '.$r->getDevise();
        $io->definitionList(
            ['Répartition' => '#'.$r->getId().' ('.$r->getStatut().')'],
            ['Paiements' => $r->getNbPaiements()],
            ['Encaissé' => $f($r->getMontantCollecteUnites())],
            ['Frais de gestion' => $f($r->getFraisGestionUnites()).' ('.$r->getFraisGestionPct().' %)'],
            ['Net réparti' => $f($r->getMontantNetUnites())],
            ['Mis en attente' => $f($r->getMontantAttenteUnites())],
            ['Repris de l\'attente' => $f($r->getRepriseAttenteUnites())],
        );
        $b = $this->service->beneficiaires($r);
        $io->table(['Ayant droit', 'Œuvres', 'Montant'], array_map(static fn (array $l) => [$l['nom'], $l['oeuvres'], $f($l['montant'])], $b['beneficiaires']));

        return Command::SUCCESS;
    }
}
