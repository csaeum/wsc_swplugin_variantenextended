# CI/CD – wsc_swplugin_variantenextended

Pipeline: `.forgejo/workflows/ci.yml` (Forgejo-Runner, keine externen Actions, feste Werkzeug-Versionen mit SHA256).
Läuft bei jedem Push und Pull Request. Release-Job nur bei Tags `vJJJJ-MM-X`.

| Job | Prüft |
|-----|-------|
| `php` | verbotene Aufrufe (`die`, `exit`, `var_dump`, `print_r`, `dd`, `dump`), `composer validate`, Admin-Service-Namen (Präfix `wsc`), `composer audit`, PHP-CS-Fixer (PSR-12 + AGPL-Header), PHPStan Level 8 mit `shopwarelabs/phpstan-shopware`, PHPUnit (falls Tests vorhanden) |
| `store` | `shopware-cli extension validate` gegen die neueste und älteste unterstützte Shopware-Version, auf dem Paket wie es ausgeliefert wird (`git archive`) |
| `security` | Gitleaks (komplette Historie), Trivy (HIGH/CRITICAL), Semgrep (p/php, p/javascript, p/security-audit, p/secrets) |
| `release` | nur Tags, nur wenn alle Jobs grün: Tag = Version in `composer.json`, ZIP bauen, ZIP gegen Shopware-Paketregeln prüfen, Forgejo-Release mit Notizen und ZIP |

## Version = Tag

`v2026-12-1` entspricht `"version": "2026.12.1"` in `composer.json` (Monat ohne führende Null). Die Version vor dem Tag
anpassen, sonst bricht der Release-Job ab.

## ZIP-Inhalt

Steuert `.gitattributes` als Positivliste: `composer.json`, `LICENSE`, `README.md`, `CHANGELOG*.md`, `src/`.
`.forgejo/scripts/check-package.sh` prüft das fertige ZIP zusätzlich gegen die Shopware-Liste unerlaubter Dateien.

## Lokal nachstellen

```bash
php .forgejo/scripts/forbidden-calls.php src
php .forgejo/scripts/admin-service-names.php src/Resources/app/administration/src
# Unit tests, no database; set SHOPWARE_AUTOLOAD if there is no vendor/ next to the plugin
SHOPWARE_AUTOLOAD=/var/www/html/vendor/autoload.php phpunit
shopware-cli extension validate <Pfad-zum-Plugin> --check-against highest
```

## GitHub

`.github/workflows/release.yml` (CodeQL, nur bei Release-Tags und öffentlichem Repo) und `.github/dependabot.yml`.
Der Push-Mirror Forgejo → GitHub wird in Forgejo eingerichtet.
