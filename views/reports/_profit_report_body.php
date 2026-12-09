<?php
declare(strict_types=1);

/**
 * views/reports/_profit_report_body.php
 * -----------------------------------------------------------------------------
 * Shared body partial for the "Business Profit & Performance Report" modal.
 * Rendered on initial load inside <dialog id="daily-profit-report-dialog">
 * and via AJAX from ?page=reports&action=profit_modal.
 * -----------------------------------------------------------------------------
 */
?>
<div class="ef-dialog-header">
    <div>
        <h2 id="daily-profit-report-title" style="font-size: 1.2rem; font-weight: 700; margin: 0;">
            📈 <?= e(t('rep_profit_statement')) ?>
        </h2>
        <p class="text-muted text-sm" style="margin: .2rem 0 0 0;">
            <?= e($periodInfo['start_date']) ?> &rarr; <?= e($periodInfo['end_date']) ?> (Asia/Dhaka)
        </p>
    </div>
    <button type="button" class="btn btn-ghost btn-sm" data-close-dialog="daily-profit-report-dialog" aria-label="<?= e(t('btn_cancel')) ?>">
        &#x2715;
    </button>
</div>

<div class="d-flex flex-wrap justify-between align-center gap-1 mb-2" style="padding-bottom: 0.85rem; border-bottom: 1px solid var(--border-subtle);">
    <search>
        <form method="GET" action="index.php" class="d-flex flex-wrap gap-1 align-center" data-report-modal-filter="1">
            <input type="hidden" name="page" value="reports">
            <input type="hidden" name="open_report" value="1">
            <input type="hidden" name="year" value="<?= (int)($selectedYear ?? date('Y')) ?>">
            <input type="hidden" name="month" value="<?= (int)($selectedMonth ?? date('n')) ?>">
            <select name="period" class="form-control" style="width: auto;" aria-label="<?= e(t('report_period')) ?>">
                <option value="daily" <?= ($periodInfo['period_type'] ?? 'daily') === 'daily' ? 'selected' : '' ?>><?= e(t('rep_daily')) ?></option>
                <option value="weekly" <?= ($periodInfo['period_type'] ?? '') === 'weekly' ? 'selected' : '' ?>><?= e(t('rep_weekly')) ?></option>
                <option value="monthly" <?= ($periodInfo['period_type'] ?? '') === 'monthly' ? 'selected' : '' ?>><?= e(t('rep_monthly')) ?></option>
            </select>
            <input type="date" name="date" value="<?= e($periodInfo['ref_date']) ?>" class="form-control" style="width: auto;" aria-label="<?= e(t('date')) ?>">
            <button type="submit" class="btn btn-primary btn-sm" data-report-apply-btn><?= e(t('filter_btn_apply')) ?></button>
        </form>
    </search>
    <a href="index.php?page=reports&amp;action=export_csv&amp;period=<?= urlencode($periodInfo['period_type']) ?>&amp;date=<?= urlencode($periodInfo['ref_date']) ?>" class="btn btn-secondary btn-sm">
        ⬇ <?= e(t('rep_export_csv')) ?>
    </a>
</div>

