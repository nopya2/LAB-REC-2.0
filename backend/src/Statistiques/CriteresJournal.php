<?php

declare(strict_types=1);

namespace App\Statistiques;

use Doctrine\ORM\QueryBuilder;
use Symfony\Component\HttpFoundation\Request;

/**
 * Critères supplémentaires du journal des diffusions, repris par l'export CSV pour que le fichier
 * corresponde à ce qu'affiche le backoffice : type de lieu, ville, appareil, artiste, origine, genre et langue
 * de l'œuvre, confiance et durée minimales.
 * La requête doit joindre les alias o (œuvre), l (lieu) et a (appareil).
 */
final class CriteresJournal
{
    public function __construct(
        public readonly ?string $type = null,
        public readonly ?string $ville = null,
        public readonly ?int $appareilId = null,
        public readonly ?string $artiste = null,
        /** Entre 0 et 1. */
        public readonly ?float $confianceMin = null,
        public readonly ?int $dureeMinSecondes = null,
        public readonly ?string $origine = null,
        public readonly ?string $genre = null,
        public readonly ?string $langue = null,
    ) {
    }

    public static function depuisRequete(Request $r): self
    {
        $texte = static fn (string $cle): ?string => ($v = trim($r->query->getString($cle))) === '' ? null : mb_substr($v, 0, 120);
        $confiance = $r->query->get('confianceMin');
        $duree = $r->query->getInt('dureeMin');

        return new self(
            $texte('type'),
            $texte('ville'),
            $r->query->getInt('appareil') ?: null,
            $texte('artiste'),
            is_numeric($confiance) ? max(0.0, min(1.0, (float) $confiance)) : null,
            $duree > 0 ? $duree : null,
            $texte('origine'),
            $texte('genre'),
            $texte('langue'),
        );
    }

    public function appliquer(QueryBuilder $qb): void
    {
        if ($this->type !== null) {
            $qb->andWhere('l.type = :critType')->setParameter('critType', $this->type);
        }
        if ($this->ville !== null) {
            $qb->andWhere('LOWER(l.ville) LIKE :critVille')->setParameter('critVille', '%'.mb_strtolower(addcslashes($this->ville, '%_')).'%');
        }
        if ($this->appareilId !== null) {
            $qb->andWhere('IDENTITY(d.appareil) = :critAppareil')->setParameter('critAppareil', $this->appareilId);
        }
        if ($this->artiste !== null) {
            $qb->andWhere('LOWER(o.artiste) LIKE :critArtiste')->setParameter('critArtiste', '%'.mb_strtolower(addcslashes($this->artiste, '%_')).'%');
        }
        if ($this->confianceMin !== null) {
            $qb->andWhere('d.scoreConfiance >= :critConfiance')->setParameter('critConfiance', $this->confianceMin);
        }
        foreach (['origine' => $this->origine, 'genre' => $this->genre, 'langue' => $this->langue] as $champ => $valeur) {
            if ($valeur !== null) {
                $qb->andWhere("o.$champ = :crit_$champ")->setParameter("crit_$champ", $valeur);
            }
        }
        if ($this->dureeMinSecondes !== null) {
            $qb->andWhere('d.dureeSecondes >= :critDuree')->setParameter('critDuree', $this->dureeMinSecondes);
        }
    }
}
