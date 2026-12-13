<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * Majoration ou réduction (en %) appliquée à la base si le lieu remplit la condition.
 * Les taux s'additionnent : total = base × (1 + Σ majorations − Σ réductions).
 */
#[ORM\Entity]
class CoefficientBareme
{
    public const MAJORATION = 'majoration';
    public const REDUCTION = 'reduction';
    public const SENS = [self::MAJORATION, self::REDUCTION];

    /** Conditions évaluées sur les caractéristiques du lieu ; « surface_max » utilise $seuil (m²). */
    public const CONDITIONS = [
        'musique_live' => 'musique live',
        'soirees' => 'soirées',
        'ouverture_nuit' => 'ouverture de nuit',
        'saisonnier' => 'établissement saisonnier',
        'surface_max' => 'petite surface',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['bareme:read'])]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'coefficients')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private BaremeVersion $version;

    #[ORM\Column(length: 120)]
    #[Groups(['bareme:read'])]
    private string $libelle;

    #[ORM\Column(length: 10)]
    #[Groups(['bareme:read'])]
    private string $sens;

    #[ORM\Column]
    #[Groups(['bareme:read'])]
    private float $tauxPct;

    #[ORM\Column(length: 20)]
    #[Groups(['bareme:read'])]
    private string $condition;

    #[ORM\Column(nullable: true)]
    #[Groups(['bareme:read'])]
    private ?float $seuil = null;

    public function __construct(BaremeVersion $version, string $libelle, string $sens, float $tauxPct, string $condition, ?float $seuil = null)
    {
        $this->version = $version;
        $this->libelle = trim($libelle);
        $this->sens = $sens;
        $this->tauxPct = $tauxPct;
        $this->condition = $condition;
        $this->seuil = $seuil;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getLibelle(): string
    {
        return $this->libelle;
    }

    public function getSens(): string
    {
        return $this->sens;
    }

    public function getTauxPct(): float
    {
        return $this->tauxPct;
    }

    public function getCondition(): string
    {
        return $this->condition;
    }

    public function getSeuil(): ?float
    {
        return $this->seuil;
    }

    /** Taux signé : +25 pour une majoration de 25 %, −30 pour une réduction de 30 %. */
    public function tauxSigne(): float
    {
        return $this->sens === self::REDUCTION ? -$this->tauxPct : $this->tauxPct;
    }

    /** @param array<string, mixed> $lieu caractéristiques du lieu (Lieu::caracteristiques()) */
    public function sApplique(array $lieu): bool
    {
        return match ($this->condition) {
            'musique_live' => (bool) ($lieu['musiqueLive'] ?? false),
            'soirees' => (bool) ($lieu['soirees'] ?? false),
            'ouverture_nuit' => (bool) ($lieu['ouvertureNuit'] ?? false),
            'saisonnier' => (bool) ($lieu['saisonnier'] ?? false),
            'surface_max' => isset($lieu['surfaceM2']) && $this->seuil !== null && $lieu['surfaceM2'] <= $this->seuil,
            default => false,
        };
    }
}
