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
use App\Repository\AppareilRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Un téléphone d'écoute. Il est créé automatiquement à sa première requête /api/match
 * (identifiant = UUID généré par l'appli) ; l'admin peut le renommer, l'affecter à un lieu
 * ou le désactiver (ses requêtes sont alors refusées).
 */
#[ORM\Entity(repositoryClass: AppareilRepository::class)]
#[UniqueEntity('identifiant')]
#[ApiResource(
    operations: [
        new GetCollection(),
        new Get(),
        new Post(security: "is_granted('ROLE_ADMIN')"),
        new Patch(security: "is_granted('ROLE_ADMIN')"),
        new Delete(security: "is_granted('ROLE_ADMIN')"),
    ],
    normalizationContext: ['groups' => ['appareil:read']],
    denormalizationContext: ['groups' => ['appareil:write']],
    security: "is_granted('ROLE_AGENT')",
    order: ['dernierContact' => 'DESC'],
)]
#[ApiFilter(SearchFilter::class, properties: ['identifiant' => 'exact', 'nom' => 'ipartial', 'lieu' => 'exact'])]
#[ApiFilter(BooleanFilter::class, properties: ['actif'])]
#[ApiFilter(OrderFilter::class, properties: ['nom', 'dernierContact'])]
class Appareil
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['appareil:read', 'diffusion:read'])]
    private ?int $id = null;

    #[ORM\Column(length: 64, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 64)]
    #[Groups(['appareil:read', 'appareil:write', 'diffusion:read'])]
    private string $identifiant = '';

    #[ORM\Column(length: 120, nullable: true)]
    #[Groups(['appareil:read', 'appareil:write', 'diffusion:read'])]
    private ?string $nom = null;

    #[ORM\Column(length: 120, nullable: true)]
    #[Groups(['appareil:read'])]
    private ?string $modele = null;

    #[ORM\Column(length: 20, nullable: true)]
    #[Groups(['appareil:read'])]
    private ?string $versionAppli = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    #[Groups(['appareil:read', 'appareil:write'])]
    private ?Lieu $lieu = null;

    #[ORM\Column]
    #[Groups(['appareil:read', 'appareil:write'])]
    private bool $actif = true;

    #[ORM\Column(nullable: true)]
    #[Groups(['appareil:read'])]
    private ?\DateTimeImmutable $dernierContact = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['appareil:read'])]
    private ?float $derniereLatitude = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['appareil:read'])]
    private ?float $derniereLongitude = null;

    #[ORM\Column]
    #[Groups(['appareil:read'])]
    private \DateTimeImmutable $createdAt;

    public function __construct(string $identifiant = '')
    {
        $this->identifiant = $identifiant;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getIdentifiant(): string
    {
        return $this->identifiant;
    }

    public function setIdentifiant(string $identifiant): static
    {
        $this->identifiant = $identifiant;

        return $this;
    }

    public function getNom(): ?string
    {
        return $this->nom;
    }

    public function setNom(?string $nom): static
    {
        $this->nom = $nom;

        return $this;
    }

    public function getModele(): ?string
    {
        return $this->modele;
    }

    public function setModele(?string $modele): static
    {
        $this->modele = $modele;

        return $this;
    }

    public function getVersionAppli(): ?string
    {
        return $this->versionAppli;
    }

    public function setVersionAppli(?string $versionAppli): static
    {
        $this->versionAppli = $versionAppli;

        return $this;
    }

    public function getLieu(): ?Lieu
    {
        return $this->lieu;
    }

    public function setLieu(?Lieu $lieu): static
    {
        $this->lieu = $lieu;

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

    public function getDernierContact(): ?\DateTimeImmutable
    {
        return $this->dernierContact;
    }

    public function getDerniereLatitude(): ?float
    {
        return $this->derniereLatitude;
    }

    public function getDerniereLongitude(): ?float
    {
        return $this->derniereLongitude;
    }

    public function signalerContact(\DateTimeImmutable $quand, ?float $lat, ?float $lng): static
    {
        if ($this->dernierContact === null || $quand > $this->dernierContact) {
            $this->dernierContact = $quand;
        }
        if ($lat !== null && $lng !== null) {
            $this->derniereLatitude = $lat;
            $this->derniereLongitude = $lng;
        }

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
