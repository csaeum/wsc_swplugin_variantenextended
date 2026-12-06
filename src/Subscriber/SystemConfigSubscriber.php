<?php

declare(strict_types=1);

namespace WSC\SWPlugin\VariantenExtended\Subscriber;

use Doctrine\DBAL\Connection;
use Shopware\Core\System\SystemConfig\Event\SystemConfigChangedEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use WSC\SWPlugin\VariantenExtended\ScheduledTask\SyncVariantPositionsTask;

class SystemConfigSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly Connection $connection
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            SystemConfigChangedEvent::class => 'onSystemConfigChanged',
        ];
    }

    public function onSystemConfigChanged(SystemConfigChangedEvent $event): void
    {
        match ($event->getKey()) {
            'WSCSWPluginVariantenExtended.config.scheduledTaskInterval' => $this->updateInterval((int) $event->getValue()),
            'WSCSWPluginVariantenExtended.config.scheduledTaskEnabled'  => $this->updateStatus((bool) $event->getValue()),
            default => null,
        };
    }

    private function updateInterval(int $newInterval): void
    {
        if ($newInterval <= 0) {
            $newInterval = SyncVariantPositionsTask::getDefaultInterval();
        }

        $this->connection->executeStatement(
            'UPDATE `scheduled_task`
             SET `run_interval` = :interval
             WHERE `scheduled_task_class` = :taskClass',
            [
                'interval'  => $newInterval,
                'taskClass' => SyncVariantPositionsTask::class,
            ]
        );
    }

    private function updateStatus(bool $enabled): void
    {
        $this->connection->executeStatement(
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
