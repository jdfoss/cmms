#!/bin/sh
set -eu
psql -v ON_ERROR_STOP=1 -U postgres -v pass="$DB_PASSWORD" <<'SQL'
CREATE ROLE jdoss LOGIN PASSWORD :'pass';
CREATE DATABASE jdoss OWNER jdoss;
SQL
