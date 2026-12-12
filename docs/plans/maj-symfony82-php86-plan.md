# Montée Symfony 8.2 + PHP 8.6 + CI, puis init du projet

Écrit le 2026-12-11. Un lot = une PR. Cocher au fil de l'eau.

## Constat de départ

- Symfony 8.2.1 sorti (demande PHP >= 8.4). Projet en 8.1.
- PHP 8.6.0 sorti le 19/11/2026. Images `dunglas/frankenphp:1-php8.6-bookworm` disponibles.
- OVH : disponibilité de PHP 8.6 **non confirmée** (à vérifier, voir lot 4).
- CI : toutes les actions tournent déjà en Node 24 ; seules des versions majeures plus récentes existent.

## Lot 1 : Symfony 8.2 (en PHP 8.5)

- [x] 1.1 `composer.json` : `extra.symfony.require`, `symfony/asset`, `symfony/asset-mapper`, `symfony/rate-limiter` en `8.2.*`
- [x] 1.2 `composer update "symfony/*" --with-all-dependencies` (vendor isolé, jamais le volume partagé), Symfony 8.2.1, `composer audit` sans avis
- [x] 1.3 Dépréciations corrigées (reste 1, côté zenstruck/foundry) ; CHANGELOG 8.2 de framework-bundle, mailer, http-kernel, browser-kit, security-csrf parcourus
- [x] 1.4 phpunit : 2469 tests, 2 échecs dus à 8.2 corrigés dans les tests (fichiers concernés rejoués OK). phpcs et mago format propres, mago lint (981) et phpstan (316) au même total que `main`, mago analyze +1 aide
- [ ] 1.5 Tests manuels (fiche personnage, groupe secondaire, QR, upload image, mail)
- [x] 1.6 PR #192, mergée et déployée en prod le 2026-12-11

## Lot 2 : actions GitHub

- [x] 2.1 `actions/checkout` v6 vers v7, `actions/cache` v5 vers v6, `actions/upload-artifact` v6 vers v7. Notes lues : seul point notable, checkout v7 refuse le code d'un fork sous `workflow_run` ; `deploy.yml` extrait `ref: prod` du dépôt, donc non concerné
- [x] 2.2 CI verte (PR #195 mergée)
- [ ] 2.3 À trancher : `package.json` (Encore, Playwright) est-il concerné ? La CI n'utilise pas Node pour construire.

## Lot 3 : PHP 8.6 en développement et CI

- [x] 3.1 Support 8.6 vérifié : aucun paquet ne bloque, résultats mago, phpstan et phpcs identiques sous 8.5 et 8.6
- [x] 3.2 `Dockerfile` en 8.6, sans `apcu` (inutilisé, la 5.1.28 ne compile pas sous 8.6), `ci.yml` en 8.6. `mago.toml` et `phpstan.dist.neon` restent en 8.5 (phpstan 2.1 refuse 80600)
- [ ] 3.3 Dépréciations 8.6 corrigées (`ArrayIterator::uasort()`, sel de `User`), CI verte à confirmer
- [x] 3.4 PR #205. `composer.json` reste en `>=8.5`.

## Lot 4 : PHP 8.6 en prod (bloqué tant qu'OVH n'est pas vérifié)

Préalables à relever par l'utilisateur :
- [ ] 4.1 La liste des versions PHP dans la console OVH (Multisite) contient 8.6
- [ ] 4.2 En SSH : `ls /usr/local/php8.6/bin/php`

Bascule, dans cet ordre :
- [ ] 4.3 Sauvegarde de la base
- [ ] 4.4 Console OVH (Multisite) et `.ovhconfig` en 8.6, attendre la fin
- [ ] 4.5 Vérifier la version WEB dans le navigateur avec `public/zz-version.php`, puis le supprimer
- [ ] 4.6 PR `deploy.yml` : `PATH=/usr/local/php8.6/bin` et garde `80600` (pas avant 4.5)
- [ ] 4.7 Langage des 5 crons OVH en 8.6 (`discord-sync`, `gn-timeline`, `messenger`, `purge-logs`, `purge-refresh-tokens`) + commentaires des `bin/cron-*.php`
- [ ] 4.8 Vérifier le site, les mails de cron et `var/log/prod.log`

Ne pas relever `php` dans `composer.json` sans besoin (cause de la panne du 08/11/2026).
Ne jamais supprimer `vendor/composer/platform_check.php`.

## Lot 5 : init du projet, README, SQL de base

- [ ] 5.1 L'utilisateur exporte la base de prod. Le dump brut reste hors du dépôt, jamais commité.
- [ ] 5.2 Anonymiser : mails, noms, état civil, IP (`login_history`, `log_action`), restrictions alimentaires, identifiants Discord, refresh tokens, clés d'API, mots de passe (remplacés par le mot de passe de test)
- [ ] 5.3 Régénérer avec `docker/db/regenerer-init.sh`, adapter les scripts 4/5/6 si une colonne a changé
- [ ] 5.4 Tester l'init sur un conteneur MySQL jetable
- [ ] 5.5 Mettre à jour `README.md`, `docker/README.md`, `CLAUDE.md` (versions, démarrage)
