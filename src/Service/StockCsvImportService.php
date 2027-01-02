<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\StockHistorique;
use App\Entity\StockLocalisation;
use App\Entity\StockObjet;
use App\Entity\StockRangement;
use App\Entity\User;
use App\Repository\StockLocalisationRepository;
use App\Repository\StockObjetRepository;
use App\Repository\StockRangementRepository;
use App\Repository\StockTagRepository;
use Doctrine\DBAL\Exception as ErreurBase;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Import CSV des localisations, des rangements, des étiquettes et des objets.
 *
 * - Une ligne dont la clé (code ou numéro) existe déjà modifie la fiche, sinon elle la crée. Rien n'est jamais supprimé.
 * - Une colonne absente n'est pas touchée ; une cellule vide efface la valeur.
 * - Les règles sont celles des écrans : tout passe par les mêmes services. Un objet existant ne change donc pas de place
 *   ici, il se transfère.
 * - Tout ou rien : à la première erreur, aucun des fichiers n'est enregistré. La vérification fait exactement le même travail,
 *   puis l'annule.
 *
 * @phpstan-type RapportFichier array{nom: string, type: string, crees: int, modifies: int, inchanges: int, ignorees: list<string>, erreurs: list<array{ligne: int|null, cle: string, message: string}>, details: list<array{ligne: int, cle: string, action: string, colonnes: list<string>}>}
 */
