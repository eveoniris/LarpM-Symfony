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
        if (null === $extension) {
            throw new \InvalidArgumentException('Format non accepté : envoyez une photo JPEG, PNG ou WebP.');
        }

        $nom = bin2hex(random_bytes(16)) . '.' . $extension;
        $this->filesystem->mkdir($this->dossier);
        $this->reecrireImage($fichier->getPathname(), $this->dossier . '/' . $nom, self::COTE_MAX);

        $ancienne = $objet->getPhoto();
        $objet->setPhoto($nom);
        $this->entityManager->flush();
        $this->effacerSiInutilisee($ancienne);
    }

    /**
     * Redresse, réduit et réécrit une image, sans les données cachées de l'appareil. Sert aussi aux factures photographiées.
     */
    public function reecrireImage(string $source, string $destination, int $coteMax): void
    {
        $dimensions = getimagesize($source);
        if (false === $dimensions) {
            throw new \InvalidArgumentException('Cette image est illisible ou abîmée : essayez avec un autre fichier.');
        }
        if (($dimensions[0] * $dimensions[1]) > self::PIXELS_MAX) {
            throw new \InvalidArgumentException('L’image est trop grande (40 millions de pixels au maximum).');
        }

        try {
            // Réduction d'abord, rotation ensuite : une seule grande image en mémoire à la fois.
            $image = (new Imagine())->open($source);
            $taille = $image->getSize();
            $cote = max($taille->getWidth(), $taille->getHeight());
            if ($cote > $coteMax) {
                $image->resize($taille->scale($coteMax / $cote));
            }
            (new Autorotate())
                ->apply($image)
                ->save($destination, ['jpeg_quality' => 85, 'webp_quality' => 85, 'png_compression_level' => 7]);
        } catch (\Imagine\Exception\Exception) {
            $this->filesystem->remove($destination);

            throw new \InvalidArgumentException('Cette image est illisible ou abîmée : essayez avec un autre fichier.');
        }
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
