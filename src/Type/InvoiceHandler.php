<?php

/**
 * Handler for Invoices.
 */

declare(strict_types=1);

namespace QboMigrate\Type;

/**
 * Handles export and import of QBO Invoices.
 */
class InvoiceHandler extends TransactionHandler
{
    protected const TYPE = 'Invoice';
    protected const DISPLAY_NAME = 'Invoices';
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
     * Get invoices for a specific customer.
     *
     * @param string $customerId The customer ID.
     * @return array Invoices.
     */
    public function getByCustomer(string $customerId): array
    {
        return $this->queryAll("CustomerRef = '{$customerId}'");
    }

    /**
     * Prepare invoice data for import.
     *
     * @param array $invoice The source invoice data.
     * @param array $idMaps Maps of old IDs to new IDs by type.
     * @return array The prepared invoice data.
     */
    public function prepareForImport(array $invoice, array $idMaps = []): array
    {
        return $this->prepareTransactionForImport($invoice, $idMaps, [
            'CustomerRef',
            'SalesTermRef',
            'ClassRef',
            'DepartmentRef',
            'DepositToAccountRef',
        ]);
    }
}
