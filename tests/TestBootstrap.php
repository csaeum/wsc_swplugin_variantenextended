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

/**
 * Unit-Tests ohne Datenbank und Kernel. Der Autoloader kommt aus dem Plugin-Verzeichnis (CI),
 * aus dem Shop (Plugin unter custom/plugins) oder aus der Variable SHOPWARE_AUTOLOAD.
 */
$candidates = array_filter([
    getenv('SHOPWARE_AUTOLOAD') ?: null,
    __DIR__ . '/../vendor/autoload.php',
    __DIR__ . '/../../../../vendor/autoload.php',
]);

foreach ($candidates as $autoload) {
    if (!is_file($autoload)) {
        continue;
    }

    $loader = require $autoload;
    $loader->addPsr4('WSC\\SWPlugin\\VariantenExtended\\', __DIR__ . '/../src/');
    $loader->addPsr4('WSC\\SWPlugin\\VariantenExtended\\Tests\\', __DIR__ . '/');

    return;
}

throw new RuntimeException('No vendor/autoload.php found, set SHOPWARE_AUTOLOAD.');
