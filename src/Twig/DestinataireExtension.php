<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\User;
use App\Repository\UserRepository;
use SensitiveParameter;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Désigne un destinataire de message par une valeur signée.
 *
 * La liste du formulaire porte des valeurs opaques ; un lien « écrire à » porte un jeton signé,
 * qu'on ne peut pas fabriquer pour un autre compte.
 */
final class DestinataireExtension extends AbstractExtension
{
    public function __construct(
        #[Autowire('%kernel.secret%')]
        #[SensitiveParameter]
        private readonly string $secret,
    ) {
    }

    /** @return list<TwigFunction> */
    public function getFunctions(): array
    {
        return [
            new TwigFunction('jeton_destinataire', $this->jetonDeLien(...)),
        ];
    }

    /** Valeur d'une option de la liste des destinataires. */
    public function valeurDeChoix(int $id): string
    {
        return $this->signer('choix', $id);
    }

    /** Paramètre "to" d'un lien vers le formulaire. */
    public function jetonDeLien(int $id): string
    {
        return $id . '.' . $this->signer('lien', $id);
    }

    /** Compte désigné par un paramètre "to", ou null si le site n'a pas produit ce jeton. */
    public function destinataire(string $jeton, UserRepository $comptes): ?User
    {
        $id = (int) strstr($jeton, '.', before_needle: true);
        $compte = $id > 0 && hash_equals($this->jetonDeLien($id), $jeton) ? $comptes->find($id) : null;

        return $compte instanceof User ? $compte : null;
    }

    private function signer(string $usage, int $id): string
    {
        return substr(hash_hmac('sha256', 'destinataire|' . $usage . '|' . $id, $this->secret), 0, 32);
    }
}
