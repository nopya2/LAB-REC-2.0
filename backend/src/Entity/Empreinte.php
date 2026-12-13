<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\EmpreinteRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Un hash d'empreinte d'une oeuvre et sa position (trame de l'ancre, pas de 256 échantillons à 11 025 Hz).
 *
 * Table volumineuse (≈ 110 lignes par seconde de musique) : elle n'est pas exposée par l'API
 * et est alimentée en masse (COPY) par App\Indexation\Indexer. L'index couvrant
 * (hash, oeuvre_id, decalage) permet au vote de se faire par simple parcours d'index.
 */
#[ORM\Entity(repositoryClass: EmpreinteRepository::class)]
#[ORM\Table(name: 'empreinte')]
#[ORM\Index(name: 'idx_empreinte_hash', columns: ['hash', 'oeuvre_id', 'decalage'])]
class Empreinte
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'bigint')]
    private ?string $id = null;

    #[ORM\Column]
    private int $hash;

    /** « offset » est un mot réservé SQL : la colonne s'appelle « decalage ». */
    #[ORM\Column(name: 'decalage')]
    private int $offset;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Oeuvre $oeuvre;

    public function __construct(Oeuvre $oeuvre, int $hash, int $offset)
    {
        $this->oeuvre = $oeuvre;
        $this->hash = $hash;
        $this->offset = $offset;
    }

    public function getId(): ?string
    {
        return $this->id;
    }

    public function getHash(): int
    {
        return $this->hash;
    }

    public function getOffset(): int
    {
        return $this->offset;
    }

    public function getOeuvre(): Oeuvre
    {
        return $this->oeuvre;
    }
}
