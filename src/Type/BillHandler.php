<?php

/**
 * Handler for Bills.
 */

declare(strict_types=1);

namespace QboMigrate\Type;

/**
 * Handles export and import of QBO Bills.
 */
class BillHandler extends TransactionHandler
{
    protected const TYPE = 'Bill';
    protected const DISPLAY_NAME = 'Bills';
    protected const DEPENDS_ON = [
        'Vendor',
        'Item',
        'Account',
        'Term',
        'Class',
        'Department',
    ];

    /**
     * Get bills for a specific vendor.
     *
     * @param string $vendorId The vendor ID.
     * @return array Bills.
     */
    public function getByVendor(string $vendorId): array
    {
        return $this->queryAll("VendorRef = '{$vendorId}'");
    }

    /**
     * Prepare bill data for import.
     *
     * @param array $bill The source bill data.
     * @param array $idMaps Maps of old IDs to new IDs by type.
     * @return array The prepared bill data.
     */
    public function prepareForImport(array $bill, array $idMaps = []): array
    {
        return $this->prepareTransactionForImport($bill, $idMaps, [
            'VendorRef',
            'APAccountRef',
            'SalesTermRef',
            'ClassRef',
            'DepartmentRef',
        ]);
    }
}
