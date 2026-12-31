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
use Shopware\Core\Content\Product\ProductCollection;
use Shopware\Core\Content\Product\ProductEntity;
use Shopware\Core\Content\Property\Aggregate\PropertyGroupOption\PropertyGroupOptionEntity;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\RangeFilter;
use Shopware\Core\System\Language\LanguageCollection;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use WSC\SWPlugin\VariantenExtended\Service\ValueObject\VariantUpdateOptions;
use WSC\SWPlugin\VariantenExtended\Service\ValueObject\VariantUpdateResult;

/**
 * Aktualisiert Variantennamen und Artikelnummern synchron anhand von Twig-Templates.
 *
 * Sprachen: Namen werden für die Standardsprache und jede Sprache erzeugt, in der der
 * Vaterartikel einen eigenen Namen hat. Artikelnummern entstehen nur aus der Standardsprache.
 *
 * Guard: Schreibzugriffe erfolgen nur bei aktivem Toggle `variantUpdaterActive`.
 * Debug: Bei `variantUpdaterDebug` werden Änderungen und Skips ins Shopware-Log geschrieben.
 */
class VariantUpdateService
{
    private const CONFIG_PREFIX = 'WSCSWPluginVariantenExtended.config.';

    /**
     * @param EntityRepository<ProductCollection>  $productRepository
     * @param EntityRepository<LanguageCollection> $languageRepository
     */
    public function __construct(
        private readonly EntityRepository $productRepository,
        private readonly LoggerInterface $logger,
        private readonly VariantUpdateTemplateRenderer $templateRenderer,
        private readonly SystemConfigService $systemConfigService,
        private readonly EntityRepository $languageRepository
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
        // Loading and rendering happens in the default language, whatever the admin user has selected
        $defaultContext = $this->withLanguages($context, [Defaults::LANGUAGE_SYSTEM]);

        foreach ($productNumbers as $productNumber) {
            try {
                $parentProduct = $this->loadParentProduct($productNumber, $defaultContext);

                if (!$parentProduct) {
                    $result->addError($productNumber, "Product with number '{$productNumber}' not found.");
                    continue;
                }

                $variants = $this->loadVariants($parentProduct->getId(), $defaultContext);

                if ($variants->count() === 0) {
                    $result->addWarning($productNumber, "No variants found for product '{$productNumber}'.");
                    continue;
                }

                $result->addProductProcessed($productNumber, $variants->count());

                $languages = $options->numberOnly ? [] : $this->loadNameLanguages($parentProduct, $context);

                foreach ($variants as $variant) {
                    $this->processVariant($variant, $parentProduct, $languages, $options, $context, $result, $debug);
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
        $criteria->addAssociation('translations');

        $product = $this->productRepository->search($criteria, $context)->getEntities()->first();

        return $product instanceof ProductEntity ? $product : null;
    }

    /**
     * Lädt alle Varianten eines Vaterartikels inkl. Optionen und Eigenschaftsgruppe.
     */
    public function loadVariants(string $parentId, Context $context): ProductCollection
    {
        $criteria = new Criteria();
        $criteria->addFilter(new EqualsFilter('parentId', $parentId));
        $criteria->addAssociation('options.group');
        $criteria->addAssociation('translations');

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

        return array_values(array_map(
            static fn (ProductEntity $product) => $product->getProductNumber(),
            $products->getEntities()->getElements()
        ));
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

        return array_values(array_map(
            static fn (ProductEntity $product) => $product->getProductNumber(),
            $products->getEntities()->getElements()
        ));
    }

    /**
     * Die Sprachen, für die Namen erzeugt werden: die Standardsprache und jede, in der der
     * Vaterartikel einen eigenen Namen hat. Geladen wird mit der Sprachkette der Sprache, fehlende
     * Übersetzungen fallen also auf die übergeordnete und dann auf die Standardsprache zurück.
     *
     * @return array<string, array{code: string, parent: ProductEntity, variants: ProductCollection}>
     */
    private function loadNameLanguages(ProductEntity $parent, Context $context): array
    {
        $languageIds = [Defaults::LANGUAGE_SYSTEM];
        foreach ($parent->getTranslations() ?? [] as $translation) {
            if ($translation->getName() !== null) {
                $languageIds[] = $translation->getLanguageId();
            }
        }

        $criteria = new Criteria(array_values(array_unique($languageIds)));
        $criteria->addAssociation('locale');

        $entities  = $this->languageRepository->search($criteria, $context)->getEntities();
        $languages = [];
        foreach ($entities as $language) {
            $chain = array_values(array_unique(array_filter([
                $language->getId(),
                $language->getParentId(),
                Defaults::LANGUAGE_SYSTEM,
            ])));
            $languageContext = $this->withLanguages($context, $chain);
            $translatedParent = $this->loadParentProduct((string) $parent->getProductNumber(), $languageContext);

            if (!$translatedParent) {
                continue;
            }

            $languages[$language->getId()] = [
                'code'     => $language->getLocale()?->getCode() ?? $language->getName(),
                'parent'   => $translatedParent,
                'variants' => $this->loadVariants($parent->getId(), $languageContext),
            ];
        }

        return $languages;
    }

    /**
     * Kontext mit anderer Sprachkette, Quelle und Rechte bleiben erhalten.
     *
     * @param non-empty-list<string> $languageIdChain
     */
    private function withLanguages(Context $context, array $languageIdChain): Context
    {
        $clone = clone $context;
        $clone->assign(['languageIdChain' => $languageIdChain, 'considerInheritance' => false]);

        return $clone;
    }

    /**
     * Setzt die für die Sprache gültigen Namen, damit Templates mit `.name` auch bei fehlender
     * Übersetzung den Rückfallwert erhalten.
     *
     * @param array<PropertyGroupOptionEntity> $options
     */
    private function applyTranslatedNames(ProductEntity $parent, array $options): void
    {
        $parent->setName($parent->getTranslation('name') ?? $parent->getName());

        foreach ($options as $option) {
            $option->setName($option->getTranslation('name') ?? $option->getName());

            $group = $option->getGroup();
            if ($group) {
                $group->setName($group->getTranslation('name') ?? $group->getName());
            }
        }
    }

    /**
     * Verarbeitet eine einzelne Variante: rendert Name/Nummer, prüft Duplikate und schreibt per DAL.
     *
     * @param array<string, array{code: string, parent: ProductEntity, variants: ProductCollection}> $languages
     */
    private function processVariant(
        ProductEntity $variant,
        ProductEntity $parent,
        array $languages,
        VariantUpdateOptions $options,
        Context $context,
        VariantUpdateResult $result,
        bool $debug
    ): void {
        $updates = [];
        $changes = [];

        $variantOptions = $variant->getOptions() ? $variant->getOptions()->getElements() : [];
        $this->applyTranslatedNames($parent, $variantOptions);

        // Update the names per language via Twig template
        foreach ($languages as $languageId => $language) {
            $translatedVariant = $language['variants']->get($variant->getId());
            if (!$translatedVariant) {
                continue;
            }

            // Same option order in every language
            $translatedOptions = [];
            foreach (array_keys($variantOptions) as $optionId) {
                $option = $translatedVariant->getOptions()?->get($optionId);
                if ($option) {
                    $translatedOptions[$optionId] = $option;
                }
            }
            $this->applyTranslatedNames($language['parent'], $translatedOptions);

            $oldName = $variant->getTranslations()?->filterByLanguageId($languageId)->first()?->getName();
            $newName = $this->templateRenderer->renderProductName($language['parent'], $translatedOptions);

            if ($oldName !== $newName) {
                $updates['translations'][$languageId] = ['name' => $newName];
                $changes['names'][$language['code']]  = ['old' => $oldName, 'new' => $newName];
            }
        }

        // Update product number via Twig template, always built from the default language
        if (!$options->nameOnly) {
            $newProductNumber = $this->templateRenderer->renderProductNumber($parent, $variantOptions);

            if ($newProductNumber !== $variant->getProductNumber()) {
                if ($this->productNumberExists($newProductNumber, $variant->getId(), $context)) {
                    $result->addWarning(
                        (string) $parent->getProductNumber(),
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

        // Counted only now: a variant skipped because of a duplicate number is not changed at all
        foreach ($changes['names'] ?? [] as $ignored) {
            $result->incrementNameChanges();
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
