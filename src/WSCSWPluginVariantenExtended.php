<?php

declare(strict_types=1);

namespace WSC\SWPlugin\VariantenExtended;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Plugin;
use Shopware\Core\Framework\Plugin\Context\ActivateContext;
use Shopware\Core\Framework\Plugin\Context\InstallContext;
use Shopware\Core\Framework\Plugin\Context\UpdateContext;
use WSC\SWPlugin\VariantenExtended\ScheduledTask\SyncVariantPositionsTask;

class WSCSWPluginVariantenExtended extends Plugin
{
    public function install(InstallContext $installContext): void
    {
        parent::install($installContext);
    }

    public function update(UpdateContext $updateContext): void
    {
        parent::update($updateContext);
        $this->updateTaskInterval();
        $this->updateTaskStatus();
    }

    public function activate(ActivateContext $activateContext): void
    {
        parent::activate($activateContext);
    }

    private function updateTaskInterval(): void
    {
        $systemConfigService = $this->container->get('Shopware\Core\System\SystemConfig\SystemConfigService');
        $configuredInterval  = (int) $systemConfigService->get('WSCSWPluginVariantenExtended.config.scheduledTaskInterval');

        if ($configuredInterval <= 0) {
            $configuredInterval = SyncVariantPositionsTask::getDefaultInterval();
        }

        /** @var Connection $connection */
        $connection = $this->container->get(Connection::class);

        $connection->executeStatement(
            'UPDATE `scheduled_task`
             SET `run_interval` = :interval
             WHERE `scheduled_task_class` = :taskClass',
            [
                'interval'  => $configuredInterval,
                'taskClass' => SyncVariantPositionsTask::class,
            ]
        );
    }

    private function updateTaskStatus(): void
    {
        $systemConfigService = $this->container->get('Shopware\Core\System\SystemConfig\SystemConfigService');
        $enabled             = (bool) $systemConfigService->get('WSCSWPluginVariantenExtended.config.scheduledTaskEnabled');

        /** @var Connection $connection */
        $connection = $this->container->get(Connection::class);

        $connection->executeStatement(
            'UPDATE `scheduled_task`
             SET `status` = :status
             WHERE `scheduled_task_class` = :taskClass',
            [
                'status'    => $enabled ? 'scheduled' : 'inactive',
                'taskClass' => SyncVariantPositionsTask::class,
            ]
        );
    }
}
