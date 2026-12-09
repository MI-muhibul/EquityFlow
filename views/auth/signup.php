<?php
declare(strict_types=1);

/**
 * views/auth/signup.php
 * -----------------------------------------------------------------------------
 * Shop Owner Registration View — Minimalistic Emerald Merchant & Warm Ledger Theme
 * - Canvas: #FAF9F6 | Surface: #FFFFFF | Accent: #047857
 * - Scoped strictly to register page (hides navbar/footer for focused signup)
 * - Semantic HTML5 & CSS3 with shared progressive enhancement
 * - CSRF defense token, input retention, & Google OAuth 2.0 CTA button
 * -----------------------------------------------------------------------------
 */

$pageTitle  = t('sign_up');
$activePage = 'signup';

require_once __DIR__ . '/../layout/header.php';
?>

<style>
    /* Scoped Minimalistic Emerald Merchant & Warm Ledger (Register Page Only) */
    body:has(.ledger-auth-shell) {
        background: #FAF9F6 !important;
        color: #1C1917;
    }
    html[data-theme="light"] body:has(.ledger-auth-shell) {
        background: #FAF9F6 !important;
    }
    html[data-theme="dark"] body:has(.ledger-auth-shell) {
        background: #12161F !important;
        color: #F1F5F9;
    }

    body:has(.ledger-auth-shell) .app-header,
    body:has(.ledger-auth-shell) .app-footer {
        display: none !important;
    }

    body:has(.ledger-auth-shell) main.main-wrap {
        min-height: 100vh;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        padding: 1.5rem 1rem;
    }

    .ledger-auth-shell {
        --la-canvas:       #FAF9F6;
        --la-surface:      #FFFFFF;
        --la-surface-soft: #F5F4F0;
        --la-accent:       #047857;
        --la-accent-hover: #065F46;
        --la-text:         #1C1917;
        --la-muted:        #57534E;
        --la-border:       #E7E5E4;
        --la-input-border: #D6D3D1;
        --la-shadow:       0 12px 32px -12px rgba(28, 25, 23, 0.08), 0 2px 6px rgba(28, 25, 23, 0.04);

        width: 100%;
        max-width: 460px;
        margin: 0 auto;
    }

    html[data-theme="dark"] .ledger-auth-shell {
        --la-canvas:       #12161F;
        --la-surface:      #1A202C;
        --la-surface-soft: #232B38;
        --la-accent:       #059669;
        --la-accent-hover: #047857;
        --la-text:         #F8FAFC;
        --la-muted:        #94A3B8;
        --la-border:       rgba(248, 250, 252, 0.12);
        --la-input-border: rgba(248, 250, 252, 0.22);
        --la-shadow:       0 16px 36px -12px rgba(0, 0, 0, 0.45);
    }

    .ledger-auth-card {
        background: var(--la-surface) !important;
        border: 1px solid var(--la-border) !important;
        border-radius: 20px;
        padding: 2rem 2rem;
        box-shadow: var(--la-shadow);
        width: 100%;
    }

    .ledger-auth-header {
        text-align: left;
        margin-bottom: 1.35rem;
    }

    .ledger-brand-row {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        margin-bottom: 0.9rem;
    }

    .ledger-brand-icon {
        width: 44px;
        height: 44px;
        border-radius: 12px;
        background: #047857;
        color: #FFFFFF;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 1.35rem;
        font-weight: 700;
        flex-shrink: 0;
        box-shadow: 0 4px 12px rgba(4, 120, 87, 0.25);
    }

    .ledger-brand-meta strong {
        display: block;
        font-size: 1rem;
        font-weight: 700;
        color: var(--la-text);
        line-height: 1.2;
    }

    .ledger-brand-meta span {
        display: block;
        font-size: 0.78rem;
        color: var(--la-muted);
        margin-top: 0.1rem;
    }

    .ledger-auth-title {
        font-size: 1.4rem;
        font-weight: 700;
        color: var(--la-text) !important;
        -webkit-text-fill-color: var(--la-text) !important;
        margin: 0 0 0.25rem;
        line-height: 1.25;
    }

    .ledger-auth-subtitle {
        font-size: 0.88rem;
        color: var(--la-muted);
        margin: 0;
        line-height: 1.5;
    }

    .ledger-auth-card .btn-google {
        background: var(--la-surface);
        color: var(--la-text);
        border: 1px solid var(--la-input-border);
        border-radius: 12px;
        min-height: 46px;
        font-weight: 600;
        box-shadow: 0 1px 2px rgba(28, 25, 23, 0.04);
        transition: background-color 0.16s ease, border-color 0.16s ease, box-shadow 0.16s ease;
    }

    .ledger-auth-card .btn-google:hover {
        background: var(--la-surface-soft);
        border-color: #A8A29E;
        box-shadow: 0 2px 6px rgba(28, 25, 23, 0.07);
    }

    .ledger-auth-card .auth-divider {
        margin: 1.15rem 0;
    }

    .ledger-auth-card .auth-divider::before,
    .ledger-auth-card .auth-divider::after {
        background: var(--la-border);
    }

    .ledger-auth-card .auth-divider span {
        color: var(--la-muted);
        font-size: 0.8rem;
        font-weight: 600;
    }

    .ledger-auth-card .form-group {
        margin-bottom: 0.95rem;
    }

    .ledger-auth-card .form-label {
        font-size: 0.86rem;
        font-weight: 600;
        color: var(--la-text) !important;
        -webkit-text-fill-color: var(--la-text) !important;
        margin-bottom: 0.35rem;
        display: block;
    }

    .ledger-auth-card .form-control {
        background: var(--la-surface) !important;
        color: var(--la-text) !important;
        border: 1px solid var(--la-input-border) !important;
        border-radius: 10px;
        min-height: 44px;
        padding: 0.6rem 0.85rem;
        font-size: 0.94rem;
        transition: border-color 0.16s ease, box-shadow 0.16s ease;
    }

    .ledger-auth-card .form-control:focus {
        outline: none;
        border-color: #047857 !important;
        box-shadow: 0 0 0 3px rgba(4, 120, 87, 0.16);
    }

    .ledger-auth-card .btn-ledger-primary {
        background: #047857 !important;
        color: #FFFFFF !important;
        border: 1px solid #047857 !important;
        border-radius: 12px;
        min-height: 46px;
        font-size: 0.98rem;
        font-weight: 600;
        width: 100%;
        box-shadow: 0 4px 12px rgba(4, 120, 87, 0.22);
        transition: background-color 0.16s ease, transform 0.16s ease, box-shadow 0.16s ease;
    }

    .ledger-auth-card .btn-ledger-primary:hover {
        background: #065F46 !important;
        border-color: #065F46 !important;
        box-shadow: 0 6px 16px rgba(4, 120, 87, 0.28);
        transform: translateY(-1px);
    }

    .ledger-auth-footer {
        margin-top: 1.35rem;
        padding-top: 1.1rem;
        border-top: 1px solid var(--la-border);
        text-align: center;
        font-size: 0.9rem;
        color: var(--la-muted);
    }

    .ledger-auth-footer a {
        color: #047857 !important;
        font-weight: 600;
        text-decoration: none;
        margin-left: 0.25rem;
    }

    html[data-theme="dark"] .ledger-auth-footer a {
        color: #34D399 !important;
    }

    .ledger-auth-footer a:hover {
        text-decoration: underline;
    }

    @media (max-width: 480px) {
        .ledger-auth-card {
            padding: 1.75rem 1.35rem;
        }
    }

    /* Top-right floating hamburger button & popover menu */
    .ledger-corner-btn {
        position: fixed;
        top: 1rem;
        right: 1rem;
        z-index: 50;
        width: 44px;
        height: 44px;
        border-radius: 12px;
        background: var(--la-surface, #FFFFFF);
        color: var(--la-text, #1C1917);
        border: 1px solid var(--la-border, #E7E5E4);
        box-shadow: 0 4px 14px rgba(28, 25, 23, 0.08);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 1.2rem;
        cursor: pointer;
        transition: border-color 0.16s ease, background-color 0.16s ease;
    }

    .ledger-corner-btn:hover,
    .ledger-corner-btn:focus-visible {
        border-color: #047857;
        outline: none;
    }

    .ledger-corner-menu {
        position: fixed;
        inset: auto;
        top: 4.15rem;
        right: 1rem;
        margin: 0;
        min-width: 210px;
        padding: 0.5rem;
        border-radius: 14px;
        background: #FFFFFF;
        color: #1C1917;
        border: 1px solid #E7E5E4;
        box-shadow: 0 16px 36px rgba(28, 25, 23, 0.14);
    }

    html[data-theme="dark"] .ledger-corner-btn {
        background: #1A202C;
        color: #F8FAFC;
        border-color: rgba(248, 250, 252, 0.14);
    }

    html[data-theme="dark"] .ledger-corner-menu {
        background: #1A202C;
        color: #F8FAFC;
        border-color: rgba(248, 250, 252, 0.14);
    }

    .ledger-corner-label {
        font-size: 0.72rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #78716C;
        padding: 0.35rem 0.65rem;
    }

    .ledger-corner-item {
        width: 100%;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
        padding: 0.55rem 0.65rem;
        border-radius: 9px;
        border: none;
        background: transparent;
        color: inherit;
        font-family: inherit;
        font-size: 0.9rem;
        font-weight: 500;
        text-decoration: none;
        cursor: pointer;
        text-align: left;
    }

    .ledger-corner-item:hover {
        background: rgba(4, 120, 87, 0.08);
        color: #047857;
    }

    html[data-theme="dark"] .ledger-corner-item:hover {
        background: rgba(52, 211, 153, 0.12);
        color: #34D399;
    }

    .ledger-corner-item.active {
        font-weight: 700;
        color: #047857;
    }

    html[data-theme="dark"] .ledger-corner-item.active {
        color: #34D399;
    }

    .ledger-corner-divider {
        height: 1px;
        background: #E7E5E4;
        margin: 0.35rem 0;
    }

    html[data-theme="dark"] .ledger-corner-divider {
        background: rgba(248, 250, 252, 0.12);
    }
</style>

<!-- Top-Right Corner Hamburger Menu (Theme & Language) -->
<button type="button"
        class="ledger-corner-btn"
        popovertarget="auth-corner-menu"
        popovertargetaction="toggle"
        aria-label="<?= e(t('menu_label')) ?>">
    <span aria-hidden="true">&#9776;</span>
</button>
<div id="auth-corner-menu" popover class="ledger-corner-menu" role="menu" aria-label="<?= e(t('menu_label')) ?>">
    <div class="ledger-corner-label">&#127760; <?= e(t('language_menu_label')) ?></div>
    <a href="index.php?page=signup&amp;lang=bn" class="ledger-corner-item<?= $currentLang === 'bn' ? ' active' : '' ?>" role="menuitem">
        <span>বাংলা</span>
        <?php if ($currentLang === 'bn'): ?><span aria-hidden="true">&#10003;</span><?php endif; ?>
    </a>
    <a href="index.php?page=signup&amp;lang=en" class="ledger-corner-item<?= $currentLang === 'en' ? ' active' : '' ?>" role="menuitem">
        <span>English</span>
        <?php if ($currentLang === 'en'): ?><span aria-hidden="true">&#10003;</span><?php endif; ?>
    </a>
    <div class="ledger-corner-divider" role="separator"></div>
    <button type="button"
            class="ledger-corner-item"
            data-theme-toggle
            aria-pressed="<?= $currentTheme === 'dark' ? 'true' : 'false' ?>"
            role="menuitem">
        <span data-theme-label data-light-label="<?= e(t('theme_light')) ?>" data-dark-label="<?= e(t('theme_dark')) ?>">
            <?= $currentTheme === 'dark' ? e(t('theme_light')) : e(t('theme_dark')) ?>
        </span>
        <span data-theme-icon aria-hidden="true"><?= $currentTheme === 'dark' ? '☀️' : '🌙' ?></span>
    </button>
</div>

<section class="ledger-auth-shell" aria-label="<?= e(t('sign_up')) ?>">
    <div class="ledger-auth-card">
        <div class="ledger-auth-header">
            <div class="ledger-brand-row">
                <div class="ledger-brand-icon" aria-hidden="true"><?= e(t('currency_symbol')) ?></div>
                <div class="ledger-brand-meta">
                    <strong><?= e(t('app_name')) ?></strong>
                    <span><?= e(t('app_tagline')) ?></span>
                </div>
            </div>
            <h1 class="ledger-auth-title"><?= e(t('signup_title')) ?></h1>
            <p class="ledger-auth-subtitle"><?= e(t('signup_subtitle')) ?></p>
        </div>

        <!-- Continue with Google CTA -->
        <a href="index.php?page=google-login" class="btn btn-google btn-block">
            <svg class="google-icon" viewBox="0 0 24 24" aria-hidden="true">
                <path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/>
                <path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/>
                <path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.06H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.94l2.85-2.22.81-.63z"/>
                <path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.06l3.66 2.84c.87-2.6 3.3-4.52 6.16-4.52z"/>
            </svg>
            <span><?= e(t('continue_with_google')) ?></span>
        </a>

        <!-- OR Divider -->
        <div class="auth-divider" aria-hidden="true">
            <span><?= e(t('or')) ?></span>
        </div>

        <!-- Validation Error Message Banner -->
        <?php if (!empty($error)): ?>
            <div class="alert alert-error" role="alert">
                <span class="alert-icon" aria-hidden="true">&#x2715;</span>
                <span class="alert-text"><?= e($error) ?></span>
            </div>
        <?php endif; ?>

        <!-- Sign Up Form -->
        <form method="POST" action="index.php?page=signup" data-custom-validation>
            <?= csrf_field() ?>

            <div class="form-group">
                <label for="name" class="form-label">
                    <?= e(t('name')) ?> <span class="req" aria-hidden="true">*</span>
                </label>
                <input type="text"
                       id="name"
                       name="name"
                       class="form-control"
                       required
                       maxlength="100"
                       autocomplete="name"
                       autofocus
                       data-error="signup-name-error"
                       value="<?= e($old['name'] ?? '') ?>">
                <div id="signup-name-error" class="error-msg">
                    <span aria-hidden="true">⚠️</span> <?= e(t('validation_name_required')) ?>
                </div>
            </div>

            <div class="form-group">
                <label for="email" class="form-label">
                    <?= e(t('email')) ?> <span class="req" aria-hidden="true">*</span>
                </label>
                <input type="email"
                       id="email"
                       name="email"
                       class="form-control"
                       required
                       maxlength="191"
                       autocomplete="email"
                       autocorrect="off"
                       autocapitalize="none"
                       spellcheck="false"
                       data-error="signup-email-error"
                       value="<?= e($old['email'] ?? '') ?>">
                <div id="signup-email-error" class="error-msg">
                    <span aria-hidden="true">⚠️</span> <?= e(t('error_invalid_email')) ?>
                </div>
            </div>

            <div class="form-group">
                <label for="shop_name" class="form-label">
                    <?= e(t('label_shop_name')) ?> <span class="req" aria-hidden="true">*</span>
                </label>
                <input type="text"
                       id="shop_name"
                       name="shop_name"
                       class="form-control"
                       required
                       maxlength="150"
                       autocomplete="organization"
                       data-error="signup-shop-error"
                       value="<?= e($old['shop_name'] ?? '') ?>">
                <div id="signup-shop-error" class="error-msg">
                    <span aria-hidden="true">⚠️</span> <?= e(t('validation_shop_required')) ?>
                </div>
            </div>

            <div class="form-group">
                <label for="password" class="form-label">
                    <?= e(t('password')) ?> <span class="req" aria-hidden="true">*</span>
                    <span class="text-muted text-sm">(<?= e(t('min_8_chars') ?? 'Min 8 chars') ?>)</span>
                </label>
                <input type="password"
                       id="password"
                       name="password"
                       class="form-control"
                       required
                       minlength="8"
                       autocomplete="new-password"
                       data-error="signup-password-error">
                <div id="signup-password-error" class="error-msg">
                    <span aria-hidden="true">⚠️</span> <?= e(t('min_8_chars_desc')) ?>
                </div>
            </div>

            <div class="form-group">
                <label for="confirm_password" class="form-label">
                    <?= e(t('confirm_password')) ?> <span class="req" aria-hidden="true">*</span>
                </label>
                <input type="password"
                       id="confirm_password"
                       name="confirm_password"
                       class="form-control"
                       required
                       minlength="8"
                       autocomplete="new-password"
                       data-error="signup-confirm-error">
                <div id="signup-confirm-error" class="error-msg">
                    <span aria-hidden="true">⚠️</span> <?= e(t('validation_confirm_password')) ?>
                </div>
            </div>

            <div style="margin-top: 1.35rem;">
                <button type="submit" class="btn btn-ledger-primary">
                    <?= e(t('sign_up')) ?> &rarr;
                </button>
            </div>
        </form>

        <div class="ledger-auth-footer">
            <?= e(t('already_have_account')) ?>
            <a href="index.php?page=login"><?= e(t('sign_in')) ?></a>
        </div>
    </div>
</section>

<?php
require_once __DIR__ . '/../layout/footer.php';
?>
