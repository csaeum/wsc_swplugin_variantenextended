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

namespace WSC\SWPlugin\VariantenExtended\Service;

use Shopware\Core\Content\Product\ProductEntity;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Twig\Environment;
use Twig\Error\Error as TwigError;

/**
 * Rendert Twig-Templates für Variantennamen und Artikelnummern.
 *
 * Die Templates kommen aus der Plugin-Konfiguration. Ist kein Template
 * konfiguriert oder schlägt das Rendern fehl, greift eine Fallback-Logik.
 */
class VariantUpdateTemplateRenderer
{
    private const CONFIG_PREFIX = 'WSCSWPluginVariantenExtended.config.';

    public function __construct(
        private readonly Environment $twig,
        private readonly SystemConfigService $systemConfigService
    ) {
    }

    /**
     * Rendert den Variantennamen anhand des konfigurierten Twig-Templates.
     *
     * @param array<\Shopware\Core\Content\Property\Aggregate\PropertyGroupOption\PropertyGroupOptionEntity> $options
     */
    public function renderProductName(ProductEntity $parentProduct, array $options): string
    {
        $template = $this->systemConfigService->getString(self::CONFIG_PREFIX . 'variantUpdaterNameTemplate');

        if (empty($template)) {
            return $this->getDefaultProductName($parentProduct, $options);
        }

        try {
            return $this->renderTemplate($template, [
                'parentProduct' => $parentProduct,
                'options' => $options,
            ]);
        } catch (TwigError $e) {
            // Fallback to default logic on template error
            return $this->getDefaultProductName($parentProduct, $options);
        }
    }

    /**
     * Rendert die Artikelnummer anhand des konfigurierten Twig-Templates.
     *
     * @param array<\Shopware\Core\Content\Property\Aggregate\PropertyGroupOption\PropertyGroupOptionEntity> $options
     */
    public function renderProductNumber(ProductEntity $parentProduct, array $options): string
    {
        $template = $this->systemConfigService->getString(self::CONFIG_PREFIX . 'variantUpdaterNumberTemplate');

        if (empty($template)) {
            return $this->getDefaultProductNumber($parentProduct, $options);
        }

        try {
            return $this->renderTemplate($template, [
                'parentProduct' => $parentProduct,
                'options' => $options,
            ]);
        } catch (TwigError $e) {
            // Fallback to default logic on template error
            return $this->getDefaultProductNumber($parentProduct, $options);
        }
    }

    /**
     * Rendert ein Twig-Template-String.
     *
     * @param array<string, mixed> $context
     *
     * @throws TwigError
     */
    private function renderTemplate(string $template, array $context): string
    {
        $twigTemplate = $this->twig->createTemplate($template);

        return trim($twigTemplate->render($context));
    }

    /**
     * Fallback-Logik für den Variantennamen.
     *
     * @param array<\Shopware\Core\Content\Property\Aggregate\PropertyGroupOption\PropertyGroupOptionEntity> $options
     */
    private function getDefaultProductName(ProductEntity $parentProduct, array $options): string
    {
        $optionNames = array_map(
            static fn ($option) => $option->getTranslated()['name'] ?? $option->getName(),
            $options
        );

        $parentName = $parentProduct->getTranslated()['name'] ?? $parentProduct->getName();

        return trim($parentName . ' ' . implode(' ', $optionNames));
    }

    /**
     * Fallback-Logik für die Artikelnummer.
     *
     * @param array<\Shopware\Core\Content\Property\Aggregate\PropertyGroupOption\PropertyGroupOptionEntity> $options
     */
    private function getDefaultProductNumber(ProductEntity $parentProduct, array $options): string
    {
        if (empty($options)) {
            return $parentProduct->getProductNumber();
        }

        $optionParts = [];
        foreach ($options as $option) {
            $optionParts[] = $this->normalizeString(mb_strtolower((string) $option->getName()));
        }

        return $parentProduct->getProductNumber() . '-' . implode('-', $optionParts);
    }

    /**
     * Normalisiert einen String für Artikelnummern (Transliteration, Umlaute, Leerzeichen).
     */
    private function normalizeString(string $string): string
    {
        // Prefer transliterator (intl) for broader international support
        if (\function_exists('transliterator_transliterate')) {
            $transliterated = transliterator_transliterate('Any-Latin; Latin-ASCII', $string);
            if ($transliterated !== false) {
                $string = $transliterated;
            }
        } else {
            // Fallback: replace German umlauts manually
            $replacements = [
                'ä' => 'ae',
                'ö' => 'oe',
                'ü' => 'ue',
                'ß' => 'ss',
                'Ä' => 'ae',
                'Ö' => 'oe',
                'Ü' => 'ue',
            ];
            $string = str_replace(array_keys($replacements), array_values($replacements), $string);
        }

        // Replace spaces with hyphens
        return str_replace(' ', '-', $string);
    }
}
