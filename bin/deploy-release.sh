#!/usr/bin/env bash
# Déploiement par versions (releases + lien symbolique) sur l'hébergement OVH.
#
# Lancé par .github/workflows/deploy.yml quand la variable GitHub DEPLOY_MODE vaut « release » :
# le script est envoyé sur l'entrée standard de « ssh ... bash -s », précédé des variables
# ci-dessous. Il ne vient donc jamais de la version qu'il construit.
#
# Organisation (RELEASE_ROOT, relatif au dossier personnel du compte) :
#   repo.git/          clone nu de GitHub, mis à jour à chaque déploiement
#   releases/<id>/     une version complète (code, vendor, cache, assets)
#   shared/            fichiers qui survivent aux versions (dépôts, logs, secrets, clés)
#   current -> releases/<id>   racine web Multisite : <RELEASE_ROOT>/current/public
#
# Tous les liens sont relatifs : le même dossier s'appelle /homez.NNN/... en SSH et /home/... côté web.
#
# Variables attendues :
#   RELEASE_ROOT     dossier racine, relatif à ~ (par défaut lm-deploy)
#   DEPLOY_ACTION    deploy (défaut), rollback ou init
#   DEPLOY_EVENT     workflow_run (automatique) ou workflow_dispatch (manuel)
#   RUN_MIGRATIONS   true ou false
#   KEEP_RELEASES    nombre de versions gardées (défaut 3)
#   REPO_URL         URL du dépôt, pour init seulement
#   *_B64            secrets encodés en base64, écrits dans shared/.env.prod.local
#   CSP_ENFORCE      0 ou 1

set -euo pipefail

