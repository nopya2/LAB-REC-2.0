<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Une part d'une répartition : montant attribué à un ayant droit (dans un rôle) pour une œuvre, issu d'un avis.
 * ayantDroit null = compte d'attente (clés incomplètes, ou aucune diffusion connue si l'œuvre est aussi null).
 *
 * Origine : « lieu » (diffusions du lieu payeur), « pot_commun » (lieu sans diffusion comptée : diffusions de tous
 * les lieux sur la période), « reprise » (montant du compte d'attente reversé une fois les clés complétées ; une
 * ligne négative solde alors l'attente de l'œuvre).
 */
#[ORM\Entity]
#[ORM\Index(name: 'idx_repartition_ligne_ayant', columns: ['ayant_droit_id'])]
#[ORM\Index(name: 'idx_repartition_ligne_oeuvre', columns: ['oeuvre_id'])]
class RepartitionLigne
{
    public const LIEU = 'lieu';
    public const POT_COMMUN = 'pot_commun';
    public const REPRISE = 'reprise';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'bigint')]
    private ?string $id = null;

    #[ORM\ManyToOne(inversedBy: 'lignes')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Repartition $repartition;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?AvisRedevance $avis;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Oeuvre $oeuvre;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?AyantDroit $ayantDroit;

    #[ORM\Column(length: 12, nullable: true)]
    private ?string $role;

    #[ORM\Column(length: 10)]
    private string $origine;

    /** Diffusions de l'œuvre retenues pour le prorata. */
    #[ORM\Column]
    private int $nbDiffusions;

    /** Clé appliquée (centièmes de point), null pour le compte d'attente. */
    #[ORM\Column(nullable: true)]
    private ?int $partCentiemes;

    #[ORM\Column(type: 'bigint')]
    private string $montantCentimes;

    public function __construct(Repartition $repartition, ?AvisRedevance $avis, ?Oeuvre $oeuvre, ?AyantDroit $ayantDroit, ?string $role, string $origine, int $nbDiffusions, ?int $partCentiemes, int $montantCentimes)
    {
        $this->repartition = $repartition;
        $this->avis = $avis;
        $this->oeuvre = $oeuvre;
        $this->ayantDroit = $ayantDroit;
        $this->role = $role;
        $this->origine = $origine;
        $this->nbDiffusions = $nbDiffusions;
        $this->partCentiemes = $partCentiemes;
        $this->montantCentimes = (string) $montantCentimes;
    }

    public function getRepartition(): Repartition
    {
        return $this->repartition;
    }

    public function getAvis(): ?AvisRedevance
    {
        return $this->avis;
    }

    public function getOeuvre(): ?Oeuvre
    {
        return $this->oeuvre;
    }

    public function getAyantDroit(): ?AyantDroit
    {
        return $this->ayantDroit;
    }

    public function getRole(): ?string
    {
        return $this->role;
    }

    public function getOrigine(): string
    {
        return $this->origine;
    }

    public function getNbDiffusions(): int
    {
        return $this->nbDiffusions;
    }

    public function getPartCentiemes(): ?int
    {
        return $this->partCentiemes;
    }

    public function montant(): int
    {
        return (int) $this->montantCentimes;
    }
}
