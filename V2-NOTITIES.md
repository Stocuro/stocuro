# V2-notities

Werkdocument voor een toekomstige V2 van Stocuro. Opgesteld op 2 december 2026
(na v1.0.70), aan te vullen tijdens het proefdraaien van V1.

Uitgangspunt: **eerst 3–4 weken proefdraaien met V1**, daarna pas het
V2-ontwerp vastleggen. De data die V1 verzamelt blijft bruikbaar: de
voorraad is volledig afgeleid uit de scanhistorie (`transactielog`), en die
historie is één op één over te zetten.

---

## 1. Wat in V2 anders moet

### 1.1 Locaties en kasten als echte entiteiten

**Nu:** vaste kolommen per locatie op `artikelen` (`min_ik`, `max_ik`,
`locatie_ik`, … voor ik/hybok/kar/berging), plus een aparte constructie voor
extra locaties (`locaties_extra`, `artikel_locatie_extra`). Een kast bestaat
alleen als tekst op een product (behalve de vooraf aangemaakte kasten in
`kasten`, migratie 053).

**Gevolgen gezien in V1:**
- overal twee codepaden: vaste locatie vs. extra locatie;
- kasten konden niet leeg bestaan (opgelost met een losse tabel);
- min > max kon ongemerkt (opgelost met validatie in v1.0.63);
- kastnamen als vrije tekst → hernoemen moet in meerdere tabellen.

**V2:**
- `locaties` (id, naam, rol, actief, volgorde, logistiek-vlag);
- `kasten` (id, locatie_id, naam, laatst_geteld_op);
- `product_locatie` (product_id, locatie_id, kast_id, min, max) — één regel
  per product per locatie, met databaseregel `min <= max`.

### 1.2 Verwijzen met id's, niet met namen

**Nu:** `transactielog.locatie`, `.specialist`, `.aangemaakt_door`, orders
`.besteller` zijn vrije tekst. Na een naamswijziging koppelt
`naam_hernoemingen` + `actueleNaam()` ze terug. Dat ging mis bij Top 10
Scanners ("rutgersh" vs. "HarmKlaas Rutgers", opgelost in v1.0.68) en moet op
elke nieuwe plek opnieuw worden toegepast.

**V2:** `gebruiker_id`, `locatie_id`, `kast_id` als foreign keys; de naam
alleen voor weergave.

### 1.3 Bestellingen en ontvangsten

**Nu:** de koppeling ontvangst-scan → order is pas in v1.0.65 toegevoegd
(`order_ontvangsten`, migratie 052); orders worden verwijderd i.p.v.
geannuleerd (v1.0.66, reden alleen in het audit-log).

**V2:**
- koppeling ontvangst ↔ orderregel vanaf het begin;
- orderstatus als veld met historie: besteld, deels ontvangen, ontvangen,
  **geannuleerd** (met reden), i.p.v. hard verwijderen;
- "niet leverbaar" als status op product én leverancier, met datum.

### 1.4 Rechten op één plek

**Nu:** groepen + scherm-rechten, plus speciale uitzonderingen voor het
scanaccount (`SCANACCOUNT_SCHERMEN`, `SCANACCOUNT_SCHRIJF_ENDPOINTS`,
`SCANACCOUNT_HOME_WIDGETS`, `toonPrijzen()`, `magProductBewerken()`,
`magLocatiesBeheren()`), verspreid over PHP en JavaScript.

**V2:** één rechtenmodel met rechten per actie (lezen/schrijven per
onderdeel, prijzen zien, beheren), waarvan het scanaccount gewoon een rol is
met "pas verplicht bij schrijven".

### 1.5 Code-opbouw en tests

**Nu:** één JavaScript-bestand van ruim 13.000 regels met HTML als
tekst-aaneenschakeling; geen geautomatiseerde tests (wijzigingen worden
getest met losse scripts in een teruggedraaide transactie en een headless
browser).

**V2:**
- frontend per scherm/module, met componenten;
- een testsuite die bij elke wijziging draait (voorraadberekening, GS1,
  bestellen/ontvangen, rechten);
- API met vaste contracten (bijv. JSON-schema per endpoint).

