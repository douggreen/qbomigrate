<?php

/**
 * Export orchestrator.
 */

declare(strict_types=1);

namespace QboMigrate\Export;

use QboMigrate\Client\QuickBooksClient;
use QboMigrate\Type\TypeHandler;
use ReflectionClass;

/**
 * Orchestrates the export of all types from QBO.
 */
class Exporter
{
    /**
     * The QuickBooks client.
     */
    protected QuickBooksClient $client;

    /**
     * The data directory.
     */
    protected string $dataDir;

    /**
     * Type handlers in export order.
     *
     * @var TypeHandler[]
     */
    protected array $handlers = [];

    /**
     * Constructor.
     *
     * @param QuickBooksClient $client The QuickBooks client.
     * @param string|null $dataDir The data directory path.
     */
    public function __construct(QuickBooksClient $client, ?string $dataDir = NULL)
    {
        $this->client = $client;
        $this->dataDir = $dataDir ?? dirname(__DIR__, 2) . '/data';

        $this->discoverHandlers();
    }

    /**
     * Discover and initialize type handlers from the Type directory.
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

            // Skip if class doesn't exist.
            if (!class_exists($className)) {
                continue;
            }

            $reflection = new ReflectionClass($className);
            if ($reflection->isAbstract()) {
                continue;
            }

            // Get type from class constant.
            if (!$reflection->hasConstant('TYPE')) {
                continue;
            }

            $type = $reflection->getConstant('TYPE');
            if ($type === NULL || $type === '') {
                continue;
            }

            $handler = $reflection->newInstance($this->client, $this->dataDir);
            $handlersMap[$type] = $handler;

            // Get dependencies from DEPENDS_ON constant.
            $dependencies[$type] = $reflection->hasConstant('DEPENDS_ON')
                ? $reflection->getConstant('DEPENDS_ON')
                : [];
        }

        // Topological sort based on dependencies.
        $sorted = $this->topologicalSort($handlersMap, $dependencies);

        // Build handlers array in sorted order.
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
                // Circular dependency detected - skip.
                return;
            }

            $visiting[$type] = TRUE;

            // Visit dependencies first.
            foreach ($dependencies[$type] ?? [] as $dep) {
                if (isset($handlersMap[$dep])) {
                    $visit($dep);
                }
            }

            unset($visiting[$type]);
            $visited[$type] = TRUE;
            $sorted[] = $type;
        };

        // Visit each handler.
        foreach (array_keys($handlersMap) as $type) {
            $visit($type);
        }

        return $sorted;
    }

    /**
     * Get all available type handlers.
     *
     * @return TypeHandler[] The handlers keyed by type.
     */
    public function getHandlers(): array
    {
        return $this->handlers;
    }

    /**
     * Get a specific type handler.
     *
     * @param string $type The type.
     * @return TypeHandler|null The handler or NULL if not found.
     */
    public function getHandler(string $type): ?TypeHandler
    {
        return $this->handlers[$type] ?? NULL;
    }

    /**
     * Export all types.
     *
     * @param callable|null $progressCallback Callback for progress updates.
     *        Receives: (string $type, string $status, int $count)
     * @return array Export results keyed by type.
     */
    public function exportAll(?callable $progressCallback = NULL): array
    {
        $results = [];

        foreach ($this->handlers as $type => $handler) {
            if ($progressCallback) {
                $progressCallback($type, 'starting', 0);
            }

            try {
                $count = $handler->export(function ($exported) use ($progressCallback, $type) {
                    if ($progressCallback) {
                        $progressCallback($type, 'exporting', $exported);
                    }
                });

                $results[$type] = [
                    'success' => TRUE,
                    'count' => $count,
                    'path' => $handler->getExportPath(),
                ];

                if ($progressCallback) {
                    $progressCallback($type, 'complete', $count);
                }
            }
            catch (\Exception $e) {
                $results[$type] = [
                    'success' => FALSE,
                    'error' => $e->getMessage(),
                ];

                if ($progressCallback) {
                    $progressCallback($type, 'error', 0);
                }
            }
        }

        return $results;
    }

    /**
     * Export a specific type.
     *
     * @param string $type The type to export.
     * @param callable|null $progressCallback Callback for progress updates.
     * @return array Export result.
     */
    public function exportType(string $type, ?callable $progressCallback = NULL): array
    {
        $handler = $this->getHandler($type);

        if ($handler === NULL) {
            return [
                'success' => FALSE,
                'error' => "Unknown type: {$type}",
            ];
        }

        try {
            $count = $handler->export($progressCallback);

            return [
                'success' => TRUE,
                'count' => $count,
                'path' => $handler->getExportPath(),
            ];
        }
        catch (\Exception $e) {
            return [
                'success' => FALSE,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Get export status for all types.
     *
     * @return array Status for each type.
     */
    public function getExportStatus(): array
    {
        $status = [];

        foreach ($this->handlers as $type => $handler) {
            $status[$type] = $handler->getExportInfo();
            $status[$type]['displayName'] = $handler->getDisplayName();
        }

        return $status;
    }

    /**
     * Get list of available types.
     *
     * @return string[] Type names.
     */
    public function getTypes(): array
    {
        return array_keys($this->handlers);
    }

    /**
     * Get the export directory for the current realm.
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
     * Save export metadata (company info, export date).
     *
     * Call this after exporting to record company information.
     */
    public function saveMetadata(): void
    {
        $companyInfo = $this->client->getCompanyInfo();

        $metadata = [
            'realmId' => $this->client->getRealmId(),
            'companyName' => $companyInfo['CompanyName'] ?? 'Unknown',
            'legalName' => $companyInfo['LegalName'] ?? NULL,
            'exportedAt' => date('c'),
        ];

        $path = $this->getExportDir() . '/_metadata.json';
        $json = json_encode($metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        if (file_put_contents($path, $json) === FALSE) {
            throw new \RuntimeException("Failed to write metadata file: {$path}");
        }
    }

    /**
     * Load metadata for a specific realm's export.
     *
     * @param string $realmId The realm ID.
     * @return array|null The metadata or NULL if not found.
     */
    public static function loadMetadata(string $realmId, ?string $dataDir = NULL): ?array
    {
        $dataDir ??= dirname(__DIR__, 2) . '/data';
        $path = $dataDir . '/export/' . $realmId . '/_metadata.json';

        if (!file_exists($path)) {
            return NULL;
        }

        $json = file_get_contents($path);
        if ($json === FALSE) {
            return NULL;
        }

        return json_decode($json, TRUE);
    }
}
