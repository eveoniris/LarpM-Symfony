<?php

declare(strict_types=1);

namespace App\Controller\GestionStock;

use App\Service\StockCsvExportService;
use App\Service\StockSauvegardeService;
use App\Service\StockSuppressionService;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Suppression en masse, depuis « Import / export » (par localisation), la liste des objets ou celle des étiquettes (cases cochées).
 * Deux confirmations successives : le résumé, puis trois mots à recopier. Le choix est gardé en session entre les pages.
 */
#[IsGranted('STOCK_ADMIN')]
#[Route('/gestion-stock/suppression')]
class SuppressionController extends GestionStockController
{
    private const string SESSION = 'gs_suppression';
    private const int DUREE = 1800;

    private const array MOTS = [
        'abeille',
        'armure',
        'balade',
        'bateau',
        'bougie',
        'boussole',
        'branche',
        'cabane',
        'caillou',
        'carotte',
        'chapeau',
        'cheval',
        'citron',
        'cloche',
        'colline',
        'couleur',
        'couronne',
        'crayon',
        'dragon',
        'escalier',
        'falaise',
        'farine',
        'feuille',
        'fontaine',
        'fromage',
        'galette',
        'grenouille',
        'guitare',
        'hibou',
        'horloge',
        'jardin',
        'lanterne',
        'lavande',
        'licorne',
        'losange',
        'marmite',
        'miroir',
        'montagne',
        'moulin',
        'navire',
        'noisette',
        'nuage',
        'orange',
        'panier',
        'papillon',
        'parchemin',
        'pirate',
        'potion',
        'renard',
        'ruisseau',
        'sablier',
        'sifflet',
        'soleil',
        'tambour',
        'tempo',
        'tortue',
        'tulipe',
        'village',
        'violon',
        'voyage',
    ];

    public function __construct(
        private readonly StockSuppressionService $suppressions,
        private readonly StockSauvegardeService $sauvegardes,
        private readonly StockCsvExportService $exports,
    ) {
    }

    #[Route('', name: 'gestion_stock.csv.suppression', methods: ['GET'])]
    public function choisir(): Response
    {
        return $this->afficher('suppression/choix.twig', ['localisations' => $this->exports->nombresObjets()]);
    }

    /**
     * Reçoit les cases cochées : localisations[] (et « tout » pour supprimer aussi les lieux), objets[] ou etiquettes[].
     */
    #[Route('/preparer', name: 'gestion_stock.csv.suppression.preparer', methods: ['POST'])]
    public function preparer(Request $request): Response
    {
        $this->verifierJeton($request);
        [$champ, $retour, $oubli] = match ($request->request->get('origine')) {
            'objets' => ['objets', 'gestion_stock.objet.liste', 'Cochez au moins un objet.'],
            'etiquettes' => ['etiquettes', 'gestion_stock.tag.liste', 'Cochez au moins une étiquette.'],
            default => ['localisations', 'gestion_stock.csv.suppression', 'Cochez au moins une localisation.'],
        };
        $ids = self::entiers($request, $champ);
        if ([] === $ids) {
            $this->addFlash('danger', $oubli);

            return $this->redirectToRoute($retour, [], 303);
        }

        $request->getSession()->set(self::SESSION, [
            'objets' => match ($champ) {
                'objets' => $ids,
                'localisations' => $this->suppressions->objetsDesLocalisations($ids),
                default => [],
            },
            'localisations' => 'localisations' === $champ && 'tout' === $request->request->get('quoi') ? $ids : [],
            'tags' => 'etiquettes' === $champ ? $ids : [],
            'retour' => $retour,
            'mots' => null,
            'limite' => time() + self::DUREE,
        ]);

        return $this->redirectToRoute('gestion_stock.csv.suppression.resume', [], 303);
    }

    #[Route('/resume', name: 'gestion_stock.csv.suppression.resume', methods: ['GET'])]
    public function resume(Request $request): Response
    {
        $choix = $this->choix($request);
        if (null === $choix) {
            return $this->expiree();
        }

        return $this->afficher('suppression/resume.twig', ['analyse' => $this->suppressions->analyser($choix['objets'], $choix['localisations'], $choix['tags']), 'retour' => $choix['retour']]);
    }

    /** Première confirmation acceptée : trois mots sont tirés au sort. */
    #[Route('/resume', name: 'gestion_stock.csv.suppression.accepter', methods: ['POST'])]
    public function accepter(Request $request): Response
    {
        $this->verifierJeton($request);
        $choix = $this->choix($request);
        if (null === $choix) {
            return $this->expiree();
        }
        $this->tirerLesMots($request, $choix);

        return $this->redirectToRoute('gestion_stock.csv.suppression.mots', [], 303);
    }

    #[Route('/mots', name: 'gestion_stock.csv.suppression.mots', methods: ['GET'])]
    public function mots(Request $request): Response
    {
        $choix = $this->choix($request);
        if (null === $choix || null === $choix['mots']) {
            return $this->expiree();
        }
        $analyse = $this->suppressions->analyser($choix['objets'], $choix['localisations'], $choix['tags']);

        return $this->afficher('suppression/mots.twig', ['mots' => $choix['mots'], 'analyse' => $analyse, 'retour' => $choix['retour']]);
    }

