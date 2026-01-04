<?php

/**
 * Token storage for OAuth credentials.
 */

declare(strict_types=1);

namespace QboMigrate\Auth;

use League\OAuth2\Client\Token\AccessToken;

/**
 * Handles storage and retrieval of OAuth tokens.
 *
 * Tokens are stored in a JSON file in the data directory for security
 * and to keep them separate from environment configuration.
 */
class TokenStorage
{
    /**
     * The directory where tokens are stored.
     */
    protected string $dataDir;

    /**
     * Constructor.
     *
     * @param string|null $dataDir The data directory path.
     */
    public function __construct(?string $dataDir = NULL)
    {
        if ($dataDir === NULL) {
            // Default to project root's data directory.
            $dataDir = dirname(__DIR__, 2) . '/data';
        }

        $this->dataDir = $dataDir;
        $this->ensureDataDir();
    }

    /**
     * Ensure the data directory exists.
     */
    protected function ensureDataDir(): void
    {
        $tokensDir = $this->dataDir . '/tokens';
        if (!is_dir($tokensDir)) {
            if (!mkdir($tokensDir, 0700, TRUE)) {
                throw new \RuntimeException("Failed to create tokens directory: {$tokensDir}");
            }
        }
    }

    /**
     * Get the token file path for an account type.
     *
     * @param string $accountType The account type (source or dest).
     * @return string The file path.
     */
    protected function getTokenFilePath(string $accountType): string
    {
        return $this->dataDir . '/tokens/' . $accountType . '.json';
    }

    /**
     * Save an OAuth token.
     *
     * @param string $accountType The account type (source or dest).
     * @param AccessToken $token The access token.
     * @param string $realmId The QBO realm ID.
     * @param bool $sandbox Whether this is a sandbox account.
     */
    public function saveToken(string $accountType, AccessToken $token, string $realmId, bool $sandbox = FALSE): void
    {
        $data = [
            'access_token' => $token->getToken(),
            'refresh_token' => $token->getRefreshToken(),
            'expires' => $token->getExpires(),
            'realm_id' => $realmId,
            'sandbox' => $sandbox,
            'updated_at' => date('c'),
        ];

        $filePath = $this->getTokenFilePath($accountType);
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        if (file_put_contents($filePath, $json) === FALSE) {
            throw new \RuntimeException("Failed to save token to: {$filePath}");
        }

        // Secure the file permissions.
        chmod($filePath, 0600);
    }

    /**
     * Load an OAuth token.
     *
     * @param string $accountType The account type (source or dest).
     * @return array|null The token data or NULL if not found.
     */
    public function loadToken(string $accountType): ?array
    {
        $filePath = $this->getTokenFilePath($accountType);

        if (!file_exists($filePath)) {
            return NULL;
        }

        $json = file_get_contents($filePath);
        if ($json === FALSE) {
            return NULL;
        }

        $data = json_decode($json, TRUE);
        if (!is_array($data)) {
            return NULL;
        }

        return $data;
    }

    /**
     * Delete a stored token.
     *
     * @param string $accountType The account type (source or dest).
     * @return bool TRUE if deleted, FALSE if not found.
     */
    public function deleteToken(string $accountType): bool
    {
        $filePath = $this->getTokenFilePath($accountType);

        if (!file_exists($filePath)) {
            return FALSE;
        }

        return unlink($filePath);
    }

    /**
     * Check if a token exists for an account type.
     *
     * @param string $accountType The account type (source or dest).
     * @return bool TRUE if token exists.
     */
    public function hasToken(string $accountType): bool
    {
        return file_exists($this->getTokenFilePath($accountType));
    }

    /**
     * Get token status information.
     *
     * @param string $accountType The account type (source or dest).
     * @return array{exists: bool, realm_id: string|null, expires_at: string|null, is_expired: bool, sandbox: bool} Token status.
     */
    public function getTokenStatus(string $accountType): array
    {
        $data = $this->loadToken($accountType);

        if ($data === NULL) {
            return [
                'exists' => FALSE,
                'realm_id' => NULL,
                'expires_at' => NULL,
                'is_expired' => TRUE,
                'sandbox' => FALSE,
            ];
        }

        $expires = $data['expires'] ?? 0;
        $isExpired = $expires < time();

        return [
            'exists' => TRUE,
            'realm_id' => $data['realm_id'] ?? NULL,
            'expires_at' => $expires > 0 ? date('Y-m-d H:i:s', $expires) : NULL,
            'is_expired' => $isExpired,
            'sandbox' => $data['sandbox'] ?? FALSE,
        ];
    }

    /**
     * Check if account is using sandbox mode.
     *
     * @param string $accountType The account type (source or dest).
     * @return bool TRUE if sandbox mode.
     */
    public function isSandbox(string $accountType): bool
    {
        $data = $this->loadToken($accountType);
        return $data['sandbox'] ?? FALSE;
    }
}
