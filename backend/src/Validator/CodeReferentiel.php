<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Validator\Attribute\HasNamedArguments;
use Symfony\Component\Validator\Constraint;

/** La valeur doit être un code de la liste gérée (Referentiel) du type donné. Null est accepté. */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class CodeReferentiel extends Constraint
{
    public string $message = '« {{ code }} » ne figure pas dans la liste {{ liste }} (Administration › Référentiels).';

    #[HasNamedArguments]
    public function __construct(public string $type = '', public string $liste = '', ?array $groups = null, mixed $payload = null)
    {
        parent::__construct(null, $groups, $payload);
    }
}
