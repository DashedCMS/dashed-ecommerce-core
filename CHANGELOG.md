# Changelog

All notable changes to `Dashed Ecommerce Core` will be documented in this file.

## v4.251.1 - 2026-12-11

### Fixed
- De URL-cache van producten en categorieen heeft het domein in de sleutel (`UrlCacheKeys`). Voorheen bepaalde de eerste aanvrager (verzoek op lovoraliving.de of een queue-job) wat feed, sitemap en mails kregen.

## v4.251.0 - 2026-12-11

### Added
- Openstaande bestellingen in de mobiele API (`open-order-products`): de zoekterm vindt nu ook de klant, op voor- en achternaam, e-mail, telefoon, bedrijfsnaam, plaats en postcode van het verzend- en factuuradres. Meerdere woorden werken in elke volgorde; straat en huisnummer doen bewust niet mee.

## v4.250.1 - 2026-12-11

### Fixed
- De migratie `add_site_id_to_product_feed_data` mislukte op MySQL: de oude unieke index kon niet weg omdat de foreign key op `product_id` hem nodig heeft, en een tweede run sloeg de indexwissel over. De nieuwe index komt nu eerst, elke stap controleert zijn eigen staat en de migratie is herhaalbaar. Een database waar v4.250.0 al halverwege liep (kolom `site_id` wel, nieuwe index niet) herstelt zich door `php artisan migrate` na het verwijderen van de rij `2026_12_11_120000_add_site_id_to_product_feed_data` uit `migrations`.

## v4.250.0 - 2026-12-11

### Added
- Prijs, actieprijs, voorraad en zichtbaarheid per site (`dashed__product_site`, `ProductSiteOverlay`), met voorraad per site te kiezen per productgroep of product.
- Productfeed en Channable-feed per site; kassa met eigen site (`UsePosSite`).
- Kassa-, doelen-, retouren-, verlaten-winkelwagen-, printqueue- en orderinstellingen per site, met migratie die losse instellingen naar alle sites kopieert.

### Changed
- Voorraad afboeken en terugboeken gebruikt de site van de bestelling.
- `DoelenWidget` telt de omzet van de actieve site.

Vereist dashed-core ^4.137.

## v4.249.1 - 2026-12-11

### Fixed
- Labels downloaden/aanmaken, track & trace en prioriteit wijzigen wijzen een order niet meer toe aan wie dat deed (bulk labels maakten iemand inpakker van tientallen orders). Migratie bepaalt bestaande toewijzingen opnieuw, handmatige toewijzingen blijven staan.

## v4.249.0 - 2026-12-11

### Added
- Betalingen starten op het domein van de bestelling (site en taal van de order): retour-, annuleer- en exchange-URL volgen dat domein, ook vanuit het beheer, een betaallink of een restbetaling.
- `Order::getUrl()`, factuur-, pakbon- en betaallinks wijzen naar het domein van de bestelling.
- Product- en categorie-URL's volgen het domein van hun taal. Vereist dashed-core >= 4.136.

## v4.248.0 - 2026-12-10

- Globale korting: optioneel afronden naar boven op een vast prijseinde. Zet de Customsetting `global_discount_round_up_to_ending` (bijvoorbeeld `0.95`) en een gekortte prijs van 44,99 wordt 45,95. Is het resultaat gelijk aan of hoger dan de prijs zonder korting, dan blijft de niet-afgeronde kortingsprijs staan. Zonder de instelling verandert er niets. Na het instellen moeten de prijzen herberekend worden (kortingscode opnieuw opslaan) en de feedrijen opnieuw gebouwd (`UpdateProductInformationJob`).

## v4.247.1 - 2026-12-10

- Productfeed (`ProductFeedResource`, dus Channable, Pinterest en andere feeds die `dashed__product_feed_data` lezen): `link` is nu de eigen URL van de variant (`getUrl(null, true)`). Bij een productgroep met `only_show_parent_product` gaf de feed de URL van de groep, waardoor tientallen varianten één link deelden. De website zelf verandert niet. Na het updaten moeten de feedrijen opnieuw gebouwd worden (`UpdateProductInformationJob`).

## v4.247.0 - 2026-12-08

- Handmatige betaling registreren (admin en mobiele app): de betaalmethode is niet meer verplicht en heeft geen standaard "Contant" meer. Zonder keuze wordt `manual_payment` opgeslagen en staat in het orderlog alleen het bedrag.

## v4.246.0 - 2026-12-08

- Orderstabel: kolom "Bron" (webshop, Bol, kassa/factuur, Etsy; uit `order_origin`, sorteerbaar, te verbergen) en het filter Kanaal toont dezelfde leesbare namen in plaats van "Own" en "Pos". Nieuwe helper `OrderResource::originLabel()`.

## v4.245.0 - 2026-12-08

- Orderpagina: knoppen "Bijbestel-link" (link kopiëren) en "Bijbestel-link mailen" (de mail "Nog iets vergeten?" met de link), zichtbaar zolang de bestelling nog bijbesteld kan worden.

## v4.244.1 - 2026-12-08

- Fix: de prioriteitsster is overal geel en gevuld als prioriteit aan staat en leeg (grijs omlijnd) als hij uit staat: orderpagina (kleur stond omgekeerd), rij-actie in de orderstabel en de kolom in Open orders.

## v4.244.0 - 2026-12-08

- Nieuw: de ster in de kolom Prioriteit van de orderstabel is klikbaar. Een tik zet prioriteit aan of uit (met dezelfde regel in de orderlog als de rij-actie); de uit-stand is nu een lege ster in plaats van een streepje.

## v4.243.4 - 2026-12-07

- Fix: `SendInvoiceJob` geeft het bestelnummer nu als eerste uit, los van alle opslagaanroepen. Gaf de bucket time-outs (Spaces, 7-12-2026), dan stierf de job in `deleteInvoice()` en bleef een betaalde order op `PROFORMA` staan, zonder nummer, factuur-PDF of bevestigingsmail.

## v4.243.3 - 2026-12-06

- Fix: de herstel-link van een verlaten wagen (`/restore-cart`) gaf een 500 ("Class CartModel not found") door een ontbrekende import in `CartController`.

## v4.243.2 - 2026-12-06

- Winkelmandje: een regel krijgt maximaal 10.000 stuks (`CartHelper::MAX_QUANTITY`), zodat een absurde hoeveelheid van een bezoeker de teller `add_to_cart_count` niet meer laat overlopen.
- Checkout: twee gelijktijdige aanmeldingen met hetzelfde e-mailadres geven een nette melding in plaats van een unique-fout.
- Winkelmandje: `changeQuantity` zonder argumenten (Livewire-aanroep) geeft geen 500 meer.

## v4.243.1 - 2026-12-04

- Factuurweergave met `hideShopDetails`: regel "Totaal excl. btw" boven de btw. Zonder korting vervalt het subtotaal, dat herhaalde alleen het totaal. Andere facturen zijn ongewijzigd.

## v4.243.0 - 2026-12-04

- Factuurweergave: nieuwe weergavevariabelen `hideShopDetails` (geen bankrekening, betaal-QR en website, voor verkoopkanalen als bol) en `deliveryDate` (kolom Leverdatum). Zonder die variabelen verandert er niets. Eigen overrides van `invoices/invoice.blade.php` moeten dit overnemen.
- Met `hideShopDetails` is de factuur ook compact (past op één pagina), zonder verzendmethode en met "Subtotaal". Andere facturen zijn ongewijzigd.

## v4.242.0 - 2026-12-02

- Orderpagina: per productregel kunnen projecten eigen Livewire-componenten tonen naast de knop Klaar/Niet klaar, via `ecommerce()->builder('orderProductLineComponents', ['component.naam'])`. Elk component krijgt de parameter `orderProduct` en een unieke `wire:key`; alleen bij regels met die knop (geen verzend- of betaalkosten, geen verwijderde regels). Registreer het component zelf met `Livewire::component()`.

## v4.241.5 - 2026-12-01

- Productinformatie bijwerken: een product dat tijdens de job definitief is verwijderd (bv. een tijdelijk outletproduct) wordt overgeslagen. De feed-upsert faalde daar op de foreign key en stopte de hele job.

## v4.241.4 - 2026-12-01

- Orderlijst: start- en einddatum zijn leeg als je de lijst gewoon opent. Een doorklik (bv. vanuit statistieken per betaalmethode) zette ze in de sessie, waarna ze bij elk volgend bezoek bleven staan. Andere onthouden filters blijven.

## v4.241.3 - 2026-12-01

- Voorbeeldteksten van de Google Ads- en Meta-velden en het mailblok Bijbestellen zijn vertaalbaar; ontbrekende Engelse vertalingen aangevuld.

## v4.241.2 - 2026-12-01

- Pakbonnen samenvoegen gebruikt het pad van de public-disk in plaats van een vast `storage/app/public`, zodat het ook werkt met een afwijkende disk-root.

## v4.241.0 - 2026-12-01

- Google Ads-aankoopconversie met enhanced conversions, per site (Instellingen, Algemene Ecommerce: conversie-ID, aankooplabel, schakelaar enhanced conversions; standaard leeg en dus uit). Op de bedankpagina met marketingtoestemming, één keer per bestelling, `transaction_id` gelijk aan de GA4-purchase; e-mail, telefoon en adres gaan genormaliseerd en SHA-256-gehasht mee. Laadt `gtag.js` voor het AW-ID als dat nog niet geladen is, ook naast GTM.
- Betalingen: een al betaalde betaling valt niet meer terug naar pending of geannuleerd als de PSP dat meldt (mislukte statusopvraag of chargeback); er komt een orderlog `order.psp-status-regression-ignored` en bij geannuleerd één mail en bel aan de beheerders. De exchange wacht tot vijf seconden op een lopende statuscontrole en geeft bij een time-out een 503 (vereist dashed-core ≥ v4.134.0, anders wordt de herkansing niet verwerkt). De terugkeer- en orderpagina geven geen foutpagina meer als de PSP even niet antwoordt.
- llms.txt: de publieke productcategorieën op het hoogste niveau (via de haak van dashed-core ≥ v4.134.0).
- Security: `$limit` op ProductReviews en ProductQuestions is `#[Locked]`, de voorbeeldlink van een offerte verloopt na een dag, en de klantnaam in de aanhef van de bevestigings-, pre-order- en annuleringsmail wordt geëscapet.
- Toegankelijkheid: paginering, offerte-akkoord (labels, fouten, getypte handtekening achter config), proforma-checkout (autocomplete, radiogroepen, focus), retourformulieren, reviews en productvragen, voorraadmelding, aanbevelingen, productfinder en betaalpagina's.

## v4.240.0 - 2026-11-30

- Meta Conversions API, Contact: telefoon en naam uit de formulierinzending gaan gehasht mee (`ph`, `fn`, `ln`). Velden worden herkend aan hun label in elke taal (telefoon/phone/rufnummer, naam/voornaam/achternaam) of input_type `tel`; een nummer zonder landcode krijgt het land van de taal (`MetaHasher::phoneCountryForLocale`). Nieuw: `Services\Meta\FormSubmissionUserData`, `MetaHasher::fullName()`.
- Een nieuwsbriefformulier (nieuwsbrief-API of "nieuwsbrief"/"newsletter" in de naam) gaat als `Subscribe` met event-ID `sub_…`, onder dezelfde schakelaar als Contact; ook in de tellerwidget. Vereist dashed-core ≥ v4.133.0 voor de pixel (anders meldt de pixel Contact met het `sub_`-ID).
- Met een test event code aan logt `ConversionsApi::logTestEvent()` elk event met alleen naam, ID, veldnamen en hashes (nooit IP, user agent, fbp of fbc).

## v4.239.1 - 2026-11-30

- Productschema: op bestelling gemaakt of geprint (voorraadbeheer aan, voorraad 0, verkopen zonder voorraad) is nu `InStock` in plaats van `PreOrder`, net als de feeds. Alleen met een verwachte voorraaddatum in de toekomst blijft het `PreOrder`. Stond in de lokale fix voor v4.232.1, maar die commit is nooit gepusht.
- Taalvoorvoegsel bij productgroep en productcategorie telt alleen als heel segment: een slug als `deko` of `energy` krijgt nu wel `/de` of `/en` ervoor.

## v4.239.0 - 2026-11-30

- Winkelwagens: filter op gebruiker (zoeken op voornaam, achternaam, naam of e-mail; alleen gebruikers met een winkelwagen).

## v4.238.0 - 2026-11-30

- Kruimelpad van een product aanpasbaar: `Product::modifyBreadcrumbsUsing(fn (array $crumbs, Product $product): array => ...)` krijgt de kant-en-klare kruimels (Home eerst) en geeft de te gebruiken kruimels terug. Zichtbaar kruimelpad en BreadcrumbList-schema lezen allebei `breadcrumbs()`, dus één hook past beide aan. Zonder hook blijft alles gelijk. Bijvoorbeeld om de productgroep-kruimel over te slaan zodat een variant naar zijn categorie verwijst.

## v4.237.0 - 2026-11-29

- Mobiele API: voorraad mag negatief, net als in het CMS. `PUT products/{product}` valideert `stock` niet meer met `min:0` en de bulkactie `stock` weigert alleen nog een waarde die geen geheel getal is.

## v4.236.0 - 2026-11-29

- Openstaande bestellingen werken binnen enkele seconden bij. Nieuwe orderteller `Support\Orders\OrderChanges` hoogt (na de commit) op bij elke wijziging aan een order, orderregel, orderlog, track & trace of verzendlabel (Veloyd/MyParcel). Mobiele API: `GET order-changes` (`{"version": "…"}`, recht `orders.read`) zodat de app alleen herlaadt als de teller verandert. CMS Openstaande bestellingen: elke 3 s een lichte check (`checkOrderChanges`) die zonder wijziging niets rendert; de tabel herlaadt alleen na een wijziging. De bestaande 30 s-poll blijft voor wie er kijkt.

## v4.235.1 - 2026-11-29

- Factuurnummers: `Order::generateInvoiceId()` hoogt de teller `current_invoice_number` nu op onder een lock (`invoice-number:{site}`), leest hem daarbij vers uit de database (niet uit de per-proces-cache van een queue-worker) en slaat een nummer over dat al op een order staat. Orders die tegelijk betaald raakten (bijv. Bol-orders via parallelle Horizon-workers) kregen soms hetzelfde factuurnummer. Kreeg dezelfde order intussen al een nummer, dan blijft dat staan.

## v4.235.0 - 2026-11-29

- Mobiele API: `DELETE orders/{order}/labels/{carrier}/{label}` (`carrier` = `myparcel`/`veloyd`, recht `orders.write`) verwijdert een verzendlabel van een order, net als de prullenbak in het CMS: het label-record en de gekoppelde track & trace gaan weg, het label wordt niet bij de vervoerder geannuleerd. Schrijft een orderlog.

## v4.234.0 - 2026-11-29

- Order-toewijzing: een productregel als klaar of niet klaar markeren (`order.product.production-ready`/`-not-ready`) wijst de order niet meer toe aan wie dat deed. Migratie `2026_11_29_190000` bepaalt de toewijzing opnieuw voor orders die zo toegewezen raakten (geen handmatige overname): eerste medewerkerlog die wel telt, anders leeg.
- Openstaande bestellingen: regels die op bestelling gemaakt worden (een productextra met `skip_stock`) krijgen geen voorraadregels meer. De API `open-order-products` geeft `made_to_order: true` en `stock`, `stock_status_at_order` en `stock_status_now` als `null` (de app toont het voorraadblok dan niet); de mobiele orderregel (`OrderProductResource`) geeft `made_to_order` en geen voorraadstatus/-aantal. In het CMS toont de kolom Voorraad "Op bestelling" en blijft "Voorraad bij besteldatum" leeg; de orderweergave toont "Op bestelling gemaakt" in plaats van "Niet op voorraad".

## v4.233.1 - 2026-11-29

- `UpdateProductCategoriesInformationJob` liep op Lovora uit het geheugen (256 MB): `ProductCategory::getUrl()` laadde alle producten van elke categorie als relatie en de job hield alle categorieën vast. Nu queries (`childs()->exists()`, `products()->limit(2)`), de job werkt per categorie-id en is uniek tot hij draait. Zelfde URL's; job van +158 MB naar +0 MB en van 2,4 s naar 1,0 s.

## v4.233.0 - 2026-11-29

- Checkout en proforma-checkout weigeren e-mailadressen op gereserveerde domeinen (example.com/.net/.org, *.test, *.invalid, ...) met de regel `NotReservedEmailDomain` uit dashed-core. Aanleiding: aanvalsaccounts op rechargehamster met @example.com. Vereist dashed-core ^4.130.

## v4.232.5 - 2026-11-28

- Open order products: the "Gegroepeerd per product" and "Gegroepeerd per productgroep" tabs failed on MariaDB with `1055 ... isn't in GROUP BY` (ONLY_FULL_GROUP_BY). MariaDB rejects a bare expression in the select even when the identical expression is in the GROUP BY (MySQL accepts it). The group key (and the product group id in `product_id`) are now selected as `MIN(...)`, which is the same value per group and valid on both.

## v4.232.4 - 2026-11-27

- Product categories now have a single address. `resolveRoute()` rendered every category both with and without the categories-slug prefix (`/categories/a/b` and `/a/b`), so one of them was a duplicate page. The address that differs from `getUrl()` now answers with a 301 to it, keeping the query string (`?page=2`, filters) and the locale prefix (`/de/kategorien/...`). A category with exactly one product (whose `getUrl()` is the product) is left alone. New `ProductCategory::getIndexUrl()` (the prefixed address) and `redirectToOfficialUrl()`.

## v4.232.3 - 2026-11-27

- Product and product group specifications (`showableCharacteristics()`) are now cached per locale. The cache key had no locale, so whichever language rendered first (e.g. the English page) was shown on every language's product page. New helpers `Product::forgetShowableCharacteristics()` and `ProductGroup::forgetShowableCharacteristics()` clear all locales (and the old key).

## v4.232.2 - 2026-11-27

- Purchase limit "Limiet geldt voor alle varianten samen" is now enforced in the cart, not only at checkout: adding size M and then size L (or raising a quantity in the cart) beyond the limit is refused or capped with a notification. The per-product limit now also counts all cart lines of that product (different options), not just the merged line.

## v4.232.1 - 2026-11-26

- Open order products: lines marked ready no longer disappear from the list; they stay visible with a green gradient background. The "Klaar" filter now defaults to all lines.

## v4.232.0 - 2026-11-26

