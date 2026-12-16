<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\DemandeDonnees;
use App\Entity\ExportDonnees;
use App\Entity\User;
use App\Enum\DemandeDonneesStatut;
use App\Enum\DemandeDonneesType;
use App\Enum\DonneesBloc;
use App\Enum\PersonnageChoix;
use App\Repository\DemandeDonneesRepository;
use App\Service\Rgpd\DemandeDonneesMailer;
use App\Service\Rgpd\DemandeDonneesService;
use App\Service\Rgpd\ExportLienService;
use App\Service\Rgpd\LienConfirmationService;
use DateTimeImmutable;
use DomainException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Exception\ExpiredSignedUriException;
use Symfony\Component\HttpFoundation\Exception\SignedUriException;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * « Mes données » : demande d'export, d'effacement ou de désactivation par la personne elle-même (RGPD).
 *
 * Ouvert à tout compte connecté. Toutes les actions sont limitées au propriétaire de la demande.
 */
// @mago-expect lint:too-many-methods
// @mago-expect lint:cyclomatic-complexity
// @mago-expect lint:kan-defect
#[IsGranted('ROLE_USER')]
final class MesDonneesController extends AbstractController
{
    // @mago-expect lint:excessive-parameter-list
    public function __construct(
        private readonly DemandeDonneesService $service,
        private readonly DemandeDonneesMailer $mailer,
        private readonly DemandeDonneesRepository $demandeRepository,
        private readonly ExportLienService $exportLien,
        private readonly EntityManagerInterface $entityManager,
        private readonly UriSigner $uriSigner,
        private readonly LienConfirmationService $lienConfirmation,
        private readonly LoggerInterface $logger,
    ) {
    }

    #[Route('/mes-donnees', name: 'mes_donnees.index', methods: ['GET'])]
    public function index(): Response
    {
        $user = $this->utilisateur();
        $apercu = $this->service->apercu($user);

        $exports = $this->entityManager
            ->getRepository(ExportDonnees::class)
            ->createQueryBuilder('e')
            ->join('e.demande', 'd')
            ->andWhere('d.user = :user')
            ->andWhere('e.revoqueLe IS NULL')
            ->andWhere("e.fichier <> ''")
            ->andWhere('e.expireLe > :now')
            ->setParameter('user', $user)
            ->setParameter('now', new DateTimeImmutable())
            ->orderBy('e.expireLe', 'ASC')
            ->getQuery()
            ->getResult();

        return $this->render('mes_donnees/index.twig', [
            'apercu' => $apercu,
            'demandes' => $this->demandeRepository->findBy(['user' => $user], ['demandeeLe' => 'DESC']),
            'exports' => $exports,
            'types' => DemandeDonneesType::proposables(),
            'blocs' => array_values(array_filter(DonneesBloc::cases(), static fn (DonneesBloc $b): bool => DonneesBloc::COMPTE !== $b)),
            'choix' => PersonnageChoix::cases(),
            'jours' => ['min' => ExportDonnees::JOURS_MIN, 'max' => ExportDonnees::JOURS_MAX, 'defaut' => ExportDonnees::JOURS_DEFAUT],
            'contact' => DemandeDonneesMailer::CONTACT,
        ]);
    }

