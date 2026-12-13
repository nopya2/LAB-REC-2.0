<?php

declare(strict_types=1);

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\Filter\BooleanFilter;
use ApiPlatform\Metadata\ApiFilter;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use App\Redevance\Periode;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Un barème de redevance : identité stable (code, nom) et historique de versions.
 * Tout ce qui sert au calcul (mode, montants, tranches, coefficients, types d'établissement) est dans
 * BaremeVersion et ne change jamais : une modification crée une nouvelle version.
 *
 * Création : POST /api/baremes ; nouvelle version : POST /api/baremes/{id}/versions (BaremeController).
 */
#[ORM\Entity]
#[UniqueEntity('code', message: 'Ce code de barème existe déjà.')]
#[ApiResource(
    operations: [
        new GetCollection(),
        new Get(),
        new Patch(security: "is_granted('ROLE_ADMIN')"),
    ],
    normalizationContext: ['groups' => ['bareme:read']],
    denormalizationContext: ['groups' => ['bareme:write']],
    security: "is_granted('ROLE_AGENT')",
    order: ['nom' => 'ASC'],
    paginationEnabled: false,
)]
#[ApiFilter(BooleanFilter::class, properties: ['actif'])]
class Bareme
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['bareme:read', 'lieu:read', 'avis:read'])]
    private ?int $id = null;

    #[ORM\Column(length: 30, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Regex('/^[A-Z0-9][A-Z0-9_-]{1,29}$/', message: 'Code : majuscules, chiffres, - ou _ (ex. DEBITS-BOISSONS).')]
    #[Groups(['bareme:read', 'lieu:read', 'avis:read'])]
    private string $code = '';

    #[ORM\Column(length: 160)]
    #[Assert\NotBlank(message: 'Le nom est obligatoire.')]
    #[Assert\Length(max: 160)]
    #[Groups(['bareme:read', 'bareme:write', 'lieu:read', 'avis:read'])]
    private string $nom = '';

    #[ORM\Column(type: 'text', nullable: true)]
    #[Groups(['bareme:read', 'bareme:write'])]
    private ?string $description = null;

    /** Un barème inactif n'est plus appliqué (les avis déjà calculés restent inchangés). */
    #[ORM\Column]
    #[Groups(['bareme:read', 'bareme:write'])]
    private bool $actif = true;

    #[ORM\Column]
    #[Groups(['bareme:read'])]
    private \DateTimeImmutable $createdAt;

    /** @var Collection<int, BaremeVersion> */
    #[ORM\OneToMany(targetEntity: BaremeVersion::class, mappedBy: 'bareme', cascade: ['persist'])]
    #[ORM\OrderBy(['numero' => 'DESC'])]
    #[Groups(['bareme:read'])]
    private Collection $versions;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->versions = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function setCode(string $code): static
    {
        $this->code = strtoupper(trim($code));

        return $this;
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

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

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

    /** @return Collection<int, BaremeVersion> (la plus récente d'abord) */
    public function getVersions(): Collection
    {
        return $this->versions;
    }

    public function ajouterVersion(BaremeVersion $v): static
    {
        $this->versions->add($v);

        return $this;
    }

    public function derniereVersion(): ?BaremeVersion
    {
        $max = null;
        foreach ($this->versions as $v) {
            if ($max === null || $v->getNumero() > $max->getNumero()) {
                $max = $v;
            }
        }

        return $max;
    }

    /** La version valable ce jour-là (null si aucune). */
    public function versionAu(\DateTimeInterface $jour): ?BaremeVersion
    {
        foreach ($this->versions as $v) {
            if ($v->estValableLe($jour)) {
                return $v;
            }
        }

        return null;
    }

    /** Version valable aujourd'hui (heure de Libreville), pour l'affichage. */
    #[Groups(['bareme:read'])]
    public function getVersionCourante(): ?BaremeVersion
    {
        return $this->versionAu(new \DateTimeImmutable('now', new \DateTimeZone('Africa/Libreville')));
    }

    /** Date à partir de laquelle une nouvelle version peut commencer : début de la période qui suit la dernière version commencée. */
    public function prochainDebutPossible(\DateTimeImmutable $aujourdhui): \DateTimeImmutable
    {
        $derniere = $this->derniereVersion();
        $periodicite = $derniere?->getPeriodicite() ?? Periode::MENSUELLE;
        $suivante = Periode::contenant($periodicite, $aujourdhui)->suivante()->debut;
        if ($derniere !== null && $derniere->getValidDu() >= $suivante) {
            $suivante = Periode::contenant($periodicite, $derniere->getValidDu())->suivante()->debut;
        }

        return $suivante;
    }
}
