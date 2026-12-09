<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/auth_guard.php';
require_once __DIR__ . '/../config/csrf.php';
require_once __DIR__ . '/../helpers/format.php';
require_once __DIR__ . '/../helpers/input.php';
require_once __DIR__ . '/../models/Expense.php';

class ExpenseController
{
    public function handleRequest(): void
    {
        require_login();
        $action = input_string($_GET, 'action', 40) ?? 'index';

        switch ($action) {
            case 'create':
                $this->create();
                break;
            case 'delete':
                $this->delete();
                break;
            case 'index':
            default:
                $this->index();
                break;
        }
    }

    public function index(): void
    {
        $userId        = current_user_id();
        $expenseFormId = form_id_create('expense_create');
        release_session_lock_for_get();
        $page   = max(1, input_int($_GET, 'p', 1) ?? 1);
        $filters = [
            'category' => input_string($_GET, 'category', 40) ?? '',
            'from'     => input_date($_GET, 'from') ?? '',
            'to'       => input_date($_GET, 'to') ?? '',
        ];

        $result     = Expense::paginate($userId, $filters, $page, 20);
        $todayDate  = Expense::todayDhaka();
        $todayTotal = Expense::getTotalForRange($userId, $todayDate, $todayDate);

        $activePage = 'expenses';
        $pageTitle  = t('exp_title');
        require __DIR__ . '/../views/expenses/index.php';
    }

    public function create(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?page=expenses');
            exit;
        }

        if (!csrf_verify($_POST['csrf_token'] ?? null)) {
            flash_set('danger', t('error_csrf'));
            header('Location: index.php?page=expenses');
            exit;
        }

        if (!form_id_consume($_POST['form_id'] ?? null, 'expense_create')) {
            flash_set('danger', t('error_duplicate_submit'));
            header('Location: index.php?page=expenses');
            exit;
        }

        $userId        = current_user_id();
        $category      = input_string($_POST, 'category', 40) ?? 'other';
        $amount        = input_decimal($_POST, 'amount', 0.01, 9999999999.99) ?? 0.0;
        $expenseDate   = input_string($_POST, 'expense_date', 20) ?? Expense::todayDhaka();
        $paymentMethod = input_string($_POST, 'payment_method', 20) ?? 'cash';
        $description   = input_string($_POST, 'description', 255) ?? '';

        try {
            Expense::create($userId, $category, $amount, $expenseDate, $description, $paymentMethod);
            flash_set('success', t('exp_created'));
        } catch (\Throwable $e) {
            error_log('EquityFlow Expense Create Error: ' . $e->getMessage());
            flash_set('danger', t('error_operation_failed'));
        }

        header('Location: index.php?page=expenses');
        exit;
    }

    public function delete(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?page=expenses');
            exit;
        }

        if (!csrf_verify($_POST['csrf_token'] ?? null)) {
            flash_set('danger', t('error_csrf'));
            header('Location: index.php?page=expenses');
            exit;
        }

        $userId    = current_user_id();
        $expenseId = input_int($_POST, 'expense_id', 1) ?? 0;

        if ($expenseId > 0 && Expense::delete($expenseId, $userId)) {
            flash_set('success', t('exp_deleted'));
        } else {
            flash_set('danger', t('error_invalid_input'));
        }

        header('Location: index.php?page=expenses');
        exit;
    }
}