    /** Seconde confirmation : les trois mots, puis la sauvegarde et la suppression. */
    #[Route('/mots', name: 'gestion_stock.csv.suppression.executer', methods: ['POST'])]
    public function supprimer(Request $request): Response
    {
        $this->verifierJeton($request);
        $choix = $this->choix($request);
        if (null === $choix || null === $choix['mots']) {
            return $this->expiree();
        }

        $saisie = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $request->request->getString('mots'))));
        if ($saisie !== $choix['mots']) {
            $this->tirerLesMots($request, $choix);
            $this->addFlash('danger', 'Les trois mots ne correspondent pas : rien n’a été supprimé. Recopiez les nouveaux mots.');

            return $this->redirectToRoute('gestion_stock.csv.suppression.mots', [], 303);
        }

        // Le choix ne sert qu'une fois
        $request->getSession()->remove(self::SESSION);
        $bilan = null;
        $reussi = $this->executer(function () use ($choix, &$bilan): void {
            $bilan = $this->suppressions->supprimer($choix['objets'], $choix['localisations'], $choix['tags']);
        });
        if ($reussi && null !== $bilan) {
            $this->addFlash('success', sprintf(
                '%s. Sauvegarde : %s (onglet « Import / export », partie « Sauvegarder »).',
                self::phrase('Supprimé', $bilan['objets'], $bilan['localisations'], $bilan['tags']),
                $bilan['sauvegarde'],
            ));
            if (($bilan['conserves'] + $bilan['localisationsConservees'] + $bilan['tagsConserves']) > 0) {
                $this->addFlash('warning', self::phrase('Conservé, car encore utilisé', $bilan['conserves'], $bilan['localisationsConservees'], $bilan['tagsConserves']) . '.');
            }
        }

        return $this->redirectToRoute($choix['retour'], [], 303);
    }

    #[Route('/annuler', name: 'gestion_stock.csv.suppression.annuler', methods: ['POST'])]
    public function annuler(Request $request): Response
    {
        $retour = $this->choix($request)['retour'] ?? 'gestion_stock.csv.suppression';
        $request->getSession()->remove(self::SESSION);
        $this->addFlash('info', 'Suppression annulée : rien n’a été modifié.');

        return $this->redirectToRoute($retour, [], 303);
    }

    #[Route('/sauvegardes/{nom<' . StockSauvegardeService::MOTIF_NOM . '>}', name: 'gestion_stock.csv.sauvegarde', methods: ['GET'])]
    public function telecharger(string $nom): Response
    {
        $chemin = $this->sauvegardes->chemin($nom) ?? throw $this->createNotFoundException('Sauvegarde introuvable.');
        $reponse = $this->file($chemin, $nom, HeaderUtils::DISPOSITION_ATTACHMENT);
        $reponse->headers->set('Cache-Control', 'no-store');

        return $reponse;
    }

    /**
     * @return array{objets: list<int>, localisations: list<int>, tags: list<int>, retour: string, mots: string|null, limite: int}|null
     */
    private function choix(Request $request): ?array
    {
        /** @var array{objets: list<int>, localisations: list<int>, tags: list<int>, retour: string, mots: string|null, limite: int}|null $choix */
        $choix = $request->getSession()->get(self::SESSION);

        return null !== $choix && $choix['limite'] >= time() ? $choix : null;
    }

    /**
     * @param array<string, mixed> $choix
     */
    private function tirerLesMots(Request $request, array $choix): void
    {
        $mots = self::MOTS;
        $tires = [];
        while (\count($tires) < 3) {
            $tires[] = array_splice($mots, random_int(0, \count($mots) - 1), 1)[0];
        }
        $request->getSession()->set(self::SESSION, ['mots' => implode(' ', $tires)] + $choix);
    }

    private function expiree(): Response
    {
        $this->addFlash('warning', 'Cette demande de suppression a expiré ou est déjà terminée. Recommencez votre choix.');

        return $this->redirectToRoute('gestion_stock.csv.suppression', [], 303);
    }

    private function verifierJeton(Request $request): void
    {
        if (!$this->isCsrfTokenValid('gs_suppression', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton de sécurité invalide.');
        }
    }

    private static function phrase(string $debut, int $objets, int $localisations, int $tags): string
    {
        $parties = [];
        foreach (['objet(s)' => $objets, 'localisation(s)' => $localisations, 'étiquette(s)' => $tags] as $libelle => $nombre) {
            if ($nombre > 0) {
                $parties[] = $nombre . ' ' . $libelle;
            }
        }

        return $debut . ' : ' . implode(', ', $parties);
    }

    /**
     * @return list<int>
     */
    private static function entiers(Request $request, string $champ): array
    {
        $valeurs = array_filter((array) ($request->request->all()[$champ] ?? []), is_scalar(...));

        return array_values(array_unique(array_filter(array_map(intval(...), $valeurs), static fn (int $id): bool => $id > 0)));
    }
}
