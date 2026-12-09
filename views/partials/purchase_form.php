<?php
declare(strict_types=1);

$pmLabels = [
    'cash'  => t('pos_pm_cash'),
    'bkash' => t('pos_pm_bkash'),
    'nagad' => t('pos_pm_nagad'),
    'bank'  => t('pm_bank'),
    'other' => t('pos_pm_other'),
];
$suppliers        = $suppliers ?? [];
$products         = $products ?? [];
$draft            = $draft ?? ['items' => []];
$draftTotal       = $draftTotal ?? 0.0;
$draftSupId       = (int)($draft['supplier_id'] ?? 0);
$draftSupName     = (string)($draft['supplier_name'] ?? '');
?>
<div class="grid-2" style="align-items: start; gap: 1.25rem;">
    <!-- Left: Add Product Line (Existing/New toggle + Live Autocomplete) -->
    <div class="card">
        <h3 class="mb-2"><?= e(t('pur_add_item')) ?></h3>
        <form method="post" action="index.php?page=purchases&amp;action=create" data-purchase-item-form>
            <?= csrf_field() ?>
            <input type="hidden" name="form_action" value="add_item">

            <!-- Product Type Selection (Strictly Mutually Exclusive Radio Cards) -->
            <div class="form-group mb-1">
                <span class="form-label" style="display:block; margin-bottom: 0.4rem;">Product Type *</span>
                <div class="ef-mode-toggle" role="radiogroup" aria-label="Product Type">
                    <label class="ef-mode-check">
                        <input type="radio" name="product_type" value="existing" data-product-mode-radio="existing" checked required>
                        <span>Existing Product</span>
                    </label>
                    <label class="ef-mode-check">
                        <input type="radio" name="product_type" value="new" data-product-mode-radio="new">
                        <span>New Product</span>
                    </label>
                </div>
            </div>

            <!-- Existing Product Searchable Autocomplete -->
            <div class="form-group mb-1" data-product-existing-wrap>
                <label for="pur_prod_search" class="form-label"><?= e(t('product_name')) ?> *</label>
                <div class="ef-ac-wrap" data-ac-root="products">
                    <input type="text"
                           id="pur_prod_search"
                           name="product_search_name"
                           class="form-control"
                           placeholder="Search product name..."
                           autocomplete="off"
                           required
                           data-ac-input="products"
                           role="combobox"
                           aria-autocomplete="list"
                           aria-expanded="false">
                    <input type="hidden" name="prod_id" value="" data-ac-hidden="products">
                    <div class="ef-ac-list" role="listbox" hidden data-ac-list="products"></div>
                </div>
            </div>

            <!-- New Product Name Input (Hidden by default) -->
            <div class="form-group mb-1" data-product-new-wrap hidden>
                <label for="pur_new_prod" class="form-label">New Product Name *</label>
                <input type="text"
                       id="pur_new_prod"
                       name="new_product_name"
                       class="form-control"
                       maxlength="150"
                       placeholder="Enter new product name"
                       data-new-product-input>
            </div>

            <!-- Supplier Name Tracking (Searchable Autocomplete) -->
            <div class="form-group mb-1">
                <label for="pur_sup_draft_search" class="form-label"><?= e(t('sup_supplier')) ?></label>
                <div class="ef-ac-wrap" data-ac-root="suppliers">
                    <input type="text"
                           id="pur_sup_draft_search"
                           name="supplier_name"
                           class="form-control"
                           value="<?= e($draftSupName) ?>"
                           placeholder="Search supplier name..."
                           autocomplete="off"
                           data-ac-input="suppliers"
                           data-ac-sync-target="save"
                           role="combobox"
                           aria-autocomplete="list"
                           aria-expanded="false">
                    <input type="hidden" name="supplier_id" value="<?= $draftSupId > 0 ? $draftSupId : '' ?>" data-ac-hidden="suppliers">
                    <div class="ef-ac-list" role="listbox" hidden data-ac-list="suppliers"></div>
                </div>
            </div>

            <div class="grid-2" style="gap: 0.75rem;">
                <div class="form-group mb-1">
                    <label for="pur_iqty" class="form-label"><?= e(t('pur_input_qty')) ?> *</label>
                    <input type="number" id="pur_iqty" name="input_qty" value="1" min="0.01" step="any" class="form-control" required>
                </div>
                <div class="form-group mb-1">
                    <label for="pur_iunit" class="form-label"><?= e(t('unit')) ?></label>
                    <select id="pur_iunit" name="input_unit" class="form-control">
                        <?php foreach (Product::SUPPORTED_UNITS as $u): ?>
                            <option value="<?= e($u) ?>"><?= e($u) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="grid-2" style="gap: 0.75rem;">
                <div class="form-group mb-1">
                    <label for="pur_conv" class="form-label"><?= e(t('pur_conv_factor')) ?></label>
                    <input type="number" id="pur_conv" name="conversion_factor" value="1" min="0.0001" step="any" class="form-control" required>
                </div>
                <div class="form-group mb-1">
                    <label for="pur_cost" class="form-label"><?= e(t('pur_unit_cost')) ?> *</label>
                    <input type="number" id="pur_cost" name="unit_cost" value="0" min="0" step="0.01" class="form-control" required>
                </div>
            </div>

            <div class="grid-2" style="gap: 0.75rem;">
                <div class="form-group mb-2">
                    <label for="pur_batch" class="form-label"><?= e(t('inv_batch_no')) ?></label>
                    <input type="text" id="pur_batch" name="batch_no" class="form-control" maxlength="60">
                </div>
                <div class="form-group mb-2">
                    <label for="pur_exp" class="form-label"><?= e(t('inv_expiry_date')) ?></label>
                    <input type="date" id="pur_exp" name="expiry_date" class="form-control">
                </div>
            </div>

            <button type="submit" class="btn btn-secondary" style="width: 100%; min-height: 44px;">
                + <?= e(t('pur_add_to_invoice')) ?>
            </button>
        </form>
    </div>

    <!-- Right: Invoice Items + Save Purchase -->
    <div class="card">
        <div class="d-flex justify-between align-center mb-2">
            <h3 class="mb-0"><?= e(t('pur_invoice_items')) ?></h3>
            <?php if (!empty($draft['items'])): ?>
                <form method="post" action="index.php?page=purchases&amp;action=create">
                    <?= csrf_field() ?>
                    <input type="hidden" name="form_action" value="clear_draft">
                    <button type="submit" class="btn btn-ghost btn-sm text-danger"><?= e(t('pos_clear_cart')) ?></button>
                </form>
            <?php endif; ?>
        </div>

        <?php if (empty($draft['items'])): ?>
            <p class="text-muted text-center" style="padding: 1.5rem 0;"><?= e(t('pur_empty_draft')) ?></p>
        <?php else: ?>
            <div class="table-responsive mb-2">
                <table class="table">
                    <thead>
                        <tr>
                            <th><?= e(t('product_name')) ?></th>
                            <th class="text-right"><?= e(t('pos_qty')) ?></th>
                            <th class="text-right"><?= e(t('pur_unit_cost')) ?></th>
                            <th class="text-right"><?= e(t('amount')) ?></th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($draft['items'] as $idx => $it): ?>
                            <tr>
                                <td>
                                    <strong><?= e($it['product_name']) ?></strong>
                                    <div class="text-muted" style="font-size: 0.78rem;">
                                        <?= e(format_qty((float)$it['input_qty'])) ?> <?= e($it['input_unit']) ?>
                                        &times; <?= e((string)$it['conversion_factor']) ?> = <?= e(format_qty((float)$it['base_qty'])) ?> <?= e(t('unit_' . (string)$it['base_unit'])) ?>
                                    </div>
                                </td>
                                <td class="text-right"><?= e(format_qty((float)$it['base_qty'])) ?></td>
                                <td class="text-right"><?= e(format_money((float)$it['unit_cost'])) ?></td>
                                <td class="text-right"><strong><?= e(format_money((float)$it['line_total'])) ?></strong></td>
                                <td class="text-right">
                                    <form method="post" action="index.php?page=purchases&amp;action=create">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="form_action" value="remove_item">
                                        <input type="hidden" name="item_index" value="<?= (int)$idx ?>">
                                        <button type="submit" class="btn btn-ghost btn-sm text-danger">&times;</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="d-flex justify-between mb-2" style="font-size: 1.15rem; padding: 0.75rem; background: var(--bg-elevated); border-radius: 8px;">
                <strong><?= e(t('pur_total_amount')) ?></strong>
                <strong><?= e(format_money($draftTotal)) ?></strong>
            </div>

            <form method="post" action="index.php?page=purchases&amp;action=create">
                <?= csrf_field() ?>
                <input type="hidden" name="form_id" value="<?= e($purchaseFormId ?? '') ?>">
                <input type="hidden" name="form_action" value="save_purchase">

                <div class="form-group mb-1">
                    <label for="pur_sup" class="form-label"><?= e(t('sup_supplier')) ?> *</label>
                    <div class="ef-ac-wrap" data-ac-root="suppliers">
                        <input type="text"
                               id="pur_sup"
                               name="supplier_name"
                               class="form-control"
                               value="<?= e($draftSupName) ?>"
                               placeholder="<?= e(t('sup_choose')) ?>"
                               autocomplete="off"
                               required
                               data-ac-input="suppliers"
                               data-ac-save-supplier
                               role="combobox"
                               aria-autocomplete="list"
                               aria-expanded="false">
                        <input type="hidden" name="supplier_id" value="<?= $draftSupId > 0 ? $draftSupId : '' ?>" data-ac-hidden="suppliers">
                        <div class="ef-ac-list" role="listbox" hidden data-ac-list="suppliers"></div>
                    </div>
                </div>

                <div class="grid-2" style="gap: 0.75rem;">
                    <div class="form-group mb-1">
                        <label for="pur_ino" class="form-label"><?= e(t('pur_invoice_no')) ?></label>
                        <input type="text" id="pur_ino" name="invoice_no" class="form-control" placeholder="<?= e(t('pur_auto_invoice')) ?>" maxlength="50">
                    </div>
                    <div class="form-group mb-1">
                        <label for="pur_date" class="form-label"><?= e(t('date')) ?></label>
                        <input type="date" id="pur_date" name="purchase_date" value="<?= e(date('Y-m-d')) ?>" class="form-control">
                    </div>
                </div>

                <div class="grid-2" style="gap: 0.75rem;">
                    <div class="form-group mb-1">
                        <label for="pur_paid" class="form-label"><?= e(t('pur_paid_amount')) ?></label>
                        <input type="number" id="pur_paid" name="paid_amount" value="0" min="0" max="<?= e(number_format($draftTotal, 2, '.', '')) ?>" step="0.01" class="form-control">
                    </div>
                    <div class="form-group mb-1">
                        <label for="pur_pm" class="form-label"><?= e(t('pos_payment_method')) ?></label>
                        <select id="pur_pm" name="payment_method" class="form-control">
                            <?php foreach ($pmLabels as $k => $lbl): ?>
                                <option value="<?= e($k) ?>"><?= e($lbl) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-group mb-2">
                    <label for="pur_note" class="form-label"><?= e(t('pos_note')) ?></label>
                    <input type="text" id="pur_note" name="note" class="form-control" maxlength="255">
                </div>

                <button type="submit" class="btn btn-primary" style="width: 100%; min-height: 46px; font-weight: 600;">
                    <?= e(t('pur_save_invoice')) ?>
                </button>
            </form>
        <?php endif; ?>
    </div>
</div>
