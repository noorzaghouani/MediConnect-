#!/bin/sh
set -eu

mkdir -p /tmp/cache/prod

while [ -z "${APP_SECRET:-}" ] && [ ! -s /run/secrets/app/app.json ]; do
    echo "Secrets absents : Vault est verrouillé ou pas encore initialisé."
    sleep 10
done

echo "Attente de la base de données..."
essais=30
until php bin/console dbal:run-sql --quiet 'SELECT 1'; do
    essais=$((essais - 1))
    if [ "$essais" -eq 0 ]; then
        echo "La base de données ne répond pas : arrêt." >&2
        exit 1
    fi
    sleep 2
done

if [ "$1" = apache2 ]; then
    php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
    php bin/console app:load-specialities --no-interaction
fi

exec "$@"
