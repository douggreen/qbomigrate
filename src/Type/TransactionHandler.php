<?php

/**
 * Base class for transaction type handlers.
 */

declare(strict_types=1);

namespace QboMigrate\Type;

/**
 * Base class for handling QBO transaction types.
 *
 * Transactions include Invoice, Bill, Payment, Estimate, SalesReceipt,
 * JournalEntry, and other dated financial documents.
 */
abstract class TransactionHandler extends TypeHandler
{
    /**
     * Query transactions with date filter.
     *
     * @param string|null $startDate Start date (YYYY-MM-DD).
     * @param string|null $endDate End date (YYYY-MM-DD).
     * @return array Transactions.
     */
    public function getByDateRange(?string $startDate = NULL, ?string $endDate = NULL): array
    {
        $where = [];

        if ($startDate !== NULL) {
            $where[] = "TxnDate >= '{$startDate}'";
        }
        if ($endDate !== NULL) {
            $where[] = "TxnDate <= '{$endDate}'";
        }

        return $this->queryAll(implode(' AND ', $where));
    }

    /**
     * Find transaction by document number.
     *
     * @param string $docNumber The document number.
     * @return array|null The transaction or NULL if not found.
     */
    public function findByDocNumber(string $docNumber): ?array
    {
        $escaped = str_replace("'", "\\'", $docNumber);
        $results = $this->queryAll("DocNumber = '{$escaped}'");
        return $results[0] ?? NULL;
    }

    /**
     * Check for duplicate transaction in destination.
     *
     * @param array $transaction The transaction data.
     * @return bool TRUE if a duplicate exists.
     */
    public function isDuplicate(array $transaction): bool
    {
        $docNumber = $transaction['DocNumber'] ?? NULL;
        $txnDate = $transaction['TxnDate'] ?? NULL;
        $totalAmt = $transaction['TotalAmt'] ?? NULL;

        if ($docNumber !== NULL) {
            $existing = $this->findByDocNumber($docNumber);
            if ($existing !== NULL) {
                return TRUE;
            }
        }

        if ($txnDate !== NULL && $totalAmt !== NULL) {
            $results = $this->queryAll("TxnDate = '{$txnDate}' AND TotalAmt = '{$totalAmt}'");
            if (!empty($results)) {
                return TRUE;
            }
        }

        return FALSE;
    }

    /**
     * Prepare line items for import.
     *
     * @param array $lines The source line items.
     * @param array $idMaps Maps of old IDs to new IDs by type.
     * @return array The prepared line items.
     */
    protected function prepareLineItems(array $lines, array $idMaps): array
    {
        foreach ($lines as &$line) {
            unset($line['Id']);

            // Handle SalesItemLineDetail (invoices, estimates, sales receipts).
            if (isset($line['SalesItemLineDetail'])) {
                $line['SalesItemLineDetail'] = $this->updateLineDetail(
                    $line['SalesItemLineDetail'],
                    $idMaps,
                    ['ItemRef', 'ClassRef', 'TaxCodeRef']
                );
            }

            // Handle ItemBasedExpenseLineDetail (bills, purchases).
            if (isset($line['ItemBasedExpenseLineDetail'])) {
                $line['ItemBasedExpenseLineDetail'] = $this->updateLineDetail(
                    $line['ItemBasedExpenseLineDetail'],
                    $idMaps,
                    ['ItemRef', 'ClassRef', 'CustomerRef']
                );
            }

            // Handle AccountBasedExpenseLineDetail (bills, purchases).
            if (isset($line['AccountBasedExpenseLineDetail'])) {
                $line['AccountBasedExpenseLineDetail'] = $this->updateLineDetail(
                    $line['AccountBasedExpenseLineDetail'],
                    $idMaps,
                    ['AccountRef', 'ClassRef', 'CustomerRef']
                );
            }

            // Handle JournalEntryLineDetail.
            if (isset($line['JournalEntryLineDetail'])) {
                $detail = &$line['JournalEntryLineDetail'];
                $detail = $this->updateLineDetail($detail, $idMaps, ['AccountRef', 'ClassRef', 'DepartmentRef']);

                // Handle QBO Entity reference (Customer or Vendor).
                if (isset($detail['Entity']['EntityRef']['value'])) {
                    $refType = $detail['Entity']['Type'] ?? 'Customer';
                    if (isset($idMaps[$refType][$detail['Entity']['EntityRef']['value']])) {
                        $detail['Entity']['EntityRef']['value'] = $idMaps[$refType][$detail['Entity']['EntityRef']['value']];
                    }
                }
            }

            // Handle DiscountLineDetail.
            if (isset($line['DiscountLineDetail'])) {
                $line['DiscountLineDetail'] = $this->updateLineDetail(
                    $line['DiscountLineDetail'],
                    $idMaps,
                    ['DiscountAccountRef', 'ClassRef']
                );
            }

            // Handle LinkedTxn references (for payments).
            if (isset($line['LinkedTxn'])) {
                foreach ($line['LinkedTxn'] as &$linkedTxn) {
                    $txnType = $linkedTxn['TxnType'] ?? '';
                    $txnId = $linkedTxn['TxnId'] ?? '';
                    if (isset($idMaps[$txnType][$txnId])) {
                        $linkedTxn['TxnId'] = $idMaps[$txnType][$txnId];
                    }
                }
            }
        }

        return $lines;
    }

