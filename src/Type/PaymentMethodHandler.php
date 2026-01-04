<?php

/**
 * Handler for Payment Methods.
 */

declare(strict_types=1);

namespace QboMigrate\Type;

/**
 * Handles export and import of QBO Payment Methods.
 */
class PaymentMethodHandler extends TypeHandler
{
    protected const TYPE = 'PaymentMethod';
    protected const DISPLAY_NAME = 'Payment Methods';
    protected const DEPENDS_ON = [];

    /**
     * Prepare payment method data for import.
     *
     * @param array $paymentMethod The source payment method data.
     * @param array $idMaps Map of old IDs to new IDs.
     * @return array The prepared payment method data.
     */
    public function prepareForImport(array $paymentMethod, array $idMaps = []): array
    {
        return $this->removeSystemFields($paymentMethod);
    }
}