<div class="grid-2" style="gap: 1.25rem; align-items: start;">
    <div>
        <h3 style="font-size: 1rem; margin-bottom: 0.5rem;"><?= e(t('rep_accounting_profit')) ?></h3>
        <div class="table-responsive">
            <table class="table table-summary">
                <tbody>
                    <tr><td><?= e(t('rep_revenue')) ?></td><td class="text-right"><strong><?= e(format_money($statement['revenue'])) ?></strong></td></tr>
                    <tr><td>- <?= e(t('rep_cogs')) ?></td><td class="text-right text-danger">- <?= e(format_money($statement['cogs'])) ?></td></tr>
                    <tr><td>- <?= e(t('pos_discount')) ?></td><td class="text-right text-danger">- <?= e(format_money($statement['discounts'])) ?></td></tr>
                    <tr><td>- <?= e(t('rep_returns')) ?></td><td class="text-right text-danger">- <?= e(format_money($statement['returns'])) ?></td></tr>
                    <tr><td><strong><?= e(t('dash_gross_profit')) ?></strong></td><td class="text-right"><strong><?= e(format_money($statement['gross_profit'])) ?></strong></td></tr>
                    <tr><td>- <?= e(t('rep_operating_expenses')) ?></td><td class="text-right text-danger">- <?= e(format_money($statement['operating_expenses'])) ?></td></tr>
                    <tr style="border-top: 2px solid var(--border-dim); font-size: 1.1rem;">
                        <td><strong><?= e(t('dash_net_profit')) ?></strong></td>
                        <td class="text-right"><strong class="<?= $statement['net_profit'] >= 0 ? 'text-success' : 'text-danger' ?>"><?= e(format_money($statement['net_profit'])) ?></strong></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <div>
        <h3 style="font-size: 1rem; margin-bottom: 0.5rem;"><?= e(t('rep_collections_separate')) ?></h3>
        <div class="table-responsive">
            <table class="table table-summary">
                <tbody>
                    <tr><td><?= e(t('dash_cash_received')) ?></td><td class="text-right"><?= e(format_money($statement['cash_received'])) ?></td></tr>
                    <tr><td><?= e(t('dash_bkash_received')) ?></td><td class="text-right"><?= e(format_money($statement['bkash_received'])) ?></td></tr>
                    <tr><td><?= e(t('dash_nagad_received')) ?></td><td class="text-right"><?= e(format_money($statement['nagad_received'])) ?></td></tr>
                    <tr><td><?= e(t('pm_bank')) ?></td><td class="text-right"><?= e(format_money($statement['bank_received'])) ?></td></tr>
                    <tr><td><?= e(t('dash_credit_sales')) ?></td><td class="text-right text-danger"><?= e(format_money($statement['credit_sales_baki'])) ?></td></tr>
                    <tr><td><?= e(t('dash_customer_joma')) ?></td><td class="text-right text-success"><?= e(format_money($statement['customer_joma'])) ?></td></tr>
                    <tr><td><strong><?= e(t('dash_total_outstanding')) ?></strong></td><td class="text-right"><strong><?= e(format_money($statement['total_outstanding'])) ?></strong></td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="grid-2 mt-2" style="gap: 1.25rem; align-items: start;">
    <div>
        <h3 style="font-size: 1rem; margin-bottom: 0.5rem;">🏆 <?= e(t('rep_best_selling')) ?></h3>
        <?php if (empty($productPerf['best_selling'])): ?>
            <p class="text-muted"><?= e(t('pos_no_sales')) ?></p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th><?= e(t('product_name')) ?></th><th class="text-right"><?= e(t('pos_qty')) ?></th><th class="text-right"><?= e(t('amount')) ?></th></tr></thead>
                    <tbody>
                        <?php foreach ($productPerf['best_selling'] as $bp): ?>
                            <tr>
                                <td><?= e((string)$bp['name']) ?></td>
                                <td class="text-right"><?= e(format_qty((float)$bp['qty_sold'])) ?> <?= e(t('unit_' . (string)$bp['base_unit'])) ?></td>
                                <td class="text-right"><?= e(format_money((float)$bp['sales_revenue'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div>
        <h3 style="font-size: 1rem; margin-bottom: 0.5rem;">🐢 <?= e(t('rep_slow_moving')) ?></h3>
        <?php if (empty($productPerf['slow_moving'])): ?>
            <p class="text-muted"><?= e(t('pos_no_products')) ?></p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th><?= e(t('product_name')) ?></th><th class="text-right"><?= e(t('stock')) ?></th><th class="text-right"><?= e(t('rep_sold_qty')) ?></th></tr></thead>
                    <tbody>
                        <?php foreach ($productPerf['slow_moving'] as $sp): ?>
                            <tr>
                                <td><?= e((string)$sp['name']) ?></td>
                                <td class="text-right"><?= e(format_qty((float)$sp['stock'])) ?></td>
                                <td class="text-right"><?= e(format_qty((float)$sp['qty_sold'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="grid-2 mt-2" style="gap: 1.25rem; align-items: start;">
    <div>
        <h3 style="font-size: 1rem; margin-bottom: 0.5rem;">💸 <?= e(t('rep_expense_breakdown')) ?></h3>
        <?php if (empty($expenseBreakdown)): ?>
            <p class="text-muted"><?= e(t('exp_none')) ?></p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th><?= e(t('exp_category')) ?></th><th class="text-right"><?= e(t('amount')) ?></th></tr></thead>
                    <tbody>
                        <?php foreach ($expenseBreakdown as $eb): ?>
                            <tr>
                                <td><?= e(t('exp_cat_' . $eb['category'])) ?> (<?= (int)$eb['entry_count'] ?>)</td>
                                <td class="text-right"><?= e(format_money((float)$eb['total_amount'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div>
        <h3 style="font-size: 1rem; margin-bottom: 0.5rem;">📅 <?= e(t('rep_profit_trends')) ?></h3>
        <?php if (empty($profitTrends)): ?>
            <p class="text-muted"><?= e(t('pos_no_sales')) ?></p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th><?= e(t('date')) ?></th><th class="text-right"><?= e(t('rep_net_sales')) ?></th><th class="text-right"><?= e(t('dash_net_profit')) ?></th></tr></thead>
                    <tbody>
                        <?php foreach ($profitTrends as $pt): ?>
                            <tr>
                                <td><?= e($pt['date']) ?></td>
                                <td class="text-right"><?= e(format_money((float)$pt['net_sales'])) ?></td>
                                <td class="text-right"><strong class="<?= $pt['net_profit'] >= 0 ? 'text-success' : 'text-danger' ?>"><?= e(format_money((float)$pt['net_profit'])) ?></strong></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
