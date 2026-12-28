<?php

declare(strict_types=1);

namespace App\Service\Statistique;

use App\Entity\Gn;
use App\Repository\GnRepository;
use Symfony\Component\HttpFoundation\Request;

/**
 * GN affichés par les tableaux de bord : ?gn[]=<id> (ou ?gn=<id>), le premier sert de référence.
 * Par défaut : le dernier GN actif et son précédent (décision D7).
 */
readonly class SelectionGn
{
    public const int MAXIMUM = 4;

    public function __construct(
        private GnRepository $gnRepository,
    ) {
    }

    /**
     * GN proposés dans la liste, du plus récent au plus ancien.
     *
     * @return list<Gn>
     */
    public function choix(): array
    {
        return array_values($this->gnRepository->findBy([], ['date_debut' => 'DESC']));
    }

    /**
     * @return list<Gn>
     */
    public function depuisRequete(Request $request, ?Gn $gnDuChemin = null): array
    {
        if (null !== $gnDuChemin) {
            return [$gnDuChemin];
        }

        $demandes = $request->query->all()['gn'] ?? [];
        $ids = [];
        foreach (\is_array($demandes) ? $demandes : [$demandes] as $id) {
            if (is_scalar($id) && ctype_digit((string) $id)) {
                $ids[(int) $id] = (int) $id;
            }
        }

        $gns = [];
        foreach (\array_slice(array_values($ids), 0, self::MAXIMUM) as $id) {
            $gn = $this->gnRepository->find($id);
            if ($gn instanceof Gn) {
                $gns[] = $gn;
            }
        }

        return [] !== $gns ? $gns : $this->parDefaut();
    }

    /**
     * @return list<Gn>
     */
    private function parDefaut(): array
    {
        $dernier = $this->gnRepository->findNext();
        if (null === $dernier) {
            return [];
        }

        $precedent = $this->gnRepository->findPrecedent($dernier);

        return null === $precedent ? [$dernier] : [$dernier, $precedent];
    }
}
