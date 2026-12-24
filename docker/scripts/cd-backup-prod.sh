#!/bin/bash
set -euo pipefail
. "$(dirname "$0")/_commun.sh"

DOSSIER="${BACKUP_DIR:-/opt/mediconnect/backups}"
A_CONSERVER=7
DATE="$(date +%Y%m%d_%H%M%S)"
FICHIER_SQL="$DOSSIER/db_$DATE.sql"
ARCHIVE="$DOSSIER/uploads_$DATE.tar.gz"

umask 077
trap 'rm -f "$FICHIER_SQL.partiel"' EXIT
mkdir -p "$DOSSIER"

echo "Sauvegarde de la base..." >&2
docker exec "$CONTENEUR_BASE" sh -c '
    $(command -v mariadb-dump || command -v mysqldump) -u root -p"$(cat /run/secrets/base/MYSQL_ROOT_PASSWORD)" \
        --single-transaction --routines --triggers --add-drop-database --databases mediconnect
' > "$FICHIER_SQL.partiel" || echouer "La base n'a pas pu être sauvegardée."
[ -s "$FICHIER_SQL.partiel" ] || echouer "La sauvegarde de la base est vide."
mv "$FICHIER_SQL.partiel" "$FICHIER_SQL"

echo "Sauvegarde des diplômes et des documents..." >&2
if ! docker exec "$CONTENEUR_APP" tar -czf - -C /var/www/html/var uploads > "$ARCHIVE"; then
    rm -f "$ARCHIVE"
    echo "⚠️  Fichiers non sauvegardés : l'application ne tourne pas. Le déploiement ne les modifie pas." >&2
fi

for modele in 'db_*.sql' 'uploads_*.tar.gz'; do
    find "$DOSSIER" -maxdepth 1 -name "$modele" | sort -r | tail -n +$((A_CONSERVER + 1)) | xargs -r rm -f
done

echo "✅ Sauvegarde terminée ($(du -h "$FICHIER_SQL" | cut -f1))." >&2
echo "$FICHIER_SQL"
