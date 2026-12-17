#!/bin/sh
# Run inside the container with a restored scratch database and a trusted tar on stdin.
set -eu
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
mkdir "$tmp/uploads"
tar -xf - -C "$tmp/uploads"
psql -X -v ON_ERROR_STOP=1 -d "$1" -c '
    SELECT (SELECT count(*) FROM cities) AS cities,
                   (SELECT count(*) FROM categories) AS categories,
                   (SELECT count(*) FROM users) AS users,
                   (SELECT count(*) FROM listings) AS listings,
                   (SELECT count(*) FROM images) AS images,
                   (SELECT count(*) FROM favorites) AS favorites,
                   (SELECT count(*) FROM view_history) AS views'

# The bundled sample pictures ship with the application.
psql -XAt -v ON_ERROR_STOP=1 -d "$1" -c "SELECT relative_key FROM images
    WHERE relative_key NOT LIKE 'assets/sample-images/%'" > "$tmp/keys"
while IFS= read -r key; do
    case "$key" in *[!0-9a-f]*) exit 1 ;; esac
    test "${#key}" = 32
    for size in 200 800 1920; do
        test -s "$tmp/uploads/$key/$size.jpg" || { echo 'Missing uploaded image.' >&2; exit 1; }
    done
done < "$tmp/keys"
