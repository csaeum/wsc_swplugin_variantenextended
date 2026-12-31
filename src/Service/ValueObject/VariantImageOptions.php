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
 * Optionen für die Zuweisung von Varianten-Bildern.
 *
 * dryRun              – simuliert den Lauf ohne Schreibzugriff
 * includeParentImages – nach den Eigenschaftsbildern auch die Bilder des Vaterartikels anhängen
 * productIds          – optionale Einschränkung auf bestimmte Vaterartikel (leer = alle)
 */
class VariantImageOptions
{
    private const CONFIG_PREFIX = 'WSCSWPluginVariantenExtended.config.';

    /**
     * @param array<string> $productIds
     */
    public function __construct(
        public readonly bool $dryRun = false,
        public readonly bool $includeParentImages = false,
        public readonly array $productIds = []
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
            includeParentImages: (bool) ($options['include-parent-images'] ?? false)
        );
    }

    /**
     * Erzeugt die Optionen aus Request-Daten mit Fallback auf die Plugin-Konfiguration.
     *
     * @param array<string, mixed> $requestData
     * @param array<string>        $productIds
     */
    public static function fromRequestWithDefaults(
        array $requestData,
        array $productIds,
        ?SystemConfigService $systemConfig = null
    ): self {
        return new self(
            // An unreadable dryRun value stays a preview
            dryRun: self::toBool($requestData['dryRun'] ?? $requestData['dry-run'] ?? false, true),
            includeParentImages: self::toBool($requestData['includeParentImages']
                ?? $requestData['include-parent-images']
                ?? $systemConfig?->getBool(self::CONFIG_PREFIX . 'variantImageIncludeParent')
                ?? false),
            productIds: $productIds
        );
    }

    private static function toBool(mixed $value, bool $fallback = false): bool
    {
        return filter_var($value, \FILTER_VALIDATE_BOOL, \FILTER_NULL_ON_FAILURE) ?? $fallback;
    }
}
