<?php

declare(strict_types=1);

namespace App\Tests\Support;

trait NonNull
{
    /**
     * Échoue si la valeur attendue est absente, et la rend avec son type non nul.
     *
     * @template T
     *
     * @param T|false|null $valeur
     *
     * @return T
     */
    protected static function nonNull(mixed $valeur): mixed
    {
        static::assertNotNull($valeur);
        static::assertNotFalse($valeur);

        return $valeur;
    }
}
