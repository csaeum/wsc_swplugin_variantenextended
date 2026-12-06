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

use Psr\Log\LoggerInterface;
use Shopware\Core\Content\Product\ProductEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\RangeFilter;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use WSC\SWPlugin\VariantenExtended\Service\ValueObject\VariantUpdateOptions;
use WSC\SWPlugin\VariantenExtended\Service\ValueObject\VariantUpdateResult;

/**
 * Aktualisiert Variantennamen und Artikelnummern synchron anhand von Twig-Templates.
 *
 * Guard: Schreibzugriffe erfolgen nur bei aktivem Toggle `variantUpdaterActive`.
 * Debug: Bei `variantUpdaterDebug` werden Änderungen und Skips ins Shopware-Log geschrieben.
 */
class VariantUpdateService
{
    private const CONFIG_PREFIX = 'WSCSWPluginVariantenExtended.config.';

    /**
     * @param EntityRepository<EntityCollection<Entity>> $productRepository
     */
    public function __construct(
        private readonly EntityRepository $productRepository,
        private readonly LoggerInterface $logger,
        private readonly VariantUpdateTemplateRenderer $templateRenderer,
        private readonly SystemConfigService $systemConfigService
    ) {
    }

    /**
     * Prüft, ob die Funktion aktiv ist.
     */
    public function isActive(): bool
    {
        return (bool) $this->systemConfigService->get(self::CONFIG_PREFIX . 'variantUpdaterActive');
    }

    /**
     * Aktualisiert die Varianten der angegebenen Vaterartikelnummern.
     *
     * @param array<string> $productNumbers Vaterartikelnummern
     */
    public function updateVariants(
        array $productNumbers,
        VariantUpdateOptions $options,
        Context $context
    ): VariantUpdateResult {
        $result = new VariantUpdateResult();
        $debug  = $this->isDebug();

        foreach ($productNumbers as $productNumber) {
            try {
                $parentProduct = $this->loadParentProduct($productNumber, $context);

                if (!$parentProduct) {
                    $result->addError($productNumber, "Product with number '{$productNumber}' not found.");
                    continue;
                }

                $variants = $this->loadVariants($parentProduct->getId(), $context);

                if ($variants->count() === 0) {
                    $result->addWarning($productNumber, "No variants found for product '{$productNumber}'.");
                    continue;
                }

                $result->addProductProcessed($productNumber, $variants->count());

                foreach ($variants as $variant) {
                    $this->processVariant($variant, $parentProduct, $options, $context, $result, $debug);
                }
            } catch (\Exception $e) {
                $result->addError($productNumber, $e->getMessage());
                $this->logger->error('WSC VariantUpdater: Failed to process product', [
                    'product_number' => $productNumber,
                    'error'          => $e->getMessage(),
                    'trace'          => $e->getTraceAsString(),
                ]);
            }
        }

        return $result;
    }

    /**
     * Lädt den Vaterartikel anhand seiner Artikelnummer.
     */
    public function loadParentProduct(string $productNumber, Context $context): ?ProductEntity
    {
        $criteria = new Criteria();
        $criteria->addFilter(new EqualsFilter('productNumber', $productNumber));
        $criteria->addFilter(new EqualsFilter('parentId', null));

        $product = $this->productRepository->search($criteria, $context)->first();

        return $product instanceof ProductEntity ? $product : null;
    }

    /**
     * Lädt alle Varianten eines Vaterartikels inkl. Optionen und Eigenschaftsgruppe.
     */
    public function loadVariants(string $parentId, Context $context): EntityCollection
    {
        $criteria = new Criteria();
        $criteria->addFilter(new EqualsFilter('parentId', $parentId));
        $criteria->addAssociation('options.group');

        return $this->productRepository->search($criteria, $context)->getEntities();
    }

    /**
     * Löst Produkt-IDs in deren Artikelnummern auf (für die Admin-Auswahl).
     *
     * @param array<string> $ids
     *
     * @return array<string>
     */
    public function getProductNumbersByIds(array $ids, Context $context): array
    {
        if (empty($ids)) {
            return [];
        }

        $criteria = new Criteria($ids);
        $products = $this->productRepository->search($criteria, $context);

        $productNumbers = array_map(
            static fn ($p) => $p instanceof ProductEntity ? $p->getProductNumber() : null,
            $products->getElements()
        );

        return array_values(array_filter($productNumbers, static fn (?string $number) => $number !== null));
    }

