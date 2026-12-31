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

namespace WSC\SWPlugin\VariantenExtended\Controller\Admin;

use Shopware\Core\Framework\Context;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use WSC\SWPlugin\VariantenExtended\Service\ValueObject\VariantUpdateOptions;
use WSC\SWPlugin\VariantenExtended\Service\VariantUpdateService;

#[Route(defaults: ['_routeScope' => ['api']])]
class VariantUpdateController extends AbstractController
{
    private const CONFIG_PREFIX = 'WSCSWPluginVariantenExtended.config.';

    public function __construct(
        private readonly VariantUpdateService $variantUpdateService,
        private readonly SystemConfigService $systemConfigService
    ) {
    }

    /**
     * Führt das Varianten-Update synchron aus und liefert eine Ergebnis-Zusammenfassung.
     */
    #[Route(
        path: '/api/_action/wsc-variant-updater/update',
        name: 'api.action.wsc.variant.updater.update',
        methods: ['POST'],
        defaults: ['_acl' => ['product:update']]
    )]
    public function update(Request $request, Context $context): JsonResponse
    {
        try {
            $data = $this->getRequestData($request);

            $productNumbers = $this->resolveProductNumbers($data, $context);
            if (empty($productNumbers)) {
                return new JsonResponse(['success' => false, 'error' => 'No products selected'], 400);
            }

            $options = VariantUpdateOptions::fromRequestWithDefaults($data, $this->systemConfigService);

            $result = $this->variantUpdateService->updateVariants($productNumbers, $options, $context);

            return new JsonResponse([
                'success' => true,
                'data'    => [
                    'productCount'    => $result->getProductCount(),
                    'totalVariants'   => $result->getTotalVariants(),
                    'variantsUpdated' => $result->getVariantsUpdated(),
                    'nameChanges'     => $result->getNameChanges(),
                    'numberChanges'   => $result->getNumberChanges(),
                    'warnings'        => $result->getWarnings(),
                    'errors'          => $result->getErrors(),
                    'dryRun'          => $options->dryRun,
                    'active'          => $this->variantUpdateService->isActive(),
                ],
            ]);
        } catch (\Exception $exception) {
            return new JsonResponse(['success' => false, 'error' => $exception->getMessage()], 500);
        }
    }

    /**
     * Liefert die aktuelle Plugin-Konfiguration für die Vorbelegung im Admin.
     */
    #[Route(
        path: '/api/_action/wsc-variant-updater/config',
        name: 'api.action.wsc.variant.updater.config',
        methods: ['GET'],
        defaults: ['_acl' => ['product:read']]
    )]
    public function getConfig(): JsonResponse
    {
        try {
            return new JsonResponse([
                'success' => true,
                'config'  => [
                    'active'         => (bool) $this->systemConfigService->get(self::CONFIG_PREFIX . 'variantUpdaterActive'),
                    'nameTemplate'   => $this->systemConfigService->getString(self::CONFIG_PREFIX . 'variantUpdaterNameTemplate'),
                    'numberTemplate' => $this->systemConfigService->getString(self::CONFIG_PREFIX . 'variantUpdaterNumberTemplate'),
                    'nameOnly'       => $this->systemConfigService->getBool(self::CONFIG_PREFIX . 'variantUpdaterNameOnly'),
                    'numberOnly'     => $this->systemConfigService->getBool(self::CONFIG_PREFIX . 'variantUpdaterNumberOnly'),
                ],
            ]);
        } catch (\Exception $exception) {
            return new JsonResponse(['success' => false, 'error' => $exception->getMessage()], 500);
        }
    }

    /**
     * Ermittelt die zu verarbeitenden Vaterartikelnummern aus den Request-Daten.
     * Unterstützt: allProducts (alle mit Varianten), productIds (Auswahl) und
     * productNumbers (Abwärtskompatibilität).
     *
     * @param array<string, mixed> $data
     *
     * @return array<string>
     */
    private function resolveProductNumbers(array $data, Context $context): array
    {
        if (!empty($data['allProducts'])) {
            return $this->variantUpdateService->getAllParentProductNumbersWithVariants($context);
        }

        if (!empty($data['productIds']) && \is_array($data['productIds'])) {
            $ids = array_values(array_filter(array_map(static fn ($id) => trim((string) $id), $data['productIds'])));

            return $this->variantUpdateService->getProductNumbersByIds($ids, $context);
        }

        if (!empty($data['productNumbers']) && \is_array($data['productNumbers'])) {
            return array_values(array_filter(array_map(static fn ($n) => trim((string) $n), $data['productNumbers'])));
        }

        return [];
    }

    /**
     * Liest die Request-Daten – unterstützt JSON-Body und Form-Parameter.
     *
     * @return array<string, mixed>
     */
    private function getRequestData(Request $request): array
    {
        $content = $request->getContent();
        if ($content !== '') {
            $decoded = json_decode($content, true);
            if (\is_array($decoded)) {
                return $decoded;
            }
        }

        return $request->request->all();
    }
}
