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

### 1.6 Kleinere punten

- Prijzen: per product én per leverancier/contract, met geldigheidsdatum.
- Foto's: niet als blob in `artikelen` (maakt elke productquery zwaar), maar
  als bestand/aparte tabel.
- GS1-parser: zonder scheidingsteken blijft het gokken; scanners instellen op
  het meesturen van FNC1/GS, en de parser daar primair op bouwen.
- Categorie-eigenschappen: vaste eenheden en getallen (bijv. "0.5" mm i.p.v.
  "500 µm" als tekst), met validatie.

---

## 2. Wat goed is en mee kan naar V2

- Voorraad als optelsom van scanregels (ledger) — betrouwbaar en navolgbaar.
- Batch-id per scanactie (corrigeren/verwijderen per actie).
- GS1-herkenning inclusief Digital Link en haakjes-notatie.
- Personeelspas op het gedeelde scanaccount.
- Inventarisatie per kast als manier om min/max/kast in te richten.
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
| | | |
