<?php

/**
 * Trait for hierarchical type handlers.
 */

declare(strict_types=1);

namespace QboMigrate\Type;

/**
 * Trait for types that have parent-child hierarchies.
 *
 * Used by Account, Class, Department, and Item handlers.
 */
trait HierarchicalTrait
{
    /**
     * Get records sorted for import (parents before children).
     *
     * @return array Records sorted for import.
     */
    public function getSortedForImport(): array
    {
        $records = $this->hasExport() ? $this->loadExport() : $this->queryAll();

        $parents = [];
        $children = [];

        foreach ($records as $record) {
            if (isset($record['ParentRef'])) {
                $children[] = $record;
            }
            else {
                $parents[] = $record;
            }
        }

        // Sort parents by name for consistent ordering.
        usort($parents, fn($a, $b) => ($a['Name'] ?? '') <=> ($b['Name'] ?? ''));

        // Sort children by parent, then by name.
        usort($children, function ($a, $b) {
            $parentA = $a['ParentRef']['value'] ?? '';
            $parentB = $b['ParentRef']['value'] ?? '';
            if ($parentA !== $parentB) {
                return $parentA <=> $parentB;
            }
            return ($a['Name'] ?? '') <=> ($b['Name'] ?? '');
        });

        return array_merge($parents, $children);
    }

    /**
     * Update parent reference with mapped ID.
     *
     * @param array $data The data.
     * @param array $idMap Map of old IDs to new IDs.
     * @return array The updated data.
     */
    protected function updateParentRef(array $data, array $idMap): array
    {
        if (isset($data['ParentRef']['value']) && isset($idMap[$data['ParentRef']['value']])) {
            $data['ParentRef']['value'] = $idMap[$data['ParentRef']['value']];
        }
        return $data;
    }
}
