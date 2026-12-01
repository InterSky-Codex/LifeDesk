<?php

declare(strict_types=1);

/**
 * Resets and seeds isolated, deterministic baseline fixtures inside lifedesk_testing ONLY.
 */
function resetTestingDatabaseFixtures(PDO $database): void
{
    $activeDb = $database->query('SELECT DATABASE()')->fetchColumn();
    if ($activeDb !== 'lifedesk_testing') {
        throw new RuntimeException('Refusing to reset fixtures outside lifedesk_testing.');
    }

    if (($_ENV['APP_ENV'] ?? null) !== 'testing') {
        throw new RuntimeException('Refusing to reset fixtures outside the testing environment.');
    }

    if ($database->inTransaction()) {
        $database->rollBack();
    }

    $tables = [
        'learning_materials',
        'learning_categories',
        'audit_logs',
        'calendar_events',
        'documents',
        'finance_transactions',
        'notes',
        'rate_limits',
        'tasks',
        'user_email_claims',
        'user_invitations',
        'user_preferences',
        'user_registration_requests',
        'users',
    ];

    foreach ($tables as $table) {
        $database->exec("DELETE FROM `{$table}`");
    }

    $database->beginTransaction();
    try {
        $insertUser = $database->prepare(
            'INSERT INTO users (id, name, email, password_hash, role, status)
             VALUES (:id, :name, :email, :password_hash, :role, :status)'
        );

        $baselineUsers = [
            [10, 'LifeDesk Administrator', 'admin@lifedesk.local', 'administrator', 'active'],
            [11, 'Regular User 1', 'user1@lifedesk.local', 'regular_user', 'active'],
            [12, 'Regular User 2', 'user2@lifedesk.local', 'regular_user', 'active'],
            [13, 'Regular User 3', 'user3@lifedesk.local', 'regular_user', 'active'],
            [14, 'Regular User 4', 'user4@lifedesk.local', 'regular_user', 'active'],
        ];

        foreach ($baselineUsers as [$id, $name, $email, $role, $status]) {
            $passwordHash = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
            if (!is_string($passwordHash) || $passwordHash === '') {
                throw new RuntimeException('Unable to hash baseline testing password.');
            }

            $insertUser->execute([
                'id' => $id,
                'name' => $name,
                'email' => $email,
                'password_hash' => $passwordHash,
                'role' => $role,
                'status' => $status,
            ]);
        }

        $insertTask = $database->prepare(
            "INSERT INTO tasks (user_id, title, description, status, priority, due_date, category)
             VALUES (:user_id, :title, :description, 'todo', 'medium', NULL, 'Testing')"
        );
        $insertTask->execute([
            'user_id' => 11,
            'title' => 'Isolated Testing Baseline Task',
            'description' => 'Controlled fixture task owned by Regular User 1 in lifedesk_testing.',
        ]);

        $database->commit();
    } catch (Throwable $exception) {
        if ($database->inTransaction()) {
            $database->rollBack();
        }
        throw $exception;
    }

    $database->exec('ALTER TABLE users AUTO_INCREMENT = 15');
}
