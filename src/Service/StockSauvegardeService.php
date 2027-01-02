<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\StockHistorique;
use App\Entity\StockMouvement;
use App\Entity\StockObjet;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Sauvegardes du stock faites avant une suppression en masse et gardées sur le serveur, hors du dossier public.
 *
 * Chaque sauvegarde est un fichier ZIP : les localisations, les rangements, les étiquettes et les objets de tout le stock en CSV
 * (réimportables), les mouvements et l'historique en CSV (pour mémoire), la photo et la facture des objets supprimés.
 * Elle est effacée automatiquement au bout de 6 mois (commande app:stock:purger-sauvegardes, et à chaque visite de l'onglet).
 *
 * completeTemporaire() prépare une sauvegarde de TOUTE la gestion de stock, à télécharger : elle n'est pas gardée sur le serveur.
 */
final readonly class StockSauvegardeService
{
    public const string MOTIF_NOM = 'stock_\d{4}-\d{2}-\d{2}_\d{6}_[0-9a-f]{6}\.zip';

    public const string DUREE = '6 months';

    private const string LISEZMOI = <<<'TXT'
        Sauvegarde complète de la gestion de stock.

        reimportable/   localisations, rangements, étiquettes et objets : à remettre avec l'onglet « Import / export », partie « Importer ».
        tables/         contenu brut de toutes les tables du stock, dossiers d'emprunt et demandes compris (pour un administrateur technique).
        photos/         une photo par objet, nommée avec le numéro de l'objet.
        factures/       les factures d'achat.
        mouvements.csv, historique.csv : suivi des objets, pour lecture.

        Une valeur qui commence par = + - ou @ est précédée d'une apostrophe, pour qu'Excel ne la prenne pas pour une formule.

        ATTENTION : ce fichier contient les coordonnées des emprunteurs. Gardez-le en lieu sûr, ne le transmettez pas et supprimez-le
        quand il ne sert plus : l'effacement automatique du site ne s'applique pas à une copie sur votre ordinateur.
        TXT;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private StockCsvExportService $exports,
        private StockPhotoService $photos,
        private StockFactureService $factures,
        private Filesystem $filesystem,
        #[Autowire('%stock.sauvegardes_dir%')]
        private string $dossier,
    ) {
    }

    /**
     * @param iterable<StockObjet> $objets objets dont la photo et la facture doivent être gardées
     *
     * @return string nom du fichier créé
     */
    public function creer(iterable $objets): string
    {
        $this->purger();
        $nom = sprintf('stock_%s_%s.zip', date('Y-m-d_His'), bin2hex(random_bytes(3)));
        if (!$this->ecrire($this->dossier . '/' . $nom, $this->fichesReimportables('') + $this->suivis(), $objets)) {
            $this->supprimer($nom);

            throw new \LogicException('La sauvegarde n’a pas pu être écrite sur le serveur : rien n’a été supprimé.');
        }

        return $nom;
    }

    /**
     * Toute la gestion de stock : fichiers réimportables, contenu brut de chaque table stock_*, toutes les photos et factures.
     *
     * @return string chemin d'un fichier temporaire, à supprimer après l'envoi
     */
    public function completeTemporaire(): string
    {
        $connexion = $this->entityManager->getConnection();
        // Une seule transaction : toutes les tables sont lues dans le même état, même si quelqu'un travaille en même temps
        $connexion->beginTransaction();

        try {
            $contenus = ['LISEZMOI.txt' => self::LISEZMOI] + $this->fichesReimportables('reimportable/') + $this->suivis();
            foreach ($connexion->createSchemaManager()->introspectTableNames() as $table) {
                $nom = $table->getUnqualifiedName()->getValue();
                if (str_starts_with($nom, 'stock_')) {
                    $contenus['tables/' . $nom . '.csv'] = $this->table($nom);
                }
            }
            $objets = $this->entityManager->getRepository(StockObjet::class)->findAll();
        } finally {
            $connexion->rollBack();
        }

        $chemin = $this->filesystem->tempnam(sys_get_temp_dir(), 'stock', '.zip');
        $this->filesystem->remove($chemin);
        if (!$this->ecrire($chemin, $contenus, $objets)) {
            $this->filesystem->remove($chemin);

            throw new \LogicException('La sauvegarde n’a pas pu être préparée : il manque peut-être de la place sur le serveur.');
        }

        return $chemin;
    }

    /**
     * Efface les sauvegardes de plus de 6 mois.
     *
     * @return int nombre de sauvegardes effacées (ou à effacer en simulation)
     */
    public function purger(\DateTimeImmutable $maintenant = new \DateTimeImmutable(), bool $appliquer = true): int
    {
        $nombre = 0;
        foreach ($this->lister() as $sauvegarde) {
            if ($sauvegarde['expiration'] <= $maintenant) {
                ++$nombre;
                if ($appliquer) {
                    $this->supprimer($sauvegarde['nom']);
                }
            }
        }

        return $nombre;
    }

    /**
     * Écrit le fichier ZIP puis le relit.
     *
     * @param array<string, string> $contenus
     * @param iterable<StockObjet>  $objets
     */
    private function ecrire(string $chemin, array $contenus, iterable $objets): bool
    {
        $zip = new \ZipArchive();

        try {
            $this->filesystem->mkdir(\dirname($chemin), 0o750);
            $reussi = true === $zip->open($chemin, \ZipArchive::CREATE | \ZipArchive::EXCL);
        } catch (IOException) {
            return false;
        }
        if (!$reussi) {
            return false;
        }

        foreach ($contenus as $fichier => $contenu) {
            $reussi = $zip->addFromString($fichier, $contenu) && $reussi;
        }
        foreach ($objets as $objet) {
            foreach (['photos' => $this->photos->chemin($objet), 'factures' => $this->factures->chemin($objet)] as $sousDossier => $source) {
                if (null !== $source) {
                    $numero = (string) preg_replace('/[^A-Za-z0-9_-]+/', '_', (string) $objet->getNumero());
                    $nom = sprintf('%s/%s_%d.%s', $sousDossier, $numero, $objet->getId(), pathinfo($source, \PATHINFO_EXTENSION));
                    // Images et PDF sont déjà compressés : les recompresser ferait perdre du temps pour rien
                    $reussi = $zip->addFile($source, $nom) && $zip->setCompressionName($nom, \ZipArchive::CM_STORE) && $reussi;
                }
            }
        }

        return $zip->close() && $reussi && $this->estComplete($chemin, $contenus);
    }

    /** @return array<string, string> */
    private function fichesReimportables(string $dossier): array
    {
        $contenus = [];
        foreach (array_keys(StockCsvFormat::COLONNES) as $type) {
            $contenus[$dossier . $type . '.csv'] = $this->exports->exporter($type);
        }

        return $contenus;
    }

    /** @return array<string, string> */
    private function suivis(): array
    {
        return ['mouvements.csv' => $this->mouvements(), 'historique.csv' => $this->historique()];
    }

    /**
     * Contenu brut d'une table, avec toutes ses colonnes. $table vient de la base elle-même, jamais d'une saisie.
     */
    private function table(string $table): string
    {
        $connexion = $this->entityManager->getConnection();
        $resultat = $connexion->executeQuery('SELECT * FROM ' . $connexion->quoteSingleIdentifier($table));
        $lignes = [];
        for ($i = 0; $i < $resultat->columnCount(); ++$i) {
            $lignes[0][] = $resultat->getColumnName($i);
        }
        foreach ($resultat->iterateNumeric() as $ligne) {
            $lignes[] = array_map(static fn (mixed $valeur): string => \is_scalar($valeur) ? (string) $valeur : '', $ligne);
        }

        return InterJeuExportFichier::csv($lignes);
    }

    /**
     * @return list<array{nom: string, date: \DateTimeImmutable, expiration: \DateTimeImmutable, octets: int}> de la plus récente à la plus ancienne
     */
    public function lister(): array
    {
        $sauvegardes = [];
        $noms = is_dir($this->dossier) ? scandir($this->dossier, \SCANDIR_SORT_DESCENDING) : [];
        foreach (false === $noms ? [] : $noms as $nom) {
            $chemin = $this->chemin($nom);
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d_His', substr($nom, 6, 17));
            if (null !== $chemin && false !== $date) {
                $sauvegardes[] = ['nom' => $nom, 'date' => $date, 'expiration' => $date->modify('+' . self::DUREE), 'octets' => (int) filesize($chemin)];
            }
        }

        return $sauvegardes;
    }

    /** Chemin complet d'une sauvegarde, ou null si elle n'existe pas. Seuls les noms créés ici sont acceptés. */
    public function chemin(string $nom): ?string
    {
        $chemin = $this->dossier . '/' . $nom;

        return 1 === preg_match('/^' . self::MOTIF_NOM . '$/D', $nom) && is_file($chemin) ? $chemin : null;
    }

    public function supprimer(string $nom): void
    {
        $chemin = $this->chemin($nom);
        if (null !== $chemin) {
            $this->filesystem->remove($chemin);
        }
    }

    /**
     * Relit le fichier : la suppression ne commence que si chaque CSV s'y trouve, identique.
     *
     * @param array<string, string> $contenus
     */
    private function estComplete(string $chemin, array $contenus): bool
    {
        $zip = new \ZipArchive();
        if (true !== $zip->open($chemin, \ZipArchive::RDONLY)) {
            return false;
        }
        foreach ($contenus as $fichier => $contenu) {
            if ($zip->getFromName($fichier) !== $contenu) {
                $zip->close();

                return false;
            }
        }
        $zip->close();

        return true;
    }

    private function mouvements(): string
    {
        $lignes = [['Date', 'Objet d’origine', 'Objet de destination', 'Quantité', 'Origine', 'Destination', 'Responsable', 'Commentaire']];
        $mouvements = $this->entityManager
            ->createQuery(
                'SELECT m, o, d, lo, ld, ro, rd, u, e FROM '
                . StockMouvement::class
                . ' m
            JOIN m.objetOrigine o JOIN m.objetDestination d JOIN m.localisationOrigine lo JOIN m.localisationDestination ld
            LEFT JOIN m.rangementOrigine ro LEFT JOIN m.rangementDestination rd LEFT JOIN m.responsable u LEFT JOIN u.etatCivil e ORDER BY m.id',
            )
            ->getResult();
        foreach ($mouvements as $m) {
            $lignes[] = [
                $m->getDateMouvement()->format('d/m/Y H:i'),
                (string) $m->getObjetOrigine()?->getNumero(),
                (string) $m->getObjetDestination()?->getNumero(),
                (string) $m->getQuantite(),
                trim($m->getLocalisationOrigine()?->getCode() . ' / ' . $m->getRangementOrigine()?->getCode(), ' /'),
                trim($m->getLocalisationDestination()?->getCode() . ' / ' . $m->getRangementDestination()?->getCode(), ' /'),
                null === $m->getResponsable() ? '' : StockPersonneService::nom($m->getResponsable()),
                (string) $m->getCommentaire(),
            ];
            // Gardée en mémoire, la fiche bloquerait la suppression de son objet
            $this->entityManager->detach($m);
        }

        return InterJeuExportFichier::csv($lignes);
    }

    private function historique(): string
    {
        $lignes = [['Date', 'Objet', 'Action', 'Par']];
        $historique = $this->entityManager
            ->createQuery('SELECT h, o, u, e FROM ' . StockHistorique::class . ' h JOIN h.objet o LEFT JOIN h.utilisateur u LEFT JOIN u.etatCivil e ORDER BY h.id')
            ->getResult();
        foreach ($historique as $h) {
            $lignes[] = [
                $h->getDate()->format('d/m/Y H:i'),
                (string) $h->getObjet()->getNumero(),
                $h->getAction(),
                null === $h->getUtilisateur() ? '' : StockPersonneService::nom($h->getUtilisateur()),
            ];
            $this->entityManager->detach($h);
        }

        return InterJeuExportFichier::csv($lignes);
    }
}
