<?php
declare(strict_types=1);

/**
 * views/dashboard/index.php
 * -----------------------------------------------------------------------------
 * Protected shop overview dashboard template.
 *
 * Displays the four summary cards with live data:
 *   1. Customers Count
 *   2. Total Outstanding (Due)
 *   3. Low-Stock & Out-of-Stock Items Count
 *   4. This Month's Collections
 *
 * Includes dedicated Low-Stock Attention Panel listing Low/Out items with links.
 * -----------------------------------------------------------------------------
 * Rules:
 *   • Strictly zero JavaScript
 *   • Dark high-contrast responsive layout (WCAG compliant)
 *   • All UI strings loaded from lang files via t()
 *   • All dynamic output sanitized via e()
 *   • Money displayed as ৳ with 2 decimals via format_money()
 *   • Beginner-readable code with short comments
 */
?>

<!-- ===== Dashboard Header & Quick Actions ===== -->
<div class="card" style="padding: 1.25rem 1.5rem; margin-bottom: 1.5rem;">
    <div class="d-flex flex-wrap justify-between align-center gap-1">
        <div>
            <h1 style="font-size: 1.35rem; font-weight: 700; margin: 0; color: var(--text-high);">
                <?= e(t('nav_dashboard')) ?> &mdash; <?= e(t('app_name')) ?>
            </h1>
            <p class="text-muted text-sm" style="margin-top: .25rem;">
                <?= e(t('dashboard_subtitle')) ?>
            </p>
        </div>
        <div class="d-flex flex-wrap gap-1">
            <a href="index.php?page=quick-sale" class="btn btn-primary btn-sm">
                + <?= e(t('nav_quick_sale')) ?>
            </a>
            <button type="button" class="btn btn-secondary btn-sm" data-open-dialog="new-purchase-dialog">
                + <?= e(t('pur_create')) ?>
            </button>
            <a href="index.php?page=transactions&amp;action=create" class="btn btn-secondary btn-sm">
                + <?= e(t('btn_new_transaction')) ?>
            </a>
            <a href="index.php?page=customers&amp;action=create" class="btn btn-secondary btn-sm">
                + <?= e(t('btn_add_customer')) ?>
            </a>
        </div>
    </div>
</div>

<!-- ===== Daily Business Management Summary Cards (Asia/Dhaka) ===== -->
<section class="grid-stats" aria-label="<?= e(t('nav_dashboard')) ?> Summary" style="margin-bottom: 1.75rem;">
    <a href="index.php?page=quick-sale&amp;action=history" class="stat-card" style="text-decoration: none;">
        <span class="stat-label"><?= e(t('dash_today_sales')) ?></span>
        <span class="stat-value total"><?= e(format_money((float)$stats['today_total_sales'])) ?></span>
        <span class="text-muted text-sm"><?= e(t('pos_history_btn')) ?> &rarr;</span>
    </a>

    <a href="index.php?page=cash-book" class="stat-card" style="text-decoration: none;">
        <span class="stat-label"><?= e(t('cb_closing_cash')) ?></span>
        <span class="stat-value paid"><?= e(format_money((float)$stats['closing_cash'])) ?></span>
        <span class="text-muted text-sm"><?= e(t('dash_cash_received')) ?> (<?= e(format_money((float)$stats['cash_received'])) ?>) &rarr;</span>
    </a>

    <a href="index.php?page=transactions" class="stat-card" style="text-decoration: none;">
        <span class="stat-label"><?= e(t('dash_credit_sales')) ?></span>
        <span class="stat-value due"><?= e(format_money((float)$stats['credit_sales_baki'])) ?></span>
        <span class="text-muted text-sm"><?= e(t('txn_type_credit')) ?> &rarr;</span>
    </a>

    <a href="index.php?page=transactions" class="stat-card" style="text-decoration: none;">
        <span class="stat-label"><?= e(t('dash_customer_joma')) ?></span>
        <span class="stat-value paid"><?= e(format_money((float)$stats['customer_joma'])) ?></span>
        <span class="text-muted text-sm"><?= e(t('txn_type_payment')) ?> &rarr;</span>
    </a>

    <a href="index.php?page=expenses" class="stat-card" style="text-decoration: none;">
        <span class="stat-label"><?= e(t('dash_today_expenses')) ?></span>
        <span class="stat-value due"><?= e(format_money((float)$stats['today_expenses'])) ?></span>
        <span class="text-muted text-sm"><?= e(t('nav_expenses')) ?> &rarr;</span>
    </a>

    <a href="index.php?page=reports" class="stat-card" style="text-decoration: none;">
        <span class="stat-label"><?= e(t('dash_gross_profit')) ?></span>
        <span class="stat-value total"><?= e(format_money((float)$stats['gross_profit'])) ?></span>
        <span class="text-muted text-sm"><?= e(t('nav_reports')) ?> &rarr;</span>
    </a>

    <a href="index.php?page=reports" class="stat-card" style="text-decoration: none;">
        <span class="stat-label"><?= e(t('dash_net_profit')) ?></span>
        <span class="stat-value <?= $stats['net_profit'] >= 0 ? 'paid' : 'due' ?>"><?= e(format_money((float)$stats['net_profit'])) ?></span>
        <span class="text-muted text-sm"><?= e(t('dash_after_expenses')) ?> &rarr;</span>
    </a>

    <a href="index.php?page=customers" class="stat-card" style="text-decoration: none;">
        <span class="stat-label"><?= e(t('dash_total_outstanding')) ?></span>
        <span class="stat-value due"><?= e(format_money((float)$stats['total_outstanding'])) ?></span>
        <span class="text-muted text-sm"><?= e(t('card_low_stock')) ?>: <?= (int)$stats['low_stock'] ?> &rarr;</span>
    </a>
