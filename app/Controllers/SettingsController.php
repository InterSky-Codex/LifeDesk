<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Helpers\Csrf;
use App\Helpers\Flash;
use App\Models\User;
use App\Services\AuthService;
use App\Services\UserPreferencesService;
use InvalidArgumentException;
use LogicException;
use PDOException;
use RuntimeException;
use UnexpectedValueException;

final class SettingsController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly User $users,
        private readonly ?UserPreferencesService $preferences = null
    ) {
    }

    public function show(Request $request): Response
    {
        $user = $this->user();
        $oldName = Flash::pull('settings_name_old');
        $nameError = Flash::pull('settings_name_error');
        $formError = Flash::pull('settings_form_error');
        $success = Flash::pull('settings_success');
        $notice = Flash::pull('settings_notice');
        $preferencesSuccess = Flash::pull('settings_preferences_success');
        $preferencesError = Flash::pull('settings_preferences_error');
        $preferences = UserPreferencesService::defaults();
        $canSavePreferences = $this->preferences !== null;

        if ($this->preferences !== null) {
            try {
                $preferences = $this->preferences->forUser($user['id']);
            } catch (PDOException | UnexpectedValueException $exception) {
                $this->logPreferencesFailure('load', $exception);
                $canSavePreferences = false;
                $preferencesError = 'Preferences could not be loaded. Try again later.';
            }
        } elseif (!is_string($preferencesError)) {
            $preferencesError = 'Preferences are unavailable. Try again later.';
        }

        $content = $this->render('settings/profile', [
            'user' => $user,
            'name' => is_string($oldName) ? $oldName : $user['name'],
            'nameError' => is_string($nameError) ? $nameError : null,
            'formError' => is_string($formError) ? $formError : null,
            'success' => is_string($success) ? $success : null,
            'notice' => is_string($notice) ? $notice : null,
            'preferences' => $preferences,
            'preferencesSuccess' => is_string($preferencesSuccess) ? $preferencesSuccess : null,
            'preferencesError' => is_string($preferencesError) ? $preferencesError : null,
            'canSavePreferences' => $canSavePreferences,
            'timezones' => UserPreferencesService::timezones(),
            'csrfToken' => Csrf::token(),
        ]);

        return $this->layout('Profile settings | LifeDesk', $content, $user, $preferences);
    }

    public function updateProfile(Request $request): Response
    {
        $token = $request->input('_token');
        if (!Csrf::validate(is_string($token) ? $token : null)) {
            return Response::html('Invalid request token.', 419);
        }

        $user = $this->user();
        $submittedName = $request->input('name');
        $name = $this->normalizeName($submittedName);
        if ($name === null) {
            $message = 'Enter a display name.';
            if (is_string($submittedName) && preg_match('//u', $submittedName) !== 1) {
                $message = 'Enter a valid display name.';
            }
            $this->rememberValidationError($submittedName, $message);

            return Response::redirect('/settings');
        }

        $length = preg_match_all('/./us', $name);
        if ($length === false) {
            $this->rememberValidationError($submittedName, 'Enter a valid display name.');

            return Response::redirect('/settings');
        }
        if ($length > 120) {
            $this->rememberValidationError($submittedName, 'Use 120 characters or fewer.');

            return Response::redirect('/settings');
        }

        try {
            $result = $this->users->updateName($user['id'], $name);
        } catch (PDOException | UnexpectedValueException $exception) {
            error_log(sprintf(
                '[LifeDesk] Unable to update profile display name (%s, code %s).',
                get_class($exception),
                (string) $exception->getCode()
            ));
            Flash::put('settings_name_old', $name);
            Flash::put('settings_form_error', 'Your display name could not be updated. Try again.');

            return Response::redirect('/settings');
        }

        switch ($result) {
            case User::NAME_UPDATE_UPDATED:
                Flash::put('settings_success', 'Display name updated.');
                break;
            case User::NAME_UPDATE_UNCHANGED:
                Flash::put('settings_notice', 'Your display name is already up to date.');
                break;
            case User::NAME_UPDATE_NOT_FOUND:
                Flash::put('settings_name_old', $name);
                Flash::put('settings_form_error', 'Your profile could not be found. Sign in again and try again.');
                break;
            default:
                throw new LogicException('Unexpected profile name update result.');
        }

        return Response::redirect('/settings');
    }

    public function updatePreferences(Request $request): Response
    {
        $token = $request->input('_token');
        if (!Csrf::validate(is_string($token) ? $token : null)) {
            return Response::html('Invalid request token.', 419);
        }

        if ($this->preferences === null) {
            return Response::html('Preferences are unavailable. Try again later.', 503);
        }

        $user = $this->user();
        $input = [
            'theme' => $request->input('theme'),
            'timezone' => $request->input('timezone'),
            'date_format' => $request->input('date_format'),
            'time_format' => $request->input('time_format'),
            'landing_page' => $request->input('landing_page'),
        ];

        try {
            $this->preferences->saveForUser($user['id'], $input);
        } catch (InvalidArgumentException) {
            Flash::put('settings_preferences_error', 'Choose valid values for all preferences.');

            return Response::redirect('/settings');
        } catch (PDOException | UnexpectedValueException $exception) {
            $this->logPreferencesFailure('save', $exception);
            Flash::put('settings_preferences_error', 'Preferences could not be saved. Try again.');

            return Response::redirect('/settings');
        }

        Flash::put('settings_preferences_success', 'Preferences saved.');

        return Response::redirect('/settings');
    }

    public function updateTheme(Request $request): Response
    {
        $token = $request->input('_token');
        if (!Csrf::validate(is_string($token) ? $token : null)) {
            return Response::json(['error' => 'Invalid request token.'], 419);
        }

        if ($this->preferences === null) {
            return Response::json(['error' => 'Preferences are unavailable.'], 503);
        }

        $user = $this->user();

        try {
            $theme = $this->preferences->setThemeForUser($user['id'], $request->input('theme'));
        } catch (InvalidArgumentException) {
            return Response::json(['error' => 'Choose a valid theme.'], 422);
        } catch (PDOException | UnexpectedValueException $exception) {
            $this->logPreferencesFailure('save theme', $exception);

            return Response::json(['error' => 'Theme could not be saved. Try again.'], 500);
        }

        return Response::json(['theme' => $theme]);
    }

    private function user(): array
    {
        return $this->auth->user() ?? throw new RuntimeException('Authenticated settings route has no user.');
    }

    private function normalizeName(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $name = preg_replace('/^\s+|\s+$/u', '', $value);

        return is_string($name) && $name !== '' ? $name : null;
    }

    private function rememberValidationError(mixed $submittedName, string $message): void
    {
        Flash::put('settings_name_old', is_string($submittedName) ? $submittedName : '');
        Flash::put('settings_name_error', $message);
    }

    private function layout(string $title, string $content, array $user, array $preferences): Response
    {
        return Response::html(
            $this->render('layouts/app', [
                'pageTitle' => $title,
                'content' => $content,
                'user' => ['name' => $user['name'], 'role' => $user['role']],
                'csrfToken' => Csrf::token(),
                'themePreference' => $preferences['theme'],
                'currentPage' => 'Settings',
            ])
        );
    }

    private function logPreferencesFailure(string $operation, PDOException | UnexpectedValueException $exception): void
    {
        error_log(sprintf(
            '[LifeDesk] Unable to %s user preferences (%s, code %s).',
            $operation,
            get_class($exception),
            (string) $exception->getCode()
        ));
    }

    private function render(string $view, array $data): string
    {
        extract($data, EXTR_SKIP);
        ob_start();
        require BASE_PATH . '/resources/views/' . $view . '.php';

        return (string) ob_get_clean();
    }
}
