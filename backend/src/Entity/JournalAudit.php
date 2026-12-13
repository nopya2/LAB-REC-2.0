<?php

declare(strict_types=1);

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\Filter\DateFilter;
use ApiPlatform\Doctrine\Orm\Filter\SearchFilter;
use ApiPlatform\Metadata\ApiFilter;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;

/** Trace d'une création, modification ou suppression d'une donnée métier (écrite par App\Audit\AuditSubscriber). */
#[ORM\Entity]
#[ORM\Index(name: 'idx_journal_entite', columns: ['entite', 'entite_id'])]
#[ORM\Index(name: 'idx_journal_date', columns: ['date'])]
#[ApiResource(
    shortName: 'Journal',
    operations: [new GetCollection(uriTemplate: '/journal')],
    normalizationContext: ['groups' => ['journal:read']],
    security: "is_granted('ROLE_ADMIN')",
    order: ['date' => 'DESC', 'id' => 'DESC'],
    paginationClientItemsPerPage: true,
)]
#[ApiFilter(SearchFilter::class, properties: ['entite' => 'exact', 'entiteId' => 'exact', 'utilisateur' => 'ipartial', 'action' => 'exact'])]
#[ApiFilter(DateFilter::class, properties: ['date'])]
class JournalAudit
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'bigint')]
    #[Groups(['journal:read'])]
    private ?string $id = null;

    #[ORM\Column]
    #[Groups(['journal:read'])]
    private \DateTimeImmutable $date;

    /** E-mail de l'utilisateur, ou « système » pour les commandes et tâches planifiées. */
    #[ORM\Column(length: 180)]
    #[Groups(['journal:read'])]
    private string $utilisateur;

    /** creation, modification ou suppression. */
    #[ORM\Column(length: 12)]
    #[Groups(['journal:read'])]
    private string $action;

    #[ORM\Column(length: 60)]
    #[Groups(['journal:read'])]
    private string $entite;

    #[ORM\Column(length: 40, nullable: true)]
    #[Groups(['journal:read'])]
    private ?string $entiteId;

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['journal:read'])]
    private ?string $libelle;

    /** @var array<string, array{0:mixed,1:mixed}> champ → [avant, après] */
    #[ORM\Column(type: 'json')]
    #[Groups(['journal:read'])]
    private array $changements;

    /** @param array<string, array{0:mixed,1:mixed}> $changements */
    public function __construct(string $utilisateur, string $action, string $entite, ?string $entiteId, ?string $libelle, array $changements)
    {
        $this->date = new \DateTimeImmutable();
        $this->utilisateur = $utilisateur;
        $this->action = $action;
        $this->entite = $entite;
        $this->entiteId = $entiteId;
        $this->libelle = $libelle === null ? null : mb_substr($libelle, 0, 255);
        $this->changements = $changements;
    }

    public function getId(): ?string
    {
        return $this->id;
    }

    public function getDate(): \DateTimeImmutable
    {
        return $this->date;
    }

    public function getUtilisateur(): string
    {
        return $this->utilisateur;
    }

    public function getAction(): string
    {
        return $this->action;
    }

    public function getEntite(): string
    {
        return $this->entite;
    }

    public function getEntiteId(): ?string
    {
        return $this->entiteId;
    }

    public function getLibelle(): ?string
    {
        return $this->libelle;
    }

    /** @return array<string, array{0:mixed,1:mixed}> */
    public function getChangements(): array
    {
        return $this->changements;
    }
}
