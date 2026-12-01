<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLog;

final class AuditLogService
{
    private const ALLOWED_DETAIL_KEYS = [
        'role',
        'previous_role',
        'status',
        'previous_status',
        'reason',
        'invitation_id',
        'request_id',
        'delivery_status',
        'delivery_error',
        'email_domain',
        'name_prefix',
    ];

    public function __construct(private readonly AuditLog $auditLog)
    {
    }

    public function log(
        int|string|null $actorId,
        string $action,
        string $targetType,
        int|string|null $targetId = null,
        ?array $details = null,
        ?string $ipAddress = null
    ): int|string {
        $filteredDetails = null;
        if ($details !== null) {
            $filteredDetails = [];
            foreach ($details as $key => $value) {
                if (in_array($key, self::ALLOWED_DETAIL_KEYS, true)) {
                    // Ensure strings are sanitized, no massive blobs or secrets
                    if (is_scalar($value)) {
                        $filteredDetails[$key] = is_string($value) ? substr($value, 0, 255) : $value;
                    } elseif (is_null($value)) {
                        $filteredDetails[$key] = null;
                    }
                }
            }
        }

        $ip = $ipAddress ?? $this->resolveClientIp();

        return $this->auditLog->record(
            $actorId,
            $action,
            $targetType,
            $targetId,
            $filteredDetails,
            $ip
        );
    }

    private function resolveClientIp(): ?string
    {
        $rawIp = $_SERVER['REMOTE_ADDR'] ?? null;
        if (!is_string($rawIp)) {
            return null;
        }

        $filtered = filter_var($rawIp, FILTER_VALIDATE_IP);

        return is_string($filtered) ? $filtered : null;
    }
}
