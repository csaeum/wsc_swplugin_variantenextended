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
use Shopware\Core\Content\Product\ProductEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\RangeFilter;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use WSC\SWPlugin\VariantenExtended\Service\ValueObject\VariantImageOptions;
use WSC\SWPlugin\VariantenExtended\Service\ValueObject\VariantImageResult;

/**
 * Weist Varianten die Bilder ihrer Eigenschaftswerte (PropertyGroupOption.media) als
 * Produktbilder zu – in Reihenfolge der Eigenschaften/Werte – und setzt das erste Bild
 * als Cover. Optional werden die Bilder des Vaterartikels angehängt.
 *
 * Verhalten: Die eigene Bildergalerie der Variante wird ersetzt (idempotent).
 * Guard: Schreibzugriff nur bei aktivem Toggle `variantImageActive`.
 */
class VariantImageService
{
    private const CONFIG_PREFIX = 'WSCSWPluginVariantenExtended.config.';

    /**
     * @param EntityRepository<EntityCollection<Entity>> $productRepository
     * @param EntityRepository<EntityCollection<Entity>> $productMediaRepository
     */
    public function __construct(
        private readonly EntityRepository $productRepository,
        private readonly EntityRepository $productMediaRepository,
        private readonly SystemConfigService $systemConfigService,
        private readonly LoggerInterface $logger,
        private readonly Connection $connection
    ) {
    }

    public function isActive(): bool
    {
        return (bool) $this->systemConfigService->get(self::CONFIG_PREFIX . 'variantImageActive');
    }

    /**
     * Weist den Varianten der angegebenen Vaterartikel die Eigenschaftsbilder zu.
     *
     * @param array<string> $productNumbers
     */
    public function assignImages(
        array $productNumbers,
        VariantImageOptions $options,
        Context $context
    ): VariantImageResult {
        $result = new VariantImageResult();
        $debug  = $this->isDebug();

        foreach ($productNumbers as $productNumber) {
            try {
                $parent = $this->loadParentProduct($productNumber, $context);

                if (!$parent) {
                    $result->addError($productNumber, "Product with number '{$productNumber}' not found.");
                    continue;
                }

                $variants = $this->loadVariants($parent->getId(), $context);

                if ($variants->count() === 0) {
                    $result->addWarning($productNumber, "No variants found for product '{$productNumber}'.");
                    continue;
                }

                $result->addProductProcessed($productNumber, $variants->count());

                $parentMediaIds = $options->includeParentImages ? $this->orderedMediaIds($parent) : [];

                foreach ($variants as $variant) {
                    $this->processVariant($variant, $parentMediaIds, $options, $context, $result, $debug);
                }
            } catch (\Exception $e) {
                $result->addError($productNumber, $e->getMessage());
                $this->logger->error('WSC VariantImage: Failed to process product', [
                    'product_number' => $productNumber,
                    'error'          => $e->getMessage(),
                    'trace'          => $e->getTraceAsString(),
                ]);
            }
        }

        return $result;
    }

    /**
     * Lädt den Vaterartikel inkl. seiner Medien.
     */
    public function loadParentProduct(string $productNumber, Context $context): ?ProductEntity
    {
        $criteria = new Criteria();
        $criteria->addFilter(new EqualsFilter('productNumber', $productNumber));
        $criteria->addFilter(new EqualsFilter('parentId', null));
        $criteria->addAssociation('media');

        $product = $this->productRepository->search($criteria, $context)->first();

        return $product instanceof ProductEntity ? $product : null;
    }

    /**
     * Lädt alle Varianten eines Vaterartikels inkl. Optionen und deren Eigenschaftsgruppe.
     */
    public function loadVariants(string $parentId, Context $context): EntityCollection
    {
        $criteria = new Criteria();
        $criteria->addFilter(new EqualsFilter('parentId', $parentId));
        $criteria->addAssociation('options.group');

        return $this->productRepository->search($criteria, $context)->getEntities();
    }

