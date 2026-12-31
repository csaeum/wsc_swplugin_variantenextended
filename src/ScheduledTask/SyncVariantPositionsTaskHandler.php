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

namespace WSC\SWPlugin\VariantenExtended\ScheduledTask;

use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Api\Context\SystemSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTaskCollection;
use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTaskHandler;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use WSC\SWPlugin\VariantenExtended\Service\ValueObject\SyncOptions;
use WSC\SWPlugin\VariantenExtended\Service\VariantPositionSyncService;

#[AsMessageHandler(handles: SyncVariantPositionsTask::class)]
class SyncVariantPositionsTaskHandler extends ScheduledTaskHandler
{
    private LoggerInterface $logger;

    /**
     * @param EntityRepository<ScheduledTaskCollection> $scheduledTaskRepository
     */
    public function __construct(
        EntityRepository $scheduledTaskRepository,
        LoggerInterface $logger,
        private readonly VariantPositionSyncService $syncService,
        private readonly SystemConfigService $configService
    ) {
        parent::__construct($scheduledTaskRepository, $logger);
        $this->logger = $logger;
    }

    public function run(): void
    {
        if (!(bool) $this->configService->get('WSCSWPluginVariantenExtended.config.scheduledTaskEnabled')) {
            return;
        }

        if (!$this->syncService->isActive()) {
            $this->logger->info('WSC VariantPositionSync: Funktion deaktiviert (syncVariantPositionsActive), kein Sync');

            return;
        }

        $batchSize = (int) ($this->configService->get('WSCSWPluginVariantenExtended.config.batchSize') ?? 500);

        $options = new SyncOptions(
            dryRun: false,
            batchSize: $batchSize
        );

        try {
            $result = $this->syncService->syncPositions($options, new Context(new SystemSource()));

            if ($result->success) {
                $this->logger->info('WSC VariantPositionSync: Geplante Synchronisation erfolgreich abgeschlossen', [
                    'updated'       => $result->updatedCount,
                    'unchanged'     => $result->unchangedCount,
                    'skipped'       => $result->skippedCount,
                    'executionTime' => $result->executionTime,
                ]);
            } else {
                $this->logger->error('WSC VariantPositionSync: Geplante Synchronisation fehlgeschlagen', [
                    'error' => $result->errorMessage,
                ]);
            }
        } catch (\Exception $exception) {
            $this->logger->error('WSC VariantPositionSync: Ausnahme bei der geplanten Synchronisation', [
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString(),
            ]);
        }
    }
}
