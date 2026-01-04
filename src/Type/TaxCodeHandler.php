<?php

/**
 * Handler for Tax Codes.
 */

declare(strict_types=1);

namespace QboMigrate\Type;

/**
 * Handles export and import of QBO Tax Codes.
 *
 * Note: Tax codes are read-only in most QBO editions (US).
 */
class TaxCodeHandler extends TypeHandler
{
    protected const TYPE = 'TaxCode';
    protected const DISPLAY_NAME = 'Tax Codes';
    protected const DEPENDS_ON = [];

    /**
     * Prepare tax code data for import.
     *
     * Note: Tax codes may be read-only depending on the QBO edition.
     *
     * @param array $taxCode The source tax code data.
     * @param array $idMaps Map of old IDs to new IDs.
     * @return array The prepared tax code data.
     */
    public function prepareForImport(array $taxCode, array $idMaps = []): array
    {
        $taxCode = $this->removeSystemFields($taxCode);

        // Update tax rate references if present.
        if (isset($taxCode['SalesTaxRateList']['TaxRateDetail'])) {
            foreach ($taxCode['SalesTaxRateList']['TaxRateDetail'] as &$detail) {
                $detail = $this->updateRef($detail, 'TaxRateRef', $idMaps['TaxRate'] ?? []);
            }
        }

        if (isset($taxCode['PurchaseTaxRateList']['TaxRateDetail'])) {
            foreach ($taxCode['PurchaseTaxRateList']['TaxRateDetail'] as &$detail) {
                $detail = $this->updateRef($detail, 'TaxRateRef', $idMaps['TaxRate'] ?? []);
            }
        }

        return $taxCode;
    }
}
