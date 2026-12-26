#!/bin/sh
# Rôle applicatif soumis à la Row Level Security, créé au premier démarrage.
set -e
psql -v ON_ERROR_STOP=1 --username "$POSTGRES_USER" --dbname "$POSTGRES_DB" -v pw="$DB_APP_PASSWORD" <<'SQL'
CREATE ROLE techcare_app LOGIN PASSWORD :'pw' NOSUPERUSER NOBYPASSRLS;
SQL
