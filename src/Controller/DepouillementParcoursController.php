<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Depouillement;
use App\Entity\Gn;
use App\Enum\DepouillementEtape;
use App\Enum\DepouillementType;
use App\Enum\ActionFinOpus;
use App\Form\Depouillement\ContenuGroupeType;
use App\Form\Depouillement\ContenuJoueurType;
use App\Form\Depouillement\DeclarationJoueurType;
use App\Service\ContenuGroupe;
use App\Security\Voter\DepouillementVoter;
use App\Service\DepouillementGroupeService;
use App\Service\DepouillementOrdresService;
use App\Service\DepouillementSuiviGroupeService;
use App\Service\DepouillementRetourGroupeService;
use App\Service\RetourGroupe;
use App\Form\Depouillement\RetourGroupeType;
use App\Form\Depouillement\DepouillementEtiquetteType;
use App\Form\Depouillement\DepouillementRemarquesType;
use App\Service\CompteursEnveloppe;
use App\Service\DecisionsDeclaration;
use App\Service\DepouillementContenuService;
use App\Service\DepouillementDeclarationService;
use App\Service\DepouillementDecisionService;
use App\Service\DepouillementService;
use App\Service\PiecesAttendues;
use App\Service\EtiquetteSaisie;
use App\Service\ActionFinOpusResultat;
use App\Service\ActionsFinOpusRegles;
use App\Service\ContenuJoueur;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Parcours par étapes d'un dépouillement : reprise, étapes, fin de saisie.
 *
 * Fonctionnalité en cours de développement : réservée à ROLE_BETA_TEST (voir docs/beta/role-beta-test.md).
 */
// @mago-expect lint:cyclomatic-complexity
// @mago-expect lint:too-many-methods
#[IsGranted('ROLE_BETA_TEST', message: 'Fonctionnalité en cours de test.')]
final class DepouillementParcoursController extends AbstractDepouillementController
{
    /**
     * Demande de reprise : un autre dépouilleur a cette enveloppe en cours.
     */
    #[Route('/gn/{gn}/depouillement/{depouillement}/reprise', name: 'depouillement.reprise', requirements: ['gn' => '\d+', 'depouillement' => '\d+'], methods: ['GET'])]
    public function repriseAction(Gn $gn, Depouillement $depouillement): Response
    {
        $this->verifier($gn, $depouillement);

        return $this->render('depouillement/reprise.twig', [
            'gn' => $gn,
            'depouillement' => $depouillement,
        ]);
    }

    /**
     * Le dépouilleur courant prend la suite (l'ancien reste dans l'historique).
     */
    #[Route('/gn/{gn}/depouillement/{depouillement}/reprendre', name: 'depouillement.reprendre', requirements: ['gn' => '\d+', 'depouillement' => '\d+'], methods: ['POST'])]
    public function reprendreAction(Request $request, Gn $gn, Depouillement $depouillement, DepouillementService $depouillementService): Response
    {
        $this->verifier($gn, $depouillement, saisie: true);
        $liste = $this->redirectToRoute('depouillement.index', ['gn' => $gn->getId()], 303);

        if (!$this->jetonValide($request, 'depouillement_reprendre_' . $depouillement->getId())) {
            return $liste;
        }

        if (!$depouillementService->reprendre($depouillement, $this->utilisateur())) {
            $this->addFlash('error', 'Ce dépouillement n\'est plus en cours de saisie.');

            return $liste;
        }

        return $this->redirectToRoute('depouillement.etape', $this->parametres($depouillement, DepouillementEtape::IDENTIFICATION), 303);
    }

