<?php

declare(strict_types=1);

namespace App\Redevance;

use App\Entity\AvisRedevance;
use App\Entity\BaremeVersion;
use App\Entity\Lieu;
use App\Entity\Paiement;
use App\Entity\SequenceNumero;
use App\Reglages\Reglages;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Cycle de vie des avis de redevance : génération en fin de période, émission (numérotation sans trou),
 * paiements, pénalités de retard et statuts.
 *
 * Toutes les méthodes prennent la date du jour en paramètre (jour local, voir Fuseau::aujourdhui()) pour
 * rester testables et rejouables.
 */
final class GestionAvis
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly BaremeResolver $resolver,
        private readonly CompteurDiffusions $compteur,
        private readonly RedevanceCalculator $calculateur,
        private readonly Reglages $reglages,
    ) {
    }

    // ───────────────────────────────────────── calcul et simulation

    /**
     * Calcule la redevance d'un lieu pour la période qui contient $jour (sans rien enregistrer).
     * $version force une version précise (simulateur) ; sinon le barème applicable au lieu est résolu.
     */
    public function simuler(Lieu $lieu, \DateTimeImmutable $jour, ?BaremeVersion $version = null): ?ResultatCalcul
    {
        if ($version !== null) {
            $periode = Periode::contenant($version->getPeriodicite(), $jour);
        } else {
            $r = $this->resolver->resoudre($lieu, $jour);
            if ($r === null) {
                return null;
            }
            [$version, $periode] = $r;
        }
        $nb = $lieu->getId() !== null ? $this->compteur->pourLieu($lieu->getId(), $periode) : 0;

        return $this->calculateur->calculer($version, $lieu->caracteristiques(), $nb, $periode);
    }

    // ───────────────────────────────────────── génération

    /**
     * Crée (ou recalcule, s'ils ne sont pas encore émis) les avis des périodes qui se terminent le dernier
     * jour du mois $mois : avis mensuels chaque mois, trimestriels en mars/juin/septembre/décembre,
     * annuels en décembre.
     *
     * @return list<array{lieuId:int,lieu:string,periode:?string,action:string,montant:?float,devise:?string,avisId:?int,message:?string}>
     */
    public function generer(Periode $mois, ?Lieu $seulement = null, bool $simulation = false): array
    {
        if ($mois->periodicite !== Periode::MENSUELLE) {
            throw new \InvalidArgumentException('La génération se fait par mois clos (ex. 2026-11).');
        }
        $lieux = $seulement !== null ? [$seulement] : $this->em->getRepository(Lieu::class)->findBy(['actif' => true], ['nom' => 'ASC']);
        $rapport = [];
        foreach ($lieux as $lieu) {
            $rapport[] = $this->genererPourLieu($lieu, $mois, $simulation);
        }

        return $rapport;
    }

    /** @return array{lieuId:int,lieu:string,periode:?string,action:string,montant:?float,devise:?string,avisId:?int,message:?string} */
    private function genererPourLieu(Lieu $lieu, Periode $mois, bool $simulation): array
    {
        $ligne = ['lieuId' => (int) $lieu->getId(), 'lieu' => $lieu->getNom(), 'periode' => null, 'action' => 'ignore', 'montant' => null, 'devise' => null, 'avisId' => null, 'message' => null];

        $r = $this->resolver->resoudre($lieu, $mois->fin);
        if ($r === null) {
            return ['message' => 'Aucun barème applicable à ce type d\'établissement.'] + $ligne;
        }
        [$version, $periode] = $r;
        $ligne['periode'] = $periode->code();
        if ($periode->fin->format('Y-m-d') !== $mois->fin->format('Y-m-d')) {
            return ['message' => \sprintf('Période %s en cours (fin le %s).', $periode->libelle(), $periode->fin->format('d/m/Y'))] + $ligne;
        }

        $avis = $this->em->getRepository(AvisRedevance::class)->findOneBy(['lieu' => $lieu, 'periodeDebut' => $periode->debut]);
        if ($avis !== null && $avis->getStatut() !== AvisRedevance::A_EMETTRE) {
            return ['avisId' => $avis->getId(), 'message' => 'Avis déjà émis ('.$avis->getNumero().').', 'montant' => $avis->getMontantTotalUnites(), 'devise' => $avis->getDevise()] + $ligne;
        }

        $resultat = $this->calculateur->calculer($version, $lieu->caracteristiques(), $this->compteur->pourLieu((int) $lieu->getId(), $periode), $periode);
        $ligne['montant'] = Argent::enUnites($resultat->totalCentimes);
        $ligne['devise'] = $resultat->devise();
        $ligne['action'] = $avis === null ? 'cree' : 'recalcule';
        $ligne['message'] = $resultat->avertissements === [] ? null : implode(' ', $resultat->avertissements);
        if ($simulation) {
            $ligne['avisId'] = $avis?->getId();

            return $ligne;
        }

        if ($avis === null) {
            $avis = new AvisRedevance($lieu, $version, $periode->debut, $periode->fin, $periode->periodicite);
            $this->em->persist($avis);
        }
        $this->appliquer($avis, $resultat);
        $this->em->flush();
        $ligne['avisId'] = $avis->getId();

        return $ligne;
    }

    /** Recalcule un avis non émis (caractéristiques du lieu ou diffusions modifiées). */
    public function recalculer(AvisRedevance $avis): void
    {
        $lieu = $avis->getLieu();
        $periode = Periode::contenant($avis->getPeriodicite(), $avis->getPeriodeDebut());
        $version = $this->resolver->versionAu($lieu, $periode->debut);
        if ($version === null || $version->getPeriodicite() !== $avis->getPeriodicite()) {
            $version = $avis->getBaremeVersion();
        }
        $resultat = $this->calculateur->calculer($version, $lieu->caracteristiques(), $this->compteur->pourLieu((int) $lieu->getId(), $periode), $periode);
        $this->appliquer($avis, $resultat);
        $this->em->flush();
    }

    private function appliquer(AvisRedevance $avis, ResultatCalcul $r): void
    {
        $avis->enregistrerCalcul($r->version, $r->nbDiffusions, $r->baseCentimes, $r->totalCentimes, $r->devise(), $r->detail(), $r->lieu + [
            'avertissements' => $r->avertissements,
        ]);
    }

    // ───────────────────────────────────────── émission et annulation

    /** Attribue le numéro LR-AAAA-NNNNN (séquence verrouillée : pas de trou) et fixe l'échéance. */
    public function emettre(AvisRedevance $avis, \DateTimeImmutable $aujourdhui, ?string $par): void
    {
        if ($avis->getStatut() !== AvisRedevance::A_EMETTRE) {
            throw new RegleMetierException('Seul un avis « à émettre » peut être émis.');
        }
        $this->em->wrapInTransaction(function () use ($avis, $aujourdhui, $par) {
            $annee = $aujourdhui->format('Y');
            $cle = 'avis-'.$annee;
            $conn = $this->em->getConnection();
            // Crée la ligne du compteur si besoin, sans conflit entre deux émissions simultanées.
            $conn->executeStatement('INSERT INTO sequence_numero (cle, dernier) VALUES (?, 0) ON CONFLICT (cle) DO NOTHING', [$cle]);
            $seq = $this->em->find(SequenceNumero::class, $cle, LockMode::PESSIMISTIC_WRITE);
            \assert($seq instanceof SequenceNumero);
            $numero = \sprintf('LR-%s-%05d', $annee, $seq->suivant());
            $echeance = $aujourdhui->modify('+'.$this->reglages->delaiPaiementJours().' days');
            $avis->emettre($numero, $aujourdhui, $echeance, $par);
            $this->em->flush();
        });
        $this->recalculerStatut($avis, $aujourdhui);
        $this->em->flush();
    }

    public function annuler(AvisRedevance $avis, string $motif): void
    {
        if (trim($motif) === '') {
            throw new RegleMetierException('Le motif d\'annulation est obligatoire.');
        }
        if ($avis->getStatut() === AvisRedevance::ANNULE) {
            throw new RegleMetierException('Cet avis est déjà annulé.');
        }
        foreach ($avis->getPaiements() as $p) {
            if (!$p->isAnnule()) {
                throw new RegleMetierException('Cet avis a des paiements : annulez-les d\'abord.');
            }
        }
        $avis->annuler(trim($motif));
        $this->em->flush();
    }

    // ───────────────────────────────────────── paiements

    public function enregistrerPaiement(AvisRedevance $avis, \DateTimeImmutable $date, int $montantCentimes, string $moyen, ?string $reference, ?string $commentaire, ?string $par, \DateTimeImmutable $aujourdhui): Paiement
    {
        if (!\in_array($avis->getStatut(), AvisRedevance::ENCAISSABLES, true)) {
            throw new RegleMetierException('Un paiement ne peut être enregistré que sur un avis émis et non soldé.');
        }
        if (!\array_key_exists($moyen, Paiement::MOYENS)) {
            throw new RegleMetierException('Moyen de paiement inconnu (espèces, mobile_money ou virement).');
        }
        if ($montantCentimes <= 0) {
            throw new RegleMetierException('Le montant doit être positif.');
        }
        if ($date > $aujourdhui) {
            throw new RegleMetierException('La date de paiement ne peut pas être dans le futur.');
        }
        if ($avis->getDateEmission() !== null && $date < $avis->getDateEmission()) {
            throw new RegleMetierException('La date de paiement précède l\'émission de l\'avis.');
        }
        // Pénalités à jour avant de comparer au reste dû.
        $this->recalculerStatut($avis, $aujourdhui);
        if ($montantCentimes > $avis->resteAPayer()) {
            throw new RegleMetierException(\sprintf('Le montant dépasse le reste à payer (%s).', Argent::format($avis->resteAPayer(), $avis->getDevise())));
        }
        $p = new Paiement($avis, $date, $montantCentimes, $moyen, $reference, $commentaire, $par);
        $this->em->persist($p);
        $avis->getPaiements()->add($p);
        $this->recalculerStatut($avis, $aujourdhui);
        $this->em->flush();

        return $p;
    }

    public function annulerPaiement(Paiement $p, string $motif, \DateTimeImmutable $aujourdhui): void
    {
        if (trim($motif) === '') {
            throw new RegleMetierException('Le motif d\'annulation est obligatoire.');
        }
        if ($p->isAnnule()) {
            throw new RegleMetierException('Ce paiement est déjà annulé.');
        }
        if ($p->getRepartition() !== null) {
            throw new RegleMetierException('Ce paiement a déjà été réparti aux ayants droit : il ne peut plus être annulé.');
        }
        $p->annuler(trim($motif));
        $this->recalculerStatut($p->getAvis(), $aujourdhui);
        $this->em->flush();
    }

    // ───────────────────────────────────────── statut et pénalités

    /**
     * Montant payé, pénalités et statut. Pénalités : principal restant × taux mensuel × mois de retard entamés,
     * plafonnées à un pourcentage du montant de l'avis ; elles ne diminuent jamais et sont figées une fois l'avis soldé.
     */
    public function recalculerStatut(AvisRedevance $avis, \DateTimeImmutable $aujourdhui): void
    {
        if (\in_array($avis->getStatut(), [AvisRedevance::A_EMETTRE, AvisRedevance::ANNULE], true)) {
            return;
        }
        $paye = 0;
        foreach ($avis->getPaiements() as $p) {
            if (!$p->isAnnule()) {
                $paye += $p->montant();
            }
        }
        $penalites = $avis->penalites();
        $echeance = $avis->getDateEcheance();
        $solde = $paye >= $avis->montantTotal() + $penalites;
        if (!$solde && $echeance !== null && $aujourdhui > $echeance) {
            $principal = max(0, $avis->montantTotal() - $paye);
            $calculees = Argent::arrondiUnite((int) round($principal * $this->reglages->penaliteTauxMensuelPct() / 100 * self::moisEntames($echeance, $aujourdhui)));
            $plafond = Argent::arrondiUnite((int) round($avis->montantTotal() * $this->reglages->penalitePlafondPct() / 100));
            $penalites = max($penalites, min($calculees, $plafond));
        }
        $avis->definirPaiementsEtPenalites($paye, $penalites);

        $reste = $avis->resteAPayer();
        $avis->setStatut(match (true) {
            $reste === 0 => AvisRedevance::PAYE,
            $echeance !== null && $aujourdhui > $echeance => AvisRedevance::EN_RETARD,
            $paye > 0 => AvisRedevance::PAYE_PARTIELLEMENT,
            default => AvisRedevance::EMIS,
        });
    }

    /** Recalcule statuts et pénalités de tous les avis en cours (tâche quotidienne). @return int avis passés en retard */
    public function relancer(\DateTimeImmutable $aujourdhui): int
    {
        $enRetard = 0;
        $avis = $this->em->getRepository(AvisRedevance::class)->findBy(['statut' => AvisRedevance::ENCAISSABLES]);
        foreach ($avis as $a) {
            $avant = $a->getStatut();
            $this->recalculerStatut($a, $aujourdhui);
            if ($avant !== AvisRedevance::EN_RETARD && $a->getStatut() === AvisRedevance::EN_RETARD) {
                ++$enRetard;
            }
        }
        $this->em->flush();

        return $enRetard;
    }

    /** Mois de retard entamés après l'échéance (1 dès le lendemain de l'échéance). */
    public static function moisEntames(\DateTimeImmutable $echeance, \DateTimeImmutable $aujourdhui): int
    {
        $n = 0;
        while ($echeance->modify("+$n months") < $aujourdhui) {
            ++$n;
        }

        return $n;
    }
}
