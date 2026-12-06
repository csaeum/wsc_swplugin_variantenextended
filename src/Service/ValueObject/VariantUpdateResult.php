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
 * Sammelt Statistiken, Änderungen, Warnungen und Fehler eines Varianten-Update-Laufs.
 */
class VariantUpdateResult
{
    /** @var array<string, int> Vaterartikelnummer => Anzahl Varianten */
    private array $productsProcessed = [];

    /** @var array<string, array<string, mixed>> Varianten-ID => Änderungen */
    private array $variantChanges = [];

    /** @var array<string, string> Produktnummer => Fehlermeldung */
    private array $errors = [];

    /** @var array<string, string> Produktnummer => Warnung */
    private array $warnings = [];

    private int $nameChanges = 0;
    private int $numberChanges = 0;

    public function addProductProcessed(string $productNumber, int $variantCount): void
    {
        $this->productsProcessed[$productNumber] = $variantCount;
    }

    /**
     * @param array<string, mixed> $changes
     */
    public function addVariantChange(string $variantId, array $changes): void
    {
        $this->variantChanges[$variantId] = $changes;
    }

    public function addError(string $productNumber, string $message): void
    {
        $this->errors[$productNumber] = $message;
    }

    public function addWarning(string $productNumber, string $message): void
    {
        $this->warnings[$productNumber] = $message;
    }

    public function incrementNameChanges(): void
    {
        $this->nameChanges++;
    }

    public function incrementNumberChanges(): void
    {
        $this->numberChanges++;
    }

    /**
     * Anzahl der verarbeiteten Vaterartikel.
     */
    public function getProductCount(): int
    {
        return \count($this->productsProcessed);
    }

    /**
     * Gesamtzahl der geprüften Varianten über alle Produkte.
     */
    public function getTotalVariants(): int
    {
        return array_sum($this->productsProcessed);
    }

    /**
     * Anzahl der Varianten mit Änderungen.
     */
    public function getVariantsUpdated(): int
    {
        return \count($this->variantChanges);
    }

    public function getNameChanges(): int
    {
        return $this->nameChanges;
    }

    public function getNumberChanges(): int
    {
        return $this->numberChanges;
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

    /**
     * @return array<string, array<string, mixed>>
     */
    public function getVariantChanges(): array
    {
        return $this->variantChanges;
    }

    public function hasErrors(): bool
    {
        return !empty($this->errors);
    }

    public function hasWarnings(): bool
    {
        return !empty($this->warnings);
    }

    public function hasChanges(): bool
    {
        return !empty($this->variantChanges);
    }
}
