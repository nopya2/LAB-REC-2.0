<?php

declare(strict_types=1);

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\Filter\BooleanFilter;
use ApiPlatform\Doctrine\Orm\Filter\SearchFilter;
use ApiPlatform\Metadata\ApiFilter;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use App\Doctrine\RechercheFilter;
use App\Repository\ReferentielRepository;
use App\State\ReferentielSuppressionProcessor;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Valeur d'une liste gérée par l'administrateur : catégories de lieu, genres musicaux, langues, villes.
 * Les autres tables gardent le code (chaîne) : il ne change jamais après création. Exception : les lieux gardent
 * le nom de la ville (libellé), utilisé tel quel par les statistiques, les exports et les zones des barèmes ;
 * renommer une ville renomme donc aussi celle de ses lieux (VilleRenommeeListener). Une valeur utilisée ne se
 * supprime pas, elle se désactive (elle n'est plus proposée mais reste affichée là où elle sert).
 */
#[ORM\Entity(repositoryClass: ReferentielRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_referentiel_type_code', columns: ['type', 'code'])]
#[UniqueEntity(fields: ['type', 'code'], message: 'Ce code existe déjà dans cette liste.')]
#[ApiResource(
    operations: [
        new GetCollection(uriTemplate: '/referentiels'),
        new Get(uriTemplate: '/referentiels/{id}'),
        new Post(
            uriTemplate: '/referentiels',
            security: "is_granted('ROLE_ADMIN')",
            denormalizationContext: ['groups' => ['referentiel:write', 'referentiel:creation']],
        ),
        new Patch(uriTemplate: '/referentiels/{id}', security: "is_granted('ROLE_ADMIN')"),
        new Delete(uriTemplate: '/referentiels/{id}', security: "is_granted('ROLE_ADMIN')", processor: ReferentielSuppressionProcessor::class),
    ],
    normalizationContext: ['groups' => ['referentiel:read']],
    denormalizationContext: ['groups' => ['referentiel:write']],
    security: "is_granted('ROLE_AGENT')",
    order: ['type' => 'ASC', 'ordre' => 'ASC', 'libelle' => 'ASC'],
    paginationEnabled: false,
)]
#[ApiFilter(SearchFilter::class, properties: ['type' => 'exact'])]
#[ApiFilter(RechercheFilter::class, properties: ['libelle', 'code'])]
#[ApiFilter(BooleanFilter::class, properties: ['actif'])]
class Referentiel
{
    public const CATEGORIE_LIEU = 'categorie_lieu';
    public const GENRE_MUSICAL = 'genre_musical';
    public const LANGUE = 'langue';
    public const VILLE = 'ville';
    public const TYPES = [self::CATEGORIE_LIEU, self::GENRE_MUSICAL, self::LANGUE, self::VILLE];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['referentiel:read'])]
    private ?int $id = null;

    #[ORM\Column(length: 30)]
    #[Assert\Choice(choices: self::TYPES, message: 'Liste inconnue.')]
    #[Groups(['referentiel:read', 'referentiel:creation'])]
    private string $type = '';

    /** Code stocké par les autres tables : immuable après création. */
    #[ORM\Column(length: 20)]
    #[Assert\NotBlank(message: 'Le code est obligatoire.')]
    #[Assert\Regex(pattern: '/^[A-Za-z0-9_-]{1,20}$/', message: 'Code : 20 caractères au plus, lettres sans accent, chiffres, « _ » ou « - ».')]
    #[Groups(['referentiel:read', 'referentiel:creation'])]
    private string $code = '';

    #[ORM\Column(length: 120)]
    #[Assert\NotBlank(message: 'Le libellé est obligatoire.')]
    #[Assert\Length(max: 120)]
    #[Groups(['referentiel:read', 'referentiel:write'])]
    private string $libelle = '';

    #[ORM\Column(type: 'text', nullable: true)]
    #[Assert\Length(max: 2000)]
    #[Groups(['referentiel:read', 'referentiel:write'])]
    private ?string $description = null;

    #[ORM\Column]
    #[Assert\Range(min: 0, max: 9999)]
    #[Groups(['referentiel:read', 'referentiel:write'])]
    private int $ordre = 0;

    #[ORM\Column]
    #[Groups(['referentiel:read', 'referentiel:write'])]
    private bool $actif = true;

    public function __construct(string $type = '', string $code = '', string $libelle = '', int $ordre = 0)
    {
        $this->type = $type;
        $this->code = $code;
        $this->libelle = $libelle;
        $this->ordre = $ordre;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function setType(string $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function setCode(string $code): static
    {
        $this->code = trim($code);

        return $this;
    }

    public function getLibelle(): string
    {
        return $this->libelle;
    }

    public function setLibelle(string $libelle): static
    {
        $this->libelle = trim($libelle);

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description === null || trim($description) === '' ? null : trim($description);

        return $this;
    }

    public function getOrdre(): int
    {
        return $this->ordre;
    }

    public function setOrdre(int $ordre): static
    {
        $this->ordre = $ordre;

        return $this;
    }

    public function isActif(): bool
    {
        return $this->actif;
    }

    public function setActif(bool $actif): static
    {
        $this->actif = $actif;

        return $this;
    }
}
