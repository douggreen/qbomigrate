<?php

/**
 * OAuth authentication command.
 */

declare(strict_types=1);

namespace QboMigrate\Command;

use QboMigrate\Auth\OAuthHandler;
use QboMigrate\Auth\TokenStorage;
use QboMigrate\Client\QuickBooksClient;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Command to authenticate with QuickBooks Online.
 */
#[AsCommand(
    name: 'auth',
    description: 'Authenticate with a QuickBooks Online account',
)]
class AuthCommand extends Command
{
    /**
     * {@inheritdoc}
     */
    protected function configure(): void
    {
        $this
            ->addArgument(
                'account',
                InputArgument::REQUIRED,
                'The account type to authenticate (source or dest)'
            )
            ->addOption(
                'port',
                'p',
                InputOption::VALUE_REQUIRED,
                'The port for the OAuth callback server',
                '8585'
            )
            ->addOption(
                'status',
                's',
                InputOption::VALUE_NONE,
                'Show authentication status without re-authenticating'
            )
            ->addOption(
                'revoke',
                'r',
                InputOption::VALUE_NONE,
                'Revoke the stored authentication token'
            )
            ->addOption(
                'sandbox',
                NULL,
                InputOption::VALUE_NONE,
                'Use sandbox API endpoints (for development keys)'
            )
            ->addOption(
                'yes',
                'y',
                InputOption::VALUE_NONE,
                'Skip confirmation prompts'
            )
            ->setHelp(<<<'HELP'
The <info>auth</info> command authenticates with a QuickBooks Online account.

<info>Authenticate the source account:</info>
    <comment>%command.full_name% source</comment>

<info>Authenticate the destination account:</info>
    <comment>%command.full_name% dest</comment>

<info>Check authentication status:</info>
    <comment>%command.full_name% source --status</comment>

<info>Revoke stored authentication:</info>
    <comment>%command.full_name% source --revoke</comment>

<info>Use a custom callback port:</info>
    <comment>%command.full_name% source --port=9090</comment>

<info>Connecting to different companies:</info>
If Intuit keeps selecting the same company, your browser session is cached.
To select a different company:
  1. Copy the authorization URL shown in the terminal
  2. Paste it into an incognito/private window or different browser
  3. Sign in fresh and select the desired company

Before authenticating, ensure you have set up your OAuth credentials in the .env file:
    SOURCE_CLIENT_ID=your_client_id
    SOURCE_CLIENT_SECRET=your_client_secret
    DEST_CLIENT_ID=your_client_id
    DEST_CLIENT_SECRET=your_client_secret
HELP
            );
    }

    /**
     * {@inheritdoc}
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $accountType = $input->getArgument('account');

        // Validate account type.
        if (!in_array($accountType, ['source', 'dest'], TRUE)) {
            $io->error("Invalid account type '{$accountType}'. Must be 'source' or 'dest'.");
            return Command::FAILURE;
        }

        $tokenStorage = new TokenStorage();

        $sandbox = (bool) $input->getOption('sandbox');

        // Handle --status option.
        if ($input->getOption('status')) {
            return $this->showStatus($io, $tokenStorage, $accountType, $sandbox);
        }

        // Handle --revoke option.
        if ($input->getOption('revoke')) {
            $skipConfirm = (bool) $input->getOption('yes');
            return $this->revokeToken($io, $tokenStorage, $accountType, $skipConfirm);
        }

        // Perform authentication.
        return $this->authenticate($io, $input, $tokenStorage, $accountType, $sandbox);
    }

    /**
     * Show authentication status.
     *
     * @param SymfonyStyle $io The styled I/O.
     * @param TokenStorage $tokenStorage The token storage.
     * @param string $accountType The account type.
     * @param bool $sandbox Whether to use sandbox mode.
     * @return int The exit code.
     */
    protected function showStatus(SymfonyStyle $io, TokenStorage $tokenStorage, string $accountType, bool $sandbox): int
    {
        $status = $tokenStorage->getTokenStatus($accountType);

        $io->title("Authentication Status: {$accountType}");

        if (!$status['exists']) {
            $io->warning("Not authenticated. Run 'qbomigrate auth {$accountType}' to authenticate.");
            return Command::SUCCESS;
        }

        $rows = [
            ['Realm ID', $status['realm_id'] ?? 'N/A'],
            ['Token Expires', $status['expires_at'] ?? 'N/A'],
            ['Status', $status['is_expired'] ? 'Expired (will refresh)' : 'Valid'],
        ];

        // Try to fetch company info.
        $companyInfo = $this->fetchCompanyInfo($tokenStorage, $accountType, $sandbox);
        if ($companyInfo !== NULL) {
            array_unshift($rows, ['Company Name', $companyInfo['CompanyName'] ?? 'N/A']);
            if (!empty($companyInfo['LegalName']) && $companyInfo['LegalName'] !== ($companyInfo['CompanyName'] ?? '')) {
                array_splice($rows, 1, 0, [['Legal Name', $companyInfo['LegalName']]]);
            }
        }

        $io->table(['Property', 'Value'], $rows);

        return Command::SUCCESS;
    }

