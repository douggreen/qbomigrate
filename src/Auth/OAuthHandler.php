<?php

/**
 * OAuth 2.0 handler for QuickBooks Online authentication.
 */

declare(strict_types=1);

namespace QboMigrate\Auth;

use League\OAuth2\Client\Provider\GenericProvider;
use League\OAuth2\Client\Token\AccessToken;

/**
 * Handles OAuth 2.0 authentication flow with QuickBooks Online.
 */
class OAuthHandler
{
    /**
     * QBO OAuth authorization endpoint.
     */
    protected const AUTHORIZE_URL = 'https://appcenter.intuit.com/connect/oauth2';

    /**
     * QBO OAuth token endpoint.
     */
    protected const TOKEN_URL = 'https://oauth.platform.intuit.com/oauth2/v1/tokens/bearer';

    /**
     * Default OAuth scopes for QBO access.
     */
    protected const DEFAULT_SCOPES = 'com.intuit.quickbooks.accounting openid';

    /**
     * Default callback port for local server.
     */
    protected const DEFAULT_CALLBACK_PORT = 8585;

    /**
     * The OAuth provider instance.
     */
    protected GenericProvider $provider;

    /**
     * The account type (source or dest).
     */
    protected string $accountType;

    /**
     * The token storage instance.
     */
    protected TokenStorage $tokenStorage;

    /**
     * The callback port for local server.
     */
    protected int $callbackPort;

    /**
     * Whether using sandbox mode.
     */
    protected bool $sandbox;

    /**
     * Constructor.
     *
     * @param string $accountType The account type (source or dest).
     * @param TokenStorage $tokenStorage The token storage instance.
     * @param int $callbackPort The callback port for local server.
     * @param bool|null $sandbox Whether to use sandbox mode. If NULL, reads from stored token.
     */
    public function __construct(
        string $accountType,
        TokenStorage $tokenStorage,
        int $callbackPort = self::DEFAULT_CALLBACK_PORT,
        ?bool $sandbox = NULL
    ) {
        $this->accountType = $accountType;
        $this->tokenStorage = $tokenStorage;
        $this->callbackPort = $callbackPort;

        // If sandbox not specified, read from stored token.
        if ($sandbox === NULL) {
            $this->sandbox = $tokenStorage->isSandbox($accountType);
        }
        else {
            $this->sandbox = $sandbox;
        }

        $this->initializeProvider();
    }

    /**
     * Check if using sandbox mode.
     *
     * @return bool TRUE if sandbox mode.
     */
    public function isSandbox(): bool
    {
        return $this->sandbox;
    }

    /**
     * Initialize the OAuth provider.
     */
    protected function initializeProvider(): void
    {
        $prefix = strtoupper($this->accountType);
        $clientId = $_ENV["{$prefix}_CLIENT_ID"] ?? '';
        $clientSecret = $_ENV["{$prefix}_CLIENT_SECRET"] ?? '';

        if (empty($clientId) || empty($clientSecret)) {
            throw new \RuntimeException(
                "Missing OAuth credentials. Set {$prefix}_CLIENT_ID and {$prefix}_CLIENT_SECRET in .env\n" .
                "Get credentials at: https://developer.intuit.com/app/developer/dashboard\n" .
                "See docs/oauth-setup.md for detailed instructions."
            );
        }

        $this->provider = new GenericProvider([
            'clientId' => $clientId,
            'clientSecret' => $clientSecret,
            'redirectUri' => $this->getRedirectUri(),
            'urlAuthorize' => self::AUTHORIZE_URL,
            'urlAccessToken' => self::TOKEN_URL,
            'urlResourceOwnerDetails' => '',
        ]);
    }

    /**
     * Get the redirect URI for OAuth callback.
     *
     * @return string The redirect URI.
     */
    public function getRedirectUri(): string
    {
        return "http://localhost:{$this->callbackPort}/callback";
    }

