<p align="center">
  <img src="public/img/logo_eve.png" alt="Logo de l'association Eve-Oniris" width="200">
</p>

# LarpManager

Outil de gestion de jeux de rôle grandeur nature (GN), développé par et pour l'association [Eveoniris](https://github.com/eveoniris).

*Live action role-playing (LARP) management tool: registrations, characters, groups, background, rules and logistics.*

Il sert plus de 1 500 participants sur plusieurs saisons de jeu.

## Ce que fait l'outil

- **Joueurs et inscriptions** : comptes, participations aux GN, billetterie, état civil, restauration, trombinoscope.
- **Personnages** : création et suivi (classes, compétences, langues, religions, lignées, titres, niveaux), personnages secondaires, background et débriefing.
- **Groupes et monde** : groupes et groupes secondaires, territoires, constructions, économie et ressources, intrigues, rumeurs, chronologie, lois.
- **Organisation** : stock d'objets (localisation, rangement, état, étiquettes), génération de QR codes, documents à imprimer, messagerie et notifications, statistiques et exports.
- **Administration** : gestion des droits par rôle, règles du jeu, intégration Discord, API pour les joueurs.

## Aperçu

![Carte interactive du monde de jeu, avec ses royaumes et territoires](docs/images/carte-du-monde.jpg)

<table>
  <tr>
    <td width="72%"><img src="docs/images/fiche-personnage.jpg" alt="Fiche d'un personnage : compétences, expérience, jetons et déclencheurs"></td>
    <td width="28%"><img src="docs/images/mobile-fiche-personnage.jpg" alt="La même fiche de personnage sur mobile"></td>
  </tr>
  <tr>
    <td align="center"><em>Fiche de personnage (bureau)</em></td>
    <td align="center"><em>La même fiche sur mobile</em></td>
  </tr>
</table>

## Pile technique

- PHP 8.5 au minimum (8.6 en Docker et en CI, 8.5 en production), Symfony 8.2 (migré depuis Silex, puis Symfony 6, 7 et 8), Doctrine ORM 3, Twig, Symfony UX (Turbo, Autocomplete), MySQL 8.4.
- FrankenPHP, Docker et Docker Compose pour le développement.
- Qualité : PHPStan, Mago, PHP CS Fixer, Rector, PHPUnit et intégration continue GitHub Actions.
- API JWT documentée (dossier `apidoc`).

## Contribuer

Les contributions sont les bienvenues : ouvrez une issue ou une pull request. La liste des contributeurs est visible dans l'onglet [Contributors](https://github.com/eveoniris/LarpM-Symfony/graphs/contributors). L'installation en local est décrite ci-dessous.

Avant d'ouvrir une pull request, la CI (`.github/workflows/ci.yml`) doit passer. Les contrôles bloquants sont le formatage Mago, PHPCS (PSR-12), PHPStan niveau 6, `composer validate` et `composer audit`, le lint YAML, Twig et conteneur (`php bin/console lint:container --env=test`), le mapping Doctrine et PHPUnit avec un seuil de couverture des lignes à 59 %. Les erreurs PHPStan déjà présentes sont listées dans `phpstan-baseline.neon` : seules les nouvelles erreurs bloquent. Pour vérifier en local : `composer install`, `php bin/console cache:warmup --env=dev`, puis `vendor/bin/phpcs` et `vendor/bin/phpstan analyse`. Les contrôles encore informatifs sont listés dans l'en-tête de `ci.yml`.

## Installation

Vous aurez besoin de:

- Git : https://git-scm.com/downloads
- Docker : https://docs.docker.com/engine/install/
- Docker compose : https://docs.docker.com/compose/install/

Et bien sûr, du projet LarpM-Symfony, que vous pouvez cloner avec la commande suivante:

```bash
git clone git@github.com:eveoniris/LarpM-Symfony.git larpmanager
```

### Mode développement (dev)

#### 1- Lancer le projet

```bash
docker compose up -d
```

#### 2- Accéder au site

