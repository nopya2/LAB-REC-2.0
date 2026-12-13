<?php

declare(strict_types=1);

namespace App\Controller;

use App\Redevance\Periode;
use App\Redevance\RegleMetierException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/** Lecture des corps JSON et des dates des routes « métier » (erreurs en français). */
trait LectureRequete
{
    /** @return array<string, mixed> */
    private function corps(Request $r): array
    {
        if ($r->getContent() === '') {
            return [];
        }
        $c = json_decode($r->getContent(), true);
        if (!\is_array($c)) {
            throw new BadRequestHttpException('Corps JSON attendu.');
        }

        return $c;
    }

    private function jourObligatoire(mixed $v, string $champ): \DateTimeImmutable
    {
        if (!\is_string($v) || $v === '') {
            throw new RegleMetierException("$champ : date obligatoire (AAAA-MM-JJ).");
        }
        try {
            return Periode::jour($v);
        } catch (\InvalidArgumentException) {
            throw new RegleMetierException("$champ : date invalide « $v » (attendu AAAA-MM-JJ).");
        }
    }

    private function jourFacultatif(mixed $v, string $champ): ?\DateTimeImmutable
    {
        return $v === null || $v === '' ? null : $this->jourObligatoire($v, $champ);
    }

    private function utilisateur(): ?string
    {
        return $this->getUser()?->getUserIdentifier();
    }
}
