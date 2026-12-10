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
 *   • Accessible theme and language controls, active page highlighting.
 *   • Opening <main class="main-wrap"> and flash_show() notification area.
 * -----------------------------------------------------------------------
 * Rules: All labels via t(), dynamic values via e().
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
        if ($slug === 'transactions' && in_array($active, ['transactions', 'ledger', 'customers'], true)) {
            return ' active';
        }
        if ($slug === 'inventory' && in_array($active, ['inventory', 'products'], true)) {
            return ' active';
        }
        if ($slug === 'suppliers' && in_array($active, ['suppliers', 'purchases'], true)) {
            return ' active';
        }
        if ($slug === 'auth' && in_array($active, ['login', 'signin', 'signup', 'register'], true)) {
            return ' active';
        }
        return '';
    }
}
if (!function_exists('navAria')) {
    function navAria(string $slug, string $active): string {
        return navClass($slug, $active) !== '' ? ' aria-current="page"' : '';
    }
}
$currentTheme = $_SESSION['theme'] ?? 'light';
?>
<!DOCTYPE html>
<html lang="<?= e($currentLang) ?>" dir="ltr" data-theme="<?= e($currentTheme) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light dark">
    <script src="assets/js/theme-init.js?v=<?= (int)@filemtime(__DIR__ . '/../../assets/js/theme-init.js') ?>"></script>
    <meta name="description" content="<?= e(t('meta_description')) ?>">
    <link rel="icon" type="image/svg+xml" href="assets/images/equityflow-icon.svg">
    <title><?= $htmlTitle ?></title>

    <!-- Unified EN + BN Font Stack (Inter + Hind Siliguri) -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preload" as="style" href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&family=Inter:wght@400;500;600;700&display=swap">
    <link id="google-fonts-css" rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&family=Inter:wght@400;500;600;700&display=swap" media="print">
    <noscript><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&family=Inter:wght@400;500;600;700&display=swap"></noscript>

    <!-- DESIGN.md Dual-Theme CSS -->
    <link rel="stylesheet" href="assets/css/style.min.css?v=<?= (int)@filemtime(__DIR__ . '/../../assets/css/style.min.css') ?>">
    <script src="assets/js/ui.min.js?v=<?= (int)@filemtime(__DIR__ . '/../../assets/js/ui.min.js') ?>" defer></script>
    <script type="speculationrules">
    {
      "prefetch": [
        {
          "where": {
            "and": [
              { "selector_matches": "nav.app-nav a[href*='?page=']" },
              { "not": { "href_matches": "*logout*" } },
              { "not": { "href_matches": "*delete*" } },
              { "not": { "href_matches": "*export*" } },
              { "not": { "href_matches": "*google-login*" } },
              { "not": { "href_matches": "*google-callback*" } },
              { "not": { "href_matches": "*action=*" } },
              { "not": { "href_matches": "*lang=*" } },
              { "not": { "href_matches": "*theme=*" } }
            ]
          },
          "eagerness": "moderate"
        }
      ]
    }
    </script>
</head>
<body>
<a href="#main-content" class="skip-link"><?= e(t('skip_to_main_content')) ?></a>

