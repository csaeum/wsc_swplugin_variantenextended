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

namespace WSC\SWPlugin\VariantenExtended\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

class Migration1777334401AddVariantenListingCustomField extends MigrationStep
{
    private const SET_NAME   = 'custom_kategorien_wsc_zusatzfelder';
    private const FIELD_NAME = 'custom_kategorien_wsc_zusatzfelder_variantenlisting';

    public function getCreationTimestamp(): int
    {
        return 1777334401;
    }

    public function update(Connection $connection): void
    {
        $setId = $this->ensureCustomFieldSet($connection);
        $this->ensureCustomField($connection, $setId);
    }

    public function updateDestructive(Connection $connection): void
    {
        // Absichtlich leer – Felder und Feldgruppe werden beim Deinstallieren NICHT gelöscht
    }

    private function ensureCustomFieldSet(Connection $connection): string
    {
        $setId = $connection->fetchOne(
            'SELECT id FROM custom_field_set WHERE name = :name',
            ['name' => self::SET_NAME]
        );

        if ($setId) {
            return $setId;
        }

        $setId = Uuid::randomBytes();

        $connection->executeStatement(
            'INSERT INTO `custom_field_set` (`id`, `name`, `config`, `active`, `global`, `created_at`)
             VALUES (:id, :name, :config, 1, 0, NOW())',
            [
                'id'     => $setId,
                'name'   => self::SET_NAME,
                'config' => json_encode([
                    'label' => [
                        'de-DE' => 'WSC Kategorien Zusatzfelder',
                        'en-GB' => 'WSC Category Additional Fields',
                        'fr-FR' => 'WSC Champs supplémentaires de catégorie',
                    ],
                ]),
            ]
        );

        // Feldgruppe der Entität "category" zuweisen
        $connection->executeStatement(
            'INSERT INTO `custom_field_set_relation` (`id`, `set_id`, `entity_name`, `created_at`)
             VALUES (:id, :setId, :entity, NOW())',
            [
                'id'     => Uuid::randomBytes(),
                'setId'  => $setId,
                'entity' => 'category',
            ]
        );

        return $setId;
    }

    private function ensureCustomField(Connection $connection, string $setId): void
    {
        $exists = $connection->fetchOne(
            'SELECT id FROM custom_field WHERE name = :name',
            ['name' => self::FIELD_NAME]
        );

        if ($exists) {
            return;
        }

        $connection->executeStatement(
            'INSERT INTO `custom_field` (`id`, `name`, `type`, `config`, `active`, `set_id`, `created_at`)
             VALUES (:id, :name, :type, :config, 1, :setId, NOW())',
            [
                'id'     => Uuid::randomBytes(),
                'name'   => self::FIELD_NAME,
                'type'   => 'bool',
                'config' => json_encode([
                    'label' => [
                        'de-DE' => 'Variantenlisting aktivieren',
                        'en-GB' => 'Activate variant listing',
                        'fr-FR' => 'Activer le listing de variantes',
                    ],
                    'helpText' => [
                        'de-DE' => 'Zeigt in dieser Kategorie die Varianten statt der Hauptartikel im Listing an (WSC Varianten Extended)',
                        'en-GB' => 'Shows variant products instead of parent products in the listing for this category (WSC Varianten Extended)',
                        'fr-FR' => 'Affiche les variantes au lieu des produits principaux dans le listing de cette catégorie (WSC Varianten Extended)',
                    ],
                    'customFieldType'     => 'switch',
                    'customFieldPosition' => 1,
                ]),
                'setId'  => $setId,
            ]
        );
    }
}
