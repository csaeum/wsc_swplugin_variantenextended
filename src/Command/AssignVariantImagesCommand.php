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
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use WSC\SWPlugin\VariantenExtended\Service\ValueObject\VariantImageOptions;
use WSC\SWPlugin\VariantenExtended\Service\ValueObject\VariantImageResult;
use WSC\SWPlugin\VariantenExtended\Service\VariantImageService;

#[AsCommand(
    name: 'wsc:assign-variant-images',
    description: 'Weist Varianten die Bilder ihrer Eigenschaftswerte zu (optional inkl. Vaterartikel-Bilder)'
)]
class AssignVariantImagesCommand extends Command
{
    public function __construct(
        private readonly VariantImageService $variantImageService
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
                'ALLE Produkte mit Varianten verarbeiten (erfordert Bestätigung)'
            )
            ->addOption(
                'dry-run',
                'd',
                InputOption::VALUE_NONE,
                'Zeigt nur an, was geändert würde, ohne tatsächlich zu schreiben'
            )
            ->addOption(
                'include-parent-images',
                null,
                InputOption::VALUE_NONE,
                'Nach den Eigenschaftsbildern auch die Bilder des Vaterartikels anhängen'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io      = new SymfonyStyle($input, $output);
        $context = new Context(new SystemSource());

        $io->title('Varianten-Bilder zuweisen');

        $productNumbersInput = $input->getOption('product-numbers');
        $allProducts         = (bool) $input->getOption('all-products');
        $dryRun              = (bool) $input->getOption('dry-run');

        if (!$productNumbersInput && !$allProducts) {
            $io->error('Entweder --product-numbers oder --all-products ist erforderlich.');
            return Command::FAILURE;
        }

        if ($productNumbersInput && $allProducts) {
            $io->error('--product-numbers und --all-products können nicht zusammen verwendet werden.');
            return Command::FAILURE;
        }

        if (!$this->variantImageService->isActive() && !$dryRun) {
            $io->warning([
                'Die Funktion "Varianten-Bilder" ist in der Plugin-Konfiguration deaktiviert (variantImageActive = false).',
                'Es werden KEINE Änderungen gespeichert. Aktiviere den Schalter oder nutze --dry-run für eine Vorschau.',
            ]);
        }

        if ($allProducts) {
            $productNumbers = $this->variantImageService->getAllParentProductNumbersWithVariants($context);

            if (empty($productNumbers)) {
                $io->warning('Keine Produkte mit Varianten gefunden.');
                return Command::SUCCESS;
            }

            $io->warning([
                'Du bist dabei, die Bilder ALLER Produkte mit Varianten neu zuzuweisen!',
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

        $options = VariantImageOptions::fromArray([
            'dry-run'               => $dryRun,
            'include-parent-images' => $input->getOption('include-parent-images'),
        ]);

        if ($dryRun) {
            $io->note('Dry-Run Modus aktiv – es werden keine Änderungen vorgenommen.');
        }

        $result = $this->variantImageService->assignImages($productNumbers, $options, $context);

        $this->displayResult($io, $result, $dryRun);

        return $result->hasErrors() ? Command::FAILURE : Command::SUCCESS;
    }

    private function displayResult(SymfonyStyle $io, VariantImageResult $result, bool $dryRun): void
    {
        if ($io->isVerbose() || $dryRun) {
            foreach ($result->getPreviewItems() as $item) {
                $io->text(sprintf('  %s: %d Bild(er)', $item['productNumber'], $item['mediaCount']));
            }
        }

        if ($result->hasWarnings()) {
            $io->warning('Warnungen:');
            foreach ($result->getWarnings() as $productNumber => $warning) {
                $io->text("  - {$productNumber}: {$warning}");
            }
        }

        if ($result->hasErrors()) {
            $io->error('Fehler:');
            foreach ($result->getErrors() as $productNumber => $error) {
                $io->text("  - {$productNumber}: {$error}");
            }
        }

        $messages = [
            sprintf('Verarbeitete Produkte: %d', $result->getProductCount()),
            sprintf('Verarbeitete Varianten: %d', $result->getVariantsProcessed()),
            sprintf('Varianten mit Bildern: %d', $result->getVariantsWithImages()),
            sprintf('Zugewiesene Bilder gesamt: %d', $result->getImagesAssigned()),
            sprintf('Übersprungen (kein Eigenschaftsbild): %d', $result->getSkippedNoImage()),
        ];

        if ($dryRun) {
            $messages[] = '(DRY RUN – keine Änderungen gespeichert)';
        }

        $io->success($messages);
    }
}
