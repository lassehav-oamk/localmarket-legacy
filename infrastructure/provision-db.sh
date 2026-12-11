#!/bin/sh
set -eu

PATH=/usr/sbin:/usr/bin:/sbin:/bin
export PATH
umask 077

fail() { printf '%s\n' "$1" >&2; exit 1; }
[ "$#" -eq 0 ] || fail 'No arguments are accepted.'
[ "$(id -un)" = postgres ] || fail 'Run as the postgres operating-system user.'
if env | grep -iq '^PG[^=]*='; then
    fail 'PostgreSQL environment settings are not permitted.'
fi

# Privileged SQL must come only from administrator-controlled paths.
script=$(realpath "$0") || fail 'Cannot resolve script path.'
schema=$(realpath "$(dirname "$script")/../database/schema.sql") || fail 'Cannot resolve schema path.'
for file in "$script" "$schema"; do
    [ -f "$file" ] && [ "$(stat -c %u "$file")" = 0 ] || fail 'Administrative files must be root-owned.'
    [ -z "$(find "$file" -maxdepth 0 -perm /022 -print)" ] || fail 'Administrative files must not be group or world writable.'
    dir=$(dirname "$file")
    while :; do
        [ "$(stat -c %u "$dir")" = 0 ] || fail 'Administrative directories must be root-owned.'
        [ -z "$(find "$dir" -maxdepth 0 -perm /022 -print)" ] || fail 'Administrative directories must not be group or world writable.'
        [ "$dir" = / ] && break
        dir=$(dirname "$dir")
    done
done

socket_dir=/var/run/postgresql
[ -d "$socket_dir" ] && [ "$(stat -c %U "$socket_dir")" = postgres ] || fail 'Unexpected socket directory.'
[ -z "$(find "$socket_dir" -maxdepth 0 -perm -002 -print)" ] || fail 'Socket directory must not be world writable.'
if [ -n "$(find "$socket_dir" -maxdepth 0 -perm -020 -print)" ]; then
    group_id=$(stat -c %g "$socket_dir")
    case " $(id -G www-data) " in *" $group_id "*) fail 'Web account can modify socket directory.' ;; esac
fi
lock=$socket_dir/.localmarket-provision.lock
[ ! -L "$lock" ] || fail 'Unsafe lock file.'
if [ -e "$lock" ]; then
    [ -f "$lock" ] && [ "$(stat -c %U "$lock")" = postgres ] || fail 'Unexpected lock file.'
fi
exec 9>"$lock"
flock -n 9 || fail 'Another provisioning operation is running.'

psql_admin() {
    db=$1
    shift
    env -i PATH="$PATH" psql -X -w -h "$socket_dir" -p 5432 -U postgres -d "$db" -v ON_ERROR_STOP=1 "$@"
}

# Verify the administrator-controlled HBA file cannot be changed by the web
# account. Included files are rejected because their ownership and reload
# ordering would otherwise require a separate validation protocol.
hba_file=$(psql_admin postgres -Atqc 'SHOW hba_file') || fail 'Cannot locate PostgreSQL authentication configuration.'
hba_file=$(realpath "$hba_file") || fail 'Cannot resolve authentication configuration.'
[ -f "$hba_file" ] && [ "$(stat -c %u "$hba_file")" = 0 ] || fail 'Authentication configuration must be root-owned.'
[ -z "$(find "$hba_file" -maxdepth 0 -perm /022 -print)" ] || fail 'Authentication configuration must not be group or world writable.'
dir=$(dirname "$hba_file")
while :; do
    [ "$(stat -c %u "$dir")" = 0 ] || fail 'Authentication directories must be root-owned.'
    [ -z "$(find "$dir" -maxdepth 0 -perm /022 -print)" ] || fail 'Authentication directories must not be group or world writable.'
    [ "$dir" = / ] && break
    dir=$(dirname "$dir")
done
if grep -Eq '^[[:space:]]*include(_if_exists|_dir)?[[:space:]]' "$hba_file"; then
    fail 'Authentication include files require manual verification.'
fi

# A file inspection cannot prove which HBA rules the running server has
# loaded. Reloading all configuration could also apply unrelated pending
# changes. Refuse all mutations until an independently reviewed active-rule
# verification protocol is available.
fail 'Active PostgreSQL peer authentication cannot be verified safely; no database or roles were changed.'

# Accept only the standard simple peer rule. Unfamiliar ordering, mappings,
# and parse errors require an administrator to inspect configuration.
hba_ok=$(psql_admin postgres -Atqc "SELECT CASE WHEN NOT EXISTS (SELECT 1 FROM pg_hba_file_rules WHERE error IS NOT NULL) AND EXISTS (SELECT 1 FROM (SELECT * FROM pg_hba_file_rules WHERE type = 'local' AND NOT (database = ARRAY['all'] AND user_name = ARRAY['postgres']) ORDER BY line_number LIMIT 1) r WHERE r.database = ARRAY['all'] AND r.user_name = ARRAY['all'] AND r.auth_method = 'peer' AND r.options IS NULL) THEN 'yes' ELSE 'no' END") || fail 'Cannot inspect local PostgreSQL authentication.'
[ "$hba_ok" = yes ] || fail 'Expected local peer authentication is not configured.'

existing=$(psql_admin postgres -Atqc "SELECT (SELECT count(*) FROM pg_roles WHERE rolname IN ('localmarket_owner', 'www-data')) + (SELECT count(*) FROM pg_database WHERE datname = 'localmarket')") || fail 'Cannot inspect existing database objects.'
[ "$existing" = 0 ] || fail 'Existing or partial LocalMarket database objects require manual inspection; no changes made.'

# These stages cannot share one transaction because CREATE DATABASE cannot run
# inside one. A failure leaves partial objects intact for manual recovery.
psql_admin postgres <<'SQL'
CREATE ROLE localmarket_owner NOLOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS NOINHERIT;
CREATE ROLE "www-data" LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS NOINHERIT;
CREATE DATABASE localmarket OWNER localmarket_owner ENCODING 'UTF8';
REVOKE ALL ON DATABASE localmarket FROM PUBLIC;
GRANT CONNECT ON DATABASE localmarket TO "www-data";
SQL

psql_admin localmarket -c 'ALTER SCHEMA public OWNER TO localmarket_owner; REVOKE ALL ON SCHEMA public FROM PUBLIC; GRANT USAGE ON SCHEMA public TO "www-data";' -c 'SET ROLE localmarket_owner;' -f "$schema"

psql_admin localmarket <<'SQL'
GRANT SELECT ON cities, categories, users, listings, images, favorites, view_history TO "www-data";
GRANT INSERT, UPDATE ON users, listings, images, favorites, view_history TO "www-data";
GRANT DELETE ON favorites, images TO "www-data";
GRANT USAGE, SELECT ON SEQUENCE users_id_seq, listings_id_seq, images_id_seq, view_history_id_seq TO "www-data";
SQL
printf '%s\n' 'Local database provisioned. Verify peer login and effective privileges independently.'
