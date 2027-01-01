<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\StockObjet;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Facture d'achat d'un objet du stock (une par fiche) : PDF, ou photo de la facture.
 * Comme pour les photos : fichier hors du dossier public, nom aléatoire, servi après contrôle des droits.
 */
final readonly class StockFactureService
{
    public const int TAILLE_MAX = 10 * 1024 * 1024;

    /** Une facture photographiée doit rester lisible : image plus grande que les photos d'objet. */
    private const int COTE_MAX = 2400;

    /** Types acceptés (reconnus d'après le contenu du fichier, pas son nom) et extension de stockage. */
    public const array TYPES = ['application/pdf' => 'pdf'] + StockPhotoService::TYPES;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private StockPhotoService $photos,
        #[Autowire('%stock.factures_dir%')]
        private string $dossier,
        private Filesystem $filesystem = new Filesystem(),
    ) {
    }

    /**
     * Enregistre la facture de l'objet et remplace la précédente.
     */
    public function enregistrer(StockObjet $objet, ?UploadedFile $fichier): void
    {
        if (null === $fichier) {
            throw new \InvalidArgumentException('Choisissez d’abord une facture.');
        }

        $poidsMax = intdiv(self::TAILLE_MAX, 1024 * 1024);
        if (!$fichier->isValid() || $fichier->getSize() > self::TAILLE_MAX) {
            throw new \InvalidArgumentException(sprintf('L’envoi de la facture a échoué : fichier incomplet ou trop lourd (%d Mo au maximum).', $poidsMax));
        }

        $extension = self::TYPES[(string) $fichier->getMimeType()] ?? null;
        if (null === $extension) {
            throw new \InvalidArgumentException('Format non accepté : envoyez la facture en PDF, JPEG, PNG ou WebP.');
        }

        $nom = bin2hex(random_bytes(16)) . '.' . $extension;
        $this->filesystem->mkdir($this->dossier);
        if ('pdf' === $extension) {
            $fichier->move($this->dossier, $nom);
        } else {
            $this->photos->reecrireImage($fichier->getPathname(), $this->dossier . '/' . $nom, self::COTE_MAX);
        }

        $ancienne = $objet->getFacture();
        $objet->setFacture($nom);
        $this->entityManager->flush();
        $this->effacerSiInutilisee($ancienne);
    }

    public function supprimer(StockObjet $objet): void
    {
        $ancienne = $objet->getFacture();
        $objet->setFacture(null);
        $this->entityManager->flush();
        $this->effacerSiInutilisee($ancienne);
    }

    /**
     * Chemin complet de la facture, ou null si l'objet n'en a pas (ou si le fichier est absent).
     */
    public function chemin(StockObjet $objet): ?string
    {
        $chemin = $this->cheminDuNom($objet->getFacture());

        return null !== $chemin && is_file($chemin) ? $chemin : null;
    }

    /**
     * Après un transfert partiel, deux fiches partagent la même facture.
     */
    private function effacerSiInutilisee(?string $nom): void
    {
        $chemin = $this->cheminDuNom($nom);
        if (null !== $chemin && 0 === $this->entityManager->getRepository(StockObjet::class)->count(['facture' => $nom])) {
            $this->filesystem->remove($chemin);
        }
    }

    /**
     * Seuls les noms créés par ce service sont acceptés.
     */
    private function cheminDuNom(?string $nom): ?string
    {
        return null !== $nom && 1 === preg_match('/^[0-9a-f]{32}\.(pdf|jpg|png|webp)$/D', $nom) ? $this->dossier . '/' . $nom : null;
    }
}
