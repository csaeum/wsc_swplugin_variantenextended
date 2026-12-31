<?php

declare(strict_types=1);

/*
 * This file is part of wsc_swplugin_variantenextended.
 *
 * (c) Christian Säum <Christian.Saeum@Web-SEO-Consulting.eu> - Web-SEO-Consulting.eu
 *
 * This source file is subject to the GNU Affero General Public License v3
 * that is bundled with this source code in the file LICENSE.
 */

namespace WSC\SWPlugin\VariantenExtended\Service\ValueObject;

use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * Optionen für den Varianten-Updater (Namen & Nummern).
 *
 * dryRun        – simuliert den Lauf ohne Schreibzugriff
 * nameOnly      – nur den Variantennamen aktualisieren
 * numberOnly    – nur die Artikelnummer aktualisieren
 * nameTemplate  – Twig-Template für den Namen (null = SystemConfig/Fallback)
 * numberTemplate– Twig-Template für die Nummer (null = SystemConfig/Fallback)
 */
class VariantUpdateOptions
{
    private const CONFIG_PREFIX = 'WSCSWPluginVariantenExtended.config.';

    public function __construct(
        public readonly bool $dryRun = false,
        public readonly bool $nameOnly = false,
        public readonly bool $numberOnly = false,
        public readonly ?string $nameTemplate = null,
        public readonly ?string $numberTemplate = null
    ) {
    }

    /**
     * Erzeugt die Optionen aus CLI-/Array-Eingaben.
     *
     * @param array<string, mixed> $options
     */
    public static function fromArray(array $options): self
    {
        return new self(
            dryRun: (bool) ($options['dry-run'] ?? false),
            nameOnly: (bool) ($options['name-only'] ?? false),
            numberOnly: (bool) ($options['number-only'] ?? false)
        );
    }

    /**
     * Erzeugt die Optionen aus Request-/CLI-Daten mit Fallback auf die Plugin-Konfiguration.
     * Reihenfolge: Request-Daten > SystemConfig > harte Defaults.
     *
     * @param array<string, mixed> $requestData
     */
    public static function fromRequestWithDefaults(
        array $requestData,
        ?SystemConfigService $systemConfig = null
    ): self {
        return new self(
            // An unreadable dryRun value stays a preview
            dryRun: self::toBool($requestData['dry-run'] ?? $requestData['dryRun'] ?? false, true),
            nameOnly: self::toBool($requestData['name-only'] ?? $requestData['nameOnly']
                ?? $systemConfig?->getBool(self::CONFIG_PREFIX . 'variantUpdaterNameOnly')
                ?? false),
            numberOnly: self::toBool($requestData['number-only'] ?? $requestData['numberOnly']
                ?? $systemConfig?->getBool(self::CONFIG_PREFIX . 'variantUpdaterNumberOnly')
                ?? false),
            nameTemplate: $requestData['name-template'] ?? $requestData['nameTemplate']
                ?? $systemConfig?->getString(self::CONFIG_PREFIX . 'variantUpdaterNameTemplate')
                ?? null,
            numberTemplate: $requestData['number-template'] ?? $requestData['numberTemplate']
                ?? $systemConfig?->getString(self::CONFIG_PREFIX . 'variantUpdaterNumberTemplate')
                ?? null
        );
    }

    private static function toBool(mixed $value, bool $fallback = false): bool
    {
        return filter_var($value, \FILTER_VALIDATE_BOOL, \FILTER_NULL_ON_FAILURE) ?? $fallback;
    }
}
