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

namespace WSC\SWPlugin\VariantenExtended\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

/**
 * Stellt den Twig-Filter `wsc_slugify` bereit.
 *
 * Erzeugt aus beliebigem Text einen ASCII-sicheren Slug für Artikelnummern:
 * deutsche Umlaute werden zuerst ersetzt (ä→ae, ß→ss, …), anschließend wird
 * transliteriert, kleingeschrieben und alles Nicht-Alphanumerische zu Bindestrichen.
 */
final class VariantSlugifyExtension extends AbstractExtension
{
    public function getFilters(): array
    {
        return [
            new TwigFilter('wsc_slugify', [$this, 'slugify']),
        ];
    }

    public function slugify(?string $value): string
    {
        $value = (string) $value;

        // German umlauts first for predictable, German-friendly results
        $value = str_replace(
            ['ä', 'ö', 'ü', 'Ä', 'Ö', 'Ü', 'ß'],
            ['ae', 'oe', 'ue', 'ae', 'oe', 'ue', 'ss'],
            $value
        );

        // Transliterate the remaining characters when intl is available
        if (\function_exists('transliterator_transliterate')) {
            $transliterated = transliterator_transliterate('Any-Latin; Latin-ASCII', $value);
            if ($transliterated !== false) {
                $value = $transliterated;
            }
        }

        $value = mb_strtolower($value);

        // Collapse every run of non-alphanumeric characters into a single hyphen
        $value = preg_replace('/[^a-z0-9]+/', '-', $value) ?? '';

        return trim($value, '-');
    }
}
