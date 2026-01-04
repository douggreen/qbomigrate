<?php

/**
 * Handler for Estimates.
 */

declare(strict_types=1);

namespace QboMigrate\Type;

/**
 * Handles export and import of QBO Estimates.
 */
class EstimateHandler extends TransactionHandler
{
    protected const TYPE = 'Estimate';
    protected const DISPLAY_NAME = 'Estimates';
    protected const DEPENDS_ON = [
        'Customer',
        'Item',
        'Account',
        'Term',
        'Class',
        'Department',
        'TaxCode',
    ];

    /**
     * Get estimates for a specific customer.
     *
     * @param string $customerId The customer ID.
     * @return array Estimates.
     */
    public function getByCustomer(string $customerId): array
    {
        return $this->queryAll("CustomerRef = '{$customerId}'");
    }

    /**
     * Prepare estimate data for import.
     *
     * @param array $estimate The source estimate data.
     * @param array $idMaps Maps of old IDs to new IDs by type.
     * @return array The prepared estimate data.
     */
    public function prepareForImport(array $estimate, array $idMaps = []): array
    {
        return $this->prepareTransactionForImport($estimate, $idMaps, [
            'CustomerRef',
            'SalesTermRef',
            'ClassRef',
            'DepartmentRef',
        ]);
    }
}
