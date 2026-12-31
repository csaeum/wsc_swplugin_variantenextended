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

namespace WSC\SWPlugin\VariantenExtended\Service;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use WSC\SWPlugin\VariantenExtended\Service\ValueObject\SyncOptions;
use WSC\SWPlugin\VariantenExtended\Service\ValueObject\SyncResult;

class VariantPositionSyncService
{
    /**
     * @param EntityRepository<EntityCollection<Entity>> $productConfiguratorSettingRepository
     */
    public function __construct(
        private readonly EntityRepository $productConfiguratorSettingRepository,
        private readonly Connection $connection,
        private readonly SystemConfigService $systemConfigService,
        private readonly LoggerInterface $logger
    ) {
    }

    public function isActive(): bool
    {
        return (bool) $this->systemConfigService->get('WSCSWPluginVariantenExtended.config.syncVariantPositionsActive');
    }

    public function syncPositions(SyncOptions $options, Context $context): SyncResult
    {
        $debug = (bool) $this->systemConfigService->get('WSCSWPluginVariantenExtended.config.syncVariantPositionsDebug');
        $startTime = microtime(true);

        // Guard: without activation every run is a preview
        $write = !$options->dryRun && $this->isActive();

        try {
            $results = $this->fetchConfiguratorSettings($options);

            $updatePayload = [];
            $previewItems  = [];
            $updateCount   = 0;
            $unchanged     = 0;
            $skipped       = 0;

            foreach ($results as $row) {
                $settingIdBinary = $row['setting_id_binary'];
                $optionIdBinary  = $row['option_id_binary'];
                $currentPosition = (int) $row['current_position'];
                $targetPosition  = $row['target_position'] !== null ? (int) $row['target_position'] : null;

                $settingIdHex = Uuid::fromBytesToHex($settingIdBinary);
                $optionIdHex  = Uuid::fromBytesToHex($optionIdBinary);

                if ($targetPosition === null) {
                    $skipped++;
                    continue;
                }

                if ($currentPosition === $targetPosition) {
                    $unchanged++;
                    continue;
                }

                $updatePayload[] = [
                    'id'       => $settingIdHex,
                    'position' => $targetPosition,
                ];

                if (count($previewItems) < 20) {
                    $previewItems[] = [
                        'settingId'       => $settingIdHex,
                        'optionId'        => $optionIdHex,
                        'currentPosition' => $currentPosition,
                        'targetPosition'  => $targetPosition,
                    ];
                }

                if ($debug) {
                    $this->logger->debug('WSC VariantPositionSync: Position wird aktualisiert', [
                        'settingId'       => $settingIdHex,
                        'optionId'        => $optionIdHex,
                        'currentPosition' => $currentPosition,
                        'targetPosition'  => $targetPosition,
                    ]);
                }

                if (count($updatePayload) >= $options->batchSize) {
                    if ($write) {
                        $this->productConfiguratorSettingRepository->update($updatePayload, $context);
                    }
                    $updateCount  += count($updatePayload);
                    $updatePayload = [];
                }
            }

            if (!empty($updatePayload)) {
                if ($write) {
                    $this->productConfiguratorSettingRepository->update($updatePayload, $context);
                }
                $updateCount += count($updatePayload);
            }

            $executionTime = microtime(true) - $startTime;

            if ($debug) {
                $this->logger->debug('WSC VariantPositionSync: Sync abgeschlossen', [
                    'updated'       => $updateCount,
                    'unchanged'     => $unchanged,
                    'skipped'       => $skipped,
                    'executionTime' => $executionTime,
                    'dryRun'        => $options->dryRun,
                ]);
            }

            return new SyncResult(
                unchangedCount: $unchanged,
                skippedCount: $skipped,
                updatedCount: $updateCount,
                previewItems: $previewItems,
                executionTime: $executionTime,
                success: true
            );
        } catch (\Exception $exception) {
            $executionTime = microtime(true) - $startTime;

            return new SyncResult(
                unchangedCount: 0,
                skippedCount: 0,
                updatedCount: 0,
                previewItems: [],
                executionTime: $executionTime,
                success: false,
                errorMessage: $exception->getMessage()
            );
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchConfiguratorSettings(SyncOptions $options): array
    {
        $sql = '
            SELECT
                pcs.id as setting_id_binary,
                pcs.property_group_option_id as option_id_binary,
                pcs.position as current_position,
                MAX(pgot.position) as target_position
            FROM product_configurator_setting pcs
            LEFT JOIN property_group_option_translation pgot
                ON pcs.property_group_option_id = pgot.property_group_option_id
                AND pgot.position IS NOT NULL
                AND pgot.language_id = UNHEX(?)
        ';

        // Positions can differ per language: the default language decides
        $params           = [Defaults::LANGUAGE_SYSTEM];
        $whereConditions  = [];

        if (!empty($options->productIds)) {
            $placeholders      = implode(', ', array_fill(0, count($options->productIds), 'UNHEX(?)'));
            $whereConditions[] = "pcs.product_id IN ($placeholders)";
            foreach ($options->productIds as $productId) {
                $params[] = $productId;
            }
        }

        if (!empty($whereConditions)) {
            $sql .= ' WHERE ' . implode(' AND ', $whereConditions);
        }

        $sql .= ' GROUP BY pcs.id, pcs.property_group_option_id, pcs.position';

        return $this->connection->fetchAllAssociative($sql, $params);
    }
}
