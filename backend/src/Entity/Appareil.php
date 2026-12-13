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
 * Un téléphone d'écoute. Il est créé automatiquement à sa première requête /api/match ou à son premier
 * signal de vie (identifiant = UUID généré par l'appli) ; l'admin peut le renommer, l'affecter à un lieu
 * ou le désactiver (ses requêtes sont alors refusées).
 *
 * Surveillance : pendant l'écoute, l'appli envoie un signal de vie chaque minute (POST /api/appareils/signal).
 * L'état passe à « inactif » quand aucun signal n'arrive pendant le délai réglé, à « arrete » quand l'agent
 * arrête l'écoute lui-même (pas d'alerte), et revient à « actif » au signal suivant.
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

    public const INCONNU = 'inconnu';
    public const ACTIF = 'actif';
    public const INACTIF = 'inactif';
    public const ARRETE = 'arrete';

    /** inconnu (jamais de signal de vie), actif, inactif (signal perdu) ou arrete (écoute arrêtée par l'agent). */
    #[ORM\Column(length: 10, options: ['default' => self::INCONNU])]
    #[Groups(['appareil:read'])]
    private string $etat = self::INCONNU;

    #[ORM\Column(nullable: true)]
    #[Groups(['appareil:read'])]
    private ?\DateTimeImmutable $etatDepuis = null;

    /** Heure (serveur) du dernier signal de vie. */
    #[ORM\Column(nullable: true)]
    #[Groups(['appareil:read'])]
    private ?\DateTimeImmutable $dernierSignal = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['appareil:read'])]
    private ?int $batteriePct = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['appareil:read'])]
    private ?bool $enCharge = null;

    /** Fenêtres en attente d'envoi sur le téléphone (file hors ligne). */
    #[ORM\Column(nullable: true)]
    #[Groups(['appareil:read'])]
    private ?int $fileAttente = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['appareil:read'])]
    private ?float $niveauDb = null;

    /** Température de la batterie (°C) : un téléphone qui chauffe près des enceintes vieillit vite. */
    #[ORM\Column(nullable: true)]
    #[Groups(['appareil:read'])]
    private ?float $temperatureC = null;

    /** Réseau utilisé : wifi, mobile, aucun… */
    #[ORM\Column(length: 20, nullable: true)]
    #[Groups(['appareil:read'])]
    private ?string $reseau = null;

    /** Niveau sonore moyen (dBFS) depuis le signal précédent. */
    #[ORM\Column(nullable: true)]
    #[Groups(['appareil:read'])]
    private ?float $niveauMoyenDb = null;

    /** Problème signalé par le téléphone lui-même (micro coupé, aucun son depuis longtemps…), null si tout va bien. */
    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['appareil:read'])]
    private ?string $alerteLocale = null;

    /**
     * Version des jetons propres à ce téléphone (enrôlement par code). Chaque enrôlement ou révocation
     * l'incrémente : les jetons portant une version plus ancienne sont refusés.
     */
    #[ORM\Column(options: ['default' => 0])]
    private int $jetonVersion = 0;

    #[ORM\Column(nullable: true)]
    #[Groups(['appareil:read'])]
    private ?\DateTimeImmutable $enroleLe = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['appareil:read'])]
    private ?\DateTimeImmutable $revoqueLe = null;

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

    public function getEtat(): string
    {
        return $this->etat;
    }

    public function getEtatDepuis(): ?\DateTimeImmutable
    {
        return $this->etatDepuis;
    }

    /** Change l'état ; renvoie l'ancien état s'il a changé, null sinon. */
    public function passerA(string $etat, \DateTimeImmutable $quand): ?string
    {
        if ($etat === $this->etat) {
            return null;
        }
        $ancien = $this->etat;
        $this->etat = $etat;
        $this->etatDepuis = $quand;

        return $ancien;
    }

    public function getDernierSignal(): ?\DateTimeImmutable
    {
        return $this->dernierSignal;
    }

    public function getBatteriePct(): ?int
    {
        return $this->batteriePct;
    }

    public function getEnCharge(): ?bool
    {
        return $this->enCharge;
    }

    public function getFileAttente(): ?int
    {
        return $this->fileAttente;
    }

    public function getNiveauDb(): ?float
    {
        return $this->niveauDb;
    }

    public function getTemperatureC(): ?float
    {
        return $this->temperatureC;
    }

    public function getReseau(): ?string
    {
        return $this->reseau;
    }

    public function getNiveauMoyenDb(): ?float
    {
        return $this->niveauMoyenDb;
    }

    public function definirSante(?float $temperatureC, ?string $reseau, ?float $niveauMoyenDb): static
    {
        $this->temperatureC = $temperatureC !== null ? round($temperatureC, 1) : null;
        $this->reseau = $reseau !== null ? mb_substr($reseau, 0, 20) : null;
        $this->niveauMoyenDb = $niveauMoyenDb !== null ? round($niveauMoyenDb, 1) : null;

        return $this;
    }

    public function getAlerteLocale(): ?string
    {
        return $this->alerteLocale;
    }

    /** Enregistre un signal de vie ; renvoie true si l'alerte locale a changé. */
    public function recevoirSignal(\DateTimeImmutable $quand, ?int $batterie, ?bool $enCharge, ?int $file, ?float $niveauDb, ?string $alerte): bool
    {
        $this->dernierSignal = $quand;
        $this->batteriePct = $batterie !== null ? max(0, min(100, $batterie)) : null;
        $this->enCharge = $enCharge;
        $this->fileAttente = $file !== null ? max(0, $file) : null;
        $this->niveauDb = $niveauDb !== null ? round($niveauDb, 1) : null;
        $alerte = $alerte !== null && trim($alerte) !== '' ? mb_substr(trim($alerte), 0, 255) : null;
        $change = $alerte !== $this->alerteLocale;
        $this->alerteLocale = $alerte;

        return $change;
    }

    public function getJetonVersion(): int
    {
        return $this->jetonVersion;
    }

    public function getEnroleLe(): ?\DateTimeImmutable
    {
        return $this->enroleLe;
    }

    public function getRevoqueLe(): ?\DateTimeImmutable
    {
        return $this->revoqueLe;
    }

    /** Jeton propre au téléphone en cours de validité (enrôlé et pas révoqué depuis). */
    #[Groups(['appareil:read'])]
    public function isEnrole(): bool
    {
        return $this->enroleLe !== null && $this->revoqueLe === null;
    }

    /** Nouvel enrôlement : les anciens jetons du téléphone deviennent invalides, il est de nouveau autorisé. */
    public function enroler(\DateTimeImmutable $quand): int
    {
        ++$this->jetonVersion;
        $this->enroleLe = $quand;
        $this->revoqueLe = null;
        $this->actif = true;

        return $this->jetonVersion;
    }

    /** Révocation : son jeton ne fonctionne plus et ses envois sont refusés jusqu'à un nouvel enrôlement. */
    public function revoquer(\DateTimeImmutable $quand): void
    {
        ++$this->jetonVersion;
        $this->revoqueLe = $quand;
        $this->actif = false;
    }

    /** Libellé à afficher dans les alertes : nom donné par l'admin, sinon modèle, sinon début de l'identifiant. */
    public function libelle(): string
    {
        return $this->nom ?? $this->modele ?? substr($this->identifiant, 0, 8);
    }
}
