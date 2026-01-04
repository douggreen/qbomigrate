<?php

/**
 * Import orchestrator.
 */

declare(strict_types=1);

namespace QboMigrate\Import;

use QboMigrate\Client\QuickBooksClient;
use QboMigrate\Type\TypeHandler;
use ReflectionClass;

/**
 * Orchestrates the import of all types to QBO.
 */
class Importer
{
    /**
     * The destination QuickBooks client.
     */
    protected QuickBooksClient $client;

    /**
     * The ID mapper.
     */
    protected IdMapper $idMapper;

    /**
     * The source export directory.
     */
    protected string $exportDir;

    /**
     * The data directory.
     */
    protected string $dataDir;

    /**
     * Type handlers in import order.
     *
     * @var TypeHandler[]
     */
    protected array $handlers = [];

    /**
     * Whether to run in dry-run mode.
     */
    protected bool $dryRun = FALSE;

    /**
     * Constructor.
     *
     * @param QuickBooksClient $client The destination QuickBooks client.
     * @param string $sourceRealmId The source realm ID (for loading exports).
     * @param string|null $dataDir The data directory path.
     */
    public function __construct(
        QuickBooksClient $client,
        string $sourceRealmId,
        ?string $dataDir = NULL
    ) {
        $this->client = $client;
        $this->dataDir = $dataDir ?? dirname(__DIR__, 2) . '/data';
        $this->exportDir = $this->dataDir . '/export/' . $sourceRealmId;

        if (!is_dir($this->exportDir)) {
            throw new \RuntimeException("Export directory not found: {$this->exportDir}");
        }

        $this->idMapper = new IdMapper($sourceRealmId, $this->dataDir);
        $this->discoverHandlers();
    }

    /**
     * Set dry-run mode.
     *
     * @param bool $dryRun Whether to run in dry-run mode.
     */
    public function setDryRun(bool $dryRun): void
    {
        $this->dryRun = $dryRun;
    }

    /**
     * Discover and initialize type handlers.
     *
     * Handlers are sorted by dependency order using topological sort.
     */
    protected function discoverHandlers(): void
    {
        $typeDir = dirname(__DIR__) . '/Type';
        $handlersMap = [];
        $dependencies = [];

        foreach (glob("{$typeDir}/*Handler.php") as $file) {
            $className = 'QboMigrate\\Type\\' . basename($file, '.php');

            if (!class_exists($className)) {
                continue;
            }

            $reflection = new ReflectionClass($className);
            if ($reflection->isAbstract()) {
                continue;
            }

            if (!$reflection->hasConstant('TYPE')) {
                continue;
            }

            $type = $reflection->getConstant('TYPE');
            if ($type === NULL || $type === '') {
                continue;
            }

            $handler = $reflection->newInstance($this->client, $this->dataDir);
            $handlersMap[$type] = $handler;

            $dependencies[$type] = $reflection->hasConstant('DEPENDS_ON')
                ? $reflection->getConstant('DEPENDS_ON')
                : [];
        }

        $sorted = $this->topologicalSort($handlersMap, $dependencies);

        foreach ($sorted as $type) {
            $this->handlers[$type] = $handlersMap[$type];
        }
    }

    /**
     * Perform topological sort on handlers based on dependencies.
     *
     * @param array $handlersMap Map of type to handler.
     * @param array $dependencies Map of type to array of dependencies.
     * @return array Sorted list of types.
     */
    protected function topologicalSort(array $handlersMap, array $dependencies): array
    {
        $sorted = [];
        $visited = [];
        $visiting = [];

        $visit = function (string $type) use (&$visit, &$sorted, &$visited, &$visiting, $handlersMap, $dependencies): void {
            if (isset($visited[$type])) {
                return;
            }

            if (isset($visiting[$type])) {
                return;
            }

            $visiting[$type] = TRUE;

            foreach ($dependencies[$type] ?? [] as $dep) {
                if (isset($handlersMap[$dep])) {
                    $visit($dep);
                }
            }

            unset($visiting[$type]);
            $visited[$type] = TRUE;
            $sorted[] = $type;
        };

        foreach (array_keys($handlersMap) as $type) {
            $visit($type);
        }

        return $sorted;
    }

    /**
     * Get the ID mapper.
     *
     * @return IdMapper The ID mapper.
     */
    public function getIdMapper(): IdMapper
    {
        return $this->idMapper;
    }

    /**
     * Get all handlers.
     *
     * @return TypeHandler[] The handlers keyed by type.
     */
    public function getHandlers(): array
    {
        return $this->handlers;
    }

    /**
     * Get a specific handler.
     *
     * @param string $type The type.
     * @return TypeHandler|null The handler or NULL if not found.
     */
    public function getHandler(string $type): ?TypeHandler
    {
        return $this->handlers[$type] ?? NULL;
    }

