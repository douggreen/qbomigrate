<?php

/**
 * Handler for Payments.
 */

declare(strict_types=1);

namespace QboMigrate\Type;

/**
 * Handles export and import of QBO Payments.
 */
class PaymentHandler extends TransactionHandler
{
    protected const TYPE = 'Payment';
    protected const DISPLAY_NAME = 'Payments';
    protected const DEPENDS_ON = [
        'Customer',
        'Invoice',
        'Account',
        'PaymentMethod',
        'Class',
    ];

    /**
     * Get payments for a specific customer.
     *
     * @param string $customerId The customer ID.
     * @return array Payments.
     */
    public function getByCustomer(string $customerId): array
    {
        return $this->queryAll("CustomerRef = '{$customerId}'");
    }

    /**
     * Prepare payment data for import.
     *
     * @param array $payment The source payment data.
     * @param array $idMaps Maps of old IDs to new IDs by type.
     * @return array The prepared payment data.
     */
    public function prepareForImport(array $payment, array $idMaps = []): array
    {
        // Remove payment-specific read-only fields.
        $payment = $this->removeSystemFields($payment, [
            'UnappliedAmt',
            'Balance',
            'TotalAmt',
            'HomeTotalAmt',
        ]);

        // Update references.
        $payment = $this->updateRef($payment, 'CustomerRef', $idMaps['Customer'] ?? []);
        $payment = $this->updateRef($payment, 'DepositToAccountRef', $idMaps['Account'] ?? []);
        $payment = $this->updateRef($payment, 'ARAccountRef', $idMaps['Account'] ?? []);
        $payment = $this->updateRef($payment, 'PaymentMethodRef', $idMaps['PaymentMethod'] ?? []);
        $payment = $this->updateRef($payment, 'ClassRef', $idMaps['Class'] ?? []);

        // Update line items (linked transactions).
        if (isset($payment['Line'])) {
            $payment['Line'] = $this->prepareLineItems($payment['Line'], $idMaps);
        }

        return $payment;
    }

    /**
     * Check for duplicate payment in destination.
     *
     * @param array $payment The payment data.
     * @return bool TRUE if a duplicate exists.
     */
    public function isDuplicate(array $payment): bool
    {
        $txnDate = $payment['TxnDate'] ?? NULL;
        $totalAmt = $payment['TotalAmt'] ?? NULL;
        $customerId = $payment['CustomerRef']['value'] ?? NULL;

        if ($txnDate !== NULL && $totalAmt !== NULL && $customerId !== NULL) {
            $results = $this->queryAll(
                "TxnDate = '{$txnDate}' AND TotalAmt = '{$totalAmt}' AND CustomerRef = '{$customerId}'"
            );
            if (!empty($results)) {
                return TRUE;
            }
        }

        return FALSE;
    }
}
