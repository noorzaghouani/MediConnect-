#!/bin/bash
set -eo pipefail

secret() {
    cat "/run/secrets/base/$1"
}

mariadb -u root -p"$(secret MYSQL_ROOT_PASSWORD)" <<-EOSQL
    CREATE USER IF NOT EXISTS 'mediconnect_app'@'%' IDENTIFIED BY '$(secret APP_DB_PASSWORD)';
    GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES ON mediconnect.* TO 'mediconnect_app'@'%';
EOSQL
