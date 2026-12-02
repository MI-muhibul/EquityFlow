<?php require __DIR__ . '/../layout/header.php'; ?>

<div class="d-flex justify-between align-center mb-2">
    <h1 class="mb-0"><?= e($isEdit ? t('sup_edit') : t('sup_add')) ?></h1>
    <a href="index.php?page=suppliers" class="btn btn-ghost btn-sm">&larr; <?= e(t('btn_back')) ?></a>
</div>

<div class="card" style="max-width: 560px; margin: 0 auto;">
    <form method="post" action="index.php?page=suppliers&amp;action=<?= $isEdit ? 'edit&amp;id=' . (int)$supplier['supplier_id'] : 'create' ?>">
        <?= csrf_field() ?>
        <div class="form-group mb-2">
            <label for="sup_name" class="form-label"><?= e(t('label_name')) ?> *</label>
            <input type="text" id="sup_name" name="name" value="<?= e((string)$supplier['name']) ?>" class="form-control" required maxlength="120">
        </div>
        <div class="form-group mb-2">
            <label for="sup_phone" class="form-label"><?= e(t('label_phone')) ?> *</label>
            <input type="text" id="sup_phone" name="phone" value="<?= e((string)$supplier['phone']) ?>" class="form-control" required maxlength="30">
        </div>
        <div class="form-group mb-2">
            <label for="sup_addr" class="form-label"><?= e(t('label_address')) ?></label>
            <input type="text" id="sup_addr" name="address" value="<?= e((string)($supplier['address'] ?? '')) ?>" class="form-control" maxlength="255">
        </div>
        <div class="form-group mb-2">
            <label for="sup_notes" class="form-label"><?= e(t('pos_note')) ?></label>
            <input type="text" id="sup_notes" name="notes" value="<?= e((string)($supplier['notes'] ?? '')) ?>" class="form-control" maxlength="255">
        </div>
        <button type="submit" class="btn btn-primary" style="width: 100%; min-height: 44px;">
            <?= e(t('btn_save')) ?>
        </button>
    </form>
</div>

<?php require __DIR__ . '/../layout/footer.php'; ?>
