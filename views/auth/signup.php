<?php
declare(strict_types=1);

/**
 * views/auth/signup.php
 * -----------------------------------------------------------------------------
 * Shop Owner Registration View — Emerald Merchant & Warm Ledger Theme
 * - Canvas: #FAF9F6 | Surface: #FFFFFF | Accent: #047857
 * - Scoped strictly to register page (does not affect any other view)
 * - Semantic HTML5 & CSS3 with shared progressive enhancement
 * - CSRF defense token, input retention, & Google OAuth 2.0 CTA button
 * -----------------------------------------------------------------------------
 */

$pageTitle  = t('sign_up');
$activePage = 'signup';

require_once __DIR__ . '/../layout/header.php';
?>

<style>
    /* Scoped Emerald Merchant & Warm Ledger Palette (Register Page Only) */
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

    .ledger-auth-shell {
        --la-canvas:       #FAF9F6;
        --la-surface:      #FFFFFF;
        --la-surface-soft: #F5F4F0;
        --la-accent:       #047857;
        --la-accent-hover: #065F46;
        --la-accent-soft:  #ECFDF5;
        --la-text:         #1C1917;
        --la-muted:        #57534E;
        --la-border:       #E7E5E4;
        --la-input-border: #D6D3D1;
        --la-shadow:       0 12px 32px -12px rgba(28, 25, 23, 0.08), 0 2px 6px rgba(28, 25, 23, 0.04);

        width: 100%;
        max-width: 1000px;
        margin: 1.5rem auto 2.5rem;
        display: grid;
        grid-template-columns: minmax(0, 1fr) minmax(0, 470px);
        gap: 2rem;
        align-items: start;
    }

    html[data-theme="dark"] .ledger-auth-shell {
        --la-canvas:       #12161F;
        --la-surface:      #1A202C;
        --la-surface-soft: #232B38;
        --la-accent:       #059669;
        --la-accent-hover: #047857;
        --la-accent-soft:  rgba(4, 120, 87, 0.22);
        --la-text:         #F8FAFC;
        --la-muted:        #94A3B8;
        --la-border:       rgba(248, 250, 252, 0.12);
        --la-input-border: rgba(248, 250, 252, 0.22);
        --la-shadow:       0 16px 36px -12px rgba(0, 0, 0, 0.45);
    }

    /* Left Merchant Ledger Showcase */
    .ledger-showcase {
        display: flex;
        flex-direction: column;
        gap: 1.25rem;
        padding: 1.25rem 0;
        position: sticky;
        top: 5.5rem;
    }

    .ledger-badge {
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        width: fit-content;
        padding: 0.35rem 0.85rem;
        border-radius: 999px;
        background: var(--la-accent-soft);
        color: var(--la-accent);
        border: 1px solid rgba(4, 120, 87, 0.18);
        font-size: 0.8rem;
        font-weight: 600;
        letter-spacing: 0.01em;
    }
    html[data-theme="dark"] .ledger-badge {
        color: #6EE7B7;
        border-color: rgba(110, 231, 183, 0.25);
    }

    .ledger-badge-dot {
        width: 8px;
        height: 8px;
        border-radius: 50%;
        background: var(--la-accent);
    }

    .ledger-showcase-title {
        font-size: clamp(1.65rem, 2.4vw, 2.05rem);
        font-weight: 700;
        line-height: 1.25;
        color: var(--la-text) !important;
        -webkit-text-fill-color: var(--la-text) !important;
        margin: 0;
    }

    .ledger-showcase-desc {
        font-size: 0.95rem;
        line-height: 1.65;
        color: var(--la-muted);
        margin: 0;
        max-width: 44ch;
    }

    .ledger-preview-panel {
        background: var(--la-surface);
        border: 1px solid var(--la-border);
        border-radius: 18px;
        padding: 1.15rem 1.25rem;
        box-shadow: var(--la-shadow);
        display: flex;
        flex-direction: column;
        gap: 0.85rem;
    }

    .ledger-preview-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.75rem;
        padding-bottom: 0.75rem;
        border-bottom: 1px solid var(--la-border);
    }

    .ledger-preview-row:last-child {
        padding-bottom: 0;
        border-bottom: none;
    }

    .ledger-preview-shop strong {
        display: block;
        font-size: 0.92rem;
        color: var(--la-text);
    }

    .ledger-preview-shop span {
        display: block;
        font-size: 0.78rem;
        color: var(--la-muted);
    }

    .ledger-preview-amt {
        font-size: 0.95rem;
        font-weight: 700;
        font-variant-numeric: tabular-nums;
        text-align: right;
    }

    .ledger-preview-amt.is-due { color: #DC2626; }
    .ledger-preview-amt.is-payable { color: #0284C7; }
    .ledger-preview-amt.is-cash { color: #047857; }
    html[data-theme="dark"] .ledger-preview-amt.is-due { color: #F87171; }
    html[data-theme="dark"] .ledger-preview-amt.is-payable { color: #38BDF8; }
    html[data-theme="dark"] .ledger-preview-amt.is-cash { color: #34D399; }

    .ledger-emerald-strip {
        background: #047857;
        color: #FFFFFF;
        border-radius: 14px;
        padding: 0.95rem 1.15rem;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.75rem;
        font-size: 0.86rem;
        font-weight: 500;
    }

    .ledger-emerald-strip strong {
        font-weight: 700;
        font-variant-numeric: tabular-nums;
    }

    /* Right Auth Surface Card */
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

    @media (max-width: 900px) {
        .ledger-auth-shell {
            grid-template-columns: minmax(0, 1fr);
            max-width: 470px;
            margin-top: 1rem;
        }
        .ledger-showcase {
            display: none;
        }
        .ledger-auth-card {
            padding: 1.75rem 1.4rem;
        }
    }
</style>

<section class="ledger-auth-shell" aria-label="<?= e(t('sign_up')) ?>">
    <!-- Left Visual Panel: Emerald Merchant & Warm Ledger -->
    <div class="ledger-showcase" aria-hidden="true">
        <span class="ledger-badge">
            <span class="ledger-badge-dot"></span>
            <span><?= e(t('app_name')) ?> &bull; Traditional Khata Feel</span>
        </span>

        <h2 class="ledger-showcase-title"><?= e(t('signup_title')) ?></h2>
        <p class="ledger-showcase-desc"><?= e(t('signup_subtitle')) ?></p>

        <div class="ledger-preview-panel">
            <div class="ledger-preview-row">
                <div class="ledger-preview-shop">
                    <strong>Rahim General Store</strong>
                    <span>Customer &amp; Baki Ledger</span>
                </div>
                <span class="ledger-preview-amt is-due">৳ 18,500</span>
            </div>
            <div class="ledger-preview-row">
                <div class="ledger-preview-shop">
                    <strong>Karim Traders</strong>
                    <span>Wholesale Supplier Payable</span>
                </div>
                <span class="ledger-preview-amt is-payable">৳ 12,400</span>
            </div>
            <div class="ledger-preview-row">
                <div class="ledger-preview-shop">
                    <strong>Daily Cash Book</strong>
                    <span>Cash, bKash &amp; Nagad</span>
                </div>
                <span class="ledger-preview-amt is-cash">৳ 41,200</span>
            </div>
        </div>

        <div class="ledger-emerald-strip">
            <span>Free isolated shop workspace</span>
            <strong>100% Cloud Backed Up</strong>
        </div>
    </div>

    <!-- Right Surface Card: Registration Form -->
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
        <form method="POST" action="index.php?page=signup">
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
