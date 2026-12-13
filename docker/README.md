# Docker — LarpManager Symfony

Stack de développement basé sur [FrankenPHP](https://frankenphp.dev/) + Caddy + MySQL 8.4 + Mailpit.

## Prérequis

- Docker Desktop ≥ 4.x (Windows/macOS) ou Docker Engine ≥ 25 + Compose v2 (Linux)

## Démarrage rapide

```bash
docker compose up -d
```

Le premier démarrage exécute automatiquement :
1. `composer install` (via le marqueur `var/.composer-installed`)
2. l'initialisation de la base MySQL vide à partir des scripts SQL de `docker/db/initData/` (schéma puis données, dans l'ordre alphabétique). Il n'y a pas de `doctrine:fixtures:load`.
3. les migrations Doctrine en attente (normalement aucune, voir « Base de données »).

## Base de données

Les scripts de `docker/db/initData/` ne sont joués que sur une base vide (dossier `docker/db/data/` vide) :

| Script | Contenu |
|--------|---------|
| `1-initSchema.sql` | Schéma complet, à jour de toutes les migrations |
| `2-insertAnonData.sql` | Données anonymisées, dont la table `doctrine_migration_versions` (toutes les migrations marquées jouées) |
| `4-newData.sql` | Comptes de test (`test@test.com` admin, `user@`, `scenariste@`, `chef@`, `joueur@`...) et recrutement sur le GN 7 |
| `5-chainePersonnagesData.sql` | Chaîne de personnages d'une participation (principal, substitution, relève, archétype) |
| `6-origineBonusData.sql` | Cas du bonus d'origine (comptes `origine-a@` à `origine-f@test.com`) |

Mot de passe de tous les comptes de test : `azerty`.

Les scripts 4 à 6 s'appuient sur le schéma à jour : une migration qui ajoute ou supprime une colonne utilisée par
ces scripts impose de les adapter, puis de régénérer le schéma et les données (ci-dessous).

### Régénérer le schéma et les données

