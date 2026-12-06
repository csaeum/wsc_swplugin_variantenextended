## Aktueller Stand — 2026-10-02

**Aktives Issue:** keins.

**Erledigt diese Sitzung:**
- v1.7.0: Vorgebauter Admin-Build (`src/Resources/public/administration/`, inkl. `.vite/`)
  ins Repo committet, damit Shops nichts selbst bauen müssen und das Release-ZIP
  (composer.json + src/) ihn enthält. Zuvor war das Admin-Modul (Einstellungen →
  Erweiterungen → Varianten Extended) im Testshop unsichtbar, weil nie gebaut.
  Lokal verifiziert: Modul erscheint, Cards funktionieren; cs-fixer + phpstan grün
  (Container php:8.4-cli). Tag `v1.7.0` gepusht, `feature/admin-build` gelöscht.

**Nächster Schritt:**
- Forgejo-Actions-Lauf für Tag `v1.7.0` prüfen: Release + ZIP vorhanden, ZIP enthält
  `src/Resources/public/administration/`.
- Optional: Sync / Updater / Bilder im DDEV mal wieder durchtesten.

**Blocker / Offene Fragen:** keine.

**Stolperfallen:**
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
