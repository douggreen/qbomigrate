<?php

/**
 * ID mapping storage for import operations.
 */

declare(strict_types=1);

namespace QboMigrate\Import;

/**
 * Stores and retrieves old ID to new ID mappings.
 *
 * Mappings are persisted to JSON files so imports can resume after failure.
 */
class IdMapper
{
    /**
     * In-memory cache of mappings by type.
     *
     * @var array<string, array<string, string>>
     */
    protected array $mappings = [];

    /**
     * The mappings directory path.
     */
    protected string $mappingsDir;

    /**
     * Constructor.
     *
     * @param string $sourceRealmId The source realm ID.
     * @param string|null $dataDir The data directory path.
     */
    public function __construct(
        protected string $sourceRealmId,
        ?string $dataDir = NULL
    ) {
        $dataDir ??= dirname(__DIR__, 2) . '/data';
        $this->mappingsDir = $dataDir . '/mappings/' . $sourceRealmId;

        if (!is_dir($this->mappingsDir)) {
            mkdir($this->mappingsDir, 0755, TRUE);
        }

        $this->loadAll();
    }

    /**
     * Set a mapping from old ID to new ID.
     *
     * @param string $type The type (Customer, Invoice, etc.).
     * @param string $oldId The source ID.
     * @param string $newId The destination ID.
     */
    public function set(string $type, string $oldId, string $newId): void
    {
        if (!isset($this->mappings[$type])) {
            $this->mappings[$type] = [];
        }

        $this->mappings[$type][$oldId] = $newId;
        $this->save($type);
    }

    /**
     * Get the new ID for an old ID.
     *
     * @param string $type The type.
     * @param string $oldId The source ID.
     * @return string|null The destination ID or NULL if not mapped.
     */
    public function get(string $type, string $oldId): ?string
    {
        return $this->mappings[$type][$oldId] ?? NULL;
    }

    /**
     * Check if a mapping exists.
     *
     * @param string $type The type.
     * @param string $oldId The source ID.
     * @return bool TRUE if mapped.
     */
    public function has(string $type, string $oldId): bool
    {
        return isset($this->mappings[$type][$oldId]);
    }

    /**
     * Get all mappings for a type.
     *
     * @param string $type The type.
     * @return array<string, string> Old ID => new ID mappings.
     */
    public function getAllForType(string $type): array
    {
        return $this->mappings[$type] ?? [];
    }

    /**
     * Get all mappings organized by type.
     *
     * @return array<string, array<string, string>> All mappings.
     */
    public function getAll(): array
    {
        return $this->mappings;
    }

    /**
     * Get the count of mappings for a type.
     *
     * @param string $type The type.
     * @return int The count.
     */
    public function count(string $type): int
    {
        return count($this->mappings[$type] ?? []);
    }

    /**
     * Clear all mappings for a type.
     *
     * @param string $type The type.
     */
    public function clear(string $type): void
    {
        unset($this->mappings[$type]);

        $path = $this->getPath($type);
        if (file_exists($path)) {
            unlink($path);
        }
    }

    /**
     * Clear all mappings.
     */
    public function clearAll(): void
    {
        $this->mappings = [];

        foreach (glob($this->mappingsDir . '/*.json') as $file) {
            unlink($file);
        }
    }

    /**
     * Get the file path for a type's mappings.
     *
     * @param string $type The type.
     * @return string The file path.
     */
    protected function getPath(string $type): string
    {
        return $this->mappingsDir . '/' . strtolower($type) . '.json';
    }

    /**
     * Save mappings for a type to disk.
     *
     * @param string $type The type.
     */
    protected function save(string $type): void
    {
        $path = $this->getPath($type);
        $json = json_encode($this->mappings[$type] ?? [], JSON_PRETTY_PRINT);

        if (file_put_contents($path, $json) === FALSE) {
            throw new \RuntimeException("Failed to write mappings file: {$path}");
        }
    }

    /**
     * Load mappings for a type from disk.
     *
     * @param string $type The type.
     */
    protected function load(string $type): void
    {
        $path = $this->getPath($type);

        if (!file_exists($path)) {
            $this->mappings[$type] = [];
            return;
        }

        $json = file_get_contents($path);
        if ($json === FALSE) {
            throw new \RuntimeException("Failed to read mappings file: {$path}");
        }

        $data = json_decode($json, TRUE);
        if (!is_array($data)) {
            throw new \RuntimeException("Invalid mappings file format: {$path}");
        }

        $this->mappings[$type] = $data;
    }

    /**
     * Load all existing mappings from disk.
     */
    protected function loadAll(): void
    {
        foreach (glob($this->mappingsDir . '/*.json') as $file) {
            $type = ucfirst(basename($file, '.json'));
            $this->load($type);
        }
    }

    /**
     * Get summary of all mappings.
     *
     * @return array<string, int> Type => count.
     */
    public function getSummary(): array
    {
        $summary = [];
        foreach ($this->mappings as $type => $mappings) {
            $summary[$type] = count($mappings);
        }
        return $summary;
    }
}
