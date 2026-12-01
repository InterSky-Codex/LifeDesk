<?php

declare(strict_types=1);

namespace App\Models;

use PDO;
use PDOException;
use Throwable;
use UnexpectedValueException;

final class RateLimit
{
    private const MAX_DEADLOCK_RETRIES = 3;

    public function __construct(private readonly PDO $database)
    {
    }

    /**
     * Atomically records a hit and returns the current [hits, reset_at]
     * from within a single transaction boundary.
     *
     * @return array{hits: int, reset_at: int}
     */
    public function hit(string $rateKey, int $windowSeconds): array
    {
        $rateKey = substr($rateKey, 0, 64);
        $windowSeconds = max(1, $windowSeconds);

        if ($this->database->inTransaction()) {
            return $this->executeAtomicUpsertAndRead($rateKey, $windowSeconds);
        }

        $attempt = 0;
        while (true) {
            $attempt++;
            $this->database->beginTransaction();

            try {
                $result = $this->executeAtomicUpsertAndRead($rateKey, $windowSeconds);
                $this->database->commit();

                return $result;
            } catch (PDOException $exception) {
                if ($this->database->inTransaction()) {
                    $this->database->rollBack();
                }

                if ($attempt < self::MAX_DEADLOCK_RETRIES && $this->isRetryableDeadlock($exception)) {
                    usleep(random_int(2000, 10000));
                    continue;
                }

                throw $exception;
            } catch (Throwable $exception) {
                if ($this->database->inTransaction()) {
                    $this->database->rollBack();
                }

                throw $exception;
            }
        }
    }

    public function clear(string $rateKey): void
    {
        $statement = $this->database->prepare(
            'DELETE FROM rate_limits WHERE rate_key = :rate_key'
        );
        $statement->execute(['rate_key' => substr($rateKey, 0, 64)]);
    }

    public function cleanup(): int
    {
        $statement = $this->database->prepare(
            'DELETE FROM rate_limits WHERE reset_at <= UNIX_TIMESTAMP()'
        );
        $statement->execute();

        return $statement->rowCount();
    }

    /** @return array{hits: int, reset_at: int} */
    private function executeAtomicUpsertAndRead(string $rateKey, int $windowSeconds): array
    {
        $statement = $this->database->prepare(
            'INSERT INTO rate_limits (rate_key, hits, reset_at)
             VALUES (:rate_key, 1, UNIX_TIMESTAMP() + :window_seconds)
             ON DUPLICATE KEY UPDATE
                 hits = IF(reset_at <= UNIX_TIMESTAMP(), 1, hits + 1),
                 reset_at = IF(reset_at <= UNIX_TIMESTAMP(), UNIX_TIMESTAMP() + :window_seconds_update, reset_at)'
        );

        $statement->execute([
            'rate_key' => $rateKey,
            'window_seconds' => $windowSeconds,
            'window_seconds_update' => $windowSeconds,
        ]);

        $selectStatement = $this->database->prepare(
            'SELECT hits, reset_at FROM rate_limits WHERE rate_key = :rate_key'
        );
        $selectStatement->execute(['rate_key' => $rateKey]);
        $row = $selectStatement->fetch();

        if (!is_array($row)) {
            throw new UnexpectedValueException('Failed to retrieve rate limit record after atomic upsert.');
        }

        return [
            'hits' => (int) $row['hits'],
            'reset_at' => (int) $row['reset_at'],
        ];
    }

    private function isRetryableDeadlock(PDOException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());
        $driverCode = (int) ($exception->errorInfo[1] ?? 0);

        return $sqlState === '40001' || $driverCode === 1213;
    }
}
