#!/usr/bin/env bash
#
# Tests locaux rapides, en parallèle, dans un conteneur jetable.
#
#   ./docker/scripts/tests-rapides.sh                      # toute la suite
#   ./docker/scripts/tests-rapides.sh tests/Unit           # un dossier ou des fichiers
#   JOBS=4 ./docker/scripts/tests-rapides.sh               # nombre de processus (8 au plus par défaut)
#
# Ne touche ni à la base locale ni au var/ du dépôt : MySQL jetable en mémoire, code copié dans le conteneur.

set -euo pipefail

# Git Bash sous Windows : ne pas réécrire les chemins passés à Docker.
export MSYS_NO_PATHCONV=1

cd "$(dirname "$0")/../.."
REPO=$(pwd -W 2>/dev/null || pwd)

IMAGE=${IMAGE:-larpm-tests}
ID="larpm-tests-$$"

if [ "$IMAGE" = larpm-tests ]; then
    docker build --quiet --target dev --tag "$IMAGE" . >/dev/null
fi

nettoyer() {
    docker rm --force "$ID-tests" "$ID-db" >/dev/null 2>&1 || true
    docker network rm "$ID" >/dev/null 2>&1 || true
}
trap nettoyer EXIT

docker network create "$ID" >/dev/null
# Aucune durabilité : la base disparaît avec le conteneur.
docker run --detach --name "$ID-db" --network "$ID" --network-alias db --tmpfs /var/lib/mysql \
    --env MYSQL_ROOT_PASSWORD=tests mysql:8.4 \
    --skip-log-bin --innodb-flush-log-at-trx-commit=0 --innodb-doublewrite=OFF >/dev/null

printf 'Attente de MySQL'
for essai in $(seq 1 60); do
    docker exec "$ID-db" mysql -h127.0.0.1 -uroot -ptests -e 'select 1' >/dev/null 2>&1 && break
    [ "$essai" = 60 ] && { echo ' : pas de réponse.'; exit 1; }
    printf '.'
    sleep 2
done
echo

# vendor/ et assets/vendor/ vivent dans des volumes : lus depuis Windows ou macOS, ils sont très lents.
# public/ et assets/ sont montés plutôt que copiés (plusieurs centaines de Mo).
docker run --rm --name "$ID-tests" --network "$ID" --entrypoint bash \
    --env APP_ENV=test --env APP_DEBUG="${APP_DEBUG:-0}" \
    --env DATABASE_URL='mysql://root:tests@db:3306/larpm?serverVersion=8.4' \
    --env JOBS="${JOBS:-}" \
    --volume "$REPO:/src:ro" \
    --volume "$REPO/public:/app/public:ro" \
    --volume "$REPO/assets:/app/assets" \
    --volume larpm-tests-vendor:/app/vendor \
    --volume larpm-tests-assets-vendor:/app/assets/vendor \
    --workdir /app \
    "$IMAGE" /src/docker/scripts/tests-rapides-conteneur.sh "$@"
