<?php

/**
 * Rate limiter for QBO API requests.
 */

declare(strict_types=1);

namespace QboMigrate\Client;

/**
 * Implements rate limiting with exponential backoff for QBO API.
 *
 * QBO allows 500 requests per minute. This class tracks requests and
 * implements exponential backoff when rate limits are encountered.
 */
class RateLimiter
{
    /**
     * Maximum requests per minute.
     */
    protected const MAX_REQUESTS_PER_MINUTE = 500;

    /**
     * Time window in seconds.
     */
    protected const TIME_WINDOW = 60;

    /**
     * Initial backoff delay in milliseconds.
     */
    protected const INITIAL_BACKOFF_MS = 1000;

    /**
     * Maximum backoff delay in milliseconds.
     */
    protected const MAX_BACKOFF_MS = 60000;

    /**
     * Backoff multiplier.
     */
    protected const BACKOFF_MULTIPLIER = 2.0;

    /**
     * Request timestamps within the current window.
     *
     * @var float[]
     */
    protected array $requestTimestamps = [];

    /**
     * Current backoff delay in milliseconds.
     */
    protected int $currentBackoffMs = self::INITIAL_BACKOFF_MS;

    /**
     * Number of consecutive rate limit errors.
     */
    protected int $consecutiveErrors = 0;

    /**
     * Wait if necessary before making a request.
     *
     * This method ensures we stay within rate limits by tracking requests
     * and sleeping if we're approaching the limit.
     */
    public function wait(): void
    {
        $this->pruneOldTimestamps();

        // If we're at the limit, wait until we have capacity.
        while (count($this->requestTimestamps) >= self::MAX_REQUESTS_PER_MINUTE) {
            $oldestTimestamp = min($this->requestTimestamps);
            $waitTime = ($oldestTimestamp + self::TIME_WINDOW) - microtime(TRUE);

            if ($waitTime > 0) {
                usleep((int) ($waitTime * 1000000));
            }

            $this->pruneOldTimestamps();
        }

        // Record this request.
        $this->requestTimestamps[] = microtime(TRUE);

        // Reset backoff on successful request.
        $this->consecutiveErrors = 0;
        $this->currentBackoffMs = self::INITIAL_BACKOFF_MS;
    }

    /**
     * Perform exponential backoff after a rate limit error.
     *
     * Call this method when a 429 response is received.
     */
    public function backoff(): void
    {
        $this->consecutiveErrors++;

        // Calculate delay with jitter.
        $jitter = mt_rand(0, (int) ($this->currentBackoffMs * 0.1));
        $delay = $this->currentBackoffMs + $jitter;

        usleep($delay * 1000);

        // Increase backoff for next time.
        $this->currentBackoffMs = min(
            (int) ($this->currentBackoffMs * self::BACKOFF_MULTIPLIER),
            self::MAX_BACKOFF_MS
        );
    }

    /**
     * Remove timestamps outside the current time window.
     */
    protected function pruneOldTimestamps(): void
    {
        $cutoff = microtime(TRUE) - self::TIME_WINDOW;
        $this->requestTimestamps = array_filter(
            $this->requestTimestamps,
            fn($timestamp) => $timestamp > $cutoff
        );
        $this->requestTimestamps = array_values($this->requestTimestamps);
    }

    /**
     * Get the current request count in the time window.
     *
     * @return int The number of requests.
     */
    public function getRequestCount(): int
    {
        $this->pruneOldTimestamps();
        return count($this->requestTimestamps);
    }

    /**
     * Get the remaining capacity.
     *
     * @return int The number of requests remaining.
     */
    public function getRemainingCapacity(): int
    {
        return max(0, self::MAX_REQUESTS_PER_MINUTE - $this->getRequestCount());
    }

    /**
     * Reset the rate limiter state.
     */
    public function reset(): void
    {
        $this->requestTimestamps = [];
        $this->consecutiveErrors = 0;
        $this->currentBackoffMs = self::INITIAL_BACKOFF_MS;
    }

    /**
     * Get statistics about the rate limiter.
     *
     * @return array{requests: int, remaining: int, consecutive_errors: int, backoff_ms: int} Statistics.
     */
    public function getStats(): array
    {
        return [
            'requests' => $this->getRequestCount(),
            'remaining' => $this->getRemainingCapacity(),
            'consecutive_errors' => $this->consecutiveErrors,
            'backoff_ms' => $this->currentBackoffMs,
        ];
    }
}
