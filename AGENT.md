# WSC_SWPlugin_VariantenExtended

## Projektbeschreibung
Shopware 6 Plugin mit mehreren kombinierten Funktionalitäten:

1. **Varianten im Listing (VariantenExtended):**
   Im Shopware Produkt-Listing (Kategorieseite) werden standardmäßig nur Vaterartikel
   geladen. Dieses Plugin lädt per Event Subscriber die Kinder (Varianten) eines jeden
   Produkts nach, sodass im Twig-Template auf `product.children` zugegriffen werden kann.
   Die Varianten-SKUs werden kommasepariert als `data-sku` Attribut ausgegeben
   (z. B. für das Trusted Shops Widget).

2. **Variantenposition synchronisieren (SyncVariantPositions):**
   Übernommen aus dem Legacy-Plugin `WSCPluginSWSyncVariantPositions`.
   Synchronisiert die Position von `product_configurator_setting` mit der Position aus
   `property_group_option_translation` per SQL-Abgleich und DAL-Update.
   Unterstützt Batch-Verarbeitung, Dry-Run-Modus und automatische Ausführung
   via Scheduled Task. Intervall ist per Admin-Konfiguration einstellbar.
   Enthält ein eigenes Admin-Modul (Vue.js) mit manuellem Sync-Button und
   einen REST-Controller als Backend-Endpunkt.

3. **Varianten-Updater (VariantUpdate):**
   Übernommen aus dem Legacy-Plugin `WSCPluginSWVariantUpdater` (schlanke, synchrone Portierung).
   Generiert Variantennamen und Artikelnummern anhand frei konfigurierbarer Twig-Templates aus
   Vaterartikel und Eigenschafts-Optionen neu. Unterstützt Dry-Run, „nur Name"/„nur Nummer" und
   einen Duplikat-Schutz für Artikelnummern. Auslösbar per CLI (`wsc:update-variant-names`) und
   über ein eigenes Admin-Modul (Vue.js) mit REST-Controller. Läuft synchron.
   Bewusst (noch) nicht portiert: Message-Queue, Fortschritts-Tabellen, Batch-Size-Calculator,
   Live-Fortschrittsanzeige – siehe Roadmap in der README.

4. **Varianten-Bilder (VariantImage):**
   Weist jeder Variante die Bilder ihrer Eigenschaftswerte (`property_group_option.media`) als
   Produktbilder zu – in Reihenfolge der Eigenschaften/Werte (group.position, dann option.position) –
   und setzt das erste Bild als Cover. Optional werden die Bilder des Vaterartikels angehängt (Switch).
   Die eigene Bildergalerie der Variante wird ersetzt (idempotent). Synchron, per CLI
   (`wsc:assign-variant-images`) und über die dritte Card des Admin-Moduls.

6. **Varianten auf der Produktdetailseite (VariantenDetailSubscriber):**
   Gegenstück zu Funktion 1, aber für die Produktdetailseite. Lädt per
   `ProductPageLoadedEvent` die Geschwister-Varianten des aktuellen Produkts
   (`parentId = product.parentId ?? product.id`) über die
   `sales_channel.product.repository` nach und hängt sie per `setChildren()` an
   `page.getProduct()`. Im Twig ist danach `page.product.children` befüllt –
   jede Variante als vollständige SalesChannel-Entity (inkl. `options.group`,
   `cover.media`). Kein Schreibzugriff, rein lesend.

Alle Funktionalitäten sind unabhängig voneinander per Plugin-Konfiguration (Toggle)
aktivierbar und verfügen jeweils über einen eigenen Debug-Modus.

## Technologie-Stack
- Shopware: 6.6+ (getestet auf 6.7.x)
- PHP: gemäß DDEV-Konfiguration
- Plugin-Namespace: `WSC\SWPlugin\VariantenExtended`
- Plugin-Klasse: `WSCSWPluginVariantenExtended`
- Lizenz: AGPL-3.0-or-later (Header in jeder Quelldatei, prüft PHP-CS-Fixer)
- Autor: Christian – web-seo-consulting.eu

