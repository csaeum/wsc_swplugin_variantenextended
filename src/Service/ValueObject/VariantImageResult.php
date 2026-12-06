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

namespace WSC\SWPlugin\VariantenExtended\Service\ValueObject;

/**
 * Sammelt Statistiken, Vorschau und Fehler eines Varianten-Bilder-Laufs.
 */
class VariantImageResult
{
    /** @var array<string, int> Vaterartikelnummer => Anzahl Varianten */
    private array $productsProcessed = [];

    /** @var array<int, array{variantId: string, productNumber: string, mediaCount: int}> */
    private array $previewItems = [];

    /** @var array<string, string> Produktnummer => Fehlermeldung */
    private array $errors = [];

    /** @var array<string, string> Produktnummer => Warnung */
    private array $warnings = [];

    private int $variantsProcessed = 0;
    private int $variantsWithImages = 0;
    private int $imagesAssigned = 0;
    private int $skippedNoImage = 0;

    public function addProductProcessed(string $productNumber, int $variantCount): void
    {
        $this->productsProcessed[$productNumber] = $variantCount;
    }

    public function addVariantWithImages(string $variantId, string $productNumber, int $mediaCount): void
    {
        $this->variantsProcessed++;
        $this->variantsWithImages++;
        $this->imagesAssigned += $mediaCount;

        if (\count($this->previewItems) < 50) {
            $this->previewItems[] = [
                'variantId'     => $variantId,
                'productNumber' => $productNumber,
                'mediaCount'    => $mediaCount,
            ];
        }
    }

    public function addVariantSkipped(): void
    {
        $this->variantsProcessed++;
        $this->skippedNoImage++;
    }

    public function addError(string $productNumber, string $message): void
    {
        $this->errors[$productNumber] = $message;
    }

    public function addWarning(string $productNumber, string $message): void
    {
        $this->warnings[$productNumber] = $message;
    }

    public function getProductCount(): int
    {
        return \count($this->productsProcessed);
    }

    public function getVariantsProcessed(): int
    {
        return $this->variantsProcessed;
    }

    public function getVariantsWithImages(): int
    {
        return $this->variantsWithImages;
    }

    public function getImagesAssigned(): int
    {
        return $this->imagesAssigned;
    }

    public function getSkippedNoImage(): int
    {
        return $this->skippedNoImage;
    }

    /**
     * @return array<int, array{variantId: string, productNumber: string, mediaCount: int}>
     */
    public function getPreviewItems(): array
    {
        return $this->previewItems;
    }

    /**
     * @return array<string, string>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }

    /**
     * @return array<string, string>
     */
    public function getWarnings(): array
    {
        return $this->warnings;
    }

    public function hasErrors(): bool
    {
        return !empty($this->errors);
    }

    public function hasWarnings(): bool
    {
        return !empty($this->warnings);
    }
}
