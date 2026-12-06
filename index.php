<?php
declare(strict_types=1);

header_remove('X-Powered-By');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('X-XSS-Protection: 0');
header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    header('Clear-Site-Data: "prefetchCache"');
}
if (
    (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
) {
    header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'inline-speculation-rules'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com data:; img-src 'self' data: https:");

/**
 * EquityFlow - Front Controller & Request Router
 * Tagline: Where Financial Records Flow with Accuracy
 *
 * This file handles all incoming requests, manages the active language session,
 * validates requested routes against a strict whitelist, and dispatches to
 * the appropriate controller or renders a 404 error fallback.
 */

// 1. Load .env file first — credentials must be available before anything else
require_once __DIR__ . '/config/env.php';

// 2. Load all PHP constants from .env values (DB, Google OAuth, session config)
require_once __DIR__ . '/config/constants.php';
date_default_timezone_set('Asia/Dhaka');

if (APP_ENV !== 'local') {
    ini_set('display_errors', '0');
}

// 2b. Load strict input validation helpers
require_once __DIR__ . '/helpers/input.php';

// 3. Initialize secure session with hardened cookie parameters and timeout check
require_once __DIR__ . '/config/session.php';
init_secure_session();

// 4. Initialize bilingual language engine
require_once __DIR__ . '/config/lang.php';

// Handle explicit language switch request (?lang=bn or ?lang=en)
if (isset($_GET['lang'])) {
    set_lang((string)$_GET['lang']);
}
$currentLang = get_current_lang();

// Handle explicit theme switch (?theme=light or ?theme=dark)
if (isset($_GET['theme']) && in_array((string)$_GET['theme'], ['light', 'dark'], true)) {
    $_SESSION['theme'] = (string)$_GET['theme'];
}
$currentTheme = $_SESSION['theme'] ?? 'light';

// -----------------------------------------------------------------------------
// Route Whitelist (Mapping ?page=name to Controller Class)
// -----------------------------------------------------------------------------
$routeWhitelist = [
    'dashboard'    => 'DashboardController',
    'quick-sale'   => 'QuickSaleController',
    'suppliers'    => 'SupplierController',
    'purchases'    => 'PurchaseController',
    'expenses'     => 'ExpenseController',
    'cash-book'    => 'CashBookController',
    'customers'    => 'CustomerController',
    'transactions' => 'TransactionController',
    'inventory'    => 'ProductController',
    'products'     => 'ProductController',
    'reports'      => 'ReportController',
    'settings'     => 'SettingController',
    'backup'       => 'BackupController',
    'auth'         => 'AuthController',
    'login'        => 'AuthController',
    'signup'       => 'AuthController',
    'logout'       => 'AuthController',
    'home'            => 'HomeController',
    'privacy'         => 'HomeController',
    'terms'           => 'HomeController',
    'google-login'    => 'AuthController',
    'google-callback' => 'AuthController',
];

// Determine the requested page from GET parameter (avoid 302 hop for unauthenticated root visits)
if (isset($_GET['page']) && is_string($_GET['page'])) {
    $requestedPage = trim($_GET['page']);
} else {
    $requestedPage = !empty($_SESSION['user_id']) ? 'dashboard' : 'login';
}
if ($requestedPage === '' && isset($_SERVER['REQUEST_URI']) && parse_url((string)$_SERVER['REQUEST_URI'], PHP_URL_PATH) === '/health') {
    $requestedPage = 'health';
}

// Lightweight /health endpoint for Render health checks & TiDB Cloud ping
if ($requestedPage === 'health' || (isset($_SERVER['REQUEST_URI']) && parse_url((string)$_SERVER['REQUEST_URI'], PHP_URL_PATH) === '/health')) {
    require_once __DIR__ . '/config/Database.php';
    header('Content-Type: application/json; charset=utf-8');
    $dbOk = Database::ping();
    http_response_code($dbOk ? 200 : 503);
    echo json_encode([
        'status' => $dbOk ? 'ok' : 'error',
        'db'     => $dbOk ? 'ok' : 'unreachable',
    ]);
    exit;
}

// -----------------------------------------------------------------------------
// 3. Fallback View Function (Dark, High-Contrast, Zero JavaScript)
// -----------------------------------------------------------------------------
function renderErrorView(int $statusCode, string $title, string $message, string $details = '', string $currentLang = 'bn'): void {
    http_response_code($statusCode);
    $toggleLang = ($currentLang === 'bn') ? 'en' : 'bn';
    $toggleLabel = ($currentLang === 'bn') ? 'English' : 'বাংলা';
    ?>
    <!DOCTYPE html>
    <html lang="<?= htmlspecialchars($currentLang, ENT_QUOTES, 'UTF-8') ?>">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?> - EquityFlow</title>
        <style>
            :root {
                --bg-base: #0b0f19;
                --bg-surface: #151d2e;
                --border-color: #2a3754;
                --text-primary: #f8fafc;
                --text-secondary: #94a3b8;
                --accent-danger: #ef4444;
                --accent-primary: #10b981;
                --code-bg: #030712;
            }
            * {
                box-sizing: border-box;
                margin: 0;
                padding: 0;
            }
            body {
                background-color: var(--bg-base);
                color: var(--text-primary);
                font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
                min-height: 100vh;
                display: flex;
                align-items: center;
                justify-content: center;
                padding: 1.5rem;
            }
            .card {
                background-color: var(--bg-surface);
                border: 1px solid var(--border-color);
                border-radius: 12px;
                padding: 2.5rem;
                max-width: 520px;
                width: 100%;
                text-align: center;
                box-shadow: 0 12px 36px rgba(0, 0, 0, 0.6);
            }
            .status-badge {
                display: inline-block;
                background-color: rgba(239, 68, 68, 0.15);
                color: var(--accent-danger);
                border: 1px solid rgba(239, 68, 68, 0.3);
                font-weight: 700;
                font-size: 2.25rem;
                padding: 0.25rem 1rem;
                border-radius: 8px;
                margin-bottom: 1.25rem;
            }
            h1 {
                font-size: 1.5rem;
                margin-bottom: 0.75rem;
                color: var(--text-primary);
            }
            p {
                color: var(--text-secondary);
                line-height: 1.6;
                margin-bottom: 1.25rem;
                font-size: 0.95rem;
            }
            .code-text {
                display: inline-block;
                background-color: var(--code-bg);
                color: #fbbf24;
                font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
                padding: 0.2rem 0.5rem;
                border-radius: 4px;
                border: 1px solid #1f293d;
            }
            .actions {
                margin-top: 1.75rem;
                display: flex;
                gap: 0.75rem;
                justify-content: center;
                flex-wrap: wrap;
            }
            .btn {
                text-decoration: none;
                display: inline-block;
                padding: 0.75rem 1.25rem;
                border-radius: 6px;
                font-size: 0.9rem;
                font-weight: 600;
                transition: opacity 0.2s ease;
            }
            .btn-primary {
                background-color: var(--accent-primary);
                color: #ffffff;
            }
            .btn-secondary {
                background-color: #1e293b;
                color: var(--text-primary);
                border: 1px solid var(--border-color);
            }
            .btn:hover {
                opacity: 0.9;
            }
            .footer-tag {
                margin-top: 2rem;
                font-size: 0.75rem;
                color: #64748b;
                border-top: 1px solid #1e293b;
                padding-top: 1rem;
            }
        </style>
    </head>
    <body>
        <main class="card">
            <div class="status-badge"><?= (int)$statusCode ?></div>
            <h1><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></h1>
            <p><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></p>
            <?php if ($details !== ''): ?>
                <p><span class="code-text"><?= htmlspecialchars($details, ENT_QUOTES, 'UTF-8') ?></span></p>
            <?php endif; ?>
            <div class="actions">
                <a href="index.php?page=dashboard" class="btn btn-primary">ড্যাশবোর্ড / Dashboard</a>
                <a href="index.php?page=<?= htmlspecialchars($_GET['page'] ?? 'dashboard', ENT_QUOTES, 'UTF-8') ?>&amp;lang=<?= htmlspecialchars($toggleLang, ENT_QUOTES, 'UTF-8') ?>" class="btn btn-secondary">
                    <?= htmlspecialchars($toggleLabel, ENT_QUOTES, 'UTF-8') ?>
                </a>
            </div>
            <div class="footer-tag">EquityFlow &bull; Where Financial Records Flow with Accuracy</div>
        </main>
    </body>
    </html>
    <?php
    exit;
}

// -----------------------------------------------------------------------------
// Whitelist Verification
// -----------------------------------------------------------------------------
if (!array_key_exists($requestedPage, $routeWhitelist)) {
    http_response_code(404);
    $activePage = '404';
    $pageTitle = t('page_not_found');
    $errorMsg = t('page_not_found_desc');
    require __DIR__ . '/views/404.php';
    exit;
}

// -----------------------------------------------------------------------------
// Controller File Resolution & Dispatch
// -----------------------------------------------------------------------------
$controllerClass = $routeWhitelist[$requestedPage];
$controllerFile  = __DIR__ . '/controllers/' . $controllerClass . '.php';

// Check if controller file exists on disk
if (!file_exists($controllerFile)) {
    $title = t('controller_missing');
    $msg   = t('controller_missing_desc');
    renderErrorView(404, $title, $msg, 'File: controllers/' . $controllerClass . '.php', $currentLang);
}

// Load and instantiate controller
require_once $controllerFile;

if (class_exists($controllerClass)) {
    $controller = new $controllerClass();

    // If the controller exposes handleRequest(), it manages its own sub-actions
    // (e.g. ?action=create, ?action=edit). Otherwise fall back to index().
    if (method_exists($controller, 'handleRequest')) {
        $controller->handleRequest();
    } elseif (method_exists($controller, 'index')) {
        $controller->index();
    }
} else {
    $title = t('controller_missing');
    $msg   = 'The controller class exists in file but definition was not found.';
    renderErrorView(500, $title, $msg, 'Class: ' . $controllerClass, $currentLang);
}
