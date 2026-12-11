#!/bin/sh
set -eu

# Refuse to start with an uninitialized or inaccessible persistent database.
test -s /var/lib/postgresql/16/main/PG_VERSION
runuser -u postgres -- test -w /var/lib/postgresql/16/main
runuser -u www-data -- test -w /var/lib/localmarket/uploads
runuser -u www-data -- test -w /var/lib/localmarket/sessions
exec /usr/bin/supervisord -c /etc/supervisor/conf.d/localmarket.conf
