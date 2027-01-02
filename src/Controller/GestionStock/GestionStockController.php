<?php

declare(strict_types=1);

namespace App\Controller\GestionStock;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController as BaseController;
use App\Entity\User;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Service\Attribute\Required;

/**
 * Socle commun des écrans « Gestion du stock » (/gestion-stock).
 * Les écrans ne contiennent pas de logique métier : ils appellent les services Stock*Service.
 */
abstract class GestionStockController extends BaseController
{
    private ?ManagerRegistry $registre = null;
    private bool $gestionnaireFerme = false;

    #[Required]
    public function setRegistreDoctrine(ManagerRegistry $registre): void
    {
        $this->registre = $registre;
    }

    protected function utilisateur(): User
    {
        $utilisateur = $this->getUser();

        if (!$utilisateur instanceof User) {
            throw $this->createAccessDeniedException('Utilisateur non identifié.');
        }

        return $utilisateur;
    }

    /**
     * Exécute une action métier. Retourne true si elle a réussi ; sinon affiche le motif du refus
     * (message d'erreur) et retourne false.
     */
    protected function executer(callable $action, ?string $messageSucces = null): bool
    {
        try {
            $action();
        } catch (\InvalidArgumentException|\LogicException $e) {
            return $this->echec($e->getMessage());
        } catch (UniqueConstraintViolationException) {
            return $this->echec('Cette valeur est déjà utilisée : l’enregistrement n’a pas été effectué.');
        }

        if (null !== $messageSucces) {
            $this->addFlash('success', $messageSucces);
        }

        return true;
    }

    private function echec(string $message): bool
    {
        $this->addFlash('danger', $message);
        $this->verifierGestionnaire();

        return false;
    }

    /**
     * Si Doctrine a dû se fermer à cause de l'erreur, on le remet en état de servir la page suivante.
     */
    private function verifierGestionnaire(): void
    {
        if (null === $this->registre) {
            return;
        }

        foreach ($this->registre->getManagers() as $nom => $gestionnaire) {
            if (method_exists($gestionnaire, 'isOpen') && !$gestionnaire->isOpen()) {
                $this->gestionnaireFerme = true;
                $this->registre->resetManager((string) $nom);
            }
        }
    }

    /**
     * Après une erreur qui a fermé Doctrine, la page ne peut pas être réaffichée directement :
     * on recharge la même adresse (le message d'erreur reste affiché).
     */
    protected function rechargerSiNecessaire(Request $request): ?Response
    {
        return $this->gestionnaireFerme ? $this->redirect($request->getUri()) : null;
    }

    /**
     * Charge une fiche par son identifiant (page « introuvable » si elle n'existe pas).
     *
     * @template T of object
     *
     * @param class-string<T> $classe
     *
     * @return T
     */
    protected function charger(string $classe, int $id): object
    {
        $objet = $this->registre?->getManager()->find($classe, $id);

        if (null === $objet) {
            throw $this->createNotFoundException('Élément introuvable.');
        }

        return $objet;
    }

    protected function numeroPage(Request $request): int
    {
        return max(1, (int) $request->query->get('page', 1));
    }

    /**
     * Nombre de lignes par page demandé dans l'adresse (parPage), parmi ceux proposés ; sinon le premier.
     *
     * @param non-empty-list<int> $tailles
     */
    protected function lignesParPage(Request $request, array $tailles): int
    {
        $demande = (int) $request->query->get('parPage', 0);

        return in_array($demande, $tailles, true) ? $demande : $tailles[0];
    }

    /**
     * @param array<string, mixed> $parametres
     */
    protected function afficher(string $gabarit, array $parametres = []): Response
    {
        return $this->render('gestion_stock/' . $gabarit, $parametres);
    }
}
