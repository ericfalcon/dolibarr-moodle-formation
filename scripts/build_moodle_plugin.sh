#!/bin/bash
# Empaquette moodle/local_dolibarrsync en zip versionné, prêt à être
# uploadé manuellement dans Administration du site > Plugins > Installer
# un plugin sur une instance Moodle.
#
# Usage : ./build_moodle_plugin.sh
# Lit la version depuis moodle/local_dolibarrsync/version.php ($plugin->release)
# et produit dist/local_dolibarrsync-<version>.zip

set -euo pipefail

REPO_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
SRC_DIR="$REPO_ROOT/moodle/local_dolibarrsync"
DIST_DIR="$REPO_ROOT/dist"

if [ ! -d "$SRC_DIR" ]; then
    echo "Erreur : $SRC_DIR introuvable" >&2
    exit 1
fi

VERSION=$(grep -oP "release\s*=\s*'\K[^']+" "$SRC_DIR/version.php")
if [ -z "$VERSION" ]; then
    echo "Erreur : impossible de lire \$plugin->release dans version.php" >&2
    exit 1
fi

mkdir -p "$DIST_DIR"

TMP_DIR=$(mktemp -d)
trap 'rm -rf "$TMP_DIR"' EXIT

# Le zip doit contenir un dossier nommé exactement "local_dolibarrsync"
# à la racine (contrainte Moodle), donc on copie dans un sous-dossier temporaire.
cp -r "$SRC_DIR" "$TMP_DIR/local_dolibarrsync"

ZIP_NAME="local_dolibarrsync-${VERSION}.zip"
ZIP_PATH="$DIST_DIR/$ZIP_NAME"

rm -f "$ZIP_PATH"
(cd "$TMP_DIR" && zip -rq "$ZIP_PATH" local_dolibarrsync -x '*.DS_Store' 'local_dolibarrsync/phpunit.xml')

echo "OK : $ZIP_PATH généré (version $VERSION)"
