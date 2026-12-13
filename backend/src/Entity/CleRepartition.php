<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * Clé de répartition : part (en %) d'un ayant droit, dans un rôle, sur une œuvre.
 * Les clés d'une œuvre s'enregistrent ensemble (PUT /api/oeuvres/{id}/cles) et totalisent exactement 100 %.
 * Stockée en centièmes de point (50,00 % → 5000) : pas d'erreur d'arrondi sur le total.
 */
#[ORM\Entity]
#[ORM\Table(name: 'oeuvre_ayant_droit')]
#[ORM\UniqueConstraint(name: 'uniq_cle_oeuvre_ayant_role', columns: ['oeuvre_id', 'ayant_droit_id', 'role'])]
class CleRepartition
{
    public const TOTAL = 10000;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'cles')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Oeuvre $oeuvre;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['cle:read'])]
    private AyantDroit $ayantDroit;

    #[ORM\Column(length: 12)]
    #[Groups(['cle:read'])]
    private string $role;

    #[ORM\Column]
    private int $partCentiemes;

    public function __construct(Oeuvre $oeuvre, AyantDroit $ayantDroit, string $role, int $partCentiemes)
    {
        $this->oeuvre = $oeuvre;
        $this->ayantDroit = $ayantDroit;
        $this->role = $role;
        $this->partCentiemes = $partCentiemes;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOeuvre(): Oeuvre
    {
        return $this->oeuvre;
    }

    public function getAyantDroit(): AyantDroit
    {
        return $this->ayantDroit;
    }

    public function getRole(): string
    {
        return $this->role;
    }

    public function getPartCentiemes(): int
    {
        return $this->partCentiemes;
    }

    public function setPartCentiemes(int $part): void
    {
        $this->partCentiemes = $part;
    }

    /** Part en pourcentage (50.0). */
    #[Groups(['cle:read'])]
    public function getPart(): float
    {
        return $this->partCentiemes / 100;
    }
}
