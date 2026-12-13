<?php

declare(strict_types=1);

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\Filter\DateFilter;
use ApiPlatform\Doctrine\Orm\Filter\SearchFilter;
use ApiPlatform\Metadata\ApiFilter;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use App\Redevance\Argent;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\SerializedName;

/**
 * Paiement reçu sur un avis. Jamais supprimé : un paiement erroné est annulé (admin, avec motif).
 * Enregistrement : POST /api/avis/{id}/paiements (agent) ; annulation : POST /api/paiements/{id}/annuler (admin).
 */
#[ORM\Entity]
#[ORM\Index(name: 'idx_paiement_date', columns: ['date_paiement'])]
#[ApiResource(
    operations: [new GetCollection(), new Get()],
    normalizationContext: ['groups' => ['paiement:read']],
    security: "is_granted('ROLE_AGENT')",
    order: ['datePaiement' => 'DESC', 'id' => 'DESC'],
    paginationClientItemsPerPage: true,
)]
#[ApiFilter(SearchFilter::class, properties: ['avis' => 'exact', 'moyen' => 'exact', 'avis.lieu' => 'exact'])]
#[ApiFilter(DateFilter::class, properties: ['datePaiement'])]
class Paiement
{
    public const MOYENS = ['especes' => 'Espèces', 'mobile_money' => 'Mobile money', 'virement' => 'Virement'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['avis:read', 'paiement:read'])]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'paiements')]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['paiement:read'])]
    private AvisRedevance $avis;

    #[ORM\Column(type: 'date_immutable')]
    #[Groups(['avis:read', 'paiement:read'])]
    private \DateTimeImmutable $datePaiement;

    #[ORM\Column(type: 'bigint')]
    private string $montantCentimes;

    #[ORM\Column(length: 15)]
    #[Groups(['avis:read', 'paiement:read'])]
    private string $moyen;

    /** N° de transaction mobile money, de virement ou de reçu. */
    #[ORM\Column(length: 80, nullable: true)]
    #[Groups(['avis:read', 'paiement:read'])]
    private ?string $reference = null;

    #[ORM\Column(type: 'text', nullable: true)]
    #[Groups(['avis:read', 'paiement:read'])]
    private ?string $commentaire = null;

    #[ORM\Column(length: 180, nullable: true)]
    #[Groups(['avis:read', 'paiement:read'])]
    private ?string $enregistrePar = null;

    #[ORM\Column]
    #[Groups(['avis:read', 'paiement:read'])]
    private bool $annule = false;

    #[ORM\Column(type: 'text', nullable: true)]
    #[Groups(['avis:read', 'paiement:read'])]
    private ?string $motifAnnulation = null;

    /** Répartition validée qui a distribué ce paiement (null = pas encore réparti). */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Repartition $repartition = null;

    #[ORM\Column]
    #[Groups(['avis:read', 'paiement:read'])]
    private \DateTimeImmutable $createdAt;

    public function __construct(AvisRedevance $avis, \DateTimeImmutable $date, int $montantCentimes, string $moyen, ?string $reference, ?string $commentaire, ?string $par)
    {
        $this->avis = $avis;
        $this->datePaiement = $date;
        $this->montantCentimes = (string) $montantCentimes;
        $this->moyen = $moyen;
        $this->reference = $reference === '' ? null : $reference;
        $this->commentaire = $commentaire === '' ? null : $commentaire;
        $this->enregistrePar = $par;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAvis(): AvisRedevance
    {
        return $this->avis;
    }

    public function getDatePaiement(): \DateTimeImmutable
    {
        return $this->datePaiement;
    }

    public function montant(): int
    {
        return (int) $this->montantCentimes;
    }

    #[Groups(['avis:read', 'paiement:read'])]
    #[SerializedName('montant')]
    public function getMontantUnites(): float
    {
        return Argent::enUnites($this->montant()) ?? 0.0;
    }

    public function getMoyen(): string
    {
        return $this->moyen;
    }

    public function getReference(): ?string
    {
        return $this->reference;
    }

    public function getCommentaire(): ?string
    {
        return $this->commentaire;
    }

    public function getEnregistrePar(): ?string
    {
        return $this->enregistrePar;
    }

    public function isAnnule(): bool
    {
        return $this->annule;
    }

    public function getMotifAnnulation(): ?string
    {
        return $this->motifAnnulation;
    }

    public function annuler(string $motif): void
    {
        $this->annule = true;
        $this->motifAnnulation = $motif;
    }

    public function getRepartition(): ?Repartition
    {
        return $this->repartition;
    }

    public function setRepartition(?Repartition $r): void
    {
        $this->repartition = $r;
    }

    #[Groups(['avis:read', 'paiement:read'])]
    public function isReparti(): bool
    {
        return $this->repartition !== null;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