## Verzeichnisse
- **Plugin-Quellcode (nur hier editieren):**
  ~/Entwicklungsumgebung/Forgejo/SW-Plugins/wsc_swplugin_variantenextended

- **DDEV Test-Shop (nur lesen/testen, NIEMALS direkt editieren):**
  ~/Entwicklungsumgebung/ddev/sw6-plugin

- **Deployment-Zielpfad im DDEV-Shop:**
  ~/Entwicklungsumgebung/ddev/sw6-plugin/custom/plugins/wsc_swplugin_variantenextended
  Claude kopiert geänderte Dateien vom Plugin-Quellcode dorthin.
  Niemals direkt im DDEV-Shop editieren.

## Referenz: Legacy-Plugin (nur lesen)
Das alte Plugin dient als Referenz und darf jederzeit eingesehen werden:

- **Pfad:** ~/Entwicklungsumgebung/old-SW-Plugins/WSCPluginSWSyncVariantPositions/

Claude darf dort jederzeit „spicken" um Logik, Struktur oder Implementierungsdetails
nachzuschlagen. Niemals in diesem Verzeichnis editieren.

## DDEV-Befehle
Für ddev-Befehle immer zuerst in das DDEV-Verzeichnis wechseln:
```
cd ~/Entwicklungsumgebung/ddev/sw6-plugin
```

## Plugin-Struktur

```
wsc_swplugin_variantenextended/
├── composer.json
├── .forgejo/                                  # CI und Prüfskripte (CICD-Actions.md)
├── tests/                                     # Unit-Tests ohne Datenbank
└── src/
    ├── WSCSWPluginVariantenExtended.php
    ├── Command/
    │   ├── SyncVariantPositionsCommand.php         # CLI-Befehl für manuellen Sync
    │   ├── UpdateVariantNamesCommand.php           # CLI: Varianten-Updater (Namen & Nummern)
    │   └── AssignVariantImagesCommand.php          # CLI: Varianten-Bilder zuweisen
    ├── Controller/
    │   └── Admin/
    │       ├── VariantPositionSyncController.php    # REST-Endpunkt für Admin-UI
    │       ├── VariantUpdateController.php          # REST-Endpunkt Varianten-Updater
    │       └── VariantImageController.php           # REST-Endpunkt Varianten-Bilder
    ├── ScheduledTask/
    │   ├── SyncVariantPositionsTask.php             # Task-Definition (Name + Interval)
    │   └── SyncVariantPositionsTaskHandler.php      # Führt Sync aus, prüft Config
    ├── Service/
    │   ├── VariantPositionSyncService.php           # Kernlogik: SQL-Abgleich + DAL-Update
    │   ├── VariantUpdateService.php                 # Kernlogik Varianten-Updater (synchron)
    │   ├── VariantUpdateTemplateRenderer.php        # Twig-Rendering Name/Nummer + Fallback
    │   ├── VariantImageService.php                  # Kernlogik Varianten-Bilder (Galerie ersetzen + Cover)
    │   └── ValueObject/
    │       ├── SyncOptions.php                      # dryRun, productIds, batchSize
    │       ├── SyncResult.php                       # updatedCount, skippedCount, etc.
    │       ├── VariantUpdateOptions.php             # dryRun, nameOnly, numberOnly, Templates
    │       ├── VariantUpdateResult.php              # Statistiken/Änderungen/Warnungen/Fehler
    │       ├── VariantImageOptions.php              # dryRun, includeParentImages, productIds
    │       └── VariantImageResult.php               # Statistiken/Preview/Warnungen/Fehler
    ├── Subscriber/
    │   ├── VariantenListingSubscriber.php           # Listing: product.children + Variantenlisting
    │   ├── VariantenDetailSubscriber.php            # ProductPageLoadedEvent → page.product.children
    │   └── SystemConfigSubscriber.php               # Interval-Änderung → DB-Update
    ├── Twig/
    │   └── VariantSlugifyExtension.php              # Twig-Filter wsc_slugify (ASCII-Slug)
    └── Resources/
        ├── config/
        │   ├── services.xml                         # Service-Registrierung aller Klassen
        │   ├── routes.xml                           # Route für Admin-Controller
        │   └── config.xml                           # Plugin-Konfiguration (alle Toggles)
        └── app/
            └── administration/
                └── src/
                    ├── main.js
                    ├── service/
                    │   ├── index.js                      # registriert die wsc*-Services
                    │   ├── sync.service.js          # API-Aufruf Variantenposition-Sync
                    │   ├── variant-update.service.js # API-Aufruf Varianten-Updater
                    │   └── variant-image.service.js # API-Aufruf Varianten-Bilder
                    └── module/
                        └── wsc-varianten-extended/   # EIN kombiniertes Admin-Modul (settingsItem, Gruppe "plugins")
                            ├── index.js              # Modul-Registration (kein Links-Menü)
                            ├── snippet/
                            │   ├── de-DE.json
                            │   ├── en-GB.json
                            │   └── fr-FR.json
                            └── page/
                                └── wsc-varianten-extended-index/
                                    ├── index.js      # 3 Karten: Sync, Updater, Bilder
                                    ├── batch.js      # Läufe in Paketen zu 20 Vaterartikeln
                                    ├── wsc-varianten-extended-index.html.twig
                                    └── wsc-varianten-extended-index.scss
```

