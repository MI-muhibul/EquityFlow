<?php require __DIR__ . '/../layout/header.php'; ?>

<div class="d-flex justify-between align-center flex-wrap gap-1 mb-2">
    <div>
        <h1 class="mb-0"><?= e(t('cb_title')) ?></h1>
        <p class="text-muted mb-0" style="font-size: 0.9rem;"><?= e(t('cb_physical_only_note')) ?></p>
    </div>
    <search>
    <form method="get" action="index.php" class="d-flex gap-1 align-center">
        <input type="hidden" name="page" value="cash-book">
        <input type="date" name="date" value="<?= e($summary['business_date']) ?>" class="form-control" style="width: auto;" aria-label="<?= e(t('date')) ?>">
        <button type="submit" class="btn btn-secondary"><?= e(t('pos_search_btn')) ?></button>
    </form>
    </search>
</div>

<div class="grid-2" style="align-items: start; gap: 1.25rem;">
    <div class="card">
        <h3 class="mb-2"><?= e(t('cb_daily_summary')) ?> (<?= e($summary['business_date']) ?>)</h3>
        <div class="table-responsive">
        <table class="table table-summary">
            <tbody>
                <tr>
                    <td><?= e(t('cb_opening_cash')) ?></td>
                    <td class="text-right"><strong><?= e(format_money($summary['opening_cash'])) ?></strong></td>
                </tr>
                <tr>
                    <td>+ <?= e(t('cb_cash_sales')) ?></td>
                    <td class="text-right text-success">+ <?= e(format_money($summary['cash_sales'])) ?></td>
                </tr>
                <tr>
                    <td>+ <?= e(t('cb_cash_payments')) ?></td>
                    <td class="text-right text-success">+ <?= e(format_money($summary['cash_customer_payments'])) ?></td>
                </tr>
                <tr>
                    <td>- <?= e(t('cb_cash_expenses')) ?></td>
                    <td class="text-right text-danger">- <?= e(format_money($summary['cash_expenses'])) ?></td>
                </tr>
                <tr>
                    <td>- <?= e(t('cb_refunds')) ?></td>
                    <td class="text-right text-danger">- <?= e(format_money($summary['refunds'])) ?></td>
                </tr>
                <tr>
                    <td>- <?= e(t('cb_withdrawals')) ?></td>
                    <td class="text-right text-danger">- <?= e(format_money($summary['cash_withdrawals'])) ?></td>
                </tr>
                <tr style="font-size: 1.15rem; border-top: 2px solid var(--border-strong);">
                    <td><strong><?= e(t('cb_closing_cash')) ?></strong></td>
                    <td class="text-right"><strong class="text-primary"><?= e(format_money($summary['closing_cash'])) ?></strong></td>
                </tr>
            </tbody>
        </table>
        </div>
    </div>

    <div style="display: flex; flex-direction: column; gap: 1.25rem;">
        <div class="card">
            <h3 class="mb-1"><?= e(t('cb_set_opening')) ?></h3>
            <form method="post" action="index.php?page=cash-book&amp;action=set_opening" class="d-flex gap-1 flex-wrap">
                <?= csrf_field() ?>
                <input type="hidden" name="business_date" value="<?= e($summary['business_date']) ?>">
                <input type="number" name="opening_cash" value="<?= e(number_format($summary['opening_cash'], 2, '.', '')) ?>" min="0" step="0.01" class="form-control" style="flex: 1; min-width: 140px;" aria-label="<?= e(t('cb_opening_cash')) ?>" required>
                <button type="submit" class="btn btn-primary"><?= e(t('btn_save')) ?></button>
            </form>
        </div>

        <div class="card">
            <h3 class="mb-1"><?= e(t('cb_record_entry')) ?></h3>
            <form method="post" action="index.php?page=cash-book&amp;action=add_entry">
                <?= csrf_field() ?>
                <input type="hidden" name="form_id" value="<?= e($entryFormId ?? '') ?>">
                <input type="hidden" name="business_date" value="<?= e($summary['business_date']) ?>">
                <div class="grid-2" style="gap: 0.75rem;">
                    <div class="form-group mb-1">
                        <label for="cb_type" class="form-label"><?= e(t('type')) ?></label>
                        <select id="cb_type" name="entry_type" class="form-control">
                            <option value="withdrawal"><?= e(t('cb_withdrawals')) ?></option>
                            <option value="refund"><?= e(t('cb_refunds')) ?></option>
                        </select>
                    </div>
                    <div class="form-group mb-1">
                        <label for="cb_amt" class="form-label"><?= e(t('amount')) ?> *</label>
                        <input type="number" id="cb_amt" name="amount" min="0.01" step="0.01" class="form-control" required>
                    </div>
                </div>
                <div class="form-group mb-2">
                    <label for="cb_note" class="form-label"><?= e(t('pos_note')) ?></label>
                    <input type="text" id="cb_note" name="note" class="form-control" maxlength="255">
                </div>
                <button type="submit" class="btn btn-secondary" style="width: 100%;"><?= e(t('cb_save_entry')) ?></button>
            </form>
        </div>
    </div>
</div>

<?php if (!empty($summary['entries'])): ?>
<div class="card mt-2">
    <h3 class="mb-1"><?= e(t('cb_entries_list')) ?></h3>
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th scope="col"><?= e(t('type')) ?></th>
                    <th scope="col"><?= e(t('pos_note')) ?></th>
                    <th scope="col" class="text-right"><?= e(t('amount')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($summary['entries'] as $ent): ?>
                    <tr>
                        <td><span class="badge"><?= e($ent['entry_type'] === 'refund' ? t('cb_refunds') : t('cb_withdrawals')) ?></span></td>
                        <td class="text-muted"><?= e((string)($ent['note'] ?? '—')) ?></td>
                        <td class="text-right"><strong><?= e(format_money((float)$ent['amount'])) ?></strong></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<?php require __DIR__ . '/../layout/footer.php'; ?>
