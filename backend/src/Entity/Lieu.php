<?php

declare(strict_types=1);

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\Filter\BooleanFilter;
use ApiPlatform\Doctrine\Orm\Filter\OrderFilter;
use ApiPlatform\Doctrine\Orm\Filter\SearchFilter;
use ApiPlatform\Metadata\ApiFilter;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use App\Repository\LieuRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/** Un établissement qui diffuse de la musique : bar, snack-bar, maquis, restaurant, boîte de nuit… */
#[ORM\Entity(repositoryClass: LieuRepository::class)]
#[ApiResource(
    operations: [
        new GetCollection(uriTemplate: '/lieux'),
        new Get(uriTemplate: '/lieux/{id}'),
        new Post(uriTemplate: '/lieux'),
        new Patch(uriTemplate: '/lieux/{id}'),
        new Delete(uriTemplate: '/lieux/{id}', security: "is_granted('ROLE_ADMIN')"),
    ],
    normalizationContext: ['groups' => ['lieu:read']],
    denormalizationContext: ['groups' => ['lieu:write']],
    security: "is_granted('ROLE_AGENT')",
    order: ['nom' => 'ASC'],
    paginationClientItemsPerPage: true,
)]
#[ApiFilter(SearchFilter::class, properties: ['nom' => 'ipartial', 'ville' => 'ipartial', 'type' => 'exact'])]
#[ApiFilter(BooleanFilter::class, properties: ['actif'])]
#[ApiFilter(OrderFilter::class, properties: ['nom', 'ville', 'type', 'createdAt'])]
class Lieu
{
    public const TYPES = ['bar', 'snack_bar', 'maquis', 'restaurant', 'boite_de_nuit', 'hotel', 'commerce', 'autre'];

