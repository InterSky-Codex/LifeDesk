<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\RateLimit;
use Throwable;

final class RateLimiter
{
    public function __construct(private readonly RateLimit $rateLimit)
    {
    }

    /**
     * Atomically evaluate and consume a rate limit slot, failing closed if storage fails.
     *
     * @return array{allowed: bool, hits: int, remaining: int, reset_at: int, retry_after: int, unavailable: bool}
     */
    public function attempt(
        string $action,
        string $identifier,
        int $maxAttempts,
        int $decaySeconds
    ): array {
        $maxAttempts = max(1, $maxAttempts);
        $decaySeconds = max(1, $decaySeconds);
        $key = $this->resolveKey($action, $identifier);

        try {
            $result = $this->rateLimit->hit($key, $decaySeconds);
            $hits = $result['hits'];
            $resetAt = $result['reset_at'];
            $allowed = $hits <= $maxAttempts;
            $remaining = max(0, $maxAttempts - $hits);
            $retryAfter = max(0, $resetAt - time());

            return [
                'allowed' => $allowed,
                'hits' => $hits,
                'remaining' => $remaining,
                'reset_at' => $resetAt,
                'retry_after' => $retryAfter,
                'unavailable' => false,
            ];
        } catch (Throwable $exception) {
            error_log(sprintf(
                '[LifeDesk] Rate limiter unavailable (%s, code %s). Failing closed.',
                get_class($exception),
                (string) $exception->getCode()
            ));

            return [
                'allowed' => false,
                'hits' => $maxAttempts + 1,
                'remaining' => 0,
                'reset_at' => time() + $decaySeconds,
                'retry_after' => $decaySeconds,
                'unavailable' => true,
            ];
        }
    }

    /**
     * Check if too many attempts have been made (fail-closed on storage failure).
     */
    public function tooManyAttempts(
        string $action,
        string $identifier,
        int $maxAttempts,
        int $decaySeconds
    ): bool {
        return !$this->attempt($action, $identifier, $maxAttempts, $decaySeconds)['allowed'];
    }

    /**
     * Increment attempts and return hit statistics.
     *
     * @return array{hits: int, reset_at: int, remaining: int}
     */
    public function hit(
        string $action,
        string $identifier,
        int $maxAttempts,
        int $decaySeconds
    ): array {
        $result = $this->attempt($action, $identifier, $maxAttempts, $decaySeconds);

        return [
            'hits' => $result['hits'],
            'reset_at' => $result['reset_at'],
            'remaining' => $result['remaining'],
        ];
    }

    /**
     * Seconds remaining until rate limit reset.
     */
    public function availableIn(string $action, string $identifier, int $decaySeconds): int
    {
        $key = $this->resolveKey($action, $identifier);

        try {
            $result = $this->rateLimit->hit($key, max(1, $decaySeconds));

            return max(0, $result['reset_at'] - time());
        } catch (Throwable) {
            return max(1, $decaySeconds);
        }
    }

    /**
     * Clear rate limit counter for a given action and identifier.
     */
    public function clear(string $action, string $identifier): void
    {
        $key = $this->resolveKey($action, $identifier);
        $this->rateLimit->clear($key);
    }

    private function resolveKey(string $action, string $identifier): string
    {
        return hash('sha256', $action . '|' . $identifier);
    }
}
