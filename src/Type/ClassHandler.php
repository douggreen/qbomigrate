<?php

/**
 * Handler for Classes.
 */

declare(strict_types=1);

namespace QboMigrate\Type;

/**
 * Handles export and import of QBO Classes.
 *
 * Classes are used for tracking income and expenses
 * across departments, locations, or other business segments.
 */
class ClassHandler extends TypeHandler
{
    use HierarchicalTrait;

    protected const TYPE = 'Class';
    protected const DISPLAY_NAME = 'Classes';
    protected const DEPENDS_ON = [];

    /**
     * Prepare class data for import.
     *
     * @param array $class The source class data.
     * @param array $idMaps Map of old IDs to new IDs.
     * @return array The prepared class data.
     */
    public function prepareForImport(array $class, array $idMaps = []): array
    {
        $class = $this->removeSystemFields($class);
        return $this->updateParentRef($class, $idMaps['Class'] ?? []);
    }
}
