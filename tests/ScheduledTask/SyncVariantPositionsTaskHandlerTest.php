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

namespace WSC\SWPlugin\VariantenExtended\Tests\ScheduledTask;

use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Test\Stub\SystemConfigService\StaticSystemConfigService;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use WSC\SWPlugin\VariantenExtended\ScheduledTask\SyncVariantPositionsTask;
use WSC\SWPlugin\VariantenExtended\ScheduledTask\SyncVariantPositionsTaskHandler;
use WSC\SWPlugin\VariantenExtended\Service\VariantPositionSyncService;

class SyncVariantPositionsTaskHandlerTest extends TestCase
{
    public function testHandlesOnlyItsOwnTask(): void
    {
        $attributes = (new \ReflectionClass(SyncVariantPositionsTaskHandler::class))->getAttributes(AsMessageHandler::class);

        static::assertCount(1, $attributes);
        static::assertSame(SyncVariantPositionsTask::class, $attributes[0]->getArguments()['handles'] ?? null);
    }

    public function testDoesNotSyncWhileTheFeatureIsDisabled(): void
    {
        $service = $this->createMock(VariantPositionSyncService::class);
        $service->method('isActive')->willReturn(false);
        $service->expects(static::never())->method('syncPositions');

        $handler = new SyncVariantPositionsTaskHandler(
            $this->createMock(EntityRepository::class),
            new NullLogger(),
            $service,
            new StaticSystemConfigService(['WSCSWPluginVariantenExtended.config.scheduledTaskEnabled' => true])
        );

        $handler->run();
    }
}
