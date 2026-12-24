#!/usr/bin/env bash
#
# Partie exécutée dans le conteneur par tests-rapides.sh. Ne pas lancer directement.

set -euo pipefail

debut=$(date +%s)

# Code seul : la liste des fichiers arrive sur l'entrée standard. Un fichier supprimé mais pas encore validé est ignoré.
tar cf - --directory=/src --null --ignore-failed-read --files-from=- 2>/dev/null | tar xf - -C /app
[ -f composer.json ] || { echo 'Copie du code impossible.'; exit 1; }

# Une seule installation par volume ; le marqueur n'est écrit qu'à la fin, pour reprendre une installation interrompue.
if [ ! -f vendor/.complet ]; then
    echo 'Installation des dépendances (une fois par version de composer.lock)...'
    composer install --no-interaction --no-progress --no-scripts --quiet
    touch vendor/.complet
fi

console() { php -d memory_limit=1G bin/console "$@"; }
mkdir -p var/log private

if [ ! -f assets/vendor/.complet ]; then
    console importmap:install --quiet
    touch assets/vendor/.complet
fi
console lexik:jwt:generate-keypair --skip-if-exists --quiet

jobs=${JOBS:-}
if [ -z "$jobs" ]; then
    jobs=$(($(nproc) / 2))
    [ "$jobs" -gt 8 ] && jobs=8
    [ "$jobs" -lt 1 ] && jobs=1
fi

# Chaque processus a sa base (dbname_suffix de doctrine.yaml : larpm_test0, larpm_test1...) et ses dossiers :
# un cache partagé mêlerait les limiteurs de connexion et les blocages d'IP d'un processus à l'autre.
preparer() {
    export TEST_TOKEN=$1 APP_CACHE_DIR=/app/var/$1/cache APP_SHARE_DIR=/app/var/$1/share APP_LOG_DIR=/app/var/$1/log
    mkdir -p "$APP_LOG_DIR"
    console cache:clear --quiet
    console doctrine:database:create --if-not-exists --quiet
    console doctrine:schema:create --quiet >"/tmp/schema-$1.log" 2>&1 || { tail -20 "/tmp/schema-$1.log"; return 1; }
}
preparations=()
for ((i = 0; i < jobs; i++)); do
    (preparer "$i") &
    preparations+=($!)
done
for preparation in "${preparations[@]}"; do
    wait "$preparation"
done

echo "Préparation : $(($(date +%s) - debut)) s. Tests sur $jobs processus."

[ "$#" -gt 0 ] || set -- tests
# Sans fichier à lui passer, PHPUnit lancerait toute la suite dans chaque processus.
fichiers=$(find "$@" -name '*Test.php' | sort)
[ -n "$fichiers" ] || { echo "Aucun fichier *Test.php dans : $*"; exit 1; }
mkdir -p /tmp/resultats
debut=$(date +%s)

# Paquets de quelques fichiers, distribués au fil de l'eau aux processus libres.
statut=0
echo "$fichiers" | xargs --max-procs="$jobs" --max-args=5 --process-slot-var=TEST_TOKEN \
    bash -c 'export APP_CACHE_DIR=/app/var/$TEST_TOKEN/cache APP_SHARE_DIR=/app/var/$TEST_TOKEN/share APP_LOG_DIR=/app/var/$TEST_TOKEN/log
        journal=$(mktemp /tmp/resultats/XXXXXX)
        if php -d memory_limit=1G vendor/bin/phpunit --do-not-cache-result --colors=never "$@" >"$journal" 2>&1; then
            printf .
        else
            printf F
            mv "$journal" "$journal.echec"
        fi' paquet || statut=1
echo

for journal in /tmp/resultats/*.echec; do
    [ -e "$journal" ] || continue
    statut=1
    # Échecs, erreurs, et avertissements ou notices (failOnWarning, failOnNotice) ; à défaut, la fin du journal.
    detail=$(sed -n '/^There \(was\|were\)/,$p; /triggered [0-9]* /,$p; /^Fatal error/,$p' "$journal")
    if [ -n "$detail" ]; then echo "$detail"; else tail -40 "$journal"; fi
done

# Totaux : une ligne « OK (N tests, ...) » ou « Tests: N, ... » par paquet.
total=$(cat /tmp/resultats/* | sed -n 's/^OK (\([0-9]*\) tests\?,.*/\1/p; s/^Tests: \([0-9]*\),.*/\1/p' | awk '{s+=$1} END {print s+0}')
echo "$total tests en $(($(date +%s) - debut)) s."
[ "$statut" = 0 ] && echo 'OK' || echo 'ÉCHEC'
exit "$statut"
