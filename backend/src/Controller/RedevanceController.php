<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\AvisRedevance;
use App\Entity\BaremeVersion;
use App\Entity\Lieu;
use App\Redevance\BaremeResolver;
use App\Redevance\CompteurDiffusions;
use App\Redevance\GestionAvis;
use App\Redevance\Periode;
use App\Redevance\RedevanceCalculator;
use App\Redevance\RegleMetierException;
use App\Statistiques\Fuseau;
use App\Surveillance\SurveillanceAppareils;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Simulateur de redevance et redevance d'un lieu (écran du lieu de l'application Android). */
final class RedevanceController extends AbstractController
{
    use LectureRequete;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly BaremeResolver $resolver,
        private readonly CompteurDiffusions $compteur,
        private readonly RedevanceCalculator $calculateur,
        private readonly GestionAvis $avis,
        private readonly Fuseau $fuseau,
        private readonly SurveillanceAppareils $surveillance,
    ) {
    }

    /**
     * Corps : {lieu, date? (AAAA-MM-JJ, défaut aujourd'hui), version? (id), nbDiffusions?, caracteristiques? {surfaceM2, …}}.
     * Les caractéristiques et le nombre de diffusions fournis remplacent ceux du lieu, pour tester une hypothèse.
     */
    #[Route('/api/redevances/simuler', name: 'redevances_simuler', methods: ['POST'])]
    #[IsGranted('ROLE_AGENT')]
    public function simuler(Request $r): JsonResponse
    {
        $c = $this->corps($r);
        $lieu = $this->em->find(Lieu::class, (int) ($c['lieu'] ?? 0)) ?? throw new RegleMetierException('Choisissez un lieu.');
        $jour = $this->jourFacultatif($c['date'] ?? null, 'Date') ?? $this->fuseau->aujourdhui();

        $version = null;
        if (!empty($c['version'])) {
            $version = $this->em->find(BaremeVersion::class, (int) $c['version']) ?? throw new RegleMetierException('Version de barème introuvable.');
            $periode = Periode::contenant($version->getPeriodicite(), $jour);
        } else {
            $res = $this->resolver->resoudre($lieu, $jour);
            if ($res === null) {
                throw new RegleMetierException(\sprintf('Aucun barème actif ne couvre le type « %s » au %s.', $lieu->getType(), $jour->format('d/m/Y')));
            }
            [$version, $periode] = $res;
        }

        $caracteristiques = $lieu->caracteristiques();
        foreach ((array) ($c['caracteristiques'] ?? []) as $cle => $valeur) {
            if (\array_key_exists($cle, $caracteristiques) && !\in_array($cle, ['nom', 'type'], true)) {
                $caracteristiques[$cle] = $valeur === '' ? null : $valeur;
            }
        }
        $compte = $this->compteur->pourLieu((int) $lieu->getId(), $periode);
        $nb = isset($c['nbDiffusions']) && $c['nbDiffusions'] !== '' && $c['nbDiffusions'] !== null ? max(0, (int) $c['nbDiffusions']) : $compte;

        $resultat = $this->calculateur->calculer($version, $caracteristiques, $nb, $periode);

        return $this->json($resultat->versTableau() + [
            'nbDiffusionsComptees' => $compte,
            'periodeEnCours' => $periode->contient($this->fuseau->aujourdhui()),
        ]);
    }

    /**
     * Pour l'application Android (lecture seule) : estimation de la période en cours (diffusions comptées à ce jour)
     * et situation des avis du lieu.
     */
    #[Route('/api/lieux/{id}/redevance', name: 'lieu_redevance', methods: ['GET'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_APPAREIL')]
    public function lieu(Lieu $lieu): JsonResponse
    {
        $impose = $this->surveillance->lieuImpose();
        if ($impose !== null && $impose->getId() !== $lieu->getId()) {
            throw $this->createAccessDeniedException('Ce téléphone ne consulte que la redevance de son lieu.');
        }
        $aujourdhui = $this->fuseau->aujourdhui();
        $estimation = $this->avis->simuler($lieu, $aujourdhui);

        /** @var list<AvisRedevance> $avis */
        $avis = $this->em->getRepository(AvisRedevance::class)->findBy(['lieu' => $lieu], ['periodeDebut' => 'DESC'], 12);
        $resume = static fn (AvisRedevance $a) => [
            'id' => $a->getId(),
            'numero' => $a->getNumero(),
            'periode' => Periode::contenant($a->getPeriodicite(), $a->getPeriodeDebut())->libelle(),
            'statut' => $a->getStatut(),
            'montantTotal' => $a->getMontantTotalUnites(),
            'penalites' => $a->getPenalitesUnites(),
            'montantPaye' => $a->getMontantPayeUnites(),
            'resteAPayer' => $a->getResteAPayerUnites(),
            'dateEcheance' => $a->getDateEcheance()?->format('Y-m-d'),
            'devise' => $a->getDevise(),
        ];
        $visibles = array_values(array_filter($avis, static fn (AvisRedevance $a) => !\in_array($a->getStatut(), [AvisRedevance::A_EMETTRE, AvisRedevance::ANNULE], true)));
        $impayes = array_values(array_filter($visibles, static fn (AvisRedevance $a) => $a->resteAPayer() > 0));

        return $this->json([
            'lieu' => ['id' => $lieu->getId(), 'nom' => $lieu->getNom(), 'type' => $lieu->getType()],
            'estimation' => $estimation === null ? null : [
                'periode' => $estimation->periode->libelle(),
                'debut' => $estimation->periode->debut->format('Y-m-d'),
                'fin' => $estimation->periode->fin->format('Y-m-d'),
                'bareme' => $estimation->version->getLibelle(),
                'modeCalcul' => $estimation->version->getModeCalcul(),
                'nbDiffusions' => $estimation->nbDiffusions,
                'montant' => $estimation->versTableau()['total'],
                'devise' => $estimation->devise(),
                'detail' => $estimation->detail(),
            ],
            'dernierAvis' => $visibles === [] ? null : $resume($visibles[0]),
            'impayes' => array_map($resume, $impayes),
            'totalImpaye' => array_sum(array_map(static fn (AvisRedevance $a) => $a->getResteAPayerUnites(), $impayes)),
        ]);
    }
}
