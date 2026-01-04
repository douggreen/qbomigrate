<?php

/**
 * Abstract base class for type handlers.
 */

declare(strict_types=1);

namespace QboMigrate\Type;

use QboMigrate\Client\QuickBooksClient;

/**
 * Base class for handling QBO type export and import operations.
 */
abstract class TypeHandler
{
    /**
     * The QBO API type name.
     */
    protected const TYPE = '';

    /**
     * Human-readable display name.
     */
    protected const DISPLAY_NAME = '';

    /**
     * Types this handler depends on (must be imported first).
     *
     * @var string[]
     */
    protected const DEPENDS_ON = [];

    /**
     * Constructor.
     *
     * @param QuickBooksClient $client The QuickBooks client.
     * @param string|null $dataDir The data directory path.
     */
    public function __construct(
        protected QuickBooksClient $client,
        protected ?string $dataDir = NULL
    ) {
        $this->dataDir ??= dirname(__DIR__, 2) . '/data';
    }

    /**
     * Get the QBO type name.
     *
     * @return string The type (e.g., 'Customer', 'Account').
     */
    public function getType(): string
    {
        return static::TYPE;
    }

    /**
     * Get the display name for this type.
     *
     * @return string The display name (e.g., 'Customers', 'Chart of Accounts').
     */
    public function getDisplayName(): string
    {
        return static::DISPLAY_NAME ?: static::TYPE . 's';
    }

    /**
     * Get the types this handler depends on.
     *
     * @return string[] Type names that must be imported before this one.
     */
    public function getDependencies(): array
    {
        return static::DEPENDS_ON;
    }

    /**
     * Get the export directory for this client's realm.
     *
     * @return string The export directory path.
     */
    public function getExportDir(): string
    {
        $realmId = $this->client->getRealmId();
        if (empty($realmId)) {
            throw new \RuntimeException('Not authenticated. Cannot determine export directory.');
        }

        $dir = $this->dataDir . '/export/' . $realmId;
        if (!is_dir($dir)) {
            mkdir($dir, 0755, TRUE);
        }
        return $dir;
    }

    /**
     * Get the export file path for this type.
     *
     * @return string The file path.
     */
    public function getExportPath(): string
    {
        return $this->getExportDir() . '/' . strtolower($this->getType()) . '.json';
    }

    /**
     * Query all records from QBO.
     *
     * @param string $where Optional WHERE clause.
     * @return array The records.
     */
    public function queryAll(string $where = ''): array
    {
        $records = [];
        foreach ($this->client->queryAll($this->getType(), $where) as $record) {
            $records[] = $record;
        }
        return $records;
    }

    /**
     * Count records in QBO.
     *
     * @param string $where Optional WHERE clause.
     * @return int The count.
     */
    public function count(string $where = ''): int
    {
        $query = "SELECT COUNT(*) FROM {$this->getType()}";
        if (!empty($where)) {
            $query .= " WHERE {$where}";
        }
        $result = $this->client->query($query);
        return (int) ($result['QueryResponse']['totalCount'] ?? 0);
    }

    /**
     * Export all records to a JSON file.
     *
     * @param callable|null $progressCallback Optional callback for progress updates.
     * @return int The number of records exported.
     */
    public function export(?callable $progressCallback = NULL): int
    {
        $records = [];
        $count = 0;

        foreach ($this->client->queryAll($this->getType()) as $record) {
            $records[] = $this->transformForExport($record);
            $count++;

            if ($progressCallback !== NULL && $count % 100 === 0) {
                $progressCallback($count);
            }
        }

        $this->saveExport($records);

        return $count;
    }

    /**
     * Transform a record for export.
     *
     * Override this method to customize export data.
     *
     * @param array $record The raw record from QBO.
     * @return array The transformed record.
     */
    protected function transformForExport(array $record): array
    {
        $record['_exported_at'] = date('c');
        return $record;
    }

    /**
     * Save exported records to file.
     *
     * @param array $records The records to save.
     */
    protected function saveExport(array $records): void
    {
        $json = json_encode($records, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        $path = $this->getExportPath();

        if (file_put_contents($path, $json) === FALSE) {
            throw new \RuntimeException("Failed to write export file: {$path}");
        }
    }

    /**
     * Load exported records from file.
     *
     * @return array The records.
     */
    public function loadExport(): array
    {
        $path = $this->getExportPath();

        if (!file_exists($path)) {
            throw new \RuntimeException("Export file not found: {$path}");
        }

        $json = file_get_contents($path);
        if ($json === FALSE) {
            throw new \RuntimeException("Failed to read export file: {$path}");
        }

        $records = json_decode($json, TRUE);
        if (!is_array($records)) {
            throw new \RuntimeException("Invalid export file format: {$path}");
        }

        return $records;
    }

    /**
     * Check if export file exists.
     *
     * @return bool TRUE if export exists.
     */
    public function hasExport(): bool
    {
        return file_exists($this->getExportPath());
    }

    /**
     * Get export file info.
     *
     * @return array{exists: bool, path: string, count: int|null, modified: string|null} Export info.
     */
    public function getExportInfo(): array
    {
        $path = $this->getExportPath();
        $exists = file_exists($path);

        return [
            'exists' => $exists,
            'path' => $path,
            'count' => $exists ? count($this->loadExport()) : NULL,
            'modified' => $exists ? date('Y-m-d H:i:s', filemtime($path)) : NULL,
        ];
    }

    /**
     * Get only active records.
     *
     * @return array Active records.
     */
    public function getActive(): array
    {
        return $this->queryAll("Active = true");
    }

    /**
     * Find a record by name.
     *
     * @param string $name The name.
     * @return array|null The record or NULL if not found.
     */
    public function findByName(string $name): ?array
    {
        $escaped = str_replace("'", "\\'", $name);
        $results = $this->queryAll("Name = '{$escaped}'");
        return $results[0] ?? NULL;
    }

    /**
     * Update a reference field with mapped ID.
     *
     * @param array $data The data.
     * @param string $field The reference field name.
     * @param array $idMap The ID mapping for this reference type.
     * @return array The updated data.
     */
    protected function updateRef(array $data, string $field, array $idMap): array
    {
        if (isset($data[$field]['value']) && isset($idMap[$data[$field]['value']])) {
            $data[$field]['value'] = $idMap[$data[$field]['value']];
        }
        return $data;
    }

    /**
     * Remove read-only and system fields from data.
     *
     * @param array $data The data.
     * @param array $additionalFields Additional fields to remove.
     * @return array The cleaned data.
     */
    protected function removeSystemFields(array $data, array $additionalFields = []): array
    {
        $removeFields = array_merge([
            'Id',
            'SyncToken',
            'MetaData',
            'domain',
            'sparse',
            '_exported_at',
        ], $additionalFields);

        foreach ($removeFields as $field) {
            unset($data[$field]);
        }

        return $data;
    }
}
