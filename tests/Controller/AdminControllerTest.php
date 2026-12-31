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

namespace WSC\SWPlugin\VariantenExtended\Tests\Controller;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Context;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use WSC\SWPlugin\VariantenExtended\Controller\Admin\VariantImageController;
use WSC\SWPlugin\VariantenExtended\Controller\Admin\VariantPositionSyncController;
use WSC\SWPlugin\VariantenExtended\Controller\Admin\VariantUpdateController;
use WSC\SWPlugin\VariantenExtended\Service\ValueObject\SyncOptions;
use WSC\SWPlugin\VariantenExtended\Service\ValueObject\SyncResult;
use WSC\SWPlugin\VariantenExtended\Service\VariantPositionSyncService;

class AdminControllerTest extends TestCase
{
    public function testEveryRouteRequiresAPermission(): void
    {
        $routes = 0;
        $controllers = [VariantPositionSyncController::class, VariantUpdateController::class, VariantImageController::class];

        foreach ($controllers as $controller) {
            foreach ((new \ReflectionClass($controller))->getMethods() as $method) {
                foreach ($method->getAttributes(Route::class, \ReflectionAttribute::IS_INSTANCEOF) as $attribute) {
                    ++$routes;
                    static::assertNotEmpty(
                        $attribute->getArguments()['defaults']['_acl'] ?? [],
                        $controller . '::' . $method->getName() . ' has no _acl'
                    );
                }
            }
        }

        static::assertSame(5, $routes);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, int, bool|null}>
     */
    public static function syncRequests(): iterable
    {
        yield 'empty body is a preview' => [[], 200, true];
        yield 'unreadable dryRun is a preview' => [['dryRun' => 'maybe'], 200, true];
        yield 'writing without a selection' => [['dryRun' => false], 400, null];
        yield 'writing with "false" as string without a selection' => [['dryRun' => 'false'], 400, null];
        yield 'writing all products' => [['dryRun' => false, 'allProducts' => true], 200, false];
        yield 'writing a selection' => [['dryRun' => false, 'productIds' => ['abc']], 200, false];
    }

    /**
     * @param array<string, mixed> $body
     */
    #[DataProvider('syncRequests')]
    public function testSyncEndpointWritesOnlyOnAnExplicitRequest(array $body, int $status, ?bool $dryRun): void
    {
        $received = null;
        $service = $this->createMock(VariantPositionSyncService::class);
        $service->method('syncPositions')->willReturnCallback(function (SyncOptions $options) use (&$received): SyncResult {
            $received = $options->dryRun;

            return new SyncResult(0, 0, 0);
        });

        $response = (new VariantPositionSyncController($service))->sync(
            new Request(content: json_encode($body, \JSON_THROW_ON_ERROR)),
            Context::createDefaultContext()
        );

        static::assertSame($status, $response->getStatusCode());
        static::assertSame($dryRun, $received);
    }
}
