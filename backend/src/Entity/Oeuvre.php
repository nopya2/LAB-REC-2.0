<?php

declare(strict_types=1);

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\Filter\OrderFilter;
use ApiPlatform\Doctrine\Orm\Filter\SearchFilter;
use ApiPlatform\Metadata\ApiFilter;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use App\Doctrine\RechercheFilter;
use App\Repository\OeuvreRepository;
use App\Validator\CodeReferentiel;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/** Une oeuvre musicale du catalogue. Ses empreintes sont calculées à partir du MP3 déposé. */
#[ORM\Entity(repositoryClass: OeuvreRepository::class)]
#[ORM\Index(name: 'idx_oeuvre_origine', columns: ['origine'])]
#[ORM\Index(name: 'idx_oeuvre_genre', columns: ['genre'])]
#[ORM\HasLifecycleCallbacks]
#[UniqueEntity('isrc', message: 'Cet ISRC existe déjà dans le catalogue.')]
#[ApiResource(
    operations: [
        new GetCollection(),
        new Get(),
        new Post(security: "is_granted('ROLE_ADMIN')"),
        new Patch(security: "is_granted('ROLE_ADMIN')"),
        new Delete(security: "is_granted('ROLE_ADMIN')"),
    ],
    normalizationContext: ['groups' => ['oeuvre:read']],
    denormalizationContext: ['groups' => ['oeuvre:write']],
    security: "is_granted('ROLE_AGENT')",
    order: ['titre' => 'ASC'],
    paginationClientItemsPerPage: true,
)]
#[ApiFilter(SearchFilter::class, properties: ['titre' => 'ipartial', 'artiste' => 'ipartial', 'isrc' => 'exact', 'statutIndexation' => 'exact', 'origine' => 'exact', 'genre' => 'exact', 'langue' => 'exact'])]
#[ApiFilter(OrderFilter::class, properties: ['titre', 'artiste', 'createdAt', 'statutIndexation'])]
#[ApiFilter(RechercheFilter::class, properties: ['titre', 'artiste', 'isrc'])]
class Oeuvre
{
    public const STATUT_SANS_AUDIO = 'sans_audio';
    public const STATUT_EN_ATTENTE = 'en_attente';
    public const STATUT_EN_COURS = 'en_cours';
    public const STATUT_INDEXEE = 'indexee';
    public const STATUT_ERREUR = 'erreur';

    public const ROLES_AYANT_DROIT = ['auteur', 'compositeur', 'arrangeur', 'editeur', 'interprete', 'producteur'];

