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
use Shopware\Core\Content\Product\ProductCollection;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Sorting\FieldSorting;
use Shopware\Core\System\SalesChannel\Entity\SalesChannelRepository;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Shopware\Storefront\Page\Product\ProductPageLoadedEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Lädt auf der Produktdetailseite die Geschwister-Varianten des aktuellen
 * Produkts nach und hängt sie als `product.children` an die Seite.
 *
 * Gegenstück zu {@see VariantenListingSubscriber} (Funktion 1), aber für die
 * Detailseite. Im Twig ist danach `page.product.children` befüllt – jede Variante
 * als vollständige SalesChannel-Entity (Name, Artikelnummer, Preis, Optionen,
 * Cover), nicht nur die Artikelnummer.
 */
class VariantenDetailSubscriber implements EventSubscriberInterface
{
    /**
     * @param SalesChannelRepository<EntityCollection<Entity>> $salesChannelProductRepository
     */
    public function __construct(
        private readonly SalesChannelRepository $salesChannelProductRepository,
        private readonly SystemConfigService $systemConfigService,
        private readonly LoggerInterface $logger
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            ProductPageLoadedEvent::class => 'onProductPageLoaded',
        ];
    }

    public function onProductPageLoaded(ProductPageLoadedEvent $event): void
    {
        if (!(bool) $this->systemConfigService->get('WSCSWPluginVariantenExtended.config.variantenDetailActive')) {
            return;
        }

        $product = $event->getPage()->getProduct();

        // Shopware lädt auf der Detailseite die konkrete Variante (hat eine parentId).
        // Wird der Vaterartikel direkt aufgerufen, ist parentId null -> eigene ID.
        $parentId = $product->getParentId() ?? $product->getId();

        $criteria = new Criteria();
        $criteria->addFilter(new EqualsFilter('parentId', $parentId));
        $criteria->addAssociations(['options.group', 'cover.media']);
        $criteria->addSorting(new FieldSorting('name'));

        $children = new ProductCollection(
            $this->salesChannelProductRepository
                ->search($criteria, $event->getSalesChannelContext())
                ->getEntities()
                ->getElements()
        );

        $product->setChildren($children);

        if ((bool) $this->systemConfigService->get('WSCSWPluginVariantenExtended.config.variantenDetailDebug')) {
            $skus = array_map(
                static fn ($child) => $child->getProductNumber(),
                $children->getElements()
            );

            $this->logger->debug('WSC VariantenExtended: Detailseiten-Varianten geladen', [
                'productId' => $product->getId(),
                'parentId'  => $parentId,
                'skus'      => implode(', ', $skus),
            ]);
        }
    }
}
