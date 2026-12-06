# Beispiel-Template-Overrides

Kopiervorlagen für die Storefront-Ausgabe der Plugin-Daten. Die Verzeichnis­struktur
unter `storefront/` entspricht 1:1 dem Zielpfad im Theme bzw. eigenen Plugin
(`<theme>/src/Resources/views/...`).

| Datei | Funktion | Voraussetzung | liefert |
|---|---|---|---|
| `storefront/component/product/card/box-standard.html.twig` | 1 – Varianten im Listing | Karte 1 `variantenExtendedActive` | `product.children` (voll geladene `ProductEntity`) |
| `storefront/page/content/product-detail.html.twig` | 6 – Varianten auf der Detailseite | Karte 5 `variantenDetailActive` | `page.product.children` (`SalesChannelProductEntity` inkl. `calculatedPrice`, `translated`, `cover`, `options`) |

Beide Snippets sind im DDEV-Testshop (Shopware 6.7) verifiziert. Erläuterungen und
Varianten siehe [`../../Template-Override.md`](../../Template-Override.md).
