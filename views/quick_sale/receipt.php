<?php
/**
 * views/quick_sale/receipt.php
 * Printable receipt & voiding view for Quick Sale.
 */
require __DIR__ . '/../layout/header.php';

$isVoided = ($sale['status'] === 'voided');
$pmLabels = [
    'cash'  => t('pos_pm_cash'),
    'bkash' => t('pos_pm_bkash'),
    'nagad' => t('pos_pm_nagad'),
    'bank'  => t('pm_bank'),
    'other' => t('pos_pm_other'),
    'baki'  => t('pos_pm_baki'),
];
$pmLabel = $pmLabels[$sale['payment_method']] ?? (string)$sale['payment_method'];
?>

<div class="d-flex justify-between align-center flex-wrap gap-1 mb-2 no-print">
    <h1 class="mb-0"><?= e(t('pos_receipt_title')) ?></h1>
    <div class="d-flex gap-1 flex-wrap">
        <form method="post" action="index.php?page=quick-sale" style="display: inline;">
            <?= csrf_field() ?>
            <input type="hidden" name="cart_action" value="repeat_sale">
            <input type="hidden" name="sale_id" value="<?= (int)$sale['sale_id'] ?>">
            <button type="submit" class="btn btn-secondary btn-sm">&#8635; <?= e(t('pos_repeat_last')) ?></button>
        </form>
        <a href="index.php?page=quick-sale&amp;action=history" class="btn btn-secondary btn-sm">
            <?= e(t('pos_history_btn')) ?>
        </a>
    </div>
</div>

<div class="card" style="max-width: 520px; margin: 0 auto;">
    <div class="text-center mb-2" style="border-bottom: 1px dashed rgba(255,255,255,0.25); padding-bottom: 0.85rem;">
        <h2 class="mb-0"><?= e($shopName) ?></h2>
        <?php if ($shopAddress !== ''): ?>
            <div class="text-muted" style="font-size: 0.85rem;"><?= e($shopAddress) ?></div>
        <?php endif; ?>
        <?php if ($shopPhone !== ''): ?>
            <div class="text-muted" style="font-size: 0.85rem;"><?= e($shopPhone) ?></div>
        <?php endif; ?>
        <div class="mt-1">
            <?php if ($isVoided): ?>
                <span class="badge badge-danger"><?= e(t('pos_status_voided')) ?></span>
            <?php else: ?>
                <span class="badge badge-success"><?= e(t('pos_status_completed')) ?></span>
            <?php endif; ?>
        </div>
    </div>

    <div style="font-size: 0.9rem; margin-bottom: 1rem;">
        <div class="d-flex justify-between gap-1 mb-1">
            <span class="text-muted"><?= e(t('pos_receipt_no')) ?>:</span>
            <strong><?= e((string)$sale['receipt_no']) ?></strong>
        </div>
        <div class="d-flex justify-between gap-1 mb-1">
            <span class="text-muted"><?= e(t('date')) ?>:</span>
            <span><?= e((string)$sale['created_at']) ?></span>
        </div>
        <div class="d-flex justify-between gap-1 mb-1">
            <span class="text-muted"><?= e(t('customer')) ?>:</span>
            <span class="text-right"><?= !empty($sale['customer_name']) ? e((string)$sale['customer_name']) : e(t('pos_walk_in')) ?></span>
        </div>
        <div class="d-flex justify-between gap-1">
            <span class="text-muted"><?= e(t('pos_payment_method')) ?>:</span>
            <strong><?= e($pmLabel) ?></strong>
        </div>
    </div>

    <div class="table-responsive mb-2">
        <table class="table" style="min-width: 0;">
            <thead>
                <tr>
                    <th><?= e(t('product_name')) ?></th>
                    <th class="text-right"><?= e(t('pos_qty')) ?></th>
                    <th class="text-right"><?= e(t('amount')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($sale['items'] as $item): ?>
                    <tr>
                        <td>
                            <?= e((string)$item['product_name']) ?>
                            <div class="text-muted" style="font-size: 0.78rem;">
                                <?= e(format_money((float)$item['unit_price'])) ?> / <?= e((string)$item['unit']) ?>
                            </div>
                        </td>
                        <td class="text-right"><?= e(format_qty((float)$item['qty'])) ?></td>
                        <td class="text-right"><?= e(format_money((float)$item['line_total'])) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div style="border-top: 1px dashed rgba(255,255,255,0.25); padding-top: 0.75rem;">
        <div class="d-flex justify-between mb-1">
            <span class="text-muted"><?= e(t('pos_subtotal')) ?></span>
            <span><?= e(format_money((float)$sale['subtotal_amount'])) ?></span>
        </div>
        <?php if ((float)$sale['discount_amount'] > 0): ?>
            <div class="d-flex justify-between mb-1">
                <span class="text-muted"><?= e(t('pos_discount')) ?></span>
                <span>- <?= e(format_money((float)$sale['discount_amount'])) ?></span>
            </div>
        <?php endif; ?>
        <div class="d-flex justify-between mb-1" style="font-size: 1.15rem;">
            <strong><?= e(t('pos_payable_total')) ?></strong>
            <strong><?= e(format_money((float)$sale['total_amount'])) ?></strong>
        </div>
        <?php if ($sale['payment_method'] !== 'baki'): ?>
            <div class="d-flex justify-between mb-1">
                <span class="text-muted"><?= e(t('pos_amount_received')) ?></span>
                <span><?= e(format_money((float)$sale['paid_amount'])) ?></span>
            </div>
            <div class="d-flex justify-between">
                <span class="text-muted"><?= e(t('pos_change_amount')) ?></span>
                <span><?= e(format_money((float)$sale['change_amount'])) ?></span>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($isVoided): ?>
        <div class="alert alert-danger mt-2 mb-0">
            <strong><?= e(t('pos_status_voided')) ?>:</strong> <?= e((string)$sale['void_reason']) ?>
            <div style="font-size: 0.8rem;"><?= e(t('pos_voided_at')) ?>: <?= e((string)$sale['voided_at']) ?></div>
        </div>
        <div class="no-print mt-2">
            <a href="index.php?page=quick-sale" class="btn btn-primary btn-sm">
                <?= e(t('pos_confirm_btn')) ?>
            </a>
        </div>
    <?php else: ?>
        <div class="no-print mt-2" style="border-top: 1px solid rgba(255,255,255,0.12); padding-top: 1rem;">
            <p class="text-muted mb-1" style="font-size: 0.85rem;">
                <?= e(t('pos_print_receipt')) ?>: <code>Ctrl+P</code>
            </p>
            <form method="post" action="index.php?page=quick-sale&amp;action=void" class="mt-2">
                <?= csrf_field() ?>
                <input type="hidden" name="sale_id" value="<?= (int)$sale['sale_id'] ?>">
                <div class="form-group mb-1">
                    <label for="void_reason" class="form-label"><?= e(t('pos_void_sale')) ?></label>
                    <input
                        type="text"
                        id="void_reason"
                        name="void_reason"
                        class="form-control"
                        placeholder="<?= e(t('pos_void_placeholder')) ?>"
                        required
                        maxlength="255"
                    >
                </div>
                <div class="d-flex justify-between align-center flex-wrap gap-1">
                    <button type="submit" class="btn btn-danger btn-sm">
                        <?= e(t('pos_void_confirm')) ?>
                    </button>
                    <a href="index.php?page=quick-sale" class="btn btn-primary btn-sm">
                        <?= e(t('pos_confirm_btn')) ?>
                    </a>
                </div>
            </form>
        </div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/../layout/footer.php'; ?>
