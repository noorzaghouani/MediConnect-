vault {
  address = "http://vault:8200"
}

auto_auth {
  method {
    type        = "approle"
    max_backoff = "10s"

    config = {
      role_id_file_path                   = "/vault/acces/role_id"
      secret_id_file_path                 = "/vault/acces/secret_id"
      remove_secret_id_file_after_reading = false
    }
  }
}

template {
  destination          = "/run/secrets/app/app.json"
  perms                = "0444"
  error_on_missing_key = true
  contents             = <<EOT
{{ with secret "secret/data/mediconnect" }}{
  "APP_SECRET": {{ .Data.data.APP_SECRET | toJSON }},
  "APP_DB_PASSWORD": {{ .Data.data.APP_DB_PASSWORD | toJSON }},
  "MAILER_DSN": {{ .Data.data.MAILER_DSN | toJSON }},
  "EMAIL_EXPEDITEUR": {{ .Data.data.EMAIL_EXPEDITEUR | toJSON }}
}{{ end }}
EOT
}

template {
  destination          = "/run/secrets/base/APP_DB_PASSWORD"
  perms                = "0444"
  error_on_missing_key = true
  contents             = "{{ with secret \"secret/data/mediconnect\" }}{{ .Data.data.APP_DB_PASSWORD }}{{ end }}"
}

template {
  destination          = "/run/secrets/base/MYSQL_ROOT_PASSWORD"
  perms                = "0444"
  error_on_missing_key = true
  contents             = "{{ with secret \"secret/data/mediconnect\" }}{{ .Data.data.MYSQL_ROOT_PASSWORD }}{{ end }}"
}
