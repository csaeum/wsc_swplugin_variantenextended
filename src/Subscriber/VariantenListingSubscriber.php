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

namespace WSC\SWPlugin\VariantenExtended\Subscriber;

use Psr\Log\LoggerInterface;
use Shopware\Core\Content\Category\CategoryEntity;
use Shopware\Core\Content\Product\Events\ProductListingResultEvent;
use Shopware\Core\Content\Product\ProductCollection;
use Shopware\Core\Content\Product\SalesChannel\SalesChannelProductCollection;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\System\SalesChannel\Entity\SalesChannelRepository;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

class VariantenListingSubscriber implements EventSubscriberInterface
{
    /**
     * @param EntityRepository<EntityCollection<Entity>> $productRepository
     * @param EntityRepository<EntityCollection<Entity>> $categoryRepository
     * @param SalesChannelRepository<EntityCollection<Entity>> $salesChannelProductRepository
     */
    public function __construct(
        private readonly EntityRepository $productRepository,
        private readonly EntityRepository $categoryRepository,
        private readonly SalesChannelRepository $salesChannelProductRepository,
        private readonly SystemConfigService $systemConfigService,
        private readonly LoggerInterface $logger
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            ProductListingResultEvent::class => 'onProductListingResult',
        ];
    }

    public function onProductListingResult(ProductListingResultEvent $event): void
    {
        $debug = (bool) $this->systemConfigService->get('WSCSWPluginVariantenExtended.config.variantenExtendedDebug');

        // Feature 2: Variantenlisting – ersetzt Hauptartikel durch Varianten in markierten Kategorien
        if ($this->isCategoryVariantenListing($event)) {
            $this->replaceWithVariants($event, $debug);
            return;
        }

        // Feature 1: product.children in Hauptartikel laden
        if (!(bool) $this->systemConfigService->get('WSCSWPluginVariantenExtended.config.variantenExtendedActive')) {
            return;
        }

        $context = $event->getContext();

        foreach ($event->getResult()->getEntities() as $product) {
            // Shopware liefert im Listing manchmal bereits die Hauptvariante (hat eine parentId).
            // In diesem Fall die echte Parent-ID verwenden, sonst die eigene ID.
            $parentId = $product->getParentId() ?? $product->getId();

            $criteria = new Criteria();
            $criteria->addFilter(new EqualsFilter('parentId', $parentId));

            $children = new ProductCollection(
                $this->productRepository->search($criteria, $context)->getEntities()->getElements()
            );
            $product->setChildren($children);

            if ($debug) {
                $skus = array_map(
                    static fn ($child) => $child->getProductNumber(),
                    $children->getElements()
                );

                $this->logger->debug('WSC VariantenExtended: Kinder geladen', [
                    'productId' => $product->getId(),
                    'skus'      => implode(', ', $skus),
                ]);
            }
        }
    }

    private function isCategoryVariantenListing(ProductListingResultEvent $event): bool
    {
        $navigationId = $event->getRequest()->attributes->get('navigationId');

        if (!$navigationId) {
            return false;
        }

        $category = $this->categoryRepository
            ->search(new Criteria([$navigationId]), $event->getContext())
            ->first();

        if (!$category instanceof CategoryEntity) {
            return false;
        }

        $customFields = $category->getCustomFields();

        return (bool) ($customFields['custom_kategorien_wsc_zusatzfelder_variantenlisting'] ?? false);
    }

    private function replaceWithVariants(ProductListingResultEvent $event, bool $debug): void
    {
        $result              = $event->getResult();
        $salesChannelContext = $event->getSalesChannelContext();

        $variantCollection = new SalesChannelProductCollection();

        foreach ($result->getEntities() as $product) {
            // Shopware liefert im Listing manchmal bereits die Hauptvariante (hat eine parentId).
            // In diesem Fall die echte Parent-ID verwenden, sonst die eigene ID.
            $parentId = $product->getParentId() ?? $product->getId();

            $criteria = new Criteria();
            $criteria->addFilter(new EqualsFilter('parentId', $parentId));
            $criteria->addAssociations(['cover', 'cover.media']);

            $variants = new SalesChannelProductCollection(
                $this->salesChannelProductRepository->search($criteria, $salesChannelContext)->getEntities()->getElements()
            );

            foreach ($variants as $variant) {
                $variantCollection->add($variant);
            }

            if ($debug) {
                $skus = array_map(static fn ($v) => $v->getProductNumber(), $variants->getElements());
                $this->logger->debug('WSC VariantenExtended: Variantenlisting aktiv', [
                    'parentId'      => $parentId,
                    'variantenSKUs' => implode(', ', $skus),
                ]);
            }
        }

        // EntitySearchResult::clear() und add() synchronisieren beide internen
        // Collections ($this->elements für Twig + $this->entities für getEntities()).
        $result->clear();
        foreach ($variantCollection as $variant) {
            $result->add($variant);
        }
    }
}
