#!/bin/bash
set -euo pipefail
cd "$(dirname "$0")/.."

SITE=(vault-agent database app rappels reverse-proxy)
AUTORITE="Autorite locale MediConnect"

echouer() {
    echo "❌ $*" >&2
    exit 1
}

attendre() {
    local essais=60
    until "$@"; do
        essais=$((essais - 1))
        [ "$essais" -gt 0 ] || return 1
        sleep 1
    done
}

code_vault() {
    local code=0
    docker compose exec -T vault vault "$@" </dev/null >/dev/null 2>&1 || code=$?
    echo "$code"
}

vault_repond() {
    [ "$(code_vault operator init -status)" != 1 ]
}

vault_ouvert() {
    [ "$(docker inspect --format '{{.State.Health.Status}}' "$(docker compose ps --quiet vault)")" = healthy ]
}

certificat_d_essai() {
    local emetteur
    emetteur="$(openssl x509 -in docker/certs/cert.pem -noout -issuer_hash)"
    [ -n "$emetteur" ] || return 1
    [ "$emetteur" = "$(openssl x509 -in docker/certs/cert.pem -noout -subject_hash)" ] \
        || [ "$emetteur" = "$(openssl x509 -in docker/certs/autorite.pem -noout -subject_hash 2>/dev/null)" ]
}

certificat_valable() {
    [ -e docker/certs/autorite.pem ] \
        && openssl x509 -in docker/certs/cert.pem -noout -checkend 86400 >/dev/null 2>&1 \
        && openssl x509 -in docker/certs/cert.pem -noout "$verification" "$DOMAINE" | grep -q ' does match '
}

creer_certificat() {
    local atelier
    atelier="$(mktemp -d)"
    cat > "$atelier/modele.cnf" <<MODELE
[req]
distinguished_name = nom
[nom]
[autorite]
basicConstraints = critical,CA:TRUE,pathlen:0
keyUsage = critical,keyCertSign
subjectKeyIdentifier = hash
[site]
basicConstraints = critical,CA:FALSE
keyUsage = critical,digitalSignature,keyEncipherment
extendedKeyUsage = serverAuth
subjectAltName = $genre:$DOMAINE
subjectKeyIdentifier = hash
authorityKeyIdentifier = keyid
MODELE

    mkdir -p docker/certs
    rm -f docker/certs/key.pem
    openssl req -x509 -config "$atelier/modele.cnf" -extensions autorite -subj "/CN=$AUTORITE" \
        -newkey rsa:2048 -nodes -days 365 -keyout "$atelier/autorite.key" -out docker/certs/autorite.pem 2>/dev/null \
        && openssl req -config "$atelier/modele.cnf" -subj "/CN=$DOMAINE" \
            -newkey rsa:2048 -nodes -keyout docker/certs/key.pem -out "$atelier/demande.pem" 2>/dev/null \
        && openssl x509 -req -in "$atelier/demande.pem" -extfile "$atelier/modele.cnf" -extensions site \
            -CA docker/certs/autorite.pem -CAkey "$atelier/autorite.key" -set_serial "0x$(openssl rand -hex 16)" \
            -days 365 -out docker/certs/cert.pem 2>/dev/null \
        || echouer "Le certificat de $DOMAINE n'a pas pu être créé."
    rm -rf "$atelier"

    echo "Le mot de passe d'Ubuntu sert à déclarer l'adresse $DOMAINE et à protéger la clé de son certificat."
    sudo chown 101 docker/certs/key.pem
}

declarer_adresse() {
    grep -qxF "127.0.0.1 $DOMAINE" /etc/hosts || printf '\n127.0.0.1 %s\n' "$DOMAINE" | sudo tee -a /etc/hosts >/dev/null
}

prevenir_firefox() {
    local base bases
    mapfile -t bases < <(find "$HOME/.mozilla" "$HOME/.config/mozilla" "$HOME/.pki" "$HOME/snap" -name cert9.db 2>/dev/null)
    [ "${#bases[@]}" -gt 0 ] || return 0
    if ! command -v certutil >/dev/null; then
        echo "Installation de libnss3-tools, qui présente le certificat à Firefox..."
        sudo apt-get update >/dev/null 2>&1 || true
        sudo DEBIAN_FRONTEND=noninteractive apt-get install -y -o DPkg::Lock::Timeout=120 libnss3-tools >/dev/null || return 1
    fi
    for base in "${bases[@]}"; do
        certutil -D -d "sql:${base%/cert9.db}" -n "$AUTORITE" 2>/dev/null || true
        certutil -A -d "sql:${base%/cert9.db}" -n "$AUTORITE" -t C,, -i docker/certs/autorite.pem || return 1
    done
}

docker info >/dev/null 2>&1 || echouer "Docker ne répond pas : redémarrez Ubuntu, puis relancez cette commande."

DOMAINE="${1:-$(sed -n 's/^DOMAINE=//p' .env 2>/dev/null || true)}"
DOMAINE="${DOMAINE:-mediconnect.com}"
[[ "$DOMAINE" =~ ^[A-Za-z0-9.-]+$ ]] || echouer "Cette adresse n'est pas valable : $DOMAINE"
if grep -qs '^DOMAINE=' .env; then
    sed -i "s/^DOMAINE=.*/DOMAINE=$DOMAINE/" .env
else
    echo "DOMAINE=$DOMAINE" >> .env
fi

case "$DOMAINE" in
    *[!0-9.]*) genre=DNS verification=-checkhost ;;
    *) genre=IP verification=-checkip ;;
esac

if [ ! -e docker/certs/cert.pem ] || certificat_d_essai; then
    certificat_valable || creer_certificat
    [ "$genre" = IP ] || declarer_adresse
    prevenir_firefox || echo "⚠️ Firefox ne connaît pas encore ce certificat : importez docker/certs/autorite.pem dans ses autorités."
fi
chmod a+rX docker/certs docker/certs/cert.pem
chmod -R a+rX docker/vault docker/nginx docker/init-mediconnect-user.sh

echo "1/3 Construction de l'image (quelques minutes la première fois)..."
docker compose build

echo "2/3 Démarrage de Vault..."
docker compose up --detach vault
attendre vault_repond || echouer "Vault ne répond pas. Son journal : docker compose logs vault"
if [ "$(code_vault operator init -status)" = 2 ] && ! docker compose exec vault sh /vault/config/initialiser.sh; then
    docker compose rm --stop --force vault vault-agent
    docker volume rm mediconnect-_vault_data mediconnect-_vault_acces
    echouer "Vault n'a pas pu être préparé : relancez cette commande."
fi
if [ "$(code_vault status)" != 0 ]; then
    docker compose exec vault vault operator unseal || echouer "Cette clé n'ouvre pas Vault : relancez cette commande."
fi
attendre vault_ouvert || echouer "Vault ne s'ouvre pas. Son journal : docker compose logs vault"

echo "3/3 Démarrage du site..."
if ! docker compose up --detach --wait --force-recreate "${SITE[@]}"; then
    docker compose ps --all
    docker compose logs --tail=20 "${SITE[@]}"
    echouer "Le site n'a pas démarré : la cause est dans les lignes ci-dessus."
fi
if docker compose exec -T vault-agent grep -q boite-essai /run/secrets/app/app.json; then
    docker compose up --detach --wait boite-essai
    echo "Emails d'essai : http://localhost:8025"
fi
for essai in 1 2 3; do
    docker compose exec app php bin/console app:create-admin && break
done
echo "✅ Site prêt : https://$DOMAINE"
if certificat_d_essai; then
    echo "Fermez toutes les fenêtres de Firefox, puis rouvrez-le à cette adresse."
fi