    /**
     * Une étape du parcours : identification, photos, contenu (étiquettes et enveloppe de joueur), remarques, récapitulatif.
     */
    // @mago-expect lint:excessive-parameter-list
    #[Route('/gn/{gn}/depouillement/{depouillement}/etape/{etape}', name: 'depouillement.etape', requirements: ['gn' => '\d+', 'depouillement' => '\d+'], methods: ['GET', 'POST'])]
    public function etapeAction(
        Request $request,
        Gn $gn,
        Depouillement $depouillement,
        DepouillementEtape $etape,
        DepouillementService $depouillementService,
        DepouillementContenuService $contenuService,
        DepouillementGroupeService $groupeService,
        PiecesAttendues $piecesAttendues,
        DepouillementDeclarationService $declarationService,
        DepouillementDecisionService $decisionService,
        DepouillementRetourGroupeService $retourGroupeService,
        DepouillementOrdresService $ordresService,
        DepouillementSuiviGroupeService $suiviService,
    ): Response {
        $this->verifier($gn, $depouillement);

        $declarant = $this->declarant($depouillement);
        $etapes = DepouillementEtape::pourType($depouillement->getType(), $declarant);
        if (!\in_array($etape, $etapes, strict: true)) {
            throw $this->createNotFoundException();
        }

        $modifiable = $this->saisissable($depouillement);
        $form = null;

        if (DepouillementEtape::REMARQUES === $etape && $modifiable) {
            $form = $this->createForm(DepouillementRemarquesType::class, ['remarques' => $depouillement->getRemarques()]);
            $form->handleRequest($request);

            if ($form->isSubmitted() && $form->isValid()) {
                /** @var array{remarques: ?string} $data */
                $data = $form->getData();
                $depouillementService->enregistrerRemarques($depouillement, $data['remarques'], $this->utilisateur());

                return $this->redirectToRoute('depouillement.etape', $this->parametres($depouillement, $etape->suivante($depouillement->getType(), $declarant) ?? $etape), 303);
            }
        }

        return $this->render('depouillement/etape.twig', [
            'gn' => $gn,
            'depouillement' => $depouillement,
            'etape' => $etape,
            'etapes' => $etapes,
            'declarant' => $declarant,
            'position' => $etape->position($depouillement->getType(), $declarant),
            'precedente' => $etape->precedente($depouillement->getType(), $declarant),
            'suivante' => $etape->suivante($depouillement->getType(), $declarant),
            'modifiable' => $modifiable,
            'form' => $form,
            'formEtiquette' => $this->formulaireEtiquette($depouillement, $etape),
            'avertissementGroupe' => $this->avertissementGroupe($depouillement, $depouillementService),
            ...$this->contenuJoueur($depouillement, $etape, $contenuService, $piecesAttendues),
            ...$this->declaration($depouillement, $etape, $declarationService, $decisionService),
            ...$this->contenuGroupe($depouillement, $etape, $groupeService),
            ...$this->retourGroupe($depouillement, $etape, $retourGroupeService, $ordresService, $suiviService),
        ]);
    }

    /**
     * Fin de saisie : le dépouillement passe en "à valider".
     */
    #[Route('/gn/{gn}/depouillement/{depouillement}/terminer', name: 'depouillement.terminer', requirements: ['gn' => '\d+', 'depouillement' => '\d+'], methods: ['POST'])]
    public function terminerAction(Request $request, Gn $gn, Depouillement $depouillement, DepouillementService $depouillementService): Response
    {
        $this->verifier($gn, $depouillement, saisie: true);
        $redirection = $this->redirectToRoute('depouillement.etape', $this->parametres($depouillement, DepouillementEtape::RECAPITULATIF), 303);

        if (!$this->jetonValide($request, 'depouillement_terminer_' . $depouillement->getId())) {
            return $redirection;
        }

        if (!$depouillementService->terminerSaisie($depouillement, $this->utilisateur())) {
            $this->addFlash('error', 'Ce dépouillement n\'est plus en cours de saisie.');

            return $redirection;
        }

        $this->addFlash('success', 'Dépouillement terminé : il est en attente de validation.');

        return $redirection;
    }

