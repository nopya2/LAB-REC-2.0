<?php

declare(strict_types=1);

namespace App\Redevance;

use App\Entity\AvisRedevance;
use App\Entity\CleRepartition;
use App\Entity\Oeuvre;
use App\Entity\Paiement;
use App\Entity\Repartition;
use App\Entity\RepartitionLigne;
use App\Reglages\Reglages;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Répartition de l'argent encaissé (et non de l'argent dû) entre les ayants droit.
 *
 * Pour chaque avis ayant reçu des paiements non encore répartis entre deux dates d'encaissement :
 *  1. frais de gestion (réglage repartition.frais_gestion_pct) prélevés sur le total encaissé, arrondis au franc ;
 *  2. net partagé entre les avis au prorata des montants encaissés ;
 *  3. part de chaque avis partagée entre les œuvres au prorata de leurs diffusions comptées dans le lieu sur la
 *     période de l'avis ; si le lieu n'en a aucune : diffusions de tous les lieux sur la période (pot commun) ;
 *     s'il n'y en a aucune nulle part : compte d'attente ;
 *  4. part de chaque œuvre partagée entre ses ayants droit selon les clés (total 100 %) ; clés incomplètes :
 *     compte d'attente, repris automatiquement dans une répartition ultérieure une fois les clés complétées.
 * Tous les partages se font au franc par la méthode du plus fort reste (Argent::repartir).
 */
