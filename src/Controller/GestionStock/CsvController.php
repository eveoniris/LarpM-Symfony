<?php

declare(strict_types=1);

namespace App\Controller\GestionStock;

use App\Service\StockCsvExportService;
use App\Service\StockCsvFormat;
use App\Service\StockCsvImportService;
use App\Service\StockSauvegardeService;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Onglet « Import / export » : fichiers CSV des localisations, des rangements, des étiquettes et des objets, sauvegardes.
 * L'import se fait en deux temps : vérification (rien n'est écrit), puis confirmation.
 */
#[IsGranted('STOCK_ADMIN')]
#[Route('/gestion-stock/import-export')]
class CsvController extends GestionStockController
{
    private const int TAILLE_MAX = 3 * 1024 * 1024;

    public function __construct(
        private readonly StockCsvExportService $exports,
        private readonly StockCsvImportService $imports,
        private readonly StockSauvegardeService $sauvegardes,
    ) {
    }

    #[Route('', name: 'gestion_stock.csv', methods: ['GET'])]
    public function page(): Response
    {
        $this->sauvegardes->purger();

        return $this->afficher('csv.twig', ['types' => array_keys(StockCsvFormat::COLONNES), 'rapport' => null, 'sauvegardes' => $this->sauvegardes->lister()]);
    }

    /**
     * Sauvegarde complète, téléchargée sur l'ordinateur de la personne. Rien n'est gardé sur le serveur.
     */
    #[Route('/sauvegarde-complete.zip', name: 'gestion_stock.csv.sauvegarde_complete', methods: ['GET'])]
    public function sauvegarderEnLocal(): Response
    {
        $chemin = null;
        $reussi = $this->executer(function () use (&$chemin): void {
            $chemin = $this->sauvegardes->completeTemporaire();
        });
        if (!$reussi || null === $chemin) {
            return $this->redirectToRoute('gestion_stock.csv');
        }

        $reponse = $this->file($chemin, sprintf('gestion-stock-complet-%s.zip', date('Y-m-d_His')))->deleteFileAfterSend();
        $reponse->headers->set('Cache-Control', 'no-store');

        return $reponse;
    }

    /**
     * Choix avant l'export des objets : tous, ou ceux de certaines localisations.
     */
    #[Route('/objets', name: 'gestion_stock.csv.objets', methods: ['GET'])]
    public function choisirObjets(): Response
    {
        $localisations = $this->exports->nombresObjets();

        return $this->afficher('csv_objets.twig', ['localisations' => $localisations, 'total' => array_sum(array_column($localisations, 'objets'))]);
    }

    #[Route('/objets-par-localisation.csv', name: 'gestion_stock.csv.export_selection', methods: ['GET'])]
    public function exporterSelection(Request $request): Response
    {
        $choix = array_map(intval(...), array_filter((array) ($request->query->all()['localisations'] ?? []), is_scalar(...)));
        $codes = [];
        foreach ($this->exports->nombresObjets() as ['localisation' => $localisation]) {
            if (\in_array($localisation->getId(), $choix, true)) {
                $codes[(int) $localisation->getId()] = (string) $localisation->getCode();
            }
        }
        if ([] === $codes) {
            $this->addFlash('danger', 'Cochez au moins une localisation, ou choisissez « Tout exporter ».');

            return $this->redirectToRoute('gestion_stock.csv.objets');
        }

        return $this->telecharger('objets-' . (\count($codes) <= 3 ? implode('-', $codes) : 'selection'), $this->exports->exporter('objets', array_keys($codes)));
    }

    #[Route('/{type<localisations|rangements|etiquettes|objets>}.csv', name: 'gestion_stock.csv.export', methods: ['GET'])]
    public function exporter(string $type): Response
    {
        return $this->telecharger($type, $this->exports->exporter($type));
    }

    private function telecharger(string $nom, string $contenu): Response
    {
        return new Response($contenu, headers: [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, sprintf('stock-%s-%s.csv', $nom, date('Y-m-d'))),
            'Cache-Control' => 'no-store',
        ]);
    }

    #[Route('', name: 'gestion_stock.csv.import', methods: ['POST'])]
    public function importer(Request $request): Response
    {
        $retour = $this->redirectToRoute('gestion_stock.csv', [], 303);
        if (!$this->isCsrfTokenValid('gs_csv', (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Action refusée (jeton de sécurité invalide). Réessayez.');

            return $retour;
        }

        $confirme = $request->request->has('donnees');
        $fichiers = $confirme ? $this->fichiersVerifies((string) $request->request->get('donnees')) : $this->fichiersEnvoyes($request);
        if ([] === $fichiers) {
            $this->addFlash('danger', 'Choisissez au moins un fichier CSV (3 Mo au maximum en tout).');

            return $retour;
        }

        $rapport = $this->imports->importer($fichiers, $this->utilisateur(), $confirme);
        if ($rapport['enregistre']) {
            foreach ($rapport['fichiers'] as $f) {
                $this->addFlash('success', sprintf('Import des %s : %d création(s), %d modification(s), %d ligne(s) inchangée(s).', $f['type'], $f['crees'], $f['modifies'], $f['inchanges']));
            }

            return $retour;
        }

        return $this->afficher('csv.twig', [
            'types' => array_keys(StockCsvFormat::COLONNES),
            'rapport' => $rapport,
            'sauvegardes' => $this->sauvegardes->lister(),
            'donnees' =>
                0 === $rapport['erreurs'] && $rapport['changements'] > 0
                    ? json_encode(array_map(static fn (array $f): array => ['nom' => mb_scrub($f['nom']), 'contenu' => base64_encode($f['contenu'])], $fichiers), JSON_THROW_ON_ERROR)
                    : null,
        ]);
    }

    /**
     * @return list<array{nom: string, contenu: string}>
     */
    private function fichiersEnvoyes(Request $request): array
    {
        $envoyes = $request->files->all()['fichiers'] ?? [];
        $fichiers = [];
        $taille = 0;
        foreach (\is_array($envoyes) ? $envoyes : [] as $fichier) {
            if (!$fichier instanceof UploadedFile || !$fichier->isValid()) {
                return [];
            }
            $taille += (int) $fichier->getSize();
            if ($taille > self::TAILLE_MAX) {
                return [];
            }
            $fichiers[] = ['nom' => $fichier->getClientOriginalName(), 'contenu' => $fichier->getContent()];
        }

        return $fichiers;
    }

    /**
     * Fichiers déjà vérifiés, renvoyés par la page de confirmation. Ils sont entièrement recontrôlés.
     *
     * @return list<array{nom: string, contenu: string}>
     */
    private function fichiersVerifies(string $donnees): array
    {
        $fichiers = [];
        $liste = json_decode($donnees, true);
        foreach (\is_array($liste) ? $liste : [] as $fichier) {
            $contenu = \is_array($fichier) && \is_string($fichier['contenu'] ?? null) ? base64_decode($fichier['contenu'], true) : false;
            if (false === $contenu || \strlen($contenu) > self::TAILLE_MAX) {
                return [];
            }
            $fichiers[] = ['nom' => \is_string($fichier['nom'] ?? null) ? $fichier['nom'] : '', 'contenu' => $contenu];
        }

        return $fichiers;
    }
}
