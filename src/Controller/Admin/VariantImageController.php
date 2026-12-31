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
use WSC\SWPlugin\VariantenExtended\Service\ValueObject\VariantImageOptions;
use WSC\SWPlugin\VariantenExtended\Service\VariantImageService;

#[Route(defaults: ['_routeScope' => ['api']])]
class VariantImageController extends AbstractController
{
    public function __construct(
        private readonly VariantImageService $variantImageService,
        private readonly SystemConfigService $systemConfigService
    ) {
    }

    /**
     * Weist Varianten die Eigenschaftsbilder zu und liefert eine Ergebnis-Zusammenfassung.
     */
    #[Route(
        path: '/api/_action/wsc-variant-images/assign',
        name: 'api.action.wsc.variant.images.assign',
        methods: ['POST'],
        defaults: ['_acl' => ['product:update']]
    )]
    public function assign(Request $request, Context $context): JsonResponse
    {
        try {
            $data = $this->getRequestData($request);

            $productNumbers = $this->resolveProductNumbers($data, $context);
            if (empty($productNumbers)) {
                return new JsonResponse(['success' => false, 'error' => 'No products selected'], 400);
            }

            $options = VariantImageOptions::fromRequestWithDefaults($data, [], $this->systemConfigService);

            $result = $this->variantImageService->assignImages($productNumbers, $options, $context);

            return new JsonResponse([
                'success' => true,
                'data'    => [
                    'productCount'       => $result->getProductCount(),
                    'variantsProcessed'  => $result->getVariantsProcessed(),
                    'variantsWithImages' => $result->getVariantsWithImages(),
                    'imagesAssigned'     => $result->getImagesAssigned(),
                    'skippedNoImage'     => $result->getSkippedNoImage(),
                    'warnings'           => $result->getWarnings(),
                    'errors'             => $result->getErrors(),
                    'dryRun'             => $options->dryRun,
                    'active'             => $this->variantImageService->isActive(),
                ],
            ]);
        } catch (\Exception $exception) {
            return new JsonResponse(['success' => false, 'error' => $exception->getMessage()], 500);
        }
    }

    /**
     * Ermittelt die Vaterartikelnummern aus den Request-Daten.
     * Unterstützt allProducts (alle mit Varianten), productIds (Auswahl) und productNumbers.
     *
     * @param array<string, mixed> $data
     *
     * @return array<string>
     */
    private function resolveProductNumbers(array $data, Context $context): array
    {
        if (!empty($data['allProducts'])) {
            return $this->variantImageService->getAllParentProductNumbersWithVariants($context);
        }

        if (!empty($data['productIds']) && \is_array($data['productIds'])) {
            $ids = array_values(array_filter(array_map(static fn ($id) => trim((string) $id), $data['productIds'])));

            return $this->variantImageService->getProductNumbersByIds($ids, $context);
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
