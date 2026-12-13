<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\DetectionRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Journal brut de chaque fenêtre analysée (reconnue ou non) : piste d'audit
 * qui justifie chaque Diffusion en cas de contestation, et base du taux de reconnaissance.
 */
#[ORM\Entity(repositoryClass: DetectionRepository::class)]
#[ORM\Index(name: 'idx_detection_capture', columns: ['capture_le'])]
#[ORM\UniqueConstraint(name: 'uniq_detection_appareil_capture', columns: ['appareil_id', 'capture_le'])]
class Detection
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'bigint')]
    private ?string $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Diffusion $diffusion = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Oeuvre $oeuvre;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Lieu $lieu;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Appareil $appareil;

    #[ORM\Column]
    private \DateTimeImmutable $captureLe;

    #[ORM\Column]
    private float $dureeCapture;

    #[ORM\Column(nullable: true)]
    private ?float $decalageSecondes;

    #[ORM\Column]
    private int $score;

    #[ORM\Column]
    private float $confiance;

    #[ORM\Column]
    private int $nbHashes;

    #[ORM\Column(nullable: true)]
    private ?float $latitude;

    #[ORM\Column(nullable: true)]
    private ?float $longitude;

    #[ORM\Column]
    private \DateTimeImmutable $recuLe;

    public function __construct(
        Lieu $lieu,
        Appareil $appareil,
        \DateTimeImmutable $captureLe,
        float $dureeCapture,
        ?Oeuvre $oeuvre,
        int $score,
        float $confiance,
        ?float $decalageSecondes,
        int $nbHashes,
        ?float $latitude,
        ?float $longitude,
    ) {
        $this->lieu = $lieu;
        $this->appareil = $appareil;
        $this->captureLe = $captureLe;
        $this->dureeCapture = $dureeCapture;
        $this->oeuvre = $oeuvre;
        $this->score = $score;
        $this->confiance = $confiance;
        $this->decalageSecondes = $decalageSecondes;
        $this->nbHashes = $nbHashes;
        $this->latitude = $latitude;
        $this->longitude = $longitude;
        $this->recuLe = new \DateTimeImmutable();
    }

    public function getId(): ?string
    {
        return $this->id;
    }

    public function getDiffusion(): ?Diffusion
    {
        return $this->diffusion;
    }

    public function setDiffusion(?Diffusion $diffusion): void
    {
        $this->diffusion = $diffusion;
    }

    public function getOeuvre(): ?Oeuvre
    {
        return $this->oeuvre;
    }

    public function getLieu(): Lieu
    {
        return $this->lieu;
    }

    public function getAppareil(): Appareil
    {
        return $this->appareil;
    }

    public function getCaptureLe(): \DateTimeImmutable
    {
        return $this->captureLe;
    }

    public function getDureeCapture(): float
    {
        return $this->dureeCapture;
    }

    public function getDecalageSecondes(): ?float
    {
        return $this->decalageSecondes;
    }

    public function getScore(): int
    {
        return $this->score;
    }

    public function getConfiance(): float
    {
        return $this->confiance;
    }

    public function getNbHashes(): int
    {
        return $this->nbHashes;
    }

    public function getLatitude(): ?float
    {
        return $this->latitude;
    }

    public function getLongitude(): ?float
    {
        return $this->longitude;
    }

    public function getRecuLe(): \DateTimeImmutable
    {
        return $this->recuLe;
    }
}