    /**
     * Variables de l'étape Contenu d'une enveloppe de joueur : contenu enregistré, formulaire (si modifiable) et contrôle des
     * six actions de fin d'Opus.
     *
     * @return array<string, mixed>
     */
    private function contenuJoueur(Depouillement $depouillement, DepouillementEtape $etape, DepouillementContenuService $contenuService, PiecesAttendues $piecesAttendues): array
    {
        if (
            !in_array($etape, [DepouillementEtape::CONTENU, DepouillementEtape::ACTIONS, DepouillementEtape::DECLARATION, DepouillementEtape::RECAPITULATIF], strict: true)
            || DepouillementType::JOUEUR !== $depouillement->getType()
        ) {
            return [];
        }

        $contenu = $contenuService->lireContenuJoueur($depouillement);

        // Première visite de l'étape des actions : les choix sont proposés d'après les ressources trouvées, le dépouilleur vérifie.
        $preselection = DepouillementEtape::ACTIONS === $etape && $this->saisissable($depouillement) && !$contenu->actionsDecidees;
        if ($preselection) {
            $contenu->preselectionnerActions();
        }

        $resultats = $contenuService->evaluerActions($contenu);
        $profil = DepouillementEtape::CONTENU === $etape ? $piecesAttendues->pour($depouillement) : ['pieces' => [], 'profil' => ''];

        return [
            'piecesAttendues' => $profil['pieces'],
            'profilPersonnage' => $profil['profil'],
            'contenuJoueur' => $contenu,
            'formContenuJoueur' => $this->formulaireContenuJoueur($depouillement, $etape, $contenu),
            'trouveLibelles' => CompteursEnveloppe::nonNulles($contenu->surplus),
            'surplusLibelles' => CompteursEnveloppe::nonNulles(ActionsFinOpusRegles::surplusNet(
                $contenu->surplus,
                array_map(static fn (ActionFinOpusResultat $resultat): string => $resultat->statut->value, $resultats),
            )),
            'actionsPreselectionnees' => $preselection,
            'resultatsActions' => $resultats,
            'anomaliesContenu' => $contenuService->anomalies($contenu, $depouillement),
            'actionsFinOpus' => ActionFinOpus::cases(),
        ];
    }

    /**
     * Formulaire de l'étape Contenu ou Actions de fin d'Opus (chacune ne modifie que ses champs), si la saisie est modifiable.
     */
    private function formulaireContenuJoueur(Depouillement $depouillement, DepouillementEtape $etape, ContenuJoueur $contenu): ?FormInterface
    {
        $portion = match ($etape) {
            DepouillementEtape::CONTENU => ContenuJoueurType::PORTION_CONTENU,
            DepouillementEtape::ACTIONS => ContenuJoueurType::PORTION_ACTIONS,
            DepouillementEtape::DECLARATION => ContenuJoueurType::PORTION_DECLARATION,
            default => null,
        };
        if (null === $portion || !$this->saisissable($depouillement)) {
            return null;
        }

        return $this->createForm(ContenuJoueurType::class, $contenu, [
            'portion' => $portion,
            'action' => $this->generateUrl('depouillement.contenu_joueur', ['gn' => $depouillement->getGn()->getId(), 'depouillement' => $depouillement->getId(), 'portion' => $portion]),
        ]);
    }

    /**
     * Variables de l'étape Déclaration (et du récapitulatif) d'un dossier de joueur : sa déclaration, le formulaire si le dossier est
     * modifiable par l'utilisateur, et la provenance de ce qui a été déclaré.
     *
     * @return array<string, mixed>
     */
    private function declaration(Depouillement $depouillement, DepouillementEtape $etape, DepouillementDeclarationService $declarationService, DepouillementDecisionService $decisionService): array
    {
        if (!\in_array($etape, [DepouillementEtape::DECLARATION, DepouillementEtape::RECAPITULATIF], strict: true) || DepouillementType::JOUEUR !== $depouillement->getType()) {
            return [];
        }

        $declaration = $declarationService->lire($depouillement);

        return [
            'declaration' => $declaration,
            'formDeclaration' => DepouillementEtape::DECLARATION === $etape && $this->saisissable($depouillement)
                ? $this->createForm(DeclarationJoueurType::class, $declaration, [
                    'action' => $this->generateUrl('depouillement.declaration', ['gn' => $depouillement->getGn()->getId(), 'depouillement' => $depouillement->getId()]),
                ])
                : null,
            'suiviDeclaration' => DecisionsDeclaration::resume(DecisionsDeclaration::depuis($depouillement->getDonnees())),
            'lignesDeclaration' => $decisionService->lignes($depouillement),
            'peutDecider' => !$this->declarant($depouillement) && ($this->saisissable($depouillement) || $this->enValidation($depouillement)),
        ];
    }

