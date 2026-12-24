<?php

declare(strict_types=1);

namespace App\Doctrine;

use ApiPlatform\Doctrine\Orm\Filter\FilterInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use Doctrine\ORM\QueryBuilder;

/**
 * Filtre ?q= : recherche plein texte simple sur plusieurs champs, sans tenir compte des accents ni des majuscules.
 * Chaque mot doit apparaître dans au moins un des champs (« rumba sou » trouve « Rumba / Soukous »).
 * Les champs sont donnés dans l'attribut : #[ApiFilter(RechercheFilter::class, properties: ['libelle', 'code'])].
 */
final class RechercheFilter implements FilterInterface
{
    public const PARAMETRE = 'q';
    private const MOTS_MAX = 6;

    /** @param array<string, mixed>|list<string>|null $properties */
    public function __construct(private readonly ?array $properties = null)
    {
    }

    public function apply(QueryBuilder $qb, QueryNameGeneratorInterface $noms, string $resourceClass, ?Operation $operation = null, array $context = []): void
    {
        $valeur = $context['filters'][self::PARAMETRE] ?? null;
        if (!is_string($valeur) || !$champs = $this->champs()) {
            return;
        }
        $mots = array_slice(array_values(array_filter(preg_split('/\s+/u', trim($valeur)) ?: [], 'strlen')), 0, self::MOTS_MAX);
        $alias = $qb->getRootAliases()[0];
        foreach ($mots as $mot) {
            $param = $noms->generateParameterName('q');
            $ou = $qb->expr()->orX();
            foreach ($champs as $champ) {
                $ou->add(sprintf("PLIER(%s.%s) LIKE CONCAT('%%', PLIER(:%s), '%%')", $alias, $champ, $param));
            }
            $qb->andWhere($ou)->setParameter($param, addcslashes(mb_substr($mot, 0, 60), '%_\\'));
        }
    }

    public function getDescription(string $resourceClass): array
    {
        return [self::PARAMETRE => [
            'property' => null,
            'type' => 'string',
            'required' => false,
            'description' => 'Recherche sur '.implode(', ', $this->champs()).' (sans accents ni majuscules ; chaque mot doit être trouvé).',
        ]];
    }

    /** @return list<string> */
    private function champs(): array
    {
        $p = $this->properties ?? [];

        return array_values(array_filter(array_is_list($p) ? $p : array_keys($p), static fn ($c) => is_string($c) && preg_match('/^\w+$/', $c)));
    }
}
