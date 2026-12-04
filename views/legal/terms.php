<?php
declare(strict_types=1);
?>
<section class="card" style="padding: 2rem; max-width: 820px; margin: 1.5rem auto;">
    <h1 style="font-size: 1.75rem; font-weight: 700; margin-bottom: 0.5rem;">Terms of Service</h1>
    <p class="text-muted text-sm" style="margin-bottom: 1.5rem;">Last updated: <?= e(date('F j, Y')) ?> &bull; <?= e(APP_NAME) ?></p>

    <h2 style="font-size: 1.15rem; font-weight: 600; margin: 1.25rem 0 0.5rem;">1. Acceptance of Terms</h2>
    <p style="margin-bottom: 1rem;">
        By accessing or using <?= e(APP_NAME) ?>, you agree to use the service for lawful retail bookkeeping, inventory, and shop ledger management.
    </p>

    <h2 style="font-size: 1.15rem; font-weight: 600; margin: 1.25rem 0 0.5rem;">2. Account Responsibility</h2>
    <p style="margin-bottom: 1rem;">
        You are responsible for maintaining the confidentiality of your login credentials and verifying the accuracy of financial entries recorded under your account.
    </p>

    <h2 style="font-size: 1.15rem; font-weight: 600; margin: 1.25rem 0 0.5rem;">3. Contact</h2>
    <p style="margin-bottom: 1.25rem;">
        For support or questions regarding these terms, contact <a href="mailto:muhibulislamabir@gmail.com">muhibulislamabir@gmail.com</a>.
    </p>

    <div class="d-flex flex-wrap gap-1">
        <a href="index.php?page=home" class="btn btn-secondary btn-sm">&larr; <?= e(t('home')) ?></a>
        <a href="index.php?page=privacy" class="btn btn-ghost btn-sm">Privacy Policy</a>
    </div>
</section>
