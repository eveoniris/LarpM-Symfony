<?php

declare(strict_types=1);

namespace App\Controller;

use App\Enum\DemandeDonneesType;
use App\Service\Rgpd\CompteInactif;
use App\Service\Rgpd\ComptesInactifsService;
use DateInterval;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Suivi de la purge des comptes inactifs (RGPD), menu Technique : ce que le prochain passage du cron va faire,
 * les alertes en cours et les anonymisations déjà faites. Lecture seule, aucune adresse ni nom civil affiché :
 * l'administrateur ouvre la fiche du compte.
 */
#[IsGranted('ROLE_ADMIN')]
final class ComptesInactifsAdminController extends AbstractController
{
    private const int PAR_PAGE = 25;

    private const int JOURS_BILAN = 14;

    /** Filtres de la liste : décision de la purge => libellé. */
    private const array FILTRES = [
        ComptesInactifsService::ALERTER => 'À alerter au prochain passage',
        ComptesInactifsService::ATTENDRE => 'Alertés, en attente de l\'échéance',
        ComptesInactifsService::ANONYMISER => 'À anonymiser au prochain passage',
        ComptesInactifsService::SANS_ADRESSE => 'Sans adresse valide',
        ComptesInactifsService::EXCLU_ROLE => 'Exclus : rôle d\'équipe',
        ComptesInactifsService::EXCLU_GN_A_VENIR => 'Exclus : GN à venir',
        ComptesInactifsService::EXCLU_DEMANDE_OUVERTE => 'Exclus : demande de données ouverte',
    ];

    public function __construct(
        private readonly ComptesInactifsService $comptesInactifs,
        private readonly Connection $connection,
    ) {
    }

    #[Route('/admin/comptes-inactifs', name: 'admin.comptes_inactifs', methods: ['GET'])]
    public function listAction(Request $request): Response
    {
        $now = new DateTimeImmutable();
        $analyse = $this->comptesInactifs->analyser($now);

        $filtre = $request->query->getString('filtre', ComptesInactifsService::ALERTER);
        if (!array_key_exists($filtre, self::FILTRES)) {
            $filtre = ComptesInactifsService::ALERTER;
        }

        /** @var list<CompteInactif> $comptes */
        $comptes = $analyse[$filtre];
        $pages = max(1, (int) ceil(count($comptes) / self::PAR_PAGE));
        $page = min($pages, max(1, $request->query->getInt('page', 1)));

        return $this->render('admin/comptes_inactifs/liste.twig', [
            'comptes' => array_slice($comptes, ($page - 1) * self::PAR_PAGE, self::PAR_PAGE),
            'compteurs' => array_map(count(...), $analyse),
            'filtre' => $filtre,
            'filtres' => self::FILTRES,
            'page' => $page,
            'pages' => $pages,
            'bilan' => $this->bilan($now),
            'now' => $now,
        ]);
    }

    /** @return array{alertes_en_cours: int, alertes_par_jour: array<string, int>, anonymises: int, anonymises_7j: int, jours: int} */
    private function bilan(DateTimeImmutable $now): array
    {
        $depuis = $now->sub(new DateInterval('P' . self::JOURS_BILAN . 'D'))->setTime(0, 0);
        $parJour = $this->connection->fetchAllKeyValue('SELECT DATE(alerte_inactivite_at) AS jour, COUNT(*) FROM user WHERE alerte_inactivite_at >= :depuis GROUP BY jour ORDER BY jour DESC', [
            'depuis' => $depuis->format('Y-m-d H:i:s'),
        ]);

        return [
            'alertes_en_cours' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM user WHERE alerte_inactivite_at IS NOT NULL'),
            'alertes_par_jour' => array_map(intval(...), $parJour),
            'anonymises' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM demande_donnees WHERE type = :type', ['type' => DemandeDonneesType::INACTIVITE->value]),
            'anonymises_7j' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM demande_donnees WHERE type = :type AND demandee_le >= :depuis', [
                'type' => DemandeDonneesType::INACTIVITE->value,
                'depuis' => $now->sub(new DateInterval('P7D'))->format('Y-m-d H:i:s'),
            ]),
            'jours' => self::JOURS_BILAN,
        ];
    }
}
