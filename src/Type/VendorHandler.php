<?php

/**
 * Handler for Vendors.
 */

declare(strict_types=1);

namespace QboMigrate\Type;

/**
 * Handles export and import of QBO Vendors.
 */
class VendorHandler extends TypeHandler
{
    protected const TYPE = 'Vendor';
    protected const DISPLAY_NAME = 'Vendors';
    protected const DEPENDS_ON = ['Term'];

    /**
     * Find a vendor by display name.
     *
     * @param string $displayName The display name.
     * @return array|null The vendor or NULL if not found.
     */
    public function findByDisplayName(string $displayName): ?array
    {
        $escaped = str_replace("'", "\\'", $displayName);
        $results = $this->queryAll("DisplayName = '{$escaped}'");
        return $results[0] ?? NULL;
    }

    /**
     * Prepare vendor data for import.
     *
     * @param array $vendor The source vendor data.
     * @param array $idMaps Map of old IDs to new IDs.
     * @return array The prepared vendor data.
     */
    public function prepareForImport(array $vendor, array $idMaps = []): array
    {
        $vendor = $this->removeSystemFields($vendor, ['Balance']);
        $vendor = $this->updateRef($vendor, 'TermRef', $idMaps['Term'] ?? []);

        return $vendor;
    }
}
