<?php

/**
 * Handler for Customers.
 */

declare(strict_types=1);

namespace QboMigrate\Type;

/**
 * Handles export and import of QBO Customers.
 */
class CustomerHandler extends TypeHandler
{
    use HierarchicalTrait;

    protected const TYPE = 'Customer';
    protected const DISPLAY_NAME = 'Customers';
    protected const DEPENDS_ON = ['PaymentMethod', 'Term'];

    /**
     * Find a customer by display name.
     *
     * @param string $displayName The display name.
     * @return array|null The customer or NULL if not found.
     */
    public function findByDisplayName(string $displayName): ?array
    {
        $escaped = str_replace("'", "\\'", $displayName);
        $results = $this->queryAll("DisplayName = '{$escaped}'");
        return $results[0] ?? NULL;
    }

    /**
     * Find a customer by email.
     *
     * @param string $email The email address.
     * @return array|null The customer or NULL if not found.
     */
    public function findByEmail(string $email): ?array
    {
        $escaped = str_replace("'", "\\'", $email);
        $results = $this->queryAll("PrimaryEmailAddr = '{$escaped}'");
        return $results[0] ?? NULL;
    }

    /**
     * Prepare customer data for import.
     *
     * @param array $customer The source customer data.
     * @param array $idMaps Map of old IDs to new IDs.
     * @return array The prepared customer data.
     */
    public function prepareForImport(array $customer, array $idMaps = []): array
    {
        $customer = $this->removeSystemFields($customer, ['Balance', 'BalanceWithJobs']);
        $customer = $this->updateParentRef($customer, $idMaps['Customer'] ?? []);
        $customer = $this->updateRef($customer, 'PaymentMethodRef', $idMaps['PaymentMethod'] ?? []);
        $customer = $this->updateRef($customer, 'SalesTermRef', $idMaps['Term'] ?? []);

        return $customer;
    }
}
