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

namespace WSC\SWPlugin\VariantenExtended;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Plugin;
use Shopware\Core\Framework\Plugin\Context\ActivateContext;
use Shopware\Core\Framework\Plugin\Context\InstallContext;
use Shopware\Core\Framework\Plugin\Context\UpdateContext;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\DependencyInjection\ContainerInterface;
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
        $systemConfigService = $this->getSystemConfigService();
        $configuredInterval  = (int) $systemConfigService->get('WSCSWPluginVariantenExtended.config.scheduledTaskInterval');

        if ($configuredInterval <= 0) {
            $configuredInterval = SyncVariantPositionsTask::getDefaultInterval();
        }

        $connection = $this->getConnection();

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
        $systemConfigService = $this->getSystemConfigService();
        $enabled             = (bool) $systemConfigService->get('WSCSWPluginVariantenExtended.config.scheduledTaskEnabled');

        $connection = $this->getConnection();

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

    private function requireContainer(): ContainerInterface
    {
        if ($this->container === null) {
            throw new \RuntimeException('The service container is not available.');
        }

        return $this->container;
    }

    private function getConnection(): Connection
    {
        $connection = $this->requireContainer()->get(Connection::class);
        if (!$connection instanceof Connection) {
            throw new \RuntimeException('The database connection is not available.');
        }

        return $connection;
    }

    private function getSystemConfigService(): SystemConfigService
    {
        $service = $this->requireContainer()->get(SystemConfigService::class);
        if (!$service instanceof SystemConfigService) {
            throw new \RuntimeException('The system config service is not available.');
        }

        return $service;
    }
}
