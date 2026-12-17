#!/bin/sh
set -eu
umask 077
export MSYS_NO_PATHCONV=1
fail() { echo "$1" >&2; exit 1; }

project=${LOCALMARKET_PROJECT:?Set LOCALMARKET_PROJECT}
port=${LOCALMARKET_PORT:?Set LOCALMARKET_PORT}
case "$project" in [!a-z0-9]*|*[!a-z0-9_-]*) fail 'Invalid local project name.' ;; esac
if [ "$1" = reset-test ]; then
    case "$project" in localmarket-test-?*) ;; *) fail 'Only disposable test projects can be reset.' ;; esac
fi
case "$port" in *[!0-9]*) fail 'Invalid local port.' ;; esac
[ "${COMPOSE_PROJECT_NAME:-$project}" = "$project" ] || fail 'Conflicting project names.'
[ -z "${DOCKER_HOST:-}" ] || fail 'Use a local Docker context without DOCKER_HOST.'
endpoint=$(docker context inspect --format '{{.Endpoints.docker.Host}}')
case "$endpoint" in
    unix:///*|npipe:////./pipe/docker_engine|npipe:////./pipe/dockerDesktopLinuxEngine) ;;
    *) fail 'A local Docker socket is required.' ;;
esac
compose() { docker compose -p "$project" -f infrastructure/compose.yaml "$@"; }
case "$1" in
    build) compose build app; exit ;;
    up) compose up -d --wait --wait-timeout 90 app; exit ;;
    down) compose down; exit ;;
esac

container=$(compose ps -q app)
[ -n "$container" ] || fail 'Start the application first.'
label=$(docker inspect -f '{{index .Config.Labels "com.docker.compose.project"}}' "$container")
[ "$label" = "$project" ] || fail 'Wrong Compose project.'
pg() { docker exec -i --user postgres "$container" "$@"; }
sql() { pg psql -X -v ON_ERROR_STOP=1 -d localmarket "$@"; }

case "$1" in
    provision)
        docker exec --user root "$container" /opt/localmarket/infrastructure/provision-db.sh
        case "$project" in
            localmarket-test-?*) sql <<SQL
BEGIN;
CREATE SCHEMA localmarket_test;
CREATE TABLE localmarket_test.marker(project text NOT NULL);
INSERT INTO localmarket_test.marker VALUES ('$project');
COMMIT;
SQL
            ;;
        esac
        ;;
    test)
        docker exec "$container" curl -fsS --max-time 5 http://127.0.0.1/health.php
        docker exec --user www-data "$container" psql -X -d localmarket -c 'SELECT count(*) FROM listings'
        ;;
    seed-small|seed-medium|seed-large)
        pg bash -eo pipefail -c '
            php /opt/localmarket/database/seed.php 42 "$1" 2026-01-01T00:00:00Z |
                psql -Xq -v ON_ERROR_STOP=1 -d localmarket
        ' seed "${1#seed-}"
        ;;
    reset-test)
        session=$(docker exec "$container" find /var/lib/localmarket/sessions -name 'sess_*' -print -quit)
        [ -z "$session" ] || fail 'Existing sessions. Use a new disposable project.'
        sql <<SQL
BEGIN;
LOCK TABLE localmarket_test.marker IN ACCESS EXCLUSIVE MODE;
DO \$\$
BEGIN
    IF current_database() <> 'localmarket'
       OR (SELECT relowner FROM pg_class WHERE oid = 'localmarket_test.marker'::regclass) <> 'postgres'::regrole
       OR ARRAY(SELECT project FROM localmarket_test.marker) IS DISTINCT FROM ARRAY['$project']
    THEN RAISE EXCEPTION 'Test database marker mismatch';
    END IF;
END;
\$\$;
TRUNCATE public.view_history, public.favorites, public.images, public.listings,
         public.users, public.categories, public.cities RESTART IDENTITY;
COMMIT;
SQL
        ;;
    export-db)
        mkdir -p runtime
        stage=$(mktemp -d runtime/export.XXXXXXXX)
        # A data-only dump orders tables for a restore with foreign keys enabled.
        pg pg_dump --data-only --format=custom --schema=public --no-owner --no-acl localmarket > "$stage/localmarket.dump"
        docker exec --user www-data "$container" tar -C /var/lib/localmarket/uploads -cf - . > "$stage/uploads.tar"
        mv "$stage/localmarket.dump" "$stage/uploads.tar" runtime/
        rmdir "$stage"
        ;;
    verify-restore)
        verify=$(cat infrastructure/verify-restore.sh)
        scratch=localmarket_verify_$$
        pg createdb -T template0 -O localmarket_owner "$scratch"
        trap 'pg dropdb "$scratch"' EXIT
        pg psql -X -v ON_ERROR_STOP=1 -d "$scratch" -c 'SET ROLE localmarket_owner' -f /opt/localmarket/database/schema.sql
        pg pg_restore --data-only --single-transaction --no-owner --no-acl --role=localmarket_owner -d "$scratch" < runtime/localmarket.dump
        pg sh -c "$verify" verify "$scratch" < runtime/uploads.tar
        ;;
    *) fail 'Unknown command.' ;;
esac
