<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/auth_guard.php';
require_once __DIR__ . '/../config/csrf.php';
require_once __DIR__ . '/../helpers/format.php';
require_once __DIR__ . '/../helpers/input.php';
require_once __DIR__ . '/../models/CashBook.php';

class CashBookController
{
    public function handleRequest(): void
    {
        require_login();
        $action = input_string($_GET, 'action', 40) ?? 'index';

        switch ($action) {
            case 'set_opening':
                $this->setOpening();
                break;
            case 'add_entry':
                $this->addEntry();
                break;
            case 'index':
            default:
                $this->index();
                break;
        }
    }

    public function index(): void
    {
        $userId      = current_user_id();
        $entryFormId = form_id_create('cashbook_entry');
        release_session_lock_for_get();
        $date   = input_date($_GET, 'date') ?? CashBook::todayDhaka();

        $summary    = CashBook::getDailySummary($userId, $date);
        $activePage = 'cash-book';
        $pageTitle  = t('cb_title');
        require __DIR__ . '/../views/cash_book/index.php';
    }

    public function setOpening(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?page=cash-book');
            exit;
        }

        $date = input_string($_POST, 'business_date', 20) ?? CashBook::todayDhaka();
        if (!csrf_verify($_POST['csrf_token'] ?? null)) {
            flash_set('danger', t('error_csrf'));
            header('Location: index.php?page=cash-book&date=' . urlencode($date));
            exit;
        }

        $userId = current_user_id();
        $amount = input_decimal($_POST, 'opening_cash', 0.0, 9999999999.99) ?? 0.0;
        $note   = input_string($_POST, 'note', 255) ?? '';

        try {
            CashBook::setOpeningCash($userId, $date, $amount, $note);
            flash_set('success', t('cb_opening_saved'));
        } catch (\Throwable $e) {
            error_log('EquityFlow Cash Book Opening Error: ' . $e->getMessage());
            flash_set('danger', t('error_operation_failed'));
        }

        header('Location: index.php?page=cash-book&date=' . urlencode($date));
        exit;
    }

    public function addEntry(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?page=cash-book');
            exit;
        }

        $date = input_string($_POST, 'business_date', 20) ?? CashBook::todayDhaka();
        if (!csrf_verify($_POST['csrf_token'] ?? null)) {
            flash_set('danger', t('error_csrf'));
            header('Location: index.php?page=cash-book&date=' . urlencode($date));
            exit;
        }

        if (!form_id_consume($_POST['form_id'] ?? null, 'cashbook_entry')) {
            flash_set('danger', t('error_duplicate_submit'));
            header('Location: index.php?page=cash-book&date=' . urlencode($date));
            exit;
        }

        $userId    = current_user_id();
        $entryType = input_string($_POST, 'entry_type', 20) ?? 'withdrawal';
        $amount    = input_decimal($_POST, 'amount', 0.01, 9999999999.99) ?? 0.0;
        $note      = input_string($_POST, 'note', 255) ?? '';

        try {
            CashBook::recordEntry($userId, $date, $entryType, $amount, $note);
            flash_set('success', t('cb_entry_saved'));
        } catch (\Throwable $e) {
            error_log('EquityFlow Cash Book Entry Error: ' . $e->getMessage());
            flash_set('danger', t('error_operation_failed'));
        }

        header('Location: index.php?page=cash-book&date=' . urlencode($date));
        exit;
    }
}