    #[Route('/mes-donnees/demande', name: 'mes_donnees.demande', methods: ['POST'])]
    public function demande(Request $request): RedirectResponse
    {
        $this->exigerCsrf($request, 'mes_donnees_demande');
        $user = $this->utilisateur();

        $type = DemandeDonneesType::tryFrom((string) $request->request->get('type'));
        $choixParDefaut = PersonnageChoix::tryFrom((string) $request->request->get('choix_defaut', PersonnageChoix::CONSERVER->value));
        if (!$type instanceof DemandeDonneesType || !$type->proposable() || !$choixParDefaut instanceof PersonnageChoix) {
            return $this->refuser('La demande contient une valeur inconnue, merci de recommencer.');
        }

        $blocs = [];
        foreach ($request->request->all('blocs') as $valeur) {
            $bloc = is_string($valeur) ? DonneesBloc::tryFrom($valeur) : null;
            if (!$bloc instanceof DonneesBloc) {
                return $this->refuser('La demande contient un bloc de données inconnu, merci de recommencer.');
            }
            $blocs[] = $bloc;
        }

        $choixPersonnages = [];
        foreach ($request->request->all('choix') as $id => $valeur) {
            $choix = is_string($valeur) ? PersonnageChoix::tryFrom($valeur) : null;
            if (!$choix instanceof PersonnageChoix || !is_numeric($id)) {
                return $this->refuser('Le choix pour un personnage est inconnu, merci de recommencer.');
            }
            $choixPersonnages[(int) $id] = $choix;
        }

        if (DemandeDonneesType::EFFACEMENT_PARTIEL === $type && [] === array_filter($blocs, static fn (DonneesBloc $b): bool => DonneesBloc::COMPTE !== $b)) {
            return $this->refuser('Cochez au moins un bloc de données à effacer.');
        }

        $jours = filter_var($request->request->get('export_jours', ExportDonnees::JOURS_DEFAUT), FILTER_VALIDATE_INT);
        if (false === $jours || $jours < ExportDonnees::JOURS_MIN || $jours > ExportDonnees::JOURS_MAX) {
            return $this->refuser(sprintf('La durée de validité du lien doit être comprise entre %d et %d jours.', ExportDonnees::JOURS_MIN, ExportDonnees::JOURS_MAX));
        }

        try {
            $demande = $this->service->creer($user, $type, $blocs, $choixPersonnages, $choixParDefaut, $request->request->getBoolean('export_avant'), $jours);
        } catch (DomainException) {
            return $this->refuser('Une demande est déjà en cours : annulez-la ou attendez son traitement avant d\'en faire une autre.');
        }

        $this->envoyerLien($demande, sprintf(
            'Demande %s enregistrée. Un e-mail vient de vous être envoyé : cliquez sur le lien qu\'il contient (valable 48 h) pour la confirmer.',
            $demande->getReference(),
        ));

        return $this->redirectToRoute('mes_donnees.index', [], Response::HTTP_SEE_OTHER);
    }