    /**
     * Get the authorization URL to start the OAuth flow.
     *
     * @return array{url: string, state: string} The authorization URL and state.
     */
    public function getAuthorizationUrl(): array
    {
        $options = [
            'scope' => self::DEFAULT_SCOPES,
            'prompt' => 'login',
        ];

        $url = $this->provider->getAuthorizationUrl($options);
        $state = $this->provider->getState();

        return [
            'url' => $url,
            'state' => $state,
        ];
    }

    /**
     * Start the OAuth flow with a local callback server.
     *
     * @param callable $outputCallback Callback for output messages.
     * @return bool TRUE if authentication was successful.
     */
    public function authenticate(callable $outputCallback): bool
    {
        $auth = $this->getAuthorizationUrl();

        $outputCallback("Opening authorization URL in your browser...");
        $outputCallback("");
        $outputCallback("If the browser doesn't open, visit this URL:");
        $outputCallback($auth['url']);
        $outputCallback("");

        // Try to open the URL in the default browser.
        $this->openBrowser($auth['url']);

        // Start local server to receive callback.
        $outputCallback("Waiting for authorization callback on port {$this->callbackPort}...");
        $outputCallback("(Press Ctrl+C to cancel)");
        $outputCallback("");

        $result = $this->waitForCallback($auth['state']);

        if ($result === NULL) {
            $outputCallback("Authorization failed or was cancelled.");
            return FALSE;
        }

        $outputCallback("Authorization successful!");
        $outputCallback("Realm ID: " . $result['realmId']);

        return TRUE;
    }

    /**
     * Open a URL in the default browser.
     *
     * @param string $url The URL to open.
     */
    protected function openBrowser(string $url): void
    {
        $command = match (PHP_OS_FAMILY) {
            'Darwin' => 'open',
            'Windows' => 'start',
            default => 'xdg-open',
        };

        exec("{$command} " . escapeshellarg($url) . " > /dev/null 2>&1 &");
    }

    /**
     * Wait for the OAuth callback on a local server.
     *
     * @param string $expectedState The expected state parameter.
     * @return array{realmId: string, accessToken: AccessToken}|null The result or NULL on failure.
     */
    protected function waitForCallback(string $expectedState): ?array
    {
        $socket = @stream_socket_server(
            "tcp://127.0.0.1:{$this->callbackPort}",
            $errno,
            $errstr,
            STREAM_SERVER_BIND | STREAM_SERVER_LISTEN
        );

        if ($socket === FALSE) {
            throw new \RuntimeException(
                "Failed to start callback server on port {$this->callbackPort}: {$errstr}"
            );
        }

        // Set a timeout for accepting connections.
        stream_set_timeout($socket, 300);

        $result = NULL;

        while (TRUE) {
            $conn = @stream_socket_accept($socket, 300);
            if ($conn === FALSE) {
                break;
            }

            $request = fread($conn, 8192);
            if ($request === FALSE) {
                fclose($conn);
                continue;
            }

            // Parse the request to get query parameters.
            if (preg_match('/GET\s+\/callback\?([^\s]+)/', $request, $matches)) {
                parse_str($matches[1], $params);

                $result = $this->handleCallback($params, $expectedState, $conn);
                fclose($conn);
                break;
            }

            // Send a simple response for non-callback requests.
            $response = "HTTP/1.1 404 Not Found\r\n";
            $response .= "Content-Type: text/plain\r\n";
            $response .= "Connection: close\r\n\r\n";
            $response .= "Not Found";
            fwrite($conn, $response);
            fclose($conn);
        }

        fclose($socket);

        return $result;
    }