main() {

# En SSH non interactif, « php » pointe sur PHP 8.4 : on force PHP 8.5 quand il existe.
if [ -d /usr/local/php8.5/bin ]; then
    export PATH=/usr/local/php8.5/bin:$PATH
fi

# La console et Composer tournent toujours en prod, quelles que soient les variables du shell.
export APP_ENV=prod APP_DEBUG=0

# Dossiers en 755 et fichiers en 644 : Apache peut refuser ce qui est modifiable par le groupe.
umask 022

RELEASE_ROOT=${RELEASE_ROOT:-lm-deploy}
DEPLOY_ACTION=${DEPLOY_ACTION:-deploy}
DEPLOY_EVENT=${DEPLOY_EVENT:-workflow_dispatch}
RUN_MIGRATIONS=${RUN_MIGRATIONS:-true}
KEEP_RELEASES=${KEEP_RELEASES:-3}

# Dossiers et fichiers partagés, relatifs à la racine d'une version.
SHARED_DIRS=(private var/log var/uploads var/share var/rgpd var/information assets/img/blasons assets/img/religions/stl config/jwt)
SHARED_FILES=(var/messenger_alerte.json .env.local .env.prod.local)
# Fichiers de shared recopiés (pas liés) dans chaque version.
COPIED_FILES=(public/.user.ini .ovhconfig)

log() { printf '==> %s\n' "$*"; }
fail() { printf '::error::%s\n' "$*" >&2; exit 1; }

case "$RELEASE_ROOT" in
    /* | *..* | . | ./* | '') fail "RELEASE_ROOT doit être un chemin relatif au dossier personnel, sans « .. »" ;;
esac
case "$KEEP_RELEASES" in
    '' | *[!0-9]*) fail "KEEP_RELEASES doit être un nombre" ;;
esac
[ "$KEEP_RELEASES" -ge 2 ] || fail "KEEP_RELEASES doit valoir au moins 2 (retour arrière)"

cd "$HOME"

# Chemin relatif qui remonte de <chemin> jusqu'à la racine d'une version, plus un niveau
# (releases/<id>/ → racine du déploiement). Exemple : var/log → ../../../
up_to_root() {
    local path=$1 prefix=../../ _
    IFS=/ read -r -a parts <<<"$path"
    for _ in "${parts[@]:1}"; do
        prefix="../$prefix"
    done
    printf '%s' "$prefix"
}

# Liste des versions, de la plus ancienne à la plus récente (le nom commence par la date).
list_releases() {
    find releases -mindepth 1 -maxdepth 1 -type d -printf '%f\n' | sort
}

current_release() {
    if [ -L current ]; then
        basename "$(readlink current)"
    fi
}

# Bascule atomique : le nouveau lien remplace l'ancien par un rename.
switch_to() {
    ln -sfn "releases/$1" current.tmp
    mv -Tf current.tmp current
    log "current -> releases/$1"
}

if [ "$DEPLOY_ACTION" = init ]; then
    [ -n "${REPO_URL:-}" ] || fail "REPO_URL est requis pour init"
    log "Préparation de ~/$RELEASE_ROOT"
    mkdir -p "$RELEASE_ROOT"
    cd "$RELEASE_ROOT"
    mkdir -p releases shared/var shared/public
    for dir in "${SHARED_DIRS[@]}"; do
        mkdir -p "shared/$dir"
    done
    # Clés JWT, exports RGPD et listes de comptes : accès limité au propriétaire.
    chmod 700 shared/config/jwt shared/var/rgpd shared/var/information
    if [ ! -d repo.git ]; then
        git clone --bare "$REPO_URL" repo.git
    fi
    log "Structure prête. Copier ensuite le contenu partagé depuis l'ancien dossier (voir le plan)."
    exit 0
fi

[ -d "$RELEASE_ROOT/repo.git" ] && [ -f "$RELEASE_ROOT/shared/.env.local" ] && [ -f "$RELEASE_ROOT/shared/config/jwt/private.pem" ] \
    || fail "$RELEASE_ROOT (dans le dossier personnel) n'est pas prêt : DEPLOY_ACTION=init, puis shared/.env.local et shared/config/jwt/ (voir le plan)"
cd "$RELEASE_ROOT"

if [ "$DEPLOY_ACTION" = rollback ]; then
    current=$(current_release)
    [ -n "$current" ] || fail "Aucune version en ligne"
    # Seulement une version complète (.deploy-ok) : une construction interrompue ne doit pas être remise en ligne.
    previous=$(list_releases | grep -v -x -F "$current" | while IFS= read -r name; do
        [ "$name" \< "$current" ] && [ -f "releases/$name/.deploy-ok" ] && printf '%s\n' "$name"
    done | tail -n1 || true)
    [ -n "$previous" ] || fail "Aucune version précédente complète à remettre"
    # Une version qui a précédé une migration garde son fichier de maintenance : le retirer.
    rm -f "releases/$previous/var/maintenance.flag"
    log "Retour arrière de $current vers $previous (sans migration : le schéma de base reste celui de $current)"
    switch_to "$previous"
    exit 0
fi

[ "$DEPLOY_ACTION" = deploy ] || fail "DEPLOY_ACTION inconnu : $DEPLOY_ACTION"

log "PHP utilisé : $(php -r 'echo PHP_VERSION;')"
php -r 'exit(PHP_VERSION_ID >= 80500 ? 0 : 1);' || fail "PHP 8.5 requis"

log "Récupération de prod"
git --git-dir=repo.git fetch --quiet origin '+refs/heads/prod:refs/heads/prod'
sha=$(git --git-dir=repo.git rev-parse prod)
short=${sha:0:8}

# Deux pushes rapprochés déclenchent deux déploiements : le second retrouve le même code.
# .deploy-ok n'est écrit qu'à la fin d'un déploiement réussi. Le lancement manuel déploie toujours.
current=$(current_release)
if [ "$DEPLOY_EVENT" = workflow_run ] && [ -n "$current" ] \
    && [ "$(cat "releases/$current/.deploy-ok" 2>/dev/null)" = "$sha" ]; then
    log "$short déjà en ligne ($current), rien à faire"
    exit 0
fi

root=$PWD
id="$(date +%Y%m%d-%H%M%S)-$short"
release="releases/$id"
built=false
# Un échec pendant la construction laisse current intact et supprime la version incomplète.
cleanup() {
    rc=$?
    if [ "$rc" -ne 0 ] && [ "$built" = false ] && [ -d "$root/$release" ]; then
        echo "==> Échec : suppression de $release, current inchangé"
        cd "$root"
        rm -rf "${root:?}/$release" || true
    fi
}
trap cleanup EXIT

log "Construction de $release"
mkdir -p "$release"
git --git-dir=repo.git archive "$sha" | tar --no-same-permissions -x -C "$release"

log "Liens vers shared"
for dir in "${SHARED_DIRS[@]}"; do
    mkdir -p "shared/$dir"
    if [ -d "$release/$dir" ]; then
        # Dossier mixte : les fichiers suivis par git rejoignent shared, sans écraser un dépôt.
        cp -a -n "$release/$dir/." "shared/$dir/" || true
        rm -rf "${release:?}/$dir"
    fi
    mkdir -p "$(dirname "$release/$dir")"
    ln -s "$(up_to_root "$dir")shared/$dir" "$release/$dir"
done
for file in "${SHARED_FILES[@]}"; do
    mkdir -p "$(dirname "shared/$file")" "$(dirname "$release/$file")"
    rm -f "$release/$file"
    ln -s "$(up_to_root "$file")shared/$file" "$release/$file"
done
for file in "${COPIED_FILES[@]}"; do
    if [ -f "shared/$file" ]; then
        cp -f "shared/$file" "$release/$file"
    fi
done

log "Secrets dans shared/.env.prod.local"
umask_old=$(umask)
umask 077
{
    for name in APP_SECRET DATABASE_USER DATABASE_PASSWORD MAILER_DSN HELLOASSO_PLUS_API_KEY HELLOASSO_PLUS_ENABLED; do
        var="${name}_B64"
        if [ -n "${!var:-}" ]; then
            value=$(printf '%s' "${!var}" | base64 --decode) || fail "$var n'est pas du base64 valide"
            printf '%s=%s\n' "$name" "$value"
        fi
    done
    # Valeurs entre apostrophes : jetons et secrets peuvent contenir des caractères spéciaux.
    for name in DISCORD_BOT_ID DISCORD_API_KEY DISCORD_BOT_TOKEN DISCORD_OAUTH_SECRET JWT_PASSPHRASE; do
        var="${name}_B64"
        if [ -n "${!var:-}" ]; then
            value=$(printf '%s' "${!var}" | base64 --decode) || fail "$var n'est pas du base64 valide"
            printf "%s='%s'\n" "$name" "$value"
        fi
    done
    printf 'CSP_ENFORCE=%s\n' "${CSP_ENFORCE:-0}"
} >shared/.env.prod.local.tmp
umask "$umask_old"
mv -f shared/.env.prod.local.tmp shared/.env.prod.local

cd "$release"

log "Dépendances Composer"
if [ -n "$current" ] && [ -d "../$current/vendor" ]; then
    # Repartir du vendor en ligne accélère l'installation.
    cp -a "../$current/vendor" vendor
fi
if command -v composer >/dev/null 2>&1; then
    composer_cmd=(composer)
elif [ -f ../../bin/composer.phar ]; then
    composer_cmd=(php ../../bin/composer.phar)
else
    fail "Composer introuvable (installer $RELEASE_ROOT/bin/composer.phar)"
fi
APP_ENV=prod "${composer_cmd[@]}" install --no-dev --optimize-autoloader --no-interaction --prefer-dist --no-scripts --quiet
APP_ENV=prod APP_DEBUG=0 "${composer_cmd[@]}" dump-env prod

log "Cache, assets et tuiles"
APP_ENV=prod php -d memory_limit=-1 bin/console cache:warmup
APP_ENV=prod php bin/console app:rulebook:exporter || echo "Export du rulebook ignoré (non bloquant)"
APP_ENV=prod php bin/console importmap:install
APP_ENV=prod php bin/console asset-map:compile
# Assets des bundles (documentation de l'API), absents de git et non installés par composer --no-scripts.
APP_ENV=prod php bin/console assets:install public --no-interaction
mkdir -p public/img/map
cp -Rf assets/img/map/. public/img/map/

cd "$root"

migrations_pending=false
if [ "$RUN_MIGRATIONS" = true ]; then
    # Base injoignable : échec ici, sans maintenance. Sinon up-to-date échouerait aussi, et l'erreur
    # passerait pour des migrations en attente.
    php "$release/bin/console" dbal:run-sql 'SELECT 1' >/dev/null || fail "Base de données injoignable, current inchangé"
    if ! APP_ENV=prod php "$release/bin/console" doctrine:migrations:up-to-date >/dev/null 2>&1; then
        migrations_pending=true
    fi
fi

if [ "$migrations_pending" = true ]; then
    # La version en ligne ne doit pas tourner sur le nouveau schéma : maintenance (503) le temps
    # de migrer. Le fichier reste après la bascule : un processus PHP peut servir l'ancienne
    # version jusqu'à 5 minutes (realpath_cache_ttl), il répondra 503. index.php l'ignore après 15 min.
    if [ -n "$current" ]; then
        log "Migrations en attente : maintenance sur $current"
        touch "releases/$current/var/maintenance.flag"
        sleep 10
    fi
    log "Migrations"
    if ! APP_ENV=prod php "$release/bin/console" doctrine:migrations:migrate --no-interaction; then
        fail "Migration en échec : la version en ligne reste en maintenance (15 min max), current inchangé"
    fi
fi

built=true
switch_to "$id"
printf '%s\n' "$sha" >"$release/.deploy-ok"

# Le worker Messenger de l'ancienne version s'arrête au signal (cache partagé) ; le cron le relance
# depuis current.
php "$release/bin/console" messenger:stop-workers || true

log "Nettoyage (garder $KEEP_RELEASES versions)"
count=0
while IFS= read -r old; do
    if [ "$old" = "$id" ]; then
        count=$((count + 1))
        continue
    fi
    # Versions complètes : les plus récentes sont gardées. Versions incomplètes : supprimées.
    if [ -f "releases/$old/.deploy-ok" ]; then
        count=$((count + 1))
        if [ "$count" -le "$KEEP_RELEASES" ]; then
            continue
        fi
    fi
    # NFS : un fichier encore ouvert peut bloquer la suppression, on réessaiera au prochain déploiement.
    rm -rf "releases/$old" 2>/dev/null || echo "  $old pas entièrement supprimée, nouvel essai au prochain déploiement"
done < <(list_releases | sort -r)

log "Déploiement terminé : $id"
}

# Le script arrive par l'entrée standard (ssh ... bash -s) : la fonction est lue en entier avant de
# s'exécuter, et aucune commande lancée ne peut consommer la suite du script.
main "$@" </dev/null
