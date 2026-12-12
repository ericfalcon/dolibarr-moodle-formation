#!/bin/bash
# Installe un site Moodle (PostgreSQL) avec le plugin local_dolibarrsync,
# configure le service web comme le décrit l'aide du module Dolibarr et
# le sert sur 127.0.0.1:<port>. Écrit MOODLE_TOKEN et MOODLE_COURSE dans
# le fichier <sortie> (format KEY=valeur).
#
# Usage : install_moodle.sh <dossier_moodle> <port> <base> <dossier_plugin> <sortie>
# Variables : PGHOST, PGPORT, PGUSER, PGPASSWORD.
set -euo pipefail

MOODLE=$(cd "$1" && pwd); PORT=$2; DB=$3; PLUGIN=$(cd "$4" && pwd); OUT=$5
HERE=$(cd "$(dirname "$0")" && pwd)
DATA=$(mktemp -d); chmod 777 "$DATA"

# Moodle 5.1+ sert le dossier public/ ; avant, la racine.
WEB="$MOODLE"; [ -d "$MOODLE/public" ] && WEB="$MOODLE/public"

psql -d postgres -q -c "CREATE DATABASE $DB ENCODING 'UTF8' TEMPLATE template0"
cat > "$MOODLE/config.php" <<EOT
<?php
unset(\$CFG);
global \$CFG;
\$CFG = new stdClass();
\$CFG->dbtype    = 'pgsql';
\$CFG->dblibrary = 'native';
\$CFG->dbhost    = '${PGHOST}';
\$CFG->dbname    = '$DB';
\$CFG->dbuser    = '${PGUSER}';
\$CFG->dbpass    = '${PGPASSWORD}';
\$CFG->prefix    = 'mdl_';
\$CFG->dboptions = ['dbport' => ${PGPORT}];
\$CFG->wwwroot   = 'http://127.0.0.1:$PORT';
\$CFG->dataroot  = '$DATA';
\$CFG->directorypermissions = 02777;
\$CFG->debug = 32767;
\$CFG->debugdisplay = 1;
\$CFG->noemailever = true;
\$CFG->noreplyaddress = 'noreply@example.com';
require_once(__DIR__ . '/lib/setup.php');
EOT
rm -rf "$WEB/local/dolibarrsync"
cp -r "$PLUGIN" "$WEB/local/dolibarrsync"

(cd "$MOODLE" && php -d max_input_vars=5000 admin/cli/install_database.php --agree-license --adminuser=admin \
    --adminpass='Admin1234!' --adminemail=admin@example.com --fullname="Moodle CI" --shortname=ci > "$DATA/install.log" 2>&1) \
    || { tail -30 "$DATA/install.log"; exit 1; }

php "$HERE/moodle_ws_setup.php" "$MOODLE" > "$OUT"
(cd "$WEB" && exec php -S 127.0.0.1:$PORT -d max_input_vars=5000) < /dev/null > "$DATA/server.log" 2>&1 &
echo "MOODLE_LOG=$DATA/server.log" >> "$OUT"
sleep 1
echo "Moodle prêt sur http://127.0.0.1:$PORT"
cat "$OUT"
