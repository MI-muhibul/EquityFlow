<?php require __DIR__ . '/../layout/header.php'; ?>

<div class="d-flex justify-between align-center flex-wrap gap-1 mb-2">
    <h1 class="mb-0"><?= e(t('pur_create')) ?></h1>
    <a href="index.php?page=suppliers" class="btn btn-ghost btn-sm">&larr; <?= e(t('btn_back')) ?></a>
</div>

<?php require __DIR__ . '/../partials/purchase_form.php'; ?>

<?php require __DIR__ . '/../layout/footer.php'; ?>
