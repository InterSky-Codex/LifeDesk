<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\UnsignedBigIntId;
use PDO;
use UnexpectedValueException;

final class AuditLog
{
    public function __construct(private readonly PDO $database)
    {
    }

    public function record(
        int|string|null $actorId,
        string $action,
        string $targetType,
        int|string|null $targetId = null,
        ?array $details = null,
        ?string $ipAddress = null
    ): int|string {
        $normalizedActorId = $actorId !== null ? UnsignedBigIntId::normalize($actorId) : null;
        $normalizedTargetId = $targetId !== null ? UnsignedBigIntId::normalize($targetId) : null;

        $jsonDetails = $details !== null ? json_encode($details, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null;

        $statement = $this->database->prepare(
            'INSERT INTO audit_logs (
                actor_id, action, target_type, target_id, details, ip_address
             ) VALUES (
                :actor_id, :action, :target_type, :target_id, :details, :ip_address
             )'
        );

        $statement->execute([
            'actor_id' => $normalizedActorId,
            'action' => substr($action, 0, 60),
            'target_type' => substr($targetType, 0, 40),
            'target_id' => $normalizedTargetId,
            'details' => $jsonDetails,
            'ip_address' => $ipAddress !== null ? substr($ipAddress, 0, 45) : null,
        ]);

        $id = UnsignedBigIntId::normalize($this->database->lastInsertId());
        if ($id === null) {
            throw new UnexpectedValueException('Database did not return a valid audit log ID.');
        }

        return UnsignedBigIntId::toPhpValue($id);
    }

    public function findPaginated(
        ?string $action = null,
        int|string|null $actorId = null,
        int $page = 1,
        int $perPage = 25
    ): array {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $offset = ($page - 1) * $perPage;

        $conditions = [];
        $params = [];

        if ($action !== null && $action !== '') {
            $conditions[] = 'a.action = :action';
            $params['action'] = $action;
        }

        if ($actorId !== null) {
            $normalizedActorId = UnsignedBigIntId::normalize($actorId);
            if ($normalizedActorId !== null) {
                $conditions[] = 'a.actor_id = :actor_id';
                $params['actor_id'] = $normalizedActorId;
            }
        }

        $whereClause = $conditions !== [] ? 'WHERE ' . implode(' AND ', $conditions) : '';

        $countStatement = $this->database->prepare(
            "SELECT COUNT(*) FROM audit_logs a {$whereClause}"
        );
        $countStatement->execute($params);
        $total = (int) $countStatement->fetchColumn();

        $statement = $this->database->prepare(
            "SELECT a.*, u.name as actor_name, u.email as actor_email
             FROM audit_logs a
             LEFT JOIN users u ON u.id = a.actor_id
             {$whereClause}
             ORDER BY a.created_at DESC, a.id DESC
             LIMIT :limit OFFSET :offset"
        );

        foreach ($params as $key => $val) {
            $statement->bindValue(':' . $key, $val);
        }
        $statement->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
        $statement->execute();

        $items = $statement->fetchAll();

        return [
            'items' => is_array($items) ? $items : [],
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => (int) ceil($total / $perPage),
        ];
    }
}