Admin-UI: Alle drei Funktionen liegen auf **einer** Settings-Seite (Einstellungen → Erweiterungen).
Modus „bestimmte Produkte" (nur Vaterartikel mit Varianten) oder „alle Produkte mit Varianten".
Der Sync sendet Produkt-IDs bzw. `allProducts`. Updater und Bilder senden die Produkt-IDs in
Paketen zu 20 (`batch.js`) und addieren die Ergebnisse.

### Regeln für das Admin-Modul
- Service-Namen sind im Admin global. Jeder eigene Service beginnt mit `wsc`
  (`wscVariantPositionSyncService`, `wscVariantUpdateService`, `wscVariantImageService`), sonst
  ersetzt er einen Core-Service (`syncService` hatte das Speichern im Admin lahmgelegt).
- Jede Admin-Route hat ein `_acl` (`product:update` für Schreiben, `product:read` für Vorschau
  und Konfiguration). Das Modul verlangt `product.editor`.

Hinweis: Für den Varianten-Updater werden **keine** Migrations/DB-Tabellen angelegt
(schlanke synchrone Portierung – DB-Teil ist Roadmap, siehe README).

## Plugin-Konfiguration (config.xml)

### Karte 1 – Varianten im Listing

| Schlüssel                 | Typ  | Default | Beschreibung                  |
|---------------------------|------|---------|-------------------------------|
| `variantenExtendedActive` | bool | false   | Funktion 1 ein-/ausschalten  |
| `variantenExtendedDebug`  | bool | false   | Debug-Logging für Funktion 1 |

### Karte 2 – Sync-Verhalten (Variantenposition), automatischer Lauf

| Schlüssel               | Typ  | Default | Beschreibung                                       |
|-------------------------|------|---------|----------------------------------------------------|
| `scheduledTaskEnabled`  | bool | false   | Automatische Hintergrundsynchronisation aktivieren |
| `scheduledTaskInterval` | int  | 3600    | Intervall in Sekunden (3600 = 1h, 86400 = 1 Tag)  |

Gleiche Karte, Schalter und Verhalten:

| Schlüssel                    | Typ  | Default | Beschreibung                            |
|------------------------------|------|---------|-----------------------------------------|
| `syncVariantPositionsActive` | bool | false   | Funktion 2 ein-/ausschalten            |
| `syncVariantPositionsDebug`  | bool | false   | Debug-Logging für Funktion 2           |
| `batchSize`                  | int  | 500     | Datensätze pro Batch beim Sync         |

### Karte 3 – Varianten-Updater (Namen & Nummern)

| Schlüssel                       | Typ  | Default | Beschreibung                                      |
|---------------------------------|------|---------|---------------------------------------------------|
| `variantUpdaterActive`          | bool | false   | Guard: ohne Aktivierung kein Schreibzugriff       |
| `variantUpdaterDebug`           | bool | false   | Debug-Logging für den Varianten-Updater           |
| `variantUpdaterNameTemplate`    | text | (Twig)  | Twig-Template für den Variantennamen              |
| `variantUpdaterNumberTemplate`  | text | (Twig)  | Twig-Template für die Artikelnummer               |
| `variantUpdaterNameOnly`        | bool | false   | Standard: nur Namen aktualisieren                 |
| `variantUpdaterNumberOnly`      | bool | false   | Standard: nur Nummern aktualisieren               |

