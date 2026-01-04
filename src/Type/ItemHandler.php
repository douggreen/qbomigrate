<?php

/**
 * Handler for Items (Products and Services).
 */

declare(strict_types=1);

namespace QboMigrate\Type;

/**
 * Handles export and import of QBO Items.
 */
class ItemHandler extends TypeHandler
{
    use HierarchicalTrait;

    protected const TYPE = 'Item';
    protected const DISPLAY_NAME = 'Items (Products & Services)';
    protected const DEPENDS_ON = ['Account'];

    /**
     * Get items by item type.
     *
     * @param string $itemType The item type (Service, Inventory, NonInventory, etc.).
     * @return array Items of the specified type.
     */
    public function getByItemType(string $itemType): array
    {
        $escaped = str_replace("'", "\\'", $itemType);
        return $this->queryAll("Type = '{$escaped}'");
    }

    /**
     * Prepare item data for import.
     *
     * @param array $item The source item data.
     * @param array $idMaps Map of old IDs to new IDs.
     * @return array The prepared item data.
     */
    public function prepareForImport(array $item, array $idMaps = []): array
    {
        $item = $this->removeSystemFields($item, ['QtyOnHand']);
        $item = $this->updateParentRef($item, $idMaps['Item'] ?? []);

        // Update account references.
        $item = $this->updateRef($item, 'IncomeAccountRef', $idMaps['Account'] ?? []);
        $item = $this->updateRef($item, 'ExpenseAccountRef', $idMaps['Account'] ?? []);
        $item = $this->updateRef($item, 'AssetAccountRef', $idMaps['Account'] ?? []);

        return $item;
    }
}
