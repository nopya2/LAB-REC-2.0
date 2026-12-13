<?php

declare(strict_types=1);

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\Filter\DateFilter;
use ApiPlatform\Doctrine\Orm\Filter\OrderFilter;
use ApiPlatform\Doctrine\Orm\Filter\RangeFilter;
use ApiPlatform\Doctrine\Orm\Filter\SearchFilter;
use ApiPlatform\Metadata\ApiFilter;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use App\Repository\DiffusionRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * Une diffusion = une oeuvre jouée une fois dans un lieu, de « debut » à « fin ».
 * Elle regroupe toutes les détections consécutives du même titre au même endroit
 * (voir App\Comptage\DiffusionCounter). C'est l'unité de comptage pour les droits.
 */
#[ORM\Entity(repositoryClass: DiffusionRepository::class)]
#[ORM\Index(name: 'idx_diffusion_lieu_oeuvre_fin', columns: ['lieu_id', 'oeuvre_id', 'fin'])]
#[ORM\Index(name: 'idx_diffusion_debut', columns: ['debut'])]
#[ApiResource(
    operations: [new GetCollection(), new Get()],
    normalizationContext: ['groups' => ['diffusion:read']],
    security: "is_granted('ROLE_AGENT')",
    order: ['debut' => 'DESC'],
    paginationClientItemsPerPage: true,
)]
#[ApiFilter(SearchFilter::class, properties: [
    'oeuvre' => 'exact', 'lieu' => 'exact', 'appareil' => 'exact',
    'lieu.type' => 'exact', 'lieu.ville' => 'ipartial', 'oeuvre.artiste' => 'ipartial',
    'oeuvre.origine' => 'exact', 'oeuvre.genre' => 'exact', 'oeuvre.langue' => 'exact',
])]
#[ApiFilter(DateFilter::class, properties: ['debut'])]
#[ApiFilter(RangeFilter::class, properties: ['scoreConfiance', 'nbDetections', 'dureeSecondes'])]
#[ApiFilter(OrderFilter::class, properties: ['debut', 'scoreConfiance', 'nbDetections', 'dureeSecondes', 'oeuvre.titre', 'lieu.nom'])]
class Diffusion
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['diffusion:read'])]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[Groups(['diffusion:read'])]
    private Oeuvre $oeuvre;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[Groups(['diffusion:read'])]
    private Lieu $lieu;

    /** Premier appareil ayant détecté la diffusion. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    #[Groups(['diffusion:read'])]
    private ?Appareil $appareil;

    #[ORM\Column]
    #[Groups(['diffusion:read'])]
    private \DateTimeImmutable $debut;

    #[ORM\Column]
    #[Groups(['diffusion:read'])]
    private \DateTimeImmutable $fin;

    /** fin − debut, stockée pour pouvoir la sommer en SQL. */
    #[ORM\Column]
    #[Groups(['diffusion:read'])]
    private int $dureeSecondes = 0;

    /** Meilleure confiance (0..1) parmi les détections. */
    #[ORM\Column]
    #[Groups(['diffusion:read'])]
    private float $scoreConfiance = 0.0;

    /** Meilleur nombre de hashes alignés parmi les détections. */
    #[ORM\Column]
    #[Groups(['diffusion:read'])]
    private int $scoreMax = 0;

    #[ORM\Column]
    #[Groups(['diffusion:read'])]
    private int $nbDetections = 0;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(Oeuvre $oeuvre, Lieu $lieu, ?Appareil $appareil, \DateTimeImmutable $debut, \DateTimeImmutable $fin)
    {
        $this->oeuvre = $oeuvre;
        $this->lieu = $lieu;
        $this->appareil = $appareil;
        $this->debut = $debut;
        $this->fin = $fin;
        $this->recalculerDuree();
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOeuvre(): Oeuvre
    {
        return $this->oeuvre;
    }

    public function getLieu(): Lieu
    {
        return $this->lieu;
    }

    public function getAppareil(): ?Appareil
    {
        return $this->appareil;
    }

    public function getDebut(): \DateTimeImmutable
    {
        return $this->debut;
    }

    public function getFin(): \DateTimeImmutable
    {
        return $this->fin;
    }

    public function getDureeSecondes(): int
    {
        return $this->dureeSecondes;
    }

    private function recalculerDuree(): void
    {
        $this->dureeSecondes = $this->fin->getTimestamp() - $this->debut->getTimestamp();
    }

    public function getScoreConfiance(): float
    {
        return $this->scoreConfiance;
    }

    public function getScoreMax(): int
    {
        return $this->scoreMax;
    }

    public function getNbDetections(): int
    {
        return $this->nbDetections;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /** Étend la diffusion avec une détection [debut, fin]. */
    public function absorber(\DateTimeImmutable $debut, \DateTimeImmutable $fin, int $score, float $confiance): void
    {
        if ($debut < $this->debut) {
            $this->debut = $debut;
        }
        if ($fin > $this->fin) {
            $this->fin = $fin;
        }
        $this->scoreMax = max($this->scoreMax, $score);
        $this->scoreConfiance = max($this->scoreConfiance, $confiance);
        ++$this->nbDetections;
        $this->recalculerDuree();
    }

    /** Absorbe une autre diffusion du même titre au même lieu (détection tardive qui les relie). */
    public function fusionner(self $autre): void
    {
        if ($autre->debut < $this->debut) {
            $this->debut = $autre->debut;
            $this->appareil = $autre->appareil ?? $this->appareil;
        }
        if ($autre->fin > $this->fin) {
            $this->fin = $autre->fin;
        }
        $this->scoreMax = max($this->scoreMax, $autre->scoreMax);
        $this->scoreConfiance = max($this->scoreConfiance, $autre->scoreConfiance);
        $this->nbDetections += $autre->nbDetections;
        $this->recalculerDuree();
    }
}
