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

use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Core\Content\Product\Aggregate\ProductTranslation\ProductTranslationCollection;
use Shopware\Core\Content\Product\Aggregate\ProductTranslation\ProductTranslationEntity;
use Shopware\Core\Content\Product\ProductCollection;
use Shopware\Core\Content\Product\ProductEntity;
use Shopware\Core\Content\Property\Aggregate\PropertyGroupOption\PropertyGroupOptionCollection;
use Shopware\Core\Content\Property\Aggregate\PropertyGroupOption\PropertyGroupOptionEntity;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\EntitySearchResult;
use Shopware\Core\Framework\DataAbstractionLayer\Search\IdSearchResult;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\Language\LanguageCollection;
use Shopware\Core\System\Language\LanguageEntity;
use Shopware\Core\System\Locale\LocaleEntity;
use Shopware\Core\Test\Stub\SystemConfigService\StaticSystemConfigService;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use WSC\SWPlugin\VariantenExtended\Service\ValueObject\VariantUpdateOptions;
use WSC\SWPlugin\VariantenExtended\Service\VariantUpdateService;
use WSC\SWPlugin\VariantenExtended\Service\VariantUpdateTemplateRenderer;

class VariantUpdateServiceTest extends TestCase
{
    public function testNamesPerLanguageOfTheParentAndNumbersFromTheDefaultLanguage(): void
    {
        $german = Uuid::randomHex();
        $austrian = Uuid::randomHex();
        $french = Uuid::randomHex();
        $parentId = Uuid::randomHex();
        $variantId = Uuid::randomHex();
        $optionId = Uuid::randomHex();

        // Parent and option name per first language of the chain; French has no parent name
        $names = [
            Defaults::LANGUAGE_SYSTEM => ['Shirt', 'Blue'],
            $german => ['Hemd', 'Blau'],
            $austrian => ['Leiberl', 'Blau'],
        ];
        $chains = [];

        $products = $this->createMock(EntityRepository::class);
        $products->method('search')->willReturnCallback(
            function (Criteria $criteria, Context $context) use ($names, &$chains, $parentId, $variantId, $optionId, $french): EntitySearchResult {
                $languageId = $context->getLanguageIdChain()[0];
                $chains[$languageId] = $context->getLanguageIdChain();
                [$parentName, $optionName] = $names[$languageId];

                if (\count($criteria->getFilters()) === 2) {
                    $parent = $this->product($parentId, 'SW-1', $parentName);
                    $translations = [];
                    foreach ($names + [$french => null] as $id => $name) {
                        $translation = new ProductTranslationEntity();
                        $translation->setUniqueIdentifier($id);
                        $translation->setLanguageId($id);
                        $translation->setName($name[0] ?? null);
                        $translations[] = $translation;
                    }
                    $parent->setTranslations(new ProductTranslationCollection($translations));

                    return $this->searchResult('product', new ProductCollection([$parent]));
                }

                $option = new PropertyGroupOptionEntity();
                $option->setId($optionId);
                $option->setTranslated(['name' => $optionName]);
                $variant = $this->product($variantId, 'OLD', null);
                $variant->setOptions(new PropertyGroupOptionCollection([$option]));

                return $this->searchResult('product', new ProductCollection([$variant]));
            }
        );
        $products->method('searchIds')->willReturn(new IdSearchResult(0, [], new Criteria(), Context::createDefaultContext()));

        $written = [];
        $products->expects(static::once())->method('update')->willReturnCallback(function (array $data) use (&$written) {
            $written = $data[0];

            return $this->createMock(\Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenContainerEvent::class);
        });

        $languages = $this->createMock(EntityRepository::class);
        $languages->method('search')->willReturn($this->searchResult('language', new LanguageCollection([
            $this->language(Defaults::LANGUAGE_SYSTEM, 'en-GB', null),
            $this->language($german, 'de-DE', null),
            $this->language($austrian, 'de-AT', $german),
        ])));

        $config = new StaticSystemConfigService([
            'WSCSWPluginVariantenExtended.config.variantUpdaterActive' => true,
            'WSCSWPluginVariantenExtended.config.variantUpdaterNameTemplate' => '{{ parentProduct.name }} {{ options|map(o => o.name)|join(" ") }}',
            'WSCSWPluginVariantenExtended.config.variantUpdaterNumberTemplate' => '{{ parentProduct.productNumber }}-{{ options|map(o => o.name)|join("-") }}',
        ]);
        $service = new VariantUpdateService(
            $products,
            new NullLogger(),
            new VariantUpdateTemplateRenderer(new Environment(new ArrayLoader()), $config),
            $config,
            $languages
        );

        // The admin user works in German: this must not change the number
        $context = Context::createDefaultContext();
        $context->assign(['languageIdChain' => [$german, Defaults::LANGUAGE_SYSTEM]]);
        $result = $service->updateVariants(['SW-1'], new VariantUpdateOptions(), $context);

        static::assertSame([], $result->getErrors());
        static::assertSame(3, $result->getNameChanges());
        static::assertSame('SW-1-Blue', $written['productNumber']);
        static::assertSame([
            Defaults::LANGUAGE_SYSTEM => ['name' => 'Shirt Blue'],
            $german => ['name' => 'Hemd Blau'],
            $austrian => ['name' => 'Leiberl Blau'],
        ], $written['translations']);
        static::assertSame([$austrian, $german, Defaults::LANGUAGE_SYSTEM], $chains[$austrian]);
    }

    private function product(string $id, string $number, ?string $name): ProductEntity
    {
        $product = new ProductEntity();
        $product->setId($id);
        $product->setProductNumber($number);
        $product->setName($name);
        $product->setTranslated(['name' => $name]);

        return $product;
    }

    private function language(string $id, string $code, ?string $parentId): LanguageEntity
    {
        $locale = new LocaleEntity();
        $locale->setCode($code);

        $language = new LanguageEntity();
        $language->setId($id);
        $language->setName($code);
        $language->setLocale($locale);
        if ($parentId !== null) {
            $language->setParentId($parentId);
        }

        return $language;
    }

    /**
     * @param EntityCollection<covariant \Shopware\Core\Framework\DataAbstractionLayer\Entity> $entities
     */
    private function searchResult(string $entity, EntityCollection $entities): EntitySearchResult
    {
        return new EntitySearchResult($entity, $entities->count(), $entities, null, new Criteria(), Context::createDefaultContext());
    }
}
