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

class SyncOptions
{
    /**
     * @param array<string> $productIds Optional: nur diese Produkte (UUIDs in Hex) synchronisieren; leer = alle
     */
    public function __construct(
        public readonly bool $dryRun = false,
        public readonly array $productIds = [],
        public readonly int $batchSize = 500
    ) {
    }
}
