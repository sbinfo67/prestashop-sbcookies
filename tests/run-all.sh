#!/usr/bin/env bash
# Lance tous les tests front : logique JS (node --test), génération des maquettes, vérifications navigateur.
# Aucun accès réseau externe ; le serveur local est arrêté en fin de script.
set -euo pipefail
cd "$(dirname "$0")"
PORT="${PORT:-8765}"
node --test js/
( cd browser && node build-mock.mjs )
python3 -m http.server "$PORT" --bind 127.0.0.1 -d browser >/dev/null 2>&1 &
SRV=$!
trap 'kill "$SRV" 2>/dev/null || true' EXIT
sleep 1
( cd browser && BASE="http://127.0.0.1:$PORT" node run.mjs )
