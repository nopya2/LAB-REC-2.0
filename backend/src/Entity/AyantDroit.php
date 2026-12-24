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
use App\Doctrine\RechercheFilter;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/** Bénéficiaire des droits : auteur, compositeur, éditeur, interprète, producteur… (personne ou société). */
#[ORM\Entity]
#[ApiResource(
    shortName: 'AyantDroit',
    operations: [
        new GetCollection(uriTemplate: '/ayants_droit'),
        new Get(uriTemplate: '/ayants_droit/{id}'),
        new Post(uriTemplate: '/ayants_droit', security: "is_granted('ROLE_ADMIN')"),
        new Patch(uriTemplate: '/ayants_droit/{id}', security: "is_granted('ROLE_ADMIN')"),
        new Delete(uriTemplate: '/ayants_droit/{id}', security: "is_granted('ROLE_ADMIN')"),
    ],
    normalizationContext: ['groups' => ['ayant:read']],
    denormalizationContext: ['groups' => ['ayant:write']],
    security: "is_granted('ROLE_AGENT')",
    order: ['nom' => 'ASC'],
    paginationClientItemsPerPage: true,
)]
#[ApiFilter(SearchFilter::class, properties: ['nom' => 'ipartial', 'nature' => 'exact'])]
#[ApiFilter(BooleanFilter::class, properties: ['actif'])]
#[ApiFilter(OrderFilter::class, properties: ['nom', 'createdAt'])]
#[ApiFilter(RechercheFilter::class, properties: ['nom', 'codeIpi'])]
class AyantDroit
{
    public const NATURES = ['personne', 'societe'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['ayant:read', 'cle:read', 'repartition:read'])]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'Le nom est obligatoire.')]
    #[Assert\Length(max: 255)]
    #[Groups(['ayant:read', 'ayant:write', 'cle:read', 'repartition:read'])]
    private string $nom = '';

    #[ORM\Column(length: 10)]
    #[Assert\Choice(choices: self::NATURES, message: 'Nature : personne ou société.')]
    #[Groups(['ayant:read', 'ayant:write'])]
    private string $nature = 'personne';

    /** Identifiant international des ayants droit (IPI), facultatif. */
    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\Length(max: 20)]
    #[Groups(['ayant:read', 'ayant:write', 'repartition:read'])]
    private ?string $codeIpi = null;

    #[ORM\Column(length: 40, nullable: true)]
    #[Groups(['ayant:read', 'ayant:write', 'repartition:read'])]
    private ?string $telephone = null;

    #[ORM\Column(length: 180, nullable: true)]
    #[Assert\Email(message: 'E-mail invalide.')]
    #[Groups(['ayant:read', 'ayant:write'])]
    private ?string $email = null;

    #[ORM\Column(length: 40, nullable: true)]
    #[Groups(['ayant:read', 'ayant:write', 'repartition:read'])]
    private ?string $numeroMobileMoney = null;

    #[ORM\Column]
    #[Groups(['ayant:read', 'ayant:write'])]
    private bool $actif = true;

    #[ORM\Column]
    #[Groups(['ayant:read'])]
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

    public function getNature(): string
    {
        return $this->nature;
    }

    public function setNature(string $nature): static
    {
        $this->nature = $nature;

        return $this;
    }

    public function getCodeIpi(): ?string
    {
        return $this->codeIpi;
    }

    public function setCodeIpi(?string $codeIpi): static
    {
        $this->codeIpi = $codeIpi === '' ? null : $codeIpi;

        return $this;
    }

    public function getTelephone(): ?string
    {
        return $this->telephone;
    }

    public function setTelephone(?string $telephone): static
    {
        $this->telephone = $telephone === '' ? null : $telephone;

        return $this;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(?string $email): static
    {
        $this->email = $email === '' ? null : $email;

        return $this;
    }

    public function getNumeroMobileMoney(): ?string
    {
        return $this->numeroMobileMoney;
    }

    public function setNumeroMobileMoney(?string $numero): static
    {
        $this->numeroMobileMoney = $numero === '' ? null : $numero;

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

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
