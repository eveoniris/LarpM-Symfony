<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\StockObjet;
use Doctrine\ORM\EntityManagerInterface;
use Imagine\Filter\Basic\Autorotate;
use Imagine\Gd\Imagine;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Photo d'un objet du stock (une par fiche).
 *
 * Même principe que les photos de dépouillement : fichier hors du dossier public, nom aléatoire (jamais le nom
 * d'origine), servi par le contrôleur après contrôle des droits. L'image est redressée, réduite et réécrite :
 * les données cachées de l'appareil (position GPS, etc.) ne sont donc pas conservées.
 */
final readonly class StockPhotoService
{
    public const int TAILLE_MAX = 10 * 1024 * 1024;

    /** Plus grand côté de l'image enregistrée, en pixels. */
    public const int COTE_MAX = 1600;

    /** Au-delà, l'ouverture de l'image demanderait trop de mémoire. */
    private const int PIXELS_MAX = 40_000_000;

    /** Types acceptés (reconnus d'après le contenu du fichier, pas son nom) et extension de stockage. */
    public const array TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    public function __construct(
        private EntityManagerInterface $entityManager,
        #[Autowire('%stock.upload_dir%')]
        private string $dossier,
        private Filesystem $filesystem = new Filesystem(),
    ) {
    }

    /**
     * Enregistre la photo de l'objet et remplace la précédente.
     */
    public function enregistrer(StockObjet $objet, ?UploadedFile $fichier): void
    {
        if (null === $fichier) {
            throw new \InvalidArgumentException('Choisissez d’abord une photo.');
        }

        $poidsMax = intdiv(self::TAILLE_MAX, 1024 * 1024);
        if (!$fichier->isValid()) {
            throw new \InvalidArgumentException(sprintf('L’envoi de la photo a échoué : fichier incomplet ou trop lourd (%d Mo au maximum).', $poidsMax));
        }
        if ($fichier->getSize() > self::TAILLE_MAX) {
            throw new \InvalidArgumentException(sprintf('La photo dépasse %d Mo.', $poidsMax));
        }

        $extension = self::TYPES[(string) $fichier->getMimeType()] ?? null;
        $dimensions = null === $extension ? false : getimagesize($fichier->getPathname());
        if (null === $extension || false === $dimensions) {
            throw new \InvalidArgumentException('Format non accepté : envoyez une photo JPEG, PNG ou WebP.');
        }
        if (($dimensions[0] * $dimensions[1]) > self::PIXELS_MAX) {
            throw new \InvalidArgumentException('La photo est trop grande (40 millions de pixels au maximum).');
        }

        $nom = bin2hex(random_bytes(16)) . '.' . $extension;
        $chemin = $this->dossier . '/' . $nom;
        $this->filesystem->mkdir($this->dossier);

        try {
            // Réduction d'abord, rotation ensuite : une seule grande image en mémoire à la fois.
            $image = (new Imagine())->open($fichier->getPathname());
            $taille = $image->getSize();
            $cote = max($taille->getWidth(), $taille->getHeight());
            if ($cote > self::COTE_MAX) {
                $image->resize($taille->scale(self::COTE_MAX / $cote));
            }
            (new Autorotate())
                ->apply($image)
                ->save($chemin, ['jpeg_quality' => 85, 'webp_quality' => 85, 'png_compression_level' => 7]);
        } catch (\Imagine\Exception\Exception) {
            $this->filesystem->remove($chemin);

            throw new \InvalidArgumentException('Cette photo est illisible ou abîmée : essayez avec une autre image.');
        }

        $ancienne = $objet->getPhoto();
        $objet->setPhoto($nom);
        $this->entityManager->flush();
        $this->effacerSiInutilisee($ancienne);
    }

    public function supprimer(StockObjet $objet): void
    {
        $ancienne = $objet->getPhoto();
        $objet->setPhoto(null);
        $this->entityManager->flush();
        $this->effacerSiInutilisee($ancienne);
    }

    /**
     * Chemin complet de la photo, ou null si l'objet n'en a pas (ou si le fichier est absent).
     */
    public function chemin(StockObjet $objet): ?string
    {
        $chemin = $this->cheminDuNom($objet->getPhoto());

        return null !== $chemin && is_file($chemin) ? $chemin : null;
    }

    /**
     * Après un transfert partiel, deux fiches partagent la même photo : le fichier n'est effacé
     * que si plus aucune fiche ne l'utilise.
     */
    private function effacerSiInutilisee(?string $nom): void
    {
        $chemin = $this->cheminDuNom($nom);
        if (null !== $chemin && 0 === $this->entityManager->getRepository(StockObjet::class)->count(['photo' => $nom])) {
            $this->filesystem->remove($chemin);
        }
    }

    /**
     * Seuls les noms créés par ce service sont acceptés (jamais un chemin saisi ou importé).
     */
    private function cheminDuNom(?string $nom): ?string
    {
        return null !== $nom && 1 === preg_match('/^[0-9a-f]{32}\.(jpg|png|webp)$/D', $nom) ? $this->dossier . '/' . $nom : null;
    }
}
