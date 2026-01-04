<?php

/**
 * Handler for Chart of Accounts.
 */

declare(strict_types=1);

namespace QboMigrate\Type;

/**
 * Handles export and import of QBO Chart of Accounts.
 */
class AccountHandler extends TypeHandler
{
    use HierarchicalTrait;

    protected const TYPE = 'Account';
    protected const DISPLAY_NAME = 'Chart of Accounts';
    protected const DEPENDS_ON = [];

    /**
     * Get accounts organized by type.
     *
     * @return array Accounts grouped by AccountType.
     */
    public function getByAccountType(): array
    {
        $accounts = $this->queryAll();
        $byType = [];

        foreach ($accounts as $account) {
            $type = $account['AccountType'] ?? 'Other';
            $byType[$type][] = $account;
        }

        ksort($byType);
        return $byType;
    }

    /**
     * Find an account by account number.
     *
     * @param string $number The account number.
     * @return array|null The account or NULL if not found.
     */
    public function findByNumber(string $number): ?array
    {
        $escaped = str_replace("'", "\\'", $number);
        $results = $this->queryAll("AcctNum = '{$escaped}'");
        return $results[0] ?? NULL;
    }

    /**
     * Prepare account data for import.
     *
     * @param array $account The source account data.
     * @param array $idMaps Map of old IDs to new IDs.
     * @return array The prepared account data.
     */
    public function prepareForImport(array $account, array $idMaps = []): array
    {
        $account = $this->removeSystemFields($account, [
            'CurrentBalance',
            'CurrentBalanceWithSubAccounts',
        ]);

        return $this->updateParentRef($account, $idMaps['Account'] ?? []);
    }
}
