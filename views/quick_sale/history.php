<?php
/**
 * views/quick_sale/history.php
 * Quick Sale history listing with search and filters.
 */
require __DIR__ . '/../layout/header.php';

$pmLabels = [
    'cash'  => t('pos_pm_cash'),
    'bkash' => t('pos_pm_bkash'),
    'nagad' => t('pos_pm_nagad'),
    'bank'  => t('pm_bank'),
    'other' => t('pos_pm_other'),
    'baki'  => t('pos_pm_baki'),
];
?>

<div class="d-flex justify-between align-center flex-wrap gap-1 mb-2">
    <h1 class="mb-0"><?= e(t('pos_history_title')) ?></h1>
    <a href="index.php?page=quick-sale" class="btn btn-primary btn-sm">
        + <?= e(t('pos_new_sale')) ?>
    </a>
</div>

<div class="card mb-2">
    <search>
    <form method="get" action="index.php" class="d-flex flex-wrap gap-1 align-center">
        <input type="hidden" name="page" value="quick-sale">
        <input type="hidden" name="action" value="history">
        <input
            type="search"
            name="q"
            value="<?= e($filters['q']) ?>"
            placeholder="<?= e(t('pos_receipt_no')) ?> / <?= e(t('customer')) ?>"
            aria-label="<?= e(t('pos_receipt_no')) ?> / <?= e(t('customer')) ?>"
            class="form-control"
            style="flex: 1; min-width: 180px;"
        >
        <select name="payment_method" class="form-control" style="width: auto;" aria-label="<?= e(t('pos_payment_method')) ?>">
            <option value=""><?= e(t('pos_filter_all_methods')) ?></option>
            <?php foreach ($pmLabels as $k => $lbl): ?>
                <option value="<?= e($k) ?>" <?= ($filters['payment_method'] === $k) ? 'selected' : '' ?>>
                    <?= e($lbl) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <select name="status" class="form-control" style="width: auto;" aria-label="<?= e(t('status')) ?>">
            <option value=""><?= e(t('pos_filter_all_status')) ?></option>
            <option value="completed" <?= ($filters['status'] === 'completed') ? 'selected' : '' ?>><?= e(t('pos_status_completed')) ?></option>
            <option value="voided" <?= ($filters['status'] === 'voided') ? 'selected' : '' ?>><?= e(t('pos_status_voided')) ?></option>
        </select>
        <button type="submit" class="btn btn-primary btn-sm"><?= e(t('pos_search_btn')) ?></button>
    </form>
    </search>
</div>

<div class="card">
    <?php if (empty($result['rows'])): ?>
        <p class="text-muted text-center" style="padding: 1.5rem 0;"><?= e(t('pos_no_sales')) ?></p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th scope="col"><?= e(t('pos_receipt_no')) ?></th>
                        <th scope="col"><?= e(t('date')) ?></th>
                        <th scope="col"><?= e(t('customer')) ?></th>
                        <th scope="col"><?= e(t('pos_payment_method')) ?></th>
                        <th scope="col" class="text-right"><?= e(t('pos_items_count')) ?></th>
                        <th scope="col" class="text-right"><?= e(t('amount')) ?></th>
                        <th scope="col"><?= e(t('status')) ?></th>
                        <th scope="col" class="text-right"><?= e(t('actions')) ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($result['rows'] as $row): ?>
                        <tr>
                            <td><strong><?= e((string)$row['receipt_no']) ?></strong></td>
                            <td><?= e((string)$row['created_at']) ?></td>
                            <td><?= !empty($row['customer_name']) ? e((string)$row['customer_name']) : e(t('pos_walk_in')) ?></td>
                            <td><?= e($pmLabels[$row['payment_method']] ?? (string)$row['payment_method']) ?></td>
                            <td class="text-right"><?= (int)$row['item_count'] ?></td>
                            <td class="text-right"><strong><?= e(format_money((float)$row['total_amount'])) ?></strong></td>
                            <td>
                                <?php if ($row['status'] === 'voided'): ?>
                                    <span class="badge badge-danger"><?= e(t('pos_status_voided')) ?></span>
                                <?php else: ?>
                                    <span class="badge badge-success"><?= e(t('pos_status_completed')) ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-right">
                                <a href="index.php?page=quick-sale&amp;action=receipt&amp;id=<?= (int)$row['sale_id'] ?>" class="btn btn-secondary btn-sm">
                                    <?= e(t('pos_view_receipt')) ?>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($result['total_pages'] > 1): ?>
            <div class="d-flex justify-center gap-1 mt-2">
                <?php for ($i = 1; $i <= $result['total_pages']; $i++): ?>
                    <a
                        href="index.php?page=quick-sale&amp;action=history&amp;p=<?= $i ?>&amp;q=<?= urlencode($filters['q']) ?>&amp;payment_method=<?= urlencode($filters['payment_method']) ?>&amp;status=<?= urlencode($filters['status']) ?>"
                        class="btn btn-sm <?= ($i === $result['page']) ? 'btn-primary' : 'btn-ghost' ?>"
                    >
                        <?= $i ?>
                    </a>
                <?php endfor; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/../layout/footer.php'; ?>