### Karte 4 – Varianten-Bilder

| Schlüssel                   | Typ  | Default | Beschreibung                                           |
|-----------------------------|------|---------|--------------------------------------------------------|
| `variantImageActive`        | bool | false   | Guard: ohne Aktivierung kein Schreibzugriff            |
| `variantImageDebug`         | bool | false   | Debug-Logging für Varianten-Bilder                     |
| `variantImageIncludeParent` | bool | false   | Default für den Admin-Schalter „Vaterartikel-Bilder anhängen" |

### Karte 5 – Varianten auf der Produktdetailseite

| Schlüssel                | Typ  | Default | Beschreibung                                          |
|--------------------------|------|---------|------------------------------------------------------|
| `variantenDetailActive`  | bool | false   | Funktion 6 ein-/ausschalten                          |
| `variantenDetailDebug`   | bool | false   | Debug-Logging für Funktion 6                         |

## Fachliche Anforderungen

### Funktion 1 – Varianten im Listing (VariantenListingSubscriber)
1. **Event:** `ProductListingResultEvent`
2. **Guard:** Prüft `variantenExtendedActive` – bei `false` sofortiger Abbruch.
3. **Logik:** Die Kinder aller gelisteten Produkte werden mit **einer** Abfrage über das
   `sales_channel.product.repository` geladen (nur aktive, sichtbare Varianten) und je Produkt gesetzt.
4. **Ziel:** Im Twig-Template ist `product.children` befüllt.
5. **Ausgabe:** Varianten-SKUs kommasepariert als `data-sku` HTML-Attribut,
   z. B. für das Trusted Shops Widget.
6. **Debug:** Bei `variantenExtendedDebug = true` werden geladene Children und
   deren SKUs mit Produkt-ID ins Shopware-Log geschrieben.

### Variantenlisting per Kategorie (Teil des VariantenListingSubscriber)
1. **Schalter:** Custom Field `custom_kategorien_wsc_zusatzfelder_variantenlisting` an der Kategorie,
   unabhängig von `variantenExtendedActive`.
2. **Ab Shopware 6.7.13:** `ProductListingCriteriaEvent` setzt `ProductListingLoader::STATE_SKIP_ADD_GROUPING`
   und filtert Vaterartikel aus. Shopware listet die Varianten selbst (Seitenzählung stimmt).
3. **Ältere Versionen:** `ProductListingResultEvent` ersetzt die Treffer durch ihre Varianten.
4. Produkte ohne Varianten bleiben in beiden Fällen im Listing.

### Funktion 2 – Variantenposition synchronisieren (VariantPositionSyncService)
1. **Kernlogik:** SQL-Abgleich zwischen `product_configurator_setting.position`
   und `property_group_option_translation.position` **der Standardsprache**
   (`Defaults::LANGUAGE_SYSTEM`).
2. **Update:** Geänderte Positionen werden per DAL (`productConfiguratorSettingRepository`)
   in Batches aktualisiert.
3. **Dry-Run:** `SyncOptions::dryRun = true` simuliert den Sync ohne DB-Schreibzugriff.
4. **Ergebnis:** `SyncResult` liefert `updatedCount`, `unchangedCount`, `skippedCount`,
   `executionTime`, `success` und optional `errorMessage`.
5. **Guard:** Ohne `syncVariantPositionsActive` schreibt `VariantPositionSyncService` nichts
   (Vorschau geht weiter). Der Scheduled Task braucht zusätzlich `scheduledTaskEnabled`.
   Der Endpunkt ist ohne Angabe ein Dry-Run; Schreiben ohne `productIds` verlangt `allProducts`.
6. **Debug:** Bei `syncVariantPositionsDebug = true` werden betroffene Produkte,
   alte und neue Positionswerte sowie Laufzeit ins Shopware-Log geschrieben.

