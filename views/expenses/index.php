<?php
require __DIR__ . '/../layout/header.php';
$pmLabels = [
    'cash'  => t('pos_pm_cash'),
    'bkash' => t('pos_pm_bkash'),
    'nagad' => t('pos_pm_nagad'),
    'bank'  => t('pm_bank'),
    'other' => t('pos_pm_other'),
];
?>

<div class="d-flex justify-between align-center flex-wrap gap-1 mb-2">
    <div>
        <h1 class="mb-0"><?= e(t('exp_title')) ?></h1>
        <p class="text-muted mb-0" style="font-size: 0.9rem;">
            <?= e(t('dash_today_expenses')) ?>: <strong><?= e(format_money($todayTotal)) ?></strong>
        </p>
    </div>
</div>

<div class="grid-2" style="align-items: start; gap: 1.25rem;">
    <div class="card">
        <h3 class="mb-2"><?= e(t('exp_add')) ?></h3>
        <form method="post" action="index.php?page=expenses&amp;action=create">
            <?= csrf_field() ?>
            <input type="hidden" name="form_id" value="<?= e($expenseFormId ?? '') ?>">
            <div class="form-group mb-1">
                <label for="exp_cat" class="form-label"><?= e(t('exp_category')) ?> *</label>
                <select id="exp_cat" name="category" class="form-control" required>
                    <?php foreach (Expense::CATEGORIES as $cat): ?>
                        <option value="<?= e($cat) ?>"><?= e(t('exp_cat_' . $cat)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="grid-2" style="gap: 0.75rem;">
                <div class="form-group mb-1">
                    <label for="exp_amt" class="form-label"><?= e(t('amount')) ?> *</label>
                    <input type="number" id="exp_amt" name="amount" min="0.01" step="0.01" class="form-control" required>
                </div>
                <div class="form-group mb-1">
                    <label for="exp_date" class="form-label"><?= e(t('date')) ?> *</label>
                    <input type="date" id="exp_date" name="expense_date" value="<?= e($todayDate) ?>" class="form-control" required>
                </div>
            </div>

            <div class="form-group mb-1">
                <label for="exp_pm" class="form-label"><?= e(t('pos_payment_method')) ?></label>
                <select id="exp_pm" name="payment_method" class="form-control">
                    <?php foreach ($pmLabels as $k => $lbl): ?>
                        <option value="<?= e($k) ?>"><?= e($lbl) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mb-2">
                <label for="exp_desc" class="form-label"><?= e(t('exp_description')) ?></label>
                <input type="text" id="exp_desc" name="description" class="form-control" maxlength="255">
            </div>

            <button type="submit" class="btn btn-primary" style="width: 100%; min-height: 44px;">
                <?= e(t('exp_add')) ?>
            </button>
        </form>
    </div>

    <div class="card">
        <search style="display: block; margin-bottom: 1.25rem;">
        <form method="get" action="index.php" class="d-flex flex-wrap align-center gap-1">
            <input type="hidden" name="page" value="expenses">
            <select name="category" class="form-control" style="width: auto;" aria-label="<?= e(t('exp_category')) ?>">
                <option value=""><?= e(t('exp_all_categories')) ?></option>
                <?php foreach (Expense::CATEGORIES as $cat): ?>
                    <option value="<?= e($cat) ?>" <?= $filters['category'] === $cat ? 'selected' : '' ?>>
                        <?= e(t('exp_cat_' . $cat)) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <input type="date" name="from" value="<?= e($filters['from']) ?>" class="form-control" style="width: auto;" aria-label="<?= e(t('filter_start_date')) ?>">
            <input type="date" name="to" value="<?= e($filters['to']) ?>" class="form-control" style="width: auto;" aria-label="<?= e(t('filter_end_date')) ?>">
            <button type="submit" class="btn btn-secondary btn-sm"><?= e(t('pos_search_btn')) ?></button>
            <a href="index.php?page=expenses" class="btn-clear-filter"><?= e(t('filter_btn_clear')) ?></a>
        </form>
        </search>

        <?php if (empty($result['rows'])): ?>
            <p class="text-muted text-center" style="padding: 1.5rem 0;"><?= e(t('exp_none')) ?></p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col"><?= e(t('date')) ?></th>
                            <th scope="col"><?= e(t('exp_category')) ?></th>
                            <th scope="col"><?= e(t('exp_description')) ?></th>
                            <th scope="col" class="text-right"><?= e(t('amount')) ?></th>
                            <th scope="col"><span class="sr-only"><?= e(t('actions')) ?></span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($result['rows'] as $row): ?>
                            <tr>
                                <td><?= e((string)$row['expense_date']) ?></td>
                                <td><span class="badge"><?= e(t('exp_cat_' . $row['category'])) ?></span></td>
                                <td class="text-muted"><?= e((string)($row['description'] ?? '—')) ?></td>
                                <td class="text-right"><strong><?= e(format_money((float)$row['amount'])) ?></strong></td>
                                <td class="text-right">
                                    <form method="post" action="index.php?page=expenses&amp;action=delete">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="expense_id" value="<?= (int)$row['expense_id'] ?>">
                                        <button type="submit" class="btn btn-ghost btn-sm text-danger">&times;</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php $pagination = $result; include __DIR__ . '/../partials/pagination.php'; ?>
        <?php endif; ?>
    </div>
</div>

<?php require __DIR__ . '/../layout/footer.php'; ?>
