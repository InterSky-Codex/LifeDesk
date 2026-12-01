<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Finance\FinanceCategories;
use App\Core\UnsignedBigIntId;
use App\Helpers\Csrf;
use App\Helpers\Flash;
use App\Services\AuthService;
use App\Services\FinanceService;
use App\Services\UserPreferencesService;
use InvalidArgumentException;
use PDOException;
use RuntimeException;
use UnexpectedValueException;

final class FinanceController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly FinanceService $finance,
        private readonly UserPreferencesService $preferences
    ) {
    }

    public function index(Request $request): Response
    {
        $user = $this->user();
        try {
            $listing = $this->finance->listActiveForUser($user['id'], $this->filters($request));
            $summary = $this->finance->monthlySummaryForUser($user['id'], $listing['filters']['month']);
            $categoryTotals = $this->finance->monthlyExpenseByCategoryForUser(
                $user['id'],
                $listing['filters']['month']
            );
        } catch (InvalidArgumentException $exception) {
            Flash::put('error', $exception->getMessage());

            return Response::redirect('/finance');
        } catch (PDOException | UnexpectedValueException $exception) {
            $this->logDatabaseFailure('load Finance transactions', $exception);

            return $this->errorPage(
                'Finance is unavailable',
                'Transaction records could not be loaded. Try again.',
                '/finance',
                $user,
                503
            );
        }

        $content = $this->render('finance/index', [
            'listing' => $listing,
            'summary' => $summary,
            'categoryTotals' => $categoryTotals,
            'categories' => FinanceCategories::all(),
            'success' => Flash::pull('success'),
            'error' => Flash::pull('error'),
            'formError' => Flash::pull('finance_form_error'),
            'oldTransaction' => $this->pullOldTransaction(),
            'csrfToken' => Csrf::token(),
        ]);

        return $this->layout('Finance | LifeDesk', $content, $user);
    }

    public function show(Request $request): Response
    {
        $user = $this->user();
        $transactionId = $this->routeTransactionId($request);
        if ($transactionId === null) {
            return Response::notFound();
        }

        try {
            $transaction = $this->finance->findActiveForUser($transactionId, $user['id']);
        } catch (PDOException | UnexpectedValueException $exception) {
            $this->logDatabaseFailure('load Finance transaction', $exception);

            return $this->errorPage(
                'Transaction is unavailable',
                'This transaction could not be loaded. Return to Finance and try again.',
                '/finance',
                $user,
                503
            );
        }
        if ($transaction === null) {
            return Response::notFound();
        }

        $content = $this->render('finance/show', [
            'transaction' => $transaction,
            'categories' => FinanceCategories::all(),
            'success' => Flash::pull('success'),
            'error' => Flash::pull('error'),
            'formError' => Flash::pull('finance_form_error'),
            'oldTransaction' => $this->pullOldTransaction(),
            'openForm' => $request->query('edit') === '1',
            'csrfToken' => Csrf::token(),
        ]);

        return $this->layout('Transaction | Finance | LifeDesk', $content, $user);
    }

    public function trash(Request $request): Response
    {
        $user = $this->user();
        try {
            $listing = $this->finance->listDeletedForUser($user['id'], $this->filters($request));
        } catch (InvalidArgumentException $exception) {
            Flash::put('error', $exception->getMessage());

            return Response::redirect('/finance/trash');
        } catch (PDOException | UnexpectedValueException $exception) {
            $this->logDatabaseFailure('load Finance trash', $exception);

            return $this->errorPage(
                'Trash is unavailable',
                'Deleted transactions could not be loaded. Try again.',
                '/finance/trash',
                $user,
                503
            );
        }

        $content = $this->render('finance/trash', [
            'listing' => $listing,
            'categories' => FinanceCategories::all(),
            'success' => Flash::pull('success'),
            'error' => Flash::pull('error'),
            'csrfToken' => Csrf::token(),
        ]);

        return $this->layout('Trash | Finance | LifeDesk', $content, $user);
    }

    public function store(Request $request): Response
    {
        if (($csrf = $this->csrf($request)) !== null) {
            return $csrf;
        }

        try {
            $this->finance->createForUser(
                $this->user()['id'],
                $this->transactionInput($request)
            );
            Flash::put('success', 'Transaction created.');

            return Response::redirect('/finance');
        } catch (InvalidArgumentException $exception) {
            $this->rememberInput($request, $exception->getMessage());

            return Response::redirect('/finance');
        } catch (PDOException | UnexpectedValueException $exception) {
            $this->logDatabaseFailure('create Finance transaction', $exception);
            $this->rememberInput($request, 'Transaction could not be saved. Check the form and try again.');

            return Response::redirect('/finance');
        }
    }

    public function update(Request $request): Response
    {
        if (($csrf = $this->csrf($request)) !== null) {
            return $csrf;
        }

        $transactionId = $this->routeTransactionId($request);
        if ($transactionId === null) {
            return Response::notFound();
        }

        try {
            $transaction = $this->finance->updateForUser(
                $transactionId,
                $this->user()['id'],
                $this->transactionInput($request)
            );
            if ($transaction === null) {
                return Response::notFound();
            }
            Flash::put('success', 'Transaction updated.');

            return Response::redirect('/finance/transactions/' . $transactionId);
        } catch (InvalidArgumentException $exception) {
            $this->rememberInput($request, $exception->getMessage());

            return Response::redirect('/finance/transactions/' . $transactionId . '?edit=1');
        } catch (PDOException | UnexpectedValueException $exception) {
            $this->logDatabaseFailure('update Finance transaction', $exception);
            $this->rememberInput($request, 'Transaction could not be updated. Check the form and try again.');

            return Response::redirect('/finance/transactions/' . $transactionId . '?edit=1');
        }
    }

    public function delete(Request $request): Response
    {
        if (($csrf = $this->csrf($request)) !== null) {
            return $csrf;
        }

        $transactionId = $this->routeTransactionId($request);
        if ($transactionId === null) {
            return Response::notFound();
        }

        try {
            if (!$this->finance->softDeleteForUser($transactionId, $this->user()['id'])) {
                return Response::notFound();
            }
            Flash::put('success', 'Transaction moved to Trash.');

            return Response::redirect('/finance');
        } catch (PDOException | UnexpectedValueException $exception) {
            $this->logDatabaseFailure('soft-delete Finance transaction', $exception);
            Flash::put('error', 'Transaction could not be moved to Trash. Try again.');

            return Response::redirect('/finance');
        }
    }

    public function restore(Request $request): Response
    {
        if (($csrf = $this->csrf($request)) !== null) {
            return $csrf;
        }

        $transactionId = $this->routeTransactionId($request);
        if ($transactionId === null) {
            return Response::notFound();
        }

        try {
            if (!$this->finance->restoreForUser($transactionId, $this->user()['id'])) {
                return Response::notFound();
            }
            Flash::put('success', 'Transaction restored.');

            return Response::redirect('/finance');
        } catch (PDOException | UnexpectedValueException $exception) {
            $this->logDatabaseFailure('restore Finance transaction', $exception);
            Flash::put('error', 'Transaction could not be restored. Try again.');

            return Response::redirect('/finance/trash');
        }
    }

    private function layout(string $title, string $content, array $user, int $statusCode = 200): Response
    {
        try {
            $preferences = $this->preferences->forUser($user['id']);
        } catch (PDOException | UnexpectedValueException $exception) {
            $this->logDatabaseFailure('load Finance page preferences', $exception);
            $preferences = UserPreferencesService::defaults();
            $content = '<div class="notice notice-error" role="alert">Workspace preferences could not be loaded. '
                . 'This page is using your system theme. Try again later.</div>' . $content;
        }

        return Response::html($this->render('layouts/app', [
            'pageTitle' => $title,
            'content' => $content,
            'user' => $user,
            'csrfToken' => Csrf::token(),
            'themePreference' => $preferences['theme'],
            'currentPage' => 'Finance',
        ]), $statusCode);
    }

    private function errorPage(
        string $title,
        string $message,
        string $returnUrl,
        array $user,
        int $statusCode
    ): Response {
        $content = $this->render('finance/error', [
            'title' => $title,
            'message' => $message,
            'returnUrl' => $returnUrl,
        ]);

        return $this->layout($title . ' | Finance | LifeDesk', $content, $user, $statusCode);
    }

    private function user(): array
    {
        return $this->auth->user() ?? throw new RuntimeException('Authenticated Finance route has no user.');
    }

    private function csrf(Request $request): ?Response
    {
        $token = $request->input('_token');

        return Csrf::validate(is_string($token) ? $token : null)
            ? null
            : Response::html('Invalid request token.', 419);
    }

    private function routeTransactionId(Request $request): ?string
    {
        return UnsignedBigIntId::normalize($request->route('transaction'));
    }

    private function transactionInput(Request $request): array
    {
        return [
            'type' => $request->input('type'),
            'amount' => $request->input('amount'),
            'currency_code' => $request->input('currency_code', 'IDR'),
            'transaction_date' => $request->input('transaction_date'),
            'category_code' => $request->input('category_code'),
            'description' => $request->input('description'),
        ];
    }

    private function filters(Request $request): array
    {
        return [
            'search' => $request->query('q'),
            'type' => $request->query('type'),
            'category_code' => $request->query('category_code'),
            'month' => $request->query('month'),
            'date_from' => $request->query('date_from'),
            'date_to' => $request->query('date_to'),
            'page' => $request->query('page', 1),
            'page_size' => $request->query('page_size', 20),
        ];
    }

    private function rememberInput(Request $request, string $error): void
    {
        $input = [];
        foreach ($this->transactionInput($request) as $key => $value) {
            if (is_string($value)) {
                $input[$key] = $value;
            }
        }

        Flash::put('finance_old_transaction', $input);
        Flash::put('finance_form_error', $error);
    }

    private function pullOldTransaction(): ?array
    {
        $input = Flash::pull('finance_old_transaction');

        return is_array($input) ? $input : null;
    }

    private function render(string $view, array $data): string
    {
        extract($data, EXTR_SKIP);
        ob_start();
        require BASE_PATH . '/resources/views/' . $view . '.php';

        return (string) ob_get_clean();
    }

    private function logDatabaseFailure(string $operation, PDOException | UnexpectedValueException $exception): void
    {
        error_log(sprintf(
            '[LifeDesk] Unable to %s (%s, code %s).',
            $operation,
            get_class($exception),
            (string) $exception->getCode()
        ));
    }
}