    /**
     * Variables de l'étape Retour du groupe (et du récapitulatif) d'un dossier de groupe : titres et ordres, formulaire si modifiable.
     *
     * @return array<string, mixed>
     */
    private function retourGroupe(
        Depouillement $depouillement,
        DepouillementEtape $etape,
        DepouillementRetourGroupeService $retourGroupeService,
        DepouillementOrdresService $ordresService,
        DepouillementSuiviGroupeService $suiviService,
    ): array {
        if (!\in_array($etape, [DepouillementEtape::RETOUR_GROUPE, DepouillementEtape::RECAPITULATIF], strict: true) || DepouillementType::GROUPE !== $depouillement->getType()) {
            return [];
        }

        $retour = $retourGroupeService->lire($depouillement);

        return [
            'retourGroupe' => $retour,
            'titresGroupe' => RetourGroupe::TITRES,
            'phasesOrdres' => $ordresService->phases($depouillement),
            'suiviGroupe' => $suiviService->suivi($depouillement),
            'statutsCloture' => DepouillementSuiviGroupeService::STATUTS,
            'peutCloturer' => $this->isGranted(DepouillementVoter::VALIDER, $depouillement),
            'peutValiderOrdres' => $this->saisissable($depouillement) && $this->isGranted(DepouillementVoter::VALIDER_ORDRES, $depouillement),
            'formRetourGroupe' => DepouillementEtape::RETOUR_GROUPE === $etape && $this->saisissable($depouillement)
                ? $this->createForm(RetourGroupeType::class, $retour, [
                    'action' => $this->generateUrl('depouillement.retour_groupe', ['gn' => $depouillement->getGn()->getId(), 'depouillement' => $depouillement->getId()]),
                ])
                : null,
        ];
    }

    /**
     * Variables de l'étape Contenu d'une enveloppe de groupe : contenu enregistré, formulaire (si modifiable) et reliquat.
     *
     * @return array<string, mixed>
     */
    private function contenuGroupe(Depouillement $depouillement, DepouillementEtape $etape, DepouillementGroupeService $groupeService): array
    {
        if (!in_array($etape, [DepouillementEtape::CONTENU, DepouillementEtape::RECAPITULATIF], strict: true) || DepouillementType::GROUPE !== $depouillement->getType()) {
            return [];
        }

        $contenu = $groupeService->lireContenuGroupe($depouillement);

        return [
            'contenuGroupe' => $contenu,
            'formContenuGroupe' => DepouillementEtape::CONTENU === $etape && $this->saisissable($depouillement)
                ? $this->createForm(ContenuGroupeType::class, $contenu, [
                    'action' => $this->generateUrl('depouillement.contenu_groupe', ['gn' => $depouillement->getGn()->getId(), 'depouillement' => $depouillement->getId()]),
                ])
                : null,
            'reliquat' => $groupeService->reliquat($depouillement),
            'materielGroupe' => ContenuGroupe::MATERIEL,
        ];
    }

    /**
     * Formulaire d'ajout d'une étiquette, pour l'étape Contenu d'un dépouillement encore modifiable.
     */
    private function formulaireEtiquette(Depouillement $depouillement, DepouillementEtape $etape): ?FormInterface
    {
        if (DepouillementEtape::ETIQUETTES !== $etape || !$this->saisissable($depouillement)) {
            return null;
        }

        return $this->createForm(DepouillementEtiquetteType::class, new EtiquetteSaisie(), [
            'recherche_url' => $this->generateUrl('depouillement.etiquette.recherche', ['gn' => $depouillement->getGn()->getId()]),
            'action' => $this->generateUrl('depouillement.etiquette.add', ['gn' => $depouillement->getGn()->getId(), 'depouillement' => $depouillement->getId()]),
        ]);
    }

    /**
     * Nombre d'enveloppes de joueurs encore en cours, pour rappeler que celle du groupe se traite en dernier (0 = pas d'avertissement).
     */
    private function avertissementGroupe(Depouillement $depouillement, DepouillementService $depouillementService): int
    {
        if (DepouillementType::GROUPE !== $depouillement->getType() || !$this->saisissable($depouillement)) {
            return 0;
        }

        return $depouillementService->nombreEnveloppesJoueursEnCours($depouillement);
    }
}
