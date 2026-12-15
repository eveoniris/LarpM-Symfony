<?php

declare(strict_types=1);

namespace App\Service\Rgpd;

use App\Entity\DemandeDonnees;
use App\Entity\ExportDonnees;
use App\Repository\ExportDonneesRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Cycle de vie des exports de données : création du lien temporaire, lecture, révocation, purge.
 *
 * Les zips vivent hors du dossier public, dans var/rgpd/exports. Le jeton clair n'est connu que
 * au moment de la création (il part dans le mail) ; la base ne garde que son empreinte.
 */
class ExportLienService
{
    public const string DOSSIER = 'var/rgpd/exports';

    private readonly string $dossier;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ExportDonneesRepository $repository,
        #[Autowire('%kernel.project_dir%')]
        string $projectDir,
    ) {
        $this->dossier = rtrim($projectDir, '/\\') . '/' . self::DOSSIER;
    }

    public function getDossier(): string
    {
        return $this->dossier;
    }

    /**
     * Enregistre un zip déjà généré dans le dossier des exports et crée son lien.
     *
     * @return array{export: ExportDonnees, jeton: string} le jeton clair est à mettre dans l'URL, il n'est pas relisible ensuite
     */
    public function creer(DemandeDonnees $demande, string $cheminZipSource, int $jours = ExportDonnees::JOURS_DEFAUT, ?DateTimeImmutable $now = null): array
    {
        if (!is_file($cheminZipSource)) {
            throw new \InvalidArgumentException('Le zip à publier est introuvable.');
        }

        if (!is_dir($this->dossier) && !mkdir($this->dossier, 0o750, true) && !is_dir($this->dossier)) {
            throw new \RuntimeException('Impossible de créer le dossier des exports.');
        }

        $jeton = bin2hex(random_bytes(32));
        $nom = sprintf('%s-%s.zip', $demande->getReference(), bin2hex(random_bytes(8)));

        if (!rename($cheminZipSource, $this->dossier . '/' . $nom) && !copy($cheminZipSource, $this->dossier . '/' . $nom)) {
            throw new \RuntimeException('Impossible de déplacer le zip dans le dossier des exports.');
        }

        $export = new ExportDonnees($demande, self::empreinte($jeton), $nom, $jours, $now);
        $this->entityManager->persist($export);
        $this->entityManager->flush();

        return ['export' => $export, 'jeton' => $jeton];
    }

    public static function empreinte(string $jeton): string
    {
        return hash('sha256', $jeton);
    }

    /** Export correspondant au jeton du lien, s'il est encore valide. */
    public function trouverValide(string $jeton, ?DateTimeImmutable $now = null): ?ExportDonnees
    {
        if (1 !== preg_match('/^[a-f0-9]{64}$/', $jeton)) {
            return null;
        }

        return $this->repository->findOneValideParEmpreinte(self::empreinte($jeton), $now ?? new DateTimeImmutable());
    }

    /** Chemin absolu du zip, null si le fichier n'existe plus. */
    public function cheminAbsolu(ExportDonnees $export): ?string
    {
        if ('' === $export->getFichier()) {
            return null;
        }

        $chemin = $this->dossier . '/' . basename($export->getFichier());

        return is_file($chemin) ? $chemin : null;
    }

    /** Compte un téléchargement ; à appeler par le contrôleur juste avant d'envoyer le fichier. */
    public function enregistrerTelechargement(ExportDonnees $export, ?DateTimeImmutable $now = null): void
    {
        $export->marquerTelecharge($now);
        $this->entityManager->flush();
    }

    /** Révocation à la demande de la personne : lien invalidé et fichier supprimé. */
    public function revoquer(ExportDonnees $export, ?DateTimeImmutable $now = null): void
    {
        $this->supprimerFichier($export);
        $export->invalider($now);
        $this->entityManager->flush();
    }

    /**
     * Supprime les fichiers des exports expirés.
     *
     * @return int nombre d'exports purgés
     */
    public function purgerExpires(?DateTimeImmutable $now = null, bool $appliquer = true): int
    {
        $now ??= new DateTimeImmutable();
        $aPurger = $this->repository->findAPurger($now);

        if ($appliquer) {
            foreach ($aPurger as $export) {
                $this->supprimerFichier($export);
                $export->invalider($now);
            }
            $this->entityManager->flush();
        }

        return count($aPurger);
    }

    private function supprimerFichier(ExportDonnees $export): void
    {
        $chemin = $this->cheminAbsolu($export);
        if (null !== $chemin) {
            unlink($chemin);
        }
    }
}
