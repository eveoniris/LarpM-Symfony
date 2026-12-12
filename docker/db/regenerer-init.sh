#!/bin/sh
# Régénère 1-initSchema.sql et 2-insertAnonData.sql en repassant par obfuscate.sql dans une base MySQL jetable.
# Les scripts 4, 5 et 6 (comptes et jeux de test) ne sont pas touchés : ils sont rejoués par-dessus à l'init.
#
# À lancer depuis la racine du projet, stack démarrée :
#   sh docker/db/regenerer-init.sh                    # source : la base locale (conteneur `database`)
#   sh docker/db/regenerer-init.sh /chemin/prod.sql   # source : un export de production
#
# Un export de production contient des données personnelles : le garder HORS du dépôt et le supprimer ensuite.
# Il n'est chargé que dans la base jetable, jamais dans la base locale.
#
# Avant de commiter : tester l'init sur une base neuve (voir docker/README.md, « Base de données »).
set -eu

DIR=docker/db/initData
TMP_DB=larpm-export-db
NETWORK=${NETWORK:-larpm-symfony_default}
SOURCE=${1:-}
TMP=$(mktemp -d)
trap 'rm -rf "$TMP"; docker rm -f -v "$TMP_DB" >/dev/null 2>&1 || true' EXIT

if [ -n "$SOURCE" ]; then
    [ -f "$SOURCE" ] || { echo "Export introuvable : $SOURCE"; exit 1; }
    # Les lignes CREATE DATABASE et USE détourneraient l'import vers une autre base.
    sed -E '/^(CREATE DATABASE|USE )/d' "$SOURCE" > "$TMP/dump.sql"
else
    echo "Export de la base locale..."
    docker compose exec -T database sh -c 'mysqldump -uadmin -ppassword --no-tablespaces --single-transaction larpm 2>/dev/null' > "$TMP/dump.sql"
fi

echo "Base jetable..."
docker rm -f -v "$TMP_DB" >/dev/null 2>&1 || true
docker run -d --name "$TMP_DB" --network "$NETWORK" -e MYSQL_ROOT_PASSWORD=password -e MYSQL_DATABASE=larpm mysql:8.4 >/dev/null
until docker logs "$TMP_DB" 2>&1 | grep -q "ready for connections.*port: 3306"; do sleep 3; done
docker exec -i "$TMP_DB" mysql -uroot -ppassword larpm < "$TMP/dump.sql"

echo "Migrations en attente, puis anonymisation..."
docker compose exec -T -e DATABASE_URL="mysql://root:password@$TMP_DB:3306/larpm?serverVersion=8.4&charset=utf8mb4" \
    webserver php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
docker exec -i "$TMP_DB" mysql -uroot -ppassword larpm < docker/db/obfuscate.sql

echo "Export anonymisé..."
docker exec "$TMP_DB" sh -c 'mysqldump -uroot -ppassword --no-tablespaces --no-data --skip-comments --skip-dump-date larpm 2>/dev/null' \
    | sed 's/ AUTO_INCREMENT=[0-9]*//' > "$TMP/schema.sql"
docker exec "$TMP_DB" sh -c 'mysqldump -uroot -ppassword --no-tablespaces --no-create-info --complete-insert --skip-comments --skip-dump-date --skip-triggers larpm 2>/dev/null' \
    > "$TMP/data.sql"

# Garde-fou : aucune adresse électronique réelle ne doit sortir de l'anonymisation.
if grep -oE '[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}' "$TMP/data.sql" | grep -vqE '@(noreply|test)\.com$'; then
    echo "Adresses électroniques restantes après anonymisation : compléter docker/db/obfuscate.sql."
    exit 1
fi

cp "$TMP/schema.sql" "$DIR/1-initSchema.sql"
cp "$TMP/data.sql" "$DIR/2-insertAnonData.sql"
echo "Terminé : $DIR/1-initSchema.sql et 2-insertAnonData.sql."
