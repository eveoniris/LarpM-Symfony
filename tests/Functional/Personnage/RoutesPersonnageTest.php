<?php

declare(strict_types=1);

namespace App\Tests\Functional\Personnage;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Routing\RouterInterface;

/**
 * Le découpage de PersonnageController par thème ne change aucune adresse : chaque route personnage.* garde
 * son nom et son chemin (liens des templates, favoris, redirections).
 */
#[Group('functional')]
final class RoutesPersonnageTest extends KernelTestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function routes(): iterable
    {
        yield 'personnage.add.background' => ['personnage.add.background', '/personnage/{personnage}/addBackground'];
        yield 'personnage.add.chronologie' => ['personnage.add.chronologie', '/personnage/{personnage}/addChronologie'];
        yield 'personnage.add.competence' => ['personnage.add.competence', '/personnage/{personnage}/competence/add'];
        yield 'personnage.add.connaissance' => ['personnage.add.connaissance', '/personnage/{personnage}/connaissance/{connaissance}/add'];
        yield 'personnage.add.descendant' => ['personnage.add.descendant', '/personnage/{personnage}/addDescendant'];
        yield 'personnage.add.lignee' => ['personnage.add.lignee', '/personnage/{personnage}/addLignee'];
        yield 'personnage.add.potion' => ['personnage.add.potion', '/personnage/{personnage}/addPotion'];
        yield 'personnage.add.priere' => ['personnage.add.priere', '/personnage/{personnage}/priere/{priere}/add'];
        yield 'personnage.add.sort' => ['personnage.add.sort', '/personnage/{personnage}/sort/{sort}/add'];
        yield 'personnage.add.technologie' => ['personnage.add.technologie', '/personnage/{personnage}/technologie/{technologie}/add'];
        yield 'personnage.bonus.add' => ['personnage.bonus.add', '/personnage/{personnage}/bonus/add'];
        yield 'personnage.bonus.delete' => ['personnage.bonus.delete', '/personnage/{personnage}/bonus/{personnageBonus}/delete'];
        yield 'personnage.admin.add' => ['personnage.admin.add', '/personnage/admin/add'];
        yield 'personnage.apprentissage' => ['personnage.apprentissage', '/personnage/{personnage}/apprentissage'];
        yield 'personnage.apprentissage.delete' => ['personnage.apprentissage.delete', '/personnage/{personnage}/apprentissage/{apprentissage}/delete'];
        yield 'personnage.apprentissage.detail' => ['personnage.apprentissage.detail', '/personnage/{personnage}/apprentissage/{apprentissage}/detail'];
        yield 'personnage.carte.alchimie' => ['personnage.carte.alchimie', '/personnage/{personnage}/carte-alchimie'];
        yield 'personnage.competence.detail' => ['personnage.competence.detail', '/personnage/{personnage}/competence/{competence}/detail'];
        yield 'personnage.competence.document' => ['personnage.competence.document', '/personnage/{personnage}/competence/{competence}/document'];
        yield 'personnage.connaissance.detail' => ['personnage.connaissance.detail', '/personnage/{personnage}/connaissance/{connaissance}'];
        yield 'personnage.connaissance.document' => ['personnage.connaissance.document', '/personnage/{personnage}/connaissance/{connaissance}/document'];
        yield 'personnage.delete' => ['personnage.delete', '/personnage/{personnage}/delete'];
        yield 'personnage.delete.background' => ['personnage.delete.background', '/personnage/{personnage}/background/{background}/delete'];
        yield 'personnage.delete.chronologie' => ['personnage.delete.chronologie', '/personnage/{personnage}/chronologie/{personnageChronologie}/delete'];
        yield 'personnage.delete.competence' => ['personnage.delete.competence', '/personnage/{personnage}/deleteCompetence'];
        yield 'personnage.delete.connaissance' => ['personnage.delete.connaissance', '/personnage/{personnage}/connaissance/{connaissance}/delete'];
        yield 'personnage.delete.domaine' => ['personnage.delete.domaine', '/personnage/{personnage}/domaine/{domaine}/delete'];
        yield 'personnage.delete.langue' => ['personnage.delete.langue', '/personnage/{personnage}/deleteLangue/{personnageLangue}'];
        yield 'personnage.delete.lignee' => ['personnage.delete.lignee', '/personnage/{personnage}/lignee/{personnageLignee}/delete'];
        yield 'personnage.delete.potion' => ['personnage.delete.potion', '/personnage/{personnage}/potion/{potion}/delete'];
        yield 'personnage.delete.religion' => ['personnage.delete.religion', '/personnage/{personnage}/religion/{personnageReligion}/delete'];
        yield 'personnage.delete.sort' => ['personnage.delete.sort', '/personnage/{personnage}/sort/{sort}/delete'];
        yield 'personnage.delete.technologie' => ['personnage.delete.technologie', '/personnage/{personnage}/technologie/{technologie}/delete'];
        yield 'personnage.detail' => ['personnage.detail', '/personnage/{personnage}'];
        yield 'personnage.detail.tab' => ['personnage.detail.tab', '/personnage/{personnage}/detail/{tab}'];
        yield 'personnage.document.detail' => ['personnage.document.detail', '/personnage/{personnage}/document/{document}/detail'];
        yield 'personnage.documents' => ['personnage.documents', '/personnage/{personnage}/documents'];
        yield 'personnage.domaine' => ['personnage.domaine', '/personnage/{personnage}/domaineMagie'];
        yield 'personnage.duplicate' => ['personnage.duplicate', '/personnage/{personnage}/duplicate'];
        yield 'personnage.edit.langue' => ['personnage.edit.langue', '/personnage/{personnage}/editLangue/{personnageLangue}'];
        yield 'personnage.enveloppe.print' => ['personnage.enveloppe.print', '/personnage/{personnage}/enveloppe/print'];
        yield 'personnage.espece' => ['personnage.espece', '/personnage/{personnage}/espece'];
        yield 'personnage.export' => ['personnage.export', '/personnage/{personnage}/export'];
        yield 'personnage.item.detail' => ['personnage.item.detail', '/personnage/{personnage}/item/{item}'];
        yield 'personnage.items' => ['personnage.items', '/personnage/{personnage}/items'];
        yield 'personnage.langue.document' => ['personnage.langue.document', '/personnage/{personnage}/langue/{langue}/document'];
        yield 'personnage.langueAncienne' => ['personnage.langueAncienne', '/personnage/{personnage}/langueAncienne'];
        yield 'personnage.langueCommune' => ['personnage.langueCommune', '/personnage/{personnage}/langueCommune'];
        yield 'personnage.langueCourante' => ['personnage.langueCourante', '/personnage/{personnage}/langueCourante'];
        yield 'personnage.legacy.detail' => ['personnage.legacy.detail', '/personnage/admin/{personnage}/detail'];
        yield 'personnage.list' => ['personnage.list', '/personnage/list'];
        yield 'personnage.lock.religion' => ['personnage.lock.religion', '/personnage/{personnage}/religion/{personnageReligion}/lock'];
        yield 'personnage.loi.document' => ['personnage.loi.document', '/personnage/{personnage}/loi/{loi}/document'];
        yield 'personnage.magie' => ['personnage.magie', '/personnage/{personnage}/magie'];
        yield 'personnage.personnage.religion.stl' => ['personnage.personnage.religion.stl', '/personnage/{personnage}/religion/{religion}/stl'];
        yield 'personnage.potion' => ['personnage.potion', '/personnage/{personnage}/potion/{niveau}/add'];
        yield 'personnage.potion.detail' => ['personnage.potion.detail', '/personnage/{personnage}/potion/{potion}/detail'];
        yield 'personnage.potion.document' => ['personnage.potion.document', '/personnage/{personnage}/potion/{potion}/document'];
        yield 'personnage.priere.delete' => ['personnage.priere.delete', '/personnage/{personnage}/priere/{priere}/delete'];
        yield 'personnage.priere.detail' => ['personnage.priere.detail', '/personnage/{personnage}/priere/{priere}/detail'];
        yield 'personnage.priere.document' => ['personnage.priere.document', '/personnage/{personnage}/priere/{priere}/document'];
        yield 'personnage.releve.delete' => ['personnage.releve.delete', '/personnage/{personnage}/releve/delete'];
        yield 'personnage.religion.add' => ['personnage.religion.add', '/personnage/{personnage}/addReligion'];
        yield 'personnage.religion.description' => ['personnage.religion.description', '/personnage/{personnage}/religion/description'];
        yield 'personnage.sort.choose' => ['personnage.sort.choose', '/personnage/{personnage}/sort/{sort}'];
        yield 'personnage.sort.detail' => ['personnage.sort.detail', '/personnage/{personnage}/sort/{sort}/detail'];
        yield 'personnage.sort.document' => ['personnage.sort.document', '/personnage/{personnage}/sort/{sort}/document'];
        yield 'personnage.statut' => ['personnage.statut', '/personnage/{personnage}/statut'];
        yield 'personnage.technologie' => ['personnage.technologie', '/personnage/{personnage}/technologie'];
        yield 'personnage.technologie.document' => ['personnage.technologie.document', '/personnage/{personnage}/technologie/{technologie}/document'];
        yield 'personnage.token.add' => ['personnage.token.add', '/personnage/{personnage}/addToken'];
        yield 'personnage.token.delete' => ['personnage.token.delete', '/personnage/{personnage}/deleteToken/{personnageHasToken}'];
        yield 'personnage.transfert' => ['personnage.transfert', '/personnage/{personnage}/transfert'];
        yield 'personnage.trigger.add' => ['personnage.trigger.add', '/personnage/{personnage}/addTrigger'];
        yield 'personnage.trigger.delete' => ['personnage.trigger.delete', '/personnage/{personnage}/trigger/{trigger}/delete'];
        yield 'personnage.trombine' => ['personnage.trombine', '/personnage/{personnage}/trombine'];
        yield 'personnage.trombine.update' => ['personnage.trombine.update', '/personnage/{personnage}/trombine/update'];
        yield 'personnage.update' => ['personnage.update', '/personnage/{personnage}/update'];
        yield 'personnage.update.age' => ['personnage.update.age', '/personnage/{personnage}/updateAge'];
        yield 'personnage.update.background' => ['personnage.update.background', '/personnage/{personnage}/background/{background}/update'];
        yield 'personnage.update.connaissance' => ['personnage.update.connaissance', '/personnage/{personnage}/updateConnaissance'];
        yield 'personnage.update.domaine' => ['personnage.update.domaine', '/personnage/{personnage}/updateDomaine'];
        yield 'personnage.update.heroisme' => ['personnage.update.heroisme', '/personnage/{personnage}/updateHeroisme'];
        yield 'personnage.update.ingredient' => ['personnage.update.ingredient', '/personnage/{personnage}/updateIngredient'];
        yield 'personnage.update.langue' => ['personnage.update.langue', '/personnage/{personnage}/updateLangue'];
        yield 'personnage.update.lignee' => ['personnage.update.lignee', '/personnage/{personnage}/lignee/{personnageLignee}/update'];
        yield 'personnage.update.materiel' => ['personnage.update.materiel', '/personnage/{personnage}/updateMateriel'];
        yield 'personnage.update.origine' => ['personnage.update.origine', '/personnage/{personnage}/updateOrigine'];
        yield 'personnage.update.potion' => ['personnage.update.potion', '/personnage/{personnage}/updatePotion'];
        yield 'personnage.update.priere' => ['personnage.update.priere', '/personnage/{personnage}/priere/update'];
        yield 'personnage.update.pugilat' => ['personnage.update.pugilat', '/personnage/{personnage}/updatePugilat'];
        yield 'personnage.update.renomme' => ['personnage.update.renomme', '/personnage/{personnage}/updateRenomme'];
        yield 'personnage.update.ressource' => ['personnage.update.ressource', '/personnage/{personnage}/updateRessource'];
        yield 'personnage.update.richesse' => ['personnage.update.richesse', '/personnage/{personnage}/updateRichesse'];
        yield 'personnage.update.sort' => ['personnage.update.sort', '/personnage/{personnage}/updateSort'];
        yield 'personnage.update.technologie' => ['personnage.update.technologie', '/personnage/{personnage}/updateTechnologie'];
        yield 'personnage.vieillir' => ['personnage.vieillir', '/personnage/vieillir'];
        yield 'personnage.xp' => ['personnage.xp', '/personnage/{personnage}/xp'];
        yield 'personnage.xp.report' => ['personnage.xp.report', '/personnage/{personnage}/xp-report'];
        yield 'personnage.xp.report.admin' => ['personnage.xp.report.admin', '/personnage/{personnage}/xp-report/scenariste'];
        yield 'personnage.xp.report.admin.annuler' => ['personnage.xp.report.admin.annuler', '/personnage/{personnage}/xp-report/scenariste/annuler'];
        yield 'personnage.xp.report.admin.heritier' => ['personnage.xp.report.admin.heritier', '/personnage/{personnage}/xp-report/scenariste/heritier'];
        yield 'personnage.xp.report.admin.reporter' => ['personnage.xp.report.admin.reporter', '/personnage/{personnage}/xp-report/scenariste/reporter'];
    }

    #[DataProvider('routes')]
    public function testLaRouteGardeSonNomEtSonChemin(string $nom, string $chemin): void
    {
        $router = static::getContainer()->get(RouterInterface::class);

        static::assertSame($chemin, $router->getRouteCollection()->get($nom)?->getPath(), $nom);
    }

    /** Une adresse concrète mène toujours à la même route (pas de route d'un autre contrôleur qui passe devant). */
    #[DataProvider('routes')]
    public function testLAdresseMeneToujoursALaRoute(string $nom, string $chemin): void
    {
        $router = static::getContainer()->get(RouterInterface::class);
        $route = $router->getRouteCollection()->get($nom);
        static::assertNotNull($route, $nom);

        $adresse = preg_replace_callback(
            '/\{(\w+)\}/',
            static fn (array $m): string => match ($m[1]) {
                'tab' => 'general',
                default => '1',
            },
            $chemin,
        );
        $methodes = $route->getMethods();
        $contexte = $router->getContext();
        $contexte->setMethod($methodes[0] ?? 'GET');

        static::assertSame($nom, $router->match((string) $adresse)['_route'] ?? null, (string) $adresse);
    }
}
