<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Referentiel;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Referentiel> */
class ReferentielRepository extends ServiceEntityRepository
{
    /**
     * Où chaque liste est utilisée : [table, colonne, condition SQL supplémentaire].
     *
     * @var array<string, list<array{0:string,1:string,2:?string}>>
     */
    private const USAGES = [
        Referentiel::CATEGORIE_LIEU => [['lieu', 'categorie', null], ['tranche_bareme', 'valeur', "critere = 'categorie'"]],
        Referentiel::GENRE_MUSICAL => [['oeuvre', 'genre', null]],
        Referentiel::LANGUE => [['oeuvre', 'langue', null]],
    ];

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Referentiel::class);
    }

    public function existe(string $type, string $code): bool
    {
        return $this->count(['type' => $type, 'code' => $code]) > 0;
    }

    /** @return list<array{code: string, libelle: string}> valeurs actives, dans l'ordre d'affichage */
    public function actifs(string $type): array
    {
        return array_map(
            static fn (Referentiel $r) => ['code' => $r->getCode(), 'libelle' => $r->getLibelle()],
            $this->findBy(['type' => $type, 'actif' => true], ['ordre' => 'ASC', 'libelle' => 'ASC']),
        );
    }

    /** Nombre d'enregistrements qui portent ce code (lieux, tranches de barème, œuvres…). */
    public function utilisations(Referentiel $r): int
    {
        $db = $this->getEntityManager()->getConnection();
        $n = 0;
        foreach (self::USAGES[$r->getType()] ?? [] as [$table, $colonne, $condition]) {
            $n += (int) $db->fetchOne(
                \sprintf('SELECT COUNT(*) FROM %s WHERE %s = :code%s', $table, $colonne, $condition ? ' AND '.$condition : ''),
                ['code' => $r->getCode()],
            );
        }

        return $n;
    }
}
