<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\DuplicateEmailException;
use App\Exceptions\RegistrationValidationException;
use App\Models\User;
use PDO;
use PDOException;
use Throwable;
use UnexpectedValueException;

final class UserRegistrationService
{
    public const MIN_PASSWORD_LENGTH = 12;
    public const MAX_PASSWORD_LENGTH = 255;
    public const MAX_NAME_LENGTH = 120;
    public const MAX_EMAIL_LENGTH = 254;

    public function __construct(
        private readonly PDO $database,
        private readonly User $users,
        private readonly AuditLogService $auditLogs
    ) {
    }

    /**
     * Validate input, enforce server-assigned regular_user + pending state,
     * persist the account, and write a sanitized audit log entry.
     *
     * @return array{id: int|string, name: string, email: string, role: string, status: string}
     */
    public function register(array $input, ?string $ipAddress = null): array
    {
        [$name, $email, $password] = $this->validateInput($input);

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        if (!is_string($passwordHash) || $passwordHash === '') {
            throw new UnexpectedValueException('Password hashing failed.');
        }

        $startedTransaction = !$this->database->inTransaction();
        if ($startedTransaction) {
            $this->database->beginTransaction();
        }

        try {
            $userId = $this->users->createPendingUser($name, $email, $passwordHash);

            $emailDomain = '';
            $atPosition = strrpos($email, '@');
            if ($atPosition !== false) {
                $emailDomain = substr($email, $atPosition + 1);
            }

            $this->auditLogs->log(
                null,
                'user.registered',
                'user',
                $userId,
                [
                    'role' => User::ROLE_REGULAR_USER,
                    'status' => User::STATUS_PENDING,
                    'email_domain' => $emailDomain,
                ],
                $ipAddress
            );

            if ($startedTransaction) {
                $this->database->commit();
            }

            return [
                'id' => $userId,
                'name' => $name,
                'email' => $email,
                'role' => User::ROLE_REGULAR_USER,
                'status' => User::STATUS_PENDING,
            ];
        } catch (DuplicateEmailException $exception) {
            if ($startedTransaction && $this->database->inTransaction()) {
                $this->database->rollBack();
            }

            throw $exception;
        } catch (PDOException $exception) {
            if ($startedTransaction && $this->database->inTransaction()) {
                $this->database->rollBack();
            }

            if (User::isDuplicateEmailKeyException($exception)) {
                throw new DuplicateEmailException('Duplicate email address.', 1062, $exception);
            }

            throw $exception;
        } catch (Throwable $exception) {
            if ($startedTransaction && $this->database->inTransaction()) {
                $this->database->rollBack();
            }

            throw $exception;
        }
    }

    /** @return array{0: string, 1: string, 2: string} */
    private function validateInput(array $input): array
    {
        $errors = [];

        $rawName = $input['name'] ?? '';
        $name = '';
        if (!is_string($rawName) || preg_match('//u', $rawName) !== 1) {
            $errors['name'] = 'Enter a valid full name.';
        } else {
            $name = trim($rawName);
            $nameLength = preg_match_all('/./us', $name);
            if ($name === '' || $nameLength === false || $nameLength > self::MAX_NAME_LENGTH) {
                $errors['name'] = 'Enter a valid name up to 120 characters.';
            }
        }

        $rawEmail = $input['email'] ?? '';
        $email = '';
        if (!is_string($rawEmail) || preg_match('//u', $rawEmail) !== 1) {
            $errors['email'] = 'Enter a valid email address.';
        } else {
            $email = strtolower(trim($rawEmail));
            if (
                $email === ''
                || strlen($email) > self::MAX_EMAIL_LENGTH
                || preg_match('/[\x00-\x1F\x7F\s]/', $email) === 1
                || !filter_var($email, FILTER_VALIDATE_EMAIL)
            ) {
                $errors['email'] = 'Enter a valid email address.';
            }
        }

        $rawPassword = $input['password'] ?? '';
        $password = '';
        if (!is_string($rawPassword) || preg_match('//u', $rawPassword) !== 1) {
            $errors['password'] = 'Password must be a valid string.';
        } else {
            $password = $rawPassword;
            $passwordLen = strlen($password);
            if ($passwordLen < self::MIN_PASSWORD_LENGTH) {
                $errors['password'] = 'Password must contain at least 12 characters.';
            } elseif ($passwordLen > self::MAX_PASSWORD_LENGTH) {
                $errors['password'] = 'Password must not exceed 255 characters.';
            }
        }

        $rawConfirmation = $input['password_confirmation'] ?? '';
        if (!is_string($rawConfirmation) || preg_match('//u', $rawConfirmation) !== 1 || $rawConfirmation === '') {
            $errors['password_confirmation'] = 'Confirm your password.';
        } elseif (is_string($rawPassword) && preg_match('//u', $rawPassword) === 1 && !hash_equals($rawPassword, $rawConfirmation)) {
            $errors['password_confirmation'] = 'Password confirmation does not match.';
        }

        if ($errors !== []) {
            throw new RegistrationValidationException($errors);
        }

        return [$name, $email, $password];
    }
}
