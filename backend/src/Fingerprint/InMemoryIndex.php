<?php

declare(strict_types=1);

namespace App\Fingerprint;

/**
 * Index d'empreintes en mémoire (tests, outils). En production, l'index est la
 * table « empreinte » de PostgreSQL et le vote est agrégé en SQL.
 */
final class InMemoryIndex
{
    /** @var array<int,list<array{0:int|string,1:int}>> hash => [[idOeuvre, trame], …] */
    private array $table = [];
    private int $size = 0;

    /** @param list<array{0:int,1:int}> $hashes */
    public function add(int|string $oeuvreId, array $hashes): void
    {
        foreach ($hashes as [$h, $t]) {
            $this->table[$h][] = [$oeuvreId, $t];
        }
        $this->size += count($hashes);
    }

    /**
     * @param list<array{0:int,1:int}> $query
     *
     * @return \Generator<array{0:int|string,1:int,2:int}>
     */
    public function votes(array $query, bool $distinct = true): \Generator
    {
        $seen = [];
        foreach ($query as [$h, $tq]) {
            foreach ($this->table[$h] ?? [] as [$id, $tr]) {
                $d = $tr - $tq;
                if ($distinct) {
                    $k = $id.':'.$d.':'.$h;
                    if (isset($seen[$k])) {
                        continue;
                    }
                    $seen[$k] = true;
                }
                yield [$id, $d, 1];
            }
        }
    }

    public function size(): int
    {
        return $this->size;
    }
}
