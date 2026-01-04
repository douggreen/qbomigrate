<?php

/**
 * Handler for Sales Receipts.
 */

declare(strict_types=1);

namespace QboMigrate\Type;

/**
 * Handles export and import of QBO Sales Receipts.
 */
class SalesReceiptHandler extends TransactionHandler
{
    protected const TYPE = 'SalesReceipt';
    protected const DISPLAY_NAME = 'Sales Receipts';
    protected const DEPENDS_ON = [
        'Customer',
        'Item',
        'Account',
        'PaymentMethod',
        'Class',
        'Department',
        'TaxCode',
    ];

    /**
     * Get sales receipts for a specific customer.
     *
     * @param string $customerId The customer ID.
     * @return array Sales receipts.
     */
    public function getByCustomer(string $customerId): array
    {
        return $this->queryAll("CustomerRef = '{$customerId}'");
    }

    /**
     * Prepare sales receipt data for import.
     *
     * @param array $salesReceipt The source sales receipt data.
     * @param array $idMaps Maps of old IDs to new IDs by type.
     * @return array The prepared sales receipt data.
     */
    public function prepareForImport(array $salesReceipt, array $idMaps = []): array
    {
        return $this->prepareTransactionForImport($salesReceipt, $idMaps, [
            'CustomerRef',
            'DepositToAccountRef',
            'PaymentMethodRef',
            'ClassRef',
            'DepartmentRef',
        ]);
    }
}
