<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Entity\Oeuvre;
use App\Indexation\Indexer;
use App\Message\IndexerOeuvre;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

#[AsMessageHandler]
final class IndexerOeuvreHandler
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Indexer $indexer,
    ) {
    }

    public function __invoke(IndexerOeuvre $message): void
    {
        $this->em->clear();
        $oeuvre = $this->em->find(Oeuvre::class, $message->oeuvreId);
        if ($oeuvre === null) {
            return; // supprimée entre-temps
        }
        try {
            $this->indexer->indexer($oeuvre);
        } catch (\Throwable $e) {
            // Un fichier illisible ne deviendra pas lisible en réessayant.
            throw new UnrecoverableMessageHandlingException($e->getMessage(), 0, $e);
        }
    }
}
