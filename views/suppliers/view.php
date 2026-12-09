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
        <h1 class="mb-0"><?= e((string)$supplier['name']) ?></h1>
        <p class="text-muted mb-0" style="font-size: 0.9rem;">
            <?= e((string)$supplier['phone']) ?>
            <?php if (!empty($supplier['address'])): ?>
                &middot; <?= e((string)$supplier['address']) ?>
            <?php endif; ?>
        </p>
    </div>
    <div class="d-flex gap-1">
        <a href="index.php?page=suppliers&amp;action=edit&amp;id=<?= (int)$supplier['supplier_id'] ?>" class="btn btn-secondary btn-sm"><?= e(t('btn_edit')) ?></a>
        <a href="index.php?page=suppliers" class="btn btn-ghost btn-sm">&larr; <?= e(t('btn_back')) ?></a>
    </div>
</div>

<div class="grid-2" style="align-items: start; gap: 1.25rem;">
    <div class="card">
        <div class="mb-2">
            <div class="text-muted" style="font-size: 0.85rem;"><?= e(t('sup_outstanding')) ?></div>
            <div style="font-size: 1.8rem; font-weight: 700;" class="<?= (float)$supplier['balance'] > 0 ? 'text-danger' : 'text-success' ?>">
                <?= e(format_money((float)$supplier['balance'])) ?>
            </div>
        </div>

        <?php if ((float)$supplier['balance'] > 0): ?>
            <form method="post" action="index.php?page=suppliers&amp;action=pay">
                <?= csrf_field() ?>
                <input type="hidden" name="form_id" value="<?= e($payFormId ?? '') ?>">
                <input type="hidden" name="supplier_id" value="<?= (int)$supplier['supplier_id'] ?>">

                <div class="form-group mb-1">
                    <label for="pay_amt" class="form-label"><?= e(t('sup_pay_amount')) ?> *</label>
                    <input type="number" id="pay_amt" name="amount" min="0.01" max="<?= e(number_format((float)$supplier['balance'], 2, '.', '')) ?>" step="0.01" class="form-control" required>
                </div>

                <div class="form-group mb-1">
                    <label for="pay_pm" class="form-label"><?= e(t('pos_payment_method')) ?></label>
                    <select id="pay_pm" name="payment_method" class="form-control">
                        <?php foreach ($pmLabels as $k => $lbl): ?>
                            <option value="<?= e($k) ?>"><?= e($lbl) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group mb-1">
                    <label for="pay_pur" class="form-label"><?= e(t('sup_link_invoice')) ?></label>
                    <select id="pay_pur" name="purchase_id" class="form-control">
                        <option value="0"><?= e(t('sup_general_payment')) ?></option>
                        <?php foreach ($purchases as $pur): ?>
                            <?php if ((float)$pur['due_amount'] > 0): ?>
                                <option value="<?= (int)$pur['purchase_id'] ?>">
                                    <?= e((string)$pur['invoice_no']) ?> (<?= e(t('due')) ?>: <?= e(format_money((float)$pur['due_amount'])) ?>)
                                </option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group mb-1">
                    <label for="pay_date" class="form-label"><?= e(t('date')) ?></label>
                    <input type="date" id="pay_date" name="payment_date" value="<?= e(date('Y-m-d')) ?>" class="form-control">
                </div>

                <div class="form-group mb-2">
                    <label for="pay_note" class="form-label"><?= e(t('pos_note')) ?></label>
                    <input type="text" id="pay_note" name="note" class="form-control" maxlength="255">
                </div>

                <button type="submit" class="btn btn-primary" style="width: 100%; min-height: 44px;">
                    <?= e(t('sup_record_payment')) ?>
                </button>
            </form>
        <?php endif; ?>
    </div>

    <div class="card">
        <h3 class="mb-1"><?= e(t('sup_payment_history')) ?></h3>
        <?php if (empty($payments)): ?>
            <p class="text-muted"><?= e(t('sup_no_payments')) ?></p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th><?= e(t('date')) ?></th>
                            <th><?= e(t('pos_payment_method')) ?></th>
                            <th><?= e(t('pur_invoice_no')) ?></th>
                            <th class="text-right"><?= e(t('amount')) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($payments as $pay): ?>
                            <tr>
                                <td><?= e((string)$pay['payment_date']) ?></td>
                                <td><?= e($pmLabels[$pay['payment_method']] ?? (string)$pay['payment_method']) ?></td>
                                <td><?= e((string)($pay['invoice_no'] ?? '—')) ?></td>
                                <td class="text-right"><strong><?= e(format_money((float)$pay['amount'])) ?></strong></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="card mt-2">
    <div class="d-flex justify-between align-center mb-1">
        <h3 class="mb-0"><?= e(t('sup_purchase_history')) ?></h3>
        <a href="index.php?page=purchases&amp;action=create" class="btn btn-primary btn-sm">+ <?= e(t('pur_create')) ?></a>
    </div>
    <?php if (empty($purchases)): ?>
        <p class="text-muted"><?= e(t('pur_none')) ?></p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th><?= e(t('pur_invoice_no')) ?></th>
                        <th><?= e(t('date')) ?></th>
                        <th class="text-right"><?= e(t('amount')) ?></th>
                        <th class="text-right"><?= e(t('paid')) ?></th>
                        <th class="text-right"><?= e(t('due')) ?></th>
                        <th><?= e(t('status')) ?></th>
                        <th class="text-right"><?= e(t('actions')) ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($purchases as $pur): ?>
                        <tr>
                            <td><strong><?= e((string)$pur['invoice_no']) ?></strong></td>
                            <td><?= e((string)$pur['purchase_date']) ?></td>
                            <td class="text-right"><?= e(format_money((float)$pur['total_amount'])) ?></td>
                            <td class="text-right"><?= e(format_money((float)$pur['paid_amount'])) ?></td>
                            <td class="text-right"><?= e(format_money((float)$pur['due_amount'])) ?></td>
                            <td><span class="badge"><?= e((string)$pur['payment_status']) ?></span></td>
                            <td class="text-right">
                                <a href="index.php?page=purchases&amp;action=view&amp;id=<?= (int)$pur['purchase_id'] ?>" class="btn btn-secondary btn-sm"><?= e(t('btn_view')) ?></a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/../layout/footer.php'; ?>
