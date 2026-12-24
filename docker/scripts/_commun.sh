RACINE="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
CONTENEUR_APP="mediconnect--app-1"
CONTENEUR_BASE="mediconnect--database-1"

echouer() {
    echo "❌ $*" >&2
    exit 1
}

hote_docker() {
    if getent hosts host.docker.internal >/dev/null 2>&1; then
        echo "host.docker.internal"
    else
        echo "localhost"
    fi
}

compose_staging() {
    docker compose -f "$RACINE/docker-compose.staging.yml" -p mediconnect-staging "$@"
}

compose_production() {
    docker compose -f "$RACINE/docker-compose.yml" -p mediconnect- "$@"
}

verifier_vault() {
    compose_production exec -T vault vault status </dev/null >/dev/null 2>&1 \
        || echouer "Vault est fermé : sur le serveur, lancez « docker compose exec vault vault operator unseal »."
}

mettre_en_production() {
    APP_IMAGE="$1" compose_production up -d --no-build --no-deps --wait --wait-timeout 240 app rappels \
        && verifier_page "https://$(hote_docker)/login"
}

verifier_page() {
    curl --fail --silent --show-error --insecure --output /dev/null --max-time 10 \
        --retry 5 --retry-delay 5 --retry-all-errors "$@"
}
