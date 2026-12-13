<?php

declare(strict_types=1);

namespace App\Entity;

use App\Redevance\Argent;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\SerializedName;

/**
 * Tranche d'un barème « selon des critères ».
 *  - critères numériques (surface_m2, nb_places) : s'applique si borneMin ≤ valeur ≤ borneMax (borneMax null = sans limite) ;
 *  - critères textuels (zone, categorie) : s'applique si la valeur du lieu est égale (zone = quartier ou ville).
 * Une tranche apporte un montant (ajouté à la base) et/ou un coefficient (qui multiplie la base).
 */
#[ORM\Entity]
class TrancheBareme
{
    public const SURFACE = 'surface_m2';
    public const PLACES = 'nb_places';
    public const ZONE = 'zone';
    public const CATEGORIE = 'categorie';
    public const CRITERES = [self::SURFACE, self::PLACES, self::ZONE, self::CATEGORIE];
    public const NUMERIQUES = [self::SURFACE, self::PLACES];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['bareme:read'])]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'tranches')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private BaremeVersion $version;

    #[ORM\Column(length: 12)]
    #[Groups(['bareme:read'])]
    private string $critere;

    #[ORM\Column(nullable: true)]
    #[Groups(['bareme:read'])]
    private ?float $borneMin = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['bareme:read'])]
    private ?float $borneMax = null;

    #[ORM\Column(length: 120, nullable: true)]
    #[Groups(['bareme:read'])]
    private ?string $valeur = null;

    #[ORM\Column(type: 'bigint', nullable: true)]
    private ?string $montantCentimes = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['bareme:read'])]
    private ?float $coefficient = null;

    public function __construct(BaremeVersion $version, string $critere)
    {
        $this->version = $version;
        $this->critere = $critere;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCritere(): string
    {
        return $this->critere;
    }

    public function getBorneMin(): ?float
    {
        return $this->borneMin;
    }

    public function getBorneMax(): ?float
    {
        return $this->borneMax;
    }

    public function getValeur(): ?string
    {
        return $this->valeur;
    }

    public function montant(): ?int
    {
        return $this->montantCentimes === null ? null : (int) $this->montantCentimes;
    }

    #[Groups(['bareme:read'])]
    #[SerializedName('montant')]
    public function getMontantUnites(): ?float
    {
        return Argent::enUnites($this->montant());
    }

    public function getCoefficient(): ?float
    {
        return $this->coefficient;
    }

    public function definir(?float $borneMin, ?float $borneMax, ?string $valeur, ?int $montantCentimes, ?float $coefficient): static
    {
        $this->borneMin = $borneMin;
        $this->borneMax = $borneMax;
        $this->valeur = $valeur === null || trim($valeur) === '' ? null : trim($valeur);
        $this->montantCentimes = $montantCentimes === null ? null : (string) $montantCentimes;
        $this->coefficient = $coefficient;

        return $this;
    }

    public function estNumerique(): bool
    {
        return \in_array($this->critere, self::NUMERIQUES, true);
    }

    /** La tranche correspond-elle à cette valeur du lieu ? */
    public function correspond(int|float|string|null $valeurLieu): bool
    {
        if ($valeurLieu === null || $valeurLieu === '') {
            return false;
        }
        if ($this->estNumerique()) {
            $v = (float) $valeurLieu;

            return ($this->borneMin === null || $v >= $this->borneMin) && ($this->borneMax === null || $v <= $this->borneMax);
        }

        return $this->valeur !== null && mb_strtolower(trim((string) $valeurLieu)) === mb_strtolower($this->valeur);
    }

    /** « 31 à 80 m² », « plus de 150 places », « zone Nzeng-Ayong », « catégorie A ». */
    public function libelle(): string
    {
        $unite = $this->critere === self::SURFACE ? ' m²' : ' places';

        return match (true) {
            $this->critere === self::ZONE => 'zone '.$this->valeur,
            $this->critere === self::CATEGORIE => 'catégorie '.$this->valeur,
            $this->borneMax === null => 'à partir de '.self::nombre($this->borneMin ?? 0).$unite,
            $this->borneMin === null || $this->borneMin <= 0 => 'jusqu\'à '.self::nombre($this->borneMax).$unite,
            default => self::nombre($this->borneMin).' à '.self::nombre($this->borneMax).$unite,
        };
    }

    private static function nombre(float $v): string
    {
        return floor($v) == $v ? number_format($v, 0, ',', "\u{202F}") : number_format($v, 1, ',', "\u{202F}");
    }
}