    /** Répertoire national (artiste ou production gabonaise) ou étranger ; null = non renseigné. */
    public const NATIONAL = 'national';
    public const ETRANGER = 'etranger';
    public const ORIGINES = [self::NATIONAL, self::ETRANGER];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['oeuvre:read', 'diffusion:read'])]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'Le titre est obligatoire.')]
    #[Assert\Length(max: 255)]
    #[Groups(['oeuvre:read', 'oeuvre:write', 'diffusion:read'])]
    private string $titre = '';

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: "L'artiste est obligatoire.")]
    #[Assert\Length(max: 255)]
    #[Groups(['oeuvre:read', 'oeuvre:write', 'diffusion:read'])]
    private string $artiste = '';

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['oeuvre:read', 'oeuvre:write'])]
    private ?string $album = null;

    /** International Standard Recording Code, ex. FR-Z03-14-00123 → FRZ031400123. */
    #[ORM\Column(length: 12, unique: true, nullable: true)]
    #[Assert\Regex(pattern: '/^[A-Z]{2}[A-Z0-9]{3}\d{7}$/', message: 'ISRC invalide (12 caractères, ex. CIA012400001).')]
    #[Groups(['oeuvre:read', 'oeuvre:write', 'diffusion:read'])]
    private ?string $isrc = null;

    #[ORM\Column(length: 10, nullable: true)]
    #[Assert\Choice(choices: self::ORIGINES, message: 'Origine : national ou etranger.')]
    #[Groups(['oeuvre:read', 'oeuvre:write', 'diffusion:read'])]
    private ?string $origine = null;

    /** Code de la liste « genres musicaux » (Referentiel). */
    #[ORM\Column(length: 20, nullable: true)]
    #[CodeReferentiel(type: Referentiel::GENRE_MUSICAL, liste: 'des genres musicaux')]
    #[Groups(['oeuvre:read', 'oeuvre:write', 'diffusion:read'])]
    private ?string $genre = null;

    /** Code de la liste « langues » (Referentiel) : langue principale, ou instrumental. */
    #[ORM\Column(length: 20, nullable: true)]
    #[CodeReferentiel(type: Referentiel::LANGUE, liste: 'des langues')]
    #[Groups(['oeuvre:read', 'oeuvre:write'])]
    private ?string $langue = null;

    /**
     * Clés de répartition (ayants droit et parts). Écrites par PUT /api/oeuvres/{id}/cles, jamais par l'œuvre.
     *
     * @var Collection<int, CleRepartition>
     */
    #[ORM\OneToMany(targetEntity: CleRepartition::class, mappedBy: 'oeuvre', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['partCentiemes' => 'DESC'])]
    private Collection $cles;

    #[ORM\Column(nullable: true)]
    #[Groups(['oeuvre:read'])]
    private ?float $dureeSecondes = null;

    #[ORM\Column(length: 20)]
    #[Groups(['oeuvre:read'])]
    private string $statutIndexation = self::STATUT_SANS_AUDIO;

    #[ORM\Column(type: 'text', nullable: true)]
    #[Groups(['oeuvre:read'])]
    private ?string $messageIndexation = null;

    #[ORM\Column]
    #[Groups(['oeuvre:read'])]
    private int $nbEmpreintes = 0;

    /** Chemin du fichier audio, relatif au dossier de stockage. */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $fichierAudio = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['oeuvre:read'])]
    private ?string $nomFichierOriginal = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['oeuvre:read'])]
    private ?\DateTimeImmutable $indexeeLe = null;

    #[ORM\Column]
    #[Groups(['oeuvre:read'])]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->cles = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitre(): string
    {
        return $this->titre;
    }

    public function setTitre(string $titre): static
    {
        $this->titre = trim($titre);

        return $this;
    }

    public function getArtiste(): string
    {
        return $this->artiste;
    }

    public function setArtiste(string $artiste): static
    {
        $this->artiste = trim($artiste);

        return $this;
    }

    public function getAlbum(): ?string
    {
        return $this->album;
    }

    public function setAlbum(?string $album): static
    {
        $this->album = $album === '' ? null : $album;

        return $this;
    }

    public function getIsrc(): ?string
    {
        return $this->isrc;
    }

    public function setIsrc(?string $isrc): static
    {
        $isrc = $isrc === null ? null : strtoupper(str_replace(['-', ' '], '', $isrc));
        $this->isrc = $isrc === '' ? null : $isrc;

        return $this;
    }

    public function getOrigine(): ?string
    {
        return $this->origine;
    }

    public function setOrigine(?string $origine): static
    {
        $this->origine = $origine === '' ? null : $origine;

        return $this;
    }

    public function getGenre(): ?string
    {
        return $this->genre;
    }

    public function setGenre(?string $genre): static
    {
        $this->genre = $genre === null || trim($genre) === '' ? null : trim($genre);

        return $this;
    }

    public function getLangue(): ?string
    {
        return $this->langue;
    }

    public function setLangue(?string $langue): static
    {
        $this->langue = $langue === null || trim($langue) === '' ? null : trim($langue);

        return $this;
    }

    /** @return Collection<int, CleRepartition> */
    public function getCles(): Collection
    {
        return $this->cles;
    }

    /**
     * Ayants droit à plat, en lecture (compatibilité du catalogue et des exports) : [{id, nom, role, part}].
     *
     * @return list<array{id:int|null,nom:string,role:string,part:float}>
     */
    #[Groups(['oeuvre:read'])]
    #[ApiProperty(openapiContext: ['example' => [['id' => 3, 'nom' => 'Koffi Olomidé', 'role' => 'auteur', 'part' => 50]]])]
    public function getAyantsDroit(): array
    {
        return array_values(array_map(static fn (CleRepartition $c) => [
            'id' => $c->getAyantDroit()->getId(), 'nom' => $c->getAyantDroit()->getNom(), 'role' => $c->getRole(), 'part' => $c->getPart(),
        ], $this->cles->toArray()));
    }

    /** Total des parts en centièmes de point (10000 = 100 %). */
    public function totalClesCentiemes(): int
    {
        return array_sum(array_map(static fn (CleRepartition $c) => $c->getPartCentiemes(), $this->cles->toArray()));
    }

    /** Les clés totalisent-elles exactement 100 % ? Sinon, la part de l'œuvre reste au compte d'attente. */
    #[Groups(['oeuvre:read'])]
    public function isClesCompletes(): bool
    {
        return $this->cles->count() > 0 && $this->totalClesCentiemes() === CleRepartition::TOTAL;
    }

    /** « Nom (rôle, 50 %) ; … » pour les exports. */
    public function getAyantsDroitTexte(): string
    {
        return implode(' ; ', array_map(
            static fn (CleRepartition $c) => \sprintf('%s (%s, %s %%)', $c->getAyantDroit()->getNom(), $c->getRole(), rtrim(rtrim(number_format($c->getPart(), 2, ',', ''), '0'), ',')),
            $this->cles->toArray(),
        ));
    }

    public function getDureeSecondes(): ?float
    {
        return $this->dureeSecondes;
    }

    public function setDureeSecondes(?float $dureeSecondes): static
    {
        $this->dureeSecondes = $dureeSecondes;

        return $this;
    }

    public function getStatutIndexation(): string
    {
        return $this->statutIndexation;
    }

    public function setStatutIndexation(string $statut, ?string $message = null): static
    {
        $this->statutIndexation = $statut;
        $this->messageIndexation = $message;

        return $this;
    }

    public function getMessageIndexation(): ?string
    {
        return $this->messageIndexation;
    }

    public function getNbEmpreintes(): int
    {
        return $this->nbEmpreintes;
    }

    public function setNbEmpreintes(int $nbEmpreintes): static
    {
        $this->nbEmpreintes = $nbEmpreintes;

        return $this;
    }

    public function getFichierAudio(): ?string
    {
        return $this->fichierAudio;
    }

    public function setFichierAudio(?string $fichierAudio, ?string $nomOriginal = null): static
    {
        $this->fichierAudio = $fichierAudio;
        $this->nomFichierOriginal = $nomOriginal;

        return $this;
    }

    public function getNomFichierOriginal(): ?string
    {
        return $this->nomFichierOriginal;
    }

    public function getIndexeeLe(): ?\DateTimeImmutable
    {
        return $this->indexeeLe;
    }

    public function setIndexeeLe(?\DateTimeImmutable $indexeeLe): static
    {
        $this->indexeeLe = $indexeeLe;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