final class RepartitionService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly CompteurDiffusions $compteur,
        private readonly Reglages $reglages,
    ) {
    }

    public function creer(\DateTimeImmutable $du, \DateTimeImmutable $au, ?string $par): Repartition
    {
        if ($au < $du) {
            throw new RegleMetierException('La date de fin précède la date de début.');
        }
        $r = new Repartition($du, $au, $par);
        $this->em->persist($r);
        $this->remplir($r);
        $this->em->flush();

        return $r;
    }

    /** Recalcule un brouillon (nouveaux paiements, clés complétées…). */
    public function recalculer(Repartition $r): void
    {
        $this->exigerBrouillon($r);
        $this->remplir($r);
        $this->em->flush();
    }

    /** Valide : recalcule une dernière fois puis marque les paiements comme répartis. */
    public function valider(Repartition $r): void
    {
        $this->exigerBrouillon($r);
        $this->em->wrapInTransaction(function () use ($r) {
            $paiements = $this->remplir($r);
            if ($paiements === []) {
                throw new RegleMetierException('Aucun paiement à répartir sur cette période.');
            }
            foreach ($paiements as $p) {
                $p->setRepartition($r);
            }
            $r->valider();
            $this->em->flush();
        });
    }

    public function supprimer(Repartition $r): void
    {
        $this->exigerBrouillon($r);
        $this->em->remove($r);
        $this->em->flush();
    }

    /** @return list<Paiement> paiements pris en compte */
    private function remplir(Repartition $r): array
    {
        foreach ($r->getLignes()->toArray() as $l) {
            $r->getLignes()->removeElement($l);
        }
        $this->em->flush();

        /** @var list<Paiement> $paiements */
        $paiements = $this->em->createQueryBuilder()
            ->select('p', 'a')
            ->from(Paiement::class, 'p')
            ->join('p.avis', 'a')
            ->where('p.annule = false')
            ->andWhere('p.repartition IS NULL')
            ->andWhere('p.datePaiement >= :du AND p.datePaiement <= :au')
            ->setParameter('du', $r->getEncaisseDu()->format('Y-m-d'))
            ->setParameter('au', $r->getEncaisseAu()->format('Y-m-d'))
            ->orderBy('p.id')
            ->getQuery()
            ->getResult();

        $collecte = 0;
        /** @var array<int, int> $parAvis avisId → encaissé */
        $parAvis = [];
        /** @var array<int, AvisRedevance> $avis */
        $avis = [];
        $devise = 'XAF';
        foreach ($paiements as $p) {
            $a = $p->getAvis();
            $collecte += $p->montant();
            $parAvis[(int) $a->getId()] = ($parAvis[(int) $a->getId()] ?? 0) + $p->montant();
            $avis[(int) $a->getId()] = $a;
            $devise = $a->getDevise();
        }

        $pct = $this->reglages->fraisGestionPct();
        $frais = min($collecte, Argent::arrondiUnite((int) round($collecte * $pct / 100)));
        $net = $collecte - $frais;
        $attente = 0;

        $netParAvis = Argent::repartir($net, $parAvis);
        foreach ($netParAvis as $avisId => $montantAvis) {
            $attente += $this->repartirAvis($r, $avis[$avisId], $montantAvis);
        }
        $reprise = $this->reprendreAttente($r);

        $r->definirTotaux(\count($paiements), $collecte, $pct, $frais, $net, $attente, $reprise, $devise);

        return $paiements;
    }

    /** @return int montant mis en attente (centimes) */
    private function repartirAvis(Repartition $r, AvisRedevance $avis, int $montant): int
    {
        $periode = Periode::contenant($avis->getPeriodicite(), $avis->getPeriodeDebut());
        $origine = RepartitionLigne::LIEU;
        $diffusions = $this->compteur->parOeuvrePourLieu((int) $avis->getLieu()->getId(), $periode);
        if ($diffusions === []) {
            $origine = RepartitionLigne::POT_COMMUN;
            $diffusions = $this->compteur->parOeuvreGlobal($periode);
        }
        if ($diffusions === []) {
            $r->ajouterLigne(new RepartitionLigne($r, $avis, null, null, null, $origine, 0, null, $montant));

            return $montant;
        }

        $attente = 0;
        $oeuvres = $this->oeuvres(array_keys($diffusions));
        foreach (Argent::repartir($montant, $diffusions) as $oeuvreId => $partOeuvre) {
            $oeuvre = $oeuvres[$oeuvreId] ?? null;
            $attente += $this->repartirOeuvre($r, $avis, $oeuvre, $diffusions[$oeuvreId], $partOeuvre, $origine);
        }

        return $attente;
    }

    /** @return int montant mis en attente */
    private function repartirOeuvre(Repartition $r, ?AvisRedevance $avis, ?Oeuvre $oeuvre, int $nbDiffusions, int $montant, string $origine): int
    {
        if ($montant === 0) {
            return 0;
        }
        if ($oeuvre === null || !$oeuvre->isClesCompletes()) {
            $r->ajouterLigne(new RepartitionLigne($r, $avis, $oeuvre, null, null, $origine, $nbDiffusions, null, $montant));

            return $montant;
        }
        /** @var array<int, CleRepartition> $cles */
        $cles = [];
        $poids = [];
        foreach ($oeuvre->getCles() as $i => $c) {
            $cles[$i] = $c;
            $poids[$i] = $c->getPartCentiemes();
        }
        foreach (Argent::repartir($montant, $poids) as $i => $part) {
            $c = $cles[$i];
            $r->ajouterLigne(new RepartitionLigne($r, $avis, $oeuvre, $c->getAyantDroit(), $c->getRole(), $origine, $nbDiffusions, $c->getPartCentiemes(), $part));
        }

        return 0;
    }

    /** Reverse le compte d'attente des œuvres dont les clés sont désormais complètes. @return int montant repris */
    private function reprendreAttente(Repartition $r): int
    {
        $soldes = $this->em->createQuery(
            'SELECT IDENTITY(l.oeuvre) AS oeuvreId, SUM(l.montantCentimes) AS solde
             FROM App\Entity\RepartitionLigne l JOIN l.repartition rep
             WHERE rep.statut = :validee AND l.ayantDroit IS NULL AND l.oeuvre IS NOT NULL
             GROUP BY l.oeuvre'
        )->setParameter('validee', Repartition::VALIDEE)->getArrayResult();

        $reprise = 0;
        $oeuvres = $this->oeuvres(array_map(static fn ($s) => (int) $s['oeuvreId'], $soldes));
        foreach ($soldes as $s) {
            $solde = (int) $s['solde'];
            $oeuvre = $oeuvres[(int) $s['oeuvreId']] ?? null;
            if ($solde <= 0 || $oeuvre === null || !$oeuvre->isClesCompletes()) {
                continue;
            }
            // Ligne négative : solde l'attente de l'œuvre ; lignes positives : versement aux ayants droit.
            $r->ajouterLigne(new RepartitionLigne($r, null, $oeuvre, null, null, RepartitionLigne::REPRISE, 0, null, -$solde));
            $this->repartirOeuvre($r, null, $oeuvre, 0, $solde, RepartitionLigne::REPRISE);
            $reprise += $solde;
        }

        return $reprise;
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, Oeuvre>
     */
    private function oeuvres(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $r = [];
        foreach ($this->em->getRepository(Oeuvre::class)->findBy(['id' => $ids]) as $o) {
            $r[(int) $o->getId()] = $o;
        }

        return $r;
    }

    private function exigerBrouillon(Repartition $r): void
    {
        if ($r->getStatut() !== Repartition::BROUILLON) {
            throw new RegleMetierException('Cette répartition est validée : elle ne peut plus être modifiée.');
        }
    }

    // ───────────────────────────────────────── restitution

    /**
     * Montants dus à chaque ayant droit (répartitions validées, ou une répartition précise), plus le compte d'attente.
     *
     * @return array{beneficiaires: list<array{ayantDroitId:int,nom:string,nature:string,numeroMobileMoney:?string,montant:float,oeuvres:int}>, attente: float, devise: string}
     */
    public function beneficiaires(?Repartition $seulement = null, ?\DateTimeImmutable $du = null, ?\DateTimeImmutable $au = null): array
    {
        $qb = $this->em->createQueryBuilder()
            ->select('ad.id AS ayantDroitId, ad.nom, ad.nature, ad.numeroMobileMoney, SUM(l.montantCentimes) AS montant, COUNT(DISTINCT IDENTITY(l.oeuvre)) AS oeuvres')
            ->from(RepartitionLigne::class, 'l')
            ->join('l.repartition', 'rep')
            ->join('l.ayantDroit', 'ad')
            ->groupBy('ad.id, ad.nom, ad.nature, ad.numeroMobileMoney')
            ->orderBy('montant', 'DESC');
        $qbAttente = $this->em->createQueryBuilder()
            ->select('COALESCE(SUM(l.montantCentimes), 0)')
            ->from(RepartitionLigne::class, 'l')
            ->join('l.repartition', 'rep')
            ->where('l.ayantDroit IS NULL');
        foreach ([$qb, $qbAttente] as $q) {
            if ($seulement !== null) {
                $q->andWhere('rep = :rep')->setParameter('rep', $seulement);
            } else {
                $q->andWhere('rep.statut = :validee')->setParameter('validee', Repartition::VALIDEE);
            }
            if ($du !== null) {
                $q->andWhere('rep.encaisseAu >= :du')->setParameter('du', $du->format('Y-m-d'));
            }
            if ($au !== null) {
                $q->andWhere('rep.encaisseDu <= :au')->setParameter('au', $au->format('Y-m-d'));
            }
        }

        return [
            'beneficiaires' => array_map(static fn (array $l) => [
                'ayantDroitId' => (int) $l['ayantDroitId'],
                'nom' => $l['nom'],
                'nature' => $l['nature'],
                'numeroMobileMoney' => $l['numeroMobileMoney'],
                'montant' => Argent::enUnites((int) $l['montant']) ?? 0.0,
                'oeuvres' => (int) $l['oeuvres'],
            ], $qb->getQuery()->getArrayResult()),
            'attente' => Argent::enUnites((int) $qbAttente->getQuery()->getSingleScalarResult()) ?? 0.0,
            'devise' => $seulement?->getDevise() ?? 'XAF',
        ];
    }

    /**
     * Détail d'une répartition, ligne par ligne (écran et export des reversements).
     *
     * @return list<array<string, mixed>>
     */
    public function lignes(Repartition $r): array
    {
        $rows = $this->em->createQueryBuilder()
            ->select('l.origine, l.role, l.nbDiffusions, l.partCentiemes, l.montantCentimes')
            ->addSelect('ad.id AS ayantDroitId, ad.nom AS ayantDroit, o.id AS oeuvreId, o.titre, o.artiste, a.id AS avisId, a.numero, li.nom AS lieu')
            ->from(RepartitionLigne::class, 'l')
            ->leftJoin('l.ayantDroit', 'ad')
            ->leftJoin('l.oeuvre', 'o')
            ->leftJoin('l.avis', 'a')
            ->leftJoin('a.lieu', 'li')
            ->where('l.repartition = :r')
            ->setParameter('r', $r)
            ->orderBy('ad.nom', 'ASC')
            ->addOrderBy('o.titre', 'ASC')
            ->addOrderBy('l.id', 'ASC')
            ->getQuery()
            ->getArrayResult();

        return array_map(static fn (array $l) => [
            'ayantDroitId' => $l['ayantDroitId'],
            'ayantDroit' => $l['ayantDroit'],
            'role' => $l['role'],
            'oeuvreId' => $l['oeuvreId'],
            'oeuvre' => $l['titre'] !== null ? $l['titre'].' — '.$l['artiste'] : null,
            'avisId' => $l['avisId'],
            'numeroAvis' => $l['numero'],
            'lieu' => $l['lieu'],
            'origine' => $l['origine'],
            'nbDiffusions' => $l['nbDiffusions'],
            'part' => $l['partCentiemes'] !== null ? $l['partCentiemes'] / 100 : null,
            'montant' => Argent::enUnites((int) $l['montantCentimes']),
        ], $rows);
    }
}
