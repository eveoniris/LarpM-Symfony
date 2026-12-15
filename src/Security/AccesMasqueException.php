<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Refus d'accès répondu comme une page introuvable, mais journalisé comme un refus (AccesRefuseListener).
 *
 * Ne pas chaîner d'AccessDeniedException en « previous » : le pare-feu la suivrait et répondrait par un refus.
 */
class AccesMasqueException extends NotFoundHttpException
{
}
