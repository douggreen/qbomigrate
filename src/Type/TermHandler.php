<?php

/**
 * Handler for Terms.
 */

declare(strict_types=1);

namespace QboMigrate\Type;

/**
 * Handles export and import of QBO Terms (payment terms).
 */
class TermHandler extends TypeHandler
{
    protected const TYPE = 'Term';
    protected const DISPLAY_NAME = 'Payment Terms';
    protected const DEPENDS_ON = [];

    /**
     * Prepare term data for import.
     *
     * @param array $term The source term data.
     * @param array $idMaps Map of old IDs to new IDs.
     * @return array The prepared term data.
     */
    public function prepareForImport(array $term, array $idMaps = []): array
    {
        return $this->removeSystemFields($term);
    }
}
