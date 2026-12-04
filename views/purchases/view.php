<?php require __DIR__ . '/../layout/header.php'; ?>

<div class="d-flex justify-between align-center flex-wrap gap-1 mb-2">
    <div>
        <h1 class="mb-0"><?= e((string)$purchase['invoice_no']) ?></h1>
        <p class="text-muted mb-0" style="font-size: 0.9rem;">
            <?= e(t('sup_supplier')) ?>:
            <a href="index.php?page=suppliers&amp;action=view&amp;id=<?= (int)$purchase['supplier_id'] ?>">
                <strong><?= e((string)$purchase['supplier_name']) ?></strong>
            </a>
            &middot; <?= e((string)$purchase['purchase_date']) ?>
        </p>
    </div>
    <div class="d-flex gap-1">
        <?php if ((float)$purchase['due_amount'] > 0): ?>
            <a href="index.php?page=suppliers&amp;action=view&amp;id=<?= (int)$purchase['supplier_id'] ?>" class="btn btn-primary btn-sm">
                <?= e(t('sup_record_payment')) ?>
            </a>
        <?php endif; ?>
        <a href="index.php?page=purchases" class="btn btn-ghost btn-sm">&larr; <?= e(t('btn_back')) ?></a>
    </div>
</div>

<div class="card mb-2">
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th><?= e(t('product_name')) ?></th>
                    <th><?= e(t('inv_batch_no')) ?></th>
                    <th><?= e(t('inv_expiry_date')) ?></th>
                    <th class="text-right"><?= e(t('pos_qty')) ?></th>
                    <th class="text-right"><?= e(t('pur_unit_cost')) ?></th>
                    <th class="text-right"><?= e(t('amount')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($purchase['items'] as $item): ?>
                    <tr>
                        <td>
                            <strong><?= e((string)$item['product_name']) ?></strong>
                            <div class="text-muted" style="font-size: 0.78rem;">
                                <?= e(format_qty((float)$item['input_qty'])) ?> <?= e((string)$item['input_unit']) ?>
                                (&times;<?= e((string)$item['conversion_factor']) ?>)
                            </div>
                        </td>
                        <td><?= e((string)($item['batch_no'] ?? '—')) ?></td>
                        <td><?= e((string)($item['expiry_date'] ?? '—')) ?></td>
                        <td class="text-right"><?= e(format_qty((float)$item['base_qty'])) ?></td>
                        <td class="text-right"><?= e(format_money((float)$item['unit_cost'])) ?></td>
                        <td class="text-right"><strong><?= e(format_money((float)$item['line_total'])) ?></strong></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div style="border-top: 1px solid rgba(255,255,255,0.12); padding-top: 0.85rem; margin-top: 0.85rem;">
        <div class="d-flex justify-between mb-1">
            <span class="text-muted"><?= e(t('pur_total_amount')) ?></span>
            <strong><?= e(format_money((float)$purchase['total_amount'])) ?></strong>
        </div>
        <div class="d-flex justify-between mb-1">
            <span class="text-muted"><?= e(t('paid')) ?></span>
            <span class="text-success"><?= e(format_money((float)$purchase['paid_amount'])) ?></span>
        </div>
        <div class="d-flex justify-between">
            <span class="text-muted"><?= e(t('due')) ?></span>
            <strong class="<?= (float)$purchase['due_amount'] > 0 ? 'text-danger' : 'text-success' ?>">
                <?= e(format_money((float)$purchase['due_amount'])) ?>
            </strong>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../layout/footer.php'; ?>
