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

namespace WSC\SWPlugin\VariantenExtended\Tests\Subscriber;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Core\Content\Category\CategoryCollection;
use Shopware\Core\Content\Category\CategoryEntity;
use Shopware\Core\Content\Product\Events\ProductListingCriteriaEvent;
use Shopware\Core\Content\Product\Events\ProductListingResultEvent;
use Shopware\Core\Content\Product\ProductCollection;
use Shopware\Core\Content\Product\ProductDefinition;
use Shopware\Core\Content\Product\SalesChannel\Listing\ProductListingLoader;
use Shopware\Core\Content\Product\SalesChannel\Listing\ProductListingResult;
use Shopware\Core\Content\Product\SalesChannel\SalesChannelProductEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\EntitySearchResult;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\Entity\SalesChannelRepository;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Core\Test\Stub\SystemConfigService\StaticSystemConfigService;
use Symfony\Component\HttpFoundation\Request;
use WSC\SWPlugin\VariantenExtended\Subscriber\VariantenListingSubscriber;

class VariantenListingSubscriberTest extends TestCase
{
    /**
     * @return iterable<string, array{bool}>
     */
    public static function categorySwitch(): iterable
    {
        yield 'variant listing category' => [true];
        yield 'normal category' => [false];
    }

    #[DataProvider('categorySwitch')]
    public function testGroupingIsOnlySwitchedOffForMarkedCategories(bool $marked): void
    {
        $constant = ProductListingLoader::class . '::STATE_SKIP_ADD_GROUPING';
        if (!\defined($constant)) {
            static::markTestSkipped('Shopware version without the grouping flag');
        }

        $criteria = new Criteria();
        $this->subscriber($marked, $this->createMock(SalesChannelRepository::class))->onProductListingCriteria(
            new ProductListingCriteriaEvent($this->request(), $criteria, $this->salesChannelContext())
        );

        static::assertSame($marked, $criteria->hasState((string) \constant($constant)));
        static::assertCount($marked ? 1 : 0, $criteria->getFilters());
    }

    public function testChildrenOfAllProductsAreLoadedWithOneQuery(): void
    {
        $first = $this->product('SW-1');
        $second = $this->product('SW-2');
        $variants = [$this->product('SW-1-A', $first->getId()), $this->product('SW-1-B', $first->getId())];

        $repository = $this->createMock(SalesChannelRepository::class);
        $repository->expects(static::once())->method('search')->willReturn($this->searchResult(new ProductCollection($variants)));

        $event = $this->resultEvent(new Criteria(), [$first, $second]);
        $this->subscriber(false, $repository)->onProductListingResult($event);

        static::assertSame(['SW-1-A', 'SW-1-B'], $this->numbers($first->getChildren()));
        static::assertSame([], $this->numbers($second->getChildren()));
    }

    public function testProductsWithoutVariantsStayInTheVariantListing(): void
    {
        $parent = $this->product('SW-1');
        $single = $this->product('SW-2');
        $variants = [$this->product('SW-1-A', $parent->getId()), $this->product('SW-1-B', $parent->getId())];

        $repository = $this->createMock(SalesChannelRepository::class);
        $repository->method('search')->willReturn($this->searchResult(new ProductCollection($variants)));

        // Criteria without the state of the criteria event, as on older Shopware versions
        $event = $this->resultEvent(new Criteria(), [$parent, $single]);
        $this->subscriber(true, $repository)->onProductListingResult($event);

        static::assertSame(['SW-1-A', 'SW-1-B', 'SW-2'], $this->numbers($event->getResult()->getEntities()));
    }

    /**
     * @param SalesChannelRepository<ProductCollection>&\PHPUnit\Framework\MockObject\MockObject $products
     */
    private function subscriber(bool $marked, SalesChannelRepository $products): VariantenListingSubscriber
    {
        $category = new CategoryEntity();
        $category->setId(Uuid::randomHex());
        $category->setCustomFields(['custom_kategorien_wsc_zusatzfelder_variantenlisting' => $marked]);

        $categories = $this->createMock(EntityRepository::class);
        $categories->method('search')->willReturn(new EntitySearchResult(
            'category',
            1,
            new CategoryCollection([$category]),
            null,
            new Criteria(),
            Context::createDefaultContext()
        ));

        return new VariantenListingSubscriber(
            $categories,
            $products,
            new StaticSystemConfigService(['WSCSWPluginVariantenExtended.config.variantenExtendedActive' => true]),
            new NullLogger()
        );
    }

    private function request(): Request
    {
        return new Request(attributes: ['navigationId' => Uuid::randomHex()]);
    }

    private function salesChannelContext(): SalesChannelContext
    {
        $context = $this->createMock(SalesChannelContext::class);
        $context->method('getContext')->willReturn(Context::createDefaultContext());

        return $context;
    }

    /**
     * @param list<SalesChannelProductEntity> $products
     */
    private function resultEvent(Criteria $criteria, array $products): ProductListingResultEvent
    {
        $result = ProductListingResult::createFrom($this->searchResult(new ProductCollection($products), $criteria));

        return new ProductListingResultEvent($this->request(), $result, $this->salesChannelContext());
    }

    /**
     * @return EntitySearchResult<ProductCollection>
     */
    private function searchResult(ProductCollection $products, ?Criteria $criteria = null): EntitySearchResult
    {
        return new EntitySearchResult(
            // Must match the alias of the entities, sales channel entities have their own
            $products->first()?->getApiAlias() ?? ProductDefinition::ENTITY_NAME,
            $products->count(),
            $products,
            null,
            $criteria ?? new Criteria(),
            Context::createDefaultContext()
        );
    }

    private function product(string $number, ?string $parentId = null): SalesChannelProductEntity
    {
        $product = new SalesChannelProductEntity();
        $product->setId(Uuid::randomHex());
        $product->setProductNumber($number);
        if ($parentId !== null) {
            $product->setParentId($parentId);
        }

        return $product;
    }

    /**
     * @return list<string>
     */
    private function numbers(?ProductCollection $products): array
    {
        static::assertNotNull($products);
        $numbers = array_values($products->map(static fn ($product) => $product->getProductNumber()));
        sort($numbers);

        return $numbers;
    }
}
