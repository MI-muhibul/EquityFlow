<?php
declare(strict_types=1);
?>
<section class="card" style="padding: 2rem; max-width: 820px; margin: 1.5rem auto;">
    <h1 style="font-size: 1.75rem; font-weight: 700; margin-bottom: 0.5rem;">Privacy Policy</h1>
    <p class="text-muted text-sm" style="margin-bottom: 1.5rem;">Last updated: <?= e(date('F j, Y')) ?> &bull; <?= e(APP_NAME) ?></p>

    <h2 style="font-size: 1.15rem; font-weight: 600; margin: 1.25rem 0 0.5rem;">1. Information We Collect</h2>
    <p style="margin-bottom: 1rem;">
        When you sign in to <?= e(APP_NAME) ?> using email or Google OAuth 2.0, we collect your name, email address, and profile avatar (if provided by Google) solely to create and authenticate your shop owner account.
    </p>

    <h2 style="font-size: 1.15rem; font-weight: 600; margin: 1.25rem 0 0.5rem;">2. How We Use Your Data</h2>
    <p style="margin-bottom: 1rem;">
        Your shop records (customers, credit/payment ledger entries, inventory, sales, suppliers, and cash book) are strictly isolated per account and are never sold or shared with third parties.
    </p>

    <h2 style="font-size: 1.15rem; font-weight: 600; margin: 1.25rem 0 0.5rem;">3. Data Security &amp; Contact</h2>
    <p style="margin-bottom: 1.25rem;">
        We protect accounts with HTTPS transport encryption, HttpOnly session cookies, and CSRF protections. For data deletion or privacy inquiries, contact <a href="mailto:muhibulislamabir@gmail.com">muhibulislamabir@gmail.com</a>.
    </p>

    <div class="d-flex flex-wrap gap-1">
        <a href="index.php?page=home" class="btn btn-secondary btn-sm">&larr; <?= e(t('home')) ?></a>
        <a href="index.php?page=terms" class="btn btn-ghost btn-sm">Terms of Service</a>
    </div>
</section>