### Added
- Product-extra's in de kassa (CMS en mobiele app): nieuwe kassa-acties `get-product-extras` (`{productId}` geeft `extras: [{id, name, type, kind: select|multi|text, required, price, options: [{id, name, price}]}]`, prijzen incl. btw, uploadvelden niet) en `update-product-extras` (`{posIdentifier, productIdentifier, extras: {extraId: optieId|[optieId]}, inputs: {extraId: tekst}, prices: {optieId|"input-{extraId}": prijs incl. btw}}`). Een lege prijs is de databaseprijs, een aangepaste prijs telt mee in regel, totaal en btw (procentuele code er naar verhouding op). Ook onder `api/v1/point-of-sale/*`.
- Kassaregels in `update-cart` dragen `extras` (`[{extra_id, option_id, name, value, price, priceFormatted, price_overridden}]`), `has_extras_available` en `has_required_extras_missing`; `add-product` en `select-product` geven `addedIdentifier`, `hasExtrasAvailable` en `needsExtras` terug.
- CMS-kassa (klassiek en modern): knop "Opties" per regel met een popup (keuzelijst, vinkjes of tekstveld, plus prijsveld per keuze), gekozen extra's onder de regelnaam, en de popup opent vanzelf bij een product met verplichte extra's.
- `PosLineExtras` (soorten, prijzen, keuze en orderregels van kassa-extra's) en `PosCartExtras::selections()`, `storageMap()`, `textInputs()` en `textInputsFromOrderExtras()`; een kassaregel kan nu meerdere opties per extra dragen (`[extraId => [optieId, ...]]`).

### Fixed
- Ingevulde teksten (invulveld/tekstvak) op een kassaregel gingen bij afrekenen verloren: ze staan nu als `product-extra-input-{extraId}` in de `product_extras` van de orderregel, met de prijs die de klant betaalde. "Wagen naar kassa" en "Bestelling naar kassa" bewaren ze in `extra_inputs` in plaats van in de regelnaam en de notitie.
- Afrekenen in de kassa weigert een regel waarvan een verplichte extra nog niet gekozen of ingevuld is.
- Een geparkeerd kassaconcept schrijft de `product_extras` van zijn orderregels nu in het orderformaat in plaats van de kassa-map.
- Een product dat opnieuw in de kassa komt, telt niet meer op bij een regel met gekozen extra's maar krijgt een eigen regel.

## v4.231.0 - 2026-11-26

### Added
- "Wie kijkt" in de lijsten: `OrderPresence::presenceForMany($orderIds, $excludeUserId)` haalt kijkers en wie ermee bezig is voor een hele lijst op (één `Cache::many`, hoogstens één gebruikersquery).
- Mobiele API: `GET orders` en `GET open-order-products` (per regel) dragen per order `viewers` en `working_on` (`{id, name, avatar_url, last_seen_at}`, zonder de vrager).
- CMS-orderlijst: onder "Toegewezen aan" pilletjes "<Voornaam> bezig" en "<Voornaam> kijkt" met avatars (partial `orders.partials.presence`), in plaats van alleen een oogje. Openstaande bestellingen: nieuwe kolom "Open bij" (per regel). Beide tabellen pollen elke 30 s.

## v4.230.0 - 2026-11-25

### Added
- Printstatus per orderregel: kolommen `production_ready_at` en `production_ready_by` op `dashed__order_products` (migratie `2026_11_26_100000`), `OrderProduct::markProductionReady()` / `markProductionNotReady()` (idempotent, met orderlog `order.product.production-ready` / `order.product.production-not-ready` en de events `OrderProductProductionReady` / `OrderProductProductionNotReady`), `PATCH api/v1/order-products/{id}/production-ready` (`{"ready": bool}`, `orders.write`), de velden `production_ready`, `production_ready_at` en `production_ready_by` (`{id, name, avatar_url}`) in `GET open-order-products` en de orderregels van `GET orders/{order}`, en een knop "Klaar"/"Niet klaar" per regel op de orderpagina in het CMS.
- Openstaande bestellingen: kolom "Klaar" (wie en wanneer), rij- en bulkacties "Markeer klaar" / "Markeer niet klaar" en filter "Klaar" (standaard alleen niet klaar). Gegroepeerd en de menuteller tellen klare regels nooit mee; "Markeer klaar" op een gegroepeerde rij meldt alle open regels van dat product.
- Uitbreidingspunt `ecommerce()->builder('openOrderProductBulkActions', ['key' => fn () => BulkAction::make(...)])` voor extra bulkacties op Openstaande bestellingen; `$livewire->openLinesForRecords($records)` geeft de echte orderregels, ook in de gegroepeerde tabs.
- Printstatus: wie een regel klaar meldde staat nu met avatar (sm) op de orderpagina en in de kolom "Klaar" van Openstaande bestellingen, via de partial `orders.partials.user-avatar`.

### Fixed
- `OrderProduct::markProductionReady()` / `markProductionNotReady()` zijn nu atomair: een voorwaardelijke update (`production_ready_at is null` resp. `is not null`) bepaalt wie wint. Bij een dubbele tik of app en CMS tegelijk komt er nog maar één orderlog en één event; de verliezer geeft `false` en krijgt de opgeslagen stand in zijn model.
- Openstaande bestellingen, "Gegroepeerd per product/productgroep": zoeken en filters werken nu. Samenvoegen gebeurt pas ná filters en zoeken (in `ListOpenOrderProducts::filterTableQuery()`), zodat het aantal de som is van de openstaande regels die door filter en zoekterm komen; voorheen werden filters op de al samengevoegde rij toegepast (op `MIN(order_id)`), crashte zoeken op de opties (`product_extras` ontbrak in de subquery) en telden verwijderde regels mee (SoftDeletes-scope viel weg door `getQuery()`). Eén rij per product (niet meer per product + SKU), sorteren op aantal sorteert op die som, en de Excel-export gebruikt dezelfde samenvoeging. Kolommen per order (bestelling, origin, status, datum, klant) zijn in de gegroepeerde tabs verborgen; nieuw is "Bestellingen" (aantal orders). Productgroep-tab toont geen voorraad/SKU van een willekeurig product meer.
- Openstaande bestellingen toont nu ook orders "in behandeling" (basisquery `OPEN_FULFILLMENT_STATUSES` = unhandled + in_treatment, zoals de mobiele API); het statusfilter stond daar standaard al op, maar de basisquery liet ze nooit door. Alleen betaalde orders (`Order::PAID_STATUSES`, zoals de API): een order met factuurnummer maar status `pending` of geannuleerd staat er niet meer tussen.
- Mobiele API `GET open-order-products`: gegroepeerd (`group_by=product|product_group`) telt klare regels (`production_ready_at`) niet meer mee, groepeert per product (regels zonder product op SKU + naam) in plaats van per product + SKU, en `meta.total_quantity` is de som van de aantallen in plaats van het aantal groepen. Nieuw veld `order_count` per groep. Per regel nieuw filter `production_ready=all|ready|not_ready` (standaard `not_ready`, zoals de CMS-pagina). Regels van verwijderde orders tellen niet meer mee.

## v4.229.0 - 2026-11-25

### Added
- `Product::canonicalUrl()`: een variant van een groep met `only_show_parent_product` wijst met zijn canonical (en hreflang) naar de groep en staat niet meer los in de sitemap. De variantpagina blijft bereikbaar voor feeds en oude links. Werkt met dashed-core >= 4.128.
- `ProductCategory::showInSitemap()`: een categorie zonder subcategorieën met 0 of 1 product staat niet meer in de sitemap (leeg, of de URL is die van het ene product).

### Changed
- Productschema: verzending en retourbeleid staan in een ProductGroup volledig bij de eerste variant (met `@id`), de andere varianten verwijzen ernaar. Op een groep met 92 varianten ging het JSON-LD-blok van 248 KB naar 114 KB.

## v4.228.0 - 2026-11-25

### Added
- Presence "mee bezig": `OrderPresence::markWorking()`, `workingOn()` en `presenceFor()`. Wie in de laatste 90 s iets op de order deed (orderlog van een medewerker, toewijzing, label, printstatus) staat apart van wie alleen meekijkt. De CMS-banner toont dat met avatars.
- App-API: `GET api/v1/orders/{order}/presence` geeft `{viewers, working_on}` (elk `{id, name, avatar_url, last_seen_at}`). `POST .../presence` geeft hetzelfde object terug (was 204). Gebruikers in de order-API (`assigned_user`, `on_hold_by`, logs) hebben de vorm `{id, name, avatar_url}`.
- Avatars bij de toewijzingskolom in de orderlijst en in de tijdlijn van de order.
- Carrier-logboek: tabel `carrier_api_logs`, model `CarrierApiLog` (na 60 dagen opgeschoond, dagelijks `model:prune`), `CarrierApiLogger` (Http-middleware, `track()` en `record()`), lijst `/dashed/carrier-logboek` met filter "Alleen mislukt" en een kaart op de orderpagina. Alleen voor CMS-gebruikers.
- Product-extra-opties: veld "Extra levertijd (werkdagen)" (`extra_delivery_days`, migratie `add_extra_delivery_days_to_product_extra_options`), plus `ProductExtraOption::extraDeliveryDays()` en `maxExtraDeliveryDaysFor()`.
- Order view: de badge "Op voorraad" toont de huidige voorraad, bijv. "Op voorraad (12)". De mobile-API geeft per orderregel `stock_quantity`.
- Pushes over orders en retouren dragen `data.url` naar de CMS-pagina (`AdminRecordUrl`).

### Fixed
- De push "bijbestelling los" werd nooit verstuurd (geen ontvangers); gaat nu naar `orders.read`.

## v4.227.0 - 2026-11-25

### Changed
- De app volgt de CMS-rechten: `products.*`, `orders.*`, `discounts.*` en `pos.use` worden afgeleid van `view_product`/`edit_product`, `view_order`/`edit_order`, `view_discount_code`/`edit_discount_code` en `view_pos`. App-routes waar het CMS strenger is hebben een eigen check: statistieken (`view_statistics`), klantaccounts (`view_user`), retouren (`view_order_return`/`edit_order_return`), kortingscode verwijderen (`delete_discount_code`), verkoopdoelen en de kassa (`view_pos` plus `pos_enabled`). Ontvangerlijsten en de preview gebruiken toegang tot het CMS in plaats van de oude rolwaarden (vereist dashed-core ^4.124).

## v4.226.1 - 2026-11-25

### Fixed
- Een orderregel met een gekozen optie die de voorraad met rust laat (`skip_stock`, bijv. een aparte kleur die voor de klant gemaakt wordt) kreeg als voorraadstatus "op voorraad" zodra het product op de plank lag. Zo'n regel komt nooit van de plank: `OrderProduct::resolveStockStatusAtOrder()` geeft nu altijd "niet op voorraad" (rood in Openstaande bestellingen en op de bestelling).

## v4.226.0 - 2026-11-25

### Added
- Bestellingen worden automatisch toegewezen aan de eerste medewerker die er iets mee doet: elke orderlogregel van een medewerker zet `assigned_to_user_id`, ook vanuit de app. Een bestaande toewijzing wordt nooit automatisch overschreven. Nieuwe kolom `assigned_at` met het moment van toewijzen.
  - Alleen medewerkers (paneelaccount, zelfde regel als `User::mustLoginViaPanel()`) wijzen toe, nooit een klant (klanten loggen zelf bijv. `order.paid` na afrekenen) en nooit de eigen klant van de bestelling, ook niet als die medewerker is.
  - Systeemregels wijzen niet toe, net als de tags `order.created`, `order.created.by.admin`, `abandoned-cart.converted`, `order.email.sent`, `order.marked-as-paid`, `order.payment_link.sent`, `order.payment-reminder.manual` en de drie toewijzingstags.
  - Bulkacties in de bestellingenlijst wijzen elke geraakte (nog niet toegewezen) bestelling toe aan wie de actie uitvoerde.
  - Deploy: eerst migraties draaien (`dashed:update` doet dat), daarna Horizon herstarten.
- Overnemen en vrijgeven in het CMS: een balk op de bestelling toont wie hem heeft, met knoppen "Overnemen" en "Vrijgeven". Beide komen in de orderlog (`order.assignment.taken-over` / `order.assignment.released`; wijst iemand een ander toe via de app, dan `order.assignment.assigned` met de nieuwe eigenaar als notitie) en leiden zelf niet tot een nieuwe automatische toewijzing.
- "Ook open bij": wie een bestelling nu open heeft (alleen in de cache, telt 90 seconden na de laatste ping). Zichtbaar als balk op de bestelling en als kolom in de bestellingenlijst.
- Mobiele API: `assigned_at` in de lijst- en detailrespons, `viewers` (andere medewerkers die de bestelling open hebben, als `{id, name}`) in de detailrespons, `DELETE orders/{order}/assign` om vrij te geven en `POST`/`DELETE orders/{order}/presence` voor "bekijkt nu" (204). `POST orders/{order}/assign` en de automatische toewijzing bij app-acties lopen nu via `OrderAssignment`, zodat `assigned_at` en de orderlog worden gezet.

### Changed
- Bestelling wijzigen: kies je bij een regel een ander product (bijv. een andere maat of variant), dan blijven de gekozen opties nu staan in plaats van te verdwijnen. Een optie gaat mee als het nieuwe product dezelfde extra heeft, of een extra met dezelfde naam waarin dezelfde keuze bestaat; een invulveld of tekstvak gaat mee met de ingevulde tekst. Wat het nieuwe product niet kent valt weg met een melding. De toeslag van de meegenomen opties telt mee in het nieuwe regeltotaal.

## v4.225.2 - 2026-11-24

### Fixed
- Kassa: een klant met een prijsgroep- of klantprijs kreeg staffelkorting bovenop die prijs, omdat de staffelcontrole naar de ingelogde kassamedewerker keek in plaats van naar de klant op de bon (wagen van 194,11 werd 174,70). De kassa geeft de klant nu mee (`priceUserId` in de regelopties) en `Product::hasCustomPriceForUser()` telt een prijsgroepprijs ook als eigen prijs. Daardoor krijgt een klant met een prijsgroepprijs ook in de webshop (wagen, productpagina) geen staffel meer bovenop die prijs, zoals de bestaande regel "geen staffel op een eigen prijs" bedoelde.

## v4.225.1 - 2026-11-24

### Fixed
- Kassa: de regelprijzen op de bon toonden de catalogusprijs, terwijl het subtotaal staffelkorting (en klantprijzen) meerekende. De regels telden zo op tot meer dan het subtotaal zonder zichtbare reden. Elke regel toont nu de prijs die echt gerekend wordt, met de oude prijs doorgestreept.
- Kassa: het kruisje bij een kortingscode liep via een Livewire-call die stil kon falen, waarna de code bleef staan. Het verwijdert nu via de kassa-API op de eigen kassabon, ververst de bon altijd en meldt het als de code niet weg kon.

## v4.225.0 - 2026-11-24

### Added
- Checkoutfouten worden per winkelwagen vastgelegd: bij een mislukte formuliercontrole slaat `CheckoutAbandonment` (reden `validation_failed`) nu per veld de regel, de melding en de ingevulde waarde op (max. 100 tekens, nooit wachtwoorden), plus het aantal pogingen en hoe vaak elk veld faalde. Eén rij per wagen per 30 minuten. Te zien in een nieuw tabblad "Checkoutfouten" bij de winkelwagen en in een lijst "Laatste gevallen" onder Statistieken → Checkout-uitval.
- Mail (en Telegram/app) naar de beheerder als een klant vastloopt op een opvallende fout: alles behalve een vergeten verplicht veld, of drie keer hetzelfde veld. Hoogstens één keer per wagen per dag, verstuurd na de response. Instellingen bij Bestellingen: "Mail bij checkoutfouten" (standaard aan) en eigen ontvangers (leeg = de ontvangers van de bestelbevestiging). Mailtemplate "Klant loopt vast in de checkout (beheerder)".

### Fixed
- Een land op het klantaccount dat de checkout niet herkent (bijv. een e-mailadres dat de browser in het landveld zette) werd voorgevuld en blokkeerde elke bestelling op de landcontrole. De checkout valt nu terug op het afleverland (factuurland) of Nederland (afleverland), en een land met een `@` of cijfers wordt bij het opslaan van een gebruiker leeggemaakt (`UserCountryGuard`).

## v4.224.0 - 2026-11-24

### Added
- Een orderregel met gekozen product-extra-opties (`product_extras` / `hidden_options`) valt in de order-detailweergave van het CMS nu op met een amber vlak + accentrand en een amber "Extra opties: ..."-regel, zodat personalisatie niet gemist wordt (via de bestaande `--au-amber`-token, licht én donker). De mobiele app doet hetzelfde (orderregel amber gemarkeerd + amber opties-regel in de open-orders-lijst).

## v4.223.0 - 2026-11-24

### Added
- De mobiele app koppelt een bestelling nu automatisch aan de ingelogde medewerker zodra die er actief mee aan de slag gaat terwijl er nog niemand is toegewezen: bij het wijzigen van de fulfilmentstatus, het inpakken (pick & pack), en het aanmaken, printen of downloaden van een label of factuur. Een bestaande toewijzing blijft ongemoeid (via `OrderController::autoAssignCurrentUser()` in de mobile-api, kolom `assigned_to_user_id`). Bulk-acties koppelen bewust niet. Alleen de app; het CMS verandert niet.

## v4.222.3 - 2026-11-24

### Fixed
- Prijsgroepen en persoonlijke prijzen (B2B) stapelen niet meer met een globale korting (actiekorting zonder code, zoals Black Friday). Een groepskorting in procenten of bedrag en de per-klantprijzen in `dashed__product_user` rekenen nu vanaf de prijs zónder globale korting (`Product::priceWithoutGlobalDiscounts()`), niet meer vanaf de al verlaagde `current_price`. Bij 25% actiekorting en 25% B2B-korting kreeg een B2B-klant eerder 43,75% korting. Bestaande per-klantprijzen worden bij de volgende prijsherberekening (`updateProductPrices()`) rechtgezet.

## v4.222.2 - 2026-11-23

### Fixed
- Popup "toegevoegd aan winkelwagen" (`AddedToCart`): `$cartTotal` is nu het bedrag waarop de checkout gratis verzending toetst (zonder verzendkosten en zonder verkochte cadeaubonnen). Een cadeaubon in de winkelwagen liet de regel "nog € x voor gratis verzending" eerder te laag uitvallen.

## v4.222.1 - 2026-11-23

### Fixed
- Voorbeeld van de annuleringsmails (klant, admin, met creditorder) in de e-mailtemplates zocht op de niet-bestaande kolom `parent_credit_order_id`; dat is nu `credit_for_order_id`.

## v4.222.0 - 2026-11-23

### Added
- Codeformaat van verkochte cadeaubonnen instelbaar: `giftcard_code_length` (6 t/m 32) geeft een code van zoveel tekens zonder streepje, bijv. voor fysieke kaarten met 6 codevakjes. Niet gezet blijft het formaat `XXXX-XXXX`.
- `giftcard_code_prefix` met de waarde `none` geeft codes zonder voorvoegsel. Leeg valt nog steeds terug op `GC-`.

### Changed
- De controle of een nieuwe boncode al bestaat is nu hoofdletterongevoelig (ook tegen gewone kortingscodes).

## v4.221.0 - 2026-11-22

### Added
- Aankooplimiet per klant over eerdere bestellingen: per product aan te zetten ("Ook eerdere bestellingen van dezelfde klant meetellen"). Betaalde bestellingen tellen mee, herkend op e-mailadres, afleveradres (postcode + huisnummer) en/of IP-adres, optioneel pas vanaf een datum. Wordt bij het afrekenen gecontroleerd.
- Aankooplimiet voor alle varianten samen ("Limiet geldt voor alle varianten samen"): de limiet gold per variant, waardoor je bijv. maat M en L van dezelfde actiebox samen kon kopen.
- Checkout-templates: Apple Pay wordt alleen getoond in browsers die het ondersteunen.

## v4.220.0 - 2026-11-22

### Added
- Bestellingen on hold zetten: de bestelling mag (nog) niet uitgeleverd worden, bijv. omdat je wacht op een reactie van de klant. Losse vlag (`on_hold_at`, `on_hold_reason`, `on_hold_by`) naast de fulfilmentstatus, die blijft staan. Logt in het orderlogboek en vervalt automatisch zodra de bestelling verzonden of afgehandeld is. Alleen een waarschuwing, niets wordt geblokkeerd.
- CMS: knop en banner op de orderpagina, rij-actie, kolom en filter in de orderlijst en bij openstaande bestellingen.
- App-API: `POST orders/{order}/hold` (`on`, `reason`), velden `on_hold`/`on_hold_reason` (plus `on_hold_at`/`on_hold_by` op het detail) en filter `on_hold` op `/orders` en `/open-order-products`.
- Openstaande bestellingen: zoeken op productnaam vindt ook de gekozen product-extra's (naam en waarde), in het CMS en de app-API.

## v4.219.1 - 2026-11-21

### Changed
- App-API openstaande bestellingen: met het filter `stock_combo` (voorraad bij bestellen / nu) staan prioriteit-orders (o.a. bol) niet meer vast bovenaan; dan telt alleen de gekozen sortering.

## v4.219.0 - 2026-11-21

### Added
- App-API openstaande bestellingen (`/open-order-products`): per regel `stock_status_now` (voorraad nu voor die regel), sortering `sort=stock_combo` en filter `stock_combo=out_in,in_in,in_out,out_out` op de combinatie van voorraad bij bestellen en voorraad nu. Voorraad nu: de fysieke voorraad (huidige voorraad plus de al afgeboekte open aantallen) wordt oudste bestelling eerst over de open regels van het product verdeeld; zonder voorraadbeheer telt de handmatige voorraadstatus. Sorteervolgorde: niet op voorraad besteld en nu wel, op voorraad besteld en nog steeds, op voorraad besteld en nu niet, niet op voorraad besteld en nog steeds niet; onbekend onderaan.

## v4.218.0 - 2026-11-21

### Added
- Openstaande bestellingen: de kolom "Voorraad bij besteldatum" is sorteerbaar. Binnen de status bij bestelling wordt gesorteerd op de voorraad nu (met voorraadbeheer: voorraad 0 of meer, want openstaande bestellingen zijn al afgeboekt; zonder voorraadbeheer: de handmatige voorraadstatus). Oplopend: niet op voorraad besteld en nu nog niet, niet op voorraad besteld en nu wel, op voorraad besteld en nu niet, op voorraad besteld en nu wel. Regels zonder status staan altijd onderaan.

## v4.217.1 - 2026-11-20

### Added
- De backfill van `stock_status_at_order` draait nu eenmalig automatisch bij deploy via een migratie (`2026_11_20_130000_backfill_order_product_stock_status`), zodat bestaande orders meteen een status krijgen zonder de artisan-command handmatig te draaien. Idempotent (alleen rijen zonder waarde) en best-effort via de opgeslagen `is_pre_order`-vlag. De command `dashed:backfill-order-product-stock-status` blijft bestaan voor een `--dry-run` of een herberekening (`--all`); de kernlogica is nu gedeeld (`BackfillOrderProductStockStatus::backfill()`).

## v4.217.0 - 2026-11-20

### Added
- Order-regels leggen nu vast of het product op voorraad was op het moment van bestellen, via het nieuwe nullable veld `stock_status_at_order` op `dashed__order_products` (`in_stock` = het volledige bestelde aantal was direct leverbaar, `out_of_stock` = (deels) backorder/pre-order, `null` = onbekend of geen voorraadbeheer). Wordt automatisch gevuld bij het aanmaken van elke order-regel (`OrderProduct::creating`) op basis van de live productstand, consistent met de bestaande `is_pre_order`-check.
- `Order::stockStatusAtOrderSummary()`: samenvatting op orderniveau (`all_in_stock` / `partial` / `none_in_stock` / `null`) over de regels met voorraadbeheer.
- Filament orderdetail: badge per productregel ("Op voorraad" / "Niet op voorraad") plus een samenvattingsbadge in de orderkop; ook een kolom "Voorraad bij besteldatum" op de pagina Openstaande bestellingen (verborgen op de gegroepeerde tabs).
- Mobiele API: `stock_status_at_order` op de order-productregel (orderdetail) en op de openstaande-bestel-producten-lijst, plus `stock_summary` op het orderdetail.
- Artisan-command `dashed:backfill-order-product-stock-status` om bestaande orders best-effort te vullen op basis van de opgeslagen `is_pre_order`-vlag (pre-order -> `out_of_stock`; niet-pre-order bij een voorraadbeheer-product -> `in_stock`; de rest blijft `null`/onbekend). Opties `--dry-run` en `--all`. Er is geen voorraadhistorie, dus historische reconstructie is bewust best-effort en vult nooit een gegokte waarde in.

## v4.216.2 - 2026-11-20

### Fixed
- Een gewijzigde bestelling telde op meer plekken nog dubbel. `Order::isPaid()` laat nu zelf de vervangen order van een wijziging weg (`withoutReplacedOrders()`), dus ook wat `isPaid()` direct leest telt goed, zoals de omzet-API van een klantproject. `isReturn()` en `isPaidOrReturn()` laten de creditfactuur van zo'n wijziging weg, zodat het verschil niet naar het retourcijfer of de omzetlijn schuift; een retour van vóór de wijziging telt gewoon mee. Ook inkoopadvies, de rapporten, het klantprofiel en de klantenlijst in de app. Het financiële rapport, de orderexport en de globale zoekfunctie tonen nog alle orders (`Order::PAID_OR_RETURN_STATUSES`). `countsAsRevenue()` is nu gelijk aan `isPaid()`.

## v4.216.1 - 2026-11-20

### Fixed
- Omzet telde een gewijzigde bestelling dubbel: bij een wijziging met creditfactuur bleef de oude order op betaald staan naast de vervanger (die dezelfde orderdatum houdt). Nieuwe scope `Order::countsAsRevenue()` (betaald en niet vervangen) in de omzetwidgets (dag/maand/jaar/totaal/periode, grafiek, doelen, product-/groep-/kortingstabellen), `OrderStatistics`, `OrderLineQuery` (verkoopanalyse), `InsightsService` (mobiele app), dagbriefing, samenvattingen en de AI-omzettools. Creditfacturen worden nog steeds niet van de betaalde omzet afgetrokken.

## v4.216.0 - 2026-11-20

### Added
- Mobiele API (bestellingdetail): het veld `amounts.discount_code` met de gebruikte kortingscode (uit de `discountCode`-relatie, null zonder korting), zodat de app bij Bedragen kan tonen welke code is ingezet.

## v4.215.0 - 2026-11-20

### Added
- Aurora-dashboard (alleen met de Aurora-stijl): KPI-rij met vergelijking met de vorige periode, omzetontwikkeling, omzet per verkoopkanaal, recente bestellingen, en prioriteiten (deadlines, prioriteitsorders, labels met fouten, te verwerken, retouraanvragen, offertes).
- Bestellingenlijst: tabs Alle, Nieuw, Inpakken, Verzenden, Afgerond en Retouren met tellers, hoofdfilters boven de lijst, filter op verzendmethode, knop Exporteren en een werkvoorraad-widget. Standaard 25 per pagina.
- Bestelpagina in Aurora-opmaak: stappenbalk, producten, betaling en verzending als kaarten, klantgegevens, snelle acties, documenten en een tijdlijn met filters.

### Changed
- Vereist dashed-core ^4.121.

## v4.214.0 - 2026-11-19

### Added
- Eigen productreviews met een verzoekmail na levering, moderatie, en `aggregateRating` in het productschema; productvragen met antwoordmail en FAQ-schema. Standaard uit.
- Opnieuw bestellen (account en mail), een klantprofiel (klant 360°) met secties per pakket, en een verwijsprogramma met kortingscodes. Standaard uit.
- Doelgroepen naar Meta (Custom Audiences) uit nieuwsbrieflijsten, segmenten en prijsgroepen. Standaard uit.
- Rapportbronnen (bestellingen, orderregels, klanten, retouren), de tevredenheidsvraag na levering, ingeplande en bulkwijzigingen voor producten, en AVG-providers.

### Fixed
- Terug op voorraad: taal van de klant, geen dubbele mails, niet-publieke producten wachten, varianten volgen, en opruimen via de bewaartermijn.
- Gratis-verzendbalk: verborgen zonder gratis verzending, drempel per site, vergelijking met de orderwaarde zoals de checkout.

## v4.213.0 - 2026-11-19

### Added
- Cookietoestemming (dashed-cookies, via `ConsentGate` in dashed-core 4.115): met de banner aan gaan Contact, ViewContent, AddToCart, InitiateCheckout en de ordertracking alleen met marketingtoestemming naar de Meta Conversions API, beslist in het verzoek van de bezoeker. `MarketingConsent` is daarvoor de ene plek.
- De checkout legt de keuze vast op de order (`attribution_extra['consent']`); het Purchase-event uit de betaalwebhook slaat over bij marketing nee. Zonder momentopname (oude orders, proforma, offerte, kassa) werkt het zoals voorheen. De bestelpagina toont de keuze onder Attributie.

### Changed
- Klik-ID's van advertenties (gclid, gbraid, wbraid, fbclid, msclkid, ttclid) en de fbclid in de sessie worden met de banner aan alleen met marketingtoestemming bewaard; UTM, landingspagina en verwijzer blijven. Zonder toestemming bewaart de ordertracking ook geen `_fbp`, `_fbc` en user agent meer.

## v4.212.0 - 2026-11-19

### Added
- Mobiele API: sorteren op "eerst leveren" (deadline). `GET orders?sort=deadline` en `GET open-order-products?sort=deadline` (ongegroepeerd) sorteren nu op de effectieve verzend-/leverdeadline (leverdatum, anders verzenddatum) oplopend, met orders zonder deadline achteraan; prioriteit-orders blijven bij open-order-products bovenaan. Zo kan de app in Bestellingen en Openstaande bestellingen op deadline sorteren.

## v4.211.0 - 2026-11-19

### Added
- Mobiele API: de open-orderregels (`GET open-order-products`, ongegroepeerde weergave) sturen nu per regel de verzend-/leverdeadline mee (`ship_by_date`, `deliver_by_date`, `deadline_source`, `deadline_label`, `deadline_urgency`), zodat de app in het tabblad Openstaande bestellingen dezelfde deadline-chip kan tonen als in de andere orderlijsten. Een extra query per pagina; de gegroepeerde weergaven blijven ongewijzigd.

## v4.210.0 - 2026-11-18

### Added
- **Belgische adressen aanvullen.** Nieuwe instelling `checkout_belgian_addresses` (Instellingen > Checkout, standaard uit). Aan: bij een Belgische postcode vult de checkout (`Checkout::updateAddressByApi()`/`updateInvoiceAddressByApi()`, nooit over een al ingevulde plaats) en de kassa de gemeente in, en het straatveld stelt straten binnen de postcode voor terwijl de klant typt.
- Data uit de gratis BeSt Address open data van BOSA (Vlaanderen, Brussel en Wallonië, nl/fr/de) in de nieuwe tabellen `dashed__belgian_streets` en `dashed__belgian_postcodes`, via `Services\Address\BelgianAddresses` en het commando `dashed:import-belgian-addresses` (`--file=` voor lokale zip/csv). De planner importeert vanzelf zodra een site de instelling aan heeft (binnen een dag) en ververst maandelijks; een lege of kapotte download vervangt nooit een werkende set.
- Route `GET /ecommerce/address/belgian-streets?postcode=&q=&locale=` (`dashed.frontend.address.belgian-streets`, zonder sessie, throttle 90/min) en het Blade-component `<x-dashed-ecommerce-core::frontend.checkout.belgian-street-suggestions>` dat een straatveld omhult (combobox met toetsenbord en ARIA); het standaard checkout-template gebruikt het voor bezorg- en factuurstraat.
- `AddressLookup::lookup()` heeft een optionele derde parameter `$country`; bij België geeft hij alleen de gemeente. De kassa geeft het land mee en toont Belgische straten als datalist.

## v4.209.0 - 2026-11-18

### Added
- **Bijbestellen (order add-ons).** Een klant kan na een betaalde bestelling nog producten bijbestellen die in dezelfde doos meegaan, zonder verzendkosten. Een bijbestelling is een gewone betaalde order met een eigen factuur, gekoppeld via de nieuwe tabel `dashed__order_add_ons` (`linked` of `separate` met reden); aanbod, mails en kliks staan in `dashed__order_add_on_offers`. Order-relaties `addOnLink()`, `addOnOrders()`, `isAddOnOrder()` en `addOnParent()`.
- Instellingen per site onder Instellingen > Bijbestellen (`Classes\OrderAddOns\Settings`): aan/uit (standaard uit), fulfillmentstatussen waarin bijbestellen nog kan, maximaal aantal uur, mailvertraging, mail-cooldown en de ingangen (bedankpagina, bevestigingsmail, herinneringsmail, ordertracker).
- Aanbod en voorstellen (`Classes\OrderAddOns\Offer`, `Suggestions`) met uitbreidingspunten `OrderAddOns::rejectOrderUsing()`, `excludeProductUsing()` en `suggestProductsUsing()`; `ShoppingCart::addShippingOrderValueResolver()` als keten naast het bestaande `resolveShippingOrderValueUsing()`.
- Bijbestelmodus in de checkout (vaste klant- en adresgegevens van de hoofdorder, alleen de gratis verzendmethode) en de `Linker`: een betaalde bijbestelling gaat stil naar afgehandeld (geen klantmail, geen statusevent, geen eigen verzendlabel bij Veloyd/MyParcel); is de hoofdorder al weg of wordt die geannuleerd, dan gaat de bijbestelling los (`separate`) met een melding aan het team. Track & trace van de hoofdorder wordt gekopieerd; "order wijzigen" verhuist de koppeling mee.
- Klantingangen: signed route `GET /bijbestellen/{order}` (`dashed.frontend.order-add-ons.show`), blokken voor bedankpagina, winkelwagen/checkout en ordertracker, e-mailblok `order-add-on-offer` in de bevestigingsmail en de herinneringsmail via `dashed:order-add-ons-mails`.
- CMS: opvallende oranje melding bovenaan de order. Op de hoofdorder "Let op: verzenden mét bijbestelling #Y" per bijbestelling, met de productregels (aantal, naam, opties/SKU) en "N extra items in deze doos"; op de bijbestelling "Bijbestelling bij #X: wordt meegestuurd in dezelfde doos, geen eigen verzendlabel", of "Losse zending (reden)". Badgekolom "Bijbestelling" in de orderlijst ("+ bijbestelling" / "Bijbestelling bij #X"), eager-loaded via `Classes\OrderAddOns\Display::eagerLoadForList()`.
- Pakbon: de hoofdorder toont bovenaan een omkaderde notitie en de regels van de bijbestellingen ("+ Bijbestelling #Y: ..."); de bijbestelling zelf meldt dat hij meegaat. Teksten via Translation-tag `bijbestellen`. `Classes\OrderAddOns\PackingSlip::forget($order)` wist de bewaarde pakbon-PDF bij koppelen of los zetten.
- Mobiele API: blok `add_on` op order-detail (`add_on_orders: [{id, invoice_id, items_count, products: [{name, quantity, sku}]}]`), compacte order en orderlijst (`add_on_orders_count`), plus `add_on_for: {id, invoice_id, status}` op een bijbestelling. Eager-loaded in de lijst.

## v4.208.0 - 2026-11-18

### Added
- Verzendvorm per order: nieuwe `Classes\ParcelType` bepaalt of een order een Pakket, Brievenbus, Brief, Stamp, Pallet, Klein pakket, Ophalen, Digitaal of Onbekend is. Volgorde: ophalen (verzendmethode `take_away`), alles digitaal, app-overrides (`ParcelType::overrideUsing()`), het laatste opgeslagen verzendlabel (Veloyd/MyParcel, als dat pakket geladen is), carrier-berekening (`ParcelType::computeUsing()`), anders Onbekend. `ParcelType::carrierCodeFor()` geeft de vervoerderscode (1 t/m 6) voor labels.
- CMS: groot gekleurd blok "Verzendvorm" bovenaan de orderpagina, badgekolom "Verzendvorm" in de orderlijst (relaties eager-loaded) en een dik omkaderde regel "VERZENDVORM: ..." bovenaan de pakbon.
- Mobiele API: `parcel_type` (`key`, `code`, `label`) op de order-detail, de compacte order en de orderlijst. `shipping_method` in het detail begint nu met de verzendvorm ("BRIEVENBUS · Gratis verzending"), behalve bij een onbekende verzendvorm; de kale naam staat in het nieuwe `shipping_method_name`.

### Changed
- Verzendlabels: zonder gekozen pakkettype gebruiken de app-endpoints (`create-label`, bulk) en de automatiseringsactie nu de verzendvorm van de order in plaats van de landstandaard; `label-options` zet die ook als standaard in het formulier. Valt terug op de landstandaard als de verzendvorm geen vervoerderscode heeft.
- Een echt aangemaakt label (shipment_id of geprint) toont zijn eigen pakkettype, vóór app-overrides.
- Pakbon downloaden rendert de PDF altijd opnieuw (`createPackingSlip(force: true)`), zodat de verzendvorm erop actueel is. Creditorders krijgen geen verzendvorm-regel.

## v4.207.0 - 2026-11-18

### Added
- **Checkout-validatie overschrijfbaar.** `Checkout::submit()` bouwt zijn validator via `makeCheckoutValidator()` met de nieuwe beschermde methodes `validationMessages()` en `validationAttributes()` (standaard `[]`, dus Laravels standaardteksten) als 3e/4e argument. `shouldShowValidationToast()` (standaard `true`) bepaalt of een mislukte validatie de eerste fout als melding en `showAlert` toont; met `false` geeft `submit()` `null` terug zodat een project de fouten inline kan tonen. Uitval wordt in beide gevallen vastgelegd; de aanbetaling-check toont altijd een melding.

## v4.206.0 - 2026-11-18

### Added
- Mobiele API: elke orderlogregel krijgt nu een `label` (dezelfde leesbare Nederlandse zin als het CMS-logboek, inclusief de naam of "Systeem" ervoor) en `user_name` (wie de regel aanmaakte, of `null` bij een systeemregel). De app toont daarmee dezelfde zinnen en auteur als het CMS in plaats van ruwe tags. Rendert via `OrderLog::tag()`, met user+order eager-loaded en `tag()` in een try/catch zodat een rotte logregel de order-endpoint nooit kan laten crashen.

## v4.205.1 - 2026-11-17

### Fixed
- Productenlijst liep in de browser vast (tabel bleef op "Loading..." en de tab reageerde niet meer) sinds de losse widget "Producten zonder EAN" uit v4.203.0. De teller staat nu als tweede stat in de bestaande widget naast "Producten niet voorradig"; `ProductWithoutEanStat` is verwijderd.

## v4.205.0 - 2026-11-17

### Added
- **Labelfouten zichtbaar met fixvoorstel.** `Services\Shipping\LabelProblems`: `CarrierErrorParser` maakt van een Veloyd-, PostNL- of MyParcel-fout een Nederlandse oorzaak per veld, `AddressSuggester` zoekt voor Nederlandse adressen een voorstel bij PDOK (gecachet, ook mislukte aanvragen kort), `LabelProblemDetector` vindt het label met een probleem (niet bij afgehandelde of verzonden orders, niet als er een PDF is) en `LabelProblemFixer` past het verzendadres aan en vervangt het label (vereist dashed-ecommerce-veloyd of -myparcel ^4.18).
- CMS: melding bovenaan de order met oorzaak en knop "Wijzig naar ... en maak nieuw label", en het filter "Labels met problemen" in de orderlijst.
- Mobiele API: `label_problem` op de order, `error` en `error_cause` per label, `POST orders/{order}/label-problem/fix`, filter `label_problem=1` en `has_label_problem` in de lijst.
- Push `order.label_failed` bij een nieuwe labelfout (een keer per dag per fout).
- Migratie `clear_label_errors_with_pdf`: wist oude fouten bij labels die wel een PDF hebben.

### Changed
- Printwachtrij: een verzendlabel dat niet opgehaald kan worden geeft een 422 met de oorzaak ("Label kon niet worden opgehaald: ...") in plaats van een kale 404; de daemon-melding "PDF fetch HTTP 422" overschrijft die oorzaak niet meer. `label-url` geeft dan ook een 422 met de oorzaak.
- Checkout: Nederlandse postcodes moeten de vorm 1234 AB hebben en worden zo opgeslagen, Belgische postcodes 4 cijfers.
- Een oude labelfout wordt gewist zodra een ander label van dezelfde order een PDF krijgt.

## v4.204.1 - 2026-11-17

### Fixed
- GS1-run: "Producten uitvinken" heet nu "Producten aan- of uitvinken" en toont ook de uitgesloten producten (uitgevinkt), zodat je ze daar weer kunt aanvinken.
- GS1-voorbeeld: ruimte tussen GTIN en productnaam.

## v4.204.0 - 2026-11-17

### Added
- GS1-run, Voorbeeld: per product een knop "Uitsluiten" (ook bij plaatshouders en producten die op velden wachten) en een knop "Producten uitvinken" met een lijst om aan of uit te vinken. Uitsluiten zet `gs1_excluded` op het product, dus het blijft ook bij volgende runs uitgesloten. Onderaan het voorbeeld staan de uitgesloten producten met "Weer meenemen".

### Changed
- `Gs1Assigner::plan()` slaat ook vaste koppelingen (naam-match, wees koppelen) over voor uitgesloten producten of groepen.

## v4.203.0 - 2026-11-17

### Added
- Productenlijst: stat-widget "Producten zonder EAN" (alle producten met lege of ontbrekende EAN) naast "Producten niet voorradig", met een bijbehorende filter "Zonder EAN" waar de widget naartoe linkt.

## v4.202.1 - 2026-11-16

### Fixed
- `PrivatizeProductExtraFiles` verwijderde het oude publieke bestand nooit: de controle "wijst er nog een orderregel naar" zocht op de bestandsnaam, die als `value` in dezelfde orderregel blijft staan. Hij zoekt nu op het hele oude pad.

## v4.202.0 - 2026-11-16

### Added
- Het taakcentrum (het tabje Bezig) toont nu ontbrekende variaties aanmaken, de imports (EAN-codes, prijzen per gebruiker per product en per categorie, producten bewerken), prijzen herberekenen, prijzen bijwerken na een kortingscode (gegroepeerd), de nachtelijke voorraad- en verkoopronde, abonnementen terugvullen, facturen privé zetten en de volledigheid van producten.

### Fixed
- Bij Prijzen per gebruiker startte de knop "Categorieën" de productimport; hij start nu `ImportPricesPerUserPerCategory`.
- Meta Conversions API: de instellingenpagina vertaalt zijn titel en de eventfilter leest de namen uit `MetaCapiEvent::EVENT_NAMES`.

## v4.201.0 - 2026-11-16

- Migratie `privatize_product_extra_files`: verhuist bij de deploy (queued job, alleen in productie) bestanden bij product-extra's in orders naar de privé opslag. Handmatig: `php artisan dashed-ecommerce:privatize-product-extra-files [--now]`. Vereist dashed-core ^4.110.

## v4.200.0 - 2026-11-16

- Bestanden bij product-extra's gaan privé via dashed-core `PrivateUploads` (DigitalOcean-disk waar die er is). `ProductExtraFile::adminUrl()` geeft een tijdelijke gesigneerde link. Vereist dashed-core ^4.109.

## v4.199.0 - 2026-11-15

- `ProductCartActions::acceptsGuestUpload()`: met de uploadpoort van dashed-core mogen bezoekers alleen uploaden naar `files.{extraId}.value` van een product-extra van het type bestand.

## v4.198.1 - 2026-11-15

### Added
- **Contact via de Conversions API.** Elk verstuurd dashed-forms-formulier (`FormSubmitted`) gaat als `Contact` naar Meta, met alleen het gehashte e-mailadres en de formuliernaam. Het event-ID gaat via de Livewire-payload naar de pixel voor ontdubbeling. Schakelaar per site `meta_capi_event_contact` (standaard aan zodra de Conversions API aan staat, net als de andere browser-events). Vereist dashed-forms >= 4.12.5 en dashed-core >= 4.107.1 voor de ontdubbeling.

## v4.198.0 - 2026-11-15

### Added
- **Klantnotities + vrije-tekst tags (mobiele API).** Klanten zijn een aggregatie van bestellingen op e-mailadres (geen los klant-model), dus een notitie + tags hangen aan `(site_id, email)` in de nieuwe tabel `dashed__customer_annotations` (los model `CustomerAnnotation`). `CustomerController` krijgt `annotation()` / `saveAnnotation()`, en `profile()` levert de annotatie mee. Routes `customers/annotation` (GET `orders.read`, PUT `orders.write`). Tags zijn vrije tekst met suggesties uit eerder gebruikte tags.
- **Betaallink/-herinnering sturen (mobiele API).** Nieuw endpoint `POST orders/{order}/payment-link` (`orders.write`) dat de klant een betaallink mailt voor het openstaande bedrag. Hergebruikt de Filament `SendPaymentLinkAction` (concept-activatie + factuur identiek aan het CMS) en legt een orderlog vast. Bedrag + e-mailadres zijn optioneel te overschrijven.

## v4.197.1 - 2026-11-15

### Fixed
- **Openstaande bestellingen: sorteren op Deadline, Voorraad en Order origin gaf een fout.** De sorteer-closures vroegen `$dir`, terwijl Filament de richting als `$direction` doorgeeft ("[$dir] was unresolvable").

## v4.197.0 - 2026-11-15

### Added
- **Openstaande bestellingen: deadline.** Kolom "Deadline" (zelfde badge, kleur en tooltip als in de orderlijst, "Bol " ervoor bij een Bol-deadline), sorteerbaar met regels zonder deadline onderaan, en filter Deadline (te laat, vandaag, morgen, vandaag of eerder). Niet zichtbaar op de gegroepeerde tabbladen. `OpenOrderProductsTable::orderByDeadline()` en `filterDeadline()` werken via een gecorreleerde subquery (`DEADLINE_SQL`), zodat tabs met eigen joins blijven werken.

## v4.196.0 - 2026-11-14

### Changed
- **Verlaten-wagen-flows: één actieve flow per trigger.** Er kunnen nu meerdere flows tegelijk aan staan, zolang ze geen trigger delen. Activeren (knop "Activeren", aanmaken of opslaan met "Actieve flow" aan, `AbandonedCartFlow::activate()`, `createDefault()`) zet alleen andere actieve flows uit die minstens één trigger delen (`deactivateOverlappingFlows()`); daarvoor ging elke andere flow uit. De engine kiest per trigger de actieve flow met `AbandonedCartFlow::getActiveFor($trigger)` (wagen met e-mail, geannuleerde bestelling, verlanglijst, "Toepassen op bestaande"); staan er door oude data twee aan voor dezelfde trigger, dan schrijft alleen de oudste in. `getActive()` blijft bestaan (eerste actieve flow). De standaardflow krijgt trigger `cart_with_email`. Helptekst en tip aangepast.

## v4.195.1 - 2026-11-14

### Fixed
- **Product en productgroep bewerken gaf een 500** ("Cannot access trait constant AddsNewImages::NEW_IMAGES_DIRECTORY directly"): het uploadveld "Nieuwe afbeeldingen" las de constante via de trait, wat PHP niet toestaat. Leest hem nu via `EditProduct`.

## v4.195.0 - 2026-11-14

### Changed
- **Leverdatum is leidend in de deadline.** Heeft een order een uiterste leverdatum, dan tonen orderlijst, orderdetail, pakbon en app die ("Uiterlijk geleverd …"); de verzenddatum alleen als er geen leverdatum is (Etsy). Sorteren en filteren volgen dezelfde datum.

## v4.194.0 - 2026-11-14

### Changed
- **Vaste korting en promobon: één kortingsbedrag met 21% btw eraf.** Een kortingscode met een vast bedrag en een promobon (cadeaubon die niet verkocht is) werden naar verhouding van de omzet over alle btw-tarieven verdeeld, waardoor een bon die tegen 21% verkocht was deels tegen 9% werd weggerekend. Nu haalt het gebruikte bedrag 21% btw van de order af (onder OSS het standaardtarief van het land); de btw van de producten blijft staan. Geldt in de webshop (`CartHelper`), de kassa (de korting wordt niet meer over de regels verdeeld), order wijzigen (`OrderTotalsCalculator`), `OssVat::recalculateOrderVat()`, creditorders, de verzamelfactuur (`VatBreakdown`) en de financiële rapportage. Een negatieve btw (korting op alleen 9%-producten) blijft staan in plaats van naar 0 te klemmen. Verkochte cadeaubonnen blijven betaalmiddel zonder btw-effect. `DiscountCode::AMOUNT_DISCOUNT_VAT_RATE` en `DiscountCode::amountDiscountVat()`.
- **Verzendkosten-btw naar verhouding van de omzet per tarief** (nieuw: `Classes\ShippingVat`), in plaats van een gemiddeld tarief per stuk. Webshop, kassa (was vast 21%), proforma (was vast 21%), order wijzigen, OSS-herberekening, creditorders (ook de inhoudingsregel bij gratis verzending) en de verzamelfactuur rekenen hetzelfde; er ontstaat geen niet-bestaand tarief (bijv. 15%) meer in de uitsplitsing. `getVatRateForShippingMethod()` geeft het gemiddelde tarief alleen nog ter informatie voor de verzendregel.
- **Btw-totaal = som van de afgeronde bedragen per tarief** op de order, de kassaorder, proforma's en creditorders (nieuw: `Classes\OrderVat`), zodat factuur en boekhouding nooit een cent verschillen.
- **Nieuwe kolom `dashed__orders.vat_calculation`** (migratie): met welke rekenregels een order is gemaakt (`Order::VAT_CALCULATION`, `usesCurrentVatCalculation()`). Orders van vóór deze versie houden in de verzamelfactuur, bij creditering en in de rapportage hun oude verdeling, zodat een al aangegeven periode bij opnieuw exporteren niet verandert. Een creditorder neemt de versie van zijn originele order over; `OrderTotalsCalculator` zet een herberekende order op de huidige versie.

### Fixed
- `CartHelper::setTaxPercentages()` trok bij een vaste korting en gemengde tarieven de volle korting van élk tarief af (dubbele loop) en gaf elk tarief de volle verzendkosten-btw: de uitsplitsing telde dan niet op tot het btw-totaal.
- Prijzen exclusief btw: de btw over een vaste korting ging twee keer van het totaal af.
- `Order::getDiscountTaxAttribute()` gaf door een rekenfout de volledige btw van de order terug; de bruto omzet in de financiële rapportage (ook de `PrintController` van webshops die hem gebruiken) was bij orders met korting te laag.
- Creditorders: `number_format()` in de btw-uitsplitsing gaf vanaf € 1000 een string met duizendtalscheiding; de teruggedraaide korting werd tegen een gemiddeld tarief per stuk gerekend en de uitsplitsing naar aantallen herverdeeld.
- `OrderTotalsCalculator` rondde tarieven af op hele getallen (OSS 25,5% werd 26%).
- Een conceptorder uit de kassa kreeg geen btw-uitsplitsing per tarief mee; een betaalde proforma had alleen de verzendkosten in zijn uitsplitsing.
- Kassa: een verkochte bon en een promobon werden bij het afrekenen samengevoegd, waardoor saldo van de ene soort als de andere ging tellen. Alleen bonnen van dezelfde soort gaan nog samen; elke bon wordt afgeboekt.
- Verzamelfactuur: een in de kassa verzilverde verkochte bon (die de kassa van het ordertotaal aftrekt) telt weer als omzet in de btw-tarieven en niet als korting.

## v4.193.0 - 2026-11-14

### Added
- **Verzenddeadline op orders.** Kolom Deadline (sorteerbaar, filter te laat/vandaag/morgen) in de orderlijst, deadline in de kop van de order met de actie "Deadline aanpassen" (handmatig, wordt nooit automatisch overschreven), op de pakbon en in de mobiele API (`ship_by_date`, `deliver_by_date`, `deadline_source`, `deadline_label`, `deadline_urgency`).

## v4.192.0 - 2026-11-14

### Added
- **Orders filteren op toegewezen medewerker.** `OrderController@index` accepteert `assigned_to_me` (de ingelogde gebruiker) en `assigned_to_user_id`; `OrderSummaryResource` geeft `assigned_user` terug (eager-loaded `assignedUser:id,name`), zodat de app-lijst een assignee-badge toont en op "aan mij toegewezen" kan filteren.

## v4.191.0 - 2026-11-13

### Added
- **Omzet per kanaal in de app.** Nieuw read-only endpoint `GET statistics/channel-breakdown` (`ability:dashboard.read`): betaalde omzet + aantal orders per `order_origin` per periode (default deze maand), site-gescoped. Voedt de sectie "Omzet per kanaal" op het inzichten-scherm.
- **Order toewijzen aan een medewerker.** Migratie `add_assigned_to_user_id_to_orders` (nullable, geen foreign key), relatie `Order::assignedUser()`, `assigned_user` in de mobiele `OrderResource`, en `POST orders/{order}/assign` (`ability:orders.write`) om een order aan een gebruiker te koppelen of de toewijzing te wissen.

## v4.189.0 - 2026-11-13

### Added
- **Klant-tijdlijn in de app.** Het mobiele `customers/profile`-endpoint geeft nu een read-only `timeline`: een aflopend-chronologische samenvoeging van order-plaatsingen en orderlog-events over de bestellingen van de klant (max 60). Read-only aggregatie, geen schema-wijziging.
- **Verlaten winkelmandjes / pre-order-uitval.** Nieuw read-only endpoint `GET checkout-abandonments` (`ability:orders.read`): site-gescoped, gepagineerd overzicht van afgebroken checkouts uit `CheckoutAbandonment` (e-mailadres, reden, mandjewaarde, cart-id, tijd), optioneel op `reason` gefilterd.

## v4.188.0 - 2026-11-13

### Added
- **Elke orderactie in het orderlogboek.** Nieuwe tags met Nederlandse tekst in `OrderLog::tag()`: `order.label.created`, `order.label.downloaded`, `order.label.deleted`, `order.label.requeued`, `order.return-label.created`, `order.print.queued`, `order.print.done`, `order.print.failed`, `order.print.retried`, `order.print.cancelled`, `order.details.changed`, `order.manual-payment.registered`, `order.invoice.regenerated`, `order.priority.changed` en `order.sent-to-fulfillment`. Een onbekende tag met een notitie toont nu "<actor> <notitie>" in plaats van alleen de notitie.
- **Printen.** Elke printopdracht met een order logt bij het aanmaken `order.print.queued` (document, printer, kanaal CMS/app/automatisch/kassa) en bij klaar of mislukt een systeemregel met printer en foutmelding. `dashed__print_jobs` krijgt `user_id` en `channel` (migratie `2026_11_13_100000`); het kanaal wordt per aanmaakplek meegegeven of uit de context afgeleid. Direct geprinte facturen, pakbonnen en kassabonnen (`Order::printInvoice/printPackingSlip/printReceipt`) loggen ook; `printReceipt()` neemt optioneel een kanaal. Opnieuw proberen en annuleren van een printopdracht (CMS en app) loggen via `PrintJob::retryByUser()`/`cancelByUser()`.
- Verzendlabel ophalen via de app (`label-url`) logt `order.label.downloaded`.
- Gegevens wijzigen (CMS "Gegevens wijzigen" en de app) logt `order.details.changed` met "Veld: oud -> nieuw" via `OrderLog::logDetailChanges()`; geen regel zonder wijziging.
- Een handmatige betaling logt bedrag en methode (`order.manual-payment.registered`), ook als de status niet verandert. Factuur regenereren (CMS, app-endpoint en app-actie) logt `order.invoice.regenerated`. Prioriteit aan/uit (CMS-tabel, orderpagina en app) logt `order.priority.changed`.
- `OrderLog::createLog()` neemt een optionele `$userId` die voorgaat; `SyncOrderLabelStatusesJob` krijgt het id van wie de knop indrukte.

### Fixed
- Het id van een ingelogde printer (de printer-API authenticeert als `Printer`) werd als `user_id` opgeslagen in orderlogs, track & trace-logs en fulfilment-statuslogs. Alleen een Dashed-gebruiker telt nu (`OrderLog::currentUserId()`); een expliciete systeemregel draagt nooit een gebruiker.
- De app-actie "Verander retourstatus" logt de bekende tag `order.changed-retour-status-to-{status}` (was een onbekende tag) en niets als de status gelijk bleef. "Track & trace toevoegen" via de app en "Markeer als ingepakt" (app-actie en `packed`-endpoint) logden dubbel naast de track & trace- en statusregel.
- De app-actie "Annuleer bestelling" negeerde het vinkje "Klant e-mailen over annulering": `Order::changeStatus('cancelled', true)` geeft de mailvlag nu door aan `markAsCancelled()`.
- Een conceptbestelling die door een betaallink of handmatige betaling op "wacht op betaling" komt, logt dat nu (`order.concept.activated`).
- De snelle acties in de ordertabel zetten fulfilment- en retourstatus nu via `changeFulfillmentStatus()` en met een retourstatuslog, in plaats van stil op te slaan.

## v4.187.0 - 2026-11-12

### Added
- **Winkelwagen naar de kassa.** Op een webshop-winkelwagen in het CMS (Winkelwagens, zowel de lijst als de detailpagina) staat de knop "Naar kassa". Die zet de producten met aantallen en gekozen opties in de kassa van de ingelogde medewerker en opent de kassa, zodat een bestelling van een klant die belt of vastliep in de checkout daar afgemaakt kan worden. Het klantaccount, het e-mailadres en de kortingscode van de wagen gaan standaard mee (per stuk uit te vinken); cadeaubonnen niet. De prijs komt van de kassa zelf (catalogusprijs plus opties), een regel zonder bestaand product wordt een losse regel met de prijs uit de wagen. Een invulveld kent de kassa niet als extra: de meerprijs telt mee en de tekst komt in de regelnaam en de notitie. De wagen van de klant blijft bestaan; wat al in de kassa lag wordt na een bevestiging vervangen. Alleen zichtbaar met toegang tot de kassa, niet op kassawagens en lege wagens. Logica in `Classes\CartToPosService`.

## v4.186.1 - 2026-11-11

### Fixed
- **Mislukte interne orderbevestiging is niet langer onzichtbaar.** `SendInvoiceJob` slikte elke fout bij het versturen van `AdminOrderConfirmationMail`/`AdminPreOrderConfirmationMail` in met een lege `catch`, waardoor een site een maand zonder interne bestelmail (en zonder facturen naar de boekhouding) zat zonder enig spoor. De fout gaat nu naar de foutmelder en komt met bestand en regel als debugregel in het orderlogboek. Elk adres wordt apart afgevangen, zodat een fout bij het ene adres de mail naar het andere niet meer tegenhoudt. Er wordt nog steeds niets doorgegooid: de klantmail is dan al verstuurd.

## v4.186.0 - 2026-11-10

### Added
- **Meta Conversions API: ViewContent, AddToCart en InitiateCheckout.** Naast de Purchase stuurt de server nu ook deze drie events, elk met een eigen schakelaar op Instellingen → Meta Conversions API (standaard aan zodra de Conversions API aan staat). De browserpixel krijgt hetzelfde event-ID mee (`fbq('track', …, {eventID})`), zodat Meta de twee ontdubbelt. Verzenden gaat altijd via `SendMetaEventJob` op queue `ecommerce`, met de klantsignalen van het verzoek zelf (`_fbp`, `_fbc` of fbclid, user agent, IP-adres, pagina-URL zonder querystring, en gehashte e-mail/klant-ID van een ingelogde klant of het adres dat al in de wagen staat). Een fout breekt nooit de wagen, de checkout of de productpagina.
  - **AddToCart**: elk `productAddedToCart` vanuit de shop loopt via `Services\Meta\AddToCartPayload` (productpagina, wagen, wagensuggesties, verlanglijst); de payload krijgt achteraan `metaValue` en `metaEventId`. Kassa, API, Bol, een herstelde wagen en automatische toevoegingen sturen dit event niet en melden dus niets. Een shop met een eigen payload roept `app(MetaBrowserEvents::class)->addToCart($product, $aantal, $stukprijs)` aan en voegt de uitkomst achteraan toe.
  - **InitiateCheckout**: vanuit `Checkout::mount()`, dus één keer per bezoek en niet bij een Livewire-update. Dezelfde wagen met dezelfde inhoud opnieuw openen binnen 30 minuten geeft hetzelfde event-ID terug zonder tweede server-event.
  - **ViewContent**: het event-ID ontstaat in de browser, omdat een productpagina uit de paginacache kan komen. De browser meldt de weergave aan `POST /ecommerce/meta/view-content` (zonder CSRF-token, 120 per minuut per IP-adres); prijs en naam komen van de server. Bots worden overgeslagen op user agent en er gaat één event per bezoeker per product per 30 minuten.
- **Dagtellers in plaats van logregels.** Deze drie events krijgen geen rij per stuk in `dashed__meta_capi_events`. De nieuwe tabel `dashed__meta_capi_event_counts` telt per site, dag en eventsoort hoeveel er verstuurd en mislukt zijn; de logpagina toont de laatste zeven dagen. Een mislukte verzending komt hoogstens één keer per uur per event en status in het log, zonder IP-adres en user agent. Na een storing bij Meta slaat de job twee minuten alles over, zodat de wachtrij niet volloopt.
- De value mode geldt ook voor deze events: `metaValue` in de payloads van `productAddedToCart`, `checkoutInitiated` en `viewProduct` geeft de pixel hetzelfde bedrag als de server.
- `MetaCapiSettings::cached()` (gewone instellingencache, voor veelvoorkomende webverzoeken) en `MetaCapiSettings::fresh()` (één directe query, voor jobs); `for()` blijft zonder cache lezen. `ConversionsApi::sendEvent()` neemt optioneel al gelezen instellingen aan.

### Fixed
- Toevoegen aan de wagen vanuit de wagensuggesties en de verlanglijst stuurde alleen het product mee, waardoor de pixel-, GTM- en TikTok-listener op een lege payload stukliep. Ze sturen nu de volledige payload.

## v4.185.1 - 2026-11-09

### Fixed
- **Kortingscode op een lege wagen bleef niet bewaard.** `dashed:clear-old-carts` gooide elke lege wagen na een dag weg, ook als er al een kortingscode op stond. Een popup zet zijn welkomstcode meestal op een nog lege wagen, dus wie later terugkwam had de code niet meer. Lege wagens met een kortingscode vallen nu onder de gewone regel van een maand.

## v4.185.0 - 2026-11-09

### Added
- **Bestelling van € 0 zonder betaalprovider.** Kost de wagen niets (zonder cadeaubonnen, bijvoorbeeld een gratis pakket), dan vraagt de checkout geen betaalmethode, kiest er ook niet vanzelf een en weigert niet meer met "geen geldige betaalmethode". De order krijgt een betaalde `OrderPayment` van € 0 met psp `free` en betaalmethode Translation `free-order-payment-method` ("Gratis", tag `checkout`) en gaat direct op betaald. Nieuw: `Checkout::$isFreeOrder`, `cartIsFree()` en `orderIsFree()`.

## v4.184.0 - 2026-11-06

### Fixed
- **Kortingscodes.** Prijzen worden doorgerekend nadat Filament de gekoppelde producten en categorieën heeft opgeslagen, inclusief de oude selectie. Een nieuwe code voor gekozen producten kreeg anders geen korting op die producten.
- **Voorraadpopup.** Opslaan stuurt de verwachte voorraad mee en krijgt een 409 als er intussen iets verkocht is.
- **Pincontrole.** Blijft doorgaan bij een 5xx, meldt na vijf fouten om op de terminal te kijken en biedt dan geen knop om opnieuw te pinnen. Mislukt het afronden, dan wordt de claim teruggedraaid.
- +/- op de voorraad telt op in plaats van tekst aan elkaar te plakken.

### Changed
- Filterquery zonder tijdelijke tabel op schijf. Indexen op `dashed__orders.email` en `order_origin`. Taken op een eigen tijdstip per site.

## v4.183.0 - 2026-11-06

### Changed
- **Kassa.** Klassieke kassa meldt wijzigingen nu ook aan het klantenscherm. Zoeken verrijkt pas na 300 ms en vraagt één gebundelde query. Pincontrole wacht op het vorige antwoord, elke 2 seconden, en rondt een betaling atomair af. Klantenscherm houdt zijn gegevens bij een storing en herlaadt na een verlopen sessie. Nette route `/update-product-info`, de oude blijft werken. Minder queries in `calculatePosCartTotals`.
- **Geplande taken.** `hasWork()` op verlopen globale kortingscodes, verlaten winkelwagens, printwachtrij, oude orders, automatiseringen, voorraadmelding en omzetalarm. Terug-op-voorraad elk uur, oude winkelwagens dagelijks, printlabeljob alleen met de instelling aan.
- **Productjobs.** `UpdateProductInformationJob` is uniek per groep en schrijft een feedregel alleen als de inhoud veranderde, zodat de feed niet onnodig opnieuw wordt opgebouwd. `calculatePrices()` wist de prijsmemo. Flowmails laden afgeronde inschrijvingen niet meer elk uur.

## v4.182.0 - 2026-11-06

### Changed
- **Klantenscherm kassa veel lichter.** `x-init="init()"` bovenop Alpine's eigen `init()` startte twee timers: 2 verzoeken per seconde per scherm (De Maanvis: 7.200 per uur, 62% van de PHP-tijd). Het scherm ververst nu elke 3 seconden zolang er iets verandert en daarna elke 15, pauzeert op de achtergrond, en wacht op het vorige antwoord. De kassa in dezelfde browser meldt een wijziging direct via `BroadcastChannel`.
- Het klantenscherm krijgt een eigen antwoord (`retrieveCustomerDisplay`) zonder betaalmethodes en verzendadvies, en past bij uitlezen geen kortingscode meer toe. De mobiele API houdt `retrieveCartForCustomer`.
- `print-queue:retry-failed` start alleen nog een proces als er een mislukte printopdracht klaarstaat.

## v4.181.0 - 2026-11-06

### Added
- **Fulfilmentstatus na betaling in de kassa.** Bij Instellingen, POS kies je nu met "Fulfilmentstatus na betaling" (`pos_fulfillment_status_after_payment`) welke status een betaalde kassabestelling krijgt, standaard Afgehandeld. Dit vervangt de schakelaar "Bestellingen na betaling automatisch afhandelen"; zolang er niets is opgeslagen geldt die oude schakelaar nog, zodat een winkel die hem uit had staan niet op Afgehandeld terechtkomt.

## v4.180.1 - 2026-11-04

### Fixed
- **Verzendlabels staand naar de printer.** Veloyd levert sinds 1 november liggende A6-labels aan (andere labelgenerator, ander PostNL-klantnummer), en de print-daemon print met een kaal `lp` zonder oriëntatieopties, dus labels die via de app naar een labelprinter gingen kwamen in het verkeerde formaat uit. `PrintQueueController::pdf()` stuurt elk verzendlabel nu door `Classes\PrintQueue\LabelPdfOrientation`, die liggende pagina's een kwartslag naar staand draait; staande labels (MyParcel, oudere Veloyd-labels) gaan byte voor byte ongewijzigd door. De meegeleverde TCPDI-parser roept `die()` aan bij een PDF die hij niet kan lezen, dus hij krijgt alleen een klassieke PDF met een liggende MediaBox en zonder rotatie te zien; mislukt het draaien, dan gaat het origineel door.

## v4.180.0 - 2026-11-04

### Added
- **Verzendkosten terug bij een volledige retour.** "Retour verwerken" crediteerde alleen de productregels, terwijl de klant bij een herroeping van de hele bestelling ook de betaalde verzendkosten terugkrijgt (art. 6:230r BW). Een terugbetaling bij de PSP inclusief verzendkosten paste daardoor op geen creditorder (Pay.nl-melding "niet gekoppeld"). Nieuw: `Services\OrderReturn\ShippingCostsRefund` (volledig terug? welke verzendregel staat nog open, eerdere creditorders tellen mee) en optie `refund_shipping` (standaard aan) in `ReturnProcessor`, in de verwerkmodal als schakelaar "Verzendkosten terugbetalen (€ x)" (alleen zichtbaar bij een volledige retour) en in de API. Een al gecrediteerde verzendregel komt er nooit een tweede keer op.
- **Bestelling annuleren:** de verzendregel heet nu "Verzendkosten terugbetalen" en gaat vanzelf op het open aantal zodra alle producten op hun volle aantal staan (en terug op 0 als dat niet meer zo is); "Alles retourneren" slaat al gecrediteerde verzendkosten over.

## v4.178.5 - 2026-11-02

### Fixed
- **ec-core vraagt nu minimaal dashed-core v4.95.** Zonder ondergrens werkte `composer update dashed/dashed-ecommerce-core` alleen ec-core bij, en dan startte een project met een oudere dashed-core niet meer (`Trait "Dashed\DashedCore\Filament\Concerns\TranslatesPageLabels" not found`, `CMSManager::registerNavigationGroup()` onbekend). v4.95.0 is de laagste versie met alle klassen die ec-core gebruikt (`AnalyzeSeoAction` staat achter `class_exists`); getest met dashed-core v4.95.0.

## v4.178.4 - 2026-11-02

### Fixed
- **Productoverzichten gaven een 500 op servers zonder herkenning van functionele afhankelijkheid** (`SQLSTATE[42000] 1055 'pf.name' isn't in GROUP BY`). De filterquery in `ShowProducts::getFilters()` groepeerde alleen op `pf.id` en `pfo.id`; MySQL zonder primaire sleutel op de tabel en MariaDB weigeren dat onder `ONLY_FULL_GROUP_BY`. Alle geselecteerde kolommen staan nu in de `GROUP BY`; uitkomst ongewijzigd.

## v4.178.3 - 2026-11-02

### Fixed
- **Een categorie zonder subcategorieën had in een andere taal dan de standaardtaal een URL zonder taalprefix.** `ProductCategory::getProductsUrl()` gaf `url('sd/s6')` in plaats van `/en/sd/s6`; die URL kwam via de URL-geschiedenis in redirects en bij Google terecht als 404 (`/sd/s6`, `/v/H`). De taalprefix gaat er nu voor, zoals in `getUrl()`.

## v4.178.2 - 2026-10-31

### Added
- **Kassa: klantaccount ontkoppelen en alle klantgegevens in één keer wissen.** In het venster Klantgegevens staat achter het veld Account een knop "Account ontkoppelen" (alleen als er een account gekoppeld is; de ingevulde gegevens blijven staan tot je opslaat). Onder "Klantgegevens opslaan" staat "Alle klantgegevens wissen": na bevestiging gaan het account, alle naam-, adres- en factuurvelden, de notitie en de extra velden van de bestelling af en wordt dat direct opgeslagen (`POSPage::clearCustomerData()`); het land gaat terug naar het standaardland en de prijsweergave volgt weer de regel zonder klant. In de klassieke en de moderne layout.

## v4.178.1 - 2026-10-30

### Fixed
- **Prioriteit-orders staan in Openstaande bestellingen altijd bovenaan**, ook als je op een kolom sorteert (zoals de mobiele app al deed). Geldt voor de tab per orderregel, de gegroepeerde tabs (een groep met minstens één prioriteit-order gaat voor) en de Excel-export. `OpenOrderProductResource::priorityFirst()` en `PRIORITY_SQL` (gecorreleerde subquery, dus de sorteringen met eigen joins blijven werken).

## v4.178.0 - 2026-10-30

### Changed
- **Een kleine wijziging op een betaalde bestelling maakt geen vervangende bestelling meer.** Verschuift het totaal door een productwijziging met minder dan € 0,10 (`OrderModificationService::SMALL_DIFFERENCE`), dan past de bestelling zichzelf aan: geen vervangende order, geen creditfactuur, geen verrekenbetaling en de betaaldatum blijft staan. Het verschil wordt weggestreept op de duurste gewijzigde regel, zodat het totaal precies gelijk blijft aan wat er betaald is (orderlog `order.modified.small-difference`). Dat geldt ook bij een ander product, een ander aantal of een regel erbij of eraf; was de voorraad al afgeboekt, dan boekt `applyInPlace()` de oude regels terug en de nieuwe af, met dezelfde schakelaars als de vervangroute (`already_shipped`, `deduct_new_stock`, op het wijzigscherm zichtbaar zodra er voorraad verschuift). Nieuw: `OrderModificationService::changesStock()`. De mobiele API (`orders/{id}/modify` en de preview) volgt dezelfde regel.

## v4.177.1 - 2026-10-29

### Fixed
- **`Product::getUrl($locale, true)` gaf voor een andere taal dan die van het verzoek een kapotte URL.** Het pad van de overzichtspagina heeft de taalprefix al, maar ging daarna nog door `LaravelLocalization::localizeUrl()` met de taal van het huidige verzoek: op een Duitse pagina werd de Engelse URL `/de/en/producten/…` en de Nederlandse `/de/producten/…`. Omdat de uitkomst 5 minuten gecachet wordt per taal (niet per verzoektaal), kreeg elke volgende aanvraag (hreflang, sitemap, mails) die waarde mee. Nu is het `url()` van het al gelokaliseerde pad.

## v4.176.1 - 2026-10-28

### Fixed
- **Printers instellen in de app gaf een 500 (`GET /printers`).** De mobiele `PrinterResource` decryptte voor `is_paired` het `plain_token` (encrypted-cast) van elke printer; een rij met een niet te decrypten token (gepaird vóór de encrypted-cast of met een ander APP_KEY) liet de hele lijst crashen. Het CMS raakt het token niet aan, dus daar viel het niet op. `Printer::isPaired()` vangt de DecryptException nu af (niet-leesbaar → niet gepaird) en `Printer::safeType()` leest het type via `tryFrom` zodat een onbekende waarde de lijst ook niet meer breekt.

## v4.176.0 - 2026-10-28

### Added
- **Verkochte cadeaubonnen in de verzamelfactuur.** Een cadeaubon die overal in de shop te besteden is, is een meervoudige voucher: geen btw bij de verkoop. `VatBreakdown::calculate()` haalt regels van producten met `isGiftcardProduct()` uit de btw-tarieven, de zones, OSS en ICP en geeft ze als `soldGiftcards`; `subTotal` (omzet excl. btw) telt ze niet mee, `total` blijft het ontvangen bedrag. Met een bon betaalde orders (`OrderPayment` met psp `giftcard`, status `paid`) houden hun volle omzet en btw; `redeemedGiftcards` toont ter informatie hoeveel met bonnen betaald is. De PDF toont beide als losse regel bij de totalen.
- **Openstaand saldo verkochte bonnen** als kengetal op Webshop → Cadeaubonnen (`GiftcardStats::openSoldBalance()`: som van `discount_amount` + `reserved_amount` over `DiscountCode::soldGiftcard()`).
- **Instelling `giftcard_code_prefix`** (Customsetting, standaard `GC-`): voorvoegsel van de codes die `GiftcardIssuer` uitgeeft, bijvoorbeeld `LOV-` voor Lovora.
- **Commando `dashed:issue-missing-giftcards`** (`--days=30`): vangnet voor de uitgifte. De observer meldt een fout bij de overgang naar betaald alleen; dit commando loopt betaalde orders (geen creditorders) met cadeaubonregels van de laatste dagen langs en roept de idempotente `GiftcardIssuer::issueFor()` aan. Plan het in de app in (bijvoorbeeld elk kwartier).
- **Geen mail-listener in het pakket.** Na de uitgifte vuurt per bon `GiftcardIssuedEvent` (bon + orderregel); een webshop die bonnen wil mailen of printen luistert daar zelf op. Zonder listener wordt de bon wel aangemaakt maar niet verstuurd.
- **Gecrediteerde bonnen vervallen.** Crediteert `markAsCancelledWithCredit()` (annuleren, retour via `ReturnProcessor`) een cadeaubonregel, dan vervallen per gecrediteerd stuk de nieuwste nog geldige bonnen van die regel (`GiftcardIssuer::voidForLine()`): saldo 0 en `end_date` nu, log `giftcard.voided`. Was een bon al (deels) gebruikt, dan krijgt de order een waarschuwing (`order.giftcard.voided-used`); de winkel beslist over de rest. Promobonnen blijven ongemoeid. Nieuwe parameter `$voidSoldGiftcards` (standaard `true`); de orderwijziging zet hem uit.

### Changed
- **`ShoppingCart::getPaymentMethods()` toetst `$total` op `null`** (`??` in plaats van `?:`): een meegegeven totaal van 0 (cadeaubonnen betalen alles) valt niet meer terug op het wagentotaal. Wie expres 0 doorgaf om het wagentotaal te krijgen, geeft voortaan `null` mee.
- **Cadeaubonproducten krijgen nooit korting.** `Product::isExcludedFromDiscounts()` geeft ook `true` voor een product met `isGiftcardProduct()`.
- **Orderwijziging geeft geen tweede set bonnen uit.** Een vervangende order neemt de bonnen van zijn voorgangers in de keten `replaced_by_order_id` over (zelfde product, `source_order_product_id` naar de nieuwe regel, log `giftcard.moved`) en geeft alleen het verschil uit; `OrderModificationService::writeLines()` hangt bij een wijziging in plaats de bonnen aan de nieuwe regel van hetzelfde product.
- **Cadeaubonproducten staan niet in de productfeed.** `UpdateProductInformationJob` schrijft voor een product met `isGiftcardProduct()` geen rij in `dashed__product_feed_data` en verwijdert een bestaande, zodat Channable en de resellerfeed de bonnen niet doorsturen.

## v4.175.2 - 2026-10-28

### Fixed
- **Oude formulierroutes voor de winkelwagen verwijderd.** Aanleiding: `Call to undefined method ShoppingCart::cartItems()` in `CartController.php`. Bij de cart-refactor van november 2025 verdwenen `ShoppingCart::cartItems()`, `removeInvalidItems()` en `getCheckoutData()`, maar `POST /add-to-cart/{product}`, `/update-to-cart/{rowId}`, `/remove-from-cart/{rowId}`, `/apply-discount-code` en `GET /dashed/api/checkout/get-checkout-data` riepen ze nog aan en gaven bij elk verzoek een 500. De winkelwagen loopt via Livewire; de routes geven nu een 404.
  - Ook weg: `CartController::cart()`/`checkout()`, `TransactionController::startTransaction()`, `StartTransactionRequest` en de helpers `ShoppingCart::getAddToCartUrl()`, `getUpdateToCartUrl()`, `getRemoveFromCartUrl()`, `getApplyDiscountCodeUrl()` en `getStartTransactionUrl()`. Een thema dat zo'n helper nog aanroept, moet die aanroep weghalen (het formulier gaf al een 500).
  - `available-shipping-methods`, `available-payment-methods`, `restore-cart` en de downloadroutes blijven.

## v4.174.0 - 2026-10-26

### Fixed
- **Productschema geldig voor reviewfragmenten en verkopersvermeldingen.** Aanleiding: Search Console meldde bij lovora.nl/producten/vaas-lumora "Ontbrekend veld 'name' (in '<parent_node>')" voor de winkelreviews en "Ontbrekend veld 'name'" bij de verkoper.
  - Op een productpagina haalt `ShowProduct::pushProductSchema()` `aggregateRating` en `review` van het OnlineStore-blok van dashed-core: reviews over de eigen winkel tellen niet voor reviewfragmenten. Productreviews kan een app zelf op `ProductSchema::for()` zetten.
  - De parent (ProductGroup, of een los Product) heeft altijd een `@id` (`{url}#product`), een naam (groepsnaam in de huidige taal, anders de fallback-taal of een andere taal, anders de eerste variant; een groep zonder Duitse naam gaf een lege naam) en een afbeelding (zonder groepsfoto die van de eerste variant met een foto). Ook `isVariantOf` krijgt die naam.
  - `variesBy` bevat alleen eigenschappen die tussen de varianten echt verschillen, als `https://schema.org/color|size|material|pattern`; de filternaam wordt in elke taal herkend (Kleuren, Hoogte, Farbe, Größe, …). Een filter zonder schema.org-eigenschap blijft `additionalProperty` op de variant en staat niet meer letterlijk in `variesBy`. Twee filters op dezelfde eigenschap (Hoogte en Maat) worden samengevoegd; een optie zonder naam in de huidige taal neemt die van een andere taal.
  - Elke variant heeft `inProductGroupWithID`.
  - De verkoper in elk aanbod heeft `@type` Organization en de naam uit het bedrijfsprofiel naast het `@id`.

## v4.168.0 - 2026-10-25

### Added
- **Export-API voor externe partijen.** Onder Instellingen → API-koppelingen (`ApiClientResource`, tabel `dashed__api_clients`) maak je een sleutel voor bijvoorbeeld een marketingbureau; de sleutel wordt één keer getoond, alleen de sha256 wordt bewaard, en is in te trekken, opnieuw aan te maken en uit te zetten. Bewust geen Sanctum-token: de sleutel werkt alleen op de export-routes (`AuthenticateApiClient`), niet op de mobiele API. Endpoints (Bearer, 60 verzoeken per minuut): `GET /api/v1/export/orders` (per order bedragen, betaal- en verzendmethode, kortingscode, nieuwe klant, landcode, attributie en orderregels; gepagineerd, `per_page` tot 250) en `GET /api/v1/export/orders/daily` (dagtotalen). Filters `start_date`/`end_date` (JJJJ-MM-DD, Europe/Amsterdam, einddatum inclusief, max. 366 dagen), optioneel `site_id`; zonder datums vandaag. Betaalde orders en creditorders, geen pending of geannuleerd. Geen persoonsgegevens: geen naam, e-mail, telefoon of adres.

### Fixed
- **Purchase-events vuren nog maar één keer per order.** De bedankpagina (`ViewOrder`) stuurde `orderPaid` bij elke weergave, dus ook bij herladen, de terugknop en de link "bekijk bestelling" in de bevestigingsmail; GTM `purchase`, de Meta pixel en TikTok telden dan dubbele conversies. Nieuwe kolom `purchase_tracked_at`: het event gaat alleen mee als een atomaire update die kolom vult. Bestaande betaalde orders krijgen de kolom bij de migratie al gevuld.

## v4.167.0 - 2026-10-23

- Productgegevens (JSON-LD) melden in het retourbeleid nu `returnFees`, zoals Google voor verkopersvermeldingen vraagt. Instelbaar op de retourinstellingen ("Kosten van de retourzending", Customsetting `returns_schema_return_fees`); standaard betaalt de klant de retourzending.

## v4.166.0 - 2026-10-23

- "Ontbrekende variaties aanmaken" kan de prijs overnemen van bestaande producten met dezelfde optie op gekozen filters (bv. Maat): meest voorkomende prijs en van-prijs, per variatie zichtbaar in de vinklijst.
- Fix: `ProductGroup::variationExists()` hield weggestreepte opties vast over producten heen (referentie), waardoor een combinatie als "bestaat al" telde zodra de losse opties bij verschillende producten voorkwamen.

## v4.165.0 - 2026-10-23

### Added
- **Productcontrole: welke producten iets missen.** Nieuwe pagina Producten → Productcontrole (`ProductCompletenessPage`, permissie `view_product`) toont per productgroep wat de groep zelf mist en hoeveel van zijn producten iets missen, met daarboven een telling per controle; een groep of controle aanklikken opent `ProductCompletenessProductsPage` met de producten, te filteren op groep, openbaar, soort en losse controle. Controles (`Classes\ProductCompleteness`): foto's (geen foto's op product én groep, of een variant zonder eigen foto in een groep met meer producten), teksten (beschrijving, korte beschrijving, SEO-titel en -omschrijving; een product erft van zijn groep, een leeg TipTap-document telt als leeg), vertalingen per extra taal (naam, slug, beschrijving) en product- en feeddata (prijs, inkoopprijs, SKU, EAN, gewicht, afmetingen, categorie, variatiefilter zonder waarde). Wat een webshop niet gebruikt zet je uit via "Controles instellen" (Customsetting `product_completeness_ignored_checks`, per site). De rapportage leest alles in een paar ruwe queries (± 0,3 s voor 3.500 producten).

