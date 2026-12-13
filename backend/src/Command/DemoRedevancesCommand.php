<?php

declare(strict_types=1);

namespace App\Command;

use App\Demo\Rng;
use App\Entity\AvisRedevance;
use App\Entity\AyantDroit;
use App\Entity\Bareme;
use App\Entity\BaremeVersion;
use App\Entity\CleRepartition;
use App\Entity\CoefficientBareme;
use App\Entity\Lieu;
use App\Entity\Oeuvre;
use App\Entity\TrancheBareme;
use App\Redevance\Argent;
use App\Redevance\GestionAvis;
use App\Redevance\Periode;
use App\Redevance\RepartitionService;
use App\Statistiques\Fuseau;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Données de démonstration du module redevances (idempotent : sans effet si les barèmes de démo existent) :
 * caractéristiques des 5 lieux de démo, 4 barèmes (dont une 2e version), 10 œuvres et leurs ayants droit,
 * diffusions synthétiques depuis juillet 2026, avis émis et payés à divers degrés, une répartition validée.
 * Tous les noms sont fictifs.
 */
#[AsCommand(name: 'app:demo:redevances', description: 'Installe les données de démonstration des redevances (barèmes, ayants droit, diffusions, avis, paiements).')]
final class DemoRedevancesCommand extends Command
{
    private const DEBUT_DEMO = '2026-07-01';

    /** nom → [quartier, catégorie, surface, places, live, soirées, nuit, saisonnier, diffusions/jour (0 = aucun appareil)] */
    private const CARACTERISTIQUES = [
        'Snack-bar Chez Tantine Rose' => ['Nzeng-Ayong', 'C', 25, 20, false, false, false, false, 5],
        'Bar Le Komo' => ['Louis', 'A', 95, 80, true, false, false, false, 10],
        'Restaurant L\'Okoumé' => ['Glass', 'A', 120, 60, false, true, false, false, 7],
        'Maquis du Bord de Mer' => ['Centre', 'C', 60, 40, false, false, false, true, 0],
        'Night-club L\'Ogooué' => ['Centre', 'B', 200, 150, false, false, true, false, 14],
    ];

    /** [nom, nature, code IPI, mobile money] */
    private const AYANTS = [
        ['Marie-Claire Obame', 'personne', '00512345678', '+241 06 11 22 01'],
        ['Patrick Nzé', 'personne', '00512345679', '+241 07 11 22 02'],
        ['Sylvie Mengue', 'personne', null, '+241 06 11 22 03'],
        ['Junior Bivigou', 'personne', null, '+241 07 11 22 04'],
        ['Nadège Koumba', 'personne', '00512345682', null],
        ['Éditions de l\'Estuaire', 'societe', null, null],
        ['Akanda Productions', 'societe', null, null],
    ];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly GestionAvis $gestion,
        private readonly RepartitionService $repartitions,
        private readonly Fuseau $fuseau,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if ($this->em->getRepository(Bareme::class)->findOneBy(['code' => 'DEBITS-BOISSONS']) !== null) {
            $io->note('Données de démonstration des redevances déjà installées.');

            return Command::SUCCESS;
        }
        $aujourdhui = $this->fuseau->aujourdhui();
        if ($aujourdhui < Periode::jour('2026-08-15')) {
            $io->warning('La démonstration suppose une date du jour postérieure à mi-août 2026.');
        }

        $lieux = $this->lieux();
        $this->baremes();
        $oeuvres = $this->oeuvres();
        $this->ayantsDroit($oeuvres);
        $this->em->flush();
        $n = $this->diffusions($lieux, $oeuvres, $aujourdhui);
        $io->writeln(\sprintf('Lieux : %d · œuvres : %d · diffusions synthétiques : %d', \count($lieux), \count($oeuvres), $n));

        $avis = $this->avis($aujourdhui);
        $io->writeln(\sprintf('Avis de redevance : %d', $avis));

