<?php

declare(strict_types=1);

namespace App;

use App\Message\GenererAvisPeriode;
use App\Message\RelancesQuotidiennes;
use App\Message\VerifierAppareils;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule as SymfonySchedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * Tâches planifiées, exécutées par le worker (messenger:consume scheduler_default) à l'heure du pays d'exploitation :
 *  - le 1er de chaque mois à 02:00 : génération des avis des périodes closes le mois précédent ;
 *  - chaque jour à 03:00 : statuts « en retard » et pénalités ;
 *  - chaque minute : appareils en écoute qui n'envoient plus de signal de vie (alerte temps réel).
 */
#[AsSchedule]
final class Schedule implements ScheduleProviderInterface
{
    public function __construct(
        private readonly CacheInterface $cache,
        #[Autowire(env: 'APP_FUSEAU')] private readonly string $fuseau = 'Africa/Libreville',
    ) {
    }

    public function getSchedule(): SymfonySchedule
    {
        $tz = new \DateTimeZone($this->fuseau);

        return (new SymfonySchedule())
            ->stateful($this->cache) // une tâche manquée (worker arrêté) est rattrapée au redémarrage
            ->processOnlyLastMissedRun(true)
            ->add(
                RecurringMessage::every('1 month', new GenererAvisPeriode(), from: new \DateTimeImmutable('first day of this month 02:00', $tz)),
                RecurringMessage::every('1 day', new RelancesQuotidiennes(), from: new \DateTimeImmutable('today 03:00', $tz)),
                RecurringMessage::every('1 minute', new VerifierAppareils()),
            );
    }
}
