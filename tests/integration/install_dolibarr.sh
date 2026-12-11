#!/bin/bash
# Installe Dolibarr (PostgreSQL), déploie le module depuis son zip comme le
# ferait un utilisateur de DoliStore, l'active et charge les données de test.
#
# Usage : install_dolibarr.sh <dossier_dolibarr> <port> <base> <zip_du_module>
# Variables : PGHOST, PGPORT, PGUSER, PGPASSWORD (accès administrateur à
# PostgreSQL pour créer la base et charger les données).
set -euo pipefail

DOLI=$(cd "$1" && pwd); PORT=$2; DB=$3; ZIP=$(realpath "$4")
HERE=$(cd "$(dirname "$0")" && pwd)
URL="http://127.0.0.1:$PORT"
DATA="$DOLI/documents"
JAR=$(mktemp)
C="curl -sS --noproxy 127.0.0.1 --max-time 900 -b $JAR -c $JAR"

psql -d postgres -q -c "CREATE DATABASE $DB ENCODING 'UTF8' TEMPLATE template0"
mkdir -p "$DATA" "$DOLI/htdocs/custom"
: > "$DOLI/htdocs/conf/conf.php"
cat > "$DOLI/htdocs/install/install.forced.php" <<EOT
<?php
\$force_install_noedit = 2;
\$force_install_type = 'pgsql';
\$force_install_dbserver = '${PGHOST}';
\$force_install_port = ${PGPORT};
\$force_install_database = '$DB';
\$force_install_databaselogin = '${PGUSER}';
\$force_install_databasepass = '${PGPASSWORD}';
\$force_install_prefix = 'llx_';
\$force_install_createdatabase = false;
\$force_install_createuser = false;
\$force_install_main_data_root = '$DATA';
\$force_install_url = '$URL';
\$force_install_dolibarrlogin = 'admin';
EOT

(cd "$DOLI/htdocs" && exec php -S 127.0.0.1:$PORT -d max_execution_time=900) < /dev/null > "$DOLI/php-server.log" 2>&1 &
for i in $(seq 1 50); do $C -o /dev/null "$URL/install/fileconf.php" 2>/dev/null && break; sleep 0.2; done

$C -o /dev/null "$URL/install/step1.php" --data "testpost=ok&action=set&main_dir=$DOLI/htdocs&main_data_dir=$DATA&main_url=$URL&db_type=pgsql&db_host=$PGHOST&db_port=$PGPORT&db_name=$DB&db_user=$PGUSER&db_pass=$PGPASSWORD&db_prefix=llx_&selectlang=fr_FR"
$C -o /dev/null "$URL/install/step2.php" --data "testpost=ok&action=set&dolibarr_main_db_character_set=utf8&dolibarr_main_db_collation=utf8_unicode_ci&selectlang=fr_FR"
$C -o /dev/null "$URL/install/step4.php" --data "testpost=ok&action=set&selectlang=fr_FR"
$C "$URL/install/step5.php" --data "testpost=ok&action=set&selectlang=fr_FR&login=admin&pass=Admin1234!&pass_verif=Admin1234!" > "$DOLI/install-step5.html"
psql -d "$DB" -Atc "SELECT login FROM llx_user WHERE login = 'admin'" | grep -q admin || { echo "Échec de l'installation de Dolibarr"; exit 1; }
touch "$DATA/install.lock"

tok() { $C "$URL/$1" | grep -oP 'name="token" value="\K[^"]+' | head -1; }
t=$(tok index.php)
$C -o /dev/null "$URL/index.php?mainmenu=home" --data "token=$t&actionlogin=login&loginfunction=loginfunction&username=admin&password=Admin1234!"

# Déploiement du zip (Configuration > Modules > Déployer un module externe).
t=$(tok "admin/modules.php?mode=deploy")
$C -o /dev/null "$URL/admin/modules.php" -F token="$t" -F action=install -F mode=deploy -F "fileinstall=@$ZIP"
test -f "$DOLI/htdocs/custom/gestionformation/core/modules/modGestionFormation.class.php" || { echo "Échec du déploiement du zip"; exit 1; }

# Activation.
link=$($C "$URL/admin/modules.php?mode=commonkanban&search_keyword=formation" | grep -oE 'href="[^"]*action=set[^"]*value=modGestionFormation[^"]*"' | head -1 | sed 's/^href="\///; s/"$//; s/&amp;/\&/g')
test -n "$link" || { echo "Lien d'activation du module introuvable"; exit 1; }
$C -o /dev/null "$URL/$link"
test "$(psql -d "$DB" -Atc "SELECT value FROM llx_const WHERE name = 'MAIN_MODULE_GESTIONFORMATION'")" = 1 || { echo "Module non activé"; exit 1; }

psql -q -v ON_ERROR_STOP=1 -d "$DB" -f "$HERE/fixtures.sql" > /dev/null
rm -f "$JAR"
echo "Dolibarr prêt sur $URL"
