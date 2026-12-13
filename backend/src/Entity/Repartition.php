<?php

declare(strict_types=1);

namespace App\Entity;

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
 * Répartition des paiements encaissés sur une période d'encaissement : frais de gestion déduits, puis partage
 * entre les œuvres (au prorata des diffusions comptées dans le lieu payeur) et entre leurs ayants droit (clés).
 * Brouillon recalculable ; une fois validée, ses paiements sont marqués « répartis » et ne seront plus redistribués.
 */
#[ORM\Entity]
#[ApiResource(
    operations: [new GetCollection(), new Get()],
    normalizationContext: ['groups' => ['repartition:read']],
    security: "is_granted('ROLE_AGENT')",
    order: ['encaisseDu' => 'DESC', 'id' => 'DESC'],
    paginationEnabled: false,
)]
class Repartition
{
    public const BROUILLON = 'brouillon';
    public const VALIDEE = 'validee';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['repartition:read'])]
    private ?int $id = null;

    #[ORM\Column(type: 'date_immutable')]
    #[Groups(['repartition:read'])]
    private \DateTimeImmutable $encaisseDu;

    #[ORM\Column(type: 'date_immutable')]
    #[Groups(['repartition:read'])]
    private \DateTimeImmutable $encaisseAu;

    #[ORM\Column(length: 10)]
    #[Groups(['repartition:read'])]
    private string $statut = self::BROUILLON;

    #[ORM\Column]
    #[Groups(['repartition:read'])]
    private int $nbPaiements = 0;

    #[ORM\Column(type: 'bigint')]
    private string $montantCollecteCentimes = '0';

    #[ORM\Column]
    #[Groups(['repartition:read'])]
    private float $fraisGestionPct = 0.0;

    #[ORM\Column(type: 'bigint')]
    private string $fraisGestionCentimes = '0';

    #[ORM\Column(type: 'bigint')]
    private string $montantNetCentimes = '0';

    /** Part restée au compte d'attente (œuvres sans clés complètes, aucune diffusion connue). */
    #[ORM\Column(type: 'bigint')]
    private string $montantAttenteCentimes = '0';

    /** Montant du compte d'attente reversé dans cette répartition (clés complétées depuis). */
    #[ORM\Column(type: 'bigint')]
    private string $repriseAttenteCentimes = '0';

    #[ORM\Column(length: 3)]
    #[Groups(['repartition:read'])]
    private string $devise = 'XAF';

    #[ORM\Column(length: 180, nullable: true)]
    #[Groups(['repartition:read'])]
    private ?string $creePar = null;

    #[ORM\Column]
    #[Groups(['repartition:read'])]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    #[Groups(['repartition:read'])]
    private ?\DateTimeImmutable $valideeLe = null;

    /** @var Collection<int, RepartitionLigne> */
    #[ORM\OneToMany(targetEntity: RepartitionLigne::class, mappedBy: 'repartition', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $lignes;

    public function __construct(\DateTimeImmutable $du, \DateTimeImmutable $au, ?string $par)
    {
        $this->encaisseDu = $du;
        $this->encaisseAu = $au;
        $this->creePar = $par;
        $this->createdAt = new \DateTimeImmutable();
        $this->lignes = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEncaisseDu(): \DateTimeImmutable
    {
        return $this->encaisseDu;
    }

    public function getEncaisseAu(): \DateTimeImmutable
    {
        return $this->encaisseAu;
    }

    public function getStatut(): string
    {
        return $this->statut;
    }

    public function getNbPaiements(): int
    {
        return $this->nbPaiements;
    }

    public function getFraisGestionPct(): float
    {
        return $this->fraisGestionPct;
    }

    public function getDevise(): string
    {
        return $this->devise;
    }

    public function getCreePar(): ?string
    {
        return $this->creePar;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getValideeLe(): ?\DateTimeImmutable
    {
        return $this->valideeLe;
    }

    /** @return Collection<int, RepartitionLigne> */
    public function getLignes(): Collection
    {
        return $this->lignes;
    }

    public function ajouterLigne(RepartitionLigne $l): void
    {
        $this->lignes->add($l);
    }

    public function montantCollecte(): int
    {
        return (int) $this->montantCollecteCentimes;
    }

    public function fraisGestion(): int
    {
        return (int) $this->fraisGestionCentimes;
    }

    public function montantNet(): int
    {
        return (int) $this->montantNetCentimes;
    }

    public function montantAttente(): int
    {
        return (int) $this->montantAttenteCentimes;
    }

    public function repriseAttente(): int
    {
        return (int) $this->repriseAttenteCentimes;
    }

    public function definirTotaux(int $nbPaiements, int $collecte, float $fraisPct, int $frais, int $net, int $attente, int $reprise, string $devise): void
    {
        $this->nbPaiements = $nbPaiements;
        $this->montantCollecteCentimes = (string) $collecte;
        $this->fraisGestionPct = $fraisPct;
        $this->fraisGestionCentimes = (string) $frais;
        $this->montantNetCentimes = (string) $net;
        $this->montantAttenteCentimes = (string) $attente;
        $this->repriseAttenteCentimes = (string) $reprise;
        $this->devise = $devise;
    }

    public function valider(): void
    {
        $this->statut = self::VALIDEE;
        $this->valideeLe = new \DateTimeImmutable();
    }

    #[Groups(['repartition:read'])]
    #[SerializedName('montantCollecte')]
    public function getMontantCollecteUnites(): float
    {
        return Argent::enUnites($this->montantCollecte()) ?? 0.0;
    }

    #[Groups(['repartition:read'])]
    #[SerializedName('fraisGestion')]
    public function getFraisGestionUnites(): float
    {
        return Argent::enUnites($this->fraisGestion()) ?? 0.0;
    }

    #[Groups(['repartition:read'])]
    #[SerializedName('montantNet')]
    public function getMontantNetUnites(): float
    {
        return Argent::enUnites($this->montantNet()) ?? 0.0;
    }

    #[Groups(['repartition:read'])]
    #[SerializedName('montantAttente')]
    public function getMontantAttenteUnites(): float
    {
        return Argent::enUnites($this->montantAttente()) ?? 0.0;
    }

    #[Groups(['repartition:read'])]
    #[SerializedName('repriseAttente')]
    public function getRepriseAttenteUnites(): float
    {
        return Argent::enUnites($this->repriseAttente()) ?? 0.0;
    }
}
