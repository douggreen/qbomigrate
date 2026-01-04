<?php

/**
 * Handler for Journal Entries.
 */

declare(strict_types=1);

namespace QboMigrate\Type;

/**
 * Handles export and import of QBO Journal Entries.
 */
class JournalEntryHandler extends TransactionHandler
{
    protected const TYPE = 'JournalEntry';
    protected const DISPLAY_NAME = 'Journal Entries';
    protected const DEPENDS_ON = [
        'Account',
        'Customer',
        'Vendor',
        'Class',
        'Department',
    ];

    /**
     * Prepare journal entry data for import.
     *
     * @param array $journalEntry The source journal entry data.
     * @param array $idMaps Maps of old IDs to new IDs by type.
     * @return array The prepared journal entry data.
     */
    public function prepareForImport(array $journalEntry, array $idMaps = []): array
    {
        return $this->prepareTransactionForImport($journalEntry, $idMaps, [
            'ClassRef',
            'DepartmentRef',
        ]);
    }

    /**
     * Check for duplicate journal entry in destination.
     *
     * JournalEntry doesn't have TotalAmt, so we check by DocNumber and TxnDate only.
     *
     * @param array $journalEntry The journal entry data.
     * @return bool TRUE if a duplicate exists.
     */
    public function isDuplicate(array $journalEntry): bool
    {
        $docNumber = $journalEntry['DocNumber'] ?? NULL;
        $txnDate = $journalEntry['TxnDate'] ?? NULL;

        if ($docNumber !== NULL) {
            $existing = $this->findByDocNumber($docNumber);
            if ($existing !== NULL) {
                return TRUE;
            }
        }

        if ($txnDate !== NULL && $docNumber !== NULL) {
            $escaped = str_replace("'", "\\'", $docNumber);
            $results = $this->queryAll("TxnDate = '{$txnDate}' AND DocNumber = '{$escaped}'");
            if (!empty($results)) {
                return TRUE;
            }
        }

        return FALSE;
    }
}