</section>

<!-- ===== Low / Out of Stock Attention Panel ===== -->
<section class="card" style="padding: 0; overflow: hidden; margin-bottom: 1.5rem;">
    <div style="padding: 1.25rem 1.5rem; border-bottom: 1px solid var(--border-subtle);" class="d-flex justify-between align-center">
        <div>
            <h2 style="font-size: 1.15rem; font-weight: 600; margin: 0; color: var(--status-warning);">
                ⚠️ <?= e(t('dashboard_low_stock_panel')) ?>
            </h2>
            <p class="text-muted text-sm" style="margin-top: 0.2rem;">
                <?= e(t('dashboard_low_stock_desc')) ?>
            </p>
        </div>
        <a href="index.php?page=inventory" class="btn btn-ghost btn-sm">
            <?= e(t('nav_inventory')) ?> &rarr;
        </a>
    </div>

    <?php if (empty($lowStockProducts)): ?>
        <div style="text-align: center; padding: 2.5rem 1.5rem;">
            <p class="text-muted"><?= e(t('dashboard_no_low_stock')) ?></p>
        </div>
    <?php else: ?>
        <div class="table-wrap" style="margin-bottom: 0; border: none; border-radius: 0;">
            <table class="table" aria-label="<?= e(t('dashboard_low_stock_panel')) ?>">
                <thead>
                    <tr>
                        <th><?= e(t('label_product_name')) ?></th>
                        <th><?= e(t('label_category')) ?></th>
                        <th style="text-align: center;"><?= e(t('label_stock')) ?></th>
                        <th style="text-align: center;"><?= e(t('label_min_stock')) ?></th>
                        <th style="text-align: center;"><?= e(t('product_status')) ?></th>
                        <th style="text-align: right;"><?= e(t('btn_edit')) ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($lowStockProducts as $p): ?>
                        <?php
                            $statusInfo = $p['status_info'];
                            $statusLabel = t($statusInfo['key']);
                            $badgeClass  = $statusInfo['badge_class'];
                        ?>
                        <tr>
                            <td>
                                <a href="index.php?page=inventory&amp;action=detail&amp;id=<?= (int)$p['prod_id'] ?>" style="color: var(--text-primary, #f8fafc); text-decoration: none; font-weight: 700;">
                                    <?= e($p['name']) ?>
                                </a>
                            </td>
                            <td>
                                <span class="badge badge-neutral"><?= e($p['category']) ?></span>
                            </td>
                            <td style="text-align: center;" class="font-mono">
                                <strong style="color: <?= (float)$p['stock'] <= 0.0 ? 'var(--status-error)' : 'var(--status-warning)' ?>;">
                                    <?= e(format_qty((float)$p['stock'])) ?>
                                </strong>
                            </td>
                            <td style="text-align: center;" class="font-mono text-muted">
                                <?= e(format_qty((float)$p['min_stock'])) ?>
                            </td>
                            <td style="text-align: center;">
                                <span class="badge <?= $badgeClass ?>">
                                    <?= e($statusLabel) ?>
                                </span>
                            </td>
                            <td style="text-align: right;">
                                <div class="d-flex gap-05 justify-end">
                                    <a href="index.php?page=inventory&amp;action=stock&amp;id=<?= (int)$p['prod_id'] ?>" class="btn btn-primary btn-sm">
                                        📦 <?= e(t('btn_update_stock')) ?>
                                    </a>
                                    <a href="index.php?page=inventory&amp;action=detail&amp;id=<?= (int)$p['prod_id'] ?>" class="btn btn-ghost btn-sm">
                                        📊
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<!-- ===== Recent Customer Transactions ===== -->
<section class="card" style="padding: 0; overflow: hidden;">
    <div style="padding: 1.25rem 1.5rem; border-bottom: 1px solid var(--border-subtle);" class="d-flex justify-between align-center">
        <h2 style="font-size: 1.15rem; font-weight: 700; margin: 0;">
            🕒 <?= e(t('dash_recent_transactions')) ?>
        </h2>
        <a href="index.php?page=transactions" class="btn btn-ghost btn-sm">
            <?= e(t('nav_transactions')) ?> &rarr;
        </a>
    </div>
    <?php if (empty($recentTransactions)): ?>
        <div style="text-align: center; padding: 2rem 1.5rem;">
            <p class="text-muted"><?= e(t('dash_no_recent_txns')) ?></p>
        </div>
    <?php else: ?>
        <div class="table-wrap" style="margin-bottom: 0; border: none; border-radius: 0;">
            <table class="table">
                <thead>
                    <tr>
                        <th scope="col"><?= e(t('date')) ?></th>
                        <th scope="col"><?= e(t('customer')) ?></th>
                        <th scope="col"><?= e(t('type')) ?></th>
                        <th scope="col"><?= e(t('pos_payment_method')) ?></th>
                        <th scope="col" class="text-right"><?= e(t('amount')) ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recentTransactions as $rt): ?>
                        <tr>
                            <td class="text-muted"><?= e(date('d M, h:i A', strtotime((string)$rt['created_at']))) ?></td>
                            <td>
                                <a href="index.php?page=customers&amp;action=profile&amp;id=<?= (int)$rt['cust_id'] ?>">
                                    <strong><?= e((string)$rt['customer_name']) ?></strong>
                                </a>
                            </td>
                            <td>
                                <span class="badge <?= $rt['type'] === 'payment' ? 'badge-success' : 'badge-danger' ?>">
                                    <?= e($rt['type'] === 'payment' ? t('txn_type_payment') : t('txn_type_credit')) ?>
                                </span>
                            </td>
                            <td><?= e(match ((string)$rt['payment_method']) {
                                'cash'   => t('pos_pm_cash'),
                                'bkash'  => t('pos_pm_bkash'),
                                'nagad'  => t('pos_pm_nagad'),
                                'bank'   => t('pm_bank'),
                                'other'  => t('pos_pm_other'),
                                'credit' => t('txn_type_credit'),
                                default  => (string)$rt['payment_method'],
                            }) ?></td>
                            <td class="text-right"><strong><?= e(format_money((float)$rt['amount'])) ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<!-- ===== Native Modal Dialog: New Purchase ===== -->
<dialog id="new-purchase-dialog" class="ef-dialog ef-dialog-lg" aria-labelledby="np-dash-dialog-title">
    <div class="ef-dialog-header">
        <h2 id="np-dash-dialog-title" style="font-size: 1.25rem; font-weight: 700; margin: 0;">
            + <?= e(t('pur_create')) ?>
        </h2>
        <button type="button" class="btn btn-ghost btn-sm" data-close-dialog="new-purchase-dialog" aria-label="<?= e(t('btn_cancel')) ?>">
            &#x2715;
        </button>
    </div>
    <?php require __DIR__ . '/../partials/purchase_form.php'; ?>
</dialog>
