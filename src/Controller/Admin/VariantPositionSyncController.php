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
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use WSC\SWPlugin\VariantenExtended\Service\ValueObject\SyncOptions;
use WSC\SWPlugin\VariantenExtended\Service\VariantPositionSyncService;

#[Route(defaults: ['_routeScope' => ['api']])]
class VariantPositionSyncController extends AbstractController
{
    public function __construct(
        private readonly VariantPositionSyncService $syncService
    ) {
    }

    #[Route(
        path: '/api/_action/wsc-sync-variant-positions/sync',
        name: 'api.action.wsc.sync.variant.positions',
        methods: ['POST'],
        defaults: ['_acl' => ['product:update']]
    )]
    public function sync(Request $request, Context $context): JsonResponse
    {
        $data = $this->getRequestData($request);

        // Writing must be requested explicitly, a missing or unreadable value stays a preview
        $dryRun     = filter_var($data['dryRun'] ?? true, \FILTER_VALIDATE_BOOL, \FILTER_NULL_ON_FAILURE) ?? true;
        $productIds = $this->extractProductIds($data);

        if (!$dryRun && $productIds === [] && !filter_var($data['allProducts'] ?? false, \FILTER_VALIDATE_BOOL)) {
            return new JsonResponse(['success' => false, 'error' => 'No products selected'], 400);
        }

        return $this->runSync(
            new SyncOptions(
                dryRun: $dryRun,
                productIds: $productIds
            ),
            $context
        );
    }

    #[Route(
        path: '/api/_action/wsc-sync-variant-positions/preview',
        name: 'api.action.wsc.sync.variant.positions.preview',
        methods: ['POST'],
        defaults: ['_acl' => ['product:read']]
    )]
    public function preview(Request $request, Context $context): JsonResponse
    {
        $data = $this->getRequestData($request);

        // Preview erzwingt immer dryRun=true
        return $this->runSync(
            new SyncOptions(
                dryRun: true,
                productIds: $this->extractProductIds($data)
            ),
            $context
        );
    }

    private function runSync(SyncOptions $options, Context $context): JsonResponse
    {
        try {
            $result = $this->syncService->syncPositions($options, $context);

            if (!$result->success) {
                return new JsonResponse(['success' => false, 'error' => $result->errorMessage], 500);
            }

            return new JsonResponse([
                'success' => true,
                'data'    => [
                    'active'         => $this->syncService->isActive(),
                    'dryRun'         => $options->dryRun,
                    'unchangedCount' => $result->unchangedCount,
                    'skippedCount'   => $result->skippedCount,
                    'updatedCount'   => $result->updatedCount,
                    'previewItems'   => $result->previewItems,
                    'executionTime'  => $result->executionTime,
                ],
            ]);
        } catch (\Exception $exception) {
            return new JsonResponse(['success' => false, 'error' => $exception->getMessage()], 500);
        }
    }

    /**
     * Liest die Produkt-IDs aus den Request-Daten – unterstützt `productIds` (Array)
     * sowie das alte `productId` (Einzelwert) zur Abwärtskompatibilität.
     *
     * @param array<string, mixed> $data
     *
     * @return array<string>
     */
    private function extractProductIds(array $data): array
    {
        $ids = [];

        if (!empty($data['productIds']) && \is_array($data['productIds'])) {
            $ids = $data['productIds'];
        } elseif (!empty($data['productId']) && \is_string($data['productId'])) {
            $ids = [$data['productId']];
        }

        return array_values(array_filter(array_map(static fn ($id) => trim((string) $id), $ids)));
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
