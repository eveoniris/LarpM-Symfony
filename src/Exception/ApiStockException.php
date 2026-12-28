<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Refus d'une requête /api/stock : message pour l'appelant et code HTTP.
 */
final class ApiStockException extends \RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $statut = 422,
    ) {
        parent::__construct($message);
    }
}
