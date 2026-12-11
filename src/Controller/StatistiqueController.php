<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Classe;
use App\Entity\CompetenceFamily;
use App\Entity\Gn;
use App\Entity\GroupeGn;
use App\Entity\Religion;
use App\Entity\User;
use App\Enum\Role;
use App\Repository\QrCodeScanLogRepository;
use App\Repository\ReligionRepository;
use App\Security\MultiRolesExpression;
use App\Service\LangueJoueursService;
use App\Service\OrderBy;
use App\Service\PagerService;
use App\Service\PersonnageRessourceService;
use App\Service\StatistiqueDashboardService;
use App\Service\StatsService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query\ResultSetMapping;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use OpenApi\Attributes as OA;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Service\Attribute\Required;

// Garde de classe : l'accès au module Statistique est conditionné par
// ROLE_STATISTIQUE. Les gardes de méthode restent en place et se cumulent
// (ET), ce qui permet de cloisonner chaque panneau par rôle métier.
#[IsGranted(Role::STATISTIQUE->value)]
class StatistiqueController extends AbstractController
{
    private StatsService $statsService;

    /** Injection par mutateur : le constructeur est celui, partagé, d'AbstractController. */
    #[Required]
    public function setStatsService(StatsService $statsService): void
    {
        $this->statsService = $statsService;
    }

