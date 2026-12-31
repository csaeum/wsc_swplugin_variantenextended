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

namespace WSC\SWPlugin\VariantenExtended\Tests\Service;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Core\Content\Product\ProductCollection;
use Shopware\Core\Content\Product\ProductDefinition;
use Shopware\Core\Content\Product\ProductEntity;
use Shopware\Core\Content\Property\Aggregate\PropertyGroupOption\PropertyGroupOptionCollection;
use Shopware\Core\Content\Property\Aggregate\PropertyGroupOption\PropertyGroupOptionEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\EntitySearchResult;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Test\Stub\SystemConfigService\StaticSystemConfigService;
use WSC\SWPlugin\VariantenExtended\Service\ValueObject\VariantImageOptions;
use WSC\SWPlugin\VariantenExtended\Service\VariantImageService;

class VariantImageServiceTest extends TestCase
{
    public function testReplacesTheGalleryInsideATransaction(): void
    {
        $option = new PropertyGroupOptionEntity();
        $option->setId(Uuid::randomHex());
        $option->setMediaId(Uuid::randomHex());

        $variant = $this->product('SW-1-A');
        $variant->setOptions(new PropertyGroupOptionCollection([$option]));

        $products = $this->createMock(EntityRepository::class);
        $products->method('search')->willReturnOnConsecutiveCalls(
            $this->searchResult($this->product('SW-1')),
            $this->searchResult($variant)
        );
        $products->expects(static::never())->method('update');

        $media = $this->createMock(EntityRepository::class);
        $media->expects(static::never())->method('delete');
        $media->expects(static::never())->method('create');

        // The callback is not executed: every write has to happen inside of it
        $connection = $this->createMock(Connection::class);
        $connection->expects(static::once())->method('transactional');

        $service = new VariantImageService(
            $products,
            $media,
            new StaticSystemConfigService(['WSCSWPluginVariantenExtended.config.variantImageActive' => true]),
            new NullLogger(),
            $connection
        );

        $service->assignImages(['SW-1'], new VariantImageOptions(), Context::createDefaultContext());
    }

    private function product(string $number): ProductEntity
    {
        $product = new ProductEntity();
        $product->setId(Uuid::randomHex());
        $product->setProductNumber($number);

        return $product;
    }

    /**
     * @return EntitySearchResult<ProductCollection>
     */
    private function searchResult(ProductEntity $product): EntitySearchResult
    {
        return new EntitySearchResult(
            ProductDefinition::ENTITY_NAME,
            1,
            new ProductCollection([$product]),
            null,
            new Criteria(),
            Context::createDefaultContext()
        );
    }
}
