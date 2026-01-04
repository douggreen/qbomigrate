<?php

/**
 * Import command.
 */

declare(strict_types=1);

namespace QboMigrate\Command;

use QboMigrate\Auth\OAuthHandler;
use QboMigrate\Auth\TokenStorage;
use QboMigrate\Client\QuickBooksClient;
use QboMigrate\Export\Exporter;
use QboMigrate\Import\Importer;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Command to import data to QuickBooks Online.
 */
#[AsCommand(
    name: 'import',
    description: 'Import data to the destination QuickBooks Online account',
)]
class ImportCommand extends Command
{
    /**
     * {@inheritdoc}
     */
    protected function configure(): void
    {
        $this
            ->addArgument(
                'type',
                InputArgument::OPTIONAL,
                'The type to import (case-insensitive)'
            )
            ->addOption(
                'all',
                'a',
                InputOption::VALUE_NONE,
                'Import all types'
            )
            ->addOption(
                'source-realm',
                NULL,
                InputOption::VALUE_REQUIRED,
                'The source realm ID (directory name in data/export/)'
            )
            ->addOption(
                'status',
                's',
                InputOption::VALUE_NONE,
                'Show import status without importing'
            )
            ->addOption(
                'dry-run',
                NULL,
                InputOption::VALUE_NONE,
                'Validate import without creating records'
            )
            ->setHelp(<<<'HELP'
The <info>import</info> command imports data to the destination QBO account.

<info>Import all types:</info>
    <comment>%command.full_name% --all</comment>

<info>Import specific type (dependencies are imported automatically):</info>
    <comment>%command.full_name% customer</comment>
    <comment>%command.full_name% invoice</comment>

<info>Dry run (validate without importing):</info>
    <comment>%command.full_name% --all --dry-run</comment>

<info>Check import status:</info>
    <comment>%command.full_name% --status</comment>

<info>Available types (in dependency order):</info>
  account, paymentmethod, term, taxcode     (no dependencies)
  customer        (depends on: paymentmethod, term)
  vendor          (depends on: term)
  class, department                          (no dependencies)
  item            (depends on: account)
  invoice         (depends on: customer, item, account, term, class, department, taxcode)
  bill            (depends on: vendor, item, account, term, class, department)
  estimate        (depends on: customer, item, account, term, class, department, taxcode)
  salesreceipt    (depends on: customer, item, account, paymentmethod, class, department, taxcode)
  journalentry    (depends on: account, customer, vendor, class, department)
  payment         (depends on: customer, invoice, account, paymentmethod, class)
  attachable      (depends on: invoice, bill, estimate, salesreceipt, journalentry, payment, customer, vendor)

Source realm is auto-detected if only one export exists. Use --source-realm to specify.
HELP
            );
    }

    /**
     * {@inheritdoc}
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        // Check destination authentication.
        $tokenStorage = new TokenStorage();
        if (!$tokenStorage->hasToken('dest')) {
            $io->error("Not authenticated with destination account. Run 'qbomigrate auth dest' first.");
            return Command::FAILURE;
        }

        // Get source realm ID.
        $sourceRealmId = $input->getOption('source-realm');
        if (empty($sourceRealmId)) {
            $sourceRealmId = $this->detectSourceRealm($io);
            if ($sourceRealmId === NULL) {
                return Command::FAILURE;
            }
        }

        // Use sandbox flag from token storage (set during auth).
        $sandbox = $tokenStorage->isSandbox('dest');

        try {
            $oauth = new OAuthHandler('dest', $tokenStorage);
            $client = new QuickBooksClient($oauth, NULL, $sandbox);
            $importer = new Importer($client, $sourceRealmId);

            // Show destination company.
            $companyInfo = $client->getCompanyInfo();
            $companyName = $companyInfo['CompanyName'] ?? 'Unknown';
            $realmId = $client->getRealmId();
            $io->note("Importing to: {$companyName} ({$realmId})");

            if ($input->getOption('dry-run')) {
                $importer->setDryRun(TRUE);
                $io->note('Running in dry-run mode. No records will be created.');
            }
        }
        catch (\Exception $e) {
            $io->error($e->getMessage());
            return Command::FAILURE;
        }

        // Handle --status option.
        if ($input->getOption('status')) {
            return $this->showStatus($io, $importer);
        }

        // Determine what to import.
        $importAll = (bool) $input->getOption('all');
        $type = $input->getArgument('type');

        if ($importAll) {
            return $this->importAll($io, $importer);
        }

        if ($type === NULL) {
            $io->error("Specify a type to import, or use --all to import everything.");
            $io->note("Available types: " . strtolower(implode(', ', $importer->getTypes())));
            return Command::FAILURE;
        }

        return $this->importWithDependencies($io, $importer, $type);
    }

    /**
     * Find handler by case-insensitive type name.
     *
     * @param Importer $importer The importer.
     * @param string $type The type name (case-insensitive).
     * @return string|null The canonical type name or NULL if not found.
     */
    protected function resolveType(Importer $importer, string $type): ?string
    {
        $typeLower = strtolower($type);
        foreach ($importer->getTypes() as $canonicalType) {
            if (strtolower($canonicalType) === $typeLower) {
                return $canonicalType;
            }
        }
        return NULL;
    }