    #[Route('/stats/alchimieHerboriste/{gn}/csv', name: 'stats.alchimieHerboriste.gn.csv', requirements: [
        'gn' => Requirement::DIGITS,
    ])]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE))]
    public function alchimieHerboristeCsvStatsGnAction(#[MapEntity] Gn $gn): StreamedResponse
    {
        return $this->sendCsv(title: 'eveoniris_alchimieHerboriste_gn_' . $gn->getId() . '_' . date('Ymd'), query: $this->statsService->getAlchimieHerboristeGn($gn), header: [
            'personnageId',
            'nom',
            'competence',
            'niveauMax',
        ]);
    }

    #[Route('/stats/alchimieHerboriste/{gn}', name: 'stats.alchimieHerboriste.gn', requirements: [
        'gn' => Requirement::DIGITS,
    ])]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE))]
    public function alchimieHerboristeStatsGnAction(#[MapEntity] Gn $gn): Response
    {
        return $this->render('statistique/alchimieHerboriste.twig', [
            'alchimieHerboristes' => $this->statsService->getAlchimieHerboristeGn($gn)->getResult(),
            'gn' => $gn,
        ]);
    }

    #[OA\Get(summary: 'Alchimistes et herboristes du GN', description: 'Heritage. Role requis : SCENARISTE (en plus de STATISTIQUE pour les statistiques).', tags: ['Anciennes routes'])]
    #[Route('/api/alchimieHerboriste/{gn}', methods: ['GET'], name: 'api.alchimieHerboriste.gn', requirements: [
        'gn' => Requirement::DIGITS,
    ])]
    #[Route('/stats/alchimieHerboriste/{gn}/json', name: 'stats.alchimieHerboriste.gn.json', requirements: [
        'gn' => Requirement::DIGITS,
    ])]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE))]
    public function alchimieHerboristeStatsGnApiAction(#[MapEntity] Gn $gn): JsonResponse
    {
        return new JsonResponse($this->statsService->getAlchimieHerboristeGn($gn)->getResult());
    }

    #[OA\Get(summary: 'Who is who des personnages du GN', description: 'Heritage. Role requis : ORGA ou SCENARISTE (en plus de STATISTIQUE pour les statistiques).', tags: ['Anciennes routes'])]
    #[Route('/api/whoswho/{gn}', methods: ['GET'], name: 'api.whoswho.gn', requirements: ['gn' => Requirement::DIGITS])]
    #[Route('/stats/whoswho/{gn}', name: 'stats.whoswho.gn', requirements: ['gn' => Requirement::DIGITS])]
    #[Route('/stats/whoswho/{gn}/csv', name: 'stats.whoswho.gn.csv', requirements: ['gn' => Requirement::DIGITS])]
    #[Route('/stats/whoswho/{gn}/json', name: 'stats.whoswho.gn.json', requirements: ['gn' => Requirement::DIGITS])]
    #[Route('/stats/whoswho/{gn}/print', name: 'stats.whoswho.gn.print', requirements: ['gn' => Requirement::DIGITS])]
    #[IsGranted(new MultiRolesExpression(Role::ORGA, Role::SCENARISTE))]
    public function whoswhoAction(
        #[MapEntity]
        Gn $gn,
        string $_route,
        Request $request,
    ): Response|JsonResponse|StreamedResponse {
        $dataQuery = $this->statsService->getWhosWho($gn, (int) $request->query->get('renomme', 20));

        return match ($_route) {
            'api.whoswho.gn', 'stats.whoswho.gn.json' => new JsonResponse($dataQuery->getResult()),
            'stats.whoswho.gn.csv' => $this->sendCsv(title: 'eveoniris_whoswho_gn_' . $gn->getId() . '_' . date('Ymd'), query: $dataQuery, header: [
                'renomme',
                'personnage_id',
                'personnage_nom',
                'groupe_id',
                'groupe_nom',
                'user_id',
                'user_prenom',
            ]),
            'stats.whoswho.gn.print' => $this->render('statistique/whoswho_print.twig', [
                'all' => $dataQuery->getResult(),
                'gn' => $gn,
            ]),
            default => $this->render('statistique/whoswho.twig', [
                'all' => $dataQuery->getResult(),
                'gn' => $gn,
            ]),
        };
    }

    #[OA\Get(summary: 'Bateaux du GN', description: 'Heritage. Role requis : ORGA ou SCENARISTE (en plus de STATISTIQUE pour les statistiques).', tags: ['Anciennes routes'])]
    #[Route('/api/bateaux/{gn}', methods: ['GET'], name: 'api.bateaux.gn', requirements: ['gn' => Requirement::DIGITS])]
    #[Route('/stats/bateaux/{gn}', name: 'stats.bateaux.gn', requirements: ['gn' => Requirement::DIGITS])]
    #[Route('/stats/bateaux/{gn}/csv', name: 'stats.bateaux.gn.csv', requirements: ['gn' => Requirement::DIGITS])]
    #[Route('/stats/bateaux/{gn}/json', name: 'stats.bateaux.gn.json', requirements: ['gn' => Requirement::DIGITS])]
    #[IsGranted(new MultiRolesExpression(Role::ORGA, Role::SCENARISTE))]
    public function bateauxGnAction(#[MapEntity] Gn $gn, string $_route): Response|JsonResponse|StreamedResponse
    {
        $dataQuery = $this->statsService->getBateauxGn($gn);

        return match ($_route) {
            'api.bateaux.gn', 'stats.bateaux.gn.json' => new JsonResponse($dataQuery->getResult()),
            'stats.bateaux.gn.csv' => $this->sendCsv(title: 'eveoniris_bateaux_gn_' . $gn->getId() . '_' . date('Ymd'), query: $dataQuery, header: [
                'groupe_id',
                'groupe_numero',
                'groupe_gn_id',
                'groupe_nom',
                'bateaux',
                'emplacement',
            ]),
            default => $this->render('statistique/bateaux.twig', [
                'bateaux' => $dataQuery->getResult(),
                'gn' => $gn,
            ]),
        };
    }

    #[OA\Get(summary: 'Bateaux du GN avec leur ordre', description: 'Heritage. Role requis : ORGA ou SCENARISTE (en plus de STATISTIQUE pour les statistiques).', tags: ['Anciennes routes'])]
    #[Route('/api/bateaux-ordre/{gn}', methods: ['GET'], name: 'api.bateaux-ordre.gn', requirements: ['gn' => Requirement::DIGITS])]
    #[Route('/stats/bateaux-ordre/{gn}', name: 'stats.bateaux-ordre.gn', requirements: ['gn' => Requirement::DIGITS])]
    #[Route('/stats/bateaux-ordre/{gn}/csv', name: 'stats.bateaux-ordre.gn.csv', requirements: [
        'gn' => Requirement::DIGITS,
    ])]
    #[Route('/stats/bateaux-ordre/{gn}/json', name: 'stats.bateaux-ordre.gn.json', requirements: [
        'gn' => Requirement::DIGITS,
    ])]
    #[IsGranted(new MultiRolesExpression(Role::ORGA, Role::SCENARISTE))]
    public function bateauxOrdreGnAction(#[MapEntity] Gn $gn, string $_route): Response|JsonResponse|StreamedResponse
    {
        $all = $this->statsService->getBateauxOrdreGn($gn)->getResult();
        $sub = [];
        $n = 0;
        foreach ($all as $row) {
            $i = 0;
            $zoneBuffer = [];
            $nbZone = 0;
            while (++$i <= $row['bateaux']) {
                ++$n;
                $row['numero'] = $n;
                // Handle multi boat area handly set
                if ($row['bateaux'] > 1) {
                    // Ensure emplacement format
                    $replace = ';' . \PHP_EOL;
                    $row['emplacement'] = str_replace(
                        [' - ', ', ', "\r\n", '<br>', '<br />', '<br/>'],
                        [$replace, $replace, $replace, $replace, $replace, $replace, $replace],
                        $row['emplacement'] ?? '',
                    );

                    // Keep from first one
                    if (1 === $i) {
                        $zoneBuffer = explode($replace, $row['emplacement']);
                        $nbZone = \count($zoneBuffer);
                    }

                    if (!empty($zoneBuffer)) {
                        if (isset($zoneBuffer[$i])) {
                            $row['emplacement'] = $zoneBuffer[$i];
                        } elseif ($i > 1) {
                            $row['emplacement'] = 'Voir ci-dessus';
                        }
                        if ($nbZone > $row['bateaux'] && $i === $row['bateaux']) {
                            $row['emplacement'] = '';
                            for ($x = $i; $x < $nbZone; ++$x) {
                                $row['emplacement'] .= $zoneBuffer[$x] . $replace;
                            }
                        }
                    }
                }
                $sub[] = $row;

                // Specific case for a group for lh7
                if (21 == $row['groupe_numero'] && 7 === $gn->getId() && $i == $row['bateaux']) {
                    $sub[] = [
                        'numero' => ++$n,
                        'initiative' => 0,
                        'groupe_numero' => 21,
                        'groupe_nom' => 'Argos',
                        'emplacement' => 'îles de Perles',
                        'suzerain' => 'Orphellia',
                        'navigateur' => 'Dandolo Locusta',
                    ];
                }
            }
        }

        return match ($_route) {
            'api.bateaux-ordre.gn', 'stats.bateaux-ordre.gn.json' => new JsonResponse($sub),
            'stats.bateaux-ordre.gn.csv' => $this->sendCsv(
                title: 'eveoniris_bateaux_ordre_gn_' . $gn->getId() . '_' . date('Ymd'),
                header: [
                    'numero',
                    'initiative',
                    'groupe_numero',
                    'groupe_nom',
                    'emplacement',
                    'suzerain',
                    'navigateur',
                    'initiative',
                ],
                dataProvider: $sub,
            ),
            default => $this->render('statistique/bateauxOrdre.twig', [
                'bateaux' => $sub,
                'gn' => $gn,
            ]),
        };
    }

    #[OA\Get(
        summary: 'Journal des scans de QR codes d objets (user, participant, objet, date, autorise)',
        description: 'Heritage. Role requis : ADMIN (en plus de STATISTIQUE pour les statistiques).',
        tags: ['Anciennes routes'],
    )]
    #[Route('/api/qrCodeScanList', methods: ['GET'], name: 'api.qrCodeScanList')]
    #[Route('/stats/qrCodeScanList', name: 'stats.qrCodeScanList')]
    #[Route('/stats/qrCodeScanList/csv', name: 'stats.qrCodeScanList.csv')]
    #[Route('/stats/qrCodeScanList/json', name: 'stats.qrCodeScanList.json')]
    #[IsGranted(new MultiRolesExpression(Role::ADMIN))]
    public function qrCodeScanList(
        string $_route,
        Request $request,
        QrCodeScanLogRepository $repository,
        PagerService $pagerService,
    ): Response|JsonResponse|StreamedResponse {
        $pagerService
            ->setRequest($request)
            ->setRepository($repository)
            ->setLimit(50)
            ->setDefaultOrdersBy([$repository::getEntityAlias() . '.date' => OrderBy::DESC]);

        // todo add and where > last GN start date ;
        return match ($_route) {
            'api.qrCodeScanList', 'stats.qrCodeScanList.json' => new JsonResponse($repository->findAll()),
            'stats.qrCodeScanList.csv' => $this->sendCsv(
                title: 'eveoniris_qrcodescan_' . date('Ymd'),
                header: [
                    'id',
                    'user_id',
                    'participant_id',
                    'item_id',
                    'date',
                    'allowed',
                ],
                dataProvider: $repository->findAll(),
            ),
            default => $this->render('statistique/qrCodeScanList.twig', [
                'paginator' => $repository->searchPaginated($pagerService),
                'pagerService' => $pagerService,
            ]),
        };
    }

    #[OA\Get(
        summary: 'Etat de chaque fief (groupe, religion, defense, revenus, batiments, suzerain, renommee, technologies)',
        description: 'Heritage. Role requis : ADMIN (en plus de STATISTIQUE pour les statistiques).',
        tags: ['Anciennes routes'],
    )]
    #[Route('/api/fiefsState', methods: ['GET'], name: 'api.fiefsState')]
    #[Route('/stats/fiefsState', name: 'stats.fiefsState')]
    #[Route('/stats/fiefsState/csv', name: 'stats.fiefsState.csv')]
    #[Route('/stats/fiefsState/json', name: 'stats.fiefsState.json')]
    #[IsGranted(new MultiRolesExpression(Role::ADMIN))]
    public function fiefsState(string $_route): Response|JsonResponse|StreamedResponse
    {
        $dataQuery = $this->statsService->getFiefsState();

        return match ($_route) {
            'api.fiefsState', 'stats.fiefsState.json' => new JsonResponse($dataQuery->getResult()),
            'stats.fiefsState.csv' => $this->sendCsv(title: 'eveoniris_fiefsState_' . date('Ymd'), query: $dataQuery, header: [
                'id',
                'fief',
                'groupe_id',
                'groupe',
                'religion',
                'defense',
                'stable',
                'instable',
                'revenus',
                'murailles',
                'bastion',
                'forteresse',
                'temple',
                'sanctuaire',
                'comptoir',
                'merveille',
                'palais',
                'route',
                'port',
                'total_defense',
                'total_revenus',
                'suzerain',
                'renommee',
                'technologies',
                'exportations',
                'ingredients',
                '@export',
            ]),
            default => $this->render('statistique/fiefsState.twig', [
                'fiefsStates' => $dataQuery->getResult(),
            ]),
        };
    }

    #[OA\Get(summary: 'Totaux generaux du GN', description: 'Heritage. Role requis : ADMIN (en plus de STATISTIQUE pour les statistiques).', tags: ['Anciennes routes'])]
    #[Route('/api/{gn}/sumAll', methods: ['GET'], name: 'api.sumAll.gn')]
    #[Route('/stats/{gn}/sumAll', name: 'stats.sumAll.gn')]
    #[Route('/stats/{gn}/sumAll/csv', name: 'stats.sumAll.gn.csv')]
    #[Route('/stats/{gn}/sumAll/json', name: 'stats.sumAll.gn.json')]
    #[IsGranted(new MultiRolesExpression(Role::ADMIN))]
    public function sumAll(#[MapEntity] Gn $gn, string $_route, PersonnageRessourceService $personnageRessourceService): Response|JsonResponse|StreamedResponse
    {
        $all = $this->groupeService->sumAll($gn, $this->personnageService, $personnageRessourceService);

        foreach ($all as $id => $groupe) {
            $ingredients = '';
            foreach ($groupe['ingredient'] as $ingredient) {
                $ingredients .= $ingredient['nb'] . ' ' . $ingredient['label'] . '.' . \PHP_EOL;
            }
            $all[$id]['ingredient'] = $ingredients;

            $langues = '';
            foreach ($groupe['langues'] as $langue) {
                $langues .= $langue['nb'] . ' ' . $langue['label'] . '.' . \PHP_EOL;
            }
            $all[$id]['langues'] = $langues;

            $ressources = '';
            foreach ($groupe['ressources'] as $ressource) {
                $ressources .= $ressource['nb'] . ' ' . $ressource['label'] . '.' . \PHP_EOL;
            }
            $all[$id]['ressources'] = $ressources;
        }

        return match ($_route) {
            'api.sumAll.gn', 'stats.sumAll.gn.json' => new JsonResponse($all),
            'stats.sumAll.gn.csv' => $this->sendCsv(
                title: 'eveoniris_sumAll_' . date('Ymd'),
                header: [
                    'id',
                    'nom',
                    'richesse',
                    'renomme',
                    'ingredient',
                    'langues',
                    'ressources',
                ],
                dataProvider: $all,
            ),
            default => $this->render('statistique/sumAll.twig', [
                'all' => $all,
                'gn' => $gn,
            ]),
        };
    }

    #[OA\Get(summary: 'Liste des arrivees du GN', description: 'Heritage. Role requis : ADMIN ou ORGA (en plus de STATISTIQUE pour les statistiques).', tags: ['Anciennes routes'])]
    #[Route('/api/{gn}/list/arrivee', methods: ['GET'], name: 'api.list.arrivee.gn')]
    #[Route('/stats/{gn}/list/arrivee', name: 'stats.list.arrivee.gn')]
    #[Route('/stats/{gn}/list/arrivee/csv', name: 'stats.list.arrivee.gn.csv')]
    #[Route('/stats/{gn}/list/arrivee/json', name: 'stats.list.arrivee.gn.json')]
    #[IsGranted(new MultiRolesExpression(Role::ADMIN, Role::ORGA))]
    public function listArriveeGnAction(#[MapEntity] Gn $gn, string $_route): Response|JsonResponse|StreamedResponse
    {
        $all = $this->statsService->getListeArrivee($gn);

        return match ($_route) {
            'api.list.arrivee.gn', 'stats.list.arrivee.gn.json' => new JsonResponse($all->getResult()),
            'stats.list.arrivee.gn.csv' => $this->sendCsv(title: 'eveoniris_liste_arrivee_' . date('Ymd'), query: $all, header: [
                'nom',
                'prenom',
                'groupe',
                'couchage',
                'special',
            ]),
            default => $this->render('statistique/listArrivee.twig', [
                'all' => $all->getResult(),
                'gn' => $gn,
            ]),
        };
    }

    #[Route('/stats/classes/{gn}/csv', name: 'stats.classes.gn.csv', requirements: ['gn' => Requirement::DIGITS])]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE))]
    public function classesCsvStatsGnAction(#[MapEntity] Gn $gn): StreamedResponse
    {
        return $this->sendCsv(title: 'eveoniris_classes_gn_' . $gn->getId() . '_' . date('Ymd'), query: $this->statsService->getClassesGn($gn), header: ['total', 'label', 'id']);
    }

    #[Route('/stats/classes/{gn}', name: 'stats.classes.gn', requirements: ['gn' => Requirement::DIGITS])]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE))]
    public function classesStatsGnAction(#[MapEntity] Gn $gn): Response
    {
        return $this->render('statistique/classes.twig', [
            'classes' => $this->statsService->getClassesGn($gn)->getResult(),
            'gn' => $gn,
        ]);
    }

    #[OA\Get(summary: 'Repartition des classes du GN', description: 'Heritage. Role requis : SCENARISTE (en plus de STATISTIQUE pour les statistiques).', tags: ['Anciennes routes'])]
    #[Route('/api/classes/{gn}', methods: ['GET'], name: 'api.classes.gn', requirements: ['gn' => Requirement::DIGITS])]
    #[Route('/stats/classes/{gn}/json', name: 'stats.classes.gn.json', requirements: ['gn' => Requirement::DIGITS])]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE))]
    public function classesStatsGnApiAction(#[MapEntity] Gn $gn): JsonResponse
    {
        return new JsonResponse($this->statsService->getClassesGn($gn)->getResult());
    }

    #[Route('/stats/competenceFamily/{competenceFamily}/gn/{gn}/csv', name: 'stats.competenceFamily.gn.csv', requirements: ['competenceFamily' => Requirement::DIGITS, 'gn' => Requirement::DIGITS])]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE))]
    public function competenceFamilyCsvStatsGnAction(
        #[MapEntity]
        CompetenceFamily $competenceFamily,
        #[MapEntity]
        Gn $gn,
    ): StreamedResponse {
        return $this->sendCsv(
            title: 'eveoniris_competenceFamily_gn_' . $gn->getId() . '_' . date('Ymd'),
            query: $this->statsService->getCompetenceFamilyGn($competenceFamily, $gn),
            header: ['total', 'niveau', 'indexNiveau'],
        );
    }

    #[Route('/stats/competenceFamily/{competenceFamily}/gn/{gn}', name: 'stats.competenceFamily.gn', requirements: [
        'competenceFamily' => Requirement::DIGITS,
        'gn' => Requirement::DIGITS,
    ])]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role: Role::ORGA))]
    public function competenceFamilyStatsGnAction(
        #[MapEntity]
        CompetenceFamily $competenceFamily,
        #[MapEntity]
        Gn $gn,
    ): Response {
        return $this->render('statistique/competenceFamily.twig', [
            'competences' => $this->statsService->getCompetenceFamilyGn($competenceFamily, $gn)->getResult(),
            'competenceFamily' => $competenceFamily,
            'gn' => $gn,
        ]);
    }

    #[OA\Get(
        summary: 'Personnages du GN pour une famille de competences',
        description: 'Heritage. Role requis : SCENARISTE ou ORGA (en plus de STATISTIQUE pour les statistiques).',
        tags: ['Anciennes routes'],
    )]
    #[Route('/api/competenceFamily/{competenceFamily}/gn/{gn}', methods: ['GET'], name: 'api.competenceFamily.gn', requirements: [
        'competenceFamily' => Requirement::DIGITS,
        'gn' => Requirement::DIGITS,
    ])]
    #[Route('/stats/competenceFamily/{competenceFamily}/gn/{gn}/json', name: 'stats.competenceFamily.gn.json', requirements: ['competenceFamily' => Requirement::DIGITS, 'gn' => Requirement::DIGITS])]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role: Role::ORGA))]
    public function competenceFamilyStatsGnApiAction(
        #[MapEntity]
        CompetenceFamily $competenceFamily,
        #[MapEntity]
        Gn $gn,
    ): JsonResponse {
        return new JsonResponse($this->statsService->getCompetenceFamilyGn($competenceFamily, $gn)->getResult());
    }

    #[Route('/stats/competences/{gn}/csv', name: 'stats.competences.gn.csv', requirements: [
        'gn' => Requirement::DIGITS,
    ])]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE, Role: Role::ORGA))]
    public function competencesCsvStatsGnAction(#[MapEntity] Gn $gn): StreamedResponse
    {
        return $this->sendCsv(title: 'eveoniris_competences_gn_' . $gn->getId() . '_' . date('Ymd'), query: $this->statsService->getCompetenceGn($gn), header: ['total', 'competence', 'niveau']);
    }

    #[Route('/stats/competences/{gn}', name: 'stats.competences.gn', requirements: ['gn' => Requirement::DIGITS])]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE))]
    public function competencesStatsGnAction(#[MapEntity] Gn $gn): Response
    {
        return $this->render('statistique/competencesGn.twig', [
            'competences' => $this->statsService->getCompetenceGn($gn)->getResult(),
            'gn' => $gn,
        ]);
    }

    #[OA\Get(summary: 'Competences prises par les personnages du GN', description: 'Heritage. Role requis : SCENARISTE (en plus de STATISTIQUE pour les statistiques).', tags: ['Anciennes routes'])]
    #[Route('/api/competences/{gn}', methods: ['GET'], name: 'api.competences.gn', requirements: ['gn' => Requirement::DIGITS])]
    #[Route('/stats/competences/{gn}/json', name: 'stats.competences.gn.json', requirements: [
        'gn' => Requirement::DIGITS,
    ])]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE))]
    public function competencesStatsGnApiAction(#[MapEntity] Gn $gn): JsonResponse
    {
        return new JsonResponse($this->statsService->getCompetenceGn($gn)->getResult());
    }

    #[Route('/stats/langues/{gn}', name: 'stats.langues.gn', requirements: ['gn' => Requirement::DIGITS])]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE))]
    public function languesStatsGnAction(#[MapEntity] Gn $gn, LangueJoueursService $langueJoueursService): Response
    {
        return $this->render('statistique/languesGn.twig', [
            'langues' => $langueJoueursService->getRepartitionGn($gn),
            'gn' => $gn,
        ]);
    }

    #[Route('/stats/langues/{gn}/csv', name: 'stats.langues.gn.csv', requirements: ['gn' => Requirement::DIGITS])]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE))]
    public function languesCsvStatsGnAction(#[MapEntity] Gn $gn, LangueJoueursService $langueJoueursService): StreamedResponse
    {
        $rows = array_map(static fn (array $row): array => [$row['total'], $row['langue'], $row['secret'] ? 'secrète' : 'visible'], $langueJoueursService->getRepartitionGn($gn));

        return $this->sendCsv(title: 'eveoniris_langues_gn_' . $gn->getId() . '_' . date('Ymd'), header: ['total', 'langue', 'visibilite'], dataProvider: $rows);
    }

    #[OA\Get(summary: 'Langues des personnages du GN', description: 'Heritage. Role requis : SCENARISTE (en plus de STATISTIQUE pour les statistiques).', tags: ['Anciennes routes'])]
    #[Route('/api/langues/{gn}', methods: ['GET'], name: 'api.langues.gn', requirements: ['gn' => Requirement::DIGITS])]
    #[Route('/stats/langues/{gn}/json', name: 'stats.langues.gn.json', requirements: ['gn' => Requirement::DIGITS])]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE))]
    public function languesStatsGnApiAction(#[MapEntity] Gn $gn, LangueJoueursService $langueJoueursService): JsonResponse
    {
        return new JsonResponse($langueJoueursService->getRepartitionGn($gn));
    }

    #[OA\Get(summary: 'Liste des constructions', description: 'Heritage. Role requis : WARGAME (en plus de STATISTIQUE pour les statistiques).', tags: ['Anciennes routes'])]
    #[Route('/api/constructions', methods: ['GET'], name: 'api.constructions')]
    #[Route('/stats/constructions/json', name: 'stats.constructions.json')]
    #[IsGranted(new MultiRolesExpression(Role::WARGAME))]
    public function constructionsApiAction(): JsonResponse
    {
        return new JsonResponse($this->statsService->getConstructions()->getResult());
    }

    #[Route('/stats/constructions/csv', name: 'stats.constructions.csv')]
    #[IsGranted(new MultiRolesExpression(Role::WARGAME))]
    public function constructionsCsvStatsAction(): StreamedResponse
    {
        return $this->sendCsv(title: 'eveoniris_construction_' . date('Ymd'), query: $this->statsService->getConstructions(), header: ['fief', 'batiment', 'description', 'defense']);
    }

    #[OA\Get(
        summary: 'Constructions par fief (fief, batiment, description, defense)',
        description: 'Heritage. Role requis : WARGAME (en plus de STATISTIQUE pour les statistiques).',
        tags: ['Anciennes routes'],
    )]
    #[Route('/api/constructions/fiefs', methods: ['GET'], name: 'api.constructions.fiefs')]
    #[Route('/stats/constructions/fiefs/json', name: 'stats.constructions.fiefs.json')]
    #[IsGranted(new MultiRolesExpression(Role::WARGAME))]
    public function constructionsFiefsApiAction(): JsonResponse
    {
        return new JsonResponse($this->statsService->getConstructionsFiefs()->getResult());
    }

    #[Route('/stats/constructions/fiefs.csv', name: 'stats.constructions.fiefs.csv')]
    #[IsGranted(new MultiRolesExpression(Role::WARGAME))]
    public function constructionsFiefsCsvStatsAction(): StreamedResponse
    {
        return $this->sendCsv(title: 'eveoniris_construction_fiefs_' . date('Ymd'), query: $this->statsService->getConstructionsFiefs(), header: ['fief', 'batiment', 'description', 'defense']);
    }

    #[Route('/stats/constructions/fiefs', name: 'stats.constructions.fiefs')]
    #[IsGranted(new MultiRolesExpression(Role::WARGAME))]
    public function constructionsFiefsStatsAction(): Response
    {
        return $this->render('statistique/constructionsFiefs.twig', [
            'constructions' => $this->statsService->getConstructionsFiefs()->getResult(),
        ]);
    }

    #[Route('/stats/constructions', name: 'stats.constructions')]
    #[IsGranted(new MultiRolesExpression(Role::WARGAME))]
    public function constructionsStatsAction(): Response
    {
        return $this->render('statistique/constructions.twig', [
            'constructions' => $this->statsService->getConstructions()->getResult(),
        ]);
    }

    #[OA\Get(summary: 'Objets de jeu sans personnage rattache', description: 'Heritage. Role requis : ORGA ou SCENARISTE (en plus de STATISTIQUE pour les statistiques).', tags: ['Anciennes routes'])]
    #[Route('/api/gameItemWithoutPersonnage', methods: ['GET'], name: 'api.gameItemWithoutPersonnage')]
    #[Route('/stats/gameItemWithoutPersonnage/json', name: 'stats.gameItemWithoutPersonnage.json')]
    #[IsGranted(new MultiRolesExpression(Role::ORGA, Role::SCENARISTE))]
    public function gameItemWithoutPersonnageApiAction(): JsonResponse
    {
        return new JsonResponse($this->statsService->getGameItemWithoutPersonnage()->getResult());
    }

    #[Route('/stats/gameItemWithoutPersonnage/csv', name: 'stats.gameItemWithoutPersonnage.csv', requirements: [
        'gn' => Requirement::DIGITS,
    ])]
    #[IsGranted(new MultiRolesExpression(Role::ORGA, Role::SCENARISTE))]
    public function gameItemWithoutPersonnageCsvStatsAction(): StreamedResponse
    {
        return $this->sendCsv(title: 'eveoniris_getGameItemWithoutPersonnage_' . date('Ymd'), query: $this->statsService->getGameItemWithoutPersonnage(), header: [
            'id',
            'label',
            'quality_id',
            'numero',
            'identification',
            'couleur',
            'quantite',
            'objet_id',
        ]);
    }

    #[Route('/stats/gameItemWitoutPersonnage', name: 'stats.gameItemWithoutPersonnage')]
    #[IsGranted(new MultiRolesExpression(Role::ORGA, Role::SCENARISTE))]
    public function gameItemWithoutPersonnageStatsAction(): Response
    {
        return $this->render('statistique/gameItemWithoutPersonnage.twig', [
            'gameItemWithoutPersonnages' => $this->statsService->getGameItemWithoutPersonnage()->getResult(),
        ]);
    }

    #[Route('/statistique', name: 'statistique')]
    #[Route('/statistique/{gn}', name: 'statistique.gn', requirements: ['gn' => Requirement::DIGITS])]
    #[IsGranted('ROLE_ADMIN', message: 'You are not allowed to access the admin dashboard.')]
    public function indexAction(
        ?Gn $gn,
        Request $request,
        EntityManagerInterface $entityManager,
        StatistiqueDashboardService $dashboard,
    ): Response {
        $gnRepository = $entityManager->getRepository(Gn::class);

        if (!$gn && $request->query->get('gn')) {
            $gn = $gnRepository->find($request->query->get('gn'));
        }
        $gn ??= $gnRepository->findNext();

        return $this->render('statistique/index.twig', [
            'gn' => $gn,
            'allGns' => $gnRepository->findAll(),
            'kpis' => $gn ? $dashboard->getKpis($gn) : null,
            'repartitions' => $gn ? $dashboard->getRepartitions($gn) : null,
        ]);
    }

    #[OA\Get(summary: 'Participants mineurs du GN (donnees sensibles)', description: 'Heritage. Role requis : ORGA (en plus de STATISTIQUE pour les statistiques).', tags: ['Anciennes routes'])]
    #[Route('/api/mineurs/{gn}', methods: ['GET'], name: 'api.mineurs.gn', requirements: ['gn' => Requirement::DIGITS])]
    #[Route('/stats/mineurs/{gn}/json', name: 'stats.mineurs.gn.json', requirements: ['gn' => Requirement::DIGITS])]
    #[IsGranted(new MultiRolesExpression(Role::ORGA))]
    public function mineursApiGnAction(#[MapEntity] Gn $gn): JsonResponse
    {
        return new JsonResponse($this->statsService->getMineurs($gn)->getResult());
    }

    #[Route('/stats/mineurs/{gn}/csv', name: 'stats.mineurs.gn.csv', requirements: ['gn' => Requirement::DIGITS])]
    #[IsGranted(new MultiRolesExpression(Role::ORGA))]
    public function mineursCsvStatsGnAction(#[MapEntity] Gn $gn): StreamedResponse
    {
        return $this->sendCsv(title: 'eveoniris_mineurs_gn_' . $gn->getId() . '_' . date('Ymd'), query: $this->statsService->getMineurs($gn), header: [
            'nom',
            'prenom_usage',
            'prenom',
            'userId',
            'email',
            'email_contact',
            'groupeId',
            'groupe',
            'personnageId',
            'personnage',
            'sensible',
        ]);
    }

    #[Route('/stats/mineurs/{gn}', name: 'stats.mineurs.gn', requirements: ['gn' => Requirement::DIGITS])]
    #[IsGranted(new MultiRolesExpression(Role::ORGA))]
    public function mineursStatsGnAction(#[MapEntity] Gn $gn): Response
    {
        return $this->render('statistique/mineursGn.twig', [
            'mineurs' => $this->statsService->getMineurs($gn)->getResult(),
            'gn' => $gn,
        ]);
    }

    #[OA\Get(
        summary: 'Nombre de personnages d une classe par groupe pour un GN',
        description: 'Heritage. Role requis : ORGA ou SCENARISTE (en plus de STATISTIQUE pour les statistiques).',
        tags: ['Anciennes routes'],
    )]
    #[Route('/api/nbClasseGroupe/classe/{classe}/gn/{gn}', methods: ['GET'], name: 'api.nbClasseGroupe.gn', requirements: [
        'gn' => Requirement::DIGITS,
        'classe' => Requirement::DIGITS,
    ])]
    #[Route('/stats/nbClasseGroupe/classe/{classe}/gn/{gn}', name: 'stats.nbClasseGroupe.gn', requirements: [
        'gn' => Requirement::DIGITS,
        'classe' => Requirement::DIGITS,
    ])]
    #[Route('/stats/nbClasseGroupe/classe/{classe}/gn/{gn}/csv', name: 'stats.nbClasseGroupe.gn.csv', requirements: [
        'gn' => Requirement::DIGITS,
        'classe' => Requirement::DIGITS,
    ])]
    #[Route('/stats/nbClasseGroupe/classe/{classe}/gn/{gn}/json', name: 'stats.nbClasseGroupe.gn.json', requirements: [
        'gn' => Requirement::DIGITS,
        'classe' => Requirement::DIGITS,
    ])]
    #[IsGranted(new MultiRolesExpression(Role::ORGA, Role::SCENARISTE))]
    public function nbClasseGroupeGnAction(
        #[MapEntity]
        Gn $gn,
        #[MapEntity]
        Classe $classe,
        string $_route,
    ): Response|JsonResponse|StreamedResponse {
        $dataQuery = $this->statsService->nbClasseGroupeGn($gn, $classe);

        return match ($_route) {
            'api.nbClasseGroupe.gn', 'stats.nbClasseGroupe.gn.json' => new JsonResponse($dataQuery->getResult()),
            'stats.nbClasseGroupe.gn.csv' => $this->sendCsv(title: 'nbClasseGroupe' . $gn->getId() . '_' . date('Ymd'), query: $dataQuery, header: [
                'total',
                'id',
                'label',
                'level',
            ]),
            default => $this->render('statistique/nbClasseGroupe.twig', [
                'nbClasseGroupes' => $dataQuery->getResult(),
                'gn' => $gn,
                'classe' => $classe,
            ]),
        };
    }

    #[OA\Get(summary: 'Potions de depart des personnages du GN', description: 'Heritage. Role requis : ORGA ou SCENARISTE (en plus de STATISTIQUE pour les statistiques).', tags: ['Anciennes routes'])]
    #[Route('/api/potionsDepart/{gn}', methods: ['GET'], name: 'api.potionsDepart.gn', requirements: ['gn' => Requirement::DIGITS])]
    #[Route('/stats/potionsDepart/{gn}', name: 'stats.potionsDepart.gn', requirements: ['gn' => Requirement::DIGITS])]
    #[Route('/stats/potionsDepart/{gn}/csv', name: 'stats.potionsDepart.gn.csv', requirements: [
        'gn' => Requirement::DIGITS,
    ])]
    #[Route('/stats/potionsDepart/{gn}/json', name: 'stats.potionsDepart.gn.json', requirements: [
        'gn' => Requirement::DIGITS,
    ])]
    #[IsGranted(new MultiRolesExpression(Role::ORGA, Role::SCENARISTE))]
    public function potionsDepartGnAction(#[MapEntity] Gn $gn, string $_route): Response|JsonResponse|StreamedResponse
    {
        return match ($_route) {
            'api.potionsDepart.gn', 'stats.potionsDepart.gn.json' => new JsonResponse($this->statsService->getPotionsDepartGn($gn)->getResult()),
            'stats.potionsDepart.gn.csv' => $this->sendCsv(title: 'eveoniris_potionsDepartGn_gn_' . $gn->getId() . '_' . date('Ymd'), query: $this->statsService->getPotionsDepartGn($gn), header: [
                'potion_id',
                'personnage_id',
                'personnage',
                'label',
                'numero',
                'niveau',
            ]),
            default => $this->render('statistique/potionsDepart.twig', [
                'potionsDeparts' => $this->statsService->getPotionsDepartGn($gn)->getResult(),
                'gn' => $gn,
            ]),
        };
    }

    #[Route('/stats/religion/{religion}/gn/{gn}/personnage/csv', name: 'stats.religionPersonnage.gn.csv', requirements: [
        'gn' => Requirement::DIGITS,
        'personnage' => Requirement::DIGITS,
    ])]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE))]
    public function religionPersonnageCsvStatsGnAction(
        #[MapEntity]
        Gn $gn,
        #[MapEntity]
        Religion $religion,
        ReligionRepository $religionRepository,
    ): StreamedResponse {
        return $this->sendCsv(title: 'eveoniris_religion_personnage_gn_' . $gn->getId() . '_' . date('Ymd'), query: $religionRepository->getPersonnagesByReligions($gn, $religion), header: [
            'religionId',
            'label',
            'level',
            'personnage',
            'personnageId',
            'vivant',
            'pnj',
            'email',
        ]);
    }

    #[Route('/stats/religion/{religion}/gn/{gn}/personnage', name: 'stats.religionPersonnage.gn', requirements: [
        'gn' => Requirement::DIGITS,
        'personnage' => Requirement::DIGITS,
    ])]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE))]
    public function religionPersonnageStatsGnAction(
        #[MapEntity]
        Gn $gn,
        #[MapEntity]
        Religion $religion,
        ReligionRepository $religionRepository,
    ): Response {
        return $this->render('statistique/religionPersonnages.twig', [
            'religionPersonnages' => $religionRepository->getPersonnagesByReligions($gn, $religion)->getResult(),
            'gn' => $gn,
            'religion' => $religion,
        ]);
    }

    #[OA\Get(summary: 'Personnages d une religion pour un GN', description: 'Heritage. Role requis : SCENARISTE (en plus de STATISTIQUE pour les statistiques).', tags: ['Anciennes routes'])]
    #[Route('/api/religion/{religion}/gn/{gn}/personnage', methods: ['GET'], name: 'api.religionPersonnage.gn', requirements: [
        'gn' => Requirement::DIGITS,
        'personnage' => Requirement::DIGITS,
    ])]
    #[Route('/stats/religion/{religion}/gn/{gn}/personnage/json', name: 'stats.religionPersonnage.gn.json', requirements: [
        'gn' => Requirement::DIGITS,
        'personnage' => Requirement::DIGITS,
    ])]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE))]
    public function religionPersonnageStatsGnApiAction(
        #[MapEntity]
        Gn $gn,
        #[MapEntity]
        Religion $religion,
        ReligionRepository $religionRepository,
    ): JsonResponse {
        return new JsonResponse($religionRepository->getPersonnagesByReligions($gn, $religion)->getResult());
    }

    #[OA\Get(summary: 'Religions des personnages du GN', description: 'Heritage. Role requis : ORGA ou SCENARISTE (en plus de STATISTIQUE pour les statistiques).', tags: ['Anciennes routes'])]
    #[Route('/api/religions/{gn}', methods: ['GET'], name: 'api.religions.gn', requirements: ['gn' => Requirement::DIGITS])]
    #[Route('/stats/religions/{gn}', name: 'stats.religions.gn', requirements: ['gn' => Requirement::DIGITS])]
    #[Route('/stats/religions/{gn}/csv', name: 'stats.religions.gn.csv', requirements: ['gn' => Requirement::DIGITS])]
    #[Route('/stats/religions/{gn}/json', name: 'stats.religions.gn.json', requirements: ['gn' => Requirement::DIGITS])]
    #[IsGranted(new MultiRolesExpression(Role::ORGA, Role::SCENARISTE))]
    public function religionsGnAction(#[MapEntity] Gn $gn, string $_route): Response|JsonResponse|StreamedResponse
    {
        $dataQuery = $this->statsService->getReligionsLevelGn($gn);
        $chartData = [
            'labels' => [],
            'data' => [],
        ];
        foreach ($this->statsService->getReligionsGn($gn)->getResult() as $data) {
            $chartData['labels'][] = $data['label'];
            $chartData['values'][] = $data['total'];
        }

        return match ($_route) {
            'api.religions.gn', 'stats.religions.gn.json' => new JsonResponse($dataQuery->getResult()),
            'stats.religions.gn.csv' => $this->sendCsv(title: 'eveoniris_religions_gn_' . $gn->getId() . '_' . date('Ymd'), query: $dataQuery, header: [
                'total',
                'id',
                'label',
                'level',
            ]),
            default => $this->render('statistique/religions.twig', [
                'religions' => $dataQuery->getResult(),
                'gn' => $gn,
                'chartData' => $chartData,
            ]),
        };
    }

    #[OA\Get(summary: 'Pratiquants par religion pour un GN', description: 'Heritage. Role requis : SCENARISTE (en plus de STATISTIQUE pour les statistiques).', tags: ['Anciennes routes'])]
    #[Route('/api/religions/pratiquants/{gn}', methods: ['GET'], name: 'api.religions.pratiquants', requirements: [
        'gn' => Requirement::DIGITS,
    ])]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE))]
    public function religionsPratiquantsAction(#[MapEntity] Gn $gn): JsonResponse
    {
        $rsm = new ResultSetMapping();
        $rsm->addScalarResult('pratiquants', 'pratiquants', 'integer');
        $rsm->addScalarResult('religion', 'religion', 'string');
        $rsm->addScalarResult('niveau', 'niveau', 'string');

        /** @noinspection SqlNoDataSourceInspection */
        $query = $this->entityManager->createNativeQuery(<<<SQL
            SELECT r.label as religion, count(perso.id) as pratiquants, rl.label as niveau
            FROM participant p
                     INNER JOIN personnages_religions pr ON p.personnage_id = pr.personnage_id
                     INNER JOIN religion r ON pr.religion_id = r.id
                     INNER JOIN personnage perso ON pr.personnage_id = perso.id
                     INNER JOIN religion_level rl ON pr.religion_level_id = rl.id
            WHERE perso.vivant = 1 and p.gn_id = :gnid
            GROUP BY pr.religion_id, rl.label
            ORDER BY pratiquants DESC;
            SQL, $rsm)->setParameter('gnid', $gn->getId());

        return new JsonResponse($query->getResult());
    }

    #[Route('/stats/renomme/{gn}/csv', name: 'stats.renomme.gn.csv', requirements: ['gn' => Requirement::DIGITS])]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE))]
    public function renommeCsvStatsGnAction(#[MapEntity] Gn $gn): StreamedResponse
    {
        return $this->sendCsv(title: 'eveoniris_renomme_gn_' . $gn->getId() . '_' . date('Ymd'), query: $this->statsService->getRenommeGn($gn), header: ['total', 'grp_renome']);
    }

    #[OA\Get(summary: 'Renommee des groupes du GN', description: 'Heritage. Role requis : ORGA ou SCENARISTE (en plus de STATISTIQUE pour les statistiques).', tags: ['Anciennes routes'])]
    #[Route('/api/renommeGroupe/{gn}', methods: ['GET'], name: 'api.renommeGroupe.gn', requirements: ['gn' => Requirement::DIGITS])]
    #[Route('/stats/renommeGroupe/{gn}', name: 'stats.renommeGroupe.gn', requirements: ['gn' => Requirement::DIGITS])]
    #[Route('/stats/renommeGroupe/{gn}/csv', name: 'stats.renommeGroupe.gn.csv', requirements: [
        'gn' => Requirement::DIGITS,
    ])]
    #[Route('/stats/renommeGroupe/{gn}/json', name: 'stats.renommeGroupe.gn.json', requirements: [
        'gn' => Requirement::DIGITS,
    ])]
    #[IsGranted(new MultiRolesExpression(Role::ORGA, Role::SCENARISTE))]
    public function renommeGroupeGnAction(#[MapEntity] Gn $gn, string $_route): Response|JsonResponse|StreamedResponse
    {
        $dataQuery = $this->statsService->renommeGroupeGn($gn, 10);

        return match ($_route) {
            'api.renommeGroupe.gn', 'stats.renommeGroupe.gn.json' => new JsonResponse($dataQuery->getResult()),
            'stats.renommeGroupe.gn.csv' => $this->sendCsv(title: 'eveoniris_renommeGroupe_gn_' . $gn->getId() . '_' . date('Ymd'), query: $dataQuery, header: [
                'total',
                'id',
                'label',
                'level',
            ]),
            default => $this->render('statistique/renommeGroupe.twig', [
                'renommeGroupes' => $dataQuery->getResult(),
                'gn' => $gn,
            ]),
        };
    }

    #[Route('/stats/renomme/{gn}', name: 'stats.renomme.gn', requirements: ['gn' => Requirement::DIGITS])]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE))]
    public function renommeStatsGnAction(#[MapEntity] Gn $gn): Response
    {
        return $this->render('statistique/renomme.twig', [
            'renommes' => $this->statsService->getRenommeGn($gn)->getResult(),
            'gn' => $gn,
        ]);
    }

    #[OA\Get(summary: 'Renommee des personnages du GN', description: 'Heritage. Role requis : SCENARISTE (en plus de STATISTIQUE pour les statistiques).', tags: ['Anciennes routes'])]
    #[Route('/api/renomme/{gn}', methods: ['GET'], name: 'api.renomme.gn', requirements: ['gn' => Requirement::DIGITS])]
    #[Route('/stats/renomme/{gn}/json', name: 'stats.renomme.gn.json', requirements: ['gn' => Requirement::DIGITS])]
    #[IsGranted(new MultiRolesExpression(Role::SCENARISTE))]
    public function renommeStatsGnApiAction(#[MapEntity] Gn $gn): JsonResponse
    {
        return new JsonResponse($this->statsService->getRenommeGn($gn)->getResult());
    }

    #[OA\Get(
        summary: 'Participants avec informations sensibles du GN (donnees sensibles)',
        description: 'Heritage. Role requis : ORGA ou SCENARISTE (en plus de STATISTIQUE pour les statistiques).',
        tags: ['Anciennes routes'],
    )]
    #[Route('/api/sensible/{gn}', methods: ['GET'], name: 'api.sensible.gn', requirements: ['gn' => Requirement::DIGITS])]
    #[Route('/stats/sensible/{gn}', name: 'stats.sensible.gn', requirements: ['gn' => Requirement::DIGITS])]
    #[Route('/stats/sensible/{gn}/csv', name: 'stats.sensible.gn.csv', requirements: ['gn' => Requirement::DIGITS])]
    #[Route('/stats/sensible/{gn}/json', name: 'stats.sensible.gn.json', requirements: ['gn' => Requirement::DIGITS])]
    #[IsGranted(new MultiRolesExpression(Role::ORGA, Role::SCENARISTE))]
    public function sensibleGnAction(#[MapEntity] Gn $gn, string $_route): Response|JsonResponse|StreamedResponse
    {
        $dataQuery = $this->statsService->sensibleGn($gn);

        return match ($_route) {
            'api.sensible.gn', 'stats.sensible.gn.json' => new JsonResponse($dataQuery->getResult()),
            'stats.sensible.gn.csv' => $this->sendCsv(title: 'sensible' . $gn->getId() . '_' . date('Ymd'), query: $dataQuery, header: [
                'nom',
                'prenom_usage',
                'prenom',
                'userId',
                'email',
                'email_contact',
                'groupeId',
                'groupe',
                'personnageId',
                'personnage',
                'sensible',
            ]),
            default => $this->render('statistique/sensible.twig', [
                'sensibles' => $dataQuery->getResult(),
                'gn' => $gn,
            ]),
        };
    }

    #[Route('/stats', name: 'stats')]
    #[Route('/stats/list', name: 'stats.list')]
    #[IsGranted(Role::STATISTIQUE->value)]
    public function statsAction(Request $request, EntityManagerInterface $entityManager): Response
    {
        $allGns = $entityManager->getRepository(Gn::class)->findAll();
        // $request->query->get() évalue sa valeur par défaut même quand ?gn= est
        // fourni : on ne doit donc pas indexer $allGns[0] sans garde, sinon la
        // page plante sur une base sans GN. find(null) lèverait aussi une
        // exception « identifier id is missing ».
        $firstGn = $allGns[0] ?? null;
        $selectedGnId = $request->query->get('gn') ?: $firstGn?->getId();
        $selectedGn = null !== $selectedGnId ? $entityManager->getRepository(Gn::class)->find((int) $selectedGnId) : null;

        return $this->render('statistique/list.twig', [
            'allGns' => $allGns,
            'selectedGnId' => $selectedGnId,
            'selectedGn' => $selectedGn,
        ]);
    }

    /**
     * Extract de tous les personnages avec, pour chacun, une colonne par famille
     * de compétences (le meilleur niveau atteint dans la famille, 0 si absent).
     *
     * Le filtre `?gn=` est optionnel : sans lui la liste est globale.
     */
    #[Route('/stats/personnages', name: 'stats.personnages', methods: ['GET'])]
    #[Route('/stats/personnages/csv', name: 'stats.personnages.csv', methods: ['GET'])]
    #[Route('/stats/personnages/json', name: 'stats.personnages.json', methods: ['GET'])]
    #[OA\Get(summary: 'Extraction des personnages', description: 'Heritage. Role requis : ADMIN ou SCENARISTE (en plus de STATISTIQUE pour les statistiques).', tags: ['Anciennes routes'])]
    #[Route('/api/personnages', name: 'api.personnages', methods: ['GET'])]
    #[IsGranted(new MultiRolesExpression(Role::ADMIN, Role::SCENARISTE))]
    public function personnagesExtractAction(Request $request, EntityManagerInterface $entityManager, string $_route): Response|JsonResponse|StreamedResponse
    {
        $gn = $this->resolveGnFromQuery($request, $entityManager);
        $families = $this->statsService->getPersonnagesExtractFamilies();
        $dataQuery = $this->statsService->getPersonnagesExtract($gn);

        return match ($_route) {
            'api.personnages', 'stats.personnages.json' => new JsonResponse($dataQuery->getResult()),
            'stats.personnages.csv' => $this->sendCsv(
                title: 'personnages_extract' . (null !== $gn ? '_gn_' . $gn->getId() : '') . '_' . date('Ymd'),
                query: $dataQuery,
                header: array_merge(
                    [
                        'personnageId',
                        'nom',
                        'classe',
                        'age',
                        'ageReel',
                        'genre',
                        'origine',
                        'renomme',
                        'vivant',
                        'pnj',
                        'xpTotal',
                        'nbPersosMortsJoueur',
                        'userId',
                        'email',
                    ],
                    array_map(static fn (CompetenceFamily $family): string => $family->getLabel(), $families),
                ),
            ),
            default => $this->render('statistique/personnages.twig', [
                'personnages' => $dataQuery->getResult(),
                'familles' => $families,
                'allGns' => $entityManager->getRepository(Gn::class)->findBy([], ['label' => 'ASC']),
                'selectedGn' => $gn,
            ]),
        };
    }

    /**
     * Le paramètre `?gn=` de l'extract est optionnel et peut être absent ou vide.
     */
    private function resolveGnFromQuery(Request $request, EntityManagerInterface $entityManager): ?Gn
    {
        $gnId = $request->query->get('gn');
        if (null === $gnId || '' === $gnId) {
            return null;
        }

        return $entityManager->getRepository(Gn::class)->find((int) $gnId);
    }

    #[Route('/stats/users/roles', name: 'stats.users.roles')]
    #[IsGranted(new MultiRolesExpression(Role::ADMIN))]
    public function usersRolesAction(): Response
    {
        $roles = [];
        foreach (Role::toArray() as $simple => $role) {
            if (Role::USER->value === $role) {
                continue;
            }
            $roles[$simple] = $this->statsService->getUsersRole(Role::tryFrom($role))->getResult();
        }

        return $this->render('statistique/usersRoles.twig', [
            'roles' => $roles,
        ]);
    }

    #[OA\Get(summary: 'Ecart d XP des personnages du GN (parametre gap)', description: 'Heritage. Role requis : ADMIN (en plus de STATISTIQUE pour les statistiques).', tags: ['Anciennes routes'])]
    #[Route('/api/xpGap/{gn}/{gap}', methods: ['GET'], name: 'api.xpGap.gn', requirements: ['gn' => Requirement::DIGITS], defaults: ['gap' => 50])]
    #[Route('/stats/xpGap/{gn}/{gap}', name: 'stats.xpGap.gn', requirements: ['gn' => Requirement::DIGITS], defaults: ['gap' => 50])]
    #[Route('/stats/xpGap/{gn}/{gap}/csv', name: 'stats.xpGap.gn.csv', requirements: ['gn' => Requirement::DIGITS], defaults: ['gap' => 50])]
    #[Route('/stats/xpGap/{gn}/{gap}/json', name: 'stats.xpGap.gn.json', requirements: ['gn' => Requirement::DIGITS], defaults: ['gap' => 50])]
    #[IsGranted(new MultiRolesExpression(Role::ADMIN))]
    public function xpGapGnAction(
        #[MapEntity]
        Gn $gn,
        string $_route,
        int $gap = 50,
    ): Response|JsonResponse|StreamedResponse {
        $dataQuery = $this->statsService->getXpGap($gn, $gap);

        return match ($_route) {
            'api.xpGap.gn', 'stats.xpGap.gn.json' => new JsonResponse($dataQuery->getResult()),
            'stats.xpGap.gn.csv' => $this->sendCsv(title: 'xpGap_' . $gn->getId() . '_' . date('Ymd'), query: $dataQuery, header: [
                'perso_id',
                'perso_nom',
                'xp_restant',
                'total',
                'gourpe_id',
                'groupe_nom',
            ]),
            default => $this->render('statistique/xpGap.twig', [
                'xpGaps' => $dataQuery->getResult(),
                'gn' => $gn,
                'gap' => $gap,
            ]),
        };
    }

    #[OA\Get(summary: 'Organisation des groupes du GN', description: 'Heritage. Role requis : ORGA ou SCENARISTE (en plus de STATISTIQUE pour les statistiques).', tags: ['Anciennes routes'])]
    #[Route('/api/groupeOrganisation/{gn}', methods: ['GET'], name: 'api.groupeOrganisation.gn', requirements: ['gn' => Requirement::DIGITS])]
    #[Route('/stats/groupeOrganisation/{gn}', name: 'stats.groupeOrganisation.gn', requirements: ['gn' => Requirement::DIGITS])]
    #[Route('/stats/groupeOrganisation/{gn}/csv', name: 'stats.groupeOrganisation.gn.csv', requirements: ['gn' => Requirement::DIGITS])]
    #[Route('/stats/groupeOrganisation/{gn}/json', name: 'stats.groupeOrganisation.gn.json', requirements: ['gn' => Requirement::DIGITS])]
    #[IsGranted(new MultiRolesExpression(Role::ORGA, Role::SCENARISTE))]
    public function groupeOrganisationAction(
        #[MapEntity]
        Gn $gn,
        string $_route,
    ): Response|JsonResponse|StreamedResponse {
        $allGns = $this->entityManager->getRepository(Gn::class)->findBy([], ['date_debut' => 'ASC']);
        $previousGn = null;
        foreach ($allGns as $index => $aGn) {
            if ($aGn->getId() === $gn->getId() && $index > 0) {
                $previousGn = $allGns[$index - 1];
                break;
            }
        }

        $currentGroupeGns = $this->entityManager->getRepository(GroupeGn::class)->findBy(['gn' => $gn]);
        $previousGroupeGns = $previousGn ? $this->entityManager->getRepository(GroupeGn::class)->findBy(['gn' => $previousGn]) : [];

        $groupes = [];
        foreach ($currentGroupeGns as $ggn) {
            $groupe = $ggn->getGroupe();
            $groupId = $groupe->getId();
            $groupes[$groupId] ??= ['groupe' => $groupe, 'current' => $ggn, 'previous' => null];
        }
        foreach ($previousGroupeGns as $ggn) {
            $groupe = $ggn->getGroupe();
            $groupId = $groupe->getId();
            if (!isset($groupes[$groupId])) {
                $groupes[$groupId] = ['groupe' => $groupe, 'current' => null, 'previous' => $ggn];
            } else {
                $groupes[$groupId]['previous'] = $ggn;
            }
        }

        $data = [];
        foreach ($groupes as $item) {
            $groupe = $item['groupe'];
            $currentGroupeGn = $item['current'];
            $previousGroupeGn = $item['previous'];
            $scenarist = $groupe->getScenariste();

            $currentParticipant = $currentGroupeGn?->getParticipant();
            $currentResponsable = $currentParticipant?->getUser();

            $previousParticipant = $previousGroupeGn?->getParticipant();
            $previousResponsable = $previousParticipant?->getUser();

            $data[] = [
                'numero' => $groupe->getNumero(),
                'nom' => $groupe->getNom(),
                'places_prises' => $currentGroupeGn?->getNombreMembres() ?? 0,
                'places_total' => $currentGroupeGn?->getPlaceTotal() ?? $groupe->getPlaceTotal(),
                'scenariste' => $scenarist ? $this->formatUserName($scenarist) : null,
                'mail_scenariste' => $scenarist?->getEmail(),
                'responsable_gn_passe' => $previousResponsable ? $this->formatUserName($previousResponsable) : null,
                'mail_responsable_gn_passe' => $previousResponsable?->getEmail(),
                'code_gn_passe' => $previousGroupeGn?->getCode(),
                'responsable_gn_venir' => $currentResponsable ? $this->formatUserName($currentResponsable) : null,
                'mail_responsable_gn_venir' => $currentResponsable?->getEmail(),
                'code_promo_gn_venir' => $currentGroupeGn?->getCode(),
                'dans_gn_passe' => null !== $previousGroupeGn,
                'dans_gn_venir' => null !== $currentGroupeGn,
                'presence' => match (true) {
                    null !== $previousGroupeGn && null !== $currentGroupeGn => 'Les deux',
                    null !== $previousGroupeGn => 'GN passé seulement',
                    null !== $currentGroupeGn => 'GN à venir seulement',
                    default => '',
                },
            ];
        }

        usort($data, static fn (array $a, array $b): int => $a['numero'] <=> $b['numero']);

        return match ($_route) {
            'api.groupeOrganisation.gn', 'stats.groupeOrganisation.gn.json' => new JsonResponse($data),
            'stats.groupeOrganisation.gn.csv' => $this->sendCsv(title: 'eveoniris_groupeOrganisation_' . $gn->getId() . '_' . date('Ymd'), dataProvider: $data, header: [
                'numero',
                'nom',
                'places_prises',
                'places_total',
                'scenariste',
                'mail_scenariste',
                'responsable_gn_passe',
                'mail_responsable_gn_passe',
                'code_gn_passe',
                'responsable_gn_venir',
                'mail_responsable_gn_venir',
                'code_promo_gn_venir',
                'presence',
            ]),
            default => $this->render('statistique/groupeOrganisation.twig', [
                'data' => $data,
                'gn' => $gn,
                'previousGn' => $previousGn,
            ]),
        };
    }

    private function formatUserName(User $user): string
    {
        $parts = [];
        if ($user->getEtatCivil()) {
            if ($user->getEtatCivil()->getNom()) {
                $parts[] = $user->getEtatCivil()->getNom();
            }
            if ($user->getEtatCivil()->getPrenom()) {
                $parts[] = $user->getEtatCivil()->getPrenom();
            }
        }
        $parts[] = $user->getUsername();

        return implode(' ', $parts);
    }
}
