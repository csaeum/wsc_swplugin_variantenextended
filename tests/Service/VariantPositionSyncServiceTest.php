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

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Test\Stub\SystemConfigService\StaticSystemConfigService;
use WSC\SWPlugin\VariantenExtended\Service\ValueObject\SyncOptions;
use WSC\SWPlugin\VariantenExtended\Service\VariantPositionSyncService;

class VariantPositionSyncServiceTest extends TestCase
{
    /**
     * @return iterable<string, array{bool, bool, int}>
     */
    public static function writeCases(): iterable
    {
        yield 'disabled, real run' => [false, false, 0];
        yield 'disabled, dry run' => [false, true, 0];
        yield 'enabled, dry run' => [true, true, 0];
        yield 'enabled, real run' => [true, false, 1];
    }

    #[DataProvider('writeCases')]
    public function testWritesOnlyWhenEnabledAndNotADryRun(bool $active, bool $dryRun, int $writes): void
    {
        $connection = $this->createMock(Connection::class);
        // Positions differ per language, only the default language may be read
        $connection->expects(static::once())->method('fetchAllAssociative')->with(
            static::stringContains('pgot.language_id = UNHEX(?)'),
            [Defaults::LANGUAGE_SYSTEM]
        )->willReturn([[
            'setting_id_binary' => Uuid::randomBytes(),
            'option_id_binary' => Uuid::randomBytes(),
            'current_position' => 9,
            'target_position' => 1,
        ]]);

        $repository = $this->createMock(EntityRepository::class);
        $repository->expects(static::exactly($writes))->method('update');

        $service = new VariantPositionSyncService(
            $repository,
            $connection,
            new StaticSystemConfigService(['WSCSWPluginVariantenExtended.config.syncVariantPositionsActive' => $active]),
            new NullLogger()
        );

        $result = $service->syncPositions(new SyncOptions(dryRun: $dryRun), Context::createDefaultContext());

        static::assertTrue($result->success);
        static::assertSame(1, $result->updatedCount);
    }
}