    /**
     * Detect the source realm ID from existing exports.
     *
     * @param SymfonyStyle $io The styled I/O.
     * @return string|null The realm ID or NULL if none found.
     */
    protected function detectSourceRealm(SymfonyStyle $io): ?string
    {
        $exportDir = dirname(__DIR__, 2) . '/data/export';

        if (!is_dir($exportDir)) {
            $io->error("No exports found. Run 'qbomigrate export' first.");
            return NULL;
        }

        $realms = [];
        foreach (scandir($exportDir) as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            if (is_dir($exportDir . '/' . $entry)) {
                $realms[] = $entry;
            }
        }

        if (empty($realms)) {
            $io->error("No exports found. Run 'qbomigrate export' first.");
            return NULL;
        }

        if (count($realms) === 1) {
            $realmId = $realms[0];
            $displayName = $this->getRealmDisplayName($realmId);
            $io->note("Using source: {$displayName}");
            return $realmId;
        }

        // Multiple realms - let user choose.
        $choices = [];
        foreach ($realms as $realmId) {
            $displayName = $this->getRealmDisplayName($realmId);
            $choices[$realmId] = $displayName;
        }

        $selected = $io->choice('Select source company to import from', array_values($choices));

        // Find the realm ID for the selected display name.
        return array_search($selected, $choices, TRUE) ?: NULL;
    }

    /**
     * Get display name for a realm (company name + realm ID).
     *
     * @param string $realmId The realm ID.
     * @return string The display name.
     */
    protected function getRealmDisplayName(string $realmId): string
    {
        $metadata = Exporter::loadMetadata($realmId);

        if ($metadata !== NULL && !empty($metadata['companyName'])) {
            return "{$metadata['companyName']} ({$realmId})";
        }

        return "Unknown Company ({$realmId})";
    }

    /**
     * Show import status.
     *
     * @param SymfonyStyle $io The styled I/O.
     * @param Importer $importer The importer.
     * @return int The exit code.
     */
    protected function showStatus(SymfonyStyle $io, Importer $importer): int
    {
        $io->title('Import Status');

        $status = $importer->getImportStatus();
        $rows = [];

        foreach ($status as $type => $info) {
            $progress = '-';
            if ($info['hasExport'] && $info['exportCount'] > 0) {
                $progress = "{$info['mappedCount']}/{$info['exportCount']}";
            }

            $rows[] = [
                $info['displayName'],
                $info['hasExport'] ? 'Yes' : 'No',
                $info['exportCount'] ?: '-',
                $info['mappedCount'] ?: '-',
                $progress,
            ];
        }

        $io->table(
            ['Type', 'Exported', 'Export Count', 'Imported', 'Progress'],
            $rows
        );

        // Show mapping summary.
        $idMapper = $importer->getIdMapper();
        $summary = $idMapper->getSummary();
        if (!empty($summary)) {
            $io->section('ID Mappings');
            foreach ($summary as $type => $count) {
                $io->writeln("  {$type}: {$count}");
            }
        }

        return Command::SUCCESS;
    }

