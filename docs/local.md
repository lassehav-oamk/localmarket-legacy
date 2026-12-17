# Paikalliset komennot ja varmuuskopiointi

Suorita komennot sovelluksen juuresta yksi kerrallaan. Tarvitset GNU Maken,
sh-komentotulkin ja paikallisen Dockerin, jossa on Compose v2 tai uudempi
ja Linux-kontit. Windowsissa käytä Git Bashia ja varmista, että `make`
löytyy hakupolusta. Valitse paikallinen Docker-konteksti ja poista
mahdollinen `DOCKER_HOST`-asetus.

## Ensimmäinen käynnistys

Valitse uusi projektinimi ja vapaa portti. Säilytä molemmat asetukset
myöhempiä komentoja varten.

```sh
export LOCALMARKET_PROJECT=localmarket-local
export LOCALMARKET_PORT=8080
make build
make up
make provision
make seed-small
make test
```

`make up` odottaa palvelun käynnistymistä. `make provision` luo roolit ja
tietokannan kerran. Jos alustus keskeytyy, tarkista tilanne ennen jatkamista.
`make test` tarkistaa HTTP-palvelun ja laskee ilmoitukset sovelluksen
tietokantaroolilla. Avaa <http://127.0.0.1:8080/index.php> valitsemallasi portilla.
`make down` poistaa projektin kontin ja verkon. Nimetyt taltiot säilyvät.
Jatka samalla projektinimellä komennolla `make up`.

Valitse tyhjään tietokantaan yksi [esimerkkiaineisto](../database/README.md).
Kaikki komennot käyttävät siementä 42 ja ajanhetkeä `2026-01-01T00:00:00Z`.

| Komento | Ilmoituksia | Katseluita |
|---|---:|---:|
| `make seed-small` | 500 | 5 000 |
| `make seed-medium` | 20 000 | 200 000 |
| `make seed-large` | 200 000 | 5 000 000 |

Tarkista ennen ison aineiston luontia levytila ja varaa aikaa myös
varmuuskopioinnille ja palautukselle. Esimerkkitilien kirjautuminen on
estetty. Luo oma kokeilutili keksityillä tiedoilla.

## Testitietojen tyhjentäminen

Valitse vain hävitettävälle ympäristölle nimi, joka alkaa merkkijonolla
`localmarket-test-` ja jossa on sen jälkeen yksilöllinen tunniste.
`make provision` merkitsee uuden testitietokannan kyseiselle projektille.

Sulje selaimet ja keskeytä muu käyttö. **`make reset-test` tyhjentää kaikki
seitsemän sovellustaulua ja aloittaa numeroinnin alusta.** Se vaatii
projektin nimeä vastaavan merkinnän tietokannassa. Komento säilyttää
ladatut tiedostot, istunnot ja taltiot. Jos istuntotiedostoja on jo
syntynyt, komento kieltäytyy tyhjennyksestä. Käytä silloin uutta projektia.
Tyhjennyksen jälkeen voit valita uuden esimerkkiaineiston.

## Varmuuskopio ja tarkistus

Keskeytä kaikki kirjoitukset molempien tiedostojen viennin ajaksi.
Varmista, että `runtime/` on yksityinen paikallinen hakemisto.
Siirrä aikaisempi kopio talteen ennen uutta vientiä.

```sh
make export-db
make verify-restore
```

Vienti korvaa tiedostot `runtime/localmarket.dump` (PostgreSQL 16,
vain public-skeeman tiedot) ja `runtime/uploads.tar` (ladatut kuvat).
Säilytä molemmat sekä saman sovellusversion `database/schema.sql`
yhdessä suojatussa paikassa projektin ulkopuolella.
Roolit, testimerkintä ja istunnot jäävät pois. Esimerkkikuvat sisältyvät
sovellukseen. Kopio voi sisältää tilitietoja ja salasanojen tiivisteitä.
Jaa vain puhtaasta esimerkkiaineistosta uudessa projektissa ennen käyttöä
tehtyjä kopioita. Älä lisää varmuuskopioita versionhallintaan.

Palauta vain itse tuottamiasi luotettavia kopioita. Palautustarkistus luo
konttiin väliaikaisen tietokannan, luo taulut kontin `database/schema.sql`
-tiedostosta ja palauttaa tiedot viiteavainten ollessa käytössä. Se tulostaa
rivimäärät ja tarkistaa ladattujen kuvien kolmen version olemassaolon
erillisessä hakemistossa. Vertaa määriä alkuperäiseen aineistoon.
Tarkistuksen lopuksi väliaikainen kanta ja hakemisto poistetaan.

## Käyttöönotto varmuuskopiosta

Säilytä alkuperäinen projekti. Käytä samaa sovellusversiota ja valitse
kokonaan uusi projektinimi ja portti. Suorita `make build`, `make up` ja
`make provision`. Jätä taulut ja kuvataltion sisältö tyhjiksi.
Sijoita tarkistettu tiedostopari yllä mainittuihin polkuihin ja pidä
projekti pois muusta käytöstä palautuksen ajan. Suorita seuraavat
komennot järjestyksessä ja keskeytä virheen sattuessa.

```sh
export MSYS_NO_PATHCONV=1
docker compose -p "$LOCALMARKET_PROJECT" -f infrastructure/compose.yaml exec -T --user postgres app \
    pg_restore --data-only --single-transaction --no-owner --no-acl --role=localmarket_owner -d localmarket < runtime/localmarket.dump
docker compose -p "$LOCALMARKET_PROJECT" -f infrastructure/compose.yaml exec -T --user www-data app \
    tar -xf - -C /var/lib/localmarket/uploads < runtime/uploads.tar
make test
```

Vertaa ilmoitusten määrää tarkistuksen tulokseen. Kokeile kirjautua omaan
kokeilutiliisi, jos sellainen oli kopiossa. Avaa talletettu ilmoitus ja
tarkista myös sen kuvat.