    /**
     * Get list of available types.
     *
     * @return string[] Type names in import order.
     */
    public function getTypes(): array
    {
        return array_keys($this->handlers);
    }

    /**
     * Load exported records for a type.
     *
     * @param string $type The type.
     * @return array The records.
     */
    public function loadExport(string $type): array
    {
        $path = $this->exportDir . '/' . strtolower($type) . '.json';

        if (!file_exists($path)) {
            return [];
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
     * Check if export exists for a type.
     *
     * @param string $type The type.
     * @return bool TRUE if export exists.
     */
    public function hasExport(string $type): bool
    {
        $path = $this->exportDir . '/' . strtolower($type) . '.json';
        return file_exists($path);
    }

    /**
     * Import all types.
     *
     * @param callable|null $progressCallback Callback for progress updates.
     *        Receives: (string $type, string $status, int $count, ?string $message)
     * @return array Import results keyed by type.
     */
    public function importAll(?callable $progressCallback = NULL): array
    {
        $results = [];

        foreach ($this->handlers as $type => $handler) {
            if (!$this->hasExport($type)) {
                $results[$type] = [
                    'success' => TRUE,
                    'skipped' => TRUE,
                    'reason' => 'No export file',
                ];
                continue;
            }

            $results[$type] = $this->importType($type, $progressCallback);
        }

        return $results;
    }

    /**
     * Import a specific type.
     *
     * @param string $type The type to import.
     * @param callable|null $progressCallback Callback for progress updates.
     * @return array Import result.
     */
    public function importType(string $type, ?callable $progressCallback = NULL): array
    {
        $handler = $this->getHandler($type);
        if ($handler === NULL) {
            return [
                'success' => FALSE,
                'error' => "Unknown type: {$type}",
            ];
        }

        if (!$this->hasExport($type)) {
            return [
                'success' => FALSE,
                'error' => "No export file for {$type}",
            ];
        }

        if ($progressCallback) {
            $progressCallback($type, 'starting', 0, NULL);
        }

        $records = $this->loadExport($type);
        $idMaps = $this->idMapper->getAll();

        $imported = 0;
        $skipped = 0;
        $failed = 0;
        $errors = [];

        foreach ($records as $record) {
            $oldId = $record['Id'] ?? NULL;

            if ($oldId === NULL) {
                $failed++;
                $errors[] = "Record missing Id field";
                continue;
            }

            // Skip if already imported.
            if ($this->idMapper->has($type, $oldId)) {
                $skipped++;
                continue;
            }

            // Check for duplicates using handler logic.
            if (method_exists($handler, 'isDuplicate') && $handler->isDuplicate($record)) {
                $skipped++;
                if ($progressCallback) {
                    $progressCallback($type, 'duplicate', $imported + $skipped, NULL);
                }
                continue;
            }

            // Prepare for import.
            $prepared = $handler->prepareForImport($record, $idMaps);

            if ($this->dryRun) {
                $imported++;
                if ($progressCallback) {
                    $progressCallback($type, 'dry-run', $imported + $skipped, NULL);
                }
                continue;
            }

            // Create in destination.
            try {
                $created = $this->client->create($type, $prepared);
                $newId = $created['Id'] ?? NULL;

                if ($newId !== NULL) {
                    $this->idMapper->set($type, $oldId, $newId);
                    // Refresh idMaps for subsequent records.
                    $idMaps = $this->idMapper->getAll();
                    $imported++;

                    if ($progressCallback) {
                        $progressCallback($type, 'imported', $imported + $skipped, NULL);
                    }
                }
                else {
                    $failed++;
                    $errors[] = "Created record but no Id returned for {$oldId}";
                }
            }
            catch (\Exception $e) {
                $failed++;
                $errors[] = "Failed to import {$oldId}: " . $e->getMessage();

                if ($progressCallback) {
                    $progressCallback($type, 'error', $imported + $skipped, $e->getMessage());
                }
            }
        }

        // Signal completion.
        if ($progressCallback) {
            $progressCallback($type, 'complete', $imported, NULL);
        }

        return [
            'success' => $failed === 0,
            'imported' => $imported,
            'skipped' => $skipped,
            'failed' => $failed,
            'total' => count($records),
            'errors' => $errors,
        ];
    }

    /**
     * Get import status for all types.
     *
     * @return array Status for each type.
     */
    public function getImportStatus(): array
    {
        $status = [];

        foreach ($this->handlers as $type => $handler) {
            $exportPath = $this->exportDir . '/' . strtolower($type) . '.json';
            $hasExport = file_exists($exportPath);
            $exportCount = 0;

            if ($hasExport) {
                $records = $this->loadExport($type);
                $exportCount = count($records);
            }

            $status[$type] = [
                'displayName' => $handler->getDisplayName(),
                'hasExport' => $hasExport,
                'exportCount' => $exportCount,
                'mappedCount' => $this->idMapper->count($type),
            ];
        }

        return $status;
    }
}
