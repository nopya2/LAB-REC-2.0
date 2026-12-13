<?php

declare(strict_types=1);

namespace App\Redevance;

use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/** Action refusée par une règle de gestion (message en français, renvoyé en 422 par l'API). */
final class RegleMetierException extends UnprocessableEntityHttpException
{
}
