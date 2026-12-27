#!/bin/bash
set -euo pipefail
. "$(dirname "$0")/_commun.sh"

SCRIPTS="$RACINE/docker/scripts"

etat_du_site() {
    docker inspect --format '{{.Image}} {{.State.Health.Status}}' "$CONTENEUR_APP"
}

compter_comptes() {
    docker exec "$CONTENEUR_BASE" sh -c '
        $(command -v mariadb || command -v mysql) -u root -p"$(cat /run/secrets/base/MYSQL_ROOT_PASSWORD)" \
            --skip-column-names --execute "SELECT COUNT(*) FROM mediconnect.users"
    '
}

verifier_vault
AVANT="$(etat_du_site)"
[ "${AVANT#* }" = healthy ] || echouer "Le site est déjà en panne : essai annulé."
COMPTES="$(compter_comptes)"

echo "1/3 Je fabrique une version cassée, sans page d'accueil."
trap 'docker image rm --force mediconnect:cassee mediconnect:saine >/dev/null 2>&1 || true' EXIT
docker tag "${AVANT% *}" mediconnect:saine
docker build --quiet --tag mediconnect:cassee - >/dev/null <<'IMAGE'
FROM mediconnect:saine
USER root
RUN rm public/index.php
USER www-data
IMAGE

echo "2/3 Je la mets en ligne : le site est coupé environ 4 minutes."
SAUVEGARDE="$(bash "$SCRIPTS/cd-backup-prod.sh")"
if bash "$SCRIPTS/cd-prod-deploy.sh" mediconnect:cassee "$SAUVEGARDE"; then
    bash "$SCRIPTS/cd-rollback.sh" mediconnect:precedente "$SAUVEGARDE"
    echouer "La version cassée a été acceptée : l'ancienne est remise en ligne."
fi

echo "3/3 Je vérifie."
[ "$(etat_du_site)" = "$AVANT" ] || echouer "L'ancienne version n'est pas revenue en bonne santé."
verifier_page "https://$(hote_docker)/login" || echouer "Le site ne répond pas."
[ "$(compter_comptes)" = "$COMPTES" ] || echouer "Des comptes manquent : la sauvegarde est dans $SAUVEGARDE."
echo "✅ Retour arrière réussi : version cassée refusée, ancienne version en ligne, comptes intacts : $COMPTES."
