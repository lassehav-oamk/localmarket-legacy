# LocalMarket

Paikallinen käytettyjen tavaroiden markkinapaikka. Sovellus on vielä kehitysvaiheessa.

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

## Pysäytys ja tiedot

Säilytä samat ympäristömuuttujat ja pysäytä kontti komennolla:

```sh
docker compose -f infrastructure/compose.yaml stop
```

Käynnistä se myöhemmin uudelleen samalla `docker compose -f infrastructure/compose.yaml up -d` -komennolla. Tietokannan tiedot, ladatut tiedostot ja istunnot sijaitsevat projektikohtaisissa nimetyissä Docker-taltioissa ja säilyvät kontin pysäytyksen ja uudelleenluonnin yli. Projektinimen vaihtaminen käyttää eri taltioita.
