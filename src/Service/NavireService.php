<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Gn;
use App\Entity\Groupe;
use App\Entity\Navire;
use App\Entity\NavireOpus;
use App\Entity\Territoire;
use App\Enum\IconeConstruction;
use App\Enum\NavireEtat;
use App\Repository\FleuveRepository;
use App\Repository\NavireOpusRepository;
use App\Repository\NavireRepository;
use App\Repository\TerritoireRepository;
use App\Repository\ZoneMaritimeRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Vie des navires : création, position et reprise d'un opus à l'autre.
 */
class NavireService
{
    /** Distance au tracé d'un fleuve, en unités de carte, en deçà de laquelle un navire est dessus. */
    private const float LARGEUR_FLEUVE = 1.5;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly NavireRepository $navireRepository,
        private readonly NavireOpusRepository $navireOpusRepository,
        private readonly ZoneMaritimeRepository $zoneMaritimeRepository,
        private readonly FleuveRepository $fleuveRepository,
        private readonly TerritoireRepository $territoireRepository,
        private readonly CarteGeometrieService $carteGeometrieService,
    ) {
    }

    /** Ajoute un navire au groupe pour cet opus, au port du groupe s'il en a un. */
    public function creer(Groupe $groupe, Gn $gn): NavireOpus
    {
        $navire = new Navire($groupe, $this->navireRepository->prochainNumero($groupe));
        $opus = new NavireOpus($navire, $gn, $this->navireOpusRepository->prochainIndice($groupe, $gn));
        $this->ramenerAuPort($opus);
        $this->entityManager->persist($navire);
        $this->entityManager->flush();

        return $opus;
    }

    /** Place le navire au port attaché au fief du groupe. Faux si le groupe n'a pas de port. */
    public function ramenerAuPort(NavireOpus $opus): bool
    {
        $port = $this->getPort($opus->getNavire()->getGroupe());
        if (null === $port) {
            return false;
        }

        $opus->placerAuPort($port)->setConfirme(true);

        return true;
    }

    /** Fief du groupe qui a un port : d'abord son territoire principal, puis ses autres fiefs. */
    private function getPort(Groupe $groupe): ?Territoire
    {
        $principal = $groupe->getTerritoire();
        $fiefs = null === $principal ? [] : [$principal];

        return array_find([...$fiefs, ...$groupe->getTerritoires()->getValues()], $this->aUnPort(...));
    }

    public function aUnPort(Territoire $territoire): bool
    {
        foreach ($territoire->getConstructions() as $construction) {
            if (IconeConstruction::PORT === $construction->getIcone()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Place le navire sur un point de la carte et en déduit le lieu : zone maritime, fleuve nommé, port du fief, ou à
     * défaut un fleuve sans nom près du fief le plus proche.
     */
    public function placer(NavireOpus $opus, string $geojson): void
    {
        $opus->setConfirme(true);

        foreach ($this->zoneMaritimeRepository->findAll() as $zone) {
            if (0.0 === $this->carteGeometrieService->distance($geojson, $zone->getGeojson())) {
                $opus->placerEnMer($zone, $geojson);

                return;
            }
        }

        $fleuve = null;
        $distance = self::LARGEUR_FLEUVE;
        foreach ($this->fleuveRepository->findAll() as $candidat) {
            $ecart = $this->carteGeometrieService->distance($geojson, $candidat->getGeojson());
            if ($ecart <= $distance) {
                $fleuve = $candidat;
                $distance = $ecart;
            }
        }

        $fief = $this->getFiefProche($geojson);
        if (null === $fleuve && null !== $fief && $this->aUnPort($fief)) {
            $opus->placerAuPort($fief, $geojson);

            return;
        }

        $opus->placerSurFleuve($fleuve, $fief, $geojson);
    }

    private function getFiefProche(string $geojson): ?Territoire
    {
        $proche = null;
        $distance = \INF;
        foreach ($this->territoireRepository->findFiefs() as $fief) {
            $trace = (string) $fief->getGeojson();
            // Certains tracés anciens ne passent pas le contrôle : la carte les ignore aussi
            if (!$this->carteGeometrieService->estValide($trace, ['Polygon', 'MultiPolygon'])) {
                continue;
            }
            $ecart = $this->carteGeometrieService->distance($geojson, $trace);
            if ($ecart < $distance) {
                $proche = $fief;
                $distance = $ecart;
            }
        }

        return $proche;
    }

    /**
     * Reprend dans l'opus les navires à flot de l'opus précédent, à la même position, numérotés de 1 à N par groupe.
     * Relancer ne crée pas de doublon.
     *
     * @return list<NavireOpus> navires repris
     */
    public function preparerOpus(Gn $gn): array
    {
        $precedent = $this->navireOpusRepository->findOpusPrecedent($gn);
        if (null === $precedent) {
            return [];
        }

        $dejaRepris = [];
        $indices = [];
        foreach ($this->navireOpusRepository->findPourOpus($gn) as $opus) {
            $groupe = (int) $opus->getNavire()->getGroupe()->getId();
            $dejaRepris[(int) $opus->getNavire()->getId()] = true;
            $indices[$groupe] = max($indices[$groupe] ?? 0, $opus->getIndice());
        }

        $repris = [];
        foreach ($this->navireOpusRepository->findPourOpus($precedent) as $ancien) {
            $navire = $ancien->getNavire();
            if (NavireEtat::A_FLOT !== $ancien->getEtat() || isset($dejaRepris[(int) $navire->getId()])) {
                continue;
            }
            $groupe = (int) $navire->getGroupe()->getId();
            $indices[$groupe] = ($indices[$groupe] ?? 0) + 1;
            $opus = (new NavireOpus($navire, $gn, $indices[$groupe]))->reprendrePosition($ancien);
            $this->entityManager->persist($opus);
            $repris[] = $opus;
        }
        $this->entityManager->flush();

        return $repris;
    }

    /** La position d'un navire est figée dès qu'il est repris dans un opus plus récent. */
    public function estFige(NavireOpus $opus): bool
    {
        return \in_array($opus->getId(), $this->navireOpusRepository->findIdsFiges($opus->getGn()), strict: true);
    }
}
