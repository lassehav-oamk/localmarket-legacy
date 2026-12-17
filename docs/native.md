# LocalMarket yhdellä palvelimella

Ohje koskee uutta ARM64-palvelinta, jossa on Ubuntu 24.04 LTS ja joka on
varattu vain tälle sovellukselle. Apache palvelee HTTPS-pyynnöt suoraan. PostgreSQL ja PHP
toimivat samalla koneella ilman Dockeria. Tee asennus vain omistajan luvalla.
Käytä Bashia luotettavan, puretun julkaisun juuressa. Keskeytä virheeseen.

## Ennen asennusta

- Tarkista `dpkg --print-architecture` (arm64), `df -h /var`, `findmnt -T /var/lib`
  ja `swapon --show`. Varaa pysyvältä levyltä tilaa myös tietokannan kasvulle,
  kuville ja varmistuksille. Älä käytä tilapäislevyä tai muuta swap-asetuksia.
- Estä ulkoa tulevat yhteydet sekä palveluntarjoajan että koneen palomuurissa
  oletuksena. Salli ensin SSH ylläpidon osoitteista oikeaan hallintaporttiin.
  Varmista varayhteys ja kokeile toisella SSH-istunnolla ennen kuin suljet
  nykyisen. Tarkista myös IPv6. Pidä portit 80 ja 5432 kiinni. Avaa TCP 443
  vasta tarkistusten jälkeen sovituille käyttäjille. Tarkista säännöt komennolla
  `sudo ufw status verbose`. Katso [Ubuntun palomuuriohje](https://ubuntu.com/server/docs/how-to/security/firewalls/).
- Varaa palvelimelle DNS-nimi ja sille kelvollinen varmenne. Sijoita ketju
  tiedostoon `/etc/localmarket/fullchain.pem` ja yksityinen avain tiedostoon
  `/etc/localmarket/privkey.pem`. Hakemiston omistaja on root ja oikeudet 0700,
  avaimen omistaja root ja oikeudet 0600. Pidä avain poissa Gitistä ja
  verkkohakemistosta. Järjestä uusinta ja Apachen uudelleenlataus.

## Ohjelmat ja asetukset

Korvaa esimerkkiosoite omalla nimelläsi. Asetukset voi asentaa uudelleen
samalle julkaisulle. Käytä uutta puhdasta julkaisuhakemistoa version vaihtuessa,
jotta poistuneita PHP-tiedostoja ei jää verkkoon.

```bash
site=market.example.invalid
sudo apt update
sudo apt install apache2 libapache2-mod-php8.3 php8.3-cli php8.3-pgsql php8.3-gd php8.3-mbstring postgresql-16 curl ca-certificates
sudo systemctl stop apache2
sudo install -d -m 0755 /var/www/localmarket /opt/localmarket/{database,infrastructure}
sudo cp -R public src /var/www/localmarket/
sudo chown -R root:root /var/www/localmarket
sudo chmod -R u=rwX,go=rX /var/www/localmarket
sudo install -m 0644 database/{schema.sql,seed.php} /opt/localmarket/database/
sudo install -m 0755 infrastructure/provision-db.sh /opt/localmarket/infrastructure/
sudo install -d -m 0700 -o www-data -g www-data /var/lib/localmarket/{uploads,sessions}

sudo install -m 0644 infrastructure/native/postgresql.conf /etc/postgresql/16/main/conf.d/localmarket.conf
sudo install -m 0644 infrastructure/native/php.ini /etc/php/8.3/apache2/conf.d/99-localmarket.ini
sudo a2dissite 000-default default-ssl
sudo a2disconf other-vhosts-access-log
sudo a2dismod status
sudo a2enmod ssl env php8.3
printf 'Listen 443\n' | sudo tee /etc/apache2/ports.conf
sed "s/market.example.invalid/$site/" infrastructure/native/localmarket.conf | sudo tee /etc/apache2/sites-available/localmarket.conf
sudo a2ensite localmarket
sudo apache2ctl configtest
sudo apache2ctl -S
sudo apache2ctl -M | grep -E 'mpm_prefork|php_module|ssl_module'
sudo systemctl enable postgresql apache2
sudo systemctl restart postgresql@16-main
sudo -u postgres psql -X -c 'SHOW listen_addresses' -c 'SHOW data_directory'
```

Tarkista, että käytössä on vain sovelluksen HTTPS-sivusto, kaikki kolme
moduulia ja tietokannan kuunteluosoite `127.0.0.1`. PostgreSQL:n datahakemiston
ja `/var/lib/localmarket`-hakemiston pitää olla pysyvällä levyllä.
Älä aseta palvelulle `PG*`-ympäristömuuttujia tai `LOCALMARKET_DIAGNOSTICS`-valintaa.
Vain `public/` on verkossa. Älä kopioi sinne lokitiedostoja, työkaluja tai varmistuksia.

## Tietokannan ensimmäinen käyttöönotto

Tarkista, että PostgreSQL:n paikallisyhteyksissä käytetään `peer`-tunnistusta.
Alustusskripti odottaa palvelimelta englanninkielisiä virheilmoituksia.
Aja seuraava komento **vain kerran** tyhjällä palvelimella.

```bash
sudo /opt/localmarket/infrastructure/provision-db.sh
```

Komento luo tietokannan `localmarket`, kirjautumattoman omistajaroolin
`localmarket_owner` ja rajatun sovellusroolin `www-data`. Sovellus käyttää
paikallista Unix-pistoketta ilman tietokantasalasanaa. Jos rooleja tai kanta
on jo olemassa, komento pysähtyy. Selvitä mahdollinen keskeneräinen asennus
ennen jatkamista. Älä alusta olemassa olevaa kantaa uudelleen.

Valitse **joko** palautus alla **tai** seuraava esimerkkiaineisto tyhjään kantaan.

```bash
set -o pipefail
php /opt/localmarket/database/seed.php 42 small 2026-01-01T00:00:00Z |
  sudo -u postgres psql -X -v ON_ERROR_STOP=1 -d localmarket -c 'SET ROLE localmarket_owner' -f -
```

Apachen asetuksessa `SetEnv LOCALMARKET_REGISTRATION closed` piilottaa
**Luo tili** -linkin kirjautumissivulta. Saman tiedoston `<Files "register.php">`
estää pääsyn sekä lomakkeeseen että sen käsittelijään myös suoraan osoitteella.
Pidä molemmat asetukset käytössä, ellei omistaja hyväksy rekisteröitymisen avaamista.

Esimerkkitileillä ei ole toimivia salasanoja. Ylläpitäjä voi lisätä oman
kokeilutilin kerran seuraavalla komennolla. Käytä yksilöllistä 12–128 merkin
salasanaa. Salasana ei tule komentoriville tai komentohistoriaan.

```bash
sudo -v
read -rs -p 'Uusi salasana: ' password
printf '\n'
printf '%s' "$password" | sudo -u www-data php -r '
require "/var/www/localmarket/src/auth/primitives.php";
require "/var/www/localmarket/src/db.php";
$hash = auth_hash_password(stream_get_contents(STDIN));
$sql = "INSERT INTO users (display_name,email,password_hash,created_at) VALUES (?,?,?,now())";
localmarket_db()->prepare($sql)->execute(["Kokeilija","demo@example.invalid",$hash]);'
unset password
```

## Tarkistus ja uudelleenkäynnistys

```bash
sudo systemctl start apache2
sudo systemctl is-active postgresql@16-main apache2
sudo ss -ltn
curl --resolve "$site:443:127.0.0.1" -fsS "https://$site/health.php"
curl --resolve "$site:443:127.0.0.1" -sS -o /dev/null -w '%{http_code}\n' "https://$site/register.php"
curl --resolve "$site:443:127.0.0.1" -sS -o /dev/null -w '%{http_code}\n' -d '' "https://$site/actions/register.php"
```

Odotetut vastaukset ovat `{"ok":true}`, 403 ja 403. Tarkista palomuurit
ennen HTTPS-liikenteen sallimista. Varmista ulkopuolelta, että varmenne
kelpaa ja `/health.php` palauttaa 403. Kirjaudu kokeilutilillä, julkaise
ilmoitus ja lisää kuva. Käynnistä palvelut uudelleen huoltokatkolla
komennolla `sudo systemctl restart postgresql@16-main apache2`. Kirjaudu
uudelleen ja tarkista, että sama ilmoitus ja sen kuva avautuvat edelleen.

## Varmistus ja palautus

Keskeytä kaikki kirjoitukset varmistuksen ajaksi. Kirjaa alempana olevan
SQL-tarkistuksen tulokset ennen Apachen käynnistämistä. Käytä luotettua
ylläpitotiliä ja levyä, jolle vain ylläpito pääsee. Säilytä käytetty julkaisu
ja sen `database/schema.sql`. Valitse `--data-only` jo varmistusvaiheessa,
jotta PostgreSQL järjestää taulujen tiedot viiteavainten mukaiseen latausjärjestykseen.
Varmistus sisältää käyttäjätietoja ja salasanatiivisteitä.
Pidä se salattuna ja erillään lähdekoodista. Älä jaa sitä esimerkkiaineistona.

```bash
umask 077
backup=$(mktemp -d "$HOME/localmarket.XXXXXXXX")
sudo systemctl stop apache2
sudo -u postgres pg_dump -Fc --data-only --schema=public --no-owner --no-acl localmarket > "$backup/localmarket.dump"
sudo -u www-data tar -C /var/lib/localmarket/uploads -cf - . > "$backup/uploads.tar"
# Record the row counts below before resuming writes.
sudo systemctl start apache2
pg_restore --list "$backup/localmarket.dump" > /dev/null
tar -tf "$backup/uploads.tar" > /dev/null
```

Jos varmistus epäonnistuu, varmista että Apache käynnistyy uudelleen.
Siirrä ehjä pari suojatusti toiselle pysyvälle levylle ja kokeile palautusta.
Istuntoja ei varmisteta. Esimerkkikuvat kuuluvat julkaisuun.

Palauta vain oma luotettu varmistus **uudelle erilliselle palvelimelle**.
Asenna sama julkaisu ja luo tyhjä kanta yllä olevalla alustuksella.
Älä lataa esimerkkiaineistoa tai lisää tiliä ennen palautusta. Varmista, että
Apache on pysäytetty ja `uploads` tyhjä. Aseta `backup` osoittamaan varmistuksen
hakemistoon. Palauta vain data ja sekvenssien arvot, jotta alustuksen
oikeudet ja viiteavaimet säilyvät.

```bash
sudo -u postgres pg_restore --data-only --single-transaction --no-owner --no-acl \
  --role=localmarket_owner -d localmarket < "$backup/localmarket.dump"
sudo -u www-data tar --no-same-owner --keep-old-files -C /var/lib/localmarket/uploads -xf - < "$backup/uploads.tar"
```

Vertaa alla olevia määriä alkuperäiseen kantaan huoltokatkon ajalta. Varmista,
että viimeinen tulos on nolla. Jos palautus keskeytyy tai tiedot eivät täsmää,
pidä uusi sivusto suljettuna. Säilytä alkuperäinen palvelin ja varmistus.

```bash
sudo -u www-data psql -X -v ON_ERROR_STOP=1 -d localmarket <<'SQL'
SELECT (SELECT count(*) FROM cities) AS cities, (SELECT count(*) FROM categories) AS categories,
       (SELECT count(*) FROM users) AS users, (SELECT count(*) FROM listings) AS listings,
       (SELECT count(*) FROM images) AS images, (SELECT count(*) FROM favorites) AS favorites,
       (SELECT count(*) FROM view_history) AS views;
SELECT count(*) FROM images i LEFT JOIN listings l ON l.id = i.listing_id WHERE l.id IS NULL;
SQL
```

Toista palveluiden tarkistus. Varmista kirjautuminen aiemmalla kokeilutilillä
ja tarkista vanhan ilmoituksen kuva sekä suosikit ennen käyttöönottoa.
Lisätietoja on PostgreSQL:n [varmistusohjeessa](https://www.postgresql.org/docs/16/app-pgdump.html)
ja [palautusohjeessa](https://www.postgresql.org/docs/16/app-pgrestore.html).
