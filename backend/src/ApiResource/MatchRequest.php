<?php

declare(strict_types=1);

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation;
use App\State\MatchProcessor;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Requête de reconnaissance envoyée par le téléphone : uniquement des empreintes,
 * jamais de son. hashes[i] a été calculé à la trame offsets[i] de la fenêtre capturée.
 */
#[ApiResource(
    shortName: 'Reconnaissance',
    operations: [
        new Post(
            uriTemplate: '/match',
            status: 200,
            output: MatchResponse::class,
            processor: MatchProcessor::class,
            security: "is_granted('ROLE_APPAREIL')",
            openapi: new Operation(
                summary: 'Reconnaît une fenêtre d\'écoute et met à jour le comptage des diffusions.',
                description: 'Compare les hashes reçus à l\'index (vote sur le décalage temporel). Si une oeuvre est reconnue, la détection est rattachée à une diffusion existante du même titre au même lieu ou en ouvre une nouvelle. Idempotent pour un couple (appareilId, capturedAt) : un renvoi depuis la file hors ligne ne compte pas deux fois. Un téléphone enrôlé n\'envoie que pour son lieu affecté (403 sinon) ; un agent choisit le lieu.',
            ),
        ),
    ],
)]
final class MatchRequest
{
    #[Assert\NotNull(message: 'lieuId est obligatoire.')]
    #[Assert\Positive]
    public ?int $lieuId = null;

    /** Identifiant stable du téléphone (UUID généré à l'installation). */
    #[Assert\NotBlank]
    #[Assert\Length(max: 64)]
    public string $appareilId = '';

    /** Instant du premier échantillon de la fenêtre (ISO 8601). */
    #[Assert\NotNull]
    #[ApiProperty(openapiContext: ['example' => '2026-12-11T21:30:00Z'])]
    public ?\DateTimeImmutable $capturedAt = null;

    #[Assert\Range(min: 1, max: 60)]
    public float $dureeSecondes = 12.0;

    #[Assert\Range(min: -90, max: 90)]
    public ?float $latitude = null;

    #[Assert\Range(min: -180, max: 180)]
    public ?float $longitude = null;

    /** Version de l'algorithme d'empreinte du téléphone (doit égaler celle du serveur). */
    #[Assert\NotNull]
    public ?int $algoVersion = null;

    /** @var list<int> */
    #[Assert\Count(max: 20000, maxMessage: 'Trop de hashes pour une fenêtre.')]
    #[Assert\All([new Assert\Type('integer'), new Assert\Range(min: 0, max: 16777215)])]
    public array $hashes = [];

    /** @var list<int> */
    #[Assert\All([new Assert\Type('integer'), new Assert\PositiveOrZero()])]
    public array $offsets = [];

    #[Assert\Length(max: 120)]
    public ?string $modele = null;

    #[Assert\Length(max: 20)]
    public ?string $versionAppli = null;
}