    /** Catégorie de l'établissement (standing), utilisée par les barèmes « selon des critères ». */
    public const CATEGORIES = ['A', 'B', 'C'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['lieu:read', 'diffusion:read', 'appareil:read', 'avis:read'])]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'Le nom est obligatoire.')]
    #[Groups(['lieu:read', 'lieu:write', 'diffusion:read', 'appareil:read', 'avis:read'])]
    private string $nom = '';

    #[ORM\Column(length: 30)]
    #[Assert\Choice(choices: self::TYPES, message: 'Type de lieu inconnu.')]
    #[Groups(['lieu:read', 'lieu:write', 'diffusion:read', 'avis:read'])]
    private string $type = 'bar';

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['lieu:read', 'lieu:write'])]
    private ?string $adresse = null;

    #[ORM\Column(length: 120, nullable: true)]
    #[Groups(['lieu:read', 'lieu:write', 'diffusion:read', 'avis:read'])]
    private ?string $ville = null;

    #[ORM\Column(nullable: true)]
    #[Assert\Range(min: -90, max: 90)]
    #[Groups(['lieu:read', 'lieu:write'])]
    private ?float $latitude = null;

    #[ORM\Column(nullable: true)]
    #[Assert\Range(min: -180, max: 180)]
    #[Groups(['lieu:read', 'lieu:write'])]
    private ?float $longitude = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['lieu:read', 'lieu:write'])]
    private ?string $exploitantNom = null;

    #[ORM\Column(length: 40, nullable: true)]
    #[Groups(['lieu:read', 'lieu:write'])]
    private ?string $exploitantTelephone = null;

    #[ORM\Column]
    #[Groups(['lieu:read', 'lieu:write'])]
    private bool $actif = true;

    // ── Caractéristiques servant au calcul des redevances (copiées dans chaque avis au moment du calcul). ──

    #[ORM\Column(length: 120, nullable: true)]
    #[Assert\Length(max: 120)]
    #[Groups(['lieu:read', 'lieu:write'])]
    private ?string $quartier = null;

    #[ORM\Column(length: 1, nullable: true)]
    #[Assert\Choice(choices: self::CATEGORIES, message: 'Catégorie : A, B ou C.')]
    #[Groups(['lieu:read', 'lieu:write'])]
    private ?string $categorie = null;

    #[ORM\Column(nullable: true)]
    #[Assert\Range(min: 1, max: 100000)]
    #[Groups(['lieu:read', 'lieu:write'])]
    private ?int $surfaceM2 = null;

    #[ORM\Column(nullable: true)]
    #[Assert\Range(min: 1, max: 100000)]
    #[Groups(['lieu:read', 'lieu:write'])]
    private ?int $nbPlaces = null;

    #[ORM\Column(options: ['default' => false])]
    #[Groups(['lieu:read', 'lieu:write'])]
    private bool $musiqueLive = false;

    #[ORM\Column(options: ['default' => false])]
    #[Groups(['lieu:read', 'lieu:write'])]
    private bool $soirees = false;

    #[ORM\Column(options: ['default' => false])]
    #[Groups(['lieu:read', 'lieu:write'])]
    private bool $ouvertureNuit = false;

    #[ORM\Column(options: ['default' => false])]
    #[Groups(['lieu:read', 'lieu:write'])]
    private bool $saisonnier = false;

    /** Barème forcé pour ce lieu ; sinon, le barème en vigueur pour son type d'établissement. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    #[Groups(['lieu:read', 'lieu:write'])]
    private ?Bareme $baremeImpose = null;

    #[ORM\Column]
    #[Groups(['lieu:read'])]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNom(): string
    {
        return $this->nom;
    }

    public function setNom(string $nom): static
    {
        $this->nom = trim($nom);

        return $this;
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

    public function getAdresse(): ?string
    {
        return $this->adresse;
    }

    public function setAdresse(?string $adresse): static
    {
        $this->adresse = $adresse;

        return $this;
    }

    public function getVille(): ?string
    {
        return $this->ville;
    }

    public function setVille(?string $ville): static
    {
        $this->ville = $ville;

        return $this;
    }

    public function getLatitude(): ?float
    {
        return $this->latitude;
    }

    public function setLatitude(?float $latitude): static
    {
        $this->latitude = $latitude;

        return $this;
    }

    public function getLongitude(): ?float
    {
        return $this->longitude;
    }

    public function setLongitude(?float $longitude): static
    {
        $this->longitude = $longitude;

        return $this;
    }

    public function getExploitantNom(): ?string
    {
        return $this->exploitantNom;
    }

    public function setExploitantNom(?string $exploitantNom): static
    {
        $this->exploitantNom = $exploitantNom;

        return $this;
    }

    public function getExploitantTelephone(): ?string
    {
        return $this->exploitantTelephone;
    }

    public function setExploitantTelephone(?string $exploitantTelephone): static
    {
        $this->exploitantTelephone = $exploitantTelephone;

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

    public function getQuartier(): ?string
    {
        return $this->quartier;
    }

    public function setQuartier(?string $quartier): static
    {
        $this->quartier = $quartier === null || trim($quartier) === '' ? null : trim($quartier);

        return $this;
    }

    public function getCategorie(): ?string
    {
        return $this->categorie;
    }

    public function setCategorie(?string $categorie): static
    {
        $this->categorie = $categorie === null || $categorie === '' ? null : strtoupper($categorie);

        return $this;
    }

    public function getSurfaceM2(): ?int
    {
        return $this->surfaceM2;
    }

    public function setSurfaceM2(?int $surfaceM2): static
    {
        $this->surfaceM2 = $surfaceM2;

        return $this;
    }

    public function getNbPlaces(): ?int
    {
        return $this->nbPlaces;
    }

    public function setNbPlaces(?int $nbPlaces): static
    {
        $this->nbPlaces = $nbPlaces;

        return $this;
    }

    public function isMusiqueLive(): bool
    {
        return $this->musiqueLive;
    }

    public function setMusiqueLive(bool $v): static
    {
        $this->musiqueLive = $v;

        return $this;
    }

    public function isSoirees(): bool
    {
        return $this->soirees;
    }

    public function setSoirees(bool $v): static
    {
        $this->soirees = $v;

        return $this;
    }

    public function isOuvertureNuit(): bool
    {
        return $this->ouvertureNuit;
    }

    public function setOuvertureNuit(bool $v): static
    {
        $this->ouvertureNuit = $v;

        return $this;
    }

    public function isSaisonnier(): bool
    {
        return $this->saisonnier;
    }

    public function setSaisonnier(bool $v): static
    {
        $this->saisonnier = $v;

        return $this;
    }

    public function getBaremeImpose(): ?Bareme
    {
        return $this->baremeImpose;
    }

    public function setBaremeImpose(?Bareme $bareme): static
    {
        $this->baremeImpose = $bareme;

        return $this;
    }

    /**
     * Caractéristiques du lieu telles qu'elles servent au calcul, figées dans chaque avis.
     *
     * @return array<string, mixed>
     */
    public function caracteristiques(): array
    {
        return [
            'nom' => $this->nom, 'type' => $this->type, 'ville' => $this->ville, 'quartier' => $this->quartier,
            'adresse' => $this->adresse, 'exploitant' => $this->exploitantNom, 'telephone' => $this->exploitantTelephone,
            'categorie' => $this->categorie, 'surfaceM2' => $this->surfaceM2, 'nbPlaces' => $this->nbPlaces,
            'musiqueLive' => $this->musiqueLive, 'soirees' => $this->soirees, 'ouvertureNuit' => $this->ouvertureNuit, 'saisonnier' => $this->saisonnier,
        ];
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
