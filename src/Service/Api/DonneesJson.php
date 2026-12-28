<?php

declare(strict_types=1);

namespace App\Service\Api;

use App\Exception\ApiStockException;
use Symfony\Component\HttpFoundation\Request;

/**
 * Corps JSON d'une requête /api/stock, lu champ par champ avec contrôle du type : une valeur du mauvais type donne une
 * erreur 422 qui nomme le champ.
 */
final readonly class DonneesJson
{
    /**
     * @param array<array-key, mixed> $donnees
     */
    private function __construct(
        private array $donnees,
        private string $prefixe = '',
    ) {
    }

    /**
     * @param list<string> $champs champs acceptés : tout autre champ est refusé, pour signaler les fautes de frappe
     */
    public static function depuis(Request $request, array $champs): self
    {
        $donnees = json_decode($request->getContent(), associative: true);
        if (!is_array($donnees) || [] !== $donnees && array_is_list($donnees)) {
            throw new ApiStockException('Le corps de la requête doit être un objet JSON.', 400);
        }

        return (new self($donnees))->limiterA($champs);
    }

    /**
     * @param list<string> $champs
     */
    private function limiterA(array $champs): self
    {
        $inconnus = array_diff(array_map(strval(...), array_keys($this->donnees)), $champs);
        if ([] !== $inconnus) {
            throw new ApiStockException('Champ inconnu : ' . $this->prefixe . implode(', ', $inconnus) . '.');
        }

        return $this;
    }

    public function contient(string $champ): bool
    {
        return array_key_exists($champ, $this->donnees);
    }

    public function texte(string $champ, ?int $max = null): ?string
    {
        $valeur = $this->donnees[$champ] ?? null;
        if (null === $valeur) {
            return null;
        }
        if (!is_string($valeur)) {
            throw $this->erreur($champ, 'texte attendu');
        }
        $valeur = trim($valeur);
        if (null !== $max && mb_strlen($valeur) > $max) {
            throw $this->erreur($champ, sprintf('%d caractères au maximum', $max));
        }

        return '' === $valeur ? null : $valeur;
    }

    public function entier(string $champ): ?int
    {
        $valeur = $this->donnees[$champ] ?? null;
        if (null !== $valeur && (!is_int($valeur) || $valeur > 2_147_483_647)) {
            throw $this->erreur($champ, 'nombre entier attendu');
        }

        return $valeur;
    }

    public function booleen(string $champ): ?bool
    {
        $valeur = $this->donnees[$champ] ?? null;
        if (null !== $valeur && !is_bool($valeur)) {
            throw $this->erreur($champ, 'true ou false attendu');
        }

        return $valeur;
    }

    /**
     * Nombre positif, arrondi au nombre de décimales enregistré en base.
     */
    public function decimal(string $champ, float $max, int $decimales): ?string
    {
        $valeur = $this->donnees[$champ] ?? null;
        if (null === $valeur) {
            return null;
        }
        if (!is_int($valeur) && !is_float($valeur)) {
            throw $this->erreur($champ, 'nombre attendu');
        }
        if ($valeur < 0 || $valeur > $max) {
            throw $this->erreur($champ, sprintf('nombre entre 0 et %s attendu', $max));
        }

        return number_format((float) $valeur, $decimales, '.', '');
    }

    public function date(string $champ): ?\DateTimeImmutable
    {
        $valeur = $this->texte($champ);
        if (null === $valeur) {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $valeur);
        if (false === $date || $date->format('Y-m-d') !== $valeur) {
            throw $this->erreur($champ, 'date attendue, au format AAAA-MM-JJ');
        }

        return $date;
    }

    /**
     * @return list<int>
     */
    public function identifiants(string $champ): array
    {
        $ids = [];
        foreach ($this->liste($champ) as $valeur) {
            if (!is_int($valeur)) {
                throw $this->erreur($champ, 'liste d’identifiants attendue');
            }
            $ids[] = $valeur;
        }

        return $ids;
    }

    /**
     * @param list<string> $champs champs acceptés dans chaque élément
     *
     * @return list<self>
     */
    public function objets(string $champ, array $champs): array
    {
        $objets = [];
        foreach ($this->liste($champ) as $rang => $valeur) {
            if (!is_array($valeur)) {
                throw $this->erreur($champ, 'liste d’objets JSON attendue');
            }
            $objets[] = (new self($valeur, $champ . '[' . $rang . '].'))->limiterA($champs);
        }

        return $objets;
    }

    /**
     * @return list<mixed>
     */
    private function liste(string $champ): array
    {
        $valeur = $this->donnees[$champ] ?? [];
        if (!is_array($valeur) || !array_is_list($valeur)) {
            throw $this->erreur($champ, 'liste attendue');
        }

        return $valeur;
    }

    /**
     * @template T
     *
     * @param T|null $valeur
     *
     * @return T
     */
    public function requis(string $champ, mixed $valeur): mixed
    {
        return $valeur ?? throw $this->erreur($champ, 'champ obligatoire');
    }

    private function erreur(string $champ, string $message): ApiStockException
    {
        return new ApiStockException($this->prefixe . $champ . ' : ' . $message . '.');
    }
}
