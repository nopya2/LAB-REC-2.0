<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\AvisRedevance;
use App\Entity\Lieu;
use App\Redevance\GestionAvis;
use App\Redevance\Periode;
use App\Statistiques\Fuseau;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:redevances:generer', description: 'Génère les avis de redevance des périodes closes à la fin d\'un mois (tâche planifiée le 1er de chaque mois).')]
final class GenererAvisCommand extends Command
{
    public function __construct(
        private readonly GestionAvis $gestion,
        private readonly EntityManagerInterface $em,
        private readonly Fuseau $fuseau,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('periode', null, InputOption::VALUE_REQUIRED, 'Mois clos (AAAA-MM) ; par défaut le mois précédent')
            ->addOption('lieu', null, InputOption::VALUE_REQUIRED, 'Identifiant d\'un seul lieu')
            ->addOption('simulation', null, InputOption::VALUE_NONE, 'Affiche les montants sans rien enregistrer')
            ->addOption('emettre', null, InputOption::VALUE_NONE, 'Émet aussitôt les avis générés (numéro et échéance)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $aujourdhui = $this->fuseau->aujourdhui();
        $mois = $input->getOption('periode') !== null
            ? Periode::depuisCode((string) $input->getOption('periode'))
            : Periode::contenant(Periode::MENSUELLE, $aujourdhui)->precedente();
        if ($mois->periodicite !== Periode::MENSUELLE || $mois->fin >= $aujourdhui) {
            $io->error('Indiquez un mois clos, au format AAAA-MM.');

            return Command::INVALID;
        }
        $lieu = null;
        if ($input->getOption('lieu') !== null) {
            $lieu = $this->em->find(Lieu::class, (int) $input->getOption('lieu'));
            if ($lieu === null) {
                $io->error('Lieu introuvable.');

                return Command::FAILURE;
            }
        }
        $simulation = (bool) $input->getOption('simulation');
        $rapport = $this->gestion->generer($mois, $lieu, $simulation);

        $emis = 0;
        if (!$simulation && $input->getOption('emettre')) {
            foreach ($rapport as $l) {
                $a = $l['avisId'] !== null ? $this->em->find(AvisRedevance::class, $l['avisId']) : null;
                if ($a !== null && $a->getStatut() === AvisRedevance::A_EMETTRE) {
                    $this->gestion->emettre($a, $aujourdhui, null);
                    ++$emis;
                }
            }
        }

        $io->title(\sprintf('Avis de redevance — fin %s%s', $mois->libelle(), $simulation ? ' (simulation)' : ''));
        $io->table(['Lieu', 'Période', 'Action', 'Montant', 'Remarque'], array_map(static fn (array $l) => [
            $l['lieu'], $l['periode'] ?? '—', $l['action'],
            $l['montant'] !== null ? number_format($l['montant'], 0, ',', ' ').' '.$l['devise'] : '—',
            $l['message'] ?? '',
        ], $rapport));
        $io->success(\sprintf('%d avis créé(s) ou recalculé(s)%s.', \count(array_filter($rapport, static fn ($l) => $l['action'] !== 'ignore')), $emis > 0 ? ", $emis émis" : ''));

        return Command::SUCCESS;
    }
}
