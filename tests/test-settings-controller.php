<?php

declare(strict_types=1);

use App\Controllers\SettingsController;
use App\Core\Request;
use App\Models\User;
use App\Services\AuthService;

require dirname(__DIR__) . '/vendor/autoload.php';

define('BASE_PATH', dirname(__DIR__));

function h(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function expectSettings(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

final class FakeUserDatabase extends PDO
{
    public ?string $storedName = 'Diarra';
    public int $affectedRows = 1;
    public bool $applyUpdate = true;
    public ?PDOException $updateException = null;
    public ?string $changeNameBeforeUpdate = null;
    public bool $overrideNextSelect = false;
    public mixed $nextSelectValue = false;
    public int $updateExecutions = 0;
    public int $lastAffectedRows = 0;
    /** @var list<array{query: string, parameters: array}> */
    public array $executions = [];

    public function __construct()
    {
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new FakeUserStatement($this, $query);
    }

    public function executeFake(string $query, ?array $parameters): mixed
    {
        $parameters ??= [];
        $this->executions[] = ['query' => $query, 'parameters' => $parameters];

        if (str_starts_with(ltrim($query), 'SELECT name')) {
            if ($this->overrideNextSelect) {
                $this->overrideNextSelect = false;

                return $this->nextSelectValue;
            }

            return $this->storedName ?? false;
        }

        if (str_starts_with(ltrim($query), 'UPDATE users')) {
            $this->updateExecutions++;
            if ($this->updateException !== null) {
                throw $this->updateException;
            }
            if ($this->changeNameBeforeUpdate !== null) {
                $this->storedName = $this->changeNameBeforeUpdate;
                $this->changeNameBeforeUpdate = null;
            }
            if ($this->storedName !== $parameters['current_name']) {
                $this->lastAffectedRows = 0;

                return true;
            }

            $this->lastAffectedRows = $this->affectedRows;
            if ($this->applyUpdate && $this->storedName !== null) {
                $this->storedName = $parameters['name'];
            }

            return true;
        }

        throw new UnexpectedValueException('Unexpected SQL passed to fake PDO.');
    }
}

final class FakeUserStatement extends PDOStatement
{
    private mixed $result = null;

    public function __construct(
        private readonly FakeUserDatabase $database,
        private readonly string $query
    ) {
    }

    public function execute(?array $params = null): bool
    {
        $this->result = $this->database->executeFake($this->query, $params);

        return true;
    }

    public function fetchColumn(int $column = 0): mixed
    {
        return $this->result;
    }

    public function rowCount(): int
    {
        return $this->database->lastAffectedRows;
    }
}

$exactNameDatabase = new FakeUserDatabase();
expectSettings(
    (new User($exactNameDatabase))->updateName(41, 'Diarra') === User::NAME_UPDATE_UNCHANGED,
    'An exactly identical name was not classified as unchanged.'
);
expectSettings($exactNameDatabase->updateExecutions === 0, 'An identical name unexpectedly ran an update.');

$capitalizationDatabase = new FakeUserDatabase();
expectSettings(
    (new User($capitalizationDatabase))->updateName(41, 'DIARRA') === User::NAME_UPDATE_UPDATED,
    'A capitalization-only change was not classified as updated.'
);
expectSettings($capitalizationDatabase->storedName === 'DIARRA', 'A capitalization-only change was not persisted by the fake.');

$accentDatabase = new FakeUserDatabase();
$accentDatabase->storedName = 'Jose';
expectSettings(
    (new User($accentDatabase))->updateName(41, 'José') === User::NAME_UPDATE_UPDATED,
    'An accent-only change was not classified as updated.'
);
expectSettings($accentDatabase->storedName === 'José', 'An accent-only change was not persisted by the fake.');

$changedNameDatabase = new FakeUserDatabase();
expectSettings(
    (new User($changedNameDatabase))->updateName(41, 'Amara') === User::NAME_UPDATE_UPDATED,
    'A changed name was not classified as updated.'
);
expectSettings($changedNameDatabase->storedName === 'Amara', 'A changed name was not persisted by the fake.');

$missingUserDatabase = new FakeUserDatabase();
$missingUserDatabase->storedName = null;
expectSettings(
    (new User($missingUserDatabase))->updateName(41, 'Amara') === User::NAME_UPDATE_NOT_FOUND,
    'A missing user was not classified as not found.'
);
expectSettings($missingUserDatabase->updateExecutions === 0, 'A missing user unexpectedly ran an update.');

$zeroRowsDatabase = new FakeUserDatabase();
$zeroRowsDatabase->affectedRows = 0;
expectSettings(
    (new User($zeroRowsDatabase))->updateName(41, 'Amara') === User::NAME_UPDATE_UPDATED,
    'A zero-row update was not verified against the persisted name.'
);
expectSettings($zeroRowsDatabase->storedName === 'Amara', 'The zero-row fake did not persist the requested name.');
expectSettings(
    array_column($zeroRowsDatabase->executions, 'parameters') === [
        ['id' => 41],
        ['name' => 'Amara', 'id' => 41, 'current_name' => 'Diarra'],
        ['id' => 41],
    ],
    'Model queries did not use the authenticated ID and prepared parameters.'
);
expectSettings(
    str_contains($zeroRowsDatabase->executions[1]['query'], 'WHERE id = :id')
        && str_contains($zeroRowsDatabase->executions[1]['query'], 'CAST(name AS BINARY)'),
    'Profile update did not retain ID scoping and exact old-value matching.'
);

$concurrentChangeDatabase = new FakeUserDatabase();
$concurrentChangeDatabase->changeNameBeforeUpdate = 'Concurrent update';
$concurrentChangeThrown = false;
try {
    (new User($concurrentChangeDatabase))->updateName(41, 'Amara');
} catch (UnexpectedValueException) {
    $concurrentChangeThrown = true;
}
expectSettings($concurrentChangeThrown, 'A concurrent name change was overwritten or reported as success.');
expectSettings(
    $concurrentChangeDatabase->storedName === 'Concurrent update',
    'The concurrent name change was overwritten.'
);

$unpersistedNameDatabase = new FakeUserDatabase();
$unpersistedNameDatabase->affectedRows = 0;
$unpersistedNameDatabase->applyUpdate = false;
$unpersistedNameThrown = false;
try {
    (new User($unpersistedNameDatabase))->updateName(41, 'Amara');
} catch (UnexpectedValueException) {
    $unpersistedNameThrown = true;
}
expectSettings($unpersistedNameThrown, 'A name that was not persisted was not rejected explicitly.');

$databaseError = new FakeUserDatabase();
$databaseError->updateException = new PDOException('database failure');
$databaseErrorThrown = false;
try {
    (new User($databaseError))->updateName(41, 'Amara');
} catch (PDOException) {
    $databaseErrorThrown = true;
}
expectSettings($databaseErrorThrown, 'A database exception was not propagated.');

$unexpectedResultDatabase = new FakeUserDatabase();
$unexpectedResultDatabase->overrideNextSelect = true;
$unexpectedResultDatabase->nextSelectValue = ['not', 'a', 'name'];
$unexpectedResultThrown = false;
try {
    (new User($unexpectedResultDatabase))->updateName(41, 'Amara');
} catch (UnexpectedValueException) {
    $unexpectedResultThrown = true;
}
expectSettings($unexpectedResultThrown, 'An unexpected database result was not rejected explicitly.');

$auth = new class extends AuthService {
    public array $authenticatedUser = [
        'id' => 41,
        'name' => 'Workspace User',
        'email' => 'workspace@example.test',
        'role' => 'administrator',
        'status' => 'active',
    ];

    public function __construct()
    {
    }

    public function user(): ?array
    {
        return $this->authenticatedUser;
    }
};

$users = new class extends User {
    /** @var list<array{userId: int, name: string}> */
    public array $updates = [];
    public string $updateResult = User::NAME_UPDATE_UPDATED;
    public ?Throwable $updateException = null;

    public function __construct()
    {
    }

    public function updateName(int|string $id, string $name): string
    {
        $this->updates[] = ['userId' => $id, 'name' => $name];

        if ($this->updateException !== null) {
            throw $this->updateException;
        }

        return $this->updateResult;
    }
};

$controller = new SettingsController($auth, $users);

$_SESSION = [];
$profile = $controller->show(new Request('GET', '/settings'));
expectSettings($profile->statusCode() === 200, 'Profile settings page did not return HTTP 200.');
expectSettings(str_contains($profile->content(), 'workspace@example.test'), 'Read-only email was not displayed.');
expectSettings(str_contains($profile->content(), 'Administrator'), 'Read-only role was not displayed.');
expectSettings(str_contains($profile->content(), 'Active'), 'Read-only account status was not displayed.');
expectSettings(str_contains($profile->content(), 'name="name"'), 'Display name field was missing.');
expectSettings(!str_contains($profile->content(), 'name="user_id"'), 'Profile form exposed a user_id field.');

$auth->authenticatedUser['name'] = '<script>alert(1)</script>';
$escapedProfile = $controller->show(new Request('GET', '/settings'));
expectSettings(str_contains($escapedProfile->content(), '&lt;script&gt;alert(1)&lt;/script&gt;'), 'Profile name was not escaped.');
expectSettings(!str_contains($escapedProfile->content(), '<script>alert(1)</script>'), 'Unescaped profile name was rendered.');
$auth->authenticatedUser['name'] = 'Workspace User';

$_SESSION = ['csrf_token' => 'expected-token'];
$_POST = ['_token' => 'wrong-token', 'name' => 'Should not save'];
$invalidCsrf = $controller->updateProfile(new Request('POST', '/settings/profile'));
expectSettings($invalidCsrf->statusCode() === 419, 'Invalid CSRF token was accepted.');
expectSettings($users->updates === [], 'Profile was updated despite an invalid CSRF token.');

$users->updates = [];
$invalidNames = [
    ['', 'Enter a display name.'],
    ['   ', 'Enter a display name.'],
    [str_repeat('x', 121), 'Use 120 characters or fewer.'],
    [str_repeat('é', 121), 'Use 120 characters or fewer.'],
];

foreach ($invalidNames as [$name, $message]) {
    $_SESSION = ['csrf_token' => 'valid-token'];
    $_POST = ['_token' => 'valid-token', 'name' => $name, 'user_id' => '999'];
    $response = $controller->updateProfile(new Request('POST', '/settings/profile'));
    expectSettings($response->statusCode() === 302, 'Invalid display name did not redirect back to Settings.');
    expectSettings($response->header('Location') === '/settings', 'Invalid display name redirected to the wrong page.');
    expectSettings($users->updates === [], 'Invalid display name reached the User model.');

    $page = $controller->show(new Request('GET', '/settings'));
    expectSettings(str_contains($page->content(), 'role="alert"'), 'Validation feedback was not announced.');
    expectSettings(str_contains($page->content(), h($message)), 'Validation feedback did not explain the error.');
}

$_SESSION = ['csrf_token' => 'valid-token'];
$_POST = [
    '_token' => 'valid-token',
    'name' => '  Ada Lovelace  ',
    'user_id' => '999',
];
$users->updateResult = User::NAME_UPDATE_UPDATED;
$updated = $controller->updateProfile(new Request('POST', '/settings/profile'));
expectSettings($updated->statusCode() === 302, 'Valid display name did not redirect.');
expectSettings($users->updates === [['userId' => 41, 'name' => 'Ada Lovelace']], 'Update did not use the authenticated user ID and normalized name.');
$auth->authenticatedUser['name'] = 'Ada Lovelace';
$successPage = $controller->show(new Request('GET', '/settings'));
expectSettings(str_contains($successPage->content(), 'Display name updated.'), 'Successful update feedback was not shown.');

$_SESSION = ['csrf_token' => 'valid-token'];
$_POST = ['_token' => 'valid-token', 'name' => 'Ada Lovelace'];
$users->updateResult = User::NAME_UPDATE_UNCHANGED;
$unchanged = $controller->updateProfile(new Request('POST', '/settings/profile'));
expectSettings($unchanged->statusCode() === 302, 'Unchanged display name did not redirect.');
$unchangedPage = $controller->show(new Request('GET', '/settings'));
expectSettings(str_contains($unchangedPage->content(), 'Your display name is already up to date.'), 'Unchanged display name feedback was not shown.');
expectSettings(str_contains($unchangedPage->content(), 'class="notice" role="status"'), 'Unchanged feedback was not presented neutrally.');
expectSettings(!str_contains($unchangedPage->content(), 'notice-success'), 'Unchanged display name was presented as a change.');

$_SESSION = ['csrf_token' => 'valid-token'];
$_POST = ['_token' => 'valid-token', 'name' => 'Missing account'];
$users->updateResult = User::NAME_UPDATE_NOT_FOUND;
$notFound = $controller->updateProfile(new Request('POST', '/settings/profile'));
expectSettings($notFound->statusCode() === 302, 'Missing user result did not redirect.');
$notFoundPage = $controller->show(new Request('GET', '/settings'));
expectSettings(str_contains($notFoundPage->content(), 'Your profile could not be found.'), 'Missing user feedback was not shown.');
expectSettings(!str_contains($notFoundPage->content(), 'Display name updated.'), 'Missing user was reported as updated.');

$_SESSION = ['csrf_token' => 'valid-token'];
$_POST = ['_token' => 'valid-token', 'name' => 'Database error'];
$users->updateException = new PDOException('sensitive database detail');
$databaseFailure = $controller->updateProfile(new Request('POST', '/settings/profile'));
expectSettings($databaseFailure->statusCode() === 302, 'Database failure did not redirect.');
$databaseFailurePage = $controller->show(new Request('GET', '/settings'));
expectSettings(str_contains($databaseFailurePage->content(), 'Your display name could not be updated. Try again.'), 'Database failure feedback was not generic.');
expectSettings(!str_contains($databaseFailurePage->content(), 'sensitive database detail'), 'Database exception details were exposed to the user.');
$users->updateException = null;

$_SESSION = ['csrf_token' => 'valid-token'];
$_POST = ['_token' => 'valid-token', 'name' => 'Invalid database result'];
$users->updateException = new UnexpectedValueException('internal result detail');
$unexpectedResultResponse = $controller->updateProfile(new Request('POST', '/settings/profile'));
expectSettings($unexpectedResultResponse->statusCode() === 302, 'Unexpected database result did not redirect safely.');
$unexpectedResultPage = $controller->show(new Request('GET', '/settings'));
expectSettings(str_contains($unexpectedResultPage->content(), 'Your display name could not be updated. Try again.'), 'Unexpected database result did not show a generic error.');
expectSettings(!str_contains($unexpectedResultPage->content(), 'internal result detail'), 'Unexpected database details were exposed to the user.');
$users->updateException = null;

$_SESSION = ['csrf_token' => 'valid-token'];
$_POST = ['_token' => 'valid-token', 'name' => str_repeat('é', 120)];
$users->updateResult = User::NAME_UPDATE_UPDATED;
$unicodeLimit = $controller->updateProfile(new Request('POST', '/settings/profile'));
expectSettings($unicodeLimit->statusCode() === 302, 'A 120-character Unicode name was rejected.');
expectSettings(array_slice($users->updates, -1)[0] === ['userId' => 41, 'name' => str_repeat('é', 120)], 'A valid Unicode display name was not saved intact.');

fwrite(STDOUT, "Settings controller tests passed.\n");
