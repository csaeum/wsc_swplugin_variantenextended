## Aktueller Stand — 2026-12-31

**Aktives Issue:** keines. Release `v2026-12-5` enthält die Überarbeitung (PR #6) sowie #1 und #5
(PR #7).

**Nächster Schritt:** nichts offen. Beim nächsten Release ab 2027 die Version in `composer.json`
an den Tag anpassen (`v2027-01-1` = `2027.1.1`).

**Blocker / Offene Fragen:** keine. Testshop hat die Sprachen de-DE, de-AT (erbt von de-DE) und
de-CH unter `/de`, `/at`, `/ch`. Die Reihenfolge der Optionen in Namen und Nummern ist nicht
festgelegt (war schon vorher so).

**Stolperfallen:**
- **Admin-Build bei jeder Änderung unter `src/Resources/app/administration/` neu bauen**
  und `src/Resources/public/administration/` mitcommitten, sonst fehlt die Änderung im
  Release. Ablauf: Plugin im DDEV aktiv → `ddev exec bin/build-administration.sh` →
  `public/administration/` aus `custom/plugins/…` ins Repo rsyncen (Zielordner ggf. `mkdir -p`).
  Die Dateinamen enthalten Hashes – alte Assets löschen, sonst sammelt sich Altlast.
- Plugin muss für den Admin-Build **aktiv** sein.
- `bin/console system:config:set <key> false` speichert den String `"false"` –
  `(bool) "false"` ist in PHP `true`. Für Negativ-Tests die `system_config`-Row löschen
  oder im Admin toggeln.
- `ProductPageLoadedEvent` ist `shopware/storefront`; `composer.json` fordert nur
  `shopware/core`. Bewusst nicht ergänzt (`::class` triggert kein Autoloading).
- Kategoriebasiertes Variantenlisting (Custom Field `variantenlisting`) ersetzt die
  Vaterartikel durch Varianten – dann ist `product.children` leer, SKU steht an
  `product.productNumber`.
- Shopwares Standard-Storefront-CSS (`_product-box.scss`) begrenzt `.product-name` auf 2 Zeilen.