final readonly class StockCsvImportService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ManagerRegistry $registre,
        private StockLocalisationRepository $localisationRepository,
        private StockRangementRepository $rangementRepository,
        private StockObjetRepository $objetRepository,
        private StockTagRepository $tagRepository,
        private StockLocalisationService $localisations,
        private StockRangementService $rangements,
        private StockObjetService $objets,
        private StockTagService $etiquettes,
    ) {
    }

    /**
     * @param list<array{nom: string, contenu: string}> $fichiers
     *
     * @return array{enregistre: bool, erreurs: int, changements: int, fichiers: list<RapportFichier>}
     */
    public function importer(array $fichiers, User $utilisateur, bool $enregistrer): array
    {
        /** @var array<int, RapportFichier> $rapports */
        $rapports = [];
        $contenus = [];
        foreach ($fichiers as $i => $fichier) {
            $rapports[$i] = ['nom' => $fichier['nom'], 'type' => '', 'crees' => 0, 'modifies' => 0, 'inchanges' => 0, 'ignorees' => [], 'erreurs' => [], 'details' => []];
            try {
                $contenu = StockCsvFormat::lire($fichier['contenu']);
                if (\in_array($contenu['type'], array_column($contenus, 'type'), true)) {
                    throw new \InvalidArgumentException(sprintf('Deux fichiers contiennent des %s : importez-les l’un après l’autre.', $contenu['type']));
                }
                $contenus[$i] = $contenu;
                $rapports[$i]['type'] = $contenu['type'];
                $rapports[$i]['ignorees'] = $contenu['ignorees'];
            } catch (\InvalidArgumentException $e) {
                $rapports[$i]['erreurs'][] = ['ligne' => null, 'cle' => '', 'message' => $e->getMessage()];
            }
        }

        // Les rangements ont besoin des localisations, et les objets de tout le reste
        $ordre = array_flip(array_keys(StockCsvFormat::COLONNES));
        uasort($contenus, static fn (array $a, array $b): int => $ordre[$a['type']] <=> $ordre[$b['type']]);

        $connexion = $this->entityManager->getConnection();
        $connexion->beginTransaction();
        $enregistre = false;
        try {
            foreach ($contenus as $i => $contenu) {
                $rapports[$i] = $this->importerFichier($contenu, $rapports[$i], $utilisateur);
            }
            $erreurs = array_sum(array_map(static fn (array $r): int => \count($r['erreurs']), $rapports));
            if ($enregistrer && 0 === $erreurs) {
                $connexion->commit();
                $enregistre = true;
            }
        } finally {
            if (!$enregistre) {
                $connexion->rollBack();
                // Ce que les services ont préparé en mémoire ne doit plus pouvoir partir en base
                $this->entityManager->isOpen() ? $this->entityManager->clear() : $this->registre->resetManager();
            }
        }

        ksort($rapports);

        return [
            'enregistre' => $enregistre,
            'erreurs' => $erreurs,
            'changements' => (int) array_sum(array_map(static fn (array $r): int => $r['crees'] + $r['modifies'], $rapports)),
            'fichiers' => array_values($rapports),
        ];
    }

    /**
     * @param array{type: string, lignes: array<int, array<string, string>>} $contenu
     * @param RapportFichier $rapport
     *
     * @return RapportFichier
     */
    private function importerFichier(array $contenu, array $rapport, User $utilisateur): array
    {
        $type = $contenu['type'];
        $tags = 'objets' === $type ? $this->tagsParLibelle() : [];
        $vues = [];

        foreach ($contenu['lignes'] as $numero => $brute) {
            $cle = trim(implode(' / ', array_map(static fn (string $c): string => $brute[$c], StockCsvFormat::CLES[$type])), ' /');
            try {
                $repere = mb_strtoupper($cle);
                if (isset($vues[$repere])) {
                    throw new \InvalidArgumentException(sprintf('Déjà présent à la ligne %d.', $vues[$repere]));
                }
                $vues[$repere] = $numero;

                $ligne = $this->normaliser($type, $brute);
                $changements = match ($type) {
                    'localisations' => $this->localisation($ligne),
                    'rangements' => $this->rangement($ligne, $utilisateur),
                    'etiquettes' => $this->etiquette($ligne),
                    default => $this->objet($ligne, $tags),
                };
            } catch (\InvalidArgumentException|\LogicException $e) {
                $rapport['erreurs'][] = ['ligne' => $numero, 'cle' => $cle, 'message' => $e->getMessage()];
                continue;
            } catch (ErreurBase) {
                // Après un refus de la base, Doctrine ne peut plus continuer
                $rapport['erreurs'][] = ['ligne' => $numero, 'cle' => $cle, 'message' => 'La base de données a refusé cette ligne. Les lignes suivantes n’ont pas été vérifiées.'];
                break;
            }

            if ('objets' === $type) {
                $this->oublierObjets();
            }

            if ([] === $changements) {
                ++$rapport['inchanges'];
                continue;
            }
            ++$rapport[null === $changements ? 'crees' : 'modifies'];
            $rapport['details'][] = [
                'ligne' => $numero,
                'cle' => $cle,
                'action' => null === $changements ? 'création' : 'modification',
                'colonnes' => array_map(StockCsvFormat::titre(...), $changements ?? []),
            ];
        }

        return $rapport;
    }

    /**
     * @param array<string, string> $ligne
     *
     * @return list<string>|null
     */
    private function etiquette(array $ligne): ?array
    {
        $famille = '' === $ligne['famille'] ? null : $ligne['famille'];
        $tag = $this->tagRepository->findOneByNom($ligne['nom'], $famille);
        if (null === $tag) {
            $this->etiquettes->creer($ligne['nom'], $ligne['description'] ?? null, 'non' !== ($ligne['actif'] ?? 'oui'), $famille);

            return null;
        }

        $avant = StockCsvExportService::ligneTag($tag);
        // La famille et le nom ont servi à trouver l'étiquette : ils ne changent pas
        $changements = self::changements(array_diff_key($ligne, ['famille' => 1, 'nom' => 1]), $avant);
        if ([] !== $changements) {
            $apres = $ligne + $avant;
            $this->etiquettes->modifier($tag, (string) $tag->getNom(), $apres['description'], (bool) StockCsvFormat::valeur('actif', $apres['actif']), $tag->getFamille());
        }

        return $changements;
    }

    /**
     * @param array<string, string> $brute
     *
     * @return array<string, string>
     */
    private function normaliser(string $type, array $brute): array
    {
        foreach (StockCsvFormat::CLES[$type] as $cle) {
            if ('' === $brute[$cle] && 'famille' !== $cle) {
                throw new \InvalidArgumentException(sprintf('%s : cette cellule est obligatoire.', StockCsvFormat::titre($cle)));
            }
        }

        $ligne = [];
        foreach ($brute as $cle => $valeur) {
            $ligne[$cle] = StockCsvFormat::normaliser($cle, $valeur);
        }
        if (isset($ligne['code'])) {
            $ligne['code'] = StockLocalisationService::normaliserCode($ligne['code']);
        }

        return $ligne;
    }

    /**
     * @param array<string, string> $ligne
     *
     * @return list<string>|null colonnes modifiées, null pour une création
     */
    private function localisation(array $ligne): ?array
    {
        $localisation = $this->localisationRepository->findOneByCode($ligne['code']);
        if (null === $localisation) {
            $this->localisations->creer($ligne['nom'] ?? '', $ligne['code'], $ligne['description'] ?? null, 'non' !== ($ligne['actif'] ?? 'oui'));

            return null;
        }

        $avant = StockCsvExportService::ligneLocalisation($localisation);
        $changements = self::changements($ligne, $avant);
        if ([] !== $changements) {
            $apres = $ligne + $avant;
            $this->localisations->modifier($localisation, $apres['nom'], $apres['description'], (bool) StockCsvFormat::valeur('actif', $apres['actif']));
        }

        return $changements;
    }

    /**
     * @param array<string, string> $ligne
     *
     * @return list<string>|null
     */
    private function rangement(array $ligne, User $utilisateur): ?array
    {
        $localisation = $this->chercherLocalisation($ligne['localisation']);
        $rangement = $this->rangementRepository->findOneByCodeEtLocalisation($ligne['code'], $localisation);
        $texte = static fn (array $valeurs, string $cle): ?string => '' === ($valeurs[$cle] ?? '') ? null : $valeurs[$cle];
        if (null === $rangement) {
            $this->rangements->creer($localisation, $ligne['code'], $texte($ligne, 'type'), $texte($ligne, 'couleur'), $texte($ligne, 'commentaire'), 'non' !== ($ligne['actif'] ?? 'oui'));

            return null;
        }

        $avant = StockCsvExportService::ligneRangement($rangement);
        $changements = self::changements($ligne, $avant);
        if ([] !== $changements) {
            $apres = $ligne + $avant;
            $actif = (bool) StockCsvFormat::valeur('actif', $apres['actif']);
            $this->rangements->modifier($rangement, $ligne['code'], $texte($apres, 'type'), $texte($apres, 'couleur'), $texte($apres, 'commentaire'), $actif, $localisation, $utilisateur);
        }

        return $changements;
    }

    /**
     * @param array<string, string> $ligne
     * @param array<string, array{int, string}> $tags
     *
     * @return list<string>|null
     */
    private function objet(array $ligne, array $tags): ?array
    {
        if ('' === ($ligne['statut'] ?? null)) {
            unset($ligne['statut']);
        }
        $idsTags = null;
        if (isset($ligne['tags'])) {
            [$ligne['tags'], $idsTags] = self::tags($ligne['tags'], $tags);
        }
        if ('0' === ($ligne['nombre'] ?? '') && 'En stock' === ($ligne['statut'] ?? '')) {
            throw new \InvalidArgumentException('Une quantité nulle impose le statut « Hors stock ».');
        }

        $objet = $this->objetRepository->findOneBy(['numero' => $ligne['numero']]);
        if (null === $objet) {
            $this->creerObjet($ligne, $idsTags ?? []);

            return null;
        }

        $avant = StockCsvExportService::ligneObjet($objet);
        $changements = self::changements($ligne, $avant);
        if ([] !== array_intersect($changements, ['localisation', 'rangement'])) {
            throw new \InvalidArgumentException(sprintf('Cet objet est rangé en %s : un import ne déplace pas un objet existant. Utilisez « Transférer » dans sa fiche, ou remettez cet emplacement dans le fichier.', trim(
                $avant['localisation'] . ' / ' . $avant['rangement'],
                ' /',
            )));
        }
        if ([] !== $changements) {
            $donnees = [];
            foreach (array_diff($changements, ['tags', 'statut']) as $cle) {
                $donnees[$cle] = StockCsvFormat::valeur($cle, $ligne[$cle]);
            }
            $this->objets->modifier($objet, $donnees + $this->statutVoulu($ligne), \in_array('tags', $changements, true) ? $idsTags : null);
            $this->retablirStatut($objet, $ligne);
        }

        return $changements;
    }

    /**
     * @param array<string, string> $ligne
     * @param list<int>             $tags
     */
    private function creerObjet(array $ligne, array $tags): void
    {
        $ligne = array_filter($ligne, static fn (string $valeur): bool => '' !== $valeur);
        $localisation = $this->chercherLocalisation($ligne['localisation'] ?? throw new \InvalidArgumentException('Localisation : obligatoire pour créer un objet.'));
        $rangement = null;
        if (isset($ligne['rangement'])) {
            $rangement = $this->rangementRepository->findOneByCodeEtLocalisation($ligne['rangement'], $localisation) ?? throw new \InvalidArgumentException(sprintf(
                'Le rangement « %s » n’existe pas dans la localisation « %s ».',
                $ligne['rangement'],
                $localisation->getCode(),
            ));
        }

        $donnees = [];
        foreach (array_diff_key($ligne, array_flip(['localisation', 'rangement', 'statut', 'tags'])) as $cle => $valeur) {
            $donnees[$cle] = StockCsvFormat::valeur($cle, $valeur);
        }
        $objet = $this->objets->creer(['localisation' => $localisation, 'rangement' => $rangement] + $donnees, $tags);
        $this->retablirStatut($objet, $ligne);
    }

    /**
     * @param array<string, string> $ligne
     *
     * @return array<string, string>
     */
    private function statutVoulu(array $ligne): array
    {
        return '' === ($ligne['statut'] ?? '') ? [] : ['statut' => $ligne['statut']];
    }

    /**
     * La quantité fait parfois changer le statut toute seule : le fichier a le dernier mot.
     *
     * @param array<string, string> $ligne
     */
    private function retablirStatut(StockObjet $objet, array $ligne): void
    {
        $voulu = $this->statutVoulu($ligne);
        if ([] !== $voulu && StockCsvExportService::ligneObjet($objet)['statut'] !== $voulu['statut']) {
            $this->objets->modifier($objet, $voulu);
        }
    }

    /**
     * Les fiches déjà écrites sont retirées de la mémoire de Doctrine, qui les recontrôlerait toutes à chaque ligne suivante.
     */
    private function oublierObjets(): void
    {
        $enMemoire = $this->entityManager->getUnitOfWork()->getIdentityMap();
        foreach ([StockObjet::class, StockHistorique::class] as $classe) {
            foreach ($enMemoire[$classe] ?? [] as $entite) {
                $this->entityManager->detach($entite);
            }
        }
    }

    private function chercherLocalisation(string $code): StockLocalisation
    {
        return (
            $this->localisationRepository->findOneByCode($code) ?? throw new \InvalidArgumentException(sprintf(
                'La localisation « %s » n’existe pas. Importez d’abord (ou en même temps) le fichier des localisations.',
                $code,
            ))
        );
    }

    /**
     * @param array<string, string> $ligne
     * @param array<string, string> $avant
     *
     * @return list<string>
     */
    private static function changements(array $ligne, array $avant): array
    {
        // Les clés ont servi à trouver la fiche : elles ne changent pas
        unset($ligne['code'], $ligne['numero']);

        return array_values(array_filter(array_keys($ligne), static fn (string $cle): bool => $ligne[$cle] !== $avant[$cle]));
    }

    /**
     * @return array<string, array{int, string}> « famille : nom », ou le nom seul s'il n'existe qu'une fois, en minuscules => [identifiant, libellé]
     */
    private function tagsParLibelle(): array
    {
        $libelles = [];
        $noms = [];
        foreach ($this->tagRepository->findAll() as $tag) {
            $libelles[mb_strtolower(StockCsvExportService::libelleTag($tag))] = [(int) $tag->getId(), StockCsvExportService::libelleTag($tag)];
            $noms[mb_strtolower((string) $tag->getNom())][] = [(int) $tag->getId(), StockCsvExportService::libelleTag($tag)];
        }

        return $libelles + array_map(static fn (array $t): array => $t[0], array_filter($noms, static fn (array $t): bool => 1 === \count($t)));
    }

    /**
     * @param array<string, array{int, string}> $connues
     *
     * @return array{string, list<int>} écriture normalisée, identifiants
     */
    private static function tags(string $saisie, array $connues): array
    {
        $choisies = [];
        foreach (array_filter(array_map(trim(...), explode('|', $saisie)), static fn (string $t): bool => '' !== $t) as $libelle) {
            [$id, $officiel] = $connues[mb_strtolower($libelle)] ?? throw new \InvalidArgumentException(sprintf(
                'L’étiquette « %s » n’existe pas (ou son nom existe dans plusieurs familles : écrivez « Famille : Nom »).',
                $libelle,
            ));
            $choisies[$id] = $officiel;
        }
        $ids = array_keys($choisies);
        sort($choisies);

        return [implode(StockCsvFormat::SEPARATEUR_TAGS, $choisies), $ids];
    }
}
