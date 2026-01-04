<?php

/**
 * QuickBooks Online API client.
 */

declare(strict_types=1);

namespace QboMigrate\Client;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\GuzzleException;
use QboMigrate\Auth\OAuthHandler;

/**
 * API client for QuickBooks Online.
 */
class QuickBooksClient
{
    /**
     * QBO API base URL.
     */
    protected const API_BASE_URL = 'https://quickbooks.api.intuit.com/v3/company/';

    /**
     * QBO Sandbox API base URL.
     */
    protected const SANDBOX_API_BASE_URL = 'https://sandbox-quickbooks.api.intuit.com/v3/company/';

    /**
     * The HTTP client.
     */
    protected Client $httpClient;

    /**
     * The OAuth handler.
     */
    protected OAuthHandler $oauth;

    /**
     * The rate limiter.
     */
    protected RateLimiter $rateLimiter;

    /**
     * Whether to use sandbox mode.
     */
    protected bool $sandbox;

    /**
     * Constructor.
     *
     * @param OAuthHandler $oauth The OAuth handler.
     * @param RateLimiter|null $rateLimiter The rate limiter.
     * @param bool $sandbox Whether to use sandbox mode.
     */
    public function __construct(
        OAuthHandler $oauth,
        ?RateLimiter $rateLimiter = NULL,
        bool $sandbox = FALSE
    ) {
        $this->oauth = $oauth;
        $this->rateLimiter = $rateLimiter ?? new RateLimiter();
        $this->sandbox = $sandbox;

        $this->httpClient = new Client([
            'timeout' => 30,
            'connect_timeout' => 10,
        ]);
    }

    /**
     * Get the API base URL for the current realm.
     *
     * @return string The API base URL.
     */
    protected function getBaseUrl(): string
    {
        $realmId = $this->oauth->getRealmId();
        if (empty($realmId)) {
            throw new \RuntimeException('Not authenticated. Run auth command first.');
        }

        $baseUrl = $this->sandbox ? self::SANDBOX_API_BASE_URL : self::API_BASE_URL;
        return $baseUrl . $realmId . '/';
    }

    /**
     * Get the authorization headers.
     *
     * @return array The headers.
     */
    protected function getHeaders(): array
    {
        $token = $this->oauth->getAccessToken();
        if ($token === NULL) {
            throw new \RuntimeException('Not authenticated. Run auth command first.');
        }

        return [
            'Authorization' => 'Bearer ' . $token->getToken(),
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ];
    }

    /**
     * Execute a query against QBO.
     *
     * @param string $query The SQL-like query.
     * @return array The query results.
     */
    public function query(string $query): array
    {
        return $this->request('GET', 'query', [
            'query' => ['query' => $query],
        ]);
    }

    /**
     * Query all entities of a type with pagination.
     *
     * @param string $entityType The entity type (Customer, Invoice, etc.).
     * @param string $where Optional WHERE clause.
     * @param int $maxResults Maximum results per page.
     * @return \Generator Yields each entity.
     */
    public function queryAll(string $entityType, string $where = '', int $maxResults = 1000): \Generator
    {
        $startPosition = 1;

        while (TRUE) {
            $query = "SELECT * FROM {$entityType}";
            if (!empty($where)) {
                $query .= " WHERE {$where}";
            }
            $query .= " STARTPOSITION {$startPosition} MAXRESULTS {$maxResults}";

            $result = $this->query($query);

            $entities = $result['QueryResponse'][$entityType] ?? [];
            if (empty($entities)) {
                break;
            }

            foreach ($entities as $entity) {
                yield $entity;
            }

            if (count($entities) < $maxResults) {
                break;
            }

            $startPosition += $maxResults;
        }
    }

    /**
     * Read a single entity by ID.
     *
     * @param string $entityType The entity type.
     * @param string $id The entity ID.
     * @return array The entity data.
     */
    public function read(string $entityType, string $id): array
    {
        $endpoint = strtolower($entityType) . '/' . $id;
        $result = $this->request('GET', $endpoint);

        return $result[$entityType] ?? $result;
    }

    /**
     * Create a new entity.
     *
     * @param string $entityType The entity type.
     * @param array $data The entity data.
     * @return array The created entity.
     */
    public function create(string $entityType, array $data): array
    {
        $endpoint = strtolower($entityType);
        $result = $this->request('POST', $endpoint, [
            'json' => $data,
        ]);

        return $result[$entityType] ?? $result;
    }

