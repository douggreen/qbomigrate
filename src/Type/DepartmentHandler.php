<?php

/**
 * Handler for Departments.
 */

declare(strict_types=1);

namespace QboMigrate\Type;

/**
 * Handles export and import of QBO Departments.
 *
 * Departments (also called Locations) are used for
 * tracking by physical location or business unit.
 */
class DepartmentHandler extends TypeHandler
{
    use HierarchicalTrait;

    protected const TYPE = 'Department';
    protected const DISPLAY_NAME = 'Departments';
    protected const DEPENDS_ON = [];

    /**
     * Prepare department data for import.
     *
     * @param array $department The source department data.
     * @param array $idMaps Map of old IDs to new IDs.
     * @return array The prepared department data.
     */
    public function prepareForImport(array $department, array $idMaps = []): array
    {
        $department = $this->removeSystemFields($department);
        return $this->updateParentRef($department, $idMaps['Department'] ?? []);
    }
}
