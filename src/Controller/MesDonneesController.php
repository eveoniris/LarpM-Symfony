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
use DateInterval;
use DateTimeImmutable;
use DomainException;
use Doctrine\ORM\EntityManagerInterface;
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
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * « Mes données » : demande d'export, d'effacement ou de désactivation par la personne elle-même (RGPD).
 *
 * Réservé à ROLE_BETA_TEST le temps du test. Toutes les actions sont limitées au propriétaire de la demande.
 */
// @mago-expect lint:too-many-methods
// @mago-expect lint:cyclomatic-complexity
#[IsGranted('ROLE_USER')]
#[IsGranted('ROLE_BETA_TEST', message: 'Fonctionnalité en cours de test.')]
final class MesDonneesController extends AbstractController
{
    /** Validité du lien de confirmation envoyé par mail. */
    private const string VALIDITE_CONFIRMATION = 'PT48H';

    // @mago-expect lint:excessive-parameter-list
    public function __construct(
        private readonly DemandeDonneesService $service,
        private readonly DemandeDonneesMailer $mailer,
        private readonly DemandeDonneesRepository $demandeRepository,
        private readonly ExportLienService $exportLien,
        private readonly EntityManagerInterface $entityManager,
        private readonly UriSigner $uriSigner,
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
            'types' => DemandeDonneesType::cases(),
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
        if (!$type instanceof DemandeDonneesType || !$choixParDefaut instanceof PersonnageChoix) {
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

        $expire = (new DateTimeImmutable())->add(new DateInterval(self::VALIDITE_CONFIRMATION));
        $url = $this->uriSigner->sign($this->generateUrl('mes_donnees.confirmer', ['id' => $demande->getId()], UrlGeneratorInterface::ABSOLUTE_URL), $expire);
        $this->mailer->envoyerConfirmation($user, $demande, $url, $expire);

        $this->addFlash('success', sprintf(
            'Demande %s enregistrée. Un e-mail vient de vous être envoyé : cliquez sur le lien qu\'il contient (valable 48 h) pour la confirmer.',
            $demande->getReference(),
        ));

        return $this->redirectToRoute('mes_donnees.index', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/mes-donnees/confirmer/{id}', name: 'mes_donnees.confirmer', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function confirmer(Request $request, int $id): RedirectResponse
    {
        $demande = $this->demandeDuProprietaire($id);

        try {
            $this->uriSigner->verify($request);
        } catch (ExpiredSignedUriException) {
            return $this->refuser('Ce lien de confirmation a expiré. Annulez la demande puis refaites-la pour recevoir un nouveau lien.');
        } catch (SignedUriException) {
            return $this->refuser('Ce lien de confirmation n\'est pas valide.');
        }

        if (DemandeDonneesStatut::EN_ATTENTE_CONFIRMATION !== $demande->getStatut()) {
            $this->addFlash('info', sprintf('La demande %s n\'attend plus de confirmation (statut : %s).', $demande->getReference(), $demande->getStatut()->libelle()));

            return $this->redirectToRoute('mes_donnees.index', [], Response::HTTP_SEE_OTHER);
        }

        $user = $this->utilisateur();
        $export = $this->service->confirmer($demande);

        if (null !== $export) {
            $avantEffacement = $demande->getType()->efface();
            $this->mailer->envoyerExportPret($user, $demande, $export['export'], $export['jeton'], $avantEffacement);
            $this->addFlash(
                'success',
                $avantEffacement
                    ? sprintf(
                        'Demande %s confirmée : votre export est prêt, le lien de téléchargement vous a été envoyé par e-mail. Téléchargez-le avant l\'effacement : celui-ci attend votre téléchargement, l\'expiration du lien ou sa révocation (et la fin du délai de rétractation de 24 h).',
                        $demande->getReference(),
                    )
                    : sprintf('Demande %s confirmée : votre export est prêt, le lien de téléchargement vous a été envoyé par e-mail.', $demande->getReference()),
            );
            $this->addFlash('export_lien', $this->generateUrl('mes_donnees.export', ['jeton' => $export['jeton']]));
        } elseif ($demande->getType()->efface()) {
            $this->addFlash('success', sprintf('Demande %s confirmée. L\'exécution est possible dans 24 h : vous pouvez annuler jusque-là.', $demande->getReference()));
        } else {
            $this->addFlash('success', sprintf('Demande %s confirmée.', $demande->getReference()));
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
