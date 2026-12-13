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

/**
 * Historique de surveillance d'un appareil : démarrage et arrêt de l'écoute, perte et retour du signal,
 * alertes remontées par le téléphone. Chaque événement est aussi poussé en temps réel au backoffice.
 */
#[ORM\Entity]
#[ORM\Index(columns: ['created_at'])]
#[ApiResource(
    shortName: 'EvenementAppareil',
    operations: [new GetCollection(uriTemplate: '/evenements-appareils')],
    normalizationContext: ['groups' => ['evenement:read']],
    security: "is_granted('ROLE_AGENT')",
    order: ['createdAt' => 'DESC', 'id' => 'DESC'],
    paginationItemsPerPage: 50,
)]
#[ApiFilter(SearchFilter::class, properties: ['appareil' => 'exact', 'type' => 'exact'])]
#[ApiFilter(DateFilter::class, properties: ['createdAt'])]
class EvenementAppareil
{
    public const DEMARRE = 'demarre';
    public const ARRETE = 'arrete';
    public const INACTIF = 'inactif';
    public const RETABLI = 'retabli';
    public const ALERTE = 'alerte';
    public const ALERTE_LEVEE = 'alerte_levee';
    public const ENROLE = 'enrole';
    public const REVOQUE = 'revoque';

    /** Niveau d'affichage dans le backoffice (toast, cloche, notification du navigateur). */
    public const NIVEAUX = [
        self::DEMARRE => 'info',
        self::ARRETE => 'info',
        self::INACTIF => 'erreur',
        self::RETABLI => 'succes',
        self::ALERTE => 'alerte',
        self::ALERTE_LEVEE => 'succes',
        self::ENROLE => 'info',
        self::REVOQUE => 'alerte',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['evenement:read'])]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Appareil $appareil;

    #[ORM\Column(length: 20)]
    #[Groups(['evenement:read'])]
    private string $type;

    #[ORM\Column(length: 255)]
    #[Groups(['evenement:read'])]
    private string $message;

    #[ORM\Column]
    #[Groups(['evenement:read'])]
    private \DateTimeImmutable $createdAt;

    public function __construct(Appareil $appareil, string $type, string $message, ?\DateTimeImmutable $quand = null)
    {
        $this->appareil = $appareil;
        $this->type = $type;
        $this->message = mb_substr($message, 0, 255);
        $this->createdAt = $quand ?? new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAppareil(): Appareil
    {
        return $this->appareil;
    }

    #[Groups(['evenement:read'])]
    public function getAppareilId(): ?int
    {
        return $this->appareil->getId();
    }

    #[Groups(['evenement:read'])]
    public function getAppareilNom(): string
    {
        return $this->appareil->libelle();
    }

    public function getType(): string
    {
        return $this->type;
    }

    #[Groups(['evenement:read'])]
    public function getNiveau(): string
    {
        return self::NIVEAUX[$this->type] ?? 'info';
    }

    public function getMessage(): string
    {
        return $this->message;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