<!-- ===== Sticky Header ===== -->
<header class="app-header" role="banner">
    <div class="header-inner">

        <!-- Brand / Logo -->
        <?php
        $brandTitle = ($isLoggedIn && !empty($_SESSION['shop_name']))
            ? trim((string)$_SESSION['shop_name'])
            : t('app_name');
        ?>
        <a href="index.php?page=<?= $isLoggedIn ? 'dashboard' : 'home' ?>" class="brand">
            <?php if ($isLoggedIn): ?>
                <img src="assets/images/equityflow-icon.svg" alt="" class="brand-logo-icon" width="34" height="34" aria-hidden="true">
                <div class="brand-text">
                    <strong title="<?= e($brandTitle) ?>"><?= e($brandTitle) ?></strong>
                </div>
            <?php else: ?>
                <img src="assets/images/equityflow-horizontal-dark.svg" alt="<?= e(t('app_name')) ?>" class="brand-logo-horizontal brand-logo-dark" height="38">
                <img src="assets/images/equityflow-horizontal.svg" alt="<?= e(t('app_name')) ?>" class="brand-logo-horizontal brand-logo-light" height="38">
            <?php endif; ?>
        </a>

        <!-- Main Navigation -->
        <nav class="app-nav" aria-label="<?= e(t('nav_aria_label')) ?>">
            <?php if (!$isLoggedIn): ?>
                <!-- Guests: Home, Sign In, Sign Up -->
                <a href="index.php?page=home" class="nav-link<?= navClass('home', $activePage) ?>"<?= navAria('home', $activePage) ?>>
                    <?= e(t('home')) ?>
                </a>
                <a href="index.php?page=auth&amp;action=login" class="nav-link<?= navClass('login', $activePage) ?>"<?= navAria('login', $activePage) ?>>
                    <?= e(t('sign_in')) ?>
                </a>
                <a href="index.php?page=auth&amp;action=signup" class="nav-link<?= navClass('signup', $activePage) ?>"<?= navAria('signup', $activePage) ?>>
                    <?= e(t('sign_up')) ?>
                </a>
            <?php else: ?>
                <!-- Logged-in Shop Owners: Dashboard, Customers, Transactions, Inventory, Reports, Settings, Profile, Sign Out -->
                <a href="index.php?page=dashboard" class="nav-link<?= navClass('dashboard', $activePage) ?>"<?= navAria('dashboard', $activePage) ?>>
                    <?= e(t('nav_dashboard')) ?>
                </a>
                <a href="index.php?page=transactions" class="nav-link<?= navClass('transactions', $activePage) ?>"<?= navAria('transactions', $activePage) ?>>
                    <?= e(t('nav_transactions')) ?>
                </a>
                <a href="index.php?page=inventory" class="nav-link<?= navClass('inventory', $activePage) ?>"<?= navAria('inventory', $activePage) ?>>
                    <?= e(t('nav_inventory')) ?>
                </a>
                <a href="index.php?page=suppliers" class="nav-link<?= navClass('suppliers', $activePage) ?>"<?= navAria('suppliers', $activePage) ?>>
                    <?= e(t('nav_suppliers')) ?>
                </a>
                <a href="index.php?page=expenses" class="nav-link<?= navClass('expenses', $activePage) ?>"<?= navAria('expenses', $activePage) ?>>
                    <?= e(t('nav_expenses')) ?>
                </a>
                <a href="index.php?page=cash-book" class="nav-link<?= navClass('cash-book', $activePage) ?>"<?= navAria('cash-book', $activePage) ?>>
                    <?= e(t('nav_cash_book')) ?>
                </a>
                <a href="index.php?page=reports" class="nav-link<?= navClass('reports', $activePage) ?>"<?= navAria('reports', $activePage) ?>>
                    <?= e(t('nav_reports')) ?>
                </a>
            <?php endif; ?>
        </nav>

        <!-- Top-Right Controls (Burger Menu Only; Language & Theme Inside Drawer) -->
        <div class="header-actions">
            <div class="hamburger-dropdown">
                <button type="button" class="hamburger-btn" popovertarget="nav-menu" aria-controls="nav-menu" aria-label="<?= e(t('menu_label')) ?>">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true">
                    <line x1="3" y1="6" x2="21" y2="6"></line>
                    <line x1="3" y1="12" x2="21" y2="12"></line>
                    <line x1="3" y1="18" x2="21" y2="18"></line>
                </svg>
            </button>
            <div id="nav-menu" class="hamburger-menu" popover role="menu">
                <div class="mobile-only-nav">
                    <?php if (!$isLoggedIn): ?>
                        <a href="index.php?page=home" class="menu-item<?= navClass('home', $activePage) ?>" role="menuitem"><span><?= e(t('home')) ?></span></a>
                        <a href="index.php?page=auth&amp;action=login" class="menu-item<?= navClass('login', $activePage) ?>" role="menuitem"><span><?= e(t('sign_in')) ?></span></a>
                        <a href="index.php?page=auth&amp;action=signup" class="menu-item<?= navClass('signup', $activePage) ?>" role="menuitem"><span><?= e(t('sign_up')) ?></span></a>
                    <?php else: ?>
                        <a href="index.php?page=dashboard" class="menu-item<?= navClass('dashboard', $activePage) ?>" role="menuitem"><span><?= e(t('nav_dashboard')) ?></span></a>
                        <a href="index.php?page=transactions" class="menu-item<?= navClass('transactions', $activePage) ?>" role="menuitem"><span><?= e(t('nav_transactions')) ?></span></a>
                        <a href="index.php?page=inventory" class="menu-item<?= navClass('inventory', $activePage) ?>" role="menuitem"><span><?= e(t('nav_inventory')) ?></span></a>
                        <a href="index.php?page=suppliers" class="menu-item<?= navClass('suppliers', $activePage) ?>" role="menuitem"><span><?= e(t('nav_suppliers')) ?></span></a>
                        <a href="index.php?page=expenses" class="menu-item<?= navClass('expenses', $activePage) ?>" role="menuitem"><span><?= e(t('nav_expenses')) ?></span></a>
                        <a href="index.php?page=cash-book" class="menu-item<?= navClass('cash-book', $activePage) ?>" role="menuitem"><span><?= e(t('nav_cash_book')) ?></span></a>
                        <a href="index.php?page=reports" class="menu-item<?= navClass('reports', $activePage) ?>" role="menuitem"><span><?= e(t('nav_reports')) ?></span></a>
                    <?php endif; ?>
                    <div class="menu-divider" role="separator"></div>
                </div>
                <div class="menu-section-label">
                    &#127760; <?= e(t('language_menu_label')) ?>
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
                <div class="menu-section-label">
                    &#127763; <?= e(t('theme_menu_label')) ?>
                </div>
                <?php
                $lightQuery          = $_GET;
                $lightQuery['theme'] = 'light';
                $darkQuery           = $_GET;
                $darkQuery['theme']  = 'dark';
                ?>
                <a href="index.php?<?= e(http_build_query($lightQuery)) ?>"
                   class="menu-item<?= $currentTheme === 'light' ? ' active' : '' ?>"
                   data-theme-option="light"
                   role="menuitemradio"
                   aria-checked="<?= $currentTheme === 'light' ? 'true' : 'false' ?>">
                    <span><?= e(t('theme_light_short')) ?></span>
                    <span class="menu-item-check" aria-hidden="true"<?= $currentTheme === 'light' ? '' : ' hidden' ?>>&#10003;</span>
                </a>
                <a href="index.php?<?= e(http_build_query($darkQuery)) ?>"
                   class="menu-item<?= $currentTheme === 'dark' ? ' active' : '' ?>"
                   data-theme-option="dark"
                   role="menuitemradio"
                   aria-checked="<?= $currentTheme === 'dark' ? 'true' : 'false' ?>">
                    <span><?= e(t('theme_dark_short')) ?></span>
                    <span class="menu-item-check" aria-hidden="true"<?= $currentTheme === 'dark' ? '' : ' hidden' ?>>&#10003;</span>
                </a>

                <?php if ($isLoggedIn): ?>
                    <div class="menu-divider" role="separator"></div>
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
        </div>
        </div>

    </div>
</header>

<!-- ===== Main Content Canvas ===== -->
<main class="main-wrap" id="main-content">

    <!-- Flash notifications area -->
    <?php flash_show(); ?>
    <?php
    // Release session lock once flash messages are consumed on GET requests
    if (session_status() === PHP_SESSION_ACTIVE && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        if (function_exists('csrf_token')) {
            csrf_token();
        }
        session_write_close();
    }
    ?>
