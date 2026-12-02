<?php
declare(strict_types=1);

/**
 * views/layout/header.php
 * -----------------------------------------------------------------------
 * Shared page top header — rendered at the start of every view.
 *
 * Provides:
 *   • HTML5 DOCTYPE, <head> with viewport, Google font preconnect, and stylesheet.
 *   • Navigation logic:
 *       - Guest users: Home, Sign In, Sign Up, language toggle.
 *       - Logged-in shop owners: Dashboard, Customers, Transactions, Inventory,
 *         Reports, Settings, Profile, Sign Out, language toggle.
 *   • Accessible high-contrast dark theme, active page highlighting.
 *   • Opening <main class="main-wrap"> and flash_show() notification area.
 * -----------------------------------------------------------------------
 * Rules: Zero JavaScript, all labels via t(), dynamic values via e().
 */

require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../../config/csrf.php';
require_once __DIR__ . '/../../config/lang.php';
require_once __DIR__ . '/../../helpers/format.php';

// Active page slug (used to highlight the current navigation item)
$activePage = $activePage ?? (isset($_GET['page']) ? trim((string)$_GET['page']) : 'dashboard');

// Language switch target — switches to the alternate language ('bn' <-> 'en')
$currentLang = get_current_lang();
$toggleLang  = ($currentLang === 'bn') ? 'en' : 'bn';

// Page Title
$htmlTitle = isset($pageTitle)
    ? e($pageTitle) . ' — ' . e(t('app_name'))
    : e(t('app_name')) . ' — ' . e(t('app_tagline'));

// User authentication state
$isLoggedIn = !empty($_SESSION['user_id']);

// Helper: return ' active' class if slug matches current page
if (!function_exists('navClass')) {
    function navClass(string $slug, string $active): string {
        if ($slug === $active) {
            return ' active';
        }
        if ($slug === 'transactions' && in_array($active, ['transactions', 'ledger'], true)) {
            return ' active';
        }
        if ($slug === 'inventory' && in_array($active, ['inventory', 'products'], true)) {
            return ' active';
        }
        if ($slug === 'auth' && in_array($active, ['login', 'signin', 'signup', 'register'], true)) {
            return ' active';
        }
        return '';
    }
}
$currentTheme = $_SESSION['theme'] ?? 'dark';
?>
<!DOCTYPE html>
<html lang="<?= e($currentLang) ?>" dir="ltr" data-theme="<?= e($currentTheme) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $htmlTitle ?></title>

    <!-- Bangla Google Fonts (Hind Siliguri) -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&display=swap">

    <!-- High-Contrast Dark Theme CSS -->
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>

