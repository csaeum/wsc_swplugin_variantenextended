## Aktueller Stand — 2026-12-31

**Aktives Issue:** #1 (umgesetzt, zwei Ausnahmen bleiben bewusst, siehe `.shopware-extension.yml`).

**Nächster Schritt:** #5 auf eigenem Branch. Festgelegt: Namen je Sprache, in der der Vaterartikel
einen Namen hat (Sprachvererbung beachten); Artikelnummern aus der Standardsprache; Positions-Sync
nimmt die Position der Standardsprache statt `MAX`. Danach Tag: ein Release für alles (PR #6 ist
gemergt, noch nicht getaggt). Version in `composer.json` vor dem Tag an den Monat anpassen.

**Blocker / Offene Fragen:** keine. Testshop hat für #5 die Sprachen de-DE, de-AT (erbt von de-DE)
und de-CH unter `/de`, `/at`, `/ch`.

**Im Release nennen:**
- Schalter `syncVariantPositionsActive` ist neu und standardmäßig aus.
- Modulseite und Endpunkte verlangen Produktrechte.
- Listing zeigt keine inaktiven Varianten mehr, Produkte ohne Varianten bleiben erhalten; ab
  Shopware 6.7.13 echte Seitenaufteilung im Variantenlisting.

**Stolperfallen:**
- Admin-Services nie ohne `wsc`-Präfix registrieren.
- **Admin-Build bei jeder Änderung unter `src/Resources/app/administration/` neu bauen**
  und `src/Resources/public/administration/` mitcommitten, sonst fehlt die Änderung im
  Release. Ablauf: Plugin im DDEV aktiv → `ddev exec bin/build-administration.sh` →
  `public/administration/` aus `custom/plugins/…` ins Repo rsyncen (Zielordner ggf. `mkdir -p`).
  Die Dateinamen enthalten Hashes – alte Assets löschen, sonst sammelt sich Altlast.
- Plugin muss für den Admin-Build **aktiv** sein (war im Testshop deaktiviert).
- `bin/console system:config:set <key> false` speichert den String `"false"` –
  `(bool) "false"` ist in PHP `true`. Für Negativ-Tests die `system_config`-Row löschen
  oder im Admin toggeln.
- `ProductPageLoadedEvent` ist `shopware/storefront`; `composer.json` fordert nur
  `shopware/core`. Bewusst nicht ergänzt (`::class` triggert kein Autoloading).
- Plugin war zu Sitzungsbeginn nicht im DDEV deployed. Ziel:
  `custom/plugins/wsc_swplugin_variantenextended`.
- Kategoriebasiertes Variantenlisting (Custom Field `variantenlisting`) ersetzt die
  Vaterartikel durch Varianten – dann ist `product.children` leer, SKU steht an
  `product.productNumber`.
- Shopwares Standard-Storefront-CSS (`_product-box.scss`) begrenzt `.product-name` auf 2 Zeilen.
