<?php

declare(strict_types=1);

namespace App\Tests\Functional\Territoire\Trait;

use App\Controller\CarteController;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

trait JetonCarteTrait
{
    /** Jeton CSRF valide dans la session du client, même pour un rôle à qui la page ne le donne pas. */
    private function jetonCarte(KernelBrowser $client, string $identifiant = CarteController::JETON): string
    {
        $client->request('GET', '/world');
        $requete = new Request();
        $requete->setSession($client->getRequest()->getSession());
        $container = $client->getContainer();
        $container->get('request_stack')->push($requete);
        $jeton = $container->get(CsrfTokenManagerInterface::class)->getToken($identifiant)->getValue();
        $requete->getSession()->save();

        return $jeton;
    }
}
