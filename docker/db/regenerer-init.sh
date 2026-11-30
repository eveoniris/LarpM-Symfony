#!/bin/sh
# Régénère 1-initSchema.sql et 2-insertAnonData.sql à partir de la base locale (conteneur `database`),
# à jour de toutes les migrations, en repassant par obfuscate.sql dans une base MySQL jetable.
# Les scripts 4, 5 et 6 (comptes et jeux de test) ne sont pas touchés : ils sont rejoués par-dessus à l'init.
#
# À lancer depuis la racine du projet, stack démarrée :
#   sh docker/db/regenerer-init.sh
#
# Avant de commiter : tester l'init sur une base neuve (voir docker/README.md, « Base de données »).
set -eu

DIR=docker/db/initData
TMP_DB=larpm-export-db
DUMP=$(mktemp)
trap 'rm -f "$DUMP"; docker rm -f "$TMP_DB" >/dev/null 2>&1 || true' EXIT

echo "Migrations en attente sur la base locale ?"
docker compose exec -T webserver php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration

echo "Export de la base locale..."
docker compose exec -T database sh -c 'mysqldump -uadmin -ppassword --no-tablespaces --single-transaction larpm 2>/dev/null' > "$DUMP"

echo "Base jetable et anonymisation..."
docker rm -f "$TMP_DB" >/dev/null 2>&1 || true
docker run -d --name "$TMP_DB" -e MYSQL_ROOT_PASSWORD=password -e MYSQL_DATABASE=larpm mysql:8.4 >/dev/null
until docker logs "$TMP_DB" 2>&1 | grep -q "ready for connections.*port: 3306"; do sleep 3; done
docker exec -i "$TMP_DB" mysql -uroot -ppassword larpm < "$DUMP"
docker exec -i "$TMP_DB" mysql -uroot -ppassword larpm < docker/db/obfuscate.sql

echo "Écriture de $DIR/1-initSchema.sql et 2-insertAnonData.sql..."
docker exec "$TMP_DB" sh -c 'mysqldump -uroot -ppassword --no-tablespaces --no-data --skip-comments --skip-dump-date larpm 2>/dev/null' \
    | sed 's/ AUTO_INCREMENT=[0-9]*//' > "$DIR/1-initSchema.sql"
docker exec "$TMP_DB" sh -c 'mysqldump -uroot -ppassword --no-tablespaces --no-create-info --complete-insert --skip-comments --skip-dump-date --skip-triggers larpm 2>/dev/null' \
    > "$DIR/2-insertAnonData.sql"

echo "Terminé."