<!-- ===== Sticky Header ===== -->
<header class="app-header" role="banner">
    <div class="header-inner">

        <!-- Brand / Logo -->
        <a href="index.php?page=<?= $isLoggedIn ? 'dashboard' : 'home' ?>" class="brand" aria-label="<?= e(t('app_name')) ?> — Home">
            <div class="brand-mark" aria-hidden="true"><?= e(t('currency_symbol')) ?></div>
            <div class="brand-text">
                <strong><?= e(t('app_name')) ?></strong>
                <small><?= e(t('app_tagline')) ?></small>
            </div>
        </a>

        <!-- Main Navigation -->
        <nav class="app-nav" aria-label="<?= e(t('app_name')) ?> Navigation">
            <?php if (!$isLoggedIn): ?>
                <!-- Guests: Home, Sign In, Sign Up -->
                <a href="index.php?page=home" class="nav-link<?= navClass('home', $activePage) ?>">
                    <?= e(t('home')) ?>
                </a>
                <a href="index.php?page=auth&amp;action=login" class="nav-link<?= navClass('login', $activePage) ?>">
                    <?= e(t('sign_in')) ?>
                </a>
                <a href="index.php?page=auth&amp;action=signup" class="nav-link<?= navClass('signup', $activePage) ?>">
                    <?= e(t('sign_up')) ?>
                </a>
            <?php else: ?>
                <!-- Logged-in Shop Owners: Dashboard, Customers, Transactions, Inventory, Reports, Settings, Profile, Sign Out -->
                <a href="index.php?page=dashboard" class="nav-link<?= navClass('dashboard', $activePage) ?>">
                    <?= e(t('nav_dashboard')) ?>
                </a>
                <a href="index.php?page=quick-sale" class="nav-link<?= navClass('quick-sale', $activePage) ?>">
                    <?= e(t('nav_quick_sale')) ?>
                </a>
                <a href="index.php?page=customers" class="nav-link<?= navClass('customers', $activePage) ?>">
                    <?= e(t('nav_customers')) ?>
                </a>
                <a href="index.php?page=transactions" class="nav-link<?= navClass('transactions', $activePage) ?>">
                    <?= e(t('nav_transactions')) ?>
                </a>
                <a href="index.php?page=inventory" class="nav-link<?= navClass('inventory', $activePage) ?>">
                    <?= e(t('nav_inventory')) ?>
                </a>
                <a href="index.php?page=suppliers" class="nav-link<?= navClass('suppliers', $activePage) ?>">
                    <?= e(t('nav_suppliers')) ?>
                </a>
                <a href="index.php?page=purchases" class="nav-link<?= navClass('purchases', $activePage) ?>">
                    <?= e(t('nav_purchases')) ?>
                </a>
                <a href="index.php?page=expenses" class="nav-link<?= navClass('expenses', $activePage) ?>">
                    <?= e(t('nav_expenses')) ?>
                </a>
                <a href="index.php?page=cash-book" class="nav-link<?= navClass('cash-book', $activePage) ?>">
                    <?= e(t('nav_cash_book')) ?>
                </a>
                <a href="index.php?page=reports" class="nav-link<?= navClass('reports', $activePage) ?>">
                    <?= e(t('nav_reports')) ?>
                </a>
            <?php endif; ?>
        </nav>

        <!-- Top-Right Hamburger Menu (Settings, Language, Sign Out) -->
        <details class="hamburger-dropdown">
            <summary class="hamburger-btn" aria-label="Menu">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true">
                    <line x1="3" y1="6" x2="21" y2="6"></line>
                    <line x1="3" y1="12" x2="21" y2="12"></line>
                    <line x1="3" y1="18" x2="21" y2="18"></line>
                </svg>
            </summary>
            <div class="hamburger-menu" role="menu">
                <?php if ($isLoggedIn): ?>
                    <div class="mobile-only-nav">
                        <a href="index.php?page=dashboard" class="menu-item<?= navClass('dashboard', $activePage) ?>" role="menuitem"><span><?= e(t('nav_dashboard')) ?></span></a>
                        <a href="index.php?page=quick-sale" class="menu-item<?= navClass('quick-sale', $activePage) ?>" role="menuitem"><span><?= e(t('nav_quick_sale')) ?></span></a>
                        <a href="index.php?page=customers" class="menu-item<?= navClass('customers', $activePage) ?>" role="menuitem"><span><?= e(t('nav_customers')) ?></span></a>
                        <a href="index.php?page=transactions" class="menu-item<?= navClass('transactions', $activePage) ?>" role="menuitem"><span><?= e(t('nav_transactions')) ?></span></a>
                        <a href="index.php?page=inventory" class="menu-item<?= navClass('inventory', $activePage) ?>" role="menuitem"><span><?= e(t('nav_inventory')) ?></span></a>
                        <a href="index.php?page=suppliers" class="menu-item<?= navClass('suppliers', $activePage) ?>" role="menuitem"><span><?= e(t('nav_suppliers')) ?></span></a>
                        <a href="index.php?page=purchases" class="menu-item<?= navClass('purchases', $activePage) ?>" role="menuitem"><span><?= e(t('nav_purchases')) ?></span></a>
                        <a href="index.php?page=expenses" class="menu-item<?= navClass('expenses', $activePage) ?>" role="menuitem"><span><?= e(t('nav_expenses')) ?></span></a>
                        <a href="index.php?page=cash-book" class="menu-item<?= navClass('cash-book', $activePage) ?>" role="menuitem"><span><?= e(t('nav_cash_book')) ?></span></a>
                        <a href="index.php?page=reports" class="menu-item<?= navClass('reports', $activePage) ?>" role="menuitem"><span><?= e(t('nav_reports')) ?></span></a>
                        <div class="menu-divider" role="separator"></div>
                    </div>
                <?php endif; ?>
                <div class="menu-section-label">
                    &#127760; <?= $currentLang === 'en' ? 'Language (English)' : 'ভাষা (বাংলা)' ?>
                </div>
                <a href="index.php?lang=bn" class="menu-item<?= $currentLang === 'bn' ? ' active' : '' ?>" role="menuitem">
                    <span>বাংলা</span>
                    <?php if ($currentLang === 'bn'): ?><span aria-hidden="true">&#10003;</span><?php endif; ?>
                </a>
                <a href="index.php?lang=en" class="menu-item<?= $currentLang === 'en' ? ' active' : '' ?>" role="menuitem">
                    <span>English</span>
                    <?php if ($currentLang === 'en'): ?><span aria-hidden="true">&#10003;</span><?php endif; ?>
                </a>
                <div class="menu-divider" role="separator"></div>
                <a href="index.php?theme=<?= $currentTheme === 'dark' ? 'light' : 'dark' ?>" class="menu-item" role="menuitem">
                    <span><?= $currentTheme === 'dark' ? '☀️ ' . e(t('theme_light')) : '🌙 ' . e(t('theme_dark')) ?></span>
                </a>

                <?php if ($isLoggedIn): ?>
                    <a href="index.php?page=settings" class="menu-item<?= navClass('settings', $activePage) ?>" role="menuitem">
                        <span>&#9881;&#65039; <?= e(t('nav_settings')) ?></span>
                    </a>
                    <div class="menu-divider" role="separator"></div>
                    <form method="POST" action="index.php?page=auth&amp;action=logout" style="margin:0;">
                        <?= csrf_field() ?>
                        <button type="submit" class="menu-item menu-item-logout" role="menuitem">
                            <span>&#x21AA; <?= e(t('sign_out')) ?></span>
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </details>

    </div>
</header>

<!-- ===== Main Content Canvas ===== -->
<main class="main-wrap" id="main-content">

    <!-- Flash notifications area -->
    <?php flash_show(); ?>
