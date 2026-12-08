// =======================================================================
// COMPATIBILITEITSLAAG: StocuroRun-shim (voorheen google.script.run)
// -----------------------------------------------------------------------
// De rest van dit bestand (vanaf "INGEBOUWDE CODE128-BARCODEGENERATOR")
// is vrijwel ongewijzigd overgenomen uit de oude Apps Script-frontend
// (DashboardAll.gs doGet()) -- migratieplan hoofdstuk 5/10: "bestaande
// HTML/CSS/JS uit doGet() vrijwel ongewijzigd hergebruiken". Die code
// riep oorspronkelijk google.script.run.withSuccessHandler(cb).functie(args)
// aan (de echte Apps Script-API). In plaats van elke render-functie
// handmatig te herschrijven naar fetch(), biedt StocuroRun (hieronder)
// dezelfde chainable API na maar fetch't onder water naar /api/*.php.
// Minder risico op transcriptiefouten dan alles herschrijven, en de
// bestaande, al geteste dashboardlogica blijft intact.
//
// Beperking t.o.v. de echte Apps Script-API: er is hier maar één actieve
// success/failure-handler tegelijk (geen aparte "run-instantie" per
// aanroep). Voor dit dashboard is dat geen probleem: de app doet nooit
// twee StocuroRun-aanroepen tegelijk in elkaar geschoven.
// =======================================================================

const API_MAP = {
  getOverzichtData:             { method: 'GET',  url: 'api/overzicht.php' },
  getRecenteTransacties:         { method: 'GET',  url: 'api/transactielog.php' },
  // 'taken' (één scherm) opgesplitst in Beheerder/Laborant.
  getTakenBeheerder:              { method: 'GET',  url: 'api/taken_beheerder.php' },
  getTakenLaborant:               { method: 'GET',  url: 'api/taken_laborant.php' },
  // Periodefilter (1m/3m/6m/1j/2j/totaal), zie AFBOEKINGEN_PERIODES.
  getAfboekingenOverzicht:        { method: 'GET',  url: 'api/afboekingen.php', params: ['periode'] },
  getTellingArtikelen:            { method: 'GET',  url: 'api/telling.php', params: ['locatie'] },
  // Kastlocatie-keuzelijst voor de "opnieuw telling
  // uitvoeren"-actie, zie kastlocatiesVoorLocatie() in includes/locaties.php.
  getKastlocatiesVoorLocatie:      { method: 'GET',  url: 'api/telling.php', params: ['locatie', 'actie'] },
  getInventarisatieKastlocaties:   { method: 'GET',  url: 'api/inventarisatie.php', params: ['locatie'] },
  getProductDetail:             { method: 'GET',  url: 'api/product_detail.php', params: ['ean'] },
  getArtikelEditData:           { method: 'GET',  url: 'api/product_edit.php', params: ['ean'] },
  updateArtikelVeld:            { method: 'POST', url: 'api/product_edit.php', params: ['ean', 'updates'] },
  getFotoDataUri:                { method: 'GET',  url: 'api/foto.php', params: ['url'] },
  getProductList:                { method: 'GET',  url: 'api/product_list.php' },
  getBoodschappenData:           { method: 'GET',  url: 'api/boodschappenlijst.php' },
  getBergingData:                 { method: 'GET',  url: 'api/berging.php' },
  getVervaldatumDetail:           { method: 'GET',  url: 'api/vervaldatums.php' },
  getLotTracking:                  { method: 'GET',  url: 'api/lot_tracking.php' },
  getVerbruiksgebruik:             { method: 'GET',  url: 'api/verbruik.php' },
  getBestellersData:                { method: 'GET',  url: 'api/bestellers.php' },
  getVoorraadWaarde:                 { method: 'GET',  url: 'api/voorraadwaarde.php' },
  getActiecentrumData:                { method: 'GET',  url: 'api/actiecentrum.php' },
  getVervaldatumFocus:                 { method: 'GET',  url: 'api/vervalfocus.php' },
  getCategorieOverzicht:                { method: 'GET',  url: 'api/categorieen.php' },
  getOpenOrders:                         { method: 'GET',  url: 'api/open_orders.php' },
  // Order-detail/-bewerking, klikbaar vanuit Actiecentrum,
  // Overzicht en Open Orders zelf.
  getOrderDetail:                        { method: 'GET',  url: 'api/order_detail.php', params: ['id'] },
  getOrderDetailVoorEan:                 { method: 'GET',  url: 'api/order_detail.php', params: ['ean'] },
  updateOrder:                           { method: 'POST', url: 'api/order_detail.php', params: ['actie', 'id', 'besteld', 'ontvangen', 'besteller', 'kanaal', 'opmerking'] },
  getVerbruiksTrends:                     { method: 'GET',  url: 'api/trends.php' },
  // Product-drilldown achter een cel op het Trends-tabblad.
  getVerbruiksTrendDetail:                { method: 'GET',  url: 'api/verbruikstrend_detail.php', params: ['maand', 'reeks', 'sub'] },
  getFoutlog:                              { method: 'GET',  url: 'api/foutlog.php' },
  getAuditLog:                             { method: 'GET',  url: 'api/audit_log.php' },
  getLeaderboardData:                       { method: 'GET',  url: 'api/leaderboard.php', params: ['periode', 'procedure_type'] },
  // "wie is aan de beurt" -- zelfde endpoint,
  // aparte actie (zie api/leaderboard.php).
  getPiccRotatie:                            { method: 'GET',  url: 'api/leaderboard.php', params: ['actie'] },
  getMinMaxAdviesOverzicht:                  { method: 'GET',  url: 'api/minmax_advies.php' },
  getRapportage:                             { method: 'GET',  url: 'api/rapportage.php' },
  getVerplaatsAdviesOverzicht:               { method: 'GET',  url: 'api/verplaatsadvies.php' },
  applyMinMaxAdvies:                          { method: 'POST', url: 'api/minmax_advies.php', params: ['ean', 'locatie', 'min', 'max'] },
  // Voorstel negeren -- verdwijnt tot MINMAX_NEGEER_MAANDEN later.
  negeerMinMaxAdvies:                          { method: 'POST', url: 'api/minmax_advies.php', params: ['actie', 'ean', 'locatie'] },
  getOpenEenmaligeBestellingen:              { method: 'GET',  url: 'api/eenmalige_bestelling.php', params: ['open'] },
  getEenmaligeBestellingDetail:              { method: 'GET',  url: 'api/eenmalige_bestelling.php', params: ['id'] },
  // Voor de Home-widget "Mijn Bestellingen": alleen bruikbaar voor een
  // echt ingelogd 'specialist'-account, zie api/eenmalige_bestelling.php.
  getEigenEenmaligeBestellingen:             { method: 'GET',  url: 'api/eenmalige_bestelling.php', params: ['mijn'] },
  // Reguliere-orders-tegenhanger van getEigenEenmaligeBestellingen()
  // hierboven -- samen voeden ze de Home-widget "Mijn Bestellingen".
  getEigenOpenOrders:                         { method: 'GET',  url: 'api/open_orders.php', params: ['mijn'] },
  getSpecialisten:                          { method: 'GET',  url: 'api/specialisten.php' },
  getProcedureTypen:                         { method: 'GET',  url: 'api/procedure_typen.php' },
  // Beheerde categorielijst + categorie-specifieke
  // eigenschappen (niet te verwarren met api/categorieen.php, het
  // bestaande Categorieën-dashboard).
  getCategorieenMetSpecs:                     { method: 'GET',  url: 'api/categorie_eigenschappen.php' },
  // Was Nieuws/Het Team/Contactpersonen samen, nu drie losse endpoints.
  getNieuwsDashboard:                         { method: 'GET',  url: 'api/nieuws_dashboard.php' },
  getTeamOverzicht:                           { method: 'GET',  url: 'api/team_overzicht.php' },
  getContactpersonenOverzicht:                { method: 'GET',  url: 'api/contactpersonen.php' },
  getProducenten:                            { method: 'GET',  url: 'api/producenten.php' },
  // Suggestielijst voor het kastlocatie-dropdown-veld.
  getKastlocatieSuggesties:                  { method: 'GET',  url: 'api/kastlocaties.php' },
  // Samengesteld beschikbaarheids-
  // overzicht (bedoeld als landingsscherm voor artsen).
  getBeschikbaarheid:                        { method: 'GET',  url: 'api/beschikbaarheid.php' },
  getVoorraadTabel:                          { method: 'GET',  url: 'api/voorraad_tabel.php' },
  getProducentDetail:                        { method: 'GET',  url: 'api/producenten.php', params: ['id'] },
  getLocaties:                                { method: 'GET',  url: 'api/locaties.php' },
  updateLocatie:                               { method: 'POST', url: 'api/locaties.php', params: ['slot', 'naam', 'actief'] },
  // 'besteller' niet meer meegestuurd -- de server zet dit
  // altijd zelf op de ingelogde gebruiker (zie api/bestelling.php).
  submitHandmatigeBestellingen:             { method: 'POST', url: 'api/bestelling.php', params: ['ean', 'aantal', 'kanaal', 'opmerking'] },
  // Naamkeuzelijst voor "Besteld door"-dropdowns.
  getGebruikersNamen:                       { method: 'GET',  url: 'api/gebruikers_lijst.php' },
  getOnbekendeScans:                        { method: 'GET',  url: 'api/onbekende_scans.php' },
  // (groepensysteem)
  getGroepen:                                { method: 'GET',  url: 'api/groepen.php' },
  getGroepDetail:                            { method: 'GET',  url: 'api/groepen.php', params: ['id'] },
  getGroepTemplate:                          { method: 'GET',  url: 'api/groepen.php', params: ['nieuw'] },
  // Puur-lezende GS1-parse-hulp, zie wireGs1LotScanInput() hieronder --
  // gedeeld door het ontbrekend-lotnummer-paneel (Ontvangst/Verbruik) en
  // het lot-correctieformulier op de productdetailpagina.
  parseGs1Scan:                               { method: 'GET',  url: 'api/gs1_parse.php', params: ['gs1_raw'] },
};

function callApi(functionName, args, onSuccess, onFailure) {
  const cfg = API_MAP[functionName];
  if (!cfg) {
    console.error('Unknown function in StocuroRun shim:', functionName);
    if (onFailure) onFailure({ message: 'Unknown function: ' + functionName });
    return;
  }

  let fetchPromise;
  if (cfg.method === 'GET') {
    const qs = (cfg.params || [])
      .map((p, i) => encodeURIComponent(p) + '=' + encodeURIComponent(args[i] !== undefined ? args[i] : ''))
      .join('&');
    fetchPromise = fetch(cfg.url + (qs ? '?' + qs : ''), { credentials: 'same-origin' });
  } else {
    const body = {};
    (cfg.params || []).forEach((p, i) => { body[p] = args[i]; });
    // Personeelspas (scanaccount): meegegeven bij een herhaalde aanroep.
    if (args && args.__pas) body.pas = args.__pas;
    fetchPromise = fetch(cfg.url, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(body),
    });
  }

  fetchPromise
    .then(function (r) {
      if (r.status === 401) { window.location.href = 'login.php'; throw new Error('Not logged in'); }
      if (!r.ok) {
        // Lees de body mee in de foutmelding -- bij een PHP-fout (bijv. een
        // niet-geconfigureerde database) is dit vaak een HTML-foutpagina in
        // plaats van JSON, en dat is precies waardoor r.json() hieronder zou
        // stuklopen zonder duidelijke reden. Dit maakt zichtbaar wat er echt
        // mis is in plaats van alleen "HTTP 500".
        return r.text().then(function (bodyText) {
          throw new Error('HTTP ' + r.status + ' on ' + cfg.url + (bodyText ? ' -- ' + bodyText.slice(0, 300) : ''));
        });
      }
      return r.json().catch(function () {
        // Response was 200 OK maar geen geldige JSON -- meestal een PHP
        // warning/notice die vóór de json_encode()-output werd ge-echood.
        throw new Error('Invalid JSON response from ' + cfg.url + ' (check the PHP error log)');
      });
    })
    .then(function (data) {
      // Scanaccount: server vraagt om de personeelspas -> dialoog, daarna
      // dezelfde aanroep opnieuw met de pas erbij (zie apiPost()).
      if (cfg.method !== 'GET' && data && data.pasNodig) {
        toonPasDialoog(data.error, function (code) {
          const nieuweArgs = Array.prototype.slice.call(args);
          nieuweArgs.__pas = code;
          callApi(functionName, nieuweArgs, onSuccess, onFailure);
        }, function () {
          if (onFailure) onFailure({ message: t('pasGeannuleerd'), error: t('pasGeannuleerd') });
        });
        return;
      }
      if (onSuccess) onSuccess(data);
    })
    .catch(function (err) {
      console.error(err);
      if (onFailure) {
        onFailure(err);
        return;
      }
      // Geen expliciete failure-handler gezet (de meeste render-aanroepen
      // zetten er geen) -- zonder dit zou het scherm voor altijd op
      // "Loading..." blijven staan zonder enige melding. Toon in plaats
      // daarvan een zichtbare foutmelding in #content.
      const el = document.getElementById('content');
      if (el) {
        el.innerHTML = '<button class="back-btn" id="backBtn">← Back</button><h2>Something went wrong</h2>'
          + '<p>' + escapeHtml(err && err.message ? err.message : String(err)) + '</p>'
          + '<p class="form-hint">Check the browser console (F12) for details, and the server-side PHP error log if this keeps happening.</p>';
        const backBtn = document.getElementById('backBtn');
        if (backBtn) backBtn.addEventListener('click', goBack);
      }
    });
}

function createScriptRunProxy() {
  let successHandler = null;
  let failureHandler = null;
  // Wordt hieronder gevuld met de daadwerkelijke Proxy-instantie (niet het
  // kale target-object) -- withSuccessHandler/withFailureHandler moeten
  // DIE teruggeven, anders loopt de aaneengeschakelde aanroep
  // (.withSuccessHandler(cb).getX()) buiten de Proxy's get-trap om en
  // bestaat "getX" simpelweg niet op het kale object. Dat was hier eerder
  // een bug: withSuccessHandler gaf het kale target-object terug in plaats
  // van de Proxy, waardoor élke StocuroRun-aanroep "... is not a function"
  // gaf zodra er een success/failure-handler werd doorgegeven (dus praktisch
  // altijd) -- dit was de eigenlijke oorzaak van het "blijft op laden staan"
  // gedrag, niet de eerder vermoede cache- of naamconflict-oorzaken.
  let instance;

  const target = {
    withSuccessHandler: function (cb) { successHandler = cb; return instance; },
    withFailureHandler: function (cb) { failureHandler = cb; return instance; },
  };

  instance = new Proxy(target, {
    get: function (t, prop) {
      if (prop in t) return t[prop];
      return function () {
        const args = Array.prototype.slice.call(arguments);
        const sh = successHandler, fh = failureHandler;
        successHandler = null; failureHandler = null;
        callApi(prop, args, sh, fh);
        return instance;
      };
    },
  });

  return instance;
}

// Bewust NIET "window.google" genoemd (ondanks dat de rest van dit
// bestand oorspronkelijk vanuit een Apps Script-omgeving kwam waar dat de
// natuurlijke naam was): op het open web kan Chrome's paginavertaling (of
// sommige extensies) op elk moment "window.google" overschrijven, ook ná
// het laden van de pagina -- en deze app heeft veel Nederlandstalige tekst,
// dus vertaalsuggesties zijn hier extra waarschijnlijk. Een eigen,
// uniek genaamde global voorkomt die hele bugklasse.
window.StocuroRun = createScriptRunProxy();

// =======================================================================
// VERTAALSYSTEEM: Engels is de standaardtaal van de applicatie (de keys
// hieronder zijn geschreven vanuit Engelse brontekst). t(key)/tf(key,vars)
// dekken inmiddels alle ~38 render-functies -- elk scherm (dashboards,
// formulieren, beheerpagina's), niet alleen het hoofdmenu/de header zoals
// in een eerdere versie van dit systeem. tf() ondersteunt simpele
// {placeholder}-vervanging voor teksten met een dynamische waarde (zie
// tf() hieronder). Statusbadge-teksten (LEEG/LAAG/VERLOPEN/etc.) en
// producentcategorieën (Stent/Voerdraad/etc. als interne matching-sleutel)
// zijn bewust NIET vertaald op backend-niveau: die codes worden zowel door
// de backend (PHP) als classifyStatus() hier gebruikt om kleur/urgentie/
// specificatievelden te bepalen -- vertalen vraagt een gecoördineerde
// wijziging aan beide kanten, bewust uitgesteld.
// =======================================================================
const TRANSLATIONS = {
  en: {
    signOut: 'Sign out',
    dashboards: 'Dashboards',
    // Vier samengestelde
    // widgets op de Home-pagina zelf (zie laadHomeWidgets()/
    // renderHomeWidgets() in assets/js/app.js).
    hwMijnBestellingen: '📦 My Orders',
    hwOpenBestellingen: '📦 Open Orders',
    hwNaarOpenBestellingen: 'See all open orders',
    hwLoadError: 'Could not load this right now.',
    hwGeenOpenBestellingen: 'No open orders right now.',
    hwEnMeer: '+ {n} more',
    hwNaarMijnBestellingen: 'See all my orders',
    hwNieuws: '📰 News',
    hwGeenNieuws: 'No news right now.',
    hwNieuwProduct: 'New: {naam}',
    hwVervanger: '{naam} is temporarily replaced by {vervanger}',
    hwNaarNieuws: 'See full news',
    // Eigen brede
    // fototegel-rij op Home met de nieuwst aangemaakte producten, los van
    // de bestaande tekst-lijst hierboven.
    hwNieuweProductenTitle: '🆕 New products',
    hwNieuweProductenEmpty: 'No products added recently.',
    hwPiccTitle: "🩺 Who's up next",
    hwGeenPiccProcedures: 'No lab-technician procedures configured yet.',
    hwAanDeBeurt: '{procedure}: {naam}',
    // ("uitbreiden met foto en minimaal 3 personen op
    // volgorde van wie aan de beurt is"): badge onder de eerste persoon in
    // de rotatie-rij, zie piccRotatieHtml() in assets/js/app.js.
    hwPiccUpNext: 'up next',
    hwNaarLeaderboard: 'See full leaderboard',
    hwTopScanners: '🏆 Top 10 Scanners (this month)',
    hwTakenTitle: '✅ Tasks',
    hwGeenTaken: 'No open tasks right now.',
    hwTakenKastcontrole: '{n} cabinet(s) due for a stock count',
    hwTakenVervallen: '{n} expired lot(s) still in stock',
    hwTakenOnbekend: '{n} unknown barcode(s) to finish',
    hwTakenOnvolledig: '{n} product(s) with missing info',
    hwTakenBatch: '{n} item(s) missing batch/expiry data',
    hwNaarTaken: 'See all tasks',
    // ("Home:
    // sectie met gebruikers/licentie-informatie").
    hwGebruikersLicentieTitle: '🔑 Users & License',
    hwGebruikersTotaal: '{n} user account(s) in total',
    hwGebruikersLicentieGeldig: '{n} with a valid license',
    hwGebruikersLicentieGeblokkeerd: '{n} without a valid license (cannot log in)',
    hwNaarGebruikers: 'Manage users',
    hwVervalfocusTitle: '⏰ Expiry Risk',
    hwVervalfocusEmpty: 'No lots nearing expiry right now.',
    hwVervalfocusSummary: '{n} lot(s) already expired, worth €{waarde}.',
    hwNaarVervalfocus: 'See full expiry overview',
    hwVerplaatsadviesTitle: '🔀 Transfer Advice',
    hwVerplaatsadviesEmpty: 'No transfer recommendations right now.',
    hwNaarVerplaatsadvies: 'See full transfer advice',
    groupActionTasks: 'Action & Tasks',
    groupStockLevels: 'Stock Levels',
    groupExpiryLots: 'Expiry & Lots',
    groupOrdering: 'Ordering',
    groupReporting: 'Reporting',
    actionCenter: '⚡ Action Center',
    // Gedeelde ingang voor Overview/Refill/Storage
    // Restock/Stock Value/Min-Max Advice -- zie VOORRAAD_TABS.
    stockHub: '📦 Stock',
    // Apart, actiegericht
    // dashboard voor laboranten -- zie showBijvullen()/renderBijvullen() in
    // dit bestand voor de reden waarom dit een eigen dashboard is naast de
    // 'refillList'-tab in Stock.
    bvTitle: '🔄 Refill',
    bvHint: 'Products below minimum that Storage ({berging}) can supply right now — scan below to transfer them.',
    bvHintGeenBerging: 'No storage location is configured, so nothing can be transferred here.',
    bvAllesOpPeil: 'All locations have sufficient stock — nothing to refill right now.',
    bvTeBestellen: '{n} product(s) with order type Manual or One-off are below their level but not in the warehouse. They cannot be refilled; they need to be ordered and are listed under Orders.',
    bvNaarBestellingen: 'Go to Orders',
    bvAantalProducten: '{n} product(s)',
    bvColHuidig: 'Current',
    bvColBijvullen: 'To add',
    // Een
    // kastlocatie-naam (bv. "Cabinet 1") kan in meerdere locaties
    // voorkomen, dus deze twee kolommen tonen altijd "locatie: kastlocatie"
    // samen -- nooit de kastlocatie los, dat zou dubbelzinnig zijn.
    bvColVanaf: 'From (cabinet)',
    bvColNaar: 'To (cabinet)',
    bvScanTitle: 'Scan to transfer',
    bvScanHint: 'Scan the barcodes for the boxes you are moving from Storage to the location below.',
    // Bugfix: voorheen verdween een tekort dat Storage
    // zelf niet kan vullen (Storage zelf leeg) gewoon uit deze lijst, en het
    // scherm liet dan ten onrechte "all locations have sufficient stock"
    // zien. Nu apart getoond: het tekort blijft zichtbaar, maar met deze
    // waarschuwing i.p.v. de "+N"-actie (die pas weer verschijnt zodra
    // Storage zelf weer voorraad heeft).
    bvBergingLeeg: '⚠️ Shortage of {n} — Storage itself has no stock to transfer from yet.',
    overview: '📦 Overview',
    recentTransactions: '📋 Recent Transactions',
    tasks: '🗒️ Tasks',
    // 'tasks' (above) is no longer used directly -- split
    // into two dashboards, since Unknown scans/Incomplete product data are
    // admin data-management tasks while Stock counts due/Past expiry are
    // lab technician floor-work tasks.
    tasksAdmin: '🗒️ Tasks (Admin)',
    tasksLab: '🗒️ Tasks (Lab)',
    writeOffs: '📉 Write-offs & Shortages',
    shoppingList: '🛒 Shopping List',
    // Renamed to "Refill" -- this screen now only shows the
    // simple internal refill-from-storage list (the external manual-order
    // list lives on its own "To Order" screen).
    // Renamed again -- "Refill"
    // is now the name of the new actionable scan-to-transfer dashboard
    // (bvTitle below), so this read-only list tab needed a distinct label
    // to avoid two identically-named destinations in the menu.
    refillList: '📦 Restock List',
    storage: '📦 Storage Restock',
    // Gedeelde ingang voor Expiry Dates Detail/Lot Tracking/
    // Expiry Focus -- zie VERVAL_TABS.
    expiryLotsHub: '📅 Expiry & Lots',
    // Gedeelde ingang voor To Order/Open Orders/My Orders --
    // zie ORDER_TABS_BASIS.
    ordersHub: '🛒 Orders',
    // Gedeelde ingang voor Usage per Procedure/Usage Trends/
    // Write-offs -- zie USAGE_TABS.
    usageHub: '📈 Usage & Trends',
    expiryDatesDetail: '📅 Expiry Dates Detail',
    lotTracking: '🔍 Lot Tracking',
    usage: '👨‍⚕️ Usage per Procedure',
    toOrder: '📋 To Order',
    stockValue: '💰 Stock Value',
    // Gedeelde ingang voor Search Products/Categories -- zie
    // PRODUCT_TABS.
    productsHub: '🔎 Products',
    searchProducts: '🔎 Search Products',
    producenten: '🏭 Manufacturers',
    // Gedeelde ingang voor Leaderboard/Het Team -- zie
    // TEAM_TABS.
    teamPerformanceHub: '🏆 Team & Performance',
    // Was Nieuws/Het Team/Contactpersonen samen, nu drie losse schermen.
    newsTeam: '📰 News & Team',
    newsTitle: '📰 News',
    newsNewestProducts: 'Newest products',
    newsNoProducts: 'No products yet.',
    newsUnavailableReplaced: 'Unavailable, temporarily replaced by',
    newsNoReplacements: 'No products currently unavailable with a replacement.',
    newsReplacedBy: 'Replaced by',
    newsTeamTitle: '👥 The Team',
    newsSpecialists: 'Specialists',
    newsLabTechs: 'Lab technicians',
    newsNoTeamMembers: 'No one to show yet.',
    newsContactsTitle: '📇 Contacts',
    newsNoContacts: 'No contacts recorded yet.',
    // Samengesteld beschikbaarheids-
    // overzicht, bedoeld als landingsscherm voor de artsen-groep.
    beschikbaarheidTitle: '🩺 Availability',
    bhHint: 'What is available, how much, where, its status, and recent usage -- all in one place. Click a product for full detail.',
    bhTotalUnits: 'Total units',
    bhUsageDays: 'Usage (last {n}d)',
    bvKpiProducten: 'products to refill',
    bvKpiStuks: 'items to pick',
    bvKpiLocaties: 'locations short',
    bvStapLocatie: 'Which location are you refilling?',
    bvStapPaklijst: 'Pick these products from {berging}',
    bvStapScannen: 'Scan what you take along',
    bvLocatieOpPeil: '{loc} is fully stocked — nothing to refill here.',
    bvNuVanMax: 'now {huidig} of max {max}',
    bvGescandVan: '{n} of {m} scanned',
    bvVoortgang: '{klaar} of {n} products complete · {stuks} of {totaal} items scanned',
    bvMagazijnLeegKop: 'Short, but {berging} has none in stock',
    bvTekortVan: 'short {n}',
    tkToonMeer: 'Show {n} more ({rest} left)',
    tkNooitGeteld: 'never counted',
    tkVandaag: 'today',
    tkGisteren: 'yesterday',
    tkDagenGeleden: '{n} days ago',
    tkMaandenGeleden: '{n} months ago',
    tkKpiSteekproef: 'spot check today',
    tkKpiVervallen: 'lots past expiry',
    tkKpiBinnenkort: 'expire within 30 days',
    tkSteekproefTitel: "Today's spot check",
    tkSteekproefHint: 'Instead of counting whole cabinets: recount a few products every day. Stocuro picks what has gone longest without a check, is picked often or is worth a lot. Tap Count, scan what is there, done. Everyone sees the same list; what was counted today gets a tick.',
    tkSteekproefLeeg: 'Nothing to check: everything in stock was counted in the last {n} days.',
    tkSteekproefKlaar: 'Done for today, great! Time left? There are a few more below.',
    tkSteekproefVoortgang: '{n} of {m} done',
    tkRedenNooit: 'never checked',
    tkRedenDagen: 'not checked for {n} days',
    tkRedenHandelingen: 'picked {n}× since',
    tkRedenWaarde: '€{n} value',
    tkVolgensStocuro: 'Stocuro says {n} items',
    tkGedaanDoor: '{wie} {tijd}',
    tkTellen: 'Count',
    tkKastenTitel: 'Count a cabinet or shelf (when you have time)',
    tkKastenHint: 'Not required. Pick a cabinet and count all of it, or just one shelf: then only the products you scan are compared and the rest of the cabinet is left alone.',
    tkKastSub: '{n} products · counted: {wanneer}',
    tkPlank: 'Shelf',
    tkHeleKast: 'Whole cabinet',
    tkVervallenOp: 'expired on {datum}',
    tkBinnenkortTitel: 'Expiring soon: use first',
    tkBinnenkortHint: 'Expires within 30 days. Put these at the front, or move them to where they will be used sooner.',
    tkBinnenkortGeen: 'Nothing expires within 30 days.',
    tkKpiOnbekend: 'unknown barcodes',
    tkKpiBatch: 'without lot/expiry',
    tkKpiOnvolledig: 'incomplete products',
    tkKeerGezienN: 'scanned {n}×',
    hmTaakSteekproef: 'Spot check: still to count',
    tlPlankHint: 'Shelf count: scan everything on this shelf (one scan per item). Only the products you scan are compared; the rest of the cabinet is left alone. Is a product completely gone? Use Recount on the product page.',
    tlNogEenPlank: 'Another shelf',
    tlNaarTaken: 'To Tasks',
    tlVerplaatstTitel: 'Moved here from another cabinet',
    tlVerplaatstHint: 'These products were here, but Stocuro had them in another cabinet. They were counted and moved here from that cabinet; the product now has this cabinet as well.',
    tlZonderKast: 'no cabinet',
    lcOokElders: 'also in {n} other cabinet(s); total here {totaal}',
    pkVast: 'fixed cabinet',
    pkBeheren: 'Manage cabinets',
    pkUitleg: 'A product can lie in several cabinets of this location, each with its own min and max. New stock goes first to the cabinet that is most short, otherwise to the fixed cabinet. If you remove a cabinet, its stock goes to the fixed cabinet.',
    pkVoorraad: '{n} in stock',
    pkOpslaan: 'Save',
    pkMaakVast: 'Make fixed cabinet',
    pkWegTitel: 'Remove cabinet for this product',
    pkWegBevestig: 'Remove cabinet "{kast}" for this product? What Stocuro has in it goes to the fixed cabinet.',
    pkNieuwPlaceholder: 'Add another cabinet…',
    pkToevoegen: 'Add cabinet',
    lcKarLaden: 'cart with {n} drawers',
    lcNoodvoorraad: 'emergency stock',
    lcHoortBij: 'belongs to',
    pdLigtIn: 'Located in',
    slMistLot: 'lot number missing',
    slMistVervaldatum: 'expiry date missing',
    peNoodTitel: 'Emergency stock',
    peNoodHint: 'Min and max in the emergency stock (the Noodset). Leave at 0 if the product does not belong there. The min/max above for the location are for the regular cabinets.',
    pasNaamLabel: 'Badge not at hand? Type your name:',
    pasNaamPlaceholder: 'Start typing and pick your name…',
    pasNaamOnbekend: 'Pick your name from the list (active colleague with a valid licence).',
    bvWachtKop: 'Waiting for an order (cannot be refilled from the warehouse)',
    bvWachtTitel: '{n} product(s) waiting for an order',
    bvInBestelling: 'on order',
    bvDeelsOntvangen: 'partly received',
    bvNogTeBestellen: 'still to order',
    bsFilterPatient: '🏥 Patient-specific',
    bsColArtikelnr: 'Article no.',
    bvWachtToon: 'Show them here',
    bvWachtVerberg: 'Hide',
    sbNaarLijst: 'Scan list',
    sbKlaar: 'Scanner is on',
    sbKlaarSub: 'Just scan: no need to click in the scan box first.',
    sbTotaal: '{stuks} items scanned ({scans} scans)',
    sbNietOpLijst: 'Not on the pick list, will be moved anyway',
    plAantalProducten: '{n} products',
    plMaten: 'Sizes', plProducten: 'Products', plVoorraad: 'Stock', plVerbruik: 'Usage', plLoten: 'Lots', plBestellingen: 'Orders', plHistorie: 'History',
    plKpiVoorraad: 'items in stock ({waarde})',
    plKpiVerbruik: 'used in 12 months ({waarde})',
    plKpiBesteld: 'on order',
    plKpiTekort: 'products below level',
    plKpiVervalt: 'expire within 90 days',
    plKpiVerlopen: 'expired in stock',
    plMatenTitel: 'Size table',
    plMatenHint: 'Stock per size (all locations together). Click a number for the product.',
    plLegOk: 'at level', plLegLaag: 'below level', plLegLeeg: 'empty', plLegNiet: 'size not in the range',
    plBuitenTabel: '{n} product(s) of this line have no sizes and are only listed under Products.',
    plVerbruiktN: '{n} used (12 mo)',
    plBesteldN: '{n} on order',
    plVoorraadTitel: 'Stock by location and cabinet',
    plKastProducten: '{n} product(s)',
    plGeenVoorraad: 'No stock of this product line.',
    plVerbruikTitel: 'Usage per month',
    plTopVerbruik: 'Most used (12 months)',
    plGeenVerbruik: 'No usage registered in the last 12 months.',
    plLotenTitel: 'Lots in stock',
    plLotenHint: 'Sorted by expiry date: what expires first is on top.',
    plVerlopen: 'expired',
    plGeenLoten: 'No lots in stock.',
    plBestellingenTitel: 'Orders',
    plBesteldOntvangen: '{besteld} ordered, {ontvangen} received',
    plGeenBestellingen: 'No orders for this product line yet.',
    plHistorieTitel: 'History',
    plHistorieHint: 'The last 40 bookings of this product line.',
    plGeenHistorie: 'No bookings yet.',
    vdTab: '🧵 Guidewires',
    vdTitel: 'Guidewires',
    vdSub: 'Everything we have: which sizes, which properties, when to use them and what sets them apart.',
    vdKpiProducten: 'guidewires in use', vdKpiFamilies: 'families', vdKpiStuks: 'items in stock', vdKpiVerbruik: 'used in 12 months',
    vdKeuzeTitel: 'Which wire do I need?',
    vdKeuzeHint: 'Choose what you want to do; the matching wires light up.',
    vdKlusToegang: 'Insert a sheath after puncture', vdKlusDiagnostiek: 'Advance or exchange a catheter', vdKlusSelectief: 'Select a vessel / cross a stenosis',
    vdKlusSteun: 'Sheath, stent or drain: support needed', vdKlusStentgraft: 'Stent graft (EVAR/TEVAR)', vdKlusKlein: 'Small vessels (0.018" / 0.014")',
    vdKlusOcclusie: 'Cross an occlusion', vdKlusMicro: 'Microcatheter / embolization',
    vdBasisDikte: 'Diameter', vdBasisLengte: 'Length', vdBasisTip: 'Tip and coating',
    vdDikte035: 'standard: sheaths, diagnostic catheters, large stents',
    vdDikte018: 'smaller vessels, 0.018" balloons and stents',
    vdDikte014: 'smallest vessels and occlusions, 0.014" systems',
    vdDikte012: 'microwires for microcatheters',
    vdLengteKort: 'short: puncture, sheath, drain',
    vdLengteStandaard: 'standard: advance a catheter or balloon',
    vdLengteWissel: 'exchange length: swap catheters, balloons and stents',
    vdLengteRegel: 'Rule of thumb: to exchange over a wire you need about twice the catheter length. The wire size is on the catheter, balloon and stent packaging.',
    vdTipRecht: 'Straight', vdTipAngled: 'Angled: steerable with torque', vdTipJ: 'J-tip: atraumatic, glides along the vessel wall', vdTipVormbaar: 'Shapeable: bend your own curve', vdTipTaper: 'Tapered: thinner end',
    vdCoatHydro: 'Hydrophilic', vdCoatHydroUitleg: 'Very slippery when wet. Crosses stenoses and bends, but also goes subintimal more easily.',
    vdCoatPtfe: 'PTFE / silicone', vdCoatPtfeUitleg: 'Smooth but not slippery. Predictable, good grip for exchange and support.',
    vdSpectrumTitel: 'From navigating to supporting',
    vdSpectrumHint: 'Soft, steering wires on the left, stiff rails for devices on the right. Higher means more slippery. Click a wire.',
    vdGlijden: 'Glide', vdSteun: 'Support', vdTipStijf: 'Tip force', vdNavigeren: 'navigate', vdOndersteunen: 'support',
    vdMatenTitel: 'Which sizes do we have?', vdDikte: 'Diameter', vdLengte: 'Length (cm)',
    vdMatenHint: 'Items in stock per diameter and length, all wires together. Click a number to see those wires.',
    vdMaatTitel: '{n} product(s) in this size',
    vdOpVoorraad: 'in stock', vdInzet: 'Use it for', vdSterk: 'Strengths', vdLetOp: 'Watch out',
    vdNietMeer: 'No longer in use:',
    vdDisclaimer: 'This guide is an orientation for the team. The scales compare the wires with each other; they are not manufacturer values. The instructions for use (IFU) and the physician\'s choice always come first.',
    svTitel: '🔗 Merge with an existing product',
    svUitleg: 'Is this the same product as one already in Stocuro (for example a new barcode or packaging)? Merge them: bookings and stock move to the existing product, this EAN becomes an alternative barcode there, and this product disappears.',
    svKnop: '🔗 Merge with existing product…',
    svKoppelKnop: '🔗 Belongs to existing product',
    svBron: 'This product will be merged into an existing product: {naam}',
    svZoekLabel: 'Find the existing product',
    svZoekPlaceholder: 'Name, EAN, brand or article number…',
    svTypHint: 'Type part of the name, brand, article number or EAN.',
    svGeenHits: 'No product found.',
    svVerdwijnt: 'disappears', svBlijft: 'stays',
    svWordtAlt: 'EAN {ean} becomes an alternative barcode of {naam}: scanning it books straight onto that product',
    svGaanMee: 'move along',
    svVoorraadMee: 'Stock moves along:',
    svPlekMee: 'Place moves along:',
    svPlekVervalt: 'Place dropped (the existing product already has a place there):',
    svVeldDoos: 'Box EAN', svVeldLogistiek: 'Logistics code', svVeldArtikelref: 'Article number', svVeldFoto: 'Photo',
    svVeldMee: 'moves along',
    svVeldVervalt: 'dropped (existing product already has {doel})',
    svFotoMee: 'Photo moves along', svFotoVervalt: 'Photo dropped (existing product already has a photo)',
    svBackupHint: 'A backup is made automatically first. Merging happens in one go: if anything fails, nothing changes.',
    svAnderProduct: '← Choose another product',
    svUitvoeren: 'Merge',
    svBezig: 'Working…',
    svKlaar: 'Merged with {naam}.',
    onbAantalScans: 'scanned {n}×',
    ovKnop: '🗑️ Delete',
    ovTitel: '🗑️ Delete unknown product',
    ovGeenProduct: '(no product created, only reports)',
    ovVoorraadWeg: 'This stock disappears from Stocuro:',
    ovHint: 'Everything above is deleted permanently, as if it was never scanned. A backup is made automatically first. Is it an existing product after all? Then choose "Belongs to existing product".',
    ovDoe: 'Delete permanently',
    slKnop: '🚫 Shelf empty',
    slKnopTitel: 'Not available in {berging}: hidden from the list until tomorrow',
    slVandaagKop: '{n} reported as shelf empty in {berging} today',
    slToon: 'show', slVerberg: 'hide',
    slOngedaan: 'Undo',
    slVandaagNiet: 'Not available today',
    slDagenNiet: 'Not available for {n} days',
    slSinds: 'since {datum}',
    slKeerGemeld: 'reported {n}×',
    slToch: 'Reported as shelf empty, but scanned after all: available again after saving',
    slTitel: '🚫 Not available when refilling',
    slNu: 'Now: {tekst} in {locatie}',
    slNooit: 'Never reported as "shelf empty".',
    sl12m: 'Last 12 months: not available {keer}×, {dagen} day(s) in total.',
    slColVan: 'From', slColTot: 'Until', slColDagen: 'Days', slColWaar: 'Where', slColMeldingen: 'Reports', slColGemeldDoor: 'Reported by',
    slAccountGeenNaam: 'Stocuro account (no name)', slLaatstDoor: 'last reported by {naam}',
    slNogOpen: 'still not available',
    oeStapPatient: 'For which patient?',
    oeVrijeTekstExtra: 'Something else, not in the list (free text, optional)',
    oeKiesProduct: 'Choose at least one product from the list, or describe what needs to be ordered.',
    oeCatalogusTitel: 'Products for {proc}',
    oeCatalogusZoek: 'Search size or catalogue number…',
    oeOpVoorraad: '{n} in stock',
    oeGroepGekozen: '{n} chosen',
    oeGekozen: '{n} product(s), {stuks} items:',
    eaTitel: 'Patient-specific order',
    eaBesteldDoor: 'requested by {naam}',
    eaNuBestellen: 'Order these products in OBZ now ("Copy for OBZ") and then tick them as ordered.',
    eaCompleet: '✓ Complete: everything has arrived',
    eaOntvangenVan: '{n} of {m} items received',
    eaNogBestellen: '{n} not ordered yet',
    eaKopieer: '📋 Copy for OBZ',
    eaGekopieerd: '✓ Copied',
    eaAllesBesteld: '✓ All ordered in OBZ',
    eaAantal: 'Quantity', eaBesteld: 'Ordered', eaOntvangen: 'Received',
    eaBarcodeVolgt: 'Barcode follows: recognised by the catalogue number',
    eaScanTitel: 'Arrived? Scan the products',
    eaScanHint: 'Each scan goes to the line with the same product and is booked as a receipt in the warehouse. If a product is not in this order, nothing is booked.',
    eaOntvangKnop: 'Receive',
    eaOntvangKnopN: 'Receive {n} items',
    eaOntvangenMelding: '{n} item(s) received and booked',
    eaHoortBij: 'This line belongs to an order with several products.',
    eaOpen: 'Open the whole order',
    mdCatalogus: 'Product catalogue (patient-specific)',
    mdCatalogusPlaceholder: 'Product lines, e.g. EXCLUDER, DRYSEAL',
    mdOpslaan: 'Save',
    ebeCatTitel: '🧾 Choose the supplier products',
    ebeCatUitleg: 'Choose the exact products (with catalogue number) from the catalogue. They become lines of this order, so you can see per product what has been ordered and received.',
    ebeCatKies: 'Catalogue',
    ebeCatVervang: 'Replace the description "{oms}" with these products',
    ebeCatToevoegen: 'Add to this order',
    ebeCatLeeg: 'This catalogue has no products (yet).',
    bsPatientOrder: 'Patient order',
    bsPatientOrderRegels: '{n} product(s)',
    bsDagenOpen: 'open for {n} days',
    bsOpenOrder: 'Open order',
    bsEnMeer: '+{n} more',
    eaBewerk: '✏️ Edit',
    eabTitel: 'Edit patient order',
    eabGegevens: 'Order details',
    eabGegevensHint: 'These details apply to all products in the order.',
    eabProducten: 'Products in the order',
    eabWeg: 'Remove',
    eabWegNiet: 'Something has already been received: this product cannot be removed.',
    eabToevoegen: 'Add products',
    eabErbij: 'Adding: {n} product(s), {stuks} items:',
    eabAllesWeg: 'You are removing all products: the whole order will disappear. Continue?',
    eabOpgeslagen: 'Order saved',
    poTitel: 'Return a patient order',
    poUitleg: 'Choose the order the return belongs to; you see what has been used and scan what goes back.',
    poGeen: 'No patient order (regular return)',
    poTelling: '{aanwezig} present · {verbruikt} used · {retour} returned',
    poAanwezig: 'still present', poVerbruikt: 'used', poRetour: 'returned', poVoorraad: 'kept as stock',
    poScanHint: 'Scan below what goes back ({n} item(s) still present). Used items do not need to be scanned.',
    poRestKnop: '🗄️ Keep the rest as stock',
    poRestBevestig: 'The {n} item(s) still present become regular stock and the order is closed. Continue?',
    poRestKlaar: '{n} item(s) kept as regular stock; the order is closed.',
    poKnop: 'Return {n} items of this patient order ({van})',
    poNietInOrder: 'Not part of this patient order (or already used/returned)',
    statusBadgeOpVoorraad: 'In stock',
    roPoTitel: 'Patient-specific order',
    roPoUitleg: 'Something arriving for a patient order? Choose the order; what you scan then goes to that order.',
    roPoGeen: 'No patient order (regular receipt)',
    roPoTelling: '{binnen} of {gevraagd} received',
    roPoScanHint: 'Scan below what arrives ({n} item(s) to go); it is booked in {loc}.',
    roPoKnop: 'Receive {n} items for this patient order ({loc})',
    roPoNietInOrder: 'Not part of this patient order',
    managementCockpitTitle: '📊 Reporting',
    rtFilterAlles: 'All',
    rtFilterTelling: 'Count',
    rtVandaag: 'Today',
    rtGisteren: 'Yesterday',
    rtZoekPlaceholder: 'Search by product, lot, person or location...',
    rtGeenTreffers: 'No scan actions found with this filter.',
    rtToonMeer: 'Show {n} more ({totaal} left)',
    oeStapWat: 'What needs to be ordered?',
    oeStapVoorWie: 'For which procedure and specialist?',
    oeSpecialistHint: 'Specialists only. A lab technician only appears for a procedure that allows it (such as PICC line).',
    hmGoedemorgen: 'Good morning',
    hmGoedemiddag: 'Good afternoon',
    hmGoedenavond: 'Good evening',
    hmKpiBijvullen: 'To refill',
    hmKpiBijvullenSub: 'positions below level',
    hmKpiBestellen: 'To order',
    hmKpiBestellenSub: 'manual, below level',
    hmKpiVervalt: 'Expires ≤ 30 days',
    hmKpiVervaltSub: 'lots, {n} of which already expired',
    hmKpiTaken: 'Open tasks',
    hmKpiTakenSub: 'spot check, expired, unknown',
    hmNogDagen: '{n} d left',
    hmStuk: '{n} pcs',
    hmTaakKastcontrole: 'Cabinet counts due',
    hmTaakVervallen: 'Expired stock to write off',
    hmTaakOnbekend: 'Unknown products',
    hmTaakOnvolledig: 'Incomplete product data',
    hmTaakBatch: 'Stock without lot number',
    hmNogTeOntvangen: '{n} still to receive',
    hmVervangenDoor: 'replaced by {naam}',
    hmGeenVervangers: 'No replaced products.',
    opmUitklap: '+ Add a note',
    slPlaceholder: 'Scan here... (the scanner types the barcode + Enter)',
    slLeeg: 'Nothing scanned yet. What you scan shows up here right away with name, lot and expiry date.',
    slKop: '{scans} scans · {producten} products · {stuks} units',
    slPas: 'Staff pass recognised',
    slVervallen: 'expired ({datum})',
    slVervaltOver: 'expires in {n} days',
    slNogNietVervallen: 'not expired yet (until {datum})',
    slNietOpLocatie: 'Stocuro has {n} at {loc}',
    slOnbekend: 'unknown barcode: Stocuro will ask what it is when you save',
    slOnbekendTitel: 'Unknown barcode',
    slStuks: '= {n} units',
    slWeg: 'Remove one scan',
    nieuweScanronde: 'New scan round',
    stapScannen: 'Scan',
    roHint2: 'Scan the barcodes of what comes in. You see right away what Stocuro recognises.',
    roKnop: 'Receive {n} units into {loc}',
    suKnop: 'Register {n} units used at {loc}',
    wfKnop: 'Write off {n} units as expired ({loc})',
    tfWaar: 'From where to where?',
    tfZelfdeLocatie: 'From and to are the same location, choose another destination.',
    tfTransferUitleg: 'to another location',
    tfReturnUitleg: 'back to the supplier',
    tfRedenBijvullen: 'Refill',
    tfRedenAndereKamer: 'To another room',
    tfRedenOverig: 'Other',
    tfRedenRetourLev: 'Return to supplier',
    tfRedenBeschadigd: 'Damaged',
    tfRedenVerkeerd: 'Wrong delivery',
    tfKnopVerplaats: 'Move {n} units: {van} → {naar}',
    tfKnopRetour: 'Return {n} units from {van}',
    htKnop: 'Recount',
    htKnopTitel: 'Count this product at this location again',
    htTitel: 'Recount',
    htLocatie: 'Location: {locatie}',
    htVasteKast: 'fixed cabinet: {kast}',
    htVolgensStocuro: 'According to Stocuro',
    htGeenVoorraad: 'no stock',
    htGeenLot: 'no lot',
    htUitleg: 'Scan every unit of this product you find at this location, also in other cabinets of this room. Other products and unknown barcodes do not count. Nothing is booked until you click Save after checking.',
    htScanLabel: 'Units found',
    htScanPlaceholder: 'Scan here...',
    htControleer: 'Check',
    htNietsGevonden: 'Nothing found',
    htNietsVraag: 'Is there really no {naam} left at {locatie}? Then all {n} units will be written off as shortage (after checking).',
    htScanEerst: 'Scan the units you find first, or choose "Nothing found".',
    htUitkomstTitel: 'Comparison per lot',
    htNietMeegeteld: 'Not counted:',
    htOnbekend: '{n} unknown barcode(s)',
    htColStocuro: 'Stocuro',
    htColGeteld: 'Counted',
    htAllesKlopt: 'Everything matches: nothing needs to be booked.',
    htTekortTekst: '{n} unit(s) will be written off as shortage ({waarde}).',
    htOverschotTekst: '{n} unit(s) will be added as surplus.',
    htOpslaan: 'Save',
    htBevestig: 'Confirm',
    htOpgeslagen: 'Saved: {n} correction(s) booked.',
    htOpgeslagenGeen: 'Saved: everything matched, nothing booked.',
    rpTabOverzicht: 'Overview',
    rpTabVoorraad: 'Stock',
    rpTabVerbruik: 'Usage',
    rpTabHoudbaarheid: 'Shelf life',
    rpTabBestellingen: 'Orders',
    rpTabDatakwaliteit: 'Data quality',
    rpTabTeam: 'Team',
    rpTabLicentie: 'Licence',
    rpStand: 'As of {tijd}',
    rpVernieuw: 'Refresh',
    rpPrint: 'Print',
    rpKpiVoorraadwaarde: 'Stock value',
    rpKpiVoorraadSub: '{stuks} units · {producten} products',
    rpKpiVervalrisico: 'Expiry risk (≤ 90 days)',
    rpKpiVervalSub: '{verlopen} units expired · {binnen} within 90 days',
    rpKpiTeBestellen: 'To order',
    rpKpiTeBestellenSub: 'manual, below level',
    rpKpiOpenBestellingen: 'Open orders',
    rpKpiOudste: 'oldest open {n} days',
    rpGeenOpen: 'nothing on its way',
    rpKpiDatakwaliteit: 'Data quality',
    rpKpiDqSub: '{compleet} of {totaal} products complete',
    rpAandVerlopen: '{loten} lots are past their expiry date: {stuks} units, {waarde}.',
    rpAandD30: '{loten} lots expire within 30 days: {stuks} units, {waarde}.',
    rpAandLeeg: '{n} stock positions are completely empty.',
    rpAandTeBestellen: '{n} products with order type Manual need to be ordered.',
    rpAandLangOpen: '{n} orders have been open for more than 14 days.',
    rpAandVerplaats: '{n} relocation advices: move stock that is about to expire to where it is used faster.',
    rpAandPrijs: '{n} products have no price yet, so every value in this report is too low.',
    rpBekijk: 'View',
    rpNaarVoorraad: 'Go to Stock',
    rpNaarBestellingen: 'Go to Orders',
    rpAandachtTitel: 'Needs attention',
    rpAandachtNiets: 'Nothing needs attention right now. 🎉',
    rpWaardePerLocatie: 'Value per location',
    rpTopCatMaand: 'Most used — {maand}',
    rpOnderMinimum: 'Below level',
    rpOnderMinSub: '{auto} automatic · {hand} manual',
    rpLeegPosities: 'Empty positions',
    rpLeegSub: 'product at 0 where it should be stocked',
    rpPrijsWaarschuwing: '{n} products have no price yet; their stock counts as €0 here. See Data quality.',
    rpWaardePerBesteltype: 'Value per order type',
    rpWaardePerCategorie: 'Value per category',
    rpDuursteProducten: 'Most valuable stock positions',
    rpPerProcedure: 'Cost per procedure (last 90 days)',
    rpProcSub: '{n} procedures · {per} per procedure',
    rpGeenProcedures: 'None of the {n} units used in the last 90 days have a procedure or specialist. Fill those in when scanning usage to see the cost per procedure and per specialist here.',
    rpZonderProcedure: '{n} units were used without a procedure and are not included here.',
    rpPerSpecialist: 'Cost per specialist (last 90 days)',
    rpOverDatum: 'Past expiry',
    rpLotenStuks: '{loten} lots · {stuks} units',
    rpBinnen30: 'Expires within 30 days',
    rpBinnen90: 'Expires in 31–90 days',
    rpAfgeboekt12: 'Written off (12 months)',
    rpWaardePerTermijn: 'Stock value per expiry window',
    rpTermijn_verlopen: 'Past expiry',
    rpTermijn_d30: 'Within 30 days',
    rpTermijn_d90: '31–90 days',
    rpTermijn_d180: '3–6 months',
    rpTermijn_d365: '6–12 months',
    rpTermijn_langer: 'More than a year',
    rpTermijn_geen: 'No expiry date',
    rpBinnenkortTitel: 'Past expiry or within 90 days',
    rpVerplaatsKnop: 'Relocation advice ({n})',
    rpAfboekenKnop: 'Write off expired',
    rpGeenBinnenkort: 'No lots past expiry or expiring within 90 days.',
    rpColDagen: 'Days',
    rpDagenGeleden: '{n} d past expiry',
    rpOpenSub: '{stuks} units on the way · {waarde}',
    rpDoorlooptijd: 'Average lead time',
    rpDagen: '{n} days',
    rpDoorloopSub: 'over {n} completed orders · longest {max} days',
    rpDoorloopGeen: 'no completed orders yet',
    rpEenmaligOpen: 'Patient-specific orders',
    rpEenmaligSub: 'not yet completed',
    rpTeBestellenTitel: 'To order now (manual)',
    rpNietsTeBestellen: 'Nothing needs to be ordered manually right now.',
    rpOpenTitel: 'Open orders',
    rpGeenOpenUitleg: 'There are no open orders. Once you order something via Orders, you will see here how long it has been on its way.',
    rpColNogTeOntvangen: 'Still to receive',
    rpDqHeroTitel: '{compleet} of the {totaal} active products are fully filled in',
    rpDqHeroUitleg: 'Complete product data makes reporting, ordering and refilling reliable. Click a check to see the products.',
    rpDqPerControle: 'Per check',
    rpDqKlik: 'Click to show only these products',
    rpDqTeDoen: '{n} to do',
    rpDqHoudbaar: 'Shelf-life data is known for {n} of the {totaal} products. It fills itself once a product with an expiry date is received, so it does not count towards the score.',
    rpDqLijstFilter: '{punt}: {n} products',
    rpDqLijst: 'To improve ({n} products, most issues first)',
    rpDqFilterUit: 'Click the check again to show all products.',
    rpDqAllesGoed: 'All good.',
    rpToonTop25: 'Show only the first 25',
    rpScansMaand: 'Scans this month',
    rpProceduresMaand: 'Procedures this month',
    rpGeenProceduresTeam: 'No procedures with a specialist this month yet.',
    rpNaarLeaderboard: 'Full leaderboard',
    rpGebruikers: 'Users',
    rpLicentieGeldig: 'Valid licence',
    rpLicentieVrij: 'of which {n} free',
    rpLicentieGeblokkeerd: 'Blocked',
    mcHint: 'The most important figures from Stock Value, Usage & Trends and Team & Performance combined on one page.',
    mcTopCategories: 'Highest-value categories',
    mcSeeFullValue: 'See full stock value',
    mcLatestMonth: 'Latest month ({maand})',
    mcUsageTotal: 'Total usage',
    mcSeeFullTrends: 'See full usage & trends',
    mcTeamTitle: 'Top scans this month',
    mcSeeFullTeam: 'See full team & performance',
    // ("Rapportage-
    // pagina volledig herzien"): tab labels for the five dimensions +
    // the new Actions tab's tile labels/hint.
    rpDimVoorraad: '📦 Stock',
    rpDimVerbruik: '📈 Usage',
    rpDimTeam: '👥 Team',
    rpDimActies: '⚡ Actions',
    rpDimLicentie: '🔑 License',
    rpActiesHint: 'Open recommendations and shortages that need attention -- each tile links to its full dashboard.',
    rpAfboekingenVervallen: 'Expired (last year)',
    rpAfboekingenTekort: 'Shortages (last year)',
    sidebarHome: 'Home',
    sidebarSearchPlaceholder: '🔍 Search...',
    vtHint: 'One table for everything about current stock -- filter by what needs attention, or toggle extra columns on as needed.',
    vtColAdvies: 'Min/max advice',
    vtColUsage: 'Recent usage',
    vtColProducer: 'Manufacturer',
    vtColKastlocatie: 'Cabinet location',
    vtEmpty: 'No products match this filter/search.',
    vtFilterAlles: 'All',
    vtFilterLeeg: '🔴 Empty',
    vtFilterLaag: '🟡 Low',
    vtFilterBijvullen: '📦 Can be refilled',
    vtFilterBerging: '🚚 Storage: needs ordering',
    vtFilterHandmatig: '🛒 Manual order needed',
    vtFilterVervalt: '📅 Expires within 6mo',
    vtFilterAdvies: '📈 Advice differs',
    vtFilterVerplaats: '↔️ Transfer suggested',
    vtAdviesWaarde: 'min {min} / max {max}',
    vtVerplaatsNaar: '↔️ Move to {locatie} ({dagen}d left)',
    // Bugfix: voorheen kreeg een rij die onder minimum
    // zit maar niet bijgevuld kan worden (Storage zelf leeg) gewoon een
    // lege actiekolom ("-"), wat het tekort onzichtbaar maakte. Nu een
    // duidelijke waarschuwing i.p.v. niets.
    vtBergingLeeg: '⚠️ Storage empty',
    bsHint: 'Everything that needs ordering or is already on order, in one place -- filter by status.',
    bsColType: 'Type',
    bsTypeHandmatig: 'Manual order',
    bsTypeEenmalig: 'Patient-specific order',
    bsTypeOrder: 'Regular order',
    bsEmpty: 'No orders match this filter.',
    bsFilterAlles: 'All',
    bsFilterTeBestellen: 'To order',
    bsFilterInBestelling: 'On order',
    bsFilterGedeeltelijk: 'Partially received',
    bsFilterMijn: 'Mine',
    ctTitle: '📇 Contacts',
    ctHint: 'Manufacturers and their contact people together -- switch view below.',
    ctViewPersonen: 'People',
    ctViewBedrijven: 'Manufacturers',
    ctNoDetails: 'No phone, email or note on file for this contact.',
    tkTitle: '✅ Tasks',
    expiryFocus: '⏳ Expiry Focus',
    transferAdvice: '🔀 Transfer Advice',
    categories: '📁 Categories',
    openOrders: '🚚 Open Orders',
    usageTrends: '📈 Usage Trends',
    errorLog: '⚠️ Error Log',
    unknownProducts: '❓ Unknown Products',
    auditLogTitle: '🗂️ Audit Log',
    opHint: 'Barcodes scanned during Goods Receipt, Transfer + Returns, Material Usage, Write Off Expired, or Stock Count that did not match any known product. Each one is created automatically as a real product, using the description the scanner typed in as a temporary name -- it already shows up in stock and works everywhere. Finish it up below: fill in the real name, category, price, and so on.',
    opNone: 'No unknown barcodes right now.',
    opLastSeen: 'Last seen',
    opMaakArtikel: 'Create this product',
    opAfronden: 'Finish this product',
    onbTitel: 'Unknown barcode(s)',
    onbUitleg: "These barcodes aren't recognized yet. Fill in a short description once per product (several scans of the same product share one field), so an admin can create it properly -- nothing is booked until you do. Is it a product that already exists in Stocuro? Then merge it afterwards via Unknown products.",
    onbPlaceholder: 'e.g. green suture set, Ethicon',
    onbIndienen: 'Submit again',
    onbOmschrijvingen: 'Description(s)',
    onbLotloos: 'This product has no lot number / expiry date (this is the correct barcode, nothing more to scan)',
    lotTitel: 'Missing lot number',
    lotUitleg: "This scan doesn't contain a lot number, but this product normally has one -- probably the wrong barcode was scanned. Resolve each one below before this submission is booked.",
    lotKiesOptie: 'Choose a lot...',
    lotGeen: '(no lot number)',
    lotNummerLabel: 'Lot number',
    lotVervaldatumLabel: 'Expiry date',
    lotBevestigGeen: 'This package really has no lot number (e.g. a damaged label) -- book without one',
    lotIndienen: 'Submit again',
    apLotTracking: 'Lot/expiry tracking',
    apLotTrackingAuto: 'Automatic (default -- learns from scan history)',
    apLotTrackingMet: 'Always has a lot number/expiry date',
    apLotTrackingZonder: 'Never has a lot number/expiry date',
    apLotTrackingNogAanvullen: 'For now without lot (still to be completed)',
    apLotTrackingHint: "Only override this if you already know -- 'Automatic' works for most products.",
    gs1LotScanLabel: 'Or scan the barcode to fill this in automatically',
    gs1LotScanPlaceholder: 'Scan here...',
    forms: '📋 Forms',
    scanUsage: '✅ Material Usage',
    receiveStock: '📦 Goods Receipt',
    transferReturns: '🔄 Transfer + Returns',
    manualOrder: '🛒 Manual Order',
    oneOffOrder: '🏥 Patient-specific order',
    addProduct: '➕ Add Product',
    writeOffExpired: '🗑️ Write Off Expired',
    admin: '⚙️ Admin',
    adminGroupAccess: 'Access',
    adminGroupSettings: 'Settings',
    bkTitel: '💾 Backups',
    bkHint: 'Backups of the complete database (products, stock, transactions, users, settings). Download them regularly to a USB stick or network drive: backups that only live on this server are lost with it. They contain personal data -- store them safely.',
    bkDagelijks: 'Make a backup automatically every hour (only when something changed)',
    bkDagelijksHint: 'Made in the background while Stocuro is open somewhere. No other setup needed.',
    bkBewaardagen: 'Keep daily backups for (days)',
    bkBewaarmaanden: 'Keep monthly backups for (months, 0 = none)',
    bkSchema: 'Retention: every backup of the last {uren} hours, then the last one of each day ({dagen} days) and the last one of each month ({maanden} months). Manual backups are always kept.',
    bkLaag_uur: 'hour', bkLaag_dag: 'day', bkLaag_maand: 'month',
    bkOpslaan: 'Save settings',
    bkOpgeslagen: 'Saved.',
    bkNuMaken: 'Make a backup now',
    bkBezig: 'Making backup…',
    bkGemaakt: 'Backup made ({grootte}).',
    bkGeen: 'No backups yet.',
    bkColDatum: 'Date',
    bkColSoort: 'Type',
    bkColGrootte: 'Size',
    bkSoort_auto: 'Automatic',
    bkSoort_handmatig: 'Manual',
    'bkSoort_voor-herstel': 'Before restore',
    bkDownload: 'Download',
    bkVerwijderen: 'Delete',
    bkVerwijderenBevestig: 'Permanently delete the backup of {datum}?',
    bkLaatste: 'Most recent backup: {datum}',
    bkWaarschuwingOud: 'Warning: the most recent backup is more than 2 days old.',
    bkSoort_geupload: 'Uploaded',
    bkColVersie: 'Version',
    bkTerugzetten: 'Restore',
    bkHerstelTitel: 'Restore backup of {datum}',
    bkHerstelUitleg: 'All current data is replaced by the data from this backup. Everything scanned or changed after {datum} is lost. A safety copy of the current state is made first, so this can be undone. While restoring (usually a few seconds) nothing can be saved.',
    bkHerstelDatum: 'Type the date of the backup to confirm: {dag}',
    bkHerstelWachtwoord: 'Your password',
    bkHerstelKnop: 'Restore now',
    bkHerstelBezig: 'Restoring… do not close this page.',
    bkHersteld: 'Backup restored ({n} tables). A safety copy of the previous state is in the list as "Before restore". The page will now reload.',
    bkUploadTitel: 'Upload a backup',
    bkUploadHint: 'For example after a new installation: upload a backup you downloaded earlier, then restore it from the list. Maximum file size on this server: {max}.',
    bkUploadKnop: 'Upload',
    bkGeupload: 'Backup uploaded.',
    adminGroupDataQuality: 'Data Quality',
    users: '👥 Users',
    masterData: '🗂️ Master Data',
    locations: '📍 Locations',
    // Statische app.php-markup (modal, koppen) via data-i18n -- moeten ook
    // in EN staan, anders valt t() voor Engelstalige gebruikers terug op
    // de kale key-naam (geen EN-tekst elders om op terug te vallen).
    logout: 'Sign out',
    loginLink: 'Log in',
    gastBannerText: "🔍 You're viewing a read-only demo — nothing you enter or change here is saved.",
    gastBannerLink: 'Log in with a test account to try editing →',
    modalOrderTitle: '📦 Create order',
    product: 'Product:',
    quantity: 'Quantity:',
    orderedBy: 'Ordered by:',
    channel: 'Channel:',
    channelPhone: 'Phone',
    channelOther: 'Other',
    noteOptional: 'Note (optional):',
    cancel: 'Cancel',
    save: 'Save',

    // Gedeelde bouwstenen: kolomkoppen, knoppen en generieke meldingen die
    // op meerdere schermen identiek terugkomen.
    backLabel: '← Back',
    errorLabel: 'Error',
    somethingWrong: 'Something went wrong',
    loading: 'Loading...',
    editLabel: 'Edit',
    deleteLabel: 'Delete',
    addLabel: 'Add',
    csvExportLabel: '⬇️ Download CSV',
    yesLabel: 'Yes',
    noLabel: 'No',
    activeLabel: 'Active',
    inactiveLabel: 'Inactive',
    neverLabel: 'Never',
    noneRecorded: 'None recorded.',
    noPhoto: 'No photo',
    colProduct: 'Product',
    colLocation: 'Location',
    colCabinet: 'Cabinet',
    colCurrent: 'Current',
    colMin: 'Min',
    colMax: 'Max',
    colValue: 'Value',
    colStockStatus: 'Stock Status',
    colOrderStatus: 'Order Status',
    colDate: 'Date',
    colType: 'Type',
    colQty: 'Qty',
    colQuantity: 'Quantity',
    colSpecialist: 'Specialist',
    colProcedure: 'Procedure',
    colNote: 'Note',
    colStatus: 'Status',
    colLot: 'Lot',
    colExpiryDate: 'Expiry date',
    colManufacturer: 'Manufacturer',
    colPrice: 'Price',
    colUnits: 'Units',
    colMonths: 'Months',
    colAction: 'Action',
    colOrderedOn: 'Ordered on',
    colOrdered: 'Ordered',
    colReceived: 'Received',
    // Eerste/laatste ontvangstdatum
    // zichtbaar op het orderdetailscherm (was al bijgehouden in de
    // database maar nooit getoond), zie includes/orders.php::getOrderDetail().
    odFirstReceivedOn: 'First received on',
    odLastReceivedOn: 'Last received on',
    odNotYetReceived: 'Not yet received',
    colRemaining: 'Remaining',
    colOrderedBy: 'Ordered by',
    colChannel: 'Channel',
    colDaysOpen: 'Days open',
    colTotalUsed: 'Total Used',
    colRole: 'Role',
    colName: 'Name',
    colActive: 'Active',
    colCategory: 'Category',
    colBelowMin: 'Below min',
    colLotsUnder6mo: 'Lots < 6 mo',
    colProducts: 'Products',
    colEmail: 'Email',
    colLastLogin: 'Last login',
    colLanguage: 'Language',

    // Recent Transactions
    rtHint: 'Last 7 days only. Use this to fix a scanning mistake (e.g. scanned from the wrong location) -- older history cannot be edited here.',
    rtNoneRecent: 'No transactions in the last 7 days.',
    rtEdited: 'edited',
    rtConfirmDelete: 'Delete this transaction? This directly changes the stock count and cannot be undone from here.',
    rtSave: 'Save',
    rtCancel: 'Cancel',
    rtTypeReceived: 'Goods Receipt',
    rtTypeUsed: 'Material Usage',
    rtTypeTransfer: 'Transfer',
    rtTypeTransferIn: 'Transfer in',
    rtTypeTransferOut: 'Transfer out',
    rtTypeReturned: 'Returned',
    rtTypeSurplus: 'Stocktake: surplus',
    rtTypeShortage: 'Stocktake: shortage',
    rtTypeExpired: 'Expired write-off',
    rtTypeNegativeCorrection: 'Automatic correction (count was off)',
    rtViewLines: 'View lines ({n})',
    rtHideLines: 'Hide lines',
    rtConfirmDeleteBatch: 'Delete this whole scan action ({n} line(s))? This directly changes the stock count for every line in it and cannot be undone from here.',
    colLines: 'Lines',

    // Overview
    ovHideEmpty: 'Hide items with zero stock',
    ovNothing: 'Nothing to show',
    ovNothingInStock: 'Nothing to show currently in stock.',
    ovNothingAll: 'Nothing to show.',

    // Tasks
    tkCountsDue: 'Stock counts due',
    tkCountsHint: 'Every cabinet should be physically counted (scan everything in it) about every {n} months. The cabinets below are overdue. A cabinet name belongs to its location: Cabinet 1 in one room is not Cabinet 1 in another. A location without cabinets yet must first get them via Stock-take.',
    tkNogGeenKasten: 'No cabinets yet',
    tkNaarInventarisatie: 'Set up via Stock-take',
    tkGeenKastenHier: 'This location has no cabinets yet -- create them first via Stock-take (Admin tasks).',
    tkNothingDue: 'Nothing due right now.',
    colLastCounted: 'Last counted',
    tkStartCount: 'Start count',
    // Vrijwillige actie, geen taak --
    // "opnieuw voorraadtelling uitvoeren" voor ELKE actieve locatie, niet
    // alleen de locaties die hierboven al overdue zijn.
    tkHerTellenTitel: 'Run a stock count anytime',
    tkHerTellenHint: 'Not overdue, but want to double-check a cabinet right now? Pick a location and cabinet below and start a count whenever it suits you -- this isn\'t a required task.',
    tkHerTellenStart: 'Start count',
    tkHerTellenGeen: 'No active locations to choose from.',
    tkHerTellenKastLabel: 'Cabinet',
    tkPastExpiry: 'Past expiry: write off',
    tkPastExpiryHint: 'Still in stock but past their expiry date. Use 🗑️ Write Off Expired to remove them from stock.',
    tkNothingExpired: 'Nothing past its expiry date.',
    tkGoWriteOff: 'Go to Write Off Expired',
    tkOntbrekendeBatch: 'Missing batch/expiry data',
    tkOntbrekendeBatchHint: 'Stock received without ever scanning a batch/expiry code (e.g. only the box GTIN was scanned). To resolve: delete the transaction in Recent Transactions and re-scan the product together with its batch/expiry barcode.',
    tkOntbrekendeBatchGeen: 'No stock is missing batch/expiry data.',
    gs1HintNogBatch: 'Scan the batch/expiry code for this product too.',
    gs1HintDoorgaan: 'Continue without it',
    pasTitel: 'Scan your staff badge',
    pasHint: 'Scan your staff badge to link this scan to you.',
    pasPlaceholder: 'Scan badge…',
    pasOk: 'Continue',
    pasGeannuleerd: 'Not saved: no staff badge scanned.',
    guPersoneelsnummer: 'Staff number',
    guPersoneelsnummerHint: 'The barcode on the staff badge. Needed to scan on the shared scan account.',
    guScanaccount: 'Scan account',
    guScanaccountHint: 'Shared account for a scanning workstation (username {email}). It can only scan, and each scan round requires a staff badge -- the booking is made in the name of the badge holder. Free, no license needed. Only the password can be changed.',
    ivTitel: '📦 Stock-take',
    ivKaartHint: 'Pick a location and cabinet and scan everything in it. For each scanned product this sets the cabinet location and the max (the counted amount, adjustable before saving) and books the stock. You can also set a min in the review step.',
    ivStart: 'Start stock-take',
    ivKastLabel: 'Cabinet location',
    ivNieuweKast: 'or new cabinet:',
    ivNieuweKastPlaceholder: 'e.g. A3',
    ivScanHint: 'Scan every item in this cabinet, one scan per unit (a box barcode counts as the whole box).',
    ivControleren: 'Review',
    ivKiesKast: 'Choose an existing cabinet or type a new one.',
    ivControleTitel: 'Review before saving',
    ivControleHint: 'The new max is the counted amount -- change it if the cabinet is not at its desired level right now. Nothing is saved until you press Save.',
    ivColNieuweMax: 'New max',
    ivColMin: 'Min',
    ivOngeldig: 'Check the numbers: min and max must be 0 or more, and the min cannot be higher than the max.',
    ivMinHint: 'Min: by default equal to the new max (it follows the max until you change the min yourself). Empty = keep the current min. 0 = refill to max as soon as anything is missing; higher = only refill once stock drops below the min.',
    ivAanvullen: 'Add to an earlier inventory of this cabinet (e.g. the bottom shelves)',
    ivAanvullenUitleg: 'For a cabinet you do in parts. Products already in this cabinet: the scanned quantity is added to the current stock and max. Products of this cabinet you do not scan stay untouched. Products not yet in this cabinet are counted as usual.',
    ivAanvullenHint: 'Adding to an earlier inventory: for products already in this cabinet, "counted" = current stock + scanned now. Products of this cabinet that were not scanned stay untouched.',
    ivColHuidigeKast: 'Current cabinet',
    ivAndereKast: 'also in {kast}: gets this cabinet as well',
    ivVerhuizen: 'move to this cabinet',
    ivAndereKastHint: 'Some products are also in another cabinet. By default they get this cabinet as well, with their own min and max; what is here is taken from the other cabinet. Tick "move to this cabinet" if the product will only be kept here from now on: the other cabinet is dropped and its stock comes here.',
    ivNieuweArtikelen: 'New products (created on save, max = counted)',
    ivNietAangetroffen: 'In this cabinet but not scanned',
    ivNietAangetroffenHint: 'Tick "remove cabinet" for products that belong elsewhere: their stock is left alone. Products that stay in this cabinet are treated as used up: their stock at this location is booked to 0.',
    ivWeghalen: 'Remove cabinet',
    ivTerug: 'Back to scanning',
    ivOpslaan: 'Save',
    ivKlaar: 'Stock-take saved: {n} product(s) updated, {c} stock correction(s) booked.',
    ivWeggehaald: '{n} cabinet location(s) removed.',
    ivVolgendeKast: 'Next cabinet',
    ivNaarTaken: 'Back to Tasks',
    ivNiets: 'No known products scanned.',
    tkOnbekend: '❓ Unknown scans',
    tkOnbekendHint: "Barcodes scanned that didn't match any known product, with the description the scanner typed in. Resolve them on the Unknown Products screen.",
    tkOnbekendGeen: 'No unknown barcodes right now.',
    tkGoOnbekend: 'Go to Unknown Products',
    tkKeerGezien: 'Times seen',
    tkOnvolledig: '📋 Incomplete product data',
    tkOnvolledigHint: 'Products missing information such as manufacturer, photo, min/max, cabinet location, expiry data, price, category, box packaging setup, or sizes in the name that differ from the properties.',
    tkOnvolledigGeen: 'Every product has its essential information filled in.',
    tkOntbrekendeVelden: 'Missing fields',
    tkVeld_producent: 'Manufacturer',
    tkVeld_foto: 'Photo',
    tkVeld_minMax: 'Min/max',
    tkVeld_kastlocatie: 'Cabinet location',
    tkVeld_houdbaarheid: 'Shelf life data',
    tkVeld_prijs: 'Price',
    tkVeld_categorie: 'Category',
    tkVeld_doosInconsistent: 'Box packaging incomplete',
    tkVeld_doosInterneCode: 'Box packaging does not match internal code',
    tkVeld_naamMaten: 'Name and sizes differ',
    tkVeld_lotNogAanvullen: 'Lot registration still to be completed',
    nmWaarschuwing: 'The sizes in the name do not match the properties: {lijst}. Check for a typo.',

    // Stocktake (telling)
    tlTitle: '🗒️ Stock Count — ',
    tlHint: 'Physically go through this location and scan every item present, one scan per unit (scan a product 3 times if there are 3 units). Anything you don\'t scan is assumed to be zero.',
    tlScansLabel: 'GS1 scans (one per unit present)',
    tlSubmit: 'Submit count',
    tlProcessed: 'Count processed. {n} correction(s) booked',
    tlAndErrors: ', {n} scan line(s) could not be read',
    colSystem: 'System',
    colCounted: 'Counted',
    colDifference: 'Difference',
    tlAllMatched: 'Everything matched — no corrections needed.',
    tlUnreadable: 'Unreadable lines',
    tlKastHint: 'This count is scoped to cabinet "{kast}" only — items belonging to other cabinets in this location won\'t be compared or corrected.',
    tlVerkeerdeKastTitel: 'Scanned, but belongs to another cabinet',
    tlVerkeerdeKastHint: 'These items were scanned but their assigned cabinet is different from the one you\'re counting. They were not counted or corrected here — put them back in their own cabinet.',
    tlVerkeerdeKastWerkelijk: 'Actual cabinet',

    // Write-offs & Shortages
    woHint: 'Historical record of the two "resolved" task types from 🗒️ Tasks — expired stock that was written off, and items that couldn\'t be found during a stock count.',
    woExpiredTitle: 'Expired write-offs ({units} units, {value})',
    woShortageTitle: 'Stocktake shortages — not found in stock ({units} units, {value})',
    woPeriode_1m: 'Past month',
    woPeriode_3m: 'Past 3 months',
    woPeriode_6m: 'Past 6 months',
    woPeriode_1j: 'Past year',
    woPeriode_2j: 'Past 2 years',
    woPeriode_totaal: 'All time',

    // Product detail / edit
    pdEdit: '✏️ Edit',
    colEan: 'EAN',
    colCategoryLabel: 'Category',
    colOrderType: 'Order type',
    colManufacturerLabel: 'Manufacturer',
    colMerk: 'Brand / product line',
    merkHint: 'The product line, e.g. Mustang, BeGraft, Revello -- the manufacturer is the company (BD, Medtronic).',
    colArticleNumber: 'Article number',
    colPricePerUnit: 'Price per unit',
    colTotalStockValue: 'Total stock value',
    colOrder: 'Order',
    colScannedBy: 'Scanned by',
    pdSpecs: '🔧 Specifications',
    pdStockByLocation: '📍 Stock by Location',
    pdLotsInStock: '📦 Lots in Stock',
    ltBekijkLocaties: 'View {n} location(s)',
    ltHideLocaties: 'Hide locations',
    lotBewerken: '✏️ Edit',
    lotGeenBarcode: 'No barcode stored',
    lotBewerkHintMetBarcode: 'This corrects this lot everywhere it appears (all locations, regardless of age) and remembers the fix for this exact barcode -- the next time this same barcode is scanned, the corrected lot/expiry date is used automatically.',
    lotBewerkHintZonderBarcode: 'This corrects this lot everywhere it appears (all locations, regardless of age). No barcode was recorded for it, so there is nothing to remember for future scans.',
    pdTransactionHistory: '📋 Transaction History (Last 20)',
    pdUsageBySpecialist: '👨‍⚕️ Usage by Specialist',
    // Productpagina: grafiek historisch verbruik.
    pdVerbruiksgrafiekTitle: '📈 Usage History (last 12 months)',
    pdVerbruiksgrafiekEmpty: 'No usage recorded for this product in the last 12 months.',
    pdOrderHistory: '📑 Order History',
    pdPatientorders: '🏥 Patient-specific orders',
    pdNoOrders: 'No orders placed yet for this product',
    pdManufacturerContact: 'View contact details →',

    // Artikel-status (niet leverbaar /
    // niet meer in gebruik) + vervangend artikel.
    statusActief: 'Active',
    statusNietLeverbaar: 'Not deliverable',
    statusNietMeerInGebruik: 'No longer in use',

    // : statusBadgeHtml() gaf voorheen altijd de ruwe
    // backend-statuscode (VERLOPEN/LAAG/MONITOREN/'In bestelling'/enz.)
    // letterlijk weer, ongeacht schermtaal -- deze sleutels vertalen die
    // badge-tekst terwijl de kleurclassificatie (classifyStatus()) op de
    // originele ruwe tekst blijft werken. Zie statusBadgeHtml() hieronder.
    statusBadgeExpired: 'Expired',
    statusBadgeTekort: 'Deficit -- check this lot',
    statusBadgeUrgentUse: 'Urgent use',
    statusBadgeMonitor: 'Monitor',
    statusBadgeValid: 'Valid',
    statusBadgeLongLife: 'Long-life',
    statusBadgeOk: 'OK',
    statusBadgeEmpty: 'Empty',
    statusBadgeLow: 'Low',
    statusBadgeHigh: 'High',
    statusBadgeOnOrder: 'On order',
    statusBadgePartiallyReceived: 'Partially received',
    statusBadgeReceived: 'Received',
    statusBadgeOrdered: 'Ordered',
    statusBadgeRequested: 'Requested',
    statusBadgeUsed: 'Used',
    statusBadgeReturned: 'Returned',
    pdNietLeverbaar: '⚠️ Not deliverable — temporarily unavailable from the supplier.',
    pdNietMeerInGebruik: '⛔ No longer in use.',
    pdVervangenDoor: 'Replaced by: {naam}',
    pdNogGeenVervanger: 'No replacement product set yet.',
    pdStatusWijzigen: 'Change status →',

    // Manufacturers (migration 012)
    prHint: 'Contact details per manufacturer/supplier — website, general email/phone, and any number of contact persons. Linked to products by matching the manufacturer name (case-insensitive); the manufacturer field on a product itself stays free text.',
    prEmpty: 'No manufacturers added yet',
    colWebsite: 'Website',
    colPhone: 'Phone',
    colContacts: 'Contacts',
    colLinkedProducts: 'Products',
    colFunction: 'Role',
    prNewManufacturer: 'Add new manufacturer',
    prContactsTitle: '👥 Contacts',
    prNoContacts: 'No contacts added yet',
    prNewContact: 'Add new contact',
    prLinkedProductsTitle: '📦 Linked Products',
    prNoLinkedProducts: 'No products linked to this manufacturer (by name)',
    prEditTitle: '✏️ Edit manufacturer: ',
    prDelete: 'Delete manufacturer',
    prDeleteConfirm: 'Delete {naam}? Its contacts will be deleted too. Products using this manufacturer name are left untouched.',
    prDeleteContactConfirm: 'Delete this contact?',

    peEditTitle: '✏️ Edit ',
    peCancelTop: '← Cancel',
    peHint: 'EAN {ean} — category {cat}.',
    pePhoto: 'Photo',
    pePhotoLink: 'Photo link',
    pePhotoPlaceholder: 'Paste a Google Drive share link (Anyone with the link) or a direct image URL',
    pePhotoHint: 'Set the Drive file to “Anyone with the link”, otherwise the dashboard cannot load the photo.',
    // Geüploade foto staat rechtstreeks
    // in de database (JPG/PNG/WEBP, max 2MB) en krijgt voorrang op de
    // link hieronder -- die link blijft alleen als terugvaloptie.
    pfPhotoUploadHint: 'JPG, PNG or WEBP, max 2MB. Stored directly in the database and takes priority over the link below.',
    pePhotoFallbackHint: 'Only used as a fallback if no photo has been uploaded above.',
    peGeneralInfo: 'General information',
    peSpecifications: 'Specifications',
    peSaving: 'Saving...',
    peErrorSaving: 'Error saving: ',

    // ("I want to actually be able to
    // edit everything"): edit screen reorganized into clear sections
    // instead of one long list, plus dropdowns for manufacturer/order
    // type/category and a dedicated (cascading) EAN-change action.
    peSectionIdentification: 'Identification',
    peSectionOrderData: 'Order data',
    peSectionStock: 'Stock: Min/Max & shelf location per room',
    peMinKamerHint: 'Min 0 = refill to max as soon as anything is missing. Set a min (e.g. for needles, syringes, gowns) to only refill once stock drops below it -- then it is topped up to the max again.',
    peSectionExtraLocations: 'Additional locations',
    peKastlocatie: 'Shelf location',
    // Kastlocatie als dropdown-met-
    // "nieuwe toevoegen" i.p.v. vrij tekstveld, zelfde patroon als Manufacturer.
    peKastlocatieNone: '(none)',
    peKastlocatieNew: '+ New shelf location',
    peKastlocatieNewPlaceholder: 'Type new shelf location',
    peEanCurrentLabel: 'Current EAN / barcode',
    peEanChangeTitle: 'Change EAN',
    peEanChangeHint: 'Only use this to correct a wrongly scanned/typed code for this SAME physical product. It rewrites the EAN everywhere it is used -- this product\'s full stock history (Recent Transactions), open orders and any snoozed Min/Max advice move along with it. If this is actually a different product, use "Create a new product" or the replacement flow below instead.',
    peEanChangeNewLabel: 'New EAN / barcode',
    peEanChangeBtn: 'Change EAN',
    peEanChangeSaving: 'Changing...',
    peEanChangeConfirm: 'Change the EAN from {oud} to {nieuw}? This rewrites it in this product\'s stock history, orders and Min/Max advice too. This cannot be undone from here.',
    peEanChangeSuccess: 'EAN changed to {ean}.',

    // Status/vervanger-sectie op het bewerkscherm.
    peStatusTitel: 'Status',
    peStatusHint: 'Mark this product as temporarily not deliverable (with an optional replacement product) or as permanently no longer in use. Both are excluded from Min/Max Advice, the Shopping List and the Storage Restock List -- existing physical stock and past transactions are unaffected.',
    peStatus: 'Status',
    peVervanger: 'Replacement product',
    peVervangerGeen: '(no replacement set)',
    peVervangerNieuwArtikel: 'Create a new product as replacement...',

    // Product search
    psPlaceholder: 'Search by product name or EAN...',
    psAllCategories: 'All categories',
    psAlleBesteltypes: 'All order types',
    psColStockByLocation: 'Stock by location',
    colExpiry: 'Next expiry',

    // Shopping list (renamed "Refill" -- slHint1/slHint2 no
    // longer shown, kept for translation-key parity)
    slHint1: 'Refill from Storage',
    slHint2: 'To Order (Manual)',
    slRefillHint: 'Only shows what can actually be refilled from Storage right now. Nothing in Storage means nothing to show here.',
    slCurrentAt: 'Current at ',
    slNeeded: 'Needed',
    slInStorage: 'In Storage',
    slAllSufficient: 'All locations have sufficient stock',

    // Storage restock
    stTitle: '📦 Storage Restock List',
    stHint: 'Everything below minimum at Storage, computed from scans — hand this list to logistics directly, no physical count or scan needed to know what to order.',
    stAllSufficient: 'Everything sufficiently in stock',
    // Was de GS1-EAN (leverancierscode),
    // nu de interne logistiekcode -- bedoeld voor een eigen schaplabel,
    // niet voor de leverancier. Optioneel veld, dus niet elk product heeft
    // 'm; zie stNoLogistiekCode hieronder voor de lege-staat.
    colBarcode: 'Internal Code Barcode',
    stNoLogistiekCode: 'No internal logistics code set for this product',
    colProducerRef: 'Producer / Ref',
    colNeeded: 'Needed',

    // Printen/exporteren + markeren
    // als besteld voor de Berging-bestellijst.
    bpPrintKnop: '🖨️ Print / Export as PDF',
    // "Print/Export" replaced by a
    // download-PDF + mailto combo -- a mailto: link can never carry an
    // attachment automatically, so this downloads the PDF first and then
    // opens a blank-recipient email with a reminder to attach it.
    bpDownloadMailKnop: '📧 Download PDF & Email Logistics',
    bpDownloadMailHint: 'Downloads a PDF of this list, then opens a blank email -- attach the just-downloaded file yourself before sending (browsers can\'t attach files to an email automatically).',
    bpMarkeerKnop: 'Mark as ordered',
    bpMarkeerHint: 'Downloading/emailing has no side effects. "Mark as ordered" places an order for the remaining amount shown for each item above -- an item already fully covered by an existing order simply doesn\'t appear on this list. Logistics receiving it later is scanned in as usual under Goods Receipt.',
    bpTitel: 'Storage Restock List',
    bpDozen: 'boxes',
    bpStuks: 'pcs',
    bpMarkeerConfirm: 'Mark every item on this list as ordered? This places a real order for each one.',
    bpMarkeerGelukt: '{aantal} item(s) marked as ordered.',
    bpMailSubject: 'Storage restock list -- {datum}',
    bpMailIntro: 'Attached is the current storage restock list, exported from Stocuro.',
    bpMailAttachment: 'Attachment: {bestand} (just downloaded -- please attach it to this email before sending)',
    bpMailListHeader: 'Items on this list (for reference, also in the attached PDF):',

    // Expiry dates
    edTitle: '📅 Expiry Dates',
    edHint: 'The full list, every lot in stock in one flat table — for looking up a specific product/lot. Grouped by location instead? See 🔍 Lot Tracking. Euro value at risk instead? See ⏳ Expiry Focus.',
    edLegend: 'Legend:',
    edExpired: 'expired',
    edNone: 'No expiry dates entered',

    // Lot tracking
    ltTitle: '🔍 Lot Tracking by Location',
    ltHint: 'Same lot data as 📅 Expiry Dates, grouped per location — useful for checking what\'s physically in a specific cabinet.',
    ltNone: 'No lots in stock',

    // Usage per procedure
    usTitle: '👨‍⚕️ Usage per Procedure',
    usHint: 'Grouped by procedure — showing what is used on average per procedure, across all specialists. Rows scanned together in one Material Usage submission count as one procedure.',
    usNone: 'No usage data available',
    usProcedureCount: '{n} procedures',
    usAvgItems: 'avg. {n} items/procedure',
    usAvgCost: 'avg. €{bedrag}/procedure',
    colTotal: 'Total',
    colUsedIn: 'Used in',
    colAvgPerProcedure: 'Avg./procedure',
    colCostPrice: 'Cost price',

    // To order (manual)
    toTitle: '📋 To Order (Manual)',
    toAllSufficient: 'All products have sufficient stock',
    colArticleRef: 'Article Ref',
    colTotalNeeded: 'Total Needed',
    toOrdered: 'Ordered',
    toOrder2: 'Order',

    // Stock value
    svTotalValue: 'Total stock value',
    svByLocation: '📍 By Location',
    svByCategory: '🏷️ By Category',
    colNumProducts: 'Products',
    colTotalUnits: 'Total units',

    // Action center
    acVerlopen: 'Expired lots',
    acUrgent: 'Urgent use (< 3 mo)',
    acEmpty: 'Empty',
    acLow: 'Low',
    acOpenOrders: 'Open orders',
    // Tegels zijn nu klikbaar en linken door naar het
    // scherm met de bijbehorende lijst.
    acCockpitHint: 'Click a tile to see the underlying list.',
    acNothing: 'Nothing needs attention right now',
    acExpiredDiscard: 'Expired - discard',
    acUrgentUse: 'Urgent use (< 3 months)',
    acEmptyStock: 'Empty stock',
    acLowStock: 'Low stock',
    acOpenOrdersTitle: 'Open orders',

    // Expiry focus
    vfHint: 'Same lot data as 📅 Expiry Dates, but framed as euro value at risk instead of a flat list — for deciding what\'s worth prioritizing.',
    vfExpired: 'Expired',
    vfExpiresLt3: 'Expires < 3 mo',
    vfExpiresLt6: 'Expires < 6 mo',
    vfExpiresLt12: 'Expires < 12 mo',
    vfLots: 'lots',
    vfFilterAll: 'All (< 12 mo)',
    vfFilterExpired: 'Expired',
    vfFilterLt3: '< 3 mo',
    vfFilterLt6: '< 6 mo',
    vfNoneSelected: 'No lots in this selection',
    vfTotal: 'Total ({n} lots)',

    // Categories
    cgClickHint: 'Click a category for the product list.',
    cgTotal: 'Total',
    cgNoneInCategory: 'No products in this category',
    cgLoten6FilterHint: 'Showing only products in this category with a lot expiring within 6 months.',
    cgNoneLoten6: 'No products with a lot expiring within 6 months in this category.',
    cgBackToCategories: '← Categories',

    // Open orders
    ooRegularTitle: '📦 Regular Orders',
    ooNone: 'No open orders',
    ooRedHint: 'Red day count = open longer than 14 days.',
    // Order detail
    odDetailTitle: 'Order details',
    odStatusHint: 'Status: {status} (calculated from ordered/received, not editable directly).',
    odViewProduct: 'View product',
    odVerwijderen: 'Delete order',
    odVerwijderTitel: 'Delete this order?',
    odVerwijderReden: 'Reason',
    odRedenFout: 'Mistake / ordered twice',
    odRedenNietLeverbaar: 'Not available',
    odRedenAnders: 'Other',
    odVerwijderToelichting: 'Explanation (optional)',
    odVerwijderProductNietLeverbaar: 'Also set the product to "Not available" (it then stops appearing on the order list)',
    odVerwijderOntvangenHint: '{n} piece(s) of this order were already received. That stock stays; only the order is removed.',
    odVerwijderBevestig: 'Delete order',
    odVerwijderd: 'Order deleted.',
    odVerwijderdProductStatus: 'Order deleted, and the product is now set to "Not available".',
    odTransactionsTitle: 'Transactions around this order',
    odTransactionsHint: 'Stock transactions for this product between when this order was placed and when it was last received (or now, if still open). Note: transactielog has no direct link to a specific order, so if multiple orders for the same product were open at the same time, a transaction may show up under more than one of them.',
    odNoTransactions: 'No stock transactions recorded in this order\'s timeframe yet.',
    // 2e correctie: 'units' was ook fout -- n telt
    // het aantal transactielog-REGELS in deze batch (item.aantalRegels /
    // item.regels.length), niet het aantal stuks/eenheden. Consistent met
    // rtViewLines ("View lines ({n})") elders in de app.
    odBekijkLots: 'View {n} lines',
    ooOneOffTitle: '🏥 Patient-specific orders',
    ooOneOffHint: 'Patient-bound requests (🏥 Patient-specific order) that aren\'t Used or Returned yet. Click a row to see the full details (including notes) and change its status from there — once it\'s set to Used or Returned, the row disappears from this overview.',
    ooOneOffNone: 'No open patient-specific orders',
    ebDetailTitle: 'Patient-specific order Details',
    ebEditTitle: 'Edit Patient-specific order',

    // Usage trends
    trUsagePerMonth: 'Usage per month per category',
    trNoData: 'No usage data yet',
    trTovMaand: 'vs {maand}',
    trKpiVerbruik: 'Usage {maand}',
    trStuks: 'units',
    trKpiTopCategorie: 'Most used category',
    trKpiVervallen: 'Expired write-offs',
    trLaatste12: 'last 12 months',
    trKpiBespaard: 'Used just in time',
    trKpiBespaardSub: '≤ 90 days shelf life, last 12 months',
    trPerMaand: 'Usage per month',
    trEenMaand: 'Stocuro only has one month of usage so far ({maand}). The monthly trend appears here once a second month is added.',
    trKlikMaand: 'Click a month to see its categories.',
    trPerCategorie: 'Usage per category — {maand}',
    trGeenVerbruikMaand: 'No usage in this month.',
    trKlikDetail: 'Click for the products',
    trTopProducten: 'Most used products (last 90 days)',
    trGeenVerbruik90: 'No usage in the last 90 days.',
    trCorrectiesTitel: 'Corrections and write-offs per month',
    trCorrectiesHint: 'Cabinet count: what was found more (+) or less (−) than the system expected. Frequent shortages usually point to missed scans rather than stock actually disappearing. Click a number for the products.',
    trColKcPlus: 'Count +',
    trColKcMin: 'Count −',
    trColVervallen: 'Expired',
    trColBespaard: 'Used just in time',
    trInventarisatieNoot: 'Inventories (setting up or recalibrating cabinets) are not included: {n} units were booked there as opening stock or correction.',
    trSlowTeVroeg: 'Stocuro has been recording usage since {datum}, so almost everything still shows as a slow mover; this list becomes meaningful in {dagen} days.',
    trToonAlle: 'Show all {n}',
    trToonTop10: 'Show only the top 10',
    trDrillHint: 'Products that make up this figure.',
    trDrillNone: 'No products found for this selection.',
    colMonth: 'Month',
    trSlowMovers: 'Slow movers (no usage in 90 days)',
    trNoSlowMovers: 'No slow movers - all stock is moving',
    trCapitalTied: 'Capital tied up in slow movers',
    trItems: 'items',
    colLastUsage: 'Last usage',
    trNever: 'Never',
    trDaysAbbrev: 'd',
    trSlowMoverHint: 'Candidates for lower min/max values or return. Becomes more reliable as more usage data accumulates.',

    trAdjustmentsTitle: 'Stock adjustments per month (from counts)',
    trAdjustmentsHint: 'Surplus/shortage corrections booked during a stock count (Tasks → Start count). Frequent shortages can be a sign of missed scans rather than stock actually disappearing.',
    colSurplus: 'Surplus',
    colShortage: 'Shortage',
    trWriteOffsTitle: 'Expired write-offs per month',
    trWriteOffsHint: 'Same data as the Write-offs dashboard, broken down by month, so you can see whether it\'s trending up or down.',
    trSavingsTitle: '💰 Savings: used just before expiry',
    trSavingsHint: 'Material that was used when it had 90 days or less of shelf life left -- a good candidate for an expiry write-off if it hadn\'t been used in time. Value is an estimate using the price snapshot at the moment of use, not a comparison against a separate forecast.',
    colWithin30: 'Used ≤30 days before expiry',
    colWithin60: 'Used 31-60 days before expiry',
    colWithin90: 'Used 61-90 days before expiry',
    trSavingsTotal: 'Estimated savings (last 12 months)',

    // Error log
    flNone: 'No errors logged',
    flHint: 'Last {n} errors, newest first.',
    // Vertaling van de vaste EAN_NOT_IN_ARTIKELEN-foutlogregel,
    // zie foutlogBerichtLabel() in app.js.
    flBerichtEanOnbekend: 'Product not found in articles',
    // ("Alleen JPG, PNG of WEBP-afbeeldingen
    // zijn toegestaan" bleef Nederlands): vertaling van de vaste
    // upload-validatiemeldingen uit includes/upload.php::decodeFotoDataUrl(),
    // zie apiErrorLabel() in app.js.
    apiErrAfbeeldingType: 'Only JPG, PNG or WEBP images are allowed',
    apiErrAfbeeldingOngeldig: 'No valid image received',
    apiErrAfbeeldingOnleesbaar: 'Could not read the image',
    apiErrAfbeeldingGeenAfbeelding: 'File is not a valid image',
    colTime: 'Time',
    colErrorType: 'Error type',
    colBarcodeCol: 'Barcode',
    colMessage: 'Message',

    // Audit log
    alNone: 'No audit entries yet',
    alHint: 'Last {n} entries, newest first.',
    alFilterPlaceholder: 'Filter on user, action, or details...',
    colUser: 'User',
    colEntity: 'Entity',
    colDetails: 'Details',

    // Order modal / bestelling
    omFillOrderer: 'Please fill in "Ordered by"',
    omErrorPrefix: 'Error: ',

    // Receive stock
    roHint: 'Scan the barcode(s) of incoming products. One line per product -- the scanner "types" barcode + Enter, same as before.',
    roLocation: 'Location',
    roScans: 'GS1 scans (one per line)',
    roNote: 'Note (optional)',
    roSave: 'Save',
    roProcessed: 'Processed: {n}, skipped: {m}',

    // Scan usage
    suNotEnough: 'Not enough specialists/procedures set up yet. Add them via ⚙️ Admin → Master Data.',
    suLocationUsed: 'Location used',
    suSpecialist: 'Specialist',
    suPiccHint: 'The list of names shown here depends on the procedure chosen below -- a Lab technician only appears once a procedure marked "also allowed for Lab technician" is selected (in practice, PICC line placements).',
    suProcedure: 'Procedure type',
    kkGeenOpties: 'None set up yet',
    suScans: 'GS1 scans (one per line)',
    suNote: 'Note (optional)',
    suRegister: 'Register',
    suOmgeleidTitel: 'ℹ️ Automatically booked from a different room:',
    suOmgeleidRegel: '{naam}: from {naar} (no stock in {van})',
    suProcessed: 'Processed: {n}, skipped: {m}',

    // Write off expired
    wfHint: 'For products that have reached their maximum shelf life. This removes them from stock with their own record (separate from normal usage) — see 📉 Write-offs & Shortages for the history.',
    wfLocation: 'Location',
    wfScans: 'GS1 scans (one per line)',
    wfNote: 'Note (optional)',
    wfSubmit: 'Write off',
    wfWrittenOff: 'Written off: {n}, skipped: {m}',

    // Transfer + returns
    tfWhatToDo: 'What do you want to do?',
    tfTransfer: 'Transfer',
    tfReturn: 'Return',
    tfScans: 'GS1 scans (one per line)',
    tfFromLocation: 'From location',
    tfToLocation: 'To location',
    tfReason: 'Reason',
    tfNote: 'Note (optional)',
    tfSave: 'Save',
    tfProcessed: 'Processed: {n}',

    // Patient-specific order
    oeHint: 'For unique/custom material for one specific patient. Patient number is typed by hand (personal data, handle with care) -- once the product arrives, scan its GS1 barcode below to record the EAN, lot and expiry date. Track status and change it (Requested → Ordered → Received → Used/Returned) from 🚚 Open Orders.',
    oePatientNumber: 'Patient number',
    oeProductDescription: 'Product description',
    oeGs1Scan: 'Scan GS1 barcode(s) (once received)',
    oeGs1Placeholder: 'Scan here, one barcode per line...',
    oeGs1Hint: 'Optional -- usually empty when the order is first requested. Scan the product\'s barcode(s) once it arrives to fill in EAN, lot and expiry date automatically (overrides the fields below). A larger quantity can arrive spread across several lots -- scan one barcode per line and every lot number gets recorded, with the earliest expiry date of the batch kept as the one that matters most.',
    oeQuantity: 'Quantity needed',
    oeProcedureType: 'Procedure type',
    oeSelectProcedure: '-- select procedure --',
    oeSpecialist: 'Specialist',
    oeSelectSpecialist: '-- select specialist --',
    oeOrderedByHint: 'Ordered by: {naam} (yourself, based on your login)',
    oeOrderedByPasHint: 'Ordered by: the holder of the staff badge you scan when submitting',
    oeNote: 'Note (optional)',
    oeRequest: 'Request',
    oeViewOverview: 'View overview',
    oeRequiredFields: 'Patient number and product description are required',
    oeRequested: 'Patient-specific order requested',
    oeRecentRequests: 'Recent requests',
    oeNoneYet: 'No patient-specific orders yet',
    ebAantalHint: 'Filled in automatically from the number of GS1 barcodes scanned above -- not typed by hand.',
    ebItemsTitle: 'Scanned items',
    ebItemsEmpty: 'No items scanned yet -- scan a GS1 barcode above and save to add the first one.',
    ebItemOnbekend: 'Unrecognized product',
    ebStatusOntvangen: 'Received',
    ebStatusVerbruikt: 'Used',
    ebStatusRetour: 'Returned',
    ebMailSend: '📧 Send email',
    ebMailNoSpecialist: 'No specialist set on this order -- the "To" field will be empty, fill it in yourself.',
    ebMailNoEmail: 'No email address on file for {naam} (set one in ⚙️ Admin → Master Data) -- the "To" field will be empty, fill it in yourself.',
    ebMailSubject: 'Patient-specific order #{id}: {omschrijving} -- status: {status}',
    ebMailLineOrder: 'Order: #{id}',
    ebMailLinePatient: 'Patient no.: {patientnummer}',
    ebMailLineDescription: 'Product: {omschrijving}',
    ebMailLineEan: 'EAN: {ean}',
    ebMailLineQuantity: 'Quantity: {n}',
    ebMailLineProcedure: 'Procedure: {procedure}',
    ebMailLineStatus: 'Status: {status}',
    ebMailLineOrderedBy: 'Ordered by: {naam}',
    colPatientNo: 'Patient no.',
    colDescription: 'Description',

    // Add product
    apHint: 'GS1 is parsed on save for the EAN -- no separate edit step needed like in the old sheet version. The article number is never derived from the scan; fill that in yourself below if you track one.',
    pdDuplicate: '⧉ Duplicate',
    apDupliceerHint: 'Duplicate of "{naam}": all properties have been copied (the photo too, after saving). Enter the EAN/barcode of the new product below -- box EAN and logistics code are not copied, as they belong to one specific product.',
    // Getoond als dit formulier geopend is via "Create a new
    // product as replacement..." op het bewerkscherm van een ander product.
    apVervangerHint: 'This product is being created as a replacement for another (currently not deliverable) product -- its own EAN/barcode is required below, since this is a different physical product.',
    apGs1Scan: 'GS1 scan (the EAN below is filled in automatically)',
    apEanManual: 'EAN (fallback, only if no GS1 scan is available)',
    apEanAutoHint: 'Filled in automatically once a GS1 barcode is scanned above -- only type here directly if no GS1 is available for this product.',
    apProductName: 'Product name',
    apCategory: 'Category',
    apOrderType: 'Order type',
    apOrderTypeAuto: 'Automatic',
    apOrderTypeManual: 'Manual',
    // Derde besteltype voor producten
    // die puur bestaan omdat ze ooit binnen een Patiëntgebonden bestelling
    // (patiëntgebonden aanvraag) gescand/aangemaakt zijn -- zie
    // verwerkAchterstalligeEenmaligeBestellingOntvangsten() in
    // includes/eenmalige_bestellingen.php.
    apOrderTypeOnce: 'One-off',
    apDoosTitle: '\u{1F4E6} Box packaging (optional)',
    apDoosHint: 'Only fill this in if this product is also delivered in a sealed box of several units (e.g. a box of 5 guidewires or PICC lines) -- leave both fields empty if it isn\'t. Scanning the box barcode will then automatically book the right number of units at once, at Goods Receipt, Transfer + Returns, Material Usage and Stock Count alike.',
    apDoosGs1Scan: 'Box GS1 scan (the EAN below is filled in automatically)',
    apDoosEan: 'Box EAN/barcode (fallback, only if no GS1 is available)',
    apEenhedenPerDoos: 'Units per box',
    doosSuffix: '= {n} boxes',
    apLogistiekTitle: '🏷️ Internal logistics code (optional)',
    apLogistiekHint: "Only fill this in if you want your own printable barcode label for this product (e.g. for a shelf label), separate from the manufacturer's EAN. Fully manual -- always entered by hand, never generated automatically. Scanning the printed label will be recognized the same as the product's own EAN, anywhere a barcode is scanned.",
    apAltCodesTitle: '🏷️ Alternative barcodes/QR codes',
    apAltCodesHint: "For products that carry more than one official barcode/QR code for the exact same single item (not a box/case variant -- that's the Box barcode above). Scanning any of these is recognized the same as scanning the product's own EAN, always counting as 1 piece.",
    apAltCodesNewLabel: 'Add a code',
    apAltCodesPlaceholder: 'Scan or type the barcode...',
    apAltCodesAddBtn: 'Add',
    apAltCodesNone: 'No alternative codes yet.',
    apAltCodesRemove: 'Remove',
    apAltCodesRemoveConfirm: 'Remove this alternative code? Scanning it will no longer be recognized for this product.',
    apLogistiekCode: 'Internal logistics code',
    apLogistiekEenheden: 'Units per internal code',
    apLogistiekEenhedenHint: 'Leave empty if the internal code stands for a single unit. Fill in the number of units if the code stands for a box or pack (e.g. 25 for "box of 25"): scanning the internal code then books that many units at once.',
    pdLogistiekPerStuk: 'per unit',
    pdLogistiekPerDoos: 'box of {n} units',
    apMinMax: 'Min/max per location',
    apMin: 'Min ',
    apMax: 'Max ',
    apManufacturer: 'Manufacturer',
    apManufacturerNone: '-- no manufacturer / unknown --',
    apManufacturerNew: '+ Add new manufacturer...',
    apManufacturerNewPlaceholder: 'New manufacturer name',
    apSpecNone: '-- select --',
    apSpecNew: '+ Add new value...',
    apSpecNewPlaceholder: 'New value',
    apPricePerUnit: 'Price per unit (EUR)',
    apAdd: 'Add',
    apAdded: 'Product added (EAN {ean})',
    catStent: 'Stent',
    catGuidewire: 'Guidewire',
    catEmbolisation: 'Embolisation',
    catSheath: 'Sheath',
    catBalloon: 'Balloon',
    catCatheter: 'Catheter/Closure',
    catOther: 'Other',

    // Master data
    mdHint: 'This list appears as a dropdown in Material Usage and Patient-specific order. Deactivate rather than delete, so old transactions stay readable. Specialists and Lab technicians are managed on the Users screen instead -- see Admin → Users.',
    mdNothingAdded: 'Nothing added yet',
    mdProcedureTypes: '🏥 Procedure types',
    mdLaborantToegestaan: 'Also allowed for Lab technician',
    mdVerbruikVelden: 'Show Procedure type and Specialist on Material Usage',
    mdVerbruikVeldenHint: 'Off: Material Usage only asks for the location and the scans. Turn on once procedures and specialists should be registered.',
    mdLaborantHint: 'Checking this for a procedure (in practice, PICC line placements) allows a Lab technician to be picked as the performer of that procedure on the Material Usage form -- unchecked procedures require a Specialist.',
    mdNewProcedure: 'New procedure',
    mdActivate: 'Activate',
    mdDeactivate: 'Deactivate',
    mdRemove: 'Remove',
    // Beheerde categorielijst + categorie-specifieke
    // eigenschappen (bijv. Ballon -> diameter/lengte/compatibel voerdraad).
    mdCategorieen: '📁 Categories & properties',
    mdCategorieenHint: 'Which product properties (diameter, length, French size, ...) apply depends on the category. A deactivated category disappears from the list when adding a new product, but existing products keep working.',
    mdNoSpecs: 'No properties defined for this category yet.',
    mdNewSpecPlaceholder: 'New property (e.g. Diameter (mm))',
    mdNewCategorie: 'New category',
    mdSaved: 'Saved',

    // Locations
    lcHint: 'Stocuro has four location "slots" with a fixed role (two general locations, one mobile cart with no fixed cabinet, and one central/replenishment location) -- each slot\'s name is freely editable. Beyond that, you can add any number of additional locations below; they behave like a general location (their own min/max per product, included in the shopping list).',
    lcRoleGeneral1: 'General location 1',
    lcRoleGeneral2: 'General location 2',
    lcRoleMobile: 'Mobile',
    lcRoleCentral: 'Central / replenishment source',
    lcLogistiek: 'Automatisch products are managed by Logistics',
    lcLogistiekHint: 'Logistics scans and replenishes this storage itself for products with order type Automatisch. Their stock here is then unknown and counts as unlimited: refilling is always possible, there is no order list, and they are not counted or set up here. Products you order yourself (Handmatig) are still tracked.',
    lgBeheerd: 'Managed by Logistics (not counted): {namen}',
    peLogistiekMagazijn: 'This product is Automatisch: Logistics manages it in this storage, so min/max and cabinet here are not used.',
    bvLogistiek: 'Automatisch products: {berging} is managed by Logistics and always has enough.',
    lcAdditional: 'Additional location',
    lcAddNew: 'Add a new location',
    lcKastenTitel: 'Cabinets',
    lcKastenHint: 'Cabinets per location. A cabinet name belongs to its location: renaming Cabinet 1 in one room does not affect Cabinet 1 in another. Renaming changes the cabinet location of every product in it and keeps its last count date. New cabinets are created via Stock-take (Admin tasks) or on the product page.',
    lcKastenGeen: 'No cabinets yet.',
    lcLeesHint: 'Overview of the locations, their cabinets and what is in them. Only administrators can change locations and cabinets.',
    lcKastProducten: 'Products',
    lcKastNieuw: 'New cabinet',
    lcKastNieuwPlaceholder: 'e.g. Cabinet 3',
    lcKastAanmaken: 'Add',
    lcKastVerwijderen: 'Remove',
    lcKastVerwijderVraag: 'Remove the empty cabinet "{naam}" from {locatie}?',
    lcKastLeeg: 'This cabinet is still empty. Fill it with a stock-take (Tasks → Stock-take).',
    lcKastToon: 'show',
    lcKastVerberg: 'hide',
    hwVervalfocusSummaryAantal: '{n} lot(s) already expired.',
    lcKastSamenvoegen: 'Cabinet "{nieuw}" already exists in {locatie}. Merge "{oud}" into it?',
    lcNamePlaceholder: 'e.g. Room C',
    lcAddButton: 'Add location',

    // Users
    guHint: 'Language is an account setting each user can change themselves (language selector next to Sign out) — it\'s only set here at account creation.',
    guNewUser: 'New user',
    guTempPassword: 'Temporary password (min. 7 characters)',
    guRoleSpecialist: 'Specialist',
    guRoleLaborant: 'Lab technician',
    guRoleBekijker: 'Viewer',
    guFunctie: 'Function',
    guFunctieHint: 'Specialist and Lab technician can both scan/order (full access); Viewer can only look at the data. A Lab technician may only be picked as the performer of a procedure that has been marked "also allowed for Lab technician" in Master Data (in practice, PICC line placements) -- any other procedure requires a Specialist. The Admin checkbox is an extra flag on top of the function: an Admin can always manage Users/Locations/Manufacturers/Master Data, regardless of function.',
    guBeheerderVlag: 'Admin',
    guLicentie: 'License',
    guLicentieVrij: 'Free',
    guLicentieGeldigTot: 'Valid until {datum}',
    guLicentieGeblokkeerd: 'No valid license',
    guLicentieKoppelen: 'Link code',
    guLicentieCodePrompt: 'Paste the activation code for {naam}:',
    guLicentieEmailPrompt: 'Confirm the order/purchase email this code was issued for (see your purchase confirmation email):',
    guLicentieGekoppeld: 'Code linked.',
    // Nieuw
    // account aanmaken vereist nu meteen een activatiecode, zie het
    // aanmaakformulier in renderGebruikers() en api/gebruikers.php.
    guLicentieRegistratieTitle: 'License activation',
    guLicentieRegistratieHint: 'A new account can only be created together with a valid activation code -- paste the code you received by e-mail after purchase, and confirm the order e-mail address it was issued for.',
    guLicentieCodeLabel: 'Activation code',
    guLicentieEmailLabel: 'Order e-mail (confirmation)',
    // ("profielpagina"):
    // eigen accountgegevens + licentiestatus + wachtwoord wijzigen, zie
    // showProfiel()/renderProfiel() in dit bestand + api/mijn_profiel.php.
    profTitle: '👤 My profile',
    profAccountTitle: 'Account',
    profTaalHint: 'Change your language preference next to Sign out, in the header.',
    profLicentieTitle: 'License',
    profLicentieBlokkadeHint: 'Contact your administrator if you believe this is incorrect -- only an administrator can link a new activation code to your account (Users screen).',
    profWachtwoordTitle: 'Change password',
    profHuidigWachtwoord: 'Current password',
    profNieuwWachtwoord: 'New password (min. 7 characters)',
    profWachtwoordOpslaan: 'Change password',
    // Zichtbare waarschuwing als er
    // meer dan 1 geldig lokaal gratis-token bestaat -- zou nooit moeten
    // gebeuren via de normale schermen, alleen bij directe database-
    // manipulatie met het lokale geheim. Zie includes/license.php::
    // telAantalGeldigeVrijeTokens().
    guLicentieAnomalie: 'Warning: {aantal} valid free-user tokens found on this installation (expected at most 1). Only the account with the lowest ID counts as the legitimate free user; check license_activations if this is unexpected.',
    // An admin must be able to reset another user's password (no "forgot
    // password" e-mail flow exists in this app, by design -- see README
    // "Licensing & self-hosted distribution").
    guWachtwoordResetten: 'Reset password',
    guWachtwoordResetPrompt: 'New password for {naam} (min. 7 characters):',
    guWachtwoordTeKort: 'Password must be at least 7 characters.',
    guWachtwoordResetGelukt: 'Password reset. Share the new password with the user yourself -- it is not e-mailed automatically.',
    guLegacyTitle: 'Not yet migrated',
    guLegacyHint: 'Names from the old Master Data specialist list that don\'t have a login account yet. "Create account" pre-fills the name below -- fill in the rest and create the account.',
    guLegacyCreateAccount: 'Create account',
    guLanguage: 'Language',
    guCreate: 'Create',
    // Groepen zijn LOS van de functie hierboven -- functie
    // blijft klinisch (PICC-regel/leaderboard/Mijn Bestellingen), groepen
    // bepalen alleen scherm-zichtbaarheid en schrijftoegang. Zie
    // includes/groepen.php voor het volledige ontwerp.
    guGroepen: 'Groups',
    guGeenGroepen: 'No groups exist yet -- create one on the Groups screen.',
    guNaarGroepen: 'Manage groups →',
    // ("blijft heel
    // erg lelijk en onoverzichtelijk"): Groepen-cel toont voortaan compacte
    // chips + een wijzigen-knop i.p.v. een altijd-uitgeklapt kadertje, en
    // Beheerder+Actief zijn samengevoegd tot één "Rights"-kolom.
    guRechten: 'Rights',
    guGeenGroepenGekozen: 'No groups',
    guGroepenWijzigen: 'Change groups',
    guGroepenSluiten: 'Close groups',

    // ("Het wijzigen van gebruikers
    // gegevens moet via een knop i.p.v. een tekstveld die ik direct kan
    // aanpassen"): naam/e-mail staan standaard read-only (zie renderGebruikers()
    // in app.js) en worden pas bewerkbaar na een expliciete klik op deze
    // knop -- zelfde toggle-patroon als guGroepenWijzigen/guGroepenSluiten
    // hierboven.
    guNaamEmailWijzigen: 'Edit name/email',
    guNaamEmailSluiten: 'Done editing',

    // Groups: who can see/access which screens, and who can
    // write, is decided per group rather than per fixed function -- see
    // includes/groepen.php for the full two-axis design (function stays
    // clinical, groups are purely about screen access).
    groepenTitle: 'Groups',
    groepenHint: 'A group decides which screens its members can see (and whether they may write/scan/edit). A user can belong to more than one group at once -- their access is the combination of all their groups. Admin accounts always see and can edit everything, regardless of group.',
    groepenEmpty: 'No groups yet -- create one below.',
    groepNaam: 'Name',
    groepMagSchrijven: 'May write (scan/order/edit)',
    groepAantalLeden: 'Members',
    groepAantalSchermen: 'Screens',
    groepNieuw: '+ New group',
    groepSchermenTitel: 'Which screens can this group see?',
    groepSectieFormulieren: 'Forms',
    groepSectieDashboards: 'Dashboards',
    groepSectieBeheer: 'Admin',
    groepLeden: 'Members of this group',
    groepLandingSchermTitel: 'Default landing screen',
    groepLandingSchermHint: 'What members of this group see right after logging in, instead of the main menu. Only screens checked above are available. If a member belongs to several groups with different landing screens, they get the main menu instead.',
    groepLandingSchermHome: 'Home (main menu)',
    groepVerwijderenConfirm: 'Delete this group? Members lose access to its screens immediately (unless another one of their groups also grants it).',

    // Specialist self-service (rol 'specialist'/'laborant', volledige toegang -- zie includes/auth.php)
    mbTitle: 'My Orders',
    mbHint: 'Patient-specific orders placed under your name, most recent first. Read-only -- contact the ordering team to make changes.',
    mbNone: 'No patient-specific orders found under your name yet.',

    // Profile photos (users + producent_contacten)
    colPhoto: 'Photo',
    fotoUpload: 'Photo',
    fotoRemove: 'Remove photo',
    fotoInvalidType: 'Please choose a JPG, PNG or WEBP image',
    fotoTooBig: 'Image is too large (max 2MB)',
    fotoRemoveConfirm: 'Remove this photo?',

    // Leaderboard
    leaderboard: '🏆 Leaderboard',
    lbHint: 'Two separate rankings: who performed the most actions (scans, transfers, stock counts) under their own account, and who performed the most procedures of a given type -- useful for a fair rotation (e.g. "who\'s next for a PICC line").',
    lbPeriod: 'Period',
    lbPeriodWeek: 'Last 7 days',
    lbPeriodMonth: 'Last 30 days',
    lbPeriodQuarter: 'Last 90 days',
    lbPeriodYear: 'Last 365 days',
    lbPeriodTotal: 'All time',
    lbPiccTitle: '🔄 Who\'s up next',
    lbPiccHint: 'Full rotation queue per PICC-eligible procedure -- whoever hasn\'t done it the longest goes first (never-done sorts first). Independent of the period filter above.',
    lbPiccGeenLaboranten: 'No lab technicians available for this procedure.',
    lbPiccLaatstUitgevoerd: 'Last performed',
    lbPiccNooitGedaan: 'Never',
    lbScansTitle: '📋 Most scans',
    lbScansHint: 'Every scan/transfer/return/stock count/write-off, counted by the account that performed it.',
    lbNoScans: 'No scans recorded (yet) in this period.',
    lbProceduresTitle: '👨‍⚕️ Most procedures',
    lbProceduresHint: 'Usage registrations ("Material Usage"), counted per specialist -- filter by procedure type to see who\'s done the most of a specific one (e.g. PICC lines).',
    lbFilterProcedure: 'Procedure type',
    lbAllProcedures: 'All procedure types',
    lbNoProcedures: 'No procedures recorded (yet) in this period/selection.',
    colCount: 'Count',
    mdType: 'Type',
    mdTypeArts: 'Doctor',
    mdTypeLaborant: 'Lab technician',
    mdTypeOverig: 'Other',

    minmaxAdvies: '📦 Min/Max Advies',
    mmHint: 'Suggested stock levels per product and location, based on historical usage, peak usage, shelf life and lead time -- we never want more stock on hand than necessary. Two formulas, depending on the location\'s role: rooms are guaranteed to be refilled to their maximum from Storage the same day, so the suggestion only covers a maximum there (par level, sized on the busiest single day seen). A room minimum is optional and set by hand (e.g. for products you work through for a while); applying a suggestion leaves it untouched. Storage is the only location that actually waits on an external supplier, so it still has a real reorder minimum (average weekly usage x (lead time in weeks + a safety buffer)) alongside its maximum (min + peak weekly usage x a coverage window). Both maximums are capped so the suggestion never exceeds what could realistically be used before the product\'s average shelf life runs out. Nothing is applied automatically -- review each suggestion and apply it yourself, per row.',
    mmEmpty: 'No product/location combinations with a min or max currently configured.',
    mmCurrentMin: 'Current min',
    mmCurrentMax: 'Current max',
    mmAdvisedMin: 'Advised min',
    mmAdvisedMax: 'Advised max',
    // Rooms no longer have a minimum (see mmHint above) --
    // shown in the Current min/Advised min columns for room rows.
    mmNotApplicable: 'n/a',
    mmGeenKamerMin: 'No minimum: refilled as soon as stock drops below the maximum',
    mmBasis: 'Basis',
    mmBasisDayStock: 'Day-stock ({dagen}d): avg {gemDag}/day, peak {piekDag}/day',
    mmBasisLeadTime: 'Lead time {leverDagen}d ({bron}): avg {gemWeek}/wk, peak {piekWeek}/wk',
    mmShelfLife: 'Shelf life',
    mmDays: 'days',
    mmMonths: 'months',
    mmUnknown: 'unknown',
    mmLeadTimeSource_product: 'this product\'s own order history',
    mmLeadTimeSource_globaal: 'global average across all products',
    mmLeadTimeSource_default: 'default assumption',
    mmInsufficientData: 'Not enough history yet ({weken} of the required {minimum} weeks) for a reliable suggestion.',
    mmApply: 'Apply',
    mmApplying: 'Applying...',
    mmApplied: 'Applied',
    mmErrorApplying: 'Error applying suggestion: ',
    mmNegeer: 'Dismiss',
    pdAdvies: 'Suggestion',
    pdAdviesOptimaal: 'Already optimal',
    pdAdviesGeen: '—',
    vaHint: 'Stock that\'s unlikely to be used up before its expiry date at its current location, with the active room that uses this product faster (so it\'s more likely to be used up in time) -- moving it there is a physical action via the Transfer form, this is advice only, nothing is moved automatically. Storage is never suggested as the destination, since that\'s where rooms are refilled from, not a consumption point.',
    vaEmpty: 'Nothing at risk of expiring before it would be used up at its current location right now.',
    vaDaysLeft: 'Days left',
    vaCurrentUsage: 'Current usage here',
    vaRecommendedLocation: 'Recommended location',
    vaPerDay: '{n}/day',
    vaInsufficientData: 'not enough usage history',
    vaNoFasterLocation: 'No faster location found',
  },
  nl: {
    signOut: 'Uitloggen',
    dashboards: 'Dashboards',
    hwMijnBestellingen: '📦 Mijn Bestellingen',
    hwOpenBestellingen: '📦 Openstaande bestellingen',
    hwNaarOpenBestellingen: 'Bekijk alle openstaande bestellingen',
    hwLoadError: 'Kon dit nu niet laden.',
    hwGeenOpenBestellingen: 'Op dit moment geen open bestellingen.',
    hwEnMeer: '+ {n} meer',
    hwNaarMijnBestellingen: 'Bekijk al mijn bestellingen',
    hwNieuws: '📰 Nieuws',
    hwGeenNieuws: 'Op dit moment geen nieuws.',
    hwNieuwProduct: 'Nieuw: {naam}',
    hwVervanger: '{naam} wordt tijdelijk vervangen door {vervanger}',
    hwNaarNieuws: 'Bekijk volledig nieuws',
    hwNieuweProductenTitle: '🆕 Nieuwe producten',
    hwNieuweProductenEmpty: 'Geen recent toegevoegde producten.',
    hwPiccTitle: '🩺 Wie is aan de beurt',
    hwGeenPiccProcedures: 'Nog geen laborant-procedures ingesteld.',
    // ("uitbreiden met foto en minimaal 3 personen op
    // volgorde van wie aan de beurt is"): badge onder de eerste persoon in
    // de rotatie-rij, zie piccRotatieHtml() in assets/js/app.js.
    hwPiccUpNext: 'eerst aan de beurt',
    hwAanDeBeurt: '{procedure}: {naam}',
    hwNaarLeaderboard: 'Bekijk volledig leaderboard',
    hwTopScanners: '🏆 Top 10 Scanners (deze maand)',
    hwTakenTitle: '✅ Taken',
    hwGeenTaken: 'Op dit moment geen open taken.',
    hwTakenKastcontrole: '{n} kast(en) toe aan een voorraadtelling',
    hwTakenVervallen: '{n} vervallen lot(en) nog op voorraad',
    hwTakenOnbekend: '{n} onbekende barcode(s) om af te ronden',
    hwTakenOnvolledig: '{n} product(en) met ontbrekende gegevens',
    hwTakenBatch: '{n} item(s) zonder batch-/vervaldatumgegevens',
    hwNaarTaken: 'Bekijk alle taken',
    hwGebruikersLicentieTitle: '🔑 Gebruikers & licentie',
    hwGebruikersTotaal: '{n} gebruikersaccount(s) in totaal',
    hwGebruikersLicentieGeldig: '{n} met een geldige licentie',
    hwGebruikersLicentieGeblokkeerd: '{n} zonder geldige licentie (kunnen niet inloggen)',
    hwNaarGebruikers: 'Beheer gebruikers',
    hwVervalfocusTitle: '⏰ Vervaldatum-risico',
    hwVervalfocusEmpty: 'Op dit moment geen loten die richting de vervaldatum gaan.',
    hwVervalfocusSummary: '{n} lot(en) al vervallen, ter waarde van €{waarde}.',
    hwNaarVervalfocus: 'Bekijk volledig vervaldatumoverzicht',
    hwVerplaatsadviesTitle: '🔀 Verplaatsadvies',
    hwVerplaatsadviesEmpty: 'Op dit moment geen verplaatsadviezen.',
    hwNaarVerplaatsadvies: 'Bekijk volledig verplaatsadvies',
    groupActionTasks: 'Actie & Taken',
    groupStockLevels: 'Voorraadniveaus',
    groupExpiryLots: 'Vervaldatum & Loten',
    groupOrdering: 'Bestellen',
    groupReporting: 'Rapportage',
    actionCenter: '⚡ Actiecentrum',
    stockHub: '📦 Voorraad',
    bvTitle: '🔄 Bijvullen',
    bvHint: 'Producten onder het minimum die Berging ({berging}) nu kan leveren — scan hieronder om ze te verplaatsen.',
    bvHintGeenBerging: 'Er is geen berging-locatie ingesteld, dus hier kan niets verplaatst worden.',
    bvAllesOpPeil: 'Alle locaties hebben voldoende voorraad — nu niets bij te vullen.',
    bvTeBestellen: '{n} product(en) met besteltype Handmatig of Eenmalig zitten onder hun niveau, maar liggen niet in het magazijn. Die kun je niet bijvullen: ze moeten worden besteld en staan onder Bestellingen.',
    bvNaarBestellingen: 'Naar Bestellingen',
    bvAantalProducten: '{n} product(en)',
    bvColHuidig: 'Huidig',
    bvColBijvullen: 'Bij te vullen',
    bvColVanaf: 'Vanuit (kastlocatie)',
    bvColNaar: 'Naar (kastlocatie)',
    bvScanTitle: 'Scannen om te verplaatsen',
    bvScanHint: 'Scan de barcodes van de dozen die je van Berging naar onderstaande locatie verplaatst.',
    bvBergingLeeg: '⚠️ Tekort van {n} — Berging heeft zelf nog geen voorraad om vanuit te verplaatsen.',
    overview: '📦 Overzicht',
    recentTransactions: '📋 Recente Transacties',
    tasks: '🗒️ Taken',
    tasksAdmin: '🗒️ Taken (Beheerder)',
    tasksLab: '🗒️ Taken (Laborant)',
    writeOffs: '📉 Afschrijvingen',
    shoppingList: '🛒 Boodschappenlijst',
    refillList: '📦 Bijvullen',
    storage: '📦 Bestellijst Berging',
    expiryLotsHub: '📅 Vervaldatums & Loten',
    ordersHub: '🛒 Bestellingen',
    usageHub: '📈 Verbruik & Trends',
    expiryDatesDetail: '📅 Vervaldatums Detail',
    lotTracking: '🔍 Lot-tracking',
    usage: '👨‍⚕️ Verbruik per Procedure',
    toOrder: '📋 Te Bestellen',
    stockValue: '💰 Voorraadwaarde',
    productsHub: '🔎 Producten',
    searchProducts: '🔎 Product Zoeken',
    producenten: '🏭 Producenten',
    teamPerformanceHub: '🏆 Team & Prestaties',
    newsTeam: '📰 Nieuws & Team',
    newsTitle: '📰 Nieuws',
    newsNewestProducts: 'Nieuwste producten',
    newsNoProducts: 'Nog geen producten.',
    newsUnavailableReplaced: 'Niet leverbaar, tijdelijk vervangen door',
    newsNoReplacements: 'Op dit moment geen niet-leverbare producten met een vervanger.',
    newsReplacedBy: 'Vervangen door',
    newsTeamTitle: '👥 Het Team',
    newsSpecialists: 'Specialisten',
    newsLabTechs: 'Laboranten',
    newsNoTeamMembers: 'Nog niemand om te tonen.',
    newsContactsTitle: '📇 Contactpersonen',
    newsNoContacts: 'Nog geen contactpersonen vastgelegd.',
    beschikbaarheidTitle: '🩺 Beschikbaarheid',
    bhHint: 'Wat is er, hoeveel, waar, wat is de status, en het recente verbruik -- allemaal in één overzicht. Klik op een product voor het volledige detail.',
    bhTotalUnits: 'Totaal stuks',
    bhUsageDays: 'Verbruik (laatste {n}d)',
    bvKpiProducten: 'producten bij te vullen',
    bvKpiStuks: 'stuks te pakken',
    bvKpiLocaties: 'locaties met tekort',
    bvStapLocatie: 'Welke locatie vul je bij?',
    bvStapPaklijst: 'Pak deze producten uit {berging}',
    bvStapScannen: 'Scan wat je meeneemt',
    bvLocatieOpPeil: '{loc} is op peil — hier hoeft niets bijgevuld te worden.',
    bvNuVanMax: 'nu {huidig} van max {max}',
    bvGescandVan: '{n} van {m} gescand',
    bvVoortgang: '{klaar} van {n} producten compleet · {stuks} van {totaal} stuks gescand',
    bvMagazijnLeegKop: 'Tekort, maar {berging} heeft dit niet op voorraad',
    bvTekortVan: 'tekort {n}',
    tkToonMeer: 'Toon {n} meer ({rest} over)',
    tkNooitGeteld: 'nog nooit geteld',
    tkVandaag: 'vandaag',
    tkGisteren: 'gisteren',
    tkDagenGeleden: '{n} dagen geleden',
    tkMaandenGeleden: '{n} maanden geleden',
    tkKpiSteekproef: 'steekproef vandaag',
    tkKpiVervallen: 'partijen over datum',
    tkKpiBinnenkort: 'vervalt binnen 30 dagen',
    tkSteekproefTitel: 'Steekproef van vandaag',
    tkSteekproefHint: 'In plaats van hele kasten tellen: elke dag een paar producten natellen. Stocuro kiest wat het langst niet gecontroleerd is, vaak gepakt wordt of veel waard is. Tik op Tellen, scan wat er ligt, klaar. Iedereen ziet dezelfde lijst; wat vandaag geteld is krijgt een vinkje.',
    tkSteekproefLeeg: 'Niets te controleren: alles met voorraad is in de laatste {n} dagen geteld.',
    tkSteekproefKlaar: 'Klaar voor vandaag, top! Tijd over? Hieronder staan er nog een paar.',
    tkSteekproefVoortgang: '{n} van {m} gedaan',
    tkRedenNooit: 'nooit gecontroleerd',
    tkRedenDagen: '{n} dagen niet gecontroleerd',
    tkRedenHandelingen: '{n}× gepakt sindsdien',
    tkRedenWaarde: '€{n} waarde',
    tkVolgensStocuro: 'volgens Stocuro {n} stuks',
    tkGedaanDoor: '{wie} {tijd}',
    tkTellen: 'Tellen',
    tkKastenTitel: 'Kast of plank tellen (als je tijd hebt)',
    tkKastenHint: 'Geen verplichting. Kies een kast en tel de hele kast, of alleen één plank: dan worden alleen de producten die je scant vergeleken en blijft de rest van de kast ongemoeid.',
    tkKastSub: '{n} producten · geteld: {wanneer}',
    tkPlank: 'Plank',
    tkHeleKast: 'Hele kast',
    tkVervallenOp: 'vervallen op {datum}',
    tkBinnenkortTitel: 'Binnenkort vervallen: eerst gebruiken',
    tkBinnenkortHint: 'Vervalt binnen 30 dagen. Leg deze vooraan, of verplaats ze naar waar ze eerder gebruikt worden.',
    tkBinnenkortGeen: 'Niets dat binnen 30 dagen vervalt.',
    tkKpiOnbekend: 'onbekende barcodes',
    tkKpiBatch: 'zonder lot/vervaldatum',
    tkKpiOnvolledig: 'onvolledige producten',
    tkKeerGezienN: '{n}× gescand',
    hmTaakSteekproef: 'Steekproef: nog te tellen',
    tlPlankHint: 'Plank tellen: scan alles wat op deze plank ligt (één scan per stuk). Alleen de producten die je scant worden vergeleken; de rest van de kast blijft ongemoeid. Is een product helemaal op? Gebruik dan Hertellen op de productpagina.',
    tlNogEenPlank: 'Nog een plank',
    tlNaarTaken: 'Naar Taken',
    tlVerplaatstTitel: 'Uit een andere kast hierheen verplaatst',
    tlVerplaatstHint: 'Deze producten lagen hier, maar volgens Stocuro in een andere kast. Ze zijn meegeteld en uit die kast hierheen verplaatst; het product heeft deze kast er nu bij.',
    tlZonderKast: 'zonder kast',
    lcOokElders: 'ook in {n} andere kast(en); totaal hier {totaal}',
    pkVast: 'vaste kast',
    pkBeheren: 'Kasten beheren',
    pkUitleg: 'Een product kan in meerdere kasten van deze locatie liggen, elk met eigen min en max. Nieuwe voorraad gaat eerst naar de kast die het meest tekort heeft, anders naar de vaste kast. Haal je een kast weg, dan gaat de voorraad daaruit naar de vaste kast.',
    pkVoorraad: '{n} op voorraad',
    pkOpslaan: 'Opslaan',
    pkMaakVast: 'Maak vaste kast',
    pkWegTitel: 'Kast weghalen bij dit product',
    pkWegBevestig: 'Kast "{kast}" weghalen bij dit product? Wat er volgens Stocuro in ligt, gaat naar de vaste kast.',
    pkNieuwPlaceholder: 'Andere kast toevoegen…',
    pkToevoegen: 'Kast toevoegen',
    lcKarLaden: 'kar met {n} laden',
    lcNoodvoorraad: 'noodvoorraad',
    lcHoortBij: 'hoort bij',
    pdLigtIn: 'Ligt in',
    slMistLot: 'lotnummer ontbreekt',
    slMistVervaldatum: 'vervaldatum ontbreekt',
    peNoodTitel: 'Noodvoorraad',
    peNoodHint: 'Min en max in de noodvoorraad (de Noodset). Laat op 0 als het product er niet in hoort. De min/max hierboven bij de locatie gaan over de gewone kasten.',
    pasNaamLabel: 'Pas niet bij de hand? Typ je naam:',
    pasNaamPlaceholder: 'Begin met typen en kies je naam…',
    pasNaamOnbekend: 'Kies je naam uit de lijst (actieve collega met een geldige licentie).',
    bvWachtKop: 'Wacht op bestelling (niet uit het magazijn bij te vullen)',
    bvWachtTitel: '{n} product(en) wachten op een bestelling',
    bvInBestelling: 'in bestelling',
    bvDeelsOntvangen: 'deels ontvangen',
    bvNogTeBestellen: 'nog te bestellen',
    bsFilterPatient: '🏥 Patiëntgebonden',
    bsColArtikelnr: 'Artikelnummer',
    bvWachtToon: 'Toon ze hier',
    bvWachtVerberg: 'Verberg',
    sbNaarLijst: 'Scanlijst',
    sbKlaar: 'Scanner staat aan',
    sbKlaarSub: 'Scan gewoon: je hoeft niet eerst in het scanvak te klikken.',
    sbTotaal: '{stuks} stuks gescand ({scans} scans)',
    sbNietOpLijst: 'Staat niet op de paklijst, wordt wel verplaatst',
    plAantalProducten: '{n} producten',
    plMaten: 'Maten', plProducten: 'Producten', plVoorraad: 'Voorraad', plVerbruik: 'Verbruik', plLoten: 'Loten', plBestellingen: 'Bestellingen', plHistorie: 'Historie',
    plKpiVoorraad: 'stuks op voorraad ({waarde})',
    plKpiVerbruik: 'verbruikt in 12 maanden ({waarde})',
    plKpiBesteld: 'in bestelling',
    plKpiTekort: 'producten onder niveau',
    plKpiVervalt: 'vervalt binnen 90 dagen',
    plKpiVerlopen: 'verlopen op voorraad',
    plMatenTitel: 'Maattabel',
    plMatenHint: 'Voorraad per maat (alle locaties samen). Klik op een getal voor het product.',
    plLegOk: 'op peil', plLegLaag: 'onder niveau', plLegLeeg: 'leeg', plLegNiet: 'maat niet in het assortiment',
    plBuitenTabel: '{n} product(en) van deze lijn hebben geen maten en staan alleen hieronder bij Producten.',
    plVerbruiktN: '{n} verbruikt (12 mnd)',
    plBesteldN: '{n} in bestelling',
    plVoorraadTitel: 'Voorraad per locatie en kast',
    plKastProducten: '{n} product(en)',
    plGeenVoorraad: 'Geen voorraad van deze productlijn.',
    plVerbruikTitel: 'Verbruik per maand',
    plTopVerbruik: 'Meest gebruikt (12 maanden)',
    plGeenVerbruik: 'Nog geen verbruik geregistreerd in de laatste 12 maanden.',
    plLotenTitel: 'Loten op voorraad',
    plLotenHint: 'Gesorteerd op vervaldatum: wat het eerst vervalt staat bovenaan.',
    plVerlopen: 'verlopen',
    plGeenLoten: 'Geen loten op voorraad.',
    plBestellingenTitel: 'Bestellingen',
    plBesteldOntvangen: '{besteld} besteld, {ontvangen} ontvangen',
    plGeenBestellingen: 'Nog geen bestellingen voor deze productlijn.',
    plHistorieTitel: 'Historie',
    plHistorieHint: 'De laatste 40 boekingen van deze productlijn.',
    plGeenHistorie: 'Nog geen boekingen.',
    vdTab: '🧵 Voerdraden',
    vdTitel: 'Voerdraden',
    vdSub: 'Alles wat we hebben: welke maten, welke eigenschappen, waarvoor je ze pakt en wat ze anders maakt.',
    vdKpiProducten: 'voerdraden in gebruik', vdKpiFamilies: 'families', vdKpiStuks: 'stuks op voorraad', vdKpiVerbruik: 'verbruikt in 12 maanden',
    vdKeuzeTitel: 'Welke draad heb ik nodig?',
    vdKeuzeHint: 'Kies wat je wilt doen; de passende draden lichten op.',
    vdKlusToegang: 'Sheath inbrengen na punctie', vdKlusDiagnostiek: 'Katheter opvoeren of wisselen', vdKlusSelectief: 'Vat selectief opzoeken / stenose passeren',
    vdKlusSteun: 'Sheath, stent of drain: steun nodig', vdKlusStentgraft: 'Stentgraft (EVAR/TEVAR)', vdKlusKlein: 'Kleine vaten (0,018" / 0,014")',
    vdKlusOcclusie: 'Occlusie passeren', vdKlusMicro: 'Microkatheter / embolisatie',
    vdBasisDikte: 'Dikte', vdBasisLengte: 'Lengte', vdBasisTip: 'Tip en coating',
    vdDikte035: 'standaard: sheaths, diagnostische katheters, grote stents',
    vdDikte018: 'kleinere vaten, 0,018"-ballonnen en -stents',
    vdDikte014: 'kleinste vaten en occlusies, 0,014"-systemen',
    vdDikte012: 'microdraden voor microkatheters',
    vdLengteKort: 'kort: punctie, sheath, drain',
    vdLengteStandaard: 'standaard: katheter of ballon opvoeren',
    vdLengteWissel: 'wissellengte: katheters, ballonnen en stents wisselen',
    vdLengteRegel: 'Vuistregel: om over een draad te wisselen heb je ongeveer twee keer de lengte van de katheter nodig. De draadmaat staat op de verpakking van katheter, ballon en stent.',
    vdTipRecht: 'Recht', vdTipAngled: 'Gebogen (angled): stuurbaar met torsie', vdTipJ: 'J-tip: atraumatisch, glijdt langs de vaatwand', vdTipVormbaar: 'Vormbaar: zelf een bocht in buigen', vdTipTaper: 'Taps: dunner eindstuk',
    vdCoatHydro: 'Hydrofiel', vdCoatHydroUitleg: 'Zeer glad als hij nat is. Passeert stenoses en bochten, maar gaat ook makkelijker subintimaal.',
    vdCoatPtfe: 'PTFE / siliconen', vdCoatPtfeUitleg: 'Glad maar niet glibberig. Voorspelbaar, goede grip voor wisselen en steun.',
    vdSpectrumTitel: 'Van navigeren naar ondersteunen',
    vdSpectrumHint: 'Links staan de zachte, sturende draden, rechts de stijve rails voor devices. Hoe hoger, hoe gladder. Klik op een draad.',
    vdGlijden: 'Glijden', vdSteun: 'Steun', vdTipStijf: 'Tipkracht', vdNavigeren: 'navigeren', vdOndersteunen: 'ondersteunen',
    vdMatenTitel: 'Welke maten hebben we?', vdDikte: 'Dikte', vdLengte: 'Lengte (cm)',
    vdMatenHint: 'Aantal stuks op voorraad per dikte en lengte, alle draden samen. Klik op een getal om die draden te zien.',
    vdMaatTitel: '{n} product(en) in deze maat',
    vdOpVoorraad: 'op voorraad', vdInzet: 'Pak hem voor', vdSterk: 'Sterk', vdLetOp: 'Let op',
    vdNietMeer: 'Niet meer in gebruik:',
    vdDisclaimer: 'Deze gids is een oriëntatie voor het team. De schalen zijn onderling vergelijkend, geen fabriekswaarden. De gebruiksaanwijzing (IFU) en de keuze van de behandelaar gaan altijd voor.',
    svTitel: '🔗 Samenvoegen met een bestaand product',
    svUitleg: 'Is dit hetzelfde product als een product dat al in Stocuro staat (bijvoorbeeld een nieuwe barcode of verpakking)? Voeg het dan samen: de boekingen en voorraad gaan naar het bestaande product, deze EAN wordt daar een alternatieve barcode, en dit product verdwijnt.',
    svKnop: '🔗 Samenvoegen met bestaand product…',
    svKoppelKnop: '🔗 Hoort bij bestaand product',
    svBron: 'Dit product gaat op in een bestaand product: {naam}',
    svZoekLabel: 'Zoek het bestaande product',
    svZoekPlaceholder: 'Naam, EAN, merk of artikelnummer…',
    svTypHint: 'Typ een deel van de naam, het merk, het artikelnummer of de EAN.',
    svGeenHits: 'Geen product gevonden.',
    svVerdwijnt: 'verdwijnt', svBlijft: 'blijft',
    svWordtAlt: 'EAN {ean} wordt een alternatieve barcode van {naam}: een scan boekt voortaan meteen daarop',
    svGaanMee: 'gaan mee',
    svVoorraadMee: 'Voorraad gaat mee:',
    svPlekMee: 'Plek gaat mee:',
    svPlekVervalt: 'Plek vervalt (het bestaande product heeft daar al een plek):',
    svVeldDoos: 'Doos-EAN', svVeldLogistiek: 'Logistieke code', svVeldArtikelref: 'Artikelnummer', svVeldFoto: 'Foto',
    svVeldMee: 'gaat mee',
    svVeldVervalt: 'vervalt (bestaand product heeft al {doel})',
    svFotoMee: 'Foto gaat mee', svFotoVervalt: 'Foto vervalt (bestaand product heeft al een foto)',
    svBackupHint: 'Vooraf wordt automatisch een back-up gemaakt. Samenvoegen gebeurt in één keer: lukt iets niet, dan verandert er niets.',
    svAnderProduct: '← Ander product kiezen',
    svUitvoeren: 'Samenvoegen',
    svBezig: 'Bezig…',
    svKlaar: 'Samengevoegd met {naam}.',
    onbAantalScans: '{n}× gescand',
    ovKnop: '🗑️ Verwijderen',
    ovTitel: '🗑️ Onbekend product verwijderen',
    ovGeenProduct: '(geen product aangemaakt, alleen meldingen)',
    ovVoorraadWeg: 'Deze voorraad verdwijnt uit Stocuro:',
    ovHint: 'Alles hierboven wordt definitief verwijderd, alsof het nooit gescand is. Vooraf wordt automatisch een back-up gemaakt. Is het wél een bestaand product? Kies dan "Hoort bij bestaand product".',
    ovDoe: 'Definitief verwijderen',
    slKnop: '🚫 Schap leeg',
    slKnopTitel: 'Niet beschikbaar in {berging}: verdwijnt tot morgen uit de lijst',
    slVandaagKop: '{n} vandaag gemeld als schap leeg in {berging}',
    slToon: 'toon', slVerberg: 'verberg',
    slOngedaan: 'Ongedaan maken',
    slVandaagNiet: 'Vandaag niet beschikbaar',
    slDagenNiet: 'Al {n} dagen niet beschikbaar',
    slSinds: 'sinds {datum}',
    slKeerGemeld: '{n}× gemeld',
    slToch: 'Gemeld als schap leeg, maar nu toch gescand: na opslaan weer beschikbaar',
    slTitel: '🚫 Niet beschikbaar bij bijvullen',
    slNu: 'Nu: {tekst} in {locatie}',
    slNooit: 'Nog nooit als "schap leeg" gemeld.',
    sl12m: 'Laatste 12 maanden: {keer}× niet beschikbaar, samen {dagen} dag(en).',
    slColVan: 'Van', slColTot: 'Tot', slColDagen: 'Dagen', slColWaar: 'Waar', slColMeldingen: 'Meldingen', slColGemeldDoor: 'Gemeld door',
    slAccountGeenNaam: 'Stocuro-account (geen naam)', slLaatstDoor: 'laatst gemeld door {naam}',
    slNogOpen: 'nog niet beschikbaar',
    oeStapPatient: 'Voor welke patiënt?',
    oeVrijeTekstExtra: 'Iets anders, niet in de lijst (vrije tekst, optioneel)',
    oeKiesProduct: 'Kies minstens één product uit de lijst, of omschrijf wat er besteld moet worden.',
    oeCatalogusTitel: 'Producten voor {proc}',
    oeCatalogusZoek: 'Zoek op maat of catalogusnummer…',
    oeOpVoorraad: '{n} op voorraad',
    oeGroepGekozen: '{n} gekozen',
    oeGekozen: '{n} product(en), {stuks} stuks:',
    eaTitel: 'Patiëntgebonden bestelling',
    eaBesteldDoor: 'aangevraagd door {naam}',
    eaNuBestellen: 'Bestel deze producten nu in OBZ ("Kopieer voor OBZ") en vink ze daarna aan als besteld.',
    eaCompleet: '✓ Compleet: alles is binnen',
    eaOntvangenVan: '{n} van {m} stuks ontvangen',
    eaNogBestellen: '{n} nog niet besteld',
    eaKopieer: '📋 Kopieer voor OBZ',
    eaGekopieerd: '✓ Gekopieerd',
    eaAllesBesteld: '✓ Alles besteld in OBZ',
    eaAantal: 'Aantal', eaBesteld: 'Besteld', eaOntvangen: 'Ontvangen',
    eaBarcodeVolgt: 'Barcode volgt: wordt herkend aan het catalogusnummer',
    eaScanTitel: 'Binnengekomen? Scan de producten',
    eaScanHint: 'Elke scan gaat naar de regel met hetzelfde product en wordt als ontvangst in het magazijn geboekt. Staat een product niet in deze bestelling, dan wordt er niets geboekt.',
    eaOntvangKnop: 'Ontvangen',
    eaOntvangKnopN: '{n} stuks ontvangen',
    eaOntvangenMelding: '{n} stuk(s) ontvangen en geboekt',
    eaHoortBij: 'Deze regel hoort bij een bestelling met meerdere producten.',
    eaOpen: 'Open de hele bestelling',
    mdCatalogus: 'Productcatalogus (patiëntgebonden)',
    mdCatalogusPlaceholder: 'Productlijnen, bijv. EXCLUDER, DRYSEAL',
    mdOpslaan: 'Opslaan',
    ebeCatTitel: '🧾 Producten van de leverancier kiezen',
    ebeCatUitleg: 'Kies de exacte producten (met catalogusnummer) uit de catalogus. Ze worden regels van deze bestelling, zodat je per product ziet wat besteld en ontvangen is.',
    ebeCatKies: 'Catalogus',
    ebeCatVervang: 'Vervang de omschrijving "{oms}" door deze producten',
    ebeCatToevoegen: 'Toevoegen aan deze bestelling',
    ebeCatLeeg: 'Deze catalogus heeft (nog) geen producten.',
    bsPatientOrder: 'Patiëntorder',
    bsPatientOrderRegels: '{n} product(en)',
    bsDagenOpen: '{n} dagen open',
    bsOpenOrder: 'Open order',
    bsEnMeer: '+{n} meer',
    eaBewerk: '✏️ Bewerken',
    eabTitel: 'Patiëntorder bewerken',
    eabGegevens: 'Gegevens van de order',
    eabGegevensHint: 'Deze gegevens gelden voor alle producten in de order.',
    eabProducten: 'Producten in de order',
    eabWeg: 'Verwijderen',
    eabWegNiet: 'Er is al iets van ontvangen: dit product kan niet weg.',
    eabToevoegen: 'Producten toevoegen',
    eabErbij: 'Erbij: {n} product(en), {stuks} stuks:',
    eabAllesWeg: 'Je verwijdert alle producten: daarmee verdwijnt de hele order. Doorgaan?',
    eabOpgeslagen: 'Order opgeslagen',
    poTitel: 'Patiëntorder retourneren',
    poUitleg: 'Kies de order waar het retour bij hoort; je ziet wat al verbruikt is en scant wat terug gaat.',
    poGeen: 'Geen patiëntorder (gewone retour)',
    poTelling: '{aanwezig} aanwezig · {verbruikt} verbruikt · {retour} retour',
    poAanwezig: 'nog aanwezig', poVerbruikt: 'verbruikt', poRetour: 'retour', poVoorraad: 'op voorraad gehouden',
    poScanHint: 'Scan hieronder wat retour gaat ({n} stuk(s) nog aanwezig). Verbruikte stukken hoef je niet te scannen.',
    poRestKnop: '🗄️ Rest blijft op voorraad',
    poRestBevestig: 'De {n} nog aanwezige stuk(s) worden gewone voorraad en de order wordt afgesloten. Doorgaan?',
    poRestKlaar: '{n} stuk(s) blijven als gewone voorraad; de order is afgesloten.',
    poKnop: '{n} stuks retour van deze patiëntorder ({van})',
    poNietInOrder: 'Hoort niet bij deze patiëntorder (of is al verbruikt/retour)',
    statusBadgeOpVoorraad: 'Op voorraad',
    roPoTitel: 'Patiëntgebonden bestelling',
    roPoUitleg: 'Komt er iets binnen voor een patiëntorder? Kies de order; wat je scant gaat dan naar die order.',
    roPoGeen: 'Geen patiëntorder (gewone ontvangst)',
    roPoTelling: '{binnen} van {gevraagd} binnen',
    roPoScanHint: 'Scan hieronder wat binnenkomt (nog {n} stuk(s)); het wordt geboekt in {loc}.',
    roPoKnop: '{n} stuks ontvangen voor deze patiëntorder ({loc})',
    roPoNietInOrder: 'Hoort niet bij deze patiëntorder',
    managementCockpitTitle: '📊 Rapportage',
    rtFilterAlles: 'Alles',
    rtFilterTelling: 'Telling',
    rtVandaag: 'Vandaag',
    rtGisteren: 'Gisteren',
    rtZoekPlaceholder: 'Zoek op product, lot, persoon of locatie...',
    rtGeenTreffers: 'Geen scanacties gevonden met dit filter.',
    rtToonMeer: 'Toon {n} meer (nog {totaal})',
    oeStapWat: 'Wat moet er besteld worden?',
    oeStapVoorWie: 'Voor welke procedure en specialist?',
    oeSpecialistHint: 'Alleen specialisten. Een laborant verschijnt alleen bij een procedure die daarvoor is opengezet (zoals PICC-lijn).',
    hmGoedemorgen: 'Goedemorgen',
    hmGoedemiddag: 'Goedemiddag',
    hmGoedenavond: 'Goedenavond',
    hmKpiBijvullen: 'Bij te vullen',
    hmKpiBijvullenSub: 'posities onder hun niveau',
    hmKpiBestellen: 'Te bestellen',
    hmKpiBestellenSub: 'handmatig, onder het niveau',
    hmKpiVervalt: 'Vervalt ≤ 30 dagen',
    hmKpiVervaltSub: 'loten, waarvan {n} al over de datum',
    hmKpiTaken: 'Open taken',
    hmKpiTakenSub: 'steekproef, vervallen, onbekend',
    hmNogDagen: 'nog {n} d',
    hmStuk: '{n} st.',
    hmTaakKastcontrole: 'Kastcontroles verschuldigd',
    hmTaakVervallen: 'Vervallen voorraad afboeken',
    hmTaakOnbekend: 'Onbekende producten',
    hmTaakOnvolledig: 'Onvolledige productgegevens',
    hmTaakBatch: 'Voorraad zonder lotnummer',
    hmNogTeOntvangen: 'nog {n} te ontvangen',
    hmVervangenDoor: 'vervangen door {naam}',
    hmGeenVervangers: 'Geen vervangen producten.',
    opmUitklap: '+ Opmerking toevoegen',
    slPlaceholder: 'Scan hier... (de scanner typt de barcode + Enter)',
    slLeeg: 'Nog niets gescand. Wat je scant, verschijnt hier meteen met naam, lot en vervaldatum.',
    slKop: '{scans} scans · {producten} producten · {stuks} stuks',
    slPas: 'Personeelspas herkend',
    slVervallen: 'vervallen ({datum})',
    slVervaltOver: 'vervalt over {n} dagen',
    slNogNietVervallen: 'nog niet vervallen (tot {datum})',
    slNietOpLocatie: 'volgens Stocuro {n} op {loc}',
    slOnbekend: 'onbekende barcode: bij opslaan vraagt Stocuro wat het is',
    slOnbekendTitel: 'Onbekende barcode',
    slStuks: '= {n} stuks',
    slWeg: 'Eén scan weghalen',
    nieuweScanronde: 'Nieuwe scanronde',
    stapScannen: 'Scannen',
    roHint2: 'Scan de barcodes van wat er binnenkomt. Je ziet direct wat Stocuro herkent.',
    roKnop: 'Boek {n} stuks in op {loc}',
    suKnop: 'Registreer {n} stuks verbruik op {loc}',
    wfKnop: 'Boek {n} stuks af als vervallen ({loc})',
    tfWaar: 'Van waar naar waar?',
    tfZelfdeLocatie: 'Van en naar zijn dezelfde locatie, kies een andere bestemming.',
    tfTransferUitleg: 'naar een andere locatie',
    tfReturnUitleg: 'terug naar de leverancier',
    tfRedenBijvullen: 'Bijvullen',
    tfRedenAndereKamer: 'Naar andere kamer',
    tfRedenOverig: 'Overig',
    tfRedenRetourLev: 'Retour leverancier',
    tfRedenBeschadigd: 'Beschadigd',
    tfRedenVerkeerd: 'Verkeerd geleverd',
    tfKnopVerplaats: 'Verplaats {n} stuks: {van} → {naar}',
    tfKnopRetour: 'Retourneer {n} stuks uit {van}',
    htKnop: 'Hertellen',
    htKnopTitel: 'Dit product op deze locatie opnieuw tellen',
    htTitel: 'Hertellen',
    htLocatie: 'Locatie: {locatie}',
    htVasteKast: 'vaste kast: {kast}',
    htVolgensStocuro: 'Volgens Stocuro',
    htGeenVoorraad: 'geen voorraad',
    htGeenLot: 'zonder lot',
    htUitleg: 'Scan alle exemplaren van dit product die je op deze locatie vindt, ook als ze in een andere kast van deze ruimte liggen. Andere producten en onbekende barcodes tellen niet mee. Er wordt pas iets geboekt als je na het controleren op Opslaan klikt.',
    htScanLabel: 'Gevonden exemplaren',
    htScanPlaceholder: 'Scan hier...',
    htControleer: 'Controleren',
    htNietsGevonden: 'Niets gevonden',
    htNietsVraag: 'Ligt er echt geen enkele {naam} meer op {locatie}? Dan worden alle {n} stuks als tekort afgeboekt (na controle).',
    htScanEerst: 'Scan eerst de exemplaren die je vindt, of kies "Niets gevonden".',
    htUitkomstTitel: 'Vergelijking per lot',
    htNietMeegeteld: 'Niet meegeteld:',
    htOnbekend: '{n} onbekende barcode(s)',
    htColStocuro: 'Stocuro',
    htColGeteld: 'Geteld',
    htAllesKlopt: 'Alles klopt: er hoeft niets geboekt te worden.',
    htTekortTekst: '{n} stuk(s) worden afgeboekt als tekort ({waarde}).',
    htOverschotTekst: '{n} stuk(s) worden bijgeboekt als overschot.',
    htOpslaan: 'Opslaan',
    htBevestig: 'Bevestigen',
    htOpgeslagen: 'Opgeslagen: {n} correctie(s) geboekt.',
    htOpgeslagenGeen: 'Opgeslagen: alles klopte, niets geboekt.',
    rpTabOverzicht: 'Overzicht',
    rpTabVoorraad: 'Voorraad',
    rpTabVerbruik: 'Verbruik',
    rpTabHoudbaarheid: 'Houdbaarheid',
    rpTabBestellingen: 'Bestellingen',
    rpTabDatakwaliteit: 'Datakwaliteit',
    rpTabTeam: 'Team',
    rpTabLicentie: 'Licentie',
    rpStand: 'Stand van {tijd}',
    rpVernieuw: 'Vernieuwen',
    rpPrint: 'Afdrukken',
    rpKpiVoorraadwaarde: 'Voorraadwaarde',
    rpKpiVoorraadSub: '{stuks} stuks · {producten} producten',
    rpKpiVervalrisico: 'Vervalrisico (≤ 90 dagen)',
    rpKpiVervalSub: '{verlopen} stuks over de datum · {binnen} binnen 90 dagen',
    rpKpiTeBestellen: 'Te bestellen',
    rpKpiTeBestellenSub: 'handmatig, onder het niveau',
    rpKpiOpenBestellingen: 'Open bestellingen',
    rpKpiOudste: 'oudste {n} dagen open',
    rpGeenOpen: 'niets onderweg',
    rpKpiDatakwaliteit: 'Datakwaliteit',
    rpKpiDqSub: '{compleet} van {totaal} producten compleet',
    rpAandVerlopen: '{loten} loten liggen over de datum: {stuks} stuks, {waarde}.',
    rpAandD30: '{loten} loten vervallen binnen 30 dagen: {stuks} stuks, {waarde}.',
    rpAandLeeg: '{n} voorraadposities zijn helemaal leeg.',
    rpAandTeBestellen: '{n} producten met besteltype Handmatig moeten besteld worden.',
    rpAandLangOpen: '{n} bestellingen staan langer dan 14 dagen open.',
    rpAandVerplaats: '{n} verplaatsadviezen: verplaats bijna vervallen voorraad naar waar hij sneller op gaat.',
    rpAandPrijs: '{n} producten hebben nog geen prijs, waardoor alle waardes in deze rapportage te laag zijn.',
    rpBekijk: 'Bekijk',
    rpNaarVoorraad: 'Naar Voorraad',
    rpNaarBestellingen: 'Naar Bestellingen',
    rpAandachtTitel: 'Vraagt aandacht',
    rpAandachtNiets: 'Niets dat nu aandacht vraagt. 🎉',
    rpWaardePerLocatie: 'Waarde per locatie',
    rpTopCatMaand: 'Meest verbruikt — {maand}',
    rpOnderMinimum: 'Onder het niveau',
    rpOnderMinSub: '{auto} automatisch · {hand} handmatig',
    rpLeegPosities: 'Lege posities',
    rpLeegSub: 'product op 0 terwijl het er hoort te liggen',
    rpPrijsWaarschuwing: '{n} producten hebben nog geen prijs; hun voorraad telt hier als €0. Zie Datakwaliteit.',
    rpWaardePerBesteltype: 'Waarde per besteltype',
    rpWaardePerCategorie: 'Waarde per categorie',
    rpDuursteProducten: 'Duurste voorraadposities',
    rpPerProcedure: 'Kosten per procedure (laatste 90 dagen)',
    rpProcSub: '{n} procedures · {per} per procedure',
    rpGeenProcedures: 'Bij de {n} verbruikte stuks van de laatste 90 dagen is geen procedure of specialist ingevuld. Vul die in bij Verbruik scannen, dan zie je hier de kosten per procedure en per specialist.',
    rpZonderProcedure: '{n} stuks zijn verbruikt zonder procedure en tellen hier niet mee.',
    rpPerSpecialist: 'Kosten per specialist (laatste 90 dagen)',
    rpOverDatum: 'Over de datum',
    rpLotenStuks: '{loten} loten · {stuks} stuks',
    rpBinnen30: 'Vervalt binnen 30 dagen',
    rpBinnen90: 'Vervalt over 31–90 dagen',
    rpAfgeboekt12: 'Afgeboekt (12 maanden)',
    rpWaardePerTermijn: 'Voorraadwaarde per vervaltermijn',
    rpTermijn_verlopen: 'Over de datum',
    rpTermijn_d30: 'Binnen 30 dagen',
    rpTermijn_d90: '31–90 dagen',
    rpTermijn_d180: '3–6 maanden',
    rpTermijn_d365: '6–12 maanden',
    rpTermijn_langer: 'Langer dan een jaar',
    rpTermijn_geen: 'Zonder vervaldatum',
    rpBinnenkortTitel: 'Over de datum of binnen 90 dagen',
    rpVerplaatsKnop: 'Verplaatsadvies ({n})',
    rpAfboekenKnop: 'Vervallen afboeken',
    rpGeenBinnenkort: 'Geen loten die over de datum zijn of binnen 90 dagen vervallen.',
    rpColDagen: 'Dagen',
    rpDagenGeleden: '{n} d over datum',
    rpOpenSub: '{stuks} stuks onderweg · {waarde}',
    rpDoorlooptijd: 'Gemiddelde levertijd',
    rpDagen: '{n} dagen',
    rpDoorloopSub: 'over {n} afgeronde bestellingen · langste {max} dagen',
    rpDoorloopGeen: 'nog geen afgeronde bestellingen',
    rpEenmaligOpen: 'Patiëntgebonden bestellingen',
    rpEenmaligSub: 'nog niet afgerond',
    rpTeBestellenTitel: 'Nu te bestellen (handmatig)',
    rpNietsTeBestellen: 'Er hoeft nu niets handmatig besteld te worden.',
    rpOpenTitel: 'Open bestellingen',
    rpGeenOpenUitleg: 'Er staan geen bestellingen open. Zodra je iets bestelt via Bestellingen, zie je hier hoe lang het onderweg is.',
    rpColNogTeOntvangen: 'Nog te ontvangen',
    rpDqHeroTitel: '{compleet} van de {totaal} actieve producten zijn volledig ingevuld',
    rpDqHeroUitleg: 'Volledige productgegevens maken de rapportage, het bestellen en het aanvullen betrouwbaar. Klik op een controle om de producten te zien.',
    rpDqPerControle: 'Per controle',
    rpDqKlik: 'Klik om alleen deze producten te tonen',
    rpDqTeDoen: '{n} te doen',
    rpDqHoudbaar: 'Houdbaarheidsdata is bekend voor {n} van de {totaal} producten. Die vult zich vanzelf zodra een product met vervaldatum wordt ontvangen, en telt daarom niet mee in de score.',
    rpDqLijstFilter: '{punt}: {n} producten',
    rpDqLijst: 'Te verbeteren ({n} producten, meeste punten eerst)',
    rpDqFilterUit: 'Klik nogmaals op de controle om alle producten te tonen.',
    rpDqAllesGoed: 'Alles in orde.',
    rpToonTop25: 'Toon alleen de eerste 25',
    rpScansMaand: 'Scans deze maand',
    rpProceduresMaand: 'Procedures deze maand',
    rpGeenProceduresTeam: 'Nog geen procedures met een specialist deze maand.',
    rpNaarLeaderboard: 'Volledig leaderboard',
    rpGebruikers: 'Gebruikers',
    rpLicentieGeldig: 'Geldige licentie',
    rpLicentieVrij: 'waarvan {n} vrij',
    rpLicentieGeblokkeerd: 'Geblokkeerd',
    mcHint: 'De belangrijkste cijfers uit Voorraadwaarde, Verbruik & Trends en Team & Prestaties samengevoegd op één pagina.',
    mcTopCategories: 'Categorieën met hoogste waarde',
    mcSeeFullValue: 'Bekijk volledige voorraadwaarde',
    mcLatestMonth: 'Laatste maand ({maand})',
    mcUsageTotal: 'Totaal verbruik',
    mcSeeFullTrends: 'Bekijk volledig verbruik & trends',
    mcTeamTitle: 'Meest gescand deze maand',
    mcSeeFullTeam: 'Bekijk volledig team & prestaties',
    rpDimVoorraad: '📦 Voorraad',
    rpDimVerbruik: '📈 Verbruik',
    rpDimTeam: '👥 Team',
    rpDimActies: '⚡ Acties',
    rpDimLicentie: '🔑 Licentie',
    rpActiesHint: 'Openstaande adviezen en tekorten die aandacht vragen -- elke tegel linkt door naar het volledige dashboard.',
    rpAfboekingenVervallen: 'Vervallen (laatste jaar)',
    rpAfboekingenTekort: 'Tekorten (laatste jaar)',
    sidebarHome: 'Home',
    sidebarSearchPlaceholder: '🔍 Zoeken...',
    vtHint: 'Eén tabel voor alles over de huidige voorraad -- filter op wat aandacht vraagt, of zet extra kolommen aan waar nodig.',
    vtColAdvies: 'Min/max-advies',
    vtColUsage: 'Recent verbruik',
    vtColProducer: 'Producent',
    vtColKastlocatie: 'Kastlocatie',
    vtEmpty: 'Geen producten die bij dit filter/deze zoekopdracht passen.',
    vtFilterAlles: 'Alles',
    vtFilterLeeg: '🔴 Leeg',
    vtFilterLaag: '🟡 Laag',
    vtFilterBijvullen: '📦 Kan bijgevuld worden',
    vtFilterBerging: '🚚 Berging: moet besteld',
    vtFilterHandmatig: '🛒 Handmatig bestellen',
    vtFilterVervalt: '📅 Vervalt binnen 6mnd',
    vtFilterAdvies: '📈 Advies wijkt af',
    vtFilterVerplaats: '↔️ Verplaatsadvies',
    vtAdviesWaarde: 'min {min} / max {max}',
    vtVerplaatsNaar: '↔️ Verplaats naar {locatie} (nog {dagen}d)',
    vtBergingLeeg: '⚠️ Berging leeg',
    bsHint: 'Alles wat besteld moet worden of al in bestelling is, op één plek -- filter op status.',
    bsColType: 'Type',
    bsTypeHandmatig: 'Handmatige bestelling',
    bsTypeEenmalig: 'Patiëntgebonden bestelling',
    bsTypeOrder: 'Reguliere order',
    bsEmpty: 'Geen bestellingen die bij dit filter passen.',
    bsFilterAlles: 'Alles',
    bsFilterTeBestellen: 'Nog te bestellen',
    bsFilterInBestelling: 'In bestelling',
    bsFilterGedeeltelijk: 'Gedeeltelijk ontvangen',
    bsFilterMijn: 'Van mij',
    ctTitle: '📇 Contacten',
    ctHint: 'Producenten en hun contactpersonen samen -- schakel hieronder tussen weergaven.',
    ctViewPersonen: 'Personen',
    ctViewBedrijven: 'Producenten',
    ctNoDetails: 'Geen telefoon, e-mail of notitie bekend voor deze contactpersoon.',
    tkTitle: '✅ Taken',
    expiryFocus: '⏳ Vervaldatum Focus',
    transferAdvice: '🔀 Verplaatsadvies',
    categories: '📁 Categorieën',
    openOrders: '🚚 Open Orders',
    usageTrends: '📈 Verbruikstrends',
    errorLog: '⚠️ Foutlog',
    unknownProducts: '❓ Onbekende Producten',
    auditLogTitle: '🗂️ Audit Log',
    opHint: 'Barcodes gescand bij Goederenontvangst, Verplaatsing + Retour, Materiaal verbruik, Vervallen Afschrijven of Tellen die niet bij een bekend product hoorden. Elke barcode wordt automatisch als een echt product aangemaakt, met de omschrijving die de scanner heeft ingevuld als tijdelijke naam -- het staat al in de voorraad en werkt al overal. Rond het hieronder af: vul de echte naam, categorie, prijs, etc. in.',
    opNone: 'Op dit moment geen onbekende barcodes.',
    opLastSeen: 'Laatst gezien',
    opMaakArtikel: 'Maak dit artikel aan',
    opAfronden: 'Product afmaken',
    onbTitel: 'Onbekende barcode(s)',
    onbUitleg: 'Deze barcodes zijn nog niet herkend. Vul per product één korte omschrijving in (meerdere scans van hetzelfde product delen één veld), zodat een beheerder het goed kan aanmaken -- er wordt niets geboekt totdat je dat doet. Is het een product dat al in Stocuro staat? Voeg het dan achteraf samen via Onbekende producten.',
    onbPlaceholder: 'bijv. groene hechtset, Ethicon',
    onbIndienen: 'Opnieuw indienen',
    onbOmschrijvingen: 'Omschrijving(en)',
    onbLotloos: 'Dit product heeft geen lotnummer/vervaldatum (dit is de correcte barcode, verder niets te scannen)',
    lotTitel: 'Lotnummer ontbreekt',
    lotUitleg: 'Deze scan bevat geen lotnummer, maar dit product heeft normaal wel een lotnummer -- waarschijnlijk is de verkeerde barcode gescand. Los elke regel hieronder op voordat deze indiening geboekt wordt.',
    lotKiesOptie: 'Kies een lot...',
    lotGeen: '(geen lotnummer)',
    lotNummerLabel: 'Lotnummer',
    lotVervaldatumLabel: 'Vervaldatum',
    lotBevestigGeen: 'Deze verpakking heeft echt geen lotnummer (bijv. een beschadigd label) -- toch boeken',
    lotIndienen: 'Opnieuw indienen',
    apLotTracking: 'Lot-/vervaldatumregistratie',
    apLotTrackingAuto: 'Automatisch (standaard -- leert van scangeschiedenis)',
    apLotTrackingMet: 'Heeft altijd een lotnummer/vervaldatum',
    apLotTrackingZonder: 'Heeft nooit een lotnummer/vervaldatum',
    apLotTrackingNogAanvullen: 'Voorlopig zonder lot (nog aanvullen)',
    apLotTrackingHint: "Alleen aanpassen als je dit al zeker weet -- 'Automatisch' werkt voor de meeste producten.",
    gs1LotScanLabel: 'Of scan de barcode om dit automatisch over te nemen',
    gs1LotScanPlaceholder: 'Scan hier...',
    forms: '📋 Formulieren',
    scanUsage: '✅ Materiaal verbruik',
    receiveStock: '📦 Goederenontvangst',
    transferReturns: '🔄 Verplaatsing + Retouren',
    manualOrder: '🛒 Handmatige Bestelling',
    oneOffOrder: '🏥 Patiëntgebonden bestelling',
    addProduct: '➕ Artikel Toevoegen',
    writeOffExpired: '🗑️ Vervallen Afschrijven',
    admin: '⚙️ Beheer',
    adminGroupAccess: 'Toegang',
    adminGroupSettings: 'Instellingen',
    bkTitel: '💾 Back-ups',
    bkHint: 'Back-ups van de volledige database (producten, voorraad, transacties, gebruikers, instellingen). Download ze geregeld naar een USB-stick of netwerkschijf: back-ups die alleen op deze server staan, ben je kwijt als de server kwijt is. Ze bevatten persoonsgegevens -- bewaar ze veilig.',
    bkDagelijks: 'Elk uur automatisch een back-up maken (alleen als er iets veranderd is)',
    bkDagelijksHint: 'Wordt op de achtergrond gemaakt zolang Stocuro ergens open staat. Verder hoeft er niets ingesteld te worden.',
    bkBewaardagen: 'Dagback-ups bewaren (dagen)',
    bkBewaarmaanden: 'Maandback-ups bewaren (maanden, 0 = geen)',
    bkSchema: 'Bewaarschema: alle back-ups van de laatste {uren} uur, daarna de laatste van elke dag ({dagen} dagen) en de laatste van elke maand ({maanden} maanden). Handmatige back-ups blijven altijd staan.',
    bkLaag_uur: 'uur', bkLaag_dag: 'dag', bkLaag_maand: 'maand',
    bkOpslaan: 'Instellingen opslaan',
    bkOpgeslagen: 'Opgeslagen.',
    bkNuMaken: 'Nu een back-up maken',
    bkBezig: 'Back-up maken…',
    bkGemaakt: 'Back-up gemaakt ({grootte}).',
    bkGeen: 'Nog geen back-ups.',
    bkColDatum: 'Datum',
    bkColSoort: 'Soort',
    bkColGrootte: 'Grootte',
    bkSoort_auto: 'Automatisch',
    bkSoort_handmatig: 'Handmatig',
    'bkSoort_voor-herstel': 'Voor herstel',
    bkDownload: 'Downloaden',
    bkVerwijderen: 'Verwijderen',
    bkVerwijderenBevestig: 'De back-up van {datum} definitief verwijderen?',
    bkLaatste: 'Meest recente back-up: {datum}',
    bkWaarschuwingOud: 'Let op: de meest recente back-up is ouder dan 2 dagen.',
    bkSoort_geupload: 'Geüpload',
    bkColVersie: 'Versie',
    bkTerugzetten: 'Terugzetten',
    bkHerstelTitel: 'Back-up van {datum} terugzetten',
    bkHerstelUitleg: 'Alle huidige gegevens worden vervangen door die uit deze back-up. Alles wat na {datum} is gescand of gewijzigd, ben je kwijt. Eerst wordt automatisch een veiligheidskopie van de huidige stand gemaakt, zodat dit terug te draaien is. Tijdens het terugzetten (meestal een paar seconden) kan er niets worden opgeslagen.',
    bkHerstelDatum: 'Typ ter bevestiging de datum van de back-up: {dag}',
    bkHerstelWachtwoord: 'Je wachtwoord',
    bkHerstelKnop: 'Nu terugzetten',
    bkHerstelBezig: 'Bezig met terugzetten… sluit deze pagina niet.',
    bkHersteld: 'Back-up teruggezet ({n} tabellen). Een veiligheidskopie van de vorige stand staat in de lijst als "Voor herstel". De pagina wordt nu herladen.',
    bkUploadTitel: 'Back-up uploaden',
    bkUploadHint: 'Bijvoorbeeld na een nieuwe installatie: upload een eerder gedownloade back-up en zet hem daarna terug vanuit de lijst. Maximale bestandsgrootte op deze server: {max}.',
    bkUploadKnop: 'Uploaden',
    bkGeupload: 'Back-up geüpload.',
    adminGroupDataQuality: 'Datakwaliteit',
    users: '👥 Gebruikers',
    masterData: '🗂️ Stamgegevens',
    locations: '📍 Locaties',
    // Statische app.php-markup (modal, koppen) via data-i18n:
    logout: 'Uitloggen',
    loginLink: 'Inloggen',
    gastBannerText: '🔍 Je bekijkt een alleen-lezen demo -- niets wat je hier invoert of wijzigt wordt opgeslagen.',
    gastBannerLink: 'Log in met een test-account om te proberen te bewerken →',
    modalOrderTitle: '📦 Order aanmaken',
    product: 'Product:',
    quantity: 'Aantal:',
    orderedBy: 'Besteller:',
    channel: 'Kanaal:',
    channelPhone: 'Telefoon',
    channelOther: 'Anders',
    noteOptional: 'Opmerking (optioneel):',
    cancel: 'Annuleren',
    save: 'Opslaan',

    backLabel: '← Terug',
    errorLabel: 'Fout',
    somethingWrong: 'Er is iets misgegaan',
    loading: 'Bezig met laden...',
    editLabel: 'Bewerken',
    deleteLabel: 'Verwijderen',
    addLabel: 'Toevoegen',
    csvExportLabel: '⬇️ Download CSV',
    yesLabel: 'Ja',
    noLabel: 'Nee',
    activeLabel: 'Actief',
    inactiveLabel: 'Inactief',
    neverLabel: 'Nooit',
    noneRecorded: 'Niets geregistreerd.',
    noPhoto: 'Geen foto',
    colProduct: 'Product',
    colLocation: 'Locatie',
    colCabinet: 'Kastlocatie',
    colCurrent: 'Huidig',
    colMin: 'Min',
    colMax: 'Max',
    colValue: 'Waarde',
    colStockStatus: 'Voorraadstatus',
    colOrderStatus: 'Orderstatus',
    colDate: 'Datum',
    colType: 'Type',
    colQty: 'Aantal',
    colQuantity: 'Aantal',
    colSpecialist: 'Specialist',
    colProcedure: 'Procedure',
    colNote: 'Opmerking',
    colStatus: 'Status',
    colLot: 'Lot',
    colExpiryDate: 'Vervaldatum',
    colManufacturer: 'Fabrikant',
    colPrice: 'Prijs',
    colUnits: 'Eenheden',
    colMonths: 'Maanden',
    colAction: 'Actie',
    colOrderedOn: 'Besteld op',
    colOrdered: 'Besteld',
    colReceived: 'Ontvangen',
    odFirstReceivedOn: 'Eerst ontvangen op',
    odLastReceivedOn: 'Laatst ontvangen op',
    odNotYetReceived: 'Nog niet ontvangen',
    colRemaining: 'Resterend',
    colOrderedBy: 'Besteld door',
    colChannel: 'Kanaal',
    colDaysOpen: 'Dagen open',
    colTotalUsed: 'Totaal gebruikt',
    colRole: 'Rol',
    colName: 'Naam',
    colActive: 'Actief',
    colCategory: 'Categorie',
    colBelowMin: 'Onder min',
    colLotsUnder6mo: 'Loten < 6 mnd',
    colProducts: 'Producten',
    colEmail: 'E-mail',
    colLastLogin: 'Laatst ingelogd',
    colLanguage: 'Taal',

    rtHint: 'Alleen de laatste 7 dagen. Gebruik dit om een scanfout te herstellen (bijv. verkeerde locatie gescand) -- oudere historie kan hier niet worden bewerkt.',
    rtNoneRecent: 'Geen transacties in de afgelopen 7 dagen.',
    rtEdited: 'bewerkt',
    rtConfirmDelete: 'Deze transactie verwijderen? Dit wijzigt direct de voorraadtelling en kan hier niet ongedaan worden gemaakt.',
    rtSave: 'Opslaan',
    rtCancel: 'Annuleren',
    rtTypeReceived: 'Goederenontvangst',
    rtTypeUsed: 'Materiaalverbruik',
    rtTypeTransfer: 'Verplaatsing',
    rtTypeTransferIn: 'Verplaatsing in',
    rtTypeTransferOut: 'Verplaatsing uit',
    rtTypeReturned: 'Geretourneerd',
    rtTypeSurplus: 'Telling: overschot',
    rtTypeShortage: 'Telling: tekort',
    rtTypeExpired: 'Afschrijving vervallen',
    rtTypeNegativeCorrection: 'Automatische correctie (telling klopte niet)',
    rtViewLines: 'Bekijk regels ({n})',
    rtHideLines: 'Verberg regels',
    rtConfirmDeleteBatch: 'Deze hele scanactie verwijderen ({n} regel(s))? Dit wijzigt direct de voorraadtelling voor elke regel erin en kan hier niet ongedaan worden gemaakt.',
    colLines: 'Regels',

    ovHideEmpty: 'Verberg artikelen zonder voorraad',
    ovNothing: 'Niets te tonen',
    ovNothingInStock: 'Niets te tonen dat momenteel op voorraad is.',
    ovNothingAll: 'Niets te tonen.',

    tkCountsDue: 'Voorraadtellingen verschuldigd',
    tkCountsHint: 'Elke kast moet ongeveer elke {n} maanden fysiek worden geteld (alles in de kast scannen). Onderstaande kasten zijn te laat. Een kastnaam hoort bij zijn locatie: Kast 1 op de ene kamer is niet Kast 1 op de andere. Een locatie die nog geen kasten heeft, krijgt die eerst via Inventarisatie.',
    tkNogGeenKasten: 'Nog geen kasten',
    tkNaarInventarisatie: 'Inrichten via Inventarisatie',
    tkGeenKastenHier: 'Deze locatie heeft nog geen kasten -- maak ze eerst aan via Inventarisatie (Beheerder-taken).',
    tkNothingDue: 'Op dit moment niets verschuldigd.',
    colLastCounted: 'Laatst geteld',
    tkStartCount: 'Telling starten',
    tkHerTellenTitel: 'Voorraadtelling opnieuw uitvoeren',
    tkHerTellenHint: 'Nog niet aan de beurt, maar wil je nu toch een kast controleren? Kies hieronder een locatie en kast en start een telling op een moment dat jou uitkomt -- dit is geen verplichte taak.',
    tkHerTellenStart: 'Telling starten',
    tkHerTellenGeen: 'Geen actieve locaties om uit te kiezen.',
    tkHerTellenKastLabel: 'Kast',
    tkPastExpiry: 'Over de vervaldatum: afboeken',
    tkPastExpiryHint: 'Nog op voorraad maar over de vervaldatum. Gebruik 🗑️ Vervallen Afschrijven om ze uit voorraad te verwijderen.',
    tkNothingExpired: 'Niets over de vervaldatum.',
    tkGoWriteOff: 'Naar Vervallen Afschrijven',
    tkOntbrekendeBatch: 'Ontbrekende batch-/vervaldatumgegevens',
    tkOntbrekendeBatchHint: 'Voorraad ontvangen zonder ooit een batch-/vervaldatumcode te scannen (bv. alleen de doos-GTIN gescand). Oplossen: verwijder de transactie bij Recente Transacties en scan het product opnieuw, samen met de batch-/vervaldatumbarcode.',
    tkOntbrekendeBatchGeen: 'Geen voorraad met ontbrekende batch-/vervaldatumgegevens.',
    gs1HintNogBatch: 'Scan ook de batch-/vervaldatumcode voor dit product.',
    gs1HintDoorgaan: 'Toch doorgaan zonder',
    pasTitel: 'Scan je personeelspas',
    pasHint: 'Scan je personeelspas om deze scan aan jou te koppelen.',
    pasPlaceholder: 'Scan pas…',
    pasOk: 'Verder',
    pasGeannuleerd: 'Niet opgeslagen: geen personeelspas gescand.',
    guPersoneelsnummer: 'Personeelsnummer',
    guPersoneelsnummerHint: 'De barcode op de personeelspas. Nodig om te scannen op het gedeelde scanaccount.',
    guScanaccount: 'Scanaccount',
    guScanaccountHint: 'Gedeeld account voor een scanplek (gebruikersnaam {email}). Kan alleen scannen, en bij elke scanronde moet een personeelspas worden gescand -- de boeking komt op naam van de pashouder. Gratis, geen licentie nodig. Alleen het wachtwoord is aan te passen.',
    ivTitel: '📦 Inventarisatie',
    ivKaartHint: 'Kies een locatie en kastlocatie en scan alles wat erin ligt. Voor elk gescand product worden de kastlocatie en de max (het getelde aantal, aan te passen vóór opslaan) vastgelegd en wordt de voorraad geboekt. Een min kun je in het controlescherm meteen meegeven.',
    ivStart: 'Inventarisatie starten',
    ivKastLabel: 'Kastlocatie',
    ivNieuweKast: 'of nieuwe kast:',
    ivNieuweKastPlaceholder: 'bijv. A3',
    ivScanHint: 'Scan alles in deze kast, één scan per stuk (een doosbarcode telt als de hele doos).',
    ivControleren: 'Controleren',
    ivKiesKast: 'Kies een bestaande kast of typ een nieuwe.',
    ivControleTitel: 'Controleren vóór opslaan',
    ivControleHint: 'De nieuwe max is het getelde aantal -- pas hem aan als de kast nu niet op het gewenste niveau ligt. Er wordt pas iets opgeslagen als je op Opslaan drukt.',
    ivColNieuweMax: 'Nieuwe max',
    ivColMin: 'Min',
    ivOngeldig: 'Controleer de aantallen: min en max moeten 0 of meer zijn, en de min mag niet hoger zijn dan de max.',
    ivMinHint: 'Min: standaard gelijk aan de nieuwe max (volgt de max zolang je de min niet zelf aanpast). Leeg = huidige min blijft staan. 0 = aanvullen tot max zodra er iets ontbreekt; hoger = pas aanvullen als de voorraad onder de min zakt.',
    ivAanvullen: 'Aanvullen op een eerdere inventarisatie van deze kast (bv. de onderste planken)',
    ivAanvullenUitleg: 'Voor een kast die je in delen doet. Producten die al in deze kast staan: het gescande aantal komt bij de huidige voorraad en max. Producten van deze kast die je niet scant, blijven ongemoeid. Producten die nog niet in deze kast staan, worden gewoon geteld.',
    ivAanvullenHint: 'Aanvullen op een eerdere inventarisatie: bij producten die al in deze kast stonden is "geteld" = huidige voorraad + nu gescand. Niet-gescande producten van deze kast blijven ongemoeid.',
    ivColHuidigeKast: 'Huidige kast',
    ivAndereKast: 'ligt ook in {kast}: krijgt deze kast erbij',
    ivVerhuizen: 'verhuizen naar deze kast',
    ivAndereKastHint: 'Sommige producten liggen ook in een andere kast. Standaard krijgen ze deze kast erbij, met een eigen min en max; wat hier ligt wordt uit de andere kast gehaald. Vink "verhuizen naar deze kast" aan als het product voortaan alleen hier ligt: de andere kast vervalt en zijn voorraad komt hierheen.',
    ivNieuweArtikelen: 'Nieuwe producten (worden bij opslaan aangemaakt, max = geteld)',
    ivNietAangetroffen: 'Staat in deze kast maar niet gescand',
    ivNietAangetroffenHint: 'Vink "kast weghalen" aan voor producten die ergens anders horen: hun voorraad blijft dan ongemoeid. Producten die in deze kast blijven, gelden als op: hun voorraad op deze locatie wordt naar 0 geboekt.',
    ivWeghalen: 'Kast weghalen',
    ivTerug: 'Terug naar scannen',
    ivOpslaan: 'Opslaan',
    ivKlaar: 'Inventarisatie opgeslagen: {n} product(en) bijgewerkt, {c} voorraadcorrectie(s) geboekt.',
    ivWeggehaald: '{n} kastlocatie(s) weggehaald.',
    ivVolgendeKast: 'Volgende kast',
    ivNaarTaken: 'Terug naar Taken',
    ivNiets: 'Geen bekende producten gescand.',
    tkOnbekend: '❓ Onbekende scans',
    tkOnbekendHint: 'Gescande barcodes die niet bij een bekend product hoorden, met de omschrijving die de scanner heeft ingevuld. Los ze op via het scherm Onbekende Producten.',
    tkOnbekendGeen: 'Op dit moment geen onbekende barcodes.',
    tkGoOnbekend: 'Naar Onbekende Producten',
    tkKeerGezien: 'Keer gezien',
    tkOnvolledig: '📋 Onvolledige productgegevens',
    tkOnvolledigHint: 'Producten waar informatie ontbreekt zoals producent, foto, min/max, kastlocatie, houdbaarheidsdata, prijs, categorie, doosverpakking-instellingen, of maten in de naam die niet kloppen met de eigenschappen.',
    tkOnvolledigGeen: 'Elk product heeft zijn essentiële informatie ingevuld.',
    tkOntbrekendeVelden: 'Ontbrekende velden',
    tkVeld_producent: 'Producent',
    tkVeld_foto: 'Foto',
    tkVeld_minMax: 'Min/max',
    tkVeld_kastlocatie: 'Kastlocatie',
    tkVeld_houdbaarheid: 'Houdbaarheidsdata',
    tkVeld_prijs: 'Prijs',
    tkVeld_categorie: 'Categorie',
    tkVeld_doosInconsistent: 'Doosverpakking onvolledig',
    tkVeld_doosInterneCode: 'Doosverpakking past niet bij interne code',
    tkVeld_naamMaten: 'Naam en maten verschillen',
    tkVeld_lotNogAanvullen: 'Lotregistratie nog aanvullen',
    nmWaarschuwing: 'De maten in de naam kloppen niet met de eigenschappen: {lijst}. Controleer op een tikfout.',

    tlTitle: '🗒️ Voorraadtelling — ',
    tlHint: 'Loop deze locatie fysiek langs en scan elk aanwezig exemplaar, één scan per stuk (scan een product 3 keer als er 3 stuks zijn). Alles wat je niet scant wordt als nul beschouwd.',
    tlScansLabel: 'GS1-scans (één per aanwezig exemplaar)',
    tlSubmit: 'Telling indienen',
    tlProcessed: 'Telling verwerkt. {n} correctie(s) geboekt',
    tlAndErrors: ', {n} scanregel(s) konden niet worden gelezen',
    colSystem: 'Systeem',
    colCounted: 'Geteld',
    colDifference: 'Verschil',
    tlAllMatched: 'Alles klopte — geen correcties nodig.',
    tlUnreadable: 'Onleesbare regels',
    tlKastHint: 'Deze telling is beperkt tot kast "{kast}" -- producten die bij een andere kast in deze locatie horen worden niet vergeleken of gecorrigeerd.',
    tlVerkeerdeKastTitel: 'Gescand, maar hoort bij een andere kast',
    tlVerkeerdeKastHint: 'Deze producten zijn gescand, maar hun toegewezen kast wijkt af van de kast die je nu telt. Ze zijn hier niet meegeteld of gecorrigeerd -- leg ze terug in hun eigen kast.',
    tlVerkeerdeKastWerkelijk: 'Werkelijke kast',

    woHint: 'Historisch overzicht van de twee "afgehandelde" taaktypen uit 🗒️ Taken — vervallen voorraad die is afgeboekt, en artikelen die niet werden teruggevonden bij een telling.',
    woExpiredTitle: 'Afschrijvingen vervallen ({units} stuks, {value})',
    woShortageTitle: 'Tekorten bij telling — niet teruggevonden in voorraad ({units} stuks, {value})',
    woPeriode_1m: 'Afgelopen maand',
    woPeriode_3m: 'Afgelopen 3 maanden',
    woPeriode_6m: 'Afgelopen half jaar',
    woPeriode_1j: 'Afgelopen jaar',
    woPeriode_2j: 'Afgelopen 2 jaar',
    woPeriode_totaal: 'Totaal',

    pdEdit: '✏️ Bewerken',
    colEan: 'EAN',
    colCategoryLabel: 'Categorie',
    colOrderType: 'Besteltype',
    colManufacturerLabel: 'Producent',
    colMerk: 'Merk/productlijn',
    merkHint: 'De productlijn, bijv. Mustang, BeGraft, Revello -- de producent is het bedrijf (BD, Medtronic).',
    colArticleNumber: 'Artikelnummer',
    colPricePerUnit: 'Prijs per stuk',
    colTotalStockValue: 'Totale voorraadwaarde',
    colOrder: 'Order',
    colScannedBy: 'Gescand door',
    pdSpecs: '🔧 Specificaties',
    pdStockByLocation: '📍 Voorraad per Locatie',
    pdLotsInStock: '📦 Loten op Voorraad',
    // ("per lot een regel met aantal/vervaldatum/
    // barcode, uitklapbaar om te zien waar hoeveel ligt"): toggle-tekst
    // voor de locatie-uitklapper per lotgroep, zie renderProductDetail().
    ltBekijkLocaties: 'Bekijk {n} locatie(s)',
    ltHideLocaties: 'Verberg locaties',
    lotBewerken: '✏️ Bewerken',
    lotGeenBarcode: 'Geen barcode opgeslagen',
    lotBewerkHintMetBarcode: 'Dit corrigeert dit lot overal waar het voorkomt (alle locaties, ongeacht ouderdom) en onthoudt de correctie voor deze exacte barcode -- wordt dezelfde barcode nog eens gescand, dan wordt automatisch de gecorrigeerde lot/vervaldatum gebruikt.',
    lotBewerkHintZonderBarcode: 'Dit corrigeert dit lot overal waar het voorkomt (alle locaties, ongeacht ouderdom). Hier is geen barcode van vastgelegd, dus is er niets te onthouden voor toekomstige scans.',
    pdTransactionHistory: '📋 Transactiehistorie (Laatste 20)',
    pdUsageBySpecialist: '👨‍⚕️ Verbruik per Specialist',
    pdVerbruiksgrafiekTitle: '📈 Verbruikshistorie (laatste 12 maanden)',
    pdVerbruiksgrafiekEmpty: 'Geen verbruik geregistreerd voor dit product in de laatste 12 maanden.',
    pdOrderHistory: '📑 Bestelhistorie',
    pdPatientorders: '🏥 Patiëntgebonden bestellingen',
    pdNoOrders: 'Nog geen bestellingen geplaatst voor dit product',
    pdManufacturerContact: 'Contactgegevens bekijken →',

    statusActief: 'Actief',
    statusNietLeverbaar: 'Niet leverbaar',
    statusNietMeerInGebruik: 'Niet meer in gebruik',

    statusBadgeExpired: 'Verlopen',
    statusBadgeTekort: 'Tekort -- controleer dit lot',
    statusBadgeUrgentUse: 'Spoedgebruik',
    statusBadgeMonitor: 'Monitoren',
    statusBadgeValid: 'Geldig',
    statusBadgeLongLife: 'Langdurig',
    statusBadgeOk: 'OK',
    statusBadgeEmpty: 'Leeg',
    statusBadgeLow: 'Laag',
    statusBadgeHigh: 'Hoog',
    statusBadgeOnOrder: 'In bestelling',
    statusBadgePartiallyReceived: 'Gedeeltelijk ontvangen',
    statusBadgeReceived: 'Ontvangen',
    statusBadgeOrdered: 'Besteld',
    statusBadgeRequested: 'Aangevraagd',
    statusBadgeUsed: 'Gebruikt',
    statusBadgeReturned: 'Retourneren',
    pdNietLeverbaar: '⚠️ Niet leverbaar — tijdelijk niet te bestellen bij de leverancier.',
    pdNietMeerInGebruik: '⛔ Niet meer in gebruik.',
    pdVervangenDoor: 'Vervangen door: {naam}',
    pdNogGeenVervanger: 'Nog geen vervangend artikel ingesteld.',
    pdStatusWijzigen: 'Status wijzigen →',

    // Producenten
    prHint: 'Contactgegevens per producent/leverancier -- website, algemeen e-mailadres/telefoon, en een onbeperkt aantal contactpersonen. Gekoppeld aan producten op naam (case-insensitief); het producentveld op een product zelf blijft gewoon vrije tekst.',
    prEmpty: 'Nog geen producenten toegevoegd',
    colWebsite: 'Website',
    colPhone: 'Telefoon',
    colContacts: 'Contactpersonen',
    colLinkedProducts: 'Producten',
    colFunction: 'Functie',
    prNewManufacturer: 'Nieuwe producent toevoegen',
    prContactsTitle: '👥 Contactpersonen',
    prNoContacts: 'Nog geen contactpersonen toegevoegd',
    prNewContact: 'Nieuwe contactpersoon toevoegen',
    prLinkedProductsTitle: '📦 Gekoppelde Producten',
    prNoLinkedProducts: 'Geen producten gekoppeld aan deze producent (op naam)',
    prEditTitle: '✏️ Producent bewerken: ',
    prDelete: 'Producent verwijderen',
    prDeleteConfirm: '{naam} verwijderen? Contactpersonen worden ook verwijderd. Producten die deze producentnaam gebruiken blijven ongewijzigd.',
    prDeleteContactConfirm: 'Deze contactpersoon verwijderen?',

    peEditTitle: '✏️ Bewerken ',
    peCancelTop: '← Annuleren',
    peHint: 'EAN {ean} — categorie {cat}.',
    pePhoto: 'Foto',
    pePhotoLink: 'Fotolink',
    pePhotoPlaceholder: 'Plak een Google Drive-deellink ("Iedereen met de link") of een directe afbeeldings-URL',
    pePhotoHint: 'Zet het Drive-bestand op "Iedereen met de link", anders kan het dashboard de foto niet laden.',
    pfPhotoUploadHint: 'JPG, PNG of WEBP, max 2MB. Wordt rechtstreeks in de database opgeslagen en krijgt voorrang op de link hieronder.',
    pePhotoFallbackHint: 'Wordt alleen gebruikt als terugvaloptie als er hierboven geen foto is geüpload.',
    peGeneralInfo: 'Algemene informatie',
    peSpecifications: 'Specificaties',
    peSaving: 'Bezig met opslaan...',
    peErrorSaving: 'Fout bij opslaan: ',

    // ("ik wil daadwerkelijk alles kunnen
    // bewerken"): bewerkscherm opgesplitst in duidelijke secties i.p.v. één
    // lange lijst, plus dropdowns voor producent/besteltype/categorie en
    // een aparte (cascaderende) EAN-wijzig-actie.
    peSectionIdentification: 'Identificatie',
    peSectionOrderData: 'Besteldata',
    peSectionStock: 'Voorraad: Min/Max & kastlocatie per kamer',
    peMinKamerHint: 'Min 0 = aanvullen tot max zodra er iets ontbreekt. Stel een min in (bijv. voor naalden, spuiten, jassen) om pas aan te vullen als de voorraad daaronder zakt -- dan wordt weer tot de max aangevuld.',
    peSectionExtraLocations: 'Extra locaties',
    peKastlocatie: 'Kastlocatie',
    peKastlocatieNone: '(geen)',
    peKastlocatieNew: '+ Nieuwe kastlocatie',
    peKastlocatieNewPlaceholder: 'Typ nieuwe kastlocatie',
    peEanCurrentLabel: 'Huidige EAN / barcode',
    peEanChangeTitle: 'EAN wijzigen',
    peEanChangeHint: 'Gebruik dit alleen om een verkeerd gescande/getypte code voor DIT FYSIEKE product te corrigeren. Het schrijft de EAN overal om waar die gebruikt wordt -- de volledige voorraadhistorie van dit product (Recente Transacties), openstaande bestellingen en gesnoozed Min/Max-advies gaan mee. Gaat het eigenlijk om een ander product? Gebruik dan "Nieuw artikel aanmaken" of de vervanger-koppeling hieronder.',
    peEanChangeNewLabel: 'Nieuwe EAN / barcode',
    peEanChangeBtn: 'EAN wijzigen',
    peEanChangeSaving: 'Bezig met wijzigen...',
    peEanChangeConfirm: 'EAN wijzigen van {oud} naar {nieuw}? Dit schrijft de EAN ook om in de voorraadhistorie, bestellingen en Min/Max-advies van dit product. Dit kan hierna niet meer ongedaan gemaakt worden.',
    peEanChangeSuccess: 'EAN gewijzigd naar {ean}.',

    peStatusTitel: 'Status',
    peStatusHint: 'Markeer dit artikel als tijdelijk niet leverbaar (met optioneel een vervangend artikel) of als blijvend niet meer in gebruik. Beide worden overgeslagen bij Min/Max Advies, de Boodschappenlijst en de Berging-bestellijst -- bestaande fysieke voorraad en eerdere transacties blijven ongewijzigd.',
    peStatus: 'Status',
    peVervanger: 'Vervangend artikel',
    peVervangerGeen: '(geen vervanger ingesteld)',
    peVervangerNieuwArtikel: 'Nieuw artikel aanmaken als vervanger...',

    psPlaceholder: 'Zoeken op productnaam of EAN...',
    psAllCategories: 'Alle categorieën',
    psAlleBesteltypes: 'Alle besteltypes',
    psColStockByLocation: 'Voorraad per locatie',
    colExpiry: 'Eerstvolgende vervaldatum',

    slHint1: 'Bijvullen vanuit Berging',
    slHint2: 'Te Bestellen (Handmatig)',
    slRefillHint: 'Toont alleen wat op dit moment daadwerkelijk vanuit Berging kan worden bijgevuld. Staat er niets in Berging, dan wordt het hier ook niet getoond.',
    slCurrentAt: 'Huidig bij ',
    slNeeded: 'Nodig',
    slInStorage: 'In Berging',
    slAllSufficient: 'Alle locaties hebben voldoende voorraad',

    stTitle: '📦 Bestellijst Berging',
    stHint: 'Alles onder minimum bij Berging, berekend uit scans — geef deze lijst direct aan logistiek, geen fysieke telling of scan nodig om te weten wat besteld moet worden.',
    stAllSufficient: 'Alles voldoende op voorraad',
    colBarcode: 'Barcode interne code',
    stNoLogistiekCode: 'Geen interne logistiekcode ingesteld voor dit product',
    colProducerRef: 'Producent / Ref',
    colNeeded: 'Nodig',

    bpPrintKnop: '🖨️ Printen / Exporteren als PDF',
    bpDownloadMailKnop: '📧 Download PDF & Mail Logistiek',
    bpDownloadMailHint: 'Download eerst een PDF van deze lijst, opent daarna een lege e-mail -- voeg de zojuist gedownloade PDF er zelf als bijlage aan toe voordat je de mail verstuurt (een browser kan een e-mail niet automatisch van een bijlage voorzien).',
    bpMarkeerKnop: 'Markeer als besteld',
    bpMarkeerHint: 'Downloaden/mailen heeft geen gevolgen. "Markeer als besteld" zet voor elk item hierboven het getoonde restant als bestelling weg -- een item dat al volledig gedekt is door een bestaande order staat sowieso niet meer op deze lijst. Als Logistiek levert, scan je het gewoon als vanouds in bij Goederenontvangst.',
    bpTitel: 'Bestellijst Berging',
    bpDozen: 'dozen',
    bpStuks: 'stuks',
    bpMarkeerConfirm: 'Elk item op deze lijst als besteld markeren? Dit plaatst voor elk item een echte bestelling.',
    bpMarkeerGelukt: '{aantal} item(s) als besteld gemarkeerd.',
    bpMailSubject: 'Bestellijst Berging -- {datum}',
    bpMailIntro: 'Bijgevoegd de actuele bestellijst voor Berging, geëxporteerd uit Stocuro.',
    bpMailAttachment: 'Bijlage: {bestand} (zojuist gedownload -- voeg deze zelf toe aan deze mail voordat je verstuurt)',
    bpMailListHeader: 'Items op deze lijst (ter referentie, ook in de bijgevoegde PDF):',

    edTitle: '📅 Vervaldatums',
    edHint: 'De volledige lijst, elk lot op voorraad in één platte tabel — om een specifiek product/lot op te zoeken. Liever gegroepeerd per locatie? Zie 🔍 Lot-tracking. Liever de euro-waarde die op het spel staat? Zie ⏳ Vervaldatum Focus.',
    edLegend: 'Legenda:',
    edExpired: 'vervallen',
    edNone: 'Geen vervaldatums ingevoerd',

    ltTitle: '🔍 Lot-tracking per Locatie',
    ltHint: 'Dezelfde lotgegevens als 📅 Vervaldatums, gegroepeerd per locatie — handig om te zien wat er fysiek in een specifieke kast zit.',
    ltNone: 'Geen loten op voorraad',

    usTitle: '👨‍⚕️ Verbruik per Procedure',
    usHint: 'Gegroepeerd per procedure -- wat er gemiddeld per procedure wordt verbruikt, over alle specialisten heen. Regels die in één indiening van Materiaal verbruik samen gescand zijn, tellen als één procedure.',
    usNone: 'Geen verbruiksgegevens beschikbaar',
    usProcedureCount: '{n} procedures',
    usAvgItems: 'gem. {n} artikelen/procedure',
    usAvgCost: 'gem. €{bedrag}/procedure',
    colTotal: 'Totaal',
    colUsedIn: 'Gebruikt in',
    colAvgPerProcedure: 'Gem./procedure',
    colCostPrice: 'Kostprijs',

    toTitle: '📋 Te Bestellen (Handmatig)',
    toAllSufficient: 'Alle producten hebben voldoende voorraad',
    colArticleRef: 'Artikelref',
    colTotalNeeded: 'Totaal Nodig',
    toOrdered: 'Besteld',
    toOrder2: 'Bestellen',

    svTotalValue: 'Totale voorraadwaarde',
    svByLocation: '📍 Per Locatie',
    svByCategory: '🏷️ Per Categorie',
    colNumProducts: 'Aantal artikelen',
    colTotalUnits: 'Totaal stuks',

    acVerlopen: 'Verlopen loten',
    acUrgent: 'Spoedgebruik (< 3 mnd)',
    acEmpty: 'Leeg',
    acLow: 'Laag',
    acOpenOrders: 'Open orders',
    acCockpitHint: 'Klik op een tegel om de bijbehorende lijst te zien.',
    acNothing: 'Op dit moment vraagt niets aandacht',
    acExpiredDiscard: 'Vervallen - weggooien',
    acUrgentUse: 'Spoedgebruik (< 3 maanden)',
    acEmptyStock: 'Lege voorraad',
    acLowStock: 'Lage voorraad',
    acOpenOrdersTitle: 'Open orders',

    vfHint: 'Dezelfde lotgegevens als 📅 Vervaldatums, maar getoond als euro-waarde die op het spel staat in plaats van een platte lijst — om te bepalen wat prioriteit verdient.',
    vfExpired: 'Vervallen',
    vfExpiresLt3: 'Vervalt < 3 mnd',
    vfExpiresLt6: 'Vervalt < 6 mnd',
    vfExpiresLt12: 'Vervalt < 12 mnd',
    vfLots: 'loten',
    vfFilterAll: 'Alles (< 12 mnd)',
    vfFilterExpired: 'Vervallen',
    vfFilterLt3: '< 3 mnd',
    vfFilterLt6: '< 6 mnd',
    vfNoneSelected: 'Geen loten in deze selectie',
    vfTotal: 'Totaal ({n} loten)',

    cgClickHint: 'Klik op een categorie voor de artikellijst.',
    cgTotal: 'Totaal',
    cgNoneInCategory: 'Geen producten in deze categorie',
    cgLoten6FilterHint: 'Alleen producten in deze categorie met een lot dat binnen 6 maanden vervalt.',
    cgNoneLoten6: 'Geen producten met een lot dat binnen 6 maanden vervalt in deze categorie.',
    cgBackToCategories: '← Categorieën',

    ooRegularTitle: '📦 Reguliere Orders',
    ooNone: 'Geen open orders',
    ooRedHint: 'Rood dagenaantal = langer dan 14 dagen open.',
    // Order detail
    odDetailTitle: 'Orderdetails',
    odStatusHint: 'Status: {status} (berekend uit besteld/ontvangen, niet direct wijzigbaar).',
    odViewProduct: 'Bekijk product',
    odVerwijderen: 'Order verwijderen',
    odVerwijderTitel: 'Deze order verwijderen?',
    odVerwijderReden: 'Reden',
    odRedenFout: 'Fout / dubbel besteld',
    odRedenNietLeverbaar: 'Niet leverbaar',
    odRedenAnders: 'Anders',
    odVerwijderToelichting: 'Toelichting (optioneel)',
    odVerwijderProductNietLeverbaar: 'Product ook op "Niet leverbaar" zetten (dan komt het niet meer op de bestellijst)',
    odVerwijderOntvangenHint: 'Van deze order zijn al {n} stuk(s) ontvangen. Die voorraad blijft gewoon staan; alleen de order verdwijnt.',
    odVerwijderBevestig: 'Order verwijderen',
    odVerwijderd: 'Order verwijderd.',
    odVerwijderdProductStatus: 'Order verwijderd, en het product staat nu op "Niet leverbaar".',
    odTransactionsTitle: 'Transacties rondom deze order',
    odTransactionsHint: 'Voorraadtransacties voor dit product tussen het moment dat deze order geplaatst is en het moment dat er voor het laatst iets op ontvangen is (of nu, als de order nog openstaat). Let op: transactielog heeft geen directe koppeling met een specifieke order -- als er meerdere orders voor hetzelfde product tegelijk openstonden, kan eenzelfde transactie bij meer dan één order getoond worden.',
    odNoTransactions: 'Nog geen voorraadtransacties geregistreerd binnen de periode van deze order.',
    // : eerst "lots" -> "stuks" gewijzigd, maar dat bleek
    // ook niet juist -- n is het aantal transactielog-REGELS in deze batch
    // (item.aantalRegels / item.regels.length), niet het aantal stuks.
    // Consistent met rtViewLines ("Bekijk regels ({n})") elders in de app.
    odBekijkLots: 'Bekijk {n} regels',
    ooOneOffTitle: '🏥 Patiëntgebonden bestellingen',
    ooOneOffHint: 'Aanvragen (🏥 Patiëntgebonden bestelling) die nog niet Gebruikt of Retourneren zijn. Klik op een regel voor de volledige inhoud (incl. opmerkingen) en wijzig de status van daaruit -- zodra deze op Gebruikt of Retourneren staat, verdwijnt de regel uit dit overzicht.',
    ooOneOffNone: 'Geen openstaande patiëntgebonden bestellingen',
    ebDetailTitle: 'Details Patiëntgebonden bestelling',
    ebEditTitle: 'Patiëntgebonden bestelling Bewerken',

    trUsagePerMonth: 'Verbruik per maand per categorie',
    trNoData: 'Nog geen verbruiksdata',
    trTovMaand: 't.o.v. {maand}',
    trKpiVerbruik: 'Verbruik {maand}',
    trStuks: 'stuks',
    trKpiTopCategorie: 'Meest gebruikte categorie',
    trKpiVervallen: 'Vervallen afgeboekt',
    trLaatste12: 'laatste 12 maanden',
    trKpiBespaard: 'Net op tijd gebruikt',
    trKpiBespaardSub: '≤ 90 dagen houdbaar, laatste 12 maanden',
    trPerMaand: 'Verbruik per maand',
    trEenMaand: 'Stocuro heeft nog maar één maand verbruik ({maand}). De trend per maand verschijnt hier zodra er een tweede maand bij komt.',
    trKlikMaand: 'Klik op een maand om de categorieën van die maand te zien.',
    trPerCategorie: 'Verbruik per categorie — {maand}',
    trGeenVerbruikMaand: 'Geen verbruik in deze maand.',
    trKlikDetail: 'Klik voor de producten',
    trTopProducten: 'Meest gebruikte producten (laatste 90 dagen)',
    trGeenVerbruik90: 'Geen verbruik in de laatste 90 dagen.',
    trCorrectiesTitel: 'Correcties en afboekingen per maand',
    trCorrectiesHint: 'Kastcontrole: wat er bij een telling meer (+) of minder (−) lag dan het systeem dacht. Veel tekorten wijzen eerder op gemiste scans dan op echt verdwenen voorraad. Klik op een getal voor de producten.',
    trColKcPlus: 'Kastcontrole +',
    trColKcMin: 'Kastcontrole −',
    trColVervallen: 'Vervallen',
    trColBespaard: 'Net op tijd gebruikt',
    trInventarisatieNoot: 'Inventarisaties (kasten inrichten of herijken) tellen hier niet mee: daarbij is {n} stuks als beginvoorraad of correctie geboekt.',
    trSlowTeVroeg: 'Stocuro registreert verbruik sinds {datum}. Bijna alles staat daarom nog als langzame loper; deze lijst zegt pas echt iets over {dagen} dagen.',
    trToonAlle: 'Toon alle {n}',
    trToonTop10: 'Toon alleen de top 10',
    trDrillHint: 'Producten waaruit dit getal is opgebouwd.',
    trDrillNone: 'Geen producten gevonden voor deze selectie.',
    colMonth: 'Maand',
    trSlowMovers: 'Slow movers (geen verbruik in 90 dagen)',
    trNoSlowMovers: 'Geen slow movers - alle voorraad beweegt',
    trCapitalTied: 'Gebonden kapitaal in slow movers',
    trItems: 'artikelen',
    colLastUsage: 'Laatste verbruik',
    trNever: 'Nooit',
    trDaysAbbrev: 'd',
    trSlowMoverHint: 'Kandidaten voor lagere min/max-waarden of retour. Wordt betrouwbaarder naarmate er meer verbruiksdata is.',

    trAdjustmentsTitle: 'Voorraadaanpassingen per maand (uit tellingen)',
    trAdjustmentsHint: 'Overschot-/tekortcorrecties geboekt tijdens een kastcontrole (Taken → Start telling). Veel tekorten kunnen wijzen op gemiste scans in plaats van echt verdwenen voorraad.',
    colSurplus: 'Overschot',
    colShortage: 'Tekort',
    trWriteOffsTitle: 'Afschrijvingen wegens overdatum per maand',
    trWriteOffsHint: 'Zelfde data als het Afschrijvingen-dashboard, per maand uitgesplitst, zodat je ziet of het oploopt of afneemt.',
    trSavingsTitle: '💰 Besparing: net op tijd gebruikt vóór overdatum',
    trSavingsHint: 'Materiaal dat gebruikt is toen het nog maar 90 dagen of minder houdbaar was -- een goede kandidaat om als overdatum afgeboekt te worden als het niet op tijd gebruikt was. De waarde is een schatting op basis van de prijs op het moment van gebruik, geen vergelijking met een aparte prognose.',
    colWithin30: 'Gebruikt ≤30 dagen voor overdatum',
    colWithin60: 'Gebruikt 31-60 dagen voor overdatum',
    colWithin90: 'Gebruikt 61-90 dagen voor overdatum',
    trSavingsTotal: 'Geschatte besparing (laatste 12 maanden)',

    flNone: 'Geen fouten gelogd',
    flHint: 'Laatste {n} fouten, nieuwste eerst.',
    flBerichtEanOnbekend: 'Product niet gevonden in artikelen',
    apiErrAfbeeldingType: 'Alleen JPG, PNG of WEBP-afbeeldingen zijn toegestaan',
    apiErrAfbeeldingOngeldig: 'Geen geldige afbeelding ontvangen',
    apiErrAfbeeldingOnleesbaar: 'Kon de afbeelding niet lezen',
    apiErrAfbeeldingGeenAfbeelding: 'Bestand is geen geldige afbeelding',
    colTime: 'Tijd',
    colErrorType: 'Fouttype',
    colBarcodeCol: 'Barcode',
    colMessage: 'Bericht',

    // Audit log
    alNone: 'Nog geen audit-regels',
    alHint: 'Laatste {n} regels, nieuwste eerst.',
    alFilterPlaceholder: 'Filter op gebruiker, actie of details...',
    colUser: 'Gebruiker',
    colEntity: 'Entiteit',
    colDetails: 'Details',

    omFillOrderer: 'Vul "Besteller" in alstublieft',
    omErrorPrefix: 'Fout: ',

    roHint: 'Scan de barcode(s) van binnenkomende producten. Eén regel per product -- de scanner "typt" barcode + Enter, zoals voorheen.',
    roLocation: 'Locatie',
    roScans: 'GS1-scans (één per regel)',
    roNote: 'Opmerking (optioneel)',
    roSave: 'Opslaan',
    roProcessed: 'Verwerkt: {n}, overgeslagen: {m}',

    suNotEnough: 'Nog niet genoeg specialisten/procedures ingesteld. Voeg ze toe via ⚙️ Beheer → Stamgegevens.',
    suLocationUsed: 'Gebruikte locatie',
    suSpecialist: 'Specialist',
    suPiccHint: 'Welke namen hier getoond worden hangt af van de procedure die je hieronder kiest -- een Laborant verschijnt pas zodra een procedure gekozen is die is aangevinkt als "ook toegestaan voor Laborant" (in de praktijk PICC-lijnen).',
    suProcedure: 'Procedure type',
    kkGeenOpties: 'Nog niets ingesteld',
    suScans: 'GS1-scans (één per regel)',
    suNote: 'Opmerking (optioneel)',
    suRegister: 'Registreren',
    suOmgeleidTitel: 'ℹ️ Automatisch afgeschreven uit een andere ruimte:',
    suOmgeleidRegel: '{naam}: uit {naar} (geen voorraad in {van})',
    suProcessed: 'Verwerkt: {n}, overgeslagen: {m}',

    wfHint: 'Voor producten die de maximale houdbaarheidsdatum hebben bereikt. Dit verwijdert ze uit voorraad met een eigen registratie (los van normaal verbruik) — zie 📉 Afschrijvingen voor de historie.',
    wfLocation: 'Locatie',
    wfScans: 'GS1-scans (één per regel)',
    wfNote: 'Opmerking (optioneel)',
    wfSubmit: 'Afboeken',
    wfWrittenOff: 'Afgeboekt: {n}, overgeslagen: {m}',

    tfWhatToDo: 'Wat wil je doen?',
    tfTransfer: 'Verplaatsen',
    tfReturn: 'Retourneren',
    tfScans: 'GS1-scans (één per regel)',
    tfFromLocation: 'Van locatie',
    tfToLocation: 'Naar locatie',
    tfReason: 'Reden',
    tfNote: 'Opmerking (optioneel)',
    tfSave: 'Opslaan',
    tfProcessed: 'Verwerkt: {n}',

    oeHint: 'Voor uniek/maatwerk materiaal voor één specifieke patiënt. Patiëntnummer wordt met de hand ingevoerd (persoonsgegevens, ga hier zorgvuldig mee om) -- scan zodra het product binnenkomt de GS1-barcode hieronder om EAN, lot en vervaldatum automatisch in te vullen. Status volgen en wijzigen (Aangevraagd → Besteld → Ontvangen → Gebruikt/Retourneren) kan via 🚚 Open Orders.',
    oePatientNumber: 'Patiëntnummer',
    oeProductDescription: 'Productomschrijving',
    oeGs1Scan: 'Scan GS1-barcode(s) (zodra ontvangen)',
    oeGs1Placeholder: 'Scan hier, één barcode per regel...',
    oeGs1Hint: 'Optioneel -- meestal leeg bij het aanvragen zelf. Scan de barcode(s) van het product zodra het binnenkomt om EAN, lot en vervaldatum automatisch in te vullen (overschrijft de velden hieronder). Een grotere hoeveelheid kan verspreid over meerdere lots binnenkomen -- scan één barcode per regel en elk lotnummer wordt vastgelegd, met de vroegste vervaldatum van de partij als de datum die het meest telt.',
    oeQuantity: 'Benodigd aantal',
    oeProcedureType: 'Procedure type',
    oeSelectProcedure: '-- kies procedure --',
    oeSpecialist: 'Specialist',
    oeSelectSpecialist: '-- kies specialist --',
    oeOrderedByHint: 'Besteld door: {naam} (jijzelf, op basis van je inlog)',
    oeOrderedByPasHint: 'Besteld door: de eigenaar van de personeelspas die je bij het versturen scant',
    oeNote: 'Opmerking (optioneel)',
    oeRequest: 'Aanvragen',
    oeViewOverview: 'Overzicht bekijken',
    oeRequiredFields: 'Patiëntnummer en productomschrijving zijn verplicht',
    oeRequested: 'Patiëntgebonden bestelling aangevraagd',
    oeRecentRequests: 'Recente aanvragen',
    oeNoneYet: 'Nog geen patiëntgebonden bestellingen',
    ebAantalHint: 'Wordt automatisch ingevuld op basis van het aantal hierboven gescande GS1-barcodes -- niet met de hand intypen.',
    ebItemsTitle: 'Gescande items',
    ebItemsEmpty: 'Nog geen items gescand -- scan hierboven een GS1-barcode en sla op om het eerste item toe te voegen.',
    ebItemOnbekend: 'Onbekend product',
    ebStatusOntvangen: 'Ontvangen',
    ebStatusVerbruikt: 'Verbruikt',
    ebStatusRetour: 'Retour',
    ebMailSend: '📧 Stuur e-mail',
    ebMailNoSpecialist: 'Geen specialist ingevuld bij deze bestelling -- het "Aan"-veld blijft leeg, vul dit zelf in.',
    ebMailNoEmail: 'Geen e-mailadres bekend voor {naam} (in te stellen via ⚙️ Beheer → Stamgegevens) -- het "Aan"-veld blijft leeg, vul dit zelf in.',
    ebMailSubject: 'Patiëntgebonden bestelling #{id}: {omschrijving} -- status: {status}',
    ebMailLineOrder: 'Bestelling: #{id}',
    ebMailLinePatient: 'Patiëntnr.: {patientnummer}',
    ebMailLineDescription: 'Product: {omschrijving}',
    ebMailLineEan: 'EAN: {ean}',
    ebMailLineQuantity: 'Aantal: {n}',
    ebMailLineProcedure: 'Procedure: {procedure}',
    ebMailLineStatus: 'Status: {status}',
    ebMailLineOrderedBy: 'Besteld door: {naam}',
    colPatientNo: 'Patiëntnr.',
    colDescription: 'Omschrijving',

    apHint: 'GS1 wordt bij opslaan geparsed voor de EAN -- geen los bewerkingsmoment meer nodig zoals in de oude sheet-versie. Het artikelnummer wordt nooit uit de scan afgeleid; vul dat hieronder zelf in als je dat bijhoudt.',
    pdDuplicate: '⧉ Dupliceer',
    apDupliceerHint: 'Kopie van "{naam}": alle eigenschappen zijn overgenomen (de foto ook, na het opslaan). Vul hieronder de EAN/barcode van het nieuwe product in -- doos-EAN en logistiekcode worden niet overgenomen, want die horen bij één specifiek product.',
    apVervangerHint: 'Dit artikel wordt aangemaakt als vervanger voor een ander (nu niet leverbaar) artikel -- een eigen EAN/barcode hieronder is verplicht, want dit is een ander fysiek product.',
    apGs1Scan: 'GS1-scan (de EAN hieronder wordt automatisch ingevuld)',
    apEanManual: 'EAN (terugval, alleen als er geen GS1 beschikbaar is)',
    apEanAutoHint: 'Wordt automatisch ingevuld zodra hierboven een GS1-barcode gescand is -- alleen zelf invullen als er voor dit product geen GS1 beschikbaar is.',
    apProductName: 'Productnaam',
    apCategory: 'Categorie',
    apOrderType: 'Besteltype',
    apOrderTypeAuto: 'Automatisch',
    apOrderTypeManual: 'Handmatig',
    apOrderTypeOnce: 'Eenmalig',
    apDoosTitle: '\u{1F4E6} Doosverpakking (optioneel)',
    apDoosHint: 'Alleen invullen als dit product ook per gesloten doos van meerdere stuks geleverd wordt (bijv. een doos van 5 voerdraden of PICC-lijnen) -- laat beide velden leeg als dat niet zo is. De doos-barcode scannen boekt dan automatisch het juiste aantal stuks in één keer, zowel bij Goederenontvangst, Verplaatsing + Retour, Materiaal verbruik als Tellen.',
    apDoosGs1Scan: 'Doos-GS1-scan (de EAN hieronder wordt automatisch ingevuld)',
    apDoosEan: 'Doos-EAN/barcode (terugval, alleen zonder GS1)',
    apEenhedenPerDoos: 'Stuks per doos',
    doosSuffix: '= {n} dozen',
    apLogistiekTitle: '🏷️ Interne logistiekcode (optioneel)',
    apLogistiekHint: 'Alleen invullen als je een eigen printbaar barcode-label voor dit product wilt (bijv. voor een schaplabel), los van het EAN van de fabrikant. Volledig handmatig -- altijd zelf ingevuld, nooit automatisch gegenereerd. Het geprinte label scannen wordt overal herkend alsof het EAN van het product zelf gescand is.',
    apAltCodesTitle: '🏷️ Alternatieve barcodes/QR-codes',
    apAltCodesHint: 'Voor producten met meer dan één officiële barcode/QR-code voor exact hetzelfde losse stuk (geen doos-/verpakkingsvariant -- dat is het Doos-EAN hierboven). Elke van deze codes scannen wordt herkend alsof het EAN van het product zelf gescand is, altijd als 1 stuk.',
    apAltCodesNewLabel: 'Code toevoegen',
    apAltCodesPlaceholder: 'Scan of typ de barcode...',
    apAltCodesAddBtn: 'Toevoegen',
    apAltCodesNone: 'Nog geen alternatieve codes.',
    apAltCodesRemove: 'Verwijderen',
    apAltCodesRemoveConfirm: 'Deze alternatieve code verwijderen? Scannen hiervan wordt dan niet meer herkend voor dit product.',
    apLogistiekCode: 'Interne logistiekcode',
    apLogistiekEenheden: 'Stuks per interne code',
    apLogistiekEenhedenHint: 'Leeg laten als de interne code voor één stuk staat. Vul het aantal stuks in als de code voor een doos of pak staat (bijv. 25 bij "doos à 25"): een scan van de interne code boekt dan dat aantal stuks in één keer.',
    pdLogistiekPerStuk: 'per stuk',
    pdLogistiekPerDoos: 'doos à {n} stuks',
    apMinMax: 'Min/max per locatie',
    apMin: 'Min ',
    apMax: 'Max ',
    apManufacturer: 'Producent',
    apManufacturerNone: '-- geen producent / onbekend --',
    apManufacturerNew: '+ Nieuwe producent toevoegen...',
    apManufacturerNewPlaceholder: 'Naam nieuwe producent',
    apSpecNone: '-- kies --',
    apSpecNew: '+ Nieuwe waarde toevoegen...',
    apSpecNewPlaceholder: 'Nieuwe waarde',
    apPricePerUnit: 'Prijs per stuk (EUR)',
    apAdd: 'Toevoegen',
    apAdded: 'Product toegevoegd (EAN {ean})',
    catStent: 'Stent',
    catGuidewire: 'Voerdraad',
    catEmbolisation: 'Embolisatie',
    catSheath: 'Sheath',
    catBalloon: 'Ballon',
    catCatheter: 'Catheter/Closure',
    catOther: 'Overig',

    mdHint: 'Deze lijst verschijnt als keuzelijst bij Materiaal verbruik en Patiëntgebonden bestelling. Deactiveer in plaats van verwijderen, zodat oude transacties leesbaar blijven. Specialisten en Laboranten beheer je voortaan op het Gebruikers-scherm -- zie Beheer → Gebruikers.',
    mdNothingAdded: 'Nog niets toegevoegd',
    mdProcedureTypes: '🏥 Procedure typen',
    mdLaborantToegestaan: 'Ook toegestaan voor Laborant',
    mdVerbruikVelden: 'Procedure type en Specialist tonen bij Materiaal verbruik',
    mdVerbruikVeldenHint: 'Uit: Materiaal verbruik vraagt alleen de locatie en de scans. Zet aan zodra procedures en specialisten geregistreerd moeten worden.',
    mdLaborantHint: 'Dit aanvinken voor een procedure (in de praktijk PICC-lijnen) zorgt dat een Laborant gekozen kan worden als uitvoerder van die procedure op het Materiaal verbruik-formulier -- niet aangevinkte procedures vereisen een Specialist.',
    mdNewProcedure: 'Nieuwe procedure',
    mdActivate: 'Activeren',
    mdDeactivate: 'Deactiveren',
    mdRemove: 'Verwijderen',
    mdCategorieen: '📁 Categorieën & eigenschappen',
    mdCategorieenHint: 'Welke producteigenschappen (diameter, lengte, French size, ...) van toepassing zijn hangt af van de categorie. Een gedeactiveerde categorie verdwijnt uit de lijst bij het toevoegen van een nieuw product, bestaande producten blijven gewoon werken.',
    mdNoSpecs: 'Nog geen eigenschappen gedefinieerd voor deze categorie.',
    mdNewSpecPlaceholder: 'Nieuwe eigenschap (bijv. Diameter (mm))',
    mdNewCategorie: 'Nieuwe categorie',
    mdSaved: 'Opgeslagen',

    lcHint: 'Stocuro heeft vier locatie-"slots" met een vaste rol (twee algemene locaties, één mobiele kar zonder vaste kast, en één centrale/aanvullocatie) -- de naam van elk slot is vrij aanpasbaar. Daarnaast kun je hieronder een onbeperkt aantal extra locaties toevoegen; die gedragen zich als een algemene locatie (eigen min/max per product, meegenomen in de boodschappenlijst).',
    lcRoleGeneral1: 'Algemene locatie 1',
    lcRoleGeneral2: 'Algemene locatie 2',
    lcRoleMobile: 'Mobiel',
    lcRoleCentral: 'Centraal / aanvulbron',
    lcLogistiek: 'Automatisch-producten worden door Logistiek beheerd',
    lcLogistiekHint: 'Logistiek scant en vult dit magazijn zelf aan voor producten met besteltype Automatisch. Hun voorraad hier is dan onbekend en geldt als onbeperkt: bijvullen kan altijd, er is geen bestellijst en ze worden hier niet geteld of ingericht. Producten die jullie zelf bestellen (Handmatig) worden wél bijgehouden.',
    lgBeheerd: 'Door Logistiek beheerd (niet geteld): {namen}',
    peLogistiekMagazijn: 'Dit product is Automatisch: Logistiek beheert het in dit magazijn, dus min/max en kast zijn hier niet nodig.',
    bvLogistiek: 'Automatisch-producten: {berging} wordt door Logistiek beheerd en heeft altijd genoeg.',
    lcAdditional: 'Extra locatie',
    lcAddNew: 'Nieuwe locatie toevoegen',
    lcKastenTitel: 'Kasten',
    lcKastenHint: 'Kasten per locatie. Een kastnaam hoort bij zijn locatie: Kast 1 hernoemen op de ene kamer verandert niets aan Kast 1 op een andere. Hernoemen past de kastlocatie van elk product in die kast aan en houdt de laatste teldatum vast. Nieuwe kasten maak je via Inventarisatie (Beheerder-taken) of op de productpagina.',
    lcKastenGeen: 'Nog geen kasten.',
    lcLeesHint: 'Overzicht van de locaties, hun kasten en wat erin ligt. Locaties en kasten wijzigen kan alleen een beheerder.',
    lcKastProducten: 'Producten',
    lcKastNieuw: 'Nieuwe kast',
    lcKastNieuwPlaceholder: 'bijv. Kast 3',
    lcKastAanmaken: 'Aanmaken',
    lcKastVerwijderen: 'Verwijderen',
    lcKastVerwijderVraag: 'De lege kast "{naam}" op {locatie} verwijderen?',
    lcKastLeeg: 'Deze kast is nog leeg. Vul hem met een inventarisatie (Taken → Inventarisatie).',
    lcKastToon: 'tonen',
    lcKastVerberg: 'verbergen',
    hwVervalfocusSummaryAantal: '{n} lot(en) al vervallen.',
    lcKastSamenvoegen: 'Kast "{nieuw}" bestaat al op {locatie}. "{oud}" daarmee samenvoegen?',
    lcNamePlaceholder: 'bijv. Kamer C',
    lcAddButton: 'Locatie toevoegen',

    guHint: 'Taal is een accountinstelling die elke gebruiker zelf kan wijzigen (taalkeuze naast Uitloggen) — hier wordt het alleen ingesteld bij het aanmaken van het account.',
    guNewUser: 'Nieuwe gebruiker',
    guTempPassword: 'Tijdelijk wachtwoord (min. 7 tekens)',
    guRoleSpecialist: 'Specialist',
    guRoleLaborant: 'Laborant',
    guRoleBekijker: 'Bekijker',
    guFunctie: 'Functie',
    guFunctieHint: 'Specialist en Laborant hebben allebei volledige toegang (scannen/bestellen); Bekijker kan alleen de data inzien. Een Laborant kan alleen als uitvoerder van een procedure gekozen worden als die procedure in Stamgegevens is aangevinkt als "ook toegestaan voor Laborant" (in de praktijk PICC-lijnen) -- elke andere procedure vereist een Specialist. Het Beheerder-vinkje is een extra markering los van de functie: een Beheerder kan altijd Gebruikers/Locaties/Producenten/Stamgegevens beheren, ongeacht functie.',
    guBeheerderVlag: 'Beheerder',
    guLicentie: 'Licentie',
    guLicentieVrij: 'Gratis',
    guLicentieGeldigTot: 'Geldig tot {datum}',
    guLicentieGeblokkeerd: 'Geen geldige licentie',
    guLicentieKoppelen: 'Code koppelen',
    guLicentieCodePrompt: 'Plak de activatiecode voor {naam}:',
    guLicentieEmailPrompt: 'Bevestig het besteladres waaronder deze code is gekocht (zie je aankoopbevestiging):',
    guLicentieGekoppeld: 'Code gekoppeld.',
    // Nieuw
    // account aanmaken vereist nu meteen een activatiecode.
    guLicentieRegistratieTitle: 'Licentieactivatie',
    guLicentieRegistratieHint: 'Een nieuw account kan alleen samen met een geldige activatiecode aangemaakt worden -- plak de code die je per e-mail hebt ontvangen na aankoop, en bevestig het besteladres waaronder die is uitgegeven.',
    guLicentieCodeLabel: 'Activatiecode',
    guLicentieEmailLabel: 'Besteladres (bevestiging)',
    // ("profielpagina").
    profTitle: '👤 Mijn profiel',
    profAccountTitle: 'Account',
    profTaalHint: 'Je taalvoorkeur wijzig je naast Uitloggen, in de header.',
    profLicentieTitle: 'Licentie',
    profLicentieBlokkadeHint: 'Neem contact op met je beheerder als je denkt dat dit niet klopt -- alleen een beheerder kan een nieuwe activatiecode aan je account koppelen (Gebruikers-scherm).',
    profWachtwoordTitle: 'Wachtwoord wijzigen',
    profHuidigWachtwoord: 'Huidig wachtwoord',
    profNieuwWachtwoord: 'Nieuw wachtwoord (min. 7 tekens)',
    profWachtwoordOpslaan: 'Wachtwoord wijzigen',
    guLicentieAnomalie: 'Let op: er zijn {aantal} geldige gratis-tokens gevonden op deze installatie (verwacht maximaal 1). Alleen de gebruiker met het laagste account-id telt mee als de rechtmatige gratis gebruiker; controleer license_activations als dit onverwacht is.',
    // Een beheerder moet het wachtwoord van een
    // andere gebruiker kunnen resetten (er is geen "wachtwoord vergeten"-
    // mailflow in deze app, bewust, zie README "Licensing & self-hosted
    // distribution").
    guWachtwoordResetten: 'Wachtwoord resetten',
    guWachtwoordResetPrompt: 'Nieuw wachtwoord voor {naam} (min. 7 tekens):',
    guWachtwoordTeKort: 'Wachtwoord moet minstens 7 tekens zijn.',
    guWachtwoordResetGelukt: 'Wachtwoord gereset. Geef het nieuwe wachtwoord zelf door aan de gebruiker -- dit wordt niet automatisch gemaild.',
    guLegacyTitle: 'Nog te migreren',
    guLegacyHint: 'Namen uit de oude Stamgegevens-specialistenlijst die nog geen inlogaccount hebben. "Account aanmaken" vult de naam hieronder alvast in -- vul de rest aan en maak het account aan.',
    guLegacyCreateAccount: 'Account aanmaken',
    guLanguage: 'Taal',
    guCreate: 'Aanmaken',
    guGroepen: 'Groepen',
    guGeenGroepen: 'Er bestaan nog geen groepen -- maak er één aan op het Groepen-scherm.',
    guNaarGroepen: 'Groepen beheren →',
    // ("blijft heel
    // erg lelijk en onoverzichtelijk"): Groepen-cel toont voortaan compacte
    // chips + een wijzigen-knop i.p.v. een altijd-uitgeklapt kadertje, en
    // Beheerder+Actief zijn samengevoegd tot één "Rechten"-kolom.
    guRechten: 'Rechten',
    guGeenGroepenGekozen: 'Geen groepen',
    guGroepenWijzigen: 'Groepen wijzigen',
    guGroepenSluiten: 'Groepen sluiten',
    guNaamEmailWijzigen: 'Naam/e-mail bewerken',
    guNaamEmailSluiten: 'Klaar met bewerken',

    groepenTitle: 'Groepen',
    groepenHint: 'Een groep bepaalt welke schermen de leden mogen zien (en of ze mogen schrijven/scannen/bewerken). Een gebruiker kan bij meerdere groepen tegelijk horen -- de toegang is dan de optelsom van al die groepen. Beheerder-accounts zien en mogen altijd alles, ongeacht groep.',
    groepenEmpty: 'Nog geen groepen -- maak er hieronder één aan.',
    groepNaam: 'Naam',
    groepMagSchrijven: 'Mag schrijven (scannen/bestellen/bewerken)',
    groepAantalLeden: 'Leden',
    groepAantalSchermen: 'Schermen',
    groepNieuw: '+ Nieuwe groep',
    groepSchermenTitel: 'Welke schermen mag deze groep zien?',
    groepSectieFormulieren: 'Formulieren',
    groepSectieDashboards: 'Dashboards',
    groepSectieBeheer: 'Beheer',
    groepLeden: 'Leden van deze groep',
    groepLandingSchermTitel: 'Standaard landingsscherm',
    groepLandingSchermHint: 'Wat leden van deze groep direct na inloggen zien, i.p.v. het hoofdmenu. Alleen schermen die hierboven zijn aangevinkt zijn beschikbaar. Als een lid in meerdere groepen zit met verschillende landingsschermen, krijgt die het hoofdmenu.',
    groepLandingSchermHome: 'Home (hoofdmenu)',
    groepVerwijderenConfirm: 'Deze groep verwijderen? Leden verliezen meteen toegang tot de schermen ervan (tenzij een andere groep van hen dat ook geeft).',

    mbTitle: 'Mijn Bestellingen',
    mbHint: 'Patiëntgebonden bestellingen op jouw naam, nieuwste eerst. Alleen-lezen -- neem contact op met de besteldienst voor wijzigingen.',
    mbNone: 'Nog geen patiëntgebonden bestellingen gevonden op jouw naam.',

    colPhoto: 'Foto',
    fotoUpload: 'Foto',
    fotoRemove: 'Foto verwijderen',
    fotoInvalidType: 'Kies een JPG-, PNG- of WEBP-afbeelding',
    fotoTooBig: 'Afbeelding is te groot (max 2MB)',
    fotoRemoveConfirm: 'Deze foto verwijderen?',

    // Leaderboard
    leaderboard: '🏆 Leaderboard',
    lbHint: 'Twee losse ranglijsten: wie de meeste acties (scans, verplaatsingen, tellingen) onder zijn/haar eigen account heeft uitgevoerd, en wie de meeste procedures van een bepaald type heeft gedaan -- handig voor een eerlijke rotatie (bijv. "wie is aan de beurt voor een PICC-lijn").',
    lbPeriod: 'Periode',
    lbPeriodWeek: 'Laatste 7 dagen',
    lbPeriodMonth: 'Laatste 30 dagen',
    lbPeriodQuarter: 'Laatste 90 dagen',
    lbPeriodYear: 'Laatste 365 dagen',
    lbPeriodTotal: 'Altijd',
    lbPiccTitle: '🔄 Wie is aan de beurt',
    lbPiccHint: 'Volledige rotatie-wachtrij per PICC-procedure -- wie het langst geleden (of nog nooit) aan de beurt was staat vooraan. Onafhankelijk van de periodefilter hierboven.',
    lbPiccGeenLaboranten: 'Geen laboranten beschikbaar voor deze procedure.',
    lbPiccLaatstUitgevoerd: 'Laatst uitgevoerd',
    lbPiccNooitGedaan: 'Nooit',
    lbScansTitle: '📋 Meeste scans',
    lbScansHint: 'Elke scan/verplaatsing/retour/telling/afboeking, geteld op basis van het account dat de actie uitvoerde.',
    lbNoScans: 'Nog geen scans geregistreerd in deze periode.',
    lbProceduresTitle: '👨‍⚕️ Meeste procedures',
    lbProceduresHint: 'Verbruiksregistraties ("Materiaal verbruik"), geteld per specialist -- filter op procedure type om te zien wie de meeste van een specifieke heeft gedaan (bijv. PICC-lijnen).',
    lbFilterProcedure: 'Procedure type',
    lbAllProcedures: 'Alle proceduretypen',
    lbNoProcedures: 'Nog geen procedures geregistreerd in deze periode/selectie.',
    colCount: 'Aantal',
    mdType: 'Type',
    mdTypeArts: 'Arts',
    mdTypeLaborant: 'Laborant',
    mdTypeOverig: 'Overig',

    minmaxAdvies: '📦 Min/Max Advies',
    mmHint: 'Geadviseerd voorraadniveau per product en locatie, op basis van historisch verbruik, piekverbruik, houdbaarheid en levertijd -- we willen nooit meer voorraad aanhouden dan nodig. Twee formules, afhankelijk van de rol van de locatie: kamers worden gegarandeerd dezelfde dag tot hun maximum bijgevuld vanuit Berging, dus het advies geeft daar alleen een maximum (parwaarde, gebaseerd op de drukste dag ooit gezien). Een kamer-min is optioneel en stel je zelf in (bijv. voor producten waar je een tijd mee doorwerkt); Toepassen laat die ongemoeid. Berging is de enige locatie die daadwerkelijk op een externe leverancier wacht, dus die heeft nog wel een echt reorder-minimum (gemiddeld weekverbruik x (levertijd in weken + een veiligheidsmarge)) naast haar maximum (min + piekweekverbruik x een dekkingsperiode). Beide maxima begrensd zodat het advies nooit meer is dan wat er redelijkerwijs verbruikt kan worden vóórdat de gemiddelde houdbaarheid van het product verstrijkt. Er wordt niets automatisch toegepast -- beoordeel elk advies en pas het zelf toe, per rij.',
    mmEmpty: 'Geen product/locatie-combinaties met op dit moment een ingesteld min of max.',
    mmCurrentMin: 'Huidig min',
    mmCurrentMax: 'Huidig max',
    mmAdvisedMin: 'Advies min',
    mmAdvisedMax: 'Advies max',
    // Kamers hebben geen minimum meer (zie mmHint hierboven)
    // -- getoond in de Huidig min/Advies min-kolommen bij kamer-rijen.
    mmNotApplicable: 'n.v.t.',
    mmGeenKamerMin: 'Geen min: wordt bijgevuld zodra de voorraad onder de max komt',
    mmBasis: 'Basis',
    mmBasisDayStock: 'Dagvoorraad ({dagen}d): gem. {gemDag}/dag, piek {piekDag}/dag',
    mmBasisLeadTime: 'Levertijd {leverDagen}d ({bron}): gem. {gemWeek}/wk, piek {piekWeek}/wk',
    mmShelfLife: 'Houdbaarheid',
    mmDays: 'dagen',
    mmMonths: 'maanden',
    mmUnknown: 'onbekend',
    mmLeadTimeSource_product: 'eigen orderhistorie van dit product',
    mmLeadTimeSource_globaal: 'globaal gemiddelde over alle producten',
    mmLeadTimeSource_default: 'standaardaanname',
    mmInsufficientData: 'Nog onvoldoende historie ({weken} van de benodigde {minimum} weken) voor een betrouwbaar advies.',
    mmApply: 'Toepassen',
    mmApplying: 'Bezig met toepassen...',
    mmApplied: 'Toegepast',
    mmErrorApplying: 'Fout bij toepassen advies: ',
    mmNegeer: 'Negeren',
    pdAdvies: 'Voorstel',
    pdAdviesOptimaal: 'Al optimaal',
    pdAdviesGeen: '—',
    vaHint: 'Voorraad die op de huidige locatie waarschijnlijk niet op tijd wordt opgemaakt voor de vervaldatum, met de actieve kamer die dit product sneller verbruikt (dus eerder op zou maken) -- verplaatsen is een fysieke handeling via het Verplaatsing-formulier, dit is alleen een advies, er wordt niets automatisch verplaatst. Berging wordt nooit als bestemming voorgesteld, want daar worden kamers juist vanuit bijgevuld, geen verbruikspunt.',
    vaEmpty: 'Op dit moment niets dat op de huidige locatie dreigt te vervallen voordat het is opgemaakt.',
    vaDaysLeft: 'Dagen resterend',
    vaCurrentUsage: 'Verbruik hier',
    vaRecommendedLocation: 'Aanbevolen locatie',
    vaPerDay: '{n}/dag',
    vaInsufficientData: 'onvoldoende verbruikshistorie',
    vaNoFasterLocation: 'Geen snellere locatie gevonden',
  },
};

// Taal is een accountinstelling, geen browser-lokale
// (localStorage) keuze meer -- window.CURRENT_USER.taal komt van de
// PHP-sessie (app.php), dus dit staat al goed bij het eerste renderen,
// zonder flits van de verkeerde taal. login.php (vóór er een account
// bekend is) houdt wél zijn eigen, kleine losse taalkeuze -- zie het
// commentaar daar voor waarom dat een bewuste uitzondering is.
// Een gast (gast-modus) heeft ook geen account om taal op te slaan --
// zie setLanguage() hieronder -- dus die leest zijn keuze terug uit
// localStorage in plaats van window.CURRENT_USER.taal.
let CURRENT_LANG = (window.CURRENT_USER && window.CURRENT_USER.rol === 'gast')
  ? (localStorage.getItem('stocuro_gast_taal') || window.CURRENT_USER.taal || 'en')
  : (window.CURRENT_USER && window.CURRENT_USER.taal) || 'en';

function t(key) {
  return (TRANSLATIONS[CURRENT_LANG] && TRANSLATIONS[CURRENT_LANG][key]) || TRANSLATIONS.en[key] || key;
}

// Zelfde als t(), maar met {placeholder}-vervanging -- voor de weinige
// teksten die een dynamische waarde nodig hebben (aantallen, EAN, etc.)
// zonder de hele zin op te knippen in losse t()-aanroepen.
function tf(key, vars) {
  let s = t(key);
  for (const k in vars) {
    s = s.split('{' + k + '}').join(vars[k]);
  }
  return s;
}

// Past vertaling toe op alle statische [data-i18n]-elementen (modal,
// header) -- de dynamische schermen (showHome() etc.) roepen t() zelf
// aan bij het (opnieuw) renderen.
function applyStaticTranslations() {
  document.querySelectorAll('[data-i18n]').forEach(function (el) {
    el.textContent = t(el.getAttribute('data-i18n'));
  });
  const langSelect = document.getElementById('langSelect');
  if (langSelect) langSelect.value = CURRENT_LANG;
  document.documentElement.lang = CURRENT_LANG;
}

/**
 * Slaat de taalvoorkeur op het account op (api/mijn_taal.php) en herlaadt
 * de pagina -- eenvoudiger en betrouwbaarder dan de hele SPA-staat ter
 * plekke opnieuw te vertalen, en zorgt dat window.CURRENT_USER.taal (uit
 * de PHP-sessie) meteen weer klopt met wat er getoond wordt.
 *
 * Een gast heeft geen account om iets op te slaan -- api/mijn_taal.php
 * zou daar altijd 401 op geven (setEigenTaal() vereist een echte
 * sessie). Voor gast-modus daarom een client-side taalkeuze in
 * localStorage in plaats van een API-aanroep, zelfde patroon als
 * login.php al gebruikt vóór er een account is (zie README).
 */
function setLanguage(lang) {
  if (window.CURRENT_USER && window.CURRENT_USER.rol === 'gast') {
    localStorage.setItem('stocuro_gast_taal', lang);
    window.location.reload();
    return;
  }
  apiPost('api/mijn_taal.php', { taal: lang }, function () {
    window.location.reload();
  }, function (err) {
    alert(err.error || 'Could not save language preference');
  });
}

// =======================================================================
// Vanaf hier: (vrijwel) ongewijzigd overgenomen uit DashboardAll.gs.
// =======================================================================

// =================================================================
// Status-helpers: kale statustekst -> CSS-badge / rijkleur.
// =================================================================
function classifyStatus(text) {
  var t = String(text || '').toUpperCase();
  // Artikel-statussen hergebruiken de bestaande badge-
  // kleuren i.p.v. een eigen stijl te verzinnen -- 'Niet leverbaar' is
  // tijdelijk/aandacht-nodig (zelfde amber als 'monitoren'/'hoog'), 'Niet
  // meer in gebruik' is blijvend en neutraal (geen speciale kleur nodig).
  // Vóór de VERLOPEN-check hieronder, want die matcht anders niet op
  // 'NIET LEVERBAAR' toch geen risico, maar wel voor de duidelijkheid.
  if (t.indexOf('NIET LEVERBAAR') !== -1) return 'monitoren';
  if (t.indexOf('NIET MEER IN GEBRUIK') !== -1) return 'neutraal';
  if (t.indexOf('VERLOPEN') !== -1) return 'verlopen';
  // 'TEKORT' (een lot met een negatief berekend aantal -- zie
  // voorraadLot() in includes/voorraad.php) hergebruikt bewust dezelfde
  // rode 'kritiek'-stijl als een bijna-vervallen lot: allebei "dit moet
  // nu aandacht krijgen", geen apart kleurenschema nodig.
  if (t.indexOf('TEKORT') !== -1) return 'kritiek';
  if (t.indexOf('SPOED') !== -1 || t.indexOf('KRITIEK') !== -1) return 'kritiek';
  if (t.indexOf('LEEG') !== -1) return 'leeg';
  if (t.indexOf('LAAG') !== -1) return 'laag';
  if (t.indexOf('HOOG') !== -1) return 'hoog';
  if (t.indexOf('MONITOREN') !== -1) return 'monitoren';
  if (t.indexOf('LANGDURIG') !== -1) return 'langdurig';
  if (t.indexOf('GELDIG') !== -1) return 'geldig';
  if (t.indexOf('ONVOLDOENDE') !== -1) return 'onvoldoende';
  if (t.indexOf('VOLDOENDE') !== -1) return 'voldoende';
  if (t.indexOf('BESTELLING') !== -1 || t.indexOf('ONTVANGEN') !== -1 || t.indexOf('BESTELD') !== -1 || t.indexOf('TE BESTELLEN') !== -1) return 'order';
  if (t.indexOf('OK') !== -1) return 'ok';
  return 'neutraal';
}

// Vertaalt bekende backend-statuscodes (die van oudsher altijd in het
// Nederlands worden geproduceerd door includes/*.php -- zie classifyStatus()
// hierboven) naar de actieve schermtaal, voor gebruik in statusBadgeHtml().
// : de badge-pil toonde voorheen altijd de ruwe
// Nederlandse tekst ("Laag", "Verlopen", "In bestelling", "Monitoren",
// "Leeg", ...) ook wanneer de schermtaal op EN stond, wat opviel in
// screenshots van de live demo. De classificatie/kleur van de badge blijft
// gebaseerd op de originele ruwe tekst (classifyStatus), alleen de
// zichtbare labeltekst wordt hier vertaald.
var STATUS_BADGE_LABEL_KEYS = {
  'VERLOPEN': 'statusBadgeExpired',
  'SPOEDGEBRUIK': 'statusBadgeUrgentUse',
  'MONITOREN': 'statusBadgeMonitor',
  'GELDIG': 'statusBadgeValid',
  'LANGDURIG': 'statusBadgeLongLife',
  'OK': 'statusBadgeOk',
  'LEEG': 'statusBadgeEmpty',
  'LAAG': 'statusBadgeLow',
  'HOOG': 'statusBadgeHigh',
  // ("Stock status in orders: Nog te
  // bestellen" bleef Nederlands): deze status komt uit
  // bestellingenNormaliseer() (de "Handmatig, nog geen order"-rijen op het
  // Bestellingen-scherm) en ontbrak hier, dus viel statusBadgeHtml()
  // hieronder terug op de ruwe tekst. Hergebruikt dezelfde vertaalsleutel
  // als het bijbehorende filterchip-label (bsFilterTeBestellen).
  'NOG TE BESTELLEN': 'bsFilterTeBestellen',
  'IN BESTELLING': 'statusBadgeOnOrder',
  'GEDEELTELIJK ONTVANGEN': 'statusBadgePartiallyReceived',
  'ONTVANGEN': 'statusBadgeReceived',
  'BESTELD': 'statusBadgeOrdered',
  'AANGEVRAAGD': 'statusBadgeRequested',
  'GEBRUIKT': 'statusBadgeUsed',
  'RETOURNEREN': 'statusBadgeReturned',
  'OP VOORRAAD': 'statusBadgeOpVoorraad',
  'ACTIEF': 'statusActief',
  'NIET LEVERBAAR': 'statusNietLeverbaar',
  'NIET MEER IN GEBRUIK': 'statusNietMeerInGebruik',
  'TEKORT': 'statusBadgeTekort',
};

// Min-cel voor een locatie. Berging toont altijd zijn min. Een kamer heeft
// sinds v1.0.43 een optionele min: ingesteld (> 0) -> dat getal; 0 -> geen
// min ("-"), dan wordt bijgevuld zodra de voorraad onder de max komt.
function minCelHtml(isBerging, min) {
  if (isBerging || Number(min) > 0) return String(min);
  return '<span class="muted" title="' + escapeAttr(t('mmGeenKamerMin')) + '">&ndash;</span>';
}

function statusBadgeHtml(text) {
  var raw = String(text || '').trim();
  if (!raw || raw === '-') return '-';
  var labelKey = STATUS_BADGE_LABEL_KEYS[raw.toUpperCase()];
  var label = labelKey ? t(labelKey) : raw;
  return '<span class="badge badge-' + classifyStatus(raw) + '">' + escapeHtml(label) + '</span>';
}

// ("Order details, sommige velden blijven in het
// Nederlands"): zelfde vertaal-lookup als statusBadgeHtml() hierboven
// (STATUS_BADGE_LABEL_KEYS), maar als platte, vertaalde tekst i.p.v. een
// badge-<span> -- voor plekken waar de status in een zin geïnterpoleerd
// wordt (odStatusHint, mailto-inhoud) en een badge niet past.
function statusDisplayLabel(text) {
  var raw = String(text || '').trim();
  if (!raw || raw === '-') return '-';
  var labelKey = STATUS_BADGE_LABEL_KEYS[raw.toUpperCase()];
  return labelKey ? t(labelKey) : raw;
}

// ("Error Log: Product niet gevonden in
// artikelen" bleef Nederlands): includes/logging.php::logError() schrijft
// vaste, technische berichten naar de foutlog-tabel -- de meeste komen uit
// PHP/PDO-exceptions ($e->getMessage()) en zijn dus niet zomaar vooraf te
// vertalen (elke boodschap is anders), maar een handvol aanroepen geven een
// vaste, letterlijke string mee (zie includes/transacties.php::
// EAN_NOT_IN_ARTIKELEN). Deze kleine lookup vertaalt de bekende vaste
// berichten en laat al het overige onvertaald staan i.p.v. te crashen op
// een onbekend bericht.
var FOUTLOG_BERICHT_KEYS = {
  'Product niet gevonden in artikelen': 'flBerichtEanOnbekend',
};
function foutlogBerichtLabel(bericht) {
  var raw = String(bericht || '');
  var key = FOUTLOG_BERICHT_KEYS[raw];
  return key ? t(key) : raw;
}

// : dezelfde drie besteltype-waarden (Automatisch/
// Handmatig/Eenmalig, zie bestelMethode() in includes/orders.php en het
// besteltype-veld op artikelen) worden op meerdere schermen getoond --
// Artikel Toevoegen (naBesteltype-select) had al de juiste vertaalsleutels
// (apOrderTypeAuto/Manual/Once), maar Order Detail en Productdetailpagina
// toonden de ruwe Nederlandse waarde ongevertaald. Eén gedeelde helper
// i.p.v. de mapping op drie plekken te dupliceren.
function orderTypeLabel(type) {
  var map = {
    'Automatisch': t('apOrderTypeAuto'),
    'Handmatig': t('apOrderTypeManual'),
    'Eenmalig': t('apOrderTypeOnce'),
  };
  return map[type] || type;
}

// Productnaam op een eigen regel (v1.0.76): in tabellen met class
// "naam-boven" wordt de eerste kolom (de productnaam) uit elke rij gehaald
// en als volle-breedte-regel BOVEN de details gezet, zodat lange namen
// leesbaar blijven. Elk paar (naam + details) komt in een eigen <tbody
// class="naam-groep">, met de data-*-attributen van de oorspronkelijke rij,
// zodat filters het paar samen kunnen tonen/verbergen.
//
// Standaardopmaak voor alle productlijsten: een tabel krijgt alleen class
// "naam-boven" en de MutationObserver onderaan (initStandaardLijstOpmaak)
// stapelt hem vanzelf zodra hij in #content verschijnt. Rijen die geen
// productregel zijn (totaalregel: class "geen-stapel", of een eerste cel
// met colspan) blijven één regel. Foto's die de lijst zelf niet meestuurt, worden achteraf
// opgehaald (vulLijstFotos()) op basis van de data-ean in de rij.
function stapelNaamKolom(container) {
  if (!container) return;
  container.querySelectorAll('table.naam-boven').forEach(function (table) {
    if (table.dataset.gestapeld === '1') return;
    table.dataset.gestapeld = '1';
    const rijen = Array.from(table.rows);
    if (rijen.length === 0) return;
    const kop = rijen[0];
    const kolommen = kop.cells.length;
    if (kolommen < 2) return;
    // Productnaam-kop eruit; vooraan een lege kop boven de fotokolom.
    kop.cells[0].remove();
    kop.insertBefore(document.createElement('th'), kop.firstChild);
    kop.cells[0].className = 'foto-kop';
    const thead = document.createElement('thead');
    thead.appendChild(kop);
    const oudeBodies = Array.from(table.tBodies);
    table.insertBefore(thead, table.firstChild);
    rijen.slice(1).forEach(function (tr) {
      const groep = document.createElement('tbody');
      groep.className = 'naam-groep';
      Array.from(tr.attributes).forEach(function (a) {
        if (a.name.indexOf('data-') === 0) groep.setAttribute(a.name, a.value);
      });
      const geenProductRij = tr.cells.length < 2 || tr.classList.contains('geen-stapel') || tr.cells[0].colSpan > 1;
      if (geenProductRij) {
        // Blijft één regel; de kolommen kloppen al (productkolom eruit,
        // fotokolom erin), dus de eerste cel valt nu onder de fotokolom.
      } else {
        const naamRij = document.createElement('tr');
        naamRij.className = ('naam-rij ' + tr.className).trim(); // rijkleur (bv. verlopen) ook op de naamregel
        const naamCel = tr.cells[0];
        // Foto vooraan, over beide regels (naam + details).
        const fotoCel = document.createElement('td');
        fotoCel.className = 'foto-cel';
        fotoCel.rowSpan = 2;
        const eanEl = tr.getAttribute('data-ean') ? tr : tr.querySelector('[data-ean]');
        if (eanEl) fotoCel.setAttribute('data-ean', eanEl.getAttribute('data-ean'));
        const thumb = naamCel.querySelector('.list-thumb, .list-thumb-placeholder');
        if (thumb) {
          fotoCel.appendChild(thumb);
        } else {
          const letter = document.createElement('span');
          letter.className = 'list-thumb-placeholder';
          letter.textContent = (naamCel.textContent || '?').trim().charAt(0).toUpperCase() || '?';
          fotoCel.appendChild(letter);
        }
        naamRij.appendChild(fotoCel);
        naamCel.colSpan = kolommen - 1;
        naamRij.appendChild(naamCel);
        groep.appendChild(naamRij);
        tr.classList.add('detail-rij');
      }
      groep.appendChild(tr);
      table.appendChild(groep);
    });
    oudeBodies.forEach(function (b) { if (b.rows.length === 0) b.remove(); });
    vulLijstFotos(table);
  });
}

// Foto's achteraf invullen voor lijsten die zelf geen foto meesturen
// (api/product_fotos.php). Eén verzoek per tabel, met een cache zodat een
// foto maar één keer per sessie wordt opgehaald.
const lijstFotoCache = {};
function vulLijstFotos(table) {
  const cellen = Array.from(table.querySelectorAll('td.foto-cel[data-ean]')).filter(function (c) {
    return c.querySelector('.list-thumb-placeholder');
  });
  if (cellen.length === 0) return;
  const zetFotos = function () {
    cellen.forEach(function (c) {
      const foto = lijstFotoCache[c.getAttribute('data-ean')];
      const plek = c.querySelector('.list-thumb-placeholder');
      if (foto && plek) {
        const img = document.createElement('img');
        img.className = 'list-thumb';
        img.alt = '';
        img.src = foto;
        plek.replaceWith(img);
      }
    });
  };
  const ontbrekend = Array.from(new Set(cellen.map(function (c) { return c.getAttribute('data-ean'); })))
    .filter(function (e) { return !(e in lijstFotoCache); });
  if (ontbrekend.length === 0) { zetFotos(); return; }
  apiPost('api/product_fotos.php', { eans: ontbrekend }, function (fotos) {
    ontbrekend.forEach(function (e) { lijstFotoCache[e] = (fotos && fotos[e]) || null; });
    zetFotos();
  }, function () {});
}

// Elke tabel met class "naam-boven" die in #content verschijnt, krijgt
// vanzelf de standaardopmaak (ook lijsten die later worden ingeladen, zoals
// de producten van een kast). Idempotent: al gestapelde tabellen worden
// overgeslagen.
function initStandaardLijstOpmaak() {
  const content = document.getElementById('content');
  if (!content || typeof MutationObserver === 'undefined') return;
  let gepland = false;
  new MutationObserver(function () {
    if (gepland) return;
    gepland = true;
    Promise.resolve().then(function () {
      gepland = false;
      if (content.querySelector('table.naam-boven:not([data-gestapeld="1"])')) stapelNaamKolom(content);
    });
  }).observe(content, { childList: true, subtree: true });
}

// Besteltype als badge in de overzichten (v1.0.76).
function besteltypeBadgeHtml(type) {
  if (!type) return '<span class="muted">-</span>';
  const cls = { 'Automatisch': 'bt-automatisch', 'Handmatig': 'bt-handmatig', 'Eenmalig': 'bt-eenmalig' }[type] || '';
  return '<span class="bt-badge ' + cls + '">' + escapeHtml(orderTypeLabel(type)) + '</span>';
}

function statusRowClass(text) {
  var c = classifyStatus(text);
  if (c === 'verlopen' || c === 'kritiek') return 'critical';
  if (c === 'monitoren') return 'warning';
  return '';
}

let currentPage = 'home';

// =======================================================================
// ROUTER: hash-gebaseerde navigatie (#dashboard/param), zodat de
// browser-URL per scherm verandert en de terug/vooruit-knoppen echt
// tussen schermen bewegen -- voorheen bleef de URL altijd op app.php
// staan (alle navigatie was puur innerHTML-vervanging zonder
// history.pushState/hash), dus "terug" in de browser sprong de hele app
// uit i.p.v. één stap terug (inmiddels opgelost).
//
// Aanpak: elke showXxx()-functie roept als allereerste statement
// setRoute('routesleutel'[, param]) aan. setRoute() zet de hash en doet
// history.pushState() bij normale klik-navigatie, of history.replaceState()
// wanneer we ZELF een terug/vooruit-actie aan het afhandelen zijn
// (navigatingViaHistory) -- dat voorkomt dat het opnieuw renderen van een
// scherm via popstate zelf weer een nieuwe (dubbele) history-entry
// aanmaakt. ROUTE_DISPATCH kent elke routesleutel terug naar de bijpassende
// showXxx()-aanroep, voor gebruik door zowel de popstate-listener als de
// initiële routebepaling bij het laden van de pagina (onderaan dit bestand).
//
// Twee routes (eenmalige-bestelling-edit, producent-edit) roepen hun
// showXxxEdit()-functie niet direct aan vanuit ROUTE_DISPATCH, omdat die
// functies een al-opgehaald data-object verwachten (efficiënt bij een
// gewone klik op "Bewerken" vanaf de detailpagina) -- bij directe
// navigatie via terug/vooruit of een geplakte link is alleen het id
// bekend, dus halen twee kleine loader-wrappers de data opnieuw op via
// de API voordat ze de bewerkfunctie alsnog aanroepen. categorie-detail
// heeft een vergelijkbare wrapper omdat showCategorieDetail() leunt op
// catOverzichtData, dat pas gevuld is nadat showCategorien() heeft
// gedraaid.
// =======================================================================
let navigatingViaHistory = false;

function setRoute(key, param) {
  scanrondePas = null; // nieuwe pagina = nieuwe scanronde, zie apiPost()
  if (key !== 'bijvullen') bvSchapLeegRonde = []; // Bijvullen verlaten = ronde voorbij (v1.1.10)
  // De zijbalk-highlight hangt hier
  // en niet ergens verderop, want setRoute() is de ene plek die elke
  // showXxx() als allereerste statement altijd aanroept (zie toelichting
  // hierboven) -- ook wanneer de hash toevallig al klopt (early return
  // hieronder) en dus zonder deze regel de highlight nooit bijgewerkt
  // zou worden, bv. bij de allereerste paginalaad.
  updateSidebarActive(key);
  // Zelfde reden: .app-main is sinds de onafhankelijk-scrollende
  // app-shell (style.css) het element dat daadwerkelijk scrollt, niet
  // de hele pagina -- zonder dit bleef een scherm na het wisselen van
  // menu-item staan op de scrollpositie van het vorige scherm i.p.v.
  // vanzelf weer bovenaan te beginnen.
  const appMain = document.querySelector('.app-main');
  if (appMain) appMain.scrollTop = 0;
  const hash = '#' + key + (param !== undefined && param !== null && param !== '' ? '/' + encodeURIComponent(String(param)) : '');
  if (window.location.hash === hash) return;
  const state = { key: key, param: param !== undefined ? param : null };
  if (navigatingViaHistory) {
    history.replaceState(state, '', hash);
  } else {
    history.pushState(state, '', hash);
  }
}

function loadCategorieDetail(cat) {
  if (catOverzichtData) {
    showCategorieDetail(cat);
  } else {
    StocuroRun.withSuccessHandler(function (data) {
      catOverzichtData = data;
      showCategorieDetail(cat);
    }).getCategorieOverzicht();
  }
}

function loadEenmaligeBestellingEdit(id) {
  StocuroRun.withSuccessHandler(function (data) {
    showEenmaligeBestellingEdit(data);
  }).getEenmaligeBestellingDetail(id);
}

function loadProducentEdit(id) {
  StocuroRun.withSuccessHandler(function (data) {
    showProducentEdit(data);
  }).getProducentDetail(id);
}

// Onderstaande sleutels zijn de
// bookmarks/landingsscherm-waarden van vóór deze migratie (oude losse
// tabblad-pagina's). De onderliggende show*()-functies bestaan allemaal
// nog gewoon (interne tabbalk-arrays als VOORRAAD_TABS/ORDER_TABS_BASIS
// roepen ze nog rechtstreeks aan, buiten ROUTE_DISPATCH om -- zie de
// toelichting bovenaan dit bestand), maar een oude bookmark of een
// groepen.landing_scherm-waarde die nog naar zo'n sleutel wijst, opent nu
// gewoon de nieuwe samengevoegde pagina die diezelfde data toont.
const ROUTE_DISPATCH = {
  'home': function () { showHome(); },
  'overzicht': function () { showVoorraad(); },
  'recente-transacties': function () { showRecenteTransacties(); },
  'taken-beheerder': function () { showTaken(); },
  'taken-laborant': function () { showTaken(); },
  // De kast zit niet in de URL; na herladen terug naar Taken om opnieuw
  // een kast te kiezen (tellen gebeurt altijd per kast).
  'telling': function () { showTaken(); },
  'inventarisatie': function () { showInventarisatie(); },
  'afboekingen': function () { showAfboekingen(); },
  'product': function (param) { showProductDetail(param); },
  'product-edit': function (param) { showProductEdit(param); },
  'product-search': function () { showProductSearch(); },
  'boodschappenlijst': function () { showVoorraad(); },
  'berging': function () { showVoorraad(); },
  'vervaldatums': function () { showVoorraad(); },
  'lot-tracking': function () { showVoorraad(); },
  'verbruik': function () { showVerbruik(); },
  'bestellers': function () { showBestellingen(); },
  'voorraadwaarde': function () { showVoorraad(); },
  'actiecentrum': function () { showVoorraad(); },
  'vervalfocus': function () { showVoorraad(); },
  'categorien': function () { showCategorien(); },
  'categorie-detail': function (param) { loadCategorieDetail(param); },
  'open-orders': function () { showBestellingen(); },
  'order-detail': function (param) { showOrderDetail(param); },
  'mijn-bestellingen': function () { showBestellingen(); },
  'eenmalige-bestelling-detail': function (param) { showEenmaligeBestellingDetail(param); },
  'eenmalige-aanvraag': function (param) { showEenmaligeAanvraag(param); },
  'eenmalige-bestelling-edit': function (param) { loadEenmaligeBestellingEdit(param); },
  'trends': function () { showTrends(); },
  'leaderboard': function () { showLeaderboard(); },
  'minmax-advies': function () { showVoorraad(); },
  'verplaatsadvies': function () { showVoorraad(); },
  'foutlog': function () { showFoutlog(); },
  'onbekende-producten': function () { showOnbekendeProducten(); },
  'audit-log': function () { showAuditLog(); },
  'backups': function () { showBackups(); },
  'scan-ontvangst': function () { showScanOntvangst(); },
  'scan-verbruik': function () { showScanVerbruik(); },
  'verval-afboeken': function () { showVervalAfboeken(); },
  'verplaatsing': function () { showVerplaatsing(); },
  'bijvullen': function () { showBijvullen(); },
  'eenmalige-bestelling': function () { showEenmaligeBestelling(); },
  'artikel-toevoegen': function () { showArtikelToevoegen(); },
  'stamgegevens': function () { showStamgegevens(); },
  'locaties': function () { showLocatiesBeheer(); },
  'gebruikers': function () { showGebruikers(); },
  'groepen': function () { showGroepen(); },
  'groep-detail': function (param) { showGroepDetail(param); },
  'producenten': function () { showContacten(); },
  'nieuws': function () { showNieuwsDashboard(); },
  'team': function () { showTeamOverzicht(); },
  'contactpersonen': function () { showContacten(); },
  'beschikbaarheid': function () { showVoorraad(); },
  'management-cockpit': function () { showManagementCockpit(); },
  'voorraad': function () { showVoorraad(); },
  'bestellingen': function () { showBestellingen(); },
  'contacten': function () { showContacten(); },
  'taken': function () { showTaken(); },
  'producent-detail': function (param) { showProducentDetail(param); },
  'productlijn': function (param) { showProductlijn(param); },
  'voerdraden': function (param) { showVoerdraden(param); },
  'hertelling': function (param) { const d = String(param || '').split('~'); showHertelling(d[0], d.slice(1).join('~')); },
  'producent-edit': function (param) { loadProducentEdit(param); },
  // ("Licentiemodel:
  // registratie blokkeren zonder geldige licentie + profielpagina"): elke
  // ingelogde gebruiker (geen gast) kan hier eigen accountgegevens +
  // licentiestatus bekijken en zijn eigen wachtwoord wijzigen. Zie
  // showProfiel() verderop in dit bestand en api/mijn_profiel.php.
  'profiel': function () { showProfiel(); },
};

function dispatchRoute(state) {
  if (!state || !state.key || !ROUTE_DISPATCH[state.key]) {
    showHome();
    return;
  }
  ROUTE_DISPATCH[state.key](state.param);
}

window.addEventListener('popstate', function (event) {
  navigatingViaHistory = true;
  try {
    dispatchRoute(event.state);
  } finally {
    navigatingViaHistory = false;
  }
});

// Alle "Terug"-knoppen in de app gingen
// naar een vast, per-scherm hardgecodeerd doel (meestal showHome(), soms
// iets specifieks) -- dat voelde niet als "terug", eerder als "naar een
// vaste plek springen". Omdat elke showXxx() al via setRoute() hierboven
// een eigen history-entry krijgt (pushState), is er niets extra's nodig
// om een ECHTE stap terug te doen: window.history.back() triggert de
// popstate-listener hierboven, die het vorige scherm precies zo opnieuw
// toont als waar je vandaan kwam. Alle wire('backBtn', ...)-aanroepen in
// dit bestand zijn hierop omgezet (zie het script dat dat mechanisch
// heeft gedaan) -- geen enkele meer naar een specifiek showXxx()-scherm.
function goBack() {
  window.history.back();
}

// Of een scherm
// getoond wordt hangt nu af van window.CURRENT_USER.schermen (server-side
// berekend in app.php uit de groepen van deze gebruiker, zie includes/
// groepen.php::gebruikerSchermen()) i.p.v. losse rol/is_beheerder-checks
// per knop. Dit is ook echt afgedwongen, niet alleen cosmetisch: elk
// endpoint doet dezelfde check server-side via apiRequireScherm() (zie
// includes/api_helpers.php) -- een verborgen knop hier betekent dus ook
// een 403 bij een directe aanroep, niet alleen een onzichtbare knop.
/** Mag deze widget op Home getoond worden: eigen scherm-recht, of alleen-lezen widget-recht (scanaccount). */
/** Mag deze gebruiker producten bewerken? Niet het gedeelde scanaccount (alleen kijken). */
function magProductBewerken() {
  return !(window.CURRENT_USER && window.CURRENT_USER.is_scanaccount == 1);
}

/** Locaties/kasten wijzigen: alleen beheerders; anderen zien een alleen-lezen overzicht. */
function magLocatiesBeheren() {
  return !!(window.CURRENT_USER && window.CURRENT_USER.is_beheerder);
}

/** Prijzen/waarde tonen? Niet op het gedeelde scanaccount (voegt daar in deze fase niets toe). */
function toonPrijzen() {
  return !(window.CURRENT_USER && window.CURRENT_USER.is_scanaccount == 1);
}

/** "Besteld door"-regel: op het scanaccount de pashouder, anders de ingelogde gebruiker. */
function besteldDoorHint() {
  const u = window.CURRENT_USER || {};
  return (u.is_scanaccount == 1) ? t('oeOrderedByPasHint') : tf('oeOrderedByHint', { naam: u.naam || '-' });
}

function heeftHomeWidget(schermKey) {
  return heeftScherm(schermKey)
    || !!(window.CURRENT_USER && Array.isArray(window.CURRENT_USER.homeWidgets) && window.CURRENT_USER.homeWidgets.indexOf(schermKey) !== -1);
}

/** "Naar ..."-link onder een Home-widget, alleen als de gebruiker dat scherm ook echt mag openen. */
function hwDrillLink(id, labelKey, schermKeys) {
  const keys = Array.isArray(schermKeys) ? schermKeys : [schermKeys];
  if (!keys.some(heeftScherm)) return '';
  return '<a class="mc-drill-link" id="' + id + '">' + t(labelKey) + ' →</a>';
}

function heeftScherm(schermKey) {
  return !!(window.CURRENT_USER && Array.isArray(window.CURRENT_USER.schermen) && window.CURRENT_USER.schermen.indexOf(schermKey) !== -1);
}

/** Kort hulpje voor attachHomeHandlers() hieronder: knoppen die niet in het menu staan (heeftScherm() === false) bestaan simpelweg niet in de DOM, dus altijd een null-check vóór addEventListener(). */
function wire(id, handler) {
  const el = document.getElementById(id);
  if (el) el.addEventListener('click', handler);
}

// =================================================================
// APP-SCHIL: vaste zijbalk-navigatie,
// : "Mobiel/Tablet is niet van toepassing, alles
// gebeurt vanaf een computer" -- dus een permanente desktop-zijbalk i.p.v.
// bv. een mobiele onderbalk, zodat je nooit meer eerst terug naar Home
// hoeft om naar een ander dashboard te springen. Zelfde heeftScherm()-
// gates en dezelfde show*()-functies als showHome() hieronder -- geen
// nieuwe navigatielogica, alleen een blijvend zichtbare kopie ernaast.
// #content/render*() weten niets van het bestaan van de zijbalk. Wordt
// precies één keer opgebouwd (renderSidebar(), aangeroepen onderaan dit
// bestand vóór bootstrapRoute()); de actieve link daarna wordt bijgehouden
// door setRoute() (zie updateSidebarActive() hieronder).
// =================================================================
function sidebarSectionHtml(labelKey, itemsHtml) {
  if (!itemsHtml) return '';
  return '<div class="sidebar-group"><div class="sidebar-group-label">' + t(labelKey) + '</div>' + itemsHtml + '</div>';
}

// routeKeys: spatiegescheiden lijst van routesleutels die deze knop als
// "actief" moet tonen -- meestal maar één sleutel, behalve bij de
// tabbalk-hubs (Voorraad/Vervaldatums/Bestellingen/Verbruik & Trends/
// Team & Prestaties/Producten): daar is elke onderliggende tab-route ook
// een "match" voor de ene hub-knop in de zijbalk.
function sidebarBtnHtml(id, routeKeys, label) {
  return '<button type="button" class="sidebar-link" id="' + id + '" data-route-keys="' + escapeAttr(routeKeys) + '">' + label + '</button>';
}

function updateSidebarActive(key) {
  document.querySelectorAll('.sidebar-link').forEach(function (btn) {
    const keys = (btn.getAttribute('data-route-keys') || '').split(' ');
    btn.classList.toggle('active', !!key && keys.indexOf(key) !== -1);
  });
}

function renderSidebar() {
  const nav = document.getElementById('sidebarNav');
  if (!nav) return;

  let html = sidebarBtnHtml('sbHome', 'home', '🏠 ' + t('sidebarHome'));

  let forms = '';
  if (heeftScherm('scan-verbruik')) forms += sidebarBtnHtml('sbScanVerbruik', 'scan-verbruik', t('scanUsage'));
  if (heeftScherm('scan-ontvangst')) forms += sidebarBtnHtml('sbScanOntvangst', 'scan-ontvangst', t('receiveStock'));
  if (heeftScherm('verplaatsing')) forms += sidebarBtnHtml('sbVerplaatsing', 'verplaatsing', t('transferReturns'));
  // "Handmatige Bestelling" weggehaald (v1.0.70): opende dezelfde pagina als
  // Bestellingen onder Dashboards -- bestellen gaat via de filter Te bestellen.
  if (heeftScherm('eenmalige-bestelling')) forms += sidebarBtnHtml('sbEenmaligeBestelling', 'eenmalige-bestelling', t('oneOffOrder'));
  if (heeftScherm('artikel-toevoegen')) forms += sidebarBtnHtml('sbArtikelToevoegen', 'artikel-toevoegen', t('addProduct'));
  if (heeftScherm('verval-afboeken')) forms += sidebarBtnHtml('sbVervalAfboeken', 'verval-afboeken', t('writeOffExpired'));
  html += sidebarSectionHtml('forms', forms);

  // ("diepere
  // oplossing" i.p.v. schermen alleen achter een andere tabblad
  // verplaatsen): de vijf subgroepen hierboven (actie/voorraad/verval/
  // bestellen/rapportage, samen 16 bestemmingen) zijn vervangen door 8
  // ECHTE pagina's -- elk oud scherm bestaat als databron nog steeds
  // (zie includes/voorraad_tabel.php voor de toelichting), maar de
  // navigatie ernaartoe is teruggebracht tot deze ene, platte lijst.
  let dash = '';
  if (heeftScherm('taken-beheerder') || heeftScherm('taken-laborant')) {
    dash += sidebarBtnHtml('sbTaken', 'taken taken-beheerder taken-laborant', t('tkTitle'));
  }
  if (heeftScherm('recente-transacties')) dash += sidebarBtnHtml('sbRecenteTransacties', 'recente-transacties', t('recentTransactions'));
  const voorraadSchermen = VOORRAAD_TABS.concat(VERVAL_TABS);
  if (voorraadSchermen.some(function (tab) { return heeftScherm(tab[0]); })
    || heeftScherm('verplaatsadvies') || heeftScherm('beschikbaarheid') || heeftScherm('actiecentrum')) {
    dash += sidebarBtnHtml('sbVoorraad', 'voorraad overzicht boodschappenlijst berging voorraadwaarde minmax-advies vervaldatums lot-tracking vervalfocus verplaatsadvies beschikbaarheid actiecentrum', t('stockHub'));
  }
  if (heeftScherm('verplaatsing')) dash += sidebarBtnHtml('sbBijvullen', 'bijvullen', t('bvTitle'));
  // Was orderTabsVoorGebruiker().some(...) -- die hielp
  // hier alleen om de drie oude, nu vervallen tabbladschermen
  // (bestellers/open-orders/mijn-bestellingen) na te lopen. Rechtstreeks
  // dezelfde drie scherm-keys checken, geen rolgate meer nodig (zie
  // showMijnBestellingen() hierboven).
  if (['bestellingen', 'bestellers', 'open-orders', 'mijn-bestellingen'].some(heeftScherm)) {
    dash += sidebarBtnHtml('sbBestellingen', 'bestellingen bestellers open-orders mijn-bestellingen', t('ordersHub'));
  }
  if (heeftScherm('management-cockpit')) dash += sidebarBtnHtml('sbManagementCockpit', 'management-cockpit', t('managementCockpitTitle'));
  if (PRODUCT_TABS.some(function (tab) { return heeftScherm(tab[0]); })) {
    dash += sidebarBtnHtml('sbProductHub', PRODUCT_TABS.map(function (tab) { return tab[0]; }).join(' '), t('productsHub'));
  }
  if (heeftScherm('producenten') || heeftScherm('contactpersonen')) {
    dash += sidebarBtnHtml('sbContacten', 'contacten producenten contactpersonen', t('ctTitle'));
  }
  if (heeftScherm('nieuws')) dash += sidebarBtnHtml('sbNieuws', 'nieuws', t('newsTitle'));
  // Locaties alleen bekijken (geen beheerder, bijv. het scanaccount): hier
  // i.p.v. onder Beheer, zie magLocatiesBeheren().
  if (heeftScherm('locaties') && !magLocatiesBeheren()) dash += sidebarBtnHtml('sbLocatiesLees', 'locaties', t('locations'));
  html += sidebarSectionHtml('dashboards', dash);

  const adminSchermen = ['gebruikers', 'groepen', 'stamgegevens', 'locaties', 'foutlog', 'onbekende-producten', 'audit-log']
    .filter(function (k) { return k !== 'locaties' || magLocatiesBeheren(); });
  if (adminSchermen.some(heeftScherm)) {
    // Geen 3 nieuwe samengevoegde
    // beheerpagina's (te veel risico op de onderliggende CRUD-logica in de
    // beschikbare tijd) -- wel visueel opgeknipt in 3 herkenbare groepjes
    // (Toegang/Instellingen/Datakwaliteit) i.p.v. 1 platte rij van 6 knoppen.
    let toegang = '';
    if (heeftScherm('gebruikers')) toegang += sidebarBtnHtml('sbGebruikers', 'gebruikers', t('users'));
    if (heeftScherm('groepen')) toegang += sidebarBtnHtml('sbGroepen', 'groepen', t('groepenTitle'));
    let instellingen = '';
    if (heeftScherm('stamgegevens')) instellingen += sidebarBtnHtml('sbStamgegevens', 'stamgegevens', t('masterData'));
    if (heeftScherm('locaties')) instellingen += sidebarBtnHtml('sbLocaties', 'locaties', t('locations'));
    if (heeftScherm('backups')) instellingen += sidebarBtnHtml('sbBackups', 'backups', t('bkTitel'));
    let datakwaliteit = '';
    if (heeftScherm('foutlog')) datakwaliteit += sidebarBtnHtml('sbFoutlog', 'foutlog', t('errorLog'));
    if (heeftScherm('onbekende-producten')) datakwaliteit += sidebarBtnHtml('sbOnbekendeProducten', 'onbekende-producten', t('unknownProducts'));
    if (heeftScherm('audit-log')) datakwaliteit += sidebarBtnHtml('sbAuditLog', 'audit-log', t('auditLogTitle'));
    // Scanacties corrigeren/verwijderen (laatste 7 dagen) -- zelfde scherm
    // als Recente transacties onder Dashboards, hier als tweede ingang.
    if (heeftScherm('recente-transacties')) datakwaliteit += sidebarBtnHtml('sbRecenteTransactiesDk', 'recente-transacties', t('recentTransactions'));

    html += '<div class="sidebar-group"><div class="sidebar-group-label">' + t('admin') + '</div>';
    if (toegang) html += '<div class="sidebar-subgroup-label">' + t('adminGroupAccess') + '</div>' + toegang;
    if (instellingen) html += '<div class="sidebar-subgroup-label">' + t('adminGroupSettings') + '</div>' + instellingen;
    if (datakwaliteit) html += '<div class="sidebar-subgroup-label">' + t('adminGroupDataQuality') + '</div>' + datakwaliteit;
    html += '</div>';
  }

  nav.innerHTML = html;

  wire('sbHome', showHome);
  wire('sbScanVerbruik', showScanVerbruik);
  wire('sbScanOntvangst', showScanOntvangst);
  wire('sbVerplaatsing', showVerplaatsing);
  // : linkte per ongeluk nog naar het verweesde,
  // pre-consolidatie showBestellers()-scherm (met eigen terugknop) i.p.v.
  // de huidige "Bestellingen"-hub -- ROUTE_DISPATCH['bestellers'] wijst
  // al langer naar showBestellingen(), deze knop nu ook.
  wire('sbEenmaligeBestelling', showEenmaligeBestelling);
  wire('sbArtikelToevoegen', showArtikelToevoegen);
  wire('sbVervalAfboeken', showVervalAfboeken);
  wire('sbTaken', showTaken);
  wire('sbRecenteTransacties', showRecenteTransacties);
  wire('sbRecenteTransactiesDk', showRecenteTransacties);
  wire('sbLocatiesLees', showLocatiesBeheer);
  wire('sbVoorraad', showVoorraad);
  wire('sbBijvullen', showBijvullen);
  wire('sbBestellingen', showBestellingen);
  wire('sbManagementCockpit', showManagementCockpit);
  wire('sbProductHub', showProductHub);
  wire('sbContacten', showContacten);
  wire('sbNieuws', showNieuwsDashboard);
  wire('sbGebruikers', showGebruikers);
  wire('sbGroepen', showGroepen);
  wire('sbStamgegevens', showStamgegevens);
  wire('sbLocaties', showLocatiesBeheer);
  wire('sbBackups', showBackups);
  wire('sbFoutlog', showFoutlog);
  wire('sbOnbekendeProducten', showOnbekendeProducten);
  wire('sbAuditLog', showAuditLog);
}

// Zoekveld boven de zijbalk: puur client-side tekstfilter over de al
// gerenderde knoppen (geen aparte command-palette-component) -- filtert
// zowel losse knoppen als hele groepen (incl. groepslabel) weg zodra er
// binnen die groep niets meer overblijft dat matcht.
function wireSidebarSearch() {
  const input = document.getElementById('sidebarSearchInput');
  if (!input) return;
  input.placeholder = t('sidebarSearchPlaceholder');
  input.addEventListener('keyup', function () {
    const query = this.value.toLowerCase().trim();
    document.querySelectorAll('#sidebarNav .sidebar-group').forEach(function (group) {
      let anyVisible = false;
      group.querySelectorAll('.sidebar-link').forEach(function (btn) {
        const match = !query || btn.textContent.toLowerCase().includes(query);
        btn.style.display = match ? '' : 'none';
        if (match) anyVisible = true;
      });
      group.style.display = anyVisible ? '' : 'none';
    });
    const home = document.getElementById('sbHome');
    if (home) home.style.display = (!query || home.textContent.toLowerCase().includes(query)) ? '' : 'none';
  });
}

function showHome() {
  setRoute('home');
  currentPage = 'home';
  // v1.0.81: welkomstbalk met snelknoppen, vier kerncijfers voor vandaag
  // (api/home_kpis.php) en daaronder de kaarten (laadHomeWidgets()). Wat
  // actie vraagt staat bovenaan, informatie daaronder.
  let html = homeHeroHtml() + '<div id="homeKpis"></div><div id="homeWidgets"></div>';
  document.getElementById('content').innerHTML = html;
  document.querySelectorAll('.home-snelknop').forEach(function (b) {
    b.addEventListener('click', function () {
      const doel = { verbruik: showScanVerbruik, ontvangst: showScanOntvangst, bijvullen: showBijvullen, zoeken: showProductSearch }[this.getAttribute('data-doel')];
      if (doel) doel();
    });
  });
  laadHomeKpis();
  attachHomeHandlers();
  laadHomeWidgets();
}

function homeHeroHtml() {
  const u = window.CURRENT_USER || {};
  const uur = new Date().getHours();
  const groet = uur < 12 ? t('hmGoedemorgen') : (uur < 18 ? t('hmGoedemiddag') : t('hmGoedenavond'));
  const voornaam = u.is_scanaccount == 1 ? '' : String(u.naam || '').split(' ')[0];
  let datum = new Date().toLocaleDateString(CURRENT_LANG === 'en' ? 'en-GB' : 'nl-NL', { weekday: 'long', day: 'numeric', month: 'long' });
  datum = datum.charAt(0).toUpperCase() + datum.slice(1);
  const knoppen = [];
  if (heeftScherm('scan-verbruik')) knoppen.push(['verbruik', '✅', t('scanUsage')]);
  if (heeftScherm('scan-ontvangst')) knoppen.push(['ontvangst', '📦', t('receiveStock')]);
  if (heeftScherm('verplaatsing')) knoppen.push(['bijvullen', '🔄', t('bvTitle')]);
  if (heeftScherm('product-search')) knoppen.push(['zoeken', '🔍', t('searchProducts')]);
  return '<div class="home-hero"><div class="home-hero-kop"><h2>' + escapeHtml(groet + (voornaam ? ', ' + voornaam : '')) + '</h2>'
    + '<span class="home-hero-datum">' + escapeHtml(datum) + '</span></div>'
    + (knoppen.length ? '<div class="home-snelknoppen">' + knoppen.map(function (k) {
      return '<button type="button" class="home-snelknop" data-doel="' + k[0] + '"><span class="home-snelknop-icoon">' + k[1] + '</span>' + escapeHtml(String(k[2]).replace(/^[^\wÀ-ž]+\s*/, '')) + '</button>';
    }).join('') + '</div>' : '') + '</div>';
}

function laadHomeKpis() {
  fetch('api/home_kpis.php', { credentials: 'same-origin' })
    .then(function (r) { return r.json(); })
    .then(function (k) {
      const el = document.getElementById('homeKpis');
      if (!el || !k || k.error) return;
      const tegels = [];
      if (heeftScherm('verplaatsing')) tegels.push(['bijvullen', '🔄', t('hmKpiBijvullen'), k.bijvullen, t('hmKpiBijvullenSub'), k.bijvullen ? '#667eea' : '#059669']);
      if (['bestellingen', 'bestellers', 'open-orders'].some(heeftScherm)) tegels.push(['bestellen', '🛒', t('hmKpiBestellen'), k.bestellen, t('hmKpiBestellenSub'), k.bestellen ? '#e8913a' : '#059669']);
      if (heeftHomeWidget('vervalfocus')) tegels.push(['vervalt', '⏳', t('hmKpiVervalt'), k.vervalt, tf('hmKpiVervaltSub', { n: k.verlopen }), k.verlopen ? '#d93b3b' : (k.vervalt ? '#e8730c' : '#059669')]);
      if (heeftScherm('taken-laborant') || heeftScherm('taken-beheerder')) tegels.push(['taken', '✔️', t('hmKpiTaken'), '…', t('hmKpiTakenSub'), '#667eea']);
      if (!tegels.length) return;
      el.innerHTML = '<div class="home-kpis">' + tegels.map(function (g) {
        return '<button type="button" class="home-kpi" data-doel="' + g[0] + '"><span class="home-kpi-icoon">' + g[1] + '</span><span class="home-kpi-label">' + escapeHtml(g[2]) + '</span>'
          + '<span class="home-kpi-waarde" style="color:' + g[5] + '" id="homeKpi_' + g[0] + '">' + g[3] + '</span><span class="home-kpi-sub">' + escapeHtml(g[4]) + '</span></button>';
      }).join('') + '</div>';
      el.querySelectorAll('.home-kpi').forEach(function (b) {
        b.addEventListener('click', function () {
          const d = this.getAttribute('data-doel');
          if (d === 'bijvullen') showBijvullen();
          else if (d === 'bestellen') showBestellingen('teBestellen');
          else if (d === 'vervalt') showVervalFocus();
          else if (d === 'taken') showTaken();
        });
      });
      if (homeTakenTotaal !== null) zetHomeTakenKpi(homeTakenTotaal);
    })
    .catch(function () {});
}

// Het takenaantal komt uit de Taken-kaart (laadHomeWidgets()), die
// mogelijk eerder of later klaar is dan de kerncijfers.
let homeTakenTotaal = null;
function zetHomeTakenKpi(n) {
  homeTakenTotaal = n;
  const el = document.getElementById('homeKpi_taken');
  if (el) { el.textContent = n; el.style.color = n ? '#667eea' : '#059669'; }
}

/**
 * Home toont voortaan vier
 * samengestelde widgets i.p.v. alleen een kaal menu -- status van eigen
 * eenmalige bestellingen, Nieuws-samenvatting, PICC-rotatie ("wie is aan de
 * beurt") en Top 10 Scanners. Zelfde compositie-aanpak als het Management
 * Cockpit hierboven: uitsluitend bestaande (of, voor de rotatie, één nieuw
 * maar puur leeswerk componerend) endpoints combineren, geen nieuwe
 * bedrijfslogica. Elke widget is optioneel: ontbreekt het onderliggende
 * scherm-recht, dan wordt die widget gewoon overgeslagen (en toont Home,
 * net als voorheen, alsnog gewoon het menu).
 *
 * Vier StocuroRun-aanroepen worden hier bewust PARALLEL afgevuurd (niet in
 * elkaar geschoven) -- dat is veilig: callApi() sluit de success/failure-
 * handler per aanroep in een eigen closure (zie createScriptRunProxy()
 * hierboven), dus de aanroepen kunnen elkaar niet overschrijven. Dezelfde
 * aanpak wordt hierboven al gebruikt voor de twee taken-badge-aanroepen.
 */
function laadHomeWidgets() {
  const magNieuws = heeftHomeWidget('nieuws');
  // Top 10 Scanners mag ook via het alleen-lezen widget-recht; de PICC-
  // rotatie ("wie is aan de beurt") alleen met het volledige scherm-recht.
  const magLeaderboard = heeftHomeWidget('leaderboard');
  const magPicc = heeftScherm('leaderboard');
  // Openstaande bestellingen (alle open orders) -- alleen via het widget-
  // recht (scanaccount); gewone gebruikers houden "Mijn Bestellingen".
  const magOpenBestellingen = !!(window.CURRENT_USER && Array.isArray(window.CURRENT_USER.homeWidgets)
    && window.CURRENT_USER.homeWidgets.indexOf('open-orders') !== -1);
  // Niet langer beperkt tot rol specialist/laborant, zie de
  // toelichting bij showHome() hierboven.
  const magMijnBestellingen = heeftScherm('mijn-bestellingen');
  // ("taken widget toevoegen"): vervangt
  // de losse, puur cosmetische takenBadge-telling die hier stond -- dat
  // richtte zich op een 'takenBadge'-element dat allang niet meer bestaat
  // (dode code sinds de zijbalk-migratie), dus de twee getTaken*()-
  // aanroepen leverden nooit zichtbaar resultaat op. Nu tellen dezelfde
  // twee aanroepen mee als vijfde widget, met echte inhoud i.p.v. een
  // badge die nergens meer aan hing.
  const magTakenBeheerder = heeftScherm('taken-beheerder');
  const magTakenLaborant = heeftScherm('taken-laborant');
  // ("materiaal wat over datum dreigt te
  // gaan" + "verplaats advies"): zelfde hergebruik-aanpak als de andere
  // widgets hierboven -- geen nieuwe endpoints, gewoon de bestaande
  // getVervaldatumFocus()/getVerplaatsAdviesOverzicht() (die ook de
  // volledige Vervaldatums&Lotbeheer- resp. Verplaatsadvies-pagina's voeden)
  // hier nogmaals aanroepen voor een compacte Home-samenvatting.
  const magVervalfocus = heeftHomeWidget('vervalfocus');
  const magVerplaatsadvies = heeftHomeWidget('verplaatsadvies');
  // ("Home: sectie
  // met gebruikers/licentie-informatie"): dit hergebruikt gewoon de
  // bestaande api/gebruikers.php GET (beheerder-only, apiRequireBeheerder())
  // -- geen nieuw endpoint, exact dezelfde "alleen bestaande endpoints
  // componeren"-aanpak als alle andere Home-widgets. Daarom hier gegate op
  // window.CURRENT_USER.is_beheerder (net als de rest van de app dat
  // vinkje gebruikt) i.p.v. heeftScherm(), want dat scherm-recht bestaat
  // niet los van het is_beheerder-vinkje (zie includes/auth.php::
  // requireBeheerder()).
  const magGebruikersLicentie = !!(window.CURRENT_USER && window.CURRENT_USER.is_beheerder);
  if (!magNieuws && !magLeaderboard && !magMijnBestellingen && !magTakenBeheerder && !magTakenLaborant
    && !magVervalfocus && !magVerplaatsadvies && !magGebruikersLicentie && !magOpenBestellingen) return;

  let bestellingenData = null, eigenOrdersData = null, nieuwsData = null, leaderboardData = null, piccData = null;
  let takenBeheerderData = null, takenLaborantData = null;
  let vervalfocusData = null, verplaatsadviesData = null;
  let gebruikersLicentieData = null;
  let openBestellingenData = null;
  // MagMijnBestellingen telt nu voor 2 (twee bronnen -- zie
  // toelichting bij de twee aanroepen hieronder).
  let nogTeLaden = (magMijnBestellingen ? 2 : 0) + (magNieuws ? 1 : 0) + (magLeaderboard ? 1 : 0) + (magPicc ? 1 : 0)
    + (magOpenBestellingen ? 1 : 0)
    + (magTakenBeheerder ? 1 : 0) + (magTakenLaborant ? 1 : 0)
    + (magVervalfocus ? 1 : 0) + (magVerplaatsadvies ? 1 : 0)
    + (magGebruikersLicentie ? 1 : 0);

  function klaarAlsAlles() {
    if (nogTeLaden > 0) return;
    renderHomeWidgets(magMijnBestellingen, bestellingenData, eigenOrdersData, magNieuws, nieuwsData, magLeaderboard, leaderboardData, piccData,
      magTakenBeheerder, takenBeheerderData, magTakenLaborant, takenLaborantData,
      magVervalfocus, vervalfocusData, magVerplaatsadvies, verplaatsadviesData,
      magGebruikersLicentie, gebruikersLicentieData, magPicc, magOpenBestellingen, openBestellingenData);
  }
  if (magMijnBestellingen) {
    // ("ik zie niet op het homescherm al
    // mijn bestellingen terug"): deze widget riep tot nu toe ALLEEN
    // getEigenEenmaligeBestellingen() aan -- reguliere voorraad-orders
    // (waar de ingelogde gebruiker ook gewoon besteller van kan zijn)
    // kwamen daar nooit in mee. Twee aparte, parallelle aanroepen (zelfde
    // veilige patroon als de rest van deze functie), samengevoegd in
    // renderHomeWidgets() hieronder.
    StocuroRun.withSuccessHandler(function (data) { bestellingenData = data; nogTeLaden--; klaarAlsAlles(); })
      .withFailureHandler(function () { nogTeLaden--; klaarAlsAlles(); }).getEigenEenmaligeBestellingen(1);
    StocuroRun.withSuccessHandler(function (data) { eigenOrdersData = data; nogTeLaden--; klaarAlsAlles(); })
      .withFailureHandler(function () { nogTeLaden--; klaarAlsAlles(); }).getEigenOpenOrders(1);
  }
  if (magNieuws) {
    StocuroRun.withSuccessHandler(function (data) { nieuwsData = data; nogTeLaden--; klaarAlsAlles(); })
      .withFailureHandler(function () { nogTeLaden--; klaarAlsAlles(); }).getNieuwsDashboard();
  }
  if (magLeaderboard) {
    StocuroRun.withSuccessHandler(function (data) { leaderboardData = data; nogTeLaden--; klaarAlsAlles(); })
      .withFailureHandler(function () { nogTeLaden--; klaarAlsAlles(); }).getLeaderboardData('maand', '');
  }
  if (magPicc) {
    StocuroRun.withSuccessHandler(function (data) { piccData = data; nogTeLaden--; klaarAlsAlles(); })
      .withFailureHandler(function () { nogTeLaden--; klaarAlsAlles(); }).getPiccRotatie('picc_rotatie');
  }
  if (magOpenBestellingen) {
    StocuroRun.withSuccessHandler(function (data) { openBestellingenData = data; nogTeLaden--; klaarAlsAlles(); })
      .withFailureHandler(function () { nogTeLaden--; klaarAlsAlles(); }).getOpenOrders();
  }
  if (magTakenBeheerder) {
    StocuroRun.withSuccessHandler(function (data) { takenBeheerderData = data; nogTeLaden--; klaarAlsAlles(); })
      .withFailureHandler(function () { nogTeLaden--; klaarAlsAlles(); }).getTakenBeheerder();
  }
  if (magTakenLaborant) {
    StocuroRun.withSuccessHandler(function (data) { takenLaborantData = data; nogTeLaden--; klaarAlsAlles(); })
      .withFailureHandler(function () { nogTeLaden--; klaarAlsAlles(); }).getTakenLaborant();
  }
  if (magVervalfocus) {
    StocuroRun.withSuccessHandler(function (data) { vervalfocusData = data; nogTeLaden--; klaarAlsAlles(); })
      .withFailureHandler(function () { nogTeLaden--; klaarAlsAlles(); }).getVervaldatumFocus();
  }
  if (magVerplaatsadvies) {
    StocuroRun.withSuccessHandler(function (data) { verplaatsadviesData = data; nogTeLaden--; klaarAlsAlles(); })
      .withFailureHandler(function () { nogTeLaden--; klaarAlsAlles(); }).getVerplaatsAdviesOverzicht();
  }
  if (magGebruikersLicentie) {
    // Api/gebruikers.php is GEEN
    // StocuroRun-methode (zie showGebruikers() verderop -- dat scherm haalt
    // 'm ook al rechtstreeks op via fetch()), dus hier hetzelfde patroon
    // i.p.v. via de StocuroRun-proxy.
    fetch('api/gebruikers.php', { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (data) { gebruikersLicentieData = data; nogTeLaden--; klaarAlsAlles(); })
      .catch(function () { nogTeLaden--; klaarAlsAlles(); });
  }
}

// Kaart op het startscherm (v1.0.81): titel met teller, inhoud, link.
function hwKaart(titel, teller, inhoud, drill, breed) {
  return '<div class="home-widget-card' + (breed ? ' home-widget-card-wide' : '') + '"><div class="home-widget-title">' + titel
    + (teller !== null && teller !== undefined && teller !== '' ? '<span class="hw-teller">' + teller + '</span>' : '') + '</div>'
    + inhoud + (drill || '') + '</div>';
}
function hwLeeg(tekst) { return '<p class="hw-leeg">✓ ' + escapeHtml(tekst) + '</p>'; }
function hwRij(ean, naam, sub, rechts) {
  return '<div class="hw-rij">' + (ean ? '<span class="list-thumb-placeholder hw-foto" data-ean="' + escapeAttr(ean) + '">' + escapeHtml((naam || '?').trim().charAt(0).toUpperCase()) + '</span>' : '<span class="hw-rij-punt">•</span>')
    + '<div class="hw-rij-info"><div class="hw-rij-naam">' + escapeHtml(naam || '-') + '</div>' + (sub ? '<div class="hw-rij-sub">' + escapeHtml(sub) + '</div>' : '') + '</div>'
    + '<div class="hw-rij-rechts">' + (rechts || '') + '</div></div>';
}
// Productfoto's in placeholders met data-ean invullen (zelfde cache als de lijsten).
function vulFotoPlekken(container, selector) {
  const plekken = Array.from(container.querySelectorAll(selector));
  const zet = function () {
    plekken.forEach(function (p) {
      const f = lijstFotoCache[p.getAttribute('data-ean')];
      if (f) { const img = document.createElement('img'); img.className = 'list-thumb'; img.alt = ''; img.src = f; p.replaceWith(img); }
    });
  };
  const ontbrekend = Array.from(new Set(plekken.map(function (p) { return p.getAttribute('data-ean'); }))).filter(function (e) { return !(e in lijstFotoCache); });
  if (!ontbrekend.length) { zet(); return; }
  apiPost('api/product_fotos.php', { eans: ontbrekend }, function (fotos) {
    ontbrekend.forEach(function (e) { lijstFotoCache[e] = (fotos && fotos[e]) || null; });
    zet();
  }, function () {});
}

function renderHomeWidgets(magMijnBestellingen, bestellingen, eigenOrders, magNieuws, nieuws, magLeaderboard, leaderboard, piccRotaties,
  magTakenBeheerder, takenBeheerder, magTakenLaborant, takenLaborant,
  magVervalfocus, vervalfocus, magVerplaatsadvies, verplaatsadvies,
  magGebruikersLicentie, gebruikersLicentie, magPicc, magOpenBestellingen, openBestellingen) {
  const container = document.getElementById('homeWidgets');
  if (!container) return; // van pagina gewisseld terwijl dit nog laadde
  const kaarten = [];
  const fout = '<p class="empty">' + t('hwLoadError') + '</p>';

  // ---------- Actie: vervalrisico (breed) ----------
  if (magVervalfocus) {
    let inhoud;
    const items = vervalfocus ? (vervalfocus.items || []) : null;
    if (!items) inhoud = fout;
    else if (!items.length) inhoud = hwLeeg(t('hwVervalfocusEmpty'));
    else {
      inhoud = '<p class="form-hint">' + (toonPrijzen()
        ? tf('hwVervalfocusSummary', { n: vervalfocus.tiles.aantalVerlopen, waarde: vervalfocus.tiles.verlopen.toFixed(2) })
        : tf('hwVervalfocusSummaryAantal', { n: vervalfocus.tiles.aantalVerlopen })) + '</p><div class="hw-lijst hw-lijst-twee">';
      items.slice(0, 8).forEach(function (it) {
        const d = it.daysLeft;
        const badge = d < 0 ? '<span class="badge badge-leeg">' + escapeHtml(tf('rpDagenGeleden', { n: -d })) + '</span>'
          : '<span class="badge ' + (d <= 30 ? 'badge-laag' : 'badge-monitoren') + '">' + escapeHtml(tf('hmNogDagen', { n: d })) + '</span>';
        inhoud += hwRij(it.ean, it.product, [it.lot ? t('colLot') + ' ' + it.lot : '', it.locatie, tf('hmStuk', { n: it.huidig }), it.vervaldatum].filter(Boolean).join(' · '), badge);
      });
      inhoud += '</div>' + (items.length > 8 ? '<p class="form-hint">' + tf('hwEnMeer', { n: items.length - 8 }) + '</p>' : '');
    }
    kaarten.push(hwKaart(t('hwVervalfocusTitle'), items ? items.length : null, inhoud, hwDrillLink('hwNaarVervalfocus', 'hwNaarVervalfocus', 'vervalfocus'), true));
  }

  // ---------- Actie: verplaatsadvies ----------
  if (magVerplaatsadvies) {
    let inhoud;
    if (!verplaatsadvies) inhoud = fout;
    else if (!verplaatsadvies.length) inhoud = hwLeeg(t('hwVerplaatsadviesEmpty'));
    else {
      inhoud = '<div class="hw-lijst">';
      verplaatsadvies.slice(0, 5).forEach(function (r) {
        const naar = r.aanbevolenLocatie ? ' → ' + r.aanbevolenLocatie : '';
        inhoud += hwRij(r.ean, r.product, [r.lot ? t('colLot') + ' ' + r.lot : '', r.huidigeLocatie + naar].filter(Boolean).join(' · '),
          '<span class="badge badge-laag">' + escapeHtml(tf('hmNogDagen', { n: r.daysLeft })) + '</span>');
      });
      inhoud += '</div>' + (verplaatsadvies.length > 5 ? '<p class="form-hint">' + tf('hwEnMeer', { n: verplaatsadvies.length - 5 }) + '</p>' : '');
    }
    kaarten.push(hwKaart(t('hwVerplaatsadviesTitle'), verplaatsadvies ? verplaatsadvies.length : null, inhoud, hwDrillLink('hwNaarVerplaatsadvies', 'hwNaarVerplaatsadvies', 'verplaatsadvies')));
  }

  // ---------- Actie: taken ----------
  if (magTakenBeheerder || magTakenLaborant) {
    let inhoud, totaal = 0;
    if (!takenBeheerder && !takenLaborant) inhoud = fout;
    else {
      const regels = [];
      // telt: false = wel tonen, niet meetellen in het takengetal (onvolledige
      // productgegevens horen bij Datakwaliteit, niet bij de taken van vandaag).
      const plus = function (n, tekst, icoon, telt) { if (n > 0) { if (telt !== false) totaal += n; regels.push([icoon, tekst, n, telt !== false]); } };
      if (takenLaborant) {
        plus(takenLaborant.steekproefOpen || 0, t('hmTaakSteekproef'), '🔍');
        plus(takenLaborant.vervallen.length, t('hmTaakVervallen'), '⛔');
      }
      if (takenBeheerder) {
        plus(takenBeheerder.onbekendeScans.length, t('hmTaakOnbekend'), '❓');
        plus(takenBeheerder.onvolledigeProducten.length, t('hmTaakOnvolledig'), '📝', false);
        plus(takenBeheerder.ontbrekendeBatch.length, t('hmTaakBatch'), '🏷️');
      }
      inhoud = regels.length ? '<div class="hw-taken">' + regels.map(function (r) {
        return '<div class="hw-taak' + (r[3] ? '' : ' hw-taak-info') + '"><span>' + r[0] + '</span><span class="hw-taak-tekst">' + escapeHtml(r[1]) + '</span><strong>' + r[2] + '</strong></div>';
      }).join('') + '</div>' : hwLeeg(t('hwGeenTaken'));
      zetHomeTakenKpi(totaal);
    }
    kaarten.push(hwKaart(t('hwTakenTitle'), totaal || null, inhoud, hwDrillLink('hwNaarTaken', 'hwNaarTaken', ['taken-laborant', 'taken-beheerder'])));
  }

  // ---------- Mijn bestellingen / open bestellingen ----------
  if (magMijnBestellingen) {
    let inhoud;
    const openEenmalig = (bestellingen || []).filter(function (b) { return ['Gebruikt', 'Retourneren', 'Op voorraad'].indexOf(b.status) === -1; })
      .map(function (b) { return { naam: b.artikelomschrijving, status: b.status, ean: null }; });
    const openOrders = (eigenOrders || []).map(function (o) { return { naam: o.naam, status: o.status, ean: o.ean }; });
    const open = openEenmalig.concat(openOrders);
    if (!bestellingen && !eigenOrders) inhoud = fout;
    else if (!open.length) inhoud = hwLeeg(t('hwGeenOpenBestellingen'));
    else {
      inhoud = '<div class="hw-lijst">' + open.slice(0, 5).map(function (b) { return hwRij(b.ean, b.naam, '', statusBadgeHtml(b.status)); }).join('') + '</div>'
        + (open.length > 5 ? '<p class="form-hint">' + tf('hwEnMeer', { n: open.length - 5 }) + '</p>' : '');
    }
    kaarten.push(hwKaart(t('hwMijnBestellingen'), open.length || null, inhoud, '<a class="mc-drill-link" id="hwNaarMijnBestellingen">' + t('hwNaarMijnBestellingen') + ' →</a>'));
  }
  if (magOpenBestellingen) {
    let inhoud;
    if (!openBestellingen) inhoud = fout;
    else if (!openBestellingen.length) inhoud = hwLeeg(t('hwGeenOpenBestellingen'));
    else {
      inhoud = '<div class="hw-lijst">' + openBestellingen.slice(0, 6).map(function (o) { return hwRij(o.ean, o.naam, tf('hmNogTeOntvangen', { n: o.nog }), statusBadgeHtml(o.status)); }).join('') + '</div>'
        + (openBestellingen.length > 6 ? '<p class="form-hint">' + tf('hwEnMeer', { n: openBestellingen.length - 6 }) + '</p>' : '');
    }
    kaarten.push(hwKaart(t('hwOpenBestellingen'), openBestellingen ? openBestellingen.length : null, inhoud, hwDrillLink('hwNaarOpenBestellingen', 'hwNaarOpenBestellingen', ['open-orders', 'bestellingen'])));
  }

  // ---------- Team ----------
  if (magLeaderboard) {
    const scans = (leaderboard && leaderboard.scans) || [];
    const medailles = ['🥇', '🥈', '🥉'];
    const inhoud = scans.length
      ? trendBalkenHtml(scans.slice(0, 10).map(function (r, i) { return { label: (medailles[i] || (i + 1) + '.') + ' ' + escapeHtml(r.naam), waarde: r.aantal, weergave: rpGetal(r.aantal) }; }), scans[0].aantal)
      : hwLeeg(t('lbNoScans'));
    kaarten.push(hwKaart(t('hwTopScanners'), null, inhoud, hwDrillLink('hwNaarLeaderboardScanners', 'hwNaarLeaderboard', 'leaderboard')));
  }
  if (magPicc) {
    kaarten.push(hwKaart(t('hwPiccTitle'), null, piccRotaties ? piccRotatieHtml(piccRotaties) : fout, '<a class="mc-drill-link" id="hwNaarLeaderboardPicc">' + t('hwNaarLeaderboard') + ' →</a>'));
  }

  // ---------- Informatie ----------
  if (magNieuws) {
    let inhoud;
    if (!nieuws) inhoud = fout;
    else {
      const vervangers = nieuws.vervangers || [];
      inhoud = vervangers.length
        ? '<div class="hw-lijst">' + vervangers.slice(0, 4).map(function (v) { return hwRij(v.ean, v.naam, tf('hmVervangenDoor', { naam: v.vervangerNaam }), ''); }).join('') + '</div>'
        : hwLeeg(t('hmGeenVervangers'));
    }
    kaarten.push(hwKaart(t('hwNieuws'), null, inhoud, hwDrillLink('hwNaarNieuws', 'hwNaarNieuws', 'nieuws')));
  }
  if (magGebruikersLicentie) {
    let inhoud;
    if (!Array.isArray(gebruikersLicentie)) inhoud = fout;
    else {
      const gl = gebruikersLicentie.filter(function (u) { return u.is_scanaccount != 1; });
      const geldig = gl.filter(function (u) { return u.licentieStatus && u.licentieStatus.ok; }).length;
      const geblokkeerd = gl.length - geldig;
      const anomalie = (gl[0] && gl[0].licentieAnomalieAantal) || 0;
      inhoud = '<div class="hw-mini-cijfers"><div><strong>' + gl.length + '</strong><span>' + t('rpGebruikers') + '</span></div>'
        + '<div><strong style="color:#059669">' + geldig + '</strong><span>' + t('rpLicentieGeldig') + '</span></div>'
        + '<div><strong style="color:' + (geblokkeerd ? '#d93b3b' : '#999') + '">' + geblokkeerd + '</strong><span>' + t('rpLicentieGeblokkeerd') + '</span></div></div>'
        + (anomalie > 1 ? '<p class="empty" style="color:#b00020;">' + tf('guLicentieAnomalie', { aantal: anomalie }) + '</p>' : '');
    }
    kaarten.push(hwKaart(t('hwGebruikersLicentieTitle'), null, inhoud, '<a class="mc-drill-link" id="hwNaarGebruikers">' + t('hwNaarGebruikers') + ' →</a>'));
  }
  if (magNieuws) {
    let inhoud;
    const nieuwste = nieuws ? (nieuws.nieuwsteProducten || []) : null;
    if (!nieuwste) inhoud = fout;
    else if (!nieuwste.length) inhoud = hwLeeg(t('hwNieuweProductenEmpty'));
    else {
      inhoud = '<div class="home-product-grid">' + nieuwste.slice(0, 8).map(function (p) {
        return '<div class="home-product-tile" data-ean="' + escapeAttr(p.ean) + '">'
          + (p.foto ? '<img class="home-product-photo" src="' + escapeAttr(p.foto) + '" alt="">'
            : '<div class="home-product-placeholder">' + escapeHtml((p.naam || '?').trim().charAt(0).toUpperCase() || '?') + '</div>')
          + '<div class="home-product-naam">' + escapeHtml(p.naam) + '</div></div>';
      }).join('') + '</div>';
    }
    kaarten.push(hwKaart(t('hwNieuweProductenTitle'), null, inhoud, hwDrillLink('hwNaarNieuweProducten', 'hwNaarNieuws', 'nieuws'), true));
  }

  container.innerHTML = '<div class="home-widgets">' + kaarten.join('') + '</div>';
  vulFotoPlekken(container, '.hw-foto');

  wire('hwNaarMijnBestellingen', showMijnBestellingen);
  wire('hwNaarNieuws', showNieuwsDashboard);
  wire('hwNaarNieuweProducten', showNieuwsDashboard);
  if (heeftScherm('product-search')) {
    container.querySelectorAll('.home-product-tile').forEach(function (tile) {
      tile.addEventListener('click', function () { showProductDetail(this.getAttribute('data-ean')); });
    });
  } else {
    container.querySelectorAll('.home-product-tile').forEach(function (tile) { tile.style.cursor = 'default'; });
  }
  wire('hwNaarOpenBestellingen', function () { showBestellingen(); });
  wire('hwNaarLeaderboardPicc', showLeaderboard);
  wire('hwNaarLeaderboardScanners', showLeaderboard);
  wire('hwNaarTaken', showTaken);
  wire('hwNaarGebruikers', showGebruikers);
  wire('hwNaarVervalfocus', showVervalFocus);
  wire('hwNaarVerplaatsadvies', showVerplaatsAdvies);
}

// Home rendert zelf geen Forms- of
// Beheer-knoppen meer (zie showHome() hierboven) -- alleen renderSidebar()
// (altijd zichtbaar in de linker zijbalk) wiert die knoppen nog, dus deze
// functie heeft nu niets meer te doen. Bewust behouden als lege, no-op
// functie i.p.v. overal de aanroep in showHome() weg te halen: als hier
// ooit weer home-specifieke knoppen bijkomen, is dit meteen de juiste plek.
function attachHomeHandlers() {
}

// -----------------------------------------------------------------
// "Mijn Bestellingen" stond hier lange tijd als eigen, uitgeklede
// pagina (met een eigen terugknop) die alleen de eigen eenmalige
// bestellingen van een
// specialist/laborant-account toonde. Dat was op twee manieren mis: (1)
// hij had, net als showOpenOrders()/showBestellers() hieronder, al geen
// eigen plek meer in ROUTE_DISPATCH (die wijst 'mijn-bestellingen' al
// naar showBestellingen()) -- dit was dode code die alleen nog bereikbaar
// was via een paar losse knoppen; (2) "eigen" betekende specialist = mijn
// naam (voor wie de aanvraag is), niet besteller = mijn naam (wie hem
// heeft geplaatst) -- dat laatste is wat bedoeld wordt met "altijd
// bestellingen van de ingelogde gebruiker zien". showBestellingen() kent
// al een 'mijn'-filterchip (zie BESTELLINGEN_FILTERS) die nu op besteller
// matcht (zie bestellingenNormaliseer()) en voor ELKE ingelogde gebruiker
// werkt, niet alleen specialist/laborant -- dus is er geen aparte pagina
// meer nodig, alleen deze pagina met dat filter alvast aan.
function showMijnBestellingen() {
  showBestellingen('mijn');
}

// Dashboard-consolidatie: de vijf
// afzonderlijke voorraadschermen (Overzicht, Bijvullen, Berging,
// Voorraadwaarde, Min/Max Advies) delen nu één menu-ingang ("Voorraad")
// met een tabbalk erboven, i.p.v. vijf losse menuknoppen -- minder
// dashboards, maar elk scherm behoudt zijn eigen bestaande data/filters
// (die blijven dus gewoon werken zoals ze deden). Rechten blijven
// ongewijzigd: heeftScherm() bepaalt per tab of hij getoond wordt, met
// dezelfde scherm-ids als voorheen (de groepenmatrix hoeft niet aangepast).
// Bugfix: "#boodschappenlijst vanuit Rapportage geeft verkeerde
// informatie, het is nu leeg terwijl de informatie/inhoud van
// #bijvullen moet worden getoond". Dit tabblad heette al "Bijvullen"
// (refillList) en wees toen naar de statische
// bijvul-lijst hieronder (showBoodschappenlijst()/getBoodschappenData()).
// Later kreeg het een HELEMAAL NIEUW, apart "Bijvullen"-dashboard
// (showBijvullen(), eigen sidebar-knop, route #bijvullen) met dezelfde
// naam maar een echte scan-to-transfer-actie erbij en een robuustere
// tekortenfilter (moetBijgevuld i.p.v. alleen magBijvullen) -- zonder dat
// dit tabblad werd bijgewerkt. Twee dingen heetten dus allebei "Bijvullen"
// terwijl alleen het sidebar-dashboard nog daadwerkelijk werkte. Dit
// tabblad wijst nu naar diezelfde showBijvullen(), zodat er nog maar één
// "Bijvullen" is en die overal dezelfde (werkende) inhoud toont. De oude
// showBoodschappenlijst()/renderBoodschappenlijst()/getBoodschappenData()
// blijven ongebruikt in de codebase staan (geen andere aanroepers meer)
// i.p.v. verwijderd, voor het geval hier ooit nog los naar teruggegrepen
// wordt.
const VOORRAAD_TABS = [
  ['overzicht', 'overview', showOverzicht],
  ['boodschappenlijst', 'refillList', showBijvullen],
  ['berging', 'storage', showBerging],
  ['voorraadwaarde', 'stockValue', showVoorraadwaarde],
  ['minmax-advies', 'minmaxAdvies', showMinMaxAdvies],
];

// Het 'boodschappenlijst'-tabblad wijst nu naar
// showBijvullen(), waarvan het scanformulier backend-side ook de
// 'verplaatsing'-rechten vereist (apiRequireScherm('verplaatsing') in
// api/verplaatsing.php) -- een groep met alleen 'boodschappenlijst' aan
// (en 'verplaatsing' uit) in de Groepen-matrix zou het tabblad anders wel
// zien maar bij het opslaan van een scan een rechten-foutmelding krijgen.
// Vandaar deze uitzondering i.p.v. gewoon heeftScherm(tab[0]).
function voorraadTabZichtbaar(schermId) {
  // Logistiek bestelt zelf voor Automatisch-producten (migratie 048): geen Berging-bestellijst.
  if (schermId === 'berging' && window.CURRENT_USER && window.CURRENT_USER.logistiekMagazijn) return false;
  if (schermId === 'boodschappenlijst') return heeftScherm('boodschappenlijst') && heeftScherm('verplaatsing');
  return heeftScherm(schermId);
}

function voorraadTabsHtml(actief) {
  const zichtbaar = VOORRAAD_TABS.filter(function (tab) { return voorraadTabZichtbaar(tab[0]); });
  if (zichtbaar.length <= 1) return '';
  let html = '<div style="margin: 0.5rem 0 1rem;">';
  zichtbaar.forEach(function (tab) {
    html += '<button class="hub-tab-btn' + (tab[0] === actief ? ' active' : '') + '" data-voorraad-tab="' + tab[0] + '">' + t(tab[1]) + '</button>';
  });
  html += '</div>';
  return html;
}

function wireVoorraadTabs() {
  document.querySelectorAll('[data-voorraad-tab]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      const id = this.getAttribute('data-voorraad-tab');
      const target = VOORRAAD_TABS.find(function (tab) { return tab[0] === id; });
      if (target) target[2]();
    });
  });
}

// Ingang vanuit het hoofdmenu: opent de eerste tab waar de ingelogde
// gebruiker rechten toe heeft (meestal Overzicht).
function showVoorraadHub() {
  const eerste = VOORRAAD_TABS.find(function (tab) { return voorraadTabZichtbaar(tab[0]); });
  if (eerste) eerste[2]();
}

function showOverzicht() {
  setRoute('overzicht');
  currentPage = 'overzicht';
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  StocuroRun.withSuccessHandler(renderOverzicht).getOverzichtData();
}

/**
 * Eén tabellenset voor het Overview-scherm, met een optioneel client-side
 * filter op "geen voorraad" -- vervangt het losse Stock on Hand-scherm
 * (dat identieke kolommen toonde, alleen met huidig<=0 weggelaten). Geen
 * extra server-aanroep nodig: getOverzichtData() bevat alles al, dit
 * filtert alleen wat er getoond wordt.
 */
function renderOverzichtTabellen(data, hideEmpty) {
  let html = '';
  let anyRows = false;
  for (const loc in data) {
    const rows = hideEmpty ? data[loc].filter(item => item.huidig > 0) : data[loc];
    if (rows.length === 0) continue;
    anyRows = true;
    html += '<div class="section-title">' + loc + '</div><table class="naam-boven"><tr><th>' + t('colProduct') + '</th><th>' + t('colOrderType') + '</th><th>' + t('colCabinet') + '</th><th>' + t('colCurrent') + '</th><th>' + t('colMin') + '</th><th>' + t('colMax') + '</th><th>' + t('colStockStatus') + '</th><th>' + t('colOrderStatus') + '</th></tr>';
    rows.forEach(item => {
      const kastlocHtml = item.kastlocatie ? '<span class="kastlocatie-badge">' + escapeHtml(item.kastlocatie) + '</span>' : '-';
      // Orderstatus klikbaar naar de
      // order-detailpagina, als er daadwerkelijk een openstaande order is.
      const orderStatusHtml = item.orderStatus
        ? '<a class="order-status-link" data-ean="' + item.ean + '">' + statusBadgeHtml(item.orderStatus) + '</a>'
        : statusBadgeHtml('-');
      html += '<tr><td>' + listThumbHtml(item.foto, item.naam) + '<a class="product-link" data-ean="' + item.ean + '">' + escapeHtml(item.naam) + '</a></td><td>' + besteltypeBadgeHtml(item.besteltype) + '</td><td>' + kastlocHtml + '</td><td>' + item.huidig + '</td><td>' + item.min + '</td><td>' + item.max + '</td><td>' + statusBadgeHtml(item.voorraadStatus) + '</td><td>' + orderStatusHtml + '</td></tr>';
    });
    html += '</table>';
  }
  if (!anyRows) html += '<p class="empty">' + (hideEmpty ? t('ovNothingInStock') : t('ovNothingAll')) + '</p>';
  return html;
}

function renderOverzicht(data) {
  if (data.error) {
    document.getElementById('content').innerHTML = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('errorLabel') + ': ' + data.error + '</h2>';
    wire('backBtn', goBack);
    return;
  }

  function draw(hideEmpty) {
    let html = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('overview') + '</h2>';
    html += voorraadTabsHtml('overzicht');
    html += '<div class="form-group"><label><input type="checkbox" id="overzichtHideEmpty"' + (hideEmpty ? ' checked' : '') + '> ' + t('ovHideEmpty') + '</label></div>';
    html += renderOverzichtTabellen(data, hideEmpty);
    document.getElementById('content').innerHTML = html;
    stapelNaamKolom(document.getElementById('content'));
    wire('backBtn', goBack);
    document.getElementById('overzichtHideEmpty').addEventListener('change', function () { draw(this.checked); });
    document.querySelectorAll('.product-link').forEach(el => {
      el.addEventListener('click', function() { showProductDetail(this.getAttribute('data-ean')); });
    });
    document.querySelectorAll('.order-status-link').forEach(el => {
      el.addEventListener('click', function () { showOrderDetailVoorEan(this.getAttribute('data-ean')); });
    });
    wireVoorraadTabs();
  }

  draw(false);
}

// -----------------------------------------------------------------
// Recente transacties: laatste 7 dagen, met bewerken/verwijderen om een
// scanfout (bijv. verkeerde locatie) recht te zetten. Alleen dit venster
// -- niet bedoeld om de volledige historie te herschrijven, zie
// includes/transacties.php.
// -----------------------------------------------------------------
// =================================================================
// RECENTE TRANSACTIES (v1.0.82): kaarten per scanactie, gegroepeerd per
// dag, met filterknoppen per soort, een zoekveld (product of persoon) en
// "Toon meer". Per kaart: soort, locatie (van → naar), tijd, wie, en een
// samenvatting van de producten met foto; "Regels" klapt de losse regels
// uit, ✏️ bewerkt de scanactie in de kaart zelf (zelfde api/transactielog.php
// als voorheen), 🗑️ verwijdert hem.
// =================================================================
let rtData = [], rtFilter = 'alles', rtZoek = '', rtAantal = 50, rtRefs = null;
const RT_SOORTEN = [
  ['alles', 'rtFilterAlles', ''], ['verbruik', 'rtTypeUsed', '✅'], ['ontvangst', 'rtTypeReceived', '📦'],
  ['verplaatsing', 'rtTypeTransfer', '🔄'], ['retour', 'rtTypeReturned', '↩️'], ['telling', 'rtFilterTelling', '🗄️'],
  ['vervallen', 'rtTypeExpired', '🗑️'],
];
function rtSoort(type) {
  if (type === 'Verbruik') return 'verbruik';
  if (type === 'Ontvangst') return 'ontvangst';
  if (type === 'Verplaatsing' || type === 'Verplaatsing in' || type === 'Verplaatsing uit') return 'verplaatsing';
  if (type === 'Retournering') return 'retour';
  if (String(type).indexOf('Telling') === 0) return 'telling';
  if (type === 'Vervallen') return 'vervallen';
  return 'overig';
}
function rtIcoon(soort) { return { verbruik: '✅', ontvangst: '📦', verplaatsing: '🔄', retour: '↩️', telling: '🗄️', vervallen: '🗑️' }[soort] || '⚙️'; }

// Producten van één scanactie samengevat: bij een verplaatsing alleen de
// uit-kant, bij een telling met teken (+ overschot, − tekort).
function rtProducten(item) {
  const per = {};
  const volgorde = [];
  (item.regels || []).forEach(function (r) {
    if (r.transactietype === 'Verplaatsing in') return;
    const teken = r.transactietype === 'Telling: tekort' ? -1 : 1;
    if (!per[r.ean]) { per[r.ean] = { ean: r.ean, naam: r.productnaam || r.ean, n: 0 }; volgorde.push(r.ean); }
    per[r.ean].n += teken * (r.hoeveelheid || 0);
  });
  return volgorde.map(function (e) { return per[e]; });
}

function rtDagLabel(datumStr) {
  const d = new Date(String(datumStr).substring(0, 10) + 'T00:00:00');
  const vandaag = new Date(); vandaag.setHours(0, 0, 0, 0);
  const verschil = Math.round((vandaag - d) / 86400000);
  if (verschil === 0) return t('rtVandaag');
  if (verschil === 1) return t('rtGisteren');
  const s = d.toLocaleDateString(CURRENT_LANG === 'en' ? 'en-GB' : 'nl-NL', { weekday: 'long', day: 'numeric', month: 'long' });
  return s.charAt(0).toUpperCase() + s.slice(1);
}

function showRecenteTransacties() {
  setRoute('recente-transacties');
  currentPage = 'recenteTransacties';
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  StocuroRun.withSuccessHandler(function (transacties) {
    StocuroRun.withSuccessHandler(function (specialisten) {
      StocuroRun.withSuccessHandler(function (procedures) {
        fetchLocaties(function (locRows) {
          renderRecenteTransacties(transacties, specialisten, procedures, locRows);
        });
      }).getProcedureTypen();
    }).getSpecialisten();
  }).getRecenteTransacties();
}

function transactieTypeLabel(type) {
  const map = {
    'Ontvangst': t('rtTypeReceived'), 'Verbruik': t('rtTypeUsed'),
    'Verplaatsing': t('rtTypeTransfer'),
    'Verplaatsing in': t('rtTypeTransferIn'), 'Verplaatsing uit': t('rtTypeTransferOut'),
    'Retournering': t('rtTypeReturned'),
    'Telling: overschot': t('rtTypeSurplus'), 'Telling: tekort': t('rtTypeShortage'),
    'Vervallen': t('rtTypeExpired'),
    'Correctie: negatieve voorraad': t('rtTypeNegativeCorrection'),
  };
  return map[type] || type;
}

// Oudere tellingen (vóór v1.0.82) hebben geen scanactie-ID: elke lotregel
// is dan een eigen "scanactie". Regels uit dezelfde seconde, van dezelfde
// persoon, soort en locatie worden hier samengevoegd tot één kaart (alleen
// ter weergave; bewerken/verwijderen kan dan niet als geheel).
function rtSamenvoegen(lijst) {
  const uit = [];
  lijst.forEach(function (item) {
    const los = String(item.batch_id || '').indexOf('row-') === 0;
    const vorige = uit[uit.length - 1];
    if (los && vorige && vorige._samengevoegd !== undefined && vorige.tijdstempel === item.tijdstempel
      && vorige.aangemaakt_door === item.aangemaakt_door && rtSoort(vorige.type) === rtSoort(item.type) && vorige.locatie === item.locatie) {
      vorige.regels = vorige.regels.concat(item.regels || []);
      vorige.aantal_regels += item.aantal_regels || 0;
      vorige._samengevoegd++;
      vorige.bewerkbaar = false;
      return;
    }
    const kopie = Object.assign({}, item, { regels: (item.regels || []).slice() });
    if (los) kopie._samengevoegd = 0;
    uit.push(kopie);
  });
  return uit;
}

// Titel van een telling: de bron uit de opmerking ("Inventarisatie
// (aanvullen)", "Kastcontrole", "Hertelling"), anders het boekingstype.
function rtTitel(item) {
  if (rtSoort(item.type) === 'telling' && item.opmerking && item.opmerking.indexOf(' door ') > 0) return item.opmerking.split(' door ')[0];
  return transactieTypeLabel(item.type);
}

function renderRecenteTransacties(transacties, specialisten, procedures, locRows) {
  rtData = rtSamenvoegen(transacties || []);
  rtRefs = { locaties: actieveLocatieNamen(locRows), specialisten: specialisten, procedures: procedures };
  rtAantal = 50;
  let html = '<h2>' + t('recentTransactions') + '</h2>';
  html += '<p class="form-hint">' + t('rtHint') + '</p>';
  html += '<div id="formError" class="login-error" style="display:none;"></div>';
  if (!rtData.length) {
    document.getElementById('content').innerHTML = html + '<p class="empty">' + t('rtNoneRecent') + '</p>';
    return;
  }
  html += '<div class="rt-balk"><div class="search-box"><input type="text" id="rtZoek" placeholder="' + escapeAttr(t('rtZoekPlaceholder')) + '" value="' + escapeAttr(rtZoek) + '"></div>'
    + '<button class="action-btn" id="rtCsvBtn">' + t('csvExportLabel') + '</button></div>';
  html += '<div class="vt-filters" id="rtFilters"></div><div id="rtLijst"></div>';
  document.getElementById('content').innerHTML = html;
  document.getElementById('rtZoek').addEventListener('input', function () { rtZoek = this.value.toLowerCase(); rtAantal = 50; renderRtLijst(); });
  wire('rtCsvBtn', function () {
    exporteerAlsCsv('recente-transacties.csv',
      [t('colDate'), t('colType'), t('colLocation'), t('colLines'), t('colSpecialist'), t('colProcedure'), t('colNote'), t('colScannedBy')],
      rtData.map(function (item) {
        const loc = item.type === 'Verplaatsing' ? (item.van_locatie || '-') + ' -> ' + (item.naar_locatie || '-') : (item.locatie || '-');
        return [item.tijdstempel, transactieTypeLabel(item.type), loc, item.aantal_regels, item.specialist || '-', item.procedure_type || '-', item.opmerking || '-', item.aangemaakt_door || '-'];
      }));
  });
  renderRtLijst();
}

function rtGefilterd() {
  return rtData.map(function (item, idx) { return { item: item, idx: idx }; }).filter(function (x) {
    if (rtFilter !== 'alles' && rtSoort(x.item.type) !== rtFilter) return false;
    if (!rtZoek) return true;
    const tekst = [x.item.aangemaakt_door, x.item.locatie, x.item.van_locatie, x.item.naar_locatie, x.item.opmerking, x.item.specialist]
      .concat((x.item.regels || []).map(function (r) { return r.productnaam + ' ' + (r.lot || ''); })).join(' ').toLowerCase();
    return tekst.indexOf(rtZoek) !== -1;
  });
}

function renderRtLijst() {
  // Filterknoppen met aantallen (over alles, zodat je ziet wat er is).
  const tellers = {};
  rtData.forEach(function (it) { const s = rtSoort(it.type); tellers[s] = (tellers[s] || 0) + 1; });
  document.getElementById('rtFilters').innerHTML = RT_SOORTEN.filter(function (f) { return f[0] === 'alles' || tellers[f[0]]; }).map(function (f) {
    const n = f[0] === 'alles' ? rtData.length : tellers[f[0]];
    return '<button class="filter-btn rt-filter-btn' + (f[0] === rtFilter ? ' active' : '') + '" data-f="' + f[0] + '">' + (f[2] ? f[2] + ' ' : '') + t(f[1]) + ' (' + n + ')</button>';
  }).join('');
  document.querySelectorAll('.rt-filter-btn').forEach(function (b) {
    b.addEventListener('click', function () { rtFilter = this.getAttribute('data-f'); rtAantal = 50; renderRtLijst(); });
  });

  const lijst = rtGefilterd();
  let html = '';
  if (!lijst.length) html = '<p class="empty">' + t('rtGeenTreffers') + '</p>';
  let dag = null;
  lijst.slice(0, rtAantal).forEach(function (x) {
    const item = x.item, idx = x.idx;
    const d = String(item.tijdstempel).substring(0, 10);
    if (d !== dag) { dag = d; html += '<div class="rt-dag">' + escapeHtml(rtDagLabel(d)) + '</div>'; }
    const soort = rtSoort(item.type);
    const locatie = item.type === 'Verplaatsing' ? escapeHtml(item.van_locatie || '-') + ' → ' + escapeHtml(item.naar_locatie || '-') : escapeHtml(item.locatie || '-');
    const prods = rtProducten(item);
    const samenvatting = prods.slice(0, 4).map(function (p) {
      const n = soort === 'telling' ? (p.n > 0 ? '+' + p.n : String(p.n)) : String(p.n);
      return '<span class="rt-prod"><strong>' + n + '×</strong> ' + escapeHtml(p.naam) + '</span>';
    }).join('') + (prods.length > 4 ? '<span class="rt-prod muted">' + escapeHtml(tf('hwEnMeer', { n: prods.length - 4 })) + '</span>' : '');
    const fotos = prods.slice(0, 3).map(function (p) { return '<span class="list-thumb-placeholder rt-foto" data-ean="' + escapeAttr(p.ean) + '">' + escapeHtml((p.naam || '?').charAt(0).toUpperCase()) + '</span>'; }).join('');
    // Bij een telling is de opmerking per lot ("systeem 0, geteld 3 ...") en staat de bron al in de titel.
    const meta = [item.specialist ? '👤 ' + item.specialist : '', item.procedure_type ? '🩺 ' + item.procedure_type : '', item.opmerking && soort !== 'telling' ? '💬 ' + item.opmerking : ''].filter(Boolean);
    html += '<div class="rt-kaart rt-' + soort + '" id="rtKaart' + idx + '">'
      + '<div class="rt-kop"><span class="rt-icoon">' + rtIcoon(soort) + '</span>'
      + '<div class="rt-titel"><strong>' + escapeHtml(rtTitel(item)) + '</strong> · ' + locatie
      + (item.bewerkt_op ? ' <span class="kastlocatie-badge" title="' + escapeAttr(item.bewerkt_door || '') + '">' + t('rtEdited') + '</span>' : '') + '</div>'
      + '<div class="rt-wanneer">' + escapeHtml(String(item.tijdstempel).substring(11, 16)) + ' · ' + escapeHtml(item.aangemaakt_door || '-') + '</div></div>'
      + '<div class="rt-inhoud"><div class="rt-fotos">' + fotos + '</div><div class="rt-producten">' + samenvatting + '</div>'
      + '<div class="rt-acties"><button class="action-btn rt-regels" data-idx="' + idx + '">' + tf('rtViewLines', { n: item.aantal_regels }) + '</button>'
      + (item.bewerkbaar !== false ? '<button class="action-btn rt-bewerk" data-idx="' + idx + '" title="' + escapeAttr(t('editLabel')) + '">✏️</button><button class="action-btn rt-weg" data-idx="' + idx + '" title="' + escapeAttr(t('deleteLabel')) + '">🗑️</button>' : '')
      + '</div></div>'
      + (meta.length ? '<div class="rt-meta">' + meta.map(escapeHtml).join(' · ') + '</div>' : '')
      + '<div class="rt-detail" id="rtDetail' + idx + '" style="display:none;"></div>'
      + '<div class="rt-bewerkvak" id="rtBewerk' + idx + '" style="display:none;"></div></div>';
  });
  if (lijst.length > rtAantal) html += '<div class="rt-meer"><button class="action-btn" id="rtMeer">' + escapeHtml(tf('rtToonMeer', { n: Math.min(50, lijst.length - rtAantal), totaal: lijst.length - rtAantal })) + '</button></div>';
  const el = document.getElementById('rtLijst');
  el.innerHTML = html;
  vulFotoPlekken(el, '.rt-foto');
  wire('rtMeer', function () { rtAantal += 50; renderRtLijst(); });
  el.querySelectorAll('.rt-regels').forEach(function (b) {
    b.addEventListener('click', function () {
      const idx = this.getAttribute('data-idx');
      const det = document.getElementById('rtDetail' + idx);
      const open = det.style.display === 'none';
      if (open && !det.innerHTML) {
        det.innerHTML = '<div class="hw-lijst">' + rtData[idx].regels.map(function (r) {
          const sub = [transactieTypeLabel(r.transactietype), r.locatie, r.lot ? t('colLot') + ' ' + r.lot : '', r.vervaldatum ? String(r.vervaldatum).substring(0, 10) : ''].filter(Boolean).join(' · ');
          return hwRij(r.ean, r.productnaam || r.ean, sub, '<strong>' + r.hoeveelheid + '×</strong>');
        }).join('') + '</div>';
        vulFotoPlekken(det, '.hw-foto');
      }
      det.style.display = open ? 'block' : 'none';
      this.textContent = open ? t('rtHideLines') : tf('rtViewLines', { n: rtData[idx].aantal_regels });
    });
  });
  el.querySelectorAll('.rt-bewerk').forEach(function (b) { b.addEventListener('click', function () { rtOpenBewerk(this.getAttribute('data-idx')); }); });
  el.querySelectorAll('.rt-weg').forEach(function (b) {
    b.addEventListener('click', function () {
      const item = rtData[this.getAttribute('data-idx')];
      if (!confirm(tf('rtConfirmDeleteBatch', { n: item.aantal_regels }))) return;
      apiPost('api/transactielog.php', { actie: 'verwijderen', batch_id: item.batch_id }, function () { showRecenteTransacties(); },
        function (err) { alert(err.error || t('somethingWrong')); });
    });
  });
}

function rtOpenBewerk(idx) {
  const item = rtData[idx];
  const vak = document.getElementById('rtBewerk' + idx);
  if (vak.style.display !== 'none') { vak.style.display = 'none'; return; }
  const isTransfer = item.type === 'Verplaatsing';
  let html = '<div class="rt-bewerk-grid">';
  if (isTransfer) {
    html += '<div class="form-group"><label>' + t('tfFromLocation') + '</label><select id="rtVan' + idx + '">' + locatieOptionsHtml(rtRefs.locaties, item.van_locatie) + '</select></div>'
      + '<div class="form-group"><label>' + t('tfToLocation') + '</label><select id="rtNaar' + idx + '">' + locatieOptionsHtml(rtRefs.locaties, item.naar_locatie) + '</select></div>';
  } else {
    html += '<div class="form-group"><label>' + t('colLocation') + '</label><select id="rtLoc' + idx + '">' + locatieOptionsHtml(rtRefs.locaties, item.locatie) + '</select></div>';
  }
  html += '<div class="form-group"><label>' + t('colProcedure') + '</label><select id="rtProc' + idx + '"><option value="">-</option>' + actieveNaamOptionsHtml(rtRefs.procedures) + '</select></div>'
    + '<div class="form-group"><label>' + t('colSpecialist') + '</label><select id="rtSpec' + idx + '"><option value="">-</option>' + specialistOptionsHtml(rtRefs.specialisten, item.specialist || '') + '</select></div>'
    + '<div class="form-group rt-bewerk-breed"><label>' + t('colNote') + '</label><input type="text" id="rtOpm' + idx + '" value="' + escapeAttr(item.opmerking || '') + '"></div></div>'
    + '<div class="edit-actions"><button class="edit-save" id="rtOpslaan' + idx + '">' + t('rtSave') + '</button> <button class="action-btn" id="rtAnnuleer' + idx + '">' + t('rtCancel') + '</button></div>';
  vak.innerHTML = html;
  vak.style.display = 'block';
  if (item.procedure_type) document.getElementById('rtProc' + idx).value = item.procedure_type;
  wire('rtAnnuleer' + idx, function () { vak.style.display = 'none'; });
  wire('rtOpslaan' + idx, function () {
    const errorEl = document.getElementById('formError');
    errorEl.style.display = 'none';
    const payload = { actie: 'bewerken', batch_id: item.batch_id, specialist: document.getElementById('rtSpec' + idx).value,
      procedure_type: document.getElementById('rtProc' + idx).value, opmerking: document.getElementById('rtOpm' + idx).value };
    if (isTransfer) { payload.van_locatie = document.getElementById('rtVan' + idx).value; payload.naar_locatie = document.getElementById('rtNaar' + idx).value; }
    else payload.locatie = document.getElementById('rtLoc' + idx).value;
    apiPost('api/transactielog.php', payload, function () { showRecenteTransacties(); },
      function (err) { errorEl.textContent = err.error || t('somethingWrong'); errorEl.style.display = 'block'; window.scrollTo(0, 0); });
  });
}

// -----------------------------------------------------------------
// Taken: afgeleide takenlijst, zie includes/taken.php. Geen aan-/
// afvinkbare taken -- "afronden" gebeurt door de onderliggende actie te
// doen (tellen resp. scannen met reden "expired", een artikel aanmaken,
// een productveld aanvullen).
//
// Dit was één scherm met vier soorten taken door elkaar. Nu twee losse
// dashboards: Laborant-taken (fysiek
// vloerwerk: kastcontrole + vervallen voorraad) en Beheerder-taken
// (databeheer: onbekende scans + onvolledige productgegevens).
// -----------------------------------------------------------------
// =================================================================
// TAKEN: Beheerder-taken en Laborant-taken waren twee losse dashboards
// achter dezelfde
// "Taken"-gedachte, alleen voor een andere doelgroep -- nu één pagina met
// een rolschakelaar i.p.v. twee aparte menu-ingangen. Backend ongewijzigd
// (getTakenBeheerder()/getTakenLaborant()), alleen de bestaande
// render-inhoud van beide is hier samengevoegd onder één back-knop.
// =================================================================
let takenWeergave = null;
// v1.0.84: na een hertelling vanuit de steekproef terug naar Taken (i.p.v. de productpagina).
let hertelTerugNaar = null;

function showTaken(voorkeur) {
  setRoute('taken');
  currentPage = 'taken';
  const heeftBeheerder = heeftScherm('taken-beheerder');
  const heeftLaborant = heeftScherm('taken-laborant');
  if (voorkeur && ((voorkeur === 'laborant' && heeftLaborant) || (voorkeur === 'beheerder' && heeftBeheerder))) takenWeergave = voorkeur;
  else if (!takenWeergave || (takenWeergave === 'laborant' && !heeftLaborant) || (takenWeergave === 'beheerder' && !heeftBeheerder)) takenWeergave = heeftLaborant ? 'laborant' : 'beheerder';
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  let lab = null, beh = null, open = (heeftLaborant ? 1 : 0) + (heeftBeheerder ? 1 : 0);
  const klaar = function () { if (--open === 0) renderTaken(lab, beh, heeftLaborant, heeftBeheerder); };
  if (heeftLaborant) StocuroRun.withSuccessHandler(function (d) { lab = d; klaar(); }).withFailureHandler(function (e) { lab = { error: (e && e.error) || t('somethingWrong') }; klaar(); }).getTakenLaborant();
  if (heeftBeheerder) StocuroRun.withSuccessHandler(function (d) { beh = d; klaar(); }).withFailureHandler(function (e) { beh = { error: (e && e.error) || t('somethingWrong') }; klaar(); }).getTakenBeheerder();
  if (!open) renderTaken(null, null, false, false);
}
// Oude losse routes wijzen naar dezelfde pagina.
function showTakenLaborant() { showTaken('laborant'); }
function showTakenBeheerder() { showTaken('beheerder'); }

// ---------- bouwstenen ----------
function tkKaart(id, icoon, titel, aantal, hint, inhoud, extraKop) {
  return '<section class="tk-kaart" id="' + id + '"><div class="tk-kaart-kop"><span class="tk-kaart-icoon">' + icoon + '</span>'
    // Titels uit oudere vertalingen beginnen soms al met een emoji: niet dubbel tonen.
    + '<span class="tk-kaart-titel">' + escapeHtml(String(titel).replace(/^[^\p{L}\p{N}]+/u, '')) + '</span>'
    + (aantal !== null && aantal !== undefined ? '<span class="tk-teller' + (aantal ? '' : ' nul') + '">' + aantal + '</span>' : '')
    + (extraKop || '') + '</div>'
    + (hint ? '<p class="tk-hint">' + hint + '</p>' : '') + inhoud + '</section>';
}
function tkKpi(waarde, label, doel, toon) {
  return '<button type="button" class="bv-kpi tk-kpi' + (toon ? ' ' + toon : '') + '" data-doel="' + escapeAttr(doel) + '"><span class="bv-kpi-waarde">' + waarde + '</span><span class="bv-kpi-label">' + escapeHtml(label) + '</span></button>';
}
function tkFoto(ean, naam) {
  return '<span class="list-thumb-placeholder tk-foto" data-ean="' + escapeAttr(ean) + '">' + escapeHtml((naam || '?').trim().charAt(0).toUpperCase()) + '</span>';
}
function tkRij(ean, naam, regels, rechts, klasse) {
  return '<div class="bv-item tk-rij ' + (klasse || '') + '">' + (ean ? tkFoto(ean, naam) : '<span class="list-thumb-placeholder">?</span>')
    + '<div class="bv-item-info">' + (ean ? '<a class="product-link bv-item-naam" data-ean="' + escapeAttr(ean) + '">' + escapeHtml(naam || ean) + '</a>' : '<span class="bv-item-naam">' + escapeHtml(naam) + '</span>')
    + regels + '</div><div class="bv-item-aantal">' + (rechts || '') + '</div></div>';
}
// Lijst met "toon meer": de eerste n zichtbaar, de rest achter een knop.
function tkLijst(rijen, n, id) {
  if (!rijen.length) return '';
  let h = '<div class="bv-paklijst" id="' + id + '">';
  rijen.forEach(function (r, i) { h += i < n ? r : r.replace('class="bv-item tk-rij ', 'class="bv-item tk-rij tk-verborgen '); });
  h += '</div>';
  if (rijen.length > n) h += '<button type="button" class="action-btn tk-meer" data-lijst="' + id + '" data-stap="' + n + '">' + escapeHtml(tf('tkToonMeer', { n: Math.min(n, rijen.length - n), rest: rijen.length - n })) + '</button>';
  return h;
}
function tkDatum(d) {
  if (!d) return '';
  const p = String(d).substring(0, 10).split('-');
  return p.length === 3 ? p[2] + '-' + p[1] + '-' + p[0] : String(d);
}
function tkGeleden(d) {
  if (!d) return t('tkNooitGeteld');
  const dagen = Math.round((new Date(new Date().toDateString()) - new Date(String(d).substring(0, 10))) / 86400000);
  if (dagen <= 0) return t('tkVandaag');
  if (dagen === 1) return t('tkGisteren');
  if (dagen < 60) return tf('tkDagenGeleden', { n: dagen });
  return tf('tkMaandenGeleden', { n: Math.round(dagen / 30) });
}
function tkLeeg(tekst) { return '<div class="tk-leeg">✅ ' + escapeHtml(tekst) + '</div>'; }

// ---------- Laborant ----------
function takenLaborantHtml(d) {
  const sp = d.steekproef || { items: [], perDag: 5 };
  const perDag = sp.perDag || 5;
  const vandaag = sp.items.slice(0, perDag);
  const gedaan = vandaag.filter(function (i) { return i.klaar; }).length;
  let html = '<div class="bv-kpis">'
    + tkKpi(vandaag.length ? gedaan + '/' + vandaag.length : '—', t('tkKpiSteekproef'), 'tkSteekproef', vandaag.length && gedaan === vandaag.length ? 'goed' : '')
    + tkKpi(d.vervallen.length, t('tkKpiVervallen'), 'tkVervallen', d.vervallen.length ? 'kritiek' : 'goed')
    + tkKpi((d.binnenkort || []).length, t('tkKpiBinnenkort'), 'tkBinnenkort', (d.binnenkort || []).length ? 'let' : 'goed')
    + '</div>';

  // 1. Steekproef
  let sInhoud = '';
  if (!sp.items.length) {
    sInhoud = tkLeeg(tf('tkSteekproefLeeg', { n: sp.minDagen || 30 }));
  } else {
    const pct = vandaag.length ? Math.round(100 * gedaan / vandaag.length) : 0;
    sInhoud += '<div class="bv-voortgang"><div class="bv-voortgang-tekst">' + escapeHtml(gedaan === vandaag.length ? t('tkSteekproefKlaar') : tf('tkSteekproefVoortgang', { n: gedaan, m: vandaag.length })) + '</div>'
      + '<div class="bv-balk"><div class="bv-balk-vul" style="width:' + pct + '%"></div></div></div>';
    const rijen = sp.items.map(function (i) {
      const redenen = (i.redenen || []).map(function (r) {
        if (r[0] === 'nooit') return '<span class="tk-reden">' + escapeHtml(t('tkRedenNooit')) + '</span>';
        if (r[0] === 'dagen') return '<span class="tk-reden">' + escapeHtml(tf('tkRedenDagen', { n: r[1] })) + '</span>';
        if (r[0] === 'handelingen') return '<span class="tk-reden">' + escapeHtml(tf('tkRedenHandelingen', { n: r[1] })) + '</span>';
        if (r[0] === 'waarde') return '<span class="tk-reden">' + escapeHtml(tf('tkRedenWaarde', { n: r[1] })) + '</span>';
        return '';
      }).join('');
      const regels = '<div class="bv-route"><span>📍 ' + escapeHtml(i.locatie + (i.kastlocatie ? ': ' + i.kastlocatie : '')) + '</span></div>'
        + '<div class="bv-item-sub">' + escapeHtml(tf('tkVolgensStocuro', { n: i.systeemGisteren })) + ' ' + redenen + '</div>';
      const rechts = i.klaar
        ? '<span class="bv-vink">✓</span><div class="bv-item-sub">' + escapeHtml(tf('tkGedaanDoor', { wie: i.klaarDoor || '', tijd: String(i.klaarOm || '').substring(11, 16) })) + '</div>'
        : '<button type="button" class="edit-save tk-tel-btn" data-ean="' + escapeAttr(i.ean) + '" data-locatie="' + escapeAttr(i.locatie) + '">🔁 ' + t('tkTellen') + '</button>';
      return tkRij(i.ean, i.naam, regels, rechts, i.klaar ? 'klaar' : '');
    });
    sInhoud += tkLijst(rijen, perDag, 'tkSteekproefLijst');
  }
  html += tkKaart('tkSteekproef', '🔍', t('tkSteekproefTitel'), null, t('tkSteekproefHint'), sInhoud);

  // 2. Kast of plank tellen (vrijwillig)
  const locs = (d.kasten || []).filter(function (l) { return l.kasten.length || heeftScherm('taken-beheerder'); });
  let kInhoud = '';
  if (!locs.length) kInhoud = '<p class="form-hint">' + t('tkGeenKastenHier') + '</p>';
  else {
    const eerste = (locs.find(function (l) { return l.kasten.length; }) || locs[0]).locatie;
    kInhoud += keuzeknoppenHtml('tkKastLocatie', locs.map(function (l) { return l.locatie; }), eerste);
    kInhoud += '<div id="tkKastenLijst" style="margin-top:0.75rem;"></div>';
  }
  html += tkKaart('tkKasten', '🗄️', t('tkKastenTitel'), null, t('tkKastenHint'), kInhoud);

  // 3. Over de vervaldatum
  let vInhoud = '';
  if (!d.vervallen.length) vInhoud = tkLeeg(t('tkNothingExpired'));
  else {
    vInhoud = tkLijst(d.vervallen.map(function (v) {
      return tkRij(v.ean, v.productnaam, '<div class="bv-item-sub">' + escapeHtml([v.locatie + (v.kasten ? ' › ' + v.kasten : ''), v.lot ? t('colLot') + ' ' + v.lot : '', tf('tkVervallenOp', { datum: tkDatum(v.vervaldatum) })].filter(Boolean).join(' · ')) + '</div>',
        '<strong class="tk-aantal kritiek">' + v.huidig + '×</strong>', 'waarschuwing');
    }), 100000, 'tkVervallenLijst'); // v1.1.8: alles direct zichtbaar, op locatie en kast
    vInhoud += '<div class="edit-actions"><button class="edit-save" id="takenGaScannenBtn">' + t('tkGoWriteOff') + '</button></div>';
  }
  html += tkKaart('tkVervallen', '⛔', t('tkPastExpiry'), d.vervallen.length, t('tkPastExpiryHint'), vInhoud);

  // 4. Binnenkort vervallen
  const bk = d.binnenkort || [];
  let bInhoud = !bk.length ? tkLeeg(t('tkBinnenkortGeen')) : tkLijst(bk.map(function (v) {
    return tkRij(v.ean, v.productnaam, '<div class="bv-item-sub">' + escapeHtml([v.locatie + (v.kasten ? ' › ' + v.kasten : ''), v.lot ? t('colLot') + ' ' + v.lot : '', tkDatum(v.vervaldatum)].filter(Boolean).join(' · ')) + '</div>',
      '<span class="tk-dagen' + (v.dagen <= 7 ? ' kort' : '') + '">' + escapeHtml(v.dagen === 0 ? t('tkVandaag') : tf('hmNogDagen', { n: v.dagen })) + '</span><div class="bv-item-sub">' + v.huidig + '×</div>');
  }), 8, 'tkBinnenkortLijst');
  html += tkKaart('tkBinnenkort', '⏳', t('tkBinnenkortTitel'), bk.length, t('tkBinnenkortHint'), bInhoud);
  return html;
}

function tkKastenLijstHtml(loc) {
  if (!loc) return '';
  if (!loc.kasten.length) {
    return '<p class="form-hint">' + t('tkNogGeenKasten') + '</p>'
      + (heeftScherm('taken-beheerder') ? '<button class="action-btn taak-inventarisatie-btn" data-locatie="' + escapeAttr(loc.locatie) + '">' + t('tkNaarInventarisatie') + '</button>' : '');
  }
  const maandGrens = (window.TELLING_INTERVAL_MAANDEN || 3) * 30;
  let vorigeKar = null;
  return '<div class="tk-kasten">' + loc.kasten.map(function (k) {
    // V2 stap 1d: laden van een kar onder een kopje met de naam van de kar.
    let kop = '';
    if (k.ouder && k.ouder !== vorigeKar) kop = '<div class="tk-kar-kop">🛒 ' + escapeHtml(k.ouder) + '</div>';
    else if (!k.ouder && vorigeKar) kop = '<div class="tk-kar-eind"></div>'; // na de laden weer op een nieuwe regel
    vorigeKar = k.ouder || null;
    const dagen = k.laatstGeteld ? Math.round((new Date() - new Date(String(k.laatstGeteld).replace(' ', 'T'))) / 86400000) : null;
    const toon = dagen === null ? 'nooit' : (dagen > maandGrens ? 'oud' : 'recent');
    return kop + '<div class="tk-kast ' + toon + (k.ouder ? ' tk-lade' : '') + '"><div class="tk-kast-info"><div class="tk-kast-naam">' + escapeHtml(k.ouder && k.naam.indexOf(k.ouder + ' ') === 0 ? k.naam.substring(k.ouder.length + 1) : k.naam)
      + (k.noodvoorraad ? ' <span class="bt-badge bt-handmatig">🚨 ' + t('lcNoodvoorraad') + '</span>' : '') + '</div>'
      + '<div class="bv-item-sub">' + escapeHtml(tf('tkKastSub', { n: k.producten, wanneer: tkGeleden(k.laatstGeteld) })) + '</div></div>'
      + '<div class="tk-kast-knoppen"><button type="button" class="action-btn tk-plank-btn" data-locatie="' + escapeAttr(loc.locatie) + '" data-kast="' + escapeAttr(k.naam) + '">📏 ' + t('tkPlank') + '</button>'
      + '<button type="button" class="action-btn taak-tellen-btn" data-locatie="' + escapeAttr(loc.locatie) + '" data-kast="' + escapeAttr(k.naam) + '">🗄️ ' + t('tkHeleKast') + '</button></div></div>';
  }).join('') + '</div>';
}

// ---------- Beheerder ----------
function takenBeheerderHtml(d) {
  const onb = d.onbekendeScans || [], onv = d.onvolledigeProducten || [], batch = d.ontbrekendeBatch || [];
  let html = '<div class="bv-kpis">'
    + tkKpi(onb.length, t('tkKpiOnbekend'), 'tkOnbekend', onb.length ? 'let' : 'goed')
    + tkKpi(batch.length, t('tkKpiBatch'), 'tkBatch', batch.length ? 'let' : 'goed')
    + tkKpi(onv.length, t('tkKpiOnvolledig'), 'tkOnvolledig', '')
    + '</div>';

  html += tkKaart('tkInventarisatie', '📦', t('ivTitel'), null, t('ivKaartHint'),
    '<div class="edit-actions" style="margin-top:0"><button class="edit-save" id="inventarisatieStartBtn">' + t('ivStart') + '</button></div>');

  let oInhoud = !onb.length ? tkLeeg(t('tkOnbekendGeen')) : tkLijst(onb.map(function (item) {
    return tkRij(null, (item.omschrijvingen || []).join('; ') || t('slOnbekendTitel'),
      '<div class="bv-item-sub"><code>' + escapeHtml(item.ean) + '</code>' + ((item.locaties || []).length ? ' · ' + escapeHtml(item.locaties.join(', ')) : '') + '</div>',
      '<span class="tk-reden">' + escapeHtml(tf('tkKeerGezienN', { n: item.aantalKeerGezien })) + '</span>');
  }), 8, 'tkOnbekendLijst');
  if (onb.length) oInhoud += '<div class="edit-actions"><button class="edit-save" id="takenGaOnbekendBtn">' + t('tkGoOnbekend') + '</button></div>';
  html += tkKaart('tkOnbekend', '❓', t('tkOnbekend'), onb.length, t('tkOnbekendHint'), oInhoud);

  html += tkKaart('tkBatch', '🏷️', t('tkOntbrekendeBatch'), batch.length, t('tkOntbrekendeBatchHint'),
    !batch.length ? tkLeeg(t('tkOntbrekendeBatchGeen')) : tkLijst(batch.map(function (item) {
      return tkRij(item.ean, item.productnaam, '<div class="bv-item-sub">' + escapeHtml(item.locatie) + '</div>', '<strong class="tk-aantal">' + item.huidig + '×</strong>');
    }), 8, 'tkBatchLijst'));

  // Onvolledige productgegevens: filter per ontbrekend veld.
  let vInhoud = '';
  if (!onv.length) vInhoud = tkLeeg(t('tkOnvolledigGeen'));
  else {
    const perVeld = {};
    onv.forEach(function (i) { i.ontbrekend.forEach(function (v) { perVeld[v] = (perVeld[v] || 0) + 1; }); });
    vInhoud += '<div class="rt-filters tk-veld-filters"><button type="button" class="filter-btn active" data-veld="">' + escapeHtml(t('rtFilterAlles')) + ' (' + onv.length + ')</button>'
      + Object.keys(perVeld).sort(function (a, b) { return perVeld[b] - perVeld[a]; }).map(function (v) {
        return '<button type="button" class="filter-btn" data-veld="' + escapeAttr(v) + '">' + escapeHtml(t('tkVeld_' + v)) + ' (' + perVeld[v] + ')</button>';
      }).join('') + '</div><div id="tkOnvolledigInhoud"></div>';
  }
  html += tkKaart('tkOnvolledig', '📝', t('tkOnvolledig'), onv.length, t('tkOnvolledigHint'), vInhoud);
  return html;
}

function tkOnvolledigLijst(onv, veld) {
  const lijst = veld ? onv.filter(function (i) { return i.ontbrekend.indexOf(veld) !== -1; }) : onv;
  return tkLijst(lijst.map(function (item) {
    const badges = item.ontbrekend.map(function (v) { return '<span class="tk-reden' + (v === veld ? ' actief' : '') + '">' + escapeHtml(t('tkVeld_' + v)) + '</span>'; }).join('');
    return tkRij(item.ean, item.naam, '<div class="bv-item-sub">' + badges + '</div>',
      magProductBewerken() ? '<button class="action-btn taak-product-btn" data-ean="' + escapeAttr(item.ean) + '">' + t('pdEdit') + '</button>' : '');
  }), 15, 'tkOnvolledigLijst');
}

// ---------- pagina ----------
function renderTaken(laborantData, beheerderData, heeftLaborant, heeftBeheerder) {
  const fout = (laborantData && laborantData.error) || (beheerderData && beheerderData.error);
  if (fout) {
    document.getElementById('content').innerHTML = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('errorLabel') + ': ' + escapeHtml(fout) + '</h2>';
    wire('backBtn', goBack);
    return;
  }
  const content = document.getElementById('content');
  let html = '<h2>' + t('tkTitle') + '</h2>';
  if (heeftLaborant && heeftBeheerder) {
    const nLab = laborantData ? laborantData.totaal : 0;
    const nBeh = beheerderData ? (beheerderData.onbekendeScans || []).length + (beheerderData.ontbrekendeBatch || []).length : 0;
    html += '<div class="rt-filters">'
      + '<button class="filter-btn tk-weergave-btn' + (takenWeergave === 'laborant' ? ' active' : '') + '" data-weergave="laborant">' + t('tasksLab') + (nLab ? ' <span class="bv-teller">' + nLab + '</span>' : '') + '</button>'
      + '<button class="filter-btn tk-weergave-btn' + (takenWeergave === 'beheerder' ? ' active' : '') + '" data-weergave="beheerder">' + t('tasksAdmin') + (nBeh ? ' <span class="bv-teller">' + nBeh + '</span>' : '') + '</button>'
      + '</div>';
  }
  if (heeftLaborant) html += '<div id="tkLaborant"' + (takenWeergave === 'laborant' ? '' : ' style="display:none;"') + '>' + takenLaborantHtml(laborantData) + '</div>';
  if (heeftBeheerder) html += '<div id="tkBeheerder"' + (takenWeergave === 'beheerder' ? '' : ' style="display:none;"') + '>' + takenBeheerderHtml(beheerderData) + '</div>';
  content.innerHTML = html;

  content.querySelectorAll('.tk-weergave-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      takenWeergave = this.getAttribute('data-weergave');
      const lab = document.getElementById('tkLaborant'), beh = document.getElementById('tkBeheerder');
      if (lab) lab.style.display = takenWeergave === 'laborant' ? '' : 'none';
      if (beh) beh.style.display = takenWeergave === 'beheerder' ? '' : 'none';
      content.querySelectorAll('.tk-weergave-btn').forEach(function (b) { b.classList.toggle('active', b.getAttribute('data-weergave') === takenWeergave); });
    });
  });
  // KPI-tegels scrollen naar hun kaart.
  content.querySelectorAll('.tk-kpi').forEach(function (b) {
    b.addEventListener('click', function () { const el = document.getElementById(this.getAttribute('data-doel')); if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' }); });
  });

  // Kasten per locatie.
  const tekenKasten = function (naam) {
    const el = document.getElementById('tkKastenLijst');
    if (!el || !laborantData) return;
    el.innerHTML = tkKastenLijstHtml((laborantData.kasten || []).find(function (l) { return l.locatie === naam; }));
    bindTakenKnoppen(el);
  };
  if (document.getElementById('tkKastLocatie')) {
    bindKeuzeknoppen('tkKastLocatie', tekenKasten);
    tekenKasten(document.getElementById('tkKastLocatie').value);
  }
  // Onvolledig: filter per veld.
  const onvEl = document.getElementById('tkOnvolledigInhoud');
  if (onvEl && beheerderData) {
    const zet = function (veld) { onvEl.innerHTML = tkOnvolledigLijst(beheerderData.onvolledigeProducten || [], veld); bindTakenKnoppen(onvEl); };
    content.querySelectorAll('.tk-veld-filters .filter-btn').forEach(function (b) {
      b.addEventListener('click', function () {
        content.querySelectorAll('.tk-veld-filters .filter-btn').forEach(function (x) { x.classList.remove('active'); });
        this.classList.add('active');
        zet(this.getAttribute('data-veld'));
      });
    });
    zet('');
  }
  wire('takenGaScannenBtn', showVervalAfboeken);
  wire('takenGaOnbekendBtn', showOnbekendeProducten);
  wire('inventarisatieStartBtn', function () { showInventarisatie(); });
  bindTakenKnoppen(content);
}

// Knoppen binnen (een deel van) de Takenpagina koppelen; veilig om opnieuw
// aan te roepen op net getekende stukken (data-tk-gebonden).
function bindTakenKnoppen(root) {
  const eenmaal = function (sel, fn) {
    root.querySelectorAll(sel).forEach(function (el) {
      if (el.getAttribute('data-tk-gebonden')) return;
      el.setAttribute('data-tk-gebonden', '1');
      el.addEventListener('click', fn);
    });
  };
  eenmaal('.tk-tel-btn', function () { hertelTerugNaar = function () { showTaken('laborant'); }; showHertelling(this.getAttribute('data-ean'), this.getAttribute('data-locatie')); });
  eenmaal('.taak-tellen-btn', function () { showTelling(this.getAttribute('data-locatie'), this.getAttribute('data-kast'), false); });
  eenmaal('.tk-plank-btn', function () { showTelling(this.getAttribute('data-locatie'), this.getAttribute('data-kast'), true); });
  eenmaal('.taak-inventarisatie-btn', function () { showInventarisatie(this.getAttribute('data-locatie')); });
  eenmaal('.taak-product-btn', function () { showProductEdit(this.getAttribute('data-ean')); });
  eenmaal('.tk-meer', function () {
    const lijst = document.getElementById(this.getAttribute('data-lijst'));
    const stap = parseInt(this.getAttribute('data-stap'), 10) || 10;
    if (!lijst) return;
    const verborgen = Array.from(lijst.querySelectorAll('.tk-verborgen'));
    verborgen.slice(0, stap).forEach(function (r) { r.classList.remove('tk-verborgen'); });
    const rest = verborgen.length - stap;
    if (rest <= 0) this.remove(); else this.textContent = tf('tkToonMeer', { n: Math.min(stap, rest), rest: rest });
  });
  root.querySelectorAll('a.product-link').forEach(function (el) {
    if (el.getAttribute('data-tk-gebonden')) return;
    el.setAttribute('data-tk-gebonden', '1');
    if (!heeftScherm('product-search')) { el.classList.remove('product-link'); return; }
    el.addEventListener('click', function () { showProductDetail(this.getAttribute('data-ean')); });
  });
  vulFotoPlekken(root, '.tk-foto');
}

// -----------------------------------------------------------------
// Telling: kastcontrole voor één locatie -- "de hele kast langs, alles
// scannen", zelfde bedieningspatroon als Scan Usage/Receive Stock (één
// GS1-blok, één regel per fysiek exemplaar). Het verschil met het
// systeemaantal per product wordt server-side bepaald en geboekt, zie
// includes/telling.php.
// -----------------------------------------------------------------
// plank (v1.0.84): alleen de gescande producten vergelijken, zie
// verwerkTelling() $alleenGescand in includes/telling.php.
function showTelling(locatie, kastlocatie, plank) {
  if (!kastlocatie) { showTaken(); return; } // altijd per kast tellen
  setRoute('telling', locatie);
  currentPage = 'telling';
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  renderTellingForm(locatie, kastlocatie || null, !!plank);
}

function renderTellingForm(locatie, kastlocatie, plank) {
  // Titel/subtitel tonen de gekozen kast erbij als deze
  // telling met opzet tot één kast beperkt is (kastlocatie !== null) --
  // zie verwerkTelling() in includes/telling.php voor de matching-logica.
  const titelSuffix = (kastlocatie ? (escapeHtml(locatie) + ' – ' + escapeHtml(kastlocatie)) : escapeHtml(locatie)) + (plank ? ' – ' + escapeHtml(t('tkPlank')) : '');
  let html = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('tlTitle') + titelSuffix + '</h2>';
  if (plank) {
    html += '<div class="bv-melding" style="margin-bottom:1rem">📏 ' + escapeHtml(t('tlPlankHint')) + '</div>';
  } else {
    if (kastlocatie) html += '<p class="form-hint">' + tf('tlKastHint', { kast: kastlocatie }) + '</p>';
    html += '<p class="form-hint">' + t('tlHint') + '</p>';
  }
  html += '<div id="formError" class="login-error" style="display:none;"></div>';
  html += stapHtml(1, t('tlScansLabel'), scanVakHtml('tellingGs1', 'tellingGs1Hint', 'tellingLijst'));
  html += '<div id="onbekendPaneel"></div>';
  html += '<div id="lotPaneel"></div>';
  html += '<div class="edit-actions"><button class="edit-save" id="tellingSubmit">' + t('tlSubmit') + '</button></div>';

  document.getElementById('content').innerHTML = html;
  wire('backBtn', goBack);
  initGs1ScanHint('tellingGs1', 'tellingGs1Hint');
  // Live scanlijst (v1.0.82), zelfde als de andere scanformulieren.
  initScanLijst({ ta: 'tellingGs1', lijst: 'tellingLijst', soort: 'telling', locatie: function () { return locatie; } });
  document.getElementById('tellingGs1').focus();

  const btn = document.getElementById('tellingSubmit');
  // $lotloos/$lotInvoer: zie includes/transacties.php::losLottenOp() en
  // de toelichting bij doSubmit() in renderScanOntvangstForm().
  function doSubmit(omschrijvingen, lotloos, lotInvoer) {
    const errorEl = document.getElementById('formError');
    errorEl.style.display = 'none';
    btn.disabled = true;

    apiPost('api/telling.php', {
      locatie: locatie,
      gs1_raw: document.getElementById('tellingGs1').value,
      omschrijvingen: omschrijvingen || {},
      kastlocatie: kastlocatie || '',
      lot_invoer: lotInvoer || {},
      alleen_gescand: !!plank,
    }, function (result) {
      if (result.onbekend) {
        btn.disabled = false;
        toonOnbekendeBarcodesPaneel('onbekendPaneel', result.onbekendeRegels, function (oms, lotl) {
          doSubmit(oms, lotl, lotInvoer);
        }, true);
        return;
      }
      if (result.lotOntbrekend) {
        btn.disabled = false;
        toonLotOntbrekendPaneel('lotPaneel', result.lotProblemen, function (li) {
          doSubmit(omschrijvingen, lotloos, li);
        });
        return;
      }
      if (result.success === false) {
        btn.disabled = false;
        errorEl.textContent = result.error || t('somethingWrong');
        errorEl.style.display = 'block';
        return;
      }
      renderTellingResultaat(locatie, kastlocatie, result, plank);
    }, function (err) {
      btn.disabled = false;
      errorEl.textContent = err.error || t('somethingWrong');
      errorEl.style.display = 'block';
    });
  }
  btn.addEventListener('click', function () { doSubmit({}, {}, {}); });
}

function renderTellingResultaat(locatie, kastlocatie, result, plank) {
  const titelSuffix = (kastlocatie ? (escapeHtml(locatie) + ' – ' + escapeHtml(kastlocatie)) : escapeHtml(locatie)) + (plank ? ' – ' + escapeHtml(t('tkPlank')) : '');
  let html = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('tlTitle') + titelSuffix + '</h2>';
  html += '<p class="form-hint">' + tf('tlProcessed', { n: result.verwerkt }) + (result.fouten.length ? tf('tlAndErrors', { n: result.fouten.length }) : '') + '.</p>';

  const afwijkingen = (result.regels || []).filter(function (r) { return r.verschil !== 0; });
  if (afwijkingen.length > 0) {
    html += '<table class="naam-boven"><tr><th>' + t('colProduct') + '</th><th>' + t('colSystem') + '</th><th>' + t('colCounted') + '</th><th>' + t('colDifference') + '</th></tr>';
    afwijkingen.forEach(function (r) {
      const teken = r.verschil > 0 ? '+' + r.verschil : String(r.verschil);
      html += '<tr><td>' + escapeHtml(r.naam) + '</td><td>' + r.systeem + '</td><td>' + r.geteld + '</td><td>' + teken + '</td></tr>';
    });
    html += '</table>';
  } else {
    html += '<p class="empty">' + t('tlAllMatched') + '</p>';
  }

  // Gescande producten die wél bekend zijn maar bij een
  // ANDERE, expliciet toegewezen kast horen dan de gekozen kast -- deze
  // zijn met opzet niet meegeteld/geboekt (zie $verkeerdeKast in
  // verwerkTelling(), includes/telling.php), en worden hier apart getoond
  // zodat de laborant ze alsnog naar de juiste kast kan terugleggen.
  if (result.verkeerdeKast && result.verkeerdeKast.length) {
    html += '<div class="section-title" style="margin-top:1rem;">' + t('tlVerkeerdeKastTitel') + '</div>';
    html += '<p class="form-hint">' + t('tlVerkeerdeKastHint') + '</p>';
    html += '<table class="naam-boven"><tr><th>' + t('colProduct') + '</th><th>' + t('tlVerkeerdeKastWerkelijk') + '</th></tr>';
    result.verkeerdeKast.forEach(function (r) {
      html += '<tr><td>' + escapeHtml(r.naam || r.ean) + '</td><td>' + escapeHtml(r.werkelijkeKast || '-') + '</td></tr>';
    });
    html += '</table>';
  }

  // V2 stap 1c: producten die hier lagen maar volgens Stocuro in een andere
  // kast: meegeteld en uit die kast hierheen verplaatst.
  if (result.verplaatst && result.verplaatst.length) {
    html += '<div class="section-title" style="margin-top:1rem;">' + t('tlVerplaatstTitel') + '</div>';
    html += '<p class="form-hint">' + t('tlVerplaatstHint') + '</p><div class="bv-paklijst">';
    result.verplaatst.forEach(function (r) {
      html += tkRij(r.ean, r.naam, '<div class="bv-route"><span>📦 ' + escapeHtml(r.vanKast || t('tlZonderKast')) + '</span><span class="bv-route-pijl">→</span><span>📍 ' + escapeHtml(kastlocatie || '') + '</span></div>', '<strong class="tk-aantal">' + r.aantal + '×</strong>');
    });
    html += '</div>';
  }
  if (result.fouten && result.fouten.length) {
    html += '<div class="section-title" style="margin-top:1rem;">' + t('tlUnreadable') + '</div><pre>' + escapeHtml(result.fouten.join('\n')) + '</pre>';
  }
  if (result.logistiekBeheerd && result.logistiekBeheerd.length) {
    html += '<p class="form-hint">' + escapeHtml(tf('lgBeheerd', { namen: result.logistiekBeheerd.map(function (r) { return r.naam; }).join(', ') })) + '</p>';
  }
  html += '<div class="edit-actions">' + (plank ? '<button class="edit-save" id="tlNogPlank">📏 ' + t('tlNogEenPlank') + '</button>' : '')
    + '<button class="edit-cancel" id="tlNaarTaken">' + t('tlNaarTaken') + '</button></div>';

  document.getElementById('content').innerHTML = html;
  wire('backBtn', goBack);
  wire('tlNogPlank', function () { showTelling(locatie, kastlocatie, true); });
  wire('tlNaarTaken', function () { showTaken('laborant'); });
  vulFotoPlekken(document.getElementById('content'), '.tk-foto');
}

// -----------------------------------------------------------------
// Inventarisatie (Beheerder-taken): één kast leegscannen en daarmee voor
// elk gescand product de kastlocatie + max vastleggen en de voorraad
// boeken. Twee stappen: Controleren (niets opgeslagen) en Opslaan. Zie
// includes/inventarisatie.php.
// -----------------------------------------------------------------
let inventarisatieStaat = null;

function showInventarisatie(vorigeLocatie) {
  setRoute('inventarisatie');
  currentPage = 'inventarisatie';
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  fetchLocaties(function (locRows) { renderInventarisatieForm(locRows, vorigeLocatie || null); });
}

function renderInventarisatieForm(locRows, startLocatie) {
  const locaties = actieveLocatieNamen(locRows || []);
  const gekozen = startLocatie && locaties.indexOf(startLocatie) !== -1 ? startLocatie : locaties[0];
  inventarisatieStaat = { locRows: locRows, locatie: gekozen, kast: '', gs1: '', omschrijvingen: {}, lotInvoer: {}, aanvullen: false };

  let html = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('ivTitel') + '</h2>';
  html += '<div id="formError" class="login-error" style="display:none;"></div>';
  // v1.0.82: stapkaarten + live scanlijst, zelfde opbouw als de scanformulieren.
  html += stapHtml(1, t('colLocation'), keuzeknoppenHtml('ivLocatie', locaties, gekozen));
  html += stapHtml(2, t('ivKastLabel'), '<div id="ivKastGroep"><div id="ivKastPaneel"></div>'
    + '<div style="margin-top:0.5rem;"><label for="ivNieuweKast" style="display:inline;font-weight:normal;">' + t('ivNieuweKast') + '</label> '
    + '<input type="text" id="ivNieuweKast" maxlength="100" placeholder="' + escapeAttr(t('ivNieuweKastPlaceholder')) + '" style="width:12rem;"></div></div>'
    // Aanvullen (v1.0.74): kast in delen inventariseren.
    + '<div class="form-group" style="margin-top:0.75rem;"><label style="font-weight:normal;"><input type="checkbox" id="ivAanvullen"> ' + t('ivAanvullen') + '</label>'
    + '<p class="form-hint">' + t('ivAanvullenUitleg') + '</p></div>');
  html += stapHtml(3, t('tlScansLabel'), '<p class="form-hint" style="margin-top:0">' + t('ivScanHint') + '</p>' + scanVakHtml('ivGs1', 'ivGs1Hint', 'ivLijst'));
  html += '<div id="onbekendPaneel"></div>';
  html += '<div class="edit-actions"><button class="edit-save" id="ivControleren">' + t('ivControleren') + '</button></div>';

  document.getElementById('content').innerHTML = html;
  wire('backBtn', goBack);
  initGs1ScanHint('ivGs1', 'ivGs1Hint');
  initScanLijst({ ta: 'ivGs1', lijst: 'ivLijst', soort: 'telling', locatie: function () { return document.getElementById('ivLocatie').value; }, locatieKnoppen: ['ivLocatie'] });

  function laadKasten(locatie) {
    inventarisatieStaat.locatie = locatie;
    inventarisatieStaat.kast = '';
    document.getElementById('ivNieuweKast').value = '';
    const paneel = document.getElementById('ivKastPaneel');
    paneel.innerHTML = '<p class="form-hint">' + t('loading') + '</p>';
    StocuroRun.withSuccessHandler(function (kasten) {
      const p = document.getElementById('ivKastPaneel');
      if (!p || inventarisatieStaat.locatie !== locatie) return;
      p.innerHTML = keuzeknoppenHtml('ivKast', kasten || [], '');
      bindKeuzeknoppen('ivKast', function (waarde) {
        inventarisatieStaat.kast = waarde;
        document.getElementById('ivNieuweKast').value = '';
      });
    }).withFailureHandler(function () {
      const p = document.getElementById('ivKastPaneel');
      if (p) p.innerHTML = '<p class="empty">' + t('hwLoadError') + '</p>';
    }).getInventarisatieKastlocaties(locatie);
  }

  bindKeuzeknoppen('ivLocatie', laadKasten);
  if (gekozen) laadKasten(gekozen);

  document.getElementById('ivNieuweKast').addEventListener('input', function () {
    const v = this.value.trim();
    if (v === '') return;
    inventarisatieStaat.kast = v;
    const knoppen = document.getElementById('ivKastKnoppen');
    if (knoppen) knoppen.querySelectorAll('.keuzeknop').forEach(function (b) { b.classList.remove('active'); });
  });

  const btn = document.getElementById('ivControleren');
  function doControleren(omschrijvingen) {
    const errorEl = document.getElementById('formError');
    errorEl.style.display = 'none';
    const staat = inventarisatieStaat;
    const nieuweKast = document.getElementById('ivNieuweKast').value.trim();
    if (nieuweKast !== '') staat.kast = nieuweKast;
    staat.gs1 = document.getElementById('ivGs1').value;
    staat.aanvullen = document.getElementById('ivAanvullen').checked;
    staat.omschrijvingen = omschrijvingen || {};
    if (!staat.kast) {
      errorEl.textContent = t('ivKiesKast');
      errorEl.style.display = 'block';
      return;
    }
    btn.disabled = true;
    apiPost('api/inventarisatie.php', {
      actie: 'voorbeeld', locatie: staat.locatie, kastlocatie: staat.kast,
      gs1_raw: staat.gs1, omschrijvingen: staat.omschrijvingen, aanvullen: staat.aanvullen,
    }, function (result) {
      btn.disabled = false;
      if (result.onbekend) {
        toonOnbekendeBarcodesPaneel('onbekendPaneel', result.onbekendeRegels, function (oms) { doControleren(oms); });
        return;
      }
      renderInventarisatieControle(result);
    }, function (err) {
      btn.disabled = false;
      errorEl.textContent = err.error || t('somethingWrong');
      errorEl.style.display = 'block';
    });
  }
  btn.addEventListener('click', function () { doControleren({}); });
}

function inventarisatieTitel(staat) {
  return t('ivTitel') + ' — ' + escapeHtml(staat.locatie) + (staat.kast ? ' – ' + escapeHtml(staat.kast) : '');
}

function renderInventarisatieControle(voorbeeld) {
  const staat = inventarisatieStaat;
  let html = '<h2>' + inventarisatieTitel(staat) + '</h2>';
  html += '<div class="section-title">' + t('ivControleTitel') + '</div>';
  html += '<p class="form-hint">' + t('ivControleHint') + '</p>';
  html += '<p class="form-hint">' + t('ivMinHint') + '</p>';
  if (voorbeeld.aanvullen) html += '<p class="form-hint" style="color:#856404;"><b>' + t('ivAanvullenHint') + '</b></p>';
  if (voorbeeld.regels.some(function (r) { return r.andereKast; })) html += '<p class="form-hint" style="color:#856404;"><b>' + t('ivAndereKastHint') + '</b></p>';
  html += '<div id="formError" class="login-error" style="display:none;"></div>';

  if (voorbeeld.regels.length === 0 && voorbeeld.nieuweArtikelen.length === 0) {
    html += '<p class="empty">' + t('ivNiets') + '</p>';
  } else if (voorbeeld.regels.length > 0) {
    html += '<table class="naam-boven"><tr><th>' + t('colProduct') + '</th><th>' + t('colCurrent') + '</th><th>' + t('colCounted') + '</th><th>' + t('colMax') + '</th><th>' + t('ivColNieuweMax') + '</th><th>' + t('ivColMin') + '</th>'
      + '<th>' + t('ivColHuidigeKast') + '</th></tr>';
    voorbeeld.regels.forEach(function (r) {
      let kastCel = escapeHtml(r.huidigeKast || '-');
      // Ook in een andere kast (v1.0.75): standaard bijtellen bij de vaste
      // kast (max = huidige max + gescand); "verhuizen" = oude gedrag.
      const standaardMax = r.andereKast ? r.huidigeMax + r.bijgescand : r.geteld;
      if (r.andereKast) {
        kastCel = '<span class="kastlocatie-badge" style="background:#fff3cd;color:#856404;">⚠️ ' + escapeHtml(tf('ivAndereKast', { kast: r.huidigeKast })) + '</span>'
          + '<br><label style="font-weight:normal;"><input type="checkbox" class="iv-verhuis" data-ean="' + escapeAttr(r.ean) + '"> ' + t('ivVerhuizen') + '</label>';
      }
      // Aanvullen / andere kast: "huidig + gescand = totaal" laten zien.
      const geteldCel = r.opgeteld ? Math.max(0, r.systeemVoorraad) + ' + ' + r.bijgescand + ' = <b>' + r.geteld + '</b>' : String(r.geteld);
      // (v1.1.3) Producten uit een andere kast worden niet meer bijgeteld:
      // deze kast krijgt eigen min/max; "verhuizen" verandert de getallen niet.
      html += '<tr><td>' + escapeHtml(r.naam) + '</td><td>' + r.systeemVoorraad + '</td><td class="iv-geteld" data-ean="' + escapeAttr(r.ean) + '">' + geteldCel + '</td><td>' + r.huidigeMax + '</td>'
        + '<td><input type="number" min="0" step="1" class="iv-max" data-ean="' + escapeAttr(r.ean) + '" value="' + standaardMax + '" style="width:5rem;"></td>'
        // Nieuwe min standaard = nieuwe max; volgt de max tot de min zelf
        // wordt aangepast, zie de listeners hieronder.
        + '<td><input type="number" min="0" step="1" class="iv-min" data-ean="' + escapeAttr(r.ean) + '" value="' + standaardMax + '" placeholder="' + r.huidigeMin + '" style="width:5rem;"></td>'
        + '<td>' + kastCel + '</td></tr>';
    });
    html += '</table>';
  }

  if (voorbeeld.nieuweArtikelen.length > 0) {
    html += '<div class="section-title" style="margin-top:1rem;">' + t('ivNieuweArtikelen') + '</div>';
    html += '<table><tr><th>' + t('colBarcode') + '</th><th>' + t('colProduct') + '</th><th>' + t('colCounted') + '</th></tr>';
    voorbeeld.nieuweArtikelen.forEach(function (r) {
      html += '<tr><td><code>' + escapeHtml(r.code) + '</code></td><td>' + escapeHtml(r.omschrijving) + '</td><td>' + r.geteld + '</td></tr>';
    });
    html += '</table>';
  }

  if (voorbeeld.logistiekBeheerd && voorbeeld.logistiekBeheerd.length) {
    html += '<p class="form-hint">' + escapeHtml(tf('lgBeheerd', { namen: voorbeeld.logistiekBeheerd.map(function (r) { return r.naam; }).join(', ') })) + '</p>';
  }

  if (voorbeeld.nietAangetroffen.length > 0) {
    html += '<div class="section-title" style="margin-top:1rem;">' + t('ivNietAangetroffen') + '</div>';
    html += '<p class="form-hint">' + t('ivNietAangetroffenHint') + '</p>';
    html += '<table class="naam-boven"><tr><th>' + t('colProduct') + '</th><th>' + t('colCurrent') + '</th><th>' + t('colMax') + '</th><th>' + t('ivWeghalen') + '</th></tr>';
    voorbeeld.nietAangetroffen.forEach(function (r) {
      html += '<tr><td>' + escapeHtml(r.naam) + '</td><td>' + r.systeemVoorraad + '</td><td>' + r.huidigeMax + '</td>'
        + '<td><input type="checkbox" class="iv-weghalen" data-ean="' + escapeAttr(r.ean) + '"></td></tr>';
    });
    html += '</table>';
  }

  html += '<div id="lotPaneel"></div>';
  html += '<div class="edit-actions"><button class="action-btn" id="ivTerug">' + t('ivTerug') + '</button> '
    + '<button class="edit-save" id="ivOpslaan"' + (voorbeeld.regels.length === 0 && voorbeeld.nieuweArtikelen.length === 0 ? ' disabled' : '') + '>' + t('ivOpslaan') + '</button></div>';

  document.getElementById('content').innerHTML = html;

  // Min volgt de max zolang de min niet met de hand is gewijzigd.
  document.querySelectorAll('.iv-min').forEach(function (inp) {
    inp.addEventListener('input', function () { inp.dataset.handmatig = '1'; });
  });
  document.querySelectorAll('.iv-max').forEach(function (inp) {
    inp.addEventListener('input', function () {
      const minInp = document.querySelector('.iv-min[data-ean="' + inp.getAttribute('data-ean') + '"]');
      if (minInp && minInp.dataset.handmatig !== '1') minInp.value = inp.value;
    });
  });
  // Verhuizen aan/uit: geteld en de voorgestelde max/min omrekenen.
  document.querySelectorAll('.iv-verhuis').forEach(function (cb) {
    cb.addEventListener('change', function () {
      const ean = cb.getAttribute('data-ean');
      const r = voorbeeld.regels.find(function (x) { return x.ean === ean; });
      if (!r) return;
      const cel = document.querySelector('.iv-geteld[data-ean="' + ean + '"]');
      if (cel) cel.innerHTML = (cb.checked || !r.opgeteld) ? String(r.bijgescand) : Math.max(0, r.systeemVoorraad) + ' + ' + r.bijgescand + ' = <b>' + r.geteld + '</b>';
      const maxInp = document.querySelector('.iv-max[data-ean="' + ean + '"]');
      if (maxInp) {
        maxInp.value = cb.checked ? r.bijgescand : r.huidigeMax + r.bijgescand;
        maxInp.dispatchEvent(new Event('input'));
      }
    });
  });

  document.getElementById('ivTerug').addEventListener('click', function () {
    const bewaard = inventarisatieStaat;
    renderInventarisatieForm(bewaard.locRows, bewaard.locatie);
    // Scans en gekozen kast terugzetten, zodat er niets opnieuw gescand hoeft te worden.
    inventarisatieStaat.kast = bewaard.kast;
    document.getElementById('ivGs1').value = bewaard.gs1;
    document.getElementById('ivGs1').dispatchEvent(new Event('input')); // scanlijst bijwerken
    if (bewaard.kast) document.getElementById('ivNieuweKast').value = bewaard.kast;
    inventarisatieStaat.aanvullen = bewaard.aanvullen;
    document.getElementById('ivAanvullen').checked = !!bewaard.aanvullen;
  });

  const btn = document.getElementById('ivOpslaan');
  function doOpslaan(lotInvoer) {
    const errorEl = document.getElementById('formError');
    errorEl.style.display = 'none';
    const max = {};
    let ongeldig = false;
    document.querySelectorAll('.iv-max').forEach(function (inp) {
      const n = parseInt(inp.value, 10);
      if (isNaN(n) || n < 0) ongeldig = true; else max[inp.getAttribute('data-ean')] = n;
    });
    const min = {};
    document.querySelectorAll('.iv-min').forEach(function (inp) {
      if (inp.value.trim() === '') return;
      const n = parseInt(inp.value, 10);
      const ean = inp.getAttribute('data-ean');
      if (isNaN(n) || n < 0 || (max[ean] !== undefined && n > max[ean])) ongeldig = true; else min[ean] = n;
    });
    if (ongeldig) {
      errorEl.textContent = t('ivOngeldig');
      errorEl.style.display = 'block';
      return;
    }
    const weghalen = [];
    document.querySelectorAll('.iv-weghalen:checked').forEach(function (cb) { weghalen.push(cb.getAttribute('data-ean')); });
    const verhuizen = [];
    document.querySelectorAll('.iv-verhuis:checked').forEach(function (cb) { verhuizen.push(cb.getAttribute('data-ean')); });
    btn.disabled = true;
    apiPost('api/inventarisatie.php', {
      actie: 'verwerk', locatie: staat.locatie, kastlocatie: staat.kast, gs1_raw: staat.gs1,
      omschrijvingen: staat.omschrijvingen, lot_invoer: lotInvoer || {}, max: max, min: min, weghalen: weghalen, verhuizen: verhuizen, aanvullen: staat.aanvullen,
    }, function (result) {
      if (result.lotOntbrekend) {
        btn.disabled = false;
        toonLotOntbrekendPaneel('lotPaneel', result.lotProblemen, function (li) { doOpslaan(li); });
        return;
      }
      if (!result.success) {
        btn.disabled = false;
        errorEl.textContent = result.error || t('somethingWrong');
        errorEl.style.display = 'block';
        return;
      }
      renderInventarisatieResultaat(result);
    }, function (err) {
      btn.disabled = false;
      errorEl.textContent = err.error || t('somethingWrong');
      errorEl.style.display = 'block';
    });
  }
  btn.addEventListener('click', function () { doOpslaan({}); });
}

function renderInventarisatieResultaat(result) {
  const staat = inventarisatieStaat;
  let html = '<h2>' + inventarisatieTitel(staat) + '</h2>';
  html += '<p class="form-hint">' + tf('ivKlaar', { n: (result.maxGezet || []).length, c: result.verwerkt })
    + (result.weggehaald ? ' ' + tf('ivWeggehaald', { n: result.weggehaald }) : '') + '</p>';

  const afwijkingen = (result.regels || []).filter(function (r) { return r.verschil !== 0; });
  if (afwijkingen.length > 0) {
    html += '<table class="naam-boven"><tr><th>' + t('colProduct') + '</th><th>' + t('colSystem') + '</th><th>' + t('colCounted') + '</th><th>' + t('colDifference') + '</th></tr>';
    afwijkingen.forEach(function (r) {
      const teken = r.verschil > 0 ? '+' + r.verschil : String(r.verschil);
      html += '<tr><td>' + escapeHtml(r.naam) + '</td><td>' + r.systeem + '</td><td>' + r.geteld + '</td><td>' + teken + '</td></tr>';
    });
    html += '</table>';
  }
  if (result.fouten && result.fouten.length) {
    html += '<div class="section-title" style="margin-top:1rem;">' + t('tlUnreadable') + '</div><pre>' + escapeHtml(result.fouten.join('\n')) + '</pre>';
  }
  html += '<div class="edit-actions"><button class="action-btn" id="ivNaarTaken">' + t('ivNaarTaken') + '</button> '
    + '<button class="edit-save" id="ivVolgende">' + t('ivVolgendeKast') + '</button></div>';

  document.getElementById('content').innerHTML = html;
  document.getElementById('ivNaarTaken').addEventListener('click', function () { showTaken(); });
  document.getElementById('ivVolgende').addEventListener('click', function () { showInventarisatie(staat.locatie); });
}

// -----------------------------------------------------------------
// Afboekingen: historisch overzicht van vervallen (over datum) voorraad
// en tekorten uit kastcontrole (niet teruggevonden bij tellen). De
// "afgehandeld"-kant van Tasks (showTakenLaborant() hierboven toont wat er nog
// open staat, dit toont wat er al is afgeboekt) -- zie
// includes/dashboards.php::getAfboekingenOverzicht().
// -----------------------------------------------------------------
// Onthoud de laatst gekozen periode zodat een terugkeer naar
// dit scherm (of een her-render na filterwissel) niet steeds terugvalt op
// 'totaal'. Puur in-memory (geen browser-opslag, zie artifact-regels).
let afboekingenPeriode = 'totaal';
const AFBOEKINGEN_PERIODES = ['1m', '3m', '6m', '1j', '2j', 'totaal'];

function showAfboekingen(periode) {
  if (periode) afboekingenPeriode = periode;
  setRoute('afboekingen');
  currentPage = 'afboekingen';
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  StocuroRun.withSuccessHandler(renderAfboekingen).getAfboekingenOverzicht(afboekingenPeriode);
}

function renderAfboekingenTabel(regels, kolomExtra) {
  if (regels.length === 0) return '<p class="empty">' + t('noneRecorded') + '</p>';
  let html = '<table><tr><th>' + t('colDate') + '</th><th>' + t('colProduct') + '</th>' + (kolomExtra ? '<th>' + t('colLot') + '</th><th>' + t('colExpiryDate') + '</th>' : '') + '<th>' + t('colLocation') + '</th><th>' + t('colQty') + '</th><th>' + t('colValue') + '</th></tr>';
  regels.forEach(function (r) {
    html += '<tr><td>' + escapeHtml(String(r.tijdstempel).substring(0, 10)) + '</td><td><a class="product-link" data-ean="' + escapeAttr(r.ean) + '">' + escapeHtml(r.productnaam || r.ean) + '</a></td>'
      + (kolomExtra ? '<td>' + escapeHtml(r.lot || '-') + '</td><td>' + escapeHtml(r.vervaldatum ? String(r.vervaldatum).substring(0, 10) : '-') + '</td>' : '')
      + '<td>' + escapeHtml(r.locatie) + '</td><td>' + r.hoeveelheid + '</td><td>€' + r.waarde.toFixed(2) + '</td></tr>';
  });
  html += '</table>';
  return html;
}

function renderAfboekingen(data) {
  if (data.error) {
    document.getElementById('content').innerHTML = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('errorLabel') + ': ' + data.error + '</h2>';
    wire('backBtn', goBack);
    return;
  }

  let html = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('writeOffs') + '</h2>';
  html += usageTabsHtml('afboekingen');
  html += '<p class="form-hint">' + t('woHint') + '</p>';

  // Periode-knoppenrij. De actief-gemarkeerde knop is de
  // periode waar de zojuist ontvangen 'data' ook daadwerkelijk bij hoort
  // (data.periode, komt van getAfboekingenOverzicht()) i.p.v. het lokale
  // afboekingenPeriode-geheugen -- die twee horen altijd gelijk te zijn,
  // maar dit voorkomt een verkeerd-gemarkeerde knop als dat ooit uit de pas loopt.
  html += '<div class="periode-filter">';
  AFBOEKINGEN_PERIODES.forEach(function (p) {
    const actief = (data.periode || 'totaal') === p ? ' periode-actief' : '';
    html += '<button class="action-btn periode-btn' + actief + '" data-periode="' + p + '">' + t('woPeriode_' + p) + '</button> ';
  });
  html += '</div>';

  html += '<div class="section-title">' + tf('woExpiredTitle', { units: data.vervallen.totaalAantal, value: '€' + data.vervallen.totaalWaarde.toFixed(2) }) + '</div>';
  html += renderAfboekingenTabel(data.vervallen.regels, true);

  html += '<div class="section-title" style="margin-top:1.5rem;">' + tf('woShortageTitle', { units: data.tekorten.totaalAantal, value: '€' + data.tekorten.totaalWaarde.toFixed(2) }) + '</div>';
  html += renderAfboekingenTabel(data.tekorten.regels, false);

  document.getElementById('content').innerHTML = html;
  wire('backBtn', goBack);
  document.querySelectorAll('.periode-btn').forEach(function (btn) {
    btn.addEventListener('click', function () { showAfboekingen(this.getAttribute('data-periode')); });
  });
  document.querySelectorAll('.product-link').forEach(function (el) {
    el.addEventListener('click', function () { showProductDetail(this.getAttribute('data-ean')); });
  });
  wireUsageTabs();
}

function showProductDetail(ean) {
  setRoute('product', ean);
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  StocuroRun.withSuccessHandler(renderProductDetail).getProductDetail(ean);
}

// Productpagina: grafiek historisch verbruik. Handgerolde SVG-
// staafdiagram, geen externe chart-library -- deze app laadt bewust geen
// CDN-scripts (zelfde reden als code128Svg() verderop in dit bestand voor
// de barcode-generator: self-hosted zonder gegarandeerde internettoegang
// op de klantserver). `data` is de output van getProductVerbruikPerMaand()
// (includes/artikelen.php): een array van {maand: 'JJJJ-MM', hoeveelheid},
// altijd 12 aaneengesloten maanden, oudste eerst.
function verbruikChartSvg(data) {
  const breedte = 700, hoogte = 180;
  const padLinks = 10, padOnder = 28, padBoven = 16, padRechts = 10;
  const plotBreedte = breedte - padLinks - padRechts;
  const plotHoogte = hoogte - padBoven - padOnder;
  const max = Math.max.apply(null, data.map(function (d) { return d.hoeveelheid; }).concat([1]));
  const stap = plotBreedte / data.length;
  const barBreedte = stap * 0.6;

  let svg = '<svg viewBox="0 0 ' + breedte + ' ' + hoogte + '" xmlns="http://www.w3.org/2000/svg" class="verbruik-chart">';
  svg += '<line x1="' + padLinks + '" y1="' + (padBoven + plotHoogte) + '" x2="' + (padLinks + plotBreedte) + '" y2="' + (padBoven + plotHoogte) + '" stroke="#ccc"/>';

  data.forEach(function (d, i) {
    const barHoogte = max > 0 ? (d.hoeveelheid / max) * (plotHoogte - 18) : 0;
    const x = padLinks + i * stap + (stap - barBreedte) / 2;
    const y = padBoven + plotHoogte - barHoogte;
    svg += '<rect x="' + x.toFixed(1) + '" y="' + y.toFixed(1) + '" width="' + barBreedte.toFixed(1) + '" height="' + Math.max(barHoogte, 0).toFixed(1) + '" fill="#667eea" rx="2">'
      + '<title>' + escapeHtml(d.maand) + ': ' + d.hoeveelheid + '</title></rect>';
    if (d.hoeveelheid > 0) {
      svg += '<text x="' + (x + barBreedte / 2).toFixed(1) + '" y="' + (y - 3).toFixed(1) + '" font-size="9" text-anchor="middle" fill="#333">' + d.hoeveelheid + '</text>';
    }
    // Korte maandnotatie (MM/JJ) i.p.v. de volle 'JJJJ-MM' -- zelfde
    // platte-string-aanpak als de rest van deze app (geen locale-afhankelijke
    // maandnamen), en past ruim genoeg voor 12 staven naast elkaar.
    const kortLabel = d.maand.slice(5, 7) + '/' + d.maand.slice(2, 4);
    svg += '<text x="' + (x + barBreedte / 2).toFixed(1) + '" y="' + (padBoven + plotHoogte + 14).toFixed(1) + '" font-size="9" text-anchor="middle" fill="#666">' + kortLabel + '</text>';
  });

  svg += '</svg>';
  return svg;
}

function renderProductDetail(data) {
  if (data.error) {
    document.getElementById('content').innerHTML = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('errorLabel') + ': ' + data.error + '</h2>';
    wire('backBtn', goBack);
    return;
  }

  let html = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button>';

  const photoHtml = data.foto
    ? '<img class="product-photo" data-fullsrc="' + escapeAttr(data.foto) + '" src="' + escapeAttr(data.foto) + '" alt="Foto ' + escapeAttr(data.naam) + '">'
    : '<div class="product-photo-placeholder">' + t('noPhoto') + '</div>';

  html += '<div class="product-header">';
  html += photoHtml;
  html += '<div class="product-header-text">';
  html += '<h1>' + escapeHtml(data.naam) + (magProductBewerken() ? '<button class="edit-btn" id="editProductBtn">' + t('pdEdit') + '</button>' : '')
    + (heeftScherm('artikel-toevoegen') ? '<button class="edit-btn" id="duplicateProductBtn">' + t('pdDuplicate') + '</button>' : '')
    + '</h1>';
  html += '<div class="product-info">';
  html += '<div class="info-box"><div class="info-label">' + t('colEan') + '</div><div class="info-value">' + data.ean + '</div></div>';
  html += '<div class="info-box"><div class="info-label">' + t('colCategoryLabel') + '</div><div class="info-value">' + escapeHtml(data.categorie || '-')
    + (data.categorie === 'Voerdraad' ? ' <a class="merk-link vd-gids-link" onclick="showVoerdraden()">' + t('vdTab') + '</a>' : '') + '</div></div>';
  html += '<div class="info-box"><div class="info-label">' + t('colOrderType') + '</div><div class="info-value">' + escapeHtml(data.besteltype ? orderTypeLabel(data.besteltype) : '-') + '</div></div>';
  // Als de producentnaam op deze productkaart matcht met een bekende
  // producent (includes/producenten.php::vindProducentVoorNaam(), op
  // naam, case-insensitief), toon dan een link naar diens contactkaart --
  // anders gewoon platte tekst, precies zoals voorheen.
  const producentWaarde = data.producentInfo
    ? escapeHtml(data.producent) + ' <a class="producent-link" data-producent-id="' + data.producentInfo.id + '">(' + t('pdManufacturerContact') + ')</a>'
    : escapeHtml(data.producent || '-');
  html += '<div class="info-box"><div class="info-label">' + t('colManufacturerLabel') + '</div><div class="info-value">' + producentWaarde + '</div></div>';
  html += '<div class="info-box"><div class="info-label">' + t('colMerk') + '</div><div class="info-value">' + (data.merk ? merkLinkHtml(data.merk) : '-') + '</div></div>';
  html += '<div class="info-box"><div class="info-label">' + t('colArticleNumber') + '</div><div class="info-value">' + escapeHtml(data.artikelRef || '-') + '</div></div>';
  // : GS1-code en de "Print label"-knop horen niet meer
  // bij productgegevens (EAN/doos-EAN hieronder blijven wel gewoon
  // zichtbaar -- dat is de identificatie die logistiek/laboranten nodig
  // hebben, de ruwe GS1-scanstring en het printen van een los label niet).
  if (data.eenhedenPerDoos) {
    html += '<div class="info-box"><div class="info-label">' + t('apDoosEan') + '</div><div class="info-value">' + escapeHtml(data.doosEan || '-') + '</div></div>';
    html += '<div class="info-box"><div class="info-label">' + t('apEenhedenPerDoos') + '</div><div class="info-value">' + data.eenhedenPerDoos + '</div></div>';
  }
  if (data.logistiekCode) {
    // Stuks per interne code (migratie 054): "10000548: doos à 25 stuks".
    const logistiekEenheid = data.logistiekEenheden
      ? tf('pdLogistiekPerDoos', { n: data.logistiekEenheden })
      : t('pdLogistiekPerStuk');
    html += '<div class="info-box"><div class="info-label">' + t('apLogistiekCode') + '</div><div class="info-value">' + escapeHtml(data.logistiekCode) + ': ' + escapeHtml(logistiekEenheid) + '</div></div>';
  }
  // Productpagina: alles zichtbaar, ook op het scanaccount (v1.0.76).
  html += '<div class="info-box"><div class="info-label">' + t('colPricePerUnit') + '</div><div class="info-value">€' + data.prijs.toFixed(2) + '</div></div>';
  html += '<div class="info-box"><div class="info-label">' + t('colTotalStockValue') + '</div><div class="info-value">€' + data.totaalWaarde.toFixed(2) + '</div></div>';
  if (data.orderStatus) {
    html += '<div class="info-box"><div class="info-label">' + t('colOrder') + '</div><div class="info-value">' + statusBadgeHtml(data.orderStatus) + '</div></div>';
  }
  html += '</div></div></div>';

  // Prominente banner als dit artikel
  // niet Actief is -- 'Niet leverbaar' (tijdelijk, met optionele
  // vervanger-link) of 'Niet meer in gebruik' (blijvend). De status zelf
  // wijzig je op het bewerkscherm (renderProductEdit()), hier alleen een
  // duidelijke melding + snelle link naar dat scherm en, indien ingesteld,
  // naar het vervangende artikel.
  if (data.status && data.status !== 'Actief') {
    const isNietLeverbaar = data.status === 'Niet leverbaar';
    const bannerKleur = isNietLeverbaar ? '#fff3cd' : '#e2e3e5';
    const bannerRand = isNietLeverbaar ? '#ffca6b' : '#adb5bd';
    html += '<div style="background:' + bannerKleur + '; border:1px solid ' + bannerRand + '; border-radius:4px; padding:12px 16px; margin-bottom:16px;">';
    html += '<strong>' + (isNietLeverbaar ? t('pdNietLeverbaar') : t('pdNietMeerInGebruik')) + '</strong>';
    if (isNietLeverbaar) {
      html += '<div style="margin-top:4px;">' + (data.vervangendArtikelNaam
        ? tf('pdVervangenDoor', { naam: '<a class="product-vervanger-link" data-ean-vervanger="' + escapeAttr(data.vervangendArtikelEan) + '">' + escapeHtml(data.vervangendArtikelNaam) + '</a>' })
        : t('pdNogGeenVervanger')) + '</div>';
    }
    if (magProductBewerken()) html += '<div style="margin-top:6px;"><a class="status-edit-link" style="cursor:pointer; text-decoration:underline;">' + t('pdStatusWijzigen') + '</a></div>';
    html += '</div>';
  }

  if (data.categorieSpecs && data.categorieSpecs.length > 0) {
    html += '<div class="section-title">' + t('pdSpecs') + '</div><div class="specs-grid">';
    data.categorieSpecs.forEach(spec => {
      html += '<div class="spec-box"><div class="spec-label">' + escapeHtml(spec.label) + '</div><div class="spec-value">' + escapeHtml(String(spec.value)) + '</div></div>';
    });
    html += '</div>';
  }

  html += '<div class="section-title">' + t('pdStockByLocation') + '</div><table><tr><th>' + t('colLocation') + '</th><th>' + t('colCabinet') + '</th><th>' + t('colCurrent') + '</th><th>' + t('colMin') + '</th><th>' + t('colMax') + '</th><th>' + t('colValue') + '</th><th>' + t('colStatus') + '</th><th>' + t('pdAdvies') + '</th>' + (magHertellen() ? '<th></th>' : '') + '</tr>';
  data.voorraad_per_locatie.forEach(item => {
    // Alle kasten van het product op deze locatie (v1.1.5), noodvoorraad gemarkeerd.
    const kastenMetNaam = (item.kasten || []).filter(function (k) { return k.kast; });
    const kastlocHtml = kastenMetNaam.length
      ? kastenMetNaam.map(function (k) { return '<span class="kastlocatie-badge' + (k.nood ? ' nood' : '') + '">' + escapeHtml(k.kast) + (k.nood ? ' 🚨' : '') + '</span>'; }).join(' ')
      : (item.kastlocatie ? '<span class="kastlocatie-badge">' + escapeHtml(item.kastlocatie) + '</span>' : '-');
    // Het aggregaat-overzicht (Min/Max Advies) verbergt no-op-
    // en genegeerde voorstellen, maar hier op de productdetailpagina laten
    // we altijd zien wat er speelt -- inclusief "al optimaal" en "te weinig
    // data", zodat hier niets gemist wordt (zie getProductDetail()).
    // Kamers hebben geen eigen minimum
    // meer -- item.isBerging (van getProductDetail()) bepaalt of de
    // advies-vergelijking en de Min-kolom het minimum meenemen (Berging)
    // of niet (kamers, waar 'min' altijd 0/n.v.t. is).
    let adviesHtml = '<span class="muted">' + t('pdAdviesGeen') + '</span>';
    if (item.minmaxAdvies) {
      if (item.minmaxAdvies.status === 'ok') {
        const gelijk = item.isBerging
          ? (item.minmaxAdvies.adviesMin === item.min && item.minmaxAdvies.adviesMax === item.max)
          : (item.minmaxAdvies.adviesMax === item.max);
        if (gelijk) {
          adviesHtml = '<span class="muted">' + t('pdAdviesOptimaal') + '</span>';
        } else if (item.isBerging) {
          adviesHtml = '<strong>' + item.minmaxAdvies.adviesMin + ' / ' + item.minmaxAdvies.adviesMax + '</strong>';
        } else {
          adviesHtml = '<strong>' + item.minmaxAdvies.adviesMax + '</strong>';
        }
      }
    }
    const minCel = minCelHtml(item.isBerging, item.min);
    html += '<tr><td>' + escapeHtml(item.locatie) + '</td><td>' + kastlocHtml + '</td><td><strong>' + item.huidig + '</strong></td><td>' + minCel + '</td><td>' + item.max + '</td><td>€' + item.waarde.toFixed(2) + '</td><td>' + statusBadgeHtml(item.status) + '</td><td>' + adviesHtml + '</td>'
      // Hertellen (v1.0.79); niet voor een door Logistiek beheerd magazijn.
      + (magHertellen() ? '<td>' + ((item.isBerging && window.CURRENT_USER && window.CURRENT_USER.logistiekMagazijn && String(data.besteltype || '').indexOf('Automatisch') !== -1) ? '' : hertelKnopHtml(data.ean, item.locatie)) + '</td>' : '')
      + '</tr>';
    // V2 stap 1c: per kast voorraad en min/max (als het product in meer
    // dan één kast ligt), plus kasten beheren.
    const kasten = item.kasten || [];
    const kolommen = 8 + (magHertellen() ? 1 : 0);
    if (kasten.length > 1) {
      kasten.forEach(function (k) {
        html += '<tr class="pk-subrij"><td></td><td><span class="kastlocatie-badge' + (k.nood ? ' nood' : '') + '">' + escapeHtml(k.kast || t('tlZonderKast')) + (k.nood ? ' 🚨' : '') + '</span>' + (k.vast ? ' <span class="bt-badge">' + t('pkVast') + '</span>' : '') + (k.nood ? ' <span class="bt-badge bt-handmatig">' + t('lcNoodvoorraad') + '</span>' : '') + '</td>'
          + '<td>' + k.voorraad + '</td><td>' + (k.min || '-') + '</td><td>' + k.max + '</td><td colspan="' + (kolommen - 5) + '"></td></tr>';
      });
    }
    if (magProductBewerken()) {
      html += '<tr class="pk-subrij"><td></td><td colspan="' + (kolommen - 1) + '"><a class="pk-beheer-link" data-locatie="' + escapeAttr(item.locatie) + '">🗄️ ' + t('pkBeheren') + '</a>'
        + '<div class="pk-paneel" data-locatie="' + escapeAttr(item.locatie) + '" style="display:none"></div></td></tr>';
    }
  });
  html += '</table>';
  // "Schap leeg" bij bijvullen (v1.1.10): hoe vaak en hoe lang niet beschikbaar.
  const sl = data.schapLeeg;
  if (sl && sl.perioden && sl.perioden.length) {
    html += '<div class="section-title">' + t('slTitel') + '</div><div class="sl-product">';
    sl.open.forEach(function (p) {
      const laatste = p.wie && p.wie.length ? p.wie[p.wie.length - 1] : null;
      const door = laatste ? (laatste.account ? t('slAccountGeenNaam') : laatste.door) : p.laatstGemeldDoor;
      html += '<div class="bv-schapleeg-badge groot">🚫 ' + escapeHtml(tf('slNu', { tekst: slDagenTekst(p), locatie: p.vanLocatie }) + (door ? ' · ' + tf('slLaatstDoor', { naam: door }) : '')) + '</div>';
    });
    html += '<p class="form-hint">' + escapeHtml(tf('sl12m', { keer: sl.keer12m, dagen: sl.dagen12m })) + '</p>';
    const dat = function (x) { return x ? String(x).substring(0, 10).split('-').reverse().join('-') : ''; };
    html += '<table><tr><th>' + t('slColVan') + '</th><th>' + t('slColTot') + '</th><th>' + t('slColDagen') + '</th><th>' + t('slColWaar') + '</th><th>' + t('slColGemeldDoor') + '</th></tr>';
    sl.perioden.forEach(function (p) {
      // Wie meldde het wanneer: "Jan Jansen (6-12 09:10)" per melding.
      const wie = (p.wie && p.wie.length ? p.wie : [{ op: p.begin, door: p.gemeldDoor, account: false }]).map(function (w) {
        const tijd = String(w.op || '').substring(5, 16).replace(/^(\d\d)-(\d\d)/, '$2-$1');
        return '<div class="sl-wie">' + (w.account ? '<span class="muted">' + escapeHtml(t('slAccountGeenNaam')) + '</span>' : escapeHtml(w.door || '-')) + ' <span class="muted">' + escapeHtml(tijd) + '</span></div>';
      }).join('');
      html += '<tr' + (p.open ? ' class="sl-open"' : '') + '><td>' + escapeHtml(dat(p.begin)) + '</td><td>' + (p.open ? '<em>' + escapeHtml(t('slNogOpen')) + '</em>' : escapeHtml(dat(p.eind))) + '</td>'
        + '<td><strong>' + p.dagen + '</strong></td><td>' + escapeHtml(p.vanLocatie) + '</td><td>' + wie + '</td></tr>';
    });
    html += '</table></div>';
  }

  if (data.loten.length > 0) {
    // ("Loten
    // op voorraad anders indelen; ik wil dat per lot een regel wordt
    // weergegeven (met aantal, vervaldatum, barcode, etc.), deze moet
    // uitklapbaar zijn om vervolgens te zien waar hoeveel liggen"):
    // data.loten komt nog steeds ongewijzigd van getProductDetail() --
    // één entry per ean+lot+vervaldatum+locatie (zie voorraadLot() in
    // includes/voorraad.php) -- maar wordt hier in de frontend gegroepeerd
    // tot één zichtbare rij per lot (sleutel = lot+vervaldatum, want
    // status/barcode zijn binnen dat lot toch identiek, ongeacht op welke
    // locatie het ligt). De rij toont het totaalaantal over alle locaties;
    // een uitklapper eronder (zelfde .batch-lines-row-patroon als Recente
    // Transacties/Order detail) toont per locatie hoeveel er precies ligt.
    // "Bewerken" blijft werken zoals voorheen: dat corrigeert toch al het
    // hele lot over alle locaties heen (includes/lot_correcties.php), dus
    // één representatieve rij per groep is voldoende invoer daarvoor.
    const lotGroepen = [];
    const lotGroepIndex = {};
    data.loten.forEach(function (item) {
      const sleutel = (item.lot || '') + '|' + (item.vervaldatumSql || '');
      if (!(sleutel in lotGroepIndex)) {
        lotGroepIndex[sleutel] = lotGroepen.length;
        lotGroepen.push({
          lot: item.lot, vervaldatum: item.vervaldatum, vervaldatumSql: item.vervaldatumSql,
          status: item.status, gs1Raw: item.gs1Raw, huidig: 0, locaties: [],
        });
      }
      const groep = lotGroepen[lotGroepIndex[sleutel]];
      groep.huidig += item.huidig;
      if (!groep.gs1Raw && item.gs1Raw) groep.gs1Raw = item.gs1Raw;
      groep.locaties.push({ locatie: item.locatie, huidig: item.huidig, kasten: item.kasten || [] });
    });
    // Waar ligt dit lot: "Container › Noodbak 🚨 ×1" per locatie en kast (v1.1.5).
    const plekChip = function (locatie, k) {
      return '<span class="lot-plek' + (k.nood ? ' nood' : '') + '">' + escapeHtml(locatie) + (k.kast ? ' › ' + escapeHtml(k.kast) : '')
        + (k.nood ? ' 🚨' : '') + ' <b>×' + k.aantal + '</b></span>';
    };
    const plekkenVanGroep = function (groep) {
      const lijst = [];
      groep.locaties.forEach(function (l) {
        if (l.kasten.length) l.kasten.forEach(function (k) { lijst.push([l.locatie, k]); });
        else lijst.push([l.locatie, { kast: '', aantal: l.huidig, nood: false }]);
      });
      return lijst;
    };

    // Barcode-kolom + "Bewerken"-actie
    // per lot, voor als de GS1-scan het lotnummer/de vervaldatum niet
    // helemaal goed heeft herkend. Bewerken zet niet alleen dit lot recht
    // (over alle locaties waar het voorkomt, ongeacht ouderdom -- zie
    // includes/lot_correcties.php), maar onthoudt de correctie ook voor
    // de exacte barcode zelf, zodat een volgende scan van hetzelfde lot
    // vanzelf de goede waarden gebruikt.
    // v1.1.8: geen aparte "Bekijk locaties"-knop meer; de kolom "Ligt in" toont
    // per lot al locatie, kast en aantal.
    html += '<div class="section-title">' + t('pdLotsInStock') + '</div><table><tr><th>' + t('colLot') + '</th><th>' + t('colExpiryDate') + '</th><th>' + t('colQuantity') + '</th><th>' + t('pdLigtIn') + '</th><th>' + t('colStatus') + '</th><th>' + t('colBarcodeCol') + '</th><th></th></tr>';
    lotGroepen.forEach((groep, idx) => {
      const barcodeCel = groep.gs1Raw
        ? '<code style="font-size:11px; word-break:break-all;">' + escapeHtml(groep.gs1Raw) + '</code>'
        : '<span class="muted">' + t('lotGeenBarcode') + '</span>';
      html += '<tr class="' + statusRowClass(groep.status) + '">'
        + '<td>' + escapeHtml(groep.lot || '-') + '</td>'
        + '<td>' + groep.vervaldatum + '</td>'
        + '<td><strong>' + groep.huidig + '</strong></td>'
        + '<td>' + plekkenVanGroep(groep).map(function (p) { return plekChip(p[0], p[1]); }).join(' ') + '</td>'
        + '<td>' + statusBadgeHtml(groep.status) + '</td>'
        + '<td>' + barcodeCel + '</td>'
        + '<td>' + (magProductBewerken() ? '<button type="button" class="action-btn lot-edit-btn" data-idx="' + idx + '">' + t('lotBewerken') + '</button>' : '') + '</td>'
        + '</tr>';
      html += '<tr class="lot-edit-row" id="lotEditRow' + idx + '" style="display:none;"><td colspan="7">'
        + '<div class="form-group"><label>' + t('gs1LotScanLabel') + '</label><input type="text" id="lotEditScan' + idx + '" placeholder="' + escapeAttr(t('gs1LotScanPlaceholder')) + '"></div>'
        + '<div class="form-group" style="display:flex; gap:12px; flex-wrap:wrap; align-items:flex-end;">'
        + '<div><label>' + t('colLot') + '</label><input type="text" id="lotEditLot' + idx + '" value="' + escapeAttr(groep.lot || '') + '"></div>'
        + '<div><label>' + t('colExpiryDate') + '</label><input type="date" id="lotEditDatum' + idx + '" value="' + escapeAttr(groep.vervaldatumSql || '') + '"></div>'
        + '<div class="edit-actions" style="margin:0;">'
        + '<button type="button" class="edit-save lot-edit-save" data-idx="' + idx + '">' + t('save') + '</button> '
        + '<button type="button" class="edit-cancel lot-edit-cancel" data-idx="' + idx + '">' + t('cancel') + '</button>'
        + '</div></div>'
        + '<p class="form-hint">' + (groep.gs1Raw ? t('lotBewerkHintMetBarcode') : t('lotBewerkHintZonderBarcode')) + '</p>'
        + '<div class="login-error" id="lotEditError' + idx + '" style="display:none;"></div>'
        + '</td></tr>';
    });
    html += '</table>';
    // Bewaard voor de event-handlers hieronder (data-idx verwijst nu naar
    // een positie in lotGroepen, niet meer rechtstreeks in data.loten).
    data._lotGroepen = lotGroepen;
  }

  if (data.transacties.length > 0) {
    html += '<div class="section-title">' + t('pdTransactionHistory') + '</div><table><tr><th>' + t('colDate') + '</th><th>' + t('colType') + '</th><th>' + t('colQuantity') + '</th><th>' + t('colLocation') + '</th><th>' + t('colSpecialist') + '</th><th>' + t('colScannedBy') + '</th><th>' + t('colNote') + '</th></tr>';
    // Transactiehistorie groeperen per scanmoment:
    // getTransactieHistorieVoorEanGeclusterd()
    // (includes/transacties.php) groepeert alle transactietypes nu per
    // scanactie (batch_id) i.p.v. één rij per losse regel. Een gegroepeerde
    // rij (aantalRegels > 1) toont een "bekijk regels"-toggle i.p.v. een
    // los aantal in de Quantity-kolom -- zelfde uitklap-patroon als de
    // Order detail-pagina (renderOrderDetail()) en Recente Transacties.
    data.transacties.forEach((item, idx) => {
      if (item.aantalRegels > 1) {
        html += '<tr><td>' + item.timestamp.substring(0, 16) + '</td><td>' + transactieTypeLabel(item.type) + '</td>'
          + '<td><button type="button" class="action-btn pd-trans-toggle" data-idx="' + idx + '">' + tf('odBekijkLots', { n: item.aantalRegels }) + '</button></td>'
          + '<td>' + escapeHtml(item.locatie || '-') + '</td><td>' + (item.specialist || '-') + '</td><td>' + escapeHtml(item.gescandDoor || '-') + '</td><td>' + (item.opmerking ? escapeHtml(item.opmerking.substring(0, 30)) + '...' : '-') + '</td></tr>';
        html += '<tr id="pdTransLines' + idx + '" class="batch-lines-row" style="display:none;"><td colspan="7">'
          + '<table class="batch-regels"><tr><th>' + t('colLot') + '</th><th>' + t('colExpiryDate') + '</th><th>' + t('colQuantity') + '</th><th>' + t('colType') + '</th><th>' + t('colLocation') + '</th></tr>'
          + item.regels.map(function (r) {
            return '<tr><td>' + escapeHtml(r.lot || '-') + '</td><td>' + escapeHtml(r.vervaldatum ? String(r.vervaldatum).substring(0, 10) : '-') + '</td><td>' + r.hoeveelheid + '</td><td>' + escapeHtml(transactieTypeLabel(r.transactietype)) + '</td><td>' + escapeHtml(r.locatie) + '</td></tr>';
          }).join('')
          + '</table></td></tr>';
        return;
      }
      html += '<tr><td>' + item.timestamp.substring(0, 16) + '</td><td>' + transactieTypeLabel(item.type) + '</td><td>' + item.hoeveelheid + '</td><td>' + escapeHtml(item.locatie || '-') + '</td><td>' + (item.specialist || '-') + '</td><td>' + escapeHtml(item.gescandDoor || '-') + '</td><td>' + (item.opmerking ? escapeHtml(item.opmerking.substring(0, 30)) + '...' : '-') + '</td></tr>';
    });
    html += '</table>';
  }

  if (data.verbruik_stats.length > 0) {
    html += '<div class="section-title">' + t('pdUsageBySpecialist') + '</div><table><tr><th>' + t('colSpecialist') + '</th><th>' + t('colTotalUsed') + '</th></tr>';
    data.verbruik_stats.forEach(item => {
      html += '<tr><td>' + escapeHtml(item.specialist) + '</td><td><strong>' + item.total + '</strong></td></tr>';
    });
    html += '</table>';
  }

  // getProductVerbruikPerMaand()
  // (includes/artikelen.php) geeft altijd de laatste 12 kalendermaanden
  // terug (ook lege maanden, hoeveelheid 0) -- alleen als het TOTAAL over
  // die 12 maanden 0 is, tonen we de lege staat i.p.v. een grafiek van
  // allemaal even hoge nul-staven.
  if (data.verbruikPerMaand && data.verbruikPerMaand.length > 0) {
    html += '<div class="section-title">' + t('pdVerbruiksgrafiekTitle') + '</div>';
    const totaalVerbruik = data.verbruikPerMaand.reduce(function (sum, d) { return sum + d.hoeveelheid; }, 0);
    if (totaalVerbruik === 0) {
      html += '<p class="empty">' + t('pdVerbruiksgrafiekEmpty') + '</p>';
    } else {
      html += '<div class="verbruik-chart-wrap">' + verbruikChartSvg(data.verbruikPerMaand) + '</div>';
    }
  }

  // Patiëntgebonden bestellingen van dit product (v1.1.10).
  if (data.patientorders && data.patientorders.length) {
    html += '<div class="section-title">' + t('pdPatientorders') + '</div><table><tr><th>' + t('colOrderedOn') + '</th><th>' + t('colPatientNo') + '</th><th>' + t('colProcedure') + '</th><th>' + t('colSpecialist') + '</th><th>' + t('eaAantal') + '</th><th>' + t('eaOntvangen') + '</th><th>' + t('colStatus') + '</th><th>' + t('colOrderedBy') + '</th></tr>';
    data.patientorders.forEach(function (o) {
      html += '<tr class="pd-po-link" data-id="' + o.id + '"' + (o.aanvraagId ? ' data-aanvraag="' + escapeAttr(o.aanvraagId) + '"' : '') + ' style="cursor:pointer;"><td>' + escapeHtml(String(o.datum).substring(0, 16)) + '</td><td>' + escapeHtml(o.patientnummer || '-') + '</td>'
        + '<td>' + escapeHtml(o.procedure || '-') + '</td><td>' + escapeHtml(o.specialist || '-') + '</td><td>' + o.aantal + '</td><td>' + o.ontvangen + '</td>'
        + '<td>' + statusBadgeHtml(o.status) + '</td><td>' + escapeHtml(o.besteller || '-') + '</td></tr>';
    });
    html += '</table>';
  }

  html += '<div class="section-title">' + t('pdOrderHistory') + '</div>';
  if (data.bestelhistorie.length > 0) {
    // : elke rij hier moet doorklikbaar zijn naar de
    // volledige orderdetailpagina (showOrderDetail(), zelfde bestemming
    // als de .bs-detail-link-rijen op het Bestellingen-scherm) -- hier
    // stond voorheen alleen platte tekst, dus geen manier om bijv. de
    // volledige (niet-afgekapte) opmerking of transacties bij deze order
    // in te zien zonder terug naar Bestellingen te navigeren.
    html += '<table><tr><th>' + t('colOrderedOn') + '</th><th>' + t('colOrdered') + '</th><th>' + t('colReceived') + '</th><th>' + t('colRemaining') + '</th><th>' + t('colStatus') + '</th><th>' + t('colOrderedBy') + '</th><th>' + t('colChannel') + '</th><th>' + t('colNote') + '</th></tr>';
    data.bestelhistorie.forEach(item => {
      html += '<tr class="pd-order-link" data-id="' + item.id + '" style="cursor:pointer;"><td>' + item.datum.substring(0, 16) + '</td><td>' + item.besteld + '</td><td>' + item.ontvangen + '</td><td>' + item.nog + '</td><td>' + statusBadgeHtml(item.status) + '</td><td>' + escapeHtml(item.besteller || '-') + '</td><td>' + escapeHtml(item.kanaal || '-') + '</td><td>' + (item.opmerking ? escapeHtml(item.opmerking.substring(0, 30)) + '...' : '-') + '</td></tr>';
    });
    html += '</table>';
  } else {
    html += '<p class="empty">' + t('pdNoOrders') + '</p>';
  }

  document.getElementById('content').innerHTML = html;
  wire('backBtn', goBack);
  wireHertelKnoppen(document.getElementById('content')); // v1.0.79
  wireKastenBeheer(data);
  document.querySelectorAll('.pd-order-link').forEach(function (row) {
    row.addEventListener('click', function () { showOrderDetail(this.getAttribute('data-id')); });
  });
  document.querySelectorAll('.pd-po-link').forEach(function (row) {
    row.addEventListener('click', function () {
      if (this.getAttribute('data-aanvraag')) showEenmaligeAanvraag(this.getAttribute('data-aanvraag'));
      else showEenmaligeBestellingDetail(this.getAttribute('data-id'));
    });
  });
  document.querySelectorAll('.pd-trans-toggle').forEach(function (btn) {
    btn.addEventListener('click', function () {
      const row = document.getElementById('pdTransLines' + this.getAttribute('data-idx'));
      if (row) row.style.display = row.style.display === 'none' ? '' : 'none';
    });
  });

  const photoEl = document.querySelector('.product-photo');
  if (photoEl) {
    photoEl.addEventListener('click', function() {
      openPhotoModal(this.getAttribute('data-fullsrc'));
    });
  }
  const editBtn = document.getElementById('editProductBtn');
  if (editBtn) {
    editBtn.addEventListener('click', function() {
      showProductEdit(data.ean);
    });
  }
  wire('duplicateProductBtn', function () { dupliceerProduct(data.ean); });
  document.querySelectorAll('.producent-link').forEach(function (el) {
    el.addEventListener('click', function () { showProducentDetail(this.getAttribute('data-producent-id')); });
  });

  // Statusbanner-links -- "vervangen door" springt naar de
  // productpagina van de vervanger, "status wijzigen" naar het bewerkscherm
  // (waar de status/vervanger-controls staan, zie renderProductEdit()).
  const statusEditLink = document.querySelector('.status-edit-link');
  if (statusEditLink) statusEditLink.addEventListener('click', function () { showProductEdit(data.ean); });
  const vervangerLink = document.querySelector('.product-vervanger-link');
  if (vervangerLink) vervangerLink.addEventListener('click', function () { showProductDetail(this.getAttribute('data-ean-vervanger')); });

  // Lotnummer/vervaldatum per lot
  // corrigeren vanaf dit overzicht -- zie includes/lot_correcties.php.
  // Werkt nu op een lotgroep (data._lotGroepen) i.p.v.
  // rechtstreeks op data.loten, maar de correctie zelf blijft ongewijzigd
  // -- lot_corrigeren() in includes/lot_correcties.php paste hem toch al
  // toe op alle locaties waar dit lot voorkomt.
  document.querySelectorAll('.lot-edit-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      const idx = this.getAttribute('data-idx');
      const row = document.getElementById('lotEditRow' + idx);
      if (row) row.style.display = row.style.display === 'none' ? 'table-row' : 'none';
      // Scanveld pas hier wiren (i.p.v. meteen bij het tekenen van de
      // pagina) -- dezelfde reden als initGs1ScanHint() elders: geen zin
      // om events te binden op een rij die nog verborgen is.
      wireGs1LotScanInput(document.getElementById('lotEditScan' + idx), document.getElementById('lotEditLot' + idx), document.getElementById('lotEditDatum' + idx));
    });
  });
  document.querySelectorAll('.lot-edit-cancel').forEach(function (btn) {
    btn.addEventListener('click', function () {
      const row = document.getElementById('lotEditRow' + this.getAttribute('data-idx'));
      if (row) row.style.display = 'none';
    });
  });
  document.querySelectorAll('.lot-edit-save').forEach(function (btn) {
    btn.addEventListener('click', function () {
      const idx = this.getAttribute('data-idx');
      const item = data._lotGroepen[idx];
      const errEl = document.getElementById('lotEditError' + idx);
      const nieuwLot = document.getElementById('lotEditLot' + idx).value.trim();
      const nieuweVervaldatum = document.getElementById('lotEditDatum' + idx).value || null;
      errEl.style.display = 'none';
      apiPost('api/product_edit.php', {
        actie: 'lot_corrigeren', ean: data.ean,
        oudLot: item.lot, oudVervaldatum: item.vervaldatumSql,
        nieuwLot: nieuwLot, nieuweVervaldatum: nieuweVervaldatum,
      }, function () {
        showProductDetail(data.ean);
      }, function (err) {
        errEl.textContent = (err && err.error) || t('somethingWrong');
        errEl.style.display = 'block';
      });
    });
  });
}

// =================================================================
// PRODUCT BEWERKEN - edit-formulier voor de detailpagina
// -----------------------------------------------------------------
// ("ik wil daadwerkelijk alles kunnen bewerken. Ook
// moet het formulier er een beetje netjes uit zien ipv alles opsommend
// achterelkaar"): dit was één lange, platte lijst van alle velden door
// elkaar (data.commonFields simpelweg in volgorde uitgeklapt). Nu
// opgesplitst in duidelijke secties (Identificatie/Besteldata/Voorraad/
// Doosverpakking/Logistiek/Specificaties/Status), met Producent en
// Besteltype als dropdown i.p.v. vrij tekstveld -- zelfde
// dropdown+"nieuwe toevoegen"-patroon als op Artikel Toevoegen
// (renderArtikelToevoegenForm() hieronder), zodat beide formulieren
// consistent aanvoelen. Categorie is nu ook een dropdown en bewerkbaar
// (verplaatst de specificatievelden mee, zelfde live gedrag als bij
// Artikel Toevoegen).
// =================================================================
/**
 * Dropdown-met-"nieuwe toevoegen" voor
 * een kastlocatie-veld -- zelfde patroon als het Producent-veld
 * (select data-key="..." + companion tekstveld dat zichtbaar wordt bij
 * de "__nieuw__"-optie). Gedeeld tussen renderProductEdit() en
 * renderArtikelToevoegenForm() zodat beide schermen er identiek uitzien.
 * idPrefix voorkomt DOM-id-botsingen tussen de drie kamers (ik/hybok/berging)
 * op hetzelfde scherm.
 */
// -----------------------------------------------------------------
// Kasten van een product op een locatie beheren (V2 stap 1c, v1.1.3):
// extra kast toevoegen met eigen min/max, min/max per kast aanpassen,
// vaste kast kiezen, kast weghalen (voorraad gaat naar de vaste kast).
// -----------------------------------------------------------------
function wireKastenBeheer(data) {
  document.querySelectorAll('.pk-beheer-link').forEach(function (a) {
    a.addEventListener('click', function () {
      const locatie = this.getAttribute('data-locatie');
      const paneel = document.querySelector('.pk-paneel[data-locatie="' + CSS.escape(locatie) + '"]');
      if (!paneel) return;
      if (paneel.style.display !== 'none') { paneel.style.display = 'none'; return; }
      const item = (data.voorraad_per_locatie || []).find(function (v) { return v.locatie === locatie; }) || { kasten: [] };
      paneel.style.display = '';
      tekenKastenPaneel(paneel, data.ean, locatie, item.kasten || []);
    });
  });
}

function tekenKastenPaneel(paneel, ean, locatie, kasten) {
  let html = '<p class="form-hint" style="margin:0.5rem 0">' + escapeHtml(t('pkUitleg')) + '</p><div class="pk-kasten">';
  kasten.forEach(function (k) {
    if (!k.kast) return;
    html += '<div class="pk-kast" data-kast="' + escapeAttr(k.kast) + '"><div class="pk-kast-naam">' + escapeHtml(k.kast)
      + (k.vast ? ' <span class="bt-badge">' + t('pkVast') + '</span>' : '') + '<div class="muted" style="font-size:12px">' + escapeHtml(tf('pkVoorraad', { n: k.voorraad })) + '</div></div>'
      + '<label>Min <input type="number" min="0" class="pk-min" value="' + k.min + '"></label>'
      + '<label>Max <input type="number" min="0" class="pk-max" value="' + k.max + '"></label>'
      + '<button type="button" class="action-btn pk-opslaan">' + t('pkOpslaan') + '</button>'
      + (k.vast ? '' : '<button type="button" class="action-btn pk-vast">' + t('pkMaakVast') + '</button>')
      + '<button type="button" class="action-btn pk-weg" title="' + escapeAttr(t('pkWegTitel')) + '">✕</button></div>';
  });
  html += '</div><div class="pk-nieuw"><input type="text" class="pk-nieuw-naam" maxlength="100" placeholder="' + escapeAttr(t('pkNieuwPlaceholder')) + '" list="pkKastLijst">'
    + '<datalist id="pkKastLijst"></datalist>'
    + '<label>Min <input type="number" min="0" class="pk-nieuw-min" value="0"></label><label>Max <input type="number" min="0" class="pk-nieuw-max" value="0"></label>'
    + '<button type="button" class="edit-save pk-toevoegen">+ ' + t('pkToevoegen') + '</button></div><div class="pk-fout login-error" style="display:none"></div>';
  paneel.innerHTML = html;
  // Bestaande kasten op deze locatie als suggestie.
  StocuroRun.withSuccessHandler(function (namen) {
    const dl = paneel.querySelector('#pkKastLijst');
    if (dl) dl.innerHTML = (namen || []).map(function (n) { return '<option value="' + escapeAttr(n) + '">'; }).join('');
  }).getInventarisatieKastlocaties(locatie);

  const stuur = function (body) {
    const fout = paneel.querySelector('.pk-fout');
    fout.style.display = 'none';
    apiPost('api/plekken.php', Object.assign({ ean: ean, locatie: locatie }, body), function (res) {
      if (!res || res.success === false || res.error) { fout.textContent = (res && res.error) || t('somethingWrong'); fout.style.display = 'block'; return; }
      showProductDetail(ean); // voorraad, min/max en status opnieuw tonen
    }, function (err) { fout.textContent = (err && err.error) || t('somethingWrong'); fout.style.display = 'block'; });
  };
  paneel.querySelectorAll('.pk-kast').forEach(function (rij) {
    const kast = rij.getAttribute('data-kast');
    rij.querySelector('.pk-opslaan').addEventListener('click', function () { stuur({ actie: 'bijwerken', kast: kast, min: rij.querySelector('.pk-min').value, max: rij.querySelector('.pk-max').value }); });
    const vast = rij.querySelector('.pk-vast');
    if (vast) vast.addEventListener('click', function () { stuur({ actie: 'vast', kast: kast }); });
    rij.querySelector('.pk-weg').addEventListener('click', function () { if (confirm(tf('pkWegBevestig', { kast: kast }))) stuur({ actie: 'verwijderen', kast: kast }); });
  });
  paneel.querySelector('.pk-toevoegen').addEventListener('click', function () {
    const naam = paneel.querySelector('.pk-nieuw-naam').value.trim();
    if (!naam) return;
    stuur({ actie: 'toevoegen', kast: naam, min: paneel.querySelector('.pk-nieuw-min').value, max: paneel.querySelector('.pk-nieuw-max').value });
  });
}

function kastlocatieVeldHtml(idPrefix, veldKey, huidigeWaarde, suggesties) {
  const lijst = suggesties || [];
  const isNieuw = !!huidigeWaarde && lijst.indexOf(huidigeWaarde) === -1;
  const selectId = idPrefix + '_' + veldKey;
  const nieuwId = selectId + '_nieuw';
  let html = '<div class="form-group"><label>' + t('peKastlocatie') + '</label>';
  html += '<select id="' + selectId + '" data-key="' + veldKey + '">';
  html += '<option value="">' + t('peKastlocatieNone') + '</option>';
  html += lijst.map(function (naam) {
    return '<option value="' + escapeAttr(naam) + '"' + (naam === huidigeWaarde ? ' selected' : '') + '>' + escapeHtml(naam) + '</option>';
  }).join('');
  html += '<option value="__nieuw__"' + (isNieuw ? ' selected' : '') + '>' + t('peKastlocatieNew') + '</option>';
  html += '</select>';
  html += '<input type="text" id="' + nieuwId + '" placeholder="' + escapeAttr(t('peKastlocatieNewPlaceholder')) + '" value="' + escapeAttr(isNieuw ? huidigeWaarde : '') + '" style="display:' + (isNieuw ? 'block' : 'none') + '; margin-top:6px;">';
  html += '</div>';
  return html;
}

/** Wiring voor kastlocatieVeldHtml(): change-toggle voor de "nieuw"-invoer. */
function wireKastlocatieVeld(idPrefix, veldKey) {
  const selectId = idPrefix + '_' + veldKey;
  const select = document.getElementById(selectId);
  if (!select) return;
  select.addEventListener('change', function () {
    document.getElementById(selectId + '_nieuw').style.display = this.value === '__nieuw__' ? 'block' : 'none';
  });
}

/**
 * Resolvet een "__nieuw__"-sentinel in $updates[veldKey] naar de getypte
 * waarde in de companion-tekstinvoer -- op te roepen bij het opslaan,
 * zelfde afhandeling als de Producent-dropdown in saveProductEdit().
 */
function resolveKastlocatieVeld(updates, idPrefix, veldKey) {
  if (updates[veldKey] === '__nieuw__') {
    const nieuwEl = document.getElementById(idPrefix + '_' + veldKey + '_nieuw');
    updates[veldKey] = nieuwEl ? nieuwEl.value.trim() : '';
  }
}

function showProductEdit(ean, vanuitOnbekendeProducten) {
  setRoute('product-edit', ean);
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  // Zelfde sequentiële StocuroRun-opbouw als showArtikelToevoegen(): de
  // shim ondersteunt maar één actieve aanroep tegelijk, dus kastlocaties ->
  // locaties -> producenten -> categorieën -> pas dan de artikelgegevens
  // Zelf ophalen. kastlocatieSuggesties toegevoegd, met
  // dezelfde "faalt de suggestielijst? gewoon met een lege lijst verder"-
  // aanpak als producenten/categorieën hieronder -- de dropdown valt dan
  // simpelweg terug op alleen de "nieuwe toevoegen"-optie.
  // VanuitOnbekendeProducten wordt hier alleen doorgegeven
  // (niet gebruikt) -- zie renderProductEdit() hieronder voor waar dit
  // toe doet.
  StocuroRun.withSuccessHandler(function (kastlocatieSuggesties) {
    fetchLocaties(function (locRows) {
      StocuroRun.withSuccessHandler(function (producenten) {
        StocuroRun.withSuccessHandler(function (categorieen) {
          StocuroRun.withSuccessHandler(function (data) {
            renderProductEdit(data, locRows, producenten, categorieen, kastlocatieSuggesties, vanuitOnbekendeProducten);
          }).withFailureHandler(function (err) {
            document.getElementById('content').innerHTML = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('errorLabel') + ': ' + (err && err.message ? err.message : '') + '</h2>';
            wire('backBtn', goBack);
          }).getArtikelEditData(ean);
        }).withFailureHandler(function () {
          StocuroRun.withSuccessHandler(function (data) {
            renderProductEdit(data, locRows, producenten, [], kastlocatieSuggesties, vanuitOnbekendeProducten);
          }).getArtikelEditData(ean);
        }).getCategorieenMetSpecs();
      }).withFailureHandler(function () {
        StocuroRun.withSuccessHandler(function (data) {
          renderProductEdit(data, locRows, [], [], kastlocatieSuggesties, vanuitOnbekendeProducten);
        }).getArtikelEditData(ean);
      }).getProducenten();
    });
  }).withFailureHandler(function () {
    fetchLocaties(function (locRows) {
      StocuroRun.withSuccessHandler(function (data) {
        renderProductEdit(data, locRows, [], [], [], vanuitOnbekendeProducten);
      }).getArtikelEditData(ean);
    });
  }).getKastlocatieSuggesties();
}

/** Zie de toelichting bij "Alternatieve barcodes/QR-codes" in renderProductEdit() hieronder. */
function renderAltCodesListHtml(codes) {
  if (!codes || codes.length === 0) return '<p class="empty">' + t('apAltCodesNone') + '</p>';
  return '<table><tr><th>' + t('colBarcodeCol') + '</th><th></th></tr>' + codes.map(function (c) {
    return '<tr><td><code>' + escapeHtml(c.code) + '</code></td><td><button type="button" class="action-btn alt-code-remove-btn" data-id="' + c.id + '">' + t('apAltCodesRemove') + '</button></td></tr>';
  }).join('') + '</table>';
}

// Vult <datalist id="merkSuggesties"> met de bestaande merken (api/merken.php).
function vulMerkSuggesties() {
  fetch('api/merken.php', { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (merken) {
    const dl = document.getElementById('merkSuggesties');
    if (!dl || !Array.isArray(merken)) return;
    dl.innerHTML = merken.map(function (m) { return '<option value="' + escapeAttr(m) + '">'; }).join('');
  }).catch(function () {});
}

function renderProductEdit(data, locRows, producenten, categorieen, kastlocatieSuggesties, vanuitOnbekendeProducten) {
  kastlocatieSuggesties = kastlocatieSuggesties || [];
  if (data.error) {
    document.getElementById('content').innerHTML = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('errorLabel') + ': ' + data.error + '</h2>';
    wire('backBtn', goBack);
    return;
  }

  function veld(key) {
    const f = data.commonFields.filter(function (x) { return x.key === key; })[0];
    return f ? f.value : '';
  }

  const naamVoorSlot = {};
  (locRows || []).forEach(function (r) { naamVoorSlot[r.slot] = r.naam; });
  const producentNamen = (producenten || []).map(function (p) { return p.naam; }).sort(function (a, b) { return a.localeCompare(b); });
  const producentHuidig = veld('producent');
  const producentIsNieuw = !!producentHuidig && producentNamen.indexOf(producentHuidig) === -1;

  const catActief = (categorieen || []).filter(function (c) { return c.actief; });
  const catNamen = catActief.length > 0 ? catActief.map(function (c) { return c.naam; }) : CATEGORIE_FALLBACK;
  // Bewaart de huidige categorienaam als optie, ook als die (bijv. na het
  // deactiveren van een categorie in Stamgegevens) niet meer in catNamen
  // voorkomt -- anders zou de select 'm stilzwijgend vervangen door de
  // eerste optie in de lijst zodra je dit scherm opent, zonder dat je iets
  // gewijzigd hebt.
  if (data.categorie && catNamen.indexOf(data.categorie) === -1) catNamen.push(data.categorie);
  const catOptionsHtml = catNamen.map(function (naam) {
    const labelKey = CATEGORIE_LABEL_KEYS[naam];
    const label = labelKey ? t(labelKey) : naam;
    return '<option value="' + escapeAttr(naam) + '"' + (naam === data.categorie ? ' selected' : '') + '>' + escapeHtml(label) + '</option>';
  }).join('');

  const specValueMap = {};
  (data.specFields || []).forEach(function (f) { specValueMap[f.key] = f.value; });
  function renderSpecsVeldenEdit(categorieNaam) {
    const cat = (categorieen || []).filter(function (c) { return c.naam === categorieNaam; })[0];
    const specs = (cat && cat.specs) || [];
    if (specs.length === 0) return '';
    // : zelfde dropdown-met-"nieuwe toevoegen"-patroon
    // als Artikel Toevoegen (zie specVeldHtml()) -- data-key is bewust het
    // attribuut hier (i.p.v. data-spec-key), want de generieke
    // saveProductEdit()-sweep leest alle input/select[data-key] hieronder
    // al samen met de rest van het formulier uit.
    let out = '<div class="edit-section-box"><div class="section-title">' + t('peSpecifications') + '</div><div class="edit-grid">';
    specs.forEach(function (s) {
      out += specVeldHtml(s, specValueMap[s.key] || '', 'data-key', 'data-key-nieuwvoor', 'pe');
    });
    out += '</div></div>';
    return out;
  }

  let html = '<button class="back-btn" id="cancelEditBtn">' + t('peCancelTop') + '</button>';
  html += '<h2>' + t('peEditTitle') + escapeHtml(data.naam) + '</h2>';
  html += '<p style="color:#999; font-size:13px;">' + tf('peHint', { ean: data.ean, cat: escapeHtml(data.categorie || '-') }) + '</p>';

  html += '<div class="edit-section-box"><div class="section-title">' + t('pePhoto') + '</div>';

  // Foto rechtstreeks in de database
  // i.p.v. alleen een link -- eigen upload/verwijder-knoppen, zelfde
  // clientside-aanpak (FileReader -> data-URL -> gewone JSON-POST) als
  // bij users/producent_contacten, alleen komt de foto hier niet op
  // schijf maar in artikelen.foto_data terecht (zie api/product_edit.php
  // actie foto_bijwerken/foto_verwijderen). Het aparte "Fotolink"-
  // tekstveld hierbeneden is weggehaald -- alles gaat nu via deze
  // upload-knop, een los invulbaar linkveld ernaast was verwarrend.
  // Bestaande producten die nog een foto_link hebben (van vóór deze
  // upload-functie) blijven intact en tonen die nog gewoon
  // op de productdetailpagina zelf als fallback (getProductDetail()),
  // alleen niet meer hier op het bewerkscherm.
  html += '<div class="pf-foto-row" style="display:flex; align-items:center; gap:16px; margin-bottom:12px;">';
  html += '<img class="edit-photo-preview" id="pfFotoPreview" src="' + escapeAttr(data.fotoData || '') + '" alt="" style="' + (data.fotoData ? '' : 'display:none;') + '">';
  html += '<div>';
  html += '<input type="file" accept="image/*" class="pf-foto-input" id="pfFotoInput" style="display:none;">';
  html += '<button type="button" class="action-btn" id="pfFotoBtn">' + t('fotoUpload') + '</button>';
  html += ' <button type="button" class="action-btn" id="pfFotoRemoveBtn" style="' + (data.fotoData ? '' : 'display:none;') + '">' + t('fotoRemove') + '</button>';
  html += '<p style="color:#999; font-size:13px; margin:6px 0 0;">' + t('pfPhotoUploadHint') + '</p>';
  html += '</div>';
  html += '</div></div>';

  // --- Identificatie: naam, categorie, GS1-barcode, artikelnummer, EAN. ---
  html += '<div class="edit-section-box"><div class="section-title">' + t('peSectionIdentification') + '</div><div class="edit-grid">';
  html += '<div class="form-group"><label>' + t('apProductName') + '</label><input type="text" data-key="productnaam" value="' + escapeAttr(veld('productnaam')) + '" required></div>';
  html += '<div id="peNaamMatenWaarschuwing" class="login-error" style="display:none;background:#fff3cd;color:#856404;"></div>';
  html += '<div class="form-group"><label>' + t('apCategory') + '</label><select id="peCategorieSelect" data-key="categorie">' + catOptionsHtml + '</select></div>';
  html += '<div class="form-group"><label>' + t('colArticleNumber') + '</label><input type="text" data-key="artikelref" value="' + escapeAttr(veld('artikelref')) + '"></div>';
  html += '</div>';
  // : geen GS1-ruwe-scan-veld meer bij productgegevens --
  // EAN (hieronder) blijft de zichtbare identificatie; artikelen.gs1_raw
  // blijft in de database staan (nog steeds gezet bij het aanmaken via
  // Artikel Toevoegen) maar wordt hier niet meer getoond of bewerkbaar gemaakt.
  html += '<div class="form-group"><label>' + t('peEanCurrentLabel') + '</label><div class="ean-current-readonly">' + escapeHtml(data.ean) + '</div></div>';
  html += '<div class="section-title" style="font-size:15px; border:none; margin-top:0.75rem;">' + t('peEanChangeTitle') + '</div>';
  html += '<p class="form-hint">' + t('peEanChangeHint') + '</p>';
  html += '<div class="ean-change-row"><div class="form-group"><label>' + t('peEanChangeNewLabel') + '</label><input type="text" id="peEanNieuw" value=""></div>';
  html += '<button type="button" id="peEanWijzigBtn">' + t('peEanChangeBtn') + '</button></div>';
  html += '<div id="peEanError" class="login-error" style="display:none;"></div>';
  html += '</div>';

  // --- Besteldata: besteltype, producent (dropdown+nieuw), prijs. ---
  html += '<div class="edit-section-box"><div class="section-title">' + t('peSectionOrderData') + '</div><div class="edit-grid">';
  html += '<div class="form-group"><label>' + t('apOrderType') + '</label><select data-key="besteltype"><option value="Automatisch"' + (veld('besteltype') === 'Automatisch' ? ' selected' : '') + '>' + t('apOrderTypeAuto') + '</option><option value="Handmatig"' + (veld('besteltype') === 'Handmatig' ? ' selected' : '') + '>' + t('apOrderTypeManual') + '</option><option value="Eenmalig"' + (veld('besteltype') === 'Eenmalig' ? ' selected' : '') + '>' + t('apOrderTypeOnce') + '</option></select></div>';
  html += '<div class="form-group"><label>' + t('apPricePerUnit') + '</label><input type="number" step="0.01" data-key="prijs" value="' + escapeAttr(veld('prijs')) + '"></div>';
  html += '</div>';
  html += '<div class="form-group"><label>' + t('apManufacturer') + '</label><select id="peProducentSelect" data-key="producent">'
    + '<option value="">' + t('apManufacturerNone') + '</option>'
    + producentNamen.map(function (naam) {
      return '<option value="' + escapeAttr(naam) + '"' + (naam === producentHuidig ? ' selected' : '') + '>' + escapeHtml(naam) + '</option>';
    }).join('')
    + '<option value="__nieuw__"' + (producentIsNieuw ? ' selected' : '') + '>' + t('apManufacturerNew') + '</option>'
    + '</select>'
    + '<input type="text" id="peProducentNieuw" placeholder="' + escapeAttr(t('apManufacturerNewPlaceholder')) + '" value="' + escapeAttr(producentIsNieuw ? producentHuidig : '') + '" style="display:' + (producentIsNieuw ? 'block' : 'none') + '; margin-top:6px;">'
    + '</div>';
  // Merk/productlijn (migratie 049), suggesties van bestaande merken via vulMerkSuggesties().
  html += '<div class="form-group"><label>' + t('colMerk') + '</label><input type="text" data-key="merk" list="merkSuggesties" maxlength="100" value="' + escapeAttr(veld('merk')) + '" title="' + escapeAttr(t('merkHint')) + '"><datalist id="merkSuggesties"></datalist></div>';
  html += '</div>';

  // --- Voorraad: Min/Max + kastlocatie per locatie. ---
  // Elke locatie heeft een Min en Max. Bij kamers is de Min optioneel
  // (migratie 044): 0 = bijvullen tot max zodra er iets ontbreekt, > 0 =
  // pas bijvullen als de voorraad onder de min zakt.
  html += '<div class="edit-section-box"><div class="section-title">' + t('peSectionStock') + '</div>';
  html += '<p class="form-hint">' + t('peMinKamerHint') + '</p>';
  [['ik', 'Room A'], ['hybok', 'Room B'], ['kar', 'Cart'], ['berging', 'Storage']].forEach(function (slot) {
    const naam = escapeHtml(naamVoorSlot[slot[0]] || slot[1]);
    html += '<div class="edit-room-group"><div class="edit-room-title">' + naam + '</div><div class="edit-grid">';
    html += '<div class="form-group"><label>' + t('apMin') + naam + '</label><input type="number" min="0" data-key="min_' + slot[0] + '" value="' + escapeAttr(veld('min_' + slot[0]) || '0') + '"></div>';
    html += '<div class="form-group"><label>' + t('apMax') + naam + '</label><input type="number" data-key="max_' + slot[0] + '" value="' + escapeAttr(veld('max_' + slot[0]) || '0') + '"></div>';
    html += kastlocatieVeldHtml('pe', 'locatie_' + slot[0], veld('locatie_' + slot[0]), kastlocatieSuggesties);
    if (slot[0] === 'berging' && window.CURRENT_USER && window.CURRENT_USER.logistiekMagazijn && String(veld('besteltype') || '').indexOf('Automatisch') !== -1) {
      html += '<p class="form-hint" style="grid-column:1/-1;">' + t('peLogistiekMagazijn') + '</p>';
    }
    html += '</div></div>';
  });
  html += '</div>';

  // --- Noodvoorraad (bijv. de Noodset, v1.1.8): eigen min/max per kast.
  // De locatievelden hierboven gaan over de overige kasten. ---
  const noodVelden = data.commonFields.filter(function (f) { return /^kast_(min|max)_\d+$/.test(f.key); });
  if (noodVelden.length > 0) {
    const perKast = {};
    noodVelden.forEach(function (f) { const id = f.key.replace(/^kast_(min|max)_/, ''); (perKast[id] = perKast[id] || { kast: f.kast, locatie: f.locatie, velden: [] }).velden.push(f); });
    html += '<div class="edit-section-box pe-nood"><div class="section-title">🚨 ' + t('peNoodTitel') + '</div><p class="form-hint">' + t('peNoodHint') + '</p>';
    Object.keys(perKast).forEach(function (id) {
      const k = perKast[id];
      html += '<div class="edit-room-group"><div class="edit-room-title">' + escapeHtml(k.kast) + ' <span class="muted">(' + escapeHtml(k.locatie) + ')</span></div><div class="edit-grid">';
      k.velden.forEach(function (f) {
        html += '<div class="form-group"><label>' + escapeHtml(f.label) + '</label><input type="number" min="0" data-key="' + f.key + '" value="' + escapeAttr(f.value) + '"></div>';
      });
      html += '</div></div>';
    });
    html += '</div>';
  }

  // --- Extra locaties, alleen als dit artikel die heeft. ---
  const extraVelden = data.commonFields.filter(function (f) { return /^extra_(min|max)_\d+$/.test(f.key); });
  if (extraVelden.length > 0) {
    html += '<div class="edit-section-box"><div class="section-title">' + t('peSectionExtraLocations') + '</div><div class="edit-grid">';
    extraVelden.forEach(function (f) {
      html += '<div class="form-group"><label>' + escapeHtml(f.label) + '</label><input type="number" data-key="' + f.key + '" value="' + escapeAttr(f.value) + '"></div>';
    });
    html += '</div></div>';
  }

  // --- Doosverpakking. ---
  html += '<div class="edit-section-box"><div class="section-title">' + t('apDoosTitle') + '</div>';
  html += '<p class="form-hint">' + t('apDoosHint') + '</p><div class="edit-grid">';
  html += '<div class="form-group"><label>' + t('apDoosEan') + '</label><input type="text" data-key="doos_ean" value="' + escapeAttr(veld('doos_ean')) + '"></div>';
  html += '<div class="form-group"><label>' + t('apEenhedenPerDoos') + '</label><input type="number" min="2" data-key="eenheden_per_doos" value="' + escapeAttr(veld('eenheden_per_doos')) + '"></div>';
  html += '</div></div>';

  // --- Logistiek. ---
  html += '<div class="edit-section-box"><div class="section-title">' + t('apLogistiekTitle') + '</div>';
  html += '<p class="form-hint">' + t('apLogistiekHint') + '</p>';
  html += '<div class="edit-grid">';
  html += '<div class="form-group"><label>' + t('apLogistiekCode') + '</label><input type="text" data-key="logistiek_code" value="' + escapeAttr(veld('logistiek_code')) + '"></div>';
  html += '<div class="form-group"><label>' + t('apLogistiekEenheden') + '</label><input type="number" min="1" data-key="logistiek_eenheden" value="' + escapeAttr(veld('logistiek_eenheden')) + '"></div>';
  html += '</div><p class="form-hint">' + t('apLogistiekEenhedenHint') + '</p>';
  html += '</div>';

  // --- Alternatieve barcodes/QR-codes ("ik heb ook sommige producten die
  // hebben meerdere barcodes/qr codes... niet qua omdozen of andere
  // voorraad, gewoon meerdere codes"): een los, herhaalbaar lijstje i.p.v.
  // een enkel tekstveld zoals logistiek_code hierboven, want er kunnen er
  // meerdere zijn. Elke code scant (via lookupArtikelen(), includes/
  // transacties.php) naar precies dit product, altijd hoeveelheid 1 --
  // geen doosvariant. Eigen sectie i.p.v. het generieke commonFields-
  // mechanisme: dit is een 1-op-veel-lijst, geen los veld op artikelen zelf.
  // Samenvoegen met een bestaand product (v1.1.10), zie openSamenvoegen().
  if (!(window.CURRENT_USER && window.CURRENT_USER.is_scanaccount == 1)) {
    html += '<div class="edit-section-box sv-sectie"><div class="section-title">' + t('svTitel') + '</div><p class="form-hint">' + t('svUitleg') + '</p>'
      + '<button type="button" class="action-btn" id="peSamenvoegen">' + t('svKnop') + '</button></div>';
  }
  html += '<div class="edit-section-box"><div class="section-title">' + t('apAltCodesTitle') + '</div>';
  html += '<p class="form-hint">' + t('apAltCodesHint') + '</p>';
  html += '<div id="peAltCodesList">' + renderAltCodesListHtml(data.alternatieveCodes || []) + '</div>';
  html += '<div class="form-group" style="display:flex; gap:8px; align-items:flex-end; flex-wrap:wrap;">';
  html += '<div style="flex:1; min-width:200px;"><label>' + t('apAltCodesNewLabel') + '</label><input type="text" id="peAltCodeNieuw" placeholder="' + escapeAttr(t('apAltCodesPlaceholder')) + '"></div>';
  html += '<button type="button" class="action-btn" id="peAltCodeAddBtn">' + t('apAltCodesAddBtn') + '</button>';
  html += '</div>';
  html += '<div class="login-error" id="peAltCodeError" style="display:none;"></div>';
  html += '</div>';

  // --- Categorie-specifieke specificaties. ---
  html += '<div id="peSpecsContainer">' + renderSpecsVeldenEdit(data.categorie) + '</div>';

  // Status ('Actief'/'Niet leverbaar'/
  // 'Niet meer in gebruik') + optionele vervanger-koppeling. Stond
  // eerder in een eigen sectie met een EIGEN "Opslaan"-knop (status_bijwerken,
  // los van de generieke commonFields-actie hierboven) -- bugfix
  // ("Product bewerken heeft 2x opslaan button, dit kan 1 worden")
  // is dat nu samengevoegd: de velden staan hier nog wel in hun eigen
  // sectie (blijft een logisch aparte groep), maar er is nog maar ÉÉN
  // "Opslaan"-knop voor het hele formulier, zie saveProductEdit()
  // hieronder -- die stuurt bij het opslaan zowel de gewone velden
  // (updateArtikelVeld) als status/vervanger (status_bijwerken) in één
  // actie mee.
  // Lot-tracking-override -- zie includes/voorraad.php::isLotVerwacht()
  // voor wat dit precies beïnvloedt (of een scan zonder lotnummer bij
  // Ontvangst/Verbruik stilzwijgend geboekt wordt of om een keuze
  // vraagt). Eigen select, net als Status hieronder: dit is geen
  // generiek tekstveld in ARTIKEL_EDIT_FIELDS maar een typed waarde met
  // een eigen actie (lot_tracking_bijwerken), zie saveProductEdit().
  html += '<div class="edit-section-box"><div class="section-title">' + t('apLotTracking') + '</div>';
  html += '<p class="form-hint">' + t('apLotTrackingHint') + '</p>';
  html += '<div class="form-group"><select id="peLotTracking">';
  [['automatisch', 'apLotTrackingAuto'], ['met_lot', 'apLotTrackingMet'], ['zonder_lot', 'apLotTrackingZonder'], ['nog_aanvullen', 'apLotTrackingNogAanvullen']].forEach(function (opt) {
    html += '<option value="' + opt[0] + '"' + (data.lotTracking === opt[0] ? ' selected' : '') + '>' + t(opt[1]) + '</option>';
  });
  html += '</select></div></div>';

  html += '<div class="edit-section-box"><div class="section-title">' + t('peStatusTitel') + '</div>';
  html += '<p class="form-hint">' + t('peStatusHint') + '</p>';
  html += '<div class="form-group"><label>' + t('peStatus') + '</label><select id="peStatus">';
  ['Actief', 'Niet leverbaar', 'Niet meer in gebruik'].forEach(function (s) {
    const labelKey = s === 'Actief' ? 'statusActief' : (s === 'Niet leverbaar' ? 'statusNietLeverbaar' : 'statusNietMeerInGebruik');
    html += '<option value="' + s + '"' + (data.status === s ? ' selected' : '') + '>' + t(labelKey) + '</option>';
  });
  html += '</select></div>';

  html += '<div id="peVervangerSectie" style="' + (data.status === 'Niet leverbaar' ? '' : 'display:none;') + '">';
  html += '<div class="form-group"><label>' + t('peVervanger') + '</label><select id="peVervangerSelect"><option value="">' + t('peVervangerGeen') + '</option>';
  (data.mogelijkeVervangers || []).forEach(function (v) {
    html += '<option value="' + v.id + '"' + (data.vervangendArtikelId === v.id ? ' selected' : '') + '>' + escapeHtml(v.naam) + ' (' + escapeHtml(v.ean) + ')</option>';
  });
  html += '</select></div>';
  html += '<div class="form-group"><button class="action-btn" id="peVervangerNieuwBtn">' + t('peVervangerNieuwArtikel') + '</button></div>';
  html += '</div>';
  html += '</div>';

  html += '<div class="edit-actions"><button class="edit-save" id="saveEditBtn">' + t('save') + '</button><button class="edit-cancel" id="cancelEditBtn2">' + t('cancel') + '</button></div>';

  document.getElementById('content').innerHTML = html;
  document.getElementById('cancelEditBtn').addEventListener('click', function() { showProductDetail(data.ean); });
  document.getElementById('cancelEditBtn2').addEventListener('click', function() { showProductDetail(data.ean); });
  document.getElementById('saveEditBtn').addEventListener('click', function() { saveProductEdit(data.ean, vanuitOnbekendeProducten); });
  const svKnop = document.getElementById('peSamenvoegen');
  if (svKnop) svKnop.addEventListener('click', function () { openSamenvoegen({ ean: data.ean, naam: data.productnaam || data.naam || data.ean }); });
  // Eigenschapsvelden staan meteen in de initiële HTML, dus meteen
  // toggles wiren -- niet pas bij de eerste categoriewissel.
  wireSpecSelectToggles(document.getElementById('peSpecsContainer'));
  wireNaamMatenControle('input[data-key="productnaam"]', 'peSpecsContainer', 'data-key', 'data-key-nieuwvoor', 'peNaamMatenWaarschuwing');

  // Categorie is nu bewerkbaar (zie ARTIKEL_EDIT_FIELDS in
  // includes/artikelen.php) -- bij een wisseling de specificatievelden
  // opnieuw tekenen voor de nieuw gekozen categorie, zelfde gedrag als op
  // Artikel Toevoegen (renderArtikelToevoegenForm()).
  document.getElementById('peCategorieSelect').addEventListener('change', function () {
    const container = document.getElementById('peSpecsContainer');
    container.innerHTML = renderSpecsVeldenEdit(this.value);
    wireSpecSelectToggles(container);
  });

  // Producent-dropdown + "nieuwe producent"-tekstveld, zelfde patroon als
  // naProducentSelect/naProducentNieuw op Artikel Toevoegen.
  vulMerkSuggesties();
  document.getElementById('peProducentSelect').addEventListener('change', function () {
    document.getElementById('peProducentNieuw').style.display = this.value === '__nieuw__' ? 'block' : 'none';
  });

  // Kastlocatie-dropdowns (per kamer), zelfde toggle-patroon.
  ['locatie_ik', 'locatie_hybok', 'locatie_kar', 'locatie_berging'].forEach(function (veldKey) {
    wireKastlocatieVeld('pe', veldKey);
  });

  // EAN wijzigen : eigen, cascaderende actie i.p.v.
  // het generieke commonFields-opslaan-mechanisme -- zie wijzigArtikelEan()
  // in includes/artikelen.php voor waarom dit niet gewoon een tekstveld
  // met data-key kan zijn.
  const peEanWijzigBtn = document.getElementById('peEanWijzigBtn');
  if (peEanWijzigBtn) {
    peEanWijzigBtn.addEventListener('click', function () {
      const btn = this;
      const errorEl = document.getElementById('peEanError');
      errorEl.style.display = 'none';
      const nieuweEan = document.getElementById('peEanNieuw').value.trim();
      if (!nieuweEan) return;
      if (!confirm(tf('peEanChangeConfirm', { oud: data.ean, nieuw: nieuweEan }))) return;
      btn.disabled = true;
      btn.textContent = t('peEanChangeSaving');
      apiPost('api/product_edit.php', { actie: 'ean_wijzigen', ean: data.ean, nieuweEan: nieuweEan }, function (result) {
        alert(tf('peEanChangeSuccess', { ean: result.ean }));
        showProductEdit(result.ean, vanuitOnbekendeProducten);
      }, function (err) {
        btn.disabled = false;
        btn.textContent = t('peEanChangeBtn');
        errorEl.textContent = err.error || t('somethingWrong');
        errorEl.style.display = 'block';
      });
    });
  }

  // Upload/verwijder-knoppen voor de in-database
  // productfoto, zelfde aanpak als de gu-foto-*-knoppen op het
  // Gebruikers-scherm (readImageFileAsDataUrl -> apiPost), maar dan naar
  // api/product_edit.php (actie foto_bijwerken/foto_verwijderen) i.p.v.
  // api/gebruikers.php.
  const pfFotoBtn = document.getElementById('pfFotoBtn');
  const pfFotoInput = document.getElementById('pfFotoInput');
  const pfFotoRemoveBtn = document.getElementById('pfFotoRemoveBtn');
  if (pfFotoBtn && pfFotoInput) {
    pfFotoBtn.addEventListener('click', function () { pfFotoInput.click(); });
    pfFotoInput.addEventListener('change', function () {
      const file = this.files && this.files[0];
      readImageFileAsDataUrl(file, function (dataUrl) {
        pfFotoBtn.disabled = true;
        apiPost('api/product_edit.php', { actie: 'foto_bijwerken', ean: data.ean, foto: dataUrl }, function () {
          showProductEdit(data.ean, vanuitOnbekendeProducten);
        }, function (err) {
          pfFotoBtn.disabled = false;
          alert(err.error || t('somethingWrong'));
        });
      }, function (errMsg) {
        alert(errMsg);
      });
    });
  }
  // Alternatieve barcodes/QR-codes -- toevoegen/verwijderen, zie
  // includes/artikelen.php::voegAlternatieveCodeToe()/verwijderAlternatieveCode().
  // Zelfde "hele scherm opnieuw tekenen na de actie"-aanpak als de foto-
  // knoppen hierboven, i.p.v. alleen de lijst lokaal bijwerken -- dit
  // scherm wordt sowieso zelden gewisseld zonder te navigeren, en dit
  // voorkomt dat de client zijn eigen kopie van data.alternatieveCodes
  // moet bijhouden.
  document.querySelectorAll('.alt-code-remove-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      if (!confirm(t('apAltCodesRemoveConfirm'))) return;
      apiPost('api/product_edit.php', { actie: 'alternatieve_code_verwijderen', id: parseInt(this.getAttribute('data-id'), 10) }, function () {
        showProductEdit(data.ean, vanuitOnbekendeProducten);
      }, function (err) {
        alert((err && err.error) || t('somethingWrong'));
      });
    });
  });
  const peAltCodeAddBtn = document.getElementById('peAltCodeAddBtn');
  if (peAltCodeAddBtn) {
    peAltCodeAddBtn.addEventListener('click', function () {
      const inp = document.getElementById('peAltCodeNieuw');
      const errEl = document.getElementById('peAltCodeError');
      errEl.style.display = 'none';
      const waarde = inp.value.trim();
      if (!waarde) return;
      peAltCodeAddBtn.disabled = true;
      apiPost('api/product_edit.php', { actie: 'alternatieve_code_toevoegen', ean: data.ean, code: waarde }, function () {
        showProductEdit(data.ean, vanuitOnbekendeProducten);
      }, function (err) {
        peAltCodeAddBtn.disabled = false;
        errEl.textContent = (err && err.error) || t('somethingWrong');
        errEl.style.display = 'block';
      });
    });
  }
  if (pfFotoRemoveBtn) {
    pfFotoRemoveBtn.addEventListener('click', function () {
      if (!confirm(t('fotoRemoveConfirm'))) return;
      apiPost('api/product_edit.php', { actie: 'foto_verwijderen', ean: data.ean }, function () {
        showProductEdit(data.ean, vanuitOnbekendeProducten);
      }, function (err) {
        alert(err.error || t('somethingWrong'));
      });
    });
  }

  // Status/vervanger-sectie. De vervanger-controls tonen
  // zich alleen bij status 'Niet leverbaar' -- geen zin om een vervanger
  // te kiezen voor een Actief of blijvend Niet meer in gebruik artikel.
  const peStatus = document.getElementById('peStatus');
  const peVervangerSectie = document.getElementById('peVervangerSectie');
  if (peStatus && peVervangerSectie) {
    peStatus.addEventListener('change', function () {
      peVervangerSectie.style.display = this.value === 'Niet leverbaar' ? '' : 'none';
    });
  }

  // "Nieuw artikel aanmaken als vervanger": slaat eerst de status als
  // 'Niet leverbaar' op (ongeacht wat er nu in de dropdown staat -- je
  // klikt deze knop juist omdat dit artikel niet leverbaar is), en
  // navigeert dan naar Artikel Toevoegen met de belangrijkste
  // eigenschappen vooraf ingevuld (categorie/besteltype/min-max/
  // producent/prijs/doosverpakking) -- EAN/logistiekcode NIET, want de
  // vervanger is een ander fysiek product met zijn eigen barcode. Zodra
  // dat artikel is aangemaakt, koppelt api/artikel_toevoegen.php het
  // automatisch terug (vervangtVoorEan), zie includes/artikelen.php::
  // koppelAlsVervanger().
  const peVervangerNieuwBtn = document.getElementById('peVervangerNieuwBtn');
  if (peVervangerNieuwBtn) {
    peVervangerNieuwBtn.addEventListener('click', function () {
      const btn = this;
      btn.disabled = true;
      apiPost('api/product_edit.php', { actie: 'status_bijwerken', ean: data.ean, status: 'Niet leverbaar', vervangend_artikel_id: null }, function () {
        showArtikelToevoegen(null, {
          categorie: data.categorie,
          besteltype: veld('besteltype'),
          min_ik: veld('min_ik'), max_ik: veld('max_ik'),
          min_hybok: veld('min_hybok'), max_hybok: veld('max_hybok'),
          min_kar: veld('min_kar'), max_kar: veld('max_kar'),
          min_berging: veld('min_berging'), max_berging: veld('max_berging'),
          producent: veld('producent'), merk: veld('merk'), prijs: veld('prijs'),
        }, data.ean);
      }, function (err) {
        btn.disabled = false;
        alert(err.error || t('somethingWrong'));
      });
    });
  }
}

function saveProductEdit(ean, vanuitOnbekendeProducten) {
  // : Besteltype/Producent/Categorie zijn nu dropdowns
  // (<select data-key="...">) i.p.v. tekstvelden -- deze query moest
  // daarom uitgebreid worden, dat las eerder alleen input[data-key].
  const velden = document.querySelectorAll('#content input[data-key], #content select[data-key]');
  const updates = {};
  velden.forEach(function(el) {
    updates[el.getAttribute('data-key')] = el.value;
  });

  // Producent-dropdown: "__nieuw__" is geen echte producentnaam maar de
  // markering dat de gebruiker een NIEUWE naam heeft getypt in het
  // tekstveld ernaast (zelfde patroon als naProducentSelect/naProducentNieuw
  // op Artikel Toevoegen) -- die typte naam moet hier alsnog in de plaats
  // komen, anders slaat dit letterlijk "__nieuw__" op als producentnaam.
  if (updates.producent === '__nieuw__') {
    const nieuwEl = document.getElementById('peProducentNieuw');
    updates.producent = nieuwEl ? nieuwEl.value.trim() : '';
  }
  // Zelfde "__nieuw__"-afhandeling voor de drie kastlocatie-dropdowns.
  ['locatie_ik', 'locatie_hybok', 'locatie_kar', 'locatie_berging'].forEach(function (veldKey) {
    resolveKastlocatieVeld(updates, 'pe', veldKey);
  });
  // Zelfde "__nieuw__"-afhandeling voor de eigenschap-dropdowns (specs).
  resolveSpecNieuwVelden(updates, document.getElementById('peSpecsContainer'), 'data-key-nieuwvoor');

  const saveBtn = document.getElementById('saveEditBtn');
  saveBtn.disabled = true;
  saveBtn.textContent = t('peSaving');

  // Bugfix ("Product bewerken heeft 2x opslaan button, dit kan 1
  // worden"): status/vervanger had een eigen "Opslaan"-knop met een
  // eigen actie (status_bijwerken, andere kolommen/logica dan de generieke
  // commonFields-update hierboven, zie includes/artikelen.php). Onder de
  // motorkap blijven dit twee losse API-aanroepen -- ze schrijven naar
  // andere velden via andere validatie -- maar de gebruiker klikt nu nog
  // maar één keer: deze functie stuurt de status-actie gewoon vlak na de
  // geslaagde veldopslag mee, vóór er wordt doorgenavigeerd.
  function slaStatusOp(klaar) {
    const peStatusEl = document.getElementById('peStatus');
    if (!peStatusEl) { klaar(null); return; }
    const peVervangerEl = document.getElementById('peVervangerSelect');
    const vervangerWaarde = peVervangerEl ? peVervangerEl.value : '';
    apiPost('api/product_edit.php', {
      actie: 'status_bijwerken',
      ean: ean,
      status: peStatusEl.value,
      vervangend_artikel_id: vervangerWaarde ? parseInt(vervangerWaarde, 10) : null,
    }, function () { klaar(null); }, function (err) { klaar(err); });
  }

  // Zelfde bugfix-patroon als slaStatusOp() hierboven: lot-tracking is
  // een eigen, typed actie (lot_tracking_bijwerken, zie
  // includes/artikelen.php::setArtikelLotTracking()), maar deelt gewoon
  // de ene "Opslaan"-knop van dit formulier.
  function slaLotTrackingOp(klaar) {
    const peLotTrackingEl = document.getElementById('peLotTracking');
    if (!peLotTrackingEl) { klaar(null); return; }
    apiPost('api/product_edit.php', {
      actie: 'lot_tracking_bijwerken',
      ean: ean,
      lot_tracking: peLotTrackingEl.value,
    }, function () { klaar(null); }, function (err) { klaar(err); });
  }

  StocuroRun.withSuccessHandler(function(result) {
    if (result.success) {
      slaLotTrackingOp(function (lotTrackingErr) {
        if (lotTrackingErr) {
          alert(t('peErrorSaving') + (lotTrackingErr.error || t('somethingWrong')));
          saveBtn.disabled = false;
          saveBtn.textContent = t('save');
          return;
        }
      slaStatusOp(function (statusErr) {
        if (statusErr) {
          alert(t('peErrorSaving') + (statusErr.error || t('somethingWrong')));
          saveBtn.disabled = false;
          saveBtn.textContent = t('save');
          return;
        }
        // Kwam je hier vandaan via
        // "Onbekende Producten" (een tijdelijk aangemaakt artikel afmaken),
        // ga dan terug naar die lijst i.p.v. naar de productpagina -- vaak
        // staan er meerdere te wachten, net als bij Onbekende Producten ->
        // Eenmalige Bestelling (v1.44).
        if (vanuitOnbekendeProducten) {
          showOnbekendeProducten();
          return;
        }
        showProductDetail(ean);
      });
      });
    } else {
      alert(t('peErrorSaving') + result.error);
      saveBtn.disabled = false;
      saveBtn.textContent = t('save');
    }
  }).withFailureHandler(function(err) {
    alert(t('peErrorSaving') + err.message);
    saveBtn.disabled = false;
    saveBtn.textContent = t('save');
  }).updateArtikelVeld(ean, updates);
}

function openPhotoModal(src) {
  document.getElementById('photoModalImg').src = src;
  document.getElementById('photoModal').classList.add('show');
}

function closePhotoModal() {
  document.getElementById('photoModal').classList.remove('show');
  document.getElementById('photoModalImg').src = '';
}

// Product Zoeken en Categorieën
// samengevoegd tot "Producten" met tabbalk -- twee ingangen op dezelfde
// productenlijst (vrij zoeken vs. gegroepeerd per categorie).
const PRODUCT_TABS = [
  ['product-search', 'searchProducts', showProductSearch],
  ['categorien', 'categories', showCategorien],
  ['voerdraden', 'vdTab', function () { showVoerdraden(); }, 'product-search'], // 4e veld: scherm-recht (v1.1.9)
];
function productTabsHtml(actief) {
  const zichtbaar = PRODUCT_TABS.filter(function (tab) { return heeftScherm(tab[3] || tab[0]); });
  if (zichtbaar.length <= 1) return '';
  let html = '<div style="margin: 0.5rem 0 1rem;">';
  zichtbaar.forEach(function (tab) {
    html += '<button class="hub-tab-btn' + (tab[0] === actief ? ' active' : '') + '" data-product-tab="' + tab[0] + '">' + t(tab[1]) + '</button>';
  });
  html += '</div>';
  return html;
}
function wireProductTabs() {
  document.querySelectorAll('[data-product-tab]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      const id = this.getAttribute('data-product-tab');
      const target = PRODUCT_TABS.find(function (tab) { return tab[0] === id; });
      if (target) target[2]();
    });
  });
}
function showProductHub() {
  const eerste = PRODUCT_TABS.find(function (tab) { return heeftScherm(tab[0]); });
  if (eerste) eerste[2]();
}

// =================================================================
// BESCHIKBAARHEID: één zoekbaar overzicht van "wat is er, hoeveel, waar,
// status en verbruik" per product -- bedoeld als landingsscherm voor de artsen-
// groep, zodat een arts niet meer door Voorraad/Vervaldatums/Verbruik &
// Trends heen hoeft te klikken voor die ene vraag. Klik door naar de
// volledige productdetailpagina (showProductDetail) voor alles wat hier
// niet in past (loten, transactiehistorie, bestelhistorie, ...). Toont
// ook inkoopprijs/voorraadwaarde -- een expliciete keuze, geen
// aparte financiele afscherming binnen dit scherm.
// =================================================================
// Moet in sync blijven met BESCHIKBAARHEID_VERBRUIK_DAGEN in
// config/constants.php -- alleen gebruikt voor de kolomtekst ("verbruik
// laatste N dagen"), de daadwerkelijke berekening gebeurt server-side.
const BESCHIKBAARHEID_VERBRUIK_DAGEN_JS = 90;

function showBeschikbaarheid() {
  setRoute('beschikbaarheid');
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  StocuroRun.withSuccessHandler(renderBeschikbaarheid).getBeschikbaarheid();
}

function beschikbaarheidLocatiesHtml(locaties) {
  if (!locaties || locaties.length === 0) return '<span class="muted">-</span>';
  return locaties.map(function (l) {
    return '<span class="kastlocatie-badge" title="' + escapeAttr(l.locatie) + ': ' + l.huidig + '">' + escapeHtml(l.locatie) + ' ' + l.huidig + '</span>';
  }).join(' ');
}

function renderBeschikbaarheid(data) {
  if (data.error) {
    document.getElementById('content').innerHTML = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('errorLabel') + ': ' + data.error + '</h2>';
    wire('backBtn', goBack);
    return;
  }

  let html = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('beschikbaarheidTitle') + '</h2>';
  html += '<p class="form-hint">' + t('bhHint') + '</p>';
  html += '<div class="search-box"><input type="text" id="bhSearchInput" placeholder="' + escapeAttr(t('psPlaceholder')) + '"></div>';
  html += '<div id="bhResults"><table class="naam-boven"><tr><th>' + t('colProduct') + '</th><th>' + t('colCategory') + '</th><th>' + t('colOrderType') + '</th><th>' + t('colStatus') + '</th><th>' + t('bhTotalUnits') + '</th><th>' + t('colLocation') + '</th><th>' + t('colExpiryDate') + '</th><th>' + tf('bhUsageDays', { n: BESCHIKBAARHEID_VERBRUIK_DAGEN_JS }) + '</th></tr>';
  data.forEach(function (item) {
    const statusBadge = item.status && item.status !== 'Actief'
      ? ' ' + statusBadgeHtml(item.status === 'Niet leverbaar' ? t('statusNietLeverbaar') : t('statusNietMeerInGebruik'))
      : '';
    const vervalHtml = item.eerstvolgendeVervaldatum
      ? item.eerstvolgendeVervaldatum + (item.loten6 > 0 ? ' ' + statusBadgeHtml('MONITOREN') : '')
      : '<span class="muted">-</span>';
    html += '<tr><td>' + listThumbHtml(item.foto, item.naam) + '<a class="product-link" data-ean="' + escapeAttr(item.ean) + '">' + escapeHtml(item.naam) + '</a>' + statusBadge + '</td>'
      + '<td>' + escapeHtml(item.categorie || '-') + '</td>'
      + '<td>' + besteltypeBadgeHtml(item.besteltype) + '</td>'
      + '<td>' + statusBadgeHtml(item.voorraadStatus) + '</td>'
      + '<td><strong>' + item.totaalStuks + '</strong></td>'
      + '<td>' + beschikbaarheidLocatiesHtml(item.locaties) + '</td>'
      + '<td>' + vervalHtml + '</td>'
      + '<td>' + item.verbruikRecent + '</td></tr>';
  });
  html += '</table></div>';

  document.getElementById('content').innerHTML = html;
  stapelNaamKolom(document.getElementById('bhResults'));
  wire('backBtn', goBack);

  document.querySelectorAll('.product-link').forEach(function (el) {
    el.addEventListener('click', function () { showProductDetail(this.getAttribute('data-ean')); });
  });

  document.getElementById('bhSearchInput').addEventListener('keyup', function () {
    const query = this.value.toLowerCase();
    document.querySelectorAll('#bhResults tbody.naam-groep').forEach(function (row) {
      row.style.display = row.textContent.toLowerCase().includes(query) ? '' : 'none';
    });
  });
}

// =================================================================
// VOORRAAD-MEGATABEL: na de persona-navigatie bleef de
// zijbalk "geen sterke toevoeging" -- 16 losse dashboard-bestemmingen
// achter dezelfde knoppenmuur, alleen in de kantlijn. Onderliggende
// oorzaak: bijna alle voorraad-achtige schermen (Overzicht, Bijvullen,
// Berging, Voorraadwaarde, Min/Max Advies, Vervaldatums, Lot-tracking,
// Vervalfocus, Verplaatsadvies, Beschikbaarheid, Actiecentrum) zijn
// dezelfde databron (artikel x locatie, met lot-detail erbij) net anders
// gefilterd. Dit is dus geen tabbalk-hub zoals de vorige ronde (dat
// verplaatst schermen alleen achter dezelfde knop, lost de "aparte
// pagina"-vraag niet echt op) maar ÉÉN tabel met filterchips (met live
// aantallen) en aan/uit-schakelbare kolommen. Backend: zie
// includes/voorraad_tabel.php voor de volledige toelichting -- die
// combineert alleen bestaande, al geteste berekeningen, voegt zelf geen
// nieuwe voorraadlogica toe.
// =================================================================
let voorraadTabelData = [];
let voorraadTabelFilter = 'alles';
let voorraadTabelZoek = '';
const voorraadTabelKolommen = { advies: false, vervaldatum: true, verbruik: false, producent: false, kastlocatie: false };

const VOORRAAD_TABEL_FILTERS = [
  ['alles', 'vtFilterAlles', function (r) { return true; }],
  ['leeg', 'vtFilterLeeg', function (r) { return r.voorraadStatus === 'LEEG'; }],
  ['laag', 'vtFilterLaag', function (r) { return r.voorraadStatus === 'LAAG'; }],
  ['bijvullen', 'vtFilterBijvullen', function (r) { return r.magBijvullen; }],
  ['berging', 'vtFilterBerging', function (r) { return r.bergingKanBestellen; }],
  ['handmatig', 'vtFilterHandmatig', function (r) { return r.handmatigNodig !== null; }],
  ['vervalt', 'vtFilterVervalt', function (r) { return r.loten6 > 0; }],
  ['advies', 'vtFilterAdvies', function (r) { return r.minMaxAdvies !== null; }],
  ['verplaats', 'vtFilterVerplaats', function (r) { return r.verplaatsAdvies !== null; }],
];

function showVoorraad(startFilter) {
  setRoute('voorraad');
  currentPage = 'voorraad';
  // startFilter (v1.0.77): bv. 'leeg' vanuit Rapportage. Als event-handler
  // krijgt deze functie een Event mee -- dan gewoon 'alles'.
  voorraadTabelFilter = (typeof startFilter === 'string' && VOORRAAD_TABEL_FILTERS.some(function (f) { return f[0] === startFilter; })) ? startFilter : 'alles';
  voorraadTabelZoek = '';
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  StocuroRun.withSuccessHandler(renderVoorraadTabel).getVoorraadTabel();
}

function renderVoorraadTabel(data) {
  if (data.error) {
    document.getElementById('content').innerHTML = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('errorLabel') + ': ' + data.error + '</h2>';
    wire('backBtn', goBack);
    return;
  }

  voorraadTabelData = data;

  let html = '<h2>' + t('stockHub') + '</h2>';
  html += '<p class="form-hint">' + t('vtHint') + '</p>';
  html += '<div class="search-box"><input type="text" id="vtSearchInput" placeholder="' + escapeAttr(t('psPlaceholder')) + '"></div>';
  html += '<div class="vt-filters" id="vtFilters"></div>';
  html += '<div class="vt-cols" id="vtCols">'
    + '<label><input type="checkbox" id="vtColAdvies"' + (voorraadTabelKolommen.advies ? ' checked' : '') + '> ' + t('vtColAdvies') + '</label>'
    + '<label><input type="checkbox" id="vtColVervaldatum"' + (voorraadTabelKolommen.vervaldatum ? ' checked' : '') + '> ' + t('colExpiryDate') + '</label>'
    + '<label><input type="checkbox" id="vtColVerbruik"' + (voorraadTabelKolommen.verbruik ? ' checked' : '') + '> ' + t('vtColUsage') + '</label>'
    + '<label><input type="checkbox" id="vtColProducent"' + (voorraadTabelKolommen.producent ? ' checked' : '') + '> ' + t('vtColProducer') + '</label>'
    + '<label><input type="checkbox" id="vtColKastlocatie"' + (voorraadTabelKolommen.kastlocatie ? ' checked' : '') + '> ' + t('vtColKastlocatie') + '</label>'
    + '</div>';
  html += '<div id="vtBergingActions" style="display:none;">'
    + '<div class="edit-actions">'
    + '<button class="action-btn" id="vtBergingDownloadMailBtn">' + t('bpDownloadMailKnop') + '</button> '
    + '<button class="edit-save" id="vtBergingMarkeerBtn">' + t('bpMarkeerKnop') + '</button>'
    + '</div>'
    + '<p class="form-hint">' + t('bpDownloadMailHint') + '</p>'
    + '<p class="form-hint">' + t('bpMarkeerHint') + '</p>'
    + '</div>';
  html += '<div id="vtTableContainer"></div>';

  document.getElementById('content').innerHTML = html;
  wire('backBtn', goBack);

  document.getElementById('vtSearchInput').addEventListener('keyup', function () {
    voorraadTabelZoek = this.value.toLowerCase();
    renderVoorraadTabelInhoud();
  });
  ['advies', 'vervaldatum', 'verbruik', 'producent', 'kastlocatie'].forEach(function (kolom) {
    document.getElementById('vtCol' + kolom.charAt(0).toUpperCase() + kolom.slice(1)).addEventListener('change', function () {
      voorraadTabelKolommen[kolom] = this.checked;
      renderVoorraadTabelInhoud();
    });
  });

  // Bugfix: deze twee knoppen leven in #vtBergingActions,
  // dat maar één keer wordt opgebouwd (hier), terwijl renderVoorraadTabelInhoud()
  // hieronder bij ELKE filterklik/kolomtoggle/zoekopdracht opnieuw draait.
  // Stonden deze listeners daar (zoals voorheen), dan kreeg de knop bij elke
  // her-render een NIEUWE listener erbij zonder de oude te verwijderen --
  // klik je daarna op downloaden, dan vuurt de download net zo vaak als er
  // her-renders zijn geweest (vandaar de meerdere downloadvensters). Nu één
  // keer gebonden, hier, buiten renderVoorraadTabelInhoud() om.
  const downloadBtn = document.getElementById('vtBergingDownloadMailBtn');
  if (downloadBtn) {
    downloadBtn.addEventListener('click', function () {
      downloadEnMailBergingBestellijst(voorraadTabelBergingSubset());
    });
  }
  const markeerBtn = document.getElementById('vtBergingMarkeerBtn');
  if (markeerBtn) markeerBtn.addEventListener('click', markeerBergingBesteldVanuitVoorraad);

  renderVoorraadTabelInhoud();
}

function voorraadTabelGefilterd() {
  const actief = VOORRAAD_TABEL_FILTERS.find(function (f) { return f[0] === voorraadTabelFilter; });
  const pred = actief ? actief[2] : VOORRAAD_TABEL_FILTERS[0][2];
  let rijen = voorraadTabelData.filter(pred);
  if (voorraadTabelZoek) {
    rijen = rijen.filter(function (r) {
      return (r.naam + ' ' + r.ean + ' ' + r.categorie + ' ' + r.locatie + ' ' + r.producent + ' ' + orderTypeLabel(r.besteltype)).toLowerCase().includes(voorraadTabelZoek);
    });
  }
  return rijen;
}

function renderVoorraadTabelInhoud() {
  // Filterchips: tellingen komen altijd uit de VOLLEDIGE dataset (niet de
  // al-gefilterde subset), zodat je altijd ziet hoeveel er in elke
  // categorie zitten, ook als je een andere chip actief hebt staan.
  let chipsHtml = '';
  VOORRAAD_TABEL_FILTERS.forEach(function (f) {
    const aantal = voorraadTabelData.filter(f[2]).length;
    chipsHtml += '<button class="filter-btn vt-filter-btn' + (f[0] === voorraadTabelFilter ? ' active' : '') + '" data-filter="' + f[0] + '">' + t(f[1]) + ' (' + aantal + ')</button>';
  });
  document.getElementById('vtFilters').innerHTML = chipsHtml;
  document.querySelectorAll('.vt-filter-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      voorraadTabelFilter = this.getAttribute('data-filter');
      renderVoorraadTabelInhoud();
    });
  });

  const bergingActiesEl = document.getElementById('vtBergingActions');
  bergingActiesEl.style.display = voorraadTabelFilter === 'berging' ? '' : 'none';

  const rijen = voorraadTabelGefilterd();
  // Geen prijs-/waardekolom meer in de lijstoverzichten (v1.0.76): prijzen
  // staan op de productpagina.
  const k = voorraadTabelKolommen;

  let html = '';
  if (rijen.length === 0) {
    html = '<p class="empty">' + t('vtEmpty') + '</p>';
  } else {
    html = '<table class="naam-boven"><tr><th>' + t('colProduct') + '</th><th>' + t('colCategory') + '</th><th>' + t('colOrderType') + '</th><th>' + t('colLocation') + '</th>'
      + '<th>' + t('colCurrent') + '</th><th>' + t('colMin') + '</th><th>' + t('colMax') + '</th><th>' + t('colStockStatus') + '</th>'
      // "voorraad scherm moet ook laten
      // zien wanneer een product in bestelling is, dit is geen actie maar
      // een bestelstatus" -- altijd zichtbaar (geen vtCols-toggle), net als
      // de Voorraadstatus-kolom hiernaast, en niet in de contextuele
      // actiekolom verderop (die toont alleen wat je NU zou kunnen doen,
      // dit is een blijvende status ongeacht welke actie er verder is).
      + '<th>' + t('colOrderStatus') + '</th>'
      + (k.advies ? '<th>' + t('vtColAdvies') + '</th>' : '')
      + (k.vervaldatum ? '<th>' + t('colExpiryDate') + '</th>' : '')
      + (k.verbruik ? '<th>' + tf('bhUsageDays', { n: BESCHIKBAARHEID_VERBRUIK_DAGEN_JS }) + '</th>' : '')
      + (k.producent ? '<th>' + t('vtColProducer') + '</th>' : '')
      + (k.kastlocatie ? '<th>' + t('vtColKastlocatie') + '</th>' : '')
      + '<th>' + t('colAction') + '</th></tr>';

    rijen.forEach(function (r) {
      const statusBadge = r.status && r.status !== 'Actief'
        ? ' ' + statusBadgeHtml(r.status === 'Niet leverbaar' ? t('statusNietLeverbaar') : t('statusNietMeerInGebruik'))
        : '';
      // Kamer-min is optioneel (v1.0.43), zie minCelHtml().
      const minCel = minCelHtml(r.isBerging, r.min);
      html += '<tr><td>' + listThumbHtml(r.foto, r.naam) + '<a class="product-link" data-ean="' + escapeAttr(r.ean) + '">' + escapeHtml(r.naam) + '</a>' + statusBadge + '</td>'
        + '<td>' + escapeHtml(r.categorie || '-') + '</td>'
        + '<td>' + besteltypeBadgeHtml(r.besteltype) + '</td>'
        + '<td>' + escapeHtml(r.locatie) + '</td>'
        + '<td>' + r.huidig + '</td><td>' + minCel + '</td><td>' + r.max + '</td>'
        + '<td>' + statusBadgeHtml(r.voorraadStatus) + '</td>';

      // Zelfde klikbare-badge-patroon als renderOverzichtTabellen()
      // hierboven -- alleen een link als er ook echt een openstaande order is.
      html += r.orderStatus
        ? '<td><a class="order-status-link" data-ean="' + escapeAttr(r.ean) + '">' + statusBadgeHtml(r.orderStatus) + '</a></td>'
        : '<td>' + statusBadgeHtml('-') + '</td>';

      if (k.advies) {
        // r.minMaxAdvies.min is null voor kamers (geen minimum-advies meer)
        // -- toon dan alleen het max-advies, en stuur data-min=0 mee (de
        // backend negeert min voor kamer-slots toch, zie applyMinMaxAdvies()).
        html += r.minMaxAdvies
          ? '<td>' + (r.isBerging ? tf('vtAdviesWaarde', { min: r.minMaxAdvies.min, max: r.minMaxAdvies.max }) : r.minMaxAdvies.max) + ' '
            + '<button class="action-btn mm-apply-btn" data-ean="' + escapeAttr(r.ean) + '" data-locatie="' + escapeAttr(r.locatie) + '" data-min="' + (r.isBerging ? r.minMaxAdvies.min : 0) + '" data-max="' + r.minMaxAdvies.max + '">' + t('mmApply') + '</button> '
            + '<button class="action-btn mm-negeer-btn" data-ean="' + escapeAttr(r.ean) + '" data-locatie="' + escapeAttr(r.locatie) + '">' + t('mmNegeer') + '</button></td>'
          : '<td class="muted">-</td>';
      }
      if (k.vervaldatum) {
        // Bugfix: niet meer blind 'MONITOREN' tonen
        // zodra er een lot < 6 maanden is (dat omvat ook VERLOPEN/
        // SPOEDGEBRUIK) -- de echte classificatie van includes/voorraad.php::
        // classifyVervalStatus() gebruiken, meegegeven als
        // eerstvolgendeVervaldatumStatus.
        const vervalHtml = r.eerstvolgendeVervaldatum
          ? r.eerstvolgendeVervaldatum + (r.eerstvolgendeVervaldatumStatus ? ' ' + statusBadgeHtml(r.eerstvolgendeVervaldatumStatus) : '')
          : '<span class="muted">-</span>';
        html += '<td>' + vervalHtml + '</td>';
      }
      if (k.verbruik) html += '<td>' + r.verbruikRecent + '</td>';
      if (k.producent) html += '<td>' + escapeHtml(r.producent || '-') + '</td>';
      // Hier staat de locatie al in
      // haar eigen kolom hiernaast, dus de kastlocatie-waarde zelf volstaat
      // (geen naamsoverlap-risico zoals op het Bijvullen-scherm, waar
      // bron- en bestemmingslocatie op dezelfde rij naast elkaar staan).
      if (k.kastlocatie) html += '<td>' + escapeHtml(r.kastlocatie || '-') + '</td>';

      // Actiekolom: contextueel, past bij het huidige filter/de rij --
      // bewust geen aparte kolom per mogelijke actie (dat zou meteen weer
      // een muur van lege cellen worden voor de rijen waar het niet van
      // toepassing is).
      let actieHtml = '<span class="muted">-</span>';
      if (r.verplaatsAdvies) {
        actieHtml = tf('vtVerplaatsNaar', { locatie: r.verplaatsAdvies.naar, dagen: r.verplaatsAdvies.daysLeft });
      } else if (r.handmatigNodig !== null) {
        actieHtml = '<button class="action-btn btn-bestellen" data-ean="' + escapeAttr(r.ean) + '" data-naam="' + escapeAttr(r.naam) + '" data-aantal="' + r.handmatigNodig + '">' + t('toOrder2') + '</button>' + dozenSuffixHtml(r.handmatigDozenNodig);
      } else if (r.magBijvullen) {
        actieHtml = statusBadgeHtml('LAAG') + ' +' + r.bijvullenHoeveel;
      } else if (r.moetBijgevuld) {
        // Bugfix: onder minimum, maar Berging heeft
        // zelf (nog) geen voorraad om vanuit bij te vullen -- dit MOET
        // zichtbaar blijven als tekort, niet als "-" (of erger, als
        // "voldoende voorraad") verdwijnen.
        actieHtml = statusBadgeHtml('LEEG') + ' ' + t('vtBergingLeeg') + ' (+' + r.bijvullenHoeveel + ')';
      }
      html += '<td>' + actieHtml + '</td></tr>';
    });
    html += '</table>';
  }

  document.getElementById('vtTableContainer').innerHTML = html;
  stapelNaamKolom(document.getElementById('vtTableContainer'));

  document.querySelectorAll('.product-link').forEach(function (el) {
    el.addEventListener('click', function () { showProductDetail(this.getAttribute('data-ean')); });
  });
  document.querySelectorAll('.order-status-link').forEach(function (el) {
    el.addEventListener('click', function () { showOrderDetailVoorEan(this.getAttribute('data-ean')); });
  });
  document.querySelectorAll('.mm-apply-btn').forEach(function (btn) {
    btn.addEventListener('click', function () { applyMinMaxRowVoorraadTabel(this); });
  });
  document.querySelectorAll('.mm-negeer-btn').forEach(function (btn) {
    btn.addEventListener('click', function () { negeerMinMaxRow(this); });
  });
  document.querySelectorAll('.btn-bestellen').forEach(function (btn) {
    btn.addEventListener('click', function () {
      openBestellingModal(this.getAttribute('data-ean'), this.getAttribute('data-naam'), this.getAttribute('data-aantal'));
    });
  });
  // Bugfix: de download/markeer-knoppen worden NIET
  // hier gebonden -- ze leven buiten #vtTableContainer (dat hierboven wel
  // steeds vervangen wordt) en zouden anders bij elke aanroep van deze
  // functie een extra listener erbij krijgen. Zie renderVoorraadTabel()
  // voor de eenmalige binding.
}

// Zelfde als applyMinMaxRow() (elders in dit bestand, bij het oude
// Min/Max Advies-scherm), maar herlaadt na afloop de megatabel i.p.v. het
// hele scherm opnieuw op te halen -- de rij blijft gewoon zichtbaar (met
// bijgewerkt min/max), zodat je verder kan met de volgende rij.
function applyMinMaxRowVoorraadTabel(btn) {
  const ean = btn.getAttribute('data-ean');
  const locatie = btn.getAttribute('data-locatie');
  const min = parseInt(btn.getAttribute('data-min'), 10);
  const max = parseInt(btn.getAttribute('data-max'), 10);
  btn.disabled = true;
  btn.textContent = t('mmApplying');
  StocuroRun.withSuccessHandler(function (result) {
    if (result.success) {
      showVoorraad();
    } else {
      alert(t('mmErrorApplying') + result.error);
      btn.disabled = false;
      btn.textContent = t('mmApply');
    }
  }).withFailureHandler(function (err) {
    alert(t('mmErrorApplying') + err.message);
    btn.disabled = false;
    btn.textContent = t('mmApply');
  }).applyMinMaxAdvies(ean, locatie, min, max);
}

// Vertaalt de megatabel-rijvorm naar wat downloadEnMailBergingBestellijst()/
// bergingBestellijstPdfRijen()/bergingMailtoUrl() (elders in dit bestand,
// gebouwd voor het oude losse Berging-scherm) verwachten -- zelfde
// PDF/mailto-logica, geen duplicaat.
function voorraadTabelBergingSubset() {
  return voorraadTabelData.filter(function (r) { return r.bergingKanBestellen; }).map(function (r) {
    return { naam: r.naam, artikelref: r.artikelref, dozenNodig: r.bergingDozenNodig, nodig: r.bergingNodig, logistiekCode: r.logistiekCode };
  });
}

function markeerBergingBesteldVanuitVoorraad() {
  if (!confirm(t('bpMarkeerConfirm'))) return;
  apiPost('api/berging.php', { actie: 'markeer_besteld' }, function (result) {
    alert(tf('bpMarkeerGelukt', { aantal: result.aantalGemarkeerd }));
    showVoorraad();
  }, function (err) {
    alert(err.error || t('somethingWrong'));
  });
}

// =================================================================
// BIJVULLEN : een eigen
// dashboard voor laboranten om aan het eind van (of gedurende) de dag
// fysiek bij te vullen. "magBijvullen" bestond al als filterchip in
// Voorraad, maar dat is een passieve weergave binnen een tabel met veel
// andere kolommen/filters -- dit scherm is puur actiegericht: per
// kamerlocatie die tekort heeft, welk product en hoeveel, plus een
// geïntegreerd scanveld dat de verplaatsing van Berging naar die locatie
// meteen boekt. Geen nieuwe transactielogica: hergebruikt getVoorraadTabel()
// or de leeslijst en api/verplaatsing.php ongewijzigd voor het boeken.
function showBijvullen() {
  setRoute('bijvullen');
  currentPage = 'bijvullen';
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  StocuroRun.withSuccessHandler(function (voorraad) {
    fetchLocaties(function (locRows) {
      // "Schap leeg"-meldingen (v1.1.10); lukt dat niet, dan gewoon zonder.
      fetch('api/schap_leeg.php', { credentials: 'same-origin' }).then(function (r) { return r.json(); })
        .then(function (d) { bvSchapLeeg = (d && !d.error) ? d : {}; }).catch(function () { bvSchapLeeg = {}; })
        .then(function () { renderBijvullen(voorraad, locRows); });
    });
  }).getVoorraadTabel();
}

// "Schap leeg" (v1.1.10): "Al 3 dagen niet beschikbaar (sinds 6 dec, 2× gemeld)".
function slDagenTekst(st) {
  if (!st) return '';
  const sinds = new Date(String(st.begin).replace(' ', 'T')).toLocaleDateString(CURRENT_LANG === 'en' ? 'en-GB' : 'nl-NL', { day: 'numeric', month: 'short' });
  const hoofd = st.dagen <= 1 ? t('slVandaagNiet') : tf('slDagenNiet', { n: st.dagen });
  return hoofd + ' (' + tf('slSinds', { datum: sinds }) + (st.meldingen > 1 ? ', ' + tf('slKeerGemeld', { n: st.meldingen }) : '') + ')';
}

function renderBijvullen(voorraad, locRows) {
  if (voorraad.error) {
    document.getElementById('content').innerHTML = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('errorLabel') + ': ' + voorraad.error + '</h2>';
    wire('backBtn', goBack);
    return;
  }

  const bergingRow = locRows.find(function (r) { return r.slot === 'berging'; });
  const bergingNaam = bergingRow ? bergingRow.naam : null;
  const kamerLocaties = actieveLocatieNamenBestelling(locRows);

  // Een
  // kastlocatie-waarde (bv. "Kast 1") is NOOIT uniek op zichzelf -- "Kast 1"
  // in Berging en "Kast 1" in de Interventiekamer zijn twee compleet
  // verschillende schappen die toevallig hetzelfde heten. Daarom hieronder
  // ALTIJD de locatienaam + kastlocatie samen tonen (nooit kastlocatie
  // alleen), zowel voor de bron (Berging) als de bestemming (de kamer zelf).
  // De bron-kastlocatie staat niet op de "magBijvullen"-rij zelf (die is van
  // de kamer) maar op de Berging-rij van hetzelfde artikel -- daarom hier
  // een aparte opzoeking over de volledige, ongefilterde voorraad-dataset.
  function locatieMetKastlocatieLabel(locatieNaam, kastlocatie) {
    return locatieNaam + (kastlocatie ? ': ' + kastlocatie : '');
  }
  const bergingKastlocatiePerEan = {};
  if (bergingNaam) {
    voorraad.forEach(function (r) {
      if (r.locatie === bergingNaam) bergingKastlocatiePerEan[r.ean] = r.kastlocatie;
    });
  }

  // Bugfix: dit filterde voorheen alleen op
  // "magBijvullen" (kamerlocatie, actief, onder minimum, besteltype
  // Automatisch, ÉN Berging heeft er zelf voorraad van). Stond Berging op
  // nul, dan verdween de rij hier volledig uit beeld, en een lege lijst
  // werd hieronder gelezen als "alles op peil" -- terwijl er juist een
  // fors tekort was. "moetBijgevuld" (server-side, includes/voorraad_tabel.php)
  // laat elk tekort zien, ook als Berging het nu niet kan vullen; per rij
  // wordt hieronder apart getoond of het NU al kan (magBijvullen) of niet.
  //
  // v1.0.76: Handmatig/Eenmalig bestelde producten die het magazijn NIET
  // heeft, horen hier niet -- die kun je niet bijvullen, die moeten besteld
  // worden (Bestellingen). Ligt zo'n product wél in het magazijn
  // (magBijvullen), dan blijft het staan: dan kan het gewoon bijgevuld
  // worden. Automatisch-producten met een leeg magazijn blijven als
  // waarschuwing staan (zie hierboven).
  const kanNietBijvullen = function (r) { return !r.magBijvullen && r.besteltype !== 'Automatisch'; };
  const rijen = voorraad.filter(function (r) { return r.moetBijgevuld && !kanNietBijvullen(r); });
  const teBestellenEans = {};
  voorraad.forEach(function (r) { if (r.moetBijgevuld && kanNietBijvullen(r)) teBestellenEans[r.ean] = true; });
  const aantalTeBestellen = Object.keys(teBestellenEans).length;
  const perLocatie = {};
  rijen.forEach(function (r) {
    perLocatie[r.locatie] = perLocatie[r.locatie] || [];
    perLocatie[r.locatie].push(r);
  });
  // v1.1.9: wat besteld moet worden (Handmatig/Eenmalig, niet in het
  // magazijn) staat er ook bij, apart, met de bestelstatus: zo is te zien
  // dat erop gewacht wordt. Niet om te scannen.
  const wachtPerLocatie = {};
  voorraad.forEach(function (r) {
    if (!(r.moetBijgevuld && kanNietBijvullen(r))) return;
    (wachtPerLocatie[r.locatie] = wachtPerLocatie[r.locatie] || []).push(r);
  });

  // v1.0.83: zelfde opbouw als Verbruik/Ontvangst: 1) welke locatie,
  // 2) paklijst (wat pak je uit het magazijn, wordt live afgevinkt tijdens
  // het scannen), 3) scannen met de live scanlijst.
  const locatiesMetTekort = Object.keys(perLocatie).sort();
  // Noodvoorraad als eigen keuze (v1.1.7), bijv. de Noodbak in de Container:
  // de paklijst toont dan alleen wat er in die kast ontbreekt, en bijvullen
  // boekt rechtstreeks op die kast.
  const scanKeuzes = (locRows || []).filter(function (r) { return r.scanKeuze && r.actief == 1; });
  const noodRijen = function (bron, sk) {
    const uit = [];
    (bron || []).forEach(function (r) {
      const k = (r.kasten || []).find(function (x) { return x.kast === sk.naam; });
      if (!k) return;
      const onderPeil = k.min > 0 ? k.voorraad < k.min : k.voorraad < k.max;
      const tekort = onderPeil ? k.max - Math.max(0, k.voorraad) : 0;
      if (tekort > 0) uit.push(Object.assign({}, r, { bijvullenHoeveel: tekort, kastlocatie: '', kasten: [], huidig: k.voorraad, max: k.max }));
    });
    return uit;
  };
  scanKeuzes.forEach(function (sk) {
    const rijenNood = noodRijen(perLocatie[sk.locatie], sk);
    if (rijenNood.length) perLocatie[sk.naam] = rijenNood;
    const wachtNood = noodRijen(wachtPerLocatie[sk.locatie], sk);
    if (wachtNood.length) wachtPerLocatie[sk.naam] = wachtNood;
  });
  const keuzeLocaties = kamerLocaties.concat(scanKeuzes.map(function (sk) { return sk.naam; }))
    .sort(function (a, b) { return (perLocatie[b] ? 1 : 0) - (perLocatie[a] ? 1 : 0); });
  let gekozen = (bvGekozenLocatie && keuzeLocaties.indexOf(bvGekozenLocatie) !== -1) ? bvGekozenLocatie : (locatiesMetTekort[0] || keuzeLocaties[0] || '');
  // Wat vandaag als "schap leeg" gemeld is, telt niet mee in de tellers (v1.1.10).
  const vandaagSchapLeeg = function (r) { const st = bvSchapLeeg[r.ean + '|' + (bergingNaam || '')]; return !!(st && st.vandaag); };
  const totaalStuks = rijen.reduce(function (a, r) { return a + (r.magBijvullen && !vandaagSchapLeeg(r) ? r.bijvullenHoeveel : 0); }, 0);

  let html = '<h2>' + t('bvTitle') + '</h2>';
  html += '<p class="form-hint">' + (bergingNaam ? tf('bvHint', { berging: bergingNaam }) : t('bvHintGeenBerging')) + '</p>';
  html += '<div id="scanResultaat"></div>';
  html += '<div class="bv-kpis">'
    + '<div class="bv-kpi"><span class="bv-kpi-waarde">' + rijen.filter(function (r) { return r.magBijvullen && !vandaagSchapLeeg(r); }).length + '</span><span class="bv-kpi-label">' + t('bvKpiProducten') + '</span></div>'
    + '<div class="bv-kpi"><span class="bv-kpi-waarde">' + totaalStuks + '</span><span class="bv-kpi-label">' + t('bvKpiStuks') + '</span></div>'
    + '<div class="bv-kpi"><span class="bv-kpi-waarde">' + locatiesMetTekort.length + '</span><span class="bv-kpi-label">' + t('bvKpiLocaties') + '</span></div></div>';
  const meldingen = [];
  if (bergingNaam && window.CURRENT_USER && window.CURRENT_USER.logistiekMagazijn) meldingen.push('ℹ️ ' + escapeHtml(tf('bvLogistiek', { berging: bergingNaam })));
  if (aantalTeBestellen > 0) {
    const magBestellingen = ['bestellingen', 'bestellers', 'open-orders', 'mijn-bestellingen'].some(heeftScherm);
    meldingen.push('🛒 ' + escapeHtml(tf('bvTeBestellen', { n: aantalTeBestellen }))
      // v1.1.9: wat op een bestelling wacht is standaard verborgen; hiermee zichtbaar.
      + ' <button class="action-btn" id="bvWachtToggle">' + t(bvToonWacht ? 'bvWachtVerberg' : 'bvWachtToon') + '</button>'
      + (magBestellingen ? ' <button class="action-btn" id="bvNaarBestellingen">' + t('bvNaarBestellingen') + '</button>' : ''));
  }
  if (meldingen.length) html += '<div class="bv-meldingen">' + meldingen.map(function (m) { return '<div class="bv-melding">' + m + '</div>'; }).join('') + '</div>';

  if (locatiesMetTekort.length === 0) {
    html += '<div class="bv-allesop"><div class="bv-allesop-icoon">✅</div><div>' + t('bvAllesOpPeil') + '</div></div>';
  }
  html += '<div id="formError" class="login-error" style="display:none;"></div>';
  html += stapHtml(1, t('bvStapLocatie'), keuzeknoppenHtml('bvNaarLocatie', keuzeLocaties, gekozen));
  html += '<div id="bvPaklijstStap"></div>';
  html += stapHtml(3, t('bvStapScannen'), scanVakHtml('bvGs1', 'bvGs1Hint', 'bvLijst'));
  html += '<div id="onbekendPaneel"></div>';
  html += '<div class="edit-actions"><button class="edit-save" id="bvSubmit">' + t('tfSave') + '</button></div>';

  document.getElementById('content').innerHTML = html;
  wire('bvNaarBestellingen', function () { showBestellingen('teBestellen'); });
  // Wachtende producten tonen/verbergen zonder opnieuw te tekenen (scans blijven staan).
  const content = document.getElementById('content');
  content.classList.toggle('bv-toon-wacht', bvToonWacht);
  wire('bvWachtToggle', function () {
    bvToonWacht = !bvToonWacht;
    content.classList.toggle('bv-toon-wacht', bvToonWacht);
    this.textContent = t(bvToonWacht ? 'bvWachtVerberg' : 'bvWachtToon');
  });

  // Aantal producten per locatie als badge op de locatieknop.
  document.querySelectorAll('#bvNaarLocatieKnoppen .keuzeknop').forEach(function (b) {
    const n = (perLocatie[b.getAttribute('data-waarde')] || []).length;
    const w = (wachtPerLocatie[b.getAttribute('data-waarde')] || []).length;
    b.insertAdjacentHTML('beforeend', ' <span class="bv-teller' + (n ? '' : ' leeg') + '">' + (n || '✓') + '</span>'
      + (w ? ' <span class="bv-teller wacht" title="' + escapeAttr(tf('bvWachtTitel', { n: w })) + '">⏳' + w + '</span>' : ''));
  });

  // Gescande stuks per EAN (uit de live scanlijst) -> paklijst afvinken.
  let gescand = {};
  // Blok "Wacht op bestelling" (v1.1.9): niet te scannen, wel zichtbaar.
  function wachtHtml(loc) {
    const lijst = wachtPerLocatie[loc] || [];
    if (!lijst.length) return '';
    let h = '<div class="bv-wacht-blok"><div class="bv-leeg-kop bv-wacht-kop">⏳ ' + escapeHtml(t('bvWachtKop')) + '</div><div class="bv-paklijst">';
    lijst.slice().sort(function (a, b) { return a.naam.localeCompare(b.naam, 'nl'); }).forEach(function (r) {
      const status = r.orderStatus === 'In bestelling' ? ['in', t('bvInBestelling')]
        : (r.orderStatus === 'Gedeeltelijk ontvangen' ? ['deels', t('bvDeelsOntvangen')] : ['nog', t('bvNogTeBestellen')]);
      h += '<div class="bv-item bv-wacht"><span class="list-thumb-placeholder bv-foto" data-ean="' + escapeAttr(r.ean) + '">' + escapeHtml((r.naam || '?').trim().charAt(0).toUpperCase()) + '</span>'
        + '<div class="bv-item-info"><a class="product-link bv-item-naam" data-ean="' + escapeAttr(r.ean) + '">' + escapeHtml(r.naam) + '</a>'
        + '<div class="bv-item-sub">' + escapeHtml(tf('bvNuVanMax', { huidig: r.huidig, max: r.max })) + ' ' + besteltypeBadgeHtml(r.besteltype) + '</div></div>'
        + '<div class="bv-item-aantal"><span class="bv-bestelstatus ' + status[0] + '">' + escapeHtml(status[1]) + '</span>'
        + '<div class="bv-item-sub">' + escapeHtml(tf('bvTekortVan', { n: r.bijvullenHoeveel })) + '</div></div></div>';
    });
    return h + '</div></div>';
  }
  function paklijstHtml(loc) {
    const lijst = (perLocatie[loc] || []).slice();
    if (!lijst.length) return '<p class="scanlijst-leeg">' + escapeHtml(tf('bvLocatieOpPeil', { loc: loc })) + '</p>' + wachtHtml(loc);
    // "Schap leeg" (v1.1.10): vandaag gemeld = vandaag niet in de paklijst.
    const slStatus = function (r) { return bvSchapLeeg[r.ean + '|' + (bergingNaam || '')] || null; };
    const vandaagLeeg = lijst.filter(function (r) { return r.magBijvullen && slStatus(r) && slStatus(r).vandaag; });
    const kan = lijst.filter(function (r) { return r.magBijvullen && !(slStatus(r) && slStatus(r).vandaag); });
    const leeg = lijst.filter(function (r) { return !r.magBijvullen; });
    // Op volgorde van de kast in het magazijn: zo loop je één keer langs.
    kan.sort(function (a, b) {
      return String(bergingKastlocatiePerEan[a.ean] || '~').localeCompare(String(bergingKastlocatiePerEan[b.ean] || '~'), 'nl', { numeric: true }) || a.naam.localeCompare(b.naam, 'nl');
    });
    let klaar = 0, stuksNodig = 0, stuksGescand = 0;
    let h = '';
    kan.forEach(function (r) {
      const n = Math.min(gescand[r.ean] || 0, r.bijvullenHoeveel);
      stuksNodig += r.bijvullenHoeveel; stuksGescand += n;
      const status = n >= r.bijvullenHoeveel ? 'klaar' : (n > 0 ? 'deels' : '');
      if (status === 'klaar') klaar++;
      const vanaf = bergingNaam ? locatieMetKastlocatieLabel(bergingNaam, bergingKastlocatiePerEan[r.ean]) : '-';
      // V2 stap 1c: ligt het product in meerdere kasten, dan per kast wat erbij moet.
      const kastTekorten = (r.kasten || []).filter(function (k) { return k.max - Math.max(0, k.voorraad) > 0; });
      const naar = kastTekorten.length > 1
        ? loc + ': ' + kastTekorten.map(function (k) { return (k.kast || t('tlZonderKast')) + ' +' + (k.max - Math.max(0, k.voorraad)); }).join(', ')
        : locatieMetKastlocatieLabel(loc, kastTekorten.length === 1 ? kastTekorten[0].kast : r.kastlocatie);
      h += '<div class="bv-item ' + status + '">'
        + '<span class="list-thumb-placeholder bv-foto" data-ean="' + escapeAttr(r.ean) + '">' + escapeHtml((r.naam || '?').trim().charAt(0).toUpperCase()) + '</span>'
        + '<div class="bv-item-info"><a class="product-link bv-item-naam" data-ean="' + escapeAttr(r.ean) + '">' + escapeHtml(r.naam) + '</a>'
        + '<div class="bv-route"><span>📦 ' + escapeHtml(vanaf) + '</span><span class="bv-route-pijl">→</span><span>📍 ' + escapeHtml(naar) + '</span></div>'
        + '<div class="bv-item-sub">' + escapeHtml(tf('bvNuVanMax', { huidig: r.huidig, max: r.max })) + ' ' + besteltypeBadgeHtml(r.besteltype) + '</div>'
        + (slStatus(r) ? '<div class="bv-schapleeg-badge">🚫 ' + escapeHtml(slDagenTekst(slStatus(r))) + '</div>' : '') + '</div>'
        + '<div class="bv-item-aantal">' + (status === 'klaar' ? '<span class="bv-vink">✓</span>' : '<strong>+' + r.bijvullenHoeveel + '</strong>')
        + (n > 0 && status !== 'klaar' ? '<div class="bv-item-sub">' + escapeHtml(tf('bvGescandVan', { n: n, m: r.bijvullenHoeveel })) + '</div>' : '')
        + (status !== 'klaar' && bergingNaam ? '<button type="button" class="bv-schapleeg-knop" data-ean="' + escapeAttr(r.ean) + '" title="' + escapeAttr(tf('slKnopTitel', { berging: bergingNaam })) + '">' + t('slKnop') + '</button>' : '')
        + '</div></div>';
    });
    let kop = '';
    if (kan.length) {
      const pct = stuksNodig ? Math.round(100 * stuksGescand / stuksNodig) : 0;
      kop = '<div class="bv-voortgang"><div class="bv-voortgang-tekst">' + escapeHtml(tf('bvVoortgang', { klaar: klaar, n: kan.length, stuks: stuksGescand, totaal: stuksNodig })) + '</div>'
        + '<div class="bv-balk"><div class="bv-balk-vul" style="width:' + pct + '%"></div></div></div>';
    }
    if (leeg.length) {
      // Tekort bevestigd, maar het magazijn heeft er zelf niets van --
      // apart als waarschuwing, nooit te verwarren met "voldoende".
      h += '<div class="bv-leeg-kop">⚠️ ' + escapeHtml(tf('bvMagazijnLeegKop', { berging: bergingNaam || '-' })) + '</div>';
      leeg.forEach(function (r) {
        h += '<div class="bv-item waarschuwing"><span class="list-thumb-placeholder bv-foto" data-ean="' + escapeAttr(r.ean) + '">' + escapeHtml((r.naam || '?').trim().charAt(0).toUpperCase()) + '</span>'
          + '<div class="bv-item-info"><a class="product-link bv-item-naam" data-ean="' + escapeAttr(r.ean) + '">' + escapeHtml(r.naam) + '</a>'
          + '<div class="bv-item-sub">' + escapeHtml(tf('bvNuVanMax', { huidig: r.huidig, max: r.max })) + ' ' + besteltypeBadgeHtml(r.besteltype) + '</div></div>'
          + '<div class="bv-item-aantal"><span class="bv-tekort">' + escapeHtml(tf('bvTekortVan', { n: r.bijvullenHoeveel })) + '</span></div></div>';
      });
    }
    // Vandaag als schap leeg gemeld: ingeklapt, met "ongedaan maken".
    let slBlok = '';
    if (vandaagLeeg.length) {
      slBlok = '<div class="bv-schapleeg-blok' + (bvToonSchapLeeg ? ' open' : '') + '"><button type="button" class="bv-schapleeg-toggle">🚫 '
        + escapeHtml(tf('slVandaagKop', { n: vandaagLeeg.length, berging: bergingNaam || '-' })) + ' <span>' + t(bvToonSchapLeeg ? 'slVerberg' : 'slToon') + '</span></button>';
      if (bvToonSchapLeeg) {
        slBlok += '<div class="bv-paklijst">' + vandaagLeeg.map(function (r) {
          return '<div class="bv-item gedimd"><span class="list-thumb-placeholder bv-foto" data-ean="' + escapeAttr(r.ean) + '">' + escapeHtml((r.naam || '?').trim().charAt(0).toUpperCase()) + '</span>'
            + '<div class="bv-item-info"><a class="product-link bv-item-naam" data-ean="' + escapeAttr(r.ean) + '">' + escapeHtml(r.naam) + '</a>'
            + '<div class="bv-schapleeg-badge">🚫 ' + escapeHtml(slDagenTekst(slStatus(r))) + '</div></div>'
            + '<div class="bv-item-aantal"><strong>+' + r.bijvullenHoeveel + '</strong><button type="button" class="bv-schapleeg-ongedaan" data-ean="' + escapeAttr(r.ean) + '">' + t('slOngedaan') + '</button></div></div>';
        }).join('') + '</div>';
      }
      slBlok += '</div>';
    }
    return kop + '<div class="bv-paklijst">' + h + '</div>' + slBlok + wachtHtml(loc);
  }
  function tekenPaklijst() {
    const loc = document.getElementById('bvNaarLocatie').value;
    const el = document.getElementById('bvPaklijstStap');
    el.innerHTML = stapHtml(2, escapeHtml(tf('bvStapPaklijst', { berging: bergingNaam || '-' })), paklijstHtml(loc));
    vulFotoPlekken(el, '.bv-foto');
    el.querySelectorAll('.product-link').forEach(function (a) {
      if (!heeftScherm('product-search')) { a.classList.remove('product-link'); return; }
      a.addEventListener('click', function () { showProductDetail(this.getAttribute('data-ean')); });
    });
    // "Schap leeg" (v1.1.10)
    function herlaadSchapLeeg() {
      return fetch('api/schap_leeg.php', { credentials: 'same-origin' }).then(function (r) { return r.json(); })
        .then(function (d) { if (d && !d.error) bvSchapLeeg = d; tekenPaklijst(); });
    }
    el.querySelectorAll('.bv-schapleeg-knop').forEach(function (b) {
      b.addEventListener('click', function () {
        const knop = this; knop.disabled = true;
        const ean = knop.getAttribute('data-ean');
        apiPost('api/schap_leeg.php', { actie: 'melden', ean: ean, van_locatie: bergingNaam }, function (res) {
          if (res && res.success === false) { knop.disabled = false; alert(res.error || t('somethingWrong')); return; }
          if (bvSchapLeegRonde.indexOf(ean) === -1) bvSchapLeegRonde.push(ean);
          herlaadSchapLeeg();
        }, function (err) { knop.disabled = false; alert((err && err.error) || t('somethingWrong')); });
      });
    });
    el.querySelectorAll('.bv-schapleeg-ongedaan').forEach(function (b) {
      b.addEventListener('click', function () {
        const knop = this; knop.disabled = true;
        const ean = knop.getAttribute('data-ean');
        apiPost('api/schap_leeg.php', { actie: 'ongedaan', ean: ean, van_locatie: bergingNaam }, function (res) {
          if (res && res.success === false) { knop.disabled = false; alert(res.error || t('somethingWrong')); return; }
          bvSchapLeegRonde = bvSchapLeegRonde.filter(function (x) { return x !== ean; });
          herlaadSchapLeeg();
        }, function (err) { knop.disabled = false; alert((err && err.error) || t('somethingWrong')); });
      });
    });
    const slToggle = el.querySelector('.bv-schapleeg-toggle');
    if (slToggle) slToggle.addEventListener('click', function () { bvToonSchapLeeg = !bvToonSchapLeeg; tekenPaklijst(); });
  }
  bindKeuzeknoppen('bvNaarLocatie', function (waarde) { bvGekozenLocatie = waarde; tekenPaklijst(); });
  tekenPaklijst();

  initGs1ScanHint('bvGs1', 'bvGs1Hint');
  bvLaatstGeflitst = -1;
  const bvLijst = initScanLijst({
    ta: 'bvGs1', lijst: 'bvLijst', soort: 'verplaatsen', knop: 'bvSubmit', locatie: function () { return bergingNaam || ''; }, locatieKnoppen: ['bvNaarLocatie'],
    knopTekst: function (n) { return tf('tfKnopVerplaats', { n: n, van: bergingNaam || '-', naar: document.getElementById('bvNaarLocatie').value }); },
    // Scanbalk: melden als het gescande product niet op de paklijst staat (v1.1.9).
    balkMelding: function (g) {
      const loc = document.getElementById('bvNaarLocatie').value;
      const opLijst = (perLocatie[loc] || []).some(function (r) { return r.ean === g.ean; });
      if (opLijst && bvSchapLeeg[g.ean + '|' + (bergingNaam || '')]) return t('slToch'); // toch gevonden: na opslaan is hij weer beschikbaar
      return opLijst ? null : t('sbNietOpLijst');
    },
    onRender: function (groepen, laatste, laatsteIndex) {
      gescand = {};
      groepen.forEach(function (g) { if (g.type === 'product') gescand[g.ean] = (gescand[g.ean] || 0) + g.stuks; });
      tekenPaklijst();
      // Het net gescande product licht op in de paklijst (alleen bij een nieuwe scan).
      if (laatste && laatste.type === 'product' && laatsteIndex > bvLaatstGeflitst) {
        const naam = document.querySelector('#bvPaklijstStap .bv-item-naam[data-ean="' + CSS.escape(laatste.ean) + '"]');
        const rij = naam ? naam.closest('.bv-item') : null;
        if (rij) {
          rij.classList.add('net-gescand');
          const r = rij.getBoundingClientRect();
          if (r.top < 0 || r.bottom > window.innerHeight - 90) rij.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
      }
      bvLaatstGeflitst = Math.max(bvLaatstGeflitst, laatsteIndex);
    },
  });
  if (bvNaResultaat) {
    toonScanResultaat('scanResultaat', bvNaResultaat.titel, bvNaResultaat.groepen, [], 'bvGs1');
    bvNaResultaat = null;
  }

  const btn = document.getElementById('bvSubmit');
  function doSubmit(omschrijvingen) {
    if (!bergingNaam) { alert(t('bvHintGeenBerging')); return; }
    const errorEl = document.getElementById('formError');
    errorEl.style.display = 'none';
    btn.disabled = true;

    apiPost('api/verplaatsing.php', {
      actie: 'verplaatsen',
      gs1_raw: document.getElementById('bvGs1').value,
      van_locatie: bergingNaam,
      naar_locatie: document.getElementById('bvNaarLocatie').value,
      reden: '',
      opmerking: '',
      omschrijvingen: omschrijvingen || {},
      schap_leeg_eans: bvSchapLeegRonde,
    }, function (result) {
      if (result.onbekend) {
        btn.disabled = false;
        toonOnbekendeBarcodesPaneel('onbekendPaneel', result.onbekendeRegels, doSubmit);
        return;
      }
      if (result.success === false) {
        btn.disabled = false;
        errorEl.textContent = result.error || t('somethingWrong');
        errorEl.style.display = 'block';
        return;
      }
      // Herladen: dit scherm is bedoeld om meerdere producten na elkaar
      // bij te vullen. De bijgewerkte paklijst verschijnt met bovenaan
      // de bevestiging van wat er net verplaatst is.
      bvNaResultaat = { titel: tf('tfProcessed', { n: result.verwerkt }), groepen: bvLijst.groepen() };
      bvSchapLeegRonde = []; // op naam gezet
      showBijvullen();
    }, function (err) {
      btn.disabled = false;
      errorEl.textContent = err.error || t('somethingWrong');
      errorEl.style.display = 'block';
    });
  }
  btn.addEventListener('click', function () { doSubmit({}); });
}
// Bijvullen: gekozen locatie en de bevestiging blijven bewaard over het herladen heen.
let bvGekozenLocatie = '';
let bvToonWacht = false; // "Wacht op bestelling" zichtbaar (v1.1.9)
let bvLaatstGeflitst = -1; // laatste scanregel die in de paklijst is opgelicht
let bvSchapLeeg = {}; // "Schap leeg": open meldingen per ean|bronlocatie (v1.1.10)
// Meldingen in deze bijvulronde: gaan mee met het opslaan, zodat ze op naam
// komen van wie opslaat (het scanaccount meldt zonder pas).
var bvSchapLeegRonde = []; // var: setRoute() gebruikt hem al tijdens het laden
let bvToonSchapLeeg = false;
let bvNaResultaat = null;

// =================================================================
// BESTELLINGEN: Te Bestellen (Handmatig), Open Orders en Mijn
// Bestellingen waren 3 tabs
// achter dezelfde knop -- nog steeds 3 aparte databronnen/weergaven. Dit
// is genoeg dezelfde onderliggende vraag ("wat moet er nog besteld
// worden, en wat is de status") om er ÉÉN tabel van te maken met een
// statusfilter, i.p.v. een tabbalk. Geen nieuwe backend-aggregatie: de
// drie bestaande endpoints worden hier client-side samengevoegd tot één
// rijvorm. Rijklik gaat naar de bestaande detailpagina's (Order-detail /
// Eenmalige-bestelling-detail); een nog-niet-bestaande "Handmatig"-rij
// (nog geen order) krijgt de bestaande bestel-modal.
// =================================================================
let bestellingenData = [];
let bestellingenFilter = 'alles';
let bestellingenFotos = {};

const BESTELLINGEN_FILTERS = [
  ['alles', 'bsFilterAlles', function (r) { return true; }],
  ['teBestellen', 'bsFilterTeBestellen', function (r) { return r.type === 'handmatig'; }],
  ['inBestelling', 'bsFilterInBestelling', function (r) { return r.status === 'In bestelling'; }],
  ['gedeeltelijk', 'bsFilterGedeeltelijk', function (r) { return r.status === 'Gedeeltelijk ontvangen'; }],
  // v1.1.9: patiëntgebonden (vroeger "eenmalige") bestellingen apart te filteren.
  ['patient', 'bsFilterPatient', function (r) { return r.type === 'eenmalig'; }],
  ['mijn', 'bsFilterMijn', function (r) { return r.isEigen; }],
];

// ShowBestellingen() accepteert nu een
// optioneel startfilter -- showBestellers()/showOpenOrders()/
// showMijnBestellingen() hierboven zijn dunne aliassen hiernaartoe
// geworden en willen elk hun eigen filterchip alvast aan hebben staan
// i.p.v. altijd terug te vallen op 'alles'.
function showBestellingen(startFilter) {
  setRoute('bestellingen');
  currentPage = 'bestellingen';
  bestellingenFilter = startFilter || 'alles';
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';

  StocuroRun.withSuccessHandler(function (bestellers) {
    StocuroRun.withSuccessHandler(function (orders) {
      StocuroRun.withSuccessHandler(function (eenmalig) {
        // Productfoto's (v1.0.76): de drie bronnen sturen zelf geen foto mee.
        const eans = [];
        [bestellers, orders, eenmalig].forEach(function (lijst) {
          if (Array.isArray(lijst)) lijst.forEach(function (r) { if (r.ean) eans.push(r.ean); });
        });
        const klaar = function (fotos) {
          bestellingenFotos = (fotos && !fotos.error) ? fotos : {};
          renderBestellingen(bestellers, orders, eenmalig);
        };
        if (eans.length === 0) { klaar({}); return; }
        apiPost('api/product_fotos.php', { eans: eans }, klaar, function () { klaar({}); });
      }).getOpenEenmaligeBestellingen(1);
    }).getOpenOrders();
  }).getBestellersData();
}

// ("Mijn bestellingen: altijd
// bestellingen van de ingelogde gebruiker zien. Een bestelling die wordt
// geplaatst krijgt ook altijd de koppeling van degene die besteld"):
// isEigen matcht nu rechtstreeks op besteller === de ingelogde gebruiker,
// voor zowel reguliere orders als eenmalige bestellingen. Besteller is
// voor allebei altijd de plaatser (regulier: zie api/bestelling.php,
// eenmalig: zie addEenmaligeBestelling()), dus is hier geen aparte
// "welke zijn van mij"-aanroep meer nodig (voorheen
// getEigenEenmaligeBestellingen(), die op specialist -- voor wie de
// aanvraag is, niet wie hem plaatste -- matchte, en alleen voor een
// specialist/laborant-account werkte). Elke ingelogde gebruiker die zelf
// iets heeft besteld ziet dat nu terug via het 'mijn'-filter.
function bestellingenNormaliseer(bestellers, orders, eenmalig) {
  const eigenNaam = window.CURRENT_USER ? window.CURRENT_USER.naam : null;
  const isVanMij = function (besteller) { return !!eigenNaam && besteller === eigenNaam; };

  const rijen = [];
  (bestellers || []).forEach(function (r) {
    rijen.push({
      // Nog geen echte order (alleen een advies) -- dus geen datum/
      // dagenOpen, en per definitie altijd Handmatig (dit IS de "Te
      // bestellen (Handmatig)"-lijst).
      type: 'handmatig', id: null, ean: r.ean, naam: r.naam, artikelref: r.artikelref || '',
      aantal: r.totaalNodig, dozenNodig: r.dozenNodig, status: 'Nog te bestellen',
      besteller: '', kanaal: '', datum: '', dagenOpen: null, besteltype: 'Handmatig', isEigen: false,
    });
  });
  (orders || []).forEach(function (r) {
    rijen.push({
      // : elke geplaatste order blijft een eigen rij
      // (nooit samengevoegd per product, zie includes/orders.php::
      // upsertOrder()) -- datum/dagenOpen/besteltype (Handmatig/
      // Automatisch, zie includes/orders.php::bestelMethode()) maken twee
      // orders voor hetzelfde product nu ook in deze tabel duidelijk uit
      // elkaar te houden.
      type: 'order', id: r.id, ean: r.ean, naam: r.naam, artikelref: r.artikelref || '',
      aantal: r.nog, dozenNodig: null, status: r.status,
      besteller: r.besteller, kanaal: r.kanaal, datum: r.datum, dagenOpen: r.dagenOpen,
      besteltype: r.besteltype, isEigen: isVanMij(r.besteller),
    });
  });
  (eenmalig || []).forEach(function (r) {
    rijen.push({
      // Een eenmalige (patiëntgebonden) bestelling is per definitie altijd
      // handmatig aangevraagd.
      type: 'eenmalig', id: r.id, ean: r.ean, naam: r.artikelomschrijving, artikelref: r.artikelref || '', aanvraagId: r.aanvraagId || '',
      patientnummer: r.patientnummer || '', procedure: r.procedure || '', specialist: r.specialist || '',
      aantal: r.hoeveelheid, dozenNodig: null, status: r.status,
      besteller: r.besteller, kanaal: '', datum: r.datum, dagenOpen: r.dagenOpen,
      besteltype: 'Handmatig', isEigen: isVanMij(r.besteller),
    });
  });
  return rijen;
}

function renderBestellingen(bestellers, orders, eenmalig) {
  const fout = (bestellers && bestellers.error) || (orders && orders.error) || (eenmalig && eenmalig.error);
  if (fout) {
    document.getElementById('content').innerHTML = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('errorLabel') + ': ' + fout + '</h2>';
    wire('backBtn', goBack);
    return;
  }

  bestellingenData = bestellingenNormaliseer(bestellers, orders, eenmalig);
  // bestellingenFilter === 'mijn' erbij (naast "heeft al minstens 1 eigen
  // rij"): showMijnBestellingen() zet dit filter al vóór het laden, zodat
  // de chip ook zichtbaar/actief is als iemand toevallig nog niets zelf
  // besteld heeft (dan gewoon een lege tabel, i.p.v. dat de chip verdwijnt
  // en het filter onzichtbaar "verkeerd" blijft staan).
  const heeftMijn = bestellingenData.some(function (r) { return r.isEigen; }) || bestellingenFilter === 'mijn';

  let html = '<h2>' + t('ordersHub') + '</h2>';
  html += '<p class="form-hint">' + t('bsHint') + '</p>';
  html += '<div class="vt-filters" id="bsFilters"></div>';
  html += '<div id="bsTableContainer"></div>';

  document.getElementById('content').innerHTML = html;
  wire('backBtn', goBack);

  renderBestellingenInhoud(heeftMijn);
}

function renderBestellingenInhoud(heeftMijn) {
  let chipsHtml = '';
  BESTELLINGEN_FILTERS.forEach(function (f) {
    if (f[0] === 'mijn' && !heeftMijn) return;
    // Patiëntgebonden: het aantal orders, niet het aantal producten (v1.1.10).
    const gefilterd = bestellingenData.filter(f[2]);
    const aantal = f[0] === 'patient'
      ? Object.keys(gefilterd.reduce(function (m, r) { m[r.aanvraagId || ('los-' + r.id)] = 1; return m; }, {})).length
      : gefilterd.length;
    chipsHtml += '<button class="filter-btn bs-filter-btn' + (f[0] === bestellingenFilter ? ' active' : '') + '" data-filter="' + f[0] + '">' + t(f[1]) + ' (' + aantal + ')</button>';
  });
  document.getElementById('bsFilters').innerHTML = chipsHtml;
  document.querySelectorAll('.bs-filter-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      bestellingenFilter = this.getAttribute('data-filter');
      renderBestellingenInhoud(heeftMijn);
    });
  });

  const actief = BESTELLINGEN_FILTERS.find(function (f) { return f[0] === bestellingenFilter; });
  const rijen = bestellingenData.filter(actief ? actief[2] : function () { return true; });

  let html = '';
  if (rijen.length === 0) {
    html = '<p class="empty">' + t('bsEmpty') + '</p>';
  } else {
    // : Datum, Dagen open en Besteltype (Handmatig/
    // Automatisch) erbij, zodat losse orders voor hetzelfde product hier
    // duidelijk individueel te onderscheiden zijn i.p.v. optisch identiek
    // (zelfde reden als bestellingenNormaliseer() hierboven).
    // v1.1.9: artikelnummer i.p.v. besteltype (dat spreekt uit het type voor zich).
    html = '<table class="naam-boven"><tr><th>' + t('colProduct') + '</th><th>' + t('bsColType') + '</th><th>' + t('bsColArtikelnr') + '</th><th>' + t('colOrderedOn') + '</th><th>' + t('colDaysOpen') + '</th><th>' + t('colTotalNeeded') + '</th>'
      + '<th>' + t('colStockStatus') + '</th><th>' + t('orderedBy') + '</th><th>' + t('colAction') + '</th></tr>';
    // v1.1.10: patiëntgebonden regels per patiëntorder bij elkaar, onder een
    // kopregel (patiënt, procedure, specialist, datum), in plaats van los
    // tussen de andere producten. Een bestelling zonder aanvraag is een
    // patiëntorder van één regel.
    const volgorde = [];
    const gezien = {};
    rijen.forEach(function (r) {
      if (r.type !== 'eenmalig') { volgorde.push({ rij: r }); return; }
      const sleutel = r.aanvraagId || ('los-' + r.id);
      if (gezien[sleutel]) return;
      gezien[sleutel] = true;
      const regels = rijen.filter(function (x) { return x.type === 'eenmalig' && (x.aanvraagId || ('los-' + x.id)) === sleutel; })
        .sort(function (a, b) { return a.id - b.id; });
      // Eén regel per patiëntorder; de producten staan op de orderpagina.
      volgorde.push({ kop: { sleutel: sleutel, aanvraagId: r.aanvraagId, eerste: regels[0], regels: regels } });
    });
    volgorde.forEach(function (item) {
      if (item.kop) {
        const k = item.kop, e = k.eerste;
        const telling = {};
        k.regels.forEach(function (x) { telling[x.status] = (telling[x.status] || 0) + 1; });
        const statusTekst = Object.keys(telling).map(function (st) { return telling[st] + '× ' + statusBadgeHtml(st); }).join(' ');
        const oudste = Math.max.apply(null, k.regels.map(function (x) { return x.dagenOpen || 0; }));
        // De catalogusnummers als korte inhoudsopgave.
        const refs = k.regels.map(function (x) { return x.artikelref || x.naam; });
        const inhoud = refs.slice(0, 4).join(', ') + (refs.length > 4 ? ' ' + tf('bsEnMeer', { n: refs.length - 4 }) : '');
        html += '<tr class="bs-pkop geen-stapel" data-type="eenmalig" data-id="' + e.id + '"' + (k.aanvraagId ? ' data-aanvraag="' + escapeAttr(k.aanvraagId) + '"' : '') + '><td colspan="9"><div class="bs-pkop-inhoud">'
          + '<span class="bs-pkop-titel">🏥 ' + escapeHtml(t('bsPatientOrder')) + '</span>'
          + '<span>' + escapeHtml([e.patientnummer ? t('colPatientNo') + ' ' + e.patientnummer : '', e.procedure, e.specialist, e.datum ? String(e.datum).substring(0, 10) : ''].filter(Boolean).join(' · ')) + '</span>'
          + '<span class="muted">' + escapeHtml(tf('bsPatientOrderRegels', { n: k.regels.length })) + (oudste > 14 ? ' · <strong style="color:#b91c1c;">' + escapeHtml(tf('bsDagenOpen', { n: oudste })) + '</strong>' : '') + '</span>'
          + '<span class="bs-pkop-status">' + statusTekst + '</span>'
          + '<span class="bs-pkop-refs">' + escapeHtml(inhoud) + '</span>'
          + '<a class="action-btn bs-detail-link" data-type="eenmalig" data-id="' + e.id + '"' + (k.aanvraagId ? ' data-aanvraag="' + escapeAttr(k.aanvraagId) + '"' : '') + '>' + t('bsOpenOrder') + '</a>'
          + '</div></td></tr>';
        return;
      }
      const r = item.rij;
      const typeLabel = r.type === 'handmatig' ? t('bsTypeHandmatig') : (r.type === 'eenmalig' ? t('bsTypeEenmalig') : t('bsTypeOrder'));
      const aantalTekst = r.aantal + dozenSuffixHtml(r.dozenNodig);
      const dagenHtml = r.dagenOpen === null ? '-' : (r.dagenOpen > 14 ? '<strong style="color:#b91c1c;">' + r.dagenOpen + '</strong>' : '<strong>' + r.dagenOpen + '</strong>');
      let actieHtml;
      if (r.type === 'handmatig') {
        actieHtml = '<button class="action-btn btn-bestellen" data-ean="' + escapeAttr(r.ean) + '" data-naam="' + escapeAttr(r.naam) + '" data-aantal="' + r.aantal + '">' + t('toOrder2') + '</button>';
      } else {
        actieHtml = '<a class="product-link bs-detail-link" data-type="' + r.type + '" data-id="' + r.id + '"' + (r.aanvraagId ? ' data-aanvraag="' + escapeAttr(r.aanvraagId) + '"' : '') + '>' + t('editLabel') + '</a>';
      }
      // : geen label meer bij eigen bestellingen -- de
      // 'Mijn'-filterchip laat dat al zien, een extra badge per rij
      // (die bovendien de MONITOREN-stijl hergebruikte, wat elders
      // "loten met 3-12 maanden houdbaarheid" betekent) was overbodig en
      // verwarrend.
      //
      // Het onderscheid hieronder (ooit terecht bedoeld) bleek te grof
      // -- een 'order'-rij
      // is in de orders-tabel altijd EEN product (die tabel kent geen
      // groepering van meerdere EAN's onder één bestelling), dus die
      // linkt net als 'handmatig' gewoon naar het PRODUCT. Alleen een
      // 'eenmalig'-rij kan écht meerdere verschillende producten bevatten
      // (via de itemized eenmalige_bestelling_items-tabel)
      // -- alleen die linkt naar de BESTELLING zelf. De actie-kolom
      // hiernaast (Bewerken) blijft voor beide naar de bestelling linken,
      // dat is een bewuste andere kolom met een andere bedoeling.
      const productCelHtml = r.type === 'eenmalig'
        ? '<a class="product-link bs-detail-link" data-type="' + r.type + '" data-id="' + r.id + '"' + (r.aanvraagId ? ' data-aanvraag="' + escapeAttr(r.aanvraagId) + '"' : '') + '>' + escapeHtml(r.naam) + '</a>'
        : (r.ean ? '<a class="product-link" data-ean="' + escapeAttr(r.ean) + '">' + escapeHtml(r.naam) + '</a>' : escapeHtml(r.naam));
      html += '<tr><td>' + listThumbHtml(r.ean ? bestellingenFotos[r.ean] : null, r.naam) + productCelHtml + '</td>'
        + '<td>' + typeLabel + '</td>'
        + '<td>' + (r.artikelref ? '<code class="bs-artikelnr">' + escapeHtml(r.artikelref) + '</code>' : '<span class="muted">-</span>') + '</td>'
        + '<td>' + (r.datum ? escapeHtml(r.datum) : '-') + '</td>'
        + '<td>' + dagenHtml + '</td>'
        + '<td>' + aantalTekst + '</td>'
        + '<td>' + statusBadgeHtml(r.status) + '</td>'
        + '<td>' + escapeHtml(r.besteller || '-') + '</td>'
        + '<td>' + actieHtml + '</td></tr>';
    });
    html += '</table>';
  }

  document.getElementById('bsTableContainer').innerHTML = html;
  stapelNaamKolom(document.getElementById('bsTableContainer'));
  document.querySelectorAll('.product-link[data-ean]').forEach(function (el) {
    el.addEventListener('click', function () { showProductDetail(this.getAttribute('data-ean')); });
  });
  document.querySelectorAll('.btn-bestellen').forEach(function (btn) {
    btn.addEventListener('click', function () {
      openBestellingModal(this.getAttribute('data-ean'), this.getAttribute('data-naam'), this.getAttribute('data-aantal'));
    });
  });
  // Patiëntorder: klik op de regel opent de orderpagina (v1.1.10).
  document.querySelectorAll('#bsTableContainer tr.bs-pkop').forEach(function (kop) {
    kop.addEventListener('click', function (e) {
      if (e.target.closest('.bs-detail-link')) return; // de knop zelf doet dat al
      if (kop.getAttribute('data-aanvraag')) showEenmaligeAanvraag(kop.getAttribute('data-aanvraag'));
      else showEenmaligeBestellingDetail(kop.getAttribute('data-id'));
    });
  });
  document.querySelectorAll('.bs-detail-link').forEach(function (el) {
    el.addEventListener('click', function () {
      const id = this.getAttribute('data-id');
      if (this.getAttribute('data-type') === 'order') showOrderDetail(id);
      else if (this.getAttribute('data-aanvraag')) showEenmaligeAanvraag(this.getAttribute('data-aanvraag'));
      else showEenmaligeBestellingDetail(id);
    });
  });
}

// =================================================================
// RAPPORTAGE / MANAGEMENT COCKPIT: deze pagina is later volledig herzien.
// Combineert uitsluitend cijfers die al elders
// berekend worden -- expliciet geen nieuwe backend-aggregatie, zie ook
// includes/beschikbaarheid.php voor dezelfde aanpak bij de artsen-groep.
//
// Voorheen: drie vaste, altijd-zichtbare secties
// (Voorraadwaarde, laatste-maand Verbruik&Trends, top-5 Team), geen
// enkele schakelaar ondanks dat de taaknaam destijds al "dimensie-
// schakelaar" beloofde. Nu ECHT vijf dimensies via een tabbalk (zelfde
// klik-om-te-wisselen-conventie als de filterchips op de Voorraad-
// megapagina, VOORRAAD_TABS e.d. hierboven in dit bestand) -- Voorraad,
// Verbruik, Team, Acties (nieuw: Min/Max-adviezen, Verplaatsadvies,
// Afboekingen-jaartotalen in één oogopslag) en Licentie (nieuw,
// beheerder-only: zelfde gebruikers/licentie-aggregatie als de Home-
// widget, zie renderHomeWidgets() hierboven). Alle acht onderliggende
// endpoints worden PARALLEL opgehaald (zelfde nogTeLaden-tellerpatroon
// als laadHomeWidgets()) en ALTIJD allemaal gerenderd -- de tabbalk
// toont/verbergt secties client-side (geen her-fetch bij het wisselen
// van tab), exact zoals de kolomtoggles op de Voorraad-megapagina dat
// al deden.
// =================================================================
// =================================================================
// RAPPORTAGE (v1.0.77, herzien). Eén sectie met tabbladen die elk een
// volwaardig rapport zijn: Overzicht (kerncijfers + "vraagt aandacht"),
// Voorraad, Verbruik, Houdbaarheid, Bestellingen, Datakwaliteit, Team en
// (beheerder) Licentie. Alle cijfers komen in één aanroep uit
// api/rapportage.php (includes/rapportage.php). Tegels en aandachtspunten
// wisselen naar het tabblad binnen Rapportage; alleen een echte actie
// (bestellen, product bewerken, verplaatsadvies) gaat naar het scherm waar
// die actie hoort, met een duidelijk label. Tabbladwissel zonder her-fetch;
// afdrukken via de printknop (alleen het actieve tabblad).
// =================================================================
let rapportageDimensie = 'overzicht';
let rapportageData = null;
let rapportageGebruikers = null;
let rapportageDqFilter = '';
let rapportageDqAlles = false;
const RAPPORTAGE_TABS = [
  ['overzicht', 'rpTabOverzicht', '📊'],
  ['voorraad', 'rpTabVoorraad', '📦'],
  ['verbruik', 'rpTabVerbruik', '📈'],
  ['houdbaarheid', 'rpTabHoudbaarheid', '⏳'],
  ['bestellingen', 'rpTabBestellingen', '🛒'],
  ['datakwaliteit', 'rpTabDatakwaliteit', '✅'],
  ['team', 'rpTabTeam', '👥'],
  ['licentie', 'rpTabLicentie', '🔑'],
];
// Kleuren: één reeks = Stocuro-paars; vervaltermijnen = statuskleuren voor
// de urgente termijnen, paars voor de rest; besteltype = de badge-tinten.
const RP_KLEUR = { paars: '#667eea', kritiek: '#d93b3b', ernstig: '#e8730c', let: '#e0a100', grijs: '#b8bccb',
  automatisch: '#4c74d9', handmatig: '#e8913a', eenmalig: '#8b5cc7' };

function showManagementCockpit() {
  setRoute('management-cockpit');
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  const magLicentie = !!(window.CURRENT_USER && window.CURRENT_USER.is_beheerder);
  let nogTeLaden = magLicentie ? 2 : 1;
  const klaar = function () { if (--nogTeLaden === 0) renderRapportage(); };
  rapportageGebruikers = null;
  StocuroRun.withSuccessHandler(function (d) { rapportageData = d; klaar(); })
    .withFailureHandler(function (e) { rapportageData = { error: (e && e.message) || t('somethingWrong') }; klaar(); })
    .getRapportage();
  if (magLicentie) {
    fetch('api/gebruikers.php', { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (d) { rapportageGebruikers = d; klaar(); })
      .catch(function () { klaar(); });
  }
}

function rpEuro(v) { return trendEuro(v); }
function rpGetal(v) { return Math.round(v || 0).toLocaleString(CURRENT_LANG === 'en' ? 'en-GB' : 'nl-NL'); }

function rpTegel(label, waarde, sub, doelTab, kleur) {
  return '<div class="value-tile rp-tegel' + (doelTab ? ' value-tile-clickable" data-rp-tab="' + doelTab + '" tabindex="0" role="button' : '') + '">'
    + '<div class="value-label">' + escapeHtml(label) + '</div>'
    + '<div class="value-amount"' + (kleur ? ' style="color:' + kleur + '"' : '') + '>' + waarde + '</div>'
    + (sub ? '<div class="value-sub">' + sub + '</div>' : '') + '</div>';
}

// Hoge gesegmenteerde balk (één geheel in delen) met legenda. delen: [{label, waarde, kleur, weergave}]
function rpSegmentBalkHtml(delen) {
  const totaal = delen.reduce(function (a, d) { return a + d.waarde; }, 0);
  if (totaal <= 0) return '';
  let balk = '<div class="rp-segment" role="img" aria-label="' + escapeAttr(delen.map(function (d) { return d.label + ': ' + d.weergave; }).join(', ')) + '">';
  let legenda = '<div class="rp-legenda">';
  delen.forEach(function (d) {
    if (d.waarde <= 0) return;
    const pct = d.waarde / totaal * 100;
    balk += '<div class="rp-segment-deel" style="width:' + pct + '%;background:' + d.kleur + '" title="' + escapeAttr(d.label + ': ' + d.weergave + ' (' + Math.round(pct) + '%)') + '">'
      + (pct >= 12 ? '<span>' + Math.round(pct) + '%</span>' : '') + '</div>';
    legenda += '<span class="rp-legenda-item"><span class="rp-legenda-kleur" style="background:' + d.kleur + '"></span>' + escapeHtml(d.label) + ' <strong>' + d.weergave + '</strong></span>';
  });
  return balk + '</div>' + legenda + '</div>';
}

function rpLeeg(tekst) { return '<p class="rp-leeg">' + escapeHtml(tekst) + '</p>'; }

function renderRapportage() {
  const d = rapportageData;
  if (!d || d.error) {
    document.getElementById('content').innerHTML = '<h2>' + t('managementCockpitTitle') + '</h2><p class="empty">' + escapeHtml((d && d.error) || t('somethingWrong')) + '</p>';
    return;
  }
  const magLicentie = !!(window.CURRENT_USER && window.CURRENT_USER.is_beheerder);
  let html = '<div class="rp-kop"><div><h2>' + t('managementCockpitTitle') + '</h2>'
    + '<p class="form-hint">' + escapeHtml(tf('rpStand', { tijd: d.gegenereerdOp })) + '</p></div>'
    + '<div class="rp-kop-acties"><button class="action-btn" id="rpVernieuw">↻ ' + t('rpVernieuw') + '</button> '
    + '<button class="action-btn" id="rpPrint">🖨️ ' + t('rpPrint') + '</button></div></div>';
  html += '<div class="rp-tabs">';
  RAPPORTAGE_TABS.forEach(function (tab) {
    if (tab[0] === 'licentie' && !magLicentie) return;
    html += '<button type="button" class="hub-tab-btn rp-tab' + (tab[0] === rapportageDimensie ? ' active' : '') + '" data-rp-tab="' + tab[0] + '">' + tab[2] + ' ' + t(tab[1]) + '</button>';
  });
  html += '</div><div id="rpInhoud" class="rp-inhoud"></div>';
  document.getElementById('content').innerHTML = html;
  wire('rpVernieuw', showManagementCockpit);
  wire('rpPrint', function () { window.print(); });
  document.querySelectorAll('.rp-tabs .rp-tab').forEach(function (btn) {
    btn.addEventListener('click', function () { rpNaarTab(this.getAttribute('data-rp-tab')); });
  });
  renderRapportageTab();
}

function rpNaarTab(tab) {
  rapportageDimensie = tab;
  document.querySelectorAll('.rp-tabs .rp-tab').forEach(function (b) { b.classList.toggle('active', b.getAttribute('data-rp-tab') === tab); });
  renderRapportageTab();
  const kop = document.querySelector('.rp-tabs');
  if (kop && kop.getBoundingClientRect().top < 0) kop.scrollIntoView({ behavior: 'smooth' });
}

function renderRapportageTab() {
  const el = document.getElementById('rpInhoud');
  if (!el) return;
  const d = rapportageData;
  const tab = rapportageDimensie;
  if (tab === 'verbruik') {
    el.innerHTML = '<div id="rpTrends"></div><div id="rpProcedures"></div>';
    renderTrends(d.verbruik, document.getElementById('rpTrends'));
    document.getElementById('rpProcedures').innerHTML = rpVerbruikProceduresHtml(d.verbruik);
  } else {
    const bouwers = { overzicht: rpOverzichtHtml, voorraad: rpVoorraadHtml, houdbaarheid: rpHoudbaarheidHtml,
      bestellingen: rpBestellingenHtml, datakwaliteit: rpDatakwaliteitHtml, team: rpTeamHtml, licentie: rpLicentieHtml };
    el.innerHTML = (bouwers[tab] || rpOverzichtHtml)(d);
  }
  stapelNaamKolom(el); // standaard lijstopmaak (foto, naam, details)
  wireHertelKnoppen(el);
  // Gedeelde bedrading binnen de inhoud.
  el.querySelectorAll('[data-rp-tab]').forEach(function (t2) {
    t2.addEventListener('click', function () { rpNaarTab(this.getAttribute('data-rp-tab')); });
    t2.addEventListener('keydown', function (e) { if (e.key === 'Enter') rpNaarTab(this.getAttribute('data-rp-tab')); });
  });
  el.querySelectorAll('.product-link[data-ean]').forEach(function (a) {
    if (a.dataset.rpGebonden || a.closest('#rpTrends')) return; // trends koppelt zijn eigen links
    a.dataset.rpGebonden = '1';
    a.addEventListener('click', function (e) { e.preventDefault(); showProductDetail(this.getAttribute('data-ean')); });
  });
  el.querySelectorAll('[data-rp-actie]').forEach(function (b) {
    b.addEventListener('click', function () {
      const actie = this.getAttribute('data-rp-actie');
      if (actie === 'bestellingen') showBestellingen('teBestellen');
      else if (actie === 'verplaatsadvies') showVerplaatsAdvies();
      else if (actie === 'vervalafboeken') showVervalAfboeken();
      else if (actie === 'leeg') showVoorraad('leeg');
      else if (actie === 'leaderboard') showLeaderboard();
      else if (actie === 'gebruikers') showGebruikers();
      else if (actie === 'bewerk') showProductEdit(this.getAttribute('data-ean'));
      else if (actie === 'bestel') openBestellingModal(this.getAttribute('data-ean'), this.getAttribute('data-naam'), this.getAttribute('data-aantal'));
    });
  });
  el.querySelectorAll('.rp-dq-punt').forEach(function (r) {
    r.addEventListener('click', function () {
      const p = this.getAttribute('data-punt');
      rapportageDqFilter = rapportageDqFilter === p ? '' : p;
      renderRapportageTab();
    });
  });
  const dqToggle = el.querySelector('#rpDqToggle');
  if (dqToggle) dqToggle.addEventListener('click', function () { rapportageDqAlles = !rapportageDqAlles; renderRapportageTab(); });
}

// ---------- Overzicht ----------
function rpOverzichtHtml(d) {
  const v = d.voorraad, h = d.houdbaarheid, b = d.bestellingen, q = d.datakwaliteit;
  const m = (d.verbruik.maanden || [])[0] || null;
  const vorige = (d.verbruik.maanden || [])[1] || null;
  const bucket = function (k) { return (h.buckets || []).find(function (x) { return x.sleutel === k; }) || { stuks: 0, waarde: 0, loten: 0 }; };
  const verlopen = bucket('verlopen'), d30 = bucket('d30'), d90 = bucket('d90');
  let delta = '';
  if (m && vorige && vorige.waarde > 0) {
    const pct = Math.round((m.waarde - vorige.waarde) / vorige.waarde * 100);
    delta = ' · ' + (pct > 0 ? '+' : '') + pct + '% ' + tf('trTovMaand', { maand: trendMaandLabel(vorige.maand, true) });
  }
  const oudsteOpen = (b.open || []).reduce(function (a, o) { return Math.max(a, o.dagenOpen || 0); }, 0);
  let html = '<div class="value-tiles rp-kpis">';
  html += rpTegel(t('rpKpiVoorraadwaarde'), rpEuro(v.totaal), escapeHtml(tf('rpKpiVoorraadSub', { stuks: rpGetal(v.stuks), producten: v.producten })), 'voorraad');
  html += rpTegel(m ? tf('trKpiVerbruik', { maand: trendMaandLabel(m.maand) }) : t('rpTabVerbruik'), m ? rpEuro(m.waarde) : '—', m ? escapeHtml(m.totaal + ' ' + t('trStuks') + delta) : '', 'verbruik');
  html += rpTegel(t('rpKpiVervalrisico'), rpEuro(verlopen.waarde + d30.waarde + d90.waarde),
    escapeHtml(tf('rpKpiVervalSub', { verlopen: verlopen.stuks, binnen: d30.stuks + d90.stuks })), 'houdbaarheid', verlopen.stuks > 0 ? RP_KLEUR.kritiek : null);
  html += rpTegel(t('rpKpiTeBestellen'), String((b.teBestellen || []).length), escapeHtml(t('rpKpiTeBestellenSub')), 'bestellingen');
  html += rpTegel(t('rpKpiOpenBestellingen'), String(b.openAantal), escapeHtml(b.openAantal ? tf('rpKpiOudste', { n: oudsteOpen }) : t('rpGeenOpen')), 'bestellingen');
  html += rpTegel(t('rpKpiDatakwaliteit'), q.score + '%', escapeHtml(tf('rpKpiDqSub', { compleet: q.compleet, totaal: q.totaal })), 'datakwaliteit',
    q.score >= 90 ? '#059669' : (q.score >= 70 ? RP_KLEUR.let : RP_KLEUR.ernstig));
  html += '</div>';

  // Vraagt aandacht: concrete punten, ernstigste eerst.
  const punten = [];
  const zonderPrijs = (q.perPunt || []).find(function (p) { return p.punt === 'prijs'; });
  if (verlopen.loten > 0) punten.push(['kritiek', '⛔', tf('rpAandVerlopen', { loten: verlopen.loten, stuks: verlopen.stuks, waarde: rpEuro(verlopen.waarde) }), 'tab', 'houdbaarheid', t('rpBekijk')]);
  if (d30.loten > 0) punten.push(['ernstig', '⚠️', tf('rpAandD30', { loten: d30.loten, stuks: d30.stuks, waarde: rpEuro(d30.waarde) }), 'tab', 'houdbaarheid', t('rpBekijk')]);
  if (v.leeg > 0) punten.push(['ernstig', '📭', tf('rpAandLeeg', { n: v.leeg }), 'actie', 'leeg', t('rpNaarVoorraad')]);
  if ((b.teBestellen || []).length > 0) punten.push(['let', '🛒', tf('rpAandTeBestellen', { n: b.teBestellen.length }), 'actie', 'bestellingen', t('rpNaarBestellingen')]);
  if (b.langOpen > 0) punten.push(['let', '⏰', tf('rpAandLangOpen', { n: b.langOpen }), 'tab', 'bestellingen', t('rpBekijk')]);
  if (h.verplaatsadviezen > 0) punten.push(['info', '🔁', tf('rpAandVerplaats', { n: h.verplaatsadviezen }), 'actie', 'verplaatsadvies', t('rpBekijk')]);
  if (zonderPrijs && zonderPrijs.aantal > 0) punten.push(['info', '💶', tf('rpAandPrijs', { n: zonderPrijs.aantal }), 'tab', 'datakwaliteit', t('rpBekijk')]);
  html += '<div class="section-title">' + t('rpAandachtTitel') + '</div>';
  if (punten.length === 0) {
    html += rpLeeg(t('rpAandachtNiets'));
  } else {
    html += '<div class="rp-aandacht">';
    punten.forEach(function (p) {
      const knop = p[3] === 'tab'
        ? '<button class="action-btn" data-rp-tab="' + p[4] + '">' + p[5] + '</button>'
        : '<button class="action-btn" data-rp-actie="' + p[4] + '">' + p[5] + ' →</button>';
      html += '<div class="rp-aandacht-rij rp-' + p[0] + '"><span class="rp-aandacht-icoon">' + p[1] + '</span><span class="rp-aandacht-tekst">' + escapeHtml(p[2]) + '</span>' + knop + '</div>';
    });
    html += '</div>';
  }

  // Twee mini-overzichten naast elkaar.
  html += '<div class="rp-twee">';
  html += '<div><div class="section-title">' + t('rpWaardePerLocatie') + '</div>'
    + trendBalkenHtml((v.perLocatie || []).map(function (l) { return { label: escapeHtml(l.naam), waarde: l.waarde, weergave: rpEuro(l.waarde), sub: rpGetal(l.stuks) + ' ' + t('trStuks') }; }), (v.perLocatie[0] || {}).waarde || 0) + '</div>';
  const cats = m ? Object.keys(m.perCat || {}).sort(function (a, b2) { return m.perCat[b2] - m.perCat[a]; }).slice(0, 5) : [];
  html += '<div><div class="section-title">' + (m ? escapeHtml(tf('rpTopCatMaand', { maand: trendMaandLabel(m.maand) })) : t('rpTabVerbruik')) + '</div>'
    + (cats.length ? trendBalkenHtml(cats.map(function (c) { return { label: escapeHtml(c), waarde: m.perCat[c], sub: t('trStuks') }; }), m.perCat[cats[0]]) : rpLeeg(t('trNoData'))) + '</div>';
  html += '</div>';
  return html;
}

// ---------- Voorraad ----------
function rpVoorraadHtml(d) {
  const v = d.voorraad;
  const onderMin = (v.onderMinimum.Automatisch || 0) + (v.onderMinimum.Handmatig || 0) + (v.onderMinimum.Eenmalig || 0);
  let html = '<div class="value-tiles">';
  html += rpTegel(t('rpKpiVoorraadwaarde'), rpEuro(v.totaal), escapeHtml(tf('rpKpiVoorraadSub', { stuks: rpGetal(v.stuks), producten: v.producten })));
  html += rpTegel(t('rpOnderMinimum'), String(onderMin), escapeHtml(tf('rpOnderMinSub', { auto: v.onderMinimum.Automatisch || 0, hand: v.onderMinimum.Handmatig || 0 })));
  html += rpTegel(t('rpLeegPosities'), String(v.leeg), escapeHtml(t('rpLeegSub')), null, v.leeg ? RP_KLEUR.ernstig : null);
  html += '</div>';
  const zonderPrijs = (d.datakwaliteit.perPunt || []).find(function (p) { return p.punt === 'prijs'; });
  if (zonderPrijs && zonderPrijs.aantal) html += '<p class="form-hint tr-let-op">' + escapeHtml(tf('rpPrijsWaarschuwing', { n: zonderPrijs.aantal })) + '</p>';

  html += '<div class="section-title">' + t('rpWaardePerBesteltype') + '</div>';
  html += rpSegmentBalkHtml(['Automatisch', 'Handmatig', 'Eenmalig'].map(function (bt) {
    return { label: orderTypeLabel(bt), waarde: v.perBesteltype[bt] || 0, weergave: rpEuro(v.perBesteltype[bt] || 0), kleur: RP_KLEUR[bt.toLowerCase()] };
  }));

  html += '<div class="rp-twee">';
  html += '<div><div class="section-title">' + t('rpWaardePerLocatie') + '</div>'
    + trendBalkenHtml(v.perLocatie.map(function (l) { return { label: escapeHtml(l.naam), waarde: l.waarde, weergave: rpEuro(l.waarde), sub: rpGetal(l.stuks) + ' ' + t('trStuks') }; }), (v.perLocatie[0] || {}).waarde || 0) + '</div>';
  html += '<div><div class="section-title">' + t('rpWaardePerCategorie') + '</div>'
    + trendBalkenHtml(v.perCategorie.filter(function (c) { return c.waarde > 0; }).map(function (c) { return { label: escapeHtml(c.naam), waarde: c.waarde, weergave: rpEuro(c.waarde) }; }), (v.perCategorie[0] || {}).waarde || 0) + '</div>';
  html += '</div>';

  html += '<div class="section-title">' + t('rpDuursteProducten') + '</div>';
  html += '<table class="naam-boven"><tr><th>' + t('colProduct') + '</th><th>' + t('colCategory') + '</th><th>' + t('colOrderType') + '</th><th>' + t('colUnits') + '</th><th>' + t('colValue') + '</th></tr>';
  v.topProducten.forEach(function (p) {
    html += '<tr><td><a class="product-link" data-ean="' + escapeAttr(p.ean) + '">' + escapeHtml(p.naam) + '</a></td><td>' + escapeHtml(p.categorie) + '</td><td>' + besteltypeBadgeHtml(p.besteltype) + '</td><td>' + p.stuks + '</td><td><strong>' + rpEuro(p.waarde) + '</strong></td></tr>';
  });
  html += '</table>';
  return html;
}

// ---------- Verbruik: per procedure / specialist (onder de trends) ----------
function rpVerbruikProceduresHtml(u) {
  let html = '<div class="section-title">' + t('rpPerProcedure') + '</div>';
  const lijst = function (rijen) {
    return trendBalkenHtml(rijen.map(function (r) {
      return { label: escapeHtml(r.naam), waarde: r.waarde, weergave: rpEuro(r.waarde),
        sub: escapeHtml(tf('rpProcSub', { n: r.procedures, per: rpEuro(r.perProcedure) })) };
    }), (rijen[0] || {}).waarde || 0);
  };
  if ((u.perProcedure || []).length === 0) {
    html += '<p class="form-hint tr-let-op">' + escapeHtml(tf('rpGeenProcedures', { n: u.zonderProcedure || 0 })) + '</p>';
  } else {
    html += lijst(u.perProcedure);
    if (u.zonderProcedure) html += '<p class="form-hint">' + escapeHtml(tf('rpZonderProcedure', { n: u.zonderProcedure })) + '</p>';
  }
  if ((u.perSpecialist || []).length) {
    html += '<div class="section-title">' + t('rpPerSpecialist') + '</div>' + lijst(u.perSpecialist);
  }
  return html;
}

// ---------- Houdbaarheid ----------
function rpHoudbaarheidHtml(d) {
  const h = d.houdbaarheid;
  const bucket = function (k) { return (h.buckets || []).find(function (x) { return x.sleutel === k; }) || { stuks: 0, waarde: 0, loten: 0 }; };
  const verlopen = bucket('verlopen'), d30 = bucket('d30'), d90 = bucket('d90');
  const bespaard = (d.verbruik.besparing || []).reduce(function (a, m) { return a + m.totaalWaarde; }, 0);
  let html = '<div class="value-tiles">';
  html += rpTegel(t('rpOverDatum'), rpEuro(verlopen.waarde), escapeHtml(tf('rpLotenStuks', { loten: verlopen.loten, stuks: verlopen.stuks })), null, verlopen.stuks ? RP_KLEUR.kritiek : null);
  html += rpTegel(t('rpBinnen30'), rpEuro(d30.waarde), escapeHtml(tf('rpLotenStuks', { loten: d30.loten, stuks: d30.stuks })), null, d30.stuks ? RP_KLEUR.ernstig : null);
  html += rpTegel(t('rpBinnen90'), rpEuro(d90.waarde), escapeHtml(tf('rpLotenStuks', { loten: d90.loten, stuks: d90.stuks })));
  html += rpTegel(t('rpAfgeboekt12'), rpEuro(h.afgeboekt12m.waarde), escapeHtml(h.afgeboekt12m.stuks + ' ' + t('trStuks')));
  html += rpTegel(t('trKpiBespaard'), rpEuro(bespaard), escapeHtml(t('trKpiBespaardSub')), null, '#059669');
  html += '</div>';

  html += '<div class="section-title">' + t('rpWaardePerTermijn') + '</div>';
  const kleuren = { verlopen: RP_KLEUR.kritiek, d30: RP_KLEUR.ernstig, d90: RP_KLEUR.let, d180: RP_KLEUR.paars, d365: RP_KLEUR.paars, langer: RP_KLEUR.paars };
  const rijen = (h.buckets || []).map(function (b) {
    return { label: escapeHtml(t('rpTermijn_' + b.sleutel)), waarde: b.waarde, weergave: rpEuro(b.waarde), kleur: kleuren[b.sleutel],
      sub: escapeHtml(tf('rpLotenStuks', { loten: b.loten, stuks: b.stuks })) };
  });
  if (h.zonderDatum.stuks) rijen.push({ label: escapeHtml(t('rpTermijn_geen')), waarde: h.zonderDatum.waarde, weergave: rpEuro(h.zonderDatum.waarde), kleur: RP_KLEUR.grijs, sub: escapeHtml(h.zonderDatum.stuks + ' ' + t('trStuks')) });
  html += trendBalkenHtml(rijen, Math.max.apply(null, rijen.map(function (r) { return r.waarde; }).concat([1])));

  html += '<div class="section-title">' + t('rpBinnenkortTitel') + '</div>';
  html += '<div class="rp-acties">'
    + (h.verplaatsadviezen ? '<button class="action-btn" data-rp-actie="verplaatsadvies">🔁 ' + escapeHtml(tf('rpVerplaatsKnop', { n: h.verplaatsadviezen })) + ' →</button> ' : '')
    + (heeftScherm('verval-afboeken') && verlopen.stuks ? '<button class="action-btn" data-rp-actie="vervalafboeken">🗑️ ' + t('rpAfboekenKnop') + ' →</button>' : '')
    + '</div>';
  if (!h.binnenkort.length) {
    html += rpLeeg(t('rpGeenBinnenkort'));
  } else {
    html += '<table class="naam-boven"><tr><th>' + t('colProduct') + '</th><th>' + t('colLot') + '</th><th>' + t('colLocation') + '</th><th>' + t('colExpiryDate') + '</th><th>' + t('rpColDagen') + '</th><th>' + t('colUnits') + '</th><th>' + t('colValue') + '</th>' + (magHertellen() ? '<th></th>' : '') + '</tr>';
    h.binnenkort.forEach(function (l) {
      const dagen = l.dagen < 0 ? '<span class="badge badge-leeg">' + escapeHtml(tf('rpDagenGeleden', { n: -l.dagen })) + '</span>' : '<strong>' + l.dagen + '</strong>';
      html += '<tr class="' + (l.dagen < 0 ? 'critical' : '') + '"><td><a class="product-link" data-ean="' + escapeAttr(l.ean) + '">' + escapeHtml(l.naam) + '</a></td><td>' + escapeHtml(l.lot || '-') + '</td><td>' + escapeHtml(l.locatie) + '</td><td>' + escapeHtml(l.vervaldatum) + '</td><td>' + dagen + '</td><td>' + l.stuks + '</td><td>' + rpEuro(l.waarde) + '</td>' + (magHertellen() ? '<td>' + hertelKnopHtml(l.ean, l.locatie) + '</td>' : '') + '</tr>';
    });
    html += '</table>';
  }
  return html;
}

// ---------- Bestellingen ----------
function rpBestellingenHtml(d) {
  const b = d.bestellingen;
  const mag = ['bestellingen', 'bestellers', 'open-orders'].some(heeftScherm);
  let html = '<div class="value-tiles">';
  html += rpTegel(t('rpKpiTeBestellen'), String(b.teBestellen.length), escapeHtml(t('rpKpiTeBestellenSub')));
  html += rpTegel(t('rpKpiOpenBestellingen'), String(b.openAantal), escapeHtml(b.openAantal ? tf('rpOpenSub', { stuks: b.teOntvangen, waarde: rpEuro(b.openWaarde) }) : t('rpGeenOpen')));
  html += rpTegel(t('rpDoorlooptijd'), b.doorlooptijd.gemiddeld !== null ? escapeHtml(tf('rpDagen', { n: String(b.doorlooptijd.gemiddeld).replace('.', CURRENT_LANG === 'en' ? '.' : ',') })) : '—',
    escapeHtml(b.doorlooptijd.orders ? tf('rpDoorloopSub', { n: b.doorlooptijd.orders, max: b.doorlooptijd.max }) : t('rpDoorloopGeen')));
  html += rpTegel(t('rpEenmaligOpen'), String(b.eenmaligOpen), escapeHtml(t('rpEenmaligSub')));
  html += '</div>';

  html += '<div class="section-title">' + t('rpTeBestellenTitel') + '</div>';
  if (!b.teBestellen.length) {
    html += rpLeeg(t('rpNietsTeBestellen'));
  } else {
    html += '<table class="naam-boven"><tr><th>' + t('colProduct') + '</th><th>' + t('colTotalNeeded') + '</th><th>' + t('colOrderStatus') + '</th><th></th></tr>';
    b.teBestellen.forEach(function (r) {
      html += '<tr><td><a class="product-link" data-ean="' + escapeAttr(r.ean) + '">' + escapeHtml(r.naam) + '</a></td><td><strong>' + r.aantal + '</strong>' + dozenSuffixHtml(r.dozen) + '</td><td>' + statusBadgeHtml(r.bestelStatus || '-') + '</td>'
        + '<td>' + (mag ? '<button class="action-btn" data-rp-actie="bestel" data-ean="' + escapeAttr(r.ean) + '" data-naam="' + escapeAttr(r.naam) + '" data-aantal="' + r.aantal + '">' + t('toOrder2') + '</button>' : '') + '</td></tr>';
    });
    html += '</table>';
  }

  html += '<div class="section-title">' + t('rpOpenTitel') + '</div>';
  if (!b.open.length) {
    html += rpLeeg(t('rpGeenOpenUitleg'));
  } else {
    html += '<table class="naam-boven"><tr><th>' + t('colProduct') + '</th><th>' + t('colOrderedOn') + '</th><th>' + t('colDaysOpen') + '</th><th>' + t('rpColNogTeOntvangen') + '</th><th>' + t('colValue') + '</th><th>' + t('orderedBy') + '</th></tr>';
    b.open.forEach(function (o) {
      const dagen = o.dagenOpen > 14 ? '<strong style="color:' + RP_KLEUR.kritiek + '">' + o.dagenOpen + '</strong>' : String(o.dagenOpen);
      html += '<tr><td><a class="product-link" data-ean="' + escapeAttr(o.ean) + '">' + escapeHtml(o.naam) + '</a></td><td>' + escapeHtml(o.datum) + '</td><td>' + dagen + '</td><td>' + o.nog + '</td><td>' + rpEuro(o.waarde) + '</td><td>' + escapeHtml(o.besteller || '-') + '</td></tr>';
    });
    html += '</table>';
  }
  if (mag) html += '<div class="rp-acties"><button class="action-btn" data-rp-actie="bestellingen">' + t('rpNaarBestellingen') + ' →</button></div>';
  return html;
}

// ---------- Datakwaliteit ----------
function rpDatakwaliteitHtml(d) {
  const q = d.datakwaliteit;
  const kleur = q.score >= 90 ? '#059669' : (q.score >= 70 ? RP_KLEUR.let : RP_KLEUR.ernstig);
  let html = '<div class="rp-dq-hero"><div class="rp-dq-score" style="color:' + kleur + '">' + q.score + '%</div>'
    + '<div><div class="rp-dq-titel">' + escapeHtml(tf('rpDqHeroTitel', { compleet: q.compleet, totaal: q.totaal })) + '</div>'
    + '<div class="form-hint">' + t('rpDqHeroUitleg') + '</div></div></div>';

  html += '<div class="section-title">' + t('rpDqPerControle') + '</div>';
  html += '<div class="tr-balken">';
  const houdbaar = (q.perPunt || []).find(function (p) { return p.punt === 'houdbaarheid'; });
  (q.perPunt || []).filter(function (p) { return p.punt !== 'houdbaarheid'; }).forEach(function (p) {
    const pct = q.totaal ? Math.round(p.inOrde / q.totaal * 100) : 100;
    const k = pct >= 95 ? '#059669' : (pct >= 80 ? RP_KLEUR.let : RP_KLEUR.ernstig);
    html += '<div class="tr-balk-rij rp-dq-punt' + (rapportageDqFilter === p.punt ? ' actief' : '') + '" data-drill="1" data-punt="' + escapeAttr(p.punt) + '" tabindex="0" role="button" title="' + escapeAttr(t('rpDqKlik')) + '">'
      + '<div class="tr-balk-naam">' + escapeHtml(t('tkVeld_' + p.punt)) + '</div>'
      + '<div class="tr-balk-spoor"><div class="tr-balk" style="width:' + Math.max(2, pct) + '%;background:' + k + '"></div></div>'
      + '<div class="tr-balk-waarde"><strong>' + pct + '%</strong> <span class="muted">' + escapeHtml(tf('rpDqTeDoen', { n: p.aantal })) + '</span></div></div>';
  });
  html += '</div>';
  if (houdbaar) html += '<p class="form-hint">' + escapeHtml(tf('rpDqHoudbaar', { n: houdbaar.inOrde, totaal: q.totaal })) + '</p>';

  let lijst = q.teVerbeteren || [];
  if (rapportageDqFilter) lijst = lijst.filter(function (p) { return p.punten.indexOf(rapportageDqFilter) !== -1; });
  html += '<div class="section-title">' + (rapportageDqFilter ? escapeHtml(tf('rpDqLijstFilter', { punt: t('tkVeld_' + rapportageDqFilter), n: lijst.length })) : escapeHtml(tf('rpDqLijst', { n: q.teVerbeterenAantal }))) + '</div>';
  if (rapportageDqFilter) html += '<p class="form-hint">' + t('rpDqFilterUit') + '</p>';
  const zichtbaar = rapportageDqAlles ? lijst : lijst.slice(0, 25);
  const magBewerken = heeftScherm('product-search') && !(window.CURRENT_USER && window.CURRENT_USER.is_scanaccount == 1);
  if (!zichtbaar.length) {
    html += rpLeeg(t('rpDqAllesGoed'));
  } else {
    html += '<table class="naam-boven"><tr><th>' + t('colProduct') + '</th><th>' + t('tkOntbrekendeVelden') + '</th><th></th></tr>';
    zichtbaar.forEach(function (p) {
      const badges = p.punten.map(function (pt) { return '<span class="kastlocatie-badge" style="margin:0 4px 4px 0;font-family:inherit">' + escapeHtml(t('tkVeld_' + pt)) + '</span>'; }).join('');
      html += '<tr><td><a class="product-link" data-ean="' + escapeAttr(p.ean) + '">' + escapeHtml(p.naam) + '</a></td><td>' + badges + '</td><td>'
        + (magBewerken ? '<button class="action-btn" data-rp-actie="bewerk" data-ean="' + escapeAttr(p.ean) + '">' + t('pdEdit') + '</button>' : '') + '</td></tr>';
    });
    html += '</table>';
    if (lijst.length > 25) html += '<button class="action-btn" id="rpDqToggle">' + (rapportageDqAlles ? t('rpToonTop25') : tf('trToonAlle', { n: lijst.length })) + '</button>';
  }
  return html;
}

// ---------- Team ----------
function rpTeamHtml(d) {
  const lb = d.team.leaderboard || {};
  let html = '<div class="rp-twee">';
  html += '<div><div class="section-title">' + t('rpScansMaand') + '</div>'
    + ((lb.scans || []).length ? trendBalkenHtml(lb.scans.slice(0, 10).map(function (r) { return { label: escapeHtml(r.naam), waarde: r.aantal, weergave: rpGetal(r.aantal) }; }), lb.scans[0].aantal) : rpLeeg(t('lbNoScans'))) + '</div>';
  html += '<div><div class="section-title">' + t('rpProceduresMaand') + '</div>'
    + ((lb.procedures || []).length ? trendBalkenHtml(lb.procedures.slice(0, 10).map(function (r) { return { label: escapeHtml(r.specialist || r.naam || '-'), waarde: r.aantal }; }), lb.procedures[0].aantal) : rpLeeg(t('rpGeenProceduresTeam'))) + '</div>';
  html += '</div>';
  html += '<div class="section-title">' + t('hwPiccTitle') + '</div>' + piccRotatieHtml(d.team.picc);
  html += '<div class="rp-acties"><button class="action-btn" data-rp-actie="leaderboard">' + t('rpNaarLeaderboard') + ' →</button></div>';
  return html;
}

// ---------- Licentie (beheerder) ----------
function rpLicentieHtml() {
  const gl = (Array.isArray(rapportageGebruikers) ? rapportageGebruikers : []).filter(function (u) { return u.is_scanaccount != 1; });
  const vrij = gl.filter(function (u) { return u.licentieStatus && u.licentieStatus.vrij; }).length;
  const geldig = gl.filter(function (u) { return u.licentieStatus && u.licentieStatus.ok && !u.licentieStatus.vrij; }).length;
  const geblokkeerd = gl.filter(function (u) { return !u.licentieStatus || !u.licentieStatus.ok; }).length;
  const anomalie = (gl[0] && gl[0].licentieAnomalieAantal) || 0;
  let html = '<div class="value-tiles">';
  html += rpTegel(t('rpGebruikers'), String(gl.length), '');
  html += rpTegel(t('rpLicentieGeldig'), String(vrij + geldig), escapeHtml(tf('rpLicentieVrij', { n: vrij })), null, '#059669');
  html += rpTegel(t('rpLicentieGeblokkeerd'), String(geblokkeerd), '', null, geblokkeerd ? RP_KLEUR.kritiek : null);
  html += '</div>';
  if (anomalie > 1) html += '<p class="empty" style="color:#b00020;">' + tf('guLicentieAnomalie', { aantal: anomalie }) + '</p>';
  html += '<div class="rp-acties"><button class="action-btn" data-rp-actie="gebruikers">' + t('hwNaarGebruikers') + ' →</button></div>';
  return html;
}

// =================================================================
// HERTELLEN (v1.0.79): één product op één locatie opnieuw tellen
// (includes/hertelling.php). Bereikbaar via de knop "Hertellen" op de
// productpagina (Voorraad per locatie) en bij Rapportage → Houdbaarheid.
// Stap 1: scannen + Controleren (voorbeeld, niets opgeslagen); stap 2:
// Opslaan boekt per lot het verschil als tekort/overschot.
// =================================================================
function magHertellen() { return heeftScherm('taken-laborant'); }

function hertelKnopHtml(ean, locatie) {
  if (!magHertellen()) return '';
  return '<button class="action-btn hertel-btn" data-ean="' + escapeAttr(ean) + '" data-locatie="' + escapeAttr(locatie) + '" title="' + escapeAttr(t('htKnopTitel')) + '">🔁 ' + t('htKnop') + '</button>';
}

function wireHertelKnoppen(container) {
  (container || document).querySelectorAll('.hertel-btn').forEach(function (b) {
    b.addEventListener('click', function (e) {
      e.preventDefault();
      e.stopPropagation();
      hertelTerugNaar = null; // vanaf product/houdbaarheid: daarna naar de productpagina
      showHertelling(this.getAttribute('data-ean'), this.getAttribute('data-locatie'));
    });
  });
}

function showHertelling(ean, locatie) {
  setRoute('hertelling', ean + '~' + locatie);
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  // Huidige stand ophalen: voorbeeld met "niets gevonden" geeft de
  // systeemvoorraad per lot terug zonder iets op te slaan.
  apiPost('api/hertelling.php', { actie: 'voorbeeld', ean: ean, locatie: locatie, niets_gevonden: true }, function (stand) {
    if (!stand || stand.error) {
      document.getElementById('content').innerHTML = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><p class="empty">' + escapeHtml((stand && stand.error) || t('somethingWrong')) + '</p>';
      wire('backBtn', goBack);
      return;
    }
    renderHertelling(stand);
  }, function (err) {
    document.getElementById('content').innerHTML = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><p class="empty">' + escapeHtml((err && err.error) || t('somethingWrong')) + '</p>';
    wire('backBtn', goBack);
  });
}

function hertelLotLabel(l) {
  return escapeHtml(l.lot || t('htGeenLot')) + (l.vervaldatum ? ' <span class="muted">· ' + escapeHtml(l.vervaldatum) + '</span>' : '');
}

function renderHertelling(stand) {
  let html = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button>';
  html += '<h2>🔁 ' + t('htTitel') + '</h2>';
  html += '<p class="ht-product"><strong>' + escapeHtml(stand.naam) + '</strong><br><span class="muted">'
    + escapeHtml(tf('htLocatie', { locatie: stand.locatie })) + (stand.kastlocatie ? ' · ' + escapeHtml(tf('htVasteKast', { kast: stand.kastlocatie })) : '') + '</span></p>';
  html += '<div class="value-tiles"><div class="value-tile"><div class="value-label">' + t('htVolgensStocuro') + '</div><div class="value-amount">' + stand.systeemTotaal + '</div>'
    + '<div class="value-sub">' + (stand.regels.length ? stand.regels.map(function (l) { return escapeHtml((l.lot || t('htGeenLot')) + ': ' + l.systeem); }).join(' · ') : t('htGeenVoorraad')) + '</div></div></div>';
  html += '<p class="form-hint">' + t('htUitleg') + '</p>';
  html += '<div id="formError" class="login-error" style="display:none;"></div>';
  html += '<div class="form-group"><label>' + t('htScanLabel') + '</label><textarea id="htGs1" rows="6" placeholder="' + escapeAttr(t('htScanPlaceholder')) + '"></textarea><div id="htGs1Hint" class="gs1-hint" style="display:none;"></div></div>';
  html += '<div class="edit-actions"><button class="edit-save" id="htControleer">' + t('htControleer') + '</button> '
    + (stand.systeemTotaal > 0 ? '<button class="action-btn" id="htNiets">' + t('htNietsGevonden') + '</button>' : '') + '</div>';
  html += '<div id="lotPaneel"></div><div id="htUitkomst"></div>';
  document.getElementById('content').innerHTML = html;
  wire('backBtn', goBack);
  initGs1ScanHint('htGs1', 'htGs1Hint');
  focusScanVeld(document.getElementById('htGs1')); // v1.1.8: meteen klaar om te scannen
  const errorEl = document.getElementById('formError');
  const toonFout = function (m) { errorEl.textContent = m || t('somethingWrong'); errorEl.style.display = 'block'; };

  function controleer(nietsGevonden, lotInvoer) {
    errorEl.style.display = 'none';
    const gs1 = nietsGevonden ? '' : document.getElementById('htGs1').value;
    if (!nietsGevonden && !gs1.trim()) { toonFout(t('htScanEerst')); return; }
    apiPost('api/hertelling.php', { actie: 'voorbeeld', ean: stand.ean, locatie: stand.locatie, gs1_raw: gs1, niets_gevonden: nietsGevonden, lot_invoer: lotInvoer || {} }, function (r) {
      if (r.lotOntbrekend) { toonLotOntbrekendPaneel('lotPaneel', r.lotProblemen, function (li) { controleer(nietsGevonden, li); }); return; }
      if (!r.success) { toonFout(r.error); return; }
      document.getElementById('lotPaneel').innerHTML = '';
      renderHertelUitkomst(r, gs1, nietsGevonden, lotInvoer || {});
    }, function (err) { toonFout(err && err.error); });
  }
  wire('htControleer', function () { controleer(false); });
  wire('htNiets', function () {
    if (!confirm(tf('htNietsVraag', { n: stand.systeemTotaal, naam: stand.naam, locatie: stand.locatie }))) return;
    controleer(true);
  });
}

function renderHertelUitkomst(r, gs1, nietsGevonden, lotInvoer) {
  const tekort = r.regels.reduce(function (a, l) { return a + Math.max(0, -l.verschil); }, 0);
  const overschot = r.regels.reduce(function (a, l) { return a + Math.max(0, l.verschil); }, 0);
  let html = '<div class="section-title">' + t('htUitkomstTitel') + '</div>';
  if (r.andereProducten.length || r.onbekend) {
    html += '<p class="form-hint tr-let-op">' + escapeHtml(t('htNietMeegeteld')) + ' '
      + escapeHtml(r.andereProducten.map(function (p) { return p.naam + ' (' + p.aantal + '×)'; }).concat(r.onbekend ? [tf('htOnbekend', { n: r.onbekend })] : []).join(', ')) + '</p>';
  }
  html += '<table class="ht-tabel"><tr><th>' + t('colLot') + '</th><th>' + t('htColStocuro') + '</th><th>' + t('htColGeteld') + '</th><th>' + t('colDifference') + '</th></tr>';
  r.regels.forEach(function (l) {
    const v = l.verschil === 0 ? '<span class="badge badge-ok">✓</span>'
      : (l.verschil < 0 ? '<span class="badge badge-leeg">' + l.verschil + '</span>' : '<span class="badge badge-monitoren">+' + l.verschil + '</span>');
    html += '<tr' + (l.verschil < 0 ? ' class="critical"' : '') + '><td>' + hertelLotLabel(l) + '</td><td>' + l.systeem + '</td><td><strong>' + l.geteld + '</strong></td><td>' + v + '</td></tr>';
  });
  html += '<tr><td><strong>' + t('cgTotal') + '</strong></td><td><strong>' + r.systeemTotaal + '</strong></td><td><strong>' + r.geteldTotaal + '</strong></td><td></td></tr></table>';
  if (tekort === 0 && overschot === 0) {
    html += '<p class="ht-samenvatting ht-ok">✓ ' + t('htAllesKlopt') + '</p>';
  } else {
    const delen = [];
    if (tekort) delen.push(tf('htTekortTekst', { n: tekort, waarde: trendEuro(tekort * r.prijs) }));
    if (overschot) delen.push(tf('htOverschotTekst', { n: overschot }));
    html += '<p class="ht-samenvatting">' + escapeHtml(delen.join(' ')) + '</p>';
  }
  html += '<div class="edit-actions"><button class="edit-save" id="htOpslaan">' + (tekort || overschot ? t('htOpslaan') : t('htBevestig')) + '</button></div>';
  const uit = document.getElementById('htUitkomst');
  uit.innerHTML = html;
  uit.scrollIntoView({ behavior: 'smooth', block: 'start' });
  const btn = document.getElementById('htOpslaan');
  btn.addEventListener('click', function () {
    btn.disabled = true;
    apiPost('api/hertelling.php', { actie: 'verwerk', ean: r.ean, locatie: r.locatie, gs1_raw: gs1, niets_gevonden: nietsGevonden, lot_invoer: lotInvoer }, function (res) {
      if (res.lotOntbrekend || !res.success) { btn.disabled = false; alert(res.error || t('somethingWrong')); return; }
      alert(res.verwerkt ? tf('htOpgeslagen', { n: res.verwerkt }) : t('htOpgeslagenGeen'));
      if (hertelTerugNaar) { const terug = hertelTerugNaar; hertelTerugNaar = null; terug(); } else showProductDetail(r.ean);
    }, function (err) { btn.disabled = false; alert((err && err.error) || t('somethingWrong')); });
  });
}

function showProductSearch() {
  setRoute('product-search');
  currentPage = 'productsearch';
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  // : de gecombineerde "Voorraad per locatie"-cel (alles
  // door elkaar in één tekstregel) was onoverzichtelijk -- deze haalt nu
  // ook getLocaties() op (dezelfde bron als de locatiebeheerpagina, zie
  // includes/locaties.php::actieveLocatieNamen()) om per actieve locatie
  // een eigen kolom te kunnen bouwen, in dezelfde vaste-slots-dan-extra-
  // volgorde die overal elders in de app al wordt aangehouden.
  StocuroRun.withSuccessHandler(function (locaties) {
    StocuroRun.withSuccessHandler(function (data) {
      renderProductSearch(data, locaties);
    }).getProductList();
  }).getLocaties();
}

// : alleen actieve locaties, in dezelfde volgorde als
// alleLocatiesSamengevoegd() (api/locaties.php) ze teruggeeft -- vaste
// slots eerst (op hun eigen volgorde), dan extra locaties (op hun eigen
// volgorde). Geen aparte globale sortering over beide groepen heen, dat
// zou van de bestaande conventie afwijken (zie ook actieveLocatieNamen()
// in includes/locaties.php).
function productZoekenActieveLocatieNamen(locaties) {
  return (locaties || []).filter(function (l) { return (l.actief == 1 || l.actief === true) && !l.scanKeuze; }).map(function (l) { return l.naam; });
}

function renderProductSearch(data, locaties) {
  if (data.error) {
    document.getElementById('content').innerHTML = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('errorLabel') + ': ' + data.error + '</h2>';
    wire('backBtn', goBack);
    return;
  }

  const categorieen = Array.from(new Set(data.map(function (item) { return item.categorie; }).filter(Boolean))).sort();
  const kolomLocaties = productZoekenActieveLocatieNamen(locaties);

  let html = '<h2>' + t('searchProducts') + '</h2>';
  html += productTabsHtml('product-search');
  html += '<div class="vt-filters">';
  html += '<div class="search-box" style="display:inline-block; margin-right: 0.75rem;"><input type="text" id="searchInput" placeholder="' + escapeAttr(t('psPlaceholder')) + '"></div>';
  html += '<select id="psCategorieFilter"><option value="">' + t('psAllCategories') + '</option>';
  categorieen.forEach(function (cat) {
    html += '<option value="' + escapeAttr(cat) + '">' + escapeHtml(cat) + '</option>';
  });
  html += '</select> ';
  html += '<select id="psBesteltypeFilter"><option value="">' + t('psAlleBesteltypes') + '</option>';
  ['Automatisch', 'Handmatig', 'Eenmalig'].forEach(function (bt) {
    html += '<option value="' + bt + '">' + escapeHtml(orderTypeLabel(bt)) + '</option>';
  });
  html += '</select>';
  html += '</div>';
  html += '<div id="searchResults">';
  html += '<table class="naam-boven"><tr><th>' + t('colProduct') + '</th><th>' + t('colCategory') + '</th><th>' + t('colOrderType') + '</th><th>' + t('colManufacturer') + '</th><th>' + t('colMerk') + '</th>';
  kolomLocaties.forEach(function (naam) { html += '<th>' + escapeHtml(naam) + '</th>'; });
  html += '<th>' + t('colTotal') + '</th><th>' + t('colOrder') + '</th><th>' + t('colExpiry') + '</th></tr>';
  data.forEach(item => {
    // Kleine badge naast de naam als dit artikel niet
    // Actief is -- puur informatief, deze lijst zelf blijft altijd alle
    // artikelen tonen (ook niet meer in gebruik), zie getProductList() in
    // includes/artikelen.php. statusBadgeHtml() hergebruikt de bestaande
    // badge-kleuren via classifyStatus() hierboven.
    const statusBadge = item.status && item.status !== 'Actief'
      ? ' ' + statusBadgeHtml(item.status === 'Niet leverbaar' ? t('statusNietLeverbaar') : t('statusNietMeerInGebruik'))
      : '';
    // Per-locatienaam opzoeken in item.locaties (alleen locaties waar dit
    // artikel daadwerkelijk een rij voor heeft, zie voorraadStatus()) --
    // '-' voor een locatie zonder rij (bijv. een extra locatie die nog
    // nooit voor dit artikel is ingesteld), niet 0, om dat onderscheid
    // zichtbaar te houden i.p.v. te suggereren dat er bewust 0 op voorraad is.
    const perLocatie = {};
    (item.locaties || []).forEach(function (l) { perLocatie[l.locatie] = l.huidig; });
    html += '<tr data-categorie="' + escapeAttr(item.categorie || '') + '" data-besteltype="' + escapeAttr(item.besteltype || '') + '">'
      // Duimnagelfoto voor de
      // productnaam, zelfde listThumbHtml()-helper als hieronder bij
      // Bijvullen -- helpt bij het herkennen van een product in de lijst
      // zonder eerst te hoeven doorklikken naar de detailpagina.
      + '<td>' + listThumbHtml(item.foto, item.naam) + '<a class="product-link" data-ean="' + item.ean + '">' + escapeHtml(item.naam) + '</a>' + statusBadge + '</td>'
      + '<td>' + escapeHtml(item.categorie || '-') + '</td>'
      + '<td>' + besteltypeBadgeHtml(item.besteltype) + '</td>'
      + '<td>' + escapeHtml(item.producent || '-') + '</td>'
      + '<td>' + (item.merk ? merkLinkHtml(item.merk) : '-') + '</td>';
    kolomLocaties.forEach(function (naam) {
      const aantal = perLocatie[naam];
      html += '<td>' + (aantal === undefined ? '-' : aantal) + '</td>';
    });
    html += '<td><strong>' + item.totaalStuks + '</strong></td>'
      + '<td>' + statusBadgeHtml(item.orderStatus || '-') + '</td>'
      + '<td>' + escapeHtml(item.eerstvolgendeVervaldatum || '-') + '</td>'
      + '</tr>';
  });
  html += '</table>';
  html += '</div>';

  document.getElementById('content').innerHTML = html;
  stapelNaamKolom(document.getElementById('searchResults'));
  wire('backBtn', goBack);

  document.querySelectorAll('.product-link').forEach(el => {
    el.addEventListener('click', function(e) {
      e.preventDefault();
      showProductDetail(this.getAttribute('data-ean'));
    });
  });
  wireProductTabs();

  function toepassenProductZoekenFilters() {
    const query = document.getElementById('searchInput').value.toLowerCase();
    const categorie = document.getElementById('psCategorieFilter').value;
    const besteltype = document.getElementById('psBesteltypeFilter').value;
    document.querySelectorAll('#searchResults tbody.naam-groep').forEach((row) => {
      const text = row.textContent.toLowerCase();
      const matchTekst = !query || text.includes(query);
      const matchCategorie = !categorie || row.getAttribute('data-categorie') === categorie;
      const matchBesteltype = !besteltype || row.getAttribute('data-besteltype') === besteltype;
      row.style.display = (matchTekst && matchCategorie && matchBesteltype) ? '' : 'none';
    });
  }
  document.getElementById('searchInput').addEventListener('keyup', toepassenProductZoekenFilters);
  document.getElementById('psCategorieFilter').addEventListener('change', toepassenProductZoekenFilters);
  document.getElementById('psBesteltypeFilter').addEventListener('change', toepassenProductZoekenFilters);
}

function showBoodschappenlijst() {
  setRoute('boodschappenlijst');
  currentPage = 'boodschappenlijst';
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  StocuroRun.withSuccessHandler(renderBoodschappenlijst).getBoodschappenData();
}

// Toont "(= X dozen)" achter een
// afgeronde bestelhoeveelheid, als de backend een dozen-waarde meestuurt
// (rondAfOpDoos() in includes/voorraad.php -- alleen gezet voor
// producten met een doosverpakking). Puur een leesbaarheidstoevoeging,
// het stuks-getal zelf is al afgerond op een heel veelvoud van de
// doosgrootte.
function dozenSuffixHtml(dozen) {
  if (dozen === null || dozen === undefined) return '';
  return ' <span style="color:#666; font-size:12px;">(' + tf('doosSuffix', { n: dozen }) + ')</span>';
}

// Dit scherm heette vroeger "Boodschappenlijst" en toonde
// zowel bijvul- als bestel-items door elkaar. Nu een eenvoudige lijst van
// alleen wat daadwerkelijk vanuit Berging kan worden bijgevuld -- de
// backend (getBoodschappenData() in includes/voorraad.php) laat items
// zonder Berging-voorraad al helemaal weg, dus hier hoeft niet meer
// gefilterd te worden op "voldoende/onvoldoende in Berging".
function renderBoodschappenlijst(data) {
  if (data.error) {
    document.getElementById('content').innerHTML = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('errorLabel') + ': ' + data.error + '</h2>';
    wire('backBtn', goBack);
    return;
  }

  let html = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('refillList') + '</h2>';
  html += voorraadTabsHtml('boodschappenlijst');
  html += '<p class="form-hint">' + t('slRefillHint') + '</p>';

  const locaties = Object.keys(data); // dynamisch: sleutels komen al uit de instelbare locatienamen
  let hasAnyItems = false;

  locaties.forEach(loc => {
    const items = data[loc];
    if (!items || items.length === 0) return;

    hasAnyItems = true;
    html += '<div class="section-title">' + loc + '</div>';
    html += '<table><tr><th>' + t('colProduct') + '</th><th>' + t('slCurrentAt') + loc + '</th><th>' + t('slNeeded') + '</th><th>' + t('slInStorage') + '</th></tr>';
    items.forEach(item => {
      html += '<tr><td><a class="product-link" data-ean="' + item.ean + '">' + escapeHtml(item.naam) + '</a></td><td>' + item.huidig + '</td><td><strong>+' + item.hoeveel + '</strong></td><td>' + item.bergingHuidig + '</td></tr>';
    });
    html += '</table>';
  });

  if (!hasAnyItems) {
    html += '<p class="empty">' + t('slAllSufficient') + '</p>';
  }

  document.getElementById('content').innerHTML = html;
  wire('backBtn', goBack);
  document.querySelectorAll('.product-link').forEach(el => {
    el.addEventListener('click', function(e) {
      e.preventDefault();
      showProductDetail(this.getAttribute('data-ean'));
    });
  });
  wireVoorraadTabs();
}

function showBerging() {
  setRoute('berging');
  currentPage = 'berging';
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  StocuroRun.withSuccessHandler(renderBerging).getBergingData();
}

function renderBerging(data) {
  if (data.error) {
    document.getElementById('content').innerHTML = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('errorLabel') + ': ' + data.error + '</h2>';
    wire('backBtn', goBack);
    return;
  }

  let html = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button>';
  html += '<h2>' + t('stTitle') + '</h2>';
  html += voorraadTabsHtml('berging');
  html += '<p class="form-hint">' + t('stHint') + '</p>';

  if (data.length === 0) {
    html += '<p class="empty">' + t('stAllSufficient') + '</p>';
  } else {
    html += '<table><tr><th>' + t('colBarcode') + '</th><th>' + t('colProduct') + '</th><th>' + t('colProducerRef') + '</th><th>' + t('colCurrent') + '</th><th>' + t('colMin') + '</th><th>' + t('colMax') + '</th><th>' + t('colNeeded') + '</th><th>' + t('colStockStatus') + '</th><th>' + t('colOrderStatus') + '</th></tr>';
    data.forEach((item, idx) => {
      const refHtml = (item.producent || item.artikelref)
        ? escapeHtml(item.producent || '-') + '<br><span style="color:#666;font-size:12px;">' + escapeHtml(item.artikelref || '-') + '</span>'
        : '-';
      // Barcode van de interne
      // logistiekcode i.p.v. de GS1-EAN (leverancierscode) -- bedoeld voor
      // een eigen schaplabel. code128Svg() geeft null terug als het veld
      // leeg is of tekens bevat die niet in Subset B passen; in beide
      // gevallen tonen we een korte melding i.p.v. een lege cel.
      const barcodeSvg = item.logistiekCode ? code128Svg(item.logistiekCode, { unit: 2, height: 50 }) : null;
      const barcodeHtml = barcodeSvg
        ? barcodeSvg + '<div style="font-size: 11px; margin-top: 4px; color: #666; font-family: monospace;">' + escapeHtml(item.logistiekCode) + '</div>'
        : '<div style="font-size: 11px; color: #999;">' + t('stNoLogistiekCode') + '</div>';
      html += '<tr>';
      html += '<td style="text-align: center; padding: 10px;">' + barcodeHtml + '</td>';
      html += '<td><a class="product-link" data-ean="' + item.ean + '">' + escapeHtml(item.naam) + '</a></td>';
      html += '<td>' + refHtml + '</td>';
      html += '<td style="text-align: center;">' + item.huidig + '</td>';
      html += '<td style="text-align: center;">' + item.min + '</td>';
      html += '<td style="text-align: center;">' + item.max + '</td>';
      html += '<td style="text-align: center;"><strong>' + item.nodig + '</strong>' + dozenSuffixHtml(item.dozenNodig) + '</td>';
      html += '<td>' + statusBadgeHtml(item.voorraadStatus) + '</td>';
      html += '<td>' + statusBadgeHtml(item.orderStatus) + '</td>';
      html += '</tr>';
    });
    html += '</table>';

    // "download PDF & mail Logistiek"
    // staat BEWUST los van "Markeer als besteld" -- downloaden/mailen
    // heeft geen bijwerkingen, alleen de tweede knop zet artikelen
    // daadwerkelijk als besteld weg (upsertOrder(), zie
    // includes/voorraad.php::markeerBergingAlsBesteld()).
    html += '<div class="edit-actions">';
    html += '<button class="action-btn" id="bergingDownloadMailBtn">' + t('bpDownloadMailKnop') + '</button> ';
    html += '<button class="edit-save" id="bergingMarkeerBtn">' + t('bpMarkeerKnop') + '</button>';
    html += '</div>';
    html += '<p class="form-hint">' + t('bpDownloadMailHint') + '</p>';
    html += '<p class="form-hint">' + t('bpMarkeerHint') + '</p>';
  }

  document.getElementById('content').innerHTML = html;
  wire('backBtn', goBack);
  document.querySelectorAll('.product-link').forEach(el => {
    el.addEventListener('click', function() {
      showProductDetail(this.getAttribute('data-ean'));
    });
  });

  const bergingDownloadMailBtn = document.getElementById('bergingDownloadMailBtn');
  if (bergingDownloadMailBtn) bergingDownloadMailBtn.addEventListener('click', function () { downloadEnMailBergingBestellijst(data); });
  const bergingMarkeerBtn = document.getElementById('bergingMarkeerBtn');
  if (bergingMarkeerBtn) bergingMarkeerBtn.addEventListener('click', markeerBergingBesteld);
  wireVoorraadTabs();
}

// -----------------------------------------------------------------
// Minimale, dependency-vrije PDF-generator: "Print/Exporteren" op de
// Berging-bestellijst is vervangen door "download PDF & mail
// Logistiek", omdat een mailto:-link NOOIT automatisch een bijlage kan
// meesturen (browserbeveiliging) -- daarom het bestaande client-side
// patroon (PDF downloaden + mailto met lege ontvanger openen) i.p.v. server-side
// e-mailverzending. Zelfde filosofie als code128Svg() elders in deze
// app: geen externe library/CDN, zelf een geldige platte-tekst PDF-
// bytestream opbouwen met de ingebouwde Helvetica-basisfont (een van de
// 14 standaardfonts die elke PDF-viewer kent, dus geen font-embedding
// nodig).
// -----------------------------------------------------------------
function pdfSafeText(s) {
  return String(s).split('').map(function (ch) {
    return ch.charCodeAt(0) <= 255 ? ch : '?';
  }).join('');
}

function pdfEscape(s) {
  return pdfSafeText(s).replace(/\\/g, '\\\\').replace(/\(/g, '\\(').replace(/\)/g, '\\)');
}

/**
 * Tekent een Code128 (subset B) staafcode als PDF-vectorrechthoeken
 * (content-stream 're'/'f'-operators), i.p.v. de SVG-versie
 * (code128Svg() hieronder) die alleen voor het scherm is. Zelfde
 * breedtepatronentabel/encoding (code128BEncode()) als de SVG-variant --
 * dus dezelfde barcode, alleen als PDF-graphics i.p.v. HTML.
 *
 * maxWidth (optioneel): een HTML-tabelcel (de schermweergave) verbreedt
 * vanzelf mee met een lange logistiekcode, maar deze PDF plaatst alles op
 * VASTE x-posities -- zonder grens zou een ongebruikelijk lange code de
 * ernaast geplaatste producttekst kunnen overlappen. Past de staafcode op
 * de gewenste `unit`-breedte niet binnen maxWidth, dan wordt de module-
 * breedte naar beneden bijgeschaald (nooit omhoog) tot hij wel past.
 * @return {ops:string, width:number}|null null als de tekst niet in
 *   Code128 subset B past (zie code128BEncode()).
 */
function code128PdfBars(tekst, x, yBottom, unit, height, maxWidth) {
  const patterns = code128BEncode(tekst);
  if (!patterns) return null;

  let totalUnits = 0;
  patterns.forEach(function (p) { for (const d of p) totalUnits += parseInt(d, 10); });

  if (maxWidth) {
    const maxUnit = maxWidth / (totalUnits + 20);
    if (maxUnit < unit) unit = Math.max(maxUnit, 0.3);
  }
  const quiet = unit * 10;
  const width = quiet * 2 + totalUnits * unit;

  let curX = x + quiet;
  let bar = true; // Code128 begint altijd met een staaf.
  let ops = '';
  patterns.forEach(function (pattern) {
    for (const d of pattern) {
      const w = parseInt(d, 10) * unit;
      if (bar) {
        ops += round2(curX) + ' ' + round2(yBottom) + ' ' + round2(w) + ' ' + round2(height) + ' re\n';
      }
      curX += w;
      bar = !bar;
    }
  });
  ops += 'f\n';
  return { ops: ops, width: width };
}

function round2(n) {
  return Math.round(n * 100) / 100;
}

/**
 * Bouwt een minimale, geldige (mogelijk multi-pagina) PDF uit een titel,
 * subtitel en een lijst van rijen, en start meteen de download (Blob +
 * onzichtbare <a download>). Alleen tekstplaatsing/staafcodes op vaste
 * x-posities -- er bestaat geen "echte tabel" op dit basisniveau, maar
 * dat is voor een simpele bestellijst ruim voldoende.
 *
 * Elke rij: { naam, aantalTekst, code } -- code is optioneel (logistiek-
 * code van dat artikel); als die aanwezig EN encodeerbaar is (Code128
 * subset B, zie code128BEncode()) wordt er een echte scanbare staafcode
 * Bij de rij getekend (Logistiek moet dit direct
 * vanaf het uitgeprinte formulier kunnen overnemen, niet alleen vanaf het
 * scherm). Zonder code, of een code die niet encodeerbaar is, komt er in
 * plaats daarvan dezelfde "geen logistiekcode ingesteld"-tekst als op het
 * scherm (t('stNoLogistiekCode')) -- nooit een lege, verwarrende ruimte.
 */
function downloadSimplePdf(filename, title, subtitle, rows) {
  const pageWidth = 612, pageHeight = 792, margin = 50;
  const rowHeight = 56;
  const barcodeX = margin, textX = 280;
  const barcodeUnit = 1.1, barcodeHeight = 26;
  const usableTop = pageHeight - margin;
  const linesPerPage = Math.max(1, Math.floor((usableTop - margin - 60) / rowHeight));

  const chunks = [];
  for (let i = 0; i < rows.length; i += linesPerPage) chunks.push(rows.slice(i, i + linesPerPage));
  if (chunks.length === 0) chunks.push([]);
  const pageCount = chunks.length;

  let pdf = '%PDF-1.4\n';
  const offsets = [];
  function addObj(body) {
    offsets.push(pdf.length);
    pdf += body;
  }

  const pagesObjNum = 2;
  const firstPageObjNum = 3;
  const fontObjNum = 3 + pageCount * 2;

  addObj('1 0 obj\n<< /Type /Catalog /Pages ' + pagesObjNum + ' 0 R >>\nendobj\n');

  const kidRefs = [];
  for (let p = 0; p < pageCount; p++) kidRefs.push((firstPageObjNum + p * 2) + ' 0 R');
  addObj('2 0 obj\n<< /Type /Pages /Kids [' + kidRefs.join(' ') + '] /Count ' + pageCount + ' >>\nendobj\n');

  for (let p = 0; p < pageCount; p++) {
    const pageObjNum = firstPageObjNum + p * 2;
    const contentObjNum = pageObjNum + 1;

    let content = 'BT\n/F1 14 Tf\n1 0 0 1 ' + margin + ' ' + (usableTop - 10) + ' Tm\n(' + pdfEscape(title) + ') Tj\nET\n';
    const subtitelTekst = subtitle + (pageCount > 1 ? ' -- ' + (p + 1) + '/' + pageCount : '');
    content += 'BT\n/F1 10 Tf\n1 0 0 1 ' + margin + ' ' + (usableTop - 30) + ' Tm\n(' + pdfEscape(subtitelTekst) + ') Tj\nET\n';

    let y = usableTop - 60;
    chunks[p].forEach(function (row) {
      // Staafcode-tekengebied. 're'/'f' (padvulling) zijn geen tekst-
      // operators en horen dus NIET tussen BT/ET -- vandaar losse BT/ET-
      // blokjes per tekstregel hieronder, met de staafcode-ops ertussenin.
      const bars = row.code ? code128PdfBars(row.code, barcodeX, y - barcodeHeight - 8, barcodeUnit, barcodeHeight, textX - barcodeX - 20) : null;
      if (bars) {
        content += '0 g\n' + bars.ops;
        content += 'BT\n/F1 7 Tf\n1 0 0 1 ' + barcodeX + ' ' + (y - barcodeHeight - 20) + ' Tm\n(' + pdfEscape(row.code) + ') Tj\nET\n';
      } else {
        content += 'BT\n/F1 8 Tf\n1 0 0 1 ' + barcodeX + ' ' + (y - 20) + ' Tm\n(' + pdfEscape(t('stNoLogistiekCode')) + ') Tj\nET\n';
      }
      content += 'BT\n/F1 10 Tf\n1 0 0 1 ' + textX + ' ' + (y - 14) + ' Tm\n(' + pdfEscape(row.naam) + ') Tj\nET\n';
      content += 'BT\n/F1 9 Tf\n1 0 0 1 ' + textX + ' ' + (y - 30) + ' Tm\n(' + pdfEscape(row.aantalTekst) + ') Tj\nET\n';
      y -= rowHeight;
    });

    addObj(pageObjNum + ' 0 obj\n<< /Type /Page /Parent ' + pagesObjNum + ' 0 R /MediaBox [0 0 ' + pageWidth + ' ' + pageHeight + '] /Resources << /Font << /F1 ' + fontObjNum + ' 0 R >> >> /Contents ' + contentObjNum + ' 0 R >>\nendobj\n');
    addObj(contentObjNum + ' 0 obj\n<< /Length ' + content.length + ' >>\nstream\n' + content + 'endstream\nendobj\n');
  }

  // WinAnsiEncoding expliciet zetten -- zonder dit valt Helvetica terug op
  // zijn StandardEncoding, waarin bytes 0xE9/0xEB (é/ë, gebruikelijk in
  // Nederlandse productnamen) op de VERKEERDE glyphs uitkomen. WinAnsi
  // komt voor het Latin-1-bereik dat pdfSafeText() doorlaat overeen met
  // wat er letterlijk werd getypt.
  addObj(fontObjNum + ' 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>\nendobj\n');

  const xrefStart = pdf.length;
  const totalObjs = offsets.length;
  pdf += 'xref\n0 ' + (totalObjs + 1) + '\n0000000000 65535 f \n';
  offsets.forEach(function (off) {
    pdf += String(off).padStart(10, '0') + ' 00000 n \n';
  });
  pdf += 'trailer\n<< /Size ' + (totalObjs + 1) + ' /Root 1 0 R >>\nstartxref\n' + xrefStart + '\n%%EOF';

  const bytes = Uint8Array.from(pdf, function (ch) { return ch.charCodeAt(0); });
  const blob = new Blob([bytes], { type: 'application/pdf' });
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = filename;
  document.body.appendChild(a);
  a.click();
  document.body.removeChild(a);
  setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
}

/**
 * Rijen voor de Berging-bestellijst-PDF: naam (+ interne ref), aantal-
 * Tekst en de logistiekcode. : Logistiek moet de
 * bestellijst direct kunnen scannen, zowel vanaf het scherm als vanaf het
 * uitgeprinte/gedownloade formulier -- dus nu WEL een echte, scanbare
 * staafcode per rij in de PDF (downloadSimplePdf()/code128PdfBars()
 * hierboven), dezelfde interne logistiekcode als de barcode die al op
 * het scherm stond (renderBerging() hieronder). Ontbreekt die code voor
 * een artikel, dan toont de PDF dezelfde "geen logistiekcode
 * ingesteld"-tekst als het scherm i.p.v. een barcode.
 */
function bergingBestellijstPdfRijen(data) {
  return data.map(function (item) {
    const aantalTekst = item.dozenNodig
      ? item.dozenNodig + ' ' + t('bpDozen') + ' (' + item.nodig + ' ' + t('bpStuks') + ')'
      : item.nodig + ' ' + t('bpStuks');
    const naamTekst = item.artikelref ? item.naam + ' (' + item.artikelref + ')' : item.naam;
    return { naam: naamTekst, aantalTekst: aantalTekst, code: item.logistiekCode || null };
  });
}

function bergingBestellijstBestandsnaam() {
  return 'bestellijst-berging-' + new Date().toISOString().slice(0, 10) + '.pdf';
}

function bergingMailtoUrl(data, bestandsnaam) {
  const onderwerp = tf('bpMailSubject', { datum: new Date().toLocaleDateString() });
  const regels = [
    t('bpMailIntro'),
    tf('bpMailAttachment', { bestand: bestandsnaam }),
    '',
    t('bpMailListHeader'),
  ];
  data.forEach(function (item) {
    const aantalTekst = item.dozenNodig
      ? item.dozenNodig + ' ' + t('bpDozen') + ' (' + item.nodig + ' ' + t('bpStuks') + ')'
      : item.nodig + ' ' + t('bpStuks');
    regels.push('- ' + item.naam + ': ' + aantalTekst);
  });
  const inhoud = regels.join('\n');
  // Bewust géén 'aan'-adres (blanco To:) -- er is geen vaste
  // Logistiek-e-mail opgeslagen in Stocuro, dus de gebruiker vult die
  // zelf in, net als bij de bestaande mailto-knoppen elders in de app.
  return 'mailto:?subject=' + encodeURIComponent(onderwerp) + '&body=' + encodeURIComponent(inhoud);
}

function downloadEnMailBergingBestellijst(data) {
  const bestandsnaam = bergingBestellijstBestandsnaam();
  downloadSimplePdf(bestandsnaam, t('bpTitel'), new Date().toLocaleDateString(), bergingBestellijstPdfRijen(data));
  // Kleine vertraging zodat de downloadprompt/actie niet wordt
  // weggeconcurreerd door de daaropvolgende mailto-navigatie.
  setTimeout(function () {
    window.location.href = bergingMailtoUrl(data, bestandsnaam);
  }, 300);
}

// "Markeer als besteld": losstaande actie van het printen
// hierboven -- zet elk artikel op de huidige lijst als order weg
// (upsertOrder(), zelfde mechanisme als een handmatige bestelling), zodat
// de normale Ontvangst-scan het straks vanzelf oppikt (FIFO). Bevestiging
// vooraf, want dit heeft een echte bijwerking (in tegenstelling tot
// printen).
function markeerBergingBesteld() {
  if (!confirm(t('bpMarkeerConfirm'))) return;
  apiPost('api/berging.php', { actie: 'markeer_besteld' }, function (result) {
    alert(tf('bpMarkeerGelukt', { aantal: result.aantalGemarkeerd }));
    showBerging();
  }, function (err) {
    alert(err.error || t('somethingWrong'));
  });
}

// Zelfde tabbalk-patroon als
// VOORRAAD_TABS hierboven, nu voor de drie vervaldatum/lot-schermen
// (Vervaldatums Detail, Lot-tracking, Vervaldatum Focus) die alle drie
// dezelfde onderliggende vraag beantwoorden ("welke loten lopen af/zijn
// verlopen") vanuit een net iets ander perspectief.
const VERVAL_TABS = [
  ['vervaldatums', 'expiryDatesDetail', showVervaldatums],
  ['lot-tracking', 'lotTracking', showLotTracking],
  ['vervalfocus', 'expiryFocus', showVervalFocus],
];

function vervalTabsHtml(actief) {
  const zichtbaar = VERVAL_TABS.filter(function (tab) { return heeftScherm(tab[0]); });
  if (zichtbaar.length <= 1) return '';
  let html = '<div style="margin: 0.5rem 0 1rem;">';
  zichtbaar.forEach(function (tab) {
    html += '<button class="hub-tab-btn' + (tab[0] === actief ? ' active' : '') + '" data-verval-tab="' + tab[0] + '">' + t(tab[1]) + '</button>';
  });
  html += '</div>';
  return html;
}

function wireVervalTabs() {
  document.querySelectorAll('[data-verval-tab]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      const id = this.getAttribute('data-verval-tab');
      const target = VERVAL_TABS.find(function (tab) { return tab[0] === id; });
      if (target) target[2]();
    });
  });
}

function showVervalHub() {
  const eerste = VERVAL_TABS.find(function (tab) { return heeftScherm(tab[0]); });
  if (eerste) eerste[2]();
}

function showVervaldatums() {
  setRoute('vervaldatums');
  currentPage = 'vervaldatums';
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  StocuroRun.withSuccessHandler(renderVervaldatums).getVervaldatumDetail();
}

function renderVervaldatums(data) {
  if (data.error) {
    document.getElementById('content').innerHTML = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('errorLabel') + ': ' + data.error + '</h2>';
    wire('backBtn', goBack);
    return;
  }
  let html = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button>';
  html += '<h2>' + t('edTitle') + '</h2>';
  html += vervalTabsHtml('vervaldatums');
  html += '<p class="form-hint">' + t('edHint') + '</p>';
  html += '<div style="background: #f0f0f0; padding: 1rem; border-radius: 4px; margin-bottom: 1rem; font-size: 14px;">';
  html += '<strong>' + t('edLegend') + '</strong> ' + statusBadgeHtml('VERLOPEN') + ' ' + t('edExpired') + ' &nbsp; ' + statusBadgeHtml('SPOEDGEBRUIK') + ' &lt; 3 mo &nbsp; ' + statusBadgeHtml('MONITOREN') + ' 3-12 mo &nbsp; ' + statusBadgeHtml('GELDIG') + ' 1-2 yr &nbsp; ' + statusBadgeHtml('LANGDURIG') + ' &gt; 2 yr';
  html += '</div>';

  if (data.length === 0) {
    html += '<p class="empty">' + t('edNone') + '</p>';
  } else {
    html += '<table class="naam-boven"><tr><th>' + t('colProduct') + '</th><th>' + t('colLot') + '</th><th>' + t('colLocation') + '</th><th>' + t('colUnits') + '</th><th>' + t('colExpiryDate') + '</th><th>' + t('colMonths') + '</th><th>' + t('colStatus') + '</th></tr>';
    data.forEach(item => {
      html += '<tr class="' + statusRowClass(item.status) + '"><td><a class="product-link" data-ean="' + item.ean + '">' + escapeHtml(item.product) + '</a></td><td>' + item.lot + '</td><td>' + escapeHtml(item.locatie) + '</td><td>' + item.huidig + '</td><td>' + item.vervaldatum + '</td><td><strong>' + item.monthsLeft + '</strong></td><td style="text-align: center;">' + statusBadgeHtml(item.status) + '</td></tr>';
    });
    html += '</table>';
  }

  document.getElementById('content').innerHTML = html;
  wire('backBtn', goBack);
  document.querySelectorAll('.product-link').forEach(el => {
    el.addEventListener('click', function(e) {
      e.preventDefault();
      showProductDetail(this.getAttribute('data-ean'));
    });
  });
  wireVervalTabs();
}

function showLotTracking() {
  setRoute('lot-tracking');
  currentPage = 'lotTracking';
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  StocuroRun.withSuccessHandler(renderLotTracking).getLotTracking();
}

function renderLotTracking(data) {
  if (data.error) {
    document.getElementById('content').innerHTML = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('errorLabel') + ': ' + data.error + '</h2>';
    wire('backBtn', goBack);
    return;
  }

  let html = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button>';
  html += '<h2>' + t('ltTitle') + '</h2>';
  html += vervalTabsHtml('lot-tracking');
  html += '<p class="form-hint">' + t('ltHint') + '</p>';
  html += '<div style="background: #f0f0f0; padding: 1rem; border-radius: 4px; margin-bottom: 1rem; font-size: 14px;">';
  html += '<strong>' + t('edLegend') + '</strong> ' + statusBadgeHtml('VERLOPEN') + ' / ' + statusBadgeHtml('SPOEDGEBRUIK') + ' &nbsp; ' + statusBadgeHtml('MONITOREN') + ' &nbsp; ' + statusBadgeHtml('GELDIG') + ' &nbsp; ' + statusBadgeHtml('LANGDURIG');
  html += '</div>';

  let hasData = false;
  for (const loc in data) {
    if (data[loc].length === 0) continue;
    hasData = true;

    html += '<div class="section-title">' + loc + '</div>';
    html += '<table class="naam-boven"><tr><th>' + t('colProduct') + '</th><th>' + t('colLot') + '</th><th>' + t('colExpiryDate') + '</th><th>' + t('colMonths') + '</th><th>' + t('colQuantity') + '</th><th>' + t('colStatus') + '</th></tr>';

    data[loc].forEach(item => {
      html += '<tr class="' + statusRowClass(item.status) + '"><td><a class="product-link" data-ean="' + item.ean + '">' + escapeHtml(item.product) + '</a></td><td>' + item.lot + '</td><td>' + item.vervaldatum + '</td><td><strong>' + item.monthsLeft + '</strong></td><td><strong>' + item.huidig + '</strong></td><td style="text-align: center;">' + statusBadgeHtml(item.status) + '</td></tr>';
    });

    html += '</table>';
  }

  if (!hasData) {
    html += '<p class="empty">' + t('ltNone') + '</p>';
  } else {
    html += '<button class="action-btn" id="ltCsvBtn">' + t('csvExportLabel') + '</button>';
  }

  document.getElementById('content').innerHTML = html;
  wire('backBtn', goBack);
  document.querySelectorAll('.product-link').forEach(el => {
    el.addEventListener('click', function(e) {
      e.preventDefault();
      showProductDetail(this.getAttribute('data-ean'));
    });
  });
  wireVervalTabs();
  wire('ltCsvBtn', function () {
    const rijen = [];
    for (const loc in data) {
      data[loc].forEach(item => {
        rijen.push([loc, item.product, item.lot, item.vervaldatum, item.monthsLeft, item.huidig, item.status]);
      });
    }
    exporteerAlsCsv(
      'lot-tracking.csv',
      [t('colLocation'), t('colProduct'), t('colLot'), t('colExpiryDate'), t('colMonths'), t('colQuantity'), t('colStatus')],
      rijen
    );
  });
}

// Verbruik per Procedure en
// Verbruikstrends samengevoegd tot "Verbruik & Trends" met tabbalk.
// Afboekingen (Afschrijvingen) staat er als derde tab bij -- was een
// losse menuknop in groupOrdering, maar hoort inhoudelijk beter hier: het
// is verbruik/afschrijving-historie, geen bestel-actie. Verbruikstrends
// linkt hier via trendDrillLink() ook al naar door (per-maand afschrijf-
// waarde), dus dit is de plek waar iemand al zit als ze doorklikken.
const USAGE_TABS = [
  ['verbruik', 'usage', showVerbruik],
  ['trends', 'usageTrends', showTrends],
  ['afboekingen', 'writeOffs', showAfboekingen],
];

function usageTabsHtml(actief) {
  const zichtbaar = USAGE_TABS.filter(function (tab) { return heeftScherm(tab[0]); });
  if (zichtbaar.length <= 1) return '';
  let html = '<div style="margin: 0.5rem 0 1rem;">';
  zichtbaar.forEach(function (tab) {
    html += '<button class="hub-tab-btn' + (tab[0] === actief ? ' active' : '') + '" data-usage-tab="' + tab[0] + '">' + t(tab[1]) + '</button>';
  });
  html += '</div>';
  return html;
}

function wireUsageTabs() {
  document.querySelectorAll('[data-usage-tab]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      const id = this.getAttribute('data-usage-tab');
      const target = USAGE_TABS.find(function (tab) { return tab[0] === id; });
      if (target) target[2]();
    });
  });
}

function showUsageHub() {
  const eerste = USAGE_TABS.find(function (tab) { return heeftScherm(tab[0]); });
  if (eerste) eerste[2]();
}

function showVerbruik() {
  setRoute('verbruik');
  currentPage = 'verbruik';
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  StocuroRun.withSuccessHandler(renderVerbruik).getVerbruiksgebruik();
}

function renderVerbruik(data) {
  if (data.error) {
    document.getElementById('content').innerHTML = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('errorLabel') + ': ' + data.error + '</h2>';
    wire('backBtn', goBack);
    return;
  }

  let html = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button>';
  html += '<h2>' + t('usTitle') + '</h2>';
  html += usageTabsHtml('verbruik');
  html += '<p class="form-hint">' + t('usHint') + '</p>';

  if (Object.keys(data).length === 0) {
    html += '<p class="empty">' + t('usNone') + '</p>';
  } else {
    // Structuur (zie includes/dashboards.php::getVerbruiksgebruik()): één
    // niveau, per procedure_type (.section-title) -> per-productgemiddelde
    // PER PROCEDURE, over alle specialisten heen. is
    // het specialist-niveau dat hier eerder stond verwijderd (kan op
    // termijn als vervelend voor artsen aanvoelen); "wie gebruikt wat"
    // per specialist staat nu alleen nog op de productdetailpagina.
    for (const procKey in data) {
      const procEntry = data[procKey];
      const gemKosten = parseFloat(procEntry.gemiddeldeKosten || 0).toFixed(2);
      html += '<div class="section-title">' + escapeHtml(procEntry.procedure)
        + ' <span class="us-specialist-stats">(' + tf('usProcedureCount', { n: procEntry.aantalProcedures })
        + ' · ' + tf('usAvgItems', { n: procEntry.gemiddeldArtikelen })
        + ' · ' + tf('usAvgCost', { bedrag: gemKosten }) + ')</span></div>';

      html += '<table class="naam-boven"><tr><th>' + t('colProduct') + '</th><th>' + t('colUsedIn') + '</th><th>' + t('colAvgPerProcedure') + '</th><th>' + t('colTotal') + '</th><th>' + t('colCostPrice') + '</th></tr>';

      Object.values(procEntry.producten).forEach(p => {
        const kosten = parseFloat(p.kosten || 0).toFixed(2);
        html += '<tr><td><a class="product-link" data-ean="' + p.ean + '">' + escapeHtml(p.product) + '</a></td>'
          + '<td>' + p.aantalKeerGebruikt + ' / ' + procEntry.aantalProcedures + '</td>'
          + '<td><strong>' + p.gemiddeldPerProcedure + '</strong></td>'
          + '<td>' + p.totaal + '</td><td>€' + kosten + '</td></tr>';
      });

      html += '</table>';
    }
  }

  document.getElementById('content').innerHTML = html;
  wire('backBtn', goBack);
  document.querySelectorAll('.product-link').forEach(el => {
    el.addEventListener('click', function(e) {
      e.preventDefault();
      showProductDetail(this.getAttribute('data-ean'));
    });
  });
  wireUsageTabs();
}

// Te Bestellen, Open Orders en (voor
// specialist/laborant-accounts) Mijn Bestellingen delen nu één ingang
// "Bestellingen" met tabbalk. Mijn Bestellingen toont alleen de eigen
// eenmalige bestellingen van de ingelogde specialist/laborant -- dus
// bewust NIET onvoorwaardelijk in de tabset (een beheerder-account heeft
// geen eigen specialist-koppeling, die tab zou voor hen altijd leeg zijn).
// ShowBestellers()/showOpenOrders()
// (net als showMijnBestellingen() hierboven) waren pre-consolidatie
// pagina's die ROUTE_DISPATCH allang niet meer rechtstreeks aanwees --
// elk had een eigen terugknop en toonde een subset van precies de drie
// bronnen (getBestellersData/getOpenOrders/getOpenEenmaligeBestellingen)
// die showBestellingen() ook al ophaalt en samenvoegt. Nu allebei een
// dunne alias naar die ene hub, met het bijpassende filter alvast aan --
// geen aparte databron, weergave of terugknop meer om apart te houden.
function showBestellers() {
  showBestellingen('teBestellen');
}

function showOpenOrders() {
  showBestellingen('alles');
}

function showVoorraadwaarde() {
  setRoute('voorraadwaarde');
  currentPage = 'voorraadwaarde';
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  StocuroRun.withSuccessHandler(renderVoorraadwaarde).getVoorraadWaarde();
}

function renderVoorraadwaarde(data) {
  if (data.error) {
    document.getElementById('content').innerHTML = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('errorLabel') + ': ' + data.error + '</h2>';
    wire('backBtn', goBack);
    return;
  }

  let html = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('stockValue') + '</h2>';
  html += voorraadTabsHtml('voorraadwaarde');

  html += '<div class="value-tiles">';
  html += '<div class="value-tile"><div class="value-label">' + t('svTotalValue') + '</div><div class="value-amount">€' + data.totaalAlles.toFixed(2) + '</div></div>';
  html += '</div>';

  html += '<div class="section-title">' + t('svByLocation') + '</div>';
  html += '<button class="action-btn" id="svCsvLocatieBtn">' + t('csvExportLabel') + '</button>';
  html += '<table><tr><th>' + t('colLocation') + '</th><th>' + t('colNumProducts') + '</th><th>' + t('colTotalUnits') + '</th><th>' + t('colValue') + '</th></tr>';
  Object.keys(data.perLocatie).sort((a, b) => data.perLocatie[b].waarde - data.perLocatie[a].waarde).forEach(loc => {
    const d = data.perLocatie[loc];
    html += '<tr><td>' + escapeHtml(loc) + '</td><td>' + d.aantalArtikelen + '</td><td>' + d.aantalStuks + '</td><td><strong>€' + d.waarde.toFixed(2) + '</strong></td></tr>';
  });
  html += '</table>';

  html += '<div class="section-title">' + t('svByCategory') + '</div>';
  html += '<button class="action-btn" id="svCsvCategorieBtn">' + t('csvExportLabel') + '</button>';
  html += '<table><tr><th>' + t('colCategory') + '</th><th>' + t('colNumProducts') + '</th><th>' + t('colTotalUnits') + '</th><th>' + t('colValue') + '</th></tr>';
  Object.keys(data.perCategorie).sort((a, b) => data.perCategorie[b].waarde - data.perCategorie[a].waarde).forEach(cat => {
    const d = data.perCategorie[cat];
    // De categorie-links hier bleken
    // niet meer kloppend te zijn ("via Management-cockpit -> Bekijk
    // volledige voorraadwaarde -> vanuit daar zijn de linkjes van de
    // categorieën ... niet meer kloppend / een lege pagina") -- verwijderd.
    // Categorienaam is nu platte tekst; de klikbare cat-link/
    // showCategorieDetail()-route blijft ongewijzigd bestaan en werkt nog
    // gewoon op het Categorieën-dashboard (renderCategorieen()), alleen
    // hier op Voorraadwaarde niet meer aangeboden.
    html += '<tr><td>' + escapeHtml(cat) + '</td><td>' + d.aantalArtikelen + '</td><td>' + d.aantalStuks + '</td><td><strong>€' + d.waarde.toFixed(2) + '</strong></td></tr>';
  });
  html += '</table>';

  document.getElementById('content').innerHTML = html;
  wire('backBtn', goBack);
  wireVoorraadTabs();
  wire('svCsvLocatieBtn', function () {
    const rijen = Object.keys(data.perLocatie).sort((a, b) => data.perLocatie[b].waarde - data.perLocatie[a].waarde).map(loc => {
      const d = data.perLocatie[loc];
      return [loc, d.aantalArtikelen, d.aantalStuks, d.waarde.toFixed(2)];
    });
    exporteerAlsCsv('voorraadwaarde-per-locatie.csv', [t('colLocation'), t('colNumProducts'), t('colTotalUnits'), t('colValue')], rijen);
  });
  wire('svCsvCategorieBtn', function () {
    const rijen = Object.keys(data.perCategorie).sort((a, b) => data.perCategorie[b].waarde - data.perCategorie[a].waarde).map(cat => {
      const d = data.perCategorie[cat];
      return [cat, d.aantalArtikelen, d.aantalStuks, d.waarde.toFixed(2)];
    });
    exporteerAlsCsv('voorraadwaarde-per-categorie.csv', [t('colCategory'), t('colNumProducts'), t('colTotalUnits'), t('colValue')], rijen);
  });
}

// =================================================================
// ACTIECENTRUM - alles wat aandacht vraagt op een pagina
// =================================================================
function showActiecentrum() {
  setRoute('actiecentrum');
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  StocuroRun.withSuccessHandler(renderActiecentrum).getActiecentrumData();
}

// Het Actiecentrum toonde voorheen vijf
// eigen tabellen (verlopen/spoedgebruik/leeg/laag/orders) die exact
// dezelfde data nogmaals opbouwden als Vervaldatum Focus, Min/Max Advies
// en Open Orders al deden -- twee plekken die bijgehouden moesten worden
// voor dezelfde vraag. Nu een "cockpit": alleen de telling per categorie
// als klikbare tegel, die doorlinkt naar het scherm waar de bijbehorende
// lijst en acties al staan. getActiecentrumData() blijft ongewijzigd
// (levert nog steeds de volledige lijsten), hier wordt alleen nog de
// lengte gebruikt -- dat is met opzet zo gelaten (geen backend-wijziging
// nodig, en de lijsten zijn zo klein dat dit niet zwaar is).
const ACTIECENTRUM_TEGELS = [
  ['verlopen', 'acVerlopen', '#b91c1c', showVervalFocus],
  ['spoed', 'acUrgent', '#b91c1c', showVervalFocus],
  ['leeg', 'acEmpty', '#b91c1c', showMinMaxAdvies],
  ['laag', 'acLow', '#a16207', showMinMaxAdvies],
  ['orders', 'acOpenOrders', '#667eea', showOpenOrders],
];

function renderActiecentrum(data) {
  if (data.error) {
    document.getElementById('content').innerHTML = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('errorLabel') + ': ' + data.error + '</h2>';
    wire('backBtn', goBack);
    return;
  }

  let html = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('actionCenter') + '</h2>';
  html += '<p class="form-hint">' + t('acCockpitHint') + '</p>';

  html += '<div class="value-tiles">';
  ACTIECENTRUM_TEGELS.forEach(function (tegel) {
    const aantal = data[tegel[0]].length;
    html += '<div class="value-tile value-tile-clickable" data-ac-tegel="' + tegel[0] + '">'
      + '<div class="value-label">' + t(tegel[1]) + '</div>'
      + '<div class="value-amount" style="color:' + tegel[2] + ';">' + aantal + '</div>'
      + '</div>';
  });
  html += '</div>';

  const totaal = ACTIECENTRUM_TEGELS.reduce(function (som, tegel) { return som + data[tegel[0]].length; }, 0);
  if (totaal === 0) {
    html += '<p class="empty">' + t('acNothing') + '</p>';
  }

  document.getElementById('content').innerHTML = html;
  wire('backBtn', goBack);
  document.querySelectorAll('[data-ac-tegel]').forEach(function (el) {
    const id = el.getAttribute('data-ac-tegel');
    el.addEventListener('click', function () {
      const tegel = ACTIECENTRUM_TEGELS.find(function (tg) { return tg[0] === id; });
      if (tegel) tegel[3]();
    });
  });
}

// =================================================================
// VERVALDATUM FOCUS - alleen wat spannend wordt, met euro-impact
// =================================================================
let vervalFocusData = null;
let vervalFocusFilter = 'alles';

function showVervalFocus() {
  setRoute('vervalfocus');
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  StocuroRun.withSuccessHandler(renderVervalFocus).getVervaldatumFocus();
}

function renderVervalFocus(data) {
  if (data.error) {
    document.getElementById('content').innerHTML = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('errorLabel') + ': ' + data.error + '</h2>';
    wire('backBtn', goBack);
    return;
  }
  vervalFocusData = data;
  vervalFocusFilter = 'alles';

  let html = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('expiryFocus') + '</h2>';
  html += vervalTabsHtml('vervalfocus');
  html += '<p class="form-hint">' + t('vfHint') + '</p>';

  html += '<div class="value-tiles">';
  html += '<div class="value-tile"><div class="value-label">' + t('vfExpired') + '</div><div class="value-amount" style="color:#b91c1c;">€' + data.tiles.verlopen.toFixed(2) + '</div><div class="value-sub">' + data.tiles.aantalVerlopen + ' ' + t('vfLots') + '</div></div>';
  html += '<div class="value-tile"><div class="value-label">' + t('vfExpiresLt3') + '</div><div class="value-amount" style="color:#b91c1c;">€' + data.tiles.binnen3.toFixed(2) + '</div></div>';
  html += '<div class="value-tile"><div class="value-label">' + t('vfExpiresLt6') + '</div><div class="value-amount" style="color:#a16207;">€' + data.tiles.binnen6.toFixed(2) + '</div></div>';
  html += '<div class="value-tile"><div class="value-label">' + t('vfExpiresLt12') + '</div><div class="value-amount">€' + data.tiles.binnen12.toFixed(2) + '</div></div>';
  html += '</div>';

  html += '<div>';
  html += '<button class="filter-btn" data-f="alles">' + t('vfFilterAll') + '</button>';
  html += '<button class="filter-btn" data-f="verlopen">' + t('vfFilterExpired') + '</button>';
  html += '<button class="filter-btn" data-f="3">' + t('vfFilterLt3') + '</button>';
  html += '<button class="filter-btn" data-f="6">' + t('vfFilterLt6') + '</button>';
  html += '</div>';
  html += '<div id="vfTable"></div>';

  document.getElementById('content').innerHTML = html;
  wire('backBtn', goBack);
  document.querySelectorAll('.filter-btn').forEach(el => {
    el.addEventListener('click', function() {
      vervalFocusFilter = this.getAttribute('data-f');
      renderVervalFocusTable();
    });
  });
  wireVervalTabs();
  renderVervalFocusTable();
}

function renderVervalFocusTable() {
  document.querySelectorAll('.filter-btn').forEach(el => {
    el.className = 'filter-btn' + (el.getAttribute('data-f') === vervalFocusFilter ? ' active' : '');
  });

  const items = vervalFocusData.items.filter(item => {
    if (vervalFocusFilter === 'verlopen') return item.daysLeft < 0;
    if (vervalFocusFilter === '3') return item.daysLeft >= 0 && item.maanden < 3;
    if (vervalFocusFilter === '6') return item.daysLeft >= 0 && item.maanden < 6;
    return true;
  });

  let html = '';
  if (items.length === 0) {
    html = '<p class="empty">' + t('vfNoneSelected') + '</p>';
  } else {
    let totaalWaarde = 0;
    items.forEach(item => { totaalWaarde += item.waarde; });
    html += '<table class="naam-boven"><tr><th>' + t('colProduct') + '</th><th>' + t('colLot') + '</th><th>' + t('colLocation') + '</th><th>' + t('colUnits') + '</th><th>' + t('colExpiryDate') + '</th><th>' + t('colMonths') + '</th><th>' + t('colValue') + '</th><th>' + t('colStatus') + '</th></tr>';
    items.forEach(item => {
      html += '<tr class="' + statusRowClass(item.status) + '"><td><a class="product-link" data-ean="' + item.ean + '">' + escapeHtml(item.product) + '</a></td><td>' + item.lot + '</td><td>' + escapeHtml(item.locatie) + '</td><td>' + item.huidig + '</td><td>' + item.vervaldatum + '</td><td><strong>' + item.maanden + '</strong></td><td>€' + item.waarde.toFixed(2) + '</td><td>' + statusBadgeHtml(item.status) + '</td></tr>';
    });
    html += '<tr><td colspan="6"><strong>' + tf('vfTotal', { n: items.length }) + '</strong></td><td><strong>€' + totaalWaarde.toFixed(2) + '</strong></td><td></td></tr>';
    html += '</table>';
  }

  document.getElementById('vfTable').innerHTML = html;
  document.querySelectorAll('#vfTable .product-link').forEach(el => {
    el.addEventListener('click', function() {
      showProductDetail(this.getAttribute('data-ean'));
    });
  });
}

// =================================================================
// CATEGORIEEN - samenvatting per categorie met doorklik
// =================================================================
let catOverzichtData = null;

function showCategorien() {
  setRoute('categorien');
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  StocuroRun.withSuccessHandler(renderCategorien).getCategorieOverzicht();
}

function renderCategorien(data) {
  if (data.error) {
    document.getElementById('content').innerHTML = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('errorLabel') + ': ' + data.error + '</h2>';
    wire('backBtn', goBack);
    return;
  }
  catOverzichtData = data;

  let html = '<h2>' + t('categories') + '</h2>';
  html += productTabsHtml('categorien');
  html += '<table><tr><th>' + t('colCategory') + '</th><th>' + t('colProducts') + '</th><th>' + t('colUnits') + '</th><th>' + t('colValue') + '</th><th>' + t('colBelowMin') + '</th><th>' + t('colLotsUnder6mo') + '</th></tr>';

  let tArt = 0, tStuks = 0, tWaarde = 0, tOnder = 0, tLoten = 0;
  Object.keys(data.summary).sort((a, b) => data.summary[b].waarde - data.summary[a].waarde).forEach(cat => {
    const d = data.summary[cat];
    tArt += d.aantalArtikelen; tStuks += d.stuks; tWaarde += d.waarde; tOnder += d.onderMin; tLoten += d.loten6;
    const onderHtml = d.onderMin > 0 ? statusBadgeHtml('LAAG') + ' ' + d.onderMin : '0';
    // Dit getal moet klikbaar zijn naar
    // precies de producten met een lot < 6 maanden -- alleen als er
    // daadwerkelijk iets is om naar door te klikken.
    const lotenHtml = d.loten6 > 0
      ? '<a class="cat-loten6-link" data-cat="' + escapeHtml(cat) + '">' + statusBadgeHtml('MONITOREN') + ' ' + d.loten6 + '</a>'
      : '0';
    html += '<tr><td><a class="cat-link" data-cat="' + escapeHtml(cat) + '"><strong>' + escapeHtml(cat) + '</strong></a></td><td>' + d.aantalArtikelen + '</td><td>' + d.stuks + '</td><td>€' + d.waarde.toFixed(2) + '</td><td>' + onderHtml + '</td><td>' + lotenHtml + '</td></tr>';
  });
  html += '<tr><td><strong>' + t('cgTotal') + '</strong></td><td><strong>' + tArt + '</strong></td><td><strong>' + tStuks + '</strong></td><td><strong>€' + tWaarde.toFixed(2) + '</strong></td><td><strong>' + tOnder + '</strong></td><td><strong>' + tLoten + '</strong></td></tr>';
  html += '</table>';
  html += '<p style="color:#999; font-size:13px;">' + t('cgClickHint') + '</p>';

  document.getElementById('content').innerHTML = html;
  wire('backBtn', goBack);
  document.querySelectorAll('.cat-link').forEach(el => {
    el.addEventListener('click', function() {
      showCategorieDetail(this.getAttribute('data-cat'));
    });
  });
  // Aparte klik-afhandeling voor de "Loten < 6mnd"-cel --
  // zelfde detailpagina, maar voorgefilterd op alleen die producten.
  document.querySelectorAll('.cat-loten6-link').forEach(el => {
    el.addEventListener('click', function() {
      showCategorieDetail(this.getAttribute('data-cat'), true);
    });
  });
  wireProductTabs();
}

function showCategorieDetail(cat, filterLoten6) {
  setRoute('categorie-detail', cat);
  let artikelen = (catOverzichtData && catOverzichtData.artikelen[cat]) || [];
  if (filterLoten6) artikelen = artikelen.filter(item => item.loten6 > 0);

  let html = '<button class="back-btn" id="backBtn">' + t('cgBackToCategories') + '</button><h2>📁 ' + escapeHtml(cat) + '</h2>';
  if (filterLoten6) html += '<p class="form-hint">' + t('cgLoten6FilterHint') + '</p>';
  if (artikelen.length === 0) {
    html += '<p class="empty">' + t(filterLoten6 ? 'cgNoneLoten6' : 'cgNoneInCategory') + '</p>';
  } else {
    html += '<table class="naam-boven"><tr><th>' + t('colProduct') + '</th><th>' + t('colManufacturer') + '</th><th>' + t('colUnits') + '</th><th>' + t('colStatus') + '</th><th>' + t('colOrder') + '</th><th>' + t('colLotsUnder6mo') + '</th></tr>';
    artikelen.forEach(item => {
      const statusHtml = item.onderMin ? statusBadgeHtml('LAAG') : (item.stuks === 0 ? statusBadgeHtml('LEEG') : statusBadgeHtml('OK'));
      const lotenCelHtml = item.loten6 > 0 ? statusBadgeHtml('MONITOREN') + ' ' + item.loten6 : '0';
      html += '<tr><td><a class="product-link" data-ean="' + item.ean + '">' + escapeHtml(item.naam) + '</a></td><td>' + escapeHtml(item.producent) + '</td><td>' + item.stuks + '</td><td>' + statusHtml + '</td><td>' + statusBadgeHtml(item.orderStatus || '-') + '</td><td>' + lotenCelHtml + '</td></tr>';
    });
    html += '</table>';
  }

  document.getElementById('content').innerHTML = html;
  document.getElementById('backBtn').addEventListener('click', goBack);
  document.querySelectorAll('.product-link').forEach(el => {
    el.addEventListener('click', function() {
      showProductDetail(this.getAttribute('data-ean'));
    });
  });
}

// =================================================================
// OPEN ORDERS - hangende bestellingen volgen (reguliere orders +
// Eenmalige/patiëntgebonden bestellingen: die laatste stonden nergens
// in een overzicht met statusbeheer, alleen in
// een platte, alleen-lezen lijst binnen het aanvraagformulier zelf).
// =================================================================
const EENMALIGE_BESTELLING_STATUSSEN = ['Aangevraagd', 'Besteld', 'Ontvangen', 'Gebruikt', 'Retourneren', 'Op voorraad'];

// showOpenOrders() is hierboven al herzien tot een dunne alias naar
// ShowBestellingen() -- zie de toelichting bij
// showBestellers() hierboven. renderOpenOrders() is daarmee vervallen.

// -----------------------------------------------------------------
// Order detail/bewerking : klikbaar
// vanuit Open Orders, Actiecentrum en Overzicht (de orderstatus-badge).
// Zelfde "hele rij opnieuw versturen"-conventie als de eenmalige-
// bestelling-editpagina hieronder.
// -----------------------------------------------------------------
function showOrderDetail(id) {
  setRoute('order-detail', id);
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  StocuroRun.withSuccessHandler(function (data) {
    StocuroRun.withSuccessHandler(function (gebruikers) {
      renderOrderDetail(data, gebruikers);
    }).getGebruikersNamen();
  }).getOrderDetail(id);
}

// Aparte ingang vanuit plekken die alleen een EAN kennen
// (bijv. de orderstatus-badge op Overzicht) -- zoekt zelf de bijbehorende
// open order op (api/order_detail.php?ean=...) en toont dan hetzelfde
// detailscherm. Geen aparte route nodig: eenmaal gevonden is het gewoon
// dezelfde weergave/edit-flow als showOrderDetail(id).
function showOrderDetailVoorEan(ean) {
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  StocuroRun.withSuccessHandler(function (data) {
    if (data.error) {
      alert(data.error);
      showOverzicht();
      return;
    }
    StocuroRun.withSuccessHandler(function (gebruikers) {
      setRoute('order-detail', data.id);
      renderOrderDetail(data, gebruikers);
    }).getGebruikersNamen();
  }).getOrderDetailVoorEan(ean);
}

// Gedeelde helper voor de "Besteld
// door"-dropdowns (order-detail hieronder, eenmalige-bestelling-bewerken
// verderop) -- bouwt <option>s uit de gebruikerslijst
// (getGebruikersNamen(), alleen actieve accounts) en voegt de HUIDIGE
// waarde als extra optie toe wanneer die niet in de lijst voorkomt (bijv.
// een inmiddels gedeactiveerd account, of een oudere vrije-tekst-waarde
// van vóór deze wijziging) -- zo verdwijnt een bestaande waarde niet
// stilzwijgend uit beeld zodra je het bewerkscherm opent.
function bestellerOptiesHtml(gebruikers, huidig) {
  let matchGevonden = false;
  let html = '<option value="">-</option>';
  (gebruikers || []).forEach(function (g) {
    if (g.naam === huidig) matchGevonden = true;
    html += '<option value="' + escapeAttr(g.naam) + '"' + (g.naam === huidig ? ' selected' : '') + '>' + escapeHtml(g.naam) + '</option>';
  });
  if (huidig && !matchGevonden) {
    html += '<option value="' + escapeAttr(huidig) + '" selected>' + escapeHtml(huidig) + '</option>';
  }
  return html;
}

function renderOrderDetail(data, gebruikers) {
  if (data.error) {
    document.getElementById('content').innerHTML = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('errorLabel') + ': ' + data.error + '</h2>';
    wire('backBtn', goBack);
    return;
  }

  let html = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('odDetailTitle') + '</h2>';
  html += '<div id="formError" class="login-error" style="display:none;"></div>';

  html += '<div class="edit-grid">';
  html += '<div class="form-group"><label>' + t('colOrderedOn') + '</label><input type="text" value="' + escapeAttr(data.datum) + '" readonly></div>';
  html += '<div class="form-group"><label>' + t('colProduct') + '</label><input type="text" value="' + escapeAttr(data.naam) + '" readonly></div>';
  html += '<div class="form-group"><label>' + t('colOrdered') + '</label><input type="number" id="odBesteld" min="0" value="' + data.besteld + '"></div>';
  html += '<div class="form-group"><label>' + t('colReceived') + '</label><input type="number" id="odOntvangen" min="0" value="' + data.ontvangen + '"></div>';
  // Dropdown van bekende gebruikers
  // i.p.v. vrije tekst -- bij het plaatsen zelf is besteller altijd
  // automatisch de ingelogde gebruiker (zie api/bestelling.php), dit veld
  // is voor een beheerder om dat achteraf te corrigeren/toe te wijzen.
  html += '<div class="form-group"><label>' + t('colOrderedBy') + '</label><select id="odBesteller">' + bestellerOptiesHtml(gebruikers, data.besteller || '') + '</select></div>';
  html += '<div class="form-group"><label>' + t('colChannel') + '</label><input type="text" id="odKanaal" value="' + escapeAttr(data.kanaal || '') + '"></div>';
  // : duidelijk Handmatig/Automatisch tonen, afgeleid
  // van het kanaal (zie includes/orders.php::bestelMethode()) -- alleen-
  // lezen, want dit volgt uit HOE de order is geplaatst, niet iets om hier
  // los van te wijzigen (pas het kanaalveld hierboven aan als dat nodig is).
  html += '<div class="form-group"><label>' + t('colOrderType') + '</label><input type="text" value="' + escapeAttr(data.besteltype ? orderTypeLabel(data.besteltype) : '-') + '" readonly></div>';
  // Eerst/laatst ontvangen op tonen --
  // stond al in getOrderDetail()'s response maar werd hier nooit gerenderd.
  // Alleen tonen als er al minstens één ontvangst is geweest, anders is er
  // niks zinnigs te tonen behalve "nog niet ontvangen".
  html += '<div class="form-group"><label>' + t('odFirstReceivedOn') + '</label><input type="text" value="' + escapeAttr(data.eerstOntvangenOp || t('odNotYetReceived')) + '" readonly></div>';
  html += '<div class="form-group"><label>' + t('odLastReceivedOn') + '</label><input type="text" value="' + escapeAttr(data.laatstOntvangenOp || t('odNotYetReceived')) + '" readonly></div>';
  html += '</div>';
  html += '<div class="form-group"><label>' + t('colNote') + '</label><textarea id="odOpmerking" rows="2">' + escapeHtml(data.opmerking || '') + '</textarea></div>';
  html += '<p class="form-hint">' + tf('odStatusHint', { status: statusDisplayLabel(data.status) }) + '</p>';

  html += '<div class="edit-actions"><button class="edit-save" id="odSave">' + t('save') + '</button><button class="edit-cancel" id="odProduct">' + t('odViewProduct') + '</button>'
    + '<button class="edit-cancel" id="odVerwijder" style="margin-left:auto;color:#b91c1c;border-color:#b91c1c;">🗑 ' + t('odVerwijderen') + '</button></div>';

  // : "alle transacties rondom deze order" terugzien op
  // de detailpagina, zie includes/orders.php::getOrderDetail()/
  // getTransactiesRondOrder() voor hoe dit venster (besteld_op t/m laatst
  // ontvangen, of tot nu als nog niet ontvangen) is bepaald. Zelfde
  // kolomopzet als de transactiehistorie op de productpagina
  // (renderProductDetail()).
  html += '<div class="section-title">' + t('odTransactionsTitle') + '</div>';
  html += '<p class="form-hint">' + t('odTransactionsHint') + '</p>';
  if (data.transacties && data.transacties.length > 0) {
    html += '<table><tr><th>' + t('colDate') + '</th><th>' + t('colType') + '</th><th>' + t('colQuantity') + '</th><th>' + t('colLocation') + '</th><th>' + t('colSpecialist') + '</th><th>' + t('colScannedBy') + '</th><th>' + t('colNote') + '</th></tr>';
    data.transacties.forEach(function (item, idx) {
      // Ontvangst-transacties clusteren: een Ontvangst-scan die
      // meerdere lots in één actie boekte, stond hier voorheen als evenveel
      // losse rijen -- includes/orders.php::getTransactiesRondOrderGeclusterd()
      // groepeert die nu tot één samengevatte rij (geclusterd:true) met de
      // som van de hoeveelheid en een "bekijk lots"-uitklapper eronder,
      // zelfde regels-array-idee als de Recente Transacties-batches
      // (renderRecenteTransactieRow() hierboven). Ongeclusterde rijen
      // (elk ander transactietype, of een oudere Ontvangst zonder
      // batch_id) tonen gewoon als vanouds één rij.
      if (item.geclusterd && item.regels.length > 1) {
        html += '<tr><td>' + item.timestamp.substring(0, 16) + '</td><td>' + transactieTypeLabel(item.type) + '</td><td>' + item.hoeveelheid + '</td><td>' + escapeHtml(item.locatie) + '</td><td>' + (item.specialist || '-') + '</td><td>' + escapeHtml(item.gescandDoor || '-') + '</td>'
          + '<td><button type="button" class="action-btn od-lots-toggle" data-idx="' + idx + '">' + tf('odBekijkLots', { n: item.regels.length }) + '</button></td></tr>';
        html += '<tr id="odLots' + idx + '" class="batch-lines-row" style="display:none;"><td colspan="7">'
          + '<table class="batch-regels"><tr><th>' + t('colLot') + '</th><th>' + t('colExpiryDate') + '</th><th>' + t('colQuantity') + '</th></tr>'
          + item.regels.map(function (r) {
            return '<tr><td>' + escapeHtml(r.lot || '-') + '</td><td>' + escapeHtml(r.vervaldatum ? String(r.vervaldatum).substring(0, 10) : '-') + '</td><td>' + r.hoeveelheid + '</td></tr>';
          }).join('')
          + '</table></td></tr>';
        return;
      }
      html += '<tr><td>' + item.timestamp.substring(0, 16) + '</td><td>' + transactieTypeLabel(item.type) + '</td><td>' + item.hoeveelheid + '</td><td>' + escapeHtml(item.locatie) + '</td><td>' + (item.specialist || '-') + '</td><td>' + escapeHtml(item.gescandDoor || '-') + '</td><td>' + (item.opmerking ? escapeHtml(item.opmerking.substring(0, 30)) + '...' : '-') + '</td></tr>';
    });
    html += '</table>';
  } else {
    html += '<p class="empty">' + t('odNoTransactions') + '</p>';
  }

  document.getElementById('content').innerHTML = html;
  wire('backBtn', goBack);
  document.getElementById('odProduct').addEventListener('click', function () { showProductDetail(data.ean); });
  document.querySelectorAll('.od-lots-toggle').forEach(function (btn) {
    btn.addEventListener('click', function () {
      const row = document.getElementById('odLots' + this.getAttribute('data-idx'));
      if (row) row.style.display = row.style.display === 'none' ? '' : 'none';
    });
  });

  document.getElementById('odVerwijder').addEventListener('click', function () { toonOrderVerwijderDialoog(data); });

  document.getElementById('odSave').addEventListener('click', function () {
    const errorEl = document.getElementById('formError');
    errorEl.style.display = 'none';

    apiPost('api/order_detail.php', {
      actie: 'bewerken', id: data.id,
      besteld: document.getElementById('odBesteld').value,
      ontvangen: document.getElementById('odOntvangen').value,
      besteller: document.getElementById('odBesteller').value,
      kanaal: document.getElementById('odKanaal').value,
      opmerking: document.getElementById('odOpmerking').value,
    }, function () { showOrderDetail(data.id); }, function (err) {
      errorEl.textContent = err.error || t('somethingWrong');
      errorEl.style.display = 'block';
    });
  });
}

// Order verwijderen (fout / niet leverbaar / anders) -- zie
// includes/orders.php::verwijderOrder(). Op het scanaccount vraagt de server
// daarna nog om de personeelspas (apiPost() toont die dialoog vanzelf).
function toonOrderVerwijderDialoog(data) {
  const oud = document.getElementById('orderVerwijderModal');
  if (oud) oud.remove();
  const u = window.CURRENT_USER || {};
  const magProductStatus = heeftScherm('product-search') && !(u.is_scanaccount == 1);
  const m = document.createElement('div');
  m.id = 'orderVerwijderModal';
  m.className = 'modal show';
  let html = '<div class="modal-content"><h3 style="margin-top:0;">🗑 ' + t('odVerwijderTitel') + '</h3>'
    + '<p><strong>' + escapeHtml(data.naam || '') + '</strong> -- ' + escapeHtml(String(data.besteld)) + ' ' + t('colOrdered').toLowerCase() + ', ' + escapeHtml(data.datum || '') + '</p>';
  if (Number(data.ontvangen) > 0) html += '<p class="form-hint">' + tf('odVerwijderOntvangenHint', { n: data.ontvangen }) + '</p>';
  html += '<div class="form-group"><label>' + t('odVerwijderReden') + '</label>'
    + keuzeknoppenHtml('odVerwijderReden', [t('odRedenFout'), t('odRedenNietLeverbaar'), t('odRedenAnders')], '') + '</div>';
  if (magProductStatus) {
    html += '<div class="form-group" id="odProductStatusWrap" style="display:none;"><label style="font-weight:normal;"><input type="checkbox" id="odProductNietLeverbaar"> '
      + t('odVerwijderProductNietLeverbaar') + '</label></div>';
  }
  html += '<div class="form-group"><label>' + t('odVerwijderToelichting') + '</label><textarea id="odVerwijderToelichting" rows="2"></textarea></div>'
    + '<div id="odVerwijderFout" class="login-error" style="display:none;"></div>'
    + '<div class="edit-actions"><button type="button" class="action-btn" id="odVerwijderAnnuleer">' + t('cancel') + '</button> '
    + '<button type="button" class="edit-save" id="odVerwijderOk" style="background:#b91c1c;">' + t('odVerwijderBevestig') + '</button></div></div>';
  m.innerHTML = html;
  document.body.appendChild(m);

  const redenSleutel = {};
  redenSleutel[t('odRedenFout')] = 'fout';
  redenSleutel[t('odRedenNietLeverbaar')] = 'niet_leverbaar';
  redenSleutel[t('odRedenAnders')] = 'anders';
  bindKeuzeknoppen('odVerwijderReden', function (gekozen) {
    const wrap = document.getElementById('odProductStatusWrap');
    if (wrap) wrap.style.display = redenSleutel[gekozen] === 'niet_leverbaar' ? '' : 'none';
  });
  document.getElementById('odVerwijderAnnuleer').addEventListener('click', function () { m.remove(); });
  document.getElementById('odVerwijderOk').addEventListener('click', function () {
    const foutEl = document.getElementById('odVerwijderFout');
    foutEl.style.display = 'none';
    const reden = redenSleutel[document.getElementById('odVerwijderReden').value] || '';
    if (!reden) { foutEl.textContent = t('odVerwijderReden') + '?'; foutEl.style.display = 'block'; return; }
    const productCheck = document.getElementById('odProductNietLeverbaar');
    const btn = this;
    btn.disabled = true;
    apiPost('api/order_detail.php', {
      actie: 'verwijderen', id: data.id, reden: reden,
      toelichting: document.getElementById('odVerwijderToelichting').value,
      product_niet_leverbaar: !!(productCheck && productCheck.checked && reden === 'niet_leverbaar'),
    }, function (res) {
      btn.disabled = false;
      if (!res || res.success !== true) {
        foutEl.textContent = (res && res.error) || t('somethingWrong');
        foutEl.style.display = 'block';
        return;
      }
      m.remove();
      alert(res.productStatusGezet ? t('odVerwijderdProductStatus') : t('odVerwijderd'));
      showBestellingen();
    }, function (err) {
      btn.disabled = false;
      foutEl.textContent = (err && err.error) || t('somethingWrong');
      foutEl.style.display = 'block';
    });
  });
}

// -----------------------------------------------------------------
// Eenmalige bestelling: detail- en editpagina, bereikbaar door in Open
// Orders (of de alleen-lezen lijst op het aanvraagformulier) op een
// Regel te klikken. : niet meer een status-select
// direct in het overzicht, maar eerst de volledige inhoud zien (ook de
// opmerkingen) en van daaruit de eigenschappen bewerken.
// -----------------------------------------------------------------
function showEenmaligeBestellingDetail(id) {
  setRoute('eenmalige-bestelling-detail', id);
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  StocuroRun.withSuccessHandler(renderEenmaligeBestellingDetail).getEenmaligeBestellingDetail(id);
}

// Dezelfde itemtabel (EAN/Lot/
// Vervaldatum/status per gescande regel) moet zowel op de detailpagina
// als op de bewerkpagina te zien zijn -- eerst stond dit alleen op
// Bewerken, en moest je daar altijd eerst naartoe klikken om te zien
// wat er al gescand was. Eén gedeelde bouwer i.p.v. tweemaal dezelfde
// HTML, zie renderEenmaligeBestellingDetail()/renderEenmaligeBestellingEdit().
const EB_ITEM_STATUS_BADGE = { ontvangen: 'neutraal', verbruikt: 'voldoende', retour: 'monitoren' };
const EB_ITEM_STATUS_LABEL = { ontvangen: 'ebStatusOntvangen', verbruikt: 'ebStatusVerbruikt', retour: 'ebStatusRetour' };
function eenmaligeBestellingItemsTabelHtml(items) {
  let html = '<div class="section-title">' + t('ebItemsTitle') + '</div>';
  if (items && items.length > 0) {
    html += '<table class="naam-boven"><tr><th>' + t('colProduct') + '</th><th>' + t('colEan') + '</th><th>' + t('colLot') + '</th><th>' + t('colExpiryDate') + '</th><th>' + t('colStatus') + '</th></tr>';
    html += items.map(function (item) {
      const naamHtml = item.onbekend
        ? '<span class="badge badge-monitoren">' + escapeHtml(t('ebItemOnbekend')) + '</span>'
        : escapeHtml(item.productnaam || '-');
      const statusKlasse = EB_ITEM_STATUS_BADGE[item.status] || 'neutraal';
      const statusLabel = t(EB_ITEM_STATUS_LABEL[item.status] || 'ebStatusOntvangen');
      const statusHtml = '<span class="badge badge-' + statusKlasse + '">' + escapeHtml(statusLabel) + '</span>';
      return '<tr' + (item.ean ? ' data-ean="' + escapeAttr(item.ean) + '"' : '') + '><td>' + naamHtml + '</td><td>' + escapeHtml(item.ean || '-') + '</td><td>' + escapeHtml(item.lot || '-') + '</td><td>' + escapeHtml(item.vervaldatum || '-') + '</td><td>' + statusHtml + '</td></tr>';
    }).join('');
    html += '</table>';
  } else {
    html += '<p class="form-hint">' + t('ebItemsEmpty') + '</p>';
  }
  return html;
}

function renderEenmaligeBestellingDetail(data) {
  if (data.error) {
    document.getElementById('content').innerHTML = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('errorLabel') + ': ' + data.error + '</h2>';
    // Terug moet naar het Eenmalige
    // Bestelling-overzicht (waar je vandaan komt), niet naar de
    // algemene Bestellingen-lijst.
    wire('backBtn', goBack);
    return;
  }

  let html = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button>';
  html += '<h1>' + t('ebDetailTitle') + '<button class="edit-btn" id="ebEditBtn">' + t('pdEdit') + '</button></h1>';
  if (data.aanvraagId) html += '<div class="bs-banner">🧾 ' + escapeHtml(t('eaHoortBij')) + ' <button type="button" class="action-btn" id="ebNaarAanvraag">' + t('eaOpen') + '</button></div>';

  html += '<div class="product-info">';
  html += '<div class="info-box"><div class="info-label">' + t('colDate') + '</div><div class="info-value">' + escapeHtml(data.tijdstempel) + '</div></div>';
  html += '<div class="info-box"><div class="info-label">' + t('colPatientNo') + '</div><div class="info-value">' + escapeHtml(data.patientnummer) + '</div></div>';
  html += '<div class="info-box"><div class="info-label">' + t('colDescription') + '</div><div class="info-value">' + escapeHtml(data.artikelomschrijving) + '</div></div>';
  // EAN/Lot/Vervaldatum NIET meer op
  // de detailpagina -- een eenmalige bestelling gaat bijna altijd om
  // meerdere verschillende producten tegelijk (de vrije-tekst
  // omschrijving hierboven dekt dat), dus een los EAN/lot/vervaldatum
  // (van slechts de EERSTE gescande regel, zie gs1VoorEenmaligeBestelling()
  // in includes/eenmalige_bestellingen.php) suggereert een precisie die
  // er voor deze aanvraag niet is. Het TOTAAL aantal (hoeveelheid)
  // hieronder blijft wel zinvol en dus zichtbaar.
  html += '<div class="info-box"><div class="info-label">' + t('colQuantity') + '</div><div class="info-value">' + data.hoeveelheid + '</div></div>';
  html += '<div class="info-box"><div class="info-label">' + t('colProcedure') + '</div><div class="info-value">' + escapeHtml(data.procedure || '-') + '</div></div>';
  html += '<div class="info-box"><div class="info-label">' + t('colSpecialist') + '</div><div class="info-value">' + escapeHtml(data.specialist || '-') + '</div></div>';
  html += '<div class="info-box"><div class="info-label">' + t('colOrderedBy') + '</div><div class="info-value">' + escapeHtml(data.besteller || '-') + '</div></div>';
  html += '<div class="info-box"><div class="info-label">' + t('colStatus') + '</div><div class="info-value">' + statusBadgeHtml(data.status) + '</div></div>';
  html += '</div>';

  // Direct de gescande items (EAN/
  // Lot/Vervaldatum/status) tonen op de detailpagina zelf -- voorheen
  // moest je daarvoor eerst op "Bewerken" klikken, terwijl je hier vaak
  // alleen komt om te kijken wat er al binnen is.
  html += eenmaligeBestellingItemsTabelHtml(data.items);

  html += '<div class="section-title">' + t('colNote') + '</div>';
  html += '<p>' + (data.opmerking ? escapeHtml(data.opmerking) : '<span class="empty">' + t('noneRecorded') + '</span>') + '</p>';

  // Mailto-knop: "Mail specialist" en
  // "Mail planning" waren twee identieke knoppen die alleen verschilden
  // in het vooraf ingevulde "aan"-adres -- samengevoegd tot één "Stuur
  // e-mail"-knop. Die vult het specialist-e-mailadres alvast in als dat
  // bekend is (zelfde als de oude "Mail specialist"-knop deed), maar de
  // ontvanger kan in de eigen mailclient net zo makkelijk worden
  // aangepast naar planning/logistiek -- vandaar geen twee aparte
  // knoppen meer nodig. Patiëntnummer staat nu WEL bewust in de
  // mailinhoud -- let op dat e-mail geen beveiligd
  // kanaal is voor persoonsgegevens.
  html += '<div class="edit-actions">'
    + '<button class="action-btn" id="ebMailSend">' + t('ebMailSend') + '</button>'
    + '</div>';
  if (!data.specialist) {
    html += '<p class="form-hint">' + t('ebMailNoSpecialist') + '</p>';
  } else if (!data.specialistEmail) {
    html += '<p class="form-hint">' + tf('ebMailNoEmail', { naam: data.specialist }) + '</p>';
  }

  document.getElementById('content').innerHTML = html;
  wire('backBtn', goBack);
  document.getElementById('ebEditBtn').addEventListener('click', function () { showEenmaligeBestellingEdit(data); });
  wire('ebNaarAanvraag', function () { showEenmaligeAanvraag(data.aanvraagId); });

  document.getElementById('ebMailSend').addEventListener('click', function () {
    window.location.href = eenmaligeBestellingMailtoUrl(data, data.specialistEmail || '');
  });
}

/**
 * Bouwt een mailto:-link met onderwerp + inhoud van een eenmalige
 * bestelling, voor de "Stuur e-mail"-knop. Bevat bewust ook het
 * patiëntnummer -- eerder weggelaten vanwege het persoonsgegeven-
 * karakter, maar de ontvanger (specialist/planning) heeft dit nodig.
 */
function eenmaligeBestellingMailtoUrl(data, aan) {
  const onderwerp = tf('ebMailSubject', { id: data.id, omschrijving: data.artikelomschrijving, status: statusDisplayLabel(data.status) });
  const regels = [
    tf('ebMailLineOrder', { id: data.id }),
    tf('ebMailLinePatient', { patientnummer: data.patientnummer || '-' }),
    tf('ebMailLineDescription', { omschrijving: data.artikelomschrijving }),
    // Geen EAN meer in de mail, zelfde reden als op de
    // detailpagina (meestal meerdere verschillende producten).
    tf('ebMailLineQuantity', { n: data.hoeveelheid }),
    tf('ebMailLineProcedure', { procedure: data.procedure || '-' }),
    tf('ebMailLineStatus', { status: statusDisplayLabel(data.status) }),
    tf('ebMailLineOrderedBy', { naam: data.besteller || '-' }),
  ];
  const inhoud = regels.join('\n');
  // 'aan' bewust NIET door encodeURIComponent (die zet '@' om naar
  // '%40'; niet elke mail-client decodeert het "to"-deel van een
  // mailto-link, alleen de query-parameters erna) -- een e-mailadres
  // bevat geen tekens die in een mailto-URI geëscaped moeten worden.
  return 'mailto:' + (aan || '') + '?subject=' + encodeURIComponent(onderwerp) + '&body=' + encodeURIComponent(inhoud);
}

function showEenmaligeBestellingEdit(data) {
  setRoute('eenmalige-bestelling-edit', data.id);
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  StocuroRun.withSuccessHandler(function (specialisten) {
    StocuroRun.withSuccessHandler(function (procedures) {
      StocuroRun.withSuccessHandler(function (gebruikers) {
        renderEenmaligeBestellingEdit(data, specialisten, procedures, gebruikers);
      }).getGebruikersNamen();
    }).getProcedureTypen();
  }).getSpecialisten();
}

function renderEenmaligeBestellingEdit(data, specialisten, procedures, gebruikers) {
  function optiesMetSelectie(items, huidig) {
    return items.filter(function (x) { return x.actief == 1 || x.naam === huidig; }).map(function (x) {
      return '<option value="' + escapeAttr(x.naam) + '"' + (x.naam === huidig ? ' selected' : '') + '>' + escapeHtml(x.naam) + '</option>';
    }).join('');
  }

  let html = '<button class="back-btn" id="cancelEditBtn">' + t('cancel') + '</button>';
  html += '<h2>' + t('ebEditTitle') + '</h2>';
  html += '<div id="formError" class="login-error" style="display:none;"></div>';

  // (tweede feedbackronde -- de eerdere
  // afspraak hierover was nog niet zichtbaar doorgevoerd): elke gescande
  // GS1-regel wordt voortaan een eigen itemrij (EAN/product/lot/
  // vervaldatum) i.p.v. samengevoegd tot één vlakke rij, want een
  // eenmalige bestelling kan uit meerdere VERSCHILLENDE producten bestaan
  // (bijv. meerdere stentmaten). De tabel hieronder toont wat er tot nu
  // toe al gescand/opgeslagen is (readonly, alleen-lezen); de textarea
  // erboven is voor NIEUWE regels -- die worden pas bij "Opslaan"
  // toegevoegd. Onbekende EAN's blokkeren het opslaan totdat er een
  // omschrijving is ingevuld (zelfde twee-fase-patroon als bij
  // Ontvangst/Verbruik/Verplaatsing, zie toonOnbekendeBarcodesPaneel()).
  html += '<div class="form-group"><label>' + t('oeGs1Scan') + '</label><textarea id="ebeGs1" rows="6" placeholder="' + escapeAttr(t('oeGs1Placeholder')) + '"></textarea><div id="ebeGs1Hint" class="gs1-hint" style="display:none;"></div><p class="form-hint">' + t('oeGs1Hint') + '</p></div>';
  html += '<div id="onbekendPaneel"></div>';

  // De itemtabel toont ook wat er
  // MET elk item is gebeurd nadat het is ontvangen -- gewoon verder
  // gescand via Materiaal Verbruik of Verplaatsing+Retouren zet dit
  // automatisch op 'verbruikt'/'retour', zie
  // koppelScanAanEenmaligeBestellingItems() in includes/transacties.php.
  // Gedeelde opbouw met de detailpagina, zie eenmaligeBestellingItemsTabelHtml()
  // hierboven bij renderEenmaligeBestellingDetail().
  html += eenmaligeBestellingItemsTabelHtml(data.items);

  html += '<div class="edit-grid">';
  html += '<div class="form-group"><label>' + t('colPatientNo') + '</label><input type="text" id="ebePatient" value="' + escapeAttr(data.patientnummer) + '"></div>';
  html += '<div class="form-group"><label>' + t('colDescription') + '</label><input type="text" id="ebeOmschrijving" value="' + escapeAttr(data.artikelomschrijving) + '"></div>';
  html += '<div class="form-group"><label>' + t('colProcedure') + '</label><select id="ebeProcedure"><option value="">' + t('oeSelectProcedure') + '</option>' + optiesMetSelectie(procedures, data.procedure) + '</select></div>';
  html += '<div class="form-group"><label>' + t('colSpecialist') + '</label><select id="ebeSpecialist"><option value="">' + t('oeSelectSpecialist') + '</option>' + specialistOptionsHtml((specialisten || []).filter(function (x) { return x.type === 'specialist' || x.naam === data.specialist; }), data.specialist) + '</select></div>';
  // Dropdown i.p.v. vrije tekst -- zie
  // bestellerOptiesHtml() hierboven.
  html += '<div class="form-group"><label>' + t('colOrderedBy') + '</label><select id="ebeBesteller">' + bestellerOptiesHtml(gebruikers, data.besteller || '') + '</select></div>';
  html += '<div class="form-group"><label>' + t('colStatus') + '</label><select id="ebeStatus">' + EENMALIGE_BESTELLING_STATUSSEN.map(function (s) {
    var labelKey = STATUS_BADGE_LABEL_KEYS[s.toUpperCase()];
    return '<option value="' + s + '"' + (s === data.status ? ' selected' : '') + '>' + escapeHtml(labelKey ? t(labelKey) : s) + '</option>';
  }).join('') + '</select></div>';
  html += '</div>';
  html += '<div class="form-group"><label>' + t('colNote') + '</label><textarea id="ebeOpmerking" rows="2">' + escapeHtml(data.opmerking || '') + '</textarea></div>';

  html += '<div class="edit-actions"><button class="edit-save" id="ebeSave">' + t('save') + '</button><button class="edit-cancel" id="cancelEditBtn2">' + t('cancel') + '</button></div>';

  // Producten van de leverancier kiezen uit een procedurecatalogus (v1.1.10),
  // bijv. een oude bestelling met alleen "Gore" omzetten naar de echte producten.
  const catalogi = (procedures || []).filter(function (p) { return p.actief == 1 && (p.catalogus || []).length; });
  const kanVervangen = !data.aanvraagId && !(data.items || []).length && ['Aangevraagd', 'Besteld'].indexOf(data.status) !== -1;
  if (catalogi.length) {
    // Voorkeur: de procedure van de bestelling, anders een merk/fabrikant dat in de omschrijving staat.
    const oms = String(data.artikelomschrijving || '').toLowerCase();
    let voorkeur = catalogi.find(function (p) { return p.naam === data.procedure; });
    if (!voorkeur) voorkeur = catalogi.find(function (p) {
      return p.catalogus.some(function (m) { return oms.indexOf(m.toLowerCase()) !== -1; }) || oms.indexOf(p.naam.replace(/^evar\s*/i, '').toLowerCase()) !== -1;
    });
    voorkeur = voorkeur || catalogi[0];
    html += '<div class="edit-section-box ebe-catalogus"><div class="section-title">' + t('ebeCatTitel') + '</div><p class="form-hint">' + t('ebeCatUitleg') + '</p>'
      + '<div class="form-group"><label>' + t('ebeCatKies') + '</label><select id="ebeCatProcedure">' + catalogi.map(function (p) {
        return '<option value="' + escapeAttr(p.naam) + '"' + (p === voorkeur ? ' selected' : '') + '>' + escapeHtml(p.naam + ' (' + p.catalogus.join(', ') + ')') + '</option>';
      }).join('') + '</select></div><div id="ebeCatKiezer"></div><div id="ebeCatSamenvatting"></div>'
      + (kanVervangen ? '<label class="inline-check ebe-vervang"><input type="checkbox" id="ebeCatVervang" checked> ' + escapeHtml(tf('ebeCatVervang', { oms: data.artikelomschrijving })) + '</label>' : '')
      + '<div id="ebeCatFout" class="login-error" style="display:none;"></div>'
      + '<div class="edit-actions"><button type="button" class="edit-save" id="ebeCatToevoegen" disabled>' + t('ebeCatToevoegen') + '</button></div></div>';
  }

  document.getElementById('content').innerHTML = html;
  document.getElementById('cancelEditBtn').addEventListener('click', function () { showEenmaligeBestellingDetail(data.id); });
  document.getElementById('cancelEditBtn2').addEventListener('click', function () { showEenmaligeBestellingDetail(data.id); });
  initGs1ScanHint('ebeGs1', 'ebeGs1Hint');

  // Catalogus-blok (v1.1.10)
  if (document.getElementById('ebeCatProcedure')) {
    let catKeuze = {}, catProducten = [];
    const toevoegKnop = document.getElementById('ebeCatToevoegen');
    function catSamenvatting() {
      const gekozen = catProducten.filter(function (p) { return catKeuze[p.ean] > 0; });
      toevoegKnop.disabled = !gekozen.length;
      const stuks = gekozen.reduce(function (a, p) { return a + catKeuze[p.ean]; }, 0);
      document.getElementById('ebeCatSamenvatting').innerHTML = gekozen.length ? '<div class="eb-samenvatting"><strong>' + escapeHtml(tf('oeGekozen', { n: gekozen.length, stuks: stuks })) + '</strong><ul>'
        + gekozen.map(function (p) { return '<li>' + catKeuze[p.ean] + '× ' + escapeHtml(p.naam) + (p.ref ? ' <code>' + escapeHtml(p.ref) + '</code>' : '') + '</li>'; }).join('') + '</ul></div>' : '';
    }
    function laad() {
      const proc = document.getElementById('ebeCatProcedure').value;
      const vak = document.getElementById('ebeCatKiezer');
      catKeuze = {}; catProducten = []; catSamenvatting();
      vak.innerHTML = '<p class="form-hint">' + t('loading') + '</p>';
      fetch('api/eenmalige_bestelling.php?catalogus=' + encodeURIComponent(proc), { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (c) {
        catProducten = (c && c.producten) || [];
        vak.innerHTML = catProducten.length ? catalogusKiezerHtml(catProducten, proc) : '<p class="empty">' + t('ebeCatLeeg') + '</p>';
        if (catProducten.length) bindCatalogusKiezer(vak, catProducten, catKeuze, catSamenvatting);
      }).catch(function () { vak.innerHTML = '<p class="empty">' + t('hwLoadError') + '</p>'; });
    }
    document.getElementById('ebeCatProcedure').addEventListener('change', laad);
    laad();
    toevoegKnop.addEventListener('click', function () {
      const fout = document.getElementById('ebeCatFout');
      fout.style.display = 'none';
      const regels = catProducten.filter(function (p) { return catKeuze[p.ean] > 0; }).map(function (p) { return { ean: p.ean, aantal: catKeuze[p.ean] }; });
      const vervang = !!(document.getElementById('ebeCatVervang') && document.getElementById('ebeCatVervang').checked);
      toevoegKnop.disabled = true;
      apiPost('api/eenmalige_bestelling.php', { actie: 'aanvraag_regels', id: data.id, regels: regels, vervang: vervang, procedure: document.getElementById('ebeCatProcedure').value }, function (res) {
        if (!res || res.success === false) { toevoegKnop.disabled = false; fout.textContent = (res && res.error) || t('somethingWrong'); fout.style.display = 'block'; return; }
        showEenmaligeAanvraag(res.aanvraag_id);
      }, function (err) { toevoegKnop.disabled = false; fout.textContent = (err && err.error) || t('somethingWrong'); fout.style.display = 'block'; });
    });
  }

  // Twee-fase opslaan, zelfde patroon als de scanformulieren
  // (zie renderScanOntvangstForm()). Een onbekende EAN in de nieuw
  // gescande regels blokkeert het opslaan (ook van de andere velden)
  // totdat er een omschrijving is ingevuld in het onbekendPaneel; dan
  // wordt doSubmit() opnieuw aangeroepen met die omschrijvingen erbij.
  const saveBtn = document.getElementById('ebeSave');
  function doSubmit(omschrijvingen) {
    const errorEl = document.getElementById('formError');
    errorEl.style.display = 'none';
    const patientnummer = document.getElementById('ebePatient').value.trim();
    const omschrijving = document.getElementById('ebeOmschrijving').value.trim();
    if (!patientnummer || !omschrijving) {
      errorEl.textContent = t('oeRequiredFields');
      errorEl.style.display = 'block';
      return;
    }

    saveBtn.disabled = true;
    apiPost('api/eenmalige_bestelling.php', {
      actie: 'bewerken', id: data.id,
      patientnummer: patientnummer, artikelomschrijving: omschrijving,
      gs1_raw: document.getElementById('ebeGs1').value.trim() || null,
      omschrijvingen: omschrijvingen || {},
      procedure_type: document.getElementById('ebeProcedure').value,
      specialist: document.getElementById('ebeSpecialist').value,
      besteller: document.getElementById('ebeBesteller').value,
      opmerking: document.getElementById('ebeOpmerking').value,
      status: document.getElementById('ebeStatus').value,
    }, function (result) {
      if (result.onbekend) {
        saveBtn.disabled = false;
        toonOnbekendeBarcodesPaneel('onbekendPaneel', result.onbekendeRegels, doSubmit);
        return;
      }
      showEenmaligeBestellingDetail(data.id);
    }, function (err) {
      saveBtn.disabled = false;
      errorEl.textContent = err.error || t('somethingWrong');
      errorEl.style.display = 'block';
    });
  }
  saveBtn.addEventListener('click', function () { doSubmit({}); });
}

// =================================================================
// VERBRUIKSTRENDS + SLOW MOVERS
// =================================================================
// Cache van de laatst opgehaalde trends-data, zodat het
// terugknopje vanaf de product-drilldown (showVerbruiksTrendDetail())
// direct kan her-renderen i.p.v. opnieuw op te halen -- zelfde patroon als
// catOverzichtData bij Categorieën.
let trendsOverzichtData = null;

function showTrends() {
  setRoute('trends');
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  StocuroRun.withSuccessHandler(function (data) {
    trendsOverzichtData = data;
    renderTrends(data);
  }).getVerbruiksTrends();
}

// Bouwt een cel-waarde die -- alleen als er ook echt iets
// achter zit (count > 0) -- doorklikbaar is naar de productenlijst voor
// precies dat (maand, reeks[, sub]). Bij count === 0 gewoon platte tekst,
// zodat je nooit naar een gegarandeerd lege lijst klikt.
function trendDrillLink(count, labelHtml, maand, reeks, sub, titel) {
  if (!count) return labelHtml;
  return '<a class="trend-drill-link" data-maand="' + escapeAttr(maand) + '" data-reeks="' + escapeAttr(reeks)
    + '" data-sub="' + escapeAttr(sub || '') + '" data-titel="' + escapeAttr(titel) + '">' + labelHtml + '</a>';
}

// Verbruikstrends (v1.0.77, herzien): kerncijfers bovenaan, verbruik per
// maand als kolommen, verbruik per categorie en de meest gebruikte
// producten als gerangschikte balken, correcties/afboekingen compact in één
// tabel, langzame lopers ingekort tot de top 10. Eén reeks per grafiek, dus
// één kleur (het Stocuro-paars); elke waarde staat ook als getal in beeld.
let trendsGekozenMaand = null;
let trendsSlowAlles = false;

function trendMaandLabel(ym, kort) {
  if (!ym) return '';
  const delen = String(ym).split('-');
  const d = new Date(parseInt(delen[0], 10), parseInt(delen[1], 10) - 1, 1);
  return d.toLocaleDateString(CURRENT_LANG === 'en' ? 'en-GB' : 'nl-NL', { month: kort ? 'short' : 'long', year: 'numeric' });
}

function trendEuro(v) {
  return '€' + Math.round(v || 0).toLocaleString(CURRENT_LANG === 'en' ? 'en-GB' : 'nl-NL');
}

// Gerangschikte horizontale balken: naam | balk | waarde. rijen: [{label, waarde, sub, attrs}].
function trendBalkenHtml(rijen, max) {
  let html = '<div class="tr-balken">';
  rijen.forEach(function (r) {
    const pct = max > 0 ? Math.max(2, Math.round(r.waarde / max * 100)) : 0;
    html += '<div class="tr-balk-rij"' + (r.attrs || '') + ' title="' + escapeAttr(r.titel || '') + '">'
      + '<div class="tr-balk-naam">' + r.label + '</div>'
      + '<div class="tr-balk-spoor"><div class="tr-balk" style="width:' + pct + '%' + (r.kleur ? ';background:' + r.kleur : '') + '"></div></div>'
      + '<div class="tr-balk-waarde"><strong>' + (r.weergave !== undefined ? r.weergave : r.waarde) + '</strong>' + (r.sub ? ' <span class="muted">' + r.sub + '</span>' : '') + '</div>'
      + '</div>';
  });
  return html + '</div>';
}

// doel (optioneel): een element binnen Rapportage -- dan zonder terugknop,
// titel en tabbladen (ingebed), zie renderRapportage().
function renderTrends(data, doel) {
  const ingebed = !!doel;
  const root = doel || document.getElementById('content');
  if (data.error) {
    root.innerHTML = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('errorLabel') + ': ' + data.error + '</h2>';
    wire('backBtn', goBack);
    return;
  }

  const maanden = data.maanden || []; // nieuwste eerst
  if (!trendsGekozenMaand || !maanden.some(function (m) { return m.maand === trendsGekozenMaand; })) {
    trendsGekozenMaand = maanden.length ? maanden[0].maand : null;
  }
  const gekozen = maanden.find(function (m) { return m.maand === trendsGekozenMaand; }) || null;
  const idx = gekozen ? maanden.indexOf(gekozen) : -1;
  const vorige = idx >= 0 ? (maanden[idx + 1] || null) : null;

  let html = ingebed ? '' : '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('usageTrends') + '</h2>' + usageTabsHtml('trends');

  if (maanden.length === 0) {
    html += '<p class="empty">' + t('trNoData') + '</p>';
  } else {
    // --- Kerncijfers ---
    const afboekTotaal = (data.afboekingenTrend || []).reduce(function (a, m) { return a + m.waarde; }, 0);
    const bespaardTotaal = (data.besparing || []).reduce(function (a, m) { return a + m.totaalWaarde; }, 0);
    let delta = '';
    if (vorige && vorige.totaal > 0) {
      const pct = Math.round((gekozen.totaal - vorige.totaal) / vorige.totaal * 100);
      delta = (pct > 0 ? '+' : '') + pct + '% ' + tf('trTovMaand', { maand: trendMaandLabel(vorige.maand, true) });
    }
    const cats = Object.keys(gekozen.perCat || {}).sort(function (a, b) { return gekozen.perCat[b] - gekozen.perCat[a]; });
    html += '<div class="value-tiles tr-kpis">'
      + '<div class="value-tile"><div class="value-label">' + escapeHtml(tf('trKpiVerbruik', { maand: trendMaandLabel(gekozen.maand) })) + '</div>'
      + '<div class="value-amount">' + gekozen.totaal + ' <span class="tr-eenheid">' + t('trStuks') + '</span></div>'
      + '<div class="value-sub">' + trendEuro(gekozen.waarde) + (delta ? ' · ' + escapeHtml(delta) : '') + '</div></div>'
      + '<div class="value-tile"><div class="value-label">' + t('trKpiTopCategorie') + '</div>'
      + '<div class="value-amount tr-kpi-tekst">' + escapeHtml(cats[0] || '-') + '</div>'
      + '<div class="value-sub">' + (cats[0] ? gekozen.perCat[cats[0]] + ' ' + t('trStuks') : '') + '</div></div>'
      + '<div class="value-tile"><div class="value-label">' + t('trKpiVervallen') + '</div>'
      + '<div class="value-amount">' + trendEuro(afboekTotaal) + '</div><div class="value-sub">' + t('trLaatste12') + '</div></div>'
      + '<div class="value-tile"><div class="value-label">' + t('trKpiBespaard') + '</div>'
      + '<div class="value-amount" style="color:#059669;">' + trendEuro(bespaardTotaal) + '</div><div class="value-sub">' + t('trKpiBespaardSub') + '</div></div>'
      + '</div>';

    // --- Verbruik per maand (kolommen, oudste links) ---
    html += '<div class="section-title">' + t('trPerMaand') + '</div>';
    if (maanden.length < 2) {
      html += '<p class="form-hint">' + escapeHtml(tf('trEenMaand', { maand: trendMaandLabel(maanden[0].maand) })) + '</p>';
    } else {
      const chrono = maanden.slice().reverse();
      const maxM = Math.max.apply(null, chrono.map(function (m) { return m.totaal; })) || 1;
      html += '<div class="tr-kolommen">';
      chrono.forEach(function (m) {
        const h = Math.max(2, Math.round(m.totaal / maxM * 100));
        const actief = m.maand === trendsGekozenMaand;
        html += '<button class="tr-kolom' + (actief ? ' actief' : '') + '" data-maand="' + escapeAttr(m.maand) + '" title="' + escapeAttr(trendMaandLabel(m.maand) + ': ' + m.totaal + ' ' + t('trStuks') + ', ' + trendEuro(m.waarde)) + '">'
          + '<span class="tr-kolom-plot"><span class="tr-kolom-staaf" style="height:' + h + '%"></span>'
          + '<span class="tr-kolom-waarde" style="bottom:calc(' + h + '% + 4px)">' + m.totaal + '</span></span>'
          + '<span class="tr-kolom-label">' + escapeHtml(trendMaandLabel(m.maand, true)) + '</span></button>';
      });
      html += '</div><p class="form-hint">' + t('trKlikMaand') + '</p>';
    }

    // --- Verbruik per categorie (gekozen maand) ---
    html += '<div class="section-title">' + escapeHtml(tf('trPerCategorie', { maand: trendMaandLabel(gekozen.maand) })) + '</div>';
    if (cats.length === 0) {
      html += '<p class="empty">' + t('trGeenVerbruikMaand') + '</p>';
    } else {
      html += trendBalkenHtml(cats.map(function (c) {
        return {
          label: escapeHtml(c), waarde: gekozen.perCat[c], titel: t('trKlikDetail'),
          attrs: ' data-drill="1" data-maand="' + escapeAttr(gekozen.maand) + '" data-reeks="verbruik" data-sub="' + escapeAttr(c) + '" data-titel="' + escapeAttr(c + ' — ' + trendMaandLabel(gekozen.maand)) + '" tabindex="0" role="button"',
        };
      }), gekozen.perCat[cats[0]]);
    }

    // --- Meest gebruikte producten (90 dagen) ---
    html += '<div class="section-title">' + t('trTopProducten') + '</div>';
    const top = data.topProducten || [];
    if (top.length === 0) {
      html += '<p class="empty">' + t('trGeenVerbruik90') + '</p>';
    } else {
      html += trendBalkenHtml(top.map(function (p) {
        return {
          label: '<a class="product-link" data-ean="' + escapeAttr(p.ean) + '">' + escapeHtml(p.naam) + '</a>',
          waarde: p.aantal, sub: trendEuro(p.waarde), titel: p.categorie,
        };
      }), top[0].aantal);
    }

    // --- Correcties en afboekingen per maand ---
    html += '<div class="section-title">' + t('trCorrectiesTitel') + '</div>';
    html += '<p class="form-hint">' + t('trCorrectiesHint') + '</p>';
    html += '<table class="tr-compact"><tr><th>' + t('colMonth') + '</th><th>' + t('trColKcPlus') + '</th><th>' + t('trColKcMin') + '</th><th>' + t('trColVervallen') + '</th><th>' + t('trColBespaard') + '</th></tr>';
    let invOverschot = 0;
    maanden.forEach(function (m, i) {
      const a = (data.aanpassingen || [])[i] || {};
      const af = (data.afboekingenTrend || [])[i] || {};
      const b = (data.besparing || [])[i] || {};
      invOverschot += (a.invOverschotAantal || 0) + (a.invTekortAantal || 0);
      const cel = function (aantal, waarde, reeks, sub, titel) {
        if (!aantal) return '<span class="muted">—</span>';
        return trendDrillLink(aantal, aantal + ' <span class="muted">· ' + trendEuro(waarde) + '</span>', m.maand, reeks, sub, titel + ' — ' + trendMaandLabel(m.maand));
      };
      html += '<tr><td><strong>' + escapeHtml(trendMaandLabel(m.maand)) + '</strong></td>'
        + '<td>' + cel(a.overschotAantal, a.overschotWaarde, 'overschot', 'kastcontrole', t('trColKcPlus')) + '</td>'
        + '<td>' + cel(a.tekortAantal, a.tekortWaarde, 'tekort', 'kastcontrole', t('trColKcMin')) + '</td>'
        + '<td>' + cel(af.aantal, af.waarde, 'afboekingen', '', t('trColVervallen')) + '</td>'
        + '<td>' + cel(b.totaalAantal, b.totaalWaarde, 'besparing', '', t('trColBespaard')) + '</td></tr>';
    });
    html += '</table>';
    if (invOverschot > 0) html += '<p class="form-hint">' + escapeHtml(tf('trInventarisatieNoot', { n: invOverschot })) + '</p>';
  }

  // --- Langzame lopers (top 10, uitklapbaar) ---
  html += '<div class="section-title">' + t('trSlowMovers') + '</div>';
  const slow = data.slowMovers || [];
  if (slow.length === 0) {
    html += '<p class="empty">' + t('trNoSlowMovers') + '</p>';
  } else {
    const totaalWaarde = slow.reduce(function (a, item) { return a + item.waarde; }, 0);
    const startDatum = data.startDatum ? new Date(data.startDatum) : null;
    const dagenData = startDatum ? Math.floor((Date.now() - startDatum.getTime()) / 86400000) : 999;
    if (dagenData < 90) {
      html += '<p class="form-hint tr-let-op">' + escapeHtml(tf('trSlowTeVroeg', { datum: startDatum.toLocaleDateString(CURRENT_LANG === 'en' ? 'en-GB' : 'nl-NL'), dagen: 90 - dagenData })) + '</p>';
    }
    html += '<div class="value-tiles"><div class="value-tile"><div class="value-label">' + t('trCapitalTied') + '</div><div class="value-amount" style="color:#a16207;">' + trendEuro(totaalWaarde) + '</div><div class="value-sub">' + slow.length + ' ' + t('trItems') + '</div></div></div>';
    const zichtbaar = trendsSlowAlles ? slow : slow.slice(0, 10);
    html += '<table class="naam-boven"><tr><th>' + t('colProduct') + '</th><th>' + t('colCategory') + '</th><th>' + t('colUnits') + '</th><th>' + t('colValue') + '</th><th>' + t('colLastUsage') + '</th></tr>';
    zichtbaar.forEach(function (item) {
      const laatsteHtml = item.laatste === 'Nooit' ? '<em>' + t('trNever') + '</em>' : escapeHtml(item.laatste) + ' (' + item.dagenGeleden + ' ' + t('trDaysAbbrev') + ')';
      html += '<tr><td><a class="product-link" data-ean="' + escapeAttr(item.ean) + '">' + escapeHtml(item.naam) + '</a></td><td>' + escapeHtml(item.categorie) + '</td><td>' + item.stuks + '</td><td>' + trendEuro(item.waarde) + '</td><td>' + laatsteHtml + '</td></tr>';
    });
    html += '</table>';
    if (slow.length > 10) {
      html += '<button class="action-btn" id="trSlowToggle">' + (trendsSlowAlles ? t('trToonTop10') : tf('trToonAlle', { n: slow.length })) + '</button>';
    }
    html += '<p class="form-hint">' + t('trSlowMoverHint') + '</p>';
  }

  root.innerHTML = html;
  stapelNaamKolom(root);
  if (!ingebed) wire('backBtn', goBack);
  root.querySelectorAll('.product-link').forEach(function (el) {
    el.addEventListener('click', function (e) { e.preventDefault(); showProductDetail(this.getAttribute('data-ean')); });
  });
  root.querySelectorAll('.tr-kolom').forEach(function (el) {
    el.addEventListener('click', function () { trendsGekozenMaand = this.getAttribute('data-maand'); renderTrends(data, doel); });
  });
  const drill = function (el) {
    showVerbruiksTrendDetail(el.getAttribute('data-maand'), el.getAttribute('data-reeks'), el.getAttribute('data-sub'), el.getAttribute('data-titel'));
  };
  root.querySelectorAll('.trend-drill-link, .tr-balk-rij[data-drill]').forEach(function (el) {
    el.addEventListener('click', function () { drill(this); });
    el.addEventListener('keydown', function (e) { if (e.key === 'Enter') drill(this); });
  });
  const slowToggle = root.querySelector('#trSlowToggle');
  if (slowToggle) slowToggle.addEventListener('click', function () { trendsSlowAlles = !trendsSlowAlles; renderTrends(data, doel); });
  if (!ingebed) wireUsageTabs();
}

// Product-drilldown achter één cel van het Trends-tabblad.
// Zie includes/dashboards.php::getVerbruiksTrendDetail() voor reeks/sub.
function showVerbruiksTrendDetail(maand, reeks, sub, titel) {
  setRoute('trend-detail');
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  StocuroRun.withSuccessHandler(function (data) {
    renderVerbruiksTrendDetail(data, titel);
  }).getVerbruiksTrendDetail(maand, reeks, sub);
}

function renderVerbruiksTrendDetail(data, titel) {
  if (data.error) {
    document.getElementById('content').innerHTML = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('errorLabel') + ': ' + data.error + '</h2>';
    wire('backBtn', goBack);
    return;
  }

  let html = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + escapeHtml(titel) + '</h2>';
  html += '<p class="form-hint">' + t('trDrillHint') + '</p>';
  if (data.regels.length === 0) {
    html += '<p class="empty">' + t('trDrillNone') + '</p>';
  } else {
    html += '<table class="naam-boven"><tr><th>' + t('colProduct') + '</th><th>' + t('colQty') + '</th><th>' + t('colValue') + '</th></tr>';
    data.regels.forEach(function (r) {
      html += '<tr><td><a class="product-link" data-ean="' + r.ean + '">' + escapeHtml(r.naam) + '</a></td><td>' + r.hoeveelheid + '</td><td>€' + r.waarde.toFixed(2) + '</td></tr>';
    });
    html += '<tr class="geen-stapel"><td><strong>' + t('cgTotal') + '</strong></td><td><strong>' + data.totaalAantal + '</strong></td><td><strong>€' + data.totaalWaarde.toFixed(2) + '</strong></td></tr>';
    html += '</table>';
  }

  document.getElementById('content').innerHTML = html;
  document.getElementById('backBtn').addEventListener('click', goBack);
  document.querySelectorAll('.product-link').forEach(el => {
    el.addEventListener('click', function() {
      showProductDetail(this.getAttribute('data-ean'));
    });
  });
}

// =================================================================
// LEADERBOARD - wie heeft de meeste scans gedaan, wie de meeste
// Procedures van een bepaald type. Twee losse tellingen,
// zie includes/leaderboard.php voor de onderbouwing van dat onderscheid.
// Periode en procedure-type-filter zijn client-side state (net als
// vervalFocusFilter bij Expiry Focus) -- opnieuw ophalen bij wijziging.
// =================================================================
let leaderboardPeriode = 'maand';
let leaderboardProcedureType = '';
// Leaderboard 'wie is aan de beurt' uitbreiden: getPiccRotatie()
// (includes/leaderboard.php) bestond al -- tot nu toe alleen gebruikt
// voor het compacte Home-widget (alleen de eerste in de rij, zie
// renderHomeWidgets()). Onafhankelijk van periode/procedure-filter
// hierboven (die gelden alleen voor de scan-/procedure-tellingen), dus
// hier los in een eigen state-variabele bijgehouden i.p.v. opnieuw
// opgehaald bij elke periode-/filterwijziging.
let leaderboardPiccData = null;

// Leaderboard en "Het Team" (voorheen een onderdeel van het
// gecombineerde Nieuws-dashboard) samengevoegd tot "Team & Prestaties"
// met tabbalk -- allebei draaien om
// wie er in het team zit, alleen de ene kant toont prestatiecijfers en de
// andere kant toont wie het is (met foto).
const TEAM_TABS = [
  ['leaderboard', 'leaderboard', showLeaderboard],
  ['team', 'newsTeamTitle', showTeamOverzicht],
];
function teamTabsHtml(actief) {
  const zichtbaar = TEAM_TABS.filter(function (tab) { return heeftScherm(tab[0]); });
  if (zichtbaar.length <= 1) return '';
  let html = '<div style="margin: 0.5rem 0 1rem;">';
  zichtbaar.forEach(function (tab) {
    html += '<button class="hub-tab-btn' + (tab[0] === actief ? ' active' : '') + '" data-team-tab="' + tab[0] + '">' + t(tab[1]) + '</button>';
  });
  html += '</div>';
  return html;
}
function wireTeamTabs() {
  document.querySelectorAll('[data-team-tab]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      const id = this.getAttribute('data-team-tab');
      const target = TEAM_TABS.find(function (tab) { return tab[0] === id; });
      if (target) target[2]();
    });
  });
}
function showTeamHub() {
  const eerste = TEAM_TABS.find(function (tab) { return heeftScherm(tab[0]); });
  if (eerste) eerste[2]();
}

function showLeaderboard() {
  setRoute('leaderboard');
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  // De PICC-rotatie hoeft maar
  // eenmaal per paginabezoek opgehaald te worden (zie toelichting bij
  // leaderboardPiccData hierboven) -- gebeurt hier PARALLEL aan de
  // leaderboard-telling zelf, zelfde veilige patroon (eigen closure per
  // aanroep) als de Home-widgets.
  StocuroRun.withSuccessHandler(function (data) { leaderboardPiccData = data; renderLeaderboardPiccSection(); }).getPiccRotatie('picc_rotatie');
  fetchLeaderboardData();
}

// Volledige
// rotatie-wachtrij per PICC-procedure (niet alleen de eerste, zoals het
// Home-widget) -- rendert in zijn eigen placeholder-div (#lbPiccSection,
// zie renderLeaderboard()) zodat dit onafhankelijk kan bijwerken zodra
// getPiccRotatie() terugkomt, ongeacht of dat vóór of ná de leaderboard-
// telling zelf klaar is (twee losse, parallelle aanroepen, zie showLeaderboard()).
function renderLeaderboardPiccSection() {
  const container = document.getElementById('lbPiccSection');
  if (!container) return; // pagina nog niet (opnieuw) gerenderd, of alweer verlaten
  if (!leaderboardPiccData) {
    container.innerHTML = '<p>' + t('loading') + '</p>';
    return;
  }
  let html = '';
  if (leaderboardPiccData.length === 0) {
    html += '<p class="empty">' + t('hwGeenPiccProcedures') + '</p>';
  } else {
    leaderboardPiccData.forEach(function (r) {
      html += '<div class="section-subtitle">' + escapeHtml(r.procedureType) + '</div>';
      if (r.volgorde.length === 0) {
        html += '<p class="empty">' + t('lbPiccGeenLaboranten') + '</p>';
      } else {
        html += '<table><tr><th>#</th><th>' + t('colName') + '</th><th>' + t('lbPiccLaatstUitgevoerd') + '</th></tr>';
        r.volgorde.forEach(function (v, idx) {
          const laatstHtml = v.laatstUitgevoerd ? escapeHtml(String(v.laatstUitgevoerd).substring(0, 16)) : t('lbPiccNooitGedaan');
          html += '<tr class="' + (idx === 0 ? 'lb-picc-eerst' : '') + '"><td>' + (idx + 1) + '</td><td>' + escapeHtml(v.naam) + '</td><td>' + laatstHtml + '</td></tr>';
        });
        html += '</table>';
      }
    });
  }
  container.innerHTML = html;
}

function fetchLeaderboardData() {
  StocuroRun.withSuccessHandler(renderLeaderboard).getLeaderboardData(leaderboardPeriode, leaderboardProcedureType);
}

function renderLeaderboard(data) {
  if (data.error) {
    document.getElementById('content').innerHTML = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('errorLabel') + ': ' + data.error + '</h2>';
    wire('backBtn', goBack);
    return;
  }

  const periodes = [
    ['week', t('lbPeriodWeek')], ['maand', t('lbPeriodMonth')], ['kwartaal', t('lbPeriodQuarter')],
    ['jaar', t('lbPeriodYear')], ['totaal', t('lbPeriodTotal')],
  ];

  let html = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('leaderboard') + '</h2>';
  html += teamTabsHtml('leaderboard');
  html += '<p class="form-hint">' + t('lbHint') + '</p>';

  html += '<div class="form-group"><label>' + t('lbPeriod') + '</label><div>';
  periodes.forEach(function (p) {
    html += '<button class="filter-btn lb-periode-btn' + (p[0] === data.periode ? ' active' : '') + '" data-periode="' + p[0] + '">' + p[1] + '</button>';
  });
  html += '</div></div>';

  // Volledige rotatie-wachtrij,
  // los van de periodefilter hierboven (zie leaderboardPiccData/
  // renderLeaderboardPiccSection() bovenin dit bestand) -- gevuld zodra
  // getPiccRotatie() terugkomt, niet noodzakelijk vóór deze render-pas klaar.
  html += '<div class="section-title">' + t('lbPiccTitle') + '</div>';
  html += '<p class="form-hint">' + t('lbPiccHint') + '</p>';
  html += '<div id="lbPiccSection"><p>' + t('loading') + '</p></div>';

  html += '<div class="section-title" style="margin-top:1.5rem;">' + t('lbScansTitle') + '</div>';
  html += '<p class="form-hint">' + t('lbScansHint') + '</p>';
  if (data.scans.length === 0) {
    html += '<p class="empty">' + t('lbNoScans') + '</p>';
  } else {
    html += '<table><tr><th>' + t('colName') + '</th><th>' + t('colCount') + '</th></tr>';
    data.scans.forEach(function (r) {
      html += '<tr><td>' + escapeHtml(r.naam) + '</td><td><strong>' + r.aantal + '</strong></td></tr>';
    });
    html += '</table>';
  }

  html += '<div class="section-title" style="margin-top:1.5rem;">' + t('lbProceduresTitle') + '</div>';
  html += '<p class="form-hint">' + t('lbProceduresHint') + '</p>';
  html += '<div class="form-group"><label>' + t('lbFilterProcedure') + '</label><select id="lbProcedureFilter">';
  html += '<option value="">' + t('lbAllProcedures') + '</option>';
  data.procedureTypen.forEach(function (p) {
    html += '<option value="' + escapeAttr(p) + '"' + (p === leaderboardProcedureType ? ' selected' : '') + '>' + escapeHtml(p) + '</option>';
  });
  html += '</select></div>';

  if (data.procedures.length === 0) {
    html += '<p class="empty">' + t('lbNoProcedures') + '</p>';
  } else {
    html += '<table><tr><th>' + t('colSpecialist') + '</th><th>' + t('mdType') + '</th><th>' + t('colCount') + '</th></tr>';
    data.procedures.forEach(function (r) {
      html += '<tr><td>' + escapeHtml(r.specialist) + '</td><td>' + functieLabel(r.type) + '</td><td><strong>' + r.aantal + '</strong></td></tr>';
    });
    html += '</table>';
  }

  document.getElementById('content').innerHTML = html;
  wire('backBtn', goBack);
  // leaderboardPiccData kan al binnen zijn (parallelle aanroep in
  // showLeaderboard(), zie hierboven) vóórdat deze render-pas draait --
  // dan meteen invullen i.p.v. op de placeholder-tekst laten staan.
  renderLeaderboardPiccSection();

  document.querySelectorAll('.lb-periode-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      leaderboardPeriode = this.getAttribute('data-periode');
      showLeaderboard();
    });
  });

  const procFilter = document.getElementById('lbProcedureFilter');
  if (procFilter) {
    procFilter.value = leaderboardProcedureType;
    procFilter.addEventListener('change', function () {
      leaderboardProcedureType = this.value;
      fetchLeaderboardData();
    });
  }
  wireTeamTabs();
}

// "Het Team"-tab van het Team & Prestaties-dashboard --
// Voorheen onderdeel van renderNieuwsDashboard(), nu een
// eigen scherm/endpoint (zie api/team_overzicht.php).
function showTeamOverzicht() {
  setRoute('team');
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  StocuroRun.withSuccessHandler(renderTeamOverzicht).getTeamOverzicht();
}

function renderTeamOverzicht(data) {
  if (data.error) {
    document.getElementById('content').innerHTML = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('errorLabel') + ': ' + data.error + '</h2>';
    wire('backBtn', goBack);
    return;
  }

  let html = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('newsTeamTitle') + '</h2>';
  html += teamTabsHtml('team');

  html += '<div class="section-subtitle">' + t('newsSpecialists') + '</div>';
  if (data.specialisten.length === 0) {
    html += '<p class="empty">' + t('newsNoTeamMembers') + '</p>';
  } else {
    html += '<div class="people-grid">';
    data.specialisten.forEach(function (p) { html += personCardHtml(p.foto, p.naam); });
    html += '</div>';
  }
  html += '<div class="section-subtitle" style="margin-top:1rem;">' + t('newsLabTechs') + '</div>';
  if (data.laboranten.length === 0) {
    html += '<p class="empty">' + t('newsNoTeamMembers') + '</p>';
  } else {
    html += '<div class="people-grid">';
    data.laboranten.forEach(function (p) { html += personCardHtml(p.foto, p.naam); });
    html += '</div>';
  }

  document.getElementById('content').innerHTML = html;
  wire('backBtn', goBack);
  wireTeamTabs();
}

// =================================================================
// MIN/MAX ADVIES (includes/minmax.php) - geadviseerd min/max per
// artikel x locatie op basis van historisch verbruik, piekverbruik,
// houdbaarheid en levertijd. Toont alleen -- toepassen is per rij een
// losse, expliciete actie (applyMinMaxRow()), nooit automatisch.
// =================================================================
function showMinMaxAdvies() {
  setRoute('minmax-advies');
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  StocuroRun.withSuccessHandler(renderMinMaxAdvies).getMinMaxAdviesOverzicht();
}

function renderMinMaxAdvies(data) {
  if (data.error) {
    document.getElementById('content').innerHTML = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('errorLabel') + ': ' + data.error + '</h2>';
    wire('backBtn', goBack);
    return;
  }

  let html = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('minmaxAdvies') + '</h2>';
  html += voorraadTabsHtml('minmax-advies');
  html += '<p class="form-hint">' + t('mmHint') + '</p>';

  if (data.length === 0) {
    html += '<p class="empty">' + t('mmEmpty') + '</p>';
  } else {
    html += '<table class="naam-boven"><tr><th>' + t('colProduct') + '</th><th>' + t('colLocation') + '</th>'
      + '<th>' + t('mmCurrentMin') + '</th><th>' + t('mmCurrentMax') + '</th>'
      + '<th>' + t('mmAdvisedMin') + '</th><th>' + t('mmAdvisedMax') + '</th>'
      + '<th>' + t('mmBasis') + '</th><th>' + t('mmShelfLife') + '</th><th></th></tr>';

    data.forEach(function (r) {
      // Productnaam is klikbaar (zelfde .product-link-conventie als alle
      // andere dashboardtabellen) -> Productdetail, met daarop een
      // Bewerken-knop naar het volledige bewerkformulier (incl. min/max per
      // locatie) -- voor als je de geadviseerde waarden liever handmatig
      // wilt aanpassen i.p.v. het advies 1-op-1 over te nemen met
      // "Toepassen" hieronder.
      const productCell = '<a class="product-link" data-ean="' + r.ean + '">' + escapeHtml(r.naam) + '</a>';

      if (r.status === 'onvoldoende_data') {
        const huidigMinCelMuted = minCelHtml(r.isBerging, r.huidigMin);
        html += '<tr class="mm-row-muted"><td>' + productCell + '</td><td>' + escapeHtml(r.locatie) + '</td>'
          + '<td>' + huidigMinCelMuted + '</td><td>' + r.huidigMax + '</td>'
          + '<td colspan="4"><em>' + tf('mmInsufficientData', { weken: r.wekenGedekt, minimum: r.minWekenHistorie }) + '</em></td><td></td></tr>';
        return;
      }

      // Twee formules (zie includes/minmax.php voor de volledige
      // toelichting): 'levertijd' voor berging (wacht op een externe
      // leverancier), 'dagvoorraad' voor kamers (dezelfde dag intern
      // bijgevuld vanuit berging). De "Basis"-kolom toont per rij de
      // cijfers die daadwerkelijk gebruikt zijn, zodat het advies
      // navolgbaar blijft ook al verschilt de formule per rij.
      const basisLabel = r.formule === 'levertijd'
        ? tf('mmBasisLeadTime', {
            leverDagen: r.levertijdDagen,
            bron: t('mmLeadTimeSource_' + r.levertijdBron),
            gemWeek: r.gemiddeldWeekverbruik,
            piekWeek: r.piekWeekverbruik,
          })
        : tf('mmBasisDayStock', {
            dagen: r.dagvoorraadDagen,
            gemDag: r.gemiddeldDagverbruik,
            piekDag: r.piekDagverbruik,
          });
      const houdbaarheidLabel = r.houdbaarheidMaanden !== null ? r.houdbaarheidMaanden + ' ' + t('mmMonths') : t('mmUnknown');

      // Huidig min: kamer-min is optioneel (v1.0.43), zie minCelHtml().
      // Advies min: het advies rekent voor kamers alleen een max uit, dus
      // daar blijft "n.v.t." staan (Toepassen laat een kamer-min ongemoeid).
      const huidigMinCel = minCelHtml(r.isBerging, r.huidigMin);
      const adviesMinCel = r.isBerging ? '<strong>' + r.adviesMin + '</strong>' : '<span class="muted">' + t('mmNotApplicable') + '</span>';
      const dataMin = r.isBerging ? r.adviesMin : 0;
      html += '<tr><td>' + productCell + '</td><td>' + escapeHtml(r.locatie) + '</td>'
        + '<td>' + huidigMinCel + '</td><td>' + r.huidigMax + '</td>'
        + '<td>' + adviesMinCel + '</td><td><strong>' + r.adviesMax + '</strong></td>'
        + '<td class="mm-basis-cell">' + escapeHtml(basisLabel) + '</td><td>' + houdbaarheidLabel + '</td>'
        + '<td><button class="action-btn mm-apply-btn" data-ean="' + r.ean + '" data-locatie="' + escapeAttr(r.locatie) + '" data-min="' + dataMin + '" data-max="' + r.adviesMax + '">' + t('mmApply') + '</button> '
        // Elke rij die het overzicht
        // haalt, stelt (na de server-side no-op-filter) altijd een echte
        // wijziging voor -- dus hier onvoorwaardelijk ook een "Negeren"-
        // knop, geen extra conditie nodig.
        + '<button class="action-btn mm-negeer-btn" data-ean="' + r.ean + '" data-locatie="' + escapeAttr(r.locatie) + '">' + t('mmNegeer') + '</button></td></tr>';
    });

    html += '</table>';
  }

  document.getElementById('content').innerHTML = html;
  wire('backBtn', goBack);

  document.querySelectorAll('.product-link').forEach(function (el) {
    el.addEventListener('click', function () { showProductDetail(this.getAttribute('data-ean')); });
  });

  document.querySelectorAll('.mm-apply-btn').forEach(function (btn) {
    btn.addEventListener('click', function () { applyMinMaxRow(this); });
  });
  document.querySelectorAll('.mm-negeer-btn').forEach(function (btn) {
    btn.addEventListener('click', function () { negeerMinMaxRow(this); });
  });
  wireVoorraadTabs();
}

function applyMinMaxRow(btn) {
  const ean = btn.getAttribute('data-ean');
  const locatie = btn.getAttribute('data-locatie');
  const min = parseInt(btn.getAttribute('data-min'), 10);
  const max = parseInt(btn.getAttribute('data-max'), 10);

  btn.disabled = true;
  btn.textContent = t('mmApplying');

  StocuroRun.withSuccessHandler(function (result) {
    if (result.success) {
      btn.textContent = t('mmApplied');
    } else {
      alert(t('mmErrorApplying') + result.error);
      btn.disabled = false;
      btn.textContent = t('mmApply');
    }
  }).withFailureHandler(function (err) {
    alert(t('mmErrorApplying') + err.message);
    btn.disabled = false;
    btn.textContent = t('mmApply');
  }).applyMinMaxAdvies(ean, locatie, min, max);
}

// "negeren" verbergt dit voorstel op
// het overzicht voor MINMAX_NEGEER_MAANDEN (config/constants.php, 3
// maanden) -- de rij wordt simpelweg uit de DOM verwijderd i.p.v. het
// hele overzicht opnieuw op te halen, dat voelt directer aan.
function negeerMinMaxRow(btn) {
  const ean = btn.getAttribute('data-ean');
  const locatie = btn.getAttribute('data-locatie');

  btn.disabled = true;
  StocuroRun.withSuccessHandler(function (result) {
    if (result.success) {
      const row = btn.closest('tr');
      if (row) row.remove();
    } else {
      alert(t('mmErrorApplying') + (result.error || ''));
      btn.disabled = false;
    }
  }).withFailureHandler(function (err) {
    alert(t('mmErrorApplying') + err.message);
    btn.disabled = false;
  }).negeerMinMaxAdvies('negeren', ean, locatie);
}

// =================================================================
// VERPLAATSADVIES -- overdatum-risico op de huidige locatie ->
// aanbevolen snellere locatie (includes/verplaatsadvies.php). Puur
// informatief, geen "toepassen"-knop: een verplaatsing gebeurt fysiek
// via het bestaande Verplaatsing-formulier (zie backend-bestandskop).
// =================================================================
function showVerplaatsAdvies() {
  setRoute('verplaatsadvies');
  currentPage = 'verplaatsadvies';
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  StocuroRun.withSuccessHandler(renderVerplaatsAdvies).getVerplaatsAdviesOverzicht();
}

function renderVerplaatsAdvies(data) {
  if (data.error) {
    document.getElementById('content').innerHTML = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('errorLabel') + ': ' + data.error + '</h2>';
    wire('backBtn', goBack);
    return;
  }

  let html = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('transferAdvice') + '</h2>';
  html += '<p class="form-hint">' + t('vaHint') + '</p>';

  if (data.length === 0) {
    html += '<p class="empty">' + t('vaEmpty') + '</p>';
  } else {
    html += '<table class="naam-boven"><tr><th>' + t('colProduct') + '</th><th>' + t('colLot') + '</th><th>' + t('colLocation') + '</th>'
      + '<th>' + t('colUnits') + '</th><th>' + t('colExpiryDate') + '</th><th>' + t('vaDaysLeft') + '</th>'
      + '<th>' + t('vaCurrentUsage') + '</th><th>' + t('vaRecommendedLocation') + '</th></tr>';

    data.forEach(function (r) {
      const productCell = '<a class="product-link" data-ean="' + r.ean + '">' + escapeHtml(r.product) + '</a>';
      const huidigUsageCell = r.huidigeSnelheidStatus === 'ok'
        ? tf('vaPerDay', { n: r.huidigDagverbruik })
        : '<em>' + t('vaInsufficientData') + '</em>';
      const aanbevolenCell = r.aanbevolenLocatie
        ? '<strong>' + escapeHtml(r.aanbevolenLocatie) + '</strong> (' + tf('vaPerDay', { n: r.aanbevolenDagverbruik }) + ')'
        : '<em>' + t('vaNoFasterLocation') + '</em>';

      html += '<tr class="' + statusRowClass('SPOEDGEBRUIK') + '"><td>' + productCell + '</td><td>' + escapeHtml(r.lot || '') + '</td>'
        + '<td>' + escapeHtml(r.huidigeLocatie) + '</td><td>' + r.huidig + '</td>'
        + '<td>' + r.vervaldatum + '</td><td><strong>' + r.daysLeft + '</strong></td>'
        + '<td>' + huidigUsageCell + '</td><td>' + aanbevolenCell + '</td></tr>';
    });

    html += '</table>';
  }

  document.getElementById('content').innerHTML = html;
  wire('backBtn', goBack);
  document.querySelectorAll('.product-link').forEach(function (el) {
    el.addEventListener('click', function () { showProductDetail(this.getAttribute('data-ean')); });
  });
}

// =================================================================
// FOUTLOG - mislukte scans zichtbaar zonder de sheet te openen
// =================================================================
function showFoutlog() {
  setRoute('foutlog');
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  StocuroRun.withSuccessHandler(renderFoutlog).getFoutlog();
}

function renderFoutlog(data) {
  if (data.error) {
    document.getElementById('content').innerHTML = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('errorLabel') + ': ' + data.error + '</h2>';
    wire('backBtn', goBack);
    return;
  }

  let html = '<h2>' + t('errorLog') + '</h2>';
  if (data.length === 0) {
    html += '<p class="empty">' + t('flNone') + '</p>';
  } else {
    html += '<p style="color:#999; font-size:13px;">' + tf('flHint', { n: data.length }) + '</p>';
    html += '<table><tr><th>' + t('colDate') + '</th><th>' + t('colTime') + '</th><th>' + t('colErrorType') + '</th><th>' + t('colBarcodeCol') + '</th><th>' + t('colMessage') + '</th></tr>';
    data.forEach(item => {
      html += '<tr><td>' + escapeHtml(item.datum) + '</td><td>' + escapeHtml(item.tijd) + '</td><td>' + statusBadgeHtml(escapeHtml(item.type)) + '</td><td style="font-family:monospace;">' + escapeHtml(item.barcode) + '</td><td>' + escapeHtml(foutlogBerichtLabel(item.bericht)) + '</td></tr>';
    });
    html += '</table>';
  }

  document.getElementById('content').innerHTML = html;
  wire('backBtn', goBack);
}

// -----------------------------------------------------------------
// Audit Log: beheersacties zonder eigen logtabel (orders, eenmalige
// bestellingen, product-/stamgegevensbeheer, ...), zie includes/audit.php.
// Groeit sneller dan Foutlog, daarom hier wel een simpel client-side
// tekstfilter (geen server-side filtering/paginering nodig zolang
// getAuditLog() een vast aantal regels teruggeeft).
// -----------------------------------------------------------------
let auditLogData = [];

// -----------------------------------------------------------------
// Beheer -> Back-ups (beheerder-only), zie includes/backup.php en
// api/backups.php. Dagelijkse back-up: startDagelijkseBackup() hieronder.
// -----------------------------------------------------------------
function bkGrootte(bytes) {
  if (bytes >= 1048576) return (bytes / 1048576).toFixed(1) + ' MB';
  return Math.max(1, Math.round(bytes / 1024)) + ' kB';
}

function showBackups() {
  setRoute('backups');
  currentPage = 'backups';
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  fetch('api/backups.php', { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(renderBackups)
    .catch(function () { document.getElementById('content').innerHTML = '<p class="empty">' + t('hwLoadError') + '</p>'; });
}

function renderBackups(data) {
  if (!data || data.error) {
    document.getElementById('content').innerHTML = '<h2>' + t('errorLabel') + ': ' + escapeHtml((data && data.error) || '') + '</h2>';
    return;
  }
  const backups = data.backups || [];
  const inst = data.instellingen || { dagelijks: true, bewaardagen: 30, bewaarmaanden: 12 };
  let html = '<h2>' + t('bkTitel') + '</h2>';
  html += '<p class="form-hint">' + t('bkHint') + '</p>';
  html += '<div id="formError" class="login-error" style="display:none;"></div>';
  if (backups.length) {
    html += '<p>' + escapeHtml(tf('bkLaatste', { datum: backups[0].datum })) + '</p>';
    const ouderdomDagen = (Date.now() - new Date(backups[0].datum.replace(' ', 'T')).getTime()) / 86400000;
    if (ouderdomDagen > 2) html += '<div class="login-error" style="display:block;background:#fff3cd;color:#856404;">' + t('bkWaarschuwingOud') + '</div>';
  }

  // Vinkje op een eigen regel over de volle breedte (de lange tekst liep anders over de velden ernaast).
  html += '<div class="edit-section-box"><div class="form-group bk-auto"><label class="inline-check"><input type="checkbox" id="bkDagelijks"' + (inst.dagelijks ? ' checked' : '') + '> ' + t('bkDagelijks') + '</label><p class="form-hint">' + t('bkDagelijksHint') + '</p></div>';
  html += '<div class="edit-grid bk-grid">';
  html += '<div class="form-group"><label>' + t('bkBewaardagen') + '</label><input type="number" id="bkBewaardagen" min="1" max="3650" value="' + inst.bewaardagen + '" style="width:7rem;"></div>';
  html += '<div class="form-group"><label>' + t('bkBewaarmaanden') + '</label><input type="number" id="bkBewaarmaanden" min="0" max="120" value="' + (inst.bewaarmaanden === undefined ? 12 : inst.bewaarmaanden) + '" style="width:7rem;"></div>';
  html += '</div><p class="form-hint">' + escapeHtml(tf('bkSchema', { uren: inst.uurBewarenUren || 48, dagen: inst.bewaardagen, maanden: inst.bewaarmaanden === undefined ? 12 : inst.bewaarmaanden })) + '</p>';
  html += '<div class="edit-actions"><button class="action-btn" id="bkOpslaan">' + t('bkOpslaan') + '</button> <span id="bkOpslaanStatus" class="form-hint"></span></div></div>';

  html += '<div class="edit-actions" style="margin:1rem 0;"><button class="edit-save" id="bkNuMaken">' + t('bkNuMaken') + '</button> <span id="bkMakenStatus" class="form-hint"></span></div>';

  if (!backups.length) {
    html += '<p class="empty">' + t('bkGeen') + '</p>';
  } else {
    html += '<table><tr><th>' + t('bkColDatum') + '</th><th>' + t('bkColSoort') + '</th><th>' + t('bkColVersie') + '</th><th>' + t('bkColGrootte') + '</th><th></th></tr>';
    backups.forEach(function (b) {
      html += '<tr><td>' + escapeHtml(b.datum) + '</td><td>' + escapeHtml(t('bkSoort_' + b.soort)) + (b.laag ? ' <span class="bk-laag bk-laag-' + b.laag + '">' + escapeHtml(t('bkLaag_' + b.laag)) + '</span>' : '') + '</td><td>' + escapeHtml(b.versie || '-') + '</td><td>' + bkGrootte(b.grootte) + '</td>'
        + '<td><a class="action-btn" href="api/backups.php?download=' + encodeURIComponent(b.naam) + '">' + t('bkDownload') + '</a> '
        + '<button class="action-btn bk-herstel" data-naam="' + escapeAttr(b.naam) + '" data-datum="' + escapeAttr(b.datum) + '">' + t('bkTerugzetten') + '</button> '
        + '<button class="action-btn bk-verwijder" data-naam="' + escapeAttr(b.naam) + '" data-datum="' + escapeAttr(b.datum) + '">' + t('bkVerwijderen') + '</button></td></tr>';
    });
    html += '</table>';
  }

  // Back-up uploaden (multipart, api/backups.php?actie=upload).
  html += '<div class="section-title" style="margin-top:2rem;">' + t('bkUploadTitel') + '</div>';
  html += '<p class="form-hint">' + escapeHtml(tf('bkUploadHint', { max: data.uploadMax || '?' })) + '</p>';
  html += '<div class="edit-actions"><input type="file" id="bkUploadBestand" accept=".gz,application/gzip"> <button class="action-btn" id="bkUploadKnop">' + t('bkUploadKnop') + '</button> <span id="bkUploadStatus" class="form-hint"></span></div>';
  document.getElementById('content').innerHTML = html;

  const errorEl = document.getElementById('formError');
  function fout(err) { errorEl.textContent = (err && err.error) || t('somethingWrong'); errorEl.style.display = 'block'; }

  document.getElementById('bkOpslaan').addEventListener('click', function () {
    errorEl.style.display = 'none';
    apiPost('api/backups.php', {
      actie: 'instellingen',
      dagelijks: document.getElementById('bkDagelijks').checked,
      bewaardagen: parseInt(document.getElementById('bkBewaardagen').value, 10),
      bewaarmaanden: parseInt(document.getElementById('bkBewaarmaanden').value, 10),
    }, function (res) {
      if (res && res.success === false) return fout(res);
      document.getElementById('bkOpslaanStatus').textContent = t('bkOpgeslagen');
      setTimeout(showBackups, 600); // bewaarplan opnieuw tonen
    }, fout);
  });
  document.getElementById('bkNuMaken').addEventListener('click', function () {
    const btn = this;
    errorEl.style.display = 'none';
    btn.disabled = true;
    document.getElementById('bkMakenStatus').textContent = t('bkBezig');
    apiPost('api/backups.php', { actie: 'maken' }, function (res) {
      if (res && res.success === false) { btn.disabled = false; document.getElementById('bkMakenStatus').textContent = ''; return fout(res); }
      showBackups();
    }, function (err) { btn.disabled = false; document.getElementById('bkMakenStatus').textContent = ''; fout(err); });
  });
  document.getElementById('bkUploadKnop').addEventListener('click', function () {
    const invoer = document.getElementById('bkUploadBestand');
    if (!invoer.files || !invoer.files[0]) return;
    const btn = this;
    btn.disabled = true;
    errorEl.style.display = 'none';
    const fd = new FormData();
    fd.append('bestand', invoer.files[0]);
    fetch('api/backups.php?actie=upload', { method: 'POST', credentials: 'same-origin', body: fd })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        btn.disabled = false;
        if (!res || res.success === false || res.error) return fout(res);
        document.getElementById('bkUploadStatus').textContent = t('bkGeupload');
        showBackups();
      })
      .catch(function () { btn.disabled = false; fout(null); });
  });
  document.querySelectorAll('.bk-herstel').forEach(function (btn) {
    btn.addEventListener('click', function () { toonHerstelDialoog(this.getAttribute('data-naam'), this.getAttribute('data-datum')); });
  });
  document.querySelectorAll('.bk-verwijder').forEach(function (btn) {
    btn.addEventListener('click', function () {
      if (!confirm(tf('bkVerwijderenBevestig', { datum: this.getAttribute('data-datum') }))) return;
      apiPost('api/backups.php', { actie: 'verwijderen', naam: this.getAttribute('data-naam') }, function (res) {
        if (res && res.success === false) return fout(res);
        showBackups();
      }, fout);
    });
  });
}

// Bevestigingsvenster voor terugzetten: datum overtypen + wachtwoord
// (server-side gecontroleerd, zie api/backups.php actie 'terugzetten').
function toonHerstelDialoog(naam, datum) {
  const dag = String(datum).substring(0, 10);
  const oud = document.getElementById('herstelModal');
  if (oud) oud.remove();
  const m = document.createElement('div');
  m.id = 'herstelModal';
  m.className = 'modal show';
  m.innerHTML = '<div class="modal-content"><h3 style="margin-top:0;">⚠️ ' + escapeHtml(tf('bkHerstelTitel', { datum: datum })) + '</h3>'
    + '<p>' + escapeHtml(tf('bkHerstelUitleg', { datum: datum })) + '</p>'
    + '<div id="herstelFout" class="login-error" style="display:none;"></div>'
    + '<div class="form-group"><label>' + escapeHtml(tf('bkHerstelDatum', { dag: dag })) + '</label><input type="text" id="herstelDatum" autocomplete="off" placeholder="' + escapeAttr(dag) + '"></div>'
    + '<div class="form-group"><label>' + t('bkHerstelWachtwoord') + '</label><input type="password" id="herstelWachtwoord" autocomplete="current-password"></div>'
    + '<p id="herstelStatus" class="form-hint"></p>'
    + '<div class="edit-actions"><button type="button" class="action-btn" id="herstelAnnuleer">' + t('cancel') + '</button> '
    + '<button type="button" class="edit-save" id="herstelOk" style="background:#b91c1c;">' + t('bkHerstelKnop') + '</button></div></div>';
  document.body.appendChild(m);
  document.getElementById('herstelDatum').focus();
  document.getElementById('herstelAnnuleer').addEventListener('click', function () { m.remove(); });
  document.getElementById('herstelOk').addEventListener('click', function () {
    const btn = this;
    const foutEl = document.getElementById('herstelFout');
    foutEl.style.display = 'none';
    btn.disabled = true;
    document.getElementById('herstelAnnuleer').disabled = true;
    document.getElementById('herstelStatus').textContent = t('bkHerstelBezig');
    apiPost('api/backups.php', {
      actie: 'terugzetten', naam: naam,
      bevestiging: document.getElementById('herstelDatum').value,
      wachtwoord: document.getElementById('herstelWachtwoord').value,
    }, function (res) {
      if (!res || res.success === false) {
        btn.disabled = false;
        document.getElementById('herstelAnnuleer').disabled = false;
        document.getElementById('herstelStatus').textContent = '';
        foutEl.textContent = (res && res.error) || t('somethingWrong');
        foutEl.style.display = 'block';
        return;
      }
      alert(tf('bkHersteld', { n: res.tabellen }));
      window.location.reload();
    }, function (err) {
      btn.disabled = false;
      document.getElementById('herstelAnnuleer').disabled = false;
      document.getElementById('herstelStatus').textContent = '';
      foutEl.textContent = (err && err.error) || t('somethingWrong');
      foutEl.style.display = 'block';
    });
  });
}

// Automatische back-up op de achtergrond (api/backup_dagelijks.php): bij het
// laden en daarna elke 10 minuten zolang Stocuro open staat. De server maakt
// er hooguit één per uur, en alleen als er iets veranderd is (v1.1.9).
// Niet-blokkerend, fouten genegeerd (zie het foutlog).
let backupTimer = null;
function startDagelijkseBackup() {
  if (!window.CURRENT_USER || window.CURRENT_USER.rol === 'gast') return;
  function vraag() {
    try {
      fetch('api/backup_dagelijks.php', { method: 'POST', credentials: 'same-origin', keepalive: true }).catch(function () {});
    } catch (e) { /* oude browser zonder keepalive: niet erg */ }
  }
  vraag();
  if (!backupTimer) backupTimer = setInterval(vraag, 10 * 60 * 1000);
}

function showAuditLog() {
  setRoute('audit-log');
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  StocuroRun.withSuccessHandler(renderAuditLog).getAuditLog();
}

function renderAuditLog(data) {
  if (data.error) {
    document.getElementById('content').innerHTML = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('errorLabel') + ': ' + data.error + '</h2>';
    wire('backBtn', goBack);
    return;
  }

  auditLogData = data;

  let html = '<h2>' + t('auditLogTitle') + '</h2>';
  if (data.length === 0) {
    html += '<p class="empty">' + t('alNone') + '</p>';
  } else {
    html += '<p style="color:#999; font-size:13px;">' + tf('alHint', { n: data.length }) + '</p>';
    html += '<input type="text" id="alFilter" placeholder="' + escapeHtml(t('alFilterPlaceholder')) + '" style="margin-bottom:10px; width:100%; max-width:400px;">';
    html += '<div id="alTableWrap"></div>';
  }

  document.getElementById('content').innerHTML = html;
  if (data.length > 0) {
    renderAuditLogTable(auditLogData);
    const filterInput = document.getElementById('alFilter');
    if (filterInput) {
      filterInput.addEventListener('keyup', function () {
        const q = this.value.toLowerCase().trim();
        const gefilterd = q === '' ? auditLogData : auditLogData.filter(item =>
          (item.gebruiker_naam || '').toLowerCase().includes(q) ||
          (item.actie || '').toLowerCase().includes(q) ||
          (item.entiteit_type || '').toLowerCase().includes(q) ||
          (item.details || '').toLowerCase().includes(q)
        );
        renderAuditLogTable(gefilterd);
      });
    }
  }
  wire('backBtn', goBack);
}

function renderAuditLogTable(rows) {
  let html = '<table><tr><th>' + t('colDate') + '</th><th>' + t('colTime') + '</th><th>' + t('colUser') + '</th><th>' + t('colAction') + '</th><th>' + t('colEntity') + '</th><th>' + t('colDetails') + '</th></tr>';
  rows.forEach(item => {
    const entiteit = [item.entiteit_type, item.entiteit_id].filter(Boolean).join(' #');
    html += '<tr><td>' + escapeHtml(item.datum) + '</td><td>' + escapeHtml(item.tijd) + '</td><td>' + escapeHtml(item.gebruiker_naam || '') + '</td><td>' + escapeHtml(item.actie || '') + '</td><td>' + escapeHtml(entiteit) + '</td><td>' + escapeHtml(item.details || '') + '</td></tr>';
  });
  html += '</table>';
  document.getElementById('alTableWrap').innerHTML = html;
}

// -----------------------------------------------------------------
// "Onbekende Producten": barcodes die tijdens een scan
// niet herkend werden, met de omschrijving die de scanner ervoor heeft
// ingevuld -- zie includes/onbekende_scans.php. "Afronden" gebeurt door
// het artikel daadwerkelijk aan te maken (Artikel Toevoegen, EAN
// vooringevuld); addArtikel() meldt dat succes vanzelf terug bij
// api/onbekende_scans.php, dus hier geen aparte "markeer als
// afgehandeld"-knop nodig.
// -----------------------------------------------------------------
// -----------------------------------------------------------------
// Producten samenvoegen (v1.1.10): een (tijdelijk) product opgaan in een
// bestaand product. Boekingen en historie gaan mee, de EAN wordt een
// alternatieve barcode van het bestaande product. Zie includes/samenvoegen.php.
// -----------------------------------------------------------------
function openSamenvoegen(bron, naAfloop) {
  const oud = document.getElementById('svModal');
  if (oud) oud.remove();
  const m = document.createElement('div');
  m.className = 'modal show';
  m.id = 'svModal';
  m.innerHTML = '<div class="modal-content sv-venster"><span class="modal-close" id="svSluit">&times;</span>'
    + '<h3 style="margin-top:0">' + t('svTitel') + '</h3>'
    + '<div class="sv-bron">' + escapeHtml(tf('svBron', { naam: bron.naam })) + ' <code>' + escapeHtml(bron.ean) + '</code></div>'
    + '<label for="svZoek" id="svZoekLabel">' + t('svZoekLabel') + '</label><input type="text" id="svZoek" autocomplete="off" placeholder="' + escapeAttr(t('svZoekPlaceholder')) + '">'
    + '<div class="sv-resultaten" id="svResultaten"><p class="form-hint">' + t('loading') + '</p></div>'
    + '<div id="svVoorbeeld"></div><div id="svFout" class="login-error" style="display:none"></div></div>';
  document.body.appendChild(m);
  function sluit() { m.remove(); }
  document.getElementById('svSluit').addEventListener('click', sluit);
  m.addEventListener('click', function (e) { if (e.target === m) sluit(); });
  const zoek = document.getElementById('svZoek');
  zoek.focus();
  let lijst = [];
  fetch('api/product_list.php', { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) {
    lijst = (Array.isArray(d) ? d : (d.producten || d.items || [])).filter(function (p) { return p.ean !== bron.ean; });
    toonResultaten();
  }).catch(function () { document.getElementById('svResultaten').innerHTML = '<p class="empty">' + t('hwLoadError') + '</p>'; });
  function toonResultaten() {
    const q = zoek.value.toLowerCase().trim();
    const woorden = q.split(/\s+/).filter(Boolean);
    const hits = !woorden.length ? [] : lijst.filter(function (p) {
      const tekst = [p.naam, p.ean, p.merk, p.artikelref, p.producent].join(' ').toLowerCase();
      return woorden.every(function (w) { return tekst.indexOf(w) !== -1; });
    }).slice(0, 12);
    document.getElementById('svResultaten').innerHTML = !woorden.length ? '<p class="form-hint">' + t('svTypHint') + '</p>'
      : (!hits.length ? '<p class="empty">' + t('svGeenHits') + '</p>' : hits.map(function (p) {
        return '<button type="button" class="sv-hit" data-ean="' + escapeAttr(p.ean) + '"><b>' + escapeHtml(p.naam) + '</b><span>' + escapeHtml([p.ean, p.categorie, p.merk].filter(Boolean).join(' · ')) + '</span></button>';
      }).join(''));
    document.querySelectorAll('#svResultaten .sv-hit').forEach(function (b) { b.addEventListener('click', function () { kies(this.getAttribute('data-ean')); }); });
  }
  zoek.addEventListener('input', toonResultaten);
  function kies(doelEan) {
    const vak = document.getElementById('svVoorbeeld');
    vak.innerHTML = '<p>' + t('loading') + '</p>';
    fetch('api/samenvoegen.php?bron=' + encodeURIComponent(bron.ean) + '&doel=' + encodeURIComponent(doelEan), { credentials: 'same-origin' })
      .then(function (r) { return r.json(); }).then(function (v) {
        if (v.error) { vak.innerHTML = '<div class="login-error" style="display:block">' + escapeHtml(v.error) + '</div>'; return; }
        const VELD = { doos_ean: t('svVeldDoos'), logistiek_code: t('svVeldLogistiek'), artikelref: t('svVeldArtikelref'), merk: t('colMerk'), producent: t('colManufacturer'), foto_link: t('svVeldFoto'), foto: t('svVeldFoto') };
        let h = '<div class="sv-plan"><div class="sv-pijl"><div class="sv-kaart weg"><small>' + t('svVerdwijnt') + '</small><b>' + escapeHtml(v.bron.naam) + '</b><code>' + escapeHtml(v.bron.ean) + '</code></div>'
          + '<span>➜</span><div class="sv-kaart blijft"><small>' + t('svBlijft') + '</small><b>' + escapeHtml(v.doel.naam) + '</b><code>' + escapeHtml(v.doel.ean) + '</code></div></div><ul class="sv-lijst">';
        h += '<li>🏷️ ' + escapeHtml(tf('svWordtAlt', { ean: v.bron.ean, naam: v.doel.naam })) + '</li>';
        v.tellingen.forEach(function (tt) { h += '<li>➡️ ' + escapeHtml(tt.aantal + ' ' + tt.label) + ' ' + escapeHtml(t('svGaanMee')) + '</li>'; });
        if (v.voorraad.length) h += '<li>📦 ' + escapeHtml(t('svVoorraadMee')) + ' ' + escapeHtml(v.voorraad.map(function (x) { return x.locatie + ' ' + x.huidig; }).join(', ')) + '</li>';
        v.plekken.mee.forEach(function (x) { h += '<li>📍 ' + escapeHtml(t('svPlekMee')) + ' ' + escapeHtml(x) + '</li>'; });
        v.plekken.vervalt.forEach(function (x) { h += '<li class="let">📍 ' + escapeHtml(t('svPlekVervalt')) + ' ' + escapeHtml(x) + '</li>'; });
        v.velden.forEach(function (f) {
          if (f.actie === 'gelijk') return;
          const uitleg = f.veld === 'foto' ? t(f.actie === 'mee' ? 'svFotoMee' : 'svFotoVervalt')
            : (VELD[f.veld] || f.veld) + ': ' + f.waarde + ' ' + (f.actie === 'mee' ? t('svVeldMee') : tf('svVeldVervalt', { doel: f.doelWaarde || '' }));
          h += '<li class="' + (f.actie === 'vervalt' ? 'let' : '') + '">' + (f.actie === 'mee' ? '✅ ' : '⚠️ ') + escapeHtml(uitleg) + '</li>';
        });
        v.waarschuwingen.forEach(function (w) { h += '<li class="let">⚠️ ' + escapeHtml(w) + '</li>'; });
        h += '</ul><p class="form-hint">' + t('svBackupHint') + '</p>'
          + '<div class="modal-buttons"><button type="button" class="action-btn" id="svTerug">' + t('svAnderProduct') + '</button><button type="button" class="edit-save" id="svUitvoeren">' + t('svUitvoeren') + '</button></div></div>';
        vak.innerHTML = h;
        const zoekDelen = [document.getElementById('svResultaten'), zoek, document.getElementById('svZoekLabel')];
        zoekDelen.forEach(function (el) { el.style.display = 'none'; });
        document.getElementById('svTerug').addEventListener('click', function () { vak.innerHTML = ''; zoekDelen.forEach(function (el) { el.style.display = ''; }); zoek.focus(); });
        document.getElementById('svUitvoeren').addEventListener('click', function () {
          const knop = this;
          knop.disabled = true; knop.textContent = t('svBezig');
          apiPost('api/samenvoegen.php', { bron: bron.ean, doel: v.doel.ean }, function (res) {
            if (!res || res.success === false) { knop.disabled = false; knop.textContent = t('svUitvoeren'); const f = document.getElementById('svFout'); f.textContent = (res && res.error) || t('somethingWrong'); f.style.display = 'block'; return; }
            sluit();
            alert(tf('svKlaar', { naam: res.doelNaam }));
            if (naAfloop) naAfloop(res); else showProductDetail(res.doelEan);
          }, function (err) { knop.disabled = false; knop.textContent = t('svUitvoeren'); const f = document.getElementById('svFout'); f.textContent = (err && err.error) || t('somethingWrong'); f.style.display = 'block'; });
        });
      });
  }
}

// Onbekend product verwijderen met alle scangegevens (v1.1.10), zie
// includes/onbekend_verwijderen.php. Eerst een voorbeeld van wat er
// verdwijnt, dan pas verwijderen.
function openOnbekendVerwijderen(ean) {
  const oud = document.getElementById('ovModal');
  if (oud) oud.remove();
  const m = document.createElement('div');
  m.className = 'modal show';
  m.id = 'ovModal';
  m.innerHTML = '<div class="modal-content sv-venster"><span class="modal-close" id="ovSluit">&times;</span><h3 style="margin-top:0">' + t('ovTitel') + '</h3><div id="ovInhoud"><p>' + t('loading') + '</p></div><div id="ovFout" class="login-error" style="display:none"></div></div>';
  document.body.appendChild(m);
  function sluit() { m.remove(); }
  document.getElementById('ovSluit').addEventListener('click', sluit);
  m.addEventListener('click', function (e) { if (e.target === m) sluit(); });
  fetch('api/onbekend_verwijderen.php?ean=' + encodeURIComponent(ean), { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (v) {
    const vak = document.getElementById('ovInhoud');
    if (v.error) { vak.innerHTML = '<div class="login-error" style="display:block">' + escapeHtml(v.error) + '</div>'; return; }
    let h = '<div class="sv-kaart weg" style="margin-bottom:0.7rem"><small>' + t('svVerdwijnt') + '</small><b>' + escapeHtml(v.naam || t('ovGeenProduct')) + '</b><code>' + escapeHtml(v.ean) + '</code></div><ul class="sv-lijst">';
    v.tellingen.forEach(function (tt) { h += '<li>🗑️ ' + escapeHtml(tt.aantal + ' ' + tt.label) + '</li>'; });
    if (v.voorraad.length) h += '<li class="let">📦 ' + escapeHtml(t('ovVoorraadWeg')) + ' ' + escapeHtml(v.voorraad.map(function (x) { return x.locatie + ' ' + x.huidig; }).join(', ')) + '</li>';
    h += '</ul><p class="form-hint">' + t('ovHint') + '</p>'
      + '<div class="modal-buttons"><button type="button" class="action-btn" id="ovAnnuleer">' + t('rtCancel') + '</button><button type="button" class="edit-save ov-rood" id="ovDoe">' + t('ovDoe') + '</button></div>';
    vak.innerHTML = h;
    document.getElementById('ovAnnuleer').addEventListener('click', sluit);
    document.getElementById('ovDoe').addEventListener('click', function () {
      const knop = this;
      knop.disabled = true; knop.textContent = t('svBezig');
      apiPost('api/onbekend_verwijderen.php', { ean: v.ean }, function (res) {
        if (!res || res.success === false) { knop.disabled = false; knop.textContent = t('ovDoe'); const f = document.getElementById('ovFout'); f.textContent = (res && res.error) || t('somethingWrong'); f.style.display = 'block'; return; }
        sluit();
        showOnbekendeProducten();
      }, function (err) { knop.disabled = false; knop.textContent = t('ovDoe'); const f = document.getElementById('ovFout'); f.textContent = (err && err.error) || t('somethingWrong'); f.style.display = 'block'; });
    });
  }).catch(function () { document.getElementById('ovInhoud').innerHTML = '<p class="empty">' + t('hwLoadError') + '</p>'; });
}

function showOnbekendeProducten() {
  setRoute('onbekende-producten');
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  StocuroRun.withSuccessHandler(renderOnbekendeProducten).getOnbekendeScans();
}

function renderOnbekendeProducten(data) {
  if (data.error) {
    document.getElementById('content').innerHTML = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('errorLabel') + ': ' + data.error + '</h2>';
    wire('backBtn', goBack);
    return;
  }

  const magOpschonen = !(window.CURRENT_USER && window.CURRENT_USER.is_scanaccount == 1);
  let html = '<h2>' + t('unknownProducts') + '</h2>';
  html += '<p class="form-hint">' + t('opHint') + '</p>';
  if (data.length === 0) {
    html += '<p class="empty">' + t('opNone') + '</p>';
  } else {
    html += '<table><tr><th>' + t('colEan') + '</th><th>' + t('onbOmschrijvingen') + '</th><th>' + t('colLocation') + '</th><th>' + t('tkKeerGezien') + '</th><th>' + t('opLastSeen') + '</th><th></th></tr>';
    data.forEach(function (item) {
      // Sinds onbekende regels meteen
      // een echt artikel krijgen (zie maakArtikelenVoorOnbekendeRegels()
      // in includes/transacties.php), bestaat dat artikel hier vrijwel
      // altijd al -- heeftArtikel bepaalt of de knop naar BEWERKEN van dat
      // bestaande artikel gaat (het normale geval) of, als vangnet voor
      // een oudere melding van vóór deze migratie, naar het
      // aanmaakformulier.
      const knopLabel = item.heeftArtikel ? t('opAfronden') : t('opMaakArtikel');
      const knopClass = item.heeftArtikel ? 'op-bewerk-btn' : 'op-maak-artikel-btn';
      html += '<tr><td><code>' + escapeHtml(item.ean) + '</code></td><td>' + escapeHtml(item.omschrijvingen.join('; ') || '-') + '</td>'
        + '<td>' + escapeHtml(item.locaties.join(', ') || '-') + '</td><td>' + item.aantalKeerGezien + '</td>'
        + '<td>' + escapeHtml(String(item.laatstGezien).substring(0, 16)) + '</td>'
        + '<td><button class="action-btn ' + knopClass + '" data-ean="' + escapeAttr(item.ean) + '">' + knopLabel + '</button>'
        + (item.heeftArtikel ? ' <button class="action-btn op-koppel-btn" data-ean="' + escapeAttr(item.ean) + '" data-naam="' + escapeAttr(item.omschrijvingen[0] || item.ean) + '">' + t('svKoppelKnop') + '</button>' : '')
        + (magOpschonen ? ' <button class="action-btn op-verwijder-btn" data-ean="' + escapeAttr(item.ean) + '">' + t('ovKnop') + '</button>' : '')
        + '</td></tr>';
    });
    html += '</table>';
  }

  document.getElementById('content').innerHTML = html;
  wire('backBtn', goBack);
  document.querySelectorAll('.op-bewerk-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      // Dit product bestaat al (met de omschrijving als
      // tijdelijke naam) -- rechtstreeks naar het bewerkscherm, met
      // vanuitOnbekendeProducten=true zodat na opslaan weer hierheen
      // teruggekeerd wordt (er staan vaak meerdere te wachten).
      showProductEdit(this.getAttribute('data-ean'), true);
    });
  });
  document.querySelectorAll('.op-verwijder-btn').forEach(function (btn) {
    btn.addEventListener('click', function () { openOnbekendVerwijderen(this.getAttribute('data-ean')); });
  });
  document.querySelectorAll('.op-koppel-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      openSamenvoegen({ ean: this.getAttribute('data-ean'), naam: this.getAttribute('data-naam') }, function () { showOnbekendeProducten(); });
    });
  });
  document.querySelectorAll('.op-maak-artikel-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      // Vangnet voor een oudere openstaande melding waarvoor er
      // (uitzonderlijk) nog geen artikel bestaat -- zelfde
      // aanmaakformulier-route als voorheen.
      showArtikelToevoegen(this.getAttribute('data-ean'), null, null, true);
    });
  });
}

function openBestellingModal(ean, naam, aantal) {
  document.getElementById('modalEan').value = ean;
  document.getElementById('modalProduct').value = naam;
  document.getElementById('modalAantal').value = aantal;
  document.getElementById('modalKanaal').value = 'OBZ';
  document.getElementById('modalOpmerking').value = '';
  // "Besteld door" is geen vrij veld
  // meer -- de server zet dit altijd op de ingelogde gebruiker (zie
  // api/bestelling.php), dezelfde aanpak als bij de eenmalige bestelling
  // (renderEenmaligeBestellingForm()). Alleen nog een informatieve regel.
  const hintEl = document.getElementById('modalBestellerHint');
  if (hintEl) hintEl.textContent = besteldDoorHint();
  document.getElementById('bestelModal').classList.add('show');
}

function submitBestelling() {
  const ean = document.getElementById('modalEan').value;
  const aantal = document.getElementById('modalAantal').value;
  const kanaal = document.getElementById('modalKanaal').value;
  const opmerking = document.getElementById('modalOpmerking').value;

  StocuroRun.withSuccessHandler(function(result) {
    if (result.success) {
      alert(result.message);
      document.getElementById('bestelModal').classList.remove('show');
      // ShowBestellers() was hier het verweesde,
      // pre-consolidatie scherm -- zie de toelichting bij showBestellers()
      // hierboven.
      showBestellingen();
    } else {
      alert(t('omErrorPrefix') + result.error);
    }
  }).submitHandmatigeBestellingen(ean, aantal, kanaal, opmerking);
}

function escapeHtml(text) {
  const map = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' };
  return String(text).replace(/[&<>"']/g, m => map[m]);
}

function escapeAttr(text) {
  return String(text).replace(/"/g, '&quot;');
}

// Gedeelde CSV-export: puur client-side (data staat al in het geheugen van
// het scherm), geen apart server-endpoint nodig. Puntkomma als scheiding
// -- dat is wat Excel-NL (komma als decimaalteken) standaard verwacht bij
// het openen van een .csv-bestand, en deze app is primair voor
// Nederlandse ziekenhuizen. BOM vooraan zodat Excel de UTF-8-tekens
// (bv. é, €) goed interpreteert i.p.v. als Latin-1 te lezen.
function csvCel(waarde) {
  const s = waarde === null || waarde === undefined ? '' : String(waarde);
  if (/[;"\n\r]/.test(s)) {
    return '"' + s.replace(/"/g, '""') + '"';
  }
  return s;
}

function exporteerAlsCsv(bestandsnaam, headers, rijen) {
  const csv = [headers].concat(rijen).map(rij => rij.map(csvCel).join(';')).join('\r\n');
  const blob = new Blob(['﻿' + csv], { type: 'text/csv;charset=utf-8;' });
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = bestandsnaam;
  document.body.appendChild(a);
  a.click();
  document.body.removeChild(a);
  URL.revokeObjectURL(url);
}

// Modal event listeners
document.getElementById('modalCloseBtn').addEventListener('click', function() {
  document.getElementById('bestelModal').classList.remove('show');
});
document.getElementById('modalCancelBtn').addEventListener('click', function() {
  document.getElementById('bestelModal').classList.remove('show');
});
document.getElementById('modalSaveBtn').addEventListener('click', submitBestelling);

document.getElementById('photoModalCloseBtn').addEventListener('click', closePhotoModal);
document.getElementById('photoModal').addEventListener('click', function(e) {
  if (e.target === this) closePhotoModal();
});

// =======================================================================
// NIEUW t.o.v. de oude Apps Script-versie: invoerformulieren die de vier
// Google Forms vervangen (migratieplan hoofdstuk 6), plus gebruikersbeheer
// (hoofdstuk 9). Deze roepen de nieuwe /api-endpoints rechtstreeks aan
// met fetch() -- geen StocuroRun-shim nodig, want dit zijn geen
// functies die in de oude Apps Script-versie bestonden.
// =======================================================================

// ("Alleen JPG, PNG of WEBP-afbeeldingen
// zijn toegestaan" bleef Nederlands in de foutmelding): PHP-endpoints
// hebben geen begrip van CURRENT_LANG en geven foutmeldingen dus altijd in
// het Nederlands terug (zie bijv. includes/upload.php::decodeFotoDataUrl()).
// De meeste van die meldingen zijn dynamisch (PDO/exception-tekst, met
// namen/aantallen erin) en dus niet vooraf te vertalen, maar een paar
// vaste, veelgebruikte validatiemeldingen wél -- die worden hier vertaald
// vlak voordat een apiPost()-foutcallback ze te zien krijgt, zodat alle
// bestaande onError-handlers (alert(err.error)/errorEl.textContent =
// err.error) ongewijzigd kunnen blijven. Onbekende/dynamische meldingen
// vallen gewoon terug op de ruwe (Nederlandse) tekst.
var API_ERROR_LABEL_KEYS = {
  'Alleen JPG, PNG of WEBP-afbeeldingen zijn toegestaan': 'apiErrAfbeeldingType',
  'Geen geldige afbeelding ontvangen': 'apiErrAfbeeldingOngeldig',
  'Kon de afbeelding niet lezen': 'apiErrAfbeeldingOnleesbaar',
  'Bestand is geen geldige afbeelding': 'apiErrAfbeeldingGeenAfbeelding',
};
function apiErrorLabel(raw) {
  var key = API_ERROR_LABEL_KEYS[String(raw || '')];
  return key ? t(key) : raw;
}

// Personeelspas op het gedeelde scanaccount (zie includes/scanaccount.php):
// antwoordt een scan-endpoint met pasNodig, dan vraagt toonPasDialoog() om
// de pas en wordt hetzelfde verzoek opnieuw verstuurd met 'pas' erbij. De
// pas blijft geldig voor de vervolgstappen van DEZELFDE scanronde
// (omschrijvingen voor onbekende barcodes, lotnummers, inventarisatie
// Controleren -> Opslaan) en wordt gewist zodra de ronde geslaagd is of
// er naar een ander scherm wordt genavigeerd (setRoute()).
let scanrondePas = null;

function toonPasDialoog(melding, onPas, onAnnuleer) {
  const oud = document.getElementById('pasModal');
  if (oud) oud.remove();
  const m = document.createElement('div');
  m.id = 'pasModal';
  m.className = 'modal show';
  m.innerHTML = '<div class="modal-content"><h3 style="margin-top:0;">🪪 ' + t('pasTitel') + '</h3>'
    + '<p>' + escapeHtml(melding || t('pasHint')) + '</p>'
    + '<div class="form-group"><input type="text" id="pasInput" autocomplete="off" autocapitalize="none" style="width:100%;font-size:1.2rem;" placeholder="' + escapeAttr(t('pasPlaceholder')) + '"></div>'
    // Pas niet bij de hand (v1.1.9): naam kiezen uit de lijst van collega's.
    + '<div class="form-group pas-naam"><label for="pasNaam">' + t('pasNaamLabel') + '</label>'
    + '<input type="text" id="pasNaam" list="pasNaamLijst" autocomplete="off" style="width:100%;" placeholder="' + escapeAttr(t('pasNaamPlaceholder')) + '">'
    + '<datalist id="pasNaamLijst"></datalist><div class="login-error" id="pasNaamFout" style="display:none;margin-top:0.4rem"></div></div>'
    + '<div class="edit-actions"><button type="button" class="action-btn" id="pasAnnuleer">' + t('cancel') + '</button> '
    + '<button type="button" class="edit-save" id="pasOk">' + t('pasOk') + '</button></div></div>';
  document.body.appendChild(m);
  const input = document.getElementById('pasInput');
  const naamInput = document.getElementById('pasNaam');
  let namen = [];
  fetch('api/scanronde_namen.php', { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (lijst) {
    namen = Array.isArray(lijst) ? lijst : [];
    const dl = document.getElementById('pasNaamLijst');
    if (dl) dl.innerHTML = namen.map(function (n) { return '<option value="' + escapeAttr(n) + '">'; }).join('');
  }).catch(function () {});
  input.focus();
  function klaar() {
    const code = input.value.trim();
    const naam = naamInput.value.trim();
    if (!code && naam) {
      const gevonden = namen.find(function (n) { return n.toLowerCase() === naam.toLowerCase(); });
      if (!gevonden) {
        const f = document.getElementById('pasNaamFout');
        f.textContent = t('pasNaamOnbekend');
        f.style.display = 'block';
        naamInput.focus();
        return;
      }
      m.remove();
      onPas('naam:' + gevonden);
      return;
    }
    if (!code) { input.focus(); return; }
    m.remove();
    onPas(code);
  }
  input.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); klaar(); } });
  naamInput.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); klaar(); } });
  document.getElementById('pasOk').addEventListener('click', klaar);
  document.getElementById('pasAnnuleer').addEventListener('click', function () { m.remove(); onAnnuleer(); });
}

function apiPost(url, body, onSuccess, onError) {
  const isScanronde = body && typeof body === 'object' && body.gs1_raw !== undefined;
  if (isScanronde && scanrondePas && body.pas === undefined) {
    body = Object.assign({}, body, { pas: scanrondePas });
  }
  fetch(url, {
    method: 'POST',
    credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(body),
  })
    .then(function (r) {
      if (r.status === 401) { window.location.href = 'login.php'; throw new Error('Not logged in'); }
      // Bugfix: dit las voorheen altijd meteen r.json(), wat bij
      // een PHP fatal error (lege response-body, geen JSON) de rauwe, cryptische
      // browserfout ("Unexpected end of JSON input") liet doorsijpelen i.p.v.
      // een bruikbare melding -- zelfde probleem, en zelfde oplossing, als de
      // r.text()-aanpak hierboven in callApi(). Eerst de body als tekst lezen,
      // dan pas proberen te parsen als JSON, zodat we bij een lege/HTML-body
      // een duidelijke fout kunnen tonen i.p.v. de kale browsermelding.
      return r.text().then(function (bodyText) {
        let data;
        try {
          data = bodyText ? JSON.parse(bodyText) : {};
        } catch (e) {
          throw new Error('Invalid JSON response from ' + url + (bodyText ? ' -- ' + bodyText.slice(0, 300) : ' (empty response -- check the PHP error log)'));
        }
        return { ok: r.ok, data: data };
      });
    })
    .then(function (res) {
      if (res.data && res.data.pasNodig) {
        toonPasDialoog(res.data.error, function (code) {
          scanrondePas = code;
          apiPost(url, Object.assign({}, body, { pas: code }), onSuccess, onError);
        }, function () {
          scanrondePas = null;
          if (onError) onError({ error: t('pasGeannuleerd') });
        });
        return;
      }
      if (res.ok && isScanronde && res.data && res.data.success === true && body.actie !== 'voorbeeld') {
        scanrondePas = null;
      }
      if (res.ok) { if (onSuccess) onSuccess(res.data); }
      else {
        // Vertaal een bekende, vaste backend-foutmelding (zie
        // API_ERROR_LABEL_KEYS/apiErrorLabel() hierboven) vlak voordat de
        // ~20 bestaande onError-handlers (alert(err.error)/...) hem te zien
        // krijgen -- onbekende/dynamische meldingen blijven ongewijzigd.
        if (onError) {
          var errData = res.data;
          if (errData && typeof errData === 'object' && errData.error) {
            errData = Object.assign({}, errData, { error: apiErrorLabel(errData.error) });
          }
          onError(errData);
        }
      }
    })
    .catch(function (err) { if (onError) onError({ error: err.message }); });
}

/**
 * Als een scanformulier onbekende
 * barcodes tegenkomt, wordt er NIETS geboekt (blokkerend, alles-of-niets)
 * totdat er per onbekende regel een korte omschrijving is ingevuld -- zie
 * splitsBekendOnbekend()/ontbrekendeOmschrijvingen() in
 * includes/transacties.php. Deze functie zet, in een leeg containerdiv
 * dat elk scanformulier al in zijn HTML heeft staan (vlak boven de
 * submit-knop), één tekstveld per onbekende regel neer -- de rest van
 * het al ingevulde formulier (locatie/specialist/opmerking/...) blijft
 * gewoon staan. Bij "Opnieuw indienen" roept dit $onIndienen aan met een
 * map ruwe regel -> omschrijving, die de aanroeper samen met de rest van
 * de formuliervelden opnieuw naar de server stuurt.
 */
// $toonLotloosCheckbox: alleen aangezet door Ontvangst/Verbruik (zie
// renderScanOntvangstForm()/renderScanVerbruikForm()) -- op die twee
// schermen kan een nieuw aangemaakt product meteen op lot_tracking =
// 'zonder_lot' gezet worden (zie includes/transacties.php::
// maakArtikelenVoorOnbekendeRegels()), de andere aanroepers van dit
// gedeelde paneel (Verplaatsing/Retournering/Tellen/Eenmalige Bestelling)
// kennen dit begrip niet en laten het vinkje dus weg.
// Productcode (GTIN) uit een scanregel, om scans van hetzelfde product te
// groeperen (v1.1.10): GS1 met (01)/01 vooraan, of een kale EAN/GTIN.
// Lukt dat niet, dan is de regel zelf de sleutel (dan wordt er niets
// gegroepeerd, zoals voorheen).
function onbGroepSleutel(regel) {
  let r = String(regel).trim().replace(/^\][A-Za-z]\d/, '');
  let m = r.match(/^\(01\)\s*(\d{14})/) || r.match(/^01(\d{14})/);
  if (m) return m[1];
  if (/^\d{8}$|^\d{12,14}$/.test(r)) return r.padStart(14, '0');
  return r;
}

function toonOnbekendeBarcodesPaneel(containerId, onbekendeRegels, onIndienen, toonLotloosCheckbox) {
  const container = document.getElementById(containerId);
  if (!container) return;

  // Eén omschrijving per product, niet per scan (v1.1.10): tien scans van
  // dezelfde nieuwe barcode (elk met een eigen lot of serienummer) geven
  // één invulveld; de omschrijving geldt voor al die scans.
  const groepen = [];
  const perSleutel = {};
  onbekendeRegels.forEach(function (regel) {
    const k = onbGroepSleutel(regel);
    if (!perSleutel[k]) { perSleutel[k] = { sleutel: k, regels: [] }; groepen.push(perSleutel[k]); }
    if (perSleutel[k].regels.indexOf(regel) === -1) perSleutel[k].regels.push(regel);
    perSleutel[k].aantal = (perSleutel[k].aantal || 0) + 1;
  });

  let html = '<div class="login-error" style="display:block; background:#fff8e1; border-color:#f5a623; color:#333;">';
  html += '<strong>' + t('onbTitel') + '</strong><p>' + t('onbUitleg') + '</p>';
  groepen.forEach(function (g, i) {
    const toon = /^\d{14}$/.test(g.sleutel) ? g.sleutel : (g.sleutel.length > 60 ? g.sleutel.substring(0, 60) + '...' : g.sleutel);
    html += '<div class="form-group"><label><code>' + escapeHtml(toon) + '</code>'
      + (g.aantal > 1 ? ' <span class="onb-aantal">' + escapeHtml(tf('onbAantalScans', { n: g.aantal })) + '</span>' : '') + '</label>';
    html += '<input type="text" class="onb-omschrijving-input" data-groep="' + i + '" placeholder="' + escapeAttr(t('onbPlaceholder')) + '"></div>';
    if (toonLotloosCheckbox) {
      html += '<label class="inline-check"><input type="checkbox" class="onb-lotloos-check" data-groep="' + i + '"> ' + t('onbLotloos') + '</label>';
    }
  });
  html += '<button type="button" class="edit-save" id="onbIndienBtn">' + t('onbIndienen') + '</button>';
  html += '</div>';
  container.innerHTML = html;
  const eerste = container.querySelector('.onb-omschrijving-input');
  if (eerste) eerste.focus();

  document.getElementById('onbIndienBtn').addEventListener('click', function () {
    // De server verwacht per scanregel een omschrijving: elke regel van de
    // groep krijgt dezelfde.
    const omschrijvingen = {};
    document.querySelectorAll('.onb-omschrijving-input').forEach(function (inp) {
      groepen[+inp.getAttribute('data-groep')].regels.forEach(function (r) { omschrijvingen[r] = inp.value; });
    });
    const lotloos = {};
    document.querySelectorAll('.onb-lotloos-check').forEach(function (chk) {
      if (chk.checked) groepen[+chk.getAttribute('data-groep')].regels.forEach(function (r) { lotloos[r] = true; });
    });
    onIndienen(omschrijvingen, lotloos);
  });
}

/**
 * Koppelt een "scan de barcode"-tekstveld aan een bestaand lot- en
 * vervaldatum-veld: zodra er in $scanEl een barcode wordt gescand (Enter,
 * zoals een barcodescanner na elke scan stuurt) of het veld verliest de
 * focus, wordt die ÉÉN regel naar de server gestuurd om 'm te parsen
 * (api/gs1_parse.php -- hergebruikt dezelfde parseGS1Raw()/
 * pasGs1CorrectieToe() als een echte scan, geen losse JS-herimplementatie
 * die uit de pas kan gaan lopen met de server-side parser), en vult bij
 * succes $lotEl/$datumEl in. Puur een invulgemak -- $lotEl/$datumEl blijven
 * normale, los bewerkbare velden; de aanroeper leest alsnog gewoon die
 * twee velden uit bij het opslaan/indienen, niet het scanveld zelf.
 *
 * Gedeeld door toonLotOntbrekendPaneel() (Ontvangst/Verbruik) en het
 * lot-correctieformulier op de productdetailpagina (renderProductDetail()).
 */
function wireGs1LotScanInput(scanEl, lotEl, datumEl) {
  if (!scanEl || !lotEl || !datumEl) return;
  // Idempotent: deze rij kan meerdere keren open/dicht geklikt worden
  // (zie .lot-edit-btn hierboven) zonder dat het scanveld opnieuw uit de
  // DOM verwijderd wordt -- zonder deze vlag zou elke her-opening een
  // extra paar listeners stapelen, met dubbele API-aanroepen per scan.
  if (scanEl.dataset.gs1LotScanWired) return;
  scanEl.dataset.gs1LotScanWired = '1';

  function verwerk() {
    const raw = scanEl.value.trim();
    if (!raw) return;
    callApi('parseGs1Scan', [raw], function (result) {
      if (result && result.success && (result.lot || result.vervaldatum_sql)) {
        if (result.lot) lotEl.value = result.lot;
        if (result.vervaldatum_sql) datumEl.value = result.vervaldatum_sql;
      }
      scanEl.value = '';
      scanEl.focus();
    }, function () {
      // Stil falen -- dit is een invulgemak, geen verplichte stap; de
      // handmatige velden blijven gewoon bruikbaar als dit misgaat.
      scanEl.value = '';
    });
  }

  scanEl.addEventListener('keydown', function (e) {
    if (e.key === 'Enter') { e.preventDefault(); verwerk(); }
  });
  scanEl.addEventListener('blur', verwerk);
}

/**
 * Toont één invoerveld per regel die includes/transacties.php::
 * verwerkScan() blokkeerde omdat er geen lotnummer in de scan zat voor
 * een product dat er normaal wel een heeft (zie isLotVerwacht() in
 * includes/voorraad.php) -- zelfde twee-fase-patroon als
 * toonOnbekendeBarcodesPaneel() hierboven: er is nog NIETS geboekt,
 * $onIndienen stuurt de scan opnieuw in met de aangevulde keuzes.
 *
 * Per regel altijd drie manieren om 'm op te lossen, die allemaal
 * uiteindelijk hetzelfde lot-/vervaldatumveld vullen (zie
 * wireGs1LotScanInput() hierboven): de juiste barcode scannen, kiezen uit
 * de lotten die nu op die locatie op voorraad staan (alleen bij Verbruik,
 * p.lotenOpVoorraad), of handmatig intypen -- plus een "echt geen
 * lotnummer"-vinkje voor als de verpakking er daadwerkelijk geen heeft.
 */
function toonLotOntbrekendPaneel(containerId, lotProblemen, onIndienen) {
  const container = document.getElementById(containerId);
  if (!container) return;

  // data-regel is de ruwe scanregel zelf (willekeurige tekst, kan in
  // theorie aanhalingstekens bevatten) -- hier gebruikt om 'm veilig in een
  // attribuut-CSS-selector te zetten bij het terugvinden van de bijbehorende
  // velden.
  function regelSelector(regel) {
    return '[data-regel="' + regel.replace(/"/g, '\\"') + '"]';
  }

  let html = '<div class="login-error" style="display:block; background:#fff8e1; border-color:#f5a623; color:#333;">';
  html += '<strong>' + t('lotTitel') + '</strong><p>' + t('lotUitleg') + '</p>';
  lotProblemen.forEach(function (p) {
    html += '<div class="form-group" style="border-top:1px solid #eee; padding-top:10px;"><label>' + escapeHtml(p.naam) + ' <code>' + escapeHtml(p.ean) + '</code></label>';

    html += '<div class="form-group"><label>' + t('gs1LotScanLabel') + '</label><input type="text" class="lot-gs1-scan-input" data-regel="' + escapeAttr(p.line) + '" placeholder="' + escapeAttr(t('gs1LotScanPlaceholder')) + '"></div>';

    if (p.lotenOpVoorraad && p.lotenOpVoorraad.length > 0) {
      html += '<div class="form-group"><label>' + t('lotKiesOptie') + '</label><select class="lot-keuze-select" data-regel="' + escapeAttr(p.line) + '">';
      html += '<option value="">' + t('lotKiesOptie') + '</option>';
      p.lotenOpVoorraad.forEach(function (l) {
        const label = (l.lot || t('lotGeen')) + (l.vervaldatum ? ' -- ' + t('lotVervaldatumLabel') + ': ' + l.vervaldatum : '') + ' (' + l.aantal + 'x)';
        html += '<option value="' + escapeAttr(l.lot || '') + '" data-vervaldatum="' + escapeAttr(l.vervaldatum_sql || '') + '">' + escapeHtml(label) + '</option>';
      });
      html += '</select></div>';
    }

    html += '<div class="edit-grid">';
    html += '<div class="form-group"><label>' + t('lotNummerLabel') + '</label><input type="text" class="lot-nummer-input" data-regel="' + escapeAttr(p.line) + '"></div>';
    html += '<div class="form-group"><label>' + t('lotVervaldatumLabel') + '</label><input type="date" class="lot-vervaldatum-input" data-regel="' + escapeAttr(p.line) + '"></div>';
    html += '</div>';
    html += '<label class="inline-check"><input type="checkbox" class="lot-bevestig-check" data-regel="' + escapeAttr(p.line) + '"> ' + t('lotBevestigGeen') + '</label>';
    html += '</div>';
  });
  html += '<button type="button" class="edit-save" id="lotIndienBtn">' + t('lotIndienen') + '</button>';
  html += '</div>';
  container.innerHTML = html;

  // Scannen vult de handmatige lot-/vervaldatumvelden van dezelfde regel.
  document.querySelectorAll('.lot-gs1-scan-input').forEach(function (scanEl) {
    const sel = regelSelector(scanEl.getAttribute('data-regel'));
    wireGs1LotScanInput(scanEl, container.querySelector('.lot-nummer-input' + sel), container.querySelector('.lot-vervaldatum-input' + sel));
  });

  // "Kies uit voorraad"-dropdown vult diezelfde twee velden -- zo is er
  // geen apart verzamelpad meer nodig voor die keuze bij het indienen.
  document.querySelectorAll('.lot-keuze-select').forEach(function (selectEl) {
    selectEl.addEventListener('change', function () {
      if (selectEl.value === '') return;
      const sel = regelSelector(selectEl.getAttribute('data-regel'));
      const lotEl = container.querySelector('.lot-nummer-input' + sel);
      const datumEl = container.querySelector('.lot-vervaldatum-input' + sel);
      const opt = selectEl.options[selectEl.selectedIndex];
      if (lotEl) lotEl.value = selectEl.value;
      if (datumEl) datumEl.value = opt.getAttribute('data-vervaldatum') || '';
    });
  });

  document.getElementById('lotIndienBtn').addEventListener('click', function () {
    const lotInvoer = {};
    document.querySelectorAll('.lot-nummer-input').forEach(function (inp) {
      const regel = inp.getAttribute('data-regel');
      const sel = regelSelector(regel);
      const vervaldatumInp = container.querySelector('.lot-vervaldatum-input' + sel);
      const bevestigChk = container.querySelector('.lot-bevestig-check' + sel);
      if (bevestigChk && bevestigChk.checked) {
        lotInvoer[regel] = { bevestigd: true };
      } else if (inp.value.trim() !== '') {
        lotInvoer[regel] = { lot: inp.value.trim(), vervaldatum: (vervaldatumInp && vervaldatumInp.value) || null };
      }
    });
    onIndienen(lotInvoer);
  });
}

// =====================================================================
// Live scanregel-compleetheidscheck (na
// een gemeld praktijkprobleem): verschillende leveranciers/verpakkings-
// niveaus in omloop betekent dat een product soms één combinatiebarcode
// heeft (GTIN + batch + vervaldatum in één) en soms twee losse (GTIN apart
// van batch/vervaldatum). Een laborant moet dat onderscheid nooit zelf
// hoeven te herkennen -- dus onderschept dit stukje JS de Enter die een
// barcodescanner na elke scan automatisch stuurt, en beslist zelf of de
// zojuist gescande regel al compleet genoeg is om als los product te
// tellen, of dat er nog een tweede fysieke scan (de batch-/
// vervaldatumcode) bij deze regel hoort.
// =====================================================================

/**
 * Lichte, client-side benadering van de AI-herkenning in parseGS1Raw()
 * (includes/gs1_parser.php) -- puur voor deze live hint, GEEN vervanging
 * van de server-side parsing die uiteindelijk bepaalt wat geboekt wordt.
 * Geeft true terug (niet blokkeren) zodra de regel geen herkenbare GTIN
 * (AI 01) bevat -- dan is dit waarschijnlijk sowieso geen GS1-code (bv.
 * een losse logistiek_code) en is er niets om op te wachten. Geeft anders
 * pas true terug zodra er ook een batch-/vervaldatumaanduiding (AI 17, 10
 * of 21) in dezelfde regel te herkennen is.
 */
function gs1RegelIsCompleet(regel) {
  const tekst = (regel || '').trim();
  if (tekst === '') return true;
  const gtinMatch = tekst.match(/01\d{14}/);
  if (!gtinMatch) return true;
  // Het GTIN-blok zelf (14 cijfers) weer uit de tekst snijden vóór er op
  // batch-/vervaldatummarkers wordt gezocht -- anders kan een toevallige
  // "10"/"17"/"21" die gewoon ONDERDEEL is van de GTIN-cijfers zelf ten
  // onrechte als aparte AI-marker worden aangezien (bv. een GTIN die met
  // "...10..." begint zou anders al als "heeft batch" tellen).
  const restant = tekst.slice(0, gtinMatch.index) + tekst.slice(gtinMatch.index + gtinMatch[0].length);
  return /17\d{6}/.test(restant) || /10[0-9A-Za-z]/.test(restant) || /21[0-9A-Za-z]/.test(restant);
}

/**
 * Koppelt het "Enter onderdrukken bij onvolledige regel"-gedrag aan een
 * multi-line GS1-scanveld. Zolang de laatst gescande regel een GTIN zonder
 * batch/vervaldatum bevat, wordt de Enter die de scanner erna stuurt
 * onderdrukt -- de cursor blijft aan het eind van de regel staan, zodat
 * een tweede fysieke barcode zich vastplakt aan dezelfde regel in plaats
 * van een nieuwe regel te beginnen. Een zichtbare hint verschijnt zolang
 * dat geldt, met een expliciete "toch doorgaan"-knop voor de uitzondering
 * dat die code echt niet beschikbaar is (beschadigd/onleesbaar label) --
 * dan wordt er alsnog een regeleinde ingevoegd, zodat niemand vastloopt.
 * Zo'n regel verdwijnt niet spoorloos: hij duikt op bij de Laborant-taken
 * als "Ontbrekende batch-/vervaldatumgegevens", zie
 * includes/taken.php::getOntbrekendeBatchTaken().
 */
function initGs1ScanHint(textareaId, hintId) {
  const el = document.getElementById(textareaId);
  const hintEl = document.getElementById(hintId);
  if (!el || !hintEl) return;

  function verbergHint() {
    hintEl.style.display = 'none';
  }

  function toonHint() {
    hintEl.innerHTML = '⚠️ ' + escapeHtml(t('gs1HintNogBatch'))
      + ' <button type="button" class="gs1-hint-override">' + escapeHtml(t('gs1HintDoorgaan')) + '</button>';
    hintEl.style.display = 'block';
    const overrideBtn = hintEl.querySelector('.gs1-hint-override');
    if (overrideBtn) {
      overrideBtn.addEventListener('click', function () {
        el.value += '\n';
        el.focus();
        verbergHint();
      });
    }
  }

  el.addEventListener('keydown', function (e) {
    if (e.key !== 'Enter') return;
    const totCursor = el.value.substring(0, el.selectionStart);
    const laatsteNewline = totCursor.lastIndexOf('\n');
    const huidigeRegel = totCursor.substring(laatsteNewline + 1);

    if (!gs1RegelIsCompleet(huidigeRegel)) {
      e.preventDefault();
      toonHint();
    } else {
      verbergHint();
    }
  });

  // De hint hoort alleen te tonen vlak na een onderdrukte Enter -- zodra de
  // gebruiker zelf weer typt/plakt/wist (bijvoorbeeld omdat de tweede scan
  // zich al aan het vastplakken is), verbergen we 'm weer.
  el.addEventListener('input', verbergHint);
}

// =====================================================================
// CODE128 (subset B) barcode-generator: een eigen, kleine implementatie
// i.p.v. een externe library --
// dit is een self-hosted app zonder build-stap of CDN-afhankelijkheid,
// dus alles zit in dit ene bestand. Dekt printbare ASCII (spatie t/m ~,
// code 32-126), ruim genoeg voor een handmatig ingevoerde interne
// logistiekcode. Code128 i.p.v. EAN-13 gekozen omdat het willekeurige
// alfanumerieke tekst aankan zonder vast-cijferformaat/checkdigit-eisen,
// en niet per ongeluk kan botsen met een echte GS1-productcode.
//
// LET OP: dit is een handmatig overgetypte, gestandaardiseerde
// breedtepatronentabel (ISO/IEC 15417) -- getest op interne consistentie
// (elk patroon telt op tot 11 modules, het stop-patroon tot 13), maar
// controleer een geprint label altijd één keer met een echte
// scanner voordat je hierop vertrouwt voor dagelijks gebruik.
// =====================================================================
const CODE128_PATTERNS = [
  '212222', '222122', '222221', '121223', '121322', '131222',
  '122213', '122312', '132212', '221213', '221312', '231212',
  '112232', '122132', '122231', '113222', '123122', '123221',
  '223211', '221132', '221231', '213212', '223112', '312131',
  '311222', '321122', '321221', '312212', '322112', '322211',
  '212123', '212321', '232121', '111323', '131123', '131321',
  '112313', '132113', '132311', '211313', '231113', '231311',
  '112133', '112331', '132131', '113123', '113321', '133121',
  '313121', '211331', '231131', '213113', '213311', '213131',
  '311123', '311321', '331121', '312113', '312311', '332111',
  '314111', '221411', '431111', '111224', '111422', '121124',
  '121421', '141122', '141221', '112214', '112412', '122114',
  '122411', '142112', '142211', '241211', '221114', '413111',
  '241112', '134111', '111242', '121142', '121241', '114212',
  '124112', '124211', '411212', '421112', '421211', '212141',
  '214121', '412121', '111143', '111341', '131141', '114113',
  '114311', '411113', '411311', '113141', '114131', '311141',
  '411131', '211412', '211214', '211232', '2331112',
];
const CODE128_START_B = 104;
const CODE128_STOP = 106;

/** @return string[]|null array van breedtepatronen, of null bij een niet-encodeerbaar teken. */
function code128BEncode(tekst) {
  const values = [];
  for (const ch of String(tekst)) {
    const code = ch.charCodeAt(0);
    if (code < 32 || code > 126) return null;
    values.push(code - 32);
  }
  if (values.length === 0) return null;

  let checksum = CODE128_START_B;
  values.forEach(function (v, i) { checksum += v * (i + 1); });
  checksum = checksum % 103;

  return [CODE128_START_B].concat(values, [checksum, CODE128_STOP]).map(function (v) { return CODE128_PATTERNS[v]; });
}

/** SVG-staafcode (vector, printvriendelijk), met quiet zone aan weerszijden zoals de norm aanraadt. */
function code128Svg(tekst, opts) {
  const patterns = code128BEncode(tekst);
  if (!patterns) return null;
  const unit = (opts && opts.unit) || 2;
  const height = (opts && opts.height) || 60;
  const quiet = unit * 10;

  let totalUnits = 0;
  patterns.forEach(function (p) { for (const d of p) totalUnits += parseInt(d, 10); });

  const width = quiet * 2 + totalUnits * unit;
  let x = quiet;
  let bar = true; // Code128 begint altijd met een staaf.
  let rects = '';
  patterns.forEach(function (pattern) {
    for (const d of pattern) {
      const w = parseInt(d, 10) * unit;
      if (bar) rects += '<rect x="' + x + '" y="0" width="' + w + '" height="' + height + '" fill="#000"></rect>';
      x += w;
      bar = !bar;
    }
  });

  return '<svg xmlns="http://www.w3.org/2000/svg" width="' + width + '" height="' + height + '" viewBox="0 0 ' + width + ' ' + height + '">' + rects + '</svg>';
}

// Profielfoto-uploads (users + producent_contacten): leest
// een gekozen bestand clientside in als data-URL (FileReader), zodat het
// als gewone JSON-string meekan in een apiPost()-body -- zie
// includes/upload.php voor de serverkant. Max 2MB, zelfde grens als
// server-side (client-side check is puur voor snelle feedback, de server
// controleert dit sowieso nogmaals).
const FOTO_MAX_BYTES_CLIENT = 2 * 1024 * 1024;

function readImageFileAsDataUrl(file, onLoad, onError) {
  if (!file) return;
  if (!file.type || file.type.indexOf('image/') !== 0) {
    if (onError) onError(t('fotoInvalidType'));
    return;
  }
  if (file.size > FOTO_MAX_BYTES_CLIENT) {
    if (onError) onError(t('fotoTooBig'));
    return;
  }
  const reader = new FileReader();
  reader.onload = function () { onLoad(reader.result); };
  reader.onerror = function () { if (onError) onError(t('somethingWrong')); };
  reader.readAsDataURL(file);
}

// Locatienamen zijn instelbaar (api/locaties.php) -- geen
// hardgecodeerde constante meer. fetchLocaties() haalt de actuele rijen
// op ([{slot, naam, volgorde, actief}]), de twee helpers eronder filteren
// tot de namenlijst die eerder LOCATIES/LOCATIES_BESTELLING was.
function fetchLocaties(callback) {
  StocuroRun.withSuccessHandler(callback).getLocaties();
}

// Scankeuzes als "Noodbak" (V2 stap 1d) zijn kasten van een locatie, geen
// eigen locatie: alleen de scanformulieren tonen ze (scanLocatieNamen()).
function actieveLocatieNamen(locRows) {
  return locRows.filter(function (r) { return r.actief == 1 && !r.scanKeuze; })
    .sort(function (a, b) { return a.volgorde - b.volgorde; })
    .map(function (r) { return r.naam; });
}

function scanLocatieNamen(locRows) {
  return locRows.filter(function (r) { return r.actief == 1; })
    .sort(function (a, b) { return a.volgorde - b.volgorde; })
    .map(function (r) { return r.naam; });
}

function actieveLocatieNamenBestelling(locRows) {
  return locRows.filter(function (r) { return r.actief == 1 && r.slot !== 'berging' && !r.scanKeuze; })
    .sort(function (a, b) { return a.volgorde - b.volgorde; })
    .map(function (r) { return r.naam; });
}

function locatieOptionsHtml(locaties, selected) {
  return locaties.map(function (l) {
    return '<option value="' + escapeAttr(l) + '"' + (l === selected ? ' selected' : '') + '>' + escapeHtml(l) + '</option>';
  }).join('');
}

// items: [{id, naam, actief}] uit getSpecialisten()/getProcedureTypen() --
// alleen actieve items in de keuzelijst, inactieve blijven wel selecteerbaar
// vanuit oudere/historische context maar staan niet meer als optie klaar.
function actieveNaamOptionsHtml(items) {
  return items.filter(function (x) { return x.actief == 1; }).map(function (x) {
    return '<option value="' + escapeAttr(x.naam) + '">' + escapeHtml(x.naam) + '</option>';
  }).join('');
}

// Specialist/laborant-keuzelijst (getSpecialisten()) voor de <select>-
// gebaseerde formulieren (Eenmalige Bestelling aanmaken/bewerken, en de
// inline specialist-correctie op Recente Transacties) -- vanuit het
// licentiemodel (geen naam-registratie zonder licentie) toont dit
// een naam zonder geldige licentie nog wel (transparant over wie er is),
// maar als disabled option met een duidelijke reden erbij, zodat hij niet
// gekozen kan worden. `huidig` (optioneel) houdt, net als
// actieveNaamOptionsHtml()'s inactief-uitzondering, een reeds gekozen
// naam altijd zichtbaar+selecteerbaar, ook als die naam inmiddels niet
// meer actief is of geen geldige licentie meer heeft -- alleen het
// actief KIEZEN van een andere, geblokkeerde naam wordt voorkomen. De
// echte afdwinging gebeurt hoe dan ook server-side.
function specialistOptionsHtml(items, huidig) {
  return items.filter(function (x) { return x.actief == 1 || x.naam === huidig; }).map(function (x) {
    const isHuidig = x.naam === huidig;
    const geblokkeerd = x.licentie_geblokkeerd == 1 && !isHuidig;
    const selected = isHuidig ? ' selected' : '';
    if (geblokkeerd) {
      return '<option value="' + escapeAttr(x.naam) + '" disabled>' + escapeHtml(x.naam) + ' (' + escapeHtml(t('guLicentieGeblokkeerd')) + ')</option>';
    }
    return '<option value="' + escapeAttr(x.naam) + '"' + selected + '>' + escapeHtml(x.naam) + '</option>';
  }).join('');
}

// Klikvriendelijke keuzeknoppen i.p.v. dropdowns voor de scanformulieren
// (Ontvangst/Verbruik/Vervallen Afboeken/Verplaatsing+Retournering) --
// : dit zijn de formulieren die het vaakst en vaak
// onder tijdsdruk worden ingevuld, dus één tik i.p.v. dropdown-openen
// + kiezen (twee acties) scheelt tijd en fouten. Eenmalige Bestelling
// blijft bewust bij dropdowns (komt zelden voor, buiten scope).
// Bewaart de gekozen waarde in een verborgen <input id="{id}">, zodat
// bestaand `document.getElementById(id).value`-uitlezen bij submit
// ongewijzigd werkt -- alleen rendering en klik-afhandeling zijn nieuw.
// `disabledMap` is optioneel: een object van optie-waarde naar reden-tekst
// (bv. "Geen geldige licentie") -- ("Licentiemodel:
// geen naam-registratie zonder licentie") voor de specialist-keuzeknoppen
// op Materiaal Verbruik. Zo'n knop krijgt het echte disabled-attribuut
// (de browser blokkeert clicks daarop vanzelf, geen aparte JS-check nodig
// in bindKeuzeknoppen() hieronder) plus een zichtbaar label waarom.
function keuzeknoppenHtml(id, opties, geselecteerd, disabledMap) {
  let html = '<input type="hidden" id="' + id + '" value="' + escapeAttr(geselecteerd || '') + '">';
  html += '<div class="keuzeknoppen" id="' + id + 'Knoppen">';
  opties.forEach(function (opt) {
    const actief = opt === geselecteerd ? ' active' : '';
    const reden = disabledMap && disabledMap[opt];
    if (reden) {
      html += '<button type="button" class="keuzeknop keuzeknop-disabled" disabled title="' + escapeAttr(reden) + '" data-waarde="' + escapeAttr(opt) + '">' + escapeHtml(opt) + ' <span class="keuzeknop-badge">(' + escapeHtml(reden) + ')</span></button>';
    } else {
      html += '<button type="button" class="keuzeknop' + actief + '" data-waarde="' + escapeAttr(opt) + '">' + escapeHtml(opt) + '</button>';
    }
  });
  if (opties.length === 0) {
    html += '<span class="keuzeknoppen-leeg">' + t('kkGeenOpties') + '</span>';
  }
  html += '</div>';
  return html;
}

// Koppelt de klik-handlers voor een door keuzeknoppenHtml() gerenderde
// groep. Aanroepen nadat de HTML in de DOM staat (zelfde volgorde als
// addEventListener-aanroepen elders in dit bestand).
function bindKeuzeknoppen(id, onChange) {
  const container = document.getElementById(id + 'Knoppen');
  if (!container) return;
  container.querySelectorAll('.keuzeknop').forEach(function (btn) {
    btn.addEventListener('click', function () {
      container.querySelectorAll('.keuzeknop').forEach(function (b) { b.classList.remove('active'); });
      this.classList.add('active');
      document.getElementById(id).value = this.getAttribute('data-waarde');
      if (onChange) onChange(this.getAttribute('data-waarde'));
    });
  });
}

// =================================================================
// LIVE SCANLIJST (v1.0.80): toont tijdens het scannen wat Stocuro
// herkent (api/scan_preview.php, boekt niets): foto, naam, aantal, lot en
// vervaldatum per product, samengevoegd per product+lot, met waarschuwingen
// (onbekend, vervallen, bijna vervallen, niet op deze locatie) en een ✕ om
// één scan weg te halen. Werkt de tekst op de opslaanknop bij ("Registreer
// 12 stuks verbruik op Container"). Gebruikt door Verbruik, Ontvangst,
// Verplaatsing/Retour en Vervallen afboeken.
// =================================================================
function stapHtml(nr, label, inhoud) {
  return '<div class="stap"><div class="stap-kop"><span class="stap-nr">' + nr + '</span>' + label + '</div>' + inhoud + '</div>';
}

function opmerkingUitklapHtml(id) {
  return '<details class="opmerking-uitklap"><summary>' + t('opmUitklap') + '</summary><textarea id="' + id + '" rows="2"></textarea></details>';
}

function scanVakHtml(taId, hintId, lijstId) {
  return '<div class="scan-vak"><div><textarea id="' + taId + '" rows="9" placeholder="' + escapeAttr(t('slPlaceholder')) + '"></textarea>'
    + '<div id="' + hintId + '" class="gs1-hint" style="display:none;"></div></div>'
    + '<div id="' + lijstId + '" class="scanlijst"></div></div>';
}

// Geluidssignaal bij een onvolledige of onbekende scan (v1.1.8): twee korte
// lage piepjes via de Web Audio API (geen geluidsbestand nodig). Mag pas na
// een toetsaanslag van de gebruiker; de scanner typt, dus dat is zo.
let scanAudio = null;
function scanSignaal() {
  try {
    scanAudio = scanAudio || new (window.AudioContext || window.webkitAudioContext)();
    if (scanAudio.state === 'suspended') scanAudio.resume();
    const t0 = scanAudio.currentTime + 0.01;
    [0, 0.2].forEach(function (d) {
      const osc = scanAudio.createOscillator();
      const gain = scanAudio.createGain();
      osc.type = 'square';
      osc.frequency.value = 330;
      gain.gain.setValueAtTime(0.18, t0 + d);
      gain.gain.exponentialRampToValueAtTime(0.001, t0 + d + 0.15);
      osc.connect(gain);
      gain.connect(scanAudio.destination);
      osc.start(t0 + d);
      osc.stop(t0 + d + 0.16);
    });
  } catch (e) { /* geen geluid mogelijk: niet erg */ }
}

// Scanner luistert altijd (v1.1.9): wat de scanner (of het toetsenbord) typt
// terwijl de cursor niet in een invoerveld staat, gaat naar het scanveld van
// het open scanformulier -- ook als je door de paklijst hebt gescrold of
// ergens anders hebt geklikt. Typen in een ander veld (zoeken, opmerking,
// pasvenster) blijft gewoon daar.
let actiefScanVeld = null;
function scanVanger(e) {
  const ta = actiefScanVeld;
  if (!ta || !document.body.contains(ta)) return;
  if (e.ctrlKey || e.metaKey || e.altKey || e.isComposing) return;
  const doel = e.target;
  if (doel === ta) return;
  if (doel && (doel.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].indexOf(doel.tagName) !== -1)) return;
  if (document.querySelector('.modal.show')) return; // een venster (bijv. de pas) heeft voorrang
  const teken = e.key === 'Enter' ? '\n' : (e.key && e.key.length === 1 ? e.key : null);
  if (teken === null) return;
  if (teken === '\n' && doel && doel.tagName === 'BUTTON' && !ta.value) return; // gewone Enter op een knop
  e.preventDefault();
  try { ta.focus({ preventScroll: true }); } catch (err) { ta.focus(); }
  ta.value += teken;
  ta.selectionStart = ta.selectionEnd = ta.value.length;
  ta.dispatchEvent(new Event('input'));
}
document.addEventListener('keydown', scanVanger, true);

// Cursor in het scanveld zodra een scanformulier opent (v1.1.8), zodat de
// scanner meteen kan scannen. Nog twee keer kort daarna, voor het geval iets
// anders de cursor wegpakt (bijv. het menu dat sluit); niet als iemand al
// zelf in een ander veld zit. De pagina schuift daarbij niet mee.
function focusScanVeld(ta) {
  if (!ta) return;
  const zet = function () {
    if (!document.body.contains(ta)) return;
    const actief = document.activeElement;
    if (actief && actief !== ta && ['INPUT', 'TEXTAREA', 'SELECT'].indexOf(actief.tagName) !== -1) return;
    try { ta.focus({ preventScroll: true }); } catch (e) { ta.focus(); }
  };
  zet();
  setTimeout(zet, 80);
  setTimeout(zet, 350);
}

// opts: { ta, lijst, soort ('verbruik'|'ontvangst'|'afboeken'|'verplaatsen'|'retour'),
//         locatie: fn -> naam, locatieKnoppen: [hidden-input-ids], knop: id, knopTekst: fn(stuks) }
function initScanLijst(opts) {
  const ta = document.getElementById(opts.ta);
  const lijstEl = document.getElementById(opts.lijst);
  const knop = opts.knop ? document.getElementById(opts.knop) : null;
  const standaardKnop = knop ? knop.textContent : '';
  let timer = null, volgnr = 0, groepen = [], laatsteStuks = 0;
  let hoogsteGemeld = -1; // index van de laatste scanregel waarvoor al gepiept is
  actiefScanVeld = ta;
  // Vaste scanbalk onderaan het scherm (v1.1.9): laatste scan, totaal en
  // Opslaan, zodat je niet naar het scanblok hoeft te scrollen.
  const content = document.getElementById('content');
  const balk = document.createElement('div');
  balk.className = 'scanbalk';
  balk.innerHTML = '<div class="scanbalk-status"><span class="scanbalk-icoon">📷</span><div class="scanbalk-tekst"><div class="scanbalk-regel1"></div><div class="scanbalk-regel2"></div></div></div>'
    + '<div class="scanbalk-acties"><button type="button" class="action-btn scanbalk-naar">' + t('sbNaarLijst') + '</button>'
    + (knop ? '<button type="button" class="edit-save scanbalk-opslaan" disabled></button>' : '') + '</div>';
  if (content) { content.appendChild(balk); content.classList.add('heeft-scanbalk'); }
  balk.querySelector('.scanbalk-naar').addEventListener('click', function () { lijstEl.scrollIntoView({ behavior: 'smooth', block: 'center' }); });
  const balkKnop = balk.querySelector('.scanbalk-opslaan');
  if (balkKnop) balkKnop.addEventListener('click', function () { if (knop && !knop.disabled) knop.click(); });
  function werkBalkBij(laatste, stuks, scans) {
    const r1 = balk.querySelector('.scanbalk-regel1'), r2 = balk.querySelector('.scanbalk-regel2');
    balk.classList.remove('fout', 'let');
    if (!laatste) {
      r1.textContent = t('sbKlaar');
      r2.textContent = t('sbKlaarSub');
    } else if (laatste.type !== 'product') {
      balk.classList.add('fout');
      r1.textContent = '⚠️ ' + t('slOnbekendTitel');
      r2.textContent = laatste.line || '';
    } else {
      const mist = (laatste.mist || []).map(function (m) { return t(m === 'lot' ? 'slMistLot' : 'slMistVervaldatum'); });
      const extra = opts.balkMelding ? opts.balkMelding(laatste) : null;
      if (mist.length) balk.classList.add('fout'); else if (extra) balk.classList.add('let');
      r1.textContent = (mist.length ? '⚠️ ' : '✓ ') + laatste.naam + (laatste.lot ? ' · ' + t('colLot') + ' ' + laatste.lot : '');
      r2.textContent = mist.length ? mist.join(', ') : (extra || tf('sbTotaal', { stuks: stuks, scans: scans }));
    }
    if (balkKnop) {
      balkKnop.textContent = knop ? knop.textContent : '';
      balkKnop.disabled = !stuks || (knop && knop.disabled);
    }
  }
  // Audio mag pas na een gebruikersactie: bij de eerste toets alvast klaarzetten.
  ta.addEventListener('keydown', function () {
    try { scanAudio = scanAudio || new (window.AudioContext || window.webkitAudioContext)(); if (scanAudio.state === 'suspended') scanAudio.resume(); } catch (e) {}
  }, { once: true });

  function plan(direct) { clearTimeout(timer); timer = setTimeout(vernieuw, direct ? 0 : 250); }
  ta.addEventListener('input', function () { plan(false); if (opts.onInput) opts.onInput(); });
  (opts.locatieKnoppen || []).forEach(function (id) {
    const c = document.getElementById(id + 'Knoppen');
    if (c) c.addEventListener('click', function () { setTimeout(function () { plan(true); }, 0); });
  });

  function vernieuw() {
    const raw = ta.value;
    const mijn = ++volgnr;
    if (!raw.trim()) { groepen = []; hoogsteGemeld = -1; render([]); return; }
    apiPost('api/scan_preview.php', { regels: raw, locatie: opts.locatie ? opts.locatie() : '' }, function (res) {
      if (mijn !== volgnr) return; // verouderd antwoord
      const regels = (res && res.regels) || [];
      // Piepen bij een NIEUWE scan die onvolledig of onbekend is (niet
      // opnieuw voor regels die er al stonden).
      const hoogste = regels.reduce(function (m, r) { return Math.max(m, r.i); }, -1);
      if (hoogste < hoogsteGemeld) hoogsteGemeld = hoogste; // regels weggehaald
      const nieuwOnvolledig = regels.some(function (r) {
        return r.i > hoogsteGemeld && (r.type === 'onbekend' || (r.type === 'product' && r.mist && r.mist.length));
      });
      hoogsteGemeld = Math.max(hoogsteGemeld, hoogste);
      if (nieuwOnvolledig) scanSignaal();
      render(regels);
    }, function () {});
  }

  function render(regels) {
    const perSleutel = {};
    groepen = [];
    let pas = 0;
    regels.forEach(function (r) {
      if (r.type === 'pas') { pas++; return; }
      const sleutel = r.type === 'product' ? 'p|' + r.ean + '|' + (r.lot || '') + '|' + (r.vervaldatum || '') : 'o|' + r.line;
      let g = perSleutel[sleutel];
      if (!g) { g = perSleutel[sleutel] = Object.assign({ scans: 0, stuks: 0, indexen: [] }, r); groepen.push(g); }
      g.scans++;
      g.stuks += r.type === 'product' ? (r.hoeveelheid || 1) : 1;
      g.indexen.push(r.i);
    });
    // Welke regel is het laatst gescand (hoogste regelnummer)? Die krijgt
    // een markering en het vak schuift ernaartoe (v1.1.8).
    const laatsteIndex = regels.reduce(function (m, r) { return Math.max(m, r.i); }, -1);
    const producten = groepen.filter(function (g) { return g.type === 'product'; });
    const stuks = producten.reduce(function (a, g) { return a + g.stuks; }, 0);
    const scans = groepen.reduce(function (a, g) { return a + g.scans; }, 0);
    laatsteStuks = stuks;
    const loc = opts.locatie ? opts.locatie() : '';
    let html = '';
    if (!groepen.length && !pas) {
      html = '<p class="scanlijst-leeg">' + t('slLeeg') + '</p>';
    } else {
      html += '<div class="scanlijst-kop">' + escapeHtml(tf('slKop', { scans: scans, producten: new Set(producten.map(function (g) { return g.ean; })).size, stuks: stuks })) + '</div>';
      if (pas) html += '<div class="scanlijst-pas">🪪 ' + t('slPas') + '</div>';
      groepen.forEach(function (g, gi) {
        const badges = [];
        let sub = '';
        if (g.type === 'product') {
          sub = [g.lot ? t('colLot') + ' ' + g.lot : '', g.vervaldatum || ''].filter(Boolean).join(' · ');
          if (g.dagen !== null && g.dagen !== undefined) {
            if (opts.soort === 'afboeken') {
              if (g.dagen >= 0) badges.push(['let', tf('slNogNietVervallen', { datum: g.vervaldatum })]);
            } else if (g.dagen < 0) {
              badges.push(['kritiek', '⛔ ' + tf('slVervallen', { datum: g.vervaldatum })]);
            } else if (g.dagen <= 30) {
              badges.push(['let', tf('slVervaltOver', { n: g.dagen })]);
            }
          }
          (g.mist || []).forEach(function (m) { badges.push(['kritiek', '🔊 ' + t(m === 'lot' ? 'slMistLot' : 'slMistVervaldatum')]); });
          if (['verbruik', 'afboeken', 'verplaatsen', 'retour'].indexOf(opts.soort) !== -1 && g.opLocatie !== null && g.opLocatie !== undefined && g.opLocatie < g.stuks) {
            badges.push(['let', tf('slNietOpLocatie', { n: Math.max(0, g.opLocatie), loc: loc })]);
          }
        } else {
          badges.push(['let', '⚠️ ' + t('slOnbekend')]);
          sub = g.line;
        }
        html += '<div class="scanlijst-rij' + (g.type !== 'product' ? ' onbekend' : '') + (laatsteIndex >= 0 && g.indexen.indexOf(laatsteIndex) !== -1 ? ' laatst' : '') + '">'
          + (g.type === 'product' ? '<span class="list-thumb-placeholder sl-foto" data-ean="' + escapeAttr(g.ean) + '">' + escapeHtml((g.naam || '?').charAt(0).toUpperCase()) + '</span>' : '<span class="list-thumb-placeholder">?</span>')
          + '<div class="scanlijst-info"><div class="scanlijst-naam">' + escapeHtml(g.type === 'product' ? g.naam : t('slOnbekendTitel')) + '</div>'
          + (sub ? '<div class="scanlijst-sub">' + escapeHtml(sub) + '</div>' : '')
          + badges.map(function (b) { return '<span class="sl-badge sl-' + b[0] + '">' + escapeHtml(b[1]) + '</span>'; }).join('') + '</div>'
          + '<div class="scanlijst-aantal">' + g.scans + '×' + (g.type === 'product' && g.stuks !== g.scans ? '<div class="scanlijst-sub">' + escapeHtml(tf('slStuks', { n: g.stuks })) + '</div>' : '') + '</div>'
          + '<button type="button" class="scanlijst-weg" data-groep="' + gi + '" title="' + escapeAttr(t('slWeg')) + '">✕</button></div>';
      });
    }
    lijstEl.innerHTML = html;
    // Meeschuiven naar de laatst gescande regel, binnen het vak (de pagina zelf blijft staan).
    const laatsteRij = lijstEl.querySelector('.scanlijst-rij.laatst');
    if (laatsteRij) {
      const kop = lijstEl.querySelector('.scanlijst-kop');
      const boven = laatsteRij.offsetTop - (kop ? kop.offsetHeight : 0);
      const onder = laatsteRij.offsetTop + laatsteRij.offsetHeight - lijstEl.clientHeight;
      if (lijstEl.scrollTop > boven) lijstEl.scrollTop = boven;
      else if (lijstEl.scrollTop < onder) lijstEl.scrollTop = onder + 4;
    }
    if (knop) knop.textContent = stuks > 0 && opts.knopTekst ? opts.knopTekst(stuks) : standaardKnop;
    const laatsteGroep = laatsteIndex >= 0 ? groepen.find(function (g) { return g.indexen.indexOf(laatsteIndex) !== -1; }) : null;
    werkBalkBij(laatsteGroep, stuks, scans);
    if (opts.onRender) opts.onRender(groepen, laatsteGroep, laatsteIndex);
    lijstEl.querySelectorAll('.scanlijst-weg').forEach(function (b) {
      b.addEventListener('click', function () {
        const g = groepen[parseInt(this.getAttribute('data-groep'), 10)];
        if (!g) return;
        const regelsTa = ta.value.split('\n');
        regelsTa.splice(g.indexen[g.indexen.length - 1], 1);
        ta.value = regelsTa.join('\n');
        plan(true);
        ta.focus();
      });
    });
    // Productfoto's (zelfde cache als de lijsten, zie vulLijstFotos()).
    const plekken = Array.from(lijstEl.querySelectorAll('.sl-foto'));
    const zet = function () {
      plekken.forEach(function (p) {
        const f = lijstFotoCache[p.getAttribute('data-ean')];
        if (f) { const img = document.createElement('img'); img.className = 'list-thumb'; img.alt = ''; img.src = f; p.replaceWith(img); }
      });
    };
    const ontbrekend = Array.from(new Set(plekken.map(function (p) { return p.getAttribute('data-ean'); }))).filter(function (e) { return !(e in lijstFotoCache); });
    if (!ontbrekend.length) { zet(); return; }
    apiPost('api/product_fotos.php', { eans: ontbrekend }, function (fotos) {
      ontbrekend.forEach(function (e) { lijstFotoCache[e] = (fotos && fotos[e]) || null; });
      zet();
    }, function () {});
  }

  render([]);
  focusScanVeld(ta);
  return {
    vernieuw: function () { plan(true); },
    groepen: function () { return groepen.slice(); },
    stuks: function () { return laatsteStuks; },
    wissen: function () { ta.value = ''; groepen = []; render([]); },
  };
}

// Bevestiging na opslaan (i.p.v. een pop-up): titel, wat er geboekt is
// (uit de scanlijst van vlak voor het opslaan) en "Nieuwe scanronde".
function toonScanResultaat(containerId, titel, groepen, extraRegels, taId) {
  const el = document.getElementById(containerId);
  if (!el) return;
  const producten = (groepen || []).filter(function (g) { return g.type === 'product'; });
  let html = '<div class="scan-resultaat"><div class="scan-resultaat-titel">✓ ' + escapeHtml(titel) + '</div>';
  if (producten.length) {
    html += '<ul>' + producten.map(function (g) {
      return '<li><strong>' + g.stuks + '×</strong> ' + escapeHtml(g.naam) + (g.lot ? ' <span class="muted">· ' + escapeHtml(t('colLot') + ' ' + g.lot) + '</span>' : '') + '</li>';
    }).join('') + '</ul>';
  }
  (extraRegels || []).forEach(function (r) { html += '<p class="form-hint">' + escapeHtml(r) + '</p>'; });
  html += '<button type="button" class="action-btn" id="' + containerId + 'Nieuw">' + t('nieuweScanronde') + '</button></div>';
  el.innerHTML = html;
  el.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  const nieuw = document.getElementById(containerId + 'Nieuw');
  if (nieuw) nieuw.addEventListener('click', function () { el.innerHTML = ''; const ta = document.getElementById(taId); if (ta) ta.focus(); });
}

// -----------------------------------------------------------------
// Ontvangst scannen
// -----------------------------------------------------------------
function showScanOntvangst() {
  setRoute('scan-ontvangst');
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  fetchLocaties(renderScanOntvangstForm);
}

function renderScanOntvangstForm(locRows) {
  const locaties = scanLocatieNamen(locRows); // inclusief de Noodset (noodvoorraad)
  let html = '<h2>' + t('receiveStock') + '</h2>';
  html += '<p class="form-hint">' + t('roHint2') + '</p>';
  html += '<div id="scanResultaat"></div>';
  html += '<div id="formError" class="login-error" style="display:none;"></div>';
  html += stapHtml(1, t('roLocation'), keuzeknoppenHtml('ontvangstLocatie', locaties, locaties[0]));
  // Patiëntgebonden bestelling ontvangen (v1.1.10).
  html += '<div id="roPatientorders" style="display:none"></div>';
  html += stapHtml(2, t('stapScannen'), scanVakHtml('ontvangstGs1', 'ontvangstGs1Hint', 'ontvangstLijst') + opmerkingUitklapHtml('ontvangstOpmerking'));
  html += '<div id="onbekendPaneel"></div>';
  html += '<div id="lotPaneel"></div>';
  html += '<div class="edit-actions"><button class="edit-save" id="ontvangstSubmit">' + t('roSave') + '</button></div>';

  document.getElementById('content').innerHTML = html;
  wire('backBtn', goBack);
  // Andere locatie: de uitleg bij een gekozen patiëntorder noemt de nieuwe locatie (v1.1.10).
  bindKeuzeknoppen('ontvangstLocatie', function () { if (typeof roOrder !== 'undefined' && roOrder && roDetail) roTekenDetail(roDetail); });
  initGs1ScanHint('ontvangstGs1', 'ontvangstGs1Hint');
  // Patiëntgebonden bestelling (v1.1.10): kies een openstaande order, dan
  // gaat wat je scant naar die order (geboekt op de gekozen locatie).
  let roOrder = null, roDetail = null;
  function roTekenLijst() {
    const vak = document.getElementById('roPatientorders');
    fetch('api/patientorder_ontvangst.php', { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (orders) {
      if (!Array.isArray(orders) || !orders.length) { vak.style.display = 'none'; roOrder = null; roDetail = null; return; }
      if (roOrder && !orders.some(function (o) { return o.sleutel === roOrder; })) { roOrder = null; roDetail = null; }
      let h = '<div class="po-blok"><div class="po-kop">🏥 <strong>' + t('roPoTitel') + '</strong><span class="muted">' + escapeHtml(t('roPoUitleg')) + '</span></div><div class="po-orders">'
        + '<button type="button" class="po-order' + (roOrder ? '' : ' actief') + '" data-sleutel="">' + escapeHtml(t('roPoGeen')) + '</button>';
      orders.forEach(function (o) {
        h += '<button type="button" class="po-order' + (o.sleutel === roOrder ? ' actief' : '') + '" data-sleutel="' + escapeAttr(o.sleutel) + '">'
          + '<b>' + escapeHtml([o.procedure || t('oneOffOrder'), o.specialist].filter(Boolean).join(' · ')) + '</b>'
          + '<span>' + escapeHtml([t('colPatientNo') + ' ' + o.patientnummer, String(o.datum).substring(0, 10)].join(' · ')) + '</span>'
          + '<span class="po-tel">' + escapeHtml(tf('roPoTelling', { binnen: o.binnen, gevraagd: o.gevraagd })) + '</span>'
          + '<span class="po-inhoud">' + escapeHtml(o.inhoud.length > 70 ? o.inhoud.substring(0, 70) + '…' : o.inhoud) + '</span></button>';
      });
      h += '</div><div id="roPoDetail"></div></div>';
      vak.innerHTML = h;
      vak.style.display = '';
      vak.querySelectorAll('.po-order').forEach(function (b) {
        b.addEventListener('click', function () {
          roOrder = this.getAttribute('data-sleutel') || null; roDetail = null;
          vak.querySelectorAll('.po-order').forEach(function (x) { x.classList.toggle('actief', x === b); });
          roTekenDetail();
          lijst.vernieuw();
        });
      });
      roTekenDetail();
    }).catch(function () { vak.style.display = 'none'; });
  }
  function roTekenDetail(detail) {
    const vak = document.getElementById('roPoDetail');
    if (!vak) return;
    if (!roOrder) { vak.innerHTML = ''; return; }
    const teken = function (d) {
      roDetail = d;
      if (!d || d.error) { vak.innerHTML = '<p class="empty">' + escapeHtml((d && d.error) || t('somethingWrong')) + '</p>'; return; }
      let h = '<table class="po-items"><tr><th>' + t('colProduct') + '</th><th>' + t('bsColArtikelnr') + '</th><th>' + t('eaAantal') + '</th><th>' + t('eaOntvangen') + '</th></tr>';
      d.regels.forEach(function (r) {
        h += '<tr class="' + (r.compleet ? 'po-verbruikt' : 'po-aanwezig') + '"><td>' + escapeHtml(r.omschrijving) + (r.tijdelijkeEan ? ' <span class="muted" style="font-size:12px">(' + escapeHtml(t('eaBarcodeVolgt')) + ')</span>' : '') + '</td>'
          + '<td>' + (r.ref ? '<code>' + escapeHtml(r.ref) + '</code>' : '-') + '</td><td>' + r.aangevraagd + '</td>'
          + '<td><span class="po-status">' + (r.compleet ? '✓ ' : '') + r.ontvangen + ' / ' + r.aangevraagd + '</span></td></tr>';
      });
      h += '</table><p class="form-hint">' + escapeHtml(d.compleet ? t('eaCompleet') : tf('roPoScanHint', { n: d.aangevraagd - d.ontvangen, loc: document.getElementById('ontvangstLocatie').value })) + '</p>';
      vak.innerHTML = h;
    };
    if (detail) { teken(detail); return; }
    vak.innerHTML = '<p class="form-hint">' + t('loading') + '</p>';
    fetch('api/patientorder_ontvangst.php?order=' + encodeURIComponent(roOrder), { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(teken);
  }
  const lijst = initScanLijst({
    ta: 'ontvangstGs1', lijst: 'ontvangstLijst', soort: 'ontvangst', knop: 'ontvangstSubmit',
    locatie: function () { return document.getElementById('ontvangstLocatie').value; }, locatieKnoppen: ['ontvangstLocatie'],
    knopTekst: function (n) {
      if (roOrder) return tf('roPoKnop', { n: n, loc: document.getElementById('ontvangstLocatie').value });
      return tf('roKnop', { n: n, loc: document.getElementById('ontvangstLocatie').value });
    },
    // Scanbalk: hoort dit product bij de gekozen patiëntorder?
    balkMelding: function (g) {
      if (!roOrder || !roDetail || !roDetail.regels) return null;
      const vrijeTekst = roDetail.regels.length === 1 && !roDetail.regels[0].ean;
      const past = vrijeTekst || roDetail.regels.some(function (r) { return r.ean === g.ean || (r.tijdelijkeEan && r.ref && g.ref === r.ref); });
      return past ? null : t('roPoNietInOrder');
    },
    onInput: function () { document.getElementById('scanResultaat').innerHTML = ''; },
  });
  roTekenLijst();
  document.getElementById('ontvangstGs1').focus();

  const btn = document.getElementById('ontvangstSubmit');
  // $lotloos/$lotInvoer: zie includes/transacties.php::verwerkScan() --
  // een geblokkeerde indiening wordt hersubmit met de inmiddels bekende
  // keuzes erbij, zonder de al ingevulde omschrijvingen/lotloos-vinkjes
  // van een eerdere ronde te verliezen.
  function doSubmit(omschrijvingen, lotloos, lotInvoer) {
    const errorEl = document.getElementById('formError');
    errorEl.style.display = 'none';
    btn.disabled = true;

    if (roOrder) {
      // Naar de gekozen patiëntorder (v1.1.10).
      apiPost('api/patientorder_ontvangst.php', {
        order: roOrder, locatie: document.getElementById('ontvangstLocatie').value, gs1_raw: document.getElementById('ontvangstGs1').value,
      }, function (res) {
        btn.disabled = false;
        if (!res || res.success === false) { errorEl.textContent = (res && res.error) || t('somethingWrong'); errorEl.style.display = 'block'; return; }
        toonScanResultaat('scanResultaat', tf('eaOntvangenMelding', { n: res.verwerkt }), lijst.groepen(), res.detail && res.detail.compleet ? [t('eaCompleet')] : [], 'ontvangstGs1');
        lijst.wissen();
        if (res.detail && !res.detail.compleet) roTekenDetail(res.detail);
        roTekenLijst();
      }, function (err) { btn.disabled = false; errorEl.textContent = (err && err.error) || t('somethingWrong'); errorEl.style.display = 'block'; });
      return;
    }
    apiPost('api/scan_ontvangst.php', {
      locatie: document.getElementById('ontvangstLocatie').value,
      gs1_raw: document.getElementById('ontvangstGs1').value,
      opmerking: document.getElementById('ontvangstOpmerking').value,
      omschrijvingen: omschrijvingen || {},
      lotloos: lotloos || {},
      lot_invoer: lotInvoer || {},
    }, function (result) {
      if (result.onbekend) {
        btn.disabled = false;
        toonOnbekendeBarcodesPaneel('onbekendPaneel', result.onbekendeRegels, function (oms, lotl) {
          doSubmit(oms, lotl, lotInvoer);
        }, true);
        return;
      }
      if (result.lotOntbrekend) {
        btn.disabled = false;
        toonLotOntbrekendPaneel('lotPaneel', result.lotProblemen, function (li) {
          doSubmit(omschrijvingen, lotloos, li);
        });
        return;
      }
      // Geweigerd door de server (bijv. een Automatisch-product in een
      // magazijn dat door Logistiek beheerd wordt) -- scans laten staan.
      if (result.success === false && result.error) {
        btn.disabled = false;
        errorEl.textContent = result.error;
        errorEl.style.display = 'block';
        return;
      }
      toonScanResultaat('scanResultaat', tf('roProcessed', { n: result.verwerkt, m: result.overgeslagen }), lijst.groepen(), (result.meldingen || []).map(function (m) { return 'ℹ️ ' + m; }), 'ontvangstGs1');
      lijst.wissen();
      // : na een geslaagde actie op deze pagina blijven
      // i.p.v. terug naar Home te springen (dat voelde alsof je "telkens
      // naar de homepage gaat") -- het formulier wordt in plaats daarvan
      // leeggemaakt voor een volgende scan, met de gekozen locatie
      // ongewijzigd (die blijft voor opeenvolgende scans meestal hetzelfde).
      btn.disabled = false;
      document.getElementById('ontvangstGs1').value = '';
      document.getElementById('ontvangstOpmerking').value = '';
      document.getElementById('onbekendPaneel').innerHTML = '';
      document.getElementById('lotPaneel').innerHTML = '';
      document.getElementById('ontvangstGs1').focus();
    }, function (err) {
      btn.disabled = false;
      errorEl.textContent = err.error || t('somethingWrong');
      errorEl.style.display = 'block';
    });
  }
  btn.addEventListener('click', function () { doSubmit({}, {}, {}); });
}

// -----------------------------------------------------------------
// Verbruik scannen
// -----------------------------------------------------------------
function showScanVerbruik() {
  setRoute('scan-verbruik');
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  StocuroRun.withSuccessHandler(function (specialisten) {
    StocuroRun.withSuccessHandler(function (procedures) {
      fetchLocaties(function (locRows) {
        renderScanVerbruikForm(specialisten, procedures, locRows);
      });
    }).getProcedureTypen();
  }).getSpecialisten();
}

function renderScanVerbruikForm(specialisten, procedures, locRows) {
  const actieveSpecialisten = specialisten.filter(function (s) { return s.actief == 1; });
  const actieveProcedures = procedures.filter(function (p) { return p.actief == 1; });
  const locNamen = scanLocatieNamen(locRows);
  const procedureNamen = actieveProcedures.map(function (p) { return p.naam; });

  // PICC-regel : welke namen als
  // uitvoerder ("specialist"-veld) gekozen mogen worden hangt af van de
  // GEKOZEN procedure, niet van wie er is ingelogd -- de ingelogde
  // gebruiker die dit formulier indient is niet per se degene die de
  // procedure heeft uitgevoerd. Een Laborant mag alleen als uitvoerder
  // gekozen worden bij een procedure die daarvoor is aangevinkt
  // (procedure_typen.laborant_toegestaan, in de praktijk PICC-lijn); bij
  // elke andere procedure alleen een Specialist. Dit is puur UX-filtering
  // (client-side) -- de eigenlijke afdwinging gebeurt server-side in
  // includes/transacties.php::verwerkScan().
  function specialistNamenVoorProcedure(procedureNaam) {
    const procedure = actieveProcedures.find(function (p) { return p.naam === procedureNaam; });
    const magLaborant = procedure ? !!procedure.laborant_toegestaan : true;
    return actieveSpecialisten
      .filter(function (s) { return magLaborant || s.type === 'specialist'; })
      .map(function (s) { return s.naam; });
  }

  // Licentiecontrole ("Licentiemodel: geen naam-
  // registratie zonder licentie"): naam -> reden-tekst voor elke
  // specialist/laborant zonder geldige licentie, meegegeven aan
  // keuzeknoppenHtml() zodat die naam wel zichtbaar blijft in de lijst
  // (transparant over wie er is) maar niet klikbaar is. De echte
  // afdwinging gebeurt hoe dan ook server-side in
  // includes/transacties.php::verwerkScan().
  function specialistLicentieDisabledMap() {
    const map = {};
    actieveSpecialisten.forEach(function (s) {
      if (s.licentie_geblokkeerd == 1) map[s.naam] = t('guLicentieGeblokkeerd');
    });
    return map;
  }

  // Procedure type + Specialist zijn optioneel (standaard verborgen), aan te
  // zetten onder Beheer -> Stamgegevens. De server vereist ze niet.
  const toonProcSpec = !!(window.CURRENT_USER && window.CURRENT_USER.verbruikProcedureSpecialist);
  let html = '<h2>' + t('scanUsage') + '</h2>';
  html += '<div id="formError" class="login-error" style="display:none;"></div>';
  if (toonProcSpec && (actieveSpecialisten.length === 0 || actieveProcedures.length === 0)) {
    html += '<p class="form-hint">' + t('suNotEnough') + '</p>';
  }
  html += '<div id="scanResultaat"></div>';
  let stapNr = 1;
  html += stapHtml(stapNr++, t('suLocationUsed'), keuzeknoppenHtml('verbruikLocatie', locNamen, locNamen[0]));
  if (toonProcSpec) {
    html += stapHtml(stapNr++, t('suProcedure') + ' &amp; ' + t('suSpecialist'),
      '<div class="form-group"><label>' + t('suProcedure') + '</label>' + keuzeknoppenHtml('verbruikProcedure', procedureNamen, '') + '</div>'
      + '<div class="form-group"><label>' + t('suSpecialist') + '</label><div id="verbruikSpecialistWrap">' + keuzeknoppenHtml('verbruikSpecialist', specialistNamenVoorProcedure(''), '', specialistLicentieDisabledMap()) + '</div><p class="form-hint">' + t('suPiccHint') + '</p></div>');
  }
  html += stapHtml(stapNr++, t('stapScannen'), scanVakHtml('verbruikGs1', 'verbruikGs1Hint', 'verbruikLijst') + opmerkingUitklapHtml('verbruikOpmerking'));
  html += '<div id="onbekendPaneel"></div>';
  html += '<div id="lotPaneel"></div>';
  html += '<div class="edit-actions"><button class="edit-save" id="verbruikSubmit">' + t('suRegister') + '</button></div>';

  document.getElementById('content').innerHTML = html;
  wire('backBtn', goBack);
  bindKeuzeknoppen('verbruikLocatie');
  bindKeuzeknoppen('verbruikSpecialist');
  initGs1ScanHint('verbruikGs1', 'verbruikGs1Hint');
  const lijst = initScanLijst({
    ta: 'verbruikGs1', lijst: 'verbruikLijst', soort: 'verbruik', knop: 'verbruikSubmit',
    locatie: function () { return document.getElementById('verbruikLocatie').value; }, locatieKnoppen: ['verbruikLocatie'],
    knopTekst: function (n) { return tf('suKnop', { n: n, loc: document.getElementById('verbruikLocatie').value }); },
    onInput: function () { document.getElementById('scanResultaat').innerHTML = ''; },
  });
  // Procedure staat nu vóór Specialist in het formulier: specialist is
  // afhankelijk van de gekozen procedure, dus dat
  // moet je eerst kiezen) -- deze handler filtert de uitvoerderslijst
  // opnieuw zodra de procedure verandert.
  bindKeuzeknoppen('verbruikProcedure', function (gekozenProcedure) {
    // Uitvoerder-selectie opnieuw renderen, gefilterd op de net gekozen
    // procedure -- een eerder gekozen naam die niet meer mag (bijv. een
    // Laborant nadat je terugschakelt naar een gewone procedure) wordt
    // daarbij niet automatisch overgenomen; de gebruiker moet dan
    // opnieuw kiezen.
    const wrap = document.getElementById('verbruikSpecialistWrap');
    if (!wrap) return;
    wrap.innerHTML = keuzeknoppenHtml('verbruikSpecialist', specialistNamenVoorProcedure(gekozenProcedure), '', specialistLicentieDisabledMap());
    bindKeuzeknoppen('verbruikSpecialist');
  });

  const btn = document.getElementById('verbruikSubmit');
  // $lotloos/$lotInvoer: zie includes/transacties.php::verwerkScan() en
  // de toelichting bij doSubmit() in renderScanOntvangstForm() hierboven.
  function doSubmit(omschrijvingen, lotloos, lotInvoer) {
    const errorEl = document.getElementById('formError');
    errorEl.style.display = 'none';
    btn.disabled = true;

    apiPost('api/scan_verbruik.php', {
      locatie: document.getElementById('verbruikLocatie').value,
      specialist: toonProcSpec ? document.getElementById('verbruikSpecialist').value : '',
      procedure_type: toonProcSpec ? document.getElementById('verbruikProcedure').value : '',
      gs1_raw: document.getElementById('verbruikGs1').value,
      opmerking: document.getElementById('verbruikOpmerking').value,
      omschrijvingen: omschrijvingen || {},
      lotloos: lotloos || {},
      lot_invoer: lotInvoer || {},
    }, function (result) {
      if (result.onbekend) {
        btn.disabled = false;
        toonOnbekendeBarcodesPaneel('onbekendPaneel', result.onbekendeRegels, function (oms, lotl) {
          doSubmit(oms, lotl, lotInvoer);
        }, true);
        return;
      }
      if (result.lotOntbrekend) {
        btn.disabled = false;
        toonLotOntbrekendPaneel('lotPaneel', result.lotProblemen, function (li) {
          doSubmit(omschrijvingen, lotloos, li);
        });
        return;
      }
      // "Slimme ruimte": als een product geen voorraad had in de
      // gescande ruimte maar wel ondubbelzinnig in precies één andere
      // ruimte, is het daar
      // automatisch afgeschreven (zie verwerkScan() in
      // includes/transacties.php). Dat melden we hier expliciet, zodat
      // het geen verrassing is bij het navragen in Recente Transacties.
      const omgeleidRegels = (result.omgeleid || []).map(function (r) { return tf('suOmgeleidRegel', { naam: r.naam, van: r.van, naar: r.naar }); });
      toonScanResultaat('scanResultaat', tf('roProcessed', { n: result.verwerkt, m: result.overgeslagen }), lijst.groepen(),
        omgeleidRegels.length ? [t('suOmgeleidTitel')].concat(omgeleidRegels) : [], 'verbruikGs1');
      lijst.wissen();
      // : op deze pagina blijven i.p.v. naar Home --
      // zie de toelichting bij renderScanOntvangstForm() hierboven.
      btn.disabled = false;
      document.getElementById('verbruikGs1').value = '';
      document.getElementById('verbruikOpmerking').value = '';
      document.getElementById('onbekendPaneel').innerHTML = '';
      document.getElementById('lotPaneel').innerHTML = '';
      document.getElementById('verbruikGs1').focus();
    }, function (err) {
      btn.disabled = false;
      errorEl.textContent = err.error || t('somethingWrong');
      errorEl.style.display = 'block';
    });
  }
  btn.addEventListener('click', function () { doSubmit({}, {}, {}); });
}

// -----------------------------------------------------------------
// Vervallen afboeken: eigen, klein formulier i.p.v. een vinkje binnen
// Scan Usage. Dat vinkje toonde/verborg specialist/procedure-velden
// dynamisch en oogde rommelig voor iets dat zelden voorkomt -- een apart
// formulier (net als Transfer + Returns of One-off Order al eigen
// formulieren zijn) is duidelijker: geen twijfel over welke velden van
// toepassing zijn, en de intentie ("dit is een afboeking, geen normaal
// verbruik") staat al in de titel i.p.v. in een aan te vinken optie.
// Post't naar hetzelfde endpoint als Scan Usage, met reden altijd vast op
// 'vervaldatum_bereikt' (zie api/scan_verbruik.php).
// -----------------------------------------------------------------
function showVervalAfboeken() {
  setRoute('verval-afboeken');
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  fetchLocaties(renderVervalAfboekenForm);
}

function renderVervalAfboekenForm(locRows) {
  let html = '<h2>' + t('writeOffExpired') + '</h2>';
  html += '<p class="form-hint">' + t('wfHint') + '</p>';
  html += '<div id="formError" class="login-error" style="display:none;"></div>';
  const vervalLocaties = scanLocatieNamen(locRows); // inclusief de Noodset (noodvoorraad)
  html += '<div id="scanResultaat"></div>';
  html += stapHtml(1, t('wfLocation'), keuzeknoppenHtml('vervalLocatie', vervalLocaties, vervalLocaties[0]));
  html += stapHtml(2, t('stapScannen'), scanVakHtml('vervalGs1', 'vervalGs1Hint', 'vervalLijst') + opmerkingUitklapHtml('vervalOpmerking'));
  html += '<div id="onbekendPaneel"></div>';
  html += '<div class="edit-actions"><button class="edit-save" id="vervalSubmit">' + t('wfSubmit') + '</button></div>';

  document.getElementById('content').innerHTML = html;
  wire('backBtn', goBack);
  bindKeuzeknoppen('vervalLocatie');
  initGs1ScanHint('vervalGs1', 'vervalGs1Hint');
  const lijst = initScanLijst({
    ta: 'vervalGs1', lijst: 'vervalLijst', soort: 'afboeken', knop: 'vervalSubmit',
    locatie: function () { return document.getElementById('vervalLocatie').value; }, locatieKnoppen: ['vervalLocatie'],
    knopTekst: function (n) { return tf('wfKnop', { n: n, loc: document.getElementById('vervalLocatie').value }); },
    onInput: function () { document.getElementById('scanResultaat').innerHTML = ''; },
  });

  const btn = document.getElementById('vervalSubmit');
  function doSubmit(omschrijvingen) {
    const errorEl = document.getElementById('formError');
    errorEl.style.display = 'none';
    btn.disabled = true;

    apiPost('api/scan_verbruik.php', {
      locatie: document.getElementById('vervalLocatie').value,
      gs1_raw: document.getElementById('vervalGs1').value,
      opmerking: document.getElementById('vervalOpmerking').value,
      reden: 'vervaldatum_bereikt',
      omschrijvingen: omschrijvingen || {},
    }, function (result) {
      if (result.onbekend) {
        btn.disabled = false;
        toonOnbekendeBarcodesPaneel('onbekendPaneel', result.onbekendeRegels, doSubmit);
        return;
      }
      toonScanResultaat('scanResultaat', tf('wfWrittenOff', { n: result.verwerkt, m: result.overgeslagen }), lijst.groepen(), [], 'vervalGs1');
      lijst.wissen();
      // : op deze pagina blijven i.p.v. naar Home --
      // zie de toelichting bij renderScanOntvangstForm() hierboven.
      btn.disabled = false;
      document.getElementById('vervalGs1').value = '';
      document.getElementById('vervalOpmerking').value = '';
      document.getElementById('onbekendPaneel').innerHTML = '';
      document.getElementById('vervalGs1').focus();
    }, function (err) {
      btn.disabled = false;
      errorEl.textContent = err.error || t('somethingWrong');
      errorEl.style.display = 'block';
    });
  }
  btn.addEventListener('click', function () { doSubmit({}); });
}

// -----------------------------------------------------------------
// Verplaatsing + Retouren
// -----------------------------------------------------------------
function showVerplaatsing() {
  setRoute('verplaatsing');
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  fetchLocaties(renderVerplaatsingForm);
}

function renderVerplaatsingForm(locRows) {
  const locaties = scanLocatieNamen(locRows); // inclusief de Noodset (noodvoorraad)
  // v1.0.80: keuze als twee grote knoppen, van → naar naast elkaar, reden
  // als keuzeknoppen (per soort actie) en de live scanlijst.
  const ACTIES = { verplaatsen: t('tfTransfer'), retourneren: t('tfReturn') };
  const REDENEN = {
    verplaatsen: [t('tfRedenBijvullen'), t('tfRedenAndereKamer'), t('tfRedenOverig')],
    retourneren: [t('tfRedenRetourLev'), t('tfRedenBeschadigd'), t('tfRedenVerkeerd'), t('tfRedenOverig')],
  };
  let html = '<h2>' + t('transferReturns') + '</h2>';
  html += '<div id="scanResultaat"></div>';
  html += '<div id="formError" class="login-error" style="display:none;"></div>';
  html += stapHtml(1, t('tfWhatToDo'), '<div class="modus-knoppen">'
    + '<button type="button" class="modus-knop active" data-actie="verplaatsen">🔄 ' + escapeHtml(ACTIES.verplaatsen) + '<span>' + t('tfTransferUitleg') + '</span></button>'
    + '<button type="button" class="modus-knop" data-actie="retourneren">↩️ ' + escapeHtml(ACTIES.retourneren) + '<span>' + t('tfReturnUitleg') + '</span></button></div>'
    + '<input type="hidden" id="vpActie" value="verplaatsen">');
  // Retour van een patiëntorder (v1.1.10): zichtbaar bij Retour.
  html += '<div id="vpPatientorders" style="display:none"></div>';
  html += stapHtml(2, t('tfWaar'), '<div class="van-naar"><div><label>' + t('tfFromLocation') + '</label>' + keuzeknoppenHtml('vpVanLocatie', locaties, locaties[0]) + '</div>'
    + '<div class="van-naar-pijl" id="vpPijl">→</div>'
    + '<div id="vpNaarGroup"><label>' + t('tfToLocation') + '</label>' + keuzeknoppenHtml('vpNaarLocatie', locaties, locaties[1] || locaties[0]) + '</div></div>'
    + '<p class="form-hint" id="vpZelfde" style="display:none;color:#b91c1c;">' + t('tfZelfdeLocatie') + '</p>');
  html += stapHtml(3, t('tfReason'), '<div id="vpRedenWrap">' + keuzeknoppenHtml('vpReden', REDENEN.verplaatsen, REDENEN.verplaatsen[0]) + '</div>');
  html += stapHtml(4, t('stapScannen'), scanVakHtml('vpGs1', 'vpGs1Hint', 'vpLijst') + opmerkingUitklapHtml('vpOpmerking'));
  html += '<div id="onbekendPaneel"></div>';
  html += '<div id="lotPaneel"></div>';
  html += '<div class="edit-actions"><button class="edit-save" id="vpSubmit">' + t('tfSave') + '</button></div>';

  document.getElementById('content').innerHTML = html;
  wire('backBtn', goBack);
  initGs1ScanHint('vpGs1', 'vpGs1Hint');
  const actie = function () { return document.getElementById('vpActie').value; };
  const van = function () { return document.getElementById('vpVanLocatie').value; };
  const naar = function () { return document.getElementById('vpNaarLocatie').value; };
  const controleerZelfde = function () {
    document.getElementById('vpZelfde').style.display = (actie() === 'verplaatsen' && van() === naar()) ? 'block' : 'none';
  };
  bindKeuzeknoppen('vpVanLocatie', controleerZelfde);
  bindKeuzeknoppen('vpNaarLocatie', controleerZelfde);
  bindKeuzeknoppen('vpReden');
  // Patiëntorder-retour (v1.1.10): gekozen order + zijn stukken.
  let poOrder = null, poDetail = null;
  function poTekenLijst() {
    const vak = document.getElementById('vpPatientorders');
    if (actie() !== 'retourneren') { vak.style.display = 'none'; return; }
    fetch('api/patientorder_retour.php', { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (orders) {
      if (!Array.isArray(orders) || !orders.length) { vak.style.display = 'none'; poOrder = null; poDetail = null; return; }
      if (poOrder && !orders.some(function (o) { return o.sleutel === poOrder; })) { poOrder = null; poDetail = null; }
      let h = '<div class="po-blok"><div class="po-kop">🏥 <strong>' + t('poTitel') + '</strong><span class="muted">' + escapeHtml(t('poUitleg')) + '</span></div><div class="po-orders">'
        + '<button type="button" class="po-order' + (poOrder ? '' : ' actief') + '" data-sleutel="">' + escapeHtml(t('poGeen')) + '</button>';
      orders.forEach(function (o) {
        h += '<button type="button" class="po-order' + (o.sleutel === poOrder ? ' actief' : '') + '" data-sleutel="' + escapeAttr(o.sleutel) + '">'
          + '<b>' + escapeHtml([o.procedure || t('oneOffOrder'), o.specialist].filter(Boolean).join(' · ')) + '</b>'
          + '<span>' + escapeHtml([t('colPatientNo') + ' ' + o.patientnummer, String(o.datum).substring(0, 10)].join(' · ')) + '</span>'
          + '<span class="po-tel">' + escapeHtml(tf('poTelling', { aanwezig: o.aanwezig, verbruikt: o.verbruikt, retour: o.retour })) + '</span>'
          + '<span class="po-inhoud">' + escapeHtml(o.inhoud.length > 70 ? o.inhoud.substring(0, 70) + '…' : o.inhoud) + '</span></button>';
      });
      h += '</div><div id="poDetail"></div></div>';
      vak.innerHTML = h;
      vak.style.display = '';
      vak.querySelectorAll('.po-order').forEach(function (b) {
        b.addEventListener('click', function () {
          poOrder = this.getAttribute('data-sleutel') || null; poDetail = null;
          vak.querySelectorAll('.po-order').forEach(function (x) { x.classList.toggle('actief', x === b); });
          poTekenDetail();
          lijst.vernieuw();
        });
      });
      poTekenDetail();
    }).catch(function () { vak.style.display = 'none'; });
  }
  function poTekenDetail(detail) {
    const vak = document.getElementById('poDetail');
    if (!vak) return;
    if (!poOrder) { vak.innerHTML = ''; return; }
    const teken = function (d) {
      poDetail = d;
      if (!d || d.error) { vak.innerHTML = '<p class="empty">' + escapeHtml((d && d.error) || t('somethingWrong')) + '</p>'; return; }
      const STATUS = { ontvangen: ['📦', 'poAanwezig', 'aanwezig'], verbruikt: ['✅', 'poVerbruikt', 'verbruikt'], retour: ['↩️', 'poRetour', 'retour'], voorraad: ['🗄️', 'poVoorraad', 'voorraad'] };
      let h = '<table class="po-items"><tr><th>' + t('colProduct') + '</th><th>' + t('colLot') + '</th><th>' + t('colExpiryDate') + '</th><th>' + t('colStatus') + '</th></tr>';
      d.items.forEach(function (it) {
        const st = STATUS[it.status] || ['', it.status, ''];
        const wanneer = it.op ? String(it.op).substring(8, 10) + '-' + String(it.op).substring(5, 7) : '';
        const extra = it.status === 'verbruikt' ? [wanneer, it.specialist].filter(Boolean).join(' · ') : (it.status !== 'ontvangen' ? wanneer : '');
        h += '<tr class="po-' + st[2] + '"><td>' + escapeHtml(it.naam) + (it.ref ? ' <code>' + escapeHtml(it.ref) + '</code>' : '') + '</td><td>' + escapeHtml(it.lot || '-') + '</td>'
          + '<td>' + escapeHtml(it.vervaldatum ? String(it.vervaldatum).split('-').reverse().join('-') : '-') + '</td>'
          + '<td><span class="po-status">' + st[0] + ' ' + escapeHtml(t(st[1])) + '</span>' + (extra ? ' <span class="muted">' + escapeHtml(extra) + '</span>' : '') + '</td></tr>';
      });
      h += '</table><div class="po-acties"><span class="form-hint">' + escapeHtml(tf('poScanHint', { n: d.telling.ontvangen })) + '</span>'
        + (d.telling.ontvangen ? '<button type="button" class="action-btn" id="poRest">' + t('poRestKnop') + '</button>' : '') + '</div>';
      vak.innerHTML = h;
      wire('poRest', function () {
        if (!window.confirm(tf('poRestBevestig', { n: d.telling.ontvangen }))) return;
        apiPost('api/patientorder_retour.php', { actie: 'rest_voorraad', order: poOrder }, function (res) {
          if (!res || res.success === false) { alert((res && res.error) || t('somethingWrong')); return; }
          document.getElementById('scanResultaat').innerHTML = '<div class="scan-resultaat"><div class="scan-resultaat-titel">✓ ' + escapeHtml(tf('poRestKlaar', { n: res.aantal })) + '</div></div>';
          poOrder = null; poDetail = null; poTekenLijst(); lijst.vernieuw();
        }, function (err) { alert((err && err.error) || t('somethingWrong')); });
      });
    };
    if (detail) { teken(detail); return; }
    vak.innerHTML = '<p class="form-hint">' + t('loading') + '</p>';
    fetch('api/patientorder_retour.php?order=' + encodeURIComponent(poOrder), { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(teken);
  }
  const lijst = initScanLijst({
    ta: 'vpGs1', lijst: 'vpLijst', soort: 'verplaatsen', knop: 'vpSubmit',
    locatie: van, locatieKnoppen: ['vpVanLocatie', 'vpNaarLocatie'],
    knopTekst: function (n) {
      if (actie() === 'retourneren' && poOrder) return tf('poKnop', { n: n, van: van() });
      return actie() === 'verplaatsen' ? tf('tfKnopVerplaats', { n: n, van: van(), naar: naar() }) : tf('tfKnopRetour', { n: n, van: van() });
    },
    // Scanbalk: past dit product bij de gekozen patiëntorder?
    balkMelding: function (g) {
      if (actie() !== 'retourneren' || !poOrder || !poDetail || !poDetail.items) return null;
      const aanwezig = poDetail.items.some(function (it) { return it.ean === g.ean && it.status === 'ontvangen' && (!g.lot || !it.lot || it.lot === g.lot); });
      return aanwezig ? null : t('poNietInOrder');
    },
    onInput: function () { document.getElementById('scanResultaat').innerHTML = ''; },
  });
  document.querySelectorAll('.modus-knop').forEach(function (b) {
    b.addEventListener('click', function () {
      document.querySelectorAll('.modus-knop').forEach(function (x) { x.classList.toggle('active', x === b); });
      const a = this.getAttribute('data-actie');
      document.getElementById('vpActie').value = a;
      const isVerplaats = a === 'verplaatsen';
      document.getElementById('vpNaarGroup').style.display = isVerplaats ? '' : 'none';
      document.getElementById('vpPijl').style.display = isVerplaats ? '' : 'none';
      document.getElementById('vpRedenWrap').innerHTML = keuzeknoppenHtml('vpReden', REDENEN[a], REDENEN[a][0]);
      bindKeuzeknoppen('vpReden');
      controleerZelfde();
      poTekenLijst();
      lijst.vernieuw();
    });
  });
  controleerZelfde();
  document.getElementById('vpGs1').focus();

  const btn = document.getElementById('vpSubmit');
  // $lotloos/$lotInvoer: zie includes/transacties.php::losLottenOp() en
  // de toelichting bij doSubmit() in renderScanOntvangstForm().
  function doSubmit(omschrijvingen, lotloos, lotInvoer) {
    const errorEl = document.getElementById('formError');
    errorEl.style.display = 'none';
    btn.disabled = true;

    if (actie() === 'verplaatsen' && van() === naar()) {
      btn.disabled = false;
      errorEl.textContent = t('tfZelfdeLocatie');
      errorEl.style.display = 'block';
      return;
    }
    // Retour van een gekozen patiëntorder: eigen endpoint, alleen stukken van die order (v1.1.10).
    const viaOrder = actie() === 'retourneren' && poOrder;
    apiPost(viaOrder ? 'api/patientorder_retour.php' : 'api/verplaatsing.php', viaOrder ? {
      actie: 'retour', order: poOrder,
      gs1_raw: document.getElementById('vpGs1').value,
      van_locatie: van(),
      reden: document.getElementById('vpReden').value,
      opmerking: document.getElementById('vpOpmerking').value,
    } : {
      actie: actie(),
      gs1_raw: document.getElementById('vpGs1').value,
      van_locatie: van(),
      naar_locatie: naar(),
      reden: document.getElementById('vpReden').value,
      opmerking: document.getElementById('vpOpmerking').value,
      omschrijvingen: omschrijvingen || {},
      lot_invoer: lotInvoer || {},
    }, function (result) {
      if (viaOrder && result && result.success === false && result.error) {
        btn.disabled = false;
        errorEl.textContent = result.error;
        errorEl.style.display = 'block';
        return;
      }
      if (result.onbekend) {
        btn.disabled = false;
        toonOnbekendeBarcodesPaneel('onbekendPaneel', result.onbekendeRegels, function (oms, lotl) {
          doSubmit(oms, lotl, lotInvoer);
        }, true);
        return;
      }
      if (result.lotOntbrekend) {
        btn.disabled = false;
        toonLotOntbrekendPaneel('lotPaneel', result.lotProblemen, function (li) {
          doSubmit(omschrijvingen, lotloos, li);
        });
        return;
      }
      // Zelfde soort "slimme ruimte"-melding als bij Verbruik Scannen --
      // hier voor de
      // 'retourneren'-actie: staat het product niet in de gekozen
      // 'van'-locatie maar wel in Berging, dan is de retour daar
      // automatisch vandaan geboekt (zie retournering() in
      // includes/transacties.php). Bij 'verplaatsen' is result.omgeleid
      // altijd leeg, dus dit blok is dan gewoon een no-op.
      const omgeleidRegels = (result.omgeleid || []).map(function (r) { return tf('suOmgeleidRegel', { naam: r.naam, van: r.van, naar: r.naar }); });
      toonScanResultaat('scanResultaat', tf('tfProcessed', { n: result.verwerkt }), lijst.groepen(),
        omgeleidRegels.length ? [t('suOmgeleidTitel')].concat(omgeleidRegels) : [], 'vpGs1');
      lijst.wissen();
      // : op deze pagina blijven i.p.v. naar Home --
      // zie de toelichting bij renderScanOntvangstForm() hierboven.
      btn.disabled = false;
      document.getElementById('vpGs1').value = '';
      document.getElementById('vpOpmerking').value = '';
      document.getElementById('onbekendPaneel').innerHTML = '';
      document.getElementById('lotPaneel').innerHTML = '';
      if (viaOrder) { if (result.detail && result.detail.telling.ontvangen) poTekenDetail(result.detail); poTekenLijst(); }
      document.getElementById('vpGs1').focus();
    }, function (err) {
      btn.disabled = false;
      errorEl.textContent = err.error || t('somethingWrong');
      errorEl.style.display = 'block';
    });
  }
  btn.addEventListener('click', function () { doSubmit({}, {}, {}); });
}

// -----------------------------------------------------------------
// Eenmalige bestelling (patiëntgebonden, migratieplan hoofdstuk 4.7/8)
// -----------------------------------------------------------------
// -----------------------------------------------------------------
// Catalogus-kiezer voor patiëntgebonden bestellingen (v1.1.10): de
// producten van de procedure (bijv. EVAR Gore), per onderdeel, met zoeken
// en per product een aantal. Zie includes/procedure_catalogus.php.
// -----------------------------------------------------------------
function catalogusKiezerHtml(producten, proc) {
  const groepen = [];
  const perNaam = {};
  producten.forEach(function (p) {
    const k = p.merk + ' · ' + p.onderdeel;
    if (!perNaam[k]) { perNaam[k] = { titel: p.onderdeel, merk: p.merk, items: [] }; groepen.push(perNaam[k]); }
    perNaam[k].items.push(p);
  });
  let h = '<div class="ck"><div class="ck-kop"><strong>' + escapeHtml(tf('oeCatalogusTitel', { proc: proc })) + '</strong>'
    + '<input type="search" class="ck-zoek" placeholder="' + escapeAttr(t('oeCatalogusZoek')) + '"></div>';
  groepen.forEach(function (g, gi) {
    h += '<details class="ck-groep"' + (gi === 0 ? ' open' : '') + '><summary><span class="ck-merk">' + escapeHtml(g.merk) + '</span> ' + escapeHtml(g.titel)
      + ' <span class="ck-teller" data-groep="' + gi + '"></span><span class="muted">' + g.items.length + '</span></summary><div class="ck-lijst">';
    g.items.forEach(function (p) {
      h += '<div class="ck-rij" data-ean="' + escapeAttr(p.ean) + '" data-groep="' + gi + '" data-zoek="' + escapeAttr((p.naam + ' ' + p.ref + ' ' + p.maat).toLowerCase()) + '">'
        + '<div class="ck-info"><b>' + escapeHtml(p.maat || p.naam) + '</b><code>' + escapeHtml(p.ref) + '</code>'
        + (p.voorraad > 0 ? '<span class="ck-voorraad">' + escapeHtml(tf('oeOpVoorraad', { n: p.voorraad })) + '</span>' : '') + '</div>'
        + '<div class="ck-stepper"><button type="button" class="ck-min" aria-label="-">−</button><span class="ck-n">0</span><button type="button" class="ck-plus" aria-label="+">+</button></div></div>';
    });
    h += '</div></details>';
  });
  return h + '</div>';
}
function bindCatalogusKiezer(vak, producten, keuze, onWijzig) {
  function zet(rij, n) {
    const ean = rij.getAttribute('data-ean');
    keuze[ean] = Math.max(0, Math.min(99, n));
    rij.querySelector('.ck-n').textContent = keuze[ean];
    rij.classList.toggle('gekozen', keuze[ean] > 0);
    const gi = rij.getAttribute('data-groep');
    let som = 0;
    vak.querySelectorAll('.ck-rij[data-groep="' + gi + '"]').forEach(function (r) { som += keuze[r.getAttribute('data-ean')] || 0; });
    vak.querySelector('.ck-teller[data-groep="' + gi + '"]').textContent = som ? tf('oeGroepGekozen', { n: som }) : '';
    onWijzig();
  }
  vak.querySelectorAll('.ck-rij').forEach(function (rij) {
    rij.querySelector('.ck-plus').addEventListener('click', function () { zet(rij, (keuze[rij.getAttribute('data-ean')] || 0) + 1); });
    rij.querySelector('.ck-min').addEventListener('click', function () { zet(rij, (keuze[rij.getAttribute('data-ean')] || 0) - 1); });
  });
  const zoek = vak.querySelector('.ck-zoek');
  zoek.addEventListener('input', function () {
    const woorden = this.value.toLowerCase().split(/\s+/).filter(Boolean);
    vak.querySelectorAll('.ck-groep').forEach(function (g) {
      let zichtbaar = 0;
      g.querySelectorAll('.ck-rij').forEach(function (r) {
        const ok = woorden.every(function (w) { return r.getAttribute('data-zoek').indexOf(w) !== -1; });
        r.style.display = ok ? '' : 'none';
        if (ok) zichtbaar++;
      });
      g.style.display = zichtbaar ? '' : 'none';
      if (woorden.length && zichtbaar) g.open = true;
    });
  });
}

// -----------------------------------------------------------------
// Aanvraag: patiëntgebonden bestelling met meerdere regels (v1.1.10).
// Overzicht, "besteld" aanvinken, kopiëren voor OBZ en ontvangen door te
// scannen: elke scan gaat naar de regel met hetzelfde product.
// -----------------------------------------------------------------
function showEenmaligeAanvraag(id, netAangemaakt) {
  setRoute('eenmalige-aanvraag', id);
  currentPage = 'eenmalige-aanvraag';
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  fetch('api/eenmalige_bestelling.php?aanvraag=' + encodeURIComponent(id), { credentials: 'same-origin' })
    .then(function (r) { return r.json(); }).then(function (a) { renderEenmaligeAanvraag(a, netAangemaakt); })
    .catch(function () { document.getElementById('content').innerHTML = '<p class="empty">' + t('hwLoadError') + '</p>'; });
}
function eaObzTekst(a) {
  return a.regels.map(function (r) { return r.aangevraagd + 'x ' + (r.ref ? r.ref + ' - ' : '') + r.omschrijving.replace(/\s*\([^)]*\)\s*$/, ''); }).join('\n');
}
function renderEenmaligeAanvraag(a, netAangemaakt, melding) {
  const content = document.getElementById('content');
  if (!a || a.error) { content.innerHTML = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><p class="empty">' + escapeHtml((a && a.error) || t('somethingWrong')) + '</p>'; wire('backBtn', goBack); return; }
  const pct = a.aangevraagd ? Math.round(100 * a.ontvangen / a.aangevraagd) : 0;
  const nogTeBestellen = a.regels.filter(function (r) { return r.status === 'Aangevraagd'; }).length;
  let html = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button>';
  if (netAangemaakt) html += '<div class="scan-resultaat"><div class="scan-resultaat-titel">✓ ' + escapeHtml(t('oeRequested')) + '</div><p class="form-hint" style="margin:0">' + escapeHtml(t('eaNuBestellen')) + '</p></div>';
  if (melding) html += melding;
  html += '<div class="pl-kop"><div class="pl-kop-icoon">🏥</div><div><h2 style="margin:0">' + escapeHtml(t('eaTitel')) + (a.procedure ? ' · ' + escapeHtml(a.procedure) : '') + '</h2><div class="pl-kop-sub">'
    + escapeHtml([t('colPatientNo') + ' ' + a.patientnummer, a.specialist, tf('eaBesteldDoor', { naam: a.besteller || '-' }), String(a.tijdstempel).substring(0, 16)].filter(Boolean).join(' · ')) + '</div></div></div>';
  html += '<div class="ea-voortgang ' + (a.compleet ? 'compleet' : '') + '"><div><strong>' + escapeHtml(a.compleet ? t('eaCompleet') : tf('eaOntvangenVan', { n: a.ontvangen, m: a.aangevraagd })) + '</strong>'
    + (nogTeBestellen ? ' <span class="ea-nog">' + escapeHtml(tf('eaNogBestellen', { n: nogTeBestellen })) + '</span>' : '') + '</div><div class="bv-balk"><div class="bv-balk-vul" style="width:' + pct + '%"></div></div></div>';
  html += '<div class="edit-actions" style="margin:0.6rem 0"><button type="button" class="action-btn" id="eaKopieer">' + t('eaKopieer') + '</button>'
    + ' <button type="button" class="action-btn" id="eaBewerk">' + t('eaBewerk') + '</button>'
    + (nogTeBestellen ? ' <button type="button" class="edit-save" id="eaAllesBesteld">' + t('eaAllesBesteld') + '</button>' : '') + '</div>';
  html += '<table class="ea-tabel"><tr><th>' + t('colProduct') + '</th><th>' + t('bsColArtikelnr') + '</th><th>' + t('eaAantal') + '</th><th>' + t('eaBesteld') + '</th><th>' + t('eaOntvangen') + '</th></tr>';
  a.regels.forEach(function (r) {
    html += '<tr class="' + (r.compleet ? 'ea-klaar' : '') + '"><td><a class="product-link ea-regel" data-id="' + r.id + '"' + (r.ean ? ' data-ean="' + escapeAttr(r.ean) + '"' : '') + '>' + escapeHtml(r.omschrijving) + '</a>'
      + (r.tijdelijkeEan ? '<div class="muted" style="font-size:12px">' + escapeHtml(t('eaBarcodeVolgt')) + '</div>' : '') + '</td>'
      + '<td>' + (r.ref ? '<code class="bs-artikelnr">' + escapeHtml(r.ref) + '</code>' : '-') + '</td><td><strong>' + r.aangevraagd + '</strong></td>'
      + '<td><input type="checkbox" class="ea-besteld" data-id="' + r.id + '"' + (r.status !== 'Aangevraagd' ? ' checked' : '') + (r.status === 'Ontvangen' || r.status === 'Gebruikt' ? ' disabled' : '') + '></td>'
      + '<td>' + (r.compleet ? '<span class="bv-vink">✓</span> ' : '') + r.ontvangen + ' / ' + r.aangevraagd + '</td></tr>';
  });
  html += '</table>';
  if (!a.compleet) {
    html += stapHtml('📦', t('eaScanTitel'), '<p class="form-hint">' + t('eaScanHint') + '</p>' + scanVakHtml('eaGs1', 'eaGs1Hint', 'eaLijst')
      + '<div id="formError" class="login-error" style="display:none;"></div><div class="edit-actions"><button class="edit-save" id="eaOntvang">' + t('eaOntvangKnop') + '</button></div>');
  }
  content.innerHTML = html;
  wire('backBtn', goBack);
  // Productnaam -> productpagina (v1.1.10); een regel zonder product (vrije tekst) -> die regel.
  content.querySelectorAll('.ea-regel').forEach(function (el) {
    el.addEventListener('click', function () {
      if (this.getAttribute('data-ean')) showProductDetail(this.getAttribute('data-ean'));
      else showEenmaligeBestellingDetail(this.getAttribute('data-id'));
    });
  });
  wire('eaKopieer', function () {
    const tekst = eaObzTekst(a);
    const knop = document.getElementById('eaKopieer');
    const klaar = function () { knop.textContent = t('eaGekopieerd'); setTimeout(function () { knop.textContent = t('eaKopieer'); }, 2000); };
    if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(tekst).then(klaar, function () { window.prompt(t('eaKopieer'), tekst); });
    else window.prompt(t('eaKopieer'), tekst);
  });
  wire('eaBewerk', function () { bewerkEenmaligeAanvraag(a); });
  wire('eaAllesBesteld', function () {
    apiPost('api/eenmalige_bestelling.php', { actie: 'aanvraag_besteld', aanvraag_id: a.aanvraag_id }, function () { showEenmaligeAanvraag(a.aanvraag_id); }, function (err) { alert((err && err.error) || t('somethingWrong')); });
  });
  content.querySelectorAll('.ea-besteld').forEach(function (c) {
    c.addEventListener('change', function () {
      const box = this;
      apiPost('api/eenmalige_bestelling.php', { actie: 'aanvraag_besteld', aanvraag_id: a.aanvraag_id, ids: [box.getAttribute('data-id')], besteld: box.checked },
        function () { showEenmaligeAanvraag(a.aanvraag_id); }, function (err) { box.checked = !box.checked; alert((err && err.error) || t('somethingWrong')); });
    });
  });
  if (!a.compleet) {
    initGs1ScanHint('eaGs1', 'eaGs1Hint');
    const lijst = initScanLijst({ ta: 'eaGs1', lijst: 'eaLijst', soort: 'ontvangst', knop: 'eaOntvang', locatie: function () { return ''; },
      knopTekst: function (n) { return tf('eaOntvangKnopN', { n: n }); } });
    const btn = document.getElementById('eaOntvang');
    btn.addEventListener('click', function () {
      const errorEl = document.getElementById('formError');
      errorEl.style.display = 'none';
      btn.disabled = true;
      apiPost('api/eenmalige_bestelling.php', { actie: 'aanvraag_ontvangst', aanvraag_id: a.aanvraag_id, gs1_raw: document.getElementById('eaGs1').value }, function (res) {
        btn.disabled = false;
        if (!res || res.success === false) { errorEl.textContent = (res && res.error) || t('somethingWrong'); errorEl.style.display = 'block'; return; }
        lijst.wissen();
        renderEenmaligeAanvraag(res.aanvraag, false, '<div class="scan-resultaat"><div class="scan-resultaat-titel">✓ ' + escapeHtml(tf('eaOntvangenMelding', { n: res.verwerkt })) + '</div></div>');
      }, function (err) { btn.disabled = false; errorEl.textContent = (err && err.error) || t('somethingWrong'); errorEl.style.display = 'block'; });
    });
  }
}

// Hele patiëntorder bewerken (v1.1.10): gegevens voor alle regels, aantallen,
// regels weghalen (als er nog niets ontvangen is) en producten toevoegen.
function bewerkEenmaligeAanvraag(a) {
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  StocuroRun.withSuccessHandler(function (specialisten) {
    StocuroRun.withSuccessHandler(function (procedures) {
      StocuroRun.withSuccessHandler(function (gebruikers) {
        renderEenmaligeAanvraagBewerk(a, specialisten, procedures, gebruikers);
      }).getGebruikersNamen();
    }).getProcedureTypen();
  }).getSpecialisten();
}
function renderEenmaligeAanvraagBewerk(a, specialisten, procedures, gebruikers) {
  const content = document.getElementById('content');
  const procOpties = (procedures || []).filter(function (p) { return p.actief == 1 || p.naam === a.procedure; });
  let html = '<button class="back-btn" id="eabTerug">' + t('cancel') + '</button><h2>' + t('eabTitel') + '</h2>';
  html += '<div id="formError" class="login-error" style="display:none;"></div>';
  html += '<div class="edit-section-box"><div class="section-title">' + t('eabGegevens') + '</div><p class="form-hint">' + t('eabGegevensHint') + '</p><div class="edit-grid">'
    + '<div class="form-group"><label>' + t('colPatientNo') + '</label><input type="text" id="eabPatient" value="' + escapeAttr(a.patientnummer || '') + '"></div>'
    + '<div class="form-group"><label>' + t('colProcedure') + '</label><select id="eabProcedure"><option value="">' + t('oeSelectProcedure') + '</option>'
    + procOpties.map(function (p) { return '<option value="' + escapeAttr(p.naam) + '"' + (p.naam === a.procedure ? ' selected' : '') + '>' + escapeHtml(p.naam) + '</option>'; }).join('') + '</select></div>'
    + '<div class="form-group"><label>' + t('colSpecialist') + '</label><select id="eabSpecialist"><option value="">' + t('oeSelectSpecialist') + '</option>'
    + specialistOptionsHtml((specialisten || []).filter(function (x) { return (x.actief == 1 && (x.type === 'specialist' || x.type === 'laborant')) || x.naam === a.specialist; }), a.specialist || '') + '</select></div>'
    + '<div class="form-group"><label>' + t('colOrderedBy') + '</label><select id="eabBesteller">' + bestellerOptiesHtml(gebruikers, a.besteller || '') + '</select></div>'
    + '</div><div class="form-group"><label>' + t('colNote') + '</label><textarea id="eabOpmerking" rows="2">' + escapeHtml(a.opmerking || '') + '</textarea></div></div>';
  html += '<div class="edit-section-box"><div class="section-title">' + t('eabProducten') + '</div>'
    + '<table class="ea-tabel"><tr><th>' + t('colProduct') + '</th><th>' + t('bsColArtikelnr') + '</th><th>' + t('eaAantal') + '</th><th>' + t('eaOntvangen') + '</th><th>' + t('eabWeg') + '</th></tr>';
  a.regels.forEach(function (r) {
    html += '<tr class="eab-rij" data-id="' + r.id + '"><td>' + escapeHtml(r.omschrijving) + '</td><td>' + (r.ref ? '<code class="bs-artikelnr">' + escapeHtml(r.ref) + '</code>' : '-') + '</td>'
      + '<td><input type="number" class="eab-aantal" min="' + Math.max(1, r.ontvangen) + '" max="99" value="' + r.aangevraagd + '" style="width:5rem"></td>'
      + '<td>' + r.ontvangen + '</td>'
      + '<td><input type="checkbox" class="eab-weg"' + (r.ontvangen > 0 ? ' disabled title="' + escapeAttr(t('eabWegNiet')) + '"' : '') + '></td></tr>';
  });
  html += '</table></div>';
  const catalogi = (procedures || []).filter(function (p) { return p.actief == 1 && (p.catalogus || []).length; });
  if (catalogi.length) {
    const voorkeur = catalogi.find(function (p) { return p.naam === a.procedure; }) || catalogi[0];
    html += '<div class="edit-section-box"><div class="section-title">' + t('eabToevoegen') + '</div>'
      + '<div class="form-group"><label>' + t('ebeCatKies') + '</label><select id="eabCatProcedure">' + catalogi.map(function (p) {
        return '<option value="' + escapeAttr(p.naam) + '"' + (p === voorkeur ? ' selected' : '') + '>' + escapeHtml(p.naam + ' (' + p.catalogus.join(', ') + ')') + '</option>';
      }).join('') + '</select></div><div id="eabCatKiezer"></div><div id="eabCatSamenvatting"></div></div>';
  }
  html += '<div class="edit-actions"><button class="edit-save" id="eabOpslaan">' + t('save') + '</button><button class="edit-cancel" id="eabAnnuleer">' + t('cancel') + '</button></div>';
  content.innerHTML = html;
  const terug = function () { renderEenmaligeAanvraag(a); };
  wire('eabTerug', terug); wire('eabAnnuleer', terug);
  content.querySelectorAll('.eab-weg').forEach(function (c) {
    c.addEventListener('change', function () { this.closest('tr').classList.toggle('eab-doorgestreept', this.checked); });
  });
  let catKeuze = {}, catProducten = [];
  function catSamenvatting() {
    const gekozen = catProducten.filter(function (p) { return catKeuze[p.ean] > 0; });
    const stuks = gekozen.reduce(function (s2, p) { return s2 + catKeuze[p.ean]; }, 0);
    document.getElementById('eabCatSamenvatting').innerHTML = gekozen.length ? '<div class="eb-samenvatting"><strong>' + escapeHtml(tf('eabErbij', { n: gekozen.length, stuks: stuks })) + '</strong><ul>'
      + gekozen.map(function (p) { return '<li>' + catKeuze[p.ean] + '× ' + escapeHtml(p.naam) + (p.ref ? ' <code>' + escapeHtml(p.ref) + '</code>' : '') + '</li>'; }).join('') + '</ul></div>' : '';
  }
  function laadCat() {
    const proc = document.getElementById('eabCatProcedure').value;
    const vak = document.getElementById('eabCatKiezer');
    catKeuze = {}; catProducten = []; catSamenvatting();
    vak.innerHTML = '<p class="form-hint">' + t('loading') + '</p>';
    fetch('api/eenmalige_bestelling.php?catalogus=' + encodeURIComponent(proc), { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (c) {
      catProducten = (c && c.producten) || [];
      vak.innerHTML = catProducten.length ? catalogusKiezerHtml(catProducten, proc) : '<p class="empty">' + t('ebeCatLeeg') + '</p>';
      if (catProducten.length) {
        bindCatalogusKiezer(vak, catProducten, catKeuze, catSamenvatting);
        vak.querySelectorAll('.ck-groep').forEach(function (g) { g.open = false; }); // ingeklapt: je voegt meestal maar iets toe
      }
    }).catch(function () { vak.innerHTML = '<p class="empty">' + t('hwLoadError') + '</p>'; });
  }
  if (document.getElementById('eabCatProcedure')) { document.getElementById('eabCatProcedure').addEventListener('change', laadCat); laadCat(); }
  wire('eabOpslaan', function () {
    const errorEl = document.getElementById('formError');
    errorEl.style.display = 'none';
    const regels = Array.from(content.querySelectorAll('.eab-rij')).map(function (tr) {
      return { id: +tr.getAttribute('data-id'), aantal: parseInt(tr.querySelector('.eab-aantal').value, 10) || 1, verwijder: tr.querySelector('.eab-weg').checked };
    });
    const nieuw = catProducten.filter(function (p) { return catKeuze[p.ean] > 0; }).map(function (p) { return { ean: p.ean, aantal: catKeuze[p.ean] }; });
    if (regels.every(function (r) { return r.verwijder; }) && !nieuw.length && !window.confirm(t('eabAllesWeg'))) return;
    const knop = document.getElementById('eabOpslaan');
    knop.disabled = true;
    apiPost('api/eenmalige_bestelling.php', {
      actie: 'aanvraag_bewerken', aanvraag_id: a.aanvraag_id,
      patientnummer: document.getElementById('eabPatient').value, procedure_type: document.getElementById('eabProcedure').value,
      specialist: document.getElementById('eabSpecialist').value, besteller: document.getElementById('eabBesteller').value,
      opmerking: document.getElementById('eabOpmerking').value, regels: regels, nieuw: nieuw,
    }, function (res) {
      if (!res || res.success === false) { knop.disabled = false; errorEl.textContent = (res && res.error) || t('somethingWrong'); errorEl.style.display = 'block'; window.scrollTo(0, 0); return; }
      if (res.weg) { showBestellingen(); return; }
      renderEenmaligeAanvraag(res.aanvraag, false, '<div class="scan-resultaat"><div class="scan-resultaat-titel">✓ ' + escapeHtml(t('eabOpgeslagen')) + '</div></div>');
    }, function (err) { knop.disabled = false; errorEl.textContent = (err && err.error) || t('somethingWrong'); errorEl.style.display = 'block'; window.scrollTo(0, 0); });
  });
}

function showEenmaligeBestelling() {
  setRoute('eenmalige-bestelling');
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  StocuroRun.withSuccessHandler(function (specialisten) {
    StocuroRun.withSuccessHandler(function (procedures) {
      renderEenmaligeBestellingForm(specialisten, procedures);
    }).getProcedureTypen();
  }).getSpecialisten();
}

// Bij het AANMAKEN van een eenmalige
// bestelling is het fysieke product er nog niet -- dus geen GS1-scan,
// EAN, lot of vervaldatum meer op dit formulier, dat gebeurt allemaal
// pas op de bewerkpagina zodra de bestelling daadwerkelijk binnenkomt
// (zie renderEenmaligeBestellingEdit()). Besteller is niet langer een
// vrij in te typen naam, maar altijd de ingelogde gebruiker zelf (ook
// server-side afgedwongen, zie includes/eenmalige_bestellingen.php::
// addEenmaligeBestelling()) -- dus geen invoerveld meer, alleen een
// informatieve regel.
function renderEenmaligeBestellingForm(specialisten, procedures) {
  // v1.0.82: stapkaarten; procedure en specialist als keuzeknoppen. Alleen
  // specialisten, tenzij de gekozen procedure voor laboranten is
  // opengezet (zelfde regel als Verbruik, server-side afgedwongen in
  // includes/eenmalige_bestellingen.php::eenmaligeSpecialistFout()).
  const actieveProcedures = (procedures || []).filter(function (p) { return p.actief == 1; });
  const actieveSpecialisten = (specialisten || []).filter(function (x) { return x.actief == 1; });
  function specialistNamen(procedureNaam) {
    const proc = actieveProcedures.find(function (p) { return p.naam === procedureNaam; });
    const magLaborant = !!(proc && proc.laborant_toegestaan == 1);
    return actieveSpecialisten.filter(function (x) { return x.type === 'specialist' || (magLaborant && x.type === 'laborant'); })
      .map(function (x) { return x.naam; });
  }
  function licentieMap() {
    const m = {};
    actieveSpecialisten.forEach(function (x) { if (x.licentie_geblokkeerd == 1) m[x.naam] = t('guLicentieGeblokkeerd'); });
    return m;
  }
  let html = '<h2>' + t('oneOffOrder') + '</h2>';
  html += '<p class="form-hint">' + t('oeHint') + '</p>';
  html += '<div id="ebResultaat"></div>';
  html += '<div id="formError" class="login-error" style="display:none;"></div>';
  // v1.1.10: eerst patiënt, dan procedure + specialist, dan wat er besteld
  // wordt: uit de catalogus van de procedure (bijv. EVAR Gore) en/of vrij.
  html += stapHtml(1, t('oeStapPatient'),
    '<div class="form-group"><label>' + t('oePatientNumber') + '</label><input type="text" id="ebPatient" required></div>');
  html += stapHtml(2, t('oeStapVoorWie'),
    '<div class="form-group"><label>' + t('oeProcedureType') + '</label>' + keuzeknoppenHtml('ebProcedure', actieveProcedures.map(function (p) { return p.naam; }), '') + '</div>'
    + '<div class="form-group"><label>' + t('oeSpecialist') + '</label><div id="ebSpecialistWrap">' + keuzeknoppenHtml('ebSpecialist', specialistNamen(''), '', licentieMap()) + '</div>'
    + '<p class="form-hint">' + t('oeSpecialistHint') + '</p></div>');
  html += stapHtml(3, t('oeStapWat'), '<div id="ebCatalogus"></div>'
    + '<div class="form-group"><label id="ebOmschrijvingLabel">' + t('oeProductDescription') + '</label><input type="text" id="ebOmschrijving"></div>'
    + opmerkingUitklapHtml('ebOpmerking'));
  html += '<div id="ebKeuzeSamenvatting"></div>';
  html += '<p class="form-hint">' + escapeHtml(besteldDoorHint()) + '</p>';
  html += '<div class="edit-actions"><button class="edit-save" id="ebSubmit">' + t('oeRequest') + '</button><button class="edit-cancel" id="ebOverzicht">' + t('oeViewOverview') + '</button></div>';
  html += '<div id="ebLijst"></div>';

  document.getElementById('content').innerHTML = html;
  wire('backBtn', goBack);
  bindKeuzeknoppen('ebSpecialist');
  // Catalogus van de gekozen procedure (v1.1.10).
  let ebKeuze = {}, ebProducten = [];
  function tekenSamenvatting() {
    const el = document.getElementById('ebKeuzeSamenvatting');
    const gekozen = ebProducten.filter(function (p) { return ebKeuze[p.ean] > 0; });
    if (!gekozen.length) { el.innerHTML = ''; return; }
    const stuks = gekozen.reduce(function (a, p) { return a + ebKeuze[p.ean]; }, 0);
    el.innerHTML = '<div class="eb-samenvatting"><strong>' + escapeHtml(tf('oeGekozen', { n: gekozen.length, stuks: stuks })) + '</strong><ul>'
      + gekozen.map(function (p) { return '<li>' + ebKeuze[p.ean] + '× ' + escapeHtml(p.naam) + (p.ref ? ' <code>' + escapeHtml(p.ref) + '</code>' : '') + '</li>'; }).join('') + '</ul></div>';
  }
  function laadCatalogus(proc) {
    const vak = document.getElementById('ebCatalogus');
    ebKeuze = {}; ebProducten = []; tekenSamenvatting();
    document.getElementById('ebOmschrijvingLabel').textContent = t('oeProductDescription');
    if (!proc) { vak.innerHTML = ''; return; }
    vak.innerHTML = '<p class="form-hint">' + t('loading') + '</p>';
    fetch('api/eenmalige_bestelling.php?catalogus=' + encodeURIComponent(proc), { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (c) {
      ebProducten = (c && c.producten) || [];
      if (!ebProducten.length) { vak.innerHTML = ''; return; }
      document.getElementById('ebOmschrijvingLabel').textContent = t('oeVrijeTekstExtra');
      vak.innerHTML = catalogusKiezerHtml(ebProducten, proc);
      bindCatalogusKiezer(vak, ebProducten, ebKeuze, tekenSamenvatting);
    }).catch(function () { vak.innerHTML = ''; });
  }
  bindKeuzeknoppen('ebProcedure', function (proc) {
    const huidig = document.getElementById('ebSpecialist').value;
    const namen = specialistNamen(proc);
    document.getElementById('ebSpecialistWrap').innerHTML = keuzeknoppenHtml('ebSpecialist', namen, namen.indexOf(huidig) !== -1 ? huidig : '', licentieMap());
    bindKeuzeknoppen('ebSpecialist');
    laadCatalogus(proc);
  });
  document.getElementById('ebPatient').focus();

  document.getElementById('ebSubmit').addEventListener('click', function () {
    const btn = this;
    const errorEl = document.getElementById('formError');
    errorEl.style.display = 'none';

    const patientnummer = document.getElementById('ebPatient').value.trim();
    const omschrijving = document.getElementById('ebOmschrijving').value.trim();
    const regels = ebProducten.filter(function (p) { return ebKeuze[p.ean] > 0; }).map(function (p) { return { ean: p.ean, aantal: ebKeuze[p.ean] }; });
    if (!patientnummer || (!omschrijving && !regels.length)) {
      errorEl.textContent = t(regels.length || ebProducten.length ? 'oeKiesProduct' : 'oeRequiredFields');
      errorEl.style.display = 'block';
      return;
    }

    btn.disabled = true;
    const body = {
      patientnummer: patientnummer,
      artikelomschrijving: omschrijving,
      procedure_type: document.getElementById('ebProcedure').value,
      specialist: document.getElementById('ebSpecialist').value,
      opmerking: document.getElementById('ebOpmerking').value,
    };
    if (regels.length) body.regels = regels; // aanvraag met meerdere regels (v1.1.10)
    apiPost('api/eenmalige_bestelling.php', body, function (res) {
      btn.disabled = false;
      if (res && res.success === false) {
        errorEl.textContent = res.error || t('somethingWrong');
        errorEl.style.display = 'block';
        return;
      }
      if (res && res.aanvraag_id) { showEenmaligeAanvraag(res.aanvraag_id, true); return; }
      document.getElementById('ebResultaat').innerHTML = '<div class="scan-resultaat"><div class="scan-resultaat-titel">✓ ' + escapeHtml(t('oeRequested')) + '</div>'
        + '<p class="form-hint" style="margin:0">' + escapeHtml(document.getElementById('ebOmschrijving').value) + ' · ' + escapeHtml(document.getElementById('ebPatient').value) + '</p></div>';
      // : op deze pagina blijven i.p.v. naar Home --
      // zie de toelichting bij renderScanOntvangstForm() hierboven. Dit
      // formulier is geen herhaalde-scan-flow zoals Ontvangst/Verbruik/
      // Verplaatsing, dus hier wordt het hele formulier leeggemaakt i.p.v.
      // alleen het scanveld.
      document.getElementById('ebPatient').value = '';
      document.getElementById('ebOmschrijving').value = '';
      document.getElementById('ebOpmerking').value = '';
      document.getElementById('ebPatient').focus();
    }, function (err) {
      btn.disabled = false;
      errorEl.textContent = err.error || t('somethingWrong');
      errorEl.style.display = 'block';
    });
  });

  document.getElementById('ebOverzicht').addEventListener('click', function () {
    fetch('api/eenmalige_bestelling.php', { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (data) { renderEenmaligeLijst(data); });
  });
}

function renderEenmaligeLijst(data) {
  let html = '<div class="section-title">' + t('oeRecentRequests') + '</div>';
  if (!data.length) {
    html += '<p class="empty">' + t('oeNoneYet') + '</p>';
  } else {
    html += '<table><tr><th>' + t('colDate') + '</th><th>' + t('colPatientNo') + '</th><th>' + t('colDescription') + '</th><th>' + t('colQuantity') + '</th><th>' + t('colStatus') + '</th><th>' + t('colOrderedBy') + '</th></tr>';
    data.forEach(function (item) {
      html += '<tr><td>' + escapeHtml(item.tijdstempel) + '</td>'
        + '<td><a class="eb-link" data-id="' + item.id + '">' + escapeHtml(item.patientnummer) + '</a></td>'
        + '<td><a class="eb-link" data-id="' + item.id + '">' + escapeHtml(item.artikelomschrijving) + '</a></td>'
        + '<td>' + item.hoeveelheid + '</td><td>' + statusBadgeHtml(item.status) + '</td><td>' + escapeHtml(item.besteller || '-') + '</td></tr>';
    });
    html += '</table>';
  }
  document.getElementById('ebLijst').innerHTML = html;
  document.querySelectorAll('#ebLijst .eb-link').forEach(function (el) {
    el.addEventListener('click', function () { showEenmaligeBestellingDetail(this.getAttribute('data-id')); });
  });
}

// -----------------------------------------------------------------
// Artikel toevoegen
// -----------------------------------------------------------------
// Lichtgewicht client-side "voorbeeld"-extractie van het GTIN/EAN uit
// een gescande GS1-barcode -- puur voor
// live UI-feedback zodra er gescand wordt (Artikel Toevoegen). Dezelfde
// regel als parseGS1Raw()/normalizeEAN() in includes/gs1_parser.php en
// includes/ean.php: AI 01 gevolgd door 14 cijfers, links aangevuld met
// nullen tot 14 tekens. Bij ontbreken/ongeldige input gewoon '' terug --
// nooit een event- of ander object toewijzen aan een veldwaarde (dat gaf
// eerder de "[object PointerEvent]"-bug in het EAN-veld). De server blijft
// gezaghebbend: addArtikel() parsed gs1_raw zelf opnieuw bij opslaan.
function extractEanFromGs1(raw) {
  if (!raw) return '';
  let s = String(raw).trim();
  // Leesbare notatie met haakjes: "(01)00891375002092(17)261120(10)..."
  const haakjes = s.match(/\(01\)\s*(\d{8,14})/);
  if (haakjes) s = '01' + ('00000000000000' + haakjes[1]).slice(-14);
  if (s.substr(0, 2) !== '01') return '';
  let ean = s.substr(2, 14).trim();
  if (!ean) return '';
  ean = ean.replace(/\.0$/, '').replace(/\s/g, '');
  while (ean.length < 14) ean = '0' + ean;
  return ean;
}

// "Dupliceer product" (productpagina): haalt de volledige bewerkgegevens
// van het bronartikel op en opent Artikel Toevoegen met alles vooraf
// ingevuld, BEHALVE de identificerende codes -- EAN/GS1 (de kopie is een
// ander fysiek product), doos-EAN en logistiekcode (allebei UNIQUE in de
// database, zie migraties 020/021). Foto en extra-locatie-instellingen
// kan dit formulier niet meesturen; die kopieert api/artikel_toevoegen.php
// na het aanmaken zelf (dupliceerVanEan, zie includes/artikelen.php::
// kopieerArtikelExtras()).
function dupliceerProduct(ean) {
  StocuroRun.withSuccessHandler(function (data) {
    if (data.error) { alert(data.error); return; }
    const pre = { productnaam: data.naam, specs: {}, lot_tracking: data.lotTracking };
    (data.commonFields || []).forEach(function (f) {
      if (f.key === 'gs1_raw' || f.key === 'doos_ean' || f.key === 'logistiek_code' || f.key === 'logistiek_eenheden' || f.key.indexOf('extra_') === 0) return;
      pre[f.key] = f.value === null ? '' : f.value;
    });
    (data.specFields || []).forEach(function (f) { pre.specs[f.key] = f.value === null ? '' : String(f.value); });
    showArtikelToevoegen(null, pre, null, false, data.ean);
  }).withFailureHandler(function (err) {
    alert((err && (err.error || err.message)) || t('somethingWrong'));
  }).getArtikelEditData(ean);
}

// PrefillData/vervangtVoorEan zijn optioneel, alleen gezet
// als je hier komt via "Nieuw artikel aanmaken als vervanger" op het
// bewerkscherm (renderProductEdit()) -- de bestaande aanroepen (Forms-
// menu, Onbekende Producten) blijven vanzelf werken met alleen prefillEan
// of helemaal geen argumenten.
function showArtikelToevoegen(prefillEan, prefillData, vervangtVoorEan, vanuitOnbekendeProducten, dupliceerVanEan) {
  setRoute('artikel-toevoegen');
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  fetchLocaties(function (locRows) {
    // Producent wordt een dropdown
    // van bestaande producenten i.p.v. een vrij tekstveld. Als het
    // ophalen van de producentenlijst mislukt (bijv. een groep die wel
    // artikel-toevoegen maar niet het Producenten-scherm mag zien, zie
    // includes/groepen.php), blokkeert dat het Artikel Toevoegen-
    // formulier zelf niet -- dan valt de dropdown gewoon terug op alleen
    // "nieuwe producent invoeren".
    StocuroRun.withSuccessHandler(function (producenten) {
      // Categorielijst + hun eigenschappen, voor de
      // categorie-dropdown en de daaronder dynamisch getoonde
      // eigenschapsvelden (zie renderNaSpecsVelden() hieronder). Zelfde
      // graceful-fallback-aanpak als bij producenten hierboven -- mislukt
      // dit, dan toont het formulier gewoon geen eigenschapsvelden i.p.v.
      // helemaal te blokkeren.
      StocuroRun.withSuccessHandler(function (categorieen) {
        // Kastlocatie-suggesties erbij, zelfde graceful-
        // fallback-aanpak (mislukt de suggestielijst, dan gewoon met een
        // lege lijst verder -- de dropdown valt terug op alleen "nieuw").
        StocuroRun.withSuccessHandler(function (kastlocatieSuggesties) {
          renderArtikelToevoegenForm(locRows, prefillEan, prefillData, vervangtVoorEan, producenten, categorieen, kastlocatieSuggesties, vanuitOnbekendeProducten, dupliceerVanEan);
        }).withFailureHandler(function () {
          renderArtikelToevoegenForm(locRows, prefillEan, prefillData, vervangtVoorEan, producenten, categorieen, [], vanuitOnbekendeProducten, dupliceerVanEan);
        }).getKastlocatieSuggesties();
      }).withFailureHandler(function () {
        renderArtikelToevoegenForm(locRows, prefillEan, prefillData, vervangtVoorEan, producenten, [], [], vanuitOnbekendeProducten, dupliceerVanEan);
      }).getCategorieenMetSpecs();
    }).withFailureHandler(function () {
      renderArtikelToevoegenForm(locRows, prefillEan, prefillData, vervangtVoorEan, [], [], [], vanuitOnbekendeProducten, dupliceerVanEan);
    }).getProducenten();
  });
}

// Vertaalsleutel per oorspronkelijke (seed-data) categorienaam -- zie
// toelichting bij de categorie-<select>
// hieronder in renderArtikelToevoegenForm().
const CATEGORIE_LABEL_KEYS = {
  'Stent': 'catStent', 'Voerdraad': 'catGuidewire', 'Embolisatie': 'catEmbolisation',
  'Sheath': 'catSheath', 'Ballon': 'catBalloon', 'Catheter': 'catCatheter', 'Overig': 'catOther',
};
const CATEGORIE_FALLBACK = ['Stent', 'Voerdraad', 'Embolisatie', 'Sheath', 'Ballon', 'Catheter', 'Overig'];

// : "Bij nieuwe producten alle eigenschappen als
// dropdown aanbieden voor uniformiteit, met de optie een nieuwe aan te
// maken" -- zelfde dropdown-met-"__nieuw__"-patroon als Producent
// (naProducentSelect/peProducentSelect) en Kastlocatie
// (wireKastlocatieVeld), nu ook voor de categorie-specifieke
// eigenschapsvelden (specs, zie includes/categorieen.php::
// specWaardenPerCategorie()). Gedeeld tussen Artikel Toevoegen
// (renderNaSpecsVelden) en Product bewerken (renderSpecsVeldenEdit in
// renderProductEdit()) zodat beide schermen zich identiek gedragen.
//
// selectKeyAttr is het attribuut waarmee de bestaande generieke
// veld-sweep dit veld oppikt ('data-spec-key' op Artikel Toevoegen,
// 'data-key' op Product bewerken -- daar leest saveProductEdit() alle
// input/select[data-key] generiek uit). nieuwKeyAttr is BEWUST een ANDER
// attribuut op het companion-tekstveld, zodat diezelfde generieke sweep
// niet ook de rauwe "__nieuw__"-sentinelwaarde als eigenschapswaarde
// oppikt -- de aanroeper lost dat na het verzamelen zelf op (zie
// resolveSpecNieuwVelden() hieronder), zelfde tweetraps-aanpak als de
// bestaande producent-afhandeling.
//
// Heeft deze eigenschap nog GEEN eerder ingevulde waarden (nieuwe
// categorie/eigenschap, of het allereerste product in deze categorie),
// dan gewoon een tekstveld -- een dropdown met alleen "Nieuwe
// toevoegen" erin zou de eerste invoer alleen maar omslachtiger maken.
// Controle bij invoer: maten in de productnaam vs. de eigenschappen.
// Zelfde regels als naamMatenAfwijkingen() in includes/compleetheid.php
// (die voedt de Beheerder-taak "Naam en maten verschillen") -- houd gelijk.
function naamMatenAfwijkingen(naam, specs) {
  function getal(v) {
    v = String(v === undefined || v === null ? '' : v).replace(',', '.').trim();
    return /^\d*\.?\d+$/.test(v) ? parseFloat(v) : null;
  }
  const afw = [];
  function vergelijk(wat, inNaam, spec) {
    const sp = getal(spec);
    if (inNaam === null || sp === null) return;
    if (Math.abs(inNaam - sp) > 0.001) afw.push(wat + ': ' + inNaam + ' ≠ ' + String(spec).trim());
  }
  const n = String(naam || '').replace(/,/g, '.');
  const num = '(\\d*\\.?\\d+)';
  const m = n.match(new RegExp(num + '\\s*(mm)?\\s*x\\s*' + num + '\\s*(mm|cm)?(?:\\s*x\\s*' + num + '\\s*cm)?', 'i'));
  if (m) {
    vergelijk('diameter', parseFloat(m[1]), specs.diameter_mm);
    let lengte = parseFloat(m[3]);
    if ((m[4] || '').toLowerCase() === 'cm') lengte *= 10;
    vergelijk('lengte', lengte, specs.lengte_mm);
    if (m[5]) vergelijk('schacht', parseFloat(m[5]), specs.schacht_cm);
  } else {
    const cm = n.match(new RegExp(num + '\\s*cm\\b', 'gi')) || [];
    if (cm.length === 1) vergelijk('lengte', parseFloat(cm[0]), specs.lengte_cm);
  }
  const fr = [];
  const frRe = new RegExp('(?:^|[^\\w.])' + num + '\\s*Fr?\\b', 'g');
  let f;
  while ((f = frRe.exec(n)) !== null) fr.push(parseFloat(f[1]));
  if (fr.length === 1) vergelijk('French', fr[0], specs.sheath_fr !== undefined ? specs.sheath_fr : specs.french_size);
  return afw;
}

// Leest de eigenschapsvelden uit een container (select met "__nieuw__" ->
// waarde uit het companion-tekstveld).
function leesSpecVelden(container, keyAttr, nieuwAttr) {
  const specs = {};
  if (!container) return specs;
  container.querySelectorAll('[' + keyAttr + ']').forEach(function (el) {
    const key = el.getAttribute(keyAttr);
    let v = el.value;
    if (v === '__nieuw__') {
      const comp = container.querySelector('[' + nieuwAttr + '="' + key + '"]');
      v = comp ? comp.value : '';
    }
    specs[key] = v;
  });
  return specs;
}

// Live waarschuwing onder de productnaam; luistert op #content zodat ook
// opnieuw gerenderde eigenschapsvelden (andere categorie) meetellen.
function wireNaamMatenControle(naamSelector, containerId, keyAttr, nieuwAttr, uitvoerId) {
  function controleer() {
    const uit = document.getElementById(uitvoerId);
    const naamEl = document.querySelector(naamSelector);
    if (!uit || !naamEl) return;
    const afw = naamMatenAfwijkingen(naamEl.value, leesSpecVelden(document.getElementById(containerId), keyAttr, nieuwAttr));
    uit.style.display = afw.length ? 'block' : 'none';
    uit.textContent = afw.length ? tf('nmWaarschuwing', { lijst: afw.join('; ') }) : '';
  }
  const content = document.getElementById('content');
  // Maar één actieve luisteraar, ook na opnieuw openen van het scherm.
  if (window._naamMatenControle) {
    content.removeEventListener('input', window._naamMatenControle);
    content.removeEventListener('change', window._naamMatenControle);
  }
  window._naamMatenControle = controleer;
  content.addEventListener('input', controleer);
  content.addEventListener('change', controleer);
  controleer();
}

function specVeldHtml(spec, huidigeWaarde, selectKeyAttr, nieuwKeyAttr, idPrefix) {
  const waarden = Array.isArray(spec.values) ? spec.values : [];
  const isNieuw = !!huidigeWaarde && waarden.indexOf(huidigeWaarde) === -1;
  if (waarden.length === 0 && !isNieuw) {
    return '<div class="form-group"><label>' + escapeHtml(spec.label) + '</label>'
      + '<input type="text" ' + selectKeyAttr + '="' + escapeAttr(spec.key) + '" value="' + escapeAttr(huidigeWaarde) + '"></div>';
  }
  const id = 'specSel_' + idPrefix + '_' + spec.key.replace(/[^a-zA-Z0-9]/g, '_');
  return '<div class="form-group"><label>' + escapeHtml(spec.label) + '</label>'
    + '<select id="' + id + '" class="spec-select" ' + selectKeyAttr + '="' + escapeAttr(spec.key) + '">'
    + '<option value="">' + t('apSpecNone') + '</option>'
    + waarden.map(function (w) {
        return '<option value="' + escapeAttr(w) + '"' + (w === huidigeWaarde ? ' selected' : '') + '>' + escapeHtml(w) + '</option>';
      }).join('')
    + '<option value="__nieuw__"' + (isNieuw ? ' selected' : '') + '>' + t('apSpecNew') + '</option>'
    + '</select>'
    + '<input type="text" id="' + id + '_nieuw" class="spec-select-nieuw" ' + nieuwKeyAttr + '="' + escapeAttr(spec.key) + '" placeholder="' + escapeAttr(t('apSpecNewPlaceholder')) + '" value="' + escapeAttr(isNieuw ? huidigeWaarde : '') + '" style="display:' + (isNieuw ? 'block' : 'none') + '; margin-top:6px;">'
    + '</div>';
}

// Toont/verbergt het companion-"nieuwe waarde"-tekstveld naast elk
// eigenschap-dropdown in $containerEl, zelfde toggle als de bestaande
// producent-/kastlocatie-dropdowns.
function wireSpecSelectToggles(containerEl) {
  if (!containerEl) return;
  containerEl.querySelectorAll('.spec-select').forEach(function (sel) {
    sel.addEventListener('change', function () {
      const companion = document.getElementById(this.id + '_nieuw');
      if (companion) companion.style.display = this.value === '__nieuw__' ? 'block' : 'none';
    });
  });
}

// Vervangt in $waarden (een {key: waarde}-object, al opgebouwd uit de
// generieke [selectKeyAttr]-sweep) elke letterlijke "__nieuw__"-
// sentinelwaarde door wat de gebruiker in het bijbehorende companion-
// tekstveld heeft getypt. containerEl scopet de zoekopdracht (nodig op
// Product bewerken, waar meerdere secties door elkaar staan).
function resolveSpecNieuwVelden(waarden, containerEl, nieuwKeyAttr) {
  if (!containerEl) return;
  containerEl.querySelectorAll('.spec-select-nieuw').forEach(function (el) {
    const key = el.getAttribute(nieuwKeyAttr);
    if (key && waarden[key] === '__nieuw__') {
      waarden[key] = el.value.trim();
    }
  });
}

function renderNaSpecsVelden(categorieNaam, categorieen, prefillSpecs) {
  const cat = (categorieen || []).filter(function (c) { return c.naam === categorieNaam; })[0];
  const specs = (cat && cat.specs) || [];
  const pre = prefillSpecs || {};
  if (specs.length === 0) return '';
  let html = '<div class="section-title">' + t('peSpecifications') + '</div><div class="edit-grid">';
  specs.forEach(function (s) {
    html += specVeldHtml(s, pre[s.key] || '', 'data-spec-key', 'data-spec-key-nieuwvoor', 'na');
  });
  html += '</div>';
  return html;
}

function renderArtikelToevoegenForm(locRows, prefillEan, prefillData, vervangtVoorEan, producenten, categorieen, kastlocatieSuggesties, vanuitOnbekendeProducten, dupliceerVanEan) {
  kastlocatieSuggesties = kastlocatieSuggesties || [];
  const naamVoorSlot = {};
  locRows.forEach(function (r) { naamVoorSlot[r.slot] = r.naam; });
  const producentNamen = (producenten || []).map(function (p) { return p.naam; }).sort(function (a, b) { return a.localeCompare(b); });
  const pre = prefillData || {};

  let html = '<h2>' + t('addProduct') + '</h2>';
  html += '<p class="form-hint">' + t('apHint') + '</p>';
  if (vervangtVoorEan) {
    html += '<p class="form-hint" style="color:#a15c00;">' + t('apVervangerHint') + '</p>';
  }
  if (dupliceerVanEan) {
    html += '<p class="form-hint" style="color:#a15c00;">' + tf('apDupliceerHint', { naam: escapeHtml(pre.productnaam || dupliceerVanEan) }) + '</p>';
  }
  html += '<div id="formError" class="login-error" style="display:none;"></div>';

  // Bij het aanmaken van een vervanger-artikel worden
  // categorie/besteltype (en verderop min-max/producent/prijs)
  // vooraf ingevuld vanuit het originele artikel (pre.*) -- EAN, foto,
  // doos-verpakking en logistiekcode bewust NIET, want dat zijn
  // eigenschappen van het FYSIEKE product zelf, niet iets wat je van het
  // origineel overneemt.
  function catSel(v) { return pre.categorie === v ? ' selected' : ''; }
  // Categorielijst komt nu uit de
  // database (includes/categorieen.php, beheerbaar via Stamgegevens)
  // i.p.v. hardcoded hier. De 7 oorspronkelijke categorieën behouden hun
  // vertaalde label (CATEGORIE_LABEL_KEYS hieronder) zodat de Engelse UI
  // niet ineens Nederlandse categorienamen laat zien; een door een
  // beheerder later toegevoegde categorie heeft geen vertaling en toont
  // gewoon zijn letterlijke naam. Als het ophalen van de categorieënlijst
  // om wat voor reden dan ook niets opleverde, valt dit terug op diezelfde
  // 7 namen (CATEGORIE_FALLBACK) zodat dit formulier nooit zonder
  // categorie-opties komt te zitten.
  const catActief = (categorieen || []).filter(function (c) { return c.actief; });
  const catNamen = catActief.length > 0 ? catActief.map(function (c) { return c.naam; }) : CATEGORIE_FALLBACK;
  const catOptionsHtml = catNamen.map(function (naam) {
    const labelKey = CATEGORIE_LABEL_KEYS[naam];
    const label = labelKey ? t(labelKey) : naam;
    return '<option value="' + escapeAttr(naam) + '"' + catSel(naam) + '>' + escapeHtml(label) + '</option>';
  }).join('');
  function mm(key) { return (pre[key] !== undefined && pre[key] !== '') ? escapeAttr(String(pre[key])) : '0'; }

  // : zelfde sectie-indeling (Identificatie/Besteldata/
  // Voorraad/Doosverpakking/Logistiek) en kaartstijl (.edit-section-box)
  // als het bewerkscherm (renderProductEdit()) i.p.v. één lange, platte
  // opsomming -- beide formulieren horen consistent aan te voelen.
  html += '<div class="edit-section-box"><div class="section-title">' + t('peSectionIdentification') + '</div>';
  html += '<div class="form-group"><label>' + t('apGs1Scan') + '</label><input type="text" id="naGs1"></div>';
  html += '<div class="form-group"><label>' + t('apEanManual') + '</label><input type="text" id="naEan" value="' + escapeAttr(prefillEan || '') + '"><p class="form-hint">' + t('apEanAutoHint') + '</p></div>';
  // Bugfix: dit veld werd voorheen NIET op dit
  // formulier getoond, waardoor het bij aanmaken alleen via GS1 AI(240)
  // gevuld kon worden (fout, zie addArtikel() in includes/artikelen.php) --
  // nu een gewoon handmatig invoerveld, net als op het bewerkscherm.
  html += '<div class="form-group"><label>' + t('colArticleNumber') + '</label><input type="text" id="naArtikelref" value="' + escapeAttr(pre.artikelref || '') + '"></div>';
  html += '<div class="edit-grid">';
  html += '<div class="form-group"><label>' + t('apProductName') + '</label><input type="text" id="naNaam" required value="' + escapeAttr(pre.productnaam || '') + '"></div>';
  html += '<div id="naNaamMatenWaarschuwing" class="login-error" style="display:none;background:#fff3cd;color:#856404;"></div>';
  html += '<div class="form-group"><label>' + t('apCategory') + '</label><select id="naCategorie">' + catOptionsHtml + '</select></div>';
  html += '</div>';
  html += '<div id="naSpecsContainer">' + renderNaSpecsVelden(pre.categorie || catNamen[0], categorieen, pre.specs) + '</div>';
  // Lot-tracking-override, direct bij het aanmaken instelbaar (i.p.v.
  // pas achteraf op het bewerkscherm) -- zie includes/voorraad.php::
  // isLotVerwacht() voor waarom dit bij Ontvangst/Verbruik verschil
  // maakt. Hier bewust een los vinkje i.p.v. de volledige 3-weg-select
  // van het bewerkscherm (renderProductEdit()): bij het aanmaken is de
  // enige zinvolle keuze op dit moment "dit is de correcte barcode, dit
  // product heeft geen lot/vervaldatum" -- 'met_lot' instellen vóór er
  // ooit een scan is geweest heeft weinig zin, dat kan altijd nog later.
  html += '<label class="inline-check"><input type="checkbox" id="naLotloos"' + (pre.lot_tracking === 'zonder_lot' ? ' checked' : '') + '> ' + t('onbLotloos') + '</label>';
  html += '</div>';

  // Dropdown van bestaande producenten + optie om een nieuwe naam in te
  // vullen. artikelen.producent
  // blijft bewust vrije tekst (geen FK, zie includes/producenten.php) --
  // een hier getypte nieuwe naam wordt gewoon als tekst opgeslagen op het
  // artikel, zonder dat er meteen een volledige producent-contactkaart
  // voor aangemaakt hoeft te worden (dat kan een beheerder later alsnog
  // doen via ⚙️ Beheer → Producenten, en dan matcht hij automatisch op
  // naam).
  const producentPrefillIsNieuw = !!pre.producent && producentNamen.indexOf(pre.producent) === -1;
  html += '<div class="edit-section-box"><div class="section-title">' + t('peSectionOrderData') + '</div><div class="edit-grid">';
  html += '<div class="form-group"><label>' + t('apOrderType') + '</label><select id="naBesteltype"><option value="Automatisch"' + (pre.besteltype === 'Automatisch' ? ' selected' : '') + '>' + t('apOrderTypeAuto') + '</option><option value="Handmatig"' + (pre.besteltype === 'Handmatig' ? ' selected' : '') + '>' + t('apOrderTypeManual') + '</option><option value="Eenmalig"' + (pre.besteltype === 'Eenmalig' ? ' selected' : '') + '>' + t('apOrderTypeOnce') + '</option></select></div>';
  html += '<div class="form-group"><label>' + t('apPricePerUnit') + '</label><input type="number" step="0.01" id="naPrijs" value="' + mm('prijs') + '"></div>';
  html += '</div>';
  html += '<div class="form-group"><label>' + t('apManufacturer') + '</label><select id="naProducentSelect">'
    + '<option value="">' + t('apManufacturerNone') + '</option>'
    + producentNamen.map(function (naam) {
      return '<option value="' + escapeAttr(naam) + '"' + (naam === pre.producent ? ' selected' : '') + '>' + escapeHtml(naam) + '</option>';
    }).join('')
    + '<option value="__nieuw__"' + (producentPrefillIsNieuw ? ' selected' : '') + '>' + t('apManufacturerNew') + '</option>'
    + '</select>'
    + '<input type="text" id="naProducentNieuw" placeholder="' + escapeAttr(t('apManufacturerNewPlaceholder')) + '" value="' + escapeAttr(producentPrefillIsNieuw ? pre.producent : '') + '" style="display:' + (producentPrefillIsNieuw ? 'block' : 'none') + '; margin-top:6px;">'
    + '</div>';
  html += '<div class="form-group"><label>' + t('colMerk') + '</label><input type="text" id="naMerk" list="merkSuggesties" maxlength="100" value="' + escapeAttr(pre.merk || '') + '" title="' + escapeAttr(t('merkHint')) + '"><datalist id="merkSuggesties"></datalist></div>';
  html += '</div>';

  // --- Voorraad: Min/Max per locatie, zelfde room-group-stijl als het bewerkscherm. ---
  // Min bij kamers is optioneel (migratie 044), zie renderProductEdit().
  html += '<div class="edit-section-box"><div class="section-title">' + t('apMinMax') + '</div>';
  html += '<p class="form-hint">' + t('peMinKamerHint') + '</p>';
  [['ik', 'Room A', 'naMinIk', 'naMaxIk'], ['hybok', 'Room B', 'naMinHybok', 'naMaxHybok'], ['kar', 'Cart', 'naMinKar', 'naMaxKar'], ['berging', 'Storage', 'naMinBerging', 'naMaxBerging']].forEach(function (slot) {
    const naam = escapeHtml(naamVoorSlot[slot[0]] || slot[1]);
    html += '<div class="edit-room-group"><div class="edit-room-title">' + naam + '</div><div class="edit-grid">';
    html += '<div class="form-group"><label>' + t('apMin') + naam + '</label><input type="number" min="0" id="' + slot[2] + '" value="' + mm('min_' + slot[0]) + '"></div>';
    html += '<div class="form-group"><label>' + t('apMax') + naam + '</label><input type="number" id="' + slot[3] + '" value="' + mm('max_' + slot[0]) + '"></div>';
    // Kastlocatie-dropdown ook al bij het aanmaken -- elke locatie heeft
    // kasten, ook de kar (migratie 047).
    html += kastlocatieVeldHtml('na', 'locatie_' + slot[0], pre['locatie_' + slot[0]] || '', kastlocatieSuggesties);
    html += '</div></div>';
  });
  html += '</div>';

  // Doosverpakking (optioneel): sommige
  // producten worden per stuk verbruikt/verplaatst maar door de
  // leverancier per doos geleverd (bijv. voerdraden/PICC-lijnen in een
  // doos van 5), met een eigen doos-EAN naast het stuk-EAN hierboven.
  // Beide velden leeg laten = geen doosverpakking voor dit product.
  html += '<div class="edit-section-box"><div class="section-title">' + t('apDoosTitle') + '</div>';
  html += '<p class="form-hint">' + t('apDoosHint') + '</p>';
  html += '<div class="edit-grid">';
  html += '<div class="form-group"><label>' + t('apDoosGs1Scan') + '</label><input type="text" id="naDoosGs1"></div>';
  html += '<div class="form-group"><label>' + t('apDoosEan') + '</label><input type="text" id="naDoosEan"><p class="form-hint">' + t('apEanAutoHint') + '</p></div>';
  html += '<div class="form-group"><label>' + t('apEenhedenPerDoos') + '</label><input type="number" id="naEenhedenPerDoos" min="2" value="' + escapeAttr(pre.eenheden_per_doos ? String(pre.eenheden_per_doos) : '') + '"></div>';
  html += '</div></div>';

  // Interne logistiekcode : volledig
  // handmatig, los van de doos-EAN hierboven en van artikelref (dat is
  // het nummer van de fabrikant zelf) -- zie ARTIKEL_EDIT_FIELDS in
  // includes/artikelen.php.
  html += '<div class="edit-section-box"><div class="section-title">' + t('apLogistiekTitle') + '</div>';
  html += '<p class="form-hint">' + t('apLogistiekHint') + '</p>';
  html += '<div class="edit-grid">';
  html += '<div class="form-group"><label>' + t('apLogistiekCode') + '</label><input type="text" id="naLogistiekCode"></div>';
  html += '<div class="form-group"><label>' + t('apLogistiekEenheden') + '</label><input type="number" min="1" id="naLogistiekEenheden"></div>';
  html += '</div><p class="form-hint">' + t('apLogistiekEenhedenHint') + '</p>';
  html += '</div>';

  html += '<div class="edit-actions"><button class="edit-save" id="naSubmit">' + t('apAdd') + '</button></div>';

  document.getElementById('content').innerHTML = html;
  wire('backBtn', goBack);

  // GS1 is de voorkeur, EAN is de
  // terugval voor als er geen GS1 beschikbaar is -- zodra er een geldig
  // GTIN uit de GS1-scan te halen valt, vullen we het EAN-veld ermee
  // (overschrijfbaar, het blijft een gewoon tekstveld voor de
  // uitzondering waarin alleen een EAN bekend is). Zelfde patroon voor
  // de doosverpakking hieronder. Altijd this.value lezen (nooit het
  // event zelf) -- dat voorkomt exact de eerder gemelde bug waarbij er
  // "[object PointerEvent]" in het EAN-veld terechtkwam.
  document.getElementById('naGs1').addEventListener('input', function () {
    const ean = extractEanFromGs1(this.value);
    if (ean) document.getElementById('naEan').value = ean;
  });
  document.getElementById('naDoosGs1').addEventListener('input', function () {
    const ean = extractEanFromGs1(this.value);
    if (ean) document.getElementById('naDoosEan').value = ean;
  });
  // Na een gemelde bug: een barcodescanner
  // onderscheidt geen velden -- landt er per ongeluk een volledige
  // GS1-barcode (met AI-voorvoegsel) in het KALE-EAN-veld hierboven i.p.v.
  // in het GS1-scanveld ernaast, dan werd dat eerder ongewijzigd
  // doorgestuurd (en gaf een "Data too long"-databasefout bij het
  // opslaan, zie includes/ean.php::normalizeEAN() voor de bijbehorende
  // server-side correctie). Deze twee velden corrigeren zichzelf nu ook
  // live: zodra er een herkenbare GS1-GTIN in staat, wordt dat meteen
  // vervangen door de kale 14-cijferige EAN.
  document.getElementById('naEan').addEventListener('input', function () {
    const ean = extractEanFromGs1(this.value);
    if (ean) this.value = ean;
  });
  document.getElementById('naDoosEan').addEventListener('input', function () {
    const ean = extractEanFromGs1(this.value);
    if (ean) this.value = ean;
  });
  // Kastlocatie-dropdowns (per kamer), zelfde toggle-patroon als producent.
  ['locatie_ik', 'locatie_hybok', 'locatie_kar', 'locatie_berging'].forEach(function (veldKey) {
    wireKastlocatieVeld('na', veldKey);
  });
  vulMerkSuggesties();
  document.getElementById('naProducentSelect').addEventListener('change', function () {
    document.getElementById('naProducentNieuw').style.display = this.value === '__nieuw__' ? 'block' : 'none';
  });
  // Eigenschapsvelden zijn afhankelijk van de gekozen
  // categorie -- bij een wisseling de container gewoon opnieuw tekenen
  // (verliest eerder ingevulde eigenschapswaarden bij een categoriewissel,
  // wat hier terecht is: andere categorie = andere eigenschappen, een
  // "Diameter (mm)"-waarde voor een stent heeft geen betekenis meer als je
  // ineens Voerdraad kiest).
  document.getElementById('naCategorie').addEventListener('change', function () {
    const container = document.getElementById('naSpecsContainer');
    container.innerHTML = renderNaSpecsVelden(this.value, categorieen, null);
    wireSpecSelectToggles(container);
  });
  // Eigenschapsvelden staan meteen in de initiële HTML (zie hierboven),
  // dus ook meteen toggles wiren -- niet pas bij de eerste categoriewissel.
  wireSpecSelectToggles(document.getElementById('naSpecsContainer'));
  wireNaamMatenControle('#naNaam', 'naSpecsContainer', 'data-spec-key', 'data-spec-key-nieuwvoor', 'naNaamMatenWaarschuwing');

  document.getElementById('naSubmit').addEventListener('click', function () {
    const btn = this;
    const errorEl = document.getElementById('formError');
    errorEl.style.display = 'none';
    btn.disabled = true;

    // Producent komt van de dropdown, tenzij "nieuwe
    // producent" gekozen is -- dan van het losse tekstveld ernaast.
    const producentSelectie = document.getElementById('naProducentSelect').value;
    const producentWaarde = producentSelectie === '__nieuw__'
      ? document.getElementById('naProducentNieuw').value.trim()
      : producentSelectie;

    // Categorie-specifieke eigenschapsvelden (data-spec-key)
    // generiek meesturen -- addArtikel() (includes/artikelen.php) plukt
    // hier zelf de sleutels uit die bij de gekozen categorie horen, dus
    // volstaat het om gewoon alle aanwezige spec-velden mee te sturen.
    const specBody = {};
    // Vangt zowel het tekstveld-fallback-geval (nog geen bestaande
    // waarden) als de dropdown-selects af -- .spec-select heeft ZELF ook
    // data-spec-key, dus komt hier automatisch in mee (querySelectorAll
    // matcht op element-tag select of input, beide met dat attribuut).
    document.querySelectorAll('#naSpecsContainer input[data-spec-key], #naSpecsContainer select[data-spec-key]').forEach(function (el) {
      specBody[el.getAttribute('data-spec-key')] = el.value;
    });
    // "__nieuw__"-sentinelwaarden vervangen door wat er in het
    // companion-tekstveld is getypt (zie specVeldHtml()/resolveSpecNieuwVelden()).
    resolveSpecNieuwVelden(specBody, document.getElementById('naSpecsContainer'), 'data-spec-key-nieuwvoor');

    // Kastlocatie-dropdowns -- "__nieuw__" oplossen naar de
    // getypte waarde in de companion-invoer, zelfde patroon als producent.
    const kastlocatieWaardes = {};
    ['locatie_ik', 'locatie_hybok', 'locatie_kar', 'locatie_berging'].forEach(function (veldKey) {
      const selectEl = document.getElementById('na_' + veldKey);
      kastlocatieWaardes[veldKey] = selectEl ? selectEl.value : '';
    });
    resolveKastlocatieVeld(kastlocatieWaardes, 'na', 'locatie_ik');
    resolveKastlocatieVeld(kastlocatieWaardes, 'na', 'locatie_hybok');
    resolveKastlocatieVeld(kastlocatieWaardes, 'na', 'locatie_kar');
    resolveKastlocatieVeld(kastlocatieWaardes, 'na', 'locatie_berging');

    apiPost('api/artikel_toevoegen.php', Object.assign({
      gs1_raw: document.getElementById('naGs1').value,
      ean: document.getElementById('naEan').value,
      artikelref: document.getElementById('naArtikelref').value,
      productnaam: document.getElementById('naNaam').value,
      categorie: document.getElementById('naCategorie').value,
      besteltype: document.getElementById('naBesteltype').value,
      min_ik: document.getElementById('naMinIk').value, max_ik: document.getElementById('naMaxIk').value,
      min_hybok: document.getElementById('naMinHybok').value, max_hybok: document.getElementById('naMaxHybok').value,
      min_kar: document.getElementById('naMinKar').value, max_kar: document.getElementById('naMaxKar').value,
      min_berging: document.getElementById('naMinBerging').value, max_berging: document.getElementById('naMaxBerging').value,
      locatie_ik: kastlocatieWaardes.locatie_ik, locatie_hybok: kastlocatieWaardes.locatie_hybok, locatie_kar: kastlocatieWaardes.locatie_kar, locatie_berging: kastlocatieWaardes.locatie_berging,
      producent: producentWaarde,
      merk: document.getElementById('naMerk').value.trim(),
      prijs: document.getElementById('naPrijs').value,
      doos_gs1_raw: document.getElementById('naDoosGs1').value,
      doos_ean: document.getElementById('naDoosEan').value,
      eenheden_per_doos: document.getElementById('naEenhedenPerDoos').value,
      logistiek_code: document.getElementById('naLogistiekCode').value,
      logistiek_eenheden: document.getElementById('naLogistiekEenheden').value,
      // 'met_lot' heeft geen eigen vinkje op dit formulier -- bij een
      // duplicaat (of vervanger) blijft die instelling van het origineel
      // behouden zolang het "geen lot"-vinkje uit staat.
      lot_tracking: document.getElementById('naLotloos').checked ? 'zonder_lot' : (pre.lot_tracking === 'met_lot' ? 'met_lot' : 'automatisch'),
      // Als dit artikel wordt aangemaakt als vervanger voor
      // een ander (zie renderProductEdit()), koppelt api/artikel_toevoegen.php
      // dat na het aanmaken meteen (includes/artikelen.php::koppelAlsVervanger()).
      vervangtVoorEan: vervangtVoorEan || undefined,
      // Zie dupliceerProduct(): foto + extra-locatie-instellingen kopieert de server.
      dupliceerVanEan: dupliceerVanEan || undefined,
    }, specBody), function (result) {
      alert(tf('apAdded', { ean: result.ean }));
      // Als dit EAN nog open meldingen had op "Onbekende
      // Producten" (bijv. omdat we hier vandaan kwamen), meteen
      // afronden -- geen no-op fout als dat niet het geval was.
      apiPost('api/onbekende_scans.php', { ean: result.ean }, function () {}, function () {});
      // Kwam je hier vanuit Onbekende
      // Producten, dan terug naar die lijst i.p.v. naar de nieuwe
      // productpagina -- vaak gaat het om meerdere eenmalig bestelde
      // producten achter elkaar, en de backend heeft intussen (zie
      // api/artikel_toevoegen.php) ook meteen eventuele openstaande
      // eenmalige-bestelling-ontvangsten voor deze EAN afgehandeld.
      if (vanuitOnbekendeProducten) {
        showOnbekendeProducten();
        return;
      }
      // Bij een vervanger-aanmaak terug naar het ORIGINELE
      // artikel (waar de "vervangen door"-koppeling nu zichtbaar is),
      // anders zoals gebruikelijk naar het nieuw aangemaakte artikel zelf.
      showProductDetail(vervangtVoorEan || result.ean);
    }, function (err) {
      btn.disabled = false;
      errorEl.textContent = err.error || t('somethingWrong');
      errorEl.style.display = 'block';
    });
  });
}

// -----------------------------------------------------------------
// Gebruikersbeheer (alleen is_beheerder=1 -- zie
// includes/auth.php::requireBeheerder())
// -----------------------------------------------------------------
// -----------------------------------------------------------------
// Stamgegevens: alleen nog procedure-typen. De vroegere
// specialisten-lijst hier is verwijderd -- specialisten/laboranten zijn
// nu altijd gebruikersaccounts,
// beheerd via het Gebruikers-scherm (showGebruikers()), niet hier.
// Deactiveren i.p.v. verwijderen -- zie toelichting in
// includes/stamgegevens.php. Alleen beheerder.
// -----------------------------------------------------------------
function showStamgegevens() {
  setRoute('stamgegevens');
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  // Naast procedure-typen ook de beheerde categorielijst +
  // hun eigenschappen ophalen (zelfde geketende-fetch-patroon als
  // showOpenOrders() voor reguliere + eenmalige bestellingen).
  StocuroRun.withSuccessHandler(function (procedures) {
    StocuroRun.withSuccessHandler(function (categorieen) {
      renderStamgegevens(procedures, categorieen);
    }).getCategorieenMetSpecs();
  }).getProcedureTypen();
}

function renderProcedureTypenTabel(procedures) {
  if (!procedures.length) return '<p class="empty">' + t('mdNothingAdded') + '</p>';
  let html = '<table><tr><th>' + t('colName') + '</th><th>' + t('colStatus') + '</th><th>' + t('mdLaborantToegestaan') + '</th><th>' + t('mdCatalogus') + '</th><th></th></tr>';
  procedures.forEach(function (item) {
    const actief = item.actief == 1;
    html += '<tr><td>' + escapeHtml(item.naam) + '</td>';
    html += '<td>' + (actief ? t('activeLabel') : t('inactiveLabel')) + '</td>';
    // PICC-regel: welke procedures een Laborant ook zelf
    // als uitvoerder mag hebben op Scan Usage (in de praktijk nu alleen
    // PICC-lijn) -- zie renderScanVerbruikForm() en includes/
    // transacties.php::verwerkScan() voor de client- resp. server-side
    // afdwinging.
    html += '<td><input type="checkbox" class="proc-laborant-check" data-id="' + item.id + '"' + (item.laborant_toegestaan == 1 ? ' checked' : '') + '></td>';
    // Productlijnen voor patiëntgebonden bestellingen (v1.1.10), komma-gescheiden.
    html += '<td><div class="proc-cat"><input type="text" class="proc-cat-input" list="procCatMerken" data-id="' + item.id + '" value="' + escapeAttr((item.catalogus || []).join(', ')) + '" placeholder="' + escapeAttr(t('mdCatalogusPlaceholder')) + '">'
      + '<button type="button" class="action-btn proc-cat-opslaan" data-id="' + item.id + '">' + t('mdOpslaan') + '</button></div></td>';
    html += '<td><button class="action-btn stam-toggle" data-id="' + item.id + '" data-actief="' + (actief ? '1' : '0') + '">' + (actief ? t('mdDeactivate') : t('mdActivate')) + '</button></td></tr>';
  });
  html += '</table>';
  return html;
}

// één categorie-blok (naam + actief-knop + eigenschappenlijst
// + eigenschap-toevoegen-mini-formulier) in het nieuwe Stamgegevens-blok
// "Categorieën & Eigenschappen". Losse functie i.p.v. inline in
// renderStamgegevens() omdat dit per categorie herhaald wordt.
function renderCategorieAdminBlok(cat) {
  let html = '<div class="cat-admin-blok" style="border:1px solid #e5e5e5; border-radius:6px; padding:10px 14px; margin-bottom:10px;">';
  html += '<div style="display:flex; justify-content:space-between; align-items:center;">';
  html += '<strong>' + escapeHtml(cat.naam) + '</strong>';
  html += '<button class="action-btn stam-cat-toggle" data-id="' + cat.id + '" data-actief="' + (cat.actief ? '1' : '0') + '">' + (cat.actief ? t('mdDeactivate') : t('mdActivate')) + '</button>';
  html += '</div>';

  if (cat.specs.length === 0) {
    html += '<p class="form-hint" style="margin:6px 0 0;">' + t('mdNoSpecs') + '</p>';
  } else {
    html += '<ul style="margin:8px 0 0; padding-left:18px;">';
    cat.specs.forEach(function (s) {
      html += '<li>' + escapeHtml(s.label) + ' <button class="action-btn stam-spec-remove" data-id="' + s.id + '" style="padding:2px 8px; font-size:12px;">' + t('mdRemove') + '</button></li>';
    });
    html += '</ul>';
  }

  html += '<div style="display:flex; gap:8px; margin-top:8px;">';
  html += '<input type="text" class="stam-spec-nieuw" data-cat-id="' + cat.id + '" placeholder="' + escapeAttr(t('mdNewSpecPlaceholder')) + '" style="flex:1;">';
  html += '<button class="action-btn stam-spec-add" data-cat-id="' + cat.id + '">' + t('addLabel') + '</button>';
  html += '</div>';
  html += '</div>';
  return html;
}

function renderStamgegevens(procedures, categorieen) {
  let html = '<h2>' + t('masterData') + '</h2>';
  html += '<p class="form-hint">' + t('mdHint') + '</p>';
  html += '<div id="formError" class="login-error" style="display:none;"></div>';

  html += '<div class="section-title">' + t('mdProcedureTypes') + '</div>';
  const verbruikVeldenAan = !!(window.CURRENT_USER && window.CURRENT_USER.verbruikProcedureSpecialist);
  html += '<div class="form-group"><label style="font-weight:normal;"><input type="checkbox" id="mdVerbruikVelden"' + (verbruikVeldenAan ? ' checked' : '') + (window.CURRENT_USER && window.CURRENT_USER.is_beheerder ? '' : ' disabled') + '> ' + t('mdVerbruikVelden') + '</label><p class="form-hint">' + t('mdVerbruikVeldenHint') + '</p></div>';
  html += '<p class="form-hint">' + t('mdLaborantHint') + '</p>';
  html += renderProcedureTypenTabel(procedures);
  html += '<div class="form-group"><label>' + t('mdNewProcedure') + '</label><input type="text" id="nieuweProcedure"></div>';
  html += '<div class="edit-actions"><button class="edit-save" id="procedureToevoegen">' + t('addLabel') + '</button></div>';

  // Categorielijst + hun eigenschappen
  // (bijv. Ballon -> diameter/lengte/compatibel voerdraad) zijn nu hier
  // beheerbaar i.p.v. hardcoded in de code -- zie includes/categorieen.php.
  html += '<div class="section-title">' + t('mdCategorieen') + '</div>';
  html += '<p class="form-hint">' + t('mdCategorieenHint') + '</p>';
  (categorieen || []).forEach(function (cat) {
    html += renderCategorieAdminBlok(cat);
  });
  html += '<div class="form-group"><label>' + t('mdNewCategorie') + '</label><input type="text" id="nieuweCategorie"></div>';
  html += '<div class="edit-actions"><button class="edit-save" id="categorieToevoegen">' + t('addLabel') + '</button></div>';

  document.getElementById('content').innerHTML = html;
  wire('backBtn', goBack);

  const errorEl = document.getElementById('formError');
  function toonFout(err) {
    errorEl.textContent = err.error || t('somethingWrong');
    errorEl.style.display = 'block';
  }

  document.querySelectorAll('.stam-toggle').forEach(function (btn) {
    btn.addEventListener('click', function () {
      errorEl.style.display = 'none';
      const id = this.getAttribute('data-id');
      const actief = this.getAttribute('data-actief') === '1';
      apiPost('api/procedure_typen.php', { actie: 'wisselen', id: id, actief: !actief }, showStamgegevens, toonFout);
    });
  });

  const verbruikVeldenCheck = document.getElementById('mdVerbruikVelden');
  if (verbruikVeldenCheck) {
    verbruikVeldenCheck.addEventListener('change', function () {
      errorEl.style.display = 'none';
      const aan = this.checked;
      apiPost('api/procedure_typen.php', { actie: 'verbruik_velden', aan: aan }, function () {
        if (window.CURRENT_USER) window.CURRENT_USER.verbruikProcedureSpecialist = aan;
      }, function (err) {
        verbruikVeldenCheck.checked = !aan;
        toonFout(err);
      });
    });
  }

  // Productcatalogus per procedure (v1.1.10): lijst van bestaande merken als suggestie.
  if (!document.getElementById('procCatMerken')) {
    const dl = document.createElement('datalist'); dl.id = 'procCatMerken'; document.body.appendChild(dl);
    fetch('api/merken.php', { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (m) {
      (Array.isArray(m) ? m : (m.merken || [])).forEach(function (x) { const o = document.createElement('option'); o.value = typeof x === 'string' ? x : (x.merk || x.naam || ''); dl.appendChild(o); });
    }).catch(function () {});
  }
  document.querySelectorAll('.proc-cat-opslaan').forEach(function (b) {
    b.addEventListener('click', function () {
      errorEl.style.display = 'none';
      const id = this.getAttribute('data-id');
      const inp = document.querySelector('.proc-cat-input[data-id="' + id + '"]');
      const merken = inp.value.split(',').map(function (x) { return x.trim(); }).filter(Boolean);
      const knop = this; knop.disabled = true;
      apiPost('api/procedure_typen.php', { actie: 'catalogus', id: id, merken: merken }, function (res) {
        knop.disabled = false;
        if (res && res.success === false) return toonFout(res);
        knop.textContent = '✓'; setTimeout(function () { knop.textContent = t('mdOpslaan'); }, 1500);
      }, function (err) { knop.disabled = false; toonFout(err); });
    });
  });
  document.querySelectorAll('.proc-laborant-check').forEach(function (checkbox) {
    checkbox.addEventListener('change', function () {
      errorEl.style.display = 'none';
      const id = this.getAttribute('data-id');
      const checked = this.checked;
      apiPost('api/procedure_typen.php', { actie: 'laborant_wisselen', id: id, laborant_toegestaan: checked }, function () {}, function (err) {
        checkbox.checked = !checked;
        toonFout(err);
      });
    });
  });

  document.getElementById('procedureToevoegen').addEventListener('click', function () {
    errorEl.style.display = 'none';
    const naam = document.getElementById('nieuweProcedure').value.trim();
    if (!naam) return;
    apiPost('api/procedure_typen.php', { actie: 'toevoegen', naam: naam }, showStamgegevens, toonFout);
  });

  // Categorie-beheer wiring -- elke actie herlaadt het hele
  // Stamgegevens-scherm (showStamgegevens), zelfde eenvoudige "refresh na
  // schrijven"-aanpak als bij procedure-typen hierboven.
  document.querySelectorAll('.stam-cat-toggle').forEach(function (btn) {
    btn.addEventListener('click', function () {
      errorEl.style.display = 'none';
      const id = this.getAttribute('data-id');
      const actief = this.getAttribute('data-actief') === '1';
      apiPost('api/categorie_eigenschappen.php', { actie: 'wisselen', id: id, actief: !actief }, showStamgegevens, toonFout);
    });
  });

  document.querySelectorAll('.stam-spec-remove').forEach(function (btn) {
    btn.addEventListener('click', function () {
      errorEl.style.display = 'none';
      const id = this.getAttribute('data-id');
      apiPost('api/categorie_eigenschappen.php', { actie: 'spec_verwijderen', id: id }, showStamgegevens, toonFout);
    });
  });

  document.querySelectorAll('.stam-spec-add').forEach(function (btn) {
    btn.addEventListener('click', function () {
      errorEl.style.display = 'none';
      const catId = this.getAttribute('data-cat-id');
      const input = document.querySelector('.stam-spec-nieuw[data-cat-id="' + catId + '"]');
      const label = input.value.trim();
      if (!label) return;
      apiPost('api/categorie_eigenschappen.php', { actie: 'spec_toevoegen', categorie_id: catId, label: label }, showStamgegevens, toonFout);
    });
  });

  document.getElementById('categorieToevoegen').addEventListener('click', function () {
    errorEl.style.display = 'none';
    const naam = document.getElementById('nieuweCategorie').value.trim();
    if (!naam) return;
    apiPost('api/categorie_eigenschappen.php', { actie: 'toevoegen', naam: naam }, showStamgegevens, toonFout);
  });
}

// -----------------------------------------------------------------
// Locations: de vier locatie-slots hernoemen/aan-of-uitzetten
//. Alleen beheerder. Zie includes/locaties.php voor de
// beperking (vier vaste slots, geen onbeperkt aantal locaties).
// -----------------------------------------------------------------
// Beheer -> Locaties, blok Kasten: per locatie de kasten met het aantal
// producten, elk hernoembaar (api/locaties.php actie 'kast_hernoemen', zie
// hernoemKast() in includes/locaties.php). Een kastnaam hoort bij zijn
// locatie, dus hernoemen geldt alleen binnen die locatie.
function laadKastenBeheer() {
  fetch('api/locaties.php?actie=kasten', { credentials: 'same-origin' })
    .then(function (r) { return r.json(); })
    .then(function (data) {
      const paneel = document.getElementById('lcKastenPaneel');
      if (!paneel) return;
      if (!Array.isArray(data)) { paneel.innerHTML = '<p class="empty">' + escapeHtml((data && data.error) || t('hwLoadError')) + '</p>'; return; }
      let html = '';
      data.forEach(function (loc) {
        html += '<div class="section-subtitle" style="margin-top:1rem;">📍 ' + escapeHtml(loc.locatie) + '</div>';
        if (loc.kasten.length === 0) {
          html += '<p class="empty">' + t('lcKastenGeen') + '</p>';
        } else {
          html += '<table><tr><th>' + t('tkHerTellenKastLabel') + '</th><th>' + t('lcKastProducten') + '</th><th></th></tr>';
          loc.kasten.forEach(function (k) {
            // Aantal is klikbaar: klapt de producten in deze kast uit.
            const aantalCel = '<a class="lc-kast-toggle" href="#" data-locatie="' + escapeAttr(loc.locatie) + '" data-kast="' + escapeAttr(k.naam) + '">📦 '
              + k.aantal + ' <span class="form-hint">(' + t('lcKastToon') + ')</span></a>';
            // V2 stap 1d: laden onder hun kar, en de vlag noodvoorraad.
            const badges = (k.kinderen > 0 ? ' <span class="bt-badge">🛒 ' + escapeHtml(tf('lcKarLaden', { n: k.kinderen })) + '</span>' : '')
              + (k.noodvoorraad ? ' <span class="bt-badge bt-handmatig">🚨 ' + t('lcNoodvoorraad') + '</span>' : '');
            const inspring = k.ouder ? '<span class="lc-lade-pijl">↳</span>' : '';
            if (!magLocatiesBeheren()) {
              html += '<tr' + (k.ouder ? ' class="lc-lade"' : '') + '><td>' + inspring + '<strong>' + escapeHtml(k.naam) + '</strong>' + badges + '</td><td>' + aantalCel + '</td><td></td></tr>'
                + '<tr class="lc-kast-producten-rij" style="display:none;"><td colspan="3"></td></tr>';
              return;
            }
            // Hoort bij: een kast zonder producten en zonder eigen kar kan als kar dienen.
            const karKeuzes = loc.kasten.filter(function (o) { return o.naam !== k.naam && !o.ouder && (o.aantal === 0 || o.kinderen > 0); });
            const hoortBij = k.kinderen > 0 ? '' : '<label class="lc-hoortbij">' + t('lcHoortBij') + ' <select class="lc-kast-ouder" data-locatie="' + escapeAttr(loc.locatie) + '" data-kast="' + escapeAttr(k.naam) + '">'
              + '<option value="">—</option>' + karKeuzes.map(function (o) { return '<option value="' + escapeAttr(o.naam) + '"' + (o.naam === k.ouder ? ' selected' : '') + '>' + escapeHtml(o.naam) + '</option>'; }).join('') + '</select></label>';
            html += '<tr' + (k.ouder ? ' class="lc-lade"' : '') + '><td>' + inspring + '<input type="text" class="lc-kast-naam" maxlength="100" value="' + escapeAttr(k.naam) + '" data-locatie="' + escapeAttr(loc.locatie) + '" data-oud="' + escapeAttr(k.naam) + '">' + badges + hoortBij + '</td>'
              + '<td>' + aantalCel + '</td>'
              + '<td><button class="action-btn lc-kast-opslaan">' + t('save') + '</button>'
              + (k.aantal === 0 && !k.kinderen ? ' <button class="action-btn lc-kast-verwijder" data-locatie="' + escapeAttr(loc.locatie) + '" data-kast="' + escapeAttr(k.naam) + '">' + t('lcKastVerwijderen') + '</button>' : '')
              + ' <span class="lc-kast-status form-hint"></span></td></tr>'
              + '<tr class="lc-kast-producten-rij" style="display:none;"><td colspan="3"></td></tr>';
          });
          html += '</table>';
        }
        // Nieuwe kast aanmaken op deze locatie (migratie 053) -- alleen beheerder.
        if (!magLocatiesBeheren()) return;
        html += '<div style="display:flex; gap:8px; margin:6px 0 4px; max-width:420px;">'
          + '<input type="text" class="lc-kast-nieuw" maxlength="100" data-locatie="' + escapeAttr(loc.locatie) + '" placeholder="' + escapeAttr(t('lcKastNieuw') + ' -- ' + t('lcKastNieuwPlaceholder')) + '" style="flex:1;">'
          + '<button class="action-btn lc-kast-aanmaken">' + t('lcKastAanmaken') + '</button></div>'
          + '<p class="lc-kast-nieuw-status form-hint" style="margin-top:0;"></p>';
      });
      paneel.innerHTML = html;

      paneel.querySelectorAll('.lc-kast-ouder').forEach(function (sel) {
        sel.addEventListener('change', function () {
          const status = this.closest('tr').querySelector('.lc-kast-status');
          apiPost('api/locaties.php', { actie: 'kast_ouder', locatie: this.getAttribute('data-locatie'), kast: this.getAttribute('data-kast'), ouder: this.value }, function (res) {
            if (res && res.success === false) { if (status) status.textContent = res.error || t('somethingWrong'); return; }
            laadKastenBeheer();
          }, function (err) { if (status) status.textContent = (err && err.error) || t('somethingWrong'); });
        });
      });
      paneel.querySelectorAll('.lc-kast-toggle').forEach(function (link) {
        link.addEventListener('click', function (e) {
          e.preventDefault();
          const rij = this.closest('tr').nextElementSibling;
          const label = this.querySelector('.form-hint');
          if (rij.style.display !== 'none') { rij.style.display = 'none'; label.textContent = '(' + t('lcKastToon') + ')'; return; }
          rij.style.display = '';
          label.textContent = '(' + t('lcKastVerberg') + ')';
          const cel = rij.firstElementChild;
          cel.innerHTML = '<p class="form-hint">' + t('loading') + '</p>';
          fetch('api/locaties.php?actie=kast_producten&locatie=' + encodeURIComponent(this.getAttribute('data-locatie')) + '&kast=' + encodeURIComponent(this.getAttribute('data-kast')), { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (lijst) { cel.innerHTML = kastProductenTabelHtml(lijst); stapelNaamKolom(cel); wireProductLinks(cel); })
            .catch(function () { cel.innerHTML = '<p class="empty">' + t('hwLoadError') + '</p>'; });
        });
      });

      paneel.querySelectorAll('.lc-kast-aanmaken').forEach(function (btn) {
        btn.addEventListener('click', function () {
          const input = this.previousElementSibling;
          const status = this.parentElement.nextElementSibling;
          const naam = input.value.trim();
          if (!naam) { input.focus(); return; }
          btn.disabled = true;
          apiPost('api/locaties.php', { actie: 'kast_toevoegen', locatie: input.getAttribute('data-locatie'), naam: naam }, function (res) {
            btn.disabled = false;
            if (res && res.success === false) { status.textContent = res.error || t('somethingWrong'); return; }
            laadKastenBeheer();
          }, function (err) { btn.disabled = false; status.textContent = (err && err.error) || t('somethingWrong'); });
        });
      });
      paneel.querySelectorAll('.lc-kast-nieuw').forEach(function (input) {
        input.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); this.nextElementSibling.click(); } });
      });

      paneel.querySelectorAll('.lc-kast-verwijder').forEach(function (btn) {
        btn.addEventListener('click', function () {
          const locatie = this.getAttribute('data-locatie');
          const naam = this.getAttribute('data-kast');
          if (!confirm(tf('lcKastVerwijderVraag', { naam: naam, locatie: locatie }))) return;
          const status = this.parentElement.querySelector('.lc-kast-status');
          btn.disabled = true;
          apiPost('api/locaties.php', { actie: 'kast_verwijderen', locatie: locatie, naam: naam }, function (res) {
            if (res && res.success === false) { btn.disabled = false; status.textContent = res.error || t('somethingWrong'); return; }
            laadKastenBeheer();
          }, function (err) { btn.disabled = false; status.textContent = (err && err.error) || t('somethingWrong'); });
        });
      });
      paneel.querySelectorAll('.lc-kast-opslaan').forEach(function (btn) {
        btn.addEventListener('click', function () {
          const rij = this.closest('tr');
          const input = rij.querySelector('.lc-kast-naam');
          const status = rij.querySelector('.lc-kast-status');
          const locatie = input.getAttribute('data-locatie');
          const oud = input.getAttribute('data-oud');
          const nieuw = input.value.trim();
          if (!nieuw || nieuw === oud) return;
          const locData = data.find(function (l) { return l.locatie === locatie; });
          const bestaat = locData && locData.kasten.some(function (k) { return k.naam === nieuw; });
          if (bestaat && !confirm(tf('lcKastSamenvoegen', { nieuw: nieuw, oud: oud, locatie: locatie }))) return;
          btn.disabled = true;
          apiPost('api/locaties.php', { actie: 'kast_hernoemen', locatie: locatie, oud: oud, nieuw: nieuw }, function (res) {
            if (res && res.success === false) {
              btn.disabled = false;
              status.textContent = res.error || t('somethingWrong');
              return;
            }
            laadKastenBeheer();
          }, function (err) {
            btn.disabled = false;
            status.textContent = err.error || t('somethingWrong');
          });
        });
      });
    })
    .catch(function () {
      const paneel = document.getElementById('lcKastenPaneel');
      if (paneel) paneel.innerHTML = '<p class="empty">' + t('hwLoadError') + '</p>';
    });
}

/** Producten in één kast (Beheer -> Locaties), zelfde opzet als het productoverzicht. */
function kastProductenTabelHtml(lijst) {
  if (!Array.isArray(lijst)) return '<p class="empty">' + escapeHtml((lijst && lijst.error) || t('hwLoadError')) + '</p>';
  if (lijst.length === 0) return '<p class="empty">' + t('lcKastLeeg') + '</p>';
  // v1.0.76: zelfde indeling als het productoverzicht -- foto vooraan, naam
  // op een eigen regel, details eronder (stapelNaamKolom() na het invoegen).
  let html = '<table class="naam-boven"><tr><th>' + t('colProduct') + '</th><th>' + t('colCategory') + '</th><th>' + t('colOrderType') + '</th><th>' + t('colManufacturer') + '</th>'
    + '<th>' + t('colCurrent') + '</th><th>Min</th><th>Max</th><th>' + t('colStatus') + '</th></tr>';
  lijst.forEach(function (p) {
    const statusBadge = p.status && p.status !== 'Actief'
      ? ' ' + statusBadgeHtml(p.status === 'Niet leverbaar' ? t('statusNietLeverbaar') : t('statusNietMeerInGebruik')) : '';
    html += '<tr><td>' + listThumbHtml(p.foto, p.naam) + '<a class="product-link" data-ean="' + escapeAttr(p.ean) + '">' + escapeHtml(p.naam) + '</a>' + statusBadge + '</td>'
      + '<td>' + escapeHtml(p.categorie || '-') + '</td><td>' + besteltypeBadgeHtml(p.besteltype) + '</td><td>' + escapeHtml(p.producent || '-') + '</td>'
      + '<td><strong>' + p.huidig + '</strong>' + (p.aantalKasten > 1 ? '<div class="muted" style="font-size:12px">' + escapeHtml(tf('lcOokElders', { n: p.aantalKasten - 1, totaal: p.huidigLocatie })) + '</div>' : '') + '</td>'
      + '<td>' + p.min + '</td><td>' + p.max + (p.aantalKasten > 1 && p.vasteKast ? ' <span class="bt-badge">' + t('pkVast') + '</span>' : '') + '</td>'
      + '<td>' + (p.voorraadStatus ? statusBadgeHtml(p.voorraadStatus) : '-') + '</td></tr>';
  });
  return html + '</table>';
}

function wireProductLinks(container) {
  container.querySelectorAll('.product-link').forEach(function (el) {
    el.addEventListener('click', function (e) { e.preventDefault(); showProductDetail(this.getAttribute('data-ean')); });
  });
}

function showLocatiesBeheer() {
  setRoute('locaties');
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  fetchLocaties(renderLocatiesBeheer);
}

function renderLocatiesBeheer(locRows) {
  const sorted = locRows.filter(function (r) { return !r.scanKeuze; }).sort(function (a, b) { return a.volgorde - b.volgorde; });
  if (!magLocatiesBeheren()) {
    // Alleen-lezen: locaties met hun kasten en inhoud, zonder bewerkvelden.
    let lees = '<h2>' + t('locations') + '</h2><p class="form-hint">' + t('lcLeesHint') + '</p>';
    lees += '<div id="lcKastenPaneel"><p class="form-hint">' + t('loading') + '</p></div>';
    document.getElementById('content').innerHTML = lees;
    laadKastenBeheer();
    return;
  }

  let html = '<h2>' + t('locations') + '</h2>';
  html += '<p class="form-hint">' + t('lcHint') + '</p>';
  html += '<div id="formError" class="login-error" style="display:none;"></div>';
  html += '<table><tr><th>' + t('colRole') + '</th><th>' + t('colName') + '</th><th>' + t('colActive') + '</th><th></th></tr>';

  const rolLabel = { ik: t('lcRoleGeneral1'), hybok: t('lcRoleGeneral2'), kar: t('lcRoleMobile'), berging: t('lcRoleCentral') };

  sorted.forEach(function (r) {
    const isExtra = String(r.slot).indexOf('extra_') === 0;
    html += '<tr>';
    html += '<td>' + escapeHtml(isExtra ? t('lcAdditional') : (rolLabel[r.slot] || r.slot)) + '</td>';
    html += '<td><input type="text" class="loc-naam" data-slot="' + r.slot + '" value="' + escapeAttr(r.naam) + '">'
      + (r.slot === 'berging'
        ? '<label class="inline-check" style="display:block;margin-top:6px;"><input type="checkbox" class="loc-logistiek" data-slot="berging"' + (r.logistiek_automatisch == 1 ? ' checked' : '') + '> ' + t('lcLogistiek') + '</label>'
          + '<p class="form-hint" style="margin:4px 0 0;">' + t('lcLogistiekHint') + '</p>'
        : '')
      + '</td>';
    html += '<td><input type="checkbox" class="loc-actief" data-slot="' + r.slot + '"' + (r.actief == 1 ? ' checked' : '') + '></td>';
    html += '<td><button class="action-btn loc-opslaan" data-slot="' + r.slot + '">' + t('save') + '</button></td>';
    html += '</tr>';
  });
  html += '</table>';

  html += '<div class="section-title">' + t('lcAddNew') + '</div>';
  html += '<div class="form-group"><label>' + t('colName') + '</label><input type="text" id="locNieuweNaam" placeholder="' + escapeAttr(t('lcNamePlaceholder')) + '"></div>';
  html += '<div class="edit-actions"><button class="edit-save" id="locToevoegenBtn">' + t('lcAddButton') + '</button></div>';

  // Kasten per locatie (hernoemen), los geladen -- zie laadKastenBeheer().
  html += '<div class="section-title" style="margin-top:2rem;">' + t('lcKastenTitel') + '</div>';
  html += '<p class="form-hint">' + t('lcKastenHint') + '</p>';
  html += '<div id="lcKastenPaneel"><p class="form-hint">' + t('loading') + '</p></div>';

  document.getElementById('content').innerHTML = html;
  wire('backBtn', goBack);
  laadKastenBeheer();

  const errorEl = document.getElementById('formError');

  document.querySelectorAll('.loc-opslaan').forEach(function (btn) {
    btn.addEventListener('click', function () {
      errorEl.style.display = 'none';
      const slot = this.getAttribute('data-slot');
      const naam = document.querySelector('.loc-naam[data-slot="' + slot + '"]').value.trim();
      const actief = document.querySelector('.loc-actief[data-slot="' + slot + '"]').checked;
      if (!naam) return;

      const body = { slot: slot, naam: naam, actief: actief };
      const logistiekEl = document.querySelector('.loc-logistiek[data-slot="' + slot + '"]');
      if (logistiekEl) body.logistiek_automatisch = logistiekEl.checked;
      apiPost('api/locaties.php', body, showLocatiesBeheer, function (err) {
        errorEl.textContent = err.error || t('somethingWrong');
        errorEl.style.display = 'block';
      });
    });
  });

  document.getElementById('locToevoegenBtn').addEventListener('click', function () {
    errorEl.style.display = 'none';
    const naam = document.getElementById('locNieuweNaam').value.trim();
    if (!naam) return;

    apiPost('api/locaties.php', { actie: 'toevoegen', naam: naam }, showLocatiesBeheer, function (err) {
      errorEl.textContent = err.error || t('somethingWrong');
      errorEl.style.display = 'block';
    });
  });
}

// Dit scherm
// is nu de ENIGE plek voor functie/beheerder-instellingen van een
// account (geen aparte Stamgegevens > Specialisten-lijst en geen
// specialist_id-koppeling meer -- zie api/gebruikers.php). Naast de
// gebruikerslijst zelf toont dit scherm ook de "Nog te migreren"-lijst:
// namen uit de oude 'specialisten'-tabel die nog geen bijbehorend
// inlogaccount hebben (api/specialisten.php?legacy=1).
// (onderdeel van
// "Licentiemodel: registratie blokkeren zonder geldige licentie +
// profielpagina"): zelf-service profielpagina, bereikbaar via de naam in
// de header (zie #profileLink hieronder in dit bestand + app.php). Toont
// eigen accountgegevens + licentiestatus (zelfde LIVE-geverifieerde
// controleerLicentieGebruiker()-uitkomst als het beheerder-only
// Gebruikers-scherm, maar dan voor het EIGEN account, zie
// api/mijn_profiel.php), en is de enige plek waar een gebruiker zijn
// EIGEN wachtwoord kan wijzigen (met het huidige wachtwoord ter
// bevestiging -- de bestaande 'wachtwoord_resetten'-actie in
// api/gebruikers.php blijft de beheerder-route voor ANDERE accounts).
function showProfiel() {
  setRoute('profiel');
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  fetch('api/mijn_profiel.php', { credentials: 'same-origin' })
    .then(function (r) { return r.json(); })
    .then(renderProfiel);
}

function renderProfiel(data) {
  if (data.error) {
    document.getElementById('content').innerHTML = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('errorLabel') + ': ' + data.error + '</h2>';
    wire('backBtn', goBack);
    return;
  }

  let html = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('profTitle') + '</h2>';

  html += '<div class="section-title">' + t('profAccountTitle') + '</div>';
  html += '<table>';
  html += '<tr><td>' + t('colName') + '</td><td>' + escapeHtml(data.naam) + '</td></tr>';
  html += '<tr><td>' + t('colEmail') + '</td><td>' + escapeHtml(data.email) + '</td></tr>';
  html += '<tr><td>' + t('guFunctie') + '</td><td>' + functieLabel(data.rol) + (data.is_beheerder ? ' (' + t('guBeheerderVlag') + ')' : '') + '</td></tr>';
  html += '<tr><td>' + t('guLanguage') + '</td><td>' + (data.taal === 'nl' ? 'Nederlands' : 'English') + '</td></tr>';
  html += '<tr><td>' + t('colLastLogin') + '</td><td>' + (data.laatst_ingelogd ? escapeHtml(String(data.laatst_ingelogd).substring(0, 16)) : '-') + '</td></tr>';
  html += '</table>';
  html += '<p class="form-hint">' + t('profTaalHint') + '</p>';

  html += '<div class="section-title">' + t('profLicentieTitle') + '</div>';
  const s = data.licentieStatus || {};
  let badge;
  if (s.vrij) {
    badge = '<span class="badge badge-ok">' + t('guLicentieVrij') + '</span>';
  } else if (s.ok) {
    badge = '<span class="badge badge-ok">' + tf('guLicentieGeldigTot', { datum: s.geldigTot }) + '</span>';
  } else {
    badge = '<span class="badge badge-leeg" title="' + escapeAttr(s.reden || '') + '">' + t('guLicentieGeblokkeerd') + '</span>';
  }
  html += '<p>' + badge + '</p>';
  if (!s.ok) {
    html += '<p class="form-hint">' + t('profLicentieBlokkadeHint') + '</p>';
  }

  html += '<div class="section-title">' + t('profWachtwoordTitle') + '</div>';
  html += '<div id="formError" class="login-error" style="display:none;"></div>';
  html += '<div class="form-group"><label>' + t('profHuidigWachtwoord') + '</label><input type="password" id="profHuidigWachtwoord"></div>';
  html += '<div class="form-group"><label>' + t('profNieuwWachtwoord') + '</label><input type="password" id="profNieuwWachtwoord"></div>';
  html += '<div class="edit-actions"><button class="edit-save" id="profWachtwoordSubmit">' + t('profWachtwoordOpslaan') + '</button></div>';

  document.getElementById('content').innerHTML = html;
  wire('backBtn', goBack);

  document.getElementById('profWachtwoordSubmit').addEventListener('click', function () {
    const btn = this;
    const errorEl = document.getElementById('formError');
    errorEl.style.display = 'none';
    btn.disabled = true;
    apiPost('api/mijn_profiel.php', {
      actie: 'wachtwoord_wijzigen',
      huidig_wachtwoord: document.getElementById('profHuidigWachtwoord').value,
      nieuw_wachtwoord: document.getElementById('profNieuwWachtwoord').value,
    }, function () {
      btn.disabled = false;
      document.getElementById('profHuidigWachtwoord').value = '';
      document.getElementById('profNieuwWachtwoord').value = '';
      btn.textContent = t('mdSaved');
      setTimeout(function () { btn.textContent = t('profWachtwoordOpslaan'); }, 1500);
    }, function (err) {
      btn.disabled = false;
      errorEl.textContent = err.error || t('somethingWrong');
      errorEl.style.display = 'block';
    });
  });
}

function showGebruikers() {
  setRoute('gebruikers');
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  Promise.all([
    fetch('api/gebruikers.php', { credentials: 'same-origin' }).then(function (r) { return r.json(); }),
    fetch('api/specialisten.php?legacy=1', { credentials: 'same-origin' }).then(function (r) { return r.json(); }),
    // Groepenlijst erbij, voor de groep-checkboxes per
    // gebruiker hieronder.
    fetch('api/groepen.php', { credentials: 'same-origin' }).then(function (r) { return r.json(); }),
  ]).then(function (results) {
    renderGebruikers(results[0], results[1], results[2]);
  });
}

// Kleine avatar-thumbnail of, zonder foto, een cirkel met de eerste letter
// van de naam -- gebruikt voor zowel gebruikersaccounts als producent-
// Contactpersonen.
function avatarHtml(foto, naam) {
  if (foto) {
    return '<img src="' + escapeAttr(foto) + '" class="avatar-thumb" alt="">';
  }
  const letter = (naam || '?').trim().charAt(0).toUpperCase() || '?';
  return '<span class="avatar-placeholder">' + escapeHtml(letter) + '</span>';
}

// Leaderboard met wie aan de beurt is uitgebreid met foto en minimaal 3
// personen op volgorde van wie aan de beurt is: gedeelde renderer voor
// zowel de Home-widget (renderHomeWidgets()) als de Team & Prestaties-
// dimensie op Rapportage (renderRapportage()) -- beide toonden voorheen
// alleen de eerstvolgende persoon als platte "{procedure}: {naam}"-tekst
// (hwAanDeBeurt). Nu per procedure een rijtje van de eerste 3 personen in
// de rotatie-volgorde (getPiccRotatie() in includes/leaderboard.php geeft
// altijd de VOLLEDIGE volgorde terug, hier alleen begrensd tot 3 voor de
// weergave), elk met avatarHtml() (foto of letter-cirkel) zodat je in één
// oogopslag ziet wie na de eerstvolgende aan de beurt is.
function piccRotatieHtml(piccRotaties) {
  if (!piccRotaties || piccRotaties.length === 0) {
    return '<p class="empty">' + t('hwGeenPiccProcedures') + '</p>';
  }
  let html = '';
  piccRotaties.forEach(function (r) {
    if (!r.volgorde || r.volgorde.length === 0) return;
    html += '<div class="picc-procedure-rij">';
    html += '<div class="picc-procedure-naam">' + escapeHtml(r.procedureType) + '</div>';
    html += '<div class="picc-volgorde">';
    r.volgorde.slice(0, 3).forEach(function (p, idx) {
      html += '<div class="picc-persoon' + (idx === 0 ? ' picc-persoon-eerst' : '') + '">'
        + avatarHtml(p.foto, p.naam)
        + '<span class="picc-persoon-naam">' + escapeHtml(p.naam) + '</span>'
        + (idx === 0 ? '<span class="picc-persoon-badge">' + t('hwPiccUpNext') + '</span>' : '')
        + '</div>';
    });
    html += '</div></div>';
  });
  return html;
}

// ("productfoto's
// uitbreiden waar mogelijk"): zelfde duimnagel-idee als avatarHtml()
// hierboven, maar vierkant (product, geen gezicht) -- gedeeld tussen
// Product Zoeken en Bijvullen zodat een rij ook zonder naar de
// productdetailpagina te klikken al herkenbaar is.
function listThumbHtml(foto, naam) {
  if (foto) {
    return '<img src="' + escapeAttr(foto) + '" class="list-thumb" alt="">';
  }
  const letter = (naam || '?').trim().charAt(0).toUpperCase() || '?';
  return '<span class="list-thumb-placeholder">' + escapeHtml(letter) + '</span>';
}

// Weergavenaam voor een users.rol-waarde (specialist/
// laborant/bekijker) -- gedeeld door Gebruikers en Leaderboard, zie ook
// includes/leaderboard.php::getMeesteProcedures() dat sindsdien dezelfde
// rol-waarden teruggeeft (voorheen specialisten.type).
function functieLabel(rol) {
  return { specialist: t('guRoleSpecialist'), laborant: t('guRoleLaborant'), bekijker: t('guRoleBekijker') }[rol] || rol || '-';
}

// Weergavenaam voor het OUDE specialisten.type-veld (arts/laborant/
// overig) -- sindsdien alleen nog gebruikt voor de "Nog te
// migreren"-lijst op het Gebruikers-scherm (namen uit de opgeheven
// 'specialisten'-tabel zonder gekoppeld account, zie
// getNietGemigreerdeSpecialisten()). Niet te verwarren met
// functieLabel() hierboven, dat de nieuwe users.rol-waarden weergeeft.
function specialistTypeLabel(type) {
  const map = { arts: t('mdTypeArts'), laborant: t('mdTypeLaborant'), overig: t('mdTypeOverig') };
  return map[type] || t('mdTypeArts');
}

/**
 * Licentiestatus-badge + "Code
 * koppelen"-knop per gebruiker op het Gebruikers-scherm. u.licentieStatus
 * komt kant-en-klaar van de server (api/gebruikers.php, LIVE
 * geverifieerd via includes/license.php::controleerLicentieGebruiker())
 * -- dit rendert alleen, er wordt hier niets zelf beoordeeld.
 */
function licentieStatusHtml(u) {
  const s = u.licentieStatus || {};
  let badge;
  if (s.vrij) {
    badge = '<span class="badge badge-ok">' + t('guLicentieVrij') + '</span>';
  } else if (s.ok) {
    badge = '<span class="badge badge-ok">' + tf('guLicentieGeldigTot', { datum: s.geldigTot }) + '</span>';
  } else {
    badge = '<span class="badge badge-leeg" title="' + escapeAttr(s.reden || '') + '">' + t('guLicentieGeblokkeerd') + '</span>';
  }
  // Vrije (gratis) gebruiker heeft nooit een code nodig -- geen knop.
  if (s.vrij) return badge;
  return badge + ' <button class="action-btn gu-licentie-koppel-btn" data-id="' + u.id + '" data-naam="' + escapeAttr(u.naam) + '">' + t('guLicentieKoppelen') + '</button>';
}

function renderGebruikers(data, legacy, groepen) {
  // "alle knoppen op deze pagina" moeten
  // links uitgelijnde tekst hebben i.p.v. de standaard-gecentreerde
  // knoptekst van de browser (zie .gu-page button hieronder in
  // assets/css/style.css) -- .gu-page is puur een scope-klasse, geen eigen
  // opmaak, zodat dit alleen dit scherm raakt en niet elke .action-btn/
  // .edit-save-knop door de rest van de app.
  let html = '<div class="gu-page">';
  html += '<h2>' + t('users') + '</h2>';

  // Installatiebreed feit, meegestuurd
  // op elke rij (dit endpoint geeft een kale JSON-array terug, geen
  // {data:[...]}-envelop) -- de eerste rij volstaat om het te lezen.
  if (Array.isArray(data) && data[0] && data[0].licentieAnomalieAantal > 1) {
    html += '<div class="login-error" style="display:block;margin-bottom:16px;">'
      + tf('guLicentieAnomalie', { aantal: data[0].licentieAnomalieAantal }) + '</div>';
  }

  const functieOpties = ['specialist', 'laborant', 'bekijker'];
  // Groepenlijst kan leeg zijn (bv. als api/groepen.php om
  // wat voor reden dan ook geen array teruggeeft) -- val dan terug op een
  // lege lijst i.p.v. dat de rest van dit scherm crasht.
  const groepenLijst = Array.isArray(groepen) ? groepen : [];

  // Eén set groep-checkboxes, herbruikt voor zowel elke bestaande rij als
  // het "nieuwe gebruiker"-formulier onderaan. aangevinkt is een array van
  // groep-id's die al aangevinkt moeten staan (leeg voor een nieuw account).
  function groepCheckboxesHtml(aangevinkt) {
    if (groepenLijst.length === 0) return '<span class="form-hint">' + t('guGeenGroepen') + '</span>';
    return groepenLijst.map(function (g) {
      const checked = aangevinkt.indexOf(g.id) !== -1 ? ' checked' : '';
      return '<label class="gu-groep-optie"><input type="checkbox" class="gu-groep-check" value="' + g.id + '"' + checked + '> ' + escapeHtml(g.naam) + '</label>';
    }).join('');
  }

  // Compacte
  // "chips" met de namen van de al-toegekende groepen (i.p.v. de altijd
  // opengeklapte checkbox-doos die de tabelrij eerst onnodig hoog maakte).
  // Het bewerkbare checkbox-paneel zelf (groepCheckboxesHtml) klapt pas open
  // via de losse "Groepen wijzigen"-knop, zie .gu-groepen-toggle hieronder.
  function groepenChipsHtml(aangevinkt) {
    if (!aangevinkt || aangevinkt.length === 0) {
      return '<span class="gu-groepen-leeg">' + t('guGeenGroepenGekozen') + '</span>';
    }
    return aangevinkt.map(function (id) {
      const g = groepenLijst.find(function (gg) { return gg.id === id; });
      return '<span class="gu-groepen-chip">' + escapeHtml(g ? g.naam : '?') + '</span>';
    }).join('');
  }

  if (Array.isArray(data)) {
    // ("user pagina
    // blijft onoverzichtelijk. Zet de gegevens Name/Email/Function/Groups/
    // Rights/Language/Last login/License onderelkaar met daarachter de
    // Edit knoppen"): de brede 10-koloms-tabel was nog
    // steeds moeilijk leesbaar zodra het venster niet extreem breed is --
    // elke kolom moest vechten om ruimte. Vervangen door één kaart per
    // gebruiker (.gu-card): elk veld op zijn eigen rij (label links,
    // waarde rechts, zie .gu-field in style.css), en alle bewerk-/
    // actieknoppen samen in een actiebalk ONDER de velden
    // (.gu-card-actions) -- exact "de gegevens onder elkaar, met daarachter
    // de edit-knoppen". De classnamen op elk veld (.gu-naam-input,
    // .gu-rol-select, .gu-groepen-cell, .gu-rechten-cell, .gu-taal-select,
    // enz.) en dus ALLE click-/change-handlers verderop in deze functie
    // blijven ongewijzigd -- alleen de omliggende <table>/<tr>/<td>-
    // structuur is vervangen door <div>'s.
    html += '<div class="gu-cards">';
    data.forEach(function (u) {
      // Gedeeld scanaccount (migratie 045): vaste rechten, alleen het
      // wachtwoord is aan te passen -- dus een eigen, kale kaart.
      if (u.is_scanaccount == 1) {
        html += '<div class="gu-card">'
          + '<div class="gu-card-header">' + avatarHtml(null, u.naam)
          + '<span class="gu-card-naam">' + escapeHtml(u.naam) + '</span> <span class="badge badge-ok">' + t('guScanaccount') + '</span></div>'
          + '<div class="gu-card-body"><p class="form-hint">' + escapeHtml(tf('guScanaccountHint', { email: u.email })) + '</p>'
          + '<div class="gu-field"><span class="gu-field-label">' + t('colLastLogin') + '</span><span>' + (u.laatst_ingelogd || '-') + '</span></div></div>'
          + '<div class="gu-card-actions"><button class="action-btn gu-wachtwoord-reset-btn" data-id="' + u.id + '" data-naam="' + escapeAttr(u.naam) + '">' + t('guWachtwoordResetten') + '</button></div>'
          + '</div>';
        return;
      }
      const rolOpties = functieOpties.map(function (r) {
        return '<option value="' + r + '"' + (u.rol === r ? ' selected' : '') + '>' + functieLabel(r) + '</option>';
      }).join('');
      const groepenVanUser = Array.isArray(u.groepen) ? u.groepen : [];
      html += '<div class="gu-card">'
        + '<div class="gu-card-header">' + avatarHtml(u.foto, u.naam)
        // Feedback-geschiedenis: "Naam, e-mail van gebruikers zijn niet
        // aan te passen. Maak dit aanpasbaar." -> "Het wijzigen van
        // gebruikers gegevens moet via een knop i.p.v. een tekstveld die
        // ik direct kan aanpassen." -> "de weergave van naam en e-mail
        // is lelijk, een soort box waar de tekst niet leesbaar in is":
        // de waarde staat standaard in een gewone <span>
        // (.gu-naam-tekst/.gu-email-tekst, breekt normaal af over meerdere
        // regels, geen enkele opmaak die op een invoerveld lijkt) en het
        // <input> ernaast is standaard `display:none` -- pas de "Naam/
        // e-mail bewerken"-knop (.gu-naam-email-toggle, in de actiebalk
        // onderaan deze kaart) wisselt tekst en invoerveld om. De
        // "Opslaan"-actie (.gu-opslaan-btn) leest de huidige waarde uit wat
        // er op dat moment zichtbaar is (het invoerveld tijdens bewerken,
        // anders de tekst zelf), dus opslaan werkt in beide standen.
        + '<span class="gu-naam-tekst gu-card-naam" data-id="' + u.id + '">' + escapeHtml(u.naam) + '</span>'
        + '<input type="text" class="gu-naam-input" data-id="' + u.id + '" value="' + escapeAttr(u.naam) + '" style="display:none;">'
        + '</div>';
      html += '<div class="gu-card-body">';
      html += '<div class="gu-field"><span class="gu-field-label">' + t('colEmail') + '</span>'
        + '<span class="gu-email-tekst" data-id="' + u.id + '">' + escapeHtml(u.email) + '</span>'
        + '<input type="email" class="gu-email-input" data-id="' + u.id + '" value="' + escapeAttr(u.email) + '" style="display:none;">'
        + '</div>';
      html += '<div class="gu-field"><span class="gu-field-label">' + t('guPersoneelsnummer') + '</span>'
        + '<input type="text" class="gu-pnr-input" data-id="' + u.id + '" value="' + escapeAttr(u.personeelsnummer || '') + '" title="' + escapeAttr(t('guPersoneelsnummerHint')) + '" style="max-width:12rem;"></div>';
      html += '<div class="gu-field"><span class="gu-field-label">' + t('guFunctie') + '</span>'
        + '<select class="gu-rol-select" data-id="' + u.id + '">' + rolOpties + '</select></div>';
      html += '<div class="gu-field"><span class="gu-field-label">' + t('guGroepen') + '</span>'
        + '<div class="gu-groepen-cell" data-id="' + u.id + '">'
        + '<div class="gu-groepen-chips">' + groepenChipsHtml(groepenVanUser) + '</div>'
        + '<button type="button" class="action-btn gu-groepen-toggle" data-id="' + u.id + '">' + t('guGroepenWijzigen') + '</button>'
        + '<div class="gu-groepen-panel" id="guGroepenPanel' + u.id + '" style="display:none;">' + groepCheckboxesHtml(groepenVanUser) + '</div>'
        + '</div></div>';
      // : het vinkje stond kaal, zonder enige tekst
      // ernaast -- je moest voor de betekenis terug naar het kolomlabel
      // kijken. Nu staat het vinkje VOOR een eigen label (zelfde volgorde
      // als het "nieuwe gebruiker"-formulier onderaan), zodat het meteen
      // duidelijk is wat het vinkje betekent. Beheerder+Actief zijn sinds
      // sindsdien samen onder één "Rechten"-veld gestapeld.
      html += '<div class="gu-field"><span class="gu-field-label">' + t('guRechten') + '</span>'
        + '<div class="gu-rechten-cell">'
        + '<label class="inline-check"><input type="checkbox" class="gu-beheerder-check" data-id="' + u.id + '"' + (u.is_beheerder ? ' checked' : '') + '> ' + t('guBeheerderVlag') + '</label>'
        + '<label class="inline-check"><input type="checkbox" class="gu-actief-check" data-id="' + u.id + '"' + (u.actief ? ' checked' : '') + '> ' + t('colActive') + '</label>'
        + '</div></div>';
      // Taal van een gebruiker moet vanuit dit overzicht wijzigbaar
      // zijn -- zelfde dropdown-patroon als Functie
      // hierboven, meegestuurd in dezelfde "Opslaan"-actie per kaart.
      html += '<div class="gu-field"><span class="gu-field-label">' + t('colLanguage') + '</span>'
        + '<select class="gu-taal-select" data-id="' + u.id + '">'
        + '<option value="en"' + ((u.taal || 'en') === 'en' ? ' selected' : '') + '>EN</option>'
        + '<option value="nl"' + (u.taal === 'nl' ? ' selected' : '') + '>NL</option>'
        + '</select></div>';
      html += '<div class="gu-field"><span class="gu-field-label">' + t('colLastLogin') + '</span><span>' + (u.laatst_ingelogd || '-') + '</span></div>';
      html += '<div class="gu-field"><span class="gu-field-label">' + t('guLicentie') + '</span><span>' + licentieStatusHtml(u) + '</span></div>';
      html += '</div>'; // .gu-card-body

      // Alle bewerk-/actieknoppen (Naam/e-mail bewerken, Opslaan,
      // Wachtwoord resetten, Foto) staan samen in één actiebalk ONDER de
      // velden -- exact het "gegevens onder elkaar, met daarachter de
      // edit-knoppen"-patroon dat hiervoor nodig was.
      html += '<div class="gu-card-actions">'
        + '<button type="button" class="action-btn gu-naam-email-toggle" data-id="' + u.id + '">' + t('guNaamEmailWijzigen') + '</button>'
        + '<button class="action-btn gu-opslaan-btn" data-id="' + u.id + '">' + t('save') + '</button>'
        // Wachtwoord resetten vanuit dit overzicht --
        // los van de "Opslaan"-knop hierboven (die alleen rol/beheerder/
        // actief/groepen bijwerkt), want dit is een onafhankelijke actie
        // die geen van de kaartvelden nodig heeft.
        + '<button class="action-btn gu-wachtwoord-reset-btn" data-id="' + u.id + '" data-naam="' + escapeAttr(u.naam) + '">' + t('guWachtwoordResetten') + '</button>'
        + '<input type="file" accept="image/*" class="gu-foto-input" data-id="' + u.id + '" style="display:none;">'
        + '<button class="action-btn gu-foto-btn" data-id="' + u.id + '">' + t('fotoUpload') + '</button>'
        + (u.foto ? '<button class="action-btn gu-foto-remove-btn" data-id="' + u.id + '">' + t('fotoRemove') + '</button>' : '')
        + '</div>'; // .gu-card-actions
      html += '</div>'; // .gu-card
    });
    html += '</div>'; // .gu-cards
  }
  html += '<p class="form-hint">' + t('guHint') + '</p>';
  html += '<p class="form-hint">' + t('guFunctieHint') + '</p>';
  // Directe link naar het Groepen-scherm zelf, want het
  // aanmaken/bewerken van een groep (welke schermen, schrijftoegang) hoort
  // hier niet thuis -- dat gebeurt op het aparte Groepen-scherm, dit
  // scherm koppelt alleen gebruikers aan al bestaande groepen.
  html += '<p><button class="action-btn" id="guNaarGroepen">' + t('guNaarGroepen') + '</button></p>';

  // "Nog te migreren" : namen uit de
  // oude Stamgegevens-lijst die nog geen echt inlogaccount hebben. Er
  // komen geen nieuwe rijen meer bij -- dit is puur de resterende,
  // aflopende lijst van vóór de samenvoeging van specialisten met
  // gebruikers. "Account aanmaken" vult alleen de naam vast in het
  // aanmaakformulier hieronder in; e-mail/wachtwoord/functie vult de
  // beheerder zelf nog in.
  if (Array.isArray(legacy) && legacy.length > 0) {
    html += '<div class="section-title">' + t('guLegacyTitle') + '</div>';
    html += '<p class="form-hint">' + t('guLegacyHint') + '</p>';
    html += '<table><tr><th>' + t('colName') + '</th><th>' + t('colType') + '</th><th></th></tr>';
    legacy.forEach(function (s) {
      html += '<tr><td>' + escapeHtml(s.naam) + '</td><td>' + escapeHtml(specialistTypeLabel(s.type)) + '</td>'
        + '<td><button class="action-btn gu-legacy-migrate-btn" data-naam="' + escapeAttr(s.naam) + '">' + t('guLegacyCreateAccount') + '</button></td></tr>';
    });
    html += '</table>';
  }

  html += '<div class="section-title" id="guNewUserSection">' + t('guNewUser') + '</div>';
  html += '<div id="formError" class="login-error" style="display:none;"></div>';
  html += '<div class="form-group"><label>' + t('colName') + '</label><input type="text" id="guNaam"></div>';
  html += '<div class="form-group"><label>' + t('colEmail') + '</label><input type="email" id="guEmail"></div>';
  html += '<div class="form-group"><label>' + t('guTempPassword') + '</label><input type="text" id="guWachtwoord"></div>';
  html += '<div class="form-group"><label>' + t('guPersoneelsnummer') + '</label><input type="text" id="guPersoneelsnummer"><p class="form-hint">' + t('guPersoneelsnummerHint') + '</p></div>';
  html += '<div class="form-group"><label>' + t('guFunctie') + '</label><select id="guRol">'
    + functieOpties.map(function (r) { return '<option value="' + r + '">' + functieLabel(r) + '</option>'; }).join('')
    + '</select></div>';
  html += '<div class="form-group"><label><input type="checkbox" id="guBeheerder"> ' + t('guBeheerderVlag') + '</label></div>';
  html += '<div class="form-group"><label>' + t('guLanguage') + '</label><select id="guTaal"><option value="en">English</option><option value="nl">Nederlands</option></select></div>';
  // Deze div is GEEN tabelcel (staat los onder het formulier),
  // dus krijgt de doos-stijl (.gu-groepen-panel, voorheen op .gu-groepen-cell
  // zelf) rechtstreeks en altijd zichtbaar -- hier is geen chips/toggle-
  // gedrag nodig, er valt bij een nieuw account nog niets samen te vatten.
  html += '<div class="form-group"><label>' + t('guGroepen') + '</label><div class="gu-groepen-panel" id="guGroepenNieuw">' + groepCheckboxesHtml([]) + '</div></div>';
  // ("Licentiemodel:
  // registratie blokkeren zonder geldige licentie"): een nieuw account kan
  // niet meer aangemaakt worden zonder een geldige activatiecode + het
  // bevestigde besteladres -- zie api/gebruikers.php voor de serverzijdige
  // afdwinging (includes/license.php::valideerActivatiecodeVoorRegistratie()).
  // Bewust gewone tekstvelden i.p.v. de prompt()-dialogen van "Code
  // koppelen" hierboven, want dit hoort nu bij het aanmaakformulier zelf.
  html += '<div class="section-subtitle">' + t('guLicentieRegistratieTitle') + '</div>';
  html += '<p class="form-hint">' + t('guLicentieRegistratieHint') + '</p>';
  html += '<div class="form-group"><label>' + t('guLicentieCodeLabel') + '</label><input type="text" id="guLicentieCode"></div>';
  html += '<div class="form-group"><label>' + t('guLicentieEmailLabel') + '</label><input type="email" id="guLicentieEmail"></div>';
  html += '<div class="edit-actions"><button class="edit-save" id="guSubmit">' + t('guCreate') + '</button></div>';
  html += '</div>'; // sluit .gu-page

  document.getElementById('content').innerHTML = html;
  wire('backBtn', goBack);
  wire('guNaarGroepen', showGroepen);

  document.getElementById('guSubmit').addEventListener('click', function () {
    const btn = this;
    const errorEl = document.getElementById('formError');
    errorEl.style.display = 'none';
    btn.disabled = true;

    const gekozenGroepen = Array.prototype.slice.call(
      document.querySelectorAll('#guGroepenNieuw .gu-groep-check:checked')
    ).map(function (el) { return parseInt(el.value, 10); });

    apiPost('api/gebruikers.php', {
      naam: document.getElementById('guNaam').value,
      email: document.getElementById('guEmail').value,
      wachtwoord: document.getElementById('guWachtwoord').value,
      personeelsnummer: document.getElementById('guPersoneelsnummer').value,
      rol: document.getElementById('guRol').value,
      is_beheerder: document.getElementById('guBeheerder').checked,
      taal: document.getElementById('guTaal').value,
      groepen: gekozenGroepen,
      licentie_code: document.getElementById('guLicentieCode').value,
      licentie_bevestigd_email: document.getElementById('guLicentieEmail').value,
    }, function () {
      showGebruikers();
    }, function (err) {
      btn.disabled = false;
      errorEl.textContent = err.error || t('somethingWrong');
      errorEl.style.display = 'block';
    });
  });

  // Het
  // Groepen-checkbox-paneel staat standaard dicht (zie groepenChipsHtml()
  // hierboven) en klapt alleen open/dicht via deze knop -- zelfde
  // toggle-tekst-patroon als .lot-loc-toggle op de productdetailpagina
  //. De checkboxes binnenin blijven altijd bevraagbaar via
  // querySelectorAll, ook terwijl het paneel dicht (display:none) staat,
  // dus de bestaande .gu-groepen-cell[data-id] .gu-groep-check:checked
  // selector in de Opslaan-handler hieronder werkt ongewijzigd door.
  document.querySelectorAll('.gu-groepen-toggle').forEach(function (btn) {
    btn.addEventListener('click', function () {
      const id = this.getAttribute('data-id');
      const panel = document.getElementById('guGroepenPanel' + id);
      const nuOpen = panel.style.display === 'none';
      panel.style.display = nuOpen ? 'block' : 'none';
      this.textContent = nuOpen ? t('guGroepenSluiten') : t('guGroepenWijzigen');
    });
  });

  // Feedback-geschiedenis (eerst "moet via een knop i.p.v. een
  // tekstveld dat ik direct kan aanpassen", later "de weergave van
  // naam/e-mail is lelijk, een soort box waar de tekst niet leesbaar in
  // is"): sindsdien staat de waarde standaard in een gewone
  // <span> (.gu-naam-tekst/.gu-email-tekst, breekt normaal af, geen
  // invoerveld-opmaak) en ligt het <input> er verborgen (`display:none`)
  // naast. Deze knop wisselt tekst <-> invoerveld om i.p.v. voorheen alleen
  // het `readonly`-attribuut te (de)activeren op een altijd-zichtbaar
  // invoerveld. Nogmaals klikken (zonder "Opslaan") verbergt het
  // invoerveld weer en toont de tekst-span ongewijzigd -- er is dus geen
  // aparte "terugzet naar vorige waarde"-stap meer nodig, de span is
  // simpelweg nooit aangepast.
  document.querySelectorAll('.gu-naam-email-toggle').forEach(function (btn) {
    btn.addEventListener('click', function () {
      const id = this.getAttribute('data-id');
      const naamTekst = document.querySelector('.gu-naam-tekst[data-id="' + id + '"]');
      const emailTekst = document.querySelector('.gu-email-tekst[data-id="' + id + '"]');
      const naamInput = document.querySelector('.gu-naam-input[data-id="' + id + '"]');
      const emailInput = document.querySelector('.gu-email-input[data-id="' + id + '"]');
      const magNuBewerken = naamInput.style.display === 'none';
      if (magNuBewerken) {
        naamInput.value = naamTekst.textContent;
        emailInput.value = emailTekst.textContent;
        naamTekst.style.display = 'none';
        emailTekst.style.display = 'none';
        naamInput.style.display = '';
        emailInput.style.display = '';
        this.textContent = t('guNaamEmailSluiten');
        naamInput.focus();
      } else {
        naamInput.style.display = 'none';
        emailInput.style.display = 'none';
        naamTekst.style.display = '';
        emailTekst.style.display = '';
        this.textContent = t('guNaamEmailWijzigen');
      }
    });
  });

  // Eén "Opslaan" per rij i.p.v. een los koppel-veld --
  // functie, beheerder-vlag en actief-status van een bestaand account
  // wijzigen nu in één keer, zie api/gebruikers.php actie
  // 'gebruiker_bijwerken'.
  document.querySelectorAll('.gu-opslaan-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      const id = this.getAttribute('data-id');
      const rol = document.querySelector('.gu-rol-select[data-id="' + id + '"]').value;
      const isBeheerder = document.querySelector('.gu-beheerder-check[data-id="' + id + '"]').checked;
      const actief = document.querySelector('.gu-actief-check[data-id="' + id + '"]').checked;
      // Taal is nu ook per rij wijzigbaar, in dezelfde "Opslaan"-actie
      // als functie/beheerder/actief/groepen.
      const taal = document.querySelector('.gu-taal-select[data-id="' + id + '"]').value;
      // Naam/e-mail zitten al in deze rij, en staan inmiddels in een
      // tekst-span die pas via de "Naam/e-mail bewerken"-knop wordt
      // vervangen door een zichtbaar <input> (zie renderGebruikers()
      // hierboven en de .gu-naam-email-toggle click-handler). Deze rij kan
      // dus in twee standen staan op het moment van Opslaan: de waarde
      // wordt daarom gelezen uit wat er op dat moment ZICHTBAAR is (het
      // invoerveld tijdens bewerken, anders de tekst-span). api/gebruikers.php
      // registreert bij een gewijzigde naam automatisch de hernoeming (zie
      // includes/hernoemingen.php) en geeft een nette foutmelding terug bij
      // een dubbel e-mailadres (users.email is UNIQUE).
      const naamTekst = document.querySelector('.gu-naam-tekst[data-id="' + id + '"]');
      const emailTekst = document.querySelector('.gu-email-tekst[data-id="' + id + '"]');
      const naamInput = document.querySelector('.gu-naam-input[data-id="' + id + '"]');
      const emailInput = document.querySelector('.gu-email-input[data-id="' + id + '"]');
      const bewerktNu = naamInput.style.display !== 'none';
      const naam = (bewerktNu ? naamInput.value : naamTekst.textContent).trim();
      const email = (bewerktNu ? emailInput.value : emailTekst.textContent).trim();
      // Groepslidmaatschap zit in dezelfde rij-checkboxes als
      // de rest van dit account, dus in dezelfde "Opslaan"-actie meesturen.
      const gekozenGroepen = Array.prototype.slice.call(
        document.querySelectorAll('.gu-groepen-cell[data-id="' + id + '"] .gu-groep-check:checked')
      ).map(function (el) { return parseInt(el.value, 10); });
      const personeelsnummer = document.querySelector('.gu-pnr-input[data-id="' + id + '"]').value.trim();
      apiPost('api/gebruikers.php', { actie: 'gebruiker_bijwerken', id: id, rol: rol, is_beheerder: isBeheerder, actief: actief, taal: taal, naam: naam, email: email, personeelsnummer: personeelsnummer, groepen: gekozenGroepen }, function () {
        // Tekst-span bijwerken naar de zojuist opgeslagen waarde, en als de
        // rij nog "ontgrendeld" stond (bewerktNu), weer terug naar de
        // vergrendelde weergave -- opslaan sluit het bewerkveld dus meteen
        // mee, geen aparte klik op "Naam/e-mail bewerken" nodig om het
        // weer dicht te klikken.
        naamTekst.textContent = naam;
        emailTekst.textContent = email;
        if (bewerktNu) {
          naamInput.style.display = 'none';
          emailInput.style.display = 'none';
          naamTekst.style.display = '';
          emailTekst.style.display = '';
          const toggleBtn = document.querySelector('.gu-naam-email-toggle[data-id="' + id + '"]');
          if (toggleBtn) toggleBtn.textContent = t('guNaamEmailWijzigen');
        }
        btn.textContent = t('mdSaved');
        setTimeout(function () { btn.textContent = t('save'); }, 1500);
      }, function (err) {
        alert(err.error || t('somethingWrong'));
      });
    });
  });

  // : wachtwoord resetten vanuit het Gebruikers-
  // overzicht. Zelfde prompt()-patroon als "Code koppelen" hieronder --
  // een zeldzame beheerdersactie die maar één waarde nodig heeft, geen
  // apart modaal waard. Het nieuwe wachtwoord wordt NIET gemaild (geen
  // mailafhankelijkheid voor dit soort acties, zie webhook/licentie-mail
  // die dat wel doet maar via een aparte, optionele configuratie) -- de
  // beheerder geeft het zelf door aan de gebruiker.
  document.querySelectorAll('.gu-wachtwoord-reset-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      const id = this.getAttribute('data-id');
      const naam = this.getAttribute('data-naam');
      const nieuw = prompt(tf('guWachtwoordResetPrompt', { naam: naam }));
      if (nieuw === null) return;
      if (nieuw.length < 7) {
        alert(t('guWachtwoordTeKort'));
        return;
      }
      btn.disabled = true;
      apiPost('api/gebruikers.php', { actie: 'wachtwoord_resetten', id: id, wachtwoord: nieuw }, function () {
        btn.disabled = false;
        alert(t('guWachtwoordResetGelukt'));
      }, function (err) {
        btn.disabled = false;
        alert(err.error || t('somethingWrong'));
      });
    });
  });

  // Activatiecode koppelen aan één
  // specifieke gebruiker -- een simpele prompt() volstaat hier (geen
  // apart modaal nodig, dit is een zeldzame beheerdersactie), zie
  // includes/license.php::koppelLicentieCode().
  document.querySelectorAll('.gu-licentie-koppel-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      const id = this.getAttribute('data-id');
      const naam = this.getAttribute('data-naam');
      const code = prompt(tf('guLicentieCodePrompt', { naam: naam }));
      if (!code || !code.trim()) return;
      // Naast de code vraagt de beheerder ook een
      // bevestiging van het besteladres (niet het e-mailadres van het
      // doelaccount) -- zie includes/license.php::koppelLicentieCode().
      const bevestigdEmail = prompt(tf('guLicentieEmailPrompt'));
      if (!bevestigdEmail || !bevestigdEmail.trim()) return;
      btn.disabled = true;
      apiPost('api/gebruikers.php', { actie: 'licentie_koppelen', id: id, code: code.trim(), bevestigd_email: bevestigdEmail.trim() }, function (result) {
        // Bugfix: koppelLicentieCode() geeft bij een
        // onjuiste/ongeldige code gewoon {success:false, error:'...'} terug
        // (net als alle andere business-foutmeldingen in deze app, zie
        // includes/api_helpers.php::apiTry() -- dat blijft altijd HTTP 200,
        // de aanroeper hoort zelf op .success te controleren). Deze
        // callback deed dat niet en toonde bij een foute code dus altijd
        // de "gekoppeld"-melding i.p.v. de echte foutmelding.
        btn.disabled = false;
        if (!result.success) {
          alert(result.error || t('somethingWrong'));
          return;
        }
        alert(result.message || t('guLicentieGekoppeld'));
        showGebruikers();
      }, function (err) {
        btn.disabled = false;
        alert(err.error || t('somethingWrong'));
      });
    });
  });

  document.querySelectorAll('.gu-legacy-migrate-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      document.getElementById('guNaam').value = this.getAttribute('data-naam');
      document.getElementById('guNewUserSection').scrollIntoView({ behavior: 'smooth' });
      document.getElementById('guNaam').focus();
    });
  });

  // Profielfoto per gebruiker: de zichtbare knop opent de
  // verborgen bestandsinput, en de eigenlijke upload gebeurt zodra daarin
  // een bestand gekozen is (change-event) -- geen aparte "bevestigen"-stap,
  // consistent met hoe een os-bestandskiezer normaal werkt.
  document.querySelectorAll('.gu-foto-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      document.querySelector('.gu-foto-input[data-id="' + this.getAttribute('data-id') + '"]').click();
    });
  });
  document.querySelectorAll('.gu-foto-input').forEach(function (input) {
    input.addEventListener('change', function () {
      const id = this.getAttribute('data-id');
      const file = this.files && this.files[0];
      readImageFileAsDataUrl(file, function (dataUrl) {
        apiPost('api/gebruikers.php', { actie: 'foto_bijwerken', id: id, foto: dataUrl }, function () {
          showGebruikers();
        }, function (err) {
          alert(err.error || t('somethingWrong'));
        });
      }, function (errMsg) {
        alert(errMsg);
      });
    });
  });
  document.querySelectorAll('.gu-foto-remove-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      if (!confirm(t('fotoRemoveConfirm'))) return;
      apiPost('api/gebruikers.php', { actie: 'foto_verwijderen', id: this.getAttribute('data-id') }, function () {
        showGebruikers();
      }, function (err) {
        alert(err.error || t('somethingWrong'));
      });
    });
  });
}

// -----------------------------------------------------------------
// Groepen : het permissiesysteem
// bovenop rol/is_beheerder -- een groep bepaalt welke schermen zichtbaar/
// toegankelijk zijn en of leden mogen schrijven, zie includes/groepen.php
// en includes/schermen.php voor het volledige ontwerp. Alleen beheerder
// ziet dit scherm (api/groepen.php is beheerder-only), maar er is geen
// aparte frontend-check nodig -- de menu-knop zelf is al verborgen via
// heeftScherm('groepen') in showHome(), en 'groepen' is beheerderOnly in
// SCHERMEN dus heeftScherm() geeft daar alleen true voor is_beheerder.
// -----------------------------------------------------------------
function showGroepen() {
  setRoute('groepen');
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  fetch('api/groepen.php', { credentials: 'same-origin' })
    .then(function (r) { return r.json(); })
    .then(renderGroepenOverzicht);
}

function renderGroepenOverzicht(data) {
  let html = '<h2>' + t('groepenTitle') + '</h2>';
  html += '<p class="form-hint">' + t('groepenHint') + '</p>';

  if (!Array.isArray(data) || data.length === 0) {
    html += '<p class="empty">' + t('groepenEmpty') + '</p>';
  } else {
    html += '<table><tr><th>' + t('groepNaam') + '</th><th>' + t('groepMagSchrijven') + '</th>'
      + '<th>' + t('groepAantalLeden') + '</th><th>' + t('groepAantalSchermen') + '</th><th></th></tr>';
    data.forEach(function (g) {
      html += '<tr>'
        + '<td><a class="groep-link" data-groep-id="' + g.id + '">' + escapeHtml(g.naam) + '</a></td>'
        + '<td>' + (g.magSchrijven ? t('yesLabel') : t('noLabel')) + '</td>'
        + '<td>' + g.aantalLeden + '</td>'
        + '<td>' + g.aantalSchermen + '</td>'
        + '<td><button class="action-btn groep-link" data-groep-id="' + g.id + '">' + t('editLabel') + '</button></td>'
        + '</tr>';
    });
    html += '</table>';
  }

  html += '<div class="edit-actions"><button class="edit-save" id="groepNieuwBtn">' + t('groepNieuw') + '</button></div>';

  document.getElementById('content').innerHTML = html;
  wire('backBtn', goBack);
  document.querySelectorAll('.groep-link').forEach(function (el) {
    el.addEventListener('click', function () { showGroepDetail(this.getAttribute('data-groep-id')); });
  });
  document.getElementById('groepNieuwBtn').addEventListener('click', function () {
    fetch('api/groepen.php?nieuw=1', { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(renderGroepEdit);
  });
}

function showGroepDetail(id) {
  setRoute('groep-detail', id);
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  fetch('api/groepen.php?id=' + encodeURIComponent(id), { credentials: 'same-origin' })
    .then(function (r) { return r.json(); })
    .then(renderGroepEdit);
}

// Gedeeld tussen "nieuwe groep aanmaken" (data.id === null, van
// getGroepTemplate()) en "bestaande groep bewerken" (van
// getGroepDetail()) -- zelfde formulier, alleen de opslaan-actie en of er
// een ledenlijst/verwijder-knop bij staat verschillen.
function renderGroepEdit(data) {
  if (data.error) {
    document.getElementById('content').innerHTML = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('errorLabel') + ': ' + data.error + '</h2>';
    wire('backBtn', goBack);
    return;
  }

  const isNieuw = !data.id;
  let html = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + (isNieuw ? t('groepNieuw') : escapeHtml(data.naam)) + '</h2>';
  html += '<div id="formError" class="login-error" style="display:none;"></div>';

  html += '<div class="form-group"><label>' + t('groepNaam') + '</label><input type="text" id="groepNaamInput" value="' + escapeAttr(data.naam || '') + '"></div>';
  html += '<div class="form-group"><label><input type="checkbox" id="groepMagSchrijvenInput"' + (data.magSchrijven ? ' checked' : '') + '> ' + t('groepMagSchrijven') + '</label></div>';

  // Schermmatrix, gegroepeerd per sectie (formulieren/dashboards/beheer --
  // zie includes/schermen.php::SCHERMEN) zodat een lange platte lijst van
  // 32 checkboxes niet één ondoorzichtig blok wordt.
  html += '<div class="section-title">' + t('groepSchermenTitel') + '</div>';
  const secties = data.schermenPerSectie || {};
  const sectieLabels = { formulieren: t('groepSectieFormulieren'), dashboards: t('groepSectieDashboards'), beheer: t('groepSectieBeheer') };
  const aangevinkt = Array.isArray(data.schermen) ? data.schermen : [];
  Object.keys(secties).forEach(function (sectie) {
    html += '<div class="form-group"><strong>' + (sectieLabels[sectie] || sectie) + '</strong><br>';
    secties[sectie].forEach(function (s) {
      const checked = aangevinkt.indexOf(s.key) !== -1 ? ' checked' : '';
      html += '<label class="gu-groep-optie"><input type="checkbox" class="groep-scherm-check" value="' + escapeAttr(s.key) + '"' + checked + '> ' + t(s.labelKey) + '</label>';
    });
    html += '</div>';
  });

  // Welk scherm
  // leden van deze groep direct na inloggen zien i.p.v. altijd Home (zie
  // gebruikerLandingScherm() in includes/groepen.php). Opties = de
  // schermen die deze groep op dit moment aangevinkt heeft -- de server
  // valideert dit sowieso opnieuw bij opslaan (valideerLandingScherm()),
  // dus geen aparte live-sync met de checkboxes hierboven nodig: een
  // inmiddels ontbrekende keuze valt vanzelf terug op "Home (menu)".
  html += '<div class="section-title">' + t('groepLandingSchermTitel') + '</div>';
  html += '<p class="form-hint">' + t('groepLandingSchermHint') + '</p>';
  const alleSchermenFlat = [];
  Object.keys(secties).forEach(function (sectie) {
    secties[sectie].forEach(function (s) { alleSchermenFlat.push(s); });
  });
  html += '<div class="form-group"><select id="groepLandingSchermInput"><option value="">' + t('groepLandingSchermHome') + '</option>';
  alleSchermenFlat.filter(function (s) { return aangevinkt.indexOf(s.key) !== -1; }).forEach(function (s) {
    const selected = data.landingScherm === s.key ? ' selected' : '';
    html += '<option value="' + escapeAttr(s.key) + '"' + selected + '>' + t(s.labelKey) + '</option>';
  });
  html += '</select></div>';

  if (!isNieuw && Array.isArray(data.leden) && data.leden.length > 0) {
    html += '<div class="section-title">' + t('groepLeden') + '</div>';
    html += '<p>' + data.leden.map(function (l) { return escapeHtml(l.naam); }).join(', ') + '</p>';
  }

  html += '<div class="edit-actions">'
    + '<button class="edit-save" id="groepOpslaanBtn">' + t('save') + '</button>'
    + (isNieuw ? '' : ' <button class="edit-delete" id="groepVerwijderenBtn">' + t('deleteLabel') + '</button>')
    + '</div>';

  document.getElementById('content').innerHTML = html;
  wire('backBtn', goBack);

  document.getElementById('groepOpslaanBtn').addEventListener('click', function () {
    const btn = this;
    const errorEl = document.getElementById('formError');
    errorEl.style.display = 'none';
    btn.disabled = true;

    const gekozenSchermen = Array.prototype.slice.call(
      document.querySelectorAll('.groep-scherm-check:checked')
    ).map(function (el) { return el.value; });

    apiPost('api/groepen.php', {
      actie: isNieuw ? 'aanmaken' : 'bewerken',
      id: data.id,
      naam: document.getElementById('groepNaamInput').value,
      mag_schrijven: document.getElementById('groepMagSchrijvenInput').checked,
      schermen: gekozenSchermen,
      landing_scherm: document.getElementById('groepLandingSchermInput').value,
    }, function () {
      showGroepen();
    }, function (err) {
      btn.disabled = false;
      errorEl.textContent = err.error || t('somethingWrong');
      errorEl.style.display = 'block';
    });
  });

  const verwijderBtn = document.getElementById('groepVerwijderenBtn');
  if (verwijderBtn) {
    verwijderBtn.addEventListener('click', function () {
      if (!confirm(t('groepVerwijderenConfirm'))) return;
      apiPost('api/groepen.php', { actie: 'verwijderen', id: data.id }, function () {
        showGroepen();
      }, function (err) {
        alert(err.error || t('somethingWrong'));
      });
    });
  }
}

// -----------------------------------------------------------------
// Producenten: contactgegevens (website, algemeen e-mail/telefoon,
// Contactpersonen) per leverancier/fabrikant. Iedereen
// die ingelogd is mag bekijken; alleen beheerder mag toevoegen/bewerken/
// verwijderen (api/producenten.php). artikelen.producent zelf blijft
// vrije tekst -- deze tabel wordt puur op naam gekoppeld, zie
// includes/producenten.php voor de volledige toelichting.
// -----------------------------------------------------------------
function showProducenten() {
  setRoute('producenten');
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  StocuroRun.withSuccessHandler(renderProducenten).getProducenten();
}

function renderProducenten(data) {
  if (data.error) {
    document.getElementById('content').innerHTML = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('errorLabel') + ': ' + data.error + '</h2>';
    wire('backBtn', goBack);
    return;
  }

  const isBeheerder = window.CURRENT_USER && !!window.CURRENT_USER.is_beheerder;

  let html = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('producenten') + '</h2>';
  html += '<p class="form-hint">' + t('prHint') + '</p>';
  html += '<div id="formError" class="login-error" style="display:none;"></div>';

  if (data.length === 0) {
    html += '<p class="empty">' + t('prEmpty') + '</p>';
  } else {
    html += '<table><tr><th>' + t('colName') + '</th><th>' + t('colWebsite') + '</th><th>' + t('colEmail') + '</th><th>' + t('colPhone') + '</th><th>' + t('colContacts') + '</th><th>' + t('colLinkedProducts') + '</th></tr>';
    data.forEach(function (p) {
      html += '<tr><td><a class="producent-link" data-producent-id="' + p.id + '">' + escapeHtml(p.naam) + '</a></td>'
        + '<td>' + (p.website ? '<a href="' + escapeAttr(p.website) + '" target="_blank" rel="noopener">' + escapeHtml(p.website) + '</a>' : '-') + '</td>'
        + '<td>' + escapeHtml(p.email || '-') + '</td><td>' + escapeHtml(p.telefoon || '-') + '</td>'
        + '<td>' + p.aantalContacten + '</td><td>' + p.aantalArtikelen + '</td></tr>';
    });
    html += '</table>';
  }

  if (isBeheerder) {
    html += '<div class="section-title">' + t('prNewManufacturer') + '</div>';
    html += '<div class="form-group"><label>' + t('colName') + '</label><input type="text" id="prNaam"></div>';
    html += '<div class="form-group"><label>' + t('colWebsite') + '</label><input type="text" id="prWebsite" placeholder="https://..."></div>';
    html += '<div class="form-group"><label>' + t('colEmail') + '</label><input type="email" id="prEmail"></div>';
    html += '<div class="form-group"><label>' + t('colPhone') + '</label><input type="text" id="prTelefoon"></div>';
    html += '<div class="form-group"><label>' + t('colNote') + '</label><textarea id="prOpmerking" rows="2"></textarea></div>';
    html += '<div class="edit-actions"><button class="edit-save" id="prToevoegen">' + t('addLabel') + '</button></div>';
  }

  document.getElementById('content').innerHTML = html;
  wire('backBtn', goBack);

  document.querySelectorAll('.producent-link').forEach(function (el) {
    el.addEventListener('click', function () { showProducentDetail(this.getAttribute('data-producent-id')); });
  });

  const toevoegenBtn = document.getElementById('prToevoegen');
  if (toevoegenBtn) {
    toevoegenBtn.addEventListener('click', function () {
      const errorEl = document.getElementById('formError');
      errorEl.style.display = 'none';
      const naam = document.getElementById('prNaam').value.trim();
      if (!naam) return;
      apiPost('api/producenten.php', {
        actie: 'toevoegen',
        naam: naam,
        website: document.getElementById('prWebsite').value,
        email: document.getElementById('prEmail').value,
        telefoon: document.getElementById('prTelefoon').value,
        opmerking: document.getElementById('prOpmerking').value,
      }, showProducenten, function (err) {
        errorEl.textContent = err.error || t('somethingWrong');
        errorEl.style.display = 'block';
      });
    });
  }
}

// =================================================================
// NIEUWS / CONTACTPERSONEN: waren met "Het Team" samen één dashboard -- Het
// Team is verhuisd naar het Team & Prestaties-dashboard (zie
// showTeamOverzicht() hierboven, TEAM_TABS). Nieuws en Contactpersonen
// blijven losse schermen, elk met een eigen scherm-recht. Zie
// includes/nieuws_dashboard.php voor de volledige toelichting per deel.
// =================================================================
function showNieuwsDashboard() {
  setRoute('nieuws');
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  StocuroRun.withSuccessHandler(renderNieuwsDashboard).getNieuwsDashboard();
}

// Kleine herbruikbare "persoonskaart" (foto/placeholder + naam) voor het
// Team- (showTeamOverzicht hierboven) en Contactpersonen-scherm
// hieronder -- groter dan de avatarHtml()-duimnagel elders (Gebruikers/
// Producenten-tabellen), want hier is de foto zelf het punt van dit
// dashboard i.p.v. een klein identificatie-icoontje in een tabelrij.
function personCardHtml(foto, naam, subtekst) {
  const fotoHtml = foto
    ? '<img src="' + escapeAttr(foto) + '" class="person-card-photo" alt="">'
    : '<span class="person-card-placeholder">' + escapeHtml((naam || '?').charAt(0).toUpperCase()) + '</span>';
  return '<div class="person-card">' + fotoHtml
    + '<div class="person-card-naam">' + escapeHtml(naam) + '</div>'
    + (subtekst ? '<div class="person-card-sub">' + escapeHtml(subtekst) + '</div>' : '')
    + '</div>';
}

function renderNieuwsDashboard(data) {
  if (data.error) {
    document.getElementById('content').innerHTML = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('errorLabel') + ': ' + data.error + '</h2>';
    wire('backBtn', goBack);
    return;
  }

  let html = '<h2>' + t('newsTitle') + '</h2>';

  html += '<div class="section-subtitle">' + t('newsNewestProducts') + '</div>';
  if (data.nieuwsteProducten.length === 0) {
    html += '<p class="empty">' + t('newsNoProducts') + '</p>';
  } else {
    html += '<table class="naam-boven"><tr><th>' + t('colProduct') + '</th><th>' + t('colCategory') + '</th><th>' + t('colManufacturer') + '</th></tr>';
    data.nieuwsteProducten.forEach(function (item) {
      html += '<tr><td><a class="product-link" data-ean="' + item.ean + '">' + escapeHtml(item.naam) + '</a></td><td>' + escapeHtml(item.categorie || '-') + '</td><td>' + escapeHtml(item.producent || '-') + '</td></tr>';
    });
    html += '</table>';
  }

  html += '<div class="section-subtitle" style="margin-top:1rem;">' + t('newsUnavailableReplaced') + '</div>';
  if (data.vervangers.length === 0) {
    html += '<p class="empty">' + t('newsNoReplacements') + '</p>';
  } else {
    html += '<table class="naam-boven"><tr><th>' + t('colProduct') + '</th><th>' + t('newsReplacedBy') + '</th></tr>';
    data.vervangers.forEach(function (item) {
      html += '<tr><td><a class="product-link" data-ean="' + item.ean + '">' + escapeHtml(item.naam) + '</a></td>'
        + '<td><a class="product-link" data-ean="' + item.vervangerEan + '">' + escapeHtml(item.vervangerNaam) + '</a></td></tr>';
    });
    html += '</table>';
  }

  document.getElementById('content').innerHTML = html;
  wire('backBtn', goBack);
  document.querySelectorAll('.product-link').forEach(function (el) {
    el.addEventListener('click', function () { showProductDetail(this.getAttribute('data-ean')); });
  });
}

function showContactpersonen() {
  setRoute('contactpersonen');
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  StocuroRun.withSuccessHandler(renderContactpersonen).getContactpersonenOverzicht();
}

function renderContactpersonen(data) {
  if (data.error) {
    document.getElementById('content').innerHTML = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('errorLabel') + ': ' + data.error + '</h2>';
    wire('backBtn', goBack);
    return;
  }

  let html = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('newsContactsTitle') + '</h2>';

  if (data.length === 0) {
    html += '<p class="empty">' + t('newsNoContacts') + '</p>';
  } else {
    data.forEach(function (groep) {
      html += '<div class="section-subtitle"><a class="producent-link" data-producent-id="' + escapeAttr(groep.producentId) + '">' + escapeHtml(groep.producent) + '</a></div>';
      html += '<div class="people-grid">';
      groep.contacten.forEach(function (c) { html += personCardHtml(c.foto, c.naam, c.functie); });
      html += '</div>';
    });
  }

  document.getElementById('content').innerHTML = html;
  wire('backBtn', goBack);
  document.querySelectorAll('.producent-link').forEach(function (el) {
    el.addEventListener('click', function () { showProducentDetail(this.getAttribute('data-producent-id')); });
  });
}

// =================================================================
// CONTACTEN: Producenten (bedrijven) en Contactpersonen (mensen,
// cross-bedrijf) waren twee losse
// menu-ingangen op dezelfde onderliggende data (contactpersonen horen al
// bij een producent) -- nu één pagina met een weergave-schakelaar i.p.v.
// twee aparte dashboards. Beide bestaande endpoints blijven ongewijzigd,
// dit hergebruikt gewoon de al bestaande tabel-/kaartweergave, alleen
// samen op één scherm.
// =================================================================
let contactenWeergave = 'personen';

function showContacten() {
  setRoute('contacten');
  contactenWeergave = 'personen';
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  StocuroRun.withSuccessHandler(function (producenten) {
    StocuroRun.withSuccessHandler(function (contactpersonen) {
      renderContacten(producenten, contactpersonen);
    }).getContactpersonenOverzicht();
  }).getProducenten();
}

function contactenBedrijvenHtml(data) {
  const isBeheerder = window.CURRENT_USER && !!window.CURRENT_USER.is_beheerder;
  let html = '';
  if (data.length === 0) {
    html += '<p class="empty">' + t('prEmpty') + '</p>';
  } else {
    html += '<table><tr><th>' + t('colName') + '</th><th>' + t('colWebsite') + '</th><th>' + t('colEmail') + '</th><th>' + t('colPhone') + '</th><th>' + t('colContacts') + '</th><th>' + t('colLinkedProducts') + '</th></tr>';
    data.forEach(function (p) {
      html += '<tr><td><a class="producent-link" data-producent-id="' + p.id + '">' + escapeHtml(p.naam) + '</a></td>'
        + '<td>' + (p.website ? '<a href="' + escapeAttr(p.website) + '" target="_blank" rel="noopener">' + escapeHtml(p.website) + '</a>' : '-') + '</td>'
        + '<td>' + escapeHtml(p.email || '-') + '</td><td>' + escapeHtml(p.telefoon || '-') + '</td>'
        + '<td>' + p.aantalContacten + '</td><td>' + p.aantalArtikelen + '</td></tr>';
    });
    html += '</table>';
  }
  if (isBeheerder) {
    html += '<div class="section-title">' + t('prNewManufacturer') + '</div>';
    html += '<div id="formError" class="login-error" style="display:none;"></div>';
    html += '<div class="form-group"><label>' + t('colName') + '</label><input type="text" id="prNaam"></div>';
    html += '<div class="form-group"><label>' + t('colWebsite') + '</label><input type="text" id="prWebsite" placeholder="https://..."></div>';
    html += '<div class="form-group"><label>' + t('colEmail') + '</label><input type="email" id="prEmail"></div>';
    html += '<div class="form-group"><label>' + t('colPhone') + '</label><input type="text" id="prTelefoon"></div>';
    html += '<div class="form-group"><label>' + t('colNote') + '</label><textarea id="prOpmerking" rows="2"></textarea></div>';
    html += '<div class="edit-actions"><button class="edit-save" id="prToevoegen">' + t('addLabel') + '</button></div>';
  }
  return html;
}

// Contactpersonen
// direct klikbaar maken voor hun gegevens, i.p.v. eerst te moeten
// doorklikken naar de producent-detailpagina. Telefoon/email zijn meteen
// tel:/mailto:-links.
//
// Bugfix: "Contacten pagina naast de foto ook de
// contact gegevens direct in beeld" -- de contactgegevens stonden
// hierboven verborgen achter een klik-om-uit-te-klappen kaartje (bewust
// zo gebouwd, maar bleek in de praktijk een extra stap
// te veel: laboranten willen bij een leverancier bellen/mailen zonder
// eerst elk kaartje open te hoeven klikken). Nu staan telefoon/email/
// opmerking gewoon altijd zichtbaar naast de foto, geen los klikstaatje
// (contactenOpenIndex/ctDetail-toggle) meer nodig.
function contactPersonCardHtml(c, idx) {
  const fotoHtml = c.foto
    ? '<img src="' + escapeAttr(c.foto) + '" class="person-card-photo" alt="">'
    : '<span class="person-card-placeholder">' + escapeHtml((c.naam || '?').charAt(0).toUpperCase()) + '</span>';
  let html = '<div class="person-card-wrap">';
  html += '<div class="person-card">' + fotoHtml
    + '<div class="person-card-naam">' + escapeHtml(c.naam) + '</div>'
    + (c.functie ? '<div class="person-card-sub">' + escapeHtml(c.functie) + '</div>' : '')
    + '</div>';
  html += '<div class="person-card-detail" id="ctDetail' + idx + '">'
    + (c.telefoon ? '<div>📞 <a href="tel:' + escapeAttr(c.telefoon) + '">' + escapeHtml(c.telefoon) + '</a></div>' : '')
    + (c.email ? '<div>✉️ <a href="mailto:' + escapeAttr(c.email) + '">' + escapeHtml(c.email) + '</a></div>' : '')
    + (c.opmerking ? '<div class="form-hint">' + escapeHtml(c.opmerking) + '</div>' : '')
    + (!c.telefoon && !c.email && !c.opmerking ? '<p class="empty">' + t('ctNoDetails') + '</p>' : '')
    + '</div>';
  html += '</div>';
  return html;
}

function contactenPersonenHtml(data) {
  if (data.length === 0) return '<p class="empty">' + t('newsNoContacts') + '</p>';
  let html = '';
  let idx = 0;
  data.forEach(function (groep) {
    html += '<div class="section-subtitle"><a class="producent-link" data-producent-id="' + escapeAttr(groep.producentId) + '">' + escapeHtml(groep.producent) + '</a></div>';
    html += '<div class="people-grid">';
    groep.contacten.forEach(function (c) { html += contactPersonCardHtml(c, idx++); });
    html += '</div>';
  });
  return html;
}

// Geen klik-om-uit-te-klappen meer nodig (zie toelichting hierboven) --
// deze functie blijft bestaan als no-op, want renderContacten() roept 'm
// nog aan; simpeler dan ook die aanroep te verwijderen voor iets dat
// toch niets meer hoeft te doen.
function wireContactenPersonenKaarten() {}

function renderContacten(producenten, contactpersonen) {
  const fout = (producenten && producenten.error) || (contactpersonen && contactpersonen.error);
  if (fout) {
    document.getElementById('content').innerHTML = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('errorLabel') + ': ' + fout + '</h2>';
    wire('backBtn', goBack);
    return;
  }

  let html = '<h2>' + t('ctTitle') + '</h2>';
  html += '<p class="form-hint">' + t('ctHint') + '</p>';
  html += '<div class="vt-filters">'
    + '<button class="filter-btn ct-weergave-btn' + (contactenWeergave === 'personen' ? ' active' : '') + '" data-weergave="personen">' + t('ctViewPersonen') + '</button>'
    + '<button class="filter-btn ct-weergave-btn' + (contactenWeergave === 'bedrijven' ? ' active' : '') + '" data-weergave="bedrijven">' + t('ctViewBedrijven') + '</button>'
    + '</div>';
  html += '<div id="ctPersonen"' + (contactenWeergave === 'personen' ? '' : ' style="display:none;"') + '>' + contactenPersonenHtml(contactpersonen) + '</div>';
  html += '<div id="ctBedrijven"' + (contactenWeergave === 'bedrijven' ? '' : ' style="display:none;"') + '>' + contactenBedrijvenHtml(producenten) + '</div>';

  document.getElementById('content').innerHTML = html;
  wire('backBtn', goBack);

  document.querySelectorAll('.ct-weergave-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      contactenWeergave = this.getAttribute('data-weergave');
      document.getElementById('ctPersonen').style.display = contactenWeergave === 'personen' ? '' : 'none';
      document.getElementById('ctBedrijven').style.display = contactenWeergave === 'bedrijven' ? '' : 'none';
      document.querySelectorAll('.ct-weergave-btn').forEach(function (b) { b.classList.toggle('active', b.getAttribute('data-weergave') === contactenWeergave); });
    });
  });

  document.querySelectorAll('.producent-link').forEach(function (el) {
    el.addEventListener('click', function () { showProducentDetail(this.getAttribute('data-producent-id')); });
  });
  wireContactenPersonenKaarten();

  const toevoegenBtn = document.getElementById('prToevoegen');
  if (toevoegenBtn) {
    toevoegenBtn.addEventListener('click', function () {
      const errorEl = document.getElementById('formError');
      errorEl.style.display = 'none';
      const naam = document.getElementById('prNaam').value.trim();
      if (!naam) return;
      apiPost('api/producenten.php', {
        actie: 'toevoegen',
        naam: naam,
        website: document.getElementById('prWebsite').value,
        email: document.getElementById('prEmail').value,
        telefoon: document.getElementById('prTelefoon').value,
        opmerking: document.getElementById('prOpmerking').value,
      }, showContacten, function (err) {
        errorEl.textContent = err.error || t('somethingWrong');
        errorEl.style.display = 'block';
      });
    });
  }
}

// =================================================================
// Verzamelpagina per merk/productlijn (v1.1.9): alles rond bijv. de Supera
// stents of de Armada ballonnen bij elkaar. Zie includes/productlijn.php.
// =================================================================
function merkLinkHtml(merk) {
  return '<a class="merk-link" data-merk="' + escapeAttr(merk) + '">🏷️ ' + escapeHtml(merk) + '</a>';
}
// Merk-links werken overal (productoverzicht, productpagina, ...).
document.addEventListener('click', function (e) {
  const a = e.target.closest ? e.target.closest('.merk-link') : null;
  if (!a) return;
  e.preventDefault();
  showProductlijn(a.getAttribute('data-merk'));
});

function showProductlijn(merk) {
  setRoute('productlijn', merk);
  currentPage = 'productlijn';
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  fetch('api/productlijn.php?merk=' + encodeURIComponent(merk), { credentials: 'same-origin' })
    .then(function (r) { return r.json(); })
    .then(renderProductlijn)
    .catch(function () { document.getElementById('content').innerHTML = '<p class="empty">' + t('hwLoadError') + '</p>'; });
}

function plGetal(n) { return Number(n || 0).toLocaleString('nl-NL'); }
function plEuro(n) { return '€' + Number(n || 0).toLocaleString('nl-NL', { maximumFractionDigits: 0 }); }
function plMaat(v) { return String(v).replace('.', ','); }

function renderProductlijn(d) {
  const content = document.getElementById('content');
  if (!d || d.error) {
    content.innerHTML = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><p class="empty">' + escapeHtml((d && d.error) || t('somethingWrong')) + '</p>';
    wire('backBtn', goBack);
    return;
  }
  const k = d.kpi;
  let html = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button>';
  html += '<div class="pl-kop"><div class="pl-kop-icoon">🏷️</div><div><h2 style="margin:0">' + escapeHtml(d.merk) + '</h2><div class="pl-kop-sub">'
    + d.producenten.map(function (p) { return p.id ? '<a class="producent-link" data-producent-id="' + p.id + '">' + escapeHtml(p.naam) + '</a>' : escapeHtml(p.naam); }).join(', ')
    + (d.categorieen.length ? ' · ' + escapeHtml(d.categorieen.join(', ')) : '') + ' · ' + escapeHtml(tf('plAantalProducten', { n: k.producten })) + '</div></div></div>';
  // Snelle navigatie naar de onderdelen.
  const delen = [['plMaten', t('plMaten'), !!d.maattabel], ['plProducten', t('plProducten'), true], ['plVoorraad', t('plVoorraad'), true],
    ['plVerbruik', t('plVerbruik'), true], ['plLoten', t('plLoten'), true], ['plBestellingen', t('plBestellingen'), true], ['plHistorie', t('plHistorie'), true]];
  html += '<div class="rt-filters pl-nav">' + delen.filter(function (x) { return x[2]; }).map(function (x) { return '<button type="button" class="filter-btn pl-nav-btn" data-doel="' + x[0] + '">' + escapeHtml(x[1]) + '</button>'; }).join('') + '</div>';
  // Kerncijfers.
  html += '<div class="bv-kpis pl-kpis">'
    + tkKpi(plGetal(k.stuks), tf('plKpiVoorraad', { waarde: plEuro(k.waarde) }), 'plVoorraad', '')
    + tkKpi(plGetal(k.verbruik12m), tf('plKpiVerbruik', { waarde: plEuro(k.verbruikWaarde12m) }), 'plVerbruik', '')
    + tkKpi(plGetal(k.inBestelling), t('plKpiBesteld'), 'plBestellingen', k.inBestelling ? 'let' : '')
    + tkKpi(plGetal(k.tekort), t('plKpiTekort'), 'plProducten', k.tekort ? 'let' : 'goed')
    + tkKpi(plGetal(k.vervaltBinnen90), t('plKpiVervalt'), 'plLoten', k.vervaltBinnen90 ? 'let' : 'goed')
    + tkKpi(plGetal(k.verlopen), t('plKpiVerlopen'), 'plLoten', k.verlopen ? 'kritiek' : 'goed')
    + '</div>';

  // Maattabel.
  if (d.maattabel) {
    const m = d.maattabel;
    let tabel = '<div class="pl-matrix-wrap"><table class="pl-matrix"><tr><th class="pl-hoek">' + escapeHtml(m.rijLabel) + ' ↓ / ' + escapeHtml(m.kolomLabel) + ' →</th>'
      + m.kolommen.map(function (c) { return '<th>' + plMaat(c) + ' ' + escapeHtml(m.kolomEenheid) + '</th>'; }).join('') + '</tr>';
    m.rijen.forEach(function (r) {
      tabel += '<tr><th>' + plMaat(r) + ' ' + escapeHtml(m.rijEenheid) + '</th>';
      m.kolommen.forEach(function (c) {
        const cel = m.cellen[String(r) + 'x' + String(c)];
        if (!cel) { tabel += '<td class="pl-cel leeg">·</td>'; return; }
        tabel += '<td class="pl-cel">' + cel.map(function (p) {
          const kl = p.status === 'LEEG' ? 'nul' : (p.status === 'LAAG' ? 'laag' : (p.totaal > 0 ? 'ok' : 'nul'));
          return '<a class="pl-maat ' + kl + '" data-ean="' + escapeAttr(p.ean) + '" title="' + escapeAttr(p.naam) + '">' + p.totaal + (cel.length > 1 && p.schacht ? '<span>' + plMaat(p.schacht) + ' cm</span>' : '') + '</a>';
        }).join('') + '</td>';
      });
      tabel += '</tr>';
    });
    tabel += '</table></div><div class="pl-legenda"><span class="pl-maat ok">n</span> ' + t('plLegOk') + ' <span class="pl-maat laag">n</span> ' + t('plLegLaag') + ' <span class="pl-maat nul">0</span> ' + t('plLegLeeg') + ' <span class="pl-cel-leeg">·</span> ' + t('plLegNiet') + '</div>'
      + (m.buiten ? '<p class="form-hint">' + escapeHtml(tf('plBuitenTabel', { n: m.buiten })) + '</p>' : '');
    html += tkKaart('plMaten', '📐', t('plMatenTitel'), null, t('plMatenHint'), tabel);
  }

  // Producten.
  const prodRijen = d.producten.map(function (p) {
    const plekken = p.locaties.map(function (l) {
      return '<span class="lot-plek' + (l.status === 'LEEG' ? ' nood' : '') + '">' + escapeHtml(l.locatie) + (l.kast ? ' › ' + escapeHtml(l.kast) : '') + ' <b>' + l.huidig + (l.max ? '/' + l.max : '') + '</b></span>';
    }).join(' ');
    const sub = '<div class="bv-item-sub">' + (p.artikelref ? '<code class="bs-artikelnr">' + escapeHtml(p.artikelref) + '</code> ' : '') + besteltypeBadgeHtml(p.besteltype)
      + (p.verbruik12m ? ' · ' + escapeHtml(tf('plVerbruiktN', { n: p.verbruik12m })) : '') + (p.inBestelling ? ' · ' + escapeHtml(tf('plBesteldN', { n: p.inBestelling })) : '') + '</div>'
      + (plekken ? '<div class="bv-route" style="margin-top:4px">' + plekken + '</div>' : '');
    return tkRij(p.ean, p.naam, sub, '<strong class="tk-aantal' + (p.voorraadStatus === 'LEEG' ? ' kritiek' : '') + '">' + p.totaal + '</strong>' + (p.voorraadStatus !== 'OK' ? '<div>' + statusBadgeHtml(p.voorraadStatus) + '</div>' : ''));
  });
  html += tkKaart('plProducten', '📦', t('plProducten'), d.producten.length, '', tkLijst(prodRijen, 100000, 'plProductLijst'));

  // Voorraad per locatie en kast.
  let vInhoud = !d.perLocatie.length ? tkLeeg(t('plGeenVoorraad')) : '<div class="pl-locaties">' + d.perLocatie.map(function (l) {
    return '<div class="pl-locatie"><div class="pl-locatie-kop"><span>📍 ' + escapeHtml(l.locatie) + '</span><b>' + plGetal(l.huidig) + '</b></div>'
      + l.kasten.map(function (kk) { return '<div class="pl-kast' + (kk.nood ? ' nood' : '') + '"><span>' + escapeHtml(kk.kast || t('tlZonderKast')) + (kk.nood ? ' 🚨' : '') + '</span><span class="muted">' + escapeHtml(tf('plKastProducten', { n: kk.producten })) + '</span><b>' + kk.huidig + '</b></div>'; }).join('')
      + '</div>';
  }).join('') + '</div>';
  html += tkKaart('plVoorraad', '🗄️', t('plVoorraadTitel'), null, '', vInhoud);

  // Verbruik per maand.
  const maxM = Math.max.apply(null, d.verbruikPerMaand.map(function (m) { return m.aantal; }).concat([1]));
  let vb = '<div class="pl-staven">' + d.verbruikPerMaand.map(function (m) {
    const h = Math.round(m.aantal / maxM * 100);
    return '<div class="pl-staaf" title="' + escapeAttr(trendMaandLabel(m.maand) + ': ' + m.aantal) + '"><div class="pl-staaf-vak"><div class="pl-staaf-vul" style="height:' + (m.aantal ? Math.max(4, h) : 0) + '%"></div></div><div class="pl-staaf-getal">' + (m.aantal || '') + '</div><div class="pl-staaf-maand">' + escapeHtml(trendMaandLabel(m.maand).split(' ')[0]) + '</div></div>';
  }).join('') + '</div>';
  const top = d.producten.filter(function (p) { return p.verbruik12m > 0; }).sort(function (a, b) { return b.verbruik12m - a.verbruik12m; }).slice(0, 5);
  if (top.length) vb += '<div class="pl-top"><div class="pl-top-kop">' + t('plTopVerbruik') + '</div>' + top.map(function (p) { return '<div class="pl-top-rij"><a class="product-link" data-ean="' + escapeAttr(p.ean) + '">' + escapeHtml(p.naam) + '</a><b>' + p.verbruik12m + '</b></div>'; }).join('') + '</div>';
  else vb += '<p class="form-hint">' + t('plGeenVerbruik') + '</p>';
  html += tkKaart('plVerbruik', '📈', t('plVerbruikTitel'), null, '', vb);

  // Loten.
  const lotRijen = d.loten.map(function (l) {
    const dagen = l.dagen === null || l.dagen === undefined ? '' : (l.dagen < 0 ? '<span class="tk-dagen kort">' + escapeHtml(t('plVerlopen')) + '</span>' : (l.dagen <= 90 ? '<span class="tk-dagen' + (l.dagen <= 30 ? ' kort' : '') + '">' + escapeHtml(tf('hmNogDagen', { n: l.dagen })) + '</span>' : ''));
    const waar = (l.kasten.length ? l.kasten : [{ kast: '', aantal: l.huidig, nood: false }]).map(function (kk) { return '<span class="lot-plek' + (kk.nood ? ' nood' : '') + '">' + escapeHtml(l.locatie) + (kk.kast ? ' › ' + escapeHtml(kk.kast) : '') + (kk.nood ? ' 🚨' : '') + ' <b>×' + kk.aantal + '</b></span>'; }).join(' ');
    return tkRij(l.ean, l.naam, '<div class="bv-item-sub">' + escapeHtml(t('colLot') + ' ' + (l.lot || '-') + ' · ' + (l.vervaldatum || '-')) + '</div><div class="bv-route" style="margin-top:4px">' + waar + '</div>', dagen + '<div class="bv-item-sub">' + l.huidig + '×</div>', l.dagen !== null && l.dagen < 0 ? 'waarschuwing' : '');
  });
  html += tkKaart('plLoten', '🧾', t('plLotenTitel'), d.loten.length, t('plLotenHint'), lotRijen.length ? tkLijst(lotRijen, 12, 'plLotLijst') : tkLeeg(t('plGeenLoten')));

  // Bestellingen.
  const bRijen = d.bestellingen.map(function (b) {
    return tkRij(b.ean, b.naam, '<div class="bv-item-sub">' + escapeHtml(String(b.tijdstempel).substring(0, 10).split('-').reverse().join('-') + (b.besteller ? ' · ' + b.besteller : '')) + ' · ' + escapeHtml(tf('plBesteldOntvangen', { besteld: b.hoeveelheid_besteld, ontvangen: b.hoeveelheid_ontvangen })) + '</div>', statusBadgeHtml(b.status));
  });
  html += tkKaart('plBestellingen', '🛒', t('plBestellingenTitel'), d.bestellingen.length, '', bRijen.length ? tkLijst(bRijen, 8, 'plBestelLijst') : tkLeeg(t('plGeenBestellingen')));

  // Historie (laatste boekingen).
  // Gelijke boekingen (zelfde minuut, soort, product, plek en persoon) samen op één regel.
  const hist = [], histIdx = {};
  d.transacties.forEach(function (r) {
    const sleutel = [String(r.tijdstempel).substring(0, 16), r.transactietype, r.ean, r.locatie, r.kast, r.aangemaakt_door].join('|');
    if (histIdx[sleutel] !== undefined) { hist[histIdx[sleutel]].hoeveelheid = Number(hist[histIdx[sleutel]].hoeveelheid) + Number(r.hoeveelheid); return; }
    histIdx[sleutel] = hist.length;
    hist.push(Object.assign({}, r));
  });
  const hRijen = hist.map(function (r) {
    const soort = rtSoort(r.transactietype);
    return '<div class="pl-hist-rij"><span class="pl-hist-tijd">' + escapeHtml(String(r.tijdstempel).substring(5, 16).replace(/^(\d\d)-(\d\d)/, '$2-$1')) + '</span><span>' + rtIcoon(soort) + '</span>'
      + '<span class="pl-hist-wat"><b>' + escapeHtml(transactieTypeLabel(r.transactietype)) + ' ' + r.hoeveelheid + '×</b> ' + escapeHtml(r.naam) + '</span>'
      + '<span class="muted">' + escapeHtml(r.locatie + (r.kast ? ' › ' + r.kast : '')) + '</span><span class="muted">' + escapeHtml(r.aangemaakt_door || '') + '</span></div>';
  });
  html += tkKaart('plHistorie', '📋', t('plHistorieTitel'), null, t('plHistorieHint'), hRijen.length ? '<div class="pl-hist">' + hRijen.join('') + '</div>' : tkLeeg(t('plGeenHistorie')));

  content.innerHTML = html;
  wire('backBtn', goBack);
  content.querySelectorAll('.pl-nav-btn, .tk-kpi').forEach(function (b) {
    b.addEventListener('click', function () { const el = document.getElementById(this.getAttribute('data-doel')); if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' }); });
  });
  content.querySelectorAll('.pl-maat').forEach(function (a) { a.addEventListener('click', function () { showProductDetail(this.getAttribute('data-ean')); }); });
  content.querySelectorAll('.producent-link').forEach(function (el) { el.addEventListener('click', function () { showProducentDetail(this.getAttribute('data-producent-id')); }); });
  bindTakenKnoppen(content); // product-links, "toon meer" en foto's
}

// =================================================================
// Voerdradengids (v1.1.9): alle voerdraden per familie, met eigenschappen,
// inzet en voorraad. Vakinhoud staat in includes/voerdraden.php.
// =================================================================
function showVoerdraden(familie) {
  setRoute('voerdraden', familie || null);
  currentPage = 'voerdraden';
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  fetch('api/voerdraden.php', { credentials: 'same-origin' })
    .then(function (r) { return r.json(); })
    .then(function (d) { renderVoerdraden(d, familie); })
    .catch(function () { document.getElementById('content').innerHTML = '<p class="empty">' + t('hwLoadError') + '</p>'; });
}

// Welke families passen bij welke klus (keuzehulp).
const VD_KLUSSEN = [
  ['vdKlusToegang', '🚪', ['starter']],
  ['vdKlusDiagnostiek', '🔁', ['emerald', 'radifocus']],
  ['vdKlusSelectief', '🧭', ['radifocus', 'radifocus-stiff']],
  ['vdKlusSteun', '🏗️', ['amplatz-extra', 'amplatz-super', 'radifocus-stiff']],
  ['vdKlusStentgraft', '🛡️', ['meier', 'lunderquist']],
  ['vdKlusKlein', '🦵', ['v18', 'thruway', 'command18', 'sion', 'command-es']],
  ['vdKlusOcclusie', '⛏️', ['command18', 'winn', 'astato']],
  ['vdKlusMicro', '🧠', ['transend', 'traxcess', 'traxcess-dock']],
];

function vdInch(v) { return v === null || v === undefined ? '' : Number(v).toFixed(3).replace('.', CURRENT_LANG === 'en' ? '.' : ',') + '"'; }
function vdMm(v) { return (Math.round(v * 25.4 * 100) / 100).toFixed(2).replace('.', ',') + ' mm'; }
function vdMeter(label, n) {
  if (n === null || n === undefined) return '';
  let h = '<div class="vd-meter"><span class="vd-meter-label">' + escapeHtml(label) + '</span><span class="vd-meter-balk">';
  for (let i = 1; i <= 5; i++) h += '<i class="' + (i <= n ? 'aan' : '') + '"></i>';
  return h + '</span></div>';
}
// Kleine tekening van de tipvorm.
function vdTipSvg(tip) {
  const t0 = String(tip || '').toLowerCase();
  let pad = 'M2 10 H38';
  if (t0.indexOf('angle') !== -1) pad = 'M2 10 H30 L38 4';
  else if (t0.indexOf('j') === 0) pad = 'M2 10 H30 a5 5 0 1 0 0 -8';
  else if (t0.indexOf('shape') !== -1) pad = 'M2 10 H30 Q35 10 38 6';
  else if (t0.indexOf('taper') !== -1) return '<svg class="vd-tip" viewBox="0 0 40 16" aria-hidden="true"><path d="M2 8 H26" stroke-width="3"/><path d="M26 8 H38" stroke-width="1.4"/></svg>';
  return '<svg class="vd-tip" viewBox="0 0 40 16" aria-hidden="true"><path d="' + pad + '" stroke-width="2.4" fill="none"/></svg>';
}

function renderVoerdraden(d, focusFamilie) {
  const content = document.getElementById('content');
  content.classList.remove('vd-filter');
  if (!d || d.error) { content.innerHTML = '<p class="empty">' + escapeHtml((d && d.error) || t('somethingWrong')) + '</p>'; return; }
  const families = [];
  d.groepen.forEach(function (g) { g.families.forEach(function (f) { f.groepIcoon = g.icoon; families.push(f); }); });
  const actief = families.filter(function (f) { return f.actief; });
  const k = d.kpi;

  let html = productTabsHtml('voerdraden');
  html += '<div class="pl-kop"><div class="pl-kop-icoon">🧵</div><div><h2 style="margin:0">' + t('vdTitel') + '</h2><div class="pl-kop-sub">' + escapeHtml(t('vdSub')) + '</div></div></div>';
  html += '<div class="bv-kpis pl-kpis">'
    + tkKpi(k.producten, t('vdKpiProducten'), 'vdFamilies', '') + tkKpi(k.families, t('vdKpiFamilies'), 'vdFamilies', '')
    + tkKpi(plGetal(k.stuks), t('vdKpiStuks'), 'vdMaten', '') + tkKpi(k.verbruik12m, t('vdKpiVerbruik'), 'vdFamilies', '') + '</div>';

  // Keuzehulp
  html += '<section class="tk-kaart vd-keuze" id="vdKeuze"><div class="tk-kaart-kop"><span class="tk-kaart-icoon">🤔</span><span class="tk-kaart-titel">' + t('vdKeuzeTitel') + '</span></div>'
    + '<p class="tk-hint">' + t('vdKeuzeHint') + '</p><div class="vd-klussen">'
    + VD_KLUSSEN.map(function (kl, i) { return '<button type="button" class="vd-klus" data-i="' + i + '"><span>' + kl[1] + '</span>' + escapeHtml(t(kl[0])) + '</button>'; }).join('')
    + '</div><div class="vd-keuze-uit" id="vdKeuzeUit"></div></section>';

  // De basis: dikte, lengte, tip en coating
  const dikteRijen = [[0.035, t('vdDikte035')], [0.018, t('vdDikte018')], [0.014, t('vdDikte014')], [0.012, t('vdDikte012')]];
  const basisDikte = '<div class="vd-dikte">' + dikteRijen.map(function (r) {
    const px = Math.round(r[0] * 1000);
    return '<div class="vd-dikte-rij"><span class="vd-dot-vak"><span class="vd-dot" style="width:' + px + 'px;height:' + px + 'px"></span></span><b>' + vdInch(r[0]) + '</b><span class="muted">' + vdMm(r[0]) + '</span><span>' + escapeHtml(r[1]) + '</span></div>';
  }).join('') + '</div>';
  const lengteZones = [[40, 80, t('vdLengteKort')], [150, 210, t('vdLengteStandaard')], [260, 300, t('vdLengteWissel')]];
  const basisLengte = '<div class="vd-lengtes">' + lengteZones.map(function (z) {
    return '<div class="vd-lengte"><div class="vd-lengte-balk"><span style="width:' + Math.round(z[1] / 300 * 100) + '%"></span></div><b>' + z[0] + '–' + z[1] + ' cm</b><span>' + escapeHtml(z[2]) + '</span></div>';
  }).join('') + '<p class="form-hint">' + escapeHtml(t('vdLengteRegel')) + '</p></div>';
  const tipVormen = [['Straight', t('vdTipRecht')], ['Angled', t('vdTipAngled')], ['J-tip', t('vdTipJ')], ['Shapeable', t('vdTipVormbaar')], ['Taper', t('vdTipTaper')]];
  const basisTip = '<div class="vd-tips">' + tipVormen.map(function (tv) { return '<div class="vd-tip-rij">' + vdTipSvg(tv[0]) + '<span>' + escapeHtml(tv[1]) + '</span></div>'; }).join('') + '</div>'
    + '<div class="vd-coatings"><div><b>💧 ' + t('vdCoatHydro') + '</b><span>' + escapeHtml(t('vdCoatHydroUitleg')) + '</span></div><div><b>🧴 ' + t('vdCoatPtfe') + '</b><span>' + escapeHtml(t('vdCoatPtfeUitleg')) + '</span></div></div>';
  html += '<div class="vd-basis">'
    + tkKaart('vdDikte', '⭕', t('vdBasisDikte'), null, '', basisDikte)
    + tkKaart('vdLengte', '📏', t('vdBasisLengte'), null, '', basisLengte)
    + tkKaart('vdTip', '〰️', t('vdBasisTip'), null, '', basisTip) + '</div>';

  // Spectrum: steun (→) tegen glijden (↑)
  let spec = '<div class="vd-spectrum"><div class="vd-as-y">' + t('vdGlijden') + ' ↑</div><div class="vd-raster">';
  for (let g = 5; g >= 1; g--) {
    for (let st = 1; st <= 5; st++) {
      const hier = actief.filter(function (f) { return f.steun === st && f.glad === g; });
      spec += '<div class="vd-vak">' + hier.map(function (f) { return '<a class="vd-chip vd-g-' + f.groep + '" data-fam="' + escapeAttr(f.id) + '">' + escapeHtml(f.naam) + '</a>'; }).join('') + '</div>';
    }
  }
  spec += '</div><div class="vd-as-x"><span>' + t('vdNavigeren') + '</span><span>' + t('vdSteun') + ' →</span><span>' + t('vdOndersteunen') + '</span></div></div>';
  spec += '<div class="vd-legenda">' + d.groepen.filter(function (g) { return g.id !== 'overig'; }).map(function (g) { return '<span><i class="vd-g-' + g.id + '"></i>' + escapeHtml(g.titel) + '</span>'; }).join('') + '</div>';
  html += tkKaart('vdSpectrum', '🗺️', t('vdSpectrumTitel'), null, t('vdSpectrumHint'), spec);

  // Maten-overzicht
  const dias = Array.from(new Set(d.matrix.map(function (m) { return m.diameter; }))).sort(function (a, b) { return b - a; });
  const lens = Array.from(new Set(d.matrix.map(function (m) { return m.lengte; }))).sort(function (a, b) { return a - b; });
  let mt = '<div class="pl-matrix-wrap"><table class="pl-matrix"><tr><th class="pl-hoek">' + t('vdDikte') + ' ↓ / ' + t('vdLengte') + ' →</th>' + lens.map(function (l) { return '<th>' + l + '</th>'; }).join('') + '</tr>';
  dias.forEach(function (di) {
    mt += '<tr><th>' + vdInch(di) + '</th>';
    lens.forEach(function (l) {
      const c = d.matrix.find(function (m) { return m.diameter === di && m.lengte === l; });
      mt += c ? '<td class="pl-cel"><span class="pl-maat ' + (c.stuks ? 'ok' : 'nul') + ' vd-maatcel" data-dia="' + di + '" data-len="' + l + '" title="' + escapeAttr(tf('vdMaatTitel', { n: c.producten })) + '">' + c.stuks + '</span></td>' : '<td class="pl-cel leeg">·</td>';
    });
    mt += '</tr>';
  });
  mt += '</table></div><p class="form-hint">' + escapeHtml(t('vdMatenHint')) + '</p>';
  html += tkKaart('vdMaten', '📐', t('vdMatenTitel'), null, '', mt);

  // Families per groep
  html += '<div id="vdFamilies"></div>';
  d.groepen.forEach(function (g) {
    const fams = g.families.filter(function (f) { return f.actief; });
    if (!fams.length) return;
    html += '<div class="vd-groep" id="vdGroep-' + g.id + '"><div class="vd-groep-kop"><span>' + g.icoon + '</span><div><h3>' + escapeHtml(g.titel) + '</h3><p>' + escapeHtml(g.uitleg) + '</p></div></div><div class="vd-kaarten">';
    fams.forEach(function (f) {
      html += '<section class="vd-kaart vd-r-' + f.groep + '" id="vdFam-' + escapeAttr(f.id) + '" data-fam="' + escapeAttr(f.id) + '">'
        + '<div class="vd-kaart-kop"><div><h4>' + escapeHtml(f.naam) + '</h4><div class="muted">' + (f.merk ? merkLinkHtml(f.merk) + ' ' : '') + escapeHtml(f.producent || '') + (f.kern ? ' · ' + escapeHtml(f.kern) : '') + '</div></div>'
        + '<div class="vd-voorraad"><b>' + f.stuks + '</b><span>' + t('vdOpVoorraad') + '</span></div></div>'
        + '<div class="vd-maten">' + f.diameters.map(function (x) { return '<span class="vd-maat-chip">' + vdInch(x) + '</span>'; }).join('') + f.lengtes.map(function (x) { return '<span class="vd-maat-chip len">' + x + ' cm</span>'; }).join('') + '</div>'
        + (f.kort ? '<p class="vd-kort">' + escapeHtml(f.kort) + '</p>' : '')
        + '<div class="vd-meters">' + vdMeter(t('vdSteun'), f.steun) + vdMeter(t('vdTipStijf'), f.tip) + vdMeter(t('vdGlijden'), f.glad) + '</div>'
        + '<div class="vd-lijsten">'
        + (f.inzet.length ? '<div><h5>🎯 ' + t('vdInzet') + '</h5><ul>' + f.inzet.map(function (x) { return '<li>' + escapeHtml(x) + '</li>'; }).join('') + '</ul></div>' : '')
        + (f.sterk.length ? '<div><h5>👍 ' + t('vdSterk') + '</h5><ul class="sterk">' + f.sterk.map(function (x) { return '<li>' + escapeHtml(x) + '</li>'; }).join('') + '</ul></div>' : '')
        + (f.letop.length ? '<div><h5>⚠️ ' + t('vdLetOp') + '</h5><ul class="letop">' + f.letop.map(function (x) { return '<li>' + escapeHtml(x) + '</li>'; }).join('') + '</ul></div>' : '')
        + '</div><div class="vd-producten">'
        + f.producten.filter(function (p) { return p.actief; }).map(function (p) {
          const plek = p.locaties.filter(function (l) { return l.huidig > 0 || l.max > 0; }).map(function (l) { return escapeHtml(l.locatie + (l.kast ? ' › ' + l.kast : '')) + ' <b>' + l.huidig + '</b>'; }).join(' · ');
          const kl = p.status === 'LEEG' || p.totaal === 0 ? 'nul' : (p.status === 'LAAG' ? 'laag' : 'ok');
          return '<div class="vd-product" data-dia="' + p.diameter + '" data-len="' + p.lengte + '">' + vdTipSvg(p.tip)
            + '<div class="vd-product-info"><a class="product-link" data-ean="' + escapeAttr(p.ean) + '">' + (p.diameter ? vdInch(p.diameter) + ' × ' : '') + (p.lengte ? p.lengte + ' cm' : escapeHtml(p.naam)) + '</a>'
            + '<span class="muted">' + escapeHtml([p.tip, p.artikelref].filter(Boolean).join(' · ')) + '</span>' + (plek ? '<span class="vd-plek">' + plek + '</span>' : '') + '</div>'
            + '<span class="pl-maat ' + kl + '">' + p.totaal + '</span></div>';
        }).join('') + '</div></section>';
    });
    html += '</div></div>';
  });
  const oud = [];
  families.forEach(function (f) { f.producten.forEach(function (p) { if (!p.actief) oud.push(p); }); });
  if (oud.length) html += '<p class="form-hint">' + escapeHtml(t('vdNietMeer')) + ' ' + oud.map(function (p) { return '<a class="product-link" data-ean="' + escapeAttr(p.ean) + '">' + escapeHtml(p.naam) + '</a>'; }).join(', ') + '</p>';
  html += '<p class="vd-disclaimer">ℹ️ ' + escapeHtml(t('vdDisclaimer')) + '</p>';

  content.innerHTML = html;
  wireProductTabs();
  content.querySelectorAll('.tk-kpi').forEach(function (b) { b.addEventListener('click', function () { const el = document.getElementById(this.getAttribute('data-doel')); if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' }); }); });
  content.querySelectorAll('.product-link').forEach(function (a) { a.addEventListener('click', function () { showProductDetail(this.getAttribute('data-ean')); }); });
  function naarFamilie(id) {
    const el = document.getElementById('vdFam-' + id);
    if (!el) return;
    el.scrollIntoView({ behavior: 'smooth', block: 'center' });
    el.classList.remove('vd-flits'); void el.offsetWidth; el.classList.add('vd-flits');
  }
  content.querySelectorAll('.vd-chip').forEach(function (c) { c.addEventListener('click', function () { naarFamilie(this.getAttribute('data-fam')); }); });
  // Keuzehulp: markeer de passende families en toon ze als knoppen.
  content.querySelectorAll('.vd-klus').forEach(function (b) {
    b.addEventListener('click', function () {
      const was = this.classList.contains('actief');
      content.querySelectorAll('.vd-klus').forEach(function (x) { x.classList.remove('actief'); });
      content.classList.remove('vd-filter');
      content.querySelectorAll('.vd-kaart, .vd-chip').forEach(function (x) { x.classList.remove('vd-match'); });
      const uit = document.getElementById('vdKeuzeUit');
      if (was) { uit.innerHTML = ''; return; }
      this.classList.add('actief');
      const ids = VD_KLUSSEN[+this.getAttribute('data-i')][2].filter(function (id) { return actief.some(function (f) { return f.id === id; }); });
      content.classList.add('vd-filter');
      ids.forEach(function (id) { content.querySelectorAll('[data-fam="' + id + '"]').forEach(function (x) { x.classList.add('vd-match'); }); });
      uit.innerHTML = ids.map(function (id) {
        const f = actief.find(function (x) { return x.id === id; });
        return '<button type="button" class="vd-uit" data-fam="' + escapeAttr(id) + '"><b>' + escapeHtml(f.naam) + '</b><span>' + escapeHtml(f.kort) + '</span><em>' + f.stuks + ' ' + escapeHtml(t('vdOpVoorraad')) + ' · ' + escapeHtml(f.diameters.map(vdInch).join('/')) + '</em></button>';
      }).join('');
      uit.querySelectorAll('.vd-uit').forEach(function (u) { u.addEventListener('click', function () { naarFamilie(this.getAttribute('data-fam')); }); });
    });
  });
  // Maatcel: markeer de producten met die maat.
  content.querySelectorAll('.vd-maatcel').forEach(function (c) {
    c.addEventListener('click', function () {
      const dia = this.getAttribute('data-dia'), len = this.getAttribute('data-len');
      const rijen = Array.from(content.querySelectorAll('.vd-product')).filter(function (r) { return r.getAttribute('data-dia') === dia && r.getAttribute('data-len') === len; });
      content.querySelectorAll('.vd-product.vd-flits').forEach(function (r) { r.classList.remove('vd-flits'); });
      rijen.forEach(function (r) { void r.offsetWidth; r.classList.add('vd-flits'); });
      if (rijen[0]) rijen[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
    });
  });
  if (focusFamilie) setTimeout(function () { naarFamilie(focusFamilie); }, 50);
}

function showProducentDetail(id) {
  setRoute('producent-detail', id);
  document.getElementById('content').innerHTML = '<p>' + t('loading') + '</p>';
  StocuroRun.withSuccessHandler(renderProducentDetail).getProducentDetail(id);
}

function renderProducentDetail(data) {
  if (data.error) {
    document.getElementById('content').innerHTML = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button><h2>' + t('errorLabel') + ': ' + data.error + '</h2>';
    wire('backBtn', goBack);
    return;
  }

  const isBeheerder = window.CURRENT_USER && !!window.CURRENT_USER.is_beheerder;

  let html = '<button class="back-btn" id="backBtn">' + t('backLabel') + '</button>';
  html += '<h1>' + escapeHtml(data.naam);
  if (isBeheerder) {
    html += '<button class="edit-btn" id="prEditBtn">' + t('pdEdit') + '</button>';
    html += '<button class="edit-btn" id="prDeleteBtn" style="background:#ef4444;">' + t('prDelete') + '</button>';
  }
  html += '</h1>';

  html += '<div class="product-info">';
  html += '<div class="info-box"><div class="info-label">' + t('colWebsite') + '</div><div class="info-value">' + (data.website ? '<a href="' + escapeAttr(data.website) + '" target="_blank" rel="noopener">' + escapeHtml(data.website) + '</a>' : '-') + '</div></div>';
  html += '<div class="info-box"><div class="info-label">' + t('colEmail') + '</div><div class="info-value">' + escapeHtml(data.email || '-') + '</div></div>';
  html += '<div class="info-box"><div class="info-label">' + t('colPhone') + '</div><div class="info-value">' + escapeHtml(data.telefoon || '-') + '</div></div>';
  html += '</div>';
  if (data.opmerking) {
    html += '<p class="form-hint">' + escapeHtml(data.opmerking) + '</p>';
  }

  html += '<div id="formError" class="login-error" style="display:none;"></div>';

  html += '<div class="section-title">' + t('prContactsTitle') + '</div>';
  if (data.contacten.length === 0) {
    html += '<p class="empty">' + t('prNoContacts') + '</p>';
  } else {
    // Notitie-kolom per contactpersoon
    // (vrij tekstveld, was er al op producent-niveau maar niet per persoon).
    html += '<table><tr><th></th><th>' + t('colName') + '</th><th>' + t('colFunction') + '</th><th>' + t('colPhone') + '</th><th>' + t('colEmail') + '</th><th>' + t('colNote') + '</th>' + (isBeheerder ? '<th></th>' : '') + '</tr>';
    data.contacten.forEach(function (c) {
      html += '<tr><td>' + avatarHtml(c.foto, c.naam) + '</td><td>' + escapeHtml(c.naam) + '</td><td>' + escapeHtml(c.functie || '-') + '</td><td>' + escapeHtml(c.telefoon || '-') + '</td><td>' + escapeHtml(c.email || '-') + '</td><td>' + escapeHtml(c.opmerking || '-') + '</td>';
      if (isBeheerder) {
        html += '<td>'
          + '<input type="file" accept="image/*" class="pc-foto-input" data-id="' + c.id + '" style="display:none;">'
          + '<button class="action-btn pc-foto-btn" data-id="' + c.id + '">' + t('fotoUpload') + '</button> '
          + (c.foto ? '<button class="action-btn pc-foto-remove-btn" data-id="' + c.id + '">' + t('fotoRemove') + '</button> ' : '')
          + '<button class="action-btn contact-delete-btn" data-id="' + c.id + '">' + t('deleteLabel') + '</button>'
          + '</td>';
      }
      html += '</tr>';
    });
    html += '</table>';
  }

  if (isBeheerder) {
    html += '<div class="section-title">' + t('prNewContact') + '</div>';
    html += '<div class="edit-grid">';
    html += '<div class="form-group"><label>' + t('colName') + '</label><input type="text" id="pcNaam"></div>';
    html += '<div class="form-group"><label>' + t('colFunction') + '</label><input type="text" id="pcFunctie"></div>';
    html += '<div class="form-group"><label>' + t('colPhone') + '</label><input type="text" id="pcTelefoon"></div>';
    html += '<div class="form-group"><label>' + t('colEmail') + '</label><input type="email" id="pcEmail"></div>';
    html += '<div class="form-group"><label>' + t('colPhoto') + '</label><input type="file" accept="image/*" id="pcFoto"></div>';
    html += '</div>';
    html += '<div class="form-group"><label>' + t('colNote') + '</label><textarea id="pcOpmerking" rows="2"></textarea></div>';
    html += '<div class="edit-actions"><button class="edit-save" id="pcToevoegen">' + t('addLabel') + '</button></div>';
  }

  html += '<div class="section-title">' + t('prLinkedProductsTitle') + '</div>';
  if (data.artikelen.length === 0) {
    html += '<p class="empty">' + t('prNoLinkedProducts') + '</p>';
  } else {
    html += '<table class="naam-boven"><tr><th>' + t('colProduct') + '</th><th>' + t('colCategoryLabel') + '</th><th>' + t('colEan') + '</th></tr>';
    data.artikelen.forEach(function (a) {
      html += '<tr><td><a class="product-link" data-ean="' + a.ean + '">' + escapeHtml(a.productnaam) + '</a></td><td>' + escapeHtml(a.categorie || '-') + '</td><td>' + a.ean + '</td></tr>';
    });
    html += '</table>';
  }

  document.getElementById('content').innerHTML = html;
  wire('backBtn', goBack);

  document.querySelectorAll('.product-link').forEach(function (el) {
    el.addEventListener('click', function () { showProductDetail(this.getAttribute('data-ean')); });
  });

  const errorEl = document.getElementById('formError');
  function toonFout(err) {
    errorEl.textContent = err.error || t('somethingWrong');
    errorEl.style.display = 'block';
  }

  const editBtn = document.getElementById('prEditBtn');
  if (editBtn) editBtn.addEventListener('click', function () { showProducentEdit(data); });

  const deleteBtn = document.getElementById('prDeleteBtn');
  if (deleteBtn) {
    deleteBtn.addEventListener('click', function () {
      if (!confirm(tf('prDeleteConfirm', { naam: data.naam }))) return;
      apiPost('api/producenten.php', { actie: 'verwijderen', id: data.id }, showProducenten, toonFout);
    });
  }

  document.querySelectorAll('.contact-delete-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      if (!confirm(t('prDeleteContactConfirm'))) return;
      apiPost('api/producenten.php', { actie: 'contact_verwijderen', id: this.getAttribute('data-id') }, function () { showProducentDetail(data.id); }, toonFout);
    });
  });

  // Profielfoto per contactpersoon: contact_bewerken stuurt
  // alle bestaande velden opnieuw mee (zie includes/producenten.php) --
  // alleen 'foto' (nieuwe upload) of 'verwijder_foto' verandert hier.
  document.querySelectorAll('.pc-foto-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      document.querySelector('.pc-foto-input[data-id="' + this.getAttribute('data-id') + '"]').click();
    });
  });
  document.querySelectorAll('.pc-foto-input').forEach(function (input) {
    input.addEventListener('change', function () {
      const id = this.getAttribute('data-id');
      const c = data.contacten.find(function (x) { return String(x.id) === String(id); });
      if (!c) return;
      readImageFileAsDataUrl(this.files && this.files[0], function (dataUrl) {
        apiPost('api/producenten.php', {
          actie: 'contact_bewerken', id: id, naam: c.naam, functie: c.functie, telefoon: c.telefoon, email: c.email,
          // Opmerking meesturen zodat een foto-upload de
          // bestaande notitie niet stilzwijgend leegmaakt (contact_bewerken()
          // zet elk veld dat hier niet meekomt op NULL, zie includes/producenten.php).
          opmerking: c.opmerking, foto: dataUrl,
        }, function () { showProducentDetail(data.id); }, toonFout);
      }, function (errMsg) { alert(errMsg); });
    });
  });
  document.querySelectorAll('.pc-foto-remove-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      if (!confirm(t('fotoRemoveConfirm'))) return;
      const id = this.getAttribute('data-id');
      const c = data.contacten.find(function (x) { return String(x.id) === String(id); });
      if (!c) return;
      apiPost('api/producenten.php', {
        actie: 'contact_bewerken', id: id, naam: c.naam, functie: c.functie, telefoon: c.telefoon, email: c.email,
        opmerking: c.opmerking, verwijder_foto: true,
      }, function () { showProducentDetail(data.id); }, toonFout);
    });
  });

  const pcToevoegenBtn = document.getElementById('pcToevoegen');
  if (pcToevoegenBtn) {
    pcToevoegenBtn.addEventListener('click', function () {
      errorEl.style.display = 'none';
      const naam = document.getElementById('pcNaam').value.trim();
      if (!naam) return;
      const basis = {
        actie: 'contact_toevoegen', producent_id: data.id, naam: naam,
        functie: document.getElementById('pcFunctie').value,
        telefoon: document.getElementById('pcTelefoon').value,
        email: document.getElementById('pcEmail').value,
        opmerking: document.getElementById('pcOpmerking').value,
      };
      const fotoFile = document.getElementById('pcFoto').files && document.getElementById('pcFoto').files[0];
      if (fotoFile) {
        readImageFileAsDataUrl(fotoFile, function (dataUrl) {
          basis.foto = dataUrl;
          apiPost('api/producenten.php', basis, function () { showProducentDetail(data.id); }, toonFout);
        }, function (errMsg) { toonFout({ error: errMsg }); });
      } else {
        apiPost('api/producenten.php', basis, function () { showProducentDetail(data.id); }, toonFout);
      }
    });
  }
}

function showProducentEdit(data) {
  setRoute('producent-edit', data.id);
  let html = '<button class="back-btn" id="cancelEditBtn">' + t('cancel') + '</button>';
  html += '<h2>' + t('prEditTitle') + escapeHtml(data.naam) + '</h2>';
  html += '<div id="formError" class="login-error" style="display:none;"></div>';
  html += '<div class="edit-grid">';
  html += '<div class="form-group"><label>' + t('colName') + '</label><input type="text" id="peNaam" value="' + escapeAttr(data.naam) + '"></div>';
  html += '<div class="form-group"><label>' + t('colWebsite') + '</label><input type="text" id="peWebsite" value="' + escapeAttr(data.website || '') + '"></div>';
  html += '<div class="form-group"><label>' + t('colEmail') + '</label><input type="email" id="peEmail" value="' + escapeAttr(data.email || '') + '"></div>';
  html += '<div class="form-group"><label>' + t('colPhone') + '</label><input type="text" id="peTelefoon" value="' + escapeAttr(data.telefoon || '') + '"></div>';
  html += '</div>';
  html += '<div class="form-group"><label>' + t('colNote') + '</label><textarea id="peOpmerking" rows="2">' + escapeHtml(data.opmerking || '') + '</textarea></div>';
  html += '<div class="edit-actions"><button class="edit-save" id="peSave">' + t('save') + '</button><button class="edit-cancel" id="cancelEditBtn2">' + t('cancel') + '</button></div>';

  document.getElementById('content').innerHTML = html;
  document.getElementById('cancelEditBtn').addEventListener('click', function () { showProducentDetail(data.id); });
  document.getElementById('cancelEditBtn2').addEventListener('click', function () { showProducentDetail(data.id); });

  document.getElementById('peSave').addEventListener('click', function () {
    const errorEl = document.getElementById('formError');
    errorEl.style.display = 'none';
    const naam = document.getElementById('peNaam').value.trim();
    if (!naam) return;
    apiPost('api/producenten.php', {
      actie: 'bewerken', id: data.id, naam: naam,
      website: document.getElementById('peWebsite').value,
      email: document.getElementById('peEmail').value,
      telefoon: document.getElementById('peTelefoon').value,
      opmerking: document.getElementById('peOpmerking').value,
    }, function () { showProducentDetail(data.id); }, function (err) {
      errorEl.textContent = err.error || t('somethingWrong');
      errorEl.style.display = 'block';
    });
  });
}

// -----------------------------------------------------------------
// Uitloggen
// -----------------------------------------------------------------
// ("profielpagina"):
// #profileLink bestaat alleen voor een echt ingelogde gebruiker (niet voor
// een gast, zie app.php) -- daarom de null-check, in plaats van dit element
// altijd te verwachten.
const profileLinkEl = document.getElementById('profileLink');
if (profileLinkEl) {
  profileLinkEl.addEventListener('click', function () {
    showProfiel();
  });
}

document.getElementById('logoutLink').addEventListener('click', function () {
  // Gast (gast-modus): geen echte sessie om uit te loggen, dit is
  // gewoon de link naar het inlogscherm voor wie een test-account heeft.
  if (this.getAttribute('data-gast') === '1') {
    window.location.href = 'login.php';
    return;
  }
  fetch('api/logout.php', { credentials: 'same-origin' }).then(function () {
    window.location.href = 'login.php';
  });
});

const langSelectEl = document.getElementById('langSelect');
if (langSelectEl) {
  langSelectEl.addEventListener('change', function () {
    setLanguage(this.value);
  });
}

applyStaticTranslations();

// App-schil: zijbalk precies één keer
// opbouwen, vóór de route bepaald wordt hieronder -- de eerste showXxx()
// die bootstrapRoute() aanroept, zet via setRoute() meteen de juiste
// actieve link (zie updateSidebarActive()).
// Standaardopmaak productlijsten (foto, naam, details), zie stapelNaamKolom().
initStandaardLijstOpmaak();
renderSidebar();
// Dagelijkse automatische back-up, zie startDagelijkseBackup().
setTimeout(startDagelijkseBackup, 3000);
wireSidebarSearch();

// Initiële route bepalen: een hash in de URL (rechtstreeks geplakte link,
// bladwijzer, of een pagina-herlaad na eerder navigeren) rendert direct
// dat scherm i.p.v. altijd bij Home te beginnen. navigatingViaHistory
// staat hier aan zodat setRoute() (binnenin de aangeroepen showXxx())
// deze allereerste entry met replaceState() zet i.p.v. pushState() --
// anders zou de browser meteen een extra, ongewenste history-entry erbij
// krijgen vóórdat de gebruiker ook maar iets heeft aangeklikt.
(function bootstrapRoute() {
  const rawHash = window.location.hash.replace(/^#/, '');
  const slashIdx = rawHash.indexOf('/');
  const key = !rawHash ? '' : (slashIdx === -1 ? rawHash : rawHash.slice(0, slashIdx));
  const param = (!rawHash || slashIdx === -1) ? null : decodeURIComponent(rawHash.slice(slashIdx + 1));

  navigatingViaHistory = true;
  try {
    if (key && ROUTE_DISPATCH[key]) {
      // Een expliciete hash (bladwijzer, geplakte link, of een herlaad
      // ná eerder navigeren) wint altijd -- ook als deze gebruiker een
      // landingsscherm heeft, zie hieronder.
      ROUTE_DISPATCH[key](param);
      return;
    }
    // Alleen als
    // er GEEN hash is (een kale paginalaad, bv. net ingelogd) kijken we
    // of deze gebruiker via zijn/haar groep(en) een landingsscherm heeft
    // (window.CURRENT_USER.landingScherm, server-side al gevalideerd door
    // gebruikerLandingScherm() in includes/groepen.php -- null voor
    // beheerder/gast of bij tegenstrijdige groepsinstellingen). Zo niet:
    // gewoon Home, zoals voorheen.
    const landingScherm = window.CURRENT_USER && window.CURRENT_USER.landingScherm;
    if (landingScherm && ROUTE_DISPATCH[landingScherm]) {
      ROUTE_DISPATCH[landingScherm](null);
    } else {
      showHome();
    }
  } finally {
    navigatingViaHistory = false;
  }
})();
