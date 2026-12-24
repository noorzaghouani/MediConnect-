#!/bin/sh
set -eu

nom="${1:?nom du secret à changer, par exemple MAILER_DSN}"

read -rsp "Mot de passe de Vault : " motdepasse
echo
VAULT_TOKEN="$(printf '%s' "$motdepasse" | vault write -field=token auth/userpass/login/admin password=-)"
export VAULT_TOKEN

read -rsp "Nouvelle valeur de $nom : " valeur
echo
printf '%s' "$valeur" | vault kv patch -mount=secret mediconnect "$nom"=- >/dev/null
echo "C'est enregistré. Le site utilisera cette valeur dans moins de 5 minutes."