### 1.6 Voorraad per kast, en kasten in een hiërarchie

**Nu:** voorraad wordt per locatie bijgehouden, niet per kast; een product
heeft per locatie één vaste kast. Gezien in V1 (2–6 december):
- een product in twee kasten van dezelfde kamer (contrast 100 ml in de
  vloeistoffenkast én de kast erboven): een telling van de ene kast boekte
  de voorraad uit de andere weg (lapmiddel v1.0.75: bijtellen bij de vaste
  kast);
- de Noodbak moest een eigen locatie worden om dezelfde reden, terwijl het
  fysiek een bak in de Container is;
- de Regenboogkar is een kar mét laden in de Container: nu kasten
  "Regenboogkar Groen/Rood/…"; laboranten scannen gewoon op Container.

**V2:** voorraad per `kast_id` (de kamer volgt uit de kast), een product
kan in meerdere kasten liggen, elk met eigen min/max. Kasten met
onderverdeling (kast → plank/lade) en een vlag "noodvoorraad". Verbruik op
kamerniveau blijft mogelijk: dan haalt Stocuro het uit de kasten op volgorde
(vaste kast eerst, noodvoorraad als laatste).

### 1.7 Controleren in plaats van periodiek alles tellen

**Gezien in V1:** "elke kast elke 3 maanden helemaal tellen" is niet
haalbaar; hooguit een kast of een plank. Een telling zonder verschil liet
geen spoor achter, dus niemand wist wat wanneer gecontroleerd was (opgelost
in v1.0.84 met `controle_log` + dagelijkse steekproef + planktelling).

**V2:** controlehistorie per product per kast vanaf het begin; de
steekproef (cycle counting) als standaard werkwijze; tellingen altijd met
een batch-id.

### 1.8 Producten, barcodes en dubbelen

**Gezien in V1:** onbekende scans bleken vaak een andere verpakking of
GTIN-variant van een bestaand product (bijv. Cook: G-nummer in de GTIN),
wat dubbele producten opleverde die later samengevoegd moesten worden
(voorraad en min/max optellen). Productnamen in de transactielog zijn een
kopie en verouderen bij hernoemen (v1.0.82: lotoverzichten tonen nu de
actuele naam).

**V2:** één product met meerdere barcodes (`product_barcodes`: GTIN, doos,
interne code, met eenheden per barcode); samenvoegen als ingebouwde actie;
nooit de naam kopiëren in een boeking.

### 1.9 Rollen en wie mag wat kiezen

**Gezien in V1:** "specialist" en "laborant" bestaan zowel als `users.rol`
als als groep; een eenmalige bestelling hoort bij een specialist (laborant
alleen bij een procedure die dat toestaat, `laborant_toegestaan`).
Scantellingen telden boekingsregels i.p.v. echte scans (v1.0.78:
`scan_log`).

**V2:** functie (specialist, laborant, …) los van rechten (1.4); de regels
"wie mag bij welke procedure" als data; scanstatistiek uit een eigen
scan-log vanaf het begin.

### 1.10 Eén vormentaal in de frontend

**Gezien in V1:** pagina's uit verschillende versies zagen er elk anders uit
(v1.0.82–1.0.84 rechtgetrokken: stapkaarten, lijsten met foto, kaarten).

**V2:** een kleine componentenset (stap, lijstrij met foto, kaart, KPI,
filterknoppen, scanvak met live lijst) waar elk scherm uit bestaat.

### 1.11 Kleinere punten

- Prijzen: per product én per leverancier/contract, met geldigheidsdatum.
- Foto's: niet als blob in `artikelen` (maakt elke productquery zwaar), maar
  als bestand/aparte tabel.
- GS1-parser: zonder scheidingsteken blijft het gokken; scanners instellen op
  het meesturen van FNC1/GS, en de parser daar primair op bouwen.
- Categorie-eigenschappen: vaste eenheden en getallen (bijv. "0.5" mm i.p.v.
  "500 µm" als tekst), met validatie.

---

## 4. Stappenplan (besloten 6 december 2026)

