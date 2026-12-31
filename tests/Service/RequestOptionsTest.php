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

namespace WSC\SWPlugin\VariantenExtended\Tests\Service;

use PHPUnit\Framework\TestCase;
use WSC\SWPlugin\VariantenExtended\Service\ValueObject\VariantImageOptions;
use WSC\SWPlugin\VariantenExtended\Service\ValueObject\VariantUpdateOptions;

class RequestOptionsTest extends TestCase
{
    public function testStringFlagsFromARequestAreRead(): void
    {
        $update = VariantUpdateOptions::fromRequestWithDefaults(['dryRun' => 'false', 'nameOnly' => 'false', 'numberOnly' => '1']);
        $image = VariantImageOptions::fromRequestWithDefaults(['dryRun' => 'false', 'includeParentImages' => 'true'], []);

        static::assertFalse($update->dryRun);
        static::assertFalse($update->nameOnly);
        static::assertTrue($update->numberOnly);
        static::assertFalse($image->dryRun);
        static::assertTrue($image->includeParentImages);
    }

    public function testAnUnreadableDryRunValueStaysAPreview(): void
    {
        static::assertTrue(VariantUpdateOptions::fromRequestWithDefaults(['dryRun' => 'maybe'])->dryRun);
        static::assertTrue(VariantImageOptions::fromRequestWithDefaults(['dryRun' => 'maybe'], [])->dryRun);
    }
}
