# Stocuro

Stock management for teams tracking physical inventory across multiple
locations — cabinets, a mobile cart, a central storage/replenishment
point. Originally built for a hospital interventional radiology
department, but the location model is generic enough for any workshop,
lab, or team storeroom that scans stock in and out of a handful of fixed
spots.

The UI supports English and Dutch. Language is an **account setting**
(`users.taal`, migration 009), not a per-browser toggle: once logged in,
every screen renders in the language stored on that user's account, and
each user can change their own via the selector next to Sign out (which
updates the account, not just the current browser). The one exception is
the login screen itself — before authentication there's no account to
read a preference from, so `login.php` keeps its own small, separate,
browser-local language choice; that's a deliberate, unavoidable exception,
not an oversight. Everything runs on plain PHP and vanilla JavaScript —
no build step, no framework lock-in.

This deployment guide targets **One.com shared hosting**, all on the
**main `stocuro.com` domain** — no subdomain. The static marketing page
(`stocuro-landing/index.html`) and this app (`login.php`, `app.php`,
`api/`, ...) live side by side in the same web root, so the app is
reachable at the clean, expected URL `stocuro.com/login.php`.

**Why the flat folder structure, and why `app.php` instead of
`index.php`:** the app's dashboard page used to be named `index.php`.
That collides with the landing page's `index.html` — a web server can
only auto-load one "index" file per folder, and if both exist in the same
place, whichever one the server prefers (commonly `index.php`) would
silently hijack `stocuro.com/` instead of the landing page. Renaming it
to `app.php` removes the collision entirely: `index.html` (landing) is
now the only "index" file in the folder, so it always loads at `/`, and
the app lives at its own explicit URLs (`/login.php`, `/app.php`).

Separately, this also fixed a real, unrelated bug: an earlier draft of
this plan assumed a `public/` subfolder as the web root, with `config/`,
`includes/`, `api/`, `sql/`, and `migratie/` as protected siblings above
it. But the frontend calls `api/...` with a relative URL, which only
resolves correctly when `api/` sits *next to* the page that's calling it
— under that `public/`-as-web-root plan, `api/` (one level above
`public/`) would never have been reachable at all. That was never caught
because this had never been run against a live server. The fix: `api/`
now sits flat, as a direct sibling of `login.php`/`app.php`, matching
what the frontend actually expects. `config/`, `includes/`, `sql/`, and
`migratie/` are also flat siblings now, each protected by an `.htaccess`
file that blocks all direct web access (`Require all denied`).

