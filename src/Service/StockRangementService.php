<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\StockLocalisation;
use App\Entity\StockMouvement;
use App\Entity\StockObjet;
use App\Entity\StockRangement;
use App\Entity\User;
use App\Repository\StockRangementRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Gestion des rangements. Un rangement appartient toujours à une localisation et son code n'est unique
 * qu'à l'intérieur de cette localisation.
 */
final readonly class StockRangementService
{
    use StockTransactionTrait;

    public const int COMMENTAIRE_MAX = 150;

    /** Lettres attribuées à chaque localisation : [premier code, dernier code]. NA est réservé au « hors rangement ». */
    public const array PLAGES = [
        'CONT3' => ['AA', 'FZ'],
        'LON' => ['LA', 'LZ'],
        'ORAN1' => ['MA', 'MZ'],
        'CONT2' => ['NB', 'NZ'],
        'ORAN2' => ['OA', 'PZ'],
        'ORAN3' => ['QA', 'QZ'],
        'ORAN4' => ['SA', 'SZ'],
        'CONT1' => ['RA', 'RZ'],
        'PCJ' => ['TA', 'UZ'],
    ];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private StockRangementRepository $rangementRepository,
    ) {
    }

    public function creer(StockLocalisation $localisation, string $code, ?string $type = null, ?string $couleur = null, ?string $commentaire = null, bool $actif = true): StockRangement
    {
        if (null === $localisation->getId()) {
            throw new \LogicException('La localisation doit être enregistrée avant de recevoir un rangement.');
        }

        if (true !== $localisation->isActif()) {
            throw new \InvalidArgumentException('Impossible de créer un rangement dans une localisation inactive.');
        }

        $code = StockLocalisationService::normaliserCode($code);

        if (null !== $this->rangementRepository->findOneByCodeEtLocalisation($code, $localisation)) {
            throw new \InvalidArgumentException(sprintf('Le code « %s » est déjà utilisé par un rangement de cette localisation.', $code));
        }

        $rangement = new StockRangement();
        $rangement
            ->decrire($code, $type, $couleur, $this->normaliserCommentaire($commentaire))
            ->setLocalisation($localisation)
            ->setActif($actif);

        $this->entityManager->persist($rangement);
        $this->entityManager->flush();

        return $rangement;
    }

    /**
     * Codes des rangements créés avec une localisation : « hors rangement », puis toute sa plage de lettres.
     *
     * @return list<string>
     */
    public static function codesParDefaut(string $codeLocalisation): array
    {
        $codes = [StockRangement::HORS_RANGEMENT];
        if (isset(self::PLAGES[$codeLocalisation])) {
            [$code, $dernier] = self::PLAGES[$codeLocalisation];
            for (; $code !== $dernier; $code = str_increment($code)) {
                $codes[] = $code;
            }
            $codes[] = $dernier;
        }

        return $codes;
    }

    /**
     * Modifie un rangement. Si la localisation change, les objets rangés dedans suivent automatiquement
     * (leur localisation est mise à jour) et un mouvement est enregistré pour chacun.
     *
     * @return int nombre d'objets déplacés avec le rangement
     */
    public function modifier(
        StockRangement $rangement,
        string $code,
        ?string $type,
        ?string $couleur,
        ?string $commentaire,
        bool $actif,
        StockLocalisation $localisation,
        User $responsable,
    ): int {
        $code = StockLocalisationService::normaliserCode($code);
        $commentaire = $this->normaliserCommentaire($commentaire);
        $changeLocalisation = $localisation->getId() !== $rangement->getLocalisation()?->getId();

        if ($rangement->estHorsRangement() && ($changeLocalisation || !$actif || StockRangement::HORS_RANGEMENT !== $code)) {
            throw new \InvalidArgumentException('Le rangement NA (hors rangement) existe dans chaque localisation : son code, sa localisation et son état ne se modifient pas.');
        }

        $autre = $this->rangementRepository->findOneByCodeEtLocalisation($code, $localisation);
        if (null !== $autre && $autre->getId() !== $rangement->getId()) {
            throw new \InvalidArgumentException(sprintf('Le code « %s » est déjà utilisé par un rangement de la localisation « %s ».', $code, $localisation->getCode()));
        }

        if ($changeLocalisation && true !== $localisation->isActif()) {
            throw new \InvalidArgumentException('La nouvelle localisation est inactive.');
        }

        return (int) $this->transaction(function (EntityManagerInterface $em) use ($rangement, $code, $type, $couleur, $commentaire, $actif, $localisation, $responsable, $changeLocalisation): int {
            $deplaces = 0;

            if ($changeLocalisation) {
                /** @var list<StockObjet> $objets */
                $objets = $em
                    ->createQuery('SELECT o FROM ' . StockObjet::class . ' o WHERE o.rangement = :rangement ORDER BY o.id')
                    ->setParameter('rangement', $rangement)
                    ->setLockMode(LockMode::PESSIMISTIC_WRITE)
                    ->getResult();

                $ancienneLocalisation = $rangement->getLocalisation() ?? throw new \LogicException('Ce rangement n’a pas de localisation.');

                // 1) Mouvements : partie « origine », avant de déplacer le rangement.
                $mouvements = [];
                foreach ($objets as $objet) {
                    if ((int) $objet->getNombre() <= 0) {
                        continue;
                    }

                    $mouvement = new StockMouvement();
                    $mouvement
                        ->setObjetOrigine($objet)
                        ->setObjetDestination($objet)
                        ->setQuantite((int) $objet->getNombre())
                        ->setLocalisationOrigine($ancienneLocalisation)
                        ->setLocalisationDestination($localisation)
                        ->setRangementOrigine($rangement)
                        ->setResponsable($responsable)
                        ->setCommentaire(sprintf('Déplacement du rangement %s de %s vers %s.', $rangement->getCode(), $ancienneLocalisation->getCode(), $localisation->getCode()));
                    $mouvements[] = $mouvement;
                }

                // 2) Déplacement du rangement, puis des objets, puis partie « destination » des mouvements.
                $rangement->setLocalisation($localisation);

                foreach ($objets as $objet) {
                    $objet->setLocalisation($localisation);
                    $deplaces++;
                }

                foreach ($mouvements as $mouvement) {
                    $mouvement->setRangementDestination($rangement);
                    $em->persist($mouvement);
                }
            }

            $rangement->decrire($code, $type, $couleur, $commentaire)->setActif($actif);

            return $deplaces;
        });
    }

    private function normaliserCommentaire(?string $texte): ?string
    {
        $texte = trim((string) $texte);
        if (mb_strlen($texte) > self::COMMENTAIRE_MAX) {
            throw new \InvalidArgumentException(sprintf('Le commentaire ne peut pas dépasser %d caractères.', self::COMMENTAIRE_MAX));
        }

        return '' === $texte ? null : $texte;
    }
}
