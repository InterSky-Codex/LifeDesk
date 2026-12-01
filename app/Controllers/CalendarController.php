<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Helpers\Csrf;
use App\Helpers\Flash;
use App\Services\AuthService;
use App\Services\CalendarEventService;
use App\Services\UserPreferencesService;
use InvalidArgumentException;
use PDOException;
use RuntimeException;
use UnexpectedValueException;

final class CalendarController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly CalendarEventService $events,
        private readonly UserPreferencesService $preferences
    ) {
    }

    public function index(Request $request): Response
    {
        $user = $this->user();
        try {
            $preferences = $this->preferences->forUser($user['id']);
        } catch (PDOException | UnexpectedValueException $exception) {
            $this->logFailure('load calendar preferences', $exception);

            return Response::html('Calendar could not be loaded. Try again later.', 503);
        }

        $content = $this->render('calendar/index', [
            'success' => Flash::pull('success'),
            'error' => Flash::pull('error'),
            'timezone' => $preferences['timezone'],
        ]);

        return Response::html($this->render('layouts/app', [
            'pageTitle' => 'Calendar | LifeDesk',
            'content' => $content,
            'user' => $user,
            'csrfToken' => Csrf::token(),
            'themePreference' => $preferences['theme'],
            'currentPage' => 'Calendar',
        ]));
    }

    public function events(Request $request): Response
    {
        $user = $this->user();
        try {
            $events = $this->events->eventsForUserRange(
                $user['id'],
                $request->query('start'),
                $request->query('end'),
                $request->query('category')
            );

            return Response::json($events);
        } catch (InvalidArgumentException $exception) {
            return Response::json(['error' => $exception->getMessage()], 422);
        } catch (PDOException | UnexpectedValueException $exception) {
            $this->logFailure('load calendar events', $exception);

            return Response::json(['error' => 'Calendar events could not be loaded.'], 503);
        }
    }

    public function store(Request $request): Response
    {
        if (($csrf = $this->csrf($request)) !== null) {
            return $csrf;
        }

        $user = $this->user();
        try {
            $this->events->createForUser($user['id'], $this->input($request));
            Flash::put('success', 'Event created.');

            return Response::redirect('/calendar');
        } catch (InvalidArgumentException $exception) {
            Flash::put('error', $exception->getMessage());

            return Response::redirect('/calendar');
        } catch (PDOException | UnexpectedValueException $exception) {
            $this->logFailure('create calendar event', $exception);
            Flash::put('error', 'The event could not be saved. Try again.');

            return Response::redirect('/calendar');
        }
    }

    public function edit(Request $request): Response
    {
        $user = $this->user();
        $eventId = $this->routeEventId($request);
        if ($eventId === null) {
            return Response::notFound();
        }

        try {
            $event = $this->events->findForUser($eventId, $user['id']);
            if ($event === null) {
                return Response::notFound();
            }

            return Response::json(['event' => $event]);
        } catch (PDOException | UnexpectedValueException $exception) {
            $this->logFailure('load calendar event', $exception);

            return Response::json(['error' => 'Calendar event could not be loaded.'], 503);
        }
    }

    public function update(Request $request): Response
    {
        if (($csrf = $this->csrf($request)) !== null) {
            return $csrf;
        }

        $user = $this->user();
        $eventId = $this->routeEventId($request);
        if ($eventId === null) {
            return Response::notFound();
        }

        try {
            if ($this->events->updateForUser($eventId, $user['id'], $this->input($request)) === null) {
                return Response::notFound();
            }
            Flash::put('success', 'Event updated.');
        } catch (InvalidArgumentException $exception) {
            Flash::put('error', $exception->getMessage());
        } catch (PDOException | UnexpectedValueException $exception) {
            $this->logFailure('update calendar event', $exception);
            Flash::put('error', 'The event could not be updated. Try again.');
        }

        return Response::redirect('/calendar');
    }

    public function delete(Request $request): Response
    {
        if (($csrf = $this->csrf($request)) !== null) {
            return $csrf;
        }

        $user = $this->user();
        $eventId = $this->routeEventId($request);
        if ($eventId === null) {
            return Response::notFound();
        }

        try {
            if (!$this->events->deleteForUser($eventId, $user['id'])) {
                return Response::notFound();
            }
            Flash::put('success', 'Event deleted.');
        } catch (PDOException | UnexpectedValueException $exception) {
            $this->logFailure('delete calendar event', $exception);
            Flash::put('error', 'The event could not be deleted. Try again.');
        }

        return Response::redirect('/calendar');
    }

    private function user(): array
    {
        return $this->auth->user() ?? throw new RuntimeException('Authenticated calendar route has no user.');
    }

    private function csrf(Request $request): ?Response
    {
        $token = $request->input('_token');

        return Csrf::validate(is_string($token) ? $token : null)
            ? null
            : Response::html('Invalid request token.', 419);
    }

    private function routeEventId(Request $request): ?int
    {
        $value = $request->route('event');
        if (!is_string($value) || ctype_digit($value) === false) {
            return null;
        }

        $eventId = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return is_int($eventId) ? $eventId : null;
    }

    private function input(Request $request): array
    {
        return [
            'title' => $request->input('title'),
            'description' => $request->input('description'),
            'location' => $request->input('location'),
            'category' => $request->input('category'),
            'is_all_day' => $request->input('is_all_day'),
            'start_at_local' => $request->input('start_at_local'),
            'end_at_local' => $request->input('end_at_local'),
            'start_date' => $request->input('start_date'),
            'end_date_exclusive' => $request->input('end_date_exclusive'),
        ];
    }

    private function render(string $view, array $data): string
    {
        extract($data, EXTR_SKIP);
        ob_start();
        require BASE_PATH . '/resources/views/' . $view . '.php';

        return (string) ob_get_clean();
    }

    private function logFailure(string $operation, PDOException | UnexpectedValueException $exception): void
    {
        error_log(sprintf(
            '[LifeDesk] Unable to %s (%s, code %s).',
            $operation,
            get_class($exception),
            (string) $exception->getCode()
        ));
    }
}
