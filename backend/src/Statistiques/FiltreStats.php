<?php

declare(strict_types=1);

namespace App\Statistiques;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/** Filtres communs aux statistiques et aux exports : ?du=2026-01-01&au=2026-01-31&lieu=3&oeuvre=7 */
final class FiltreStats
{
    public function __construct(
        public readonly ?\DateTimeImmutable $du = null,
        /** Borne exclue. Une date seule (« 2026-01-31 ») couvre toute la journée. */
        public readonly ?\DateTimeImmutable $au = null,
        public readonly ?int $lieuId = null,
        public readonly ?int $oeuvreId = null,
        /** Une diffusion n'est comptée qu'à partir de ce nombre de détections. */
        public readonly int $detectionsMin = 1,
        /** Fuseau dans lequel s'entendent les dates saisies et se regroupent les statistiques. */
        public readonly \DateTimeZone $fuseau = new \DateTimeZone('UTC'),
    ) {
    }

    /** « du=2026-01-31 » s'entend à minuit, heure locale du fuseau ; les bornes sont rendues en UTC. */
    public static function depuisRequete(Request $r, int $detectionsMin, ?\DateTimeZone $fuseau = null): self
    {
        $fuseau ??= new \DateTimeZone('UTC');

        return new self(
            self::date($r->query->getString('du'), false, $fuseau),
            self::date($r->query->getString('au'), true, $fuseau),
            $r->query->getInt('lieu') ?: null,
            $r->query->getInt('oeuvre') ?: null,
            $detectionsMin,
            $fuseau,
        );
    }

    public function libellePeriode(): string
    {
        $du = $this->du?->setTimezone($this->fuseau)->format('d/m/Y') ?? 'origine';
        $au = $this->au?->modify('-1 second')->setTimezone($this->fuseau)->format('d/m/Y') ?? "aujourd'hui";

        return "du $du au $au";
    }

    private static function date(string $v, bool $finDeJournee, \DateTimeZone $fuseau): ?\DateTimeImmutable
    {
        if ($v === '') {
            return null;
        }
        $utc = new \DateTimeZone('UTC');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
            $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $v, $fuseau);
            if ($d === false) {
                throw new BadRequestHttpException("Date invalide : $v");
            }

            return ($finDeJournee ? $d->modify('+1 day') : $d)->setTimezone($utc);
        }
        try {
            return (new \DateTimeImmutable($v))->setTimezone($utc);
        } catch (\Exception) {
            throw new BadRequestHttpException("Date invalide : $v");
        }
    }
}