        $fin = Periode::contenant(Periode::MENSUELLE, $aujourdhui)->precedente()->precedente()->fin; // fin de l'avant-dernier mois
        $r1 = $this->repartitions->creer(Periode::jour(self::DEBUT_DEMO), $fin, 'démo');
        if ($r1->getNbPaiements() > 0) {
            $this->repartitions->valider($r1);
        }
        $this->repartitions->creer($fin->modify('+1 day'), $aujourdhui, 'démo');

        $io->success('Données de démonstration des redevances installées.');

        return Command::SUCCESS;
    }

    /** @return array<string, Lieu> */
    private function lieux(): array
    {
        $repo = $this->em->getRepository(Lieu::class);
        $lieux = [];
        foreach (InstallerCommand::LIEUX_DEMO as [$nom, $type, $adresse, $ville, $lat, $lng, $exp, $tel]) {
            [$ville, $quartierInitial] = explode(' — ', $ville, 2) + [1 => null];
            $l = $repo->findOneBy(['nom' => $nom]);
            if ($l === null) {
                $l = (new Lieu())->setNom($nom)->setType($type)->setAdresse($adresse)->setLatitude($lat)->setLongitude($lng)
                    ->setExploitantNom($exp)->setExploitantTelephone($tel);
                $this->em->persist($l);
            }
            [$quartier, $cat, $surface, $places, $live, $soirees, $nuit, $saisonnier] = self::CARACTERISTIQUES[$nom];
            if ($l->getCategorie() === null) {
                // Anciennes installations : « Libreville — Louis » dans la ville → ville + quartier.
                if (str_contains((string) $l->getVille(), ' — ') || $l->getVille() === null) {
                    $l->setVille($ville);
                }
                $l->setQuartier($l->getQuartier() ?? $quartierInitial ?? $quartier)->setCategorie($cat)->setSurfaceM2($surface)->setNbPlaces($places)
                    ->setMusiqueLive($live)->setSoirees($soirees)->setOuvertureNuit($nuit)->setSaisonnier($saisonnier);
            }
            $lieux[$nom] = $l;
        }

        return $lieux;
    }

    private function baremes(): void
    {
        $janvier = Periode::jour('2026-01-01');

        // 1. Débits de boissons : selon des critères (surface, zone), mensuel. v2 au 1er novembre 2026.
        $debits = (new Bareme())->setCode('DEBITS-BOISSONS')->setNom('Débits de boissons')
            ->setDescription('Bars, snack-bars et maquis : forfait mensuel selon la surface, majoré dans les zones à forte fréquentation.');
        $this->em->persist($debits);
        $grilles = [1 => [10000, 20000, 35000, 50000], 2 => [11000, 22000, 38500, 55000]];
        foreach ($grilles as $numero => $montants) {
            $v = $this->version($debits, $numero, $numero === 1 ? $janvier : Periode::jour('2026-11-01'), ['bar', 'snack_bar', 'maquis'], BaremeVersion::CRITERES, Periode::MENSUELLE);
            $v->setCommentaire($numero === 1 ? 'Grille initiale.' : 'Revalorisation de 10 % des tranches de surface.');
            foreach ([[null, 30], [31, 80], [81, 150], [151, null]] as $i => [$min, $max]) {
                $v->ajouterTranche((new TrancheBareme($v, TrancheBareme::SURFACE))->definir($min, $max, null, Argent::versCentimes($montants[$i]), null));
            }
            $v->ajouterTranche((new TrancheBareme($v, TrancheBareme::ZONE))->definir(null, null, 'Louis', null, 1.2));
            $v->ajouterCoefficient(new CoefficientBareme($v, 'Musique live', CoefficientBareme::MAJORATION, 25, 'musique_live'));
            $v->ajouterCoefficient(new CoefficientBareme($v, 'Établissement saisonnier', CoefficientBareme::REDUCTION, 30, 'saisonnier'));
        }
        foreach ($debits->getVersions() as $v) {
            if ($v->getNumero() === 1) {
                $v->cloreLe(Periode::jour('2026-10-31'));
            }
        }

        // 2. Restauration & hôtellerie : mixte, mensuel.
        $resto = (new Bareme())->setCode('RESTAURATION')->setNom('Restauration & hôtellerie')
            ->setDescription('Forfait minimum couvrant 150 diffusions par mois, puis un montant par diffusion supplémentaire.');
        $this->em->persist($resto);
        $v = $this->version($resto, 1, $janvier, ['restaurant', 'hotel'], BaremeVersion::MIXTE, Periode::MENSUELLE);
        $v->definirMontants(null, Argent::versCentimes(100), Argent::versCentimes(15000), 150);
        $v->ajouterCoefficient(new CoefficientBareme($v, 'Soirées à thème', CoefficientBareme::MAJORATION, 10, 'soirees'));
        $v->ajouterCoefficient(new CoefficientBareme($v, 'Petite salle (≤ 40 m²)', CoefficientBareme::REDUCTION, 15, 'surface_max', 40));

        // 3. Discothèques : forfait trimestriel.
        $disco = (new Bareme())->setCode('DISCOTHEQUES')->setNom('Discothèques')
            ->setDescription('Forfait trimestriel, majoré pour l\'ouverture de nuit.');
        $this->em->persist($disco);
        $v = $this->version($disco, 1, $janvier, ['boite_de_nuit'], BaremeVersion::FORFAIT, Periode::TRIMESTRIELLE);
        $v->definirMontants(Argent::versCentimes(120000), null, null, null);
        $v->ajouterCoefficient(new CoefficientBareme($v, 'Ouverture de nuit', CoefficientBareme::MAJORATION, 20, 'ouverture_nuit'));

        // 4. Commerces : à la diffusion, mensuel.
        $commerces = (new Bareme())->setCode('COMMERCES')->setNom('Commerces')
            ->setDescription('Boutiques et commerces sonorisés : montant par diffusion comptée.');
        $this->em->persist($commerces);
        $v = $this->version($commerces, 1, $janvier, ['commerce'], BaremeVersion::DIFFUSION, Periode::MENSUELLE);
        $v->definirMontants(null, Argent::versCentimes(50), null, null);
    }

    /** @param list<string> $types */
    private function version(Bareme $b, int $numero, \DateTimeImmutable $du, array $types, string $mode, string $periodicite): BaremeVersion
    {
        $v = (new BaremeVersion($b, $numero, $du))->setTypesEtablissement($types)->setModeCalcul($mode)->setPeriodicite($periodicite)->setCreePar('démo');
        $b->ajouterVersion($v);
        $this->em->persist($v);

        return $v;
    }

    /** @return list<Oeuvre> */
    private function oeuvres(): array
    {
        $repo = $this->em->getRepository(Oeuvre::class);
        $oeuvres = [];
        foreach (DemoCommand::TITRES as $i => [$titre, $artiste]) {
            $o = $repo->findOneBy(['titre' => $titre, 'artiste' => $artiste]);
            if ($o === null) {
                $o = (new Oeuvre())->setTitre($titre)->setArtiste($artiste)->setAlbum('Démo LAB REC')->setIsrc(\sprintf('GAL%02d26%05d', 0, $i + 1));
                $this->em->persist($o);
            }
            DemoCommand::classer($o, $i);
            $oeuvres[] = $o;
        }

        return $oeuvres;
    }

    /** @param list<Oeuvre> $oeuvres */
    private function ayantsDroit(array $oeuvres): void
    {
        $repo = $this->em->getRepository(AyantDroit::class);
        $a = [];
        foreach (self::AYANTS as [$nom, $nature, $ipi, $momo]) {
            $x = $repo->findOneBy(['nom' => $nom]);
            if ($x === null) {
                $x = (new AyantDroit())->setNom($nom)->setNature($nature)->setCodeIpi($ipi)->setNumeroMobileMoney($momo);
                $this->em->persist($x);
            }
            $a[] = $x;
        }
        [$obame, $nze, $mengue, $bivigou, $koumba, $editions, $akanda] = $a;

        // Clés (en %) : auteur, compositeur, éditeur, interprète, producteur… ; l'œuvre n° 9 reste incomplète (70 %).
        $cles = [
            [[$obame, 'auteur', 25], [$nze, 'compositeur', 25], [$editions, 'editeur', 30], [$bivigou, 'interprete', 10], [$akanda, 'producteur', 10]],
            [[$nze, 'auteur', 20], [$nze, 'compositeur', 30], [$editions, 'editeur', 30], [$koumba, 'interprete', 20]],
            [[$mengue, 'auteur', 33.34], [$obame, 'compositeur', 33.33], [$editions, 'editeur', 33.33]],
            [[$obame, 'auteur', 50], [$obame, 'compositeur', 50]],
            [[$mengue, 'auteur', 25], [$nze, 'compositeur', 25], [$akanda, 'producteur', 25], [$bivigou, 'interprete', 25]],
            [[$koumba, 'auteur', 40], [$koumba, 'interprete', 20], [$editions, 'editeur', 40]],
            [[$obame, 'auteur', 30], [$nze, 'compositeur', 30], [$akanda, 'producteur', 40]],
            [[$mengue, 'auteur', 60], [$editions, 'editeur', 40]],
            [[$bivigou, 'auteur', 40], [$editions, 'editeur', 30]],
            [[$nze, 'compositeur', 50], [$koumba, 'interprete', 25], [$akanda, 'producteur', 25]],
        ];
        foreach ($oeuvres as $i => $o) {
            if (!$o->getCles()->isEmpty()) {
                continue;
            }
            foreach ($cles[$i] as [$ayant, $role, $pct]) {
                $o->getCles()->add(new CleRepartition($o, $ayant, $role, (int) round($pct * 100)));
            }
        }
    }

    /**
     * Diffusions synthétiques (SQL direct) du 1er juillet 2026 à hier, le soir et la nuit, heure locale.
     *
     * @param array<string, Lieu> $lieux
     * @param list<Oeuvre>        $oeuvres
     */
    private function diffusions(array $lieux, array $oeuvres, \DateTimeImmutable $aujourdhui): int
    {
        $rng = new Rng(2026);
        $conn = $this->em->getConnection();
        $utc = new \DateTimeZone('UTC');
        $total = 0;
        foreach ($lieux as $nom => $lieu) {
            $parJour = self::CARACTERISTIQUES[$nom][8];
            if ($parJour === 0) {
                continue; // pas d'appareil : ce lieu servira d'exemple de « pot commun »
            }
            // Chaque lieu a ses titres favoris.
            $poids = array_map(static fn () => 1 + $rng->int(0, 9) ** 2, $oeuvres);
            $somme = array_sum($poids);
            $lignes = [];
            for ($jour = Periode::jour(self::DEBUT_DEMO); $jour < $aujourdhui; $jour = $jour->modify('+1 day')) {
                $n = max(0, $parJour + $rng->int(-3, 3));
                for ($k = 0; $k < $n; ++$k) {
                    $tirage = $rng->int(1, $somme);
                    $idx = 0;
                    while ($tirage > $poids[$idx]) {
                        $tirage -= $poids[$idx++];
                    }
                    $debut = (new \DateTimeImmutable($jour->format('Y-m-d').' 18:00:00', $this->fuseau->tz))
                        ->modify('+'.$rng->int(0, 8 * 3600).' seconds')->setTimezone($utc);
                    $duree = $rng->int(170, 320);
                    $detections = $rng->int(1, 10) === 1 ? 1 : $rng->int(2, 14);
                    $lignes[] = [(int) $oeuvres[$idx]->getId(), (int) $lieu->getId(), $debut->format('Y-m-d H:i:s'), $debut->modify("+$duree seconds")->format('Y-m-d H:i:s'), $duree, round(0.5 + $rng->float() * 0.45, 3), $rng->int(15, 120), $detections];
                }
            }
            foreach (array_chunk($lignes, 400) as $lot) {
                $valeurs = [];
                $params = [];
                foreach ($lot as $l) {
                    $valeurs[] = '(?, ?, NULL, ?, ?, ?, ?, ?, ?, now())';
                    array_push($params, ...$l);
                }
                $conn->executeStatement('INSERT INTO diffusion (oeuvre_id, lieu_id, appareil_id, debut, fin, duree_secondes, score_confiance, score_max, nb_detections, created_at) VALUES '.implode(', ', $valeurs), $params);
            }
            $total += \count($lignes);
        }

        return $total;
    }

    /** Génère les avis des mois clos depuis juillet, les émet et simule les paiements. */
    private function avis(\DateTimeImmutable $aujourdhui): int
    {
        for ($mois = Periode::contenant(Periode::MENSUELLE, Periode::jour(self::DEBUT_DEMO)); $mois->fin < $aujourdhui; $mois = $mois->suivante()) {
            $this->gestion->generer($mois);
        }

        /** @var list<AvisRedevance> $tous */
        $tous = $this->em->getRepository(AvisRedevance::class)->findBy([], ['periodeFin' => 'ASC', 'id' => 'ASC']);
        $dernierDebut = $tous === [] ? '' : max(array_map(static fn (AvisRedevance $a) => $a->getPeriodeDebut()->format('Y-m-d'), $tous));
        foreach ($tous as $a) {
            $lieu = $a->getLieu()->getNom();
            $dernier = $a->getPeriodeDebut()->format('Y-m-d') === $dernierDebut;
            // Le restaurant garde son dernier avis « à émettre », pour montrer l'émission depuis le backoffice.
            if ($dernier && str_starts_with($lieu, 'Restaurant')) {
                continue;
            }
            $emission = min($a->getPeriodeFin()->modify('+5 days'), $aujourdhui);
            $this->gestion->emettre($a, $emission, 'démo');

            $total = $a->resteAPayer();
            $plus = static fn (int $jours) => min($emission->modify("+$jours days"), $aujourdhui);
            $mois = (int) $a->getPeriodeDebut()->format('n');
            match (true) {
                str_starts_with($lieu, 'Snack') => $this->payer($a, $plus(10), $total, 'mobile_money', 'MM'.$a->getId().'7731'),
                str_starts_with($lieu, 'Bar') && !$dernier => $mois === 10
                    ? $this->payer($a, $plus(12), Argent::arrondiUnite(intdiv($total, 2)), 'especes', 'Reçu n° '.(400 + $a->getId()))
                    : $this->payer($a, $plus(8), $total, 'especes', 'Reçu n° '.(400 + $a->getId())),
                str_starts_with($lieu, 'Restaurant') && $mois !== 8 => $this->payer($a, $plus(20), $total, $mois === 7 ? 'virement' : 'especes', $mois === 7 ? 'VIR-BGFI-'.$a->getId() : null),
                str_starts_with($lieu, 'Maquis') && $mois === 7 => $this->gestion->annuler($a, 'Établissement fermé en juillet (activité saisonnière) : avis émis par erreur.'),
                str_starts_with($lieu, 'Maquis') && $mois === 8 => $this->payer($a, $plus(25), 5000 * Argent::CENTIMES, 'mobile_money', 'MM'.$a->getId().'0420'),
                str_starts_with($lieu, 'Maquis') && $mois === 9 => $this->payer($a, $plus(15), $total, 'especes', null),
                str_starts_with($lieu, 'Night') => $this->payerEnDeuxFois($a, $plus(15), $plus(28), $total),
                default => null,
            };
        }
        $this->gestion->relancer($aujourdhui);

        return \count($tous);
    }

    private function payer(AvisRedevance $a, \DateTimeImmutable $date, int $montant, string $moyen, ?string $reference): void
    {
        if ($montant > 0 && \in_array($a->getStatut(), AvisRedevance::ENCAISSABLES, true)) {
            $this->gestion->enregistrerPaiement($a, $date, min($montant, $a->resteAPayer()), $moyen, $reference, null, 'démo', $date);
        }
    }

    private function payerEnDeuxFois(AvisRedevance $a, \DateTimeImmutable $d1, \DateTimeImmutable $d2, int $total): void
    {
        $premier = Argent::arrondiUnite(intdiv($total * 55, 100));
        $this->payer($a, $d1, $premier, 'virement', 'VIR-UGB-'.$a->getId().'-1');
        $this->payer($a, $d2, $total - $premier, 'virement', 'VIR-UGB-'.$a->getId().'-2');
    }
}
