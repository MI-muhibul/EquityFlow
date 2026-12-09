<?php require __DIR__ . '/../layout/header.php'; ?>

<div class="d-flex justify-between align-center flex-wrap gap-1 mb-2">
    <h1 class="mb-0"><?= e(t('pur_title')) ?></h1>
    <a href="index.php?page=purchases&amp;action=create" class="btn btn-primary btn-sm">+ <?= e(t('pur_create')) ?></a>
</div>

<div class="card mb-2">
    <search>
    <form method="get" action="index.php" class="d-flex flex-wrap gap-1 align-center">
        <input type="hidden" name="page" value="purchases">
        <input type="text" name="q" value="<?= e($filters['q']) ?>" placeholder="<?= e(t('pur_invoice_no')) ?> / <?= e(t('sup_supplier')) ?>" aria-label="<?= e(t('pur_invoice_no')) ?>" class="form-control" style="flex: 1; min-width: 180px;">
        <select name="payment_status" class="form-control" style="width: auto;" aria-label="<?= e(t('status')) ?>">
            <option value=""><?= e(t('pos_filter_all_status')) ?></option>
            <option value="paid" <?= $filters['payment_status'] === 'paid' ? 'selected' : '' ?>><?= e(t('pur_status_paid')) ?></option>
            <option value="partial" <?= $filters['payment_status'] === 'partial' ? 'selected' : '' ?>><?= e(t('pur_status_partial')) ?></option>
            <option value="unpaid" <?= $filters['payment_status'] === 'unpaid' ? 'selected' : '' ?>><?= e(t('pur_status_unpaid')) ?></option>
        </select>
        <button type="submit" class="btn btn-primary btn-sm"><?= e(t('pos_search_btn')) ?></button>
        <a href="index.php?page=purchases" class="btn-clear-filter"><?= e(t('filter_btn_clear')) ?></a>
    </form>
    </search>
</div>

<div class="card">
    <?php if (empty($result['rows'])): ?>
        <p class="text-muted text-center" style="padding: 1.5rem 0;"><?= e(t('pur_none')) ?></p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th scope="col"><?= e(t('pur_invoice_no')) ?></th>
                        <th scope="col"><?= e(t('date')) ?></th>
                        <th scope="col"><?= e(t('sup_supplier')) ?></th>
                        <th scope="col" class="text-right"><?= e(t('amount')) ?></th>
                        <th scope="col" class="text-right"><?= e(t('paid')) ?></th>
                        <th scope="col" class="text-right"><?= e(t('due')) ?></th>
                        <th scope="col"><?= e(t('status')) ?></th>
                        <th scope="col" class="text-right"><?= e(t('actions')) ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($result['rows'] as $row): ?>
                        <tr>
                            <td><strong><?= e((string)$row['invoice_no']) ?></strong></td>
                            <td><?= e((string)$row['purchase_date']) ?></td>
                            <td><?= e((string)$row['supplier_name']) ?></td>
                            <td class="text-right"><?= e(format_money((float)$row['total_amount'])) ?></td>
                            <td class="text-right"><?= e(format_money((float)$row['paid_amount'])) ?></td>
                            <td class="text-right"><?= e(format_money((float)$row['due_amount'])) ?></td>
                            <td><span class="badge"><?= e(t('pur_status_' . $row['payment_status'])) ?></span></td>
                            <td class="text-right">
                                <a href="index.php?page=purchases&amp;action=view&amp;id=<?= (int)$row['purchase_id'] ?>" class="btn btn-secondary btn-sm"><?= e(t('btn_view')) ?></a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php $pagination = $result; include __DIR__ . '/../partials/pagination.php'; ?>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/../layout/footer.php'; ?>
