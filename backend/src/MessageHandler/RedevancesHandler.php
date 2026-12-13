<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\GenererAvisPeriode;
use App\Message\RelancesQuotidiennes;
use App\Redevance\GestionAvis;
use App\Redevance\Periode;
use App\Statistiques\Fuseau;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/** Tâches planifiées des redevances (voir App\Schedule). */
final class RedevancesHandler
{
    public function __construct(
        private readonly GestionAvis $gestion,
        private readonly EntityManagerInterface $em,
        private readonly Fuseau $fuseau,
        private readonly LoggerInterface $logger,
    ) {
    }

    #[AsMessageHandler]
    public function generer(GenererAvisPeriode $m): void
    {
        $this->em->clear();
        $mois = $m->mois !== null
            ? Periode::depuisCode($m->mois)
            : Periode::contenant(Periode::MENSUELLE, $this->fuseau->aujourdhui())->precedente();
        $rapport = $this->gestion->generer($mois);
        $crees = \count(array_filter($rapport, static fn (array $l) => $l['action'] !== 'ignore'));
        $this->logger->info('Avis de redevance générés pour {mois} : {n} créé(s) ou recalculé(s).', ['mois' => $mois->code(), 'n' => $crees]);
    }

    #[AsMessageHandler]
    public function relancer(RelancesQuotidiennes $m): void
    {
        $this->em->clear();
        $n = $this->gestion->relancer($this->fuseau->aujourdhui());
        $this->logger->info('Relances quotidiennes : {n} avis passé(s) en retard.', ['n' => $n]);
    }
}