    /**
     * Import all types.
     *
     * @param SymfonyStyle $io The styled I/O.
     * @param Importer $importer The importer.
     * @return int The exit code.
     */
    protected function importAll(SymfonyStyle $io, Importer $importer): int
    {
        $io->title('Importing All Types');

        $results = $importer->importAll(function ($type, $status, $count, $message) use ($io) {
            switch ($status) {
                case 'starting':
                    $io->write("  Importing {$type}... ");
                    break;
                case 'complete':
                    $io->writeln("<info>{$count} imported</info>");
                    break;
                case 'imported':
                case 'duplicate':
                case 'dry-run':
                    // Progress updates - do nothing, wait for completion.
                    break;
                case 'error':
                    // Errors logged at end.
                    break;
            }
        });

        // Show results.
        $io->newLine();

        $totalImported = 0;
        $totalSkipped = 0;
        $totalFailed = 0;
        $hasErrors = FALSE;

        foreach ($results as $type => $result) {
            if (isset($result['skipped']) && $result['skipped']) {
                $reason = $result['reason'] ?? 'No export file';
                $io->writeln("  {$type}: <comment>skipped ({$reason})</comment>");
                continue;
            }

            $imported = $result['imported'] ?? 0;
            $skipped = $result['skipped'] ?? 0;
            $failed = $result['failed'] ?? 0;

            $totalImported += $imported;
            $totalSkipped += $skipped;
            $totalFailed += $failed;

            if ($result['success']) {
                $io->writeln("  {$type}: <info>{$imported} imported</info>, {$skipped} skipped");
            }
            else {
                $hasErrors = TRUE;
                $io->writeln("  {$type}: <error>{$failed} failed</error>, {$imported} imported, {$skipped} skipped");
                foreach ($result['errors'] ?? [] as $error) {
                    $io->writeln("    <error>- {$error}</error>");
                }
            }
        }

        $io->newLine();

        if (!$hasErrors) {
            $io->success("Import complete: {$totalImported} imported, {$totalSkipped} skipped.");
        }
        else {
            $io->warning("Import completed with errors: {$totalImported} imported, {$totalSkipped} skipped, {$totalFailed} failed.");
        }

        return $hasErrors ? Command::FAILURE : Command::SUCCESS;
    }

    /**
     * Import a type and its dependencies.
     *
     * @param SymfonyStyle $io The styled I/O.
     * @param Importer $importer The importer.
     * @param string $type The type (case-insensitive).
     * @return int The exit code.
     */
    protected function importWithDependencies(SymfonyStyle $io, Importer $importer, string $type): int
    {
        $canonicalType = $this->resolveType($importer, $type);

        if ($canonicalType === NULL) {
            $io->error("Unknown type: {$type}");
            $io->note("Available types: " . strtolower(implode(', ', $importer->getTypes())));
            return Command::FAILURE;
        }

        // Get all types to import (dependencies + requested type).
        $typesToImport = $this->getTypesWithDependencies($importer, $canonicalType);

        // Filter to only types with exports.
        $typesToImport = array_filter($typesToImport, fn($t) => $importer->hasExport($t));

        if (empty($typesToImport)) {
            $io->error("No export file for {$canonicalType}. Run 'qbomigrate export {$canonicalType}' first.");
            return Command::FAILURE;
        }

        if (count($typesToImport) === 1) {
            $io->title("Importing {$canonicalType}");
        }
        else {
            $io->title("Importing {$canonicalType} with dependencies");
            $io->note("Will import: " . implode(', ', $typesToImport));
        }

        $totalImported = 0;
        $totalSkipped = 0;
        $totalFailed = 0;

        foreach ($typesToImport as $importType) {
            $io->write("  Importing {$importType}... ");

            $result = $importer->importType($importType, function ($t, $status, $count, $message) use ($io) {
                if ($status === 'complete') {
                    $io->writeln("<info>{$count} imported</info>");
                }
            });

            if (!$result['success']) {
                $totalFailed += $result['failed'] ?? 0;
                foreach ($result['errors'] ?? [] as $error) {
                    $io->writeln("    <error>- {$error}</error>");
                }
            }

            $totalImported += $result['imported'] ?? 0;
            $totalSkipped += $result['skipped'] ?? 0;
        }

        $io->newLine();

        if ($totalFailed === 0) {
            $io->success("Import complete: {$totalImported} imported, {$totalSkipped} skipped.");
            return Command::SUCCESS;
        }

        $io->warning("Import completed with errors: {$totalImported} imported, {$totalSkipped} skipped, {$totalFailed} failed.");
        return Command::FAILURE;
    }

    /**
     * Get a type and all its dependencies in import order.
     *
     * @param Importer $importer The importer.
     * @param string $type The type.
     * @return string[] Types to import in order.
     */
    protected function getTypesWithDependencies(Importer $importer, string $type): array
    {
        $allTypes = $importer->getTypes();
        $needed = [];

        // Recursively collect dependencies.
        $collect = function (string $t) use (&$collect, &$needed, $importer): void {
            if (in_array($t, $needed, TRUE)) {
                return;
            }

            $handler = $importer->getHandler($t);
            if ($handler === NULL) {
                return;
            }

            // Collect dependencies first.
            foreach ($handler->getDependencies() as $dep) {
                $collect($dep);
            }

            $needed[] = $t;
        };

        $collect($type);

        // Return in proper dependency order (filter allTypes to only include needed).
        return array_values(array_filter($allTypes, fn($t) => in_array($t, $needed, TRUE)));
    }
}
