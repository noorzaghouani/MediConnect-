#!/bin/sh
set -eu
umask 077

hasard() {
    head -c 32 /dev/urandom | od -An -v -tx1 | tr -d ' \n'
}

insister() {
    for essai in $(seq 30); do
        "$@" >/dev/null 2>&1 && return
        sleep 1
    done
    "$@" >/dev/null
}

echo
echo "Vault va garder les mots de passe du site."
while :; do
    read -rsp "Choisissez un mot de passe pour Vault (12 caractères au moins) : " motdepasse
    echo
    read -rsp "Encore une fois : " confirmation
    echo
    if [ "${#motdepasse}" -lt 12 ]; then
        echo "Il est trop court."
    elif [ "$motdepasse" != "$confirmation" ]; then
        echo "Les deux saisies sont différentes."
    else
        break
    fi
done

read -rp "Service d'email (MAILER_DSN), ou Entrée pour la boîte d'essai : " courrier
expediteur=nepasrepondre@mediconnect.test
if [ -n "$courrier" ]; then
    read -rp "Adresse qui envoie les emails : " expediteur
fi

echo "Préparation de Vault..."
reponse="$(vault operator init -key-shares=1 -key-threshold=1)"
cle="$(printf '%s\n' "$reponse" | sed -n 's/^Unseal Key 1: *//p')"
VAULT_TOKEN="$(printf '%s\n' "$reponse" | sed -n 's/^Initial Root Token: *//p')"
export VAULT_TOKEN
if [ -z "$cle" ] || [ -z "$VAULT_TOKEN" ]; then
    echo "La réponse de Vault n'a pas la forme attendue." >&2
    exit 1
fi

vault operator unseal "$cle" >/dev/null
insister vault token lookup
vault audit enable file file_path=stdout >/dev/null

vault secrets enable -path=secret -version=2 kv >/dev/null
insister vault kv put -mount=secret mediconnect \
    APP_SECRET="$(hasard)" \
    APP_DB_PASSWORD="$(hasard)" \
    MYSQL_ROOT_PASSWORD="$(hasard)" \
    MAILER_DSN="${courrier:-smtp://boite-essai:1025}" \
    EMAIL_EXPEDITEUR="$expediteur"

vault policy write lecture /vault/config/lecture.hcl >/dev/null
vault auth enable approle >/dev/null
vault write auth/approle/role/mediconnect token_policies=lecture token_ttl=1h token_max_ttl=24h >/dev/null
vault read -field=role_id auth/approle/role/mediconnect/role-id > /vault/logs/role_id
vault write -f -field=secret_id auth/approle/role/mediconnect/secret-id > /vault/logs/secret_id

vault policy write administration /vault/config/administration.hcl >/dev/null
vault auth enable userpass >/dev/null
printf '%s' "$motdepasse" | vault write auth/userpass/users/admin password=- token_policies=administration token_ttl=15m >/dev/null
vault token revoke -self >/dev/null

while :; do
    echo
    echo "Clé d'ouverture de Vault :"
    echo
    echo "    $cle"
    echo
    echo "Notez-la dans un endroit sûr : elle ne sera plus jamais affichée, et elle"
    echo "sera demandée après chaque redémarrage de la machine. Ne l'envoyez à personne."
    read -rp "Recopiez-la ici pour vérifier : " copie
    printf '\033[H\033[2J\033[3J'
    if [ "$copie" = "$cle" ]; then
        break
    fi
    echo "Ce n'est pas la même clé."
done
echo "Vault est prêt."
