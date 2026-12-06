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

class SyncResult
{
    /**
     * @param array<int, mixed> $previewItems
     */
    public function __construct(
        public readonly int $unchangedCount,
        public readonly int $skippedCount,
        public readonly int $updatedCount,
        public readonly array $previewItems = [],
        public readonly float $executionTime = 0.0,
        public readonly bool $success = true,
        public readonly ?string $errorMessage = null
    ) {
    }
}
