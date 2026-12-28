#!/bin/bash
set -euo pipefail
. "$(dirname "$0")/_commun.sh"

CIBLE="${1:?adresse du site à analyser, ex. https://mediconnect.com}"
RAPPORT="${2:?chemin du rapport HTML à écrire}"
NOM="${CIBLE#*://}"
NOM="${NOM%%[/:]*}"
CONTENEUR="mediconnect-zap-$$"
code=0

trap 'docker rm --force --volumes "$CONTENEUR" >/dev/null 2>&1' EXIT
docker create --name "$CONTENEUR" --user 0 --volume /zap/wrk \
    --network host --add-host="$NOM:127.0.0.1" \
    "${ZAP_IMG:?image de ZAP}" zap-baseline.py -t "$CIBLE" \
    -c regles.tsv -r rapport.html -J rapport.json -z "-config alert.maxInstances=10 -config spider.postform=false" >/dev/null
docker cp "$RACINE/docker/scripts/zap-regles.tsv" "$CONTENEUR:/zap/wrk/regles.tsv"
docker start --attach "$CONTENEUR" || code=$?

mkdir -p "$(dirname "$RAPPORT")"
docker cp "$CONTENEUR:/zap/wrk/rapport.html" "$RAPPORT" || echouer "ZAP n'a pas écrit de rapport (code $code)."
docker cp "$CONTENEUR:/zap/wrk/rapport.json" "${RAPPORT%.html}.json" || echo "⚠️  Pas de rapport JSON."

case "$code" in
    0) echo "✅ ZAP : aucune alerte." ;;
    2) echo "⚠️  ZAP : avertissements à lire dans $RAPPORT." ;;
    1) echouer "ZAP a trouvé une alerte bloquante : voir $RAPPORT." ;;
    *) echouer "L'analyse ZAP n'a pas pu se faire (code $code)." ;;
esac
