<?php

declare(strict_types=1);

namespace WSC\SWPlugin\VariantenExtended\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;
use WSC\SWPlugin\VariantenExtended\ScheduledTask\SyncVariantPositionsTask;

class Migration1777334400SetSyncTaskInactive extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1777334400;
    }

    public function update(Connection $connection): void
    {
        // Setzt den Task beim Plugin-Update auf inaktiv, wenn er noch auf scheduled steht.
        // Beim Erstinstall greift diese Migration ggf. ins Leere (Task noch nicht registriert),
        // der Handler-Guard in SyncVariantPositionsTaskHandler verhindert jedoch jede ungewollte Ausführung.
        $connection->executeStatement(
            'UPDATE `scheduled_task`
             SET `status` = :newStatus
             WHERE `scheduled_task_class` = :taskClass
               AND `status` = :currentStatus',
            [
                'newStatus'     => 'inactive',
                'taskClass'     => SyncVariantPositionsTask::class,
                'currentStatus' => 'scheduled',
            ]
        );
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
