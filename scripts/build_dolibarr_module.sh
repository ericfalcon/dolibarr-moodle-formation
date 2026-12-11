#!/bin/bash
# Empaquette dolibarr/gestionformation en zip installable, au format
# attendu par le déployeur de modules Dolibarr : nomdumodule-x.y.z.zip
# avec le dossier "gestionformation" à la racine de l'archive.
#
# Usage : ./build_dolibarr_module.sh

set -euo pipefail

REPO_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
SRC_DIR="$REPO_ROOT/dolibarr/gestionformation"
DIST_DIR="$REPO_ROOT/dist"

if [ ! -d "$SRC_DIR" ]; then
    echo "Erreur : $SRC_DIR introuvable" >&2
    exit 1
fi

# Version du module lue directement dans la déclaration du module.
VERSION=$(grep -oP "this->version\s*=\s*'\K[^']+" "$SRC_DIR/core/modules/modGestionFormation.class.php")
if [ -z "$VERSION" ]; then
    echo "Erreur : impossible de lire \$this->version dans modGestionFormation.class.php" >&2
    exit 1
fi

mkdir -p "$DIST_DIR"

TMP_DIR=$(mktemp -d)
trap 'rm -rf "$TMP_DIR"' EXIT

# Le zip doit contenir "gestionformation/" à la racine.
# On exclut le sous-dossier moodle_plugin/current du zip Dolibarr final
# uniquement si l'on souhaite un module allégé sans le plugin Moodle embarqué ;
# par défaut on le garde, puisque c'est lui qui permet le téléchargement
# depuis l'écran de configuration (section 5.7 du cahier des charges).
cp -r "$SRC_DIR" "$TMP_DIR/gestionformation"

ZIP_NAME="module_gestionformation-${VERSION}.zip"
ZIP_PATH="$DIST_DIR/$ZIP_NAME"

rm -f "$ZIP_PATH"
(cd "$TMP_DIR" && zip -rq "$ZIP_PATH" gestionformation -x '*.DS_Store')

echo "OK : $ZIP_PATH généré (version $VERSION)"
echo "Structure attendue par Dolibarr : gestionformation/ à la racine de l'archive."