Se rendre sur [localhost/](http://localhost/)

Un reverse proxy sur [larpmanager.test](http://larpmanager.test) est aussi disponible si vous avez configuré votre /etc/hosts comme suit:

```text
127.0.0.1 larpmanager.test
```

#### 3- Se connecter

User admin par défaut (uniquement en dev):

- Email: `test@test.com`
- Mot de passe: `azerty`

D'autres comptes de test existent avec le même mot de passe (`user@test.com`, `scenariste@test.com`, `chef@test.com`, `joueur@test.com`...), voir [docker/README.md](docker/README.md#base-de-données).

#### 4- Consulter les mails

Les mails envoyés par l'application en dev sont capturés par Mailpit: [localhost:8025](http://localhost:8025/)

#### Précision

Si jamais vous modifiez les fixtures Doctrine pour la database ou installez de nouveaux modules composer, les changements ne seront pas pris en compte automatiquement dans le container webserver. Il faudra donc soit lancer les commandes correspondantes manuellement via `docker compose exec webserver <commande>` soit reconstruire le container en supprimant les fichiers dans `var/` commençant par un `.`, puis faire `docker compose up -d`.

Pour les paquets composer:

```bash
docker compose exec webserver composer install --no-interaction --optimize-autoloader
```

### Tester l'image de production

Attention, le script suivant n'est à utiliser que pour tester l'image de production, il ne doit être utilisé ni pour le développement (voir [mode dev](#mode-développement-dev)) ni pour le déploiement en production (voir [deploy.yml](.github/workflows/deploy.yml)):

```bash
./docker/scripts/prod-test.sh
```

Par ailleurs, le mailpit est ici factice pour pouvoir faire démarrer le service, il ne doit pas être utilisé pour tester l'envoi de mail.

## Commandes post-installation

### Connexion d'un IDE à la base de donnée

Configuration de la base de donnée pour un IDE (ex: DBeaver, DataGrip, TablePlus, HeidiSQL, etc.):

- host: localhost
- port: 30202
- user: admin
- pass: password
- database: larpm

Attention à bien utiliser la même version de MySQL que celle du container (8.4) pour éviter les soucis de compatibilité.

### Voir les mails

Tous les mails sont capturés par Mailpit et consultables sur : http://localhost:8025/

### Commandes Symfony CLI

Les commandes Symfony sont disponibles via:

```bash
docker compose exec webserver symfony
```

Ou via:

```bash
docker compose exec webserver php bin/console
```

### Voir les logs

```bash
docker compose logs
docker compose logs webserver
docker compose logs mailer
docker compose logs database
```

## Gestion de la base de donnée

Lors du docker compose up -d, est installé pour la première fois (tant que /docker/db/data est vide) les fichiers
contenus dans docker/db/initData par ordre alphabétique. Contenu des scripts, comptes de test et régénération depuis
sa base locale : voir [docker/README.md](docker/README.md#base-de-données).

Export de la base de donnée:

```bash
docker compose exec -it database mysqldump -uadmin -ppassword --opt larpm > backup.sql
```

Pour importer, créer un fichier puis le copier dans le container:

```bash
docker compose cp backup.sql database:/tmp/backup.sql
```

Import de la base de donnée (le fichier doit être dans le container):

```bash
docker compose exec -it database /bin/sh -c "mysql -uadmin -ppassword larpm < /tmp/backup.sql"
```

Arguments possibles:

- `--no-create-info` : export uniquement les données, pas la structure (à placer avant le nom de la base)
- `--no-data` : export uniquement la structure, pas les données (à placer avant le nom de la base)
- `--compact` : export sans commentaire
- `--no-create-db` : évite la partie création de la base

## Tests

### Lancer les tests

```bash
# Tous les tests
docker compose exec webserver ./vendor/bin/phpunit

# Un fichier précis
docker compose exec webserver ./vendor/bin/phpunit tests/Unit/Service/ConditionsServiceTest.php

# Un groupe (unit ou integration)
docker compose exec webserver ./vendor/bin/phpunit --group unit
docker compose exec webserver ./vendor/bin/phpunit --group integration

# Avec sortie lisible (noms des tests)
docker compose exec webserver ./vendor/bin/phpunit --testdox
```

### Tests rapides, en parallèle

Depuis Windows ou macOS, lire le code à travers le montage du dépôt ralentit beaucoup les tests. Ce script copie le
code dans un conteneur jetable, avec son propre MySQL en mémoire, et répartit les fichiers de tests sur plusieurs
processus. La base locale et le `var/` du dépôt ne sont pas touchés. Il faut Docker et Bash (Git Bash sous Windows).

```bash
./docker/scripts/tests-rapides.sh                       # toute la suite
./docker/scripts/tests-rapides.sh tests/Unit            # un dossier ou des fichiers
JOBS=4 ./docker/scripts/tests-rapides.sh                # nombre de processus (8 au plus par défaut)
APP_DEBUG=1 ./docker/scripts/tests-rapides.sh tests/Unit  # pour avoir les traces détaillées
```

Le premier lancement installe les dépendances dans des volumes Docker (`larpm-tests-vendor`,
`larpm-tests-assets-vendor`), réutilisés ensuite. La couverture de code reste mesurée par la CI.

### Structure des tests

```text
tests/
├── bootstrap.php                        # Initialisation PHPUnit (charge .env.test)
├── Factory/                             # Foundry factories (données de test)
│   ├── PersonnageFactory.php
│   ├── GroupeFactory.php
│   ├── CompetenceFactory.php
│   └── ...                              # une factory par entité Doctrine
├── Unit/                                # Tests unitaires (pas de DB, pas de Kernel)
│   ├── Entity/
│   ├── Enum/
│   └── Service/
└── Integration/                         # Tests d'intégration (Kernel + DB réelle)
    └── Service/
        ├── CompetenceServiceTest.php
        └── SanctuaireEffectTest.php
```

### Outils utilisés

| Outil                       | Rôle                                                                                              |
| --------------------------- | ------------------------------------------------------------------------------------------------- |
| **PHPUnit 12**              | Framework de test                                                                                 |
| **DAMA DoctrineTestBundle** | Enveloppe chaque test dans une transaction → rollback automatique, isolation sans reset de schéma |
| **zenstruck/foundry**       | Factories pour créer des entités Doctrine en test                                                 |

### Écrire un test unitaire

Les tests unitaires n'ont pas besoin de la base de données ni du Kernel Symfony.
Ils héritent de `PHPUnit\Framework\TestCase` et utilisent des stubs/mocks.

```php
// tests/Unit/Service/MonServiceTest.php
namespace App\Tests\Unit\Service;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\Group;

#[Group('unit')]
class MonServiceTest extends TestCase
{
    public function testQuelqueChose(): void
    {
        $service = new MonService();
        self::assertTrue($service->maMethode());
    }
}
```

### Écrire un test d'intégration

Les tests d'intégration démarrent le Kernel Symfony et accèdent à la vraie base de données.
Ils héritent de `Symfony\Bundle\FrameworkBundle\Test\KernelTestCase` et utilisent le trait `Factories`.

Le **DAMA bundle** encapsule chaque test dans une transaction Doctrine qui est rollbackée
automatiquement à la fin — pas besoin de vider/recréer le schéma entre les tests.

```php
// tests/Integration/Service/MonServiceTest.php
namespace App\Tests\Integration\Service;

use App\Service\MonService;
use App\Tests\Factory\PersonnageFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

#[Group('integration')]
class MonServiceTest extends KernelTestCase
{
    use Factories; // PAS ResetDatabase — DAMA gère le rollback

    private MonService $service;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = static::getContainer();
        $this->service = $container->get(MonService::class);
        $this->entityManager = $container->get(EntityManagerInterface::class);
    }

    public function testAvecDonneesReelles(): void
    {
        $personnage = PersonnageFactory::createOne(['xp' => 50]);

        $result = $this->service->maMethode($personnage);

        self::assertTrue($result);
    }
}
```

### Créer une Factory Foundry

Les factories se trouvent dans `tests/Factory/`. Chaque factory correspond à une entité Doctrine.

```php
// tests/Factory/MonEntiteFactory.php
namespace App\Tests\Factory;

use App\Entity\MonEntite;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/** @extends PersistentObjectFactory<MonEntite> */
final class MonEntiteFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return MonEntite::class;
    }

    /** @return array<string, mixed> */
    protected function defaults(): array
    {
        return [
            'nom'    => self::faker()->words(2, true),
            'actif'  => true,
            // les relations vers d'autres entités s'expriment avec leur factory :
            'groupe' => GroupeFactory::new(),
        ];
    }
}
```

Utilisation dans un test :

```php
// Créer avec les valeurs par défaut
$entite = MonEntiteFactory::createOne();

// Surcharger certaines valeurs
$entite = MonEntiteFactory::createOne(['nom' => 'Valeur fixe', 'actif' => false]);

// createOne() renvoie directement l'entité
$entite->getNom();

// Créer plusieurs entités
$entites = MonEntiteFactory::createMany(5);
```

## Notes importantes

- **`APP_ENV=test`** est forcé par `phpunit.dist.xml` et `.env.test` — la base de données utilisée
  est `larpm_test` (suffixe `_test` ajouté automatiquement par Doctrine).
- Les **dépréciations** (marqueur `D` dans la sortie) sont des avertissements PHP / Doctrine
  vendor-level, non bloquants.
- Des exemples de tests API via fichiers HTTP se trouvent dans `tests/rest/` (ex: `tests/rest/stats.http`)
  et peuvent être exécutés depuis un IDE compatible.

## Commandes utiles

### Composer

Composer est installé dans le container webserver :

```
docker compose exec webserver composer install
docker compose exec webserver composer recipes:install
```

Au besoin pour mettre à jour le recipes :

```
docker compose exec webserver composer recipes:update
```

### Vider le cache

Nettoyer et recharger le cache

```bash
docker compose exec webserver php bin/console cache:clear
```

```bash
docker compose exec webserver php bin/console cache:warmup
```

Si le clear:cache échoue :

```bash
php -d memory_limit=-1 bin/console cache:clear
```

### Exécuter les migrations Doctrine

```bash
docker compose exec webserver php bin/console doctrine:migrations:migrate
```

### Lancer un worker Messenger

Inutile en dev par défaut : les messages sont traités immédiatement (transport `sync://`). Pour tester la vraie file, retirer le bloc `when@dev` de `config/packages/messenger.yaml`, puis :

```bash
docker compose exec webserver php bin/console messenger:consume async -vv
```

### Compiler les assets

Voir https://symfony.com/doc/current/frontend/asset_mapper.html

```bash
docker compose exec webserver php bin/console asset-map:compile
```

### Debug les assets

```bash
docker compose exec webserver php bin/console debug:asset-map
```

### Maj ou install de l'importmap

```bash
docker compose exec webserver php bin/console importmap:update
docker compose exec webserver php bin/console importmap:install
```

### Maj service du docker compose

Pour mettre à jour les service définis dans le docker-compose.yml si une nouvelle version est disponible. Il faudra
jouer la commande

```bash
docker compose pull
```

## Problèmes fréquents

Si vous avez un souci pour vous connecter

faire un `docker compose ps` voir si un container est en "restarting"

Si oui faire un `docker compose down -v` puis faire un `docker compose up -d` et vérifier les logs.

### Exemple pour mettre à jour les librairies de composer

Mettre à jour composer.json sur la version visée puis:

```bash
docker compose exec webserver composer update "doctrine/*" --with-all-dependencies
docker compose exec webserver composer update "symfony/*" --with-all-dependencies
```

### Ajout de Imagine

Si manquant:

```bash
docker compose exec webserver symfony composer req "imagine/imagine:^1.2"
```

### Ajout de Autocomplete

Si manquant:

```bash
docker compose exec webserver composer require symfony/stimulus-bundle
docker compose exec webserver composer require symfony/ux-autocomplete
```

## phpCsFixer

```bash
PHP_CS_FIXER_IGNORE_ENV=1 ./vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.dist.php --verbose --path-mode=intersection *
docker compose exec webserver ./vendor/bin/php-cs-fixer fix --config .php-cs-fixer.dist.php
```

## Mago

@see https://mago.carthage.software/tools/overview

```bash
mago lint
mago fmt
```
