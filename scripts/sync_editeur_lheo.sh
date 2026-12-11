#!/usr/bin/env bash
#
# Copie l'éditeur LHEO / EDOF (dépôt ericfalcon/editeur-LHEO) dans le
# module Dolibarr, à une version figée, pour l'utiliser sans quitter
# Dolibarr. Le dépôt de l'éditeur n'est jamais modifié : seule la copie
# embarquée est adaptée, de façon reproductible :
#   - le relais Cloudflare (qui n'accepte que ericfalcon.github.io) est
#     remplacé par le relais du module, lheo_proxy.php ;
#   - le suivi Matomo est retiré (pas de statistiques d'usage envoyées
#     depuis l'instance Dolibarr) ;
#   - le mode d'emploi s'ouvre dans un nouvel onglet.
#
# Usage : ./scripts/sync_editeur_lheo.sh [tag]   (défaut : version ci-dessous)

set -euo pipefail

VERSION="${1:-v2.9.0}"
REPO_ROOT="$(cd "$(dirname "$0")/.." && pwd)"
DEST="$REPO_ROOT/dolibarr/gestionformation/lheo"
BASE="https://raw.githubusercontent.com/ericfalcon/editeur-LHEO/$VERSION"

TMP_DIR=$(mktemp -d)
trap 'rm -rf "$TMP_DIR"' EXIT

curl -fsSL "$BASE/editeur-lheo-edof.html" -o "$TMP_DIR/editeur-lheo-edof.html"
curl -fsSL "$BASE/guide.html" -o "$TMP_DIR/guide.html"

python3 - "$TMP_DIR/editeur-lheo-edof.html" <<'EOF'
import re
import sys

path = sys.argv[1]
html = open(path, encoding='utf-8').read()

proxy_old = "var CF_WORKER_PROXY = 'https://editeur-lheo-proxy.eric-51c.workers.dev';"
if html.count(proxy_old) != 1:
    sys.exit("Relais Cloudflare introuvable : adapter sync_editeur_lheo.sh à cette version de l'éditeur")
html = html.replace(proxy_old, "var CF_WORKER_PROXY = '../lheo_proxy.php'; // relais du module Dolibarr")

html, n = re.subn(r'\s*<!-- Matomo -->.*?<!-- End Matomo Code -->', '', html, flags=re.S)
if n != 1:
    sys.exit("Bloc Matomo introuvable : adapter sync_editeur_lheo.sh à cette version de l'éditeur")

# Le mode d'emploi s'ouvre dans un onglet pour ne pas remplacer l'éditeur
# affiché dans la page Dolibarr.
html = html.replace('href="guide.html"', 'href="guide.html" target="_blank" rel="noopener"')

open(path, 'w', encoding='utf-8').write(html)
EOF

mkdir -p "$DEST"
cp "$TMP_DIR/editeur-lheo-edof.html" "$TMP_DIR/guide.html" "$DEST/"
printf '%s\n' "$VERSION" > "$DEST/VERSION"
echo "OK : éditeur LHEO $VERSION copié dans $DEST"
