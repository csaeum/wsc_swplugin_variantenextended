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

namespace WSC\SWPlugin\VariantenExtended\Tests\Command;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Test\Stub\SystemConfigService\StaticSystemConfigService;
use Symfony\Component\Console\Tester\CommandTester;
use WSC\SWPlugin\VariantenExtended\Command\UpdateVariantNamesCommand;
use WSC\SWPlugin\VariantenExtended\Service\ValueObject\VariantUpdateOptions;
use WSC\SWPlugin\VariantenExtended\Service\ValueObject\VariantUpdateResult;
use WSC\SWPlugin\VariantenExtended\Service\VariantUpdateService;

class UpdateVariantNamesCommandTest extends TestCase
{
    /**
     * @return iterable<string, array{array<string, bool>, bool, bool}>
     */
    public static function flags(): iterable
    {
        yield 'configured default applies' => [[], true, false];
        yield 'a flag replaces the configured default' => [['--number-only' => true], false, true];
    }

    /**
     * @param array<string, bool> $flags
     */
    #[DataProvider('flags')]
    public function testNameAndNumberOptions(array $flags, bool $nameOnly, bool $numberOnly): void
    {
        $received = null;
        $service = $this->createMock(VariantUpdateService::class);
        $service->method('isActive')->willReturn(true);
        $service->method('updateVariants')->willReturnCallback(
            function (array $numbers, VariantUpdateOptions $options) use (&$received): VariantUpdateResult {
                $received = $options;

                return new VariantUpdateResult();
            }
        );

        $command = new UpdateVariantNamesCommand(
            $service,
            new StaticSystemConfigService(['WSCSWPluginVariantenExtended.config.variantUpdaterNameOnly' => true])
        );
        (new CommandTester($command))->execute(['--product-numbers' => 'SW-1', '--dry-run' => true] + $flags);

        static::assertInstanceOf(VariantUpdateOptions::class, $received);
        static::assertTrue($received->dryRun);
        static::assertSame($nameOnly, $received->nameOnly);
        static::assertSame($numberOnly, $received->numberOnly);
    }
}