    /**
     * Handle the OAuth callback.
     *
     * @param array $params The query parameters.
     * @param string $expectedState The expected state parameter.
     * @param resource $conn The socket connection.
     * @return array{realmId: string, accessToken: AccessToken}|null The result or NULL on failure.
     */
    protected function handleCallback(array $params, string $expectedState, $conn): ?array
    {
        $sendResponse = function (string $message, bool $success) use ($conn): void {
            $status = $success ? '200 OK' : '400 Bad Request';
            $body = $success
                ? "<html><body><h1>Authorization Successful!</h1><p>{$message}</p><p>You can close this window.</p></body></html>"
                : "<html><body><h1>Authorization Failed</h1><p>{$message}</p></body></html>";

            $response = "HTTP/1.1 {$status}\r\n";
            $response .= "Content-Type: text/html\r\n";
            $response .= "Content-Length: " . strlen($body) . "\r\n";
            $response .= "Connection: close\r\n\r\n";
            $response .= $body;
            fwrite($conn, $response);
        };

        // Check for errors from QBO.
        if (isset($params['error'])) {
            $error = $params['error_description'] ?? $params['error'];
            $sendResponse("Error: {$error}", FALSE);
            return NULL;
        }

        // Validate state.
        if (!isset($params['state']) || $params['state'] !== $expectedState) {
            $sendResponse("Invalid state parameter.", FALSE);
            return NULL;
        }

        // Get authorization code and realm ID.
        $code = $params['code'] ?? NULL;
        $realmId = $params['realmId'] ?? NULL;

        if (empty($code) || empty($realmId)) {
            $sendResponse("Missing code or realmId.", FALSE);
            return NULL;
        }

        try {
            // Exchange code for access token.
            $accessToken = $this->provider->getAccessToken('authorization_code', [
                'code' => $code,
            ]);

            // Store the tokens with sandbox flag.
            $this->tokenStorage->saveToken($this->accountType, $accessToken, $realmId, $this->sandbox);

            $sendResponse("Connected to QuickBooks company.", TRUE);

            return [
                'realmId' => $realmId,
                'accessToken' => $accessToken,
            ];
        }
        catch (\Exception $e) {
            $sendResponse("Failed to exchange code: " . $e->getMessage(), FALSE);
            return NULL;
        }
    }

    /**
     * Get a valid access token, refreshing if necessary.
     *
     * @return AccessToken|null The access token or NULL if not authenticated.
     */
    public function getAccessToken(): ?AccessToken
    {
        $tokenData = $this->tokenStorage->loadToken($this->accountType);

        if ($tokenData === NULL) {
            return NULL;
        }

        $accessToken = new AccessToken($tokenData);

        // Check if token is expired or about to expire (within 5 minutes).
        if ($accessToken->hasExpired() || $accessToken->getExpires() < time() + 300) {
            $accessToken = $this->refreshToken($accessToken);
        }

        return $accessToken;
    }

    /**
     * Refresh an expired access token.
     *
     * @param AccessToken $accessToken The expired access token.
     * @return AccessToken The new access token.
     */
    protected function refreshToken(AccessToken $accessToken): AccessToken
    {
        $refreshToken = $accessToken->getRefreshToken();

        if (empty($refreshToken)) {
            throw new \RuntimeException('No refresh token available. Re-authenticate required.');
        }

        $newToken = $this->provider->getAccessToken('refresh_token', [
            'refresh_token' => $refreshToken,
        ]);

        // Get the stored realm ID and sandbox flag.
        $tokenData = $this->tokenStorage->loadToken($this->accountType);
        $realmId = $tokenData['realm_id'] ?? '';
        $sandbox = $tokenData['sandbox'] ?? $this->sandbox;

        // Save the new token.
        $this->tokenStorage->saveToken($this->accountType, $newToken, $realmId, $sandbox);

        return $newToken;
    }

    /**
     * Get the realm ID for the authenticated account.
     *
     * @return string|null The realm ID or NULL if not authenticated.
     */
    public function getRealmId(): ?string
    {
        $tokenData = $this->tokenStorage->loadToken($this->accountType);
        return $tokenData['realm_id'] ?? NULL;
    }

    /**
     * Check if the account is authenticated.
     *
     * @return bool TRUE if authenticated.
     */
    public function isAuthenticated(): bool
    {
        return $this->getAccessToken() !== NULL;
    }
}
