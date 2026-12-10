<?php require __DIR__ . '/../layout/header.php'; ?>

<div class="d-flex justify-between align-center flex-wrap gap-1 mb-2" style="margin-bottom: 1.25rem;">
    <h1 class="mb-0"><?= e(t('sup_title')) ?></h1>
    <div class="d-flex flex-wrap align-center gap-1">
        <button type="button" class="btn btn-secondary btn-sm" data-open-dialog="new-purchase-dialog">+ <?= e(t('pur_create')) ?></button>
        <a href="index.php?page=suppliers&amp;action=create" class="btn btn-primary btn-sm">+ <?= e(t('sup_add')) ?></a>
    </div>
</div>

<div class="card mb-2" style="margin-bottom: 1.25rem;">
    <search>
    <form method="get" action="index.php" class="d-flex flex-wrap gap-1 align-center">
        <input type="hidden" name="page" value="suppliers">
        <input type="text" name="q" value="<?= e($filters['q']) ?>" placeholder="<?= e(t('sup_search_placeholder')) ?>" aria-label="<?= e(t('sup_search_placeholder')) ?>" class="form-control" style="flex: 1; min-width: 180px;">
        <label style="display: inline-flex; align-items: center; gap: 0.35rem;">
            <input type="checkbox" name="with_due" value="1" <?= !empty($filters['with_due']) ? 'checked' : '' ?>>
            <span><?= e(t('sup_only_due')) ?></span>
        </label>
        <button type="submit" class="btn btn-primary btn-sm"><?= e(t('pos_search_btn')) ?></button>
        <a href="index.php?page=suppliers" class="btn-clear-filter"><?= e(t('filter_btn_clear')) ?></a>
    </form>
    </search>
</div>

<div class="card">
    <?php if (empty($result['rows'])): ?>
        <p class="text-muted text-center" style="padding: 1.5rem 0;"><?= e(t('sup_none')) ?></p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th scope="col"><?= e(t('label_name')) ?></th>
                        <th scope="col"><?= e(t('label_phone')) ?></th>
                        <th scope="col"><?= e(t('label_address')) ?></th>
                        <th scope="col" class="text-right"><?= e(t('sup_outstanding')) ?></th>
                        <th scope="col" class="text-right"><?= e(t('actions')) ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($result['rows'] as $row): ?>
                        <tr>
                            <td><strong><?= e((string)$row['name']) ?></strong></td>
                            <td class="font-mono"><?= e((string)$row['phone']) ?></td>
                            <td class="text-muted"><?= e((string)($row['address'] ?? '—')) ?></td>
                            <td class="text-right">
                                <strong class="<?= (float)$row['balance'] > 0 ? 'text-danger' : 'text-success' ?>">
                                    <?= e(format_money((float)$row['balance'])) ?>
                                </strong>
                            </td>
                            <td class="text-right">
                                <a href="index.php?page=suppliers&amp;action=view&amp;id=<?= (int)$row['supplier_id'] ?>" class="btn btn-secondary btn-sm">
                                    <?= e(t('btn_view')) ?>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php $pagination = $result; include __DIR__ . '/../partials/pagination.php'; ?>
    <?php endif; ?>
</div>

<dialog id="new-purchase-dialog" class="ef-dialog ef-dialog-lg" aria-labelledby="np-dialog-title">
    <div class="ef-dialog-header">
        <h2 id="np-dialog-title" style="font-size: 1.25rem; font-weight: 700; margin: 0;">
            + <?= e(t('pur_create')) ?>
        </h2>
        <button type="button" class="btn btn-ghost btn-sm" data-close-dialog="new-purchase-dialog" aria-label="<?= e(t('btn_cancel')) ?>">
            &#x2715;
        </button>
    </div>
    <?php require __DIR__ . '/../partials/purchase_form.php'; ?>
</dialog>

<?php require __DIR__ . '/../layout/footer.php'; ?>
