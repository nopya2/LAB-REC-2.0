<?php

declare(strict_types=1);

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\Filter\DateFilter;
use ApiPlatform\Doctrine\Orm\Filter\OrderFilter;
use ApiPlatform\Doctrine\Orm\Filter\SearchFilter;
use ApiPlatform\Metadata\ApiFilter;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use App\Redevance\Argent;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\SerializedName;

/**
 * Avis de redevance d'un lieu pour une période. Tout ce qui a servi au calcul y est figé (version du barème,
 * caractéristiques du lieu, nombre de diffusions, détail ligne par ligne) : il n'est jamais recalculé après émission.
 *
 * Cycle : a_emettre → emis → paye_partiellement → paye ; en_retard si l'échéance est passée et qu'il reste dû ;
 * annule (admin, avec motif). Actions : AvisController.
 */
#[ORM\Entity]
#[ORM\Table(name: 'avis_redevance')]
#[ORM\UniqueConstraint(name: 'uniq_avis_lieu_periode', columns: ['lieu_id', 'periode_debut'])]
#[ORM\Index(name: 'idx_avis_statut', columns: ['statut'])]
#[ApiResource(
    shortName: 'Avis',
    operations: [
        new GetCollection(uriTemplate: '/avis'),
        new Get(uriTemplate: '/avis/{id}'),
    ],
    normalizationContext: ['groups' => ['avis:read']],
    security: "is_granted('ROLE_AGENT')",
    order: ['periodeDebut' => 'DESC', 'id' => 'DESC'],
    paginationClientItemsPerPage: true,
)]
#[ApiFilter(SearchFilter::class, properties: ['statut' => 'exact', 'lieu' => 'exact', 'lieu.ville' => 'ipartial', 'lieu.type' => 'exact', 'numero' => 'ipartial'])]
#[ApiFilter(DateFilter::class, properties: ['periodeDebut', 'dateEcheance'])]
#[ApiFilter(OrderFilter::class, properties: ['periodeDebut', 'numero', 'dateEcheance', 'montantTotalCentimes'])]
class AvisRedevance
{
    public const A_EMETTRE = 'a_emettre';
    public const EMIS = 'emis';
    public const PAYE_PARTIELLEMENT = 'paye_partiellement';
    public const PAYE = 'paye';
    public const EN_RETARD = 'en_retard';
    public const ANNULE = 'annule';
    public const STATUTS = [self::A_EMETTRE, self::EMIS, self::PAYE_PARTIELLEMENT, self::PAYE, self::EN_RETARD, self::ANNULE];
    /** Statuts où un paiement peut être enregistré. */
    public const ENCAISSABLES = [self::EMIS, self::PAYE_PARTIELLEMENT, self::EN_RETARD];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['avis:read', 'paiement:read'])]
    private ?int $id = null;

    /** LR-2027-00001 : attribué à l'émission, sans trou dans la numérotation. */
    #[ORM\Column(length: 20, unique: true, nullable: true)]
    #[Groups(['avis:read', 'paiement:read'])]
    private ?string $numero = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['avis:read'])]
    private Lieu $lieu;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['avis:read'])]
    private BaremeVersion $baremeVersion;

    #[ORM\Column(length: 14)]
    #[Groups(['avis:read'])]
    private string $periodicite;

    #[ORM\Column(type: 'date_immutable')]
    #[Groups(['avis:read', 'paiement:read'])]
    private \DateTimeImmutable $periodeDebut;

    #[ORM\Column(type: 'date_immutable')]
    #[Groups(['avis:read', 'paiement:read'])]
    private \DateTimeImmutable $periodeFin;

    #[ORM\Column(length: 20)]
    #[Groups(['avis:read', 'paiement:read'])]
    private string $statut = self::A_EMETTRE;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    #[Groups(['avis:read'])]
    private ?\DateTimeImmutable $dateEmission = null;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    #[Groups(['avis:read'])]
    private ?\DateTimeImmutable $dateEcheance = null;

    #[ORM\Column]
    #[Groups(['avis:read'])]
    private int $nbDiffusions = 0;

    #[ORM\Column(type: 'bigint')]
    private string $montantBaseCentimes = '0';

    #[ORM\Column(type: 'bigint')]
    private string $montantTotalCentimes = '0';

    #[ORM\Column(type: 'bigint')]
    private string $penalitesCentimes = '0';

    #[ORM\Column(type: 'bigint')]
    private string $montantPayeCentimes = '0';

    #[ORM\Column(length: 3)]
    #[Groups(['avis:read'])]
    private string $devise = 'XAF';

    /** @var list<array{libelle:string,detail:string,montant:float}> lignes du calcul, en unités de la devise */
    #[ORM\Column(type: 'json')]
    #[Groups(['avis:read'])]
    private array $detail = [];

    /** @var array<string, mixed> caractéristiques du lieu au moment du calcul */
    #[ORM\Column(type: 'json')]
    #[Groups(['avis:read'])]
    private array $lieuSnapshot = [];

    #[ORM\Column(type: 'text', nullable: true)]
    #[Groups(['avis:read'])]
    private ?string $motifAnnulation = null;

    #[ORM\Column(length: 180, nullable: true)]
    #[Groups(['avis:read'])]
    private ?string $emisPar = null;

    #[ORM\Column]
    #[Groups(['avis:read'])]
    private \DateTimeImmutable $calculeLe;

    #[ORM\Column]
    #[Groups(['avis:read'])]
    private \DateTimeImmutable $createdAt;

    /** @var Collection<int, Paiement> */
    #[ORM\OneToMany(targetEntity: Paiement::class, mappedBy: 'avis')]
    #[ORM\OrderBy(['datePaiement' => 'ASC', 'id' => 'ASC'])]
    #[Groups(['avis:read'])]
    private Collection $paiements;

    public function __construct(Lieu $lieu, BaremeVersion $version, \DateTimeImmutable $debut, \DateTimeImmutable $fin, string $periodicite)
    {
        $this->lieu = $lieu;
        $this->baremeVersion = $version;
        $this->periodeDebut = $debut;
        $this->periodeFin = $fin;
        $this->periodicite = $periodicite;
        $this->createdAt = new \DateTimeImmutable();
        $this->calculeLe = $this->createdAt;
        $this->paiements = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNumero(): ?string
    {
        return $this->numero;
    }

    public function getLieu(): Lieu
    {
        return $this->lieu;
    }

    public function getBaremeVersion(): BaremeVersion
    {
        return $this->baremeVersion;
    }

    public function getPeriodicite(): string
    {
        return $this->periodicite;
    }

    public function getPeriodeDebut(): \DateTimeImmutable
    {
        return $this->periodeDebut;
    }

    public function getPeriodeFin(): \DateTimeImmutable
    {
        return $this->periodeFin;
    }

    public function getStatut(): string
    {
        return $this->statut;
    }

    public function setStatut(string $statut): static
    {
        $this->statut = $statut;

        return $this;
    }

    public function getDateEmission(): ?\DateTimeImmutable
    {
        return $this->dateEmission;
    }

    public function getDateEcheance(): ?\DateTimeImmutable
    {
        return $this->dateEcheance;
    }

    public function getNbDiffusions(): int
    {
        return $this->nbDiffusions;
    }

    public function getDevise(): string
    {
        return $this->devise;
    }

    /** @return list<array{libelle:string,detail:string,montant:float}> */
    public function getDetail(): array
    {
        return $this->detail;
    }

    /** @return array<string, mixed> */
    public function getLieuSnapshot(): array
    {
        return $this->lieuSnapshot;
    }

    public function getMotifAnnulation(): ?string
    {
        return $this->motifAnnulation;
    }

    public function getEmisPar(): ?string
    {
        return $this->emisPar;
    }

    public function getCalculeLe(): \DateTimeImmutable
    {
        return $this->calculeLe;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /** @return Collection<int, Paiement> */
    public function getPaiements(): Collection
    {
        return $this->paiements;
    }

    // ── Montants (centimes) ──

    public function montantBase(): int
    {
        return (int) $this->montantBaseCentimes;
    }

    public function montantTotal(): int
    {
        return (int) $this->montantTotalCentimes;
    }

    public function penalites(): int
    {
        return (int) $this->penalitesCentimes;
    }

    public function montantPaye(): int
    {
        return (int) $this->montantPayeCentimes;
    }

    /** Montant dû hors pénalités, encore impayé (les paiements soldent d'abord le principal). */
    public function principalRestant(): int
    {
        return max(0, $this->montantTotal() - $this->montantPaye());
    }

    /** Reste à payer, pénalités comprises. */
    public function resteAPayer(): int
    {
        return $this->statut === self::ANNULE ? 0 : max(0, $this->montantTotal() + $this->penalites() - $this->montantPaye());
    }

    #[Groups(['avis:read'])]
    #[SerializedName('montantBase')]
    public function getMontantBaseUnites(): float
    {
        return Argent::enUnites($this->montantBase()) ?? 0.0;
    }

    #[Groups(['avis:read', 'paiement:read'])]
    #[SerializedName('montantTotal')]
    public function getMontantTotalUnites(): float
    {
        return Argent::enUnites($this->montantTotal()) ?? 0.0;
    }

    #[Groups(['avis:read'])]
    #[SerializedName('penalites')]
    public function getPenalitesUnites(): float
    {
        return Argent::enUnites($this->penalites()) ?? 0.0;
    }

    #[Groups(['avis:read'])]
    #[SerializedName('montantPaye')]
    public function getMontantPayeUnites(): float
    {
        return Argent::enUnites($this->montantPaye()) ?? 0.0;
    }

    #[Groups(['avis:read', 'paiement:read'])]
    #[SerializedName('resteAPayer')]
    public function getResteAPayerUnites(): float
    {
        return Argent::enUnites($this->resteAPayer()) ?? 0.0;
    }

    #[Groups(['avis:read'])]
    public function getLieuNom(): string
    {
        return (string) ($this->lieuSnapshot['nom'] ?? $this->lieu->getNom());
    }

    // ── Transitions (appelées par les services Redevance) ──

    /**
     * @param list<array{libelle:string,detail:string,montant:float}> $detail
     * @param array<string, mixed>                                      $lieuSnapshot
     */
    public function enregistrerCalcul(BaremeVersion $version, int $nbDiffusions, int $baseCentimes, int $totalCentimes, string $devise, array $detail, array $lieuSnapshot): void
    {
        if ($this->statut !== self::A_EMETTRE) {
            throw new \LogicException('Un avis émis n\'est jamais recalculé.');
        }
        $this->baremeVersion = $version;
        $this->nbDiffusions = $nbDiffusions;
        $this->montantBaseCentimes = (string) $baseCentimes;
        $this->montantTotalCentimes = (string) $totalCentimes;
        $this->devise = $devise;
        $this->detail = $detail;
        $this->lieuSnapshot = $lieuSnapshot;
        $this->calculeLe = new \DateTimeImmutable();
    }

    public function emettre(string $numero, \DateTimeImmutable $dateEmission, \DateTimeImmutable $dateEcheance, ?string $par): void
    {
        if ($this->statut !== self::A_EMETTRE) {
            throw new \LogicException('Cet avis est déjà émis.');
        }
        $this->numero = $numero;
        $this->dateEmission = $dateEmission;
        $this->dateEcheance = $dateEcheance;
        $this->emisPar = $par;
        $this->statut = self::EMIS;
    }

    public function annuler(string $motif): void
    {
        $this->statut = self::ANNULE;
        $this->motifAnnulation = $motif;
    }

    public function definirPaiementsEtPenalites(int $payeCentimes, int $penalitesCentimes): void
    {
        $this->montantPayeCentimes = (string) $payeCentimes;
        $this->penalitesCentimes = (string) $penalitesCentimes;
    }
}
