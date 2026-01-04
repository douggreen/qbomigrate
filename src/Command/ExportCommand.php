<?php

/**
 * Export command.
 */

declare(strict_types=1);

namespace QboMigrate\Command;

use QboMigrate\Auth\OAuthHandler;
use QboMigrate\Auth\TokenStorage;
use QboMigrate\Client\QuickBooksClient;
use QboMigrate\Export\Exporter;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Command to export data from QuickBooks Online.
 */
#[AsCommand(
    name: 'export',
    description: 'Export data from the source QuickBooks Online account',
)]
class ExportCommand extends Command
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
                'The type to export (case-insensitive)'
            )
            ->addOption(
                'all',
                'a',
                InputOption::VALUE_NONE,
                'Export all types'
            )
            ->addOption(
                'status',
                's',
                InputOption::VALUE_NONE,
                'Show export status without exporting'
            )
            ->setHelp(<<<'HELP'
The <info>export</info> command exports data from the source QBO account.

<info>Export all types:</info>
    <comment>%command.full_name% --all</comment>

<info>Export specific type (dependencies are exported automatically):</info>
    <comment>%command.full_name% customer</comment>
    <comment>%command.full_name% invoice</comment>

<info>Check export status:</info>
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

Exported data is saved to the data/export/{realmId}/ directory as JSON files.
HELP
            );
    }

    /**
     * {@inheritdoc}
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        // Check authentication.
        $tokenStorage = new TokenStorage();
        if (!$tokenStorage->hasToken('source')) {
            $io->error("Not authenticated with source account. Run 'qbomigrate auth source' first.");
            return Command::FAILURE;
        }

        // Use sandbox flag from token storage (set during auth).
        $sandbox = $tokenStorage->isSandbox('source');

        try {
            $oauth = new OAuthHandler('source', $tokenStorage);
            $client = new QuickBooksClient($oauth, NULL, $sandbox);
        }
        catch (\Exception $e) {
            $io->error($e->getMessage());
            return Command::FAILURE;
        }

        $exporter = new Exporter($client);

        // Show which company we're exporting from.
        $companyInfo = $client->getCompanyInfo();
        $companyName = $companyInfo['CompanyName'] ?? 'Unknown';
        $realmId = $client->getRealmId();
        $io->note("Exporting from: {$companyName} ({$realmId})");

        // Handle --status option.
        if ($input->getOption('status')) {
            return $this->showStatus($io, $exporter);
        }

        // Determine what to export.
        $exportAll = (bool) $input->getOption('all');
        $type = $input->getArgument('type');

        if ($exportAll) {
            return $this->exportAll($io, $exporter);
        }

        if ($type === NULL) {
            $io->error("Specify a type to export, or use --all to export everything.");
            $io->note("Available types: " . strtolower(implode(', ', $exporter->getTypes())));
            return Command::FAILURE;
        }

        return $this->exportWithDependencies($io, $exporter, $type);
    }

    /**
     * Find handler by case-insensitive type name.
     *
     * @param Exporter $exporter The exporter.
     * @param string $type The type name (case-insensitive).
     * @return string|null The canonical type name or NULL if not found.
     */
    protected function resolveType(Exporter $exporter, string $type): ?string
    {
        $typeLower = strtolower($type);
        foreach ($exporter->getTypes() as $canonicalType) {
            if (strtolower($canonicalType) === $typeLower) {
                return $canonicalType;
            }
        }
        return NULL;
    }

    /**
     * Show export status.
     *
     * @param SymfonyStyle $io The styled I/O.
     * @param Exporter $exporter The exporter.
     * @return int The exit code.
     */
    protected function showStatus(SymfonyStyle $io, Exporter $exporter): int
    {
        $io->title('Export Status');

        $status = $exporter->getExportStatus();
        $rows = [];

        foreach ($status as $type => $info) {
            $rows[] = [
                $info['displayName'],
                $info['exists'] ? 'Yes' : 'No',
                $info['count'] ?? '-',
                $info['modified'] ?? '-',
            ];
        }

        $io->table(
            ['Type', 'Exported', 'Count', 'Last Modified'],
            $rows
        );

        return Command::SUCCESS;
    }

    /**
     * Export all types.
     *
     * @param SymfonyStyle $io The styled I/O.
     * @param Exporter $exporter The exporter.
     * @return int The exit code.
     */
    protected function exportAll(SymfonyStyle $io, Exporter $exporter): int
    {
        $io->title('Exporting All Types');

        $results = $exporter->exportAll(function ($type, $status, $count) use ($io) {
            switch ($status) {
                case 'starting':
                    $io->write("  Exporting {$type}... ");
                    break;
                case 'complete':
                    $io->writeln("<info>{$count} exported</info>");
                    break;
                case 'error':
                    $io->writeln("<error>failed</error>");
                    break;
            }
        });

        $io->newLine();

        // Summary.
        $success = 0;
        $failed = 0;
        $total = 0;

        foreach ($results as $type => $result) {
            if ($result['success']) {
                $success++;
                $total += $result['count'];
            }
            else {
                $failed++;
                $io->error("{$type}: {$result['error']}");
            }
        }

        if ($failed === 0) {
            $io->success("Export complete: {$total} total records exported.");
        }
        else {
            $io->warning("Export completed with errors: {$success} succeeded, {$failed} failed.");
        }

        // Save metadata with company info.
        try {
            $exporter->saveMetadata();
        }
        catch (\Exception $e) {
            $io->warning("Failed to save metadata: " . $e->getMessage());
        }

        return $failed === 0 ? Command::SUCCESS : Command::FAILURE;
    }

    /**
     * Export a type and its dependencies.
     *
     * @param SymfonyStyle $io The styled I/O.
     * @param Exporter $exporter The exporter.
     * @param string $type The type (case-insensitive).
     * @return int The exit code.
     */
    protected function exportWithDependencies(SymfonyStyle $io, Exporter $exporter, string $type): int
    {
        $canonicalType = $this->resolveType($exporter, $type);

        if ($canonicalType === NULL) {
            $io->error("Unknown type: {$type}");
            $io->note("Available types: " . strtolower(implode(', ', $exporter->getTypes())));
            return Command::FAILURE;
        }

        // Get all types to export (dependencies + requested type).
        $typesToExport = $this->getTypesWithDependencies($exporter, $canonicalType);

        if (count($typesToExport) === 1) {
            $io->title("Exporting {$canonicalType}");
        }
        else {
            $io->title("Exporting {$canonicalType} with dependencies");
            $io->note("Will export: " . implode(', ', $typesToExport));
        }

        $failed = 0;
        $total = 0;

        foreach ($typesToExport as $exportType) {
            $handler = $exporter->getHandler($exportType);
            $io->write("  Exporting {$exportType}... ");

            $result = $exporter->exportType($exportType);

            if ($result['success']) {
                $io->writeln("<info>{$result['count']} exported</info>");
                $total += $result['count'];
            }
            else {
                $io->writeln("<error>failed</error>");
                $io->error($result['error']);
                $failed++;
            }
        }

        $io->newLine();

        // Save metadata with company info.
        try {
            $exporter->saveMetadata();
        }
        catch (\Exception $e) {
            $io->warning("Failed to save metadata: " . $e->getMessage());
        }

        if ($failed === 0) {
            $io->success("Export complete: {$total} total records exported.");
            return Command::SUCCESS;
        }

        $io->warning("Export completed with errors.");
        return Command::FAILURE;
    }

    /**
     * Get a type and all its dependencies in export order.
     *
     * @param Exporter $exporter The exporter.
     * @param string $type The type.
     * @return string[] Types to export in order.
     */
    protected function getTypesWithDependencies(Exporter $exporter, string $type): array
    {
        $allTypes = $exporter->getTypes();
        $needed = [];

        // Recursively collect dependencies.
        $collect = function (string $t) use (&$collect, &$needed, $exporter): void {
            if (in_array($t, $needed, TRUE)) {
                return;
            }

            $handler = $exporter->getHandler($t);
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
