<?php

declare(strict_types=1);

namespace App\Surveillance;

/** Signal de vie d'un téléphone (POST /api/appareils/signal). */
final class SignalAppareil
{
    public function __construct(
        public readonly string $identifiant,
        public readonly bool $ecouteActive,
        public readonly ?int $lieuId = null,
        public readonly ?int $batteriePct = null,
        public readonly ?bool $enCharge = null,
        public readonly ?int $fileAttente = null,
        public readonly ?float $niveauDb = null,
        /** Problème constaté par le téléphone (micro coupé, aucun son…), null si tout va bien. */
        public readonly ?string $alerte = null,
        public readonly ?float $latitude = null,
        public readonly ?float $longitude = null,
        public readonly ?string $modele = null,
        public readonly ?string $versionAppli = null,
        public readonly ?float $temperatureC = null,
        /** wifi, mobile, ethernet ou aucun. */
        public readonly ?string $reseau = null,
        public readonly ?float $niveauMoyenDb = null,
    ) {
    }

    /** @param array<string, mixed> $c corps JSON */
    public static function depuis(array $c): self
    {
        $identifiant = trim((string) ($c['appareilId'] ?? ''));
        if ($identifiant === '' || mb_strlen($identifiant) > 64) {
            throw new \InvalidArgumentException('appareilId obligatoire (64 caractères au plus).');
        }
        $int = static fn (string $k): ?int => isset($c[$k]) && is_numeric($c[$k]) ? (int) $c[$k] : null;
        $float = static fn (string $k): ?float => isset($c[$k]) && is_numeric($c[$k]) ? (float) $c[$k] : null;
        $texte = static fn (string $k, int $max): ?string => isset($c[$k]) && \is_string($c[$k]) && trim($c[$k]) !== '' ? mb_substr(trim($c[$k]), 0, $max) : null;

        return new self(
            $identifiant,
            (bool) ($c['ecouteActive'] ?? false),
            $int('lieuId'),
            $int('batteriePct'),
            isset($c['enCharge']) ? (bool) $c['enCharge'] : null,
            $int('fileAttente'),
            $float('niveauDb'),
            $texte('alerte', 255),
            $float('latitude'),
            $float('longitude'),
            $texte('modele', 120),
            $texte('versionAppli', 20),
            $float('temperatureC'),
            $texte('reseau', 20),
            $float('niveauMoyenDb'),
        );
    }
}
