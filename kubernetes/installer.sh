#!/bin/bash
set -euo pipefail
cd "$(dirname "$0")/.."
umask 077

VERSION_MINIKUBE=v1.39.0
EMPREINTE_MINIKUBE=b738496da01be06bbaf80c688f57ce25acd3849fbb518155f3a88e03ef555aa4
ESPACE=mediconnect

echouer() {
    echo "❌ $*" >&2
    exit 1
}

k() {
    minikube kubectl -- "$@"
}

dans() {
    k --namespace "$ESPACE" "$@"
}

appliquer() {
    dans create "$@" --dry-run=client -o yaml | dans apply -f - >/dev/null
}

attendre() {
    local essais="$1"
    shift
    until "$@"; do
        essais=$((essais - 1))
        [ "$essais" -gt 0 ] || return 1
        sleep 5
    done
}

etat_vault() {
    dans exec vault-0 -- vault status -format=json 2>/dev/null || true
}

vault_repond() {
    grep -q '"initialized": true' <<<"$(etat_vault)"
}

vault_ouvert() {
    grep -q '"sealed": false' <<<"$(etat_vault)"
}

reprendre() {
    local volume="$1" demande="$2" proprietaire="$3" dossier
    dossier="$(k get pv "$(dans get pvc "$demande" -o jsonpath='{.spec.volumeName}')" -o jsonpath='{.spec.hostPath.path}')"
    [[ "$dossier" == /*"/$demande" ]] || echouer "Dossier inattendu pour $demande : $dossier"
    docker run --rm --user 0 --volume "$volume:/de:ro" --entrypoint tar "$IMAGE" -C /de -cf - . \
        | docker exec -i minikube tar -C "$dossier" -xpf -
    docker exec minikube chown -R "$proprietaire" "$dossier"
}

[ "$(id -u)" -ne 0 ] || echouer "Lancez cette commande sans sudo."
docker info >/dev/null 2>&1 || echouer "Docker ne répond pas : redémarrez Ubuntu, puis relancez cette commande."
command -v curl >/dev/null || echouer "Il manque curl : sudo apt-get install -y curl"
for volume in vault_data vault_acces db_data uploads; do
    docker volume inspect "mediconnect-_$volume" >/dev/null 2>&1 \
        || echouer "Installez d'abord le site avec Docker : bash docker/installer.sh"
done
[ -s docker/certs/cert.pem ] && [ -e docker/certs/key.pem ] || echouer "Certificat absent : bash docker/installer.sh"

DOMAINE="$(sed -n 's/^DOMAINE=//p' .env 2>/dev/null || true)"
DOMAINE="${DOMAINE:-mediconnect.com}"
[[ "$DOMAINE" =~ ^[A-Za-z0-9.-]+$ ]] || echouer "Cette adresse n'est pas valable : $DOMAINE"
VERSION="$(git rev-parse HEAD)"
IMAGE="mediconnect:$VERSION"
atelier="$(mktemp -d)"
trap 'rm -f "$atelier"/*; rmdir "$atelier"' EXIT

echo "1/6 Installation de minikube (rien à faire s'il est déjà là)..."
if ! command -v minikube >/dev/null; then
    curl --fail --location --progress-bar --output "$atelier/minikube" \
        "https://github.com/kubernetes/minikube/releases/download/$VERSION_MINIKUBE/minikube-linux-amd64"
    echo "$EMPREINTE_MINIKUBE  $atelier/minikube" | sha256sum --check --quiet \
        || echouer "Le fichier téléchargé n'est pas celui de l'éditeur : rien n'a été installé."
    echo "Le mot de passe d'Ubuntu sert à installer minikube."
    sudo install -m 755 "$atelier/minikube" /usr/local/bin/minikube
fi
command -v kubectl >/dev/null || sudo ln -s "$(command -v minikube)" /usr/local/bin/kubectl

echo "2/6 Construction de l'image du site (quelques minutes)..."
BUILDX_NO_DEFAULT_ATTESTATIONS=1 docker build --build-arg VERSION="$VERSION" --tag "$IMAGE" .

echo "3/6 Arrêt de l'ancien site (il est gardé) et démarrage de Kubernetes..."
docker compose --profile essai stop
if ! minikube status >/dev/null 2>&1; then
    minikube start --driver=docker --container-runtime=containerd --cpus=2 --memory=3072 \
        --ports=80:30080 --ports=443:30443 --ports=127.0.0.1:8025:30025 \
        || echouer "Kubernetes n'a pas démarré. L'ancien site se relance avec : docker compose up -d"
fi
docker save "$IMAGE" | docker exec -i minikube ctr --namespace k8s.io images import - >/dev/null
docker exec minikube ctr --namespace k8s.io images ls -q | grep -xF "docker.io/library/$IMAGE" >/dev/null \
    || echouer "L'image du site n'est pas arrivée dans Kubernetes."

echo "4/6 Reprise des mots de passe, des comptes et des documents..."
k apply -f kubernetes/espace.yaml >/dev/null
dans wait --for=jsonpath='{.status.phase}'=Bound --timeout=180s pvc/vault pvc/base pvc/documents pvc/partage >/dev/null
appliquer configmap vault --from-file=docker/vault
appliquer configmap base --from-file=docker/init-mediconnect-user.sh
sed -e 's/resolver 127\.0\.0\.11 /resolver ${NGINX_LOCAL_RESOLVERS} /' \
    -e "s#http://app:8080#http://app.$ESPACE.svc.cluster.local:8080#" \
    docker/nginx/default.conf > "$atelier/default.conf.template"
appliquer configmap porte --from-file="$atelier/default.conf.template"
docker run --rm --user 0 --volume "$PWD/docker/certs:/de:ro" --entrypoint cat "$IMAGE" /de/key.pem > "$atelier/key.pem"
appliquer secret generic certificat --from-file=cert.pem=docker/certs/cert.pem --from-file="$atelier/key.pem"
for fichier in role_id secret_id; do
    docker run --rm --user 0 --volume mediconnect-_vault_acces:/de:ro --entrypoint cat "$IMAGE" "/de/$fichier" > "$atelier/$fichier"
done
appliquer secret generic vault-acces --from-file="$atelier/role_id" --from-file="$atelier/secret_id"
if ! dans get configmap donnees-reprises >/dev/null 2>&1; then
    reprendre mediconnect-_vault_data vault 100:1000
    reprendre mediconnect-_db_data base 999:999
    reprendre mediconnect-_uploads documents 33:33
    dans create configmap donnees-reprises >/dev/null
fi

echo "5/6 Démarrage de Vault (le premier téléchargement est long)..."
dans apply -f kubernetes/coffre.yaml >/dev/null
attendre 120 vault_repond || echouer "Vault ne répond pas. Son journal : kubectl logs -n mediconnect vault-0"
if ! vault_ouvert; then
    echo "Tapez la clé d'ouverture de Vault (elle ne s'affiche pas) :"
    dans exec --stdin --tty vault-0 -- vault operator unseal \
        || echouer "Cette clé n'ouvre pas Vault : relancez cette commande."
    vault_ouvert || echouer "Vault reste fermé : relancez cette commande."
fi

echo "6/6 Démarrage du site, en deux copies..."
sed -e "s|mediconnect:local|$IMAGE|g" -e "s|mediconnect\.com|$DOMAINE|g" kubernetes/site.yaml | dans apply -f - >/dev/null
dans apply -f kubernetes/reseau.yaml >/dev/null
for objet in statefulset/database deployment/site deployment/porte deployment/boite-essai; do
    if ! dans rollout status "$objet" --timeout=600s; then
        dans get pods
        echouer "Le site n'a pas démarré : envoyez-moi la liste ci-dessus."
    fi
done
curl --silent --show-error --fail --insecure --retry 10 --retry-delay 3 --retry-all-errors \
    --resolve "$DOMAINE:443:127.0.0.1" "https://$DOMAINE/health" >/dev/null \
    || echouer "Le site ne répond pas encore à https://$DOMAINE."
dans get pods
echo "✅ Site prêt sur Kubernetes : https://$DOMAINE"
