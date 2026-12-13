<?php

declare(strict_types=1);

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use App\Redevance\Argent;
use App\Redevance\Periode;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\SerializedName;

/**
 * Une version de barème : immuable une fois créée. Valable du 1er jour d'une période (validDu) jusqu'à la
 * veille de la version suivante (validAu, null = sans fin). Les avis gardent la version qui les a calculés.
 *
 * Calcul de la base selon le mode :
 *  - forfait   : montantForfait ;
 *  - criteres  : somme des montants des tranches correspondant au lieu, multipliée par leurs coefficients ;
 *  - diffusion : nbDiffusions × montantParDiffusion ;
 *  - mixte     : forfaitMinimum + max(0, nbDiffusions − seuilDiffusions) × montantParDiffusion.
 * Puis total = base × (1 + Σ majorations − Σ réductions), jamais négatif, arrondi au franc.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_bareme_version_numero', columns: ['bareme_id', 'numero'])]
#[ApiResource(
    operations: [new Get()],
    normalizationContext: ['groups' => ['bareme:read']],
    security: "is_granted('ROLE_AGENT')",
)]
class BaremeVersion
{
    public const FORFAIT = 'forfait';
    public const CRITERES = 'criteres';
    public const DIFFUSION = 'diffusion';
    public const MIXTE = 'mixte';
    public const MODES = [self::FORFAIT, self::CRITERES, self::DIFFUSION, self::MIXTE];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['bareme:read', 'avis:read'])]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'versions')]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['avis:read'])]
    private Bareme $bareme;

    #[ORM\Column]
    #[Groups(['bareme:read', 'avis:read'])]
    private int $numero = 1;

    #[ORM\Column(type: 'date_immutable')]
    #[Groups(['bareme:read', 'avis:read'])]
    private \DateTimeImmutable $validDu;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    #[Groups(['bareme:read', 'avis:read'])]
    private ?\DateTimeImmutable $validAu = null;

    /** @var list<string> types de Lieu couverts (Lieu::TYPES) */
    #[ORM\Column(type: 'json')]
    #[Groups(['bareme:read'])]
    private array $typesEtablissement = [];

    #[ORM\Column(length: 12)]
    #[Groups(['bareme:read', 'avis:read'])]
    private string $modeCalcul = self::FORFAIT;

    #[ORM\Column(length: 3)]
    #[Groups(['bareme:read', 'avis:read'])]
    private string $devise = 'XAF';

    #[ORM\Column(length: 14)]
    #[Groups(['bareme:read', 'avis:read'])]
    private string $periodicite = Periode::MENSUELLE;

    #[ORM\Column(type: 'bigint', nullable: true)]
    private ?string $montantForfaitCentimes = null;

    #[ORM\Column(type: 'bigint', nullable: true)]
    private ?string $montantParDiffusionCentimes = null;

    #[ORM\Column(type: 'bigint', nullable: true)]
    private ?string $forfaitMinimumCentimes = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['bareme:read'])]
    private ?int $seuilDiffusions = null;

    #[ORM\Column(type: 'text', nullable: true)]
    #[Groups(['bareme:read'])]
    private ?string $commentaire = null;

    #[ORM\Column(length: 180, nullable: true)]
    #[Groups(['bareme:read'])]
    private ?string $creePar = null;

    #[ORM\Column]
    #[Groups(['bareme:read'])]
    private \DateTimeImmutable $createdAt;

    /** @var Collection<int, TrancheBareme> */
    #[ORM\OneToMany(targetEntity: TrancheBareme::class, mappedBy: 'version', cascade: ['persist'])]
    #[ORM\OrderBy(['critere' => 'ASC', 'borneMin' => 'ASC', 'id' => 'ASC'])]
    #[Groups(['bareme:read'])]
    private Collection $tranches;

    /** @var Collection<int, CoefficientBareme> */
    #[ORM\OneToMany(targetEntity: CoefficientBareme::class, mappedBy: 'version', cascade: ['persist'])]
    #[ORM\OrderBy(['sens' => 'ASC', 'id' => 'ASC'])]
    #[Groups(['bareme:read'])]
    private Collection $coefficients;

    public function __construct(Bareme $bareme, int $numero, \DateTimeImmutable $validDu)
    {
        $this->bareme = $bareme;
        $this->numero = $numero;
        $this->validDu = $validDu;
        $this->createdAt = new \DateTimeImmutable();
        $this->tranches = new ArrayCollection();
        $this->coefficients = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getBareme(): Bareme
    {
        return $this->bareme;
    }

    public function getNumero(): int
    {
        return $this->numero;
    }

    public function getValidDu(): \DateTimeImmutable
    {
        return $this->validDu;
    }

    public function getValidAu(): ?\DateTimeImmutable
    {
        return $this->validAu;
    }

    /** Seule modification permise : clore la version la veille de la suivante. */
    public function cloreLe(\DateTimeImmutable $dernierJour): void
    {
        $this->validAu = $dernierJour;
    }

    public function estValableLe(\DateTimeInterface $jour): bool
    {
        $j = $jour->format('Y-m-d');

        return $j >= $this->validDu->format('Y-m-d') && ($this->validAu === null || $j <= $this->validAu->format('Y-m-d'));
    }

    /** @return list<string> */
    public function getTypesEtablissement(): array
    {
        return $this->typesEtablissement;
    }

    /** @param list<string> $types */
    public function setTypesEtablissement(array $types): static
    {
        $this->typesEtablissement = array_values(array_unique($types));

        return $this;
    }

    public function getModeCalcul(): string
    {
        return $this->modeCalcul;
    }

    public function setModeCalcul(string $mode): static
    {
        $this->modeCalcul = $mode;

        return $this;
    }

    public function getDevise(): string
    {
        return $this->devise;
    }

    public function setDevise(string $devise): static
    {
        $this->devise = strtoupper($devise);

        return $this;
    }

    public function getPeriodicite(): string
    {
        return $this->periodicite;
    }

    public function setPeriodicite(string $periodicite): static
    {
        $this->periodicite = $periodicite;

        return $this;
    }

    public function montantForfait(): ?int
    {
        return self::entier($this->montantForfaitCentimes);
    }

    public function montantParDiffusion(): ?int
    {
        return self::entier($this->montantParDiffusionCentimes);
    }

    public function forfaitMinimum(): ?int
    {
        return self::entier($this->forfaitMinimumCentimes);
    }

    /** @param ?int $centimes */
    public function definirMontants(?int $forfait, ?int $parDiffusion, ?int $forfaitMinimum, ?int $seuilDiffusions): static
    {
        $this->montantForfaitCentimes = $forfait === null ? null : (string) $forfait;
        $this->montantParDiffusionCentimes = $parDiffusion === null ? null : (string) $parDiffusion;
        $this->forfaitMinimumCentimes = $forfaitMinimum === null ? null : (string) $forfaitMinimum;
        $this->seuilDiffusions = $seuilDiffusions;

        return $this;
    }

    #[Groups(['bareme:read'])]
    #[SerializedName('montantForfait')]
    public function getMontantForfaitUnites(): ?float
    {
        return Argent::enUnites($this->montantForfait());
    }

    #[Groups(['bareme:read'])]
    #[SerializedName('montantParDiffusion')]
    public function getMontantParDiffusionUnites(): ?float
    {
        return Argent::enUnites($this->montantParDiffusion());
    }

    #[Groups(['bareme:read'])]
    #[SerializedName('forfaitMinimum')]
    public function getForfaitMinimumUnites(): ?float
    {
        return Argent::enUnites($this->forfaitMinimum());
    }

    public function getSeuilDiffusions(): ?int
    {
        return $this->seuilDiffusions;
    }

    public function getCommentaire(): ?string
    {
        return $this->commentaire;
    }

    public function setCommentaire(?string $commentaire): static
    {
        $this->commentaire = $commentaire;

        return $this;
    }

    public function getCreePar(): ?string
    {
        return $this->creePar;
    }

    public function setCreePar(?string $creePar): static
    {
        $this->creePar = $creePar;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /** @return Collection<int, TrancheBareme> */
    public function getTranches(): Collection
    {
        return $this->tranches;
    }

    public function ajouterTranche(TrancheBareme $t): static
    {
        $this->tranches->add($t);

        return $this;
    }

    /** @return Collection<int, CoefficientBareme> */
    public function getCoefficients(): Collection
    {
        return $this->coefficients;
    }

    public function ajouterCoefficient(CoefficientBareme $c): static
    {
        $this->coefficients->add($c);

        return $this;
    }

    #[Groups(['bareme:read', 'avis:read'])]
    public function getLibelle(): string
    {
        return \sprintf('%s — v%d', $this->bareme->getNom(), $this->numero);
    }

    private static function entier(?string $v): ?int
    {
        return $v === null ? null : (int) $v;
    }
}
