# Seed data

In the development container, initialize the database once with the following explicit administrative command, replacing the container name with the one shown by `docker compose ps`:

```sh
docker exec --user root CONTAINER /opt/localmarket/infrastructure/provision-db.sh
```

The script requires local peer authentication for the application account. It refuses to modify an existing or partially initialized LocalMarket database. If setup is interrupted, inspect the existing roles and database before attempting recovery.

`seed.php` writes PostgreSQL SQL to standard output. It does not connect to a database. Run it explicitly against an empty, already provisioned local database, using an administrator account able to insert and update sequences. For example, on the host running PostgreSQL:

```sh
php database/seed.php 42 small 2026-01-01T00:00:00Z > /tmp/localmarket-seed.sql
sudo -u postgres psql -X -v ON_ERROR_STOP=1 -h /var/run/postgresql -d localmarket -f /tmp/localmarket-seed.sql
```

Choose a safe temporary location and remove the generated file when no longer needed. Inspect the target before running the command. The SQL locks the application tables and refuses to seed if any contain data. It runs in a transaction; it never resets existing data. The generator requires an integer seed, a profile and a UTC reference time in the format shown above. The accounts use synthetic `.invalid` addresses and disabled password hashes; they cannot be used to sign in.

| Profile | Users | Listings | Favorites | Views |
| --- | ---: | ---: | ---: | ---: |
| small | 100 | 500 | 1,000 | 5,000 |
| medium | 5,000 | 20,000 | 20,000 | 200,000 |
| large | 50,000 | 200,000 | 500,000 | 5,000,000 |

The first four listings are a stable fixture: users 1 and 2 own alternating listings, listing 2 is sold, listing 3 is withdrawn, and listings 1 and 4 have matching category, city, price, condition and date. All other listings are active. Views concentrate on a subset of users and listings. These profile sizes are data-generation choices, not capacity measurements. The first ten listings have image metadata pointing to the ten files in `public/assets/sample-images/`; their keys are relative to `public/`. The sample image helper can reuse those files for other listings when the listing pages are implemented.
