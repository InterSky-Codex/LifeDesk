<?php

declare(strict_types=1);

use App\Core\Session;
use App\Models\User;
use App\Services\AuthService;
require dirname(__DIR__) . '/vendor/autoload.php';

function expectAuthUserId(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

final class AuthUserIdDatabase extends PDO
{
    public array $executions = [];
    public string $insertId = '9223372036854775808';
    public mixed $fetchResult = false;

    public function __construct()
    {
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new AuthUserIdStatement($this, $query);
    }

    public function lastInsertId(?string $name = null): string|false
    {
        return $this->insertId;
    }

    public function record(string $query, array $parameters): mixed
    {
        $this->executions[] = ['query' => $query, 'parameters' => $parameters];
        return $this->fetchResult;
    }
}

final class AuthUserIdStatement extends PDOStatement
{
    private mixed $result = null;

    public function __construct(
        private readonly AuthUserIdDatabase $database,
        private readonly string $query
    ) {
    }

    public function execute(?array $params = null): bool
    {
        $this->result = $this->database->record($this->query, $params ?? []);
        return true;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return $this->result;
    }
}

final class AuthUserIdFakeUser extends User
{
    public array $lookups = [];

    public function __construct()
    {
    }

    public function findByEmail(string $email): ?array
    {
        return [
            'id' => '9223372036854775808',
            'status' => 'active',
            'password_hash' => password_hash('correct horse battery staple', PASSWORD_DEFAULT),
        ];
    }

    public function findActiveById(int|string $id): ?array
    {
        $this->lookups[] = $id;
        return ['id' => (string) $id, 'status' => 'active'];
    }
}

$database = new AuthUserIdDatabase();
$users = new User($database);
expectAuthUserId(
    $users->createActiveRegularUser('Large ID', 'large-id@example.invalid', 'hash') === '9223372036854775808',
    'User creation narrowed an unsigned BIGINT ID.'
);
expectAuthUserId(
    str_contains($database->executions[0]['query'], 'INSERT INTO users')
        && $database->executions[0]['parameters']['role'] === 'regular_user'
        && $database->executions[0]['parameters']['status'] === 'active',
    'Regular user creation did not use the fixed role and active status.'
);

$database->fetchResult = ['id' => '9223372036854775808', 'status' => 'active'];
expectAuthUserId(
    $users->findActiveById('9223372036854775808') !== null
        && $database->executions[1]['parameters']['id'] === '9223372036854775808',
    'User lookup did not preserve the unsigned BIGINT ID parameter.'
);

session_save_path(sys_get_temp_dir());
$fakeUsers = new AuthUserIdFakeUser();
$auth = new AuthService($fakeUsers);
Session::start([
    'name' => 'lifedesk_auth_id_test',
    'lifetime' => 0,
    'path' => '/',
    'secure' => false,
    'httponly' => true,
    'samesite' => 'Lax',
]);

try {
    expectAuthUserId(
        $auth->attempt('large-id@example.invalid', 'correct horse battery staple'),
        'Authentication rejected the valid account.'
    );
    expectAuthUserId(
        $_SESSION['auth_user_id'] === '9223372036854775808',
        'Authentication narrowed the user ID in the session.'
    );
    expectAuthUserId($auth->user() !== null, 'The authenticated large-ID user could not be loaded.');
    expectAuthUserId(
        $fakeUsers->lookups === ['9223372036854775808'],
        'The session user lookup narrowed the user ID.'
    );
} finally {
    Session::destroy();
}

echo "Auth/user unsigned BIGINT ID tests passed.\n";
