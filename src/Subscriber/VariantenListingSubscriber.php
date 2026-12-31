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
use Shopware\Core\Content\Product\Events\ProductListingCriteriaEvent;
use Shopware\Core\Content\Product\Events\ProductListingResultEvent;
use Shopware\Core\Content\Product\ProductCollection;
use Shopware\Core\Content\Product\ProductEntity;
use Shopware\Core\Content\Product\SalesChannel\Listing\ProductListingLoader;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsAnyFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\NotFilter;
use Shopware\Core\System\SalesChannel\Entity\SalesChannelRepository;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;

class VariantenListingSubscriber implements EventSubscriberInterface
{
    // Shopware 6.7.13+: listing flag that switches the variant grouping off
    private const SKIP_GROUPING_CONSTANT = ProductListingLoader::class . '::STATE_SKIP_ADD_GROUPING';

    // Criteria states: category already looked up / variants are listed by Shopware itself
    private const STATE_CHECKED = 'wsc-varianten-listing-checked';
    private const STATE_NATIVE  = 'wsc-varianten-listing-native';

    /**
     * @param EntityRepository<EntityCollection<Entity>>       $categoryRepository
     * @param SalesChannelRepository<EntityCollection<Entity>> $salesChannelProductRepository
     */
    public function __construct(
        private readonly EntityRepository $categoryRepository,
        private readonly SalesChannelRepository $salesChannelProductRepository,
        private readonly SystemConfigService $systemConfigService,
        private readonly LoggerInterface $logger
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            ProductListingCriteriaEvent::class => 'onProductListingCriteria',
            ProductListingResultEvent::class   => 'onProductListingResult',
        ];
    }

    /**
     * Feature 2: Variantenlisting – Shopware listet in markierten Kategorien jede Variante
     * einzeln. Trefferzahl, Seitenaufteilung, Sortierung und Filter stimmen damit.
     */
    public function onProductListingCriteria(ProductListingCriteriaEvent $event): void
    {
        if (!\defined(self::SKIP_GROUPING_CONSTANT)) {
            return;
        }

        $criteria = $event->getCriteria();
        $criteria->addState(self::STATE_CHECKED);

        if (!$this->isCategoryVariantenListing($event->getRequest(), $event->getContext())) {
            return;
        }

        $criteria->addState((string) \constant(self::SKIP_GROUPING_CONSTANT), self::STATE_NATIVE);
        // Without grouping the parents of variants would show up too, they have no display group
        $criteria->addFilter(new NotFilter(NotFilter::CONNECTION_AND, [new EqualsFilter('displayGroup', null)]));
    }

    public function onProductListingResult(ProductListingResultEvent $event): void
    {
        $debug    = (bool) $this->systemConfigService->get('WSCSWPluginVariantenExtended.config.variantenExtendedDebug');
        $criteria = $event->getResult()->getCriteria();

        if ($criteria->hasState(self::STATE_NATIVE)) {
            if ($debug) {
                $this->logger->debug('WSC VariantenExtended: Variantenlisting aktiv', [
                    'total' => $event->getResult()->getTotal(),
                ]);
            }

            return;
        }

        // Feature 2 on older Shopware versions: replace the grouped products by their variants
        if (!$criteria->hasState(self::STATE_CHECKED)
            && $this->isCategoryVariantenListing($event->getRequest(), $event->getContext())
        ) {
            $this->replaceWithVariants($event, $debug);

            return;
        }

        // Feature 1: product.children in Hauptartikel laden
        if (!(bool) $this->systemConfigService->get('WSCSWPluginVariantenExtended.config.variantenExtendedActive')) {
            return;
        }

        $this->loadChildren($event, $debug);
    }

    private function loadChildren(ProductListingResultEvent $event, bool $debug): void
    {
        $products = $event->getResult()->getEntities();
        $variants = $this->loadVariantsByParent($products, $event->getSalesChannelContext());

        foreach ($products as $product) {
            // Shopware liefert im Listing manchmal bereits die Hauptvariante (hat eine parentId).
            // In diesem Fall die echte Parent-ID verwenden, sonst die eigene ID.
            $children = new ProductCollection($variants[$product->getParentId() ?? $product->getId()] ?? []);
            $product->setChildren($children);

            if ($debug) {
                $this->logger->debug('WSC VariantenExtended: Kinder geladen', [
                    'productId' => $product->getId(),
                    'skus'      => implode(', ', $children->map(static fn ($child) => $child->getProductNumber())),
                ]);
            }
        }
    }

    private function replaceWithVariants(ProductListingResultEvent $event, bool $debug): void
    {
        $result   = $event->getResult();
        $products = $result->getEntities();
        $variants = $this->loadVariantsByParent($products, $event->getSalesChannelContext(), ['cover.media', 'options.group']);

        $listed = [];
        foreach ($products as $product) {
            // Products without variants stay in the listing
            $listed += $variants[$product->getParentId() ?? $product->getId()] ?? [$product->getId() => $product];
        }

        // EntitySearchResult::clear() und add() synchronisieren beide internen
        // Collections ($this->elements für Twig + $this->entities für getEntities()).
        $result->clear();
        foreach ($listed as $entity) {
            $result->add($entity);
        }

        if ($debug) {
            $this->logger->debug('WSC VariantenExtended: Variantenlisting aktiv', [
                'variantenSKUs' => implode(', ', array_map(static fn ($entity) => $entity->getProductNumber(), $listed)),
            ]);
        }
    }

    /**
     * Lädt mit einer einzigen Abfrage die verkaufbaren Varianten aller gelisteten Produkte.
     * Das Sales-Channel-Repository liefert keine inaktiven oder unsichtbaren Varianten.
     *
     * @param ProductCollection $products
     * @param array<string>     $associations
     *
     * @return array<string, array<string, ProductEntity>> Vater-ID => Varianten-ID => Variante
     */
    private function loadVariantsByParent(
        ProductCollection $products,
        SalesChannelContext $context,
        array $associations = []
    ): array {
        $parentIds = [];
        foreach ($products as $product) {
            $parentIds[] = $product->getParentId() ?? $product->getId();
        }

        if ($parentIds === []) {
            return [];
        }

        $criteria = new Criteria();
        $criteria->addFilter(new EqualsAnyFilter('parentId', array_values(array_unique($parentIds))));
        $criteria->addAssociations($associations);

        $variants = [];
        foreach ($this->salesChannelProductRepository->search($criteria, $context)->getEntities() as $variant) {
            if ($variant instanceof ProductEntity && $variant->getParentId() !== null) {
                $variants[$variant->getParentId()][$variant->getId()] = $variant;
            }
        }

        return $variants;
    }

    private function isCategoryVariantenListing(Request $request, Context $context): bool
    {
        $navigationId = $request->attributes->get('navigationId');

        if (!\is_string($navigationId) || $navigationId === '') {
            return false;
        }

        $category = $this->categoryRepository
            ->search(new Criteria([$navigationId]), $context)
            ->getEntities()
            ->first();

        if (!$category instanceof CategoryEntity) {
            return false;
        }

        $customFields = $category->getCustomFields();

        return (bool) ($customFields['custom_kategorien_wsc_zusatzfelder_variantenlisting'] ?? false);
    }
}
