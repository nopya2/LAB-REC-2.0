<?php

declare(strict_types=1);

namespace App\Validator;

use App\Repository\ReferentielRepository;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

final class CodeReferentielValidator extends ConstraintValidator
{
    public function __construct(private readonly ReferentielRepository $referentiels)
    {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof CodeReferentiel) {
            throw new UnexpectedTypeException($constraint, CodeReferentiel::class);
        }
        if ($value === null || $value === '') {
            return;
        }
        // Une valeur désactivée reste valable : les fiches qui l'avaient la gardent tant qu'on ne la change pas.
        $connue = $constraint->parLibelle
            ? $this->referentiels->existeLibelle($constraint->type, (string) $value)
            : $this->referentiels->existe($constraint->type, (string) $value);
        if (!$connue) {
            $this->context->buildViolation($constraint->message)
                ->setParameter('{{ code }}', (string) $value)
                ->setParameter('{{ liste }}', $constraint->liste ?: $constraint->type)
                ->addViolation();
        }
    }
}
