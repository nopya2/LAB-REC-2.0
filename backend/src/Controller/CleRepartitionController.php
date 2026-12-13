<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\AyantDroit;
use App\Entity\CleRepartition;
use App\Entity\Oeuvre;
use App\Redevance\RegleMetierException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Clés de répartition d'une œuvre entre ses ayants droit : la liste complète est remplacée d'un bloc (total = 100 %). */
final class CleRepartitionController extends AbstractController
{
    use LectureRequete;

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    #[Route('/api/oeuvres/{id}/cles', name: 'oeuvre_cles_lire', methods: ['GET'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_AGENT')]
    public function lire(Oeuvre $oeuvre): JsonResponse
    {
        return $this->json($this->vue($oeuvre));
    }

    /** Corps : {cles: [{ayantDroit: id, role, part (en %, 2 décimales)}]}. Une liste vide efface les clés. */
    #[Route('/api/oeuvres/{id}/cles', name: 'oeuvre_cles_modifier', methods: ['PUT'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_ADMIN')]
    public function modifier(Oeuvre $oeuvre, Request $r): JsonResponse
    {
        $lignes = $this->corps($r)['cles'] ?? null;
        if (!\is_array($lignes)) {
            throw new RegleMetierException('Corps attendu : {"cles": [{"ayantDroit": 1, "role": "auteur", "part": 50}]}.');
        }
        $nouvelles = [];
        $total = 0;
        foreach (array_values($lignes) as $i => $l) {
            $n = $i + 1;
            $ayant = $this->em->find(AyantDroit::class, (int) ($l['ayantDroit'] ?? 0)) ?? throw new RegleMetierException("Ligne $n : ayant droit introuvable.");
            $role = (string) ($l['role'] ?? '');
            if (!\in_array($role, Oeuvre::ROLES_AYANT_DROIT, true)) {
                throw new RegleMetierException("Ligne $n : rôle inconnu.");
            }
            if (!is_numeric($l['part'] ?? null) || (float) $l['part'] <= 0) {
                throw new RegleMetierException("Ligne $n : la part doit être un pourcentage positif.");
            }
            $part = (int) round((float) $l['part'] * 100);
            $cle = $ayant->getId().'|'.$role;
            if (isset($nouvelles[$cle])) {
                throw new RegleMetierException(\sprintf('Ligne %d : %s figure deux fois comme %s.', $n, $ayant->getNom(), $role));
            }
            $nouvelles[$cle] = [$ayant, $role, $part];
            $total += $part;
        }
        if ($nouvelles !== [] && $total !== CleRepartition::TOTAL) {
            throw new RegleMetierException(\sprintf('Le total des parts doit faire exactement 100 %% (actuellement %s %%).', rtrim(rtrim(number_format($total / 100, 2, ',', ''), '0'), ',')));
        }

        // Mise à jour en place (les lignes inchangées gardent leur identifiant, le journal ne trace que les écarts).
        foreach ($oeuvre->getCles()->toArray() as $existante) {
            $cle = $existante->getAyantDroit()->getId().'|'.$existante->getRole();
            if (isset($nouvelles[$cle])) {
                $existante->setPartCentiemes($nouvelles[$cle][2]);
                unset($nouvelles[$cle]);
            } else {
                $oeuvre->getCles()->removeElement($existante);
            }
        }
        $this->em->flush();
        foreach ($nouvelles as [$ayant, $role, $part]) {
            $oeuvre->getCles()->add(new CleRepartition($oeuvre, $ayant, $role, $part));
        }
        $this->em->flush();

        return $this->json($this->vue($oeuvre));
    }

    /** @return array<string, mixed> */
    private function vue(Oeuvre $o): array
    {
        return [
            'oeuvre' => ['id' => $o->getId(), 'titre' => $o->getTitre(), 'artiste' => $o->getArtiste(), 'isrc' => $o->getIsrc()],
            'cles' => array_map(static fn (CleRepartition $c) => [
                'id' => $c->getId(),
                'ayantDroit' => ['id' => $c->getAyantDroit()->getId(), 'nom' => $c->getAyantDroit()->getNom(), 'nature' => $c->getAyantDroit()->getNature()],
                'role' => $c->getRole(),
                'part' => $c->getPart(),
            ], $o->getCles()->toArray()),
            'total' => $o->totalClesCentiemes() / 100,
            'complet' => $o->isClesCompletes(),
            'roles' => Oeuvre::ROLES_AYANT_DROIT,
        ];
    }
}
