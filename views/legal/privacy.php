<?php
declare(strict_types=1);
?>
<section class="card" style="padding: 2rem; max-width: 820px; margin: 1.5rem auto;">
    <h1 style="font-size: 1.75rem; font-weight: 700; margin-bottom: 0.5rem;"><?= e(t('privacy_title')) ?></h1>
    <p class="text-muted text-sm" style="margin-bottom: 1.5rem;"><?= e(t('last_updated')) ?>: <?= e(date('Y-m-d')) ?> &bull; <?= e(APP_NAME) ?></p>

    <h2 style="font-size: 1.15rem; font-weight: 600; margin: 1.25rem 0 0.5rem;"><?= e(t('privacy_collect_heading')) ?></h2>
    <p style="margin-bottom: 1rem;">
        <?= e(t('privacy_collect_body')) ?>
    </p>

    <h2 style="font-size: 1.15rem; font-weight: 600; margin: 1.25rem 0 0.5rem;"><?= e(t('privacy_use_heading')) ?></h2>
    <p style="margin-bottom: 1rem;">
        <?= e(t('privacy_use_body')) ?>
    </p>

    <h2 style="font-size: 1.15rem; font-weight: 600; margin: 1.25rem 0 0.5rem;"><?= e(t('privacy_security_heading')) ?></h2>
    <p style="margin-bottom: 1.25rem;">
        <?= e(t('privacy_security_body')) ?> <a href="mailto:muhibulislamabir@gmail.com">muhibulislamabir@gmail.com</a>.
    </p>

    <div class="d-flex flex-wrap gap-1">
        <a href="index.php?page=home" class="btn btn-secondary btn-sm">&larr; <?= e(t('home')) ?></a>
        <a href="index.php?page=terms" class="btn btn-ghost btn-sm"><?= e(t('terms_link')) ?></a>
    </div>
</section>