## v4.160.0 - 2026-10-20

### Added
- **Toeslag bovenop de verzendkosten vanuit de webshop.** `ShippingMethod::resolveExtraCostsUsing(fn (ShippingMethod $methode, ?int $zoneId, array $cartItems): float)` registreert een bedrag dat bij elke methode behalve afhalen bovenop de verzendkosten komt, bijvoorbeeld per extra doos als de bestelling niet in één pakket past. `costsForCart()` telt het mee (dus ook de order, de btw over de verzending en de kassa); `extraCostsForCart()` geeft alleen de toeslag, voor weergave. `getAvailableShippingMethods()` zet hem als `extraCosts` op elke methode en laat een gratis methode mét zo'n toeslag staan (met de toeslag als prijs), anders dan bij een verzendklasse, die een gratis methode nog steeds laat vervallen.

## v4.158.0 - 2026-10-19

### Changed
- **De Livewire-staat van de productpagina bevat per extra alleen nog de keuze.** `ProductCartActions::$extras` droeg per extra de volledige optielijst mee (afbeeldingen, prijzen, tijdstempels): bij een product met 20 extra's van 60 opties was dat 89 KB in elke snapshot en elk verzoek. `slimExtras()` houdt id, naam, type, verplicht, `value` en bij een checkbox het id van zijn optie; de velden renderen uit `$productExtras` (de modellen), dat deden ze al. Thema's die `$this->extras[...]['product_extra_options']` zelf lazen, moeten naar `$productExtras`.

