#!/bin/bash
set -euo pipefail
. "$(dirname "$0")/_commun.sh"

IMAGE="${1:?image à remettre en service}"
SAUVEGARDE="${2:?fichier SQL à restaurer}"

verifier_vault
[ -s "$SAUVEGARDE" ] || echouer "Sauvegarde introuvable ou vide : $SAUVEGARDE"

echo "🔄 Retour à $IMAGE"

compose_production stop app rappels
docker exec -i "$CONTENEUR_BASE" sh -c '
    $(command -v mariadb || command -v mysql) -u root -p"$(cat /run/secrets/base/MYSQL_ROOT_PASSWORD)"
' < "$SAUVEGARDE" || echouer "La base n'a pas pu être restaurée : intervention manuelle requise."
echo "Base restaurée depuis $SAUVEGARDE"

mettre_en_production "$IMAGE" || echouer "La version précédente ne répond pas : intervention manuelle requise."
echo "✅ Version précédente en service."
