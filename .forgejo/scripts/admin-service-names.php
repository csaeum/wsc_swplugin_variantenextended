<?php

/*
 * This file is part of wsc_swplugin_variantenextended.
 *
 * (c) Christian Säum <Christian.Saeum@Web-SEO-Consulting.eu> - Web-SEO-Consulting.eu
 *
 * This source file is subject to the GNU Affero General Public License v3
 * that is bundled with this source code in the file LICENSE.
 */

declare(strict_types=1);

/**
 * Prüft, dass jeder im Admin registrierte Service mit "wsc" beginnt. Ein gleichnamiger
 * Service würde den Core-Service ersetzen (z. B. "syncService": Speichern geht verloren).
 *
 * Aufruf: php admin-service-names.php <verzeichnis>
 */
$root = $argv[1] ?? 'src/Resources/app/administration/src';

if (!is_dir($root)) {
    fwrite(STDERR, sprintf("Directory not found: %s\n", $root));
    exit(1);
}

$violations = [];
$checked = 0;
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

foreach ($files as $file) {
    if (!in_array($file->getExtension(), ['js', 'ts'], true)) {
        continue;
    }

    $code = (string) file_get_contents($file->getPathname());

    // Covers Application.addServiceProvider(...) and Shopware.Service().register(...)
    preg_match_all('/(?:addServiceProvider|Service\(\)\s*\.register)\s*\(\s*([\'"`])(.*?)\1/', $code, $matches);

    foreach ($matches[2] as $name) {
        ++$checked;

        if (!str_starts_with($name, 'wsc')) {
            $violations[] = sprintf('%s: "%s"', $file->getPathname(), $name);
        }
    }
}

if ($violations !== []) {
    fwrite(STDERR, "Admin services without the \"wsc\" prefix:\n" . implode("\n", $violations) . "\n");
    exit(1);
}

printf("Admin service names OK: %d checked.\n", $checked);