Quand des migrations se sont accumulées, régénérer `1-initSchema.sql` et `2-insertAnonData.sql` à partir de sa base
locale à jour (anonymisation par `docker/db/obfuscate.sql` dans une base jetable, la base locale n'est pas modifiée) :

```bash
sh docker/db/regenerer-init.sh
```

Pour repartir d'un export de production, le passer en argument. Il contient des données personnelles : le garder hors
du dépôt et le supprimer ensuite. Il n'est chargé que dans la base jetable.

```bash
sh docker/db/regenerer-init.sh /chemin/vers/prod.sql.gz
```

Puis tester l'init sur une base neuve, sans toucher à sa base locale :

```bash
docker run -d --name larpm-fresh-db --network larpm-symfony_default \
  -e MYSQL_ROOT_PASSWORD=password -e MYSQL_DATABASE=larpm -e MYSQL_USER=admin -e MYSQL_PASSWORD=password \
  -v "$PWD/docker/db/initData:/docker-entrypoint-initdb.d:ro" mysql:8.4
docker logs -f larpm-fresh-db   # attendre « init process done », aucune ligne ERROR
docker compose exec -e DATABASE_URL="mysql://admin:password@larpm-fresh-db:3306/larpm?serverVersion=8.4&charset=utf8mb4" \
  webserver php bin/console doctrine:migrations:status
docker rm -f larpm-fresh-db
```

Le dépôt est public : toute nouvelle table ou colonne contenant des données personnelles (email, IP, jeton, téléphone,
santé...) ou du texte libre saisi par les joueurs doit être ajoutée à `docker/db/obfuscate.sql` avant toute régénération.

## Services

| Service | URL / Port host | Description |
|---------|----------------|-------------|
| App (HTTP) | http://localhost | URL par défaut, sans aucun setup |
| App (HTTP, optionnel) | http://larpmanager.test | Si l'entrée `hosts` est ajoutée |
| App (HTTPS, optionnel) | https://larpmanager.test | Surcharge `.env.dev.local` + CA approuvée (voir ci-dessous) |
| Base de données | localhost:30202 | MySQL 8.4 — user `admin` / pass `password` |
| Mailpit | http://localhost:8025 | Interface emails de dev |

---

## Activer HTTPS (optionnel) — `https://larpmanager.test`

Par défaut le stack sert uniquement du HTTP. Pour activer le HTTPS :

```bash
cp docker/.env.dev.local.dist .env.dev.local
docker compose up -d
```

Caddy génère automatiquement une CA locale et émet un certificat pour `larpmanager.test`.
Il faut ajouter le domaine au fichier `hosts` de l'OS et faire approuver la CA par le navigateur.

### 1. Démarrer le stack et extraire la CA

```bash
docker compose up -d
docker compose exec webserver cat /data/caddy/pki/authorities/local/root.crt > caddy-root.crt
```

### 2. Entrée hosts + import CA selon votre OS

#### Windows

```powershell
# Ajouter le domaine (PowerShell admin requis pour le hosts file)
Add-Content C:\Windows\System32\drivers\etc\hosts "`n127.0.0.1 larpmanager.test"
```

Importer la CA — **sans droits admin** via .NET X509Store (recommandé) :
```powershell
$cert = New-Object System.Security.Cryptography.X509Certificates.X509Certificate2("caddy-root.crt")
$store = New-Object System.Security.Cryptography.X509Certificates.X509Store("Root", "CurrentUser")
$store.Open("ReadWrite")
$store.Add($cert)
$store.Close()
```

Ou via `Import-Certificate` **(admin requis)** :
```powershell
Import-Certificate -FilePath caddy-root.crt -CertStoreLocation Cert:\LocalMachine\Root
```

#### macOS (Terminal)

```bash
sudo sh -c 'echo "127.0.0.1 larpmanager.test" >> /etc/hosts'
sudo security add-trusted-cert -d -r trustRoot -k /Library/Keychains/System.keychain caddy-root.crt
```

#### Linux — Ubuntu/Debian

```bash
echo "127.0.0.1 larpmanager.test" | sudo tee -a /etc/hosts
sudo cp caddy-root.crt /usr/local/share/ca-certificates/caddy-larpmanager.crt
sudo update-ca-certificates
```

#### Linux — Fedora/RHEL/Arch

```bash
echo "127.0.0.1 larpmanager.test" | sudo tee -a /etc/hosts
sudo cp caddy-root.crt /etc/pki/ca-trust/source/anchors/caddy-larpmanager.crt
sudo update-ca-trust
```

#### Firefox (tous OS)

Firefox gère son propre store de certificats indépendamment du système.

Préférences → Vie privée & Sécurité → Voir les certificats → Autorités → Importer → sélectionner `caddy-root.crt` → cocher "Faire confiance à cette CA pour identifier les sites web".

### 3. Redémarrer le navigateur

Ouvrir **https://larpmanager.test** — aucune alerte de sécurité ne devrait apparaître.

> `caddy-root.crt` est local à votre poste et n'est pas commité dans le dépôt.

---

## Migration depuis l'ancien mode `:8080`

Le port `8080` n'est plus publié : `http://localhost` (port 80) le remplace. Si vous avez un ancien `.env.dev.local` issu de `.env.dev.local.dist` (`SERVER_NAME=":8080"`), supprimez-le (ou recopiez le nouveau `.dist` pour activer le HTTPS).

---

## Dépannage : erreur ou page blanche en https

Par défaut, Caddy ne sert **que du HTTP** (`auto_https off`). Une URL `https://localhost` ou `https://larpmanager.test` (favori, historique, onglet resté ouvert) ne reçoit alors aucune réponse, et la page de login semble en erreur.

1. Ouvrir l'URL en `http://localhost` (taper explicitement `http://`, dans un onglet neuf).
2. Si le navigateur repasse seul en https (HSTS mémorisé) :
   - Chrome / Edge : `chrome://net-internals/#hsts` (ou `edge://net-internals/#hsts`), puis "Delete domain security policies" pour `localhost` et `larpmanager.test`.
   - Firefox : Historique → Oublier ce site.
   - Ou utiliser une fenêtre privée.
3. Pour garder le https, activer la surcharge décrite plus haut (`cp docker/.env.dev.local.dist .env.dev.local`, puis `docker compose up -d --force-recreate webserver`).

---

## Commandes utiles

```bash
# Voir les logs du serveur web
docker compose logs -f webserver

# Ouvrir un shell dans le conteneur
docker compose exec webserver sh

# Forcer une réinstallation Composer (supprimer le marqueur)
docker compose exec webserver rm var/.composer-installed && docker compose restart webserver

# Réinitialiser la base (reset complet : les scripts initData sont rejoués)
# La base est un dossier monté (docker/db/data), `down -v` ne le vide pas : il faut le supprimer.
docker compose down
rm -rf docker/db/data/*
docker compose up -d

# Vider le cache (var/ et vendor/ sont des volumes nommés, pas visibles côté Windows)
docker compose exec webserver php bin/console cache:clear

# Autocomplétion IDE : vendor/ n'est plus visible côté Windows, le recopier à la demande
# (copie locale en lecture seule pour l'IDE, ignorée par git ; à refaire après un composer update)
docker compose cp webserver:/app/vendor ./vendor

# Reset complet de var/ et vendor/ (recrée le cache et refait composer install)
docker compose down && docker volume rm larpm-symfony_app_var larpm-symfony_app_vendor

# Lancer les tests
docker compose exec webserver ./vendor/bin/phpunit

# Lancer une commande Symfony
docker compose exec webserver php bin/console <commande>

# Vérifier les certificats Caddy actifs
docker compose exec webserver caddy list
```

## Variables d'environnement

Le stack dev charge les fichiers dans cet ordre (le dernier a priorité) :

1. `.env` — valeurs par défaut communes
2. `.env.dev` — surcharges dev (commité)
3. `.env.dev.local` — surcharges locales (gitignored, optionnel)

Pour personnaliser votre setup sans modifier les fichiers commités, créez un `.env.dev.local`.

## Deux « prod » : OVH et Docker

| | Prod OVH (actuelle) | Prod Docker (`docker-compose.prod.yml`) |
|---|---|---|
| Déploiement | SSH via `.github/workflows/deploy.yml` | `docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d` |
| Fichiers d'environnement | `.env.prod` (commité, sans secret) + `.env.prod.local` (écrit par le workflow, gitignored), puis `composer dump-env prod` | `.env.prod-docker` (gitignored, à créer depuis `docker/.env.prod-docker.dist`) |
| Base de données | MySQL OVH (`DATABASE_URL` de `.env.prod`) | conteneur `database` |

`.env.prod` appartient donc uniquement à la prod OVH. La prod Docker ne le lit plus : si une variable manquait dans `.env.prod-docker`, l'image (qui embarque `.env.prod`) retomberait sur la base OVH, d'où le modèle complet dans `docker/.env.prod-docker.dist`.

Test local de l'image prod : `docker/scripts/prod-test.sh` génère un `.env.prod-docker` avec des valeurs de test (il écrase le fichier existant).