    /**
     * Update an existing entity.
     *
     * @param string $entityType The entity type.
     * @param array $data The entity data (must include Id and SyncToken).
     * @return array The updated entity.
     */
    public function update(string $entityType, array $data): array
    {
        $endpoint = strtolower($entityType);
        $result = $this->request('POST', $endpoint, [
            'json' => $data,
        ]);

        return $result[$entityType] ?? $result;
    }

    /**
     * Delete an entity.
     *
     * @param string $entityType The entity type.
     * @param array $data The entity data (must include Id and SyncToken).
     * @return array The response.
     */
    public function delete(string $entityType, array $data): array
    {
        $endpoint = strtolower($entityType);
        return $this->request('POST', $endpoint, [
            'json' => $data,
            'query' => ['operation' => 'delete'],
        ]);
    }

    /**
     * Upload an attachment.
     *
     * @param string $filePath The path to the file.
     * @param string $fileName The file name.
     * @param string $contentType The MIME type.
     * @return array The attachment metadata.
     */
    public function uploadAttachment(string $filePath, string $fileName, string $contentType): array
    {
        $token = $this->oauth->getAccessToken();
        if ($token === NULL) {
            throw new \RuntimeException('Not authenticated. Run auth command first.');
        }

        $this->rateLimiter->wait();

        $url = $this->getBaseUrl() . 'upload';

        $response = $this->httpClient->request('POST', $url, [
            'headers' => [
                'Authorization' => 'Bearer ' . $token->getToken(),
                'Accept' => 'application/json',
            ],
            'multipart' => [
                [
                    'name' => 'file_content',
                    'contents' => fopen($filePath, 'r'),
                    'filename' => $fileName,
                    'headers' => ['Content-Type' => $contentType],
                ],
            ],
        ]);

        return json_decode($response->getBody()->getContents(), TRUE);
    }

    /**
     * Make an API request.
     *
     * @param string $method The HTTP method.
     * @param string $endpoint The API endpoint.
     * @param array $options Additional Guzzle options.
     * @return array The response data.
     */
    protected function request(string $method, string $endpoint, array $options = []): array
    {
        $this->rateLimiter->wait();

        $url = $this->getBaseUrl() . $endpoint;

        $options['headers'] = array_merge(
            $this->getHeaders(),
            $options['headers'] ?? []
        );

        // Add minorversion parameter for latest API features.
        if (!isset($options['query'])) {
            $options['query'] = [];
        }
        $options['query']['minorversion'] = '65';

        try {
            $response = $this->httpClient->request($method, $url, $options);
            $body = $response->getBody()->getContents();

            return json_decode($body, TRUE) ?? [];
        }
        catch (ClientException $e) {
            return $this->handleClientError($e, $method, $endpoint, $options);
        }
        catch (GuzzleException $e) {
            throw new \RuntimeException(
                "API request failed: {$e->getMessage()}",
                $e->getCode(),
                $e
            );
        }
    }

    /**
     * Handle client errors with retry logic for rate limiting.
     *
     * @param ClientException $e The exception.
     * @param string $method The HTTP method.
     * @param string $endpoint The API endpoint.
     * @param array $options The request options.
     * @return array The response data.
     */
    protected function handleClientError(
        ClientException $e,
        string $method,
        string $endpoint,
        array $options
    ): array {
        $response = $e->getResponse();
        $statusCode = $response->getStatusCode();

        // Handle rate limiting (429 Too Many Requests).
        if ($statusCode === 429) {
            $this->rateLimiter->backoff();
            return $this->request($method, $endpoint, $options);
        }

        // Parse error response.
        $body = $response->getBody()->getContents();
        $error = json_decode($body, TRUE);

        $message = $error['Fault']['Error'][0]['Message']
            ?? $error['Fault']['Error'][0]['Detail']
            ?? $body;

        throw new \RuntimeException(
            "QBO API error ({$statusCode}): {$message}",
            $statusCode,
            $e
        );
    }

    /**
     * Get the realm ID.
     *
     * @return string|null The realm ID.
     */
    public function getRealmId(): ?string
    {
        return $this->oauth->getRealmId();
    }

    /**
     * Check if authenticated.
     *
     * @return bool TRUE if authenticated.
     */
    public function isAuthenticated(): bool
    {
        return $this->oauth->isAuthenticated();
    }

    /**
     * Get company information.
     *
     * @return array|null The company info or NULL on failure.
     */
    public function getCompanyInfo(): ?array
    {
        try {
            $realmId = $this->oauth->getRealmId();
            if (empty($realmId)) {
                return NULL;
            }

            $result = $this->read('CompanyInfo', $realmId);
            return $result;
        }
        catch (\Exception $e) {
            return NULL;
        }
    }
}