    /**
     * Liefert alle Vaterartikelnummern mit Varianten (für den --all-products-Modus).
     *
     * @return array<string>
     */
    public function getAllParentProductNumbersWithVariants(Context $context): array
    {
        $criteria = new Criteria();
        $criteria->addFilter(new EqualsFilter('parentId', null));
        $criteria->addFilter(new RangeFilter('childCount', [RangeFilter::GT => 0]));

        $products = $this->productRepository->search($criteria, $context);

        $productNumbers = array_map(
            static fn ($p) => $p instanceof ProductEntity ? $p->getProductNumber() : null,
            $products->getElements()
        );

        return array_values(array_filter($productNumbers, static fn (?string $number) => $number !== null));
    }

    /**
     * Verarbeitet eine einzelne Variante: rendert Name/Nummer, prüft Duplikate und schreibt per DAL.
     */
    private function processVariant(
        ProductEntity $variant,
        ProductEntity $parent,
        VariantUpdateOptions $options,
        Context $context,
        VariantUpdateResult $result,
        bool $debug
    ): void {
        $updates = [];
        $changes = [];

        $variantOptions = $variant->getOptions() ? $variant->getOptions()->getElements() : [];

        // Update name via Twig template
        if (!$options->numberOnly) {
            $newName = $this->templateRenderer->renderProductName($parent, $variantOptions);
            if ($variant->getName() !== $newName) {
                $updates['name']    = $newName;
                $changes['name']    = ['old' => $variant->getName(), 'new' => $newName];
                $result->incrementNameChanges();
            }
        }

        // Update product number via Twig template
        if (!$options->nameOnly) {
            $newProductNumber = $this->templateRenderer->renderProductNumber($parent, $variantOptions);

            if ($newProductNumber !== $variant->getProductNumber()) {
                if ($this->productNumberExists($newProductNumber, $variant->getId(), $context)) {
                    $result->addWarning(
                        $parent->getProductNumber(),
                        "Product number '{$newProductNumber}' already exists! Skipping variant '{$variant->getId()}'."
                    );
                    $this->logger->warning('WSC VariantUpdater: Duplicate product number detected', [
                        'parent_product_number' => $parent->getProductNumber(),
                        'variant_id'            => $variant->getId(),
                        'duplicate_number'      => $newProductNumber,
                    ]);

                    return;
                }

                $updates['productNumber'] = $newProductNumber;
                $changes['number']        = ['old' => $variant->getProductNumber(), 'new' => $newProductNumber];
                $result->incrementNumberChanges();
            }
        }

        // Persist only when active, there are changes, and we are not in dry-run mode
        if (!empty($updates) && !$options->dryRun && $this->isActive()) {
            $updates['id'] = $variant->getId();
            $this->productRepository->update([$updates], $context);

            if ($debug) {
                $this->logger->debug('WSC VariantUpdater: Variant updated', [
                    'product_number' => $parent->getProductNumber(),
                    'variant_id'     => $variant->getId(),
                    'changes'        => $changes,
                ]);
            }
        } elseif (!empty($updates) && $debug) {
            $this->logger->debug('WSC VariantUpdater: Variant change detected (not written)', [
                'product_number' => $parent->getProductNumber(),
                'variant_id'     => $variant->getId(),
                'changes'        => $changes,
                'dryRun'         => $options->dryRun,
                'active'         => $this->isActive(),
            ]);
        }

        if (!empty($changes)) {
            $result->addVariantChange($variant->getId(), $changes);
        }
    }

    /**
     * Prüft, ob eine Artikelnummer bereits existiert (ausgenommen die aktuelle Variante).
     */
    private function productNumberExists(string $productNumber, string $excludeId, Context $context): bool
    {
        $criteria = new Criteria();
        $criteria->addFilter(new EqualsFilter('productNumber', $productNumber));
        $criteria->setLimit(1);

        $existingIds = $this->productRepository->searchIds($criteria, $context)->getIds();

        if (empty($existingIds)) {
            return false;
        }

        return !\in_array($excludeId, $existingIds, true);
    }

    /**
     * Liest den Debug-Schalter aus der Plugin-Konfiguration.
     */
    private function isDebug(): bool
    {
        return (bool) $this->systemConfigService->get(self::CONFIG_PREFIX . 'variantUpdaterDebug');
    }
}