> **Status:** live. v1.0.0 is the first official release (see "Status of
> this repository" and the top of the Features changelog below).
> Self-hosted distribution + licensing has been deployed and verified end
> to end on `stocuro.com` — activation-code generation, e-mail delivery,
> and a clean install run have all been tested against the real
> production setup and confirmed working; see "Licensing & self-hosted
> distribution" below for how updates are shipped. License and
> implementation engagements are now arranged directly (quote + invoice)
> rather than through a self-service webshop; see "Licensing &
> self-hosted distribution" below.

## Features

- **v1.1.39 — Receiving: distribute automatically.** The receiving screen
  has a new first choice, "Distribute automatically" (the default). Scan
  everything, save, and Stocuro proposes per product where it goes:
  locations with a shortage first (filled up to their maximum, biggest
  shortage first), the rest to storage when the product has a place there,
  otherwise above maximum to the location that needed it most. A product
  without a place anywhere gets no proposal: choose its location. Every
  line can get another location or be split over several locations;
  nothing is booked until you confirm, and then each part is booked
  straight at its destination. The put-away list then shows every
  destination and cabinet to tick off. Choosing a location by hand still
  works as before; when a product has no place there but does elsewhere,
  Stocuro now asks first: distribute automatically, or book here anyway.
  Also: products set to "Lot via the box" are no longer asked for a lot
  when counting (stock count, recount). Counted single items fill the
  stock without lot first, then the box lots (oldest expiry first); a
  count that matches gives no differences, extra items count as without
  lot. Test: `tests/lot_via_doos_telling_test.php`.
- **v1.1.38 — Lot via the box: stock without lot first.** For products set
  to "Lot via the box", a single item scanned without a lot is now received
  without a lot (no lot question any more). When booking out (consumption,
  expired, moving, return) a single item without a lot first comes off the
  stock without a lot at that location, oldest expiry first; only when that
  is gone does the only/oldest box lot get used. Counts are unchanged.
- **v1.1.37 — Suggestion: lot via the box.** Administrator tasks show
  products whose single item is scanned with a bare barcode (EAN only, at
  least 3 times in 90 days) and never with a lot in the barcode. If the box
  EAN, units per box and a box scan with lot are known, one click sets the
  lot registration to "Lot via the box"; otherwise the task points to the
  product page (link the box, or choose "Without lot"). Never switched
  automatically; a suggestion can be ignored.
  "Shelf life data" is no longer listed under incomplete product data in
  the tasks: it fills itself at receiving with an expiry date and cannot be
  entered. The Data quality report still shows it as information.
- **v1.1.36 — German medicine barcodes.** Barcodes with the order serial
  number → lot → expiry → national drug number (AI 710–715, e.g. the German
  PZN) and no separator are read correctly: before, the lot and expiry ended
  up inside the serial number (Midazolam-hameln, Ciprofloxacin Aurobindo).
  Existing bookings can be corrected with Beheer → Back-ups → Lotnummers
  herstellen. All 1427 real scans in the database were re-read: only these
  two change.
- **v1.1.35 — Recount uses the same scan list.** The recount screen
  (🔁 Recount on the product page and in Reports) now has the same scan box
  and live scan list as the other scan screens: you see what you scan, with
  lot and expiry date, and a separate EAN barcode and lot/date barcode (or a
  product code plus a "lot year" code) are merged into one line.
- **v1.1.34 — Product code plus a separate "lot year" code.** Some
  manufacturers (e.g. Aguettant) print two plain-text codes instead of GS1:
  one with the product and one with the lot and only the year of the expiry
  date ("E1061A0103 2027"). Scanned one after the other, in either order,
  they become one line with the lot. On submit Stocuro asks only for the
  month printed on the package; the expiry date becomes the last day of that
  month. Once a lot has been booked with a full date, the next scan of the
  same lot takes that date over without asking. Consumption never blocks
  on the missing month.
- **v1.1.33 — Put-away list only for overflow.** After a goods receipt,
  the put-away list now only appears when items go to the storeroom as
  overflow (the receiving location was already at its maximum). Items that
  stay at the location where they were received no longer need to be
  ticked off.
- **v1.1.32 — Replacement: the highest min/max counts, not the sum.**
  When the replacement product has a min/max of its own at a location, the
  place is now filled up to the higher of its own min/max and that of the
  product it replaces, instead of both added together. A replacement that
  was given the same min/max as the old product no longer doubles the
  stock. The old product's remaining stock still counts.
- **v1.1.31 — Two-step verification (optional).** After the password, a
  6-digit code from an authenticator app (Microsoft Authenticator, Google
  Authenticator, ...; the open TOTP standard, no link with a provider). Off
  by default; an administrator chooses in Users: off, optional, required
  for administrators, or required for everyone. Set up in My profile (QR
  code or key) or, when required, straight after the password. A device is
  remembered for 30 days; 8 one-time recovery codes; an administrator can
  reset someone's two-step verification. A new password or an inactive
  account forgets the remembered devices. The shared scan account is never
  asked for a code. QR codes are made by Stocuro itself (no external
  library). Migration 075. Issue #21.
- **v1.1.30 — Order numbers instead of patient numbers; scan account can
  be disabled.** A patient-specific order no longer asks for a patient
  number: Stocuro gives each order its own number (PO-2026-0045), which
  staff note in the patient record. Existing orders are numbered by the
  migration (073); their old patient numbers stay visible, read-only, until
  an administrator erases them in one go ("Erase old patient numbers").
  An administrator can disable the shared scan account in Users: nobody
  can log in with it, and an open session is ended at once (this now also
  applies to any account set to inactive).
  A patient-specific order can carry a procedure date and time (migration
  074). Home shows the planned procedures of the coming 30 days with the
  state of each order (still to order, ordered with x/y in, complete), in
  red when the procedure is within 2 days and not everything is in. The
  remarks field is shown straight away.
- **v1.1.29 — Consumption never taken from another room or cart.** When
  an Automatic product is consumed in a room where Stocuro has none in
  stock, it is now only written off from Storage (its own stock there, or
  the storage Logistics manages), never from another room or cart. A
  scanned lot/serial number of a Manual or One-off product (implants) is
  still followed to the one place where it lies. A correction in the
  storage Logistics manages is no longer labelled a counting error.
- **v1.1.28 — Replacement for a product that is not deliverable.** When a
  product is set to "Not deliverable" with a replacement product, its
  min/max and cabinet stay in place and are replenished with the
  replacement: restocking, ordering and overflow on receipt use the
  replacement's own min/max plus what the old product is still short of
  its min/max (its remaining stock counts; since v1.1.32 the higher of the
  two min/max instead of the sum). The replacement is booked into
  the old product's cabinet when it has none of its own there. Chains
  (A → B → C) are followed to the first active product. The replacement's
  page shows "Alternative for: …" with a link, and per location what it
  replenishes.
- **v1.1.27 — Link a scanned box to an existing product.** When a box
  barcode was scanned before it was known, a temporary product is created.
  "Merge with an existing product" now asks what the barcode is: one item
  (alternative barcode, as before) or a box of N items. As a box, the
  barcode becomes the box EAN of the existing product (N items per box), and
  the bookings and orders of the temporary product are converted to items
  (× N, price per item ÷ N). Refused when the product already has another
  box EAN or the barcode is another product's box EAN.
- **v1.1.26 — Put-away list after receiving.** After every receipt a
  put-away list per destination and cabinet: overflow to storage on top in
  orange with a large banner, its own sound (three rising tones) and
  vibration; normal destinations in green (no longer shown since v1.1.33).
  Every line can be ticked off; until all overflow is ticked off a reminder
  stays visible bottom right on every screen. Kept in the browser
  (localStorage), so it survives a page change or reload on that device.
- **v1.1.25 — Storage is overflow.** Receiving at a location first fills
  each product up to that location's maximum; whatever does not fit is
  booked straight into storage (its fixed cabinet), with a message and a
  note "(overflow: … was at maximum)". Not for products without a maximum
  there, patient-specific products, or products Logistics manages in
  storage. The refill list now also shows manually ordered products
  (stents, catheters): stock/maximum, which cabinet to take it from and
  put it in, and how many still need ordering when storage runs short.
- **v1.1.24 — Product line count, cabinet overview, prices, scanner guides.**
  Tasks: per cabinet a "Product line" count — choose products (e.g. all
  Armada's) and only those are compared, completely (unscanned lots become
  missing); the rest of the cabinet is left alone. Locations: per location
  "No cabinet location yet" lists products with stock or min/max but no
  cabinet. Patient orders and requests show the price per item, the total
  and which items still lack a price. Scanner setup: choose cordless
  (DS2278 with cradle) or wired (DS2208), each with its own verified pages,
  plus a "Useful settings" table (volume, Enter after scan, reset, Write to
  Custom Defaults, beeps) from the quick start guide; manuals and quick
  start guides are fetched or uploaded per installation (not in git).
- **v1.1.23 — AI (241) and Micro Stent XL lots.** (241), the
  manufacturer's REF number, is a cut-off point like (240) and fills the
  catalogue number (also in the bracket notation; (240) wins when both are
  present), so a scan with (241) also replaces a temporary EAN. Lot rule
  per manufacturer: for Micro Stent XL (GTIN prefix 00850009797) the lot is
  the first 8 digits, as printed on the label. The lot repair screen keeps
  working (with a notice) when migration 072 has not been run yet.
- **v1.1.22 — GS1 separators and lot number repair.** The parser now
  recognises the GS1 separator: "|" (the FN1 substitution set on the Zebra
  DS2278: Set FN1 Substitution Value 1124 + Enable USB Keyboard FN1
  Substitution), ASCII 29 and "\F". Without a separator, a lot is only cut
  where everything after it is a valid run of fixed GS1 fields (a real date
  after 11/13/15/16/17, or a GTIN with a correct check digit), optionally
  ending in one variable field; a variable field straight after the lot
  (e.g. Abbott "91") is only cut off when the shorter lot is already known
  for that product. A second product stuck to a scan (no Enter) no longer
  ends up in the lot. Beheer → Back-ups → "Repair lot numbers" shows which
  stored lots were read wrongly, and repairs them only when asked: backup
  first, one transaction, old values logged, quantities/dates/locations
  unchanged, existing expiry dates never overwritten, manual corrections
  and hand-typed lots left alone; uncertain cases are listed to check by
  hand, each with a "Checked" button (migration 072) that hides the row.
  New screen Beheer → "Scanner setup": step-by-step guide for the Zebra
  DS2278 (manual pages, beeps, undo), three GS1-128 test barcodes and a test
  field that shows what the scanner sends and which lot/expiry Stocuro reads
  (nothing is booked).
- **v1.1.21 — Patient orders, unknown products, lots and serial numbers.** On Unknown
  Products, "Create this product" now prefills the product name with the
  description entered at scanning, and proposes order type "Eenmalig" when
  the scan came from receiving a patient-bound order. Previously the name
  field started empty, so saving was refused without an obvious reason.
  Also fixed: scanning products into a patient order from its edit form
  split the line per product and marked it received, after which saving
  the form put the original line back to its old status ("Aangevraagd")
  and its free-text description (e.g. "Gore"). Scanned now means received,
  and the product name from the split is kept. Migration 070 repairs
  lines that were already affected (all items received, still "Aangevraagd"
  or "Besteld"). Test: `tests/patientorder_status_test.php`.
  Patient orders now handle unknown barcodes like Receive Stock does:
  on Goods Receipt with a patient order, on the order page and in the
  order's edit form, Stocuro first asks for a description, then creates
  the product (order type "Eenmalig") and books the receipt right away.
  The product shows on Unknown Products with both "Finish" and "Link to
  existing product". A new product may land on the order's free-text line
  (e.g. "Gore"); an existing product that was not ordered is still
  refused. Older unknown scans without a product can be linked too:
  Stocuro creates the product first, then opens the merge. The edit form
  uses the same scan field with live list as Receive Stock and
  Consumption. Test: `tests/patientorder_onbekend_test.php`.
  Fixed: a patient order line that held unknown items kept counting all its
  items as one product once those products were created (e.g. "7×
  PLC271000" for five different products). Creating the product now splits
  the line per product, and every migration run repairs existing lines.
  New patient order, step "Wat moet er besteld worden?": a picker for every
  supplier list (as in the edit form, "Producten van de leverancier
  kiezen"), independent of the chosen procedure. A procedure with its own
  list still selects that list automatically.
  Migration 071 adds the GORE EXCLUDER products from goremedical.com that
  were still missing (Iliac Branch and Internal Iliac Components, the
  EXCLUDER Trunk-Ipsilateral Legs and Aortic Extenders; 30 in all), only on
  an installation that already has GORE EXCLUDER products, without prices,
  with a temporary EAN that the first scan replaces. Linking a scanned
  product to a product that still has a temporary EAN now gives that
  product the real barcode (instead of an alternative barcode).
  Consumption looks at the scanned lot first: a lot (serial number) that
  is not in the scanned room but in exactly one other place is booked off
  there, even when the product also lies elsewhere with another lot (e.g.
  a patient-bound trunk in the warehouse used in another room). Before,
  that case was booked in the scanned room with an automatic correction,
  leaving the trunk on stock in the warehouse. Test:
  `tests/verbruik_lot_elders_test.php`. On Transfer + Returns the product
  names (scan list, return table, result) link to the product page; from
  the scan list it opens in a new tab so the scans stay.
  The patient order page shows, under each line, every received item:
  lot, serial number (GS1 AI 21, shown as serial number when there is no
  separate lot), expiry date (orange within 30 days, red when expired),
  when and by whom it was received, and what happened to it (used: when,
  where, by which specialist; returned; kept as stock).
  Consumption warns when the scanned lot has already been used and is on
  stock nowhere (or is scanned twice in one round with only one on stock):
  nothing is booked until you choose "leave out the double scan" or "book
  anyway". For stents and implants this is nearly always a double scan.

- **v1.1.20 — Demo data.** A large, entirely fictional dataset for a demo or
  test environment: ~450 products in the category mix of a real
  interventional radiology department, 4 locations with 17 cabinets, and a
  simulated two years (≈110,000 bookings, orders with lead times and
  partial deliveries, FEFO consumption, restocking in whole boxes,
  quarterly counts, expiries, patient-bound orders with an order number
  only). Generated at load time and ending today, so it never goes stale;
  reproducible per seed. Load it as administrator from `install.php`
  ("Demodata inladen"), or `php migratie/genereer_demodata.php --laden
  --ja` / `--uit=file.sql.gz`. Only allowed on an empty installation or
  over earlier demo data; users, groups, licences and settings are never
  touched. EANs use the GS1 restricted-circulation range (`029…`).
  `STOCURO_DB_DATABASE` (command line only) points scripts at another
  database. Test: `tests/demodata_test.php`.

- **v1.1.19 — Installs on MariaDB servers with a different default
  collation.** Migrations 057–068 no longer hard-code
  `utf8mb4_uca1400_ai_ci`; every table follows the server default, so a
  fresh install on hosting whose default is `utf8mb4_general_ci` (One.com)
  no longer fails with error 1267 "Illegal mix of collations". Existing
  installations are unaffected (those migrations already ran). New test
  `tests/migraties_collatie_test.php` keeps fixed collations out.

- **v1.1.18 — Ready for a test environment on shared hosting.**
  `scripts/deploy-onecom.sh` puts exactly the GitHub version online over
  SFTP (see "Updating a test environment on One.com"). `STOCURO_*`
  settings now also work via `SetEnv` in `.htaccess`, and `tests/` and
  `scripts/` are blocked from the browser like `config/`.

- **v1.1.17 — Lot via the box.** New lot registration option for products
  whose single item has no lot or expiry date, but whose box does. Fill in
  Box EAN and Units per box; receiving the box books that many items with
  the box's lot and expiry date. Scanning a single item no longer gives the
  "lot missing" alarm: the scan list shows a calm "oldest lot is booked"
  label, and consumption books the only or oldest lot at that location. A
  box scanned without lot still counts as incomplete. Incomplete product
  data flags "lot via the box" without a box barcode (migration 069).
  Migration 068 now records itself in `schema_migrations`.

- **v1.1.16 — Packages with several barcodes, glued scans, QR expiry date.** When the plain EAN barcode
  and the full GS1 barcode of the same label arrive as one scan (no Enter in
  between), the repeated GTIN is now skipped. Before, the rest of the scan
  was read as the lot number (e.g. lot "08844503240041729032910H3554035"
  instead of "H3554035") and the expiry date was lost. Glued scans are now
  split: the plain EAN scanned twice (gloves, lidocaine) counts as two
  pieces, two different products as two lines, and plain EAN + full
  barcode of the same product as one piece (two codes on one label). The
  scan field shows them as separate lines straight away.
  Packages with several codes: the EAN-only barcode and the lot/date-only
  barcode now combine into one piece in either order, and a complete code
  (e.g. the QR code) scanned after a wrong or incomplete scan of the same
  package replaces it straight away. QR codes (GS1 Digital Link) with the
  expiry date in the query part (`?17=290329`, as the standard prescribes)
  now keep that date; it used to be dropped.

- **v1.1.15 — Min/max from Locations, restock in whole boxes.** In
  Locations, an opened cabinet now has editable Min and Max fields per
  product (saved when you leave the field or press Enter; the stock status
  updates straight away). Restocking now advises whole boxes for products
  with a box size: rounded down so the cabinet does not go above max, but
  always at least one box (min 5 / max 10 / box of 5: 4 left → 1 box, empty
  → 2 boxes). The restock list shows "1 box" under the number. When min and
  max leave no room for a whole box, Locations and the product's cabinet
  panel show a hint ("max must be at least 9"). Ordering already rounded up
  to whole boxes and is unchanged.

- **v1.1.14 — Safe to put online.** Nobody sees anything without signing in
  any more: the read-only guest view is off by default (switch it on for a
  demo with `STOCURO_GAST_MODUS=1`). Guessing passwords is limited (5 wrong
  attempts per account or 30 per IP address in 15 minutes, then a 15-minute
  block), new passwords need at least 12 characters, the session cookie is
  HttpOnly/SameSite (and Secure over HTTPS), every page sends security
  headers (CSP, frame and sniffing protection, HSTS over HTTPS), error
  details and the PHP version are no longer shown, and requests that change
  data must come from Stocuro itself (CSRF). `STOCURO_FORCEER_HTTPS=1`
  redirects all traffic to HTTPS. See DOCKER.md "Running online".
  Implants: products set to "always with lot" never get an assumed lot when
  scanned without one (no oldest lot, no largest batch, no booking without
  lot); the scan stays red until the lot is scanned or chosen.

- **v1.1.13 — Faster pages.** The stock calculation behind the stock
  overview, Restock, order lists, min/max advice and the Home widgets went
  from ~250 ms to ~25 ms: the list of locations is now read once per
  request instead of once per product (cleared on every location change),
  product photos are no longer loaded where they are not shown, and saving
  scans without a lot looks up the lots once per product and location.
  Browsers now keep `app.js` and `style.css` (`assets/.htaccess`); the
  `?v=` in their URLs still brings in a new version right away.
- **v1.1.12 — Scanning: clearer feedback.** The item you just scanned
  flashes bright green in the scan list (red if the scan is incomplete or
  unknown), with a thick border and a "Just scanned" label, so it is visible
  from a distance. Removing a scan is now a round − button that takes off one
  scan (like a self-checkout), instead of an ✕ that looked like it removed
  the whole item. Applies to every scan screen.
- **v1.1.12 — Scanning: the page moves to what matters.** After saving, the
  page scrolls to the top so the confirmation is in view. When a new product
  needs a description or a lot is missing, the page jumps straight to that
  block and makes it blink.
- **v1.1.12 — Choose the location on purpose.** Scan screens (Receive,
  Usage, Write off expired, Transfer/Return, Restock, Stocktake) open
  without a preselected location; the scan field stays locked until one is
  chosen, then the cursor goes straight into it. Scanning too early beeps
  and highlights the location step. Exceptions: only one location to choose
  from, Restock right after saving (same location continues), and a
  patient-order return (location comes from the order).
- **v1.1.12 — Missing lot: complete it or carry on.** Scanning the bare
  EAN by mistake and then the full barcode (lot + expiry) of the same
  product now replaces the bare scan (one unit, with lot) instead of
  booking two. Carry on with another product instead, and the scan without
  lot is accepted: Usage, Write off expired, Transfer and Return no longer
  ask for a lot on saving but pick one (earliest expiry; without expiry
  dates the largest batch; without any lot in stock, no lot), noted in the
  transaction log. Write off expired now also picks the lot automatically.
  Receive and stocktakes still ask.
- **v1.1.12 — No more losing unsaved scans.** With scans not yet saved,
  leaving the page (menu, Back, browser back, reload, closing the tab,
  signing out) first asks for confirmation.
- **v1.1.12 — Tasks (AL) is now Tasks (Coordination).** The tab for product
  remarks is renamed, since these are shared consultation tasks rather than
  one person's. The screen key stays `taken-al`, so group permissions are
  unchanged.
- **v1.1.11 — Choose the cabinet when moving stock.** Under Transfer &
  Returns you can choose a cabinet for both From and To, or "no cabinet yet
  (assign later)". Moving between cabinets within the same room or cart is
  now possible too. With "The place moves along", the chosen cabinet becomes
  the product's fixed place, and a cabinet it came from that is now empty is
  dropped for that product, with its min/max moving along. The Noodset only
  moves along when it is chosen as the From cabinet; the Warehouse never
  does. This is meant for closing the Container.
- **v1.1.11 — Shared Stocuro account sees more.** Read-only: stock
  overview, warehouse, expiry dates, lot tracking, expiry focus,
  availability, action centre, write-offs, usage, trends, leaderboard, news, team, contacts and
  manufacturers, plus the Tasks (AL) tab. Remarks on a product can be placed
  and handled from the shared account: Stocuro asks for the staff card or a
  name, and the remark is saved in that person's name.
- **v1.1.11 — Patient-order return without choosing a location.** A
  return for a chosen patient order is always booked from the location
  where the order was received (usually the Warehouse); the form shows that
  location instead of the From choice.
- **v1.1.11 — product line page counts patient-specific orders.** The
  "on order" key figure and the per-product count now include what is still
  expected in open patient-specific orders, and the Orders list shows those
  lines (procedure, specialist, patient, Open order). New category
  Thrombectomy for the AngioJet sets (data, not code).
- **v1.1.11 — Locations follow along with new products.** Giving a
  product a cabinet at a location where it had stock "without cabinet"
  (e.g. created during a scan, or booked where it did not lie) now moves that
  stock into the cabinet instead of leaving it behind. Stocktake: after a
  round, "Continue in <cabinet> (add to)" keeps the same location and
  cabinet, so you no longer pick the cabinet again each round (and by
  mistake a similar-looking one).
- **v1.1.11 — Remarks on a product, as tasks for the attention lab
  technician (AL).** On the product page anyone with their own account can
  place a remark (about min/max, name/description, cabinet/location or
  other). Open remarks show on the new tab Tasks (AL) (screen `taken-al`,
  assign it to a group such as "Attention lab technician"); handle a remark
  with a short reply, which stays visible on the product page. Remarks move
  along when a product is merged or gets another barcode. Migration 067.
- **v1.1.11 — Stock by location, clearer.** On the product page each
  location is its own block with a fixed colour per location, the cabinets
  indented below it and white space between locations.
- **v1.1.11 — Save/Cancel always visible.** On long edit forms (product,
  manufacturer, order, patient-specific order, patient order) the Save/Cancel
  bar stays at the bottom of the screen, so no more scrolling down to save.
- **v1.1.11 — patient orders: one line per product, tidy overview.** When
  different products are scanned onto one free-text patient order (e.g. a
  whole EVAR set on "Gore"), the order is split into one line per product
  with exactly what was scanned, instead of looking like "10× the first
  product". Orders and the patient-order overview ("View overview") show one
  clickable card per patient order: procedure and specialist, patient,
  date, requested by, contents by catalogue number, products and pieces,
  status, "View order".
- **v1.1.10 — Merge products; one description per new barcode.** A new,
  unknown barcode gets its own temporary product while scanning. If it turns
  out to be a product that already exists, merge it ("Belongs to existing
  product" in Unknown products, or "Merge with existing product" on the edit
  screen): bookings, stock, lots, orders, checks and GS1 corrections move to
  the existing product, the barcode becomes an alternative barcode there
  (next scans book straight onto it), places and fields move only where the
  existing product has none, and the temporary product is removed. A preview
  shows exactly what happens; a backup is made first and everything happens
  in one transaction. When several scans of the same unknown product come in
  (e.g. 10 at goods receipt, each with its own lot), you now fill in the
  description once instead of once per scan. Changing an EAN now also carries
  checks, patient-specific order lines and GS1 corrections along. Unknown
  products that are simply wrong (e.g. a mis-scanned label) can be deleted
  from Unknown products together with all their scan data (bookings with
  their edit history, places, checks, orders, barcodes, reports), after a
  preview and with a backup first; only products still open there can be
  deleted this way. Goods receipt into a warehouse managed by Logistics no
  longer refuses an Automatic product that is not on order with the team: it
  is booked as extra warehouse stock with a notice. Refill: "Shelf empty"
  button per pick-list line when the warehouse does not have the product; it
  disappears from the list for the rest of the day (undo is possible) and
  comes back the next day showing how many days it has not been available.
  The period closes by itself when the product is refilled from or received
  into the warehouse again. The product page shows the current status, the
  history of these periods with who reported it when, and the total over the
  last 12 months (migrations 063, 064). On the shared scan account the
  button needs no badge: the report gets the name of whoever saves the
  refill list in the same round (within the hour). Products can be created
  from a catalogue before their barcode is known, with a temporary EAN
  ("TIJD" + catalogue number); the first scan whose GS1 barcode carries that
  catalogue number (AI 240, as GORE does) gives the product its real
  barcode automatically, including all references. The preview never
  changes anything. Product line size table prefers diameter x length.
  Patient-specific orders per procedure (migration 065): each procedure can
  have a product catalogue (product lines, set in Master data), e.g. EVAR
  Gore = EXCLUDER, DRYSEAL, MOB and EVAR ALTO = ALTO. Choosing that
  procedure shows the catalogue per component in build-up order (main
  body, legs/limbs, extenders, sheaths, balloon, accessories) with search,
  stock and a quantity per product; one request can hold several products.
  The request page shows ordered/received per line and whether the order is
  complete, copies the lines for OBZ, lets you tick lines as ordered, and
  receives by scanning: each scan goes to the line with the same product
  (also via the catalogue number for products whose barcode was not known
  yet); a product not in the order is not booked. Catalogues imported: GORE
  EXCLUDER Conformable/EXCLUDER legs/DRYSEAL Flex/MOB (59) and Endologix
  ALTO with Ovation iX limbs and extensions, CustomSeal kit, Autoinjector
  (49); new location EVAR Kar. The edit page of an existing patient-specific
  order has a "Choose the supplier products" block: pick a catalogue (the
  order's procedure, or guessed from the description, e.g. "Gore") and the
  exact products; they become lines of the order, optionally replacing a
  free-text line that has nothing received yet. Orders overview: the lines
  of a patient-specific order are grouped under one header (patient,
  procedure, specialist, date, number of products, statuses, Open order),
  also when products were added later: one row per patient order (patient,
  procedure, specialist, date, products, statuses, catalogue numbers);
  clicking it opens the order page. A whole patient order can be edited from its page: details for all
  lines, quantities (not below what was received), removing lines with
  nothing received, and adding catalogue products, in one transaction.
  On the order page, product names open the product page; products in an
  open patient-specific order show as "On order" everywhere, and the product
  page lists its patient-specific orders. Returns of patient orders
  (Transfer & Returns, migration 066): in Return mode a block lists patient
  orders with items still present; choosing one shows per item and lot
  whether it was used (with date and specialist from Usage), returned or
  is still present; scanning returns only items of THAT order (never an item
  with the same lot from another order; anything else is refused and
  nothing is booked); "Keep the rest as stock" closes the order (status
  "In stock"). Goods receipt has a "Patient-specific order" block with the
  orders that still expect items; choosing one shows ordered/received per
  line and sends what you scan to that order (all or nothing), booked on the
  location chosen there (e.g. EVAR Kar) instead of always the warehouse;
  also works for older single orders with a free-text description. The
  patient number is no longer hidden for the shared Stocuro (scan) account
  (still hidden for guests); the product page shows it with its
  patient-specific orders.
- **v1.1.9 — Scan account: name instead of badge; Refill shows what is on order; patient-specific orders.** When the shared scan
  account asks for the staff badge and the badge is not at hand, you can type
  your name instead and pick it from the list (active colleagues with a
  valid licence; `api/scanronde_namen.php`). The server checks the name just
  as strictly as a badge (active account, valid licence); a scanned badge
  always takes precedence. The audit log and the scan log (`bron = 'naam'`)
  record that the round was linked by name.
  Refill: products that must be ordered (Manual/One-off, not in the
  warehouse) are shown again per location and for the Noodset, in a separate
  block "Waiting for an order" with their order status (on order / partly
  received / still to order); they are not part of the pick list to scan.
  Hidden by default: "Show them here" in the 🛒 note shows them (and ⏳ with
  the number waiting on the location buttons) without losing scans.
  "One-off orders" are renamed to "Patient-specific orders" (🏥) throughout
  the app, and Orders has a filter "Patient-specific". Scanning without
  clicking: in every scan form the scanner is always listened to, wherever
  the cursor is (typing in another field stays there); a sticky scan bar at
  the bottom of the screen shows the last scan (green, orange "not on the
  pick list", red for an incomplete or unknown scan), the total and the Save
  button; in Refill the scanned product lights up in the pick list. Product
  line page: click a brand/product line (e.g. Supera) in the product overview
  or on a product page for one overview of the whole line - key figures, a
  size table (stock per diameter x length), products with their places,
  stock per location and cabinet, usage per month, lots by expiry date,
  orders and recent bookings. The search box in the sidebar is hidden (people
  used it to look for products). Guidewire guide (Products > Guidewires):
  every guidewire family with sizes, support/tip/glide scales, what to use it
  for, strengths and cautions, the stock per size and place, a size table, a
  navigate-to-support map and a "which wire do I need?" helper. Backups:
  automatic backups now run every hour while Stocuro is open, only when data
  changed, as one consistent snapshot; retention keeps every backup of the
  last 48 hours, the last of each day for 30 days and the last of each month
  for 12 months (both adjustable in Admin > Backups). Orders shows the
  supplier article number on each line instead of the order type column.
- **v1.1.8 — Faster scanning.** Opening a scan form (Use, Receive,
  Return/Move, Write off, Refill, cabinet count, stock-take, Recount) puts
  the cursor in the scan field right away, without scrolling the page. The
  live scan list scrolls along to the last scanned line and highlights it
  (also when the same product is scanned again further up the list). An
  incomplete scan gives a sound (two short low beeps) and a warning in the
  live scan list: lot number missing for a lot-tracked product, expiry date
  missing for a product that normally has one, or an unknown barcode.
  Tasks: "Past expiry" shows all items at once, sorted by location and
  cabinet. Product page: the "show locations" button on lots is gone, the
  "Located in" column already shows where each lot lies. Product edit form:
  the Noodset (emergency stock) has its own Min/Max block; the location
  fields above it now cover the regular cabinets only, so nothing is counted
  twice.
- **v1.1.7 — Noodset.** The emergency-stock cabinet in the Container is
  called "Noodset" (was "Noodbak"; migration 062 renames it, places, stock
  and history follow). The Noodset is a choice in every scan form (Use,
  Receive, Return/Move, Write off) and now also in Refill, with its own pick
  list of what is missing in the Noodset. An emergency-stock cabinet now
  triggers a refill on its own: an empty Noodset shows up in Refill even
  when the location as a whole is still at its level.
- **v1.1.6 — Where does each lot lie.** Product page: lots in stock get a
  "Located in" column ("Container › Noodbak 🚨 ×1"), and the expanded lot
  shows location, cabinet and quantity, with emergency stock marked. "Stock
  by location" lists all cabinets of the product, with the Noodbak marked in
  orange. Tasks: "Past expiry" and "Expiring soon" show the cabinet too.
  The shared scan account (Stocuro) now has the Move advice screen itself,
  not only the Home widget (read-only; moving still asks for the staff card).
- **v1.1.5 — V2 step 1e: cleanup; step 1 complete.** No visible change. One
  table `locaties` for all locations (replaces `locatie_instellingen` and
  `locaties_extra`; keys unchanged, so cabinets, places and count dates keep
  matching). The V1 storage is gone: `artikel_locatie_extra` and the columns
  `min_/max_/locatie_<slot>` on `artikelen` (migration 061);
  `includes/plekken.php` no longer writes twice. Field names like `min_ik`
  remain as form/API names. `tests/plekken_sync.php` is replaced by
  `tests/plekken_integriteit.php`. The snapshot is identical to v1.1.4.
  Maintenance scripts in `migratie/` follow the new storage; the old import
  SQL files are marked as historical.
- **v1.1.4 — V2 step 1d: emergency stock and carts with drawers.** Cabinets
  get two flags and a parent (migration 060). The Noodbak is a cabinet in the
  Container again, marked as emergency stock: usage takes it last, refills
  fill it first. The "Noodbak" button in the scan forms stays and books on
  that cabinet (also stock checks, lot choice and negative-stock correction
  in the scan forms follow the cabinet). Places, stock and history moved
  along; stock per product is unchanged. Only real Noodbak places (with a
  cabinet or a min/max) are converted: empty 0/0 places that the edit form
  used to create for every saved product are dropped, and the edit form no
  longer creates empty places. The Regenboogkar is a cart with five
  drawers: Tasks and stock-take show the drawers under the cart (the cart
  itself is not counted), Admin -> Locations indents them and has a
  "belongs to" choice. New `tests/noodvoorraad_test.php`.
- **v1.1.3 — V2 step 1c-2: a product can lie in several cabinets.** Each
  cabinet has its own min and max; the location adds them up for ordering
  (migration 059). Counting or stock-taking a cabinet now compares with the
  stock of that cabinet only, so another cabinet with the same product is
  never emptied again (this replaces the v1.0.75 workaround). A product found
  in a cabinet where Stocuro did not expect it is counted there and taken
  out of the other cabinet ("count and move"); it gets the cabinet as an
  extra place. Receipts and refills go to the cabinet that is most short.
  Changing the fixed cabinet or removing a cabinet moves the stock along.
  Product page: stock per cabinet and "Manage cabinets" (add a cabinet with
  min/max, change min/max, choose the fixed cabinet, remove). Admin ->
  Locations and Refill show the stock per cabinet. New
  `tests/meerdere_kasten_test.php`.
- **v1.1.2 — V2 step 1c-1: every booking belongs to a cabinet.** No visible
  change. `transactielog.kast_id` (migration 058; existing bookings get the
  product's current fixed cabinet, which reflects today's situation).
  Stocuro picks the cabinet itself: incoming to the fixed cabinet, outgoing
  from the cabinet holding that lot (fixed cabinet first, split over
  cabinets if needed), a negative-stock correction to the cabinet that went
  negative. Stock per location stays the sum over cabinets; all screens are
  unchanged (snapshot identical). New `tests/kast_voorraad_test.php`.
- **v1.1.1 — V2 step 1b: min/max/cabinet per location in a real table.**
  New table `product_plek` (product, location key, cabinet, min, max; the
  database refuses min > max or negative numbers) and every cabinet as a row
  in `kasten` (migration 057, filled from the V1 data). `includes/plekken.php`
  now reads only from the new table and still also writes the old V1 columns,
  so going back to v1.1.0 remains possible; `tests/plekken_sync.php` checks
  that both stay equal. The snapshot of everything that depends on
  locations, cabinets and min/max is identical to before v1.1.0. One small
  difference: a cabinet now keeps existing when its last product leaves; an
  empty cabinet can be removed under Admin -> Locations.
- **v1.1.0 — Start of V2: one access layer for min/max/cabinet per location.**
  No visible change. All code now reads and writes the "place" of a product
  (min, max and fixed cabinet per location) through `includes/plekken.php`;
  only that file knows how it is stored (still the V1 columns and
  `artikel_locatie_extra`). This is step 1a of the V2 plan in
  `V2-NOTITIES.md` (stock per cabinet). New `tests/`: a characterization
  snapshot of everything that depends on locations/cabinets/min-max
  (identical before and after this change) and a write test for editing,
  stock-take, min/max advice, new/duplicated products and renaming cabinets,
  run inside a rolled-back transaction.
- **v1.0.84 — Tasks reworked: a daily spot check instead of overdue cabinet counts.**
  Counting every cabinet every 3 months turned out not to be feasible. Lab
  tasks now show: a daily spot check of 5 products (the same list for
  everyone, chosen from data up to yesterday: longest unchecked, picked most
  often since, highest value, with a small daily rotation; products checked
  in the last 30 days are skipped), each with a Count button that opens
  Recount and returns to Tasks, ticked off with who and when; "count a
  cabinet or shelf when you have time" per location, with when each cabinet
  was last fully counted; past expiry (write off) and expiring within 30
  days (use first). New shelf count: only the scanned products are compared,
  the rest of the cabinet is left alone and the cabinet does not count as
  fully counted. New table `controle_log` (migration 056, back-filled from
  earlier counts) records every check, also when nothing differed. Admin
  tasks in the same card style, with a filter per missing field for
  incomplete products. The home screen counts open spot-check items instead
  of overdue cabinets.
- **v1.0.83 — Refill in the same style as Use and Receive.** Key figures at the
  top (products, items to pick, locations short), notes as calm info boxes,
  then three numbered steps: 1) choose the location (buttons show how many
  products are short there), 2) a pick list for that location with photo,
  route "Warehouse: cabinet → Location: cabinet", "now X of max Y" and the
  amount to add, sorted by warehouse cabinet; it ticks off live while you scan
  (partly/complete, progress bar), shortages the warehouse cannot supply are
  listed separately as a warning, 3) scanning with the live scan list. After
  saving, the updated list reloads with a confirmation card instead of a
  pop-up, and the chosen location is kept.
- **v1.0.82 — One house style; Recent transactions and One-off order reworked.**
  A central style block gives every page the same look (font, rounded inputs
  with a focus ring, primary/secondary buttons, pill-shaped filter and tab
  buttons, calm back button, rounded tables, error messages as a box).
  Cabinet count, Inventory and the scan part of Refill now use the numbered
  steps and the live scan list. Recent transactions: cards per scan action
  grouped per day, filter buttons per type with counts, search by product,
  lot, person or location, product summary with photos, edit inside the card,
  "show more". Old counts without a batch id are shown as one card per round;
  new counts, inventories and recounts get one batch id. One-off order: only
  specialists (a lab technician only for a procedure that allows it, also
  enforced on the server), numbered steps, server refusals are shown instead
  of "requested". Lot overviews use the current product name. The live scan
  list no longer warns about stock in a warehouse managed by Logistics.
- **v1.0.81 — Home screen redesigned.** A welcome bar with greeting, date and
  large quick buttons (Usage, Receive, Refill, Search products, depending on
  rights); four key figures for today (to refill, to order, expiring within
  30 days, open tasks) from one light call (`api/home_kpis.php`,
  `includes/home.php`); cards in one style with a counter in the header,
  product lists with photos, top scanners as bars with medals, compact "all
  good" lines instead of empty blocks. Action cards (expiry risk, relocation
  advice, tasks) come first, information below. Incomplete product data is
  shown under Tasks but no longer counted as an open task.
- **v1.0.80 — Scan forms rebuilt (Usage, Receive, Transfer/Return, Write-off).**
  A live scan list next to the scan field shows what Stocuro recognises while
  you scan (`api/scan_preview.php`, books nothing): photo, name, count, lot and
  expiry per product+lot, with warnings for unknown barcodes, expired or
  nearly expired products and products that Stocuro does not have at the
  chosen location, plus ✕ to remove one scan. The save button says exactly
  what will happen ("Register 5 units used at Container"). Forms are laid
  out in numbered steps, the note is a collapsible field, and a green
  confirmation with "New scan round" replaces the pop-up. Transfer/Return:
  two large mode buttons, from → to side by side (same location blocked),
  reason as choice buttons per mode.
- **v1.0.79 — Recount one product at one location.** A "Recount" button per
  location on the product page (and per lot under Reporting → Shelf life)
  opens a scan screen for just that product: scan every unit you find at
  that location, check the comparison per lot, then save. Missing units are
  booked as count shortage, extra units as surplus ("Hertelling door ...").
  Other products and unknown barcodes are reported and ignored; "Nothing
  found" writes off everything after confirmation. Same rights as the
  cabinet count; the scan account needs the staff pass; scans count as
  "checking" (`api/hertelling.php`, `includes/hertelling.php`).
- **v1.0.78 — Scan counts are real scans.** Every successful scan round
  (receive, use, write-off, transfer/refill, cabinet count, inventory) is
  logged in the new `scan_log` table (migration 055) with the number of
  barcodes scanned: a box barcode counts as one scan, the staff pass and
  unreadable lines do not count, and a round that first hits an unknown
  barcode counts once, when it succeeds. Leaderboard, Team and the home
  widget count these scans instead of booking rows (an inventory books one
  row per lot for many scans, a transfer counted twice). History was
  reconstructed from the existing bookings.
- **v1.0.77 — Usage trends redesigned.** Key figures at the top (usage this
  month with value and change vs last month, most used category, expired
  write-offs, used just in time), usage per month as columns (click a month),
  usage per category and the 10 most used products (90 days) as ranked bars,
  corrections and write-offs in one compact table, slow movers trimmed to a
  top 10 with "show all". Inventory bookings (setting up cabinets) are kept
  out of the count corrections and mentioned separately; slow movers explain
  that they only mean something after 90 days of data.
- **v1.0.77 — Reporting rebuilt.** One Reporting section with real reports,
  all figures from one call (`api/rapportage.php`, `includes/rapportage.php`):
  Overview (six key figures that open their report, plus a "needs attention"
  list: expired lots, lots expiring within 30 days, empty positions, manual
  orders, long-open orders, relocation advice, products without a price),
  Stock (value per order type, location and category; most valuable
  positions), Usage (the usage trends, plus cost per procedure and per
  specialist), Shelf life (stock value per expiry window, every lot past or
  within 90 days of expiry), Orders (to order now with an order button, open
  orders, average lead time), Data quality (score, per check, products to fix
  with an edit button), Team and Licence. Tiles and attention points switch
  tabs inside Reporting; only real actions open another screen. Print button
  prints the active tab. Stock can now open with a preset filter.
- **v1.0.76 — Order type visible in the overviews; readable product names.** Stock, Products,
  Refill, Overview and Availability show the order type (Automatic / Manual /
  One-off) as a coloured badge. The product list can also be filtered on order
  type, and the stock search matches it. In these overviews and in Orders the
  product name now sits on its own full-width line, with the details on the
  line below, so long names stay readable. A larger product photo sits at the
  front of each row, spanning both lines (new endpoint `api/product_fotos.php`
  supplies the photos for Orders). The product list of a cabinet under
  Locations uses the same layout and shows the order type too. The layout is
  now the standard for every product list: a table only needs the class
  `naam-boven`; a MutationObserver on `#content` applies it and fills in
  missing photos. Also applied to Tasks, Expiry dates, Lot tracking, Expiry
  focus, Usage, Trends, Min/Max advice, Relocation advice, Category detail
  (now without price/value), News, Manufacturer detail, one-off order items
  and the count/inventory screens. Refill no longer lists Manual or
  One-off products that the warehouse does not have: those need ordering, so
  Refill shows how many there are with a button to Orders. Price and value
  columns are gone from the list overviews (Stock, Products, Overview,
  Availability) for every account; the product page shows prices for every
  account, including the shared scan account.
- **v1.0.75 — Inventory: products kept in more than one cabinet.** When an
  inventory scans a product whose fixed cabinet is another cabinet in the same
  location, that cabinet stays the fixed cabinet and the scanned quantity is
  added to the existing stock, max and min (shown as "current + scanned =
  total"). Previously the product was always moved, which booked away the stock
  in the first cabinet. A per-product "move to this cabinet" checkbox in the
  review step keeps the old behaviour for products that really moved.
- **v1.0.74 — Inventory in parts ("add to an earlier inventory").** A large
  cabinet no longer has to be done in one go. With the new checkbox, products
  already in the cabinet get the scanned quantity added to their current stock
  and max (shown as "current + scanned = total"), products of the cabinet that
  are not scanned stay untouched (no "not found", nothing booked away), and
  products not yet in the cabinet are counted as usual.
- **v1.0.73 — Inventory: new min defaults to the new max.** In the review
  step of a cabinet inventory, the min field is pre-filled with the new max
  (the counted quantity) and follows it while you adjust the max, until you
  change the min yourself. Emptying the field still keeps the current min.
- **v1.0.72 — Larger backup uploads in Docker.** The Docker image raises
  PHP's upload limit from 2 MB to 64 MB, so a backup (a few MB gzipped) can
  be uploaded under Beheer -> Back-ups and restored. Rebuild the image once:
  `docker compose up -d --build`.
- **v1.0.71 — Units per internal logistics code.** An internal code (e.g. the
  hospital warehouse's article number) can stand for a box or pack instead of
  a single unit. The new field "Units per internal code" next to the internal
  logistics code says how many: scanning the code then books that many units
  at once (receipt, transfer, usage, count), and the product page shows e.g.
  "10000548: box of 25 units". Data quality (incomplete product data) gets a
  new item, "Box packaging does not match internal code", when the code is per
  box but Stocuro has no box packaging, or a different box size. Migration 054.
- **v1.0.70 — Duplicate "Manual Order" menu item removed.** It opened the
  same page as Orders under Dashboards; ordering goes through the "To order"
  filter there.
- **v1.0.69 — Products and Locations read-only on the scan account.** The
  shared scan account can search products, open the product page (where it
  lies: location, cabinet, stock) and view Locations with their cabinets and
  contents. It cannot change anything: edit buttons are hidden and the
  server keeps refusing product and location changes. Users without admin
  rights who have the Locations screen get the same read-only overview
  (under Dashboards); value columns stay hidden on the scan account.
- **v1.0.68 — Top scanners merge renamed users.** Scans made before a
  user was renamed were still counted under the old name, so the same
  person appeared twice in Top 10 Scanners (e.g. "rutgersh" and
  "HarmKlaas Rutgers"). The scan ranking now follows the rename history,
  like the procedure ranking already did; "scanned by" in Recent
  transactions and on order pages shows the current name as well.
- **v1.0.67 — Cabinets: view contents, add new ones; no prices on the scan
  account.** Under Admin → Locations the product count of a cabinet is
  clickable and expands the products in it (photo, category, manufacturer,
  stock, min, max, status; click through to the product). New, still empty
  cabinets can be created per location (migration 053) -- they appear in
  the Stock-take cabinet list right away -- and an empty cabinet can be
  removed again; renaming carries them along. The shared scan account no
  longer sees prices or stock values (Home expiry widget, stock table value
  column, product page).
- **v1.0.66 — Delete an order.** The order page has a "Delete order"
  button. You pick a reason (mistake / not available / other) and can add
  an explanation; the audit log keeps the whole order plus the reason.
  Stock already received stays. With "not available", users who may edit
  products can also set the product to Not available, so it no longer
  returns to the order list. On the scan account the staff badge is asked,
  as for every order action.
- **v1.0.65 — Deleting a receipt scan reverts the order.** A receipt scan
  books its quantity on the open orders (oldest first). Deleting that scan
  in Recent transactions, or lowering its quantity, now reverts exactly
  that booking, so an order goes back from "Fully received" to "Ordered" or
  "Partially received" (and loses its receipt date when nothing is left).
  Raising the quantity books the extra pieces. The link between scan and
  order is stored from now on (migration 052); for older receipts the app
  uses the orders of that product received at or after the scan.
- **v1.0.64 — Recent transactions under Data quality.** The screen for
  correcting or deleting scan actions from the last 7 days (Recent
  transactions, under Dashboards) now also has an entry under Admin →
  Data quality.
- **v1.0.63 — Order list follows the room minimum; min may not exceed max.**
  For manually ordered products that are not stocked in Storage, the order
  list now uses the same rule as refilling: a room with a minimum triggers
  an order once stock drops below that minimum (a room without one: below
  the maximum), and the order tops up to the maximum. A minimum above the
  maximum (e.g. min 2, max 1 -- shown as Low while nothing could be
  ordered) is now refused when editing a product, adding one or saving a
  stock-take, with an explanation.
- **v1.0.62 — Ordering on the scan account, with staff badge.** The shared
  scan account can now use To order, Open orders and One-off order. Every
  order action (placing, editing an order, one-off order) asks for the staff
  badge, like Material Usage; the order and the audit log are recorded in
  the badge holder's name. Patient numbers stay hidden on the shared
  account (anyone at the device can look along); editing a one-off order
  from that hidden view keeps the existing patient number.
- **v1.0.61 — Simpler Material Usage, fuller Home for the scan account.**
  Procedure type and Specialist are hidden on Material Usage by default
  (the server never required them); an admin can turn them back on under
  Admin → Master data. The shared scan account's Home now shows open orders,
  news, new products, top 10 scanners, tasks, transfer advice and expiry
  risk. It gets read-only access to that data only: the full screens stay
  out of its menu, writes stay blocked, and "see all" links only appear for
  screens it may open. Transfer advice now spans the full width (top 8),
  like expiry risk.
- **v1.0.60 — Stock counts keep the scanned barcode.** A stock-take or
  cabinet check booked the surplus without the scanned GS1 code, so the
  product page showed "No barcode (manual entry)" for lots that were in fact
  scanned. Surplus bookings now store the scanned code (as a receipt does).
  Bookings from before this version have no stored code; the label now says
  "No barcode stored" instead of suggesting manual entry.
- **v1.0.59 — Room minimum shown in the overviews.** Since v1.0.43 a room
  can have an optional minimum, but the stock overview, product page and
  Min/Max advice still showed "n/a" for every room. They now show the room
  minimum when one is set, and "–" (with a tooltip) when it is 0, meaning
  the room is refilled as soon as it drops below the maximum. The advised
  minimum stays "n/a" for rooms: the advice only calculates a maximum there,
  and applying it leaves a room minimum untouched.
- **v1.0.58 — Better lot/expiry reading without separators.** Scanners
  send no separator between GS1 fields, so the parser has to guess where a
  lot ends. A "240" (internal reference) is now only treated as a new field
  after at least 3 lot characters (lot `2024082701FG` was read as `20`), and
  an expiry date (17)YYMMDD stuck to the end of a lot is split off when no
  expiry was found yet (`450033709017310514` → lot `4500337090`,
  expiry 14-05-2031).
- **v1.0.57 — Backups include files.** Backups from the admin panel now
  also contain `uploads/` and the installation's license secret, and
  restoring puts them back (the secret only when it differs, e.g. on a new
  installation, keeping the old one next to it). Database passwords
  (`config/database.local.php`, `.env`) are deliberately not included.
- **v1.0.56 — Restore backups from the admin panel.** Admin → Backups gets
  "Restore" per backup (confirm with the backup's date and your password)
  and "Upload a backup". Restoring first makes a safety copy, blocks
  saving for a few seconds, loads the backup into temporary tables and
  swaps them in with one atomic rename — a failure while loading leaves
  the current data untouched. Foreign keys keep their names and
  migrations run afterwards, so older backups work with the current
  version. Backups from a newer Stocuro version are refused.
- **v1.0.55 — Backups in the admin panel.** Admin → Backups: a complete
  database backup is made automatically every day (in the background on
  the first visit of the day, no cron or server tools needed — works on
  any hosting), plus "Make a backup now", download, delete and a retention
  setting. The dump is made in PHP, checked for completeness, and stored
  in `backups/` (blocked from browser access). Admin-only; downloads are
  recorded in the audit log (migration 051).
- **v1.0.54 — Daily automatic backup.** `scripts/backup.sh` makes one
  database dump plus a copy of uploads/config per day, checks the dump is
  complete, keeps 30 days and is meant to run hourly from cron (it skips
  once today's backup exists). See DOCKER.md, "Backups".
- **v1.0.53 — GS1 codes with parentheses.** A GS1 code typed or pasted
  as printed under the barcode, e.g. `(01)00891375002092(17)261120(10)244731`,
  is now recognised everywhere: in scan fields (EAN, lot and expiry date),
  in the EAN field and in the GS1 field of Add Product. Scanned codes
  (without parentheses) work as before.
- **v1.0.52 — "For now without lot" option.** A fourth lot-tracking
  choice on the product page: "For now without lot (still to be
  completed)". Scanning without a lot is allowed (like "never has a lot"),
  but the product stays under Incomplete product data on the admin Tasks
  screen ("Lot registration still to be completed") until an admin sets
  the real lot tracking (migration 050).
- **v1.0.51 — Check sizes in the product name against the properties.**
  While editing a product or adding one, a warning appears under the name
  when the sizes in it (diameter x length x shaft, French size, length in
  cm) don't match the filled-in properties — catching typos such as
  "3.0mm x 1200mm". Existing products with a mismatch appear under
  Incomplete product data on the admin Tasks screen ("Name and sizes
  differ").
- **v1.0.50 — Brand / product line field.** Products get a separate
  "Brand / product line" field next to the manufacturer (migration 049):
  the manufacturer is the company (BD, Medtronic), the brand is the
  product line (Fluency Plus, Revello, Mustang). Editable on the product
  page and in Add Product with suggestions from existing brands, shown on
  the product detail page, and part of the product sort order
  (manufacturer, category, brand, diameter, length, name).
- **v1.0.49 — Rename cabinets under Admin → Locations.** A new Cabinets
  section lists the cabinets per location with their number of products.
  Renaming a cabinet only applies within its location, updates the
  cabinet location of every product in it and keeps its last count date.
  Renaming to a name that already exists in that location merges the two
  (after confirmation; the most recent count date is kept).
- **v1.0.48 — Storage managed by Logistics for Automatisch products.** New
  option on the storage location (Admin → Locations): "Automatisch
  products are managed by Logistics". When on, the storage stock of
  products with order type Automatisch is unknown and unlimited: refilling
  rooms is always possible (no shortage warning), a transfer from storage
  only books the "in" at the room (unless units you ordered yourself are
  still there — those go first), the storage order list disappears, and
  these products are skipped by counts, stock-takes and min/max advice in
  storage. Receiving such a product into storage is only allowed when it
  is on order with you (your own extra order); otherwise it is refused
  with a hint to scan it when refilling the room. Handmatig products are
  tracked as before (migration 048). Also fixed: receiving an order could
  roll back a surrounding database transaction.
- **v1.0.47 — Every location has cabinets, including the cart.** Counting
  always happens per cabinet: the "whole location" option is gone from
  "Run a stock count anytime", and a location without cabinets yet shows
  up under "Stock counts due" as "No cabinets yet" with a button to set
  them up via Stock-take. The mobile cart now has cabinet locations too
  (e.g. drawers; migration 047): on the product page, in Add Product and
  in the stock-take.
- **v1.0.46 — Stock counts due per cabinet.** "Stock counts due" on the
  Tasks screen now lists overdue cabinets within a location instead of
  whole locations, each with its own last-counted date and Start count
  button. A cabinet name belongs to its location (Cabinet 1 in one room is
  not Cabinet 1 in another). Counting one cabinet (cabinet count or
  stock-take) marks only that cabinet; counting a whole location marks all
  its cabinets. Locations without cabinets, such as the cart, remain a
  single task (migration 046).
- **v1.0.45 — Refill list works without Overview rights.** The Refill
  button is shown to everyone who may transfer stock (including the scan
  account), but its data required the Overview screen, giving a 403. The
  stock table now accepts either right. Product names on the refill list
  are only clickable for users who may open the product page.
- **v1.0.44 — Shared scan account with staff badge.** Every installation
  now has a free scan account (username `stocuro`, password `stocuro` —
  change it under Admin → Users) for a shared scanning workstation. It can
  only use the scan screens (receive, usage, transfer, write off expired,
  cabinet count, stock-take) and every scan round requires a staff badge:
  scan the badge anywhere between the product lines, or scan it in the
  "Scan your staff badge" dialog that appears when it's missing. The
  booking is made in the name of the badge holder, who needs an active
  account with a valid license. User accounts have a new staff number
  field (the badge barcode). Regular accounts work as before. Sign-in now
  accepts a username as well as an e-mail address.
- **v1.0.43 — Optional min per room.** Every location now has a min again
  (migration 044), not just storage. Min 0 (the default, so nothing changes
  for existing products) keeps the par model: anything below the max is
  low and gets refilled. With a min set (e.g. needles, syringes, gowns that
  are used all week), a product is only low and on the refill list once
  stock drops below the min, and is then topped up to the max. The min can
  be set on the product page, in Add Product and in the stock-take review.
- **v1.0.42 — Stock-take on the admin Tasks screen.** Pick a location and
  an existing or new cabinet location, scan everything in it, review, and
  save. Every scanned product gets that cabinet location and a max equal to
  the counted amount (adjustable in the review step); the stock is booked
  the same way as a cabinet count. The min is left unchanged. Products
  registered in the cabinet but not scanned are listed: remove their
  cabinet location (stock untouched) or keep it (stock booked to 0). The
  cart has no cabinets, so there only the max is set.
- **v1.0.41 — Length added to the product sort order.** Products with the
  same manufacturer, category and diameter are now sorted by length (the
  `lengte_mm`/`lengte_cm` specification, numerically) before the name.
  The full order is manufacturer, category, diameter, length, name.
- **v1.0.40 — Product lists sorted by manufacturer, category and
  diameter.** Sorting by name alone didn't work: the diameter sometimes
  comes before and sometimes after the stent name, so matching sizes
  ended up far apart. Product search, the stock table, availability,
  min/max advice and cabinet counts now all sort by manufacturer, then
  category, then diameter (the `diameter_mm`/`diameter_inch`
  specification, compared numerically on its first number), and only then
  by name. Products without a manufacturer, category or diameter go to the
  end of their group.
- **v1.0.39 — "Duplicate" button on the product page.** Next to Edit, a
  new button opens Add product with every property of the current product
  already filled in: name, category and specifications, order type,
  price, manufacturer, article number, min/max and cabinet locations,
  units per box and lot-tracking setting. After saving, the photo and the
  per-location settings for extra locations are copied too. Only the
  identifying codes are left empty (EAN/GS1, box EAN and logistics code),
  since the copy is a different physical product and those codes must be
  unique. The button only shows for users who are allowed to add
  products.
- **v1.0.38 — Ubuntu Desktop guide rewritten as a clean, fresh-install
  flow.** All instructions for migrating from the old `chown -R 33:33`
  setup are gone (that version was never in real use). Step 4 now says
  explicitly that it has to run before `install.php`, and that the two
  generated `config/*.local.php` files (mode `640`, uid/gid 33) must keep
  the `www-data` group. With your own group on them the container can't
  read its database settings, and logging in fails with every password.
  A matching troubleshooting entry explains how to spot and fix this.
- **v1.0.37 — Ubuntu Desktop guide's permission fix simplified: share
  3 paths with a group instead of chowning the whole folder to uid
  33.** Asked directly by a user mid-setup: "a lot of hassle with
  permissions and users, is that really necessary?" It wasn't, fully —
  the previous version's `chown -R 33:33` on the entire project folder
  worked, but fought `git pull` on every update (git runs as the user,
  not uid 33, so it could no longer write into a folder it no longer
  owned), forcing a chown-back-and-forth around every single update.
  The container only ever needs to *write* to three things — `config/`,
  `uploads/`, and the project root itself (for `install.lock`) —
  everything else it only needs to read, which default `git clone`/
  unzip permissions already provide. New approach: confirm Ubuntu's
  long-standing `www-data` group (gid 33, reserved by default whether
  or not Apache is installed) with `getent group www-data`, add the
  user to it, and `chgrp`/`chmod g+w` only those three paths. `git
  pull` now works normally forever after this one-time setup — no more
  permission dance on updates, and "starting over" no longer needs
  `sudo` for the `rm -rf` either. Confirmed `www-data:x:33` actually
  exists before writing this, rather than assuming it. Documentation
  only, no app code changed.
- **v1.0.36 — the sidebar and content pane now scroll independently,
  and switching screens always jumps back to the top.** Reported as
  genuinely irritating by a user about to start using the app day to
  day: the left menu used to scroll away with the whole page, so a long
  dashboard pushed the nav out of reach. `.app-shell` (`style.css`) now
  fills exactly the remaining viewport height below the header, with
  `.app-sidebar` and `.app-main` each scrolling on their own inside
  that fixed space — the menu stays put, the content area scrolls on
  its own. `setRoute()` (`assets/js/app.js`), the one function every
  screen calls first, now also resets `.app-main`'s scroll position to
  the top on every navigation, so picking a new screen (e.g. Recent
  Transactions) never leaves you scrolled halfway down from whatever
  you were looking at before. Verified in a real browser against a
  throwaway install: scrolling the content pane leaves the header and
  menu untouched, and switching screens lands at the top every time.
- **Also in v1.0.36 — minimum password length lowered from 8 to 7
  characters**, across every place it's enforced: account creation
  during install, Admin → Users (both creating a new user and
  resetting someone's password), and a user's own password change on
  their profile page. Server-side checks, client-side validation, and
  every visible "(min. X characters)" label updated together (EN+NL).
- **v1.0.35 — Ubuntu Desktop guide's step 5 (`.env` setup) was still
  the one-line version while every other step had been fully spelled
  out.** Explained in full detail in chat for a user actually following
  along, then noticed the file itself hadn't been updated to match —
  this fixes that gap. Now shows the actual contents of `.env.example`,
  opening it in `nano` with the exact save/exit keys, generating a
  strong password with `openssl rand -base64 24`, and confirming the
  result with `cat`. Documentation only, no app code changed.
- **Also in v1.0.35 — new "Starting over with a completely clean
  install" section.** Asked directly by a user testing the Ubuntu
  Desktop setup: "can I just delete the stocuro folder to start fresh?"
  Answer is no, not on its own, and this was nowhere in `DOCKER.md`
  before — the database lives in its own named Docker volume
  (`stocuro_db_data`), separate from the bind-mounted project folder,
  so deleting the folder alone leaves the old database fully intact and
  silently reused by the next install. New section spells out the
  actual two-step procedure: `docker compose down -v` (the `-v` is what
  actually removes the volume — plain `down`, as already documented for
  a normal stop, deliberately leaves it alone) before removing the
  project folder itself (`sudo rm -rf`, since its ownership was changed
  to uid 33 in step 4). Documentation only, no app code changed.
- **v1.0.34 — Ubuntu Desktop guide's step 6 fully spelled out, and
  every code block in `DOCKER.md` now has proper syntax highlighting
  on GitHub.** Step 6 ("build and start") previously said almost
  nothing beyond the one command — now explains what `--build`/`up`/
  `-d` each actually do, how to watch progress (`docker compose logs
  -f`), and how to confirm both containers came up healthy (`docker
  compose ps`), with a direct pointer to the existing MariaDB-slow-
  startup troubleshooting note for anyone who hits it right at this
  step instead of having to go find it. Separately: every one of the
  22 code blocks across the whole file was untagged plain text, so
  GitHub rendered them with no syntax highlighting at all — all now
  tagged `bash` (or `text` for the one block that's actually sample log
  output, not a command to run), so the file reads properly and every
  command is cleanly copyable straight from the GitHub page, which is
  the whole point of a guide meant to be followed from a browser on a
  machine that has nothing else set up yet. Documentation only, no app
  code changed.
- **v1.0.33 — critical bugfix: `.env.example` never actually existed,
  so no Docker install — generic Linux, Synology, or Ubuntu Desktop —
  could ever be completed as documented.** Found while explaining step
  5 (the `.env` setup step) in detail: every Docker section in
  `DOCKER.md` says `cp .env.example .env` as its very first move, but
  that file was never created anywhere in this repository (or, as far
  as can be told, any shipped release — there's no packaging script
  that would have generated it separately). Running that command has
  always failed with "No such file or directory", for every Docker path
  documented since Docker support was first added. Added `.env.example`
  with the exact variables `docker-compose.yml` actually reads
  (`STOCURO_PORT`, `STOCURO_DB_NAME`, `STOCURO_DB_USER`,
  `STOCURO_DB_PASSWORD`, `STOCURO_DB_ROOT_PASSWORD`), with comments
  explaining each one and a suggested way to generate a strong password
  (`openssl rand -base64 24`). Also added `app/.gitignore` (`.env`) so
  this never propagates the other way — someone who got Stocuro via
  `git clone` (the Ubuntu Desktop guide's Option B) and later runs a
  careless `git add .` inside their own clone won't accidentally stage
  their real database passwords.
- **v1.0.32 — bugfix: the Ubuntu Desktop guide's `.git/.htaccess` step
  could fail with "Permission denied", confirmed by an actual user
  following it.** The guide's `cat > ~/stocuro/.git/.htaccess` assumed
  `.git/` was owned by the reader's own user — true for a plain `git
  clone`, but not if `sudo` was used for the clone itself (common habit
  right after a run of `sudo apt-get`/`sudo usermod` commands), or if
  this step is being redone after step 4 already chowned everything to
  uid 33. Fixed by switching that one command to `sudo tee ... >
  /dev/null` instead of `cat >` — writes the file regardless of current
  ownership, which is harmless here since step 4 re-chowns the whole
  tree to uid 33 right after anyway. Added a matching line to the
  troubleshooting section for anyone who already hit this before
  re-reading the updated step. Documentation only, no app code changed.
- **v1.0.31 — the Ubuntu Desktop guide's "get the files onto the
  machine" step is now fully spelled out, including a git-clone
  option.** Follow-up to v1.0.30: step 3 now explicitly creates the
  target folder (`mkdir -p`) and spells out two complete ways to fill
  it — unzipping a release zip (the normal customer path), or `git
  clone`ing the public mirror directly for anyone who doesn't want to
  wait for a zip, with a verification `ls` either way. Cloning via git
  surfaced a real, generic security consideration worth documenting
  properly rather than glossing over: a `.git/` folder left inside a
  web-served directory lets anyone reconstruct the entire commit
  history over HTTP (a well-known "git dumper" technique, not specific
  to this app) — so that option now includes closing it with its own
  `.htaccess` (`Require all denied`), the same pattern already used for
  `config/`, `includes/`, `sql/`, and `migratie/` elsewhere in this app.
  The ownership-fix step also now explicitly covers `git pull` as an
  update path alongside re-unzipping. Documentation only, no app code
  changed.
- **v1.0.30 — new "Running on Ubuntu Desktop" section in `DOCKER.md`,
  for anyone trying Stocuro on their own desktop/laptop rather than a
  dedicated server.** Covers the two things that are genuinely different
  there and nowhere else in the existing Docker docs: installing Docker
  Engine + the Compose plugin from Docker's own apt repository (not the
  outdated `docker.io` package or the sandboxed snap, which can silently
  hide the bind-mounted project folder from the container), adding your
  own account to the `docker` group so `docker compose` doesn't need
  `sudo` every time, and — the step most likely to get skipped — fixing
  ownership of the bind-mounted project folder to uid/gid 33 (`www-data`
  inside the container) before first run, since native Linux Docker uses
  real host user IDs with no automatic remapping the way Docker Desktop
  on macOS/Windows has. Also covers opening the right UFW port if a
  colleague on the same network needs to reach it, and why autostart
  after a reboot already works with no extra setup. The public
  installation guide on the website now links to this section
  alongside the existing Synology one.
- **v1.0.29 — a negative lot could still show up as "TEKORT" even
  though the overall stock total was already correctly back at 0.**
  Found through the user's own manual testing: receive one lot, then
  consume more of it than was ever received. The existing "don't let
  stock go negative" safety net (`voorkomNegatieveVoorraad()`) already
  corrected the EAN+location *total* back to 0 with a compensating
  booking — but that booking was always lot-less, so the one specific
  lot that actually went negative stayed negative in Lots in Stock (the
  `TEKORT` badge from v1.0.24), while Stock/Overview already showed 0.
  Two screens disagreeing about the same stock is exactly the kind of
  thing "stock can never be negative" is supposed to prevent — the
  coexistence of an aggregate-level fix and a lot-level symptom was the
  bug, not a deliberate tradeoff. Fixed by making the correction
  lot-aware: when the booking that triggered it had a known lot, the
  compensating correction is now booked **against that exact lot**
  (same lot number, same expiry) instead of lot-less, bringing it back
  to 0 directly. This is strictly more informative than before, too —
  Recent Transactions now shows *which* lot needed correcting, not just
  that the product's total needed one. As a consequence, this also now
  auto-resolves the older, deliberately-built multi-lot scenario from
  v1.0.24 (consumption booked against the wrong one of two lots, while
  the EAN total stayed correct) instead of just flagging it — stock
  never shows negative anywhere now, full stop. The `TEKORT` display
  itself stays in place as a defensive fallback (e.g. for data from
  before this fix), but is no longer reachable through Material
  Usage/Expired/Transfer/Returns in normal use. Also reported in the
  same conversation and verified working correctly already: a Stock
  Count shortfall (counted less than the system expected) does
  correctly reduce the recorded stock — confirmed end-to-end against a
  real database, including the combined case (over-consume a lot to 0,
  then do a stock count that finds nothing — no phantom "surplus"
  booking results, which is what the lot incorrectly sitting at a
  negative number used to cause once a stock count ran into it).
  Verified against a real database: single-lot over-consumption, the
  older two-lot wrong-lot-scanned case, a plain stock-count shortfall,
  and the combined over-consume-then-count case — all four now behave
  correctly with zero negative numbers anywhere.
- **v1.0.28 — Deploy-tooling note: the SFTP home directory is not the
  live web root (no app behavior change).** Found while deploying
  v1.0.27's own changelog update — see "SFTP deploy gotcha" in the
  deployment section below. Version bumped per the standing rule even
  for a documentation-only change (same as v1.0.16).
- **v1.0.27 — Verplaatsing, Retournering and Telling now get the same
  lot-safety as Ontvangst/Verbruik, closing a scanning-flow parity gap
  found during the same full-system audit as v1.0.26.** The lot-resolution
  logic (same-submission lot sharing, auto-pick when only one lot is in
  stock, FEFO when several are and at least one has an expiry, otherwise
  a blocking question) previously only existed inline inside
  `verwerkScan()` (Ontvangst/Verbruik). Extracted into one shared
  `losLottenOp()` (`includes/transacties.php`) and applied to
  `verplaatsing()`, `retournering()`, and `verwerkTelling()`
  (`includes/telling.php`) as well, each feeding it their own
  location-determination logic unchanged (smart-room pick for Verbruik,
  Berging-redirect for Retournering, fixed locations for Verplaatsing/
  Telling). Found a more serious variant specifically in Telling while
  doing this: counting a lot-tracked product without scanning its lot
  during a stocktake used the raw, unresolved scan to build the
  counted-vs-system comparison, which could book the real lot's stock as
  "fully gone" (a false shortage) while *also* fabricating a brand-new
  lot=NULL "surplus" group for the same count — silent data corruption
  with no error shown. Fixed by resolving lots before building the
  comparison, same as the other flows. Verified against a real database
  across all four flows: Ontvangst/Verbruik regression (unchanged),
  Verplaatsing/Retournering single-lot auto-resolve, Telling single-lot
  resolution (the critical case — a correct count now produces zero
  bookings, and a real shortfall books against the real lot instead of a
  phantom one), and FEFO resolution with two lots in stock.
- **Also in v1.0.27 — new Audit Log screen (Admin → Data Quality).**
  `includes/audit.php`'s `audit_log` table (orders, one-off orders,
  product/master-data edits, user/location/group management — anything
  without its own richer log) has existed since v1.0.6's user-tracking
  work, written to from roughly a dozen places, but was never shown
  anywhere — there was no way to actually look at it. Added the
  `audit-log` screen permission (group-configurable, same as Error Log),
  `api/audit_log.php`, and an Admin → Data Quality page with a flat,
  newest-first table and a client-side text filter (it grows faster than
  Error Log, so a filter earns its place immediately). No backend
  changes beyond splitting the existing timestamp into date/time columns
  for display, same as Error Log already does.
- **Also in v1.0.27 — CSV export added to Recent Transactions, Lot
  Tracking by Location, and Stock Value.** Requested as part of "more
  data for admins" during the same audit. Pure client-side export (the
  data driving each screen's table is already loaded in memory, so no
  new endpoint) via a small shared `exporteerAlsCsv()` helper
  (`assets/js/app.js`) — semicolon-delimited with a UTF-8 BOM, matching
  what Dutch-locale Excel expects by default on open. Stock Value gets
  two buttons (by location, by category) since those are two independent
  tables on that screen.
- **v1.0.26 — critical bugfix: the GS1 parser could fabricate a lot
  number out of thin air from a plain, un-prefixed barcode.** Found
  during a full-system audit requested after this session's lot-tracking
  work. `parseGS1Raw()`'s AI-recognition loop (`includes/gs1_parser.php`)
  scanned every position in a scanned string for anything that looked
  like a 2-digit AI code (`10`/`11`/`17`/`21`) or `240`, with no
  requirement that a real GTIN (`01` + 14 digits) be present anywhere
  first. A plain, unframed barcode with no GS1 structure at all — just a
  bare EAN or serial — can by pure coincidence contain one of those
  2-digit sequences as a substring, and the parser would then treat the
  rest of the string as a fabricated lot/expiry. Confirmed with real
  input: `12121212121212` (not a valid GTIN) produced a completely
  invented lot number `21212121212`, purely because `21` happened to sit
  at position 1. This is worse than "unrecognized" — a fabricated lot is
  never `NULL`, so it never trips the missing-lot check built earlier
  this session, and the same input always produces the same fabricated
  result, which can look deceptively consistent. This bug predates this
  session (it's in the originally-ported parser logic) but directly
  undermines the "product tracking is a must" requirement. Fixed with a
  gate: AI(10)/(11)/(17)/(21)/(240) are now only ever considered if a
  genuine GTIN (`01` followed by 14 digits) exists somewhere in the
  string — matching how every real combination barcode in this app's
  actual usage is structured. Verified against every real barcode
  example encountered this session (plain GTIN-only, full combination
  with lot+expiry, GS1 Digital Link URLs, a lot value that itself
  contains `21`/`240` as a coincidental substring) with zero change in
  output, and against the fabrication cases, which now correctly return
  no lot instead of a fabricated one.
- **Also in v1.0.26 — `voorraadLot()`'s new negative ("deficit") lots
  (v1.0.24) were polluting six admin dashboards that never expected a
  negative quantity.** Same audit as above. Actiecentrum, Vervaldatum Focus,
  Categorieën, Beschikbaarheid, the product list's "next expiry", and
  Voorraad Tabel all iterate lots to compute near-expiry risk, euro
  value at risk, and "soonest expiring" dates — none of them guarded
  against a lot with a negative quantity, so a deficit lot could
  silently subtract from a risk-value total or surface as a nonsensical
  negative count on an "attention needed" screen. New shared
  `voorraadLotPositief()` helper (`includes/voorraad.php`) excludes
  deficit lots for all six. Separately, "Vervaldatums & Lotbeheer" and
  "Lot-tracking per locatie" — which exist specifically to let an admin
  review every lot — were *recomputing* a misleading expiry-based status
  for a deficit lot (often just "OK"), silently hiding the one thing
  that screen most needs to show; fixed to preserve the `TEKORT` status
  instead of recalculating over it. The product detail page and the
  Stocktake lot-matching logic were already correct (they're supposed to
  see deficit lots) and are untouched. Verified against a real database.
- **v1.0.25 — Material Usage auto-picks the most sensible lot (FEFO)
  instead of asking, when it can.** Reported as friction: with multiple
  lots of a product in stock, a lot-less scan still had to stop and ask
  which one. Now, if two or more lots are in stock at the location and
  at least one has an expiry date, the system picks the lot that expires
  soonest — standard first-expiry-first-out stock rotation, and the
  defensible "most obvious" choice when one exists — and books it
  straight away with a clear audit note, no confirmation needed. It
  still asks when there's truly no signal to go on (none of the
  candidate lots have an expiry date at all) — a guess there would be
  fabricating data, not picking the obvious answer. Also fixed, found
  while building this: since v1.0.24 can surface a lot with a negative
  ("deficit") balance, the function that lists "lots in stock" for this
  exact purpose had to be tightened to exclude those — otherwise a
  shown-as-deficient lot could get offered right back as a pick for more
  consumption. If lot/expiry doesn't matter at all for a given product,
  the existing "Heeft nooit een lotnummer/vervaldatum" override (product
  edit screen) remains the right tool to stop being asked entirely.
- **v1.0.24 — a lot that goes negative while the product's overall
  stock stays positive was silently invisible in Lots in Stock.**
  Follow-up to v1.0.22, which fixed one source of a fake lot appearing
  in that view — this is the mirror-image problem: a *real* lot can go
  negative (e.g. consumption scanned against the wrong one of two lots
  belonging to the same product) while the product's total stays
  correct, because another lot covers the difference. `voorraadLot()`
  only ever showed groups with `huidig > 0`, so that negative lot just
  vanished — the lots you *could* see no longer summed to the real
  total, with no indication why. Fixed: a lot with a real lot number
  that's gone negative now stays visible with a new `TEKORT` status
  (distinct red badge), so it can be found and corrected by hand. A
  negative *lot-less* group is still hidden, deliberately — that's
  just the already-explained aggregate correction from v1.0.22, not new
  information. Verified against a real database with both cases side
  by side: the real-lot-negative case now shows and reconciles; the
  lot-less case stays hidden exactly as before.
- **v1.0.23 — bugfix: `migratie/leegmaken.php`/`leegmaken.sql` (the
  "wipe all data, keep accounts" reset script) was missing several
  tables added by later migrations.** Asked for the command to wipe
  everything except user accounts before re-testing; checking the
  script against the actual current schema turned up a real gap —
  `categorieen`/`categorie_specs`, `eenmalige_bestelling_items`,
  `onbekende_scans`, `minmax_advies_genegeerd`, `naam_hernoemingen`, and
  today's new `artikel_alternatieve_codes` were never added to either
  file as the schema grew. Worse than cosmetic: `eenmalige_bestelling_items`
  has a real foreign key to `eenmalige_bestellingen` (which *was*
  cleared), so running the old script left orphaned rows behind
  silently. Also split out a `groepen`/`gebruiker_groepen`/
  `groep_schermen`/`license_activations` cluster that needs to travel
  *with* `users` (kept by default) rather than always being wiped —
  otherwise a kept account would silently lose its group membership
  and license binding. Verified against a real database, populating
  every affected table and confirming both the default (keep accounts)
  and `--met-gebruikers` (wipe everything) modes clear exactly the
  right set, nothing orphaned.
- **v1.0.22 — the automatic "don't let stock go negative" correction no
  longer shows up as a fake lot.** Reported: when a booking would have
  pushed an EAN+location's stock below 0 (a count error, a missed scan,
  or stock refilled by hand without a matching database entry),
  `voorkomNegatieveVoorraad()` books a compensating correction back to
  0 — this always has to use lot=NULL, since there's no reliable way to
  know which specific batch the discrepancy belongs to. That correction
  reused the same transaction type as a *real*, user-initiated stocktake
  adjustment (`Telling: overschot`), and a real stocktake adjustment can
  *also* legitimately be lot=NULL (for a genuinely lot-less product) —
  so the two were impossible to tell apart afterwards. Result: the
  automatic correction showed up as a phantom "lot" in Lots in
  Stock/Expiry & Lot Management, and as a false entry in the "Missing
  Batch" task list — a problem nobody can actually resolve, since
  there's no real physical lot to go find. Fixed with a dedicated
  transaction type, `Correctie: negatieve voorraad` (migration
  `043_negatieve_voorraad_correctie_type.sql`): it still counts toward
  the overall stock total as before, but is now explicitly excluded from
  `voorraadLot()` and the "Missing Batch" task query. Verified against a
  real database: the automatic correction no longer appears in either
  place while the total stays correct, and a genuine lot-less product's
  real stocktake adjustment still shows up exactly as before.
- **v1.0.21 — a lot scanned elsewhere in the same submission now
  resolves a missing-lot line too, instead of always asking.** Reported
  after testing: a product with no prior lot history sailed through
  fine when a lot-bearing scan and a lot-less scan (e.g. a bare EAN
  without the GS1 batch/expiry block) for the same EAN were submitted
  together — but once that history existed, the exact same bare-EAN
  scan started getting blocked every time, even within one submission
  that also included a lot-bearing scan of the same product. Verwerkt
  as follow-up: `verwerkScan()` now also checks, for a missing-lot line,
  whether exactly one distinct lot was scanned for the same EAN
  elsewhere in the *same* submission (e.g. two combo barcodes plus one
  worn label that only has the bare EAN) and uses that — safe because
  it's the same physical scanning event, not a memorized guess; if two
  different lots appear in the same submission, it still correctly asks
  rather than guessing. Caught a real bug while testing this against an
  actual database: a purely numeric lot number (e.g. `2026050903`) got
  silently coerced into a PHP integer array key, crashing the booking
  step with a type error — fixed with an explicit string cast.
- **v1.0.20 — bugfix: adding an alternative code that looked like a URL
  silently failed to save.** `voegAlternatieveCodeToe()`'s conflict check
  queried `WHERE ean = :code OR doos_ean = :code OR logistiek_code = :code`
  — the same named placeholder three times in one query. This app runs
  PDO with `ATTR_EMULATE_PREPARES => false` (real server-side prepared
  statements, see `config/database.php`), and under that mode MySQL does
  not allow a repeated named placeholder — it throws `PDOException:
  SQLSTATE[HY093]: Invalid parameter number` on every single call,
  caught and surfaced as that same cryptic message. Fixed by giving each
  occurrence its own placeholder (`:code1`/`:code2`/`:code3`), all bound
  to the same value. Reproduced and confirmed fixed against a real
  MariaDB instance with the app's actual migrations and this exact
  PDO configuration, including the full add/duplicate-reject/lookup
  round-trip for a URL-style code.
- **v1.0.19 — bugfix: scanning a non-barcode QR code (e.g. an
  instructions-for-use link) crashed the whole submission.** Found while
  testing a real packaging example: some boxes carry a QR code that
  isn't a product identifier at all (a URL to the manufacturer's IFU
  page). `normalizeEAN()` correctly rejects such a string as "not a
  valid EAN" by throwing — right for the manual EAN entry field, but
  `lookupArtikelen()` and the unknown-scan handling
  (`maakArtikelenVoorOnbekendeRegels()`, `loggeOnbekendeScans()`, and the
  one-off-order equivalent in `includes/eenmalige_bestellingen.php`) were
  calling it directly on arbitrary scanned text, so that exception
  escaped uncaught and failed the entire scan batch — including any
  other, perfectly valid barcodes scanned in the same submission. Fixed
  by catching that case everywhere a raw scan line (not a known-good
  GTIN) gets normalized: `lookupArtikelen()` now treats a non-EAN-shaped
  scan as simply "not a piece/box EAN" and still checks it against
  alternative codes and the logistics code; the unknown-scan paths use a
  new shared `veiligeEanOfPlaatshouder()` helper that falls back to a
  deterministic placeholder for display instead of creating a garbage
  product. Practical effect: you can now register a stray QR code like
  that IFU link as an alternative code (v1.0.18) on the real product,
  and an accidental scan of it will no longer blow up the whole batch.
- **v1.0.18 — alternative barcodes/QR codes per product.** Some products
  carry more than one official barcode/QR code for the exact same single
  item — not a box/case variant (that's the existing Box EAN field), just
  multiple distinct codes that should all scan to the same product. New
  `artikel_alternatieve_codes` table (migration `042_alternatieve_codes.sql`)
  plus a repeatable "Alternative barcodes/QR codes" list on the product
  edit screen (add/remove, scan-or-type). `lookupArtikelen()` now checks
  these alongside the main EAN, box EAN, and internal logistics code —
  always counting as 1 piece, never a box multiplier. Adding a code is
  rejected if it's already in use anywhere else (own EAN, box EAN,
  logistics code, or another product's alternative code), so a scan can
  never resolve ambiguously.
- **v1.0.17 — scan a barcode to fill in lot/expiry, everywhere a lot can
  be edited by hand.** Follow-up to v1.0.15's missing-lot detection: the
  only way to resolve a missing lot used to be typing it in by hand. Now
  every place that has a manual lot/expiry field also has a "scan the
  barcode" field above it that fills both in automatically — the missing-
  lot panel at Goods Receipt/Material Usage, and the "Lots in Stock →
  Edit" form on the product detail page. Implemented via a small new
  read-only endpoint (`api/gs1_parse.php`) that reuses the real
  `parseGS1Raw()`/`pasGs1CorrectieToe()` server-side parser — no separate
  JS reimplementation that could drift from the actual scan logic. The
  scanned barcode itself is never booked directly; it only fills the
  existing lot/expiry fields, which stay freely editable either way.
- **v1.0.16 — deploy-tooling note: `sftp -b batchfile` silently blocks
  password auth.** Documentation-only, no app code changed. Recorded the
  `-o BatchMode=no` fix (see "SFTP deploy gotcha" below) after it caused a
  live site deploy to fail with a misleading "Permission denied" error.
- **v1.0.15 — missing lot number is now caught instead of silently
  booked.** Some products carry a second, "poorer" barcode next to the
  real GS1 combination code (GTIN+lot+expiry) — one without lot/expiry
  data at all. Scanning that one by accident during Goods Receipt or
  Material Usage used to book silently with an empty lot, which is a real
  traceability problem for lot-tracked products (mostly implants) but is
  completely normal for products that never carry a lot/expiry at all.
  The app now tells the two cases apart per product
  (`artikelen.lot_tracking`, migration `041_lot_tracking.sql`): either
  learned automatically from scan history (has this EAN ever had a real
  lot before?), or set explicitly — "always has a lot" / "never has a
  lot" — on Add Product, when describing an unknown scan, or afterwards
  on the product edit screen. When a scan is missing a lot for a
  lot-tracked product, Goods Receipt/Material Usage now blocks and asks:
  at Material Usage, if exactly one lot of that product is currently in
  stock at that location it's resolved automatically (unambiguous); if
  not, you pick from what's in stock (or confirm "unknown"); at Goods
  Receipt you enter the lot/expiry by hand or confirm the packaging truly
  has none. Scoped to Goods Receipt and Material Usage only (where this
  was reported) — Transfer/Returns/Stock Count are unaffected.
- **v1.0.14 — stale WooCommerce/webshop references cleaned up.** Follow-up
  to the webshop retirement (site-only at the time, so not previously
  reflected here): the status banner above, the license-model section,
  "Vendor-only tooling", and "Status of this repository" all still
  described a self-service WooCommerce checkout and webhook that no
  longer exist. Reworded to describe the actual current process (quote +
  invoice, hand-generated activation codes) without touching any code.
  No behavior change; documentation-only.
- **v1.0.13 — vendor signing key rotated.** The Ed25519 private key used
  to sign activation codes (see "Licensing & self-hosted distribution"
  below) could no longer be located — not in this repo (by design), not
  elsewhere on the vendor's machine, no record in the password manager. A
  fresh keypair was generated at no cost, since no real customer has ever
  been issued a code signed with the old key (see `includes/license.php`,
  the note on `verifieerVendorToken()`). `config/license.php`'s
  `public_key_b64` now holds the new public key; the new private key
  lives only in `vendor-tools/` on the vendor's own infrastructure, never
  in this codebase. No effect on existing installations: every
  installation's own free-user token is signed locally (HMAC,
  `config/instance.local.php`), entirely independent of this vendor key.
- **v1.0.12 — code comments cleaned up, part 2 (the long tail).**
  Finishes what v1.0.11 started: the remaining ~220 migration-number/
  maintainer-name references that were woven into the middle of a
  sentence rather than a simple removable prefix (e.g. "zie migratie
  004/019", "Harm's punt", "op Harms verzoek") have now been rewritten
  by hand, one at a time, preserving the substantive reasoning. Caught
  and fixed a self-introduced bug along the way: a first automated
  attempt at this blindly capitalized every comment line it touched,
  corrupting unrelated text — reverted before anything was committed,
  then redone correctly. No behavior change; comment-only. Verified
  with `php -l` on every file and a build-check on `app.js`.
- **v1.0.11 — code comments cleaned up for the public repo.** The
  codebase carried ~800 development-process comments referencing
  internal migration numbers and the maintainer by name (e.g.
  "Migratie 026, op verzoek van Harm: ..."), left over from how this
  project tracked its own build history. On a now-public repo that
  reads as process noise rather than documentation. Stripped the
  migration-number/name-attribution prefix from ~580 of these
  (mechanically, verified with `php -l` on every file and a syntax
  check on `app.js`), keeping the substantive reasoning that followed
  each one — the "why", not the "who asked". No behavior change
  whatsoever; comment-only. The remaining ~220 have the reference woven
  into the sentence itself (not a simple prefix) and are being cleaned
  up by hand as a follow-up, not left for a future automated pass.
- **v1.0.10 — canonical domain fix (Seobility report).** Every visit to
  `stocuro.com` — with or without `www.`, over `http` or `https` — used
  to return its own `200 OK` instead of redirecting to one canonical URL
  (duplicate-content signal for search engines). Added a
  `website/.htaccess` (deploys flat into the combined web root) that
  301-redirects every variant to `https://stocuro.com/` in a single hop.
  Also fixed ~180 internal links (the "Get Stocuro"/shop link in
  `build-site.js` and the header logo link in `app.php`) that pointed at
  `https://www.stocuro.com/` instead of the canonical non-www form the
  rest of the site already used in its `canonical` tags and
  `sitemap.xml`.
- **v1.0.9 — index.php entry point for standalone installs
  (Docker/Synology/own server).** Visiting the bare domain or IP on a
  fresh standalone install used to hit a blank page or a 404, since the
  distributed ZIP had no `index.php`/`index.html` at all — you had to
  already know `/install.php` was the URL to type. The new `index.php`
  redirects a bare visit to `install.php` before the app is set up, or to
  `login.php` afterward (which itself already redirects to `app.php` if
  there's a valid session). **Not** included in the combined
  stocuro.com/One.com deployment (where the landing page's own
  `index.html` should load at `/`) — delete `index.php` there, see step 9
  of the installation instructions below. Docker/Synology instructions
  updated to reflect the simpler bare-URL flow.
- **v1.0.8 — Live progress during "building the database" step of the
  installer.** Previously, if `install.php` had more than a couple of
  pending migrations to run, the browser just showed a blank page until
  every migration finished — with 40+ migration files on a fresh install,
  that could be an uncomfortably long wait with no feedback. Now, if
  there's actually work to do, the installer shows a live-updating log
  (each line appears the moment that migration runs, no JavaScript
  required — plain `flush()`) with a "N migrations to go" counter, and a
  manual "Continue →" link once it's done. Deliberately not an
  auto-refresh: if a migration genuinely fails, auto-continuing would just
  retry the same broken step forever. If there's nothing pending — the
  normal case on every page load after the first — behavior is unchanged:
  silent and instant.
- **v1.0.7 — Bugfix: 3 migrations (032, 035, 040) never recorded as
  applied, causing migration 040 to fail permanently on any install with
  more than one setup request.** Every migration file registers itself
  in `schema_migrations` at the end of the file, once it has run — that
  final `INSERT` line was missing from three files. 032 and 035 use
  `CREATE TABLE IF NOT EXISTS` so re-running them silently did nothing
  harmful, but 040 does a plain `ALTER TABLE ... ADD COLUMN`, which is
  not safe to re-run: since `install.php`'s "run pending migrations"
  step re-executes on every page load until the first account is
  created, any install that spanned more than one request while
  migrations were pending (a page reload after fixing something,
  interrupted connection, ...) would re-attempt 040, fail with
  `Duplicate column name 'transactielog_id'`, and get permanently stuck
  — 040 would fail identically forever after that, since it can never
  reach the point where it records itself as done. All three files now
  end with the missing `INSERT INTO schema_migrations` line, matching
  every other migration. **If you're upgrading an existing self-hosted
  installation** (including a One.com one) that has already run
  migration 040 successfully at some point, its `schema_migrations`
  table is very likely missing rows for `032_eenmalige_bestelling_items.sql`,
  `035_gs1_correcties.sql`, and
  `040_eenmalige_bestelling_item_transactielog_koppeling.sql` even
  though the underlying tables/columns already exist — upload this
  version's files, then run this once against your database (via
  phpMyAdmin or similar) *before* opening `install.php`, so it doesn't
  try to re-apply them:
  ```sql
  INSERT IGNORE INTO schema_migrations (migratie) VALUES
    ('032_eenmalige_bestelling_items.sql'),
    ('035_gs1_correcties.sql'),
    ('040_eenmalige_bestelling_item_transactielog_koppeling.sql');
  ```
  (`INSERT IGNORE` makes this safe to run even if one of the three
  happens to already be recorded.)

- **v1.0.6 — Synology permissions fix confirmed and documented.**
  `chown` alone wasn't enough on a real Synology install (a DS1525+): if
  the extracted release's directories aren't marked executable,
  `www-data` still can't traverse into them even after taking ownership,
  and Apache fails the whole site with
  `pcfg_openfile: unable to check htaccess file, ensure ... '/var/www/html/'
  is executable`. `DOCKER.md`'s Synology section now documents the
  confirmed fix (`chown -R 33:33` **and** `chmod -R u+rwX,g+rX,o+rX`
  together), how to check what the container actually sees
  (`docker exec ... ls -ld`), and the Windows-ACL fallback if permissions
  look correct but access still fails. Documentation only.

- **v1.0.5 — Bugfix: `db` container falsely marked unhealthy on first
  Docker boot.** MariaDB's first-run initialization (creating the data
  directory, system tables, and the `stocuro` database/user) can take
  longer than the healthcheck's default timing window allowed for,
  especially on slower storage (NAS RAID, spinning disks) — Compose
  would then refuse to start the `app` container at all
  (`dependency failed to start: container ... db-1 is unhealthy`) even
  though MariaDB was still legitimately starting up, not actually
  broken. `docker-compose.yml`'s `db` healthcheck now has a 90-second
  `start_period` grace window before failed checks count against it,
  plus a troubleshooting entry in `DOCKER.md` for anyone who still hits
  it on unusually slow storage.

- **v1.0.4 — Synology NAS installation guide.** `DOCKER.md` now has a
  dedicated Synology section for anyone running Container Manager
  (DSM 7.2+): importing the included `docker-compose.yml` as a Project
  from the GUI, the one-time `chown` needed for `install.php` to be able
  to write `config/database.local.php` into a Synology shared folder,
  and using DSM's built-in reverse proxy + Let's Encrypt for a real
  domain name/HTTPS instead of a manually configured one. No app or
  Docker-setup changes — this is documentation only.

- **v1.0.3 — Docker as an alternative deployment option.** For anyone
  running Stocuro on their own Linux server instead of One.com shared
  hosting, a `Dockerfile` + `docker-compose.yml` are now included that
  run PHP/Apache and MariaDB in containers. This doesn't change the app
  itself or the install/licensing flow at all — same `install.php`
  wizard, same update path — it just changes how the PHP/database
  runtime gets started. See `DOCKER.md` for the full walkthrough. The
  One.com/FTP path in this README is unaffected and remains the primary,
  supported route for anyone on shared hosting.

- **v1.0.2 — deleting a linked transaction now also un-links the
  one-off order item.** Recent Transactions lets you edit or delete a
  transaction to correct a scanning mistake; the stock total was always
  correctly recalculated (it's derived live from the transaction log), but
  if the deleted transaction was the Usage/Return scan that had
  auto-matched a one-off order item (marking it "used"/"returned" and
  possibly closing the whole order), that item stayed marked as done even
  though the transaction behind it was gone. Deleting that transaction now
  puts the order item back to "received" and reopens the order if it had
  been auto-closed. (Editing a transaction never affects this link — the
  EAN/lot that the match is based on isn't editable.)

- **v1.0.1 — mandatory Terms of Service acceptance at install.** The
  first-account step of `install.php` now requires a checkbox confirming
  acceptance of the Terms of Service, Privacy Policy, and warranty
  disclaimer before the installation can be completed; enforced
  server-side as well, not just in the browser.

- **v1.0.0 — first official release.** This is the first version of
  Stocuro released for real, everyday use. It's the starting point for
  this changelog: earlier build/iteration history has been retired from
  this document, so from here on this section only tracks what changes
  *on top of* v1.0.0, not how the app was originally built.

  **What's in this release:**
  - Multi-location physical inventory (cabinets, mobile cart, central
    storage/replenishment point), scanned in and out via barcode/GS1:
    receive, use, transfer, return, stock-count, expiry write-off.
  - Consolidated dashboards: Stock, Refill, Orders, Reporting
    (usage/trends/write-offs), Tasks, Recent Transactions, Contacts,
    Products, and Team & News.
  - Role-based access: admin/regular/specialist accounts, screen-level
    permission groups, and a read-only guest/demo mode.
  - User accounts with editable name/e-mail/photo/password, and a
    per-account language setting (English/Dutch).
  - Manufacturer & contact directory, min/max stock advice, cross-location
    move suggestions, and audit-logged transaction history.
  - Self-hosted licensing: one free account per install, plus paid
    extra-user activation codes (issued directly by the vendor, not
    through a webshop), verified at login and periodically during use.
  - Browser-based install wizard (`install.php`) with a built-in
    migration runner for future updates.

  Version numbers from here on mark small, incremental updates on top of
  this release.

## Requirements on One.com

- **PHP 8.1+** (uses `match`, `str_contains`/`str_starts_with`, typed
  properties) — check this in the One.com control panel before
  deploying, older plans may default to an earlier version.
- **MariaDB 10.2+** (for the JSON column type in `artikelen.specs`). If
  not available, that column would need to move to a separate key-value
  table instead.
- PDO MySQL extension (standard on One.com PHP hosting).
- cURL extension (for fetching product photos from external links).

No Node/Composer/build tooling is required to run the app itself.

### Updating a test environment on One.com

Development happens on one machine; the work laptop runs `git pull`; the
One.com test environment is updated from a separate machine (e.g. a
MacBook) with a git clone. On that machine:

```bash
git pull && scripts/deploy-onecom.sh --proef   # show what would change
git pull && scripts/deploy-onecom.sh           # update the site
```

The script refuses to run unless the clone is on `main`, has no local
changes and matches `origin/main`. It uploads only files tracked in git
(`git archive`, without `tests/` and Docker files) with `lftp mirror`,
so `config/*.local.php`, `install.lock`, `uploads/`, `backups/` and a
custom `.htaccess` in the web root are never touched. Files removed from
git since the previous deploy are removed on the server too. Afterwards
it checks that `login.php` answers 200 and `config/`/`scripts/` 403. Then
log in as administrator and open `install.php` to run migrations.

One-time setup (macOS): `xcode-select --install`, Homebrew,
`brew install lftp gh`, `gh auth login`, `gh repo clone Stocuro/stocuro`,
copy `scripts/deploy-onecom.example.conf` to
`scripts/deploy-onecom.local.conf` (git-ignored) and fill in the SFTP
details, then connect once with `sftp user@host` to accept the host key.

### Security settings on shared hosting

Docker sets `STOCURO_*` settings as environment variables. On shared
hosting (no Docker), put them in a `.htaccess` in the web root instead;
Stocuro reads them from `getenv()`, `$_SERVER` or the `REDIRECT_`-prefixed
variant that PHP-FPM produces after a rewrite:

```apache
SetEnv STOCURO_FORCEER_HTTPS 1
# Public demo with fictional data only: read-only guest view.
# SetEnv STOCURO_GAST_MODUS 1
```

`tests/` and `scripts/` (like `config/`, `includes/`, `sql/`, `migratie/`)
carry their own `.htaccess` with `Require all denied`, because on shared
hosting the whole project sits inside the web root. A demo must only ever
contain fictional data (`migratie/genereer_testdata.php`), never a copy of
a real installation.

### SFTP deploy gotcha: `put -r` nests instead of merging

Found the hard way (2026-09-27): OpenSSH's `sftp put -r localdir remotename`
behaves like `cp -r` — if `remotename` **already exists** as a directory,
it copies `localdir` **as a subdirectory inside it**
(`remotename/localdir-basename/...`) instead of merging files into it.
The first sync of a brand-new directory (like `blog/` was) works fine
this way, since the destination doesn't exist yet and gets created with
the right name. Re-syncing an **existing** directory (`dashboards/`,
`nl/`, ...) with the same command instead silently leaves the live
files untouched and dumps a nested, duplicate copy one level too deep.
Fix/rule going forward: only ever `put` individual files by their exact
remote path when the target directory already exists on the server —
never `put -r` onto an existing remote directory. `mkdir` + `put -r` is
only safe for a directory that is genuinely new on the server.

### SFTP deploy gotcha: `sftp -b batchfile` silently blocks password auth

Found the hard way (2026-11-12): OpenSSH's `sftp -b batchfile` implicitly
sets `BatchMode=yes` on the underlying SSH connection, which disables all
interactive prompts — including the password prompt, even when driving
the whole thing through `sshpass -p`. The connection then fails with
`Permission denied (password,publickey)` as if the password were wrong,
even though the exact same password works fine with a plain
`sshpass -p ... ssh user@host exit` or with `sftp` in non-batch/piped
mode (`echo "pwd" | sshpass -p ... sftp user@host`). Fix: always add
`-o BatchMode=no` alongside `-b batchfile` when using password auth —
`sshpass -p "$SFTP_PASS" sftp -o BatchMode=no -b batchfile.txt
"$SFTP_USER@$SFTP_HOST"`.

### SFTP deploy gotcha: the SFTP home directory is not the live web root

Found while deploying v1.0.27's changelog update: `sftp`'s connection
lands in a home directory that contains a stray, legacy `changelog.html`
sitting right next to a `webroots` symlink — and a plain
`put changelog.html changelog.html` from that top-level directory
succeeds silently, with no error, because that stray file already
exists there too. It just isn't served by the live site; the actual web
root is one level deeper, through the symlink, at
`webroots/<hash>/` (and the real `nl/changelog.html` lives at
`webroots/<hash>/nl/changelog.html`). A `put` straight into the SFTP
home directory therefore looks like a successful deploy (no error,
command returns normally) while the live site shows nothing new. Rule
going forward: always target the full `webroots/<hash>/...` path
explicitly in the batch file, and always verify with a cache-busted
`curl` against the real live URL afterward — a silent success at the
SFTP layer is not proof of a live deploy.

## Running on your own Linux server (Docker)

Everything below this point (and the "Installation" section further
down) targets One.com shared hosting specifically. If instead you have
your own Linux server — a VPS, a home server, a One.com plan with root
access — a `Dockerfile` and `docker-compose.yml` are included that run
PHP/Apache and MariaDB in containers, so you don't need to install PHP
or MySQL/MariaDB on the host yourself. This doesn't change anything
about the app, the install wizard, or the licensing model — it's purely
a different way to run the same code. See **`DOCKER.md`** for the full
walkthrough (first run, updating, backups).

## Licensing & self-hosted distribution

Stocuro v2.0+ ships as a fully self-hosted package: a customer downloads a
single zip, uploads it to their own server, and never needs an internet
connection to install or run it (relevant for patient-data environments).

### Installing or updating

1. Upload the zip contents to the web root and extract.
2. Visit `install.php` in the browser.
3. Step 1: enter database host/name/user/password. The wizard tests the
   connection before continuing.
4. Step 2: the wizard runs all pending migrations automatically, tracked in
   a `schema_migrations` table so nothing runs twice.
5. Step 3: create the first user (this account is always free — see below).
6. The wizard writes `config/database.local.php` and locks itself
   (`install.lock`). It cannot be run again as a fresh install.

For a later version, upload the new files over the old ones and visit
`install.php` again — the lock file makes it fall back to "run any new
migrations" only, gated behind an admin login. This is the same mechanism
for install and update, so there's only one code path to maintain.

No step contacts the internet. There is no license-activation server.

### License model

- The first user created during install is free forever: no expiry, no
  code, no restriction on features.
- Every additional user needs an activation code. One code = one extra
  user for one year. Licenses and custom implementations are arranged
  directly with the vendor (quote + invoice), not through a webshop.
- A code is a cryptographically signed token (Ed25519), not a database
  flag. It's verified against a public key baked into the app — offline,
  every time, including at every login and periodically during active
  use. This means the check can't be bypassed by deleting a line of code
  or inserting a row directly in the database; the signature itself is
  re-checked, not just a stored date.
- A beheerder links a code to a user under Beheer → Gebruikers →
  "Code koppelen".
- When a code expires, that specific user is blocked (falls back to the
  existing read-only guest view) — never deleted. Entering a new valid
  code restores full access immediately.
- What this deliberately does NOT do: encrypt/obfuscate the PHP source,
  offer a self-service purchase flow (codes are generated by hand per
  engagement and e-mailed to the customer), or technically prevent a
  customer's own developer from bypassing the check. The license terms
  are the backstop for that, not the code.

### Vendor-only tooling

The `vendor-tools/` directory (private signing key, code generator) is
**not part of the customer package**. It
lives and runs only on the vendor's own infrastructure. See
`vendor-tools/README.md` for setup.

## Installation

1. **Create the database** in the One.com hosting panel, plus a database
   user with access to it.

2. **Configure the connection**: copy
   `config/database.local.example.php` to `config/database.local.php` and
   fill in host/database/username/password. This file is not meant to be
   committed to version control.

3. **Upload the whole project as-is** into the web root of `stocuro.com`,
   *alongside* the landing page's `index.html`. `login.php`, `app.php`,
   `assets/`, `api/`, `config/`, `includes/`, `sql/`, and `migratie/`
   should all end up as siblings directly in that root, next to
   `index.html`. Don't nest them inside an extra folder.

4. **Run the migrations**:
   ```
   php sql/migrate.php
   ```
   This runs `sql/migrations/001_init.sql` through
   `013_eenmalige_bestelling_retourneren.sql` and tracks which ones have already run
   (table `schema_migrations`). New migrations later just need a new file
   in `sql/migrations/`. If you're loading migration files by hand via
   phpMyAdmin instead of `migrate.php` (as done for this demo), make sure
   you don't skip any — `008_taken_tellen_vervallen.sql` adds the
   transaction types and columns the Tasks screen depends on,
   `009_gebruiker_taal.sql` adds the `taal` column every login now expects
   to exist, `010_gebruiker_tracking.sql` adds
   `transactielog.aangemaakt_door`, the `audit_log` table, and
   `specialisten.type` that the Leaderboard screen and Master Data now
   depend on, `011_minmax_advies.sql` adds `orders.laatst_ontvangen_op`
   that the Min/Max Advies screen's lead-time calculation depends on, and
   `012_producenten.sql` adds the `producenten`/`producent_contacten`
   tables the Manufacturers screen depends on, and
   `013_eenmalige_bestelling_retourneren.sql` adds the `Retourneren`
   status the Open Orders screen's one-off order status dropdown depends
   on; without any of these, things will 500 with a "table/column doesn't
   exist" error the moment they're touched.

5. **Load data**, via phpMyAdmin (or a similar tool in the One.com panel),
   after step 4. Pick one — don't run more than one, to avoid mixing
   fictional and real products in the same view. There are two ways to
   run the fictional-data scripts, depending on what access you have to
   the server:

   **If you have SSH/command-line access** to the server, run the PHP
   scripts directly (see the doc comment at the top of each for all
   options):
   - `php migratie/genereer_testdata.php --ja` — twenty made-up products
     and a full simulated year of scans/orders/stocktakes/write-offs, so
     every dashboard (Overview, Leaderboard, Min/Max Advies, Trends, Open
     Orders, Write-offs, expiry screens, ...) already has something
     meaningful to show instead of being empty. Can take a couple of
     minutes depending on the connection to the database server. No demo
     user accounts are created — it logs actions under fictional name
     strings (consistent with how this app already snapshots "who did
     this" as plain text, not a foreign key — see `aangemaakt_door` in the
     Features section above), so just keep using your own account.
   - `php migratie/leegmaken.php --ja` — empties all data (run this first
     if the database already has data in it, to avoid EAN collisions;
     also useful later to clear everything out before a real go-live).
   - Both scripts also work from a browser (`?ja=1` instead of `--ja` —
     see their doc comments) if SSH is unavailable but you can still
     place PHP files on the server; delete the file afterward if you use
     that route, since the URL alone would otherwise be able to wipe or
     reseed the database.

   **If you only have a database admin tool (phpMyAdmin or similar), no
   SSH and no way to place/run PHP files on the server** — use the plain
   SQL equivalents instead, both importable exactly like
   `voorbeelddata.sql` below:
   - `migratie/leegmaken.sql` — paste into phpMyAdmin's SQL tab to empty
     all data (equivalent of `leegmaken.php --ja`).
   - `migratie/testdata_gegenereerd.sql` — a ready-made, pre-generated
     year of the same fictional test data, import via phpMyAdmin's
     Import tab (~1.1 MB). No PHP/Python needed to use it. **The four
     location names are baked into this file as plain text** ("Room A",
     "Room B", "Cart", "Storage" — the migration 005 defaults); if you'd
     already renamed the four fixed locations in Admin → Locations before
     importing this, the generated stock would land under names that
     don't match anything and the stock-level screens would show
     nothing. Check the top of the file — it lists which names it used —
     and either temporarily rename your locations back to match, or
     regenerate the file with your own names (next bullet). (An earlier
     version of this file resolved the names dynamically via SQL session
     variables instead of baking them in as text, which seemed more
     flexible — except phpMyAdmin's Import tab can split a file this size
     into several requests, and those variables don't survive across
     that split, so every row silently got a blank location. Baked-in
     text avoids that failure mode entirely.)
   - To regenerate with your own location names, a different length of
     history, or to avoid reusing the same fixed EANs/random seed —
     `python3 migratie/genereer_testdata.py --locaties "Interventiekamer,Hybride OK,Kar,Berging" --dagen 180 --seed 99`
     (order is always ik,hybok,kar,berging; omit `--locaties` to keep the
     defaults) — then import the resulting file the same way. No server
     access needed to run this, it just writes a `.sql` file next to it.

   **Fictional demo data (products only, no history)**:
   `migratie/voorbeelddata.sql` — ten made-up example products, safe to
   show people without exposing anyone's real inventory. A lighter
   alternative to the full-year generators above if you just want a few
   products to click around, not richly populated dashboards.

   **Real data**: `migratie/artikelen_import.sql` — already generated
   from your Excel export (170 products), ready to run as-is. If you
   already loaded demo data first and want to switch, clear it out first
   — `migratie/leegmaken.sql` (or `leegmaken.php --ja`), or for just the
   ten `voorbeelddata.sql` products,
   `DELETE FROM artikelen WHERE ean LIKE '00000000000%';` (only matches
   the fake demo EANs, not real ones) — before running this file. To
   regenerate this file later from an updated Excel export:
   ```
   pip install openpyxl --break-system-packages
   python3 migratie/export_from_excel.py "your-products.xlsx" migratie/artikelen_import.sql
   ```

6. **Create the first admin account** (there is deliberately no
   self-registration screen — see the migration plan for the reasoning).
   Generate a password hash locally:
   ```
   php -r "echo password_hash('choose-a-password', PASSWORD_DEFAULT), PHP_EOL;"
   ```
   then insert it directly via phpMyAdmin:
   ```sql
   INSERT INTO users (naam, email, wachtwoord_hash, rol, is_beheerder)
   VALUES ('Harm', 'you@example.com', '<hash-from-previous-step>', 'specialist', 1);
   ```
   `rol` must be one of `specialist`/`laborant`/`bekijker` (migration
   019) — `is_beheerder` is the separate flag that actually makes this an
   admin account, and is what unlocks the "Users" screen and every other
   Admin-only screen. Further users can be added from the "Users" screen
   in the app itself (visible to any account with `is_beheerder = 1`).
   Note that visitors don't actually need an account to browse `app.php`
   at all — see the guest/demo mode bullet under Features above — so only
   create accounts for people who should be able to save changes.

7. **Set up the locations** (Admin → Locations) to give the four fixed
   slots demo-friendly names — e.g. "Room A" / "Room B" / "Cart" /
   "Storage", then add specialists/lab technicians as user accounts under
   Admin → Users and procedure types under Admin → Master Data, so the
   scan forms have something to pick from.

8. **Verify `config/`, `includes/`, `sql/`, and `migratie/` are actually
   blocked**: visit e.g. `https://stocuro.com/config/database.local.php`
   in a browser — it should give a 403 Forbidden (from the `.htaccess`
   files already included in each of those folders), not a blank page or
   a download. If it doesn't 403, stop and fix that before going further
   — it means the credentials file is exposed.

9. **Delete `index.php`** from the uploaded app files before going live,
   if you haven't already. This file exists in the distributed ZIP purely
   for standalone installs (Docker/Synology/your own server, see below)
   that have nothing else at their web root — there it auto-redirects a
   bare domain/IP visit to `install.php` or `login.php` as appropriate. On
   the combined `stocuro.com` setup it has no job to do (the landing
   page's own `index.html` is what should load at `/`) and, worse, having
   both an `index.html` and an `index.php` in the same folder recreates
   exactly the ambiguous "which index file does the server pick" problem
   that `app.php` (instead of `index.php`) was originally introduced to
   avoid — so it must not be present here.

10. **Check `stocuro.com/` loads the landing page**, not the app. If it
    loads something else, check that there's no leftover `index.php` sitting
    in the same folder as `index.html` (see previous step).

11. **Enable HTTPS** (usually on by default at One.com, verify).

12. **Do an initial stock count for the demo data**: the database starts
    with an empty transaction log, so every location shows zero stock
    until you scan each demo item in via "Receive Stock" for a starting
    quantity. Do this once so the dashboards have something to show.

The landing page's "Try the live demo" buttons already point at
`/login.php` (relative, same domain) — no further changes needed there
once both are uploaded to the same web root.

## Project structure

```
index.html   landing page (marketing/explainer — from stocuro-landing/, not part of this app;
             that folder also has dashboards/ and forms/ subfolders — one SEO explainer
             page per dashboard and per form — plus assets/site.css, assets/site.js,
             robots.txt, and sitemap.xml, all of which upload into this same web root
             alongside index.html. See stocuro-landing/SITE-MAINTENANCE.md for how to keep
             dashboards/ and forms/ in sync whenever a screen changes.)
login.php    login page
app.php      app entry point (requires login) — named app.php, not index.php, to avoid
             colliding with the landing page's index.html as "the" homepage
index.php    router for STANDALONE installs only (Docker/Synology/own server) — sends a
             bare domain/IP visit to install.php or login.php as appropriate. Delete this
             file on the combined stocuro.com/One.com setup (step 9 above) — it would
             otherwise sit right next to index.html and reintroduce the exact naming
             collision app.php was created to avoid.
assets/      css/js, served directly
api/         thin JSON controllers, one per endpoint — called by assets/js/app.js
config/      configuration (database, constants) — blocked from the web via .htaccess
includes/    service layer (business logic, one file per concern) — blocked via .htaccess
migratie/    one-off import script + fictional demo data — blocked via .htaccess
sql/         schema migrations + migration runner — blocked via .htaccess
uploads/     user-uploaded profile photos (migration 015) — web-readable (photos need to be
             viewable), but PHP execution is disabled there via its own .htaccess. Created
             automatically on first upload if missing; needs to be writable by the web
             server's user.
```

Everything above lives flat, as siblings, in the same web root of
`stocuro.com` — see "Why the flat folder structure..." above for the
reasoning.

## Known limitations

These are deliberate scope boundaries, not oversights — flagged here so
they're not a surprise:

- **Not yet run against a live server.** Verified by static syntax
  checking (`node --check` on the JS, manual review of the PHP) but not
  by actually executing it against PHP/MariaDB. One real bug was already
  found this way (see below) — treat step 9 of the installation
  instructions (verifying the `.htaccess` blocks work) as mandatory, not
  optional, and generally expect to find and fix small things on first
  real deployment.
- **`.htaccess`-based protection assumes Apache** (standard on One.com).
  If this ever moves to an Nginx host, the `.htaccess` files in `config/`,
  `includes/`, `sql/`, and `migratie/` do nothing — Nginx needs equivalent
  `location` blocks in the server config instead.
- **Browser caching of `assets/js/app.js` and `assets/css/style.css`**:
  `app.php`/`login.php` now append `?v=<filemtime>` to both, so the
  browser automatically fetches a fresh copy whenever either file changes
  on the server (its own last-modified time becomes the version string —
  no manual bumping needed). Before this was added, updating `app.js` on
  the server did not reliably reach browsers that had already cached the
  old version, even after a normal refresh.
- **The actual cause of "every dashboard button stays on 'Loading...'
  forever"** (found during first real testing, not before) was a real bug
  in the `google.script.run`-compatibility shim in `assets/js/app.js`
  (now `StocuroRun`): `withSuccessHandler()`/`withFailureHandler()`
  returned the shim's plain, un-proxied internal object instead of the
  actual `Proxy` wrapper. That meant the chained call
  `.withSuccessHandler(cb).getXyz()` bypassed the `Proxy`'s trap entirely
  and hit a plain object where `getXyz` doesn't exist — an immediate,
  synchronous `TypeError` thrown before any network request was even
  made. Since that error fired inside the button's click handler, right
  after the screen had already been set to "Loading...", the browser
  aborted the handler there and the screen was stuck — this affected
  every single dashboard, not a specific one. Renaming the shim to
  `StocuroRun` (originally done to rule out a suspected Google Translate
  conflict) and adding cache-busting were both independently reasonable
  fixes, but neither was the actual root cause — this Proxy bug was. Now
  fixed: `withSuccessHandler`/`withFailureHandler` correctly return the
  `Proxy` instance.
- **Folder layout changed twice from the original migration plan**:
  first from a `public/`-as-web-root design (which relied on pointing a
  host's document root at an arbitrary subfolder — not how One.com
  actually works, and which also silently broke `api/`), then from an
  `index.php`/subdomain design to the current flat, single-domain layout
  with `app.php` instead of `index.php` (see "Why the flat folder
  structure..." above). Neither of the earlier layouts had been deployed
  for real, so neither issue was caught until working through the actual
  hosting constraints.
- **Status labels are internal codes**, not yet translated even when the
  UI language is set to Dutch (e.g. badge text like `LEEG`/`VERLOPEN`).
  These codes are shared between the PHP backend and the JS frontend for
  styling/matching logic; translating them needs a coordinated change on
  both sides. Translation coverage was previously limited to the header
  and main menu only (every individual dashboard/form/admin screen had
  hardcoded English regardless of the account's language setting) — this
  has since been fixed: all ~38 render functions now go through
  `t()`/`tf()`, so the account-level language preference actually applies
  everywhere, not just the menu.
- **Product categories and their spec fields** (Stent, Guidewire, Sheath,
  etc.) are now admin-editable (migration 028, see Features above), but
  only the seven original categories have translated (EN/NL) labels —
  any category an admin adds shows under its literal Dutch name in both
  languages until a translation is added in code.
- **The Code128 barcode generator for the internal logistics code is a
  small, self-contained implementation** (no external library — this app
  has no build step or CDN dependency), using the standard ISO/IEC 15417
  width-pattern table. It's internally consistent (every symbol's widths
  add up correctly) but has not been verified by scanning a physical
  printout with real hardware. Test-scan a printed label with your actual
  barcode scanner before relying on this for daily use. The Storage
  Restock List (📦) now prints this same internal-code barcode instead of
  the GS1 EAN, so a product without a logistics code set simply shows no
  barcode there — set one (Product edit screen) if you want a scannable
  shelf label for it; the GS1 EAN is still shown/scanned everywhere else
  in the app (Receive Stock, Transfer, Scan Usage, etc.) unaffected by
  this.
- **Four fixed location slots with a behavioral role** (two general, one
  mobile, one central/replenishment) cannot be added to or removed —
  their count and roles are hardcoded. What you *can* now do is add
  unlimited additional locations alongside them (see Features above);
  those always behave like a general location and cannot take on the
  mobile-cart or central-replenishment behavior.
- **"Add Product" only sets min/max for the four fixed slots at creation
  time.** Min/max for additional locations must be set afterward via the
  product's Edit screen (Admin → Products → Edit), not at creation. This
  was a deliberate scope cut, not an oversight.
- **Recent Transactions edit/delete uses a hard delete/update**, not a
  soft-delete flag, so a corrected or removed row disappears from stock
  calculations immediately and cleanly. The audit table preserves what
  was there before, but there's no built-in "undo the undo" — restoring a
  wrongly-deleted transaction means re-entering it as a new scan.
- **Tasks are derived, not a real to-do list.** There's no way to add a
  free-text task unrelated to stock counts or expiry — that was a
  deliberate scope decision, not an oversight (see the sparring
  conversation this was designed from). If a different kind of recurring
  task comes up later, this would need a real tasks table instead of
  computed state.
- **A stock count assumes you scanned everything physically present at
  that location.** Any product the system expected but that wasn't in the
  scan gets treated as "0 present" and booked down accordingly — there's
  no way to do a partial count of just a few products through this
  screen. For a partial correction, use Recent Transactions or a normal
  Scan Usage/Receive entry instead.
- **The 3-month stock-count interval (`TELLING_INTERVAL_MAANDEN`) is a
  single global setting**, not configurable per location from the UI —
  changing it means editing `config/constants.php`.
- **No "edit existing user" screen.** Admin → Users can list users and
  create new ones (including setting their starting language), but
  cannot change an existing user's role, language, or password — that
  already had no UI before language became an account setting, so this
  isn't a new gap. A user can always change their own language via the
  selector next to Sign out; everything else still needs direct database
  access.
- **No per-specialist visibility restriction** on usage reports yet —
  any logged-in user can currently see usage broken down by every
  specialist, not just their own. Documented as a future option
  (matching the free-text `specialist` field against `users.naam`).
- **Admin → Groups' landing-screen dropdown still lists the old,
  pre-migration-031 screen names** (e.g. `overzicht`, `bestellers`,
  `taken-beheerder`), not the new consolidated page names — it's built
  from the `SCHERMEN` registry (`includes/schermen.php`), which wasn't
  touched this round since the new pages deliberately reuse existing
  screen keys rather than registering new ones (see Features above).
  Picking an old value there still works correctly (`ROUTE_DISPATCH`
  redirects it to the right new page), it just looks stale in the
  dropdown itself. Cleaning this up would mean adding the 4 new page
  names as their own registry entries and updating the dropdown to
  prefer them.
- **License:** not yet finalized/added to this repository. Do not treat
  the current absence of a `LICENSE` file as permission to redistribute;
  check back for an update before relying on this for anything beyond
  personal evaluation.

## Status of this repository

Live and definitive as of v1.0.0, the first official release (see
Features above). `stocuro.com` runs the demo/marketing site plus the real
login/app. The tracked `app/` files are mirrored to a public GitHub
repository (`github.com/Stocuro/stocuro`) after every change here (see
the GitHub-sync rule in this project's `CLAUDE.md`), but a new customer's
license and implementation are still arranged directly with the vendor
(quote + invoice, no self-service webshop) — see "Licensing &
self-hosted distribution" above. Delivery to a customer is a manually
handed-over, versioned ZIP (e.g. `stocuro-v1.0.13-self-hosted.zip`) built
from this repository.
