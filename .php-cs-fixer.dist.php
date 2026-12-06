<?php declare(strict_types=1);

/**
 * PHP-CS-Fixer Konfiguration (PSR-12).
 * Prüft ausschließlich den Plugin-Quellcode unter src/.
 */
$finder = PhpCsFixer\Finder::create()
    ->in(__DIR__ . '/src');

return (new PhpCsFixer\Config())
    ->setRiskyAllowed(false)
    ->setRules([
        '@PSR12' => true,
    ])
    ->setFinder($finder);