### Fixed
- **Eén query voor filtercombinaties die niet in de variatie-index staan.** `enrichFilterOptionPrices()` deed voor elke combinatie zonder variant (bijvoorbeeld een maat die er voor één samenstelling niet is) bij elke paginaweergave een losse query; bij de familiebeeldjes van Lovora waren dat er 20 per bezoek. Ontbrekende combinaties komen nu uit één query over de pivotrijen (`buildVariationIndexFromDb()`, dezelfde sleutels als `variation_index`).

## v4.157.2 - 2026-10-19

### Fixed
- **De productpagina stuurde het hele productmodel mee in het `viewProduct`-event.** `ProductCartActions` zette `$this->product` in de dispatch, en Livewire serialiseert dat met alle geladen relaties in het `wire:effects`-attribuut van de HTML: bij een productgroep met veel varianten en extra's (Lovora, familiebeeldjes: 78 varianten en 20 extra's) werd de pagina daardoor 4,5 MB (470 KB gecomprimeerd) in plaats van ruim 500 KB, met 1,5 s extra serverresponse en seconden blokkering op mobiel. De pixels lezen alleen `product.id`; het event bevat nu enkel id, naam, sku en productgroep-id.

## v4.157.0 - 2026-10-19

### Changed
- **Gekozen extra's blijven staan bij het wisselen van variatie.** Wie op de productpagina eerst een kleur, gravuretekst of andere extra kiest en daarna van maat wisselt, raakte die keuzes kwijt: `fillInformation()` bouwde `extras` bij elke productwissel opnieuw op. `ProductExtraSelection::carryOver()` zet de vorige keuze terug zolang die op de nieuwe variant nog kan: een extra wordt herkend op id (gedeelde extra's) of op naam en type (eigen extra's per variant), een optie op id of op haar tekst; een optie die niet meer bestaat wordt leeg, bij meerkeuze blijven alleen de nog bestaande opties en eigen tekstwaarden over. Met "Doorsturen na kiezen van een variatie" aan gaat de keuze via de sessie mee naar de nieuwe productpagina, eenmalig. Zolang de filters nog op geen variant wijzen blijft de keuze bewaard voor de variant die daarna gevonden wordt.

## v4.156.0 - 2026-10-16

### Added
- **`addBundleToCart(array $boxes)` op de productpagina (`ProductCartActions`).** Een thema kan een bundel losse boxen in één keer toevoegen, elk met eigen extra's (bijv. maat en voorkeur per box): `[['extras' => [productExtraId => optieId]], ...]`, optioneel met `product_id` per box. Alles wordt eerst gecontroleerd, gelijke boxen komen op één regel en er volgt één melding en één `productAddedToCart`. De afhandeling na het toevoegen (melding, events, redirect) staat nu in `afterAddedToCart()`.

## v4.155.1 - 2026-10-16

### Fixed
- **De winkelwagenpopup telde op de kassa de verzend- en betaalkosten mee.** Op `/afrekenen` staat de gekozen verzend- en betaalmethode al in de wagen; de popup toonde daardoor een totaal (en bij prijzen incl. btw ook een subtotaal) inclusief die kosten, zonder regel ervoor, en telde ze mee voor de gratis-verzendingbalk. `CartPopup` toont nu alleen de producten: subtotaal, btw en totaal zonder verzend- en betaalkosten.

## v4.155.0 - 2026-10-15

### Changed
- **Volumekorting telt standaard alle varianten samen.** 1x maat M + 1x maat L, of dezelfde maat met een andere extra optie, telt nu als 2 stuks voor de staffel. Voorheen telde elke winkelwagenregel los, waardoor een klant met verschillende maten of opties nooit de korting kreeg. `CartHelper::syncVolumeDiscounts()` zet het totaal per productgroep als `volumeDiscountQuantity` in de opties van elke regel; `Product::getShoppingCartItemPrice()` en de kassa rekenen ermee. Bij "Alleen per volle set" krijgt elke regel naar rato korting over het groepstotaal.

### Added
- **Schakelaar "Varianten apart tellen" per volumekorting** (Productgroep, Volume korting) voor het oude gedrag: elke variant moet dan zelf het "vanaf aantal" halen. Nieuwe kolom `count_variants_separately`, standaard uit.

## v4.153.1 - 2026-10-14

### Changed
- **De offertemail stuurt de PDF weer standaard mee, naast de link.** De schakelaar "PDF als bijlage meesturen in de offertemail" (Instellingen, Offertes, per site) staat nu standaard aan; v4.153.0 had hem standaard uit. De standaardtekst noemt de bijlage weer.

## v4.153.0 - 2026-10-14

### Changed
- **De offerte is een online document, geen PDF.** Op de offerte in het CMS staat "Bekijk online": dezelfde pagina als de klant krijgt, ook voor een concept, via een ondertekende voorbeeldlink (`Quote::previewUrl()`) die geen opening stempelt en geen akkoord toelaat. Daarnaast "Klantlink kopiëren" zodra de offerte verstuurd is, en in de lijst een oogje per offerte. De knop "Voorbeeld" die een PDF maakte is weg.
- **De offertemail stuurt de PDF niet meer standaard mee.** De klant krijgt de link naar de pagina waar hij kiest, tekent en akkoord geeft of afwijst. De PDF gaat alleen nog als bijlage mee met "PDF als bijlage meesturen in de offertemail" aan bij Instellingen, Offertes (per site, standaard uit). De standaardtekst van de mail belooft geen PDF meer; een al aangepast sjabloon in de database blijft zoals het is.

## v4.151.1 - 2026-10-12

### Fixed
- **Shoppagina's gaven een 500 voor een ingelogde sessie waarvan het account verwijderd is.** De winkelwagen werd gekoppeld aan `auth()->id()`, dat het id uit de sessie teruggeeft als de gebruiker zelf niet meer bestaat; de update van `dashed__carts.user_id` liep dan stuk op de foreign key. `CartHelper` en `DatabaseCart` gebruiken nu het id van de daadwerkelijk geladen gebruiker, zodat zo'n sessie als gast een wagen krijgt.

## v4.151.0 - 2026-10-12

### Added
- **Verzendkosten bij deelretour onder de gratis-verzendingdrempel.** Nieuwe instelling "Verzendkosten voorstellen als de bestelling onder de drempel zakt" met een ingangsdatum (Retour-instellingen, sectie Gratis verzending); standaard uit.
- Nieuwe kolom `free_shipping_threshold` op de order en creditregel met sku `shipping_costs_reversal` voor de ingehouden verzendkosten.
- Beheerformulieren (retour verwerken, annuleerknop) stellen de verzendkosten voor en laten de beheerder ze uitzetten.
- API-parameter `charge_shipping` voor kassa (POS) en mobiele app.
- Klantmelding in het retourformulier voordat de retour wordt ingediend.
- Regel over de verrekende verzendkosten in de retourmail en op de statuspagina.
- De succesmelding na het verwerken van een retour of annulering noemt het ingehouden bedrag.

### Notes
- Kassa (POS) en de mobiele API houden de verzendkosten standaard in zonder dat hun schermen dat tonen; opt-out met `charge_shipping=false`.
- Bekende beperking: het verwerken van een retour serialiseert op de order, de annuleerknop en de kassa niet. Twee beheerders die dezelfde order in dezelfde seconden afhandelen kunnen allebei verzendkosten inhouden.
- Het btw-tarief van de inhoudingsregel volgt de gecrediteerde regels (gewogen gemiddelde), dus ook onder OSS en bij verlegde btw.
- Statistieken (omzetwidgets, omzet- en kortingspagina, `OrderStatistics`) tellen de inhoudingsregel niet als verkocht product.

## v4.150.1 - 2026-10-12

### Fixed
- **Annuleren zette de terugbetaling standaard op "Contant".** In "Bestelling annuleren" stond bij "Betaalmethode voor terugbetaling" altijd de contante methode voor, ook bij een bestelling die online betaald was; wie de keuze liet staan, kreeg een creditorder met een contante terugbetaling terwijl het geld via de betaalprovider terugging. De voorselectie is nu de methode waarmee de bestelling het laatst betaald is (`CancelOrder::defaultRefundPaymentMethodId()`); zonder bruikbare betaling blijft het de contante methode.

## v4.150.0 - 2026-10-08

### Added
- **Meta Conversions API.** Een betaalde webshop-order stuurt ook vanaf de server een Purchase naar Meta, zodat aankopen meetellen als de klant na het betalen niet terugkomt op de bedankpagina. Instellen per site onder Instellingen → Meta Conversions API (standaard uit); het toegangstoken wordt versleuteld opgeslagen. Het pixel-ID komt uit de bestaande Facebook-instellingen.
- **Ontdubbeling met de browserpixel.** De pixel geeft bij Purchase hetzelfde event-ID (`purchase_{order-id}`) mee als de server; dat geldt ook voor het opnieuw laden van de bedankpagina. Met de Conversions API uit verandert er verder niets aan wat de pixel stuurt.
- **Klantsignalen van het moment van bestellen** (`_fbp`, `_fbc`, user agent, checkout-URL, toestemming) in de nieuwe tabel `dashed__order_tracking`, alleen voor checkout-orders en alleen als de Conversions API aan staat; bewaartermijn 90 dagen. Een `fbclid` uit de URL dient als terugval voor `_fbc`.
- **Logboek "Meta CAPI log"** (knop op de instellingenpagina, achter dezelfde permissie) met de actie "Opnieuw versturen" voor mislukte, overgeslagen en als test verstuurde events van de laatste zes dagen; bewaartermijn 90 dagen.
- **Commando `meta:capi-test {order}`**: stuurt de Purchase van één betaalde checkout-order als testevent en toont de response. Weigert zonder test event code en voor orders die niet verstuurd mogen worden.

### Changed
- `ViewOrder::normalizePhoneToE164()` is verhuisd naar `Classes\PhoneNormalizer::toE164()`; een nul tussen haakjes na de landcode (`+31 (0)6 …`) valt nu weg.

### Migration
- Nieuwe tabellen `dashed__order_tracking` en `dashed__meta_capi_events`.

## v4.149.1 - 2026-10-06

### Fixed
- **Bol-titel: en-dash als scheidingsteken.** `BolTitleTemplate::tidy()` veegde "- -" op maar kende het en-dash (–) en em-dash (—) niet, zodat een sjabloon als "Merk – :kleur: - …" bij een lege plaatshouder "Merk – - …" opleverde. Beide tellen nu mee, ook aan het begin en eind van de titel.
- **Productpagina en add-to-cart: gemanipuleerde Livewire-updates gaven een 500.** Updates die een model, een collectie of de filterstructuur zelf vervangen worden met een 400 geweigerd (`ProductCartActions::updatingProductCartActions`); thema's binden alleen losse waarden zoals `filters.N.active` en `extras.N.value`.

## v4.149.0 - 2026-10-05

### Added
- **OSS: btw van het bestemmingsland.** Nieuwe schakelaar "OSS toepassen" op BTW-instellingen (per site, standaard uit) met een tarieventabel per EU-land (alleen afwijkingen van de standaardtabel worden bewaard). Staat hij aan, dan krijgt een verzonden order van een particulier in een ander EU-land het standaardtarief van dat land op de orderregels (alleen het eigen standaardtarief wordt omgezet; 0% en verlaagde tarieven blijven staan); de prijs incl. btw verandert niet. Wagen, checkout, handmatige orders, de kassa, conceptorders, proforma's en offertes rekenen ermee; importen kunnen `OssVat::recalculateOrderVat()` gebruiken. De regels staan in `Classes\OssVat`. Ophalen, een kassaorder zonder verzendmethode, verlegde btw en landen buiten de EU vallen erbuiten. Werkt alleen als de prijzen inclusief belasting zijn ingesteld. Bekende beperking: een concept- of proforma-order mét korting naar een ander EU-land houdt de order-btw op het eigen tarief (de regels en de verzamelfactuur kloppen wel).

### Changed
- **Verzamelfactuur.** De tabel "OSS omzet" toont de omzet per land en tarief, met een totaalregel; "Omzet normale verzendzones" bevat alleen nog de overige omzet en de totalen tonen de buitenlandse btw op een eigen regel. Staat de schakelaar aan, dan geldt dat voor elke periode die je exporteert, ook voor orders die eerder met het eigen tarief zijn opgeslagen. De berekening staat in `Classes\InvoiceExport\VatBreakdown`. Ook zonder de schakelaar: de oude OSS-tabel per verzendzone (orders met een tarief anders dan 9 of 21) is vervallen, die omzet staat nu bij de normale zones; een creditorder wordt per regeltarief uitgesplitst in plaats van via de terugval op `vat_percentages`; een verschil van één cent tussen regels en ordertotaal wordt nu ook geschaald. De totalen bovenaan veranderen daardoor niet.
- `CartHelper::getVatRateForShippingMethod()` geeft een `float` terug (was `int`); `setShippingMethod()` en `setVatReverseCharge()` laten de btw-basis opnieuw berekenen.

### Fixed
- `Countries::getCountryIsoCode()` herkent nu ook de eigen schrijfwijze van Cyprus, Griekenland, Hongarije, Litouwen en Slowakije.

## v4.148.0 - 2026-10-02

### Added
- **Foto's op een offerteregel.** Elke regel van een offerte heeft een veld "Foto's" (mediabibliotheek, maximaal 6). Ze staan onder de omschrijving in de PDF (conversie `small`, `QuoteLine::PDF_IMAGE_CONVERSION`) en op de online offertepagina, daar als link naar het origineel; een revisie neemt ze mee. `QuoteLine::imageUrls()` en `QuoteLine::imagePairs()` (thumb en origineel per foto) geven veilige URL's en laten een foto weg die niet meer in de mediabibliotheek staat, ook als de helper de oude URL nog in de cache heeft (één bestaanscontrole per regel, alleen als dashed-files geïnstalleerd is). Na het opslaan van een regel met nieuwe foto's (na de commit van een lopende transactie) worden de conversies voor de PDF en de pagina alvast opgevraagd; de mediabibliotheek zet ze dan in de wachtrij, zodat ze er doorgaans zijn voordat de offerte verstuurd wordt en de PDF niet de originelen op ware grootte hoeft te bevatten. Een fout daarbij laat het opslaan nooit mislukken. Nieuwe kolom `dashed__quote_lines.images` (migratie).

## v4.147.1 - 2026-10-02

### Fixed
- **De kortingscode uit de herstelmail na een geannuleerde order wordt nu toegepast.** `AbandonedCartMail` zet `discount=` achter de knop-URL, maar `OrderRecoveryController` las hem niet; de klant moest de code zelf intypen. De controller zet hem nu, net als `CartController::restoreCart()`, als `discountCode` in de sessie, zodat de checkout hem toepast en valideert.

## v4.147.0 - 2026-10-02

### Added
- **Een afwijzing door de betaalmethode is herkenbaar.** `OrderPayment::isDeclined()` leest de ruwe PSP-staat in `attributes['psp_state']` (dashed-ecommerce-paynl ≥ 4.4 vult hem: `DENIED_xx` bij een Riverty-kredietcheck, `CANCEL` als de klant zelf afbreekt). `Services\Payments\PaymentFailure` bundelt order-id, afgewezen ja/nee, betaalmethode-id en -naam van de laatste betaling.
- **De checkout hoort waarom een betaling mislukte.** `ShoppingCart::cancelledPaymentRedirect($order)` en de herstel-link uit de mail zetten `cancelled_order_id`, `payment_declined` en `declined_payment_method_id` in de sessie-flash. Bij een afwijzing blijft de algemene toast ("afgewezen of niet voltooid") achterwege, zodat de shop zelf kan uitleggen dat achteraf betalen niet is geaccepteerd en iDEAL kan voorselecteren.
- **Plaatshouder `:paymentAdvice:` in de verlaten-wagen-mail** voor een geannuleerde order: "Achteraf betalen via :method: is … niet geaccepteerd. Kies iDEAL …" bij een afwijzing, anders "Je kunt de betaling alsnog afronden …" (Translation-tag `abandoned-cart`, sleutels `payment-advice-declined` en `payment-advice-cancelled`). Voor een verlaten wagen is hij leeg.

### Fixed
- **De knop in de mail na een geannuleerde order gaf altijd 403.** `AbandonedCartMail` plakt `email_id` (en `discount`, `type`) achter de al ondertekende `/recover-order/{hash}`-link, terwijl de route-middleware `signed` en `OrderRecoveryController` een exacte handtekening eisten. Beide negeren die parameters nu; de klik- en conversieregistratie van de cancelled-order-flow werkt daarmee voor het eerst.

## v4.146.1 - 2026-09-30

### Fixed
- **Handmatige bestelling in het CMS viel om op "Undefined property: stdClass::$taxRate".** Sinds de DB-cart zijn winkelwagenregels kale objecten zonder de `taxRate` van hardevine/shoppingcart; een gewoon product in een handorder of POS-order raakte daardoor die property. Het btw-tarief komt nu via `CartHelper::getCartItemVatRate()` (nu publiek) van het product, met het opgegeven tarief in de opties (custom producten, conceptorders) nog steeds voorop.

## v4.146.0 - 2026-09-30

### Added
- **Bestellingen, Producten, Productgroepen, Offertes en Retouren bovenaan in de zoekpopup van het menu** (`navigationSearchPriority`). Vereist dashed-core v4.76.0 voor het effect.

## v4.145.0 - 2026-09-30

### Added
- **Mobiele app: retouren volledig vanuit de app.** Nieuwe endpoints om een retour te sluiten zonder creditering (`returns/{id}/close`, reden verplicht), een terugbetaling te registreren via `RefundRegistrar` (`returns/{id}/refund`, met `returns/refund-methods`), te antwoorden in de berichten-thread (`returns/{id}/reply`), en vanuit een bestelling een retour aan te melden (`orders/{id}/returnable-lines`, `orders/{id}/register-return`). `OrderReturnResource` geeft op het detail de berichten mee. De 409 `existing_credit_order` blijft gelden; de app moet die nog afhandelen.
- **Mobiele app: klantaccount zoeken voor de kassa** (`GET api/v1/customers/accounts?search=`), met id, naam, e-mail en bedrijf via `TokenizedSearch`, zodat de app een account echt aan een bon kan koppelen.

### Changed
- **Mobiele app: orders zoeken ook op adres.** De orderlijst zoekt nu ook op straat, huisnummer, postcode, land, telefoon, btw-id en het factuuradres, met behoud van het woord-voor-woord zoeken.

## v4.144.0 - 2026-09-30

### Added
- **Bol-titelsjabloon op één plek invullen.** `BolTitleTemplate::render()` vult een sjabloon met plaatshouders als `:kleur:` per variant in; de productfeed, het voorbeeld in de Bol-modal en de controle gebruiken allemaal dezelfde code. Een plaatshouder die bij een variant niet te vullen is wordt weggehaald, samen met een los scheidingsteken, in plaats van letterlijk naar Bol te gaan. `ProductFeedAttributes` bouwt de feedattributen zoals de feed dat altijd deed.
- **Acties van andere pakketten op een productgroep** via `ecommerce()->builder('productGroupHeaderActions')` en `productGroupBulkActions`, zodat dashed-ecommerce-bol zijn knoppen kan toevoegen zonder dat ec-core Bol of AI kent.

## v4.142.0 - 2026-09-28

### Added
- **De klant kiest na akkoord hoe hij bestelt.** Het eindscherm van een geaccepteerde offerte toont "Nu bestellen en betalen" (of "Bestelling plaatsen op factuur" bij op rekening), die via `POST /quote/{hash}/order` doorloopt naar `QuoteConverter::convert()`.
- **`QuoteConverter`: de enige deur van offerte naar bestelling**, met vijf modi (checkout, betaallink, op rekening, alleen de order aanmaken, betaald). Een lock per offerte en een transactie rond bouwen en koppelen maken hem idempotent bij een dubbelklik of een ververste pagina; de unieke index op `dashed__orders.quote_id` is de databasebackstop. Bij "betaald" wordt de pincode (`ManualPaymentPin`) gecontroleerd voordat er een order bestaat.
- **CMS-actie "Omzetten naar bestelling"** en "Bestelling bekijken" op een geaccepteerde offerte, en een schakelaar "Klant informeren" bij het met de hand vastleggen van een antwoord.
- **Vier klantmails**: akkoord (met de getekende PDF), afwijzing, ingetrokken en verlopen, in de taal van de offerte.
- **Events** `QuoteAccepted`, `QuoteRejected`, `QuoteWithdrawn`, `QuoteExpired` en `QuoteConverted`; dashed-mobile-api luistert erop voor een app-melding van type `quote.answered`.

### Changed
- **Akkoord maakt geen order meer.** `QuoteToOrder::build()` bouwt alleen nog de conceptorder uit de offerteregels; plaatsen (proforma, op rekening, betaald) loopt voortaan altijd via `QuoteConverter`.

## v4.141.0 - 2026-09-28

### Added
- **Producten en productgroepen uitsluiten van korting.** Schakelaar "Uitsluiten van korting" op het product en op de productgroep (kolom `exclude_from_discounts`, migratie `add_exclude_from_discounts_to_products_and_groups`); `Product::isExcludedFromDiscounts()` kijkt naar beide. Een uitgesloten product krijgt geen procentuele code, geen globale korting en geen staffelkorting (de staffels verdwijnen ook van de productpagina). Een code met een vast bedrag gaat nooit verder dan wat de producten waar hij voor geldt samen kosten (`CartHelper::getAmountDiscount()`). Een kortingscode wordt geweigerd als de wagen alleen uitgesloten producten bevat. Cadeaubonnen zijn betaalmiddel en blijven over de hele wagen bruikbaar. De afweging per product staat op één plek: `DiscountCode::appliesToProduct()`, ook gebruikt door `OrderTotalsCalculator::percentageForProduct()`. De kassa (`POSCart`) rekent kortingen apart en valt hier nog buiten.

## v4.140.2 - 2026-09-28

### Fixed
- **Volumekorting per volle set (1+1-acties).** Een volumekorting gold altijd voor alle stuks in de regel, dus een 1+1-actie (50% vanaf 2) gaf bij 3 stuks ook 50% op het derde stuk: €2,985 in plaats van €3,98 bij een stukprijs van €1,99. Met de nieuwe schakelaar "Alleen per volle set" (`apply_per_set`) op een volumekorting geldt de korting alleen voor volle sets van het "vanaf aantal"; de rest betaalt de volle prijs. Staat standaard uit, zodat "vanaf 10 stuks 10%" op alle stuks blijft werken. `ProductGroupVolumeDiscount::getLinePrice()` rekent het uit, voor het regeltotaal in `Product::getShoppingCartItemPrice()` en voor de `unit_price`-snapshot in `CartHelper::removeInvalidItems()`. Migratie `add_apply_per_set_to_dashed__product_group_volume_discounts`.
- **Volumekorting met vast bedrag maakte de regel gratis.** `ProductGroupVolumeDiscount` las `discount_amount`, maar de kolom heet `discount_price`; daardoor was de prijs van elke regel met zo'n korting €0. Een vast bedrag is nu korting per stuk (in het beheer "Korting per stuk"), nooit meer dan de prijs zelf. `getDiscountedPrice()` geeft voor beide types het kortingsbedrag terug.

## v4.140.0 - 2026-09-24

### Added
- **Handtekening bij akkoord op een offerte.** De akkoordpagina heeft een tekenvak (muis of vinger); akkoord vraagt nu naam, handtekening en het vinkje. De handtekening staat op `accepted_signature` en in de akkoord-PDF. `QuoteSignature::normalize()` laat alleen een echte PNG tot 300 kB door. Migratie `add_accepted_signature_to_dashed__quotes`.

### Changed
- **Offerte-PDF en offertepagina opnieuw opgemaakt.** Logo, huiskleur, Aan/Van/Details in drie kolommen, regeltabel met gekleurde kop, totaalblok en voetbalk. Opsommingen in intro en voorwaarden worden als lijst getoond. De pagina's hebben een eigen stijlblok in plaats van Tailwind-klassen, zodat ze ook in projecten zonder `vendor/dashed` in de Tailwind-build opgemaakt zijn. Logo, kleur en afzender komen uit `QuoteBranding`, op de site van de offerte. Na akkoord is de getekende PDF te downloaden vanaf het eindscherm.

## v4.139.2 - 2026-09-24

### Fixed
- **Kenmerken zonder query per optie en per kenmerk.** `Product::allCharacteristics()` en `ProductGroup::allCharacteristicsWithoutFilters()` deden een query per filteroptie en per kenmerk. De Channable-feed en de afnemersfeeds roepen ze per product aan; bij lovora waren dat ruim 313.000 queries voor één feed van 2742 producten. Nu één keer laden per product en groep, met dezelfde uitkomst.

## v4.139.0 - 2026-09-24

### Added
- **Offertes.** Eigen model (`Quote`, `QuoteLine`) met regels inclusief btw, optionele keuzeregels, totalen per btw-tarief (`QuoteTotals`), nummering per site bij het eerste versturen en revisies die het nummer erven. Scherm Offertes in het CMS met versturen (instelbare mail met PDF-bijlage), herinnering, intrekken, antwoord vastleggen en een offerte maken vanuit een bestelling.
- **Publieke offertepagina** met keuzeregels, akkoord met naam en vinkje (nooit via een link in de mail) of afwijzen met reden. Bij akkoord een tweede PDF met de gekozen regels, naam, datum en IP-adres. Downloads achter `QuoteAccess`; `dashed-ecommerce-core.quotes.require_signature` maakt de handtekening verplicht.
- **Van offerte naar bestelling** via `QuoteToOrder`: vooraf betalen via een proforma met betaallink, of op rekening. Een geweigerde kredietcontrole laat de order als concept staan met een melding aan de beheerders.
- **Verlopen en herinneringen**: offertes verlopen automatisch en krijgen op tijd een herinnering, per site in te stellen.
- Migraties voor `dashed__quotes`, `dashed__quote_lines` en `quote_id` op orders.

### Fixed (na eindreview)
- Voorbeeld-PDF alleen via ondertekende link of voor een beheerder; order uit een offerte krijgt de site van de offerte en valt voor het afleveradres terug op het factuuradres; versturen met een verlopen geldigheidsdatum wordt geweigerd; taal van de offerte blijft staan op Livewire-updates; een order uit een offerte is niet als concept te verwijderen.

## v4.138.3 - 2026-09-23

### Added
- **GS1: product of productgroep uitsluiten.** Nieuwe schakelaar "Nooit een GS1-code toewijzen" (`gs1_excluded`) op een product (sectie GS1) en op een productgroep (Algemene instellingen). `Product::scopeNeedsGs1Code()` slaat zulke producten over, dus ze krijgen geen vrije code, staan niet in de GS1-export of bij ontbrekende velden, worden niet op naam gekoppeld en zijn niet te kiezen bij "koppelen". Een EAN die er al staat blijft staan. Migratie `add_gs1_excluded_to_products_and_groups`.

## v4.138.2 - 2026-09-23

### Changed
- **GS1: ontbrekende velden krijgen een suggestie uit de download.** De modal "Ontbrekende velden invullen" op een GS1-run vult elk veld vooraf in met de waarde die producten in dezelfde categorie die al bij GS1 staan het vaakst hebben (op EAN gematcht met de rijen van het bestand), en anders met wat het hele bestand het vaakst gebruikt. Alleen geldige waarden uit Reference Data tellen, een GTIN over meerdere regels telt één keer. Onder het veld staat waar de suggestie vandaan komt. Nieuw: `Gs1FieldSuggester`.
- **GS1: kolom Categorie in de codetabel van een run**, met de categorieën van het doelproduct of anders van het verwijderde product dat de code had.

## v4.138.1 - 2026-09-22

### Fixed
- **Verplichte extra's konden via een suggestie worden overgeslagen.** `CartSuggestions::openQuickAdd()` voegde een product met één (of geen openbare) variant direct toe, zonder de extra's. Een product met een verplichte extra (bijv. de tekst op een wenskaart) opent nu altijd de quick-add-modal. Nieuw: `Product::hasRequiredExtras()`.
- **Tekstvelden (input/textarea) worden op de server gecontroleerd.** Alleen spaties telt als leeg, en `min_length`/`max_length` worden ook zonder browsercontrole afgedwongen (`ProductExtra::textValueError()`, vertalingen `product-extra-text-too-short` en `product-extra-text-too-long`). De waarde wordt getrimd opgeslagen.
- De quick-add-modal toont de link "Naar productpagina" alleen nog als product en groep openbaar zijn.

## v4.138.0 - 2026-09-21

### Added
- **Bestellen op rekening.** Een betaalmethode met psp `own` kan op "Op rekening" staan; hij is alleen zichtbaar voor klanten die er expliciet aan gekoppeld zijn. Een order op rekening gaat naar `waiting_for_confirmation` met een openstaande betaling voor het volle bedrag en een vervaldatum (`payment_due_at`), in plaats van de betaalde nulbetaling van own-methodes. Werkt in de webshop, de proforma-checkout, de handmatige order in het CMS en de kassa, met "Toch op rekening" voor beheerders met schrijfrecht op klanten en orders.
- **Openstaand saldo, kredietlimiet en blokkade** per klant (`OnAccountBalance`, `OnAccount::check()`), met winkelstandaarden onder Instellingen, Op rekening. De blokkade na X dagen over de vervaldatum heft zichzelf op na betaling.
- **Betaalherinneringen** (`dashed:send-payment-reminders`, dagelijks 09:00): alleen de hoogste stap die aan de beurt is, nooit dubbel, met de factuur als bijlage en een betaallink per site. Pauzeren en handmatig sturen op de order.
- **Schermen Klanten op rekening en Openstaande facturen**, filter "Op rekening, openstaand" in de orderlijst, vervaldatum op de factuur-pdf en in de mobiele orderdetail.
- **Credits verrekenen.** Een creditorder op een order op rekening wordt verrekend met het openstaande bedrag; alleen het restant wordt terugbetaald (`OrderReturn::refundableAmount()`).
- **Kassa-pariteit in de mobiele API:** regelprijs aanpassen, cadeaubon toevoegen en verwijderen, klant koppelen en proforma sturen.
- **Bestellingen filteren en sorteren op betaalmethode.** Filter "Betaalmethode" (orders met een betaalde betaling via die methode; een gesplitste betaling valt onder beide) en "Mislukte betaling met". De kolom toont alle betaalde methodes ("Pin + Contant") en sorteert op de eerste betaalde methode, onbetaald achteraan. Scopes `Order::paidWithPaymentMethod()` en `Order::withFailedPaymentAttempt()`.
- **Verzendadvies in de kassa.** De verzendpopup volgt de webshopregels (zone, minimum- en maximumbedrag, uitgesloten producten en groepen), zet de goedkoopste geldige methode op "Aanbevolen" en houdt de rest kiesbaar met de reden erbij. `PosShippingAdvisor`; `getAvailableShippingMethods()`, `costsForCart()` en `getActivatedShippingClasses()` nemen optioneel eigen wagenregels aan.
- **Betaalmethode statistieken** onder Statistieken: betaalpogingen per methode met betaald, mislukt, open, slagingspercentage en bedrag, kaarten, een grafiek van mislukte pogingen per dag of week, filter op herkomst en doorklikken naar de bestellingen.

### Fixed
- De kassa rekende verzendklasse-toeslagen en aantallen tegen de (lege) webshopwagen in plaats van de kassabon; ook bij afrekenen en bij een proforma, die bovendien pas rekende nadat de kassabon al geleegd was.
- `getActivatedShippingClasses()` klapte op een verzendklasse "eenmalig tellen" en op een regel zonder product.
- Statusfilter "Retour" in de orderlijst matchte nooit (sleutel met spatie).
- Dashboardwidget "Meest gewenst" was niet op het paneel aangemeld en gaf bij lazy laden een 419.
- De openstaande-bestellingen-kaart onder de orderlijst gebruikte de URL-sleutel `tableFilters`, die Filament 4 niet leest.
- Een deelbetaling op een order die op bevestiging wachtte boekte voorraad en kortingscode opnieuw af en vuurde het betaald-event nog een keer.
- Een afgebroken betaallink annuleerde een bestelling die op bevestiging wachtte (kassa, proforma, overboeking).
- Een herhaalde exchange-aanroep op een own-betaling zette een al betaalde bestelling terug op wachten.

## v4.137.0 - 2026-09-21

### Added
- **Omzet van later betaalde bestellingen op de betaaldag.**

## v4.136.0 - 2026-09-21

### Added
- **Prijsgroep-events.** `PriceGroupPricesUpdatedEvent` (na het herberekenen van de prijzen van een groep) en `PriceGroupMembersChangedEvent` (met de gebruikers die erbij kwamen of eraf gingen), voor de afnemers-API.
- **Verlanglijstknop op de productpagina** in het standaardtemplate.

### Fixed
- **Instellingenkaart Verlanglijst.** `WishlistSettingsPage` had sinds v4.124.0 een kaart op het instellingenscherm maar was niet aangemeld in `->pages([...])` van de plugin; zonder route geeft zo'n kaart een fout op het hele instellingenscherm.

## v4.135.0 - 2026-09-21

### Added
- **Webshopmodellen in de vertaalstatus.** `registreerVertaalbaren()` meldt producten, productgroepen, categorieën, filters (met hun opties), extra's (met hun opties), kenmerken en kenmerkwaarden, FAQ's, tabs, verzend- en betaalmethodes, retourredenen, orderlogsjablonen, pinterminals en de stappen van de winkelwagen- en afgehandeld-flows aan bij het scherm Vertaalstatus van dashed-translations 4.6.0. Guarded op `class_exists`. `ProductVariant` en `FulfillmentCompany` staan er bewust niet bij: de eerste heeft een `$translatable`-array zonder de trait HasTranslations, de tweede een lege array.

## v4.132.0 - 2026-09-17

### Added
- **GS1-bestand verwerken.** Upload de download uit mijnGS1 onder de knop GS1 op de productlijst. Vrije codes (Concept, of Inactief als de Concept-codes op zijn) gaan naar producten zonder EAN, weesgeraakte Actief-codes krijgen per code een beslissing (laten, inactief, vrijgeven, koppelen), ontbrekende verplichte velden worden per categorie gevraagd en bewaard, en het uploadbestand bevat alleen de gewijzigde rijen met plaatshouders voor de rest. Toewijzingen zijn per regel terug te draaien. Bewaartermijn `gs1_runs`.

### Fixed
- **GS1-winkelstandaarden werden niet gelezen op een site met een niet-numerieke id.** De export gaf de site-id als `(int)` door.

## v4.131.0 - 2026-09-17

### Fixed
- **`skip_if_paid_within_days` op een mailflow werkte nooit.** De controle zat sinds mei alleen in `SendAbandonedCartEmailJob`, en die job wordt nergens gestart; het verzenden loopt via `dashed:send-abandoned-cart-emails`. Dat commando kijkt nu ook of de ontvanger binnen de afkoelperiode van de flow een order heeft betaald, en blaast dan alle openstaande mails voor dat adres af met reden `recent_paid_order`. De kolom staat standaard op 30 dagen, dus op elke flow waar hij niet is aangepast krijgt iemand die de afgelopen 30 dagen iets betaalde vanaf nu geen herinneringen meer. Leeg of 0 zet het uit.

### Tests
- De vier tests in `AbandonedCartCancelledOrder` die sinds 4 mei rood stonden (regels zonder product worden bewust overgeslagen), maken nu regels met een echt product.

## v4.130.2 - 2026-09-17

### Fixed
- **Printer-offline-melding ging naar elke gebruiker.** `print-queue:health-check` zocht de beheerders met `method_exists(User::class, 'role')`, maar `role` is een kolom en geen methode. De check was dus altijd onwaar en de melding ging naar alle gebruikers, webshopklanten inbegrepen, elk half uur per offline printer. Nu alleen naar `admin` en `superadmin`. De rijen die dit al heeft achtergelaten ruimt dashed-core v4.68.0 (`MeldingenOpruimer`) op.

## v4.130.1 - 2026-09-17

### Fixed
- **"Betaling niet afgerond"-mail naar klanten die wel betaald hebben.** Een klant die zijn betaling afbreekt en opnieuw begint krijgt een tweede order en rekent die af; de eerste poging verloopt pas een half uur tot een uur later bij de PSP. Bij het betalen viel er dus nog niets af te blazen, en de mailflow op `cancelled_order` werd daarna gewoon ingepland en verstuurd. `CancelledOrderAbandonedSource::customerPaidAnotherOrder()` kijkt nu of hetzelfde adres sinds de afgebroken poging een andere order heeft betaald: de listener plant dan niets in, en `dashed:send-abandoned-cart-emails` blaast al ingeplande regels af met reden `source_recovered`.

## v4.130.0 - 2026-09-17

### Added
- **Categorieën toewijzen als bulkactie.** Op de tabellen Producten en Productgroepen: kies categorieën en of ze toegevoegd, vervangen of weggehaald moeten worden. Toevoegen en vervangen nemen de bovenliggende categorieën mee, net als het bewerkformulier. Bij een productgroep wordt per groep `UpdateProductInformationJob` klaargezet zodat de categorieën doorlopen naar de producten als de sync aan staat.
- **Annuleren handelt een open retour af.** Maakt de annuleerknop een creditorder terwijl er op de bestelling nog een retour open staat (aangevraagd of goedgekeurd), dan zet `CancellationReturnSettler` die retour op Verwerkt met de creditorder gekoppeld, per regel het verwerkte aantal begrensd op wat er geannuleerd is, zonder klantmail en zonder `OrderReturnProcessedEvent`. Orderlog `order.return-handled-by-cancellation`.

## v4.129.0 - 2026-09-17

### Added
- **Openstaande bestellingen tonen ook 'in behandeling'.** In de app-API (standaard en de waarde `open`) en in de CMS-tabel (multi-select filter met beide als standaard); een concrete status filtert nog exact.
- **Retour-events en uitbreidingspunt.** `OrderReturnProcessedEvent`, `OrderReturnClosedEvent` en `OrderReturnRejectedEvent` (ook als automatiseringstrigger), en `ReturnActionExtensions` waarmee een package velden en een opslagstap aan de sluit- en afkeurmodal toevoegt, en `approve()`/`reject()` mailen een Bol-klant niet meer (dezelfde overslaan-regel met orderlog `order.return-mail-skipped-bol` als de registrar, de processor en de terugbetaling). Gebouwd voor dashed-ecommerce-bol.

### Retouren als spil
- **Retour aanmelden vanuit het CMS.** Op de bestelling en boven de retourlijst; begint direct als Goedgekeurd, met schakelaar "Klant informeren" (mail plus retourlabel via MyParcel/Veloyd; `OrderReturnApprovedEvent` heeft daarvoor de vlag `notifyCustomer`, vereist myparcel/veloyd met dezelfde wijziging).
- **Verwerken maakt de creditorder.** `ReturnProcessor` bouwt hem via `markAsCancelledWithCredit()` en koppelt hem op `credit_order_id`; per regel `processed_quantity`; `returned_quantity` telt mee zodat een tweede retour alleen het restant kan. Mail "Retour: verwerkt" met creditfactuur en `:refundDays:` (instelling `returns_refund_days`).
- **Sluiten zonder creditering** (status `closed`, met reden) en **Terugbetaling registreren** (`RefundRegistrar`, negatieve betaalde betaling op de creditorder, mail "Retour: terugbetaald"). De creditorder blijft op status `return`.
- "Markeer als afgehandeld" is weg; "Afkeuren" kan nu ook bij Goedgekeurd. Annuleerknop heet "Annuleren" en is voor niet-geleverde bestellingen.
- Mobiele API: `returns/{id}/handle` verwerkt via `ReturnProcessor` (optioneel `lines`), antwoord bevat `credit_order_id`, `credited_amount`, `is_refunded`.
- Klantstatuspagina toont Verwerkt (met creditbedrag en creditfactuur), Terugbetaald en Gesloten.
- Orderlog: teksten voor `order.return.*`, `order.refund.registered` en `order.changed-retour-status-to-*` (renderden als ERROR); terugval op `note`.
- Opgeruimd: dode Filament-pagina `OrderResource/Pages/CancelOrder`.

### Changed
- **Een terugbetaling bij de PSP zet de betaling niet meer op `refunded`.** `TransactionController` vuurt bij `refunded` het nieuwe `PaymentRefundReportedEvent` en laat betaling en bestelling met rust; de terugbetaling hoort op de creditorder van de retour (zie dashed-ecommerce-paynl). Eerder telde de bestelling na een terugbetaling stilzwijgend niet meer als betaald. Het ophalen van de PSP-status loopt nu op alle drie de plekken door de nieuwe `Services\Payments\PspStatusResolver`, dus ook `Livewire\Frontend\Orders\ViewOrder` (die de betaling nog wél naar `refunded` draaide zodra een klant zijn oude bevestigingsmail opende). Bij een gemelde terugbetaling gaat er altijd een orderlog `order.psp-refund-reported` op de bestelling, ook voor een PSP waar nog niets naar het event luistert (MultiSafePay geeft `refunded` terug en heeft nog geen koppeling).

## v4.128.1 - 2026-09-16

### Fixed
- **Bestelmails met factuur kwamen niet weg: "Trying to access array offset on null".** Zeven mails (bevestiging, pre-orderbevestiging, de admin-varianten, annulering, creditering, wijziging) hingen de factuur aan via de publieke URL van de dashed-schijf. Sinds facturen prive staan (v4.118.0) geeft die URL een 403; Symfony leest een pad-bijlage pas bij het verzenden met `file_get_contents()`, en Laravels foutafhandelaar laat `error_get_last()` leeg, dus bleef alleen die melding uit `TextPart.php` over. `Mail\Concerns\AttachesInvoice::attachInvoiceFromDisk()` leest nu via de schijf-API (`attachFromStorageDisk`), en zonder factuur op de schijf gaat de mail zonder bijlage in plaats van helemaal niet.

## v4.128.0 - 2026-09-16

### Changed
- **Prijsmeldingen vallen onder de soort Prijswijzigingen.** De melding bij gewijzigde geldvelden van een product (prijs, inkoopprijs, btw, drastische verlaging) gaat nu via `SecurityAlerts::TYPE_PRICE_CHANGE`, met eigen schakelaar en ontvangers bij Instellingen, Beveiliging. Vereist dashed-core v4.66.0; op een oudere core valt hij terug op de Beheeracties.

## v4.127.0 - 2026-09-16

### Changed
- **PHP 8.5: Laravel-Excel 4 toegestaan.** `maatwebsite/excel` mag `^3.1 || ^4.0`. Versie 3.1 zit vast op phpspreadsheet 1.30, die PHP 8.5 uitsluit; 4.0 brengt phpspreadsheet 5 mee (PHP ^8.2). Composer kiest zelf: op PHP 8.4 kan het bij 3.1 blijven, op 8.5 gaat het naar 4.0. `Gs1FileWriter` gebruikt de coördinaatvorm `[kolom, rij]` in plaats van de in phpspreadsheet 2 verwijderde `...ByColumnAndRow`-methodes; werkt in beide versies. Vereist dashed-core v4.65.0 (dat de blokkerende `pxlrbt/filament-excel` laat vallen). Rondgang export, import en GS1 in `tests/Feature/Core/ExcelCompatibilityTest.php`.

## v4.126.2 - 2026-09-16

### Fixed
- **Productgroep aanmaken gaf een 500.** De knop "Uitgesloten variaties" riep `excludedVariations()` aan op het record, en op de aanmaakpagina is er nog geen record. De knop is nu, net als "Ontbrekende variaties aanmaken", alleen op de bewerkpagina zichtbaar en null-veilig.

## v4.126.1 - 2026-09-16

### Fixed
- **Een mislukte bevestigingsmail is nu terug te vinden.** `Orders::sendNotification()` meldt de fout bij de foutmelder (`report()`) en zet bestand en regel in het orderlogboek naast de melding; met alleen "Trying to access array offset on null" viel er niets te zoeken. De methode geeft nu `bool` terug, en de knoppen "Stuur bevestigingsmail" op de bestelling en in het orderscherm tonen een rode melding als de mail niet weg is, in plaats van altijd "verstuurd".

## v4.126.0 - 2026-09-16

### Added
- **Verlanglijst.** Tabellen `dashed__wishlists`/`dashed__wishlist_items`, `wishlistHelper()` (cookie-token, samenvoegen bij inloggen, e-mail overnemen uit de checkout), Livewire `wishlist.toggle`, `wishlist.count`, `wishlist.wishlist`, publieke pagina via builderblok `wishlist-block` (`wishlist_page_id`, `dashed:create-default-pages`), deellink `/verlanglijst/gedeeld/{token}`, herstel-link `/verlanglijst/herstel`, bewaar-mail, nieuwsbriefblok "Jouw verlanglijst" (per ontvanger, vereist dashed-core ≥ 4.64 en dashed-newsletter ≥ 4.17), segmentconditie `ecommerce.wishlist`, dashboardwidget "Meest gewenst", instelling `wishlist_enabled`, bewaartermijn voor gastlijsten.
- **Triggerregister voor verlaten-wagen-flows** (`AbandonedCartTriggers`): `cart_with_email`, `cancelled_order` en nieuw `wishlist` (herstart bij elke toevoeging, cooldown 30 dagen, wagenreeks gaat voor). `AbandonedCartSource` kreeg `isValid()`.

Deze verlanglijst stond eerder als v4.124.0 op de branch `feature/verlanglijst`; v4.124.1 en v4.125.0 op master bevatten hem niet. Vanaf v4.126.0 zit alles in één lijn.

### Fixed
- **Rate limit op `WishlistPage::saveByEmail()`.** Een lege lijst geeft alleen een boodschap (geen mail), en per IP-adres mogen hoogstens vijf keer per uur bewaar-mails de deur uit (`WishlistSaveThrottle`, `Illuminate\Support\Facades\RateLimiter`) — anders is het formulier een gratis spam-relay vanaf de afzender van de shop.
- **`WishlistHelper::productIds()` gememoiseerd.** Eén query per paginaweergave, hoeveel hartjes een pagina ook toont; de cache wordt geleegd bij `add()`, `remove()`, `useToken()`, `reset()` en na het samenvoegen in `claimForUser()`.

## v4.125.0 - 2026-09-16

### Changed
- **Verzendmethode-drempels worden getoetst op het bedrag ná korting.** `ShoppingCart::getAvailableShippingMethods()` trekt de kortingscode af voordat de minimale en maximale orderwaarde van een verzendmethode getoetst wordt, zodat een klant die met een korting onder de gratis-verzenddrempel zakt gewoon verzendkosten betaalt. Eerder gold de drempel voor de orderwaarde vóór korting. Cadeaubonnen zijn een betaalmiddel en tellen niet mee. De getoetste waarde wordt op € 0 afgekapt, zodat een korting die groter is dan de wagen nooit alle verzendmethodes laat verdwijnen (het probleem uit v4.67.3).

## v4.124.1 - 2026-09-15

### Changed
- **Na een geannuleerde of afgewezen betaling terug naar de checkout.** Voor elke betaalprovider tegelijk, want de terugkeer loopt centraal: de orderpagina van de klant (`Livewire\Frontend\Orders\ViewOrder`) en `TransactionController::complete()` sturen een geannuleerde bestelling nu via `ShoppingCart::cancelledPaymentRedirect()` naar de checkoutpagina met de melding `payment-declined-try-again`, in plaats van naar de homepage. Het winkelwagentje staat er nog, dus de klant kiest een andere betaalmethode. Zonder ingestelde checkoutpagina blijft de homepage over. `getCartUrl()`, `getCheckoutUrl()` en `getCompleteUrl()` geven `#` terug als de pagina ontbreekt in plaats van een fout.

### Fixed
- **Een geannuleerde betaling annuleerde een betaalde bestelling.** `OrderPayment::changeStatus('cancelled')` gaf altijd "cancelled" terug, en de klantpagina, de transactiecontroller en de pinterminal-job zetten dat door naar de bestelling. Een bestelling die betaald was maar nog een oudere, bij de PSP vervallen betaling had, werd zo geannuleerd zodra iemand de orderlink opende; de link in de fulfilment-mails wijst precies naar die laatste betaling, dus een terugzet naar onafgehandeld (met mail) leek de bestelling te annuleren. Nu annuleert een vervallen betaling de bestelling alleen als die niet (deels) betaald is en er geen andere betaling betaald of nog open is.

## v4.121.0 - 2026-09-11

### Security
Uit het Beveiligingsplaybook Dashed-projecten (M5, M7, M12); vereist dashed-core v4.62.0 voor `AdminActionMonitor` en `SecurityCheck::extend()`.
- **Pincode bij handmatig op betaald zetten.** `ManualPaymentPin` (`MANUAL_PAID_PIN`) op "Voeg betaling toe", "Registreer handmatige betaling" en de app-endpoint `mark-as-paid` (veld `pin`). Twee foute pogingen per kwartier geven een melding, vijf blokkeren; elke foute poging staat bij de bestelling. Zonder pincode uit, met een rij op de Beveiligingscheck. Bewust geen `Order::saving`-haak: kassa, webhooks en proforma zetten orders legitiem op betaald.
- **Handmatige betaling in de checkout.** `PaymentMethod::saving` zet een actieve checkoutmethode met psp `own` uit zodra `DASHED_ALLOW_OWN_PSP_IN_CHECKOUT=false` (standaard toegestaan); `dashed:disable-own-payment-methods`; rij op de Beveiligingscheck met de actieve methodes.
- **Beheeracties bewaken.** `EcommerceActionMonitor`: geldvelden op een product (numeriek vergeleken; "prijs drastisch verlaagd" onder `ALERT_PRICE_DROP_FRACTION`), betaalmethode aan of uit, en meer dan `ALERT_MARKED_PAID_PER_10_MIN` handmatige betaalmarkeringen per gebruiker in tien minuten (een mail per uur).

## v4.120.0 - 2026-09-11

### Security
- **Klant-uploads bij product-extra's van het type bestand lopen via `ProductExtraFile`.** Allowlist (`pdf, jpg, jpeg, png, gif, webp, doc, docx, xls, xlsx`, extensie afgeleid van de inhoud), maximaal 10 MB, en de globale `SafeUploadedFile`-controle uit dashed-core. De bestandsnaam is altijd `<uuid>.<ext>`; de client-naam komt nergens meer in het pad. Het object wordt `private` weggeschreven op de media-disk en de beheerder opent het in de bestelling via een tijdelijke, ondertekende URL van 30 minuten (`ProductExtraFile::adminUrl()`). Een al opgeslagen pad wordt bij opnieuw indienen alleen geaccepteerd binnen `dashed/product-extras/`, zodat een klant via Livewire geen ander bestand (een factuur) aan zijn bestelling kan hangen. Een geweigerd bestand geeft de melding `invalid-file-for-product-extra` in plaats van een stille opslag. Vereist dashed-core v4.61.0.

## v4.119.0 - 2026-09-10

### Added
- **Heropende bestellingen tellen alleen nieuwe zendingen mee.** Nieuwe kolom `fulfillment_reopened_at` op `dashed__orders`; `Order::changeFulfillmentStatus()` stempelt die bij elke overgang weg van `handled`. `Order::sinceFulfillmentReopened($query)` beperkt een query op zendingen of labels tot wat na die heropening is aangemaakt. De carrier-syncs van MyParcel en Veloyd gebruiken dat, zodat een bestelling die terug naar open is gezet niet door de al bezorgde pakketten meteen weer op afgehandeld belandt, maar pas als de nieuwe zending ook bezorgd is.
- **Status na het aanmaken van een label.** De app-endpoint voor labels aanmaken accepteert `set_fulfillment_status` (een geldige fulfilmentstatus) en zet de bestelling na een geslaagd label direct door, dezelfde optie als de labelacties in het CMS.

## v4.118.0 - 2026-09-09

### Added
- **Facturen en pakbonnen zijn afgeschermd.** `Order::createNormalInvoice()` en verwanten schrijven prive weg (`put(..., 'private')`), want de `dashed`-schijf is op S3 `visibility: public` en elk object was op naam rechtstreeks te openen. De downloadroute is nu de enige weg naar het bestand; die werkt op de orderhash (32 willekeurige tekens) en zit achter de verzoeklimiet `dashed-order-pages`, zodat een klant zonder account de factuur uit zijn bevestigingsmail blijft openen, ook uit oude mails. `downloadInvoiceUrl()`/`downloadPackingslipUrl()` geven daarnaast een ondertekende link zonder vervaldatum; met `dashed-ecommerce-core.invoices.require_signature` (`DASHED_INVOICE_REQUIRE_SIGNATURE`, standaard uit) eist de route die handtekening ook, tenzij de klant van de bestelling of een beheerder is ingelogd (`InvoiceAccess`). Een migratie zet `PrivatizeInvoicesJob` in de wachtrij die bestaande bestanden op prive zet; `dashed:privatize-invoices` doet hetzelfde met de hand.
- **Verzoeklimieten op de front-end-routes.** `throttle:dashed-order-pages` op factuur, pakbon, proforma, restbetaling en retourstatus; `throttle:dashed-cart` op toevoegen, bijwerken, verwijderen en herstellen; `throttle:dashed-discount-code` op de kortingscode. De aantallen staan in dashed-core bij Instellingen, Beveiliging.
- **robots.txt.** De bestel-, winkelwagen- en downloadroutes worden aangemeld bij `RobotsTxtBuilder` van dashed-core.
- **Orderwaarde voor verzendmethodes bijsturen.** `ShoppingCart::resolveShippingOrderValueUsing(?Closure $resolver)` registreert een closure die de orderwaarde krijgt waartegen de minimale en maximale orderwaarde van verzendmethodes getoetst worden (plus de cartregels) en de waarde teruggeeft die gebruikt moet worden. Zo kan een webshop bijvoorbeeld een groot product met een laag bedrag toch als "normale" bestelling laten verzenden in plaats van als brievenbuspakje. Geldt voor de wagen-gebaseerde aanroep in zowel de checkout als de hervalidatie bij het afrekenen; bij een expliciet meegegeven totaal (proforma) niet.
- **Bestelling wijzigen.** Nieuwe actie "Bestelling wijzigen" op de orderpagina met een eigen wijzigscherm (`Pages\ModifyOrder`), alleen beschikbaar zolang `Order::isModifiable()` true teruggeeft (diezelfde guard bewaakt zowel de knop als de pagina zelf). Het scherm toont eerst een bevestigingsstap die de wijziging samenvat (oude/nieuwe regels, bij- of terug te betalen bedrag) voordat er iets wordt weggeschreven. Onbetaalde orders zonder echt factuurnummer worden in plaats aangepast; betaalde of gefactureerde orders krijgen een vervangende order waarin het al betaalde bedrag verrekend wordt, zodat er alleen een meerprijs openstaat. De oude order wordt geannuleerd of gecrediteerd en gekoppeld via de nieuwe kolom `replaced_by_order_id`. Domeinlogica in `Classes\OrderModificationService`, totalen in `Classes\OrderTotalsCalculator`.
  - Twee onafhankelijke voorraadschakelaars: "Al verzonden" voor de oude order (voorkomt dat producten die de deur al uit zijn terug de voorraad in geboekt worden) en "Voorraad nieuwe order afboeken" voor de vervangende order.
  - `OrderModifiedMail` naar de klant met een betaallink bij een meerprijs of een terugstortmelding bij te veel betaald; volgt het bestaande `RegistersEmailTemplate`-patroon, dus per site editbaar in de CMS en wordt per locale van de order geresolved. De nieuwe factuur van de (gewijzigde of vervangende) bestelling gaat als PDF mee als bijlage — de service slaat `SendInvoiceJob` bewust over, dus zonder die bijlage zou de klant de factuur nooit krijgen. Een ontbrekende PDF houdt de mail niet tegen.
  - `Order::overpaidAmount()` plus de actie "Terugstorting registreren" om een teveel betaald bedrag als afgehandeld te markeren. Het bedragveld is begrensd op minimaal 0,01 en maximaal het teveel betaalde bedrag, zodat een typefout een validatiemelding geeft in plaats van een onbehandelde exception.
  - De productzoeker in het wijzigscherm is gescoped op de site van de bestelling, zodat er op een multi-site-installatie geen product van een andere webshop op een order kan belanden.
  - Een procentuele kortingscode wordt bij een wijziging herrekend over het nieuwe subtotaal (zelfde regels als de winkelwagen: per regel getoetst op `valid_for`, per stuk afgerond, niet over verzend- en betaalkosten). Codes met een vast bedrag blijven bevroren op het bij het afrekenen afgesproken bedrag. De bevestigingsstap toont het toegepaste kortingsbedrag.
  - Niet-bewerkbare regelvelden (`sku`, `discount`, `is_pre_order`) blijven staan zolang een regel over hetzelfde product gaat, maar verhuizen niet mee naar een ander product. Zet de beheerder in een bestaande regel een ander product, dan komt de sku van dát product (zelfde conventie als de winkelwagen), en een nieuw toegevoegde productregel krijgt zijn sku uit het product in plaats van leeg te blijven. Zonder dat onderscheid hield een omgezette regel de sku van zijn voorganger — bij een omgezette verzendkostenregel boekte een echt product zich dan als verzendomzet — en viel een order met een lege sku uit de verkochte-aantallen (`sku NOT IN (...)` is bij NULL nooit waar). De bevestigingsstap bepaalt de sku met exact dezelfde methode, zodat het getoonde kortingsbedrag niet kan afwijken van wat er weggeschreven wordt.
  - Wordt de korting afgetopt omdat er minder op de bestelling overblijft dan de korting, dan komt dat in het orderlogboek te staan (`order.discount.capped`, met het oorspronkelijke bedrag, het afgetopte bedrag en het verschil) en waarschuwt de bevestigingsstap er vooraf voor. Bij een cadeaubon wordt de bon met code genoemd: dat saldo wordt bewust niet automatisch teruggeboekt, dus het moet handmatig gecorrigeerd worden.
  - De kortingsboekhouding blijft bij een wijziging per saldo onaangeraakt: `discount_amount`, `used_amount`, `reserved_amount` en `stock_used` van de gekoppelde code (ook van een cadeaubon) zijn na afloop gelijk aan ervoor, in beide takken en bij elke status. De vervangende order erft de code en verbruikt hem dus niet een tweede keer.
  - De vervangende order krijgt `created_at` van de eerste betaling (net als `markAsPaid()` doet), zodat omzet niet van de betaalmaand naar de maand van de wijziging verschuift.
  - `packed_at`, `invoice_send_to_customer`, `is_proforma`, `proforma_sent_at` en `cart_id` gaan niet mee naar de vervangende order.
  - `Order::markAsCancelled()` heeft een tweede parameter `$refillStock` gekregen zodat al verzonden producten niet terug in voorraad komen, en een derde `$refillDiscount` (default `true`, dus bestaand gedrag) om de kortingstellers met rust te laten wanneer de "annulering" in werkelijkheid een verplaatsing naar een vervangende order is.
  - `Order::markAsCancelledWithCredit()` heeft `$sendAdminEmail` en `$refillGiftcard` gekregen (beide default `true`, dus bestaand gedrag). Een wijziging via de credittak stuurt de beheerders daardoor geen annuleringsmail, laat de fulfillment-status van de oude order ongemoeid (geen `FulfillmentStatusHandledMail` en geen inschrijving in de na-aankoop-flows) en stort de cadeaubon niet terug.
- **Klantgegevens meekopiëren naar de kassa.** De actie "Kopiëren naar kassa" op de orderpagina heeft een vinkje "Klantgegevens meekopiëren" gekregen dat standaard aan staat. Staat het aan, dan komen naam, e-mail, telefoonnummer, adres, bedrijfsnaam, btw-nummer en de factuurgegevens van de bestelling mee op de kassa-winkelwagen (de omgekeerde afbeelding van `ConceptOrderService::saveAsConcept()`), zodat de kassamedewerker ze niet hoeft over te typen. De gekoppelde klant gaat alleen mee als de bestelling echt aan een klant hangt en niet aan de kassamedewerker zelf: `saveAsConcept()` valt voor `user_id` terug op de medewerker, en die terugval hoort niet als klant op een nieuwe verkoop te belanden. `ConceptOrderService::copyIntoCart()` heeft er een derde parameter `$copyCustomerDetails` voor (default `false`, dus bestaand gedrag voor bestaande aanroepen).
- Recommendation engine with 7 placement adapters (cart/checkout/product-detail/3 mailables/popup). See docs/recommendations.md.

### Fixed
- **Verkoopdoelen-widget gaf een fout bij het lazy laden op het dashboard.** `DoelenWidget` stond wel in de `dashboardWidgets`-builder maar niet in `->widgets([...])` van de plugin, en was dus nergens als Livewire-component geregistreerd. Zolang de grid elke widget in de paginarequest zelf mountte viel dat niet op, maar sinds het lazy laden (dashed-core v4.56.0) vraagt de browser de inhoud in een eigen `livewire/update`-verzoek op, en Livewire kon de componentnaam toen niet meer naar de klasse terugvertalen: een 419 (release token mismatch) in plaats van de widget. De widget staat nu in de widgetlijst van de plugin, en `DashboardWidgetRegistrationTest` in de root controleert voortaan voor elke widget in de builder dat de naam terug te vinden is.
- **Cart-badge crashte op een vervalst Livewire-verzoek.** `CartCount` had `$cartCount` als publieke eigenschap en echode die rechtstreeks in de view. Livewire laat een browser elke publieke eigenschap zetten via de `updates` in het verzoek, dus een array daarin gaf `htmlspecialchars(): Argument #1 ($string) must be of type string, array given` op `livewire/update` (ruim duizend keer sinds maart), en een getal werd zonder meer getoond. Het aantal is nu afgeleide staat: `render()` leest het per keer uit de winkelwagen en er is geen publieke `$cartCount` meer om te zetten. De view krijgt `$cartCount` nog steeds mee, dus thema-overrides van `cart/cart-count.blade.php` hoeven niet aangepast.
- **Fatal error op de productdetailpagina onder PHP 8.4.** `CrossSellVariantPicker` herdeclareerde de property `$addedVia` met een andere default (`'cross_sell'`) dan de trait `ProductCartActions` (`null`). PHP 8.4 beschouwt dat als een incompatibele compositie en gooit een fatal error (`define the same property ($addedVia) ... the definition differs and is considered incompatible`). De property-default is verwijderd; de waarde wordt nu in `mount()` gezet.

## v4.82.1 - 2026-07-20

### Fixed
- **"Openstaande bestellingen" telde te veel.** De telling (`Product::openOrdersCount()`, gebruikt in de producten- en productgroep-kolom "Openstaande bestellingen") filterde op `whereNotIn('fulfillment_status', ['handled', 'partially_handled'])`, waardoor orders die al `in_treatment`, `packed`, `ready_for_pickup` of `shipped` waren óók meetelden. Telt nu strikt `fulfillment_status = 'unhandled'` (niet afgehandeld), consistent met de open-orders-widgets.
- Ook de **"Onafgehandelde orders"**-stat bovenaan de bestellingen-lijst (`OrderUnhandledStat`) en de bijbehorende doorklik-filter tellen/filteren nu strikt op `unhandled`. De losse filteroptie "Onafgehandeld (alles behalve afgehandeld)" blijft als brede keuze beschikbaar.

## v4.82.0 - 2026-07-19

### Fixed
- **Zwevende omzet bij betaalde proforma-/concept-facturen.** Een proforma die bijv. vanuit de POS gemaild werd, hield zijn `created_at` op het moment van aanmaken. Omdat alle omzetstatistieken (`DailyRevenueStats`, `MonthlyRevenueStats`, `YearlyRevenueStats`, `InsightsService`) op `created_at` bucketen, telde een concept dat in januari verstuurd en in februari betaald werd in de verkeerde periode. `Order::alignCreatedAtToFirstPayment()` zet `created_at` nu bij de eerste betaling gelijk aan de oudste betaalde `OrderPayment` (of `now()` als er geen betaalregel is). Wordt aangeroepen vanuit `markAsPaid()`, `markAsPartiallyPaid()` en `markAsWaitingForConfirmation()`, met een `isConcept()`-guard zodat de datum alleen bij de eerste overgang uit `concept` wordt gezet en daarna nooit meer verschuift. Normale webshop-orders (starten als `pending`) blijven onaangeraakt.
- **Terugwerkende correctie.** Migratie `2026_07_19_120000_realign_proforma_created_at_to_first_payment` trekt bestaande betaalde proforma-orders eenmalig recht naar hun eerste betaaldatum via `Order::realignProformaCreatedAtToFirstPayment()` (query-builder update, zonder events/`updated_at`-bump).

## v4.57.3 - 2026-06-11

### Fixed
- **Nalevering-melding op de productdetailpagina.** De `stock-text` component op `templates/products/show-product.blade.php` kreeg geen `cartQuantity` doorgegeven, waardoor de bestaande "X op voorraad, de rest op nalevering"-melding nooit verscheen wanneer een klant van een backorderbaar product (`use_stock` + `out_of_stock_sellable`) meer dan de fysieke voorraad in de mand legde. `:cartQuantity="$quantity"` wordt nu doorgegeven zodat de melding live meebeweegt met de hoeveelheid-selector. De winkelwagen (`cart-items.blade.php`) gaf `cartQuantity` al door.

## v4.36.7 - 2026-05-26

### Fixed
- **POS afrekenen met €0 totaal werkt nu.** Een gratis order (volledige korting / cadeaubon dekt totaal / gratis product) gooide `Trying to access array offset on null` op `PointOfSaleApiController.php:1170` zodra je op "Markeer als betaald" klikte. Root cause: de POS-frontend stuurt bij €0 geen `paymentMethod` payload mee, maar de controller deed `PaymentMethod::find($paymentMethod['id'])` zonder null-check.
  - `markAsPaid` + `checkPinTerminalPayment` resolven `order` en `paymentMethod` defensief (`is_array(...) ? $input['id'] : null` voordat `find()` aangeroepen wordt) en returnen 400 als een verplichte parameter ontbreekt.
  - `paymentMethod` mag nu null zijn als `$order->total <= 0`; cash-validaties ("Geen bedrag ingevoerd" / "Bedrag is te laag") worden overgeslagen.
  - `OrderPayment` wordt aangemaakt met `payment_method_id = null` en `payment_method = 'Gratis'` als er geen methode is.
  - Loops over `orderPayments` lezen `paymentMethod?->name` null-safe.
- **Lege orderbevestigings-popup na een €0 afrekening.** De Alpine `x-if="order && firstPaymentMethod"` bleef false omdat de backend `firstPaymentMethod: null` stuurde bij gratis orders, waardoor de popup blanco rendert. Nieuwe `resolveFirstPaymentMethodPayload()` helper geeft altijd een payload terug (met placeholder `name: 'Gratis'`, `is_cash_payment: false`) zodat de popup blijft renderen.
- **Filament POS-trait robuust voor €0** in `CreateManualOrderActions`: undefined `$paymentMethod['name']` in `createOrder()` (regel 478) opgelost via `PaymentMethod::find($this->payment_method_id)` met `'Betaalkosten'` fallback. Cash-validaties in `markAsPaid()` worden bij `$this->totalUnformatted == 0` overgeslagen. `finishPaidOrder()` leest `$orderPayment->paymentMethod?->is_cash_payment` null-safe.

## v4.36.0 - 2026-05-25

### Added
- **GS1 / EAN flow vanaf productenlijst.** Eén "GS1"-button-group bovenaan `ListProducts` met twee acties:
  - **Exporteer voor GS1**: genereert via `Gs1ExportBuilder` een Excel met alle producten zonder EAN (`public=true`, niet-bundel) in het 13-koloms GS1-formaat. GTIN-kolom wordt leeg gelaten zodat de gebruiker `1, 2, 3 ...` placeholders kan invullen of gewoon kan uploaden in mijnGS1. Per-rij waardes komen uit een 3-laagse `Gs1MetaResolver` (shop-default via Customsetting → categorie-override → product-override). Afbeelding-URL valt terug op `$product->firstImage` via `mediaHelper()->getSingleMedia(..., 'original')->url` als er geen `gs1_image_url` override is.
  - **Sync EAN uit GS1 bestand**: upload het Excel dat je in mijnGS1 hebt gedownload. `Gs1EanSyncer` leest via `Gs1FileReader`, indexeert alle producten op naam (alle translatable locales, genormaliseerd), en wijst per rij een EAN toe alleen als het product nog géén EAN heeft. Notification toont counts voor `updated`, `alreadyInSync`, `skippedHasEan`, `notFound`, `conflicts`. Idempotent.
- **Hybride GS1-defaults configurabel.** `Gs1SettingsPage` (per site: classificatie, verpakkingstype, merk/submerk, taal, land, aantal, eenheid, consumenteneenheid, contractnummer) + optionele override-secties op `ProductCategoryResource` en `ProductResource` met dezelfde velden. Migraties `add_gs1_fields_to_products` en `add_gs1_fields_to_product_categories`.
- **Centrale `PaymentTransactionStarter::start($orderPayment, $context)`** vervangt elke directe `paymentServiceProviders[psp]::startTransaction()`-aanroep. Bij elke `Throwable`:
  - schrijft een `OrderLog` met tag `order.payment-start.failed` en note `[context] ExceptionClass: message (in file.php:line)`,
  - stuurt `AdminNotifier::send(new AdminPaymentStartFailedMail(...), Mails::getAdminNotificationEmails())` zodat admins per e-mail en (indien geconfigureerd) per Telegram op de hoogte zijn met de exacte foutmelding,
  - gooit de originele exception opnieuw zodat callers hun eigen UX-respons (back-redirect, terug naar checkout, status-array) ongewijzigd behouden.

  Geïntegreerd in alle 6 PSP-start-callsites: `Livewire/Frontend/Checkout/Checkout.php` (`CONTEXT_CHECKOUT`), `Classes/PinTerminal.php` (`CONTEXT_POS_PIN_TERMINAL`), `Controllers/Frontend/TransactionController.php` (`CONTEXT_PAYMENT_LINK_RETRY`), `Controllers/Frontend/RemainderPaymentController.php` (`CONTEXT_REMAINDER_PAYMENT`), `OrderResource/Concerns/CreateManualOrderActions.php` + `CreateManualOrderActions2.php` (`CONTEXT_MANUAL_ORDER`).
- **`AdminPaymentStartFailedMail`** implementeert `RegistersEmailTemplate` (verschijnt in CMS als bewerkbare template "Betaling kon niet gestart worden (beheerder)") + `SendsToTelegram` (rendert TelegramSummary met emoji ⚠️, order #, context, PSP, betaalmethode, bedrag, klant, e-mail, foutklasse, foutmelding, locatie, link naar CMS).

## v4.27.1 - 2026-05-11

### Changed
- `OrdersRelationManager` op cadeaukaart/kortingscode-edit linkt nu naar de **view**-pagina van de order in plaats van de edit-pagina. `EditAction` is verwijderd, `ViewAction` en `recordUrl()` wijzen beide naar `OrderResource::getUrl('view', ['record' => $record])` zodat zowel de actie-knop als een klik op de rij in de view-modus opent.

## v4.27.0 - 2026-05-11

### Added
- **Gekoppelde-bestellingen-tabel op cadeaukaart- en kortingscode-edit.** Nieuwe `OrdersRelationManager` (gedeeld tussen `GiftcardResource` en `DiscountCodeResource`, beide draaien op het `DiscountCode`-model met `hasMany orders()`) toont onder elke kaart/code een tabel met factuurnummer, klantnaam (`Order::getNameAttribute()`), status- en fulfillment-badges, kortingsbedrag, totaal en besteldatum. View/Edit-actions linken door naar `OrderResource::edit`. Paginated 10/25/50, sortable op alle kolommen, default gesorteerd op `created_at desc`.

## v4.26.1 - 2026-05-11

### Added
- **Openstaande Bestellingen-tabel: gekozen product-opties onder de productnaam.** `OpenOrderProductsTable` rendert `OrderProduct.product_extras` als description onder de `name`-kolom (`Naam: Waarde | Naam: Waarde`), zodat picker direct ziet welke variant/optie er gekozen is zonder de bestelling te hoeven openen.

## v4.26.0 - 2026-05-11

### Added
- **Checkout-livewire voedt globale e-mail-captura.** `Checkout::updatedEmail()` roept `Dashed\DashedCore\Classes\EmailCapture::capture()` aan zodra er een geldig adres ingevuld wordt, met `source='checkout'`.
- **`Order::creating`-vangnet voor e-mail-captura.** Bestellingen die niet via de browser-checkout binnenkomen (Bol, marketplaces, manueel-aangemaakt) voeden óók de captura met `source='order:{order_origin}'`. Captura mag de order-save niet blokkeren — uitzonderingen worden via `report()` afgevangen. Vereist dashed-core ≥ v4.7.0.

## v4.25.0 - 2026-05-10

### Added
- **Cadeaukaarten-overzicht: stats-widget bovenaan met drie KPI's.** `GiftcardStats` (`StatsOverviewWidget`) toont:
  - **Cadeaukaarten met saldo** — aantal niet-verlopen kaarten met `discount_amount > 0`.
  - **Waarde nog te besteden** — som `discount_amount` over actieve (niet-verlopen) kaarten.
  - **Totaal uitgegeven** — som `used_amount` over alle kaarten.
  Geregistreerd als header-widget op `ListGiftcards` en als Livewire-component in de service provider.

## v4.24.6 - 2026-05-10

### Fixed
- **`next_mail_at`-backfill werkte niet op envs die v4.24.0/v4.24.1 al gedraaid hadden.** Migratie `2026_05_10_180000` kreeg in v4.24.2 inline-backfill, maar op installaties waar 180000 al in de migrations-tabel stond (van v4.24.0/v4.24.1, alleen schema, geen backfill) bleef die update dead code. Nieuwe migratie `2026_05_10_183000` dwingt de backfill alsnog af voor alle actieve enrollments waar `next_mail_at` nog NULL is. Op fresh envs is dit een no-op.

## v4.24.5 - 2026-05-10

### Changed
- **Proforma/concept-enrollments worden nu eenmalig volledig verwijderd i.p.v. gecanceld.** Migratie `2026_05_10_181500` deleted op fresh envs direct alle enrollments waarvan de bijbehorende order `invoice_id IN (PROFORMA, RETURN)` of `status IN (concept, cancelled)` heeft. Nieuwe follow-up migratie `2026_05_10_182500` ruimt op envs die de v4.24.3-versie al draaiden óók de eerder gecanceld-met-`proforma_order`-rijen op zodat overal hetzelfde eindbeeld ontstaat.

## v4.24.4 - 2026-05-10

### Added
- **Kolom 'Geannuleerd op' in de opvolg-mail enrollments-widget is nu sorteerbaar.** Standaard verborgen via toggle; aanzetten via de kolom-toggle bovenin de tabel.

## v4.24.3 - 2026-05-10

### Changed
- **Bestaande opvolg-mail-inschrijvingen voor PROFORMA / RETURN / concept / cancelled orders worden nu eenmalig gecanceld** via migratie `2026_05_10_181500`. Vóór v4.24.0 vuurde de fulfillment-status-listener ook op concept-bewerkingen, dus die orders kregen ten onrechte enrollments. Cancel-reden = `proforma_order` (Filament-widget toont 'Proforma / concept-order' in oranje); rijen blijven bestaan voor audit, `next_mail_at` wordt geleegd zodat ze uit het sortering-overzicht verdwijnen.

## v4.24.2 - 2026-05-10

### Changed
- **Migratie `2026_05_10_180000_add_next_mail_at_to_order_flow_enrollments` doet nu zelf de backfill.** Direct na de schema-wijziging itereert hij over enrollments waarvoor `next_mail_at` nog leeg is en roept `recomputeNextMailAt()` aan. Per-rij errors worden gerapporteerd maar blokkeren de migratie niet. De `dashed:backfill-order-flow-enrollment-next-mail-at` command blijft beschikbaar voor handmatige hercomputaties (bv. na flow-edits met `--all`).

## v4.24.1 - 2026-05-10

### Fixed
- **`SendLatePaidAdminNotification` crashte met "Call to undefined method __invoke()"** op installaties met een gecachete `bootstrap/cache/events.php` van vóór v4.22.1 (toen de klasse nog event-listener voor `OrderMarkedAsPaidEvent` was). Backwards-compat `handle(OrderMarkedAsPaidEvent $event)` shim toegevoegd die doorroutet naar de bestaande observer-logica; `saved()` blijft idempotent door `wasChanged('status')`-check zodat geen dubbele Telegram-meldingen.

## v4.24.0 - 2026-05-10

### Added
- **POS: meerdere cadeaubonnen stapelen via eigen knop in het actie-grid.** "Korting toepassen" en nieuwe knop "Cadeaubon toepassen" delen één grid-cel (elk halve breedte) zodat de overige actieknoppen op dezelfde hoogte blijven staan. Knop-tellers tonen het aantal toegepaste codes / bonnen. Nieuwe Filament-popup `redeemGiftCardForm` met dezelfde input-styling als `createDiscountForm` toont reeds toegepaste bonnen + saldo + verwijder-knop, en accepteert opeenvolgende codes (tot het cadeaubon-totaal het ordertotaal dekt).
- **Cadeaubon-saldo wordt vóór afrekenen geconsolideerd op de eerste bon.** Bij ≥2 toegepaste cadeaubonnen verschuift `PointOfSaleApiController::createOrder` het saldo van bonnen 2..N naar bon 1 (per stuk een `giftcard.merged_to_primary` / `giftcard.merged_from_secondary`-log met oud/nieuw saldo). De cart wordt herschreven naar één entry zodat klanten één fysieke kaart kunnen meenemen voor het restsaldo.
- **Zero-total shortcut.** Wanneer cadeaubonnen het volledige ordertotaal dekken slaat de POS de betaalmethode-popup over: "Betaal X" wordt "Afronden", `selectPaymentMethod(null)` finaliseert via `POSHelper::finishPaidOrder('paid', 'handled')` en de bevestigings-popup verschijnt direct (response bevat `alreadyPaid: true`).
- **Order-flow enrollments: `next_mail_at`-kolom + sortering.** Nieuwe `next_mail_at` timestamp op `dashed__order_flow_enrollments` (migratie `2026_05_10_180000`, met index). `OrderFlowEnrollment::recomputeNextMailAt()` herberekent het tijdstip op basis van eerstvolgende onverzonden actieve stap (`started_at + send_after_minutes`). Wordt automatisch gezet bij enrollment-creatie (`QueueOrderFlowEmailsListener`), na elke verzonden stap (`markStepSent`), en geleegd bij annulering (`recent_paid_order` / `mail_failed`). Filament-widget `OrderHandledFlowEnrollments` toont de kolom met description ("staat klaar" / "over X" / "alle mails verstuurd" / "flow gestopt") en is sorteerbaar; ook **Klant** (JOIN op `dashed__orders.last_name + first_name`), **Platform** (`chosen_review_url_label`) en **Verzonden** (`JSON_LENGTH(sent_steps)`) zijn nu sorteerbaar.
- **Backfill-command `dashed:backfill-order-flow-enrollment-next-mail-at`** vult `next_mail_at` voor bestaande enrollments. Optie `--all` forceert een herrekening over alles (gebruik na flow-edits).
- **`DiscountCodeLog::tag()` rendert nu `giftcard.redeemed`, `giftcard.merged_to_primary`, `giftcard.merged_from_secondary` en `discountcode.applied`** met leesbare zinnen i.p.v. "ERROR tag niet gevonden". Inclusief order-label (factuurnummer of id).

### Changed
- **Cadeaubon-only orders koppelen weer via legacy `discount_code_id`-FK.** `PointOfSaleApiController::createOrder` zet `discount_code_id = primaryGiftCard->id` en `order->discount = redeemed` zodat het bestaande `Order::created`-event het saldo afboekt en `giftcard.order.transaction.started` logt. Bij combo (kortingscode + cadeaubon) blijft `discount_code_id` op de kortingscode; cadeaubonnen worden dan handmatig afgeboekt zoals voorheen. Per-cadeaubon `OrderPayment`-regels worden niet meer aangemaakt — het saldo verlaagt al `order->total`, dus de paid-amount-check blijft kloppen zonder extra payment-regel.
- **Kortingscode-dropdown in de POS filtert cadeaubonnen weg.** `Select::make('discountCode')` op `POSPage` gebruikt nu `DiscountCode::usable()->where('is_giftcard', 0|null)`. Voorheen kon je een cadeaubon kiezen en kreeg je daarna "Kortingscode niet geldig" omdat `applyDiscountCode()` giftcards alsnog weigerde.
- **`POSCart::applyDiscountCode()` geeft specifieke foutmeldingen** in plaats van één generiek "niet gevonden of niet geldig": "is een cadeaubon", "nog niet geldig", "verlopen", "voorraad op", "niet geldig voor deze winkel", "niet gevonden".
- **`Order` casts `applied_discount_codes` en `applied_gift_cards` als array** zodat insert-statements de JSON-kolommen niet meer als ruwe array proberen weg te schrijven (Array to string conversion bij afrekenen).

### Fixed
- **`POSHelper::finishPaidOrder()` crashte bij cadeaubon-betaalde orders.** `$orderPayment->paymentMethod->is_cash_payment` benaderd zonder null-check; cadeaubon-OrderPayments hebben geen `payment_method_id` (psp='giftcard'). Null-safe gemaakt met `?->`.
- **Concept- en proforma-orders triggeren geen opvolg-mails meer.** `QueueOrderFlowEmailsListener` slaat orders met `invoice_id IN (PROFORMA, RETURN)` of `status IN (concept, cancelled)` over voordat de fulfillment-status-flow start.

## v4.23.1 - 2026-05-10

### Fixed
- **Facebook Pixel events sturen nu `content_ids` mee.** `AddToCart`, `ViewContent`, `InitiateCheckout`, `AddPaymentInfo` en `Purchase` voegen voortaan `content_type: 'product'`, `content_ids` (product->id als string, matcht het catalog feed), `contents` (per item id+quantity+item_price), `value` en `currency` toe. Daarvoor vuurden de events zonder enige product-data, waardoor Meta Events Manager "No content IDs received in last 7 days" meldde en dynamic retargeting ads niets hadden om op te matchen. Voor `InitiateCheckout` en `Purchase` ook `num_items` toegevoegd.
- **`Checkout::submit()` dispatcht `checkoutSubmitted` nu met payload.** Bouwt een `items`-array (zelfde shape als `checkoutInitiated`) en geeft `cartTotal` mee, zodat `AddPaymentInfo` `content_ids` kan vullen. Voorheen werd het event leeg gedispatcht.

## v4.23.0 - 2026-05-09

### Added
- **Meerdere kortingscodes tegelijk in de POS.** Nieuwe `applied_discount_codes` JSON-kolom op `dashed__pos_carts` en `dashed__orders` (migratie `2026_05_09_120000`). Cumulatie-regel: maximaal één procentuele code (`type=percentage`) tegelijk, vaste-bedrag-codes mogen onbeperkt stapelen. `POSCart::applyDiscountCode($code)` valideert (bestaat, niet-cadeaubon, niet duplicate, percentage-uniek) en voegt toe; `POSCart::removeDiscountCode($code)` haalt 'm weer eraf, zelfde patroon als `applyGiftcard`/`removeGiftcard` uit v4.21.0.
- **`PointOfSaleApiController::calculatePosCartTotals` accepteert nu meerdere kortingscodes.** Signatuur naar `?Collection<DiscountCode>|DiscountCode|array|null`; backwards-compat blijft. Levert per toegepaste code een breakdown-regel (`code`, `discount_code_id`, `type`, `applied_amount`).
- **`updateCart`-respons levert nu cadeaubon-data.** Per kaart een lijst (`code`, `discount_code_id`, `balance(Formatted)`, `redeemed(Formatted)`) + `giftCardsTotal` zodat de POS-cart-totalen elk verzilverde cadeaubon afzonderlijk kunnen tonen met verwijderknop. `totalUnformatted` trekt het cadeaubon-totaal af zodat het cart-totaalbedrag klopt.
- **POS-blade toont cadeaubon-overzicht in het cart-totalenpaneel.** Per toegepaste cadeaubon een regel met code + verzilverd bedrag en een verwijderknop (roept `removeGiftCardCode` op `POSPage` aan). Bij twee of meer bonnen verschijnt een "Cadeaubonnen totaal"-regel.

### Changed
- **"Ex/Incl BTW"-knop verplaatst van pill bovenin naar grote kaart-knop in het actie-grid** (naast Voorraadbeheer, zelfde stijl). Label past zich aan: "Toon prijzen incl BTW" / "Toon prijzen ex BTW".

### Fixed
- **Attributie wordt voortaan altijd doorgezet naar de Order, ook bij gedeeltelijke UTM-sets.** `Order::saving` roept `AttributionTracker::attachToOrder` nu altijd aan zodra de `utm_source`-kolom bestaat (idempotent dankzij per-kolom `empty()`-check). Voorheen werd de aanroep overgeslagen wanneer er ook maar één UTM-veld al gevuld was, waardoor cart-UTMs niet meer aangevuld werden uit sessie en omgekeerd.
- **`AttributionTracker::attachToOrder` merget cart-touches én sessie-touches.** Cart wint waar gevuld; sessie vult de gaten. Voorheen werd één bron gekozen en de andere genegeerd, dus een cart met alleen `landing_page` overschreef de UTMs uit de sessie niet meer.
- **`landing_page` en `landing_page_referrer` komen voortaan uit de first-touch** (met fallback naar last-touch). Dat is letterlijk de URL waar de bezoeker binnenkwam; de oude logica overschreef die met de last-touch-URL.
- **`CaptureAttributionMiddleware` synchroniseert nieuwe UTM-/click-id-touches direct naar de cart die via cookie aan de visitor hangt.** Voorheen stonden nieuwe UTMs wel in de sessie maar niet op de cart, en raakten ze kwijt zodra de cart in een latere request via de cookie geladen werd.

## v4.22.1 - 2026-05-09

### Changed
- **`SendLatePaidAdminNotification` is nu een Eloquent observer i.p.v. `OrderMarkedAsPaidEvent`-listener.** Dekking uitgebreid naar ALLE transities naar `paid`: pending/concept → paid, partially_paid → paid, en waiting_for_confirmation → paid. Voor de twee laatste dispatcht `Order::markAsPaid()` (eerste branch) géén `OrderMarkedAsPaidEvent`, waardoor die transities voorheen niet gevangen werden. De observer hookt op `Order::saved` en gebruikt `wasChanged('status')` + `getOriginal('status')` om de transitie te detecteren. Geregistreerd via `Order::observe(...)` in `DashedEcommerceCoreServiceProvider::bootingPackage()`.
- **5-minuten "late payment" threshold verwijderd.** De observer vuurt nu direct bij elke transitie naar paid; voor de pending/concept → paid transitie wordt nog steeds dedup gedaan tegen `OrderOrigins::shouldNotifyAdmin($origin, 'telegram')` zodat de standaard SendInvoiceJob admin Telegram-melding voor 'own'/'Bol' enz. niet verdubbelt.
- **Telegram-titel context-bewust.** `AdminOrderPaidLaterMail` accepteert nu een tweede constructor-param `$previousStatus`. Titel: "Bestelling betaald #X" (default), "Restant betaald op bestelling #X" (vanuit partially_paid), "Bestelling bevestigd & betaald #X" (vanuit waiting_for_confirmation). Veld "Onbetaald gebleven" wordt verborgen wanneer < 1 min.

## v4.22.0 - 2026-05-09

### Added
- **Telegram melding bij later-betaalde orders.** Nieuwe `AdminOrderPaidLaterMail` (Telegram-only) en `SendLatePaidAdminNotification`-listener op `OrderMarkedAsPaidEvent` voor het scenario waarin een POS- of concept-order pas later betaald wordt (typisch via "Stuur betaallink"). Vuurt alleen wanneer (a) `status === 'paid'`, (b) `created_at` meer dan 5 minuten geleden is, en (c) de order-origin geen Telegram admin-notify aan heeft staan via `OrderOrigins::shouldNotifyAdmin($origin, 'telegram')` — daarmee voorkomen we dubbele meldingen voor origins zoals 'own' of 'Bol' waar `SendInvoiceJob` al de standaard "Nieuwe bestelling" Telegram stuurt. De Telegram-titel toont "Bestelling alsnog betaald #INV-X" en bevat een extra veld "Onbetaald gebleven" met de duur (min/uur/dagen). Loggt `order.paid-later.telegram-notification.sent` op succes en `…failed` bij exceptions.
- **Voorraad-kolom op de OpenOrderProducts-tabel.** Naast "Aantal" (= openstaande aantal te leveren) toont de tabel nu een "Voorraad"-badge per regel: groen wanneer voorraad ≥ aantal, geel wanneer voorraad < aantal (deels leverbaar), rood bij ≤ 0. Producten zonder voorraadbeheer (`use_stock=false`) tonen ∞ wanneer `stock_status='in_stock'`, anders 0. Sortable via `LEFT JOIN dashed__products.stock`. `product` was al eager-loaded in `OpenOrderProductResource::getEloquentQuery`, dus geen N+1.

## v4.21.0 - 2026-05-09

### Added
- **Meerdere cadeaubonnen tegelijk inleveren in de POS.** Nieuwe `applied_gift_cards` JSON-kolom op `dashed__pos_carts` en `dashed__orders` houdt per POSCart een lijst van toegepaste cadeaubonnen bij. `POSCart::applyGiftcard($code)` valideert en voegt toe (controleert bestaan, `is_giftcard=1`, geldigheidsperiode, saldo > 0, geen duplicate). `POSCart::removeGiftcard($code)` haalt 'm weer eraf. `POSCart::appliedGiftCardsTotal()` retourneert het samengevoegde saldo.
- Nieuwe header-action **"Cadeaubon inleveren"** op `POSPage` (icoon `heroicon-o-gift`). Modal met code-input, helpertekst toont al-toegepaste bonnen, submit roept `applyGiftCardCode()` aan en geeft een notification met succes of fout.
- `PointOfSaleApiController::calculatePosCartTotals()` retourneert nu ook `giftCards` (lijst met `code`, `discount_code_id`, `balance`, `redeemed`), `giftCardsTotal` en `totalAfterGiftCards`. Per cadeaubon `min(saldo, resterend totaal)` zodat eerstvolgorde-eerst-uitgeput werkt.
- Order finalisatie in POS: `Order.applied_gift_cards` wordt opgeslagen, per cadeaubon wordt het saldo van de `DiscountCode` afgeboekt + `DiscountCodeLog::createLog(tag: 'giftcard.redeemed')` + losse `OrderPayment` (`psp='giftcard'`, `payment_method='Cadeaubon <code>'`, `status='paid'`) per kaart aangemaakt. Op de POSCart wordt `applied_gift_cards` daarna geleegd.

### Fixed
- `body-extend.blade.php` registreert Livewire-event listeners (`productAddedToCart`, `viewProduct`, `cartInitiated`, `checkoutSubmitted`, `orderPaid`) nu defensief: als `window.Livewire` al bestaat bind direct, anders luister op `livewire:init`. Voorheen liep registratie altijd via `addEventListener('livewire:init', ...)` waardoor de callback nooit kwam wanneer `@livewireScripts` vóór deze tag stond. Daardoor werden Facebook Pixel events (AddToCart, ViewContent, AddPaymentInfo, Purchase, InitiateCheckout) en de bijbehorende GA4 / TikTok-tracking calls niet afgevuurd.

## v4.20.0 - 2026-05-07

### Added
- Derde tab "Gegroepeerd per productgroep" op `OpenOrderProducts` resource. Aggregeert openstaande orderregels per `dashed__products.product_group_id` met SUM(quantity); een `LEFT JOIN` op `dashed__products` + `dashed__product_groups` levert de groep-id en naam (translatable, current-locale via JSON_UNQUOTE met fallback naar `nl`). Lege `product_group_id`'s vallen onder "Geen productgroep". Excel-/CSV-export ondersteunt dezelfde modus via `OpenOrderProducts('grouped_product_group')`.

### Changed
- `OpenOrderProductResource::getEloquentQuery()` SKU-where-clause is nu gekwalificeerd als `dashed__order_products.sku` zodat de scope correct werkt wanneer een tab joint met `dashed__products` (welke ook een `sku`-kolom heeft).

## v4.19.0 - 2026-05-07

### Added
- "Sorteren"-header-action op `ListProductCategory` via `Dashed\DashedCore\Filament\Concerns\HasNestableSortingAction`. Productcategorieën kunnen via slepen genested en geordend worden. Vereist `dashed-core` v4.6.0+.

## v4.18.3 - 2026-05-07

### Added
- **Bijhouden + tonen welke flow-stap-mails al verstuurd zijn per inschrijving.** Nieuwe migratie `2026_05_07_140000_add_sent_steps_to_order_flow_enrollments` voegt een JSON-kolom `sent_steps` toe aan `dashed__order_flow_enrollments`. `OrderFlowEnrollment::markStepSent($stepId)` schrijft idempotent een entry `{ "step_id": "iso-timestamp" }`. `SendOrderHandledEmailJob` roept dit aan na een succesvolle `Mail::send` zodat we per (order, flow) zien welke stappen al de deur uit zijn.
- **Kolom "Verzonden"** op de Inschrijvingen-tabel (`OrderHandledFlowEnrollments` widget) als badge `verzonden / totaal-actieve-stappen`. Groen wanneer alle stappen verstuurd, blauw bij gedeeltelijk, grijs bij nul. Tooltip toont per stap-id de verzend-timestamp.
- **Kaart "Mails verzonden"** op de Stats-widget (`OrderHandledFlowStats`). Telt `JSON_LENGTH(sent_steps)` over alle inschrijvingen van de flow en toont het gemiddelde per inschrijving als description.

## v4.18.2 - 2026-05-07

### Changed
- `order_products`-blok in `OrderHandledMail` rendert nu een card-layout per product zoals de verlaten-winkelwagen-mail: thumbnail (`firstImage` van Product, fallback op ProductGroup, via `mediaHelper()->getSingleMedia($id, ['fit' => [80, 80]])`), productnaam, aantal en regelbedrag (`€ X,XX`). Iedere kaart linkt door naar `product->getUrl()` (door `wrapTrackedUrl()` zodat klikken in de stats-widget meegeteld worden). Default 4 zichtbaar; daarboven een "+ N ander(e) product(en)"-regel.
- Builder-blok "Bestelde producten (samenvatting)" heeft een nieuw veld "Max. aantal producten in de mail" (numeriek, 1–50, default 4) zodat admins de afkapgrens per stap kunnen instellen.

## v4.18.1 - 2026-05-07

### Fixed
- Test-mail-action op `OrderHandledFlowResource` (de "Test mail naar mij sturen"-knop) toonde altijd de homepage-URL voor `:reviewUrl:` omdat de in-memory `OrderHandledFlowStep` geen `flow_id` of `flow`-relatie meekreeg, waardoor `pickReviewUrl()` nooit werd aangeroepen. De action haalt nu het flow-record (saved OF in-memory uit de live form-state) op via `$livewire->getRecord()`/`$livewire->form->getState()`, hangt 'm via `setRelation('flow', $flow)` aan de step, en vult zo nodig `flow_id` zodat de mail dezelfde resolutie-keten doorloopt als een echte verzending.
- `OrderHandledMail::build()` schrijft de gekozen review-URL nu terug op de `OrderFlowEnrollment` wanneer die rij wel bestond maar `chosen_review_url` leeg was. Dat dekt enrollments aangemaakt vóór v4.16.0 én enrollments waarvan de flow op het moment van inschrijving nog geen `review_urls` had. Volgende stappen voor dezelfde klant gebruiken vervolgens dezelfde URL, zodat het A/B-label per platform consistent blijft.

### Added
- Artisan-command `dashed:backfill-order-flow-enrollment-review-urls` dat alle bestaande enrollments met lege `chosen_review_url` doorloopt en via `flow->pickReviewUrl()` alsnog vult (gewogen draw + Customsetting-fallback). Idempotent — rijen met een gevulde URL blijven onaangeroerd. Geregistreerd in `hasCommands`.
- Migratie `2026_05_07_090000_backfill_chosen_review_url_on_order_flow_enrollments` voert dezelfde backfill éénmalig uit op deploy zodat admins de command niet handmatig hoeven te draaien. `down()` is een no-op.

## v4.18.0 - 2026-05-07

### Added
- Nieuw e-mail-blok `order_products` voor de OrderHandledFlow-stappen. Toont een samenvatting van de bestelde producten in de mail, alleen op basis van `product_id` (`#123 ×2`). Gebaseerd op `order->orderProducts()->whereNotNull('product_id')`. Het blok rendert niets wanneer de bestelling geen orderProducts met `product_id` heeft. Optionele kop-tekst (default "Wat je hebt besteld:") ondersteunt `:variables:`.
- Builder-blok `Bestelde producten (samenvatting)` (icon `heroicon-o-shopping-bag`, `maxItems(1)`) in de stap-builder van `OrderHandledFlowResource`, met één veld "Kop boven de lijst".

## v4.17.1 - 2026-05-07

### Fixed
- `ProductOpenOrdersWidget` en `ProductGroupOpenOrdersWidget` (open orders footer-widgets op de Product- en ProductGroup-edit-pagina) crashten met `Unable to find component: [dashed.dashed-ecommerce-core.filament.widgets.product.product-{group-,}open-orders-widget]`. Beide zijn nu expliciet als Livewire-component geregistreerd in `DashedEcommerceCoreServiceProvider`, zelfde patroon als de OrderHandledFlow-widgets uit v4.16.3.

## v4.17.0 - 2026-05-07

### Added
- **Bijdragen aan de admin samenvatting-mails (framework uit dashed-core v4.5.0).** Vier nieuwe `SummaryContributor`-classes onder `Services\Summary\`, die zich automatisch registreren via `cms()->builder('summaryContributors', ...)` in de boot van de package. Elke contributor levert een sectie aan voor de periodieke samenvatting-mail (dagelijks / wekelijks / maandelijks). Secties worden automatisch overgeslagen wanneer er voor de periode geen relevante data is, zodat admins geen muur van nullen ontvangen.
- `RevenueSummaryContributor` (key `omzet`, default `daily`): aantal betaalde bestellingen, totale omzet en gemiddelde orderwaarde in de periode, plus een tabel met de top 5 best verkochte producten (kolommen Product, Aantal, Omzet). Telt op `Order::isPaid()` met `whereBetween('created_at', ...)` en joint `dashed__order_products` voor de top 5.
- `AbandonedCartSummaryContributor` (key `verlaten_winkelwagens`, default `weekly`): nieuwe inschrijvingen, verzonden mails, klikken op mail-link, gerecoverde bestellingen en gerecoverde omzet uit verlaten-winkelwagen-flows. Gebruikt `whereBetween` op respectievelijk `created_at`, `sent_at`, `clicked_at` en `converted_at` op `dashed__abandoned_cart_emails`.
- `OrderFlowSummaryContributor` (key `order_opvolg_flows`, default `weekly`): totale nieuwe inschrijvingen, geannuleerde inschrijvingen en klikken op review-links in de periode, plus een tabel met per actieve flow (`OrderHandledFlow::is_active = true`) het aantal inschrijvingen en geannuleerden. Telt op `started_at` / `cancelled_at` / `clicked_at`.
- `CustomerMatchSummaryContributor` (key `customer_match`, default `monthly`): nieuwe betaalde orders met e-mail en met telefoon in de periode plus het aantal keer dat Google Ads de feed in de periode heeft opgehaald. Toont alleen aantallen, nooit ruwe e-mailadressen of telefoonnummers (GDPR). Levert geen sectie wanneer het Customer Match-endpoint niet actief is.

## v4.16.5 - 2026-05-07

### Fixed
- `:reviewUrl:`-variabele in `OrderHandledMail` werd leeg gerenderd wanneer er geen flow `review_urls`, geen Customsetting `order_handled_flow_review_url` EN geen enrollment-record was (typisch bij test-mails of de eerste live runs). De knop in de mail kreeg dan een lege `href` en wees nergens naartoe. Toegevoegd: laatste vangnet dat naar `$siteUrl` (Customsetting `site_url` of `config('app.url')`) terugvalt zodat de knop nooit broken is.

## v4.16.4 - 2026-05-07

### Added
- Kolom "In flow / wacht" op de OrderHandledFlow-overzichtstabel (Filament). Toont per flow het aantal actieve inschrijvingen (`cancelled_at IS NULL`) als badge: oranje wanneer er nog mensen in de flow zitten, grijs wanneer er niemand wacht. Sorteerbaar.
- `OrderHandledFlow::activeEnrollments()` relatie (HasMany op `OrderFlowEnrollment` met `cancelled_at IS NULL`) zodat de tabel via `withCount` één query gebruikt en geen N+1 veroorzaakt.

## v4.16.0 - 2026-05-06

### Added
- **A/B-test van review-URLs op order-opvolg flows.** Per flow kunnen nu meerdere review-URLs ingericht worden (bv. Google, KiyOh, WebwinkelKeur) met een per-URL gewicht. Bij elke nieuwe inschrijving kiest de flow gewogen willekeurig 1 URL en legt die vast op de inschrijving (`chosen_review_url_label`, `chosen_review_url`). Alle stappen van de flow voor dezelfde klant gebruiken vervolgens dezelfde URL, zodat conversies per platform telbaar zijn.
- Migratie `2026_05_06_140000_add_review_urls_to_order_handled_flows` voegt JSON-kolom `review_urls` (nullable) toe aan `dashed__order_handled_flows`. Vorm: `[{label, url, weight}, ...]`.
- Migratie `2026_05_06_140100_add_chosen_review_url_to_order_flow_enrollments` voegt `chosen_review_url_label` (string nullable, geïndexeerd) en `chosen_review_url` (string nullable, 2048 tekens) toe aan `dashed__order_flow_enrollments`.
- Nieuwe model-helper `OrderHandledFlow::pickReviewUrl()` doet de gewogen willekeurige trekking en valt terug op de globale Customsetting `order_handled_flow_review_url` als geen URLs zijn geconfigureerd. Returnt `['label' => ?string, 'url' => string]` of `null`.
- Filament-resource `OrderHandledFlowResource` heeft een nieuwe sectie "Review-URLs (A/B test)" met een `Repeater` voor `[label, url, weight]`. Reorderable + collapsible. Helpertekst legt uit dat leeglaten = fallback op de Customsetting.
- Stats-widget `OrderHandledFlowStats` toont per platform een extra kaart (max 5, sortering op aantal inschrijvingen) met per-platform aantal inschrijvingen, aantal vervolg-betalers en vervolg-omzet. Het platform met de hoogste conversieratio krijgt de groene `success`-kleur, de rest blijft grijs (bij 1 platform geen kleur-highlight).
- Inschrijvingen-tabel `OrderHandledFlowEnrollments` heeft een nieuwe kolom "Platform" (badge, hash-gebaseerde stabiele kleur per label) en een SelectFilter op platform-label, dynamisch gevuld met de daadwerkelijk gekozen labels op deze flow.
- Bestelling-instellingen-pagina (`OrderSettingsPage`) heeft een nieuwe sectie "Order opvolg flow" met veld "Standaard review-URL" dat naar `Customsetting('order_handled_flow_review_url')` schrijft, zodat admins de globale fallback via de UI kunnen beheren.

### Changed
- `OrderHandledMail` leest de `:reviewUrl:`-variabele nu primair uit de actieve `OrderFlowEnrollment` voor de combinatie (order, flow). Valt terug op `flow->pickReviewUrl()` (en die helper valt op zijn beurt terug op de globale Customsetting), zodat bestaande sites zonder per-flow URLs blijven werken.
- `QueueOrderFlowEmailsListener` roept `pickReviewUrl()` aan op het moment van inschrijving en bewaart de gekozen URL + label op de enrollment-rij. Zo blijft de gekozen URL stabiel over alle vervolg-stappen voor dezelfde klant.
- `OrderHandledFlowResource::VARIABLES_HELP` vermeldt nu expliciet dat `:reviewUrl:` per inschrijving A/B-getest wordt wanneer er meerdere URLs zijn ingesteld.

## v4.15.0 - 2026-05-06

### Added
- **Statistieken-widget onderaan de OrderHandledFlow edit-pagina** (`OrderHandledFlowStats`). 6 stats-cards: aantal inschrijvingen, actief in flow, geannuleerd (met breakdown per `cancelled_reason` als description), klikken (totaal + uniek + ratio), geconverteerde klanten (klanten die na inschrijving alsnog opnieuw betaalden) en bijbehorende vervolg-omzet.
- **Inschrijvingen-tabel onderaan de edit-pagina** (`OrderHandledFlowEnrollments`). Lijst met alle orders die in de flow zitten of zaten: bestelling-nummer (klikt door naar order-edit), klant + e-mail, ingeschreven op, actief-icon (check / kruis), reden-badge (`Klik op link`, `Afgemeld via link`, `Recent betaalde order`, `Mail mislukt`, `Gemigreerd`), geannuleerd-op kolom (toggleable). Filter "Alleen actieve" + filter op annuleer-reden. Default sort: meest recente inschrijving bovenaan.

## v4.14.1 - 2026-05-06

### Changed
- **Backfill-knop "Toepassen op bestaande bestellingen" op de OrderHandledFlow edit-pagina is nu altijd zichtbaar** (was: alleen wanneer flow `is_active`). Modal-titel en beschrijving zijn nu dynamisch op basis van `flow->trigger_status`, dus voor een `shipped`-flow staat er "fulfillment-status 'Verzonden'" ipv hardgecodeerde "afgehandeld". Als de flow op het moment van uitvoeren niet actief is wordt een waarschuwings-notificatie getoond ipv stilzwijgend over te slaan.
- `EditOrderHandledFlow::afterSave()` deactiveert nu alleen andere flows met dezelfde `trigger_status` ipv alle flows. Daardoor kunnen meerdere actieve flows tegelijk bestaan (bv. één voor `shipped` en één voor `handled`) zonder elkaar uit te zetten. Mirrort het bestaande `booted()`-gedrag op het model.

## v4.14.0 - 2026-05-06

### Added
- **Order opvolg flows op elke fulfillment-status.** De bestaande "Order handled flow" is doorontwikkeld naar een generieke order-opvolg flow die op elke fulfillment-status getriggerd kan worden (`unhandled`, `handled`, `in_treatment`, `packed`, `ready_for_pickup`, `shipped`). De Filament-resource heeft een nieuwe verplichte `Trigger status`-select (default `handled`) zodat per status een aparte flow ingericht kan worden.
- Per `(order, flow)`-combinatie kan nu maximaal 1 inschrijving bestaan, opgeslagen in nieuwe tabel `dashed__order_flow_enrollments` (`order_id`, `flow_id`, `started_at`, `cancelled_at`, `cancelled_reason`). Zo kunnen meerdere flows tegelijk lopen voor dezelfde order zonder elkaar te dwarsbomen.
- Migratie `2026_05_06_120000_add_trigger_status_to_order_handled_flows` voegt de `trigger_status`-kolom toe aan `dashed__order_handled_flows` (default `'handled'`, geïndexeerd).
- Migratie `2026_05_06_120100_create_dashed__order_flow_enrollments_table` maakt de nieuwe enrollments-tabel inclusief unique-index op `(order_id, flow_id)` en index op `cancelled_at`. Backfill-stap koppelt bestaande orders met `handled_flow_started_at IS NOT NULL` aan de (best-effort) actieve flow zodat lopende flows niet stuk gaan na de upgrade.
- Nieuw Eloquent-model `OrderFlowEnrollment` met `belongsTo` naar order en flow. Order-model heeft een nieuwe `enrollments()`-relatie; OrderHandledFlow heeft een omgekeerde `enrollments()` plus een nieuwe statische `getActiveForStatus(string $status)`-helper.

### Changed
- **Event `OrderMarkedAsHandledEvent` is vervangen door `OrderFulfillmentStatusChangedEvent($order, $oldStatus, $newStatus)`**. De event wordt nu gedispatched op elke fulfillment-status-wijziging, niet alleen bij `handled`. Listeners filteren zelf op de juiste `newStatus`. Geen externe consumers gevonden in de monorepo, dus volledig vervangen zonder alias.
- Listener hernoemd van `QueueOrderHandledEmailsListener` naar `QueueOrderFlowEmailsListener` en herschreven om alle actieve flows op te halen die op de nieuwe fulfillment-status getriggerd zijn. Per flow wordt een enrollment-rij aangemaakt en de stappen ingepland; bestaande inschrijvingen worden overgeslagen.
- `SendOrderHandledEmailJob` pre-flight-checks gebruiken nu de enrollment-rij als bron-van-waarheid: gecancelde inschrijvingen breken de stap af, en de fulfillment-status moet nog overeenkomen met de `trigger_status` van de flow (was hardcoded `'handled'`). Cooldown-cancel zet `enrollment.cancelled_at = now()` met `cancelled_reason = 'recent_paid_order'`; mail-failure zet `cancelled_reason = 'mail_failed'`.
- `OrderHandledClickController` cancelt bij klik nu de specifieke `(order, flow)`-enrollment ipv de globale `order.handled_flow_cancelled_at`. De legacy-kolom wordt voor backwards-compat ook nog gezet wanneer de flow met `cancel_on_link_click = true` getriggerd wordt.
- `OrderHandledUnsubscribeController` cancelt nu alle openstaande inschrijvingen voor de order (over alle flows heen) en zet daarnaast nog steeds `order.handled_flow_cancelled_at` voor backwards-compat.
- `BackfillOrderHandledFlowService::run()` werkt nu op `flow->trigger_status` ipv hardcoded `'handled'` en gebruikt de enrollments-tabel als check op dubbele inschrijving.
- `OrderHandledFlow::getActive()` blijft als backwards-compat alias voor `getActiveForStatus('handled')`. De `booted()`-saved-hook deactiveert nog steeds andere actieve flows, maar nu alleen binnen dezelfde `trigger_status`-bucket zodat verschillende statussen los van elkaar actief kunnen zijn.
- Filament-resource `OrderHandledFlowResource`: navigatie-label / model-label hernoemd naar "Order opvolg flows" / "Order opvolg flow", nieuwe `trigger_status`-kolom in de lijsttabel (badge met Dutch label).

### Notes
- De kolommen `dashed__orders.handled_flow_started_at` / `handled_flow_cancelled_at` blijven bestaan voor backwards-compatibele reads. Nieuwe logica gebruikt uitsluitend `dashed__order_flow_enrollments`.

## v4.13.2 - 2026-05-06

### Fixed
- `Call to a member function order() on null` op de "Openstaande bestellingen"-lijst. De `SelectFilter::query()`-callbacks gebruikten parameter-namen `$q` en `$dir`, terwijl Filament v4 de injectie via parameter-NAAM doet (`query`, `data`, `state`). De callbacks kregen daardoor `null` ipv de Builder en het ternary-statement riep `null->whereHas('order', ...)` aan. Beide filters herschreven met de juiste parameter-namen `$query, $data` en een expliciete early-return bij lege filter-waardes.

### Changed
- Resource-naam **"Openstaande orderproducten" hernoemd naar "Openstaande bestellingen"** (model-label, navigatie-label en plural-label). Bestandsnamen van Excel/CSV-exports volgen mee: `Openstaande bestellingen - {site_name} - {datum}[.xlsx|.csv]`.
- **Footer-widget op de bewerk-pagina van een product**: nieuwe `Filament\Widgets\Product\ProductOpenOrdersWidget` toont een tabel met alle order-regels van bestellingen die nog niet zijn afgehandeld waarin dit product voorkomt. Heading bevat een telling (`X regels, Y stuks`). Lege staat met vriendelijke tekst.
- **Footer-widget op de bewerk-pagina van een product-groep**: zelfde concept (`ProductGroupOpenOrdersWidget`) maar bundelt orderregels van alle producten in de groep, met een extra kolom "Product variant" zodat zichtbaar is welke variant gekocht is.

## v4.13.1 - 2026-05-06

### Fixed
- Productie-crash op het admin-dashboard bij de `OrderAttributionStatsWidget`: zowel `SQLSTATE[42S22] Unknown column 'dashed__orders.deleted_at' in 'where clause'` als `Unknown column 'dashed__orders.id' in 'order clause'`. De widget bouwt zijn data via `Order::query()->fromSub(unionAll(...))`, maar (a) de SoftDeletes-scope voegt `WHERE dashed__orders.deleted_at IS NULL` toe en (b) Filament's table-tiebreaker voegt `ORDER BY dashed__orders.id` toe; beide kolommen bestaan niet in de derived `attribution_stats`-tabel. Drie fixes:
  - `withoutGlobalScopes()` op de buitenste Order-query om SoftDeletes te skippen.
  - `getModel()->setTable('attribution_stats')` zodat `qualifyColumn('id')` resolved naar de derived alias ipv `dashed__orders.id`.
  - Dummy `0 as id`-alias in beide unions als veilige fallback.

## v4.13.0 - 2026-05-06

### Added
- Nieuwe Filament-resource `OpenOrderProductResource` onder E-commerce > "Openstaande orderproducten". Toont order-regels van bestellingen waarvan `fulfillment_status = 'unhandled'` is (verzendkosten/payment_costs zijn uitgesloten). Read-only (geen create/edit). Twee tabs: **"Per orderregel"** (default, 1 rij per OrderProduct) en **"Gegroepeerd per product"** (MIN/SUM-aggregatie via een `fromSub`-wrapper zodat MySQL `ONLY_FULL_GROUP_BY` en SoftDeletes-derived-select beide werken). Kolommen: bestelling, product_id, productnaam, sku, aantal, order_origin (badge, sorteerbaar via leftJoin), fulfillment-status, klant, besteld op. Filters: `fulfillment_status` (default `unhandled`) en `order_origin` (multi-select).
- Twee header-actions op de lijst-pagina: **"Exporteer Excel"** (.xlsx) en **"Exporteer CSV"** (.csv) via `maatwebsite/excel`. Bestandsnaam volgens patroon `Openstaande orderproducten - {site_name} - YYYY-MM-DD[.xlsx|.csv]`, met `(gegroepeerd)`-suffix wanneer het gegroepeerde tabblad actief is. De export herbruikt `OpenOrderProductResource::getEloquentQuery()` zodat dezelfde filters gelden.

## v4.12.0 - 2026-05-06

### Added
- Nieuwe Filament-pagina `Pages\Statistics\AttributionStatisticsPage` (navigatie: Statistics > Herkomst statistieken). Toont voor de gekozen periode 4 KPI-kaarten (orders, omzet, met-UTM, zonder-UTM) plus drie naast-elkaar-tabellen met top-bronnen, top-mediums en top-campagnes (orders + omzet + aandeel + gemiddelde order-waarde). Periode-selector identiek aan de bestaande `RevenueStatisticsPage`. Filters op `utm_source`, `utm_medium` en `utm_campaign` met dynamisch geladen options uit de DB. Top-N selector (10/25/50/100). Permission-gated via `view_statistics`.

### Changed
- `Herkomst`-blok op de bestel-detailpagina is nu altijd zichtbaar (was: alleen bij orders met attributie-data). Lege velden tonen "Niet ingesteld" in de Filament infolist zodat admins de feature ontdekken zonder dat ze een UTM-order moeten openen.

## v4.11.2 - 2026-05-06

### Changed
- `AdminOrderConfirmationMail::telegramSummary()` toont nu twee extra zaken in de Telegram-notificatie:
  - **Custom product-options** als sub-bulletjes onder elke productregel. Elke key/value uit `OrderProduct::$product_extras` wordt gerenderd als `   - <name>: <value>` zodat opties als "Waterdicht maken: Ja" direct zichtbaar zijn voor de admin.
  - **Bron**-veld met de attributie uit de UTM-kolommen op de order (`utm_source / utm_medium / utm_campaign`, `/`-gescheiden). Wordt overgeslagen als `utm_source` leeg is, zodat organische / direct-traffic-orders geen kale "Bron"-regel krijgen.

## v4.11.1 - 2026-05-06

### Fixed
- Productie-crash `SQLSTATE[22001]: String data, right truncated: 1406 Data too long for column 'message' at row 1` op `dashed__cart_logs`. De `cart.discount.applied`-log gebruikte `sprintf('Kortingscode "%s" toegepast', $code)` zonder de input te truncaten. Een Google Ads tracker-rewrite stopte een hele product-URL met `gclid` / `gad_source` / `gbraid`-parameters in de discount-querystring van de abandoned-cart recover-link, waardoor die URL als kortingscode werd toegepast (en geweigerd, en gelogd) terwijl de logregel niet meer in de VARCHAR(255) `message`-kolom paste.
- Drie defensieve fixes:
  - `CartActivityLogger::discountApplied()` truncate de code nu naar 60 chars met `mb_strimwidth(..., '...')` voor de message; volledige code blijft in de json `data`-kolom.
  - `CartController::restoreCart()` accepteert alleen nog `?discount=`-waardes die voldoen aan `^[A-Za-z0-9_\-]{1,64}$`; bagger uit query-string-rewrites belandt niet meer in de sessie.
  - Migratie `2026_05_06_090000_widen_cart_logs_message_to_text` zet `message` van VARCHAR(255) naar TEXT als safety-net voor toekomstige verbose log-events.

## v4.11.0 - 2026-05-05

### Added
- **UTM- en attributie-tracking voor carts en orders.** Nieuwe migratie `2026_05_05_180000_add_attribution_to_carts_and_orders` voegt aan zowel `dashed__carts` als `dashed__orders` de kolommen `utm_source`, `utm_medium`, `utm_campaign`, `utm_term`, `utm_content`, `gclid`, `fbclid`, `msclkid`, `landing_page`, `landing_page_referrer`, `attribution_first_touch_at`, `attribution_last_touch_at` en `attribution_extra` (json) toe. Indexen op `(utm_source, utm_medium)` en `utm_campaign` voor filtering.
- Nieuwe middleware `Dashed\DashedEcommerceCore\Http\Middleware\CaptureAttributionMiddleware` (geregistreerd via `cms()->builder('frontendMiddlewares')`) leest UTM-parameters en click-IDs uit de querystring, slaat deze op in de sessie als `dashed_attribution.first_touch` / `last_touch`, en bewaart ook bij organisch / direct verkeer minimaal de landingspagina.
- Nieuwe service `Services\Attribution\AttributionTracker` met `captureFromRequest`, `pullFromSession`, `attachToCart`, `attachToOrder` en `clearSession`. Cart-model heeft een `created`-listener die de service aanroept; Order-model heeft een vangnet in `creating()` dat de attributie via cart of sessie alsnog vult als de aanroepende code dit niet zelf doet. De Checkout-livewire-component roept `attachToOrder` expliciet aan na `Order::save()` zodat de waardes voor `OrderMarkedAsPaidEvent` op de order staan.
- Filament-admin: nieuwe sectie "Herkomst" op de bestel-detailpagina (livewire-component `AttributionInformationList`), nieuwe `SelectFilter`s voor `utm_source`, `utm_medium` en `utm_campaign` op de orders-lijstweergave, en drie toggleable kolommen "Bron", "Medium", "Campagne". Sectie wordt verborgen op orders zonder attributie-data.
- Nieuwe widget `Filament\Widgets\Statistics\OrderAttributionStatsWidget` toont top-bronnen en top-campagnes van de afgelopen 30 dagen op het dashboard (gecombineerde tabel met type-badge, aantal bestellingen en omzet).
- `OrderListExport` voegt 11 nieuwe kolommen toe (UTM-velden, click-IDs, landingspagina, first/last-touch).
- `OrderSettingsPage` heeft een nieuwe sectie "UTM- / herkomst-tracking" met toggles `attribution_tracking_enabled` (default ON, master kill-switch voor de middleware) en `attribution_show_on_invoice` (default OFF, customsetting opgeslagen voor toekomstige invoice-template integratie).
- Tests: `tests/Unit/Services/Attribution/AttributionTrackerTest.php` en `tests/Feature/Middleware/CaptureAttributionMiddlewareTest.php`.

## v4.10.0 - 2026-05-05

### Changed
- **Backfill verwerkt e-mails nu per-job in plaats van in 1 grote loop**. Nieuwe `Jobs\SyncEmailToApiJob` doet 1 API-call per (email, api)-combi en released zichzelf bij rate-limit. `BackfillApiSubscriptionsJob` is nu puur een dispatcher: verzamelt unieke tuples uit alle bronnen en dispatcht 1 `SyncEmailToApiJob` per (email × api). Voordeel: een rate-limit op 1 e-mail vertraagt alleen die specifieke job, andere jobs in de queue lopen door. Faillure-isolation per e-mail. Jobs worden 100ms per-stap gestaggered om een thundering herd richting de API te voorkomen wanneer de queue meerdere workers heeft.

## v4.9.3 - 2026-05-05

### Added
- Backfill-modal heeft nieuwe `CheckboxList` "Order-origins" met opties uit distinct `dashed__orders.order_origin`. Default: alle behalve `Bol` (Bol-bestellingen worden standaard uitgesloten omdat marktplaats-emails zelden marketing-consent hebben). `BackfillApiSubscriptionsJob` constructor heeft nieuwe `array $orderOrigins = []` param; `collectFromOrders()` doet `whereIn('order_origin', $orderOrigins)` als de array gevuld is en de kolom bestaat. Andere bronnen (carts, popup_views, form_inputs, users) zijn niet beïnvloed.

## v4.9.2 - 2026-05-05

### Added
- `BackfillApiSubscriptionsJob` honoreert nu rate-limit signalen van een API. Als `syncEmail()` `['status' => 'rate_limited', 'retry_after' => N]` returnt, doet de job `release(N + 5)` zonder de huidige attempt te loggen, zodat hij na de delay opnieuw start en via de bestaande `alreadyLogged`-check verdergaat waar hij gebleven was. `tries` is verhoogd naar 200 om voldoende releases toe te staan voor grote backfills.

## v4.9.1 - 2026-05-05

### Fixed
- `SendOrderHandledEmailJob` en `SendAbandonedCartEmailJob` falen niet meer als de mail-transport een hard error geeft (bijv. Postmark `406 Inactive recipient` voor adressen met hard bounce of spam complaint). De error wordt gerapporteerd via `report()` + `Log::warning`, de flow wordt voor die ontvanger gecanceld (`handled_flow_cancelled_at` resp. `AbandonedCartEmail::cancelPendingForEmail()`) zodat vervolgstappen niet opnieuw geprobeerd worden, en de job zelf rondt succesvol af zodat hij niet eindeloos door de queue retried wordt.

## v4.9.0 - 2026-05-05

### Added
- **Per-API `sync_always` toggle op de Order-APIs Repeater** in `OrderSettingsPage`. Standaard wordt een geconfigureerde API alleen aangeroepen wanneer de klant in de checkout marketing-toestemming heeft gegeven (`Order::$marketing = true`). Met deze toggle kun je per API forceren dat hij ook zonder marketing-toestemming aangeroepen wordt - handig voor accounting / CRM-integraties die niet onder marketing-consent vallen. `OrderMarkedAsPaidEvent::handle()` checkt nu `($order->marketing || ! empty($api['sync_always']))` per geconfigureerde API in plaats van een globale `if ($order->marketing)`-loop.
- **Bestaande e-mails synchroniseren (backfill)**: nieuwe header-action `Action::make('backfillApiSubscriptions')` op `OrderSettingsPage` die de geconfigureerde Order-APIs alsnog vult met e-mails uit reeds aanwezige bronnen. Modal met `CheckboxList` voor APIs (default: alle), `CheckboxList` voor bronnen (default: alle aanwezige tabellen, gediscoverd via `Schema::hasTable()` + `Schema::hasColumn()`), `Toggle` "Alleen waar marketing-toestemming aanwezig is" (default OFF), en `TextInput` voor batchgrootte (default 50, min 1, max 500). Op confirm wordt `BackfillApiSubscriptionsJob` gequeued. Beschikbare bronnen: `dashed__orders`, `dashed__carts`, `dashed__popup_views` (waar `submitted_at IS NOT NULL`), `dashed__form_input_fields` (gefilterd op `input_type='email'` of veldnaam bevat 'email'), `users`.
- **`Contracts\SupportsEmailBackfill` interface** met `public static function syncEmail(string $email, ?string $firstName, ?string $lastName, array $api): array`. Returnwaarde: `['status' => 'success'|'failed'|'skipped', 'error' => ?string]`. Provider-packages (`dashed-laposta`, `dashed-ternair`) implementeren deze interface op hun bestaande `NewsletterAPI` class.
- **`Models\ApiSubscriptionLog`** + tabel `dashed__api_subscription_logs` (`id, email, api_class, source, status, error, synced_at, created_at, updated_at`). Composite index op `(email, api_class)` voor backfill-dedupe + losse indexen op `email`, `api_class`, `source`, `status`. Source-enum: `order|cart|popup|form|user|backfill`. Status-enum: `success|failed|skipped`. `record()` static helper voor uniforme insert.
- **`Jobs\BackfillApiSubscriptionsJob`** (`ShouldQueue`, timeout 3600s). Verzamelt unieke `(email, voornaam, achternaam)`-tuples uit de gekozen bronnen, lowercases + valideert e-mails, last-seen first/last name wint. Per API + per email: skip wanneer er al een `success`/`skipped` log is voor `(email, api_class)`, anders roep `$apiClass::syncEmail()` aan. Catch-all rond elke call met `report($e)` + `failed`-log. Loggt eindstats (`unique_emails, apis, processed, success, failed, skipped`) naar `Log::info`.
- **Live-flow audit-trail**: elke `$api['class']::dispatch($order, $api)`-call in `OrderMarkedAsPaidEvent` schrijft nu ook een `ApiSubscriptionLog`-row met `source='order'` (status `success` of `failed` + error message bij exception). Backfill + live-flow leveren zo één uniform log.
- **Order-handled opvolg-flow**: nieuwe geautomatiseerde mailflow die start zodra een bestelling op `fulfillment_status = 'handled'` wordt gezet. Mirror van `AbandonedCartFlow` + `PopupFollowUpFlow`, maar getriggerd op afhandeling ipv betaalmoment.
  - Nieuw event `OrderMarkedAsHandledEvent($order)` wordt gedispatcht door `Order::changeFulfillmentStatus()` zodra de status op `'handled'` springt en `handled_flow_started_at IS NULL`.
  - Listener `QueueOrderHandledEmailsListener` resolved de actieve `OrderHandledFlow`, zet `handled_flow_started_at = now()` en queue't een `SendOrderHandledEmailJob` per stap met `delay(now()->addMinutes($step->send_after_minutes))`.
  - `SendOrderHandledEmailJob` doet pre-flight checks: skip wanneer order weg is of niet meer `handled`, wanneer `handled_flow_cancelled_at` gezet is (klik / unsubscribe), wanneer flow of stap inactief is, of wanneer dezelfde klant in de cooldown-periode al een nieuwe betaalde bestelling heeft (`Order::isPaid()`).
  - Mailable `OrderHandledMail` rendert blokken (heading, paragraph, button, image, divider, usp, discount) via dezelfde renderpipeline als `PopupFollowUpMail`, gewrapped in `dashed-core::emails.layout`. Onderwerp + blokken zijn translatable JSON met UUID-keyed blocks. Variabele-substitutie: `:siteName:`, `:siteUrl:`, `:orderNumber:`, `:customerName:`, `:firstName:`, `:discountCode:`, `:discountValue:`, `:reviewUrl:`.
  - Click-tracking: knop- en afbeelding-link-URLs worden gewrapped via signed route `dashed.frontend.order-handled.click`. `OrderHandledClickController` logt naar `dashed__order_handled_clicks`, zet bij `cancel_on_link_click=true` de `handled_flow_cancelled_at`, en redirect naar de oorspronkelijke URL.
  - Afmeld-link onderaan elke mail via signed route `dashed.frontend.order-handled.unsubscribe`. `OrderHandledUnsubscribeController` zet `handled_flow_cancelled_at` en toont de bestaande bevestigingspagina.
  - Filament-resource `OrderHandledFlowResource` met repeater per stap (test-mail-per-stap actie via paper-airplane icon), `ListOrderHandledFlows` met "Maak standaard flow aan" knop, en `EditOrderHandledFlow` met "Toepassen op bestaande" backfill-actie.
  - Service `BackfillOrderHandledFlowService::run(?$flow, $sinceDays)` plant alsnog stappen voor `handled` orders binnen X dagen die nog niet in de flow zitten. Levert stats over `orders_started`, `orders_skipped_*` en `emails_dispatched`.
  - `OrderHandledFlow::createDefault()` maakt een 1-staps flow aan (14 dagen, `send_after_minutes=20160`, default onderwerp "Hoe vond je je bestelling?", blocks: heading + paragraph + button) met UUID-keyed blocks.
  - Migrations: `dashed__order_handled_flows`, `dashed__order_handled_flow_steps` (cascadeOnDelete + index op flow_id+sort_order en flow_id+is_active), `dashed__order_handled_clicks` (FK's op orders + flow_steps), en de extra kolommen `handled_flow_started_at` / `handled_flow_cancelled_at` op `dashed__orders`.

## v4.8.8 - 2026-05-04

### Changed
- **Verlaten-winkelwagen-mails tonen nu alleen items met een geldige `product_id`**. `CartAbandonedSource::items()` en `CancelledOrderAbandonedSource::items()` filteren custom-line-items / verwijderde producten uit de mail-content (en uit de threshold-totalen). Items zonder gekoppeld product zijn niet via een product-URL terug te vinden in de webshop, dus ze in de mail tonen levert alleen broken images en dode links op.
- **Recover-button kopieert nu de items uit de abandoned cart naar de actieve cart van de bezoeker** ipv de cookie te swappen naar de oude cart. `CartController::restoreCart()` doet `cartHelper()->emptyCart()` op de huidige cart en voegt vervolgens elk item van de abandoned cart toe via `cartHelper()->addToCart($product_id, $quantity, $options)`. Items zonder `product_id` of zonder bestaand product worden overgeslagen (consistent met de mail-filter). De gebruiker behoudt zijn eigen cart-context; alleen de inhoud wordt gerestaureerd.

## v4.8.7 - 2026-05-04

### Changed
- Afmeld-link onderaan abandoned-cart-mails toont nu simpel **"Afmelden"** ipv "Afmelden voor verlaten-winkelwagen-mails". Geldt voor zowel de unified layout-fallback als de aparte `abandoned-cart.blade.php` view.

## v4.8.6 - 2026-05-04

### Added
- **Cooldown-check voor verlaten-winkelwagen-mails**: nieuwe kolom `dashed__abandoned_cart_flows.skip_if_paid_within_days` (smallint unsigned, default 30, nullable). `SendAbandonedCartEmailJob::handle()` checkt vlak voor het versturen of de ontvanger in de afgelopen N dagen een betaalde bestelling heeft (`Order::isPaid()` scope: `paid` / `partially_paid` / `waiting_for_confirmation`). Zo ja: alle nog niet verzonden mails voor dat e-mailadres worden gecanceld via `cancelPendingForEmail($email, 'recent_paid_order')` en de huidige send wordt overgeslagen. `null`/`0` zet de check uit.

### Fixed
- `SendAbandonedCartEmailJob` riep `new AbandonedCartMail($cart, $step, ...)` aan terwijl de constructor `AbandonedCartEmail $record` als eerste argument verwacht (TypeError). Doorgeven van `$record` ipv `$cart`.
- `FlowStepsRelationManager` test-send-actie had hetzelfde probleem (TypeError: "Argument #1 (\$record) must be of type AbandonedCartEmail, Cart given"). Bouwt nu een transient `AbandonedCartEmail` op met `cart_id` + `flow_step_id` + `email` + `trigger_type='cart_with_email'` zodat `AbandonedCartSourceResolver::for()` correct resolved naar `CartAbandonedSource`.

## v4.8.5 - 2026-05-04

### Added
- **Afmeld-link onderaan elke abandoned-cart-mail**. Nieuwe signed route `dashed.frontend.abandoned-cart.unsubscribe` op `/abandoned-cart/unsubscribe/{record}` met `AbandonedCartUnsubscribeController`: roept `AbandonedCartEmail::cancelPendingForEmail()` aan met reason `unsubscribed_via_link` zodat alle nog niet verzonden mails voor dat e-mailadres gecanceld worden, en toont een bevestigingspagina. `AbandonedCartMail::build()` levert nu een `$unsubscribeUrl` (signed) en `$unsubscribeLabel` aan de view; de abandoned-cart blade rendert die als kleine onderlijnde link onderin de footer.

### Fixed
- **Abandoned-cart recover-URL voor cancelled-order trigger** (`OrderRecoveryController::resume()`) redirectte naar hardcoded `/checkout` ipv de configured checkout-page. Nu wordt `ShoppingCart::getCheckoutUrl()` gebruikt met fallback naar `getCartUrl()` -> `/`. Daarnaast worden `product_extras` en `hidden_options` van OrderProduct nu meegenomen naar `cartHelper()->addToCart()` zodat producten met extras correct in de cart belanden.
- `CartController::restoreCart()` (cart-with-email trigger) gebruikt nu dezelfde fallback-keten voor de redirect-URL zodat een ontbrekende `checkout_page_id`-customsetting niet meer leidt tot een redirect naar `#`.

## v4.8.4 - 2026-05-04

### Added
- **Knop "Gegevens uit bestelling kopiëren" op de POS klantgegevens-form** naast de bestaande Account-Select. Een tweede searchable Select staat eronder die zoekt over `Order` op `first_name`, `last_name`, `email`, `invoice_id`, `company_name` en `phone_number` (max 50 resultaten, sorted op meest recent). Suffix-action "Gegevens invoeren" haalt alle klant- + adres- + factuuradres-velden uit de geselecteerde bestelling en vult ze in de form (huidige niet-lege waarden blijven behouden via een per-veld `pick`-fallback). De selectie koppelt de bestelling niet aan een account; het is puur een snelle copy-helper.
- Nieuwe public Livewire-property `POSPage::$loadFromOrderId` als state-binding voor het zoekveld.

## v4.8.3 - 2026-05-04

### Fixed
- **Verzendmethodes worden niet meer ten onrechte als "niet geldig" weergegeven** wanneer de verzendkosten van de geselecteerde methode het cart-totaal over de free-shipping drempel duwen. `ShoppingCart::getAvailableShippingMethods()` filtert nu op `cartHelper()->getTotal() - cartHelper()->getShippingCosts()` ipv kale `getTotal()`. Voorheen veroorzaakte de inclusie van shipping in de drempel-check een circulaire afhankelijkheid: als product=EUR 30 en betaalde verzending=EUR 5 met free-shipping vanaf EUR 50, en de admin had ook een free-delivery methode met `minimum_order_value=50` ingesteld, dan voldeed het cart-total `30+5=35` niet aan de minimum-check van 50 totdat de gebruiker eerst free-delivery selecteerde - maar die was niet beschikbaar zolang `getTotal()` shipping mee-tellt. Nu is de drempel-check independent van de huidige selectie.

## v4.8.2 - 2026-05-03

### Changed
- `dashed__discount_codes.discount_percentage` kolom-type omgezet van `integer` naar `decimal(5,2)` zodat decimale kortingspercentages (bijv. 12.5%) ondersteund worden. `DiscountCode::$casts` heeft `'discount_percentage' => 'decimal:2'` gekregen. Migration: `2026_05_03_150000_change_discount_code_percentage_to_decimal.php`. Bestaande integer-waarden blijven werken (12 wordt 12.00).
- Em-dashes (U+2014) verwijderd uit alle source-bestanden, blade-templates en CHANGELOG-entries van deze package.

## v4.8.1 - 2026-05-03

### Changed
- `RemainderPaymentController` rapporteert nu PSP-exceptions via `report($e)` voordat de generieke "geen betaalprovider"-pagina wordt getoond, zodat fouten in `startTransaction()` zichtbaar worden in de error-log/Sentry in plaats van stilzwijgend verborgen achter een statische pagina.

## v4.8.0 - 2026-05-03

### Added
- `PaymentLinkMail` (betaallink naar klant) bevat nu standaard ook het `order-summary` block met productlijst + totalen, niet alleen `order-details`. De klant ziet wat er besteld is + welke prijs, niet alleen factuurnummer.
- Nieuwe `Services\Address\AddressLookup` static service met `lookup($zipCode, $houseNr)` - gedeelde implementatie van PostNL + postcode.tech adres-lookup. Probeert PostNL API eerst (als `checkout_postnl_api_key` is ingesteld), valt terug op postcode.tech (`checkout_postcode_api_key`).
- POS klantgegevens form heeft nu auto-fill voor straat + stad zodra de bezoeker postcode + huisnummer invult (zelfde gedrag als checkout). Werkt voor zowel verzendadres als factuuradres. Live-update via `afterStateUpdated` op zip + huisnummer fields.

### Changed
- POS klantgegevens veld-volgorde: postcode + huisnummer staan nu **vóór** straat + stad (was: straat eerst). Sneller invullen omdat de auto-fill nu direct na postcode + nummer triggered. Idem voor factuur-adres velden.
- AdminOrderConfirmationMail Telegram notification heeft een extra `Kortingscode`-veld dat wordt ingevuld met de gebruikte code + percentage (bij percentage-codes) + bedrag. Wordt overgeslagen als de bestelling geen kortingscode of geen korting heeft.
- `order-summary` email block toont nu de gebruikte kortingscode én percentage in het discount-label (bv. "Korting (TERUG-ABCD1234 - 10%)") naast het bedrag. Geldt voor alle emails die dit block gebruiken (admin order confirmation, payment link, cancelled order, etc.).

## v4.7.15 - 2026-05-03

### Changed
- Quick-add modal: nieuwe self-contained `QuickAddProduct` Livewire-component (eigen view in `resources/views/livewire/quick-add-product.blade.php`) die hero (image + naam + prijs) én filter-UI én toevoegen-knop in 1 component combineert. Modal templates embedden nu deze component. Voorheen werden hero (in CartSuggestions's render) en filters (in AddToCart Livewire) door cross-component events gesynchroniseerd, wat in combinatie met Alpine `x-teleport` morphing-issues opleverde - tweede en volgende filter-clicks updateten de hero niet.
- `CartSuggestions` is opgeschoond: geen `cartSuggestionsVariantChanged` listener of `syncQuickAddVariant` meer; de modal wordt niet meer ge-re-rendered op variant-changes.
- `AddToCart::updated()` dispatcht geen `cartSuggestionsVariantChanged` event meer (was alleen voor de oude cross-component sync).

## v4.7.14 - 2026-05-03

### Fixed
- Quick-add modal: tweede filter-keuze (bv. kleur na maat) updatete de hero niet omdat de `wire:key` op de nested `<livewire:cart.add-to-cart>` `$quickAddProductId` bevatte. Bij elke variant-update dispatchte CartSuggestions een nieuwe productId → key veranderde → AddToCart re-mount → filter-state verloren → tweede klik werkte op een vers gemounte component zonder geheugen van de eerste filter. Nu gebaseerd op `$quickAddGroupId` (stabiel binnen één modal-sessie) zodat AddToCart in leven blijft tijdens het schakelen tussen varianten.

## v4.7.13 - 2026-05-03

### Fixed
- Quick-add modal opent nu met de naam + afbeelding van de geklikte variant ipv de groupnaam + group-firstImage.
- Hero in de modal updatet nu ook bij **partiële** filter-keuzes (bezoeker heeft niet alle filters gezet). `AddToCart::updated()` zoekt het eerste publicShowable product in de group dat de huidige (deel-)selectie matcht en dispatcht dat als preview. Voorheen dispatchte alleen bij volledige match - bij groups met meerdere filters bleef de hero stale tot ALLE filters waren ingevuld.

## v4.7.12 - 2026-05-03

### Added
- **Backfill-knop op AbandonedCartFlow.** Op de bewerk-pagina van een flow staat nu de actie "Toepassen op bestaande" die de stappen van de flow alsnog plant voor verlaten winkelwagens (trigger `cart_with_email`) en/of geannuleerde bestellingen (trigger `cancelled_order`) die binnen de afgelopen X dagen vallen (default 30, instelbaar 1–365). Records die voor deze flow al gepland staan worden overgeslagen - handig wanneer je een nieuwe flow aanmaakt of een bestaande aanpast.
- Nieuwe service `Services\AbandonedCart\BackfillFlowService` die de scheduling doet en een statistics-array teruggeeft (`carts_scheduled`, `carts_skipped_existing`, `orders_scheduled`, `orders_skipped_existing`).

## v4.7.11 - 2026-05-03

### Changed
- Quick-add modal hero (image + naam) wisselt nu mee als de bezoeker in de modal een andere variant kiest. `AddToCart::updated()` dispatcht een `cartSuggestionsVariantChanged` Livewire-event met de huidige `$product->id`; `CartSuggestions` luistert en herlaadt zijn `quickAddGroup`-state met de naam en eerste afbeelding van de geselecteerde variant. Voorheen toonde de hero altijd het oorspronkelijk-aangeklikte product.

## v4.7.10 - 2026-05-02

### Fixed
- `<x-cart.add-to-cart>` component-template gebruikt nu `@props` met defaults voor alle verwachte velden (`product`, `filters`, `productExtras`, `extras`, `quantity`, `volumeDiscounts`, `price`, `discountPrice`, `paymentMethods`). Voorheen crashte het component met `Undefined variable $extras` of `$volumeDiscounts` als de wrapper-view (bv. `dashed.cart.add-to-cart`) ze niet expliciet doorgaf - wat normaal in nested-Livewire setups gebeurt zoals de quick-add modal in cart-suggestions.

## v4.7.9 - 2026-05-02

### Fixed
- `Products::getAll()` crashte met `Unknown column 'orderByProductGroups'` als de Customsetting `product_default_order_type` op die PHP-only sort-mode stond. De code ging eerst door de `canFilterOnShortOrColumn` filter (waar `'orderByProductGroups'` niet in zit, dus orderBy werd `''`), maar viel daarna terug op de Customsetting-waarde die zonder validatie naar `->orderBy()` SQL ging. Nu skippen we de SQL `orderBy()` voor PHP-only modes; de bestaande PHP-side `sortBy(productGroup.order)` afhandeling blijft werken.
- Quick-add modal-content stopt nu de click-event-propagatie via Alpine `@click.stop`. Voorheen sloot de cart-popup zichzelf wanneer je in de geteleporteerde quick-add modal klikte, omdat het cart-popup-paneel een `@click.away`-listener heeft die elke klik buiten het paneel detecteert (en de teleport plaatst de modal als `<body>`-kind, dus technisch buiten het paneel).

## v4.7.8 - 2026-05-02

### Fixed
- Quick-add modal opent nu op de variant waarop de bezoeker klikte ipv de goedkoopste variant (valt terug op cheapest als de geklikte variant niet meer in stock is). Voorheen kreeg de bezoeker willekeurig de cheapest variant te zien als startpunt.
- Modal z-index op `2147483647` (max 32-bit int) gezet via inline style om er zeker van te zijn dat-ie boven alle andere overlays staat - `z-[1000]` was niet hoog genoeg in alle theme-contexten.

## v4.7.7 - 2026-05-02

### Changed
- Quick-add modal toont nu een product-hero (image + groupnaam + "vanaf" prijs + link naar productpagina) en herbruikt vervolgens de bestaande `<livewire:cart.add-to-cart>` component voor de filter-pickers en toevoegen-knop. Dat geeft de bezoeker dezelfde variant-keuze UX (kleur/maat/etc) als op de productpagina, in plaats van een grid van alle 88 variant-kaartjes.
- Modal teleporteert via Alpine `<template x-teleport="body">` naar `<body>` zodat-ie altijd full-screen rendert, ook vanuit de cart-popup-overlay (die `transform` heeft en anders fixed-positionering breekt).
- `productAddedToCart` event sluit de quick-add modal automatisch.

### Removed
- De variant-grid en bijbehorende `quickAddVariants` / `quickAddTotalVariants` properties - vervangen door de nested AddToCart component.

## v4.7.6 - 2026-05-02

### Fixed
- Quick-add popup opende niet voor productgroups waarvoor `showSingleProduct()` true gaf, ondanks dat er meerdere variants beschikbaar zijn (de flag is een UX-keuze, geen variant-count). Quick-add controleert nu het werkelijke aantal in-stock variants - bij 2+ opent de modal, bij 1 of 0 gebeurt direct add-to-cart.
- Badges in checkout en popup templates zeiden "FREE" wat verwarrend kon overkomen alsof het product gratis is. Vervangen door `Translation::get('cart.suggestions.gap_closer_badge_short', 'cart', 'Gratis verz.')` met Nederlandse fallback. Cart-template badge default ook `Gratis verzending` ipv `GRATIS VERZ`.

### Added
- Quick-add modal toont maximaal 12 variants in een grid; voor groups met meer wordt een "Bekijk alle :count: varianten"-link naar de productGroup-pagina toegevoegd onderaan de modal.

## v4.7.5 - 2026-05-02

### Added
- Suggestion-kaarten hebben hun "+"-knop terug. Klik op de kaart navigeert nog steeds naar de productGroup-pagina; klik op de "+" opent een quick-add modal binnen het component met een grid van alle in-stock varianten van die group (image + naam + filter-waarden zoals kleur/maat + prijs + Toevoegen-knop).
- Voor productGroups met `showSingleProduct()=true` (1 variant of `only_show_parent_product`) doet "+" direct add-to-cart zonder modal.
- Modal sluit automatisch nadat een variant is toegevoegd; achtergrond-klik en `&times;`-knop sluiten ook.

### Changed
- `CartSuggestions::openQuickAdd($productId)` → opent modal of doet quick-add. `closeQuickAdd()` resets state. Component bewaart `quickAddGroupId`, `quickAddGroup` en `quickAddVariants` als publieke properties zodat ze in de blade gebruikt kunnen worden.

## v4.7.4 - 2026-05-02

### Changed
- Suggestion-kaarten zijn nu volledig klikbaar - linkt naar de productGroup-pagina (of product-pagina voor single-product groups). Eindgebruiker kan daar variant-filters / opties kiezen voordat-ie toevoegt aan cart. De inline "+" knop is verwijderd zodat producten met variants niet zonder optie-keuze in de cart belanden.
- Dedupe-by-product-group kiest nu de **goedkoopste in-range variant** per group (was: best-seller). Drempel-respecterend: voor gap > 0 alleen de cheapest variant binnen [gap × 0.8, gap × 1.5]; gap = 0 → cheapest variant overall.
- Templates tonen `productGroup->fromPrice()` ("Vanaf €X") wanneer de group meerdere variants heeft, anders de exact-prijs van het product. Naam is `productGroup->name` als de group meerdere variants heeft (anders product-naam).

## v4.7.3 - 2026-05-02

### Added
- `CartProductSuggester` filtert nu in elke bron-stap (cross-sell, categorie-fallback, random fallback) op de gap-closing prijsrange. Voorheen kwam er via random fallback een €100 product door bij een gap van €23. Nu pakt de query `whereBetween('current_price', [gap × 0.8, gap × 1.5])` zodat alleen producten in het sweet-spot bereik door de pipeline komen. Sortering binnen range op `total_purchases` (best-sellers eerst). Out-of-range producten alleen als laatste filler als de range onvoldoende verschillende groups oplevert.
- DB-fetches over-fetchen nu (10× limit, min 50) om voldoende verschillende product-groups te dekken - voorkomt dat alle resultaten variants van 1 best-seller group zijn.
- Pool-completion check kijkt naar aantal distinct product-groups in plaats van aantal products. Zo fetches we door tot we genoeg unieke groups hebben voor de eindlimit.

### Changed
- Cart-popup template (`cart-suggestions-popup.blade.php`) toont geen threshold-banner meer - alleen de suggesties strip. De threshold-bar blijft in de cart-popup theme view zelf staan, suggesties komen onder de cart-items zoals gebruikelijk.
- `cart-suggestions-cart.blade.php` heeft de threshold-banner inline (geen `@include` van een partial die in consumer-themes mag ontbreken).

## v4.7.2 - 2026-05-02

### Added
- `CartProductSuggester` dedupliceert nu op `product_group_id` en kiest per groep de variant met de hoogste `total_purchases` (best-seller). Voorkomt dat meerdere varianten van dezelfde productgroep tegelijk in de suggesties verschijnen.

### Fixed
- `CartSuggestions::addToCart()` gaf voorheen alleen `productId + quantity` mee - het cart-item miste daardoor de keys `discountPrice`, `originalPrice`, `options` en `hiddenOptions` die de cart-row blade verwacht. Component bouwt nu hetzelfde `$attributes`-payload als `ProductCartActions::addToCart`.
- Afbeeldingen in alle 3 suggestion-templates (cart, checkout, popup) renderden niet door een verkeerde `method_exists`-check. Vervangen door `<x-dashed-files::image>` met fallback op `productGroup->firstImage`.
- Event-payload `productAddedToCart` geeft nu het Product-model door (zoals andere Livewires doen) ipv alleen `productId`.

## v4.7.1 - 2026-05-02

### Fixed
- `CartProductSuggester` voorraad-filter checkte `stock > 0` (rauw aantal) terwijl shops met externe voorraad-sync `stock=0` houden maar `in_stock=true` zetten. Filter aangepast naar `! use_stock || in_stock` zodat suggesties verschijnen op shops die hun voorraad via een sync regelen. Voorheen gaf de suggester een lege Collection als alle publicShowable producten `stock=0` hadden.

## v4.7.0 - 2026-05-01

### Added
- **Cart product suggestions** met free-shipping threshold boost.
  - Nieuwe `FreeShippingHelper` centraliseert drempel- en progress-berekening (1u-cache op de free-delivery shipping method, fallback op translation).
  - Nieuwe `CartProductSuggester` service met hybride bron-keten (expliciete cross-sell van cart-items + ProductGroup → categorie-match → random fallback) en gap-boost (sweet-spot prijs ∈ [`gap × min_factor`, `gap × max_factor`]) zodat producten die gratis verzending dichten naar voren komen. Pure functie, accepteert `cartProductIds` + `cartTotal` als input.
  - Nieuwe `CartSuggestions` Livewire component (`cart.cart-suggestions`) met 3 templates: cart-pagina (variant A: horizontale strip met threshold-bar), checkout (variant C: strip altijd zichtbaar, banner schakelt onder/boven drempel) en cart popup (variant B: mini-strip in groene threshold-banner). Component leest cart-state via `cartHelper()` en delegeert naar de pure suggester.
  - Herbruikbare `partials/free-shipping-bar.blade.php` partial.
  - 9 nieuwe Customsettings per site in `OrderSettingsPage` tab "Suggesties": master kill-switch, limits per view (cart/checkout/popup), boost-slots, gap-factors, in-stock filter, random fallback.
  - 21 nieuwe Pest tests (7 helper + 8 suggester + 6 livewire feature).

### Changed
- `CartPopup` en `AddedToCart` Livewires gebruiken nu `FreeShippingHelper` ipv inline drempel-berekening. Publieke properties (`freeShippingThreshold`, `freeShippingPercentage`) onveranderd, geen breaking change.
- `cart-popup.blade.php` vervangt zijn inline threshold-banner door `<livewire:cart.cart-suggestions view="popup" />` - de popup-template rendert die nu samen met de suggesties.
- `cart.blade.php` en `checkout.blade.php` krijgen elk een `<livewire:cart.cart-suggestions ...>` op de relevante plek.

## v4.6.4 - 2026-05-01

### Fixed
- `Checkout::fillPrices()` gaf `$this->depositPaymentMethod` ongetypeerd door aan `CartHelper::setDepositPaymentMethod(?int)`. Een Livewire-payload met een array op die untyped property crashte daardoor met een TypeError tijdens checkout. Coercion (numeric → int, anders null) toegevoegd op de call-site.

## v4.6.3 - 2026-04-28

### Fixed
- `ProductResource` stond in de `E-commerce` navigatiegroep terwijl alle andere product-resources (`ProductGroupResource`, `ProductCategoryResource`, ...) in de `Producten` groep zitten. Producten verplaatst naar de `Producten` groep zodat ze weer bij elkaar staan.

## v4.6.2 - 2026-04-28

### Fixed
- `CustomerMatchExporter` query was niet `only_full_group_by` compatible (MySQL strict mode). Vervangen door een subquery die per email `MAX(id)` selecteert en daar de volledige rij van haalt; dat geeft semantisch ook de juiste data (PII van de meest recente bestelling per klant) en werkt zowel onder strict MySQL als SQLite.

## v4.6.1 - 2026-04-28

### Fixed
- `CustomerMatchSettingsPage` was niet geregistreerd in `DashedEcommerceCorePlugin::register()`, waardoor de Filament-route `filament.dashed.pages.customer-match-settings-page` niet bestond en de instellingenlijst crashte met "Route not defined".

## v4.6.0 - 2026-04-28

### Added
- Google Ads Customer Match HTTPS-feed met SHA-256 hashing van PII volgens Google's spec.
  - Singleton settings page op `Instellingen → Google Ads Customer Match` (basic-auth credentials, slug-rotatie, dry-run preview, 30-dagen activity stats).
  - Endpoint: `GET /google-ads/customer-match/{slug}.csv` met `GoogleAdsBasicAuth` middleware (`Hash::check` + constant-time compare, HTTPS-force in production, 401 met realm header).
  - `CustomerMatchHasher` normaliseert email/telefoon (E.164 voor NL/BE/DE/FR/etc.) en namen voor het hashen; country (ISO-2) en zip blijven plaintext zoals Google verwacht.
  - `CustomerMatchExporter` aggregeert `Order::isPaid()` op email-dedup met filters: `min_orders`, `since`, `until`, `countries`.
  - Toegangslog in nieuwe tabel `customer_match_access_logs` (status, IP, user-agent, row count, failure reason).
  - Rate limit 10 requests/min per IP via named RateLimiter `google-ads-customer-match`.
  - Documentatie: `docs/google-ads-customer-match.md` met Google Ads-stappenplan.

## v4.5.6 - 2026-04-27

### Added
- `DashedEcommerceCoreServiceProvider::bootingPackage()` registreert de eigen Filament navigatiegroepen via de nieuwe dashed-core registry: E-commerce (sort 30), Producten (40), Statistics (110), Export (120). Vereist dashed-core v4.2.0+.

## v4.5.5 - 2026-04-26

### Fixed
- Drie order-log-tags hadden geen beschrijving en toonden "ERROR tag niet gevonden" in de timeline:
  - `abandoned-cart.converted`: "heeft de bestelling alsnog afgerond na een verlaten-winkelmand-flow."
  - `order.system.cancelled.mail.send`: "heeft de annulerings mail automatisch verstuurd."
  - `order.system.cancelled.mail.send.failed`: "heeft de annulerings mail automatisch niet kunnen versturen vanwege een fout."

## v4.5.4 - 2026-04-23

### Fixed

- Migration `add_concept_snapshot_to_orders`: `->after('prices_ex_vat')` verwijderd
  omdat `prices_ex_vat` pas in een latere migratie (`...000004`) wordt toegevoegd.
  De migratie faalde op fresh installs met "Column not found: prices_ex_vat".

## 1.0.0 - 202X-XX-XX

- initial release
