<?php
/**
 * views/quick_sale/index.php
 * Phone-first Quick Sale (POS) counter view. Zero JavaScript.
 */
require __DIR__ . '/../layout/header.php';
?>

<div class="d-flex justify-between align-center flex-wrap gap-1 mb-2">
    <div>
        <h1 class="mb-0"><?= e(t('pos_title')) ?></h1>
        <p class="text-muted mb-0" style="font-size: 0.9rem;"><?= e(t('pos_subtitle')) ?></p>
    </div>
    <div class="d-flex gap-1 flex-wrap">
        <form method="post" action="index.php?page=quick-sale">
            <?= csrf_field() ?>
            <input type="hidden" name="cart_action" value="repeat_sale">
            <button type="submit" class="btn btn-secondary btn-sm">
                &#8635; <?= e(t('pos_repeat_last')) ?>
            </button>
        </form>
        <a href="index.php?page=quick-sale&amp;action=history" class="btn btn-secondary btn-sm">
            <?= e(t('pos_history_btn')) ?>
        </a>
    </div>
</div>

<?php if (!empty($convenience['favorites']) || !empty($convenience['frequent']) || !empty($convenience['recent'])): ?>
<div class="card mb-2" style="padding: 0.85rem 1rem;">
    <?php foreach (['favorites' => t('pos_favorites'), 'frequent' => t('pos_frequent'), 'recent' => t('pos_recent')] as $cKey => $cTitle): ?>
        <?php if (!empty($convenience[$cKey])): ?>
            <div class="mb-1">
                <span class="text-muted" style="font-size: 0.78rem; font-weight: 600; margin-right: 0.4rem;"><?= e($cTitle) ?>:</span>
                <div class="d-flex flex-wrap gap-1" style="margin-top: 0.3rem;">
                    <?php foreach ($convenience[$cKey] as $cp): ?>
                        <form method="post" action="index.php?page=quick-sale" style="display: inline;">
                            <?= csrf_field() ?>
                            <input type="hidden" name="cart_action" value="add_item">
                            <input type="hidden" name="prod_id" value="<?= (int)$cp['prod_id'] ?>">
                            <input type="hidden" name="qty" value="1">
                            <button type="submit" class="btn btn-ghost btn-sm" style="border: 1px solid rgba(255,255,255,0.16); font-size: 0.82rem;">
                                + <?= e((string)$cp['name']) ?> (<?= e(format_money((float)$cp['retail_price'])) ?>)
                            </button>
                        </form>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="grid-2" style="align-items: start; gap: 1.25rem;">
    <!-- Left Column: Fast Product Search & Quick Add -->
    <div
        class="card"
        data-qs-search-root
        data-qs-csrf="<?= e(csrf_token()) ?>"
        data-qs-no-products="<?= e(t('pos_no_products')) ?>"
        data-qs-select-category-hint="<?= e(t('pos_select_category_hint')) ?>"
        data-qs-stock-label="<?= e(t('stock')) ?>"
        data-qs-out-of-stock="<?= e(t('pos_out_of_stock')) ?>"
        data-qs-favorites-label="<?= e(t('pos_favorites')) ?>"
        data-qs-qty-label="<?= e(t('pos_qty')) ?>"
        data-qs-add-label="<?= e(t('pos_add_btn')) ?>"
    >
        <search style="display: block; margin-bottom: 1rem;">
        <form method="get" action="index.php" class="d-flex gap-1 flex-wrap align-center">
            <input type="hidden" name="page" value="quick-sale">
            <select
                name="category"
                class="form-control"
                style="width: auto; min-width: 170px; min-height: 44px;"
                aria-label="<?= e(t('pos_filter_category')) ?>"
                data-qs-category-select
            >
                <option value=""><?= e(t('pos_select_category')) ?></option>
                <option value="all" <?= $selectedCategory === 'all' ? 'selected' : '' ?>><?= e(t('pos_all_categories')) ?></option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= e((string)$cat) ?>" <?= $selectedCategory === (string)$cat ? 'selected' : '' ?>>
                        <?= e((string)$cat) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <input
                type="search"
                name="q"
                value="<?= e($searchQuery) ?>"
                placeholder="<?= e(t('pos_search_placeholder')) ?>"
                aria-label="<?= e(t('pos_search_placeholder')) ?>"
                class="form-control"
                style="flex: 1; min-width: 180px; min-height: 44px;"
                autocomplete="off"
                data-qs-search-input
            >
            <button type="submit" class="btn btn-primary" style="min-height: 44px;">
                <?= e(t('pos_search_btn')) ?>
            </button>
            <?php if ($searchQuery !== '' || $selectedCategory !== ''): ?>
                <a href="index.php?page=quick-sale" class="btn btn-ghost" style="min-height: 44px; display: inline-flex; align-items: center;">
                    <?= e(t('pos_reset_btn')) ?>
                </a>
            <?php endif; ?>
        </form>
        </search>

        <div data-qs-product-list>
        <?php if ($searchQuery === '' && $selectedCategory === ''): ?>
            <p class="text-muted text-center" style="padding: 1.5rem 0;"><?= e(t('pos_select_category_hint')) ?></p>
        <?php elseif (empty($products)): ?>
            <p class="text-muted text-center" style="padding: 1.5rem 0;"><?= e(t('pos_no_products')) ?></p>
        <?php else: ?>
            <?php
            $qsActionSuffix = ($searchQuery !== '' ? '&q=' . urlencode($searchQuery) : '')
                . ($selectedCategory !== '' ? '&category=' . urlencode($selectedCategory) : '');
            ?>
            <div style="display: flex; flex-direction: column; gap: 0.65rem; max-height: 540px; overflow-y: auto;">
                <?php foreach ($products as $prod): ?>
                    <?php
                    $stockVal = (float)$prod['stock'];
                    $inStock  = $stockVal > 0;
                    ?>
                    <div style="border: 1px solid rgba(255,255,255,0.18); border-radius: 10px; padding: 0.7rem 0.85rem; background: rgba(255,255,255,0.04);">
                        <div class="d-flex justify-between align-center flex-wrap gap-1">
                            <div style="min-width: 140px; flex: 1;">
                                <div style="font-weight: 600; font-size: 0.98rem;">
                                    <?= e((string)$prod['name']) ?>
                                </div>
                                <div class="text-muted" style="font-size: 0.8rem;">
                                    <?= e(format_money((float)$prod['retail_price'])) ?> / <?= e(t('unit_' . (string)$prod['base_unit'])) ?>
                                    &middot;
                                    <?php if ($inStock): ?>
                                        <span class="text-success"><?= e(t('stock')) ?>: <?= e(format_qty($stockVal)) ?></span>
                                    <?php else: ?>
                                        <span class="text-danger"><?= e(t('pos_out_of_stock')) ?></span>
                                    <?php endif; ?>
                                    <?php if (!empty($prod['sku'])): ?>
                                        &middot; SKU: <?= e((string)$prod['sku']) ?>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <?php if ($inStock): ?>
                                <div class="d-flex align-center gap-1 flex-wrap">
                                    <form method="post" action="index.php?page=quick-sale<?= $qsActionSuffix ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="cart_action" value="toggle_favorite">
                                        <input type="hidden" name="prod_id" value="<?= (int)$prod['prod_id'] ?>">
                                        <input type="hidden" name="q" value="<?= e($searchQuery) ?>">
                                        <input type="hidden" name="category" value="<?= e($selectedCategory) ?>">
                                        <button type="submit" class="btn btn-ghost btn-sm" title="<?= e(t('pos_favorites')) ?>" style="min-height: 42px;">
                                            <?= !empty($prod['is_favorite']) ? '★' : '☆' ?>
                                        </button>
                                    </form>
                                    <?php foreach ([0.5, 1, 2, 5] as $quickQty): ?>
                                        <?php if ($stockVal >= $quickQty): ?>
                                            <form method="post" action="index.php?page=quick-sale<?= $qsActionSuffix ?>">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="cart_action" value="add_item">
                                                <input type="hidden" name="prod_id" value="<?= (int)$prod['prod_id'] ?>">
                                                <input type="hidden" name="qty" value="<?= $quickQty ?>">
                                                <input type="hidden" name="q" value="<?= e($searchQuery) ?>">
                                                <input type="hidden" name="category" value="<?= e($selectedCategory) ?>">
                                                <button type="submit" class="btn btn-secondary btn-sm" style="min-height: 42px;">
                                                    +<?= $quickQty ?>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                    <form method="post" action="index.php?page=quick-sale<?= $qsActionSuffix ?>" class="d-flex align-center gap-1">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="cart_action" value="add_item">
                                        <input type="hidden" name="prod_id" value="<?= (int)$prod['prod_id'] ?>">
                                        <input type="hidden" name="q" value="<?= e($searchQuery) ?>">
                                        <input type="hidden" name="category" value="<?= e($selectedCategory) ?>">
                                        <input
                                            type="number"
                                            name="qty"
                                            value="1"
                                            min="0.01"
                                            max="<?= e(number_format($stockVal, 2, '.', '')) ?>"
                                            step="any"
                                            required
                                            class="form-control"
                                            style="width: 70px; min-height: 42px; text-align: center;"
                                            aria-label="<?= e(t('pos_qty')) ?>"
                                        >
                                        <button type="submit" class="btn btn-primary" style="min-height: 42px; min-width: 70px;">
                                            <?= e(t('pos_add_btn')) ?>
                                        </button>
                                    </form>
                                </div>
                            <?php else: ?>
                                <span class="badge badge-danger"><?= e(t('pos_out_of_stock')) ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        </div>
    </div>

    <!-- Right Column: Current Bill, Discount, Payment & Checkout -->
    <div class="card">
        <div class="d-flex justify-between align-center mb-2">
            <h2 class="mb-0" style="font-size: 1.15rem;"><?= e(t('pos_cart_title')) ?></h2>
            <?php if (!empty($cartLines)): ?>
                <form method="post" action="index.php?page=quick-sale">
                    <?= csrf_field() ?>
                    <input type="hidden" name="cart_action" value="clear_cart">
                    <input type="hidden" name="q" value="<?= e($searchQuery) ?>">
                    <button type="submit" class="btn btn-ghost btn-sm text-danger">
                        <?= e(t('pos_clear_cart')) ?>
                    </button>
                </form>
            <?php endif; ?>
        </div>

        <?php if (empty($cartLines)): ?>
            <p class="text-muted text-center" style="padding: 2rem 0;"><?= e(t('pos_cart_empty')) ?></p>
        <?php else: ?>
            <div style="display: flex; flex-direction: column; gap: 0.65rem; margin-bottom: 1rem;">
                <?php foreach ($cartLines as $line): ?>
                    <div style="border-bottom: 1px solid rgba(255,255,255,0.12); padding-bottom: 0.6rem;">
                        <div class="d-flex justify-between align-center mb-1">
                            <strong><?= e($line['name']) ?></strong>
                            <strong><?= e(format_money($line['line_total'])) ?></strong>
                        </div>
                        <div class="d-flex justify-between align-center flex-wrap gap-1">
                            <span class="text-muted" style="font-size: 0.82rem;">
                                <?= e(format_money($line['retail_price'])) ?> &times; <?= e(format_qty($line['qty'])) ?> <?= e($line['unit']) ?>
                            </span>
                            <div class="d-flex align-center gap-1">
                                <form method="post" action="index.php?page=quick-sale" class="d-flex align-center gap-1">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="cart_action" value="update_qty">
                                    <input type="hidden" name="prod_id" value="<?= (int)$line['prod_id'] ?>">
                                    <input type="hidden" name="q" value="<?= e($searchQuery) ?>">
                                    <input
                                        type="number"
                                        name="qty"
                                        value="<?= e(number_format($line['qty'], 2, '.', '')) ?>"
                                        min="0.01"
                                        max="<?= e(number_format($line['stock'], 2, '.', '')) ?>"
                                        step="any"
                                        class="form-control"
                                        style="width: 72px; min-height: 36px; text-align: center;"
                                    >
                                    <button type="submit" class="btn btn-secondary btn-sm" style="min-height: 36px;">
                                        <?= e(t('pos_update')) ?>
                                    </button>
                                </form>
                                <form method="post" action="index.php?page=quick-sale">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="cart_action" value="remove_item">
                                    <input type="hidden" name="prod_id" value="<?= (int)$line['prod_id'] ?>">
                                    <input type="hidden" name="q" value="<?= e($searchQuery) ?>">
                                    <button type="submit" class="btn btn-ghost btn-sm text-danger" style="min-height: 36px;">
                                        &times;
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Totals Summary -->
            <div style="background: rgba(255,255,255,0.05); border-radius: 10px; padding: 0.85rem; margin-bottom: 1rem;">
                <div class="d-flex justify-between mb-1">
                    <span class="text-muted"><?= e(t('pos_subtotal')) ?></span>
                    <strong><?= e(format_money((float)$subtotal)) ?></strong>
                </div>
                <div class="d-flex justify-between mb-1">
                    <span class="text-muted"><?= e(t('pos_discount')) ?></span>
                    <span>- <?= e(format_money((float)$discountStr)) ?></span>
                </div>
                <div class="d-flex justify-between" style="font-size: 1.2rem; border-top: 1px solid rgba(255,255,255,0.15); padding-top: 0.5rem;">
                    <strong><?= e(t('pos_payable_total')) ?></strong>
                    <strong class="text-primary"><?= e(format_money((float)$payableTotal)) ?></strong>
                </div>
            </div>

            <!-- Discount Preview Form -->
            <form method="post" action="index.php?page=quick-sale" class="d-flex align-center gap-1 mb-2">
                <?= csrf_field() ?>
                <input type="hidden" name="cart_action" value="apply_discount">
                <input type="hidden" name="q" value="<?= e($searchQuery) ?>">
                <input
                    type="number"
                    name="discount"
                    value="<?= e($discountStr) ?>"
                    min="0"
                    max="<?= e($subtotal) ?>"
                    step="0.01"
                    class="form-control"
                    placeholder="<?= e(t('pos_discount')) ?>"
                    aria-label="<?= e(t('pos_discount')) ?>"
                    style="flex: 1; min-height: 40px;"
                >
                <button type="submit" class="btn btn-secondary btn-sm" style="min-height: 40px;">
                    <?= e(t('pos_apply_discount')) ?>
                </button>
            </form>

            <!-- Checkout Form -->
            <form method="post" action="index.php?page=quick-sale&amp;action=checkout">
                <?= csrf_field() ?>
                <input type="hidden" name="form_id" value="<?= e($checkoutFormId) ?>">
                <input type="hidden" name="discount" value="<?= e($discountStr) ?>">

                <fieldset class="form-group mb-2" style="border: 0; padding: 0;">
                    <legend class="form-label"><?= e(t('pos_payment_method')) ?></legend>
                    <div class="d-flex flex-wrap gap-1">
                        <?php
                        $pmLabels = [
                            'cash'  => t('pos_pm_cash'),
                            'bkash' => t('pos_pm_bkash'),
                            'nagad' => t('pos_pm_nagad'),
                            'bank'  => t('pm_bank'),
                            'other' => t('pos_pm_other'),
                            'baki'  => t('pos_pm_baki'),
                        ];
                        foreach ($pmLabels as $pmKey => $pmLabel):
                            $checked = ($cart['payment_method'] === $pmKey) ? 'checked' : '';
                        ?>
                            <label style="display: inline-flex; align-items: center; gap: 0.35rem; padding: 0.5rem 0.75rem; border: 1px solid rgba(255,255,255,0.22); border-radius: 8px; cursor: pointer; min-height: 42px;">
                                <input type="radio" name="payment_method" value="<?= e($pmKey) ?>" <?= $checked ?>>
                                <span><?= e($pmLabel) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </fieldset>

                <div class="form-group mb-2">
                    <label for="pos_cust_id" class="form-label"><?= e(t('pos_select_customer')) ?></label>
                    <select id="pos_cust_id" name="cust_id" class="form-control" style="min-height: 44px;">
                        <option value="0"><?= e(t('pos_choose_customer')) ?></option>
                        <?php foreach ($customers as $cust): ?>
                            <option value="<?= (int)$cust['cust_id'] ?>" <?= ((int)$cart['cust_id'] === (int)$cust['cust_id']) ? 'selected' : '' ?>>
                                <?= e((string)$cust['name']) ?> (<?= e(format_money((float)$cust['balance'])) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group mb-2">
                    <label for="pos_paid_amount" class="form-label"><?= e(t('pos_paid_amount')) ?></label>
                    <input
                        type="number"
                        id="pos_paid_amount"
                        name="paid_amount"
                        min="0"
                        step="0.01"
                        class="form-control"
                        placeholder="<?= e(t('pos_paid_hint')) ?>"
                        style="min-height: 44px;"
                    >
                </div>

                <div class="form-group mb-2">
                    <label for="pos_note" class="form-label"><?= e(t('pos_note')) ?></label>
                    <input type="text" id="pos_note" name="note" class="form-control" maxlength="200">
                </div>

                <button type="submit" class="btn btn-primary" style="width: 100%; min-height: 50px; font-size: 1.05rem; font-weight: 600;">
                    <?= e(t('pos_complete_sale')) ?> (<?= e(format_money((float)$payableTotal)) ?>)
                </button>
            </form>
        <?php endif; ?>
    </div>
</div>

<?php require __DIR__ . '/../layout/footer.php'; ?>