    /** Nouveau lien de confirmation (le précédent a expiré, ou le mail n'est jamais arrivé). */
    #[Route('/mes-donnees/{id}/renvoyer', name: 'mes_donnees.renvoyer', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function renvoyer(Request $request, int $id): RedirectResponse
    {
        $this->exigerCsrf($request, 'mes_donnees_renvoyer_' . $id);
        $demande = $this->demandeDuProprietaire($id);

        if (DemandeDonneesStatut::EN_ATTENTE_CONFIRMATION !== $demande->getStatut()) {
            return $this->refuser(sprintf('La demande %s n\'attend plus de confirmation.', $demande->getReference()));
        }

        $this->envoyerLien($demande, sprintf('Un nouveau lien de confirmation (valable 48 h) pour la demande %s vient de vous être envoyé par e-mail.', $demande->getReference()));

        return $this->redirectToRoute('mes_donnees.index', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/mes-donnees/confirmer/{id}', name: 'mes_donnees.confirmer', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function confirmer(Request $request, int $id): RedirectResponse
    {
        $demande = $this->demandeRepository->find($id);
        if (!$demande instanceof DemandeDonnees) {
            throw $this->createAccessDeniedException();
        }

        try {
            $this->uriSigner->verify($request);
        } catch (ExpiredSignedUriException) {
            return $this->refuser(
                'Ce lien de confirmation a expiré. Demandez-en un nouveau avec le bouton « Renvoyer le lien de confirmation » de la demande en cours (connecté avec le compte qui a fait la demande).',
            );
        } catch (SignedUriException) {
            return $this->refuser('Ce lien de confirmation n\'est pas valide. Utilisez le dernier lien reçu, ou demandez-en un nouveau depuis la demande en cours.');
        }

        // Le lien est valide mais ouvert depuis un autre compte (par exemple celui d'un administrateur) : seule la personne confirme.
        if ($demande->getUser() !== $this->getUser()) {
            return $this->refuser(
                'Ce lien de confirmation concerne un autre compte que celui avec lequel vous êtes connecté. Déconnectez-vous, puis ouvrez à nouveau le lien en vous connectant avec le compte qui a fait la demande : lui seul peut la confirmer.',
            );
        }

        if (DemandeDonneesStatut::EN_ATTENTE_CONFIRMATION !== $demande->getStatut()) {
            $this->addFlash('info', sprintf('La demande %s n\'attend plus de confirmation (statut : %s).', $demande->getReference(), $demande->getStatut()->libelle()));

            return $this->redirectToRoute('mes_donnees.index', [], Response::HTTP_SEE_OTHER);
        }

        $user = $this->utilisateur();
        try {
            $export = $this->service->confirmer($demande);
        } catch (\Throwable $exception) {
            // La confirmation est enregistrée (statut confirmé), seule la génération de l'export a échoué.
            $this->logger->error('Export RGPD en échec à la confirmation', ['demande' => $demande->getReference(), 'exception' => $exception]);
            $this->addFlash('warning', sprintf(
                'Demande %s confirmée, mais votre export n\'a pas pu être préparé. La gestion peut le relancer : écrivez à %s en indiquant ce numéro.',
                $demande->getReference(),
                DemandeDonneesMailer::CONTACT,
            ));
            if ($demande->getType()->efface()) {
                $this->envoyerSansBloquer(fn () => $this->mailer->envoyerAccuseConfirmation($user, $demande));
            }

            return $this->redirectToRoute('mes_donnees.index', [], Response::HTTP_SEE_OTHER);
        }

        if (null !== $export) {
            $avantEffacement = $demande->getType()->efface();
            // Le lien est montré tout de suite : le jeton clair n'existe qu'à cet instant, même si le mail échoue.
            $this->addFlash('export_lien', $this->generateUrl('mes_donnees.export', ['jeton' => $export['jeton']]));
            $this->envoyerSansBloquer(fn () => $this->mailer->envoyerExportPret($user, $demande, $export['export'], $export['jeton'], $avantEffacement));
            $this->addFlash(
                'success',
                $avantEffacement
                    ? sprintf(
                        'Demande %s confirmée : votre export est prêt, le lien de téléchargement vous a été envoyé par e-mail. Téléchargez-le avant l\'effacement : celui-ci attend votre téléchargement, l\'expiration du lien ou sa révocation (et la fin du délai de rétractation de 24 h).',
                        $demande->getReference(),
                    )
                    : sprintf('Demande %s confirmée : votre export est prêt, le lien de téléchargement vous a été envoyé par e-mail.', $demande->getReference()),
            );
        } elseif ($demande->getType()->efface()) {
            $this->addFlash('success', sprintf('Demande %s confirmée. L\'exécution est possible dans 24 h : vous pouvez annuler jusque-là.', $demande->getReference()));
        } else {
            $this->addFlash('success', sprintf('Demande %s confirmée.', $demande->getReference()));
        }

        // Accusé de confirmation, sauf pour un export seul : le mail « export prêt » en tient lieu.
        if ($demande->getType()->efface() || DemandeDonneesType::DESACTIVATION === $demande->getType()) {
            $this->envoyerSansBloquer(fn () => $this->mailer->envoyerAccuseConfirmation($user, $demande));
        }

        return $this->redirectToRoute('mes_donnees.index', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/mes-donnees/{id}/annuler', name: 'mes_donnees.annuler', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function annuler(Request $request, int $id): RedirectResponse
    {
        $this->exigerCsrf($request, 'mes_donnees_annuler_' . $id);
        $demande = $this->demandeDuProprietaire($id);

        if ($demande->getStatut()->estTerminee()) {
            return $this->refuser('Cette demande est déjà terminée, elle ne peut plus être annulée.');
        }

        $this->service->annuler($demande);
        $this->addFlash('success', sprintf('Demande %s annulée.', $demande->getReference()));
        $this->envoyerSansBloquer(fn () => $this->mailer->envoyerAnnulation($this->utilisateur(), $demande));

        return $this->redirectToRoute('mes_donnees.index', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/mes-donnees/export/{jeton}', name: 'mes_donnees.export', requirements: ['jeton' => '[A-Za-z0-9]+'], methods: ['GET'])]
    public function telecharger(string $jeton): Response
    {
        $export = $this->exportLien->trouverValide($jeton);
        if (!$export instanceof ExportDonnees || $export->getDemande()->getUser() !== $this->getUser()) {
            throw $this->createNotFoundException();
        }

        $chemin = $this->exportLien->cheminAbsolu($export);
        if (null === $chemin) {
            throw $this->createNotFoundException();
        }

        $this->exportLien->enregistrerTelechargement($export);

        $reponse = new BinaryFileResponse($chemin);
        $reponse->headers->set('Content-Type', 'application/zip');
        $reponse->setContentDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, sprintf('donnees-%s.zip', $export->getDemande()->getReference()));
        $reponse->headers->set('Cache-Control', 'private, no-store');

        return $reponse;
    }

    #[Route('/mes-donnees/export/{id}/revoquer', name: 'mes_donnees.export.revoquer', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function revoquer(Request $request, int $id): RedirectResponse
    {
        $this->exigerCsrf($request, 'mes_donnees_revoquer_' . $id);
        $export = $this->entityManager->find(ExportDonnees::class, $id);
        if (!$export instanceof ExportDonnees || $export->getDemande()->getUser() !== $this->getUser()) {
            throw $this->createAccessDeniedException();
        }

        $this->exportLien->revoquer($export);
        $this->addFlash('success', 'Le lien de téléchargement a été révoqué et le fichier supprimé.');

        return $this->redirectToRoute('mes_donnees.index', [], Response::HTTP_SEE_OTHER);
    }

    /** Envoie le lien de confirmation ; un échec d'envoi ne défait pas la demande et propose le renvoi. */
    private function envoyerLien(DemandeDonnees $demande, string $succes): void
    {
        try {
            $this->lienConfirmation->envoyer($demande);
            $this->addFlash('success', $succes);
        } catch (\Throwable $exception) {
            $this->logger->error('Envoi du lien de confirmation RGPD en échec', ['demande' => $demande->getReference(), 'exception' => $exception]);
            $this->addFlash('warning', sprintf(
                'Demande %s enregistrée, mais l\'e-mail de confirmation n\'a pas pu être envoyé. Réessayez plus tard avec le bouton « Renvoyer le lien de confirmation », ou écrivez à %s.',
                $demande->getReference(),
                DemandeDonneesMailer::CONTACT,
            ));
        }
    }

    /** Un mail d'information qui échoue ne bloque jamais la demande : il est journalisé. */
    private function envoyerSansBloquer(callable $envoi): void
    {
        try {
            $envoi();
        } catch (\Throwable $exception) {
            $this->logger->error('Envoi RGPD en échec', ['exception' => $exception]);
        }
    }

    private function utilisateur(): User
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        return $user;
    }

    private function demandeDuProprietaire(int $id): DemandeDonnees
    {
        $demande = $this->demandeRepository->find($id);
        if (!$demande instanceof DemandeDonnees || $demande->getUser() !== $this->getUser()) {
            throw $this->createAccessDeniedException();
        }

        return $demande;
    }

    private function exigerCsrf(Request $request, string $id): void
    {
        if (!$this->isCsrfTokenValid($id, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }
    }

    private function refuser(string $message): RedirectResponse
    {
        $this->addFlash('error', $message);

        return $this->redirectToRoute('mes_donnees.index', [], Response::HTTP_SEE_OTHER);
    }
}
