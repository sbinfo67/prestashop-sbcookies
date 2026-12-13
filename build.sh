#!/usr/bin/env bash
# Construit l'archive installable par le gestionnaire de modules PrestaShop : dist/sbcookies.zip
# (dossier racine « sbcookies/ » dans le zip, comme l'exige PrestaShop).
set -euo pipefail

MODULE="sbcookies"
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
DIST="$ROOT/dist"

command -v zip >/dev/null || { echo "zip est requis" >&2; exit 1; }

# Vérification syntaxique avant de produire l'archive (si php est disponible).
if command -v php >/dev/null; then
  while IFS= read -r -d '' f; do
    php -l "$f" >/dev/null
  done < <(find "$ROOT/$MODULE" -name '*.php' -print0)
fi

rm -rf "$DIST"
mkdir -p "$DIST"

cd "$ROOT"
zip -r -q -X "$DIST/$MODULE.zip" "$MODULE" -x '*.DS_Store' '*~' '*/translations/*.txt'

echo "Archive construite : $DIST/$MODULE.zip"
unzip -l "$DIST/$MODULE.zip" | tail -n 1
