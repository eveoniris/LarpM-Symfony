<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Depouillement;
use App\Entity\Gn;
use App\Entity\User;
use App\Enum\DepouillementEtape;
use App\Enum\DepouillementStatut;
use App\Security\Voter\DepouillementVoter;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Base des contrôleurs du dépouillement d'enveloppes : outils communs.
 *
 * Fonctionnalité en cours de développement : chaque contrôleur concret doit porter lui-même
 * #[IsGranted('ROLE_BETA_TEST')] (voir docs/beta/role-beta-test.md). Symfony n'hérite PAS cet attribut d'une classe parente :
 * placé ici il serait sans effet et laisserait les écrans ouverts (c'est ce que vérifie DepouillementAccesTest).
 */
abstract class AbstractDepouillementController extends AbstractController
{
    /**
     * Le dépouillement doit appartenir au GN de l'URL, et l'utilisateur doit avoir le droit de le voir (ou, pour une action qui
     * écrit, de le saisir : voir DepouillementVoter).
     */
    protected function verifier(Gn $gn, Depouillement $depouillement, bool $saisie = false): void
    {
        if ($depouillement->getGn()->getId() !== $gn->getId()) {
            throw $this->createNotFoundException();
        }

        $this->denyAccessUnlessGranted($saisie ? DepouillementVoter::SAISIR : DepouillementVoter::VOIR, $depouillement);
    }

    /**
     * Action sur le contenu physique de l'enveloppe (photos, étiquettes, contenu, actions) : réservée au staff, jamais au joueur
     * qui déclare son propre retour.
     */
    protected function verifierContenu(Gn $gn, Depouillement $depouillement): void
    {
        $this->verifier($gn, $depouillement, saisie: true);
        $this->denyAccessUnlessGranted(DepouillementVoter::CONTENU, $depouillement);
    }

    /**
     * L'utilisateur parcourt le dossier en joueur qui déclare son retour (il n'a pas la main sur le contenu physique de l'enveloppe).
     */
    protected function declarant(Depouillement $depouillement): bool
    {
        return !$this->isGranted(DepouillementVoter::CONTENU, $depouillement);
    }

    /**
     * Le dossier est en cours de saisie ET l'utilisateur a la main dessus (un joueur la perd quand un tiers reprend le dossier).
     */
    protected function saisissable(Depouillement $depouillement): bool
    {
        return $depouillement->getStatut()->isEditable() && $this->isGranted(DepouillementVoter::SAISIR, $depouillement);
    }

    /**
     * Le dossier attend sa validation et l'utilisateur est celui qui valide : il peut encore décider des lignes déclarées.
     */
    protected function enValidation(Depouillement $depouillement): bool
    {
        return DepouillementStatut::A_VALIDER === $depouillement->getStatut() && $this->isGranted(DepouillementVoter::VALIDER, $depouillement);
    }

    protected function utilisateur(): User
    {
        $utilisateur = $this->getUser();
        if (!$utilisateur instanceof User) {
            throw $this->createAccessDeniedException();
        }

        return $utilisateur;
    }

    /**
     * Contrôle le jeton CSRF d'un formulaire de l'écran. En cas d'échec, pose le message d'erreur et retourne false.
     */
    protected function jetonValide(Request $request, string $identifiant): bool
    {
        if ($this->isCsrfTokenValid($identifiant, $request->request->getString('_token'))) {
            return true;
        }

        $this->addFlash('error', 'Jeton de sécurité invalide.');

        return false;
    }

    /**
     * Affiche chaque erreur d'un formulaire invalide ou non soumis, en message d'erreur.
     */
    protected function flashErreurs(FormInterface $form): void
    {
        foreach ($form->getErrors(true) as $erreur) {
            $this->addFlash('error', $erreur instanceof FormError ? $erreur->getMessage() : 'Saisie invalide.');
        }
    }

    /**
     * @return array{gn: int|null, depouillement: int|null, etape: string}
     */
    protected function parametres(Depouillement $depouillement, DepouillementEtape $etape): array
    {
        return [
            'gn' => $depouillement->getGn()->getId(),
            'depouillement' => $depouillement->getId(),
            'etape' => $etape->value,
        ];
    }
}