### Scheduled Task (SyncVariantPositionsTask + Handler)
1. Task-Name: `wsc.sync_variant_positions`, Default-Intervall: 3600 Sekunden.
2. Handler reagiert nur auf `SyncVariantPositionsTask` (`#[AsMessageHandler(handles: ...)]`) und
   prüft `scheduledTaskEnabled` und `syncVariantPositionsActive`.
3. `batchSize` wird aus der Plugin-Konfiguration gelesen.
4. Erfolg und Fehler werden vollständig ins Shopware-Log geschrieben.

### SystemConfigSubscriber
- Lauscht auf `SystemConfigChangedEvent`.
- Reagiert ausschließlich auf Änderungen von `scheduledTaskInterval`.
- Schreibt das neue Intervall direkt in die `scheduled_task`-Tabelle per SQL.
- Fallback auf `SyncVariantPositionsTask::getDefaultInterval()` bei ungültigem Wert.

### Admin-Modul (Vue.js)
- Gemeinsames Modul `wsc-varianten-extended` (settingsItem, Gruppe „plugins") mit drei Karten.
- Karte „Variantenposition synchronisieren" ruft `VariantPositionSyncController` per REST-API auf.
- Snippets in `de-DE`, `en-GB`, `fr-FR`.

### Funktion 4 – Varianten-Updater (VariantUpdateService)
1. **Kernlogik:** Lädt je Vaterartikelnummer den Vater (`parentId = null`) und dessen Varianten
   (`addAssociation('options.group')`); rendert Name/Nummer per `VariantUpdateTemplateRenderer`.
   **Sprachen:** Namen für die Standardsprache und jede Sprache, in der der Vater einen eigenen Namen
   hat (Sprachkette inkl. übergeordneter Sprache), geschrieben über `translations` je Sprach-ID.
   Artikelnummern immer aus der Standardsprache, unabhängig von der Sprache im Admin.
2. **Templates:** Twig-Templates aus der Konfiguration (`variantUpdaterNameTemplate` /
   `variantUpdaterNumberTemplate`); Fallback-Logik bei leerem Template oder `TwigError`.
   Der Twig-Filter `wsc_slugify` (Extension `Twig\VariantSlugifyExtension`) erzeugt im
   Default-Nummern-Template ASCII-sichere Slugs (ä→ae, ß→ss, Kleinschreibung, Bindestriche).
3. **Duplikat-Schutz:** Existiert die neue Artikelnummer bereits (andere Variante), wird die
   Variante übersprungen und eine Warnung erfasst.
4. **Dry-Run / Optionen:** `VariantUpdateOptions` (dryRun, nameOnly, numberOnly, Templates);
   `fromArray()` (CLI) und `fromRequestWithDefaults()` (Request + SystemConfig-Fallback).
5. **Guard:** Schreibzugriff (DAL-`update`) nur bei `variantUpdaterActive = true` **und** `!dryRun`.
   CLI/Controller prüfen `isActive()` zusätzlich am Aufrufort.
6. **Debug:** Bei `variantUpdaterDebug = true` werden geschriebene bzw. erkannte (nicht
   geschriebene) Änderungen ins Shopware-Log geschrieben.
7. **CLI:** `wsc:update-variant-names` (`--product-numbers`, `--all-products`, `--dry-run`,
   `--name-only`, `--number-only`) – läuft synchron.
8. **Admin-Modul:** Karte im kombinierten Modul `wsc-varianten-extended` mit `VariantUpdateController`
   (`POST .../update` akzeptiert productIds/allProducts/productNumbers, `GET .../config`);
   Ergebnis-Summary statt Fortschritts-Polling.
9. **Bewusst nicht portiert (Roadmap):** Message-Queue, Fortschritts-Tabellen, Batch-Size-Calculator,
   Live-Fortschritt, `wsc:variant:debug`, async-Modus – siehe README.

### Funktion 5 – Varianten-Bilder (VariantImageService)
1. **Datenquelle:** `product.options` (PropertyGroupOption) je Variante; Bild über `option.mediaId`.
   Reihenfolge: `group.position`, dann `option.position`. Optionen ohne Medium → übersprungen.
2. **Vaterbilder:** Bei `includeParentImages` werden nach den Eigenschaftsbildern die `product.media`
   des Vaterartikels (nach position) angehängt; mediaIds werden dedupliziert (erste Vorkommen).
3. **Galerie ersetzen:** Eigene `product_media` der Variante werden gelöscht, neue in Reihenfolge
   angelegt; das erste Bild wird als `coverId` gesetzt. Idempotent.
4. **Dry-Run:** `VariantImageOptions::dryRun` simuliert ohne Schreibzugriff.
5. **Guard:** Schreibzugriff nur bei `variantImageActive = true` && `!dryRun`; CLI/Controller prüfen
   `isActive()` zusätzlich am Aufrufort.
6. **Debug:** Bei `variantImageDebug = true` werden zugewiesene Medien je Variante ins Log geschrieben.
7. **CLI:** `wsc:assign-variant-images` (`--product-numbers`, `--all-products`, `--dry-run`,
   `--include-parent-images`).
8. **Admin-Modul:** dritte Card in `wsc-varianten-extended` mit `VariantImageController`
   (`POST /api/_action/wsc-variant-images/assign`).

### Funktion 6 – Varianten auf der Produktdetailseite (VariantenDetailSubscriber)
1. **Event:** `Shopware\Storefront\Page\Product\ProductPageLoadedEvent`.
2. **Guard:** Prüft `variantenDetailActive` – bei `false` sofortiger Abbruch.
3. **Logik:** `parentId = product.parentId ?? product.id`; Geschwister-Varianten über
   `sales_channel.product.repository` (Filter `parentId`, Assoziationen `options.group`
   und `cover.media`, Sortierung nach `name`) laden und per `setChildren()` an
   `event.getPage().getProduct()` hängen.
4. **Ziel:** Im Twig der Detailseite ist `page.product.children` befüllt – jede Variante
   als vollständige SalesChannel-Entity.
5. **Kein Schreibzugriff.** Rein lesend, kein Admin-Modul, keine CLI.
6. **Debug:** Bei `variantenDetailDebug = true` werden Produkt-ID, aufgelöste `parentId`
   und die geladenen SKUs ins Shopware-Log geschrieben.

## composer.json
Maßgeblich ist die Datei selbst. `version` entspricht dem Release-Tag (`v2026-12-1` = `2026.12.1`).

## Tests
Unit-Tests ohne Datenbank und Kernel (`tests/`), laufen im CI-Job `php`. Lokal im DDEV mit einer
Kopie des Plugins: `SHOPWARE_AUTOLOAD=/var/www/html/vendor/autoload.php phpunit`.

## Admin-Build
- Der kompilierte Admin-Build liegt in `src/Resources/public/administration/` und ist **im Repo
  getrackt** (Release-ZIP enthält `src/`). Nach jeder Änderung an `src/Resources/app/administration/`
  neu bauen (`bin/build-administration.sh` im DDEV-Shop, Plugin muss aktiv sein), ins Repo
  kopieren und committen.

## Verbotene Aktionen (projektspezifisch)
- NIEMALS Dateien direkt im DDEV-Shop bearbeiten
- NIEMALS Shopware-Migrationen ohne Bestätigung ausführen
- NIEMALS Plugin-Konfigurationsschlüssel umbenennen (bricht bestehende Konfigurationen)
- NIEMALS die Subscriber in einer Klasse zusammenfassen (Trennung ist gewollt)
- NIEMALS `VariantenDetailSubscriber` ohne Guard auf `variantenDetailActive` laufen lassen
- NIEMALS `syncPositions()` ohne Guard auf `syncVariantPositionsActive` aufrufen
- NIEMALS `updateVariants()` ohne Guard auf `variantUpdaterActive` schreiben lassen
- NIEMALS `assignImages()` ohne Guard auf `variantImageActive` schreiben lassen
- NIEMALS das Legacy-Plugin unter old-SW-Plugins editieren (nur lesen)
- NIEMALS Admin-Services ohne `wsc`-Präfix und Admin-Routen ohne `_acl` anlegen

## Die Grunderstellung ist abgeschlossen. Bitte immer auf meinen Prompt warten und nichts machen!