    /**
     * Revoke a stored token.
     *
     * @param SymfonyStyle $io The styled I/O.
     * @param TokenStorage $tokenStorage The token storage.
     * @param string $accountType The account type.
     * @param bool $skipConfirm Whether to skip confirmation.
     * @return int The exit code.
     */
    protected function revokeToken(SymfonyStyle $io, TokenStorage $tokenStorage, string $accountType, bool $skipConfirm = FALSE): int
    {
        if (!$tokenStorage->hasToken($accountType)) {
            $io->warning("No stored token for '{$accountType}'.");
            return Command::SUCCESS;
        }

        if (!$skipConfirm && !$io->confirm("Are you sure you want to revoke the {$accountType} authentication?", FALSE)) {
            $io->note('Cancelled.');
            return Command::SUCCESS;
        }

        $tokenStorage->deleteToken($accountType);
        $io->success("Authentication token for '{$accountType}' has been revoked.");

        $io->note([
            "To connect to a different company:",
            "1. Run: ./bin/qbomigrate auth {$accountType}",
            "2. Copy the authorization URL (don't click it)",
            "3. Paste into an incognito/private browser window",
            "4. Sign in and select the desired company",
        ]);

        return Command::SUCCESS;
    }

    /**
     * Perform OAuth authentication.
     *
     * @param SymfonyStyle $io The styled I/O.
     * @param InputInterface $input The input interface.
     * @param TokenStorage $tokenStorage The token storage.
     * @param string $accountType The account type.
     * @param bool $sandbox Whether to use sandbox mode.
     * @return int The exit code.
     */
    protected function authenticate(
        SymfonyStyle $io,
        InputInterface $input,
        TokenStorage $tokenStorage,
        string $accountType,
        bool $sandbox
    ): int {
        $port = (int) $input->getOption('port');

        $io->title("Authenticating {$accountType} account");

        // Check if already authenticated.
        if ($tokenStorage->hasToken($accountType)) {
            $status = $tokenStorage->getTokenStatus($accountType);
            $io->note("Already authenticated with Realm ID: {$status['realm_id']}");

            $skipConfirm = (bool) $input->getOption('yes');
            if (!$skipConfirm && !$io->confirm('Do you want to re-authenticate?', FALSE)) {
                return Command::SUCCESS;
            }
        }

        try {
            $oauth = new OAuthHandler($accountType, $tokenStorage, $port, $sandbox);
        }
        catch (\RuntimeException $e) {
            $io->error($e->getMessage());
            return Command::FAILURE;
        }

        $io->note([
            "Redirect URI: {$oauth->getRedirectUri()}",
            "Make sure this URI is registered in your Intuit Developer app settings.",
        ]);

        $io->newLine();

        // Output callback for the OAuth handler.
        $outputCallback = function (string $message) use ($io): void {
            if (empty($message)) {
                $io->newLine();
            }
            elseif (str_starts_with($message, 'http')) {
                $io->writeln("  <href={$message}>{$message}</>");
            }
            else {
                $io->writeln("  {$message}");
            }
        };

        $success = $oauth->authenticate($outputCallback);

        if ($success) {
            $io->newLine();

            // Fetch and display company info.
            $companyInfo = $this->fetchCompanyInfo($tokenStorage, $accountType, $sandbox);
            if ($companyInfo !== NULL) {
                $companyName = $companyInfo['CompanyName'] ?? 'Unknown';
                $io->success("Successfully authenticated {$accountType} account: {$companyName}");
            }
            else {
                $io->success("Successfully authenticated {$accountType} account!");
            }

            return Command::SUCCESS;
        }

        $io->newLine();
        $io->error('Authentication failed.');
        return Command::FAILURE;
    }

    /**
     * Fetch company info from the QBO API.
     *
     * @param TokenStorage $tokenStorage The token storage.
     * @param string $accountType The account type.
     * @param bool $sandbox Whether to use sandbox mode.
     * @return array|null The company info or NULL on failure.
     */
    protected function fetchCompanyInfo(TokenStorage $tokenStorage, string $accountType, bool $sandbox): ?array
    {
        try {
            $oauth = new OAuthHandler($accountType, $tokenStorage);
            $client = new QuickBooksClient($oauth, NULL, $sandbox);
            return $client->getCompanyInfo();
        }
        catch (\Exception $e) {
            return NULL;
        }
    }
}