    /**
     * Update reference fields in a line detail.
     *
     * @param array $detail The line detail.
     * @param array $idMaps ID mappings by type.
     * @param array $refFields Reference field names to update.
     * @return array The updated line detail.
     */
    protected function updateLineDetail(array $detail, array $idMaps, array $refFields): array
    {
        $refToType = [
            'ItemRef' => 'Item',
            'ClassRef' => 'Class',
            'TaxCodeRef' => 'TaxCode',
            'CustomerRef' => 'Customer',
            'AccountRef' => 'Account',
            'DepartmentRef' => 'Department',
            'DiscountAccountRef' => 'Account',
        ];

        foreach ($refFields as $field) {
            if (isset($detail[$field]['value'])) {
                $type = $refToType[$field] ?? $field;
                if (isset($idMaps[$type][$detail[$field]['value']])) {
                    $detail[$field]['value'] = $idMaps[$type][$detail[$field]['value']];
                }
            }
        }

        return $detail;
    }

    /**
     * Prepare common transaction fields for import.
     *
     * @param array $transaction The source transaction data.
     * @param array $idMaps Maps of old IDs to new IDs by type.
     * @param array $refFields Reference fields to update.
     * @return array The prepared transaction data.
     */
    protected function prepareTransactionForImport(array $transaction, array $idMaps, array $refFields): array
    {
        // Remove common transaction read-only fields.
        $transaction = $this->removeSystemFields($transaction, [
            'Balance',
            'TotalAmt',
            'HomeTotalAmt',
            'LinkedTxn',
        ]);

        // Map reference field names to types.
        $refToType = [
            'CustomerRef' => 'Customer',
            'VendorRef' => 'Vendor',
            'SalesTermRef' => 'Term',
            'ClassRef' => 'Class',
            'DepartmentRef' => 'Department',
            'DepositToAccountRef' => 'Account',
            'APAccountRef' => 'Account',
            'ARAccountRef' => 'Account',
            'PaymentMethodRef' => 'PaymentMethod',
        ];

        // Update reference fields.
        foreach ($refFields as $field) {
            $type = $refToType[$field] ?? $field;
            $transaction = $this->updateRef($transaction, $field, $idMaps[$type] ?? []);
        }

        // Update line items.
        if (isset($transaction['Line'])) {
            $transaction['Line'] = $this->prepareLineItems($transaction['Line'], $idMaps);
        }

        // Update tax code reference in TxnTaxDetail.
        if (isset($transaction['TxnTaxDetail']['TxnTaxCodeRef'])) {
            $transaction['TxnTaxDetail'] = $this->updateRef(
                $transaction['TxnTaxDetail'],
                'TxnTaxCodeRef',
                $idMaps['TaxCode'] ?? []
            );
        }

        return $transaction;
    }
}
