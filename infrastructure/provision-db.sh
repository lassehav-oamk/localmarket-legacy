#!/bin/sh
# Explicit local administration only. Existing or partial installations are preserved.
set -eu
PATH=/usr/sbin:/usr/bin:/sbin:/bin
export PATH
export LC_ALL=C
umask 077
fail() { printf '%s\n' "$1" >&2; exit 1; }
[ "$#" -eq 0 ] || fail 'No arguments are accepted.'
[ "$(id -u)" = 0 ] || fail 'Run as root, using sudo.'
if env | grep -iq '^PG[^=]*='; then fail 'PostgreSQL environment settings are not permitted.'; fi

# Only administrator-controlled files may supply privileged SQL.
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
    [ -f "$lock" ] && [ "$(stat -c %U "$lock")" = root ] || fail 'Unexpected lock file.'
fi
exec 9>"$lock"
flock -n 9 || fail 'Another provisioning operation is running.'
psql_admin() {
    db=$1; shift
    runuser -u postgres -- env -i PATH="$PATH" LC_ALL=C psql -X -w -h "$socket_dir" -p 5432 -U postgres -d "$db" -v ON_ERROR_STOP=1 "$@"
}
# Confirm that the HBA file describes the loaded rules before relying on its
# contents. Reject includes, maps and ambiguous timestamps instead of guessing.
hba=$(psql_admin postgres -Atqc 'SHOW hba_file') || fail 'Cannot locate PostgreSQL authentication configuration.'
hba=$(realpath "$hba") || fail 'Cannot resolve PostgreSQL authentication configuration.'
[ -f "$hba" ] || fail 'Authentication configuration is not a regular file.'
postgres_uid=$(id -u postgres)
path=$hba
while :; do
    owner=$(stat -c %u "$path") || fail 'Cannot inspect authentication path.'
    [ "$owner" = 0 ] || [ "$owner" = "$postgres_uid" ] || fail 'Authentication path has an untrusted owner.'
    [ -z "$(find "$path" -maxdepth 0 -perm /022 -print)" ] || fail 'Authentication path must not be group or world writable.'
    [ "$path" = / ] && break
    path=$(dirname "$path")
done
if grep -Eq '^[[:space:]]*include(_if_exists|_dir)?[[:space:]]' "$hba"; then
    fail 'Authentication include files require manual verification.'
fi
modified=$(stat -c %Y "$hba") || fail 'Cannot inspect authentication configuration timestamp.'
loaded=$(psql_admin postgres -Atqc 'SELECT floor(extract(epoch FROM pg_conf_load_time()))::bigint') || fail 'Cannot inspect loaded configuration timestamp.'
case "$modified:$loaded" in *[!0-9:]*|:*) fail 'Invalid authentication configuration timestamp.' ;; esac
[ "$modified" -lt "$loaded" ] || fail 'Authentication configuration may differ from loaded rules; inspect and reload it before setup.'
hba_safe=$(psql_admin postgres -Atqc "SELECT CASE WHEN NOT EXISTS (SELECT 1 FROM pg_hba_file_rules WHERE error IS NOT NULL OR (auth_method = 'peer' AND options IS NOT NULL) OR (type = 'local' AND auth_method NOT IN ('peer', 'scram-sha-256', 'reject')) OR (type LIKE 'host%' AND auth_method NOT IN ('scram-sha-256', 'reject'))) THEN 'yes' ELSE 'no' END") || fail 'Cannot inspect PostgreSQL authentication rules.'
[ "$hba_safe" = yes ] || fail 'Authentication errors, mapped peer rules or unsafe TCP rules require manual inspection.'
existing=$(psql_admin postgres -Atqc "SELECT (SELECT count(*) FROM pg_roles WHERE rolname IN ('localmarket_owner', 'www-data')) + (SELECT count(*) FROM pg_database WHERE datname = 'localmarket')") || fail 'Cannot inspect existing database objects.'
[ "$existing" = 0 ] || fail 'Existing or partial LocalMarket database objects require manual inspection; no changes made.'

# Create the web role without LOGIN, then probe the server's actual loaded
# rules from both OS accounts. No web login is possible until both probes pass.
psql_admin postgres <<'SQL'
CREATE ROLE localmarket_owner NOLOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS NOINHERIT;
CREATE ROLE "www-data" NOLOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS NOINHERIT;
CREATE DATABASE localmarket OWNER localmarket_owner ENCODING 'UTF8';
REVOKE ALL ON DATABASE localmarket FROM PUBLIC;
GRANT CONNECT ON DATABASE localmarket TO "www-data";
SQL
probe() {
    os_user=$1
    runuser -u "$os_user" -- env -i PATH="$PATH" LC_ALL=C psql -X -w -h "$socket_dir" -p 5432 -U www-data -d localmarket -c 'SELECT 1' 2>&1 || :
}
web_result=$(probe www-data)
other_result=$(probe postgres)
case "$web_result" in *'role "www-data" is not permitted to log in'*) ;; *) fail 'Local peer login could not be verified; role remains NOLOGIN. Inspect partial setup manually.' ;; esac
case "$other_result" in *'Peer authentication failed for user "www-data"'*) ;; *) fail 'A different OS user was not rejected by peer authentication; role remains NOLOGIN. Inspect partial setup manually.' ;; esac

psql_admin localmarket -c 'ALTER SCHEMA public OWNER TO localmarket_owner; REVOKE ALL ON SCHEMA public FROM PUBLIC; GRANT USAGE ON SCHEMA public TO "www-data";' -c 'SET ROLE localmarket_owner;' -f "$schema"
psql_admin localmarket <<'SQL'
GRANT SELECT ON cities, categories, users, listings, images, favorites, view_history TO "www-data";
GRANT INSERT, UPDATE ON users, listings, images, favorites, view_history TO "www-data";
GRANT DELETE ON favorites, images TO "www-data";
GRANT USAGE, SELECT ON SEQUENCE users_id_seq, listings_id_seq, images_id_seq, view_history_id_seq TO "www-data";
ALTER ROLE "www-data" LOGIN;
SQL
printf '%s\n' 'Local database provisioned. Verify application read and write as www-data.'
