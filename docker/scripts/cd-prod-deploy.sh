#!/bin/bash
set -euo pipefail
. "$(dirname "$0")/_commun.sh"

IMAGE="${1:?image à déployer, ex. mediconnect:abc1234}"
SAUVEGARDE="${2:?fichier SQL créé par cd-backup-prod.sh}"

verifier_vault
[ -s "$SAUVEGARDE" ] || echouer "Sauvegarde introuvable ou vide : $SAUVEGARDE"

IMAGE_PRECEDENTE=""
if EMPREINTE="$(docker inspect --format '{{.Image}}' "$CONTENEUR_APP" 2>/dev/null)"; then
    if docker tag "$EMPREINTE" mediconnect:precedente 2>/dev/null; then
        IMAGE_PRECEDENTE="mediconnect:precedente"
    else
        echo "⚠️  L'image en service n'est plus sur le disque : les conteneurs du site sont recréés."
        if docker tag "$(docker inspect --format '{{.Config.Image}}' "$CONTENEUR_APP")" mediconnect:precedente 2>/dev/null; then
            IMAGE_PRECEDENTE="mediconnect:precedente"
        fi
        compose_production rm --stop --force app rappels
    fi
fi

echo "Déploiement de $IMAGE"
docker image inspect "$IMAGE" >/dev/null 2>&1 || docker pull "$IMAGE"

if mettre_en_production "$IMAGE"; then
    docker tag "$IMAGE" mediconnect:en-service
    echo "✅ Production à jour : $IMAGE"
    exit 0
fi

echo "❌ La nouvelle version ne fonctionne pas. Derniers messages de l'application :" >&2
compose_production logs --tail=50 app >&2 || true
[ -n "$IMAGE_PRECEDENTE" ] || echouer "Aucune version précédente à remettre en service."

bash "$RACINE/docker/scripts/cd-rollback.sh" "$IMAGE_PRECEDENTE" "$SAUVEGARDE"
echouer "Déploiement annulé : la version précédente est de nouveau en service."
