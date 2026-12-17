# LocalMarket

Paikallinen käytettyjen tavaroiden markkinapaikka. Sovellus on vielä kehitysvaiheessa.

Voit käyttää alla olevia Docker Compose -komentoja tai seurata [Make-ohjetta](docs/local.md), joka kattaa myös esimerkkiaineistot, varmuuskopioinnin ja palautuksen. Aloita tyhjällä tietokannalla ja tee alustus vain kerran.

[Ubuntu-palvelimen asennusohje](docs/native.md) käsittelee HTTPS-asetukset, tietojen säilytyksen ja palautuksen. Yhteisellä palvelimella rekisteröityminen on oletuksena suljettu.

## Paikallinen käynnistys

Tarvitset Dockerin, joka käyttää Linux-kontteja, sekä Docker Compose -lisäosan. Kuvan ensimmäinen rakentaminen tarvitsee verkkoyhteyden pakettien lataamiseen. Suorita seuraavat komennot tämän hakemiston juuresta. Valitse yksilöllinen projektinimi ja vapaa paikallinen portti, jos esimerkin arvot ovat jo käytössä.

PowerShell:

```powershell
$env:LOCALMARKET_PROJECT = 'localmarket-local'
$env:LOCALMARKET_PORT = '8080'
docker compose -f infrastructure/compose.yaml up --build -d
docker compose -f infrastructure/compose.yaml ps
```

Linux- tai macOS-komentorivi:

```sh
export LOCALMARKET_PROJECT=localmarket-local
export LOCALMARKET_PORT=8080
docker compose -f infrastructure/compose.yaml up --build -d
docker compose -f infrastructure/compose.yaml ps
```

Kontin terveystarkistuksen pitäisi näyttää tilaksi `healthy`. Tarkista myös osoite <http://127.0.0.1:8080/health.php>; sen vastaus on `{"ok":true}`. Jos valitsit toisen portin, käytä sitä osoitteessa. Palvelin kuuntelee vain paikallisessa osoitteessa. Apache, PHP ja PostgreSQL toimivat samassa kontissa, jolle on asetettu kahden suorittimen ja 768 MiB:n muistiraja.

## Tietokanta ja ilmoitukset

Alusta uuden paikallisen ympäristön tietokanta kerran, kun kontti on käynnissä ja terveystarkistus on onnistunut.

```sh
docker compose -f infrastructure/compose.yaml exec --user root app /opt/localmarket/infrastructure/provision-db.sh
```

Lataa esimerkkitiedot heti alustuksen jälkeen ennen ensimmäisen käyttäjätilin luomista. Komento toimii vain tyhjässä tietokannassa. Se lisää myös ilmoitusten luomiseen tarvittavat kaupungit ja tuoteryhmät.

```sh
docker compose -f infrastructure/compose.yaml exec -T --user postgres app sh -c 'php /opt/localmarket/database/seed.php 42 small 2026-01-01T00:00:00Z | psql -X -v ON_ERROR_STOP=1 -d localmarket'
```

Voit selata ilmoituksia kirjautumatta osoitteessa <http://127.0.0.1:8080/index.php>. Anna hintarajat euroina. Jos valitset kaupungin ja jätät säteen tyhjäksi, haku näyttää vain kyseisen kaupungin ilmoitukset. Samoja esimerkkikuvia käytetään useissa ilmoituksissa.

## Käyttäjätilit

Avaa <http://127.0.0.1:8080/register.php> ja luo kokeilua varten tili keksityillä tiedoilla. Käytä erillistä testisalasanaa. Kirjaudu sisään osoitteessa <http://127.0.0.1:8080/login.php>. Omassa profiilissa näet tilisi tiedot ja voit kirjautua ulos. Istunto vanhenee 30 minuutin käyttämättömyyden jälkeen. Viisi epäonnistunutta kirjautumista samasta IP-osoitteesta samalle tilille rajoittaa uusia yrityksiä viiden minuutin ajan.

## Omat ilmoitukset

Valitse profiilissa **Omat ilmoitukset**. Voit luoda ilmoituksen ja muokata sitä niin kauan kuin se on myynnissä. Anna hinta euroina, esimerkiksi `12,50`. Kun merkitset ilmoituksen myydyksi tai poistat sen myynnistä, se jää omalle listallesi, mutta ei enää näy muille. Suljettua ilmoitusta ei voi avata uudelleen.

### Kuvien lisääminen

Valitse julkaistun ilmoituksen kohdalla **Lisää kuva**. Tallenna mahdolliset tekstimuutokset ensin. Voit lisätä yhden JPEG- tai PNG-kuvan kerrallaan. Tiedoston enimmäiskoko on 8 MiB ja kuvassa saa olla enintään 12 miljoonaa pikseliä. Kumpikin sivu saa olla enintään 65 535 pikseliä pitkä. Käytä kuvatyyppiä vastaavaa tiedostopäätettä (.jpg, .jpeg tai .png).

Ensimmäinen kuva näkyy hakutuloksissa. Ilmoituksen sivulta voit avata kaikki kuvat. Sovellus tallentaa kuvasta kolme JPEG-versiota ilman alkuperäisiä metatietoja. Suurimman version pidempi sivu on enintään 1 920 pikseliä. Alkuperäistä tiedostoa ei säilytetä.

## Suosikit ja katseluhistoria

Kun olet kirjautunut sisään, voit lisätä ilmoituksen suosikkeihin sen omalla sivulla. Löydät listan profiilisi **Suosikit**-linkistä. Voit poistaa suosikin joko listalta tai ilmoituksen sivulta. Myydyt ja myynnistä poistetut ilmoitukset eivät näy suosikeissa.

Jokainen myynnissä olevan ilmoituksen avaaminen kirjautuneena tallentaa katselukerran tilillesi. Tämä koskee myös sivun päivittämistä. Ilman kirjautumista katseluhistoriaa ei tallenneta.

## Suositukset

Kirjaudu sisään ja valitse **Suositukset** valikosta tai omasta profiilistasi. Näet enintään 20 muiden käyttäjien ilmoitusta. Voit avata ilmoituksen valitsemalla sen otsikon. Kun selaat ilmoituksia tai lisäät suosikkeja, suositusten järjestys voi muuttua seuraavan kerran, kun avaat sivun.

## Pysäytys ja tiedot

Säilytä samat ympäristömuuttujat ja pysäytä kontti komennolla:

```sh
docker compose -f infrastructure/compose.yaml stop
```

Käynnistä se myöhemmin uudelleen samalla `docker compose -f infrastructure/compose.yaml up -d` -komennolla. Tietokannan tiedot, ladatut tiedostot ja istunnot sijaitsevat projektikohtaisissa nimetyissä Docker-taltioissa ja säilyvät kontin pysäytyksen ja uudelleenluonnin yli. Projektinimen vaihtaminen käyttää eri taltioita.
