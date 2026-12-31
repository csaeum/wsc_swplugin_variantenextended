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

namespace WSC\SWPlugin\VariantenExtended\Command;

use Shopware\Core\Framework\Api\Context\SystemSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use WSC\SWPlugin\VariantenExtended\Service\ValueObject\VariantUpdateOptions;
use WSC\SWPlugin\VariantenExtended\Service\ValueObject\VariantUpdateResult;
use WSC\SWPlugin\VariantenExtended\Service\VariantUpdateService;

#[AsCommand(
    name: 'wsc:update-variant-names',
    description: 'Aktualisiert Variantennamen und Artikelnummern anhand von Vaterartikel und Optionen (synchron)'
)]
class UpdateVariantNamesCommand extends Command
{
    public function __construct(
        private readonly VariantUpdateService $variantUpdateService,
        private readonly SystemConfigService $systemConfigService
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption(
                'product-numbers',
                null,
                InputOption::VALUE_REQUIRED,
                'Kommaseparierte Liste von Vaterartikelnummern'
            )
            ->addOption(
                'all-products',
                null,
                InputOption::VALUE_NONE,
                'ALLE Produkte mit Varianten aktualisieren (erfordert Bestätigung)'
            )
            ->addOption(
                'dry-run',
                'd',
                InputOption::VALUE_NONE,
                'Zeigt nur an, was geändert werden würde, ohne tatsächlich zu ändern'
            )
            ->addOption(
                'name-only',
                null,
                InputOption::VALUE_NONE,
                'Nur den Variantennamen aktualisieren'
            )
            ->addOption(
                'number-only',
                null,
                InputOption::VALUE_NONE,
                'Nur die Artikelnummer aktualisieren'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io      = new SymfonyStyle($input, $output);
        $context = new Context(new SystemSource());

        $io->title('Varianten-Updater (Namen & Nummern)');

        $productNumbersInput = $input->getOption('product-numbers');
        $allProducts         = (bool) $input->getOption('all-products');
        $dryRun              = (bool) $input->getOption('dry-run');

        // Input validation: either --product-numbers or --all-products
        if (!$productNumbersInput && !$allProducts) {
            $io->error('Entweder --product-numbers oder --all-products ist erforderlich.');
            return Command::FAILURE;
        }

        if ($productNumbersInput && $allProducts) {
            $io->error('--product-numbers und --all-products können nicht zusammen verwendet werden.');
            return Command::FAILURE;
        }

        // Guard hint: without active toggle nothing is persisted
        $active = $this->variantUpdateService->isActive();
        if (!$active && !$dryRun) {
            $io->warning([
                'Die Funktion "Varianten-Updater" ist in der Plugin-Konfiguration deaktiviert (variantUpdaterActive = false).',
                'Es werden KEINE Änderungen gespeichert. Aktiviere den Schalter oder nutze --dry-run für eine Vorschau.',
            ]);
        }

        // Determine product numbers
        if ($allProducts) {
            $productNumbers = $this->variantUpdateService->getAllParentProductNumbersWithVariants($context);

            if (empty($productNumbers)) {
                $io->warning('Keine Produkte mit Varianten gefunden.');
                return Command::SUCCESS;
            }

            $io->warning([
                'Du bist dabei, ALLE Produkte mit Varianten zu aktualisieren!',
                sprintf('Gefunden: %d Produkte', \count($productNumbers)),
            ]);

            if (!$io->confirm('Möchtest du fortfahren?', false)) {
                $io->info('Abgebrochen.');
                return Command::SUCCESS;
            }
        } else {
            $productNumbers = array_filter(array_map('trim', explode(',', (string) $productNumbersInput)));

            if (empty($productNumbers)) {
                $io->error('Keine gültigen Artikelnummern angegeben.');
                return Command::FAILURE;
            }
        }

        // A flag on the command line replaces both configured defaults
        $request = ['dry-run' => $dryRun];
        if ($input->getOption('name-only') || $input->getOption('number-only')) {
            $request['name-only']   = $input->getOption('name-only');
            $request['number-only'] = $input->getOption('number-only');
        }

        $options = VariantUpdateOptions::fromRequestWithDefaults($request, $this->systemConfigService);

        if ($dryRun) {
            $io->note('Dry-Run Modus aktiv – es werden keine Änderungen vorgenommen.');
        }

        $result = $this->variantUpdateService->updateVariants($productNumbers, $options, $context);

        $this->displayChanges($io, $result);
        $this->displayWarningsAndErrors($io, $result);
        $this->displaySummary($io, $result, $options);

        return $result->hasErrors() ? Command::FAILURE : Command::SUCCESS;
    }

    /**
     * Gibt die geplanten/erfolgten Änderungen je Variante aus.
     */
    private function displayChanges(SymfonyStyle $io, VariantUpdateResult $result): void
    {
        if (!$result->hasChanges()) {
            return;
        }

        $io->section('Änderungen');
        foreach ($result->getVariantChanges() as $changes) {
            foreach ($changes['names'] ?? [] as $code => $name) {
                $io->text(sprintf("  Name (%s): '%s' -> '%s'", $code, $name['old'] ?? '', $name['new']));
            }
            if (isset($changes['number'])) {
                $io->text(sprintf("  Nummer: '%s' -> '%s'", $changes['number']['old'], $changes['number']['new']));
            }
            $io->newLine();
        }
    }

    /**
     * Gibt Warnungen und Fehler aus.
     */
    private function displayWarningsAndErrors(SymfonyStyle $io, VariantUpdateResult $result): void
    {
        if ($result->hasWarnings()) {
            $io->warning('Warnungen während der Verarbeitung:');
            foreach ($result->getWarnings() as $productNumber => $warning) {
                $io->text("  - {$productNumber}: {$warning}");
            }
        }

        if ($result->hasErrors()) {
            $io->error('Fehler während der Verarbeitung:');
            foreach ($result->getErrors() as $productNumber => $error) {
                $io->text("  - {$productNumber}: {$error}");
            }
        }
    }

    /**
     * Gibt die Zusammenfassung aus.
     */
    private function displaySummary(SymfonyStyle $io, VariantUpdateResult $result, VariantUpdateOptions $options): void
    {
        $messages = [
            sprintf('Verarbeitete Produkte: %d', $result->getProductCount()),
            sprintf('Geprüfte Varianten: %d', $result->getTotalVariants()),
            sprintf('Varianten mit Änderungen: %d', $result->getVariantsUpdated()),
        ];

        if (!$options->numberOnly) {
            $messages[] = sprintf('Namen geändert: %d', $result->getNameChanges());
        }

        if (!$options->nameOnly) {
            $messages[] = sprintf('Nummern geändert: %d', $result->getNumberChanges());
        }

        if ($options->dryRun) {
            $messages[] = '(DRY RUN – keine Änderungen gespeichert)';
        }

        $io->success($messages);
    }
}
