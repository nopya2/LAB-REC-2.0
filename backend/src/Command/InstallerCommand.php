<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Lieu;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(name: 'app:installer', description: 'Crée les comptes initiaux (admin, agent) et, en option, des lieux de démonstration. Sans effet si des utilisateurs existent déjà.')]
final class InstallerCommand extends Command
{
    /** Établissements fictifs ; coordonnées approximatives des quartiers. [nom, type, adresse, ville, lat, lng, exploitant, téléphone] */
    public const LIEUX_DEMO = [
        ['Snack-bar Chez Tantine Rose', 'snack_bar', 'Carrefour Nzeng-Ayong', 'Libreville — Nzeng-Ayong', 0.4045, 9.4930, 'Rose Ndong', '+241 06 00 00 01'],
        ['Bar Le Komo', 'bar', 'Boulevard de l\'Indépendance', 'Libreville — Louis', 0.4255, 9.4375, 'Jean-Marc Mba', '+241 07 00 00 02'],
        ['Restaurant L\'Okoumé', 'restaurant', 'Quartier Glass', 'Libreville — Glass', 0.3990, 9.4425, 'Pauline Moussavou', '+241 06 00 00 03'],
        ['Maquis du Bord de Mer', 'maquis', 'Bord de mer', 'Libreville — Centre', 0.3925, 9.4490, 'Ghislain Ondo', null],
        ['Night-club L\'Ogooué', 'boite_de_nuit', 'Boulevard Léon Mba', 'Port-Gentil — Centre', -0.7195, 8.7815, 'Serge Nzigou', null],
    ];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $hasher,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('admin-email', null, InputOption::VALUE_REQUIRED, 'E-mail de l\'administrateur', 'admin@labrec.local')
            ->addOption('admin-password', null, InputOption::VALUE_REQUIRED, 'Mot de passe de l\'administrateur', 'admin1234')
            ->addOption('agent-email', null, InputOption::VALUE_REQUIRED, 'E-mail de l\'agent', 'agent@labrec.local')
            ->addOption('agent-password', null, InputOption::VALUE_REQUIRED, 'Mot de passe de l\'agent', 'agent1234')
            ->addOption('demo', null, InputOption::VALUE_NONE, 'Ajoute quelques lieux de démonstration au Gabon (Libreville, Port-Gentil)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if ($this->em->getRepository(User::class)->count([]) > 0) {
            $io->note('Des utilisateurs existent déjà : aucun compte créé.');
        } else {
            $this->creer($input->getOption('admin-email'), 'Administrateur', $input->getOption('admin-password'), ['ROLE_ADMIN']);
            $this->creer($input->getOption('agent-email'), 'Agent de terrain', $input->getOption('agent-password'), ['ROLE_AGENT']);
            $io->success(sprintf('Comptes créés : %s (admin) et %s (agent).', $input->getOption('admin-email'), $input->getOption('agent-email')));
        }

        if ($input->getOption('demo') && $this->em->getRepository(Lieu::class)->count([]) === 0) {
            $lieux = self::LIEUX_DEMO;
            foreach ($lieux as [$nom, $type, $adresse, $ville, $lat, $lng, $exp, $tel]) {
                [$ville, $quartier] = explode(' — ', $ville, 2) + [1 => null];
                $this->em->persist((new Lieu())->setNom($nom)->setType($type)->setAdresse($adresse)->setVille($ville)->setQuartier($quartier)
                    ->setLatitude($lat)->setLongitude($lng)->setExploitantNom($exp)->setExploitantTelephone($tel));
            }
            $io->success(count($lieux).' lieux de démonstration créés.');
        }
        $this->em->flush();

        return Command::SUCCESS;
    }

    /** @param list<string> $roles */
    private function creer(string $email, string $nom, string $motDePasse, array $roles): void
    {
        $u = (new User())->setEmail($email)->setNom($nom)->setRoles($roles);
        $u->setPassword($this->hasher->hashPassword($u, $motDePasse));
        $this->em->persist($u);
    }
}
