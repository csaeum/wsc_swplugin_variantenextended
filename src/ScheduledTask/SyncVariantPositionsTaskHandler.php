<?php

declare(strict_types=1);

namespace WSC\SWPlugin\VariantenExtended\ScheduledTask;

use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTaskHandler;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use WSC\SWPlugin\VariantenExtended\Service\ValueObject\SyncOptions;
use WSC\SWPlugin\VariantenExtended\Service\VariantPositionSyncService;

#[AsMessageHandler]
class SyncVariantPositionsTaskHandler extends ScheduledTaskHandler
{
    private LoggerInterface $logger;

    public function __construct(
        EntityRepository $scheduledTaskRepository,
        LoggerInterface $logger,
        private readonly VariantPositionSyncService $syncService,
        private readonly SystemConfigService $configService
    ) {
        parent::__construct($scheduledTaskRepository, $logger);
        $this->logger = $logger;
    }

    public static function getHandledMessages(): iterable
    {
        return [SyncVariantPositionsTask::class];
    }

    public function run(): void
    {
        if (!(bool) $this->configService->get('WSCSWPluginVariantenExtended.config.scheduledTaskEnabled')) {
            return;
        }

        $batchSize = (int) ($this->configService->get('WSCSWPluginVariantenExtended.config.batchSize') ?? 500);

        $options = new SyncOptions(
            dryRun: false,
            batchSize: $batchSize
        );

        try {
            $result = $this->syncService->syncPositions($options, Context::createDefaultContext());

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