Aanpak: **stap voor stap binnen V1**. Geen aparte nieuwe app en geen
overstapdag; elke stap is een gewone versie die collega's meteen gebruiken.
Frontend blijft PHP + gewone JavaScript, opgesplitst in modules met een
componentenset (geen framework, geen bouwstap). Eerste onderdeel: locaties,
kasten en voorraad per kast (§1.1 en §1.6).

Elke stap wordt bewaakt met twee tests (map `tests/`):
- `tests/snapshot.php` + `tests/vergelijk.php`: legt alle uitkomsten vast
  die van locaties, kasten en min/max afhangen (voorraadstatus,
  voorraadtabel, bijvullen, bestellen, onvolledige producten,
  bewerkformulier, kasten, …) en vergelijkt vóór en na. Een stap zonder
  bedoelde gedragsverandering moet "GELIJK" geven.
- `tests/plekken_test.php`: alle schrijfpaden (bewerken, inventarisatie,
  advies, nieuw product, dupliceren, kast hernoemen/verwijderen) in een
  transactie die wordt teruggedraaid.
- `tests/kast_voorraad_test.php`: kastkeuze bij boeken en voorraad per
  locatie = optelsom van de kasten.
- `tests/meerdere_kasten_test.php`: een product in meerdere kasten (tellen
  per kast, meetellen en verplaatsen, verhuizen, weghalen, hernoemen).
- `tests/noodvoorraad_test.php`: Noodbak-knop, noodvoorraad-volgorde, kar
  met laden.
- `tests/plekken_integriteit.php`: één vaste kast per product per locatie,
  kasten en boekingen op de juiste locatie, karren één niveau diep.

| Stap | Wat | Zichtbaar voor collega's | Status |
|---|---|---|---|
| 1a | Toegangslaag `includes/plekken.php`: alle code leest en schrijft min/max/kast per locatie via één bestand; opslag nog V1 | nee | **klaar (v1.1.0)** |
| 1b | Echte tabellen onder de toegangslaag: `product_plek` (product, locatiesleutel, kast, min, max, met databaseregel min ≤ max) en `kasten` met elke kast als rij. Migratie 057 zet de V1-gegevens over; de oude kolommen worden nog bijgeschreven zodat terugdraaien kan (`tests/plekken_sync.php` bewaakt dat). Een aparte tabel `locaties` volgt in 1c | nauwelijks: een kast blijft bestaan als hij leeg raakt, tot je hem verwijdert | **klaar (v1.1.1)** |
| 1c-1 | Elke boeking hoort bij een kast (`transactielog.kast_id`, migratie 058; historie naar de huidige vaste kast). Stocuro kiest de kast: inkomend de vaste kast, uitgaand de kast waar het lot ligt (vaste kast eerst, zo nodig verdeeld), correctie de kast die negatief staat. Voorraad per locatie = optelsom van de kasten (`tests/kast_voorraad_test.php`) | nee | **klaar (v1.1.2)** |
| 1c-2 | Meerdere kasten per product per locatie, elk met eigen min/max (migratie 059, `is_vast` voor de vaste kast; locatie = optelsom). Tellen en inventariseren vergelijken met de voorraad van die kast; een product uit een andere kast telt mee en wordt daar weggehaald ("meetellen en verplaatsen"). Ontvangst/bijvullen gaat naar de kast met het meeste tekort. Vaste kast wijzigen of een kast weghalen neemt de voorraad mee. Productpagina: kasten per locatie + Kasten beheren; Beheer → Locaties en Bijvullen per kast (`tests/meerdere_kasten_test.php`) | ja | **klaar (v1.1.3)** |
| 1d | Kasten krijgen de vlaggen noodvoorraad en scankeuze en een bovenliggende kast (migratie 060). De Noodbak is weer een kast in de Container (noodvoorraad): verbruik pakt hem als laatste, aanvullen als eerste; de knop "Noodbak" bij het scannen boekt op die kast. Plekken, voorraad en historie zijn meegegaan (voorraad per product gelijk). De Regenboogkar is een kar met vijf laden; lijsten groeperen de laden onder de kar, Beheer → Locaties heeft "hoort bij" (`tests/noodvoorraad_test.php`) | ja | **klaar (v1.1.4)** |
| 1e | Opruimen (migratie 061): één tabel `locaties` voor alle locaties (vervangt `locatie_instellingen` en `locaties_extra`, sleutels ongewijzigd); `artikel_locatie_extra` en de kolommen `min_/max_/locatie_<slot>` op artikelen zijn weg. `includes/plekken.php` schrijft niet meer dubbel. `tests/plekken_sync.php` vervangen door `tests/plekken_integriteit.php`. De veldnamen `min_ik` e.d. blijven bestaan als namen in formulier/API (vertaald door `plekVeld()`) | nee | **klaar (v1.1.5)** |