    /**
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
     * Verarbeitet eine einzelne Variante: ermittelt die Bild-Reihenfolge und ersetzt die Galerie.
     *
     * @param array<string> $parentMediaIds
     */
    private function processVariant(
        ProductEntity $variant,
        array $parentMediaIds,
        VariantImageOptions $options,
        Context $context,
        VariantImageResult $result,
        bool $debug
    ): void {
        $mediaIds = $this->collectOptionMediaIds($variant);

        // Optional die Bilder des Vaterartikels anhängen
        if ($options->includeParentImages) {
            $mediaIds = array_merge($mediaIds, $parentMediaIds);
        }

        // Doppelte Medien entfernen, Reihenfolge des ersten Vorkommens behalten
        $mediaIds = array_values(array_unique($mediaIds));

        if (empty($mediaIds)) {
            $result->addVariantSkipped();

            return;
        }

        if (!$options->dryRun && $this->isActive()) {
            // All or nothing: a failed write must not leave the variant without images
            $this->connection->transactional(function () use ($variant, $mediaIds, $context): void {
                $this->replaceGallery($variant->getId(), $mediaIds, $context);
            });
        }

        $result->addVariantWithImages($variant->getId(), $variant->getProductNumber(), \count($mediaIds));

        if ($debug) {
            $this->logger->debug('WSC VariantImage: Bilder zugewiesen', [
                'variant_id'     => $variant->getId(),
                'product_number' => $variant->getProductNumber(),
                'mediaIds'       => $mediaIds,
                'dryRun'         => $options->dryRun,
                'active'         => $this->isActive(),
            ]);
        }
    }

    /**
     * Sammelt die mediaIds der Eigenschaftswerte einer Variante in Reihenfolge
     * (Eigenschaftsgruppe-Position, dann Eigenschaftswert-Position).
     *
     * @return array<string>
     */
    private function collectOptionMediaIds(ProductEntity $variant): array
    {
        $options = $variant->getOptions();
        if ($options === null) {
            return [];
        }

        $optionList = array_values($options->getElements());

        usort($optionList, static function ($a, $b): int {
            $groupA = $a->getGroup() ? (int) $a->getGroup()->getPosition() : 0;
            $groupB = $b->getGroup() ? (int) $b->getGroup()->getPosition() : 0;

            if ($groupA !== $groupB) {
                return $groupA <=> $groupB;
            }

            return ((int) $a->getPosition()) <=> ((int) $b->getPosition());
        });

        $mediaIds = [];
        foreach ($optionList as $option) {
            if ($option->getMediaId() !== null) {
                $mediaIds[] = $option->getMediaId();
            }
        }

        return $mediaIds;
    }

    /**
     * Liefert die mediaIds eines Produkts (eigene Galerie) in Positions-Reihenfolge.
     *
     * @return array<string>
     */
    private function orderedMediaIds(ProductEntity $product): array
    {
        $media = $product->getMedia();
        if ($media === null) {
            return [];
        }

        $items = array_values($media->getElements());
        usort($items, static fn ($a, $b): int => ((int) $a->getPosition()) <=> ((int) $b->getPosition()));

        return array_values(array_filter(array_map(static fn ($m) => $m->getMediaId(), $items)));
    }

    /**
     * Ersetzt die eigene Bildergalerie der Variante durch die übergebenen Medien und setzt das
     * erste Bild als Cover.
     *
     * @param array<string> $mediaIds
     */
    private function replaceGallery(string $variantId, array $mediaIds, Context $context): void
    {
        // Bestehende eigene product_media der Variante entfernen
        $criteria = new Criteria();
        $criteria->addFilter(new EqualsFilter('productId', $variantId));
        $existingIds = $this->productMediaRepository->searchIds($criteria, $context)->getIds();

        if (!empty($existingIds)) {
            $deletePayload = array_map(static fn ($id) => ['id' => $id], $existingIds);
            $this->productMediaRepository->delete($deletePayload, $context);
        }

        // Neue product_media in Reihenfolge anlegen
        $mediaPayload   = [];
        $firstMediaRowId = null;
        $position        = 0;

        foreach ($mediaIds as $mediaId) {
            $rowId = Uuid::randomHex();
            $firstMediaRowId ??= $rowId;

            $mediaPayload[] = [
                'id'        => $rowId,
                'productId' => $variantId,
                'mediaId'   => $mediaId,
                'position'  => $position++,
            ];
        }

        $this->productMediaRepository->create($mediaPayload, $context);

        // Erstes Bild als Cover setzen
        $this->productRepository->update([
            ['id' => $variantId, 'coverId' => $firstMediaRowId],
        ], $context);
    }

    private function isDebug(): bool
    {
        return (bool) $this->systemConfigService->get(self::CONFIG_PREFIX . 'variantImageDebug');
    }
}
