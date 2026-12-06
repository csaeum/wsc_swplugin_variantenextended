<?php

declare(strict_types=1);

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