Momentopname: na de datamigratie van 1d (Noodbak geen locatie meer) is de
basis opnieuw vastgelegd op v1.1.4.

Keuzes voor 1d (6 december): de knop Noodbak blijft bij het scannen en
boekt op de kast; de Regenboogkar wordt een kar met laden.

Keuzes voor 1c (6 december): verbruik automatisch uit de kast waar het lot
ligt (geen extra stap); min/max per kast, de locatie telt op; bij het tellen
van een kast telt een product uit een andere kast mee en wordt het daar
weggehaald (verplaatsing binnen de kamer). De tabel `locaties` (vervangt
`locatie_instellingen` + `locaties_extra`) schuift naar 1e.

**Stap 1 (locaties, kasten, voorraad per kast) is af per v1.1.5.**

Daarna (volgorde nog te kiezen): producten en barcodes (§1.8), id's i.p.v.
namen (§1.2), bestellingen met historie (§1.3), rechten (§1.4), frontend in
modules (§1.5/§1.10).

---

## 2. Wat goed is en mee kan naar V2

- Voorraad als optelsom van scanregels (ledger) — betrouwbaar en navolgbaar.
- Batch-id per scanactie (corrigeren/verwijderen per actie).
- GS1-herkenning inclusief Digital Link en haakjes-notatie.
- Personeelspas op het gedeelde scanaccount.
- Inventarisatie per kast als manier om min/max/kast in te richten.
- Scanformulieren in stappen met een live scanlijst (wat herkent Stocuro,
  waarschuwingen vóór het opslaan).
- Hertellen van één product op één locatie; dagelijkse steekproef.
- Bijvullen als paklijst die tijdens het scannen afvinkt.
- Offline licenties per gebruiker (ondertekende codes).
- Back-up en terugzetten vanuit de software.
- Audit-log en wijzigingslog op transacties.

---

## 3. Waarop letten tijdens het proefdraaien

Noteer bevindingen hieronder (datum + wat + hoe vaak).

- **Gebruik van schermen:** welke worden echt gebruikt, welke nooit?
- **Correcties:** hoe vaak worden scans gecorrigeerd/verwijderd, en waarom?
  (Recente transacties, wijzigingslog)
- **Inrichting:** raken min/max en kasten gevuld via de inventarisatie?
  (stand 2 december: maar enkele producten hebben een max)
- **Foutlog:** welke meldingen komen terug?
- **Scanaccount en pas:** waar lopen collega's vast?
- **Bestellen:** klopt "Te bestellen" met wat er echt besteld moet worden?
- **Barcodes:** welke producten/barcodes worden verkeerd gelezen?

### Bevindingen

| Datum | Bevinding | Hoe vaak / impact |
|---|---|---|
| 2026-12-03 | Inventarisatie haalde een tweede kast van hetzelfde product leeg | meerdere producten; gecorrigeerd, zie 1.6 |
| 2026-12-05 | Noodbak en Regenboogkar passen niet in "voorraad per locatie" | ingericht als eigen locatie resp. kasten, zie 1.6 |
| 2026-12-05 | Onbekende producten waren vaak varianten van bestaande | samengevoegd, zie 1.8 |
| 2026-12-06 | Scantelling op het leaderboard telde boekingen, niet scans | opgelost met scan_log (v1.0.78) |
| 2026-12-06 | Kast elke 3 maanden helemaal tellen is niet haalbaar | vervangen door steekproef (v1.0.84), zie 1.7 |
| 2026-12-06 | 141 producten zonder prijs, 41 zonder foto | open, zie 1.11 |
