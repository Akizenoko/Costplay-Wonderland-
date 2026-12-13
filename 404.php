<?php
http_response_code(404);
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
startSession();

$page_title = '404 - Portal Not Found — Costplay Wonderland';
include __DIR__ . '/includes/header.php';
?>
<div style="min-height: 65vh; display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; padding: 2rem;">
    <div class="font-mono" style="font-size: 5rem; font-weight: 800; color: var(--accent-primary); line-height: 1; margin-bottom: 0.75rem;">
        404
    </div>
    <div style="font-size: 2rem; color: var(--text-muted); margin-bottom: 1.25rem;">
        <i class="fas fa-compass"></i>
    </div>
    <h2 style="font-size: 1.75rem; font-weight: 800; color: var(--text-primary); margin-bottom: 0.75rem; letter-spacing: -0.02em;">Page Not Found</h2>
    <p style="color: var(--text-secondary); max-width: 480px; line-height: 1.6; margin-bottom: 2rem; font-size: 0.95rem;">
        The costume, store, or page you are looking for doesn't exist or has been moved. Check the URL or return to the main catalog.
    </p>
    <div style="display: flex; gap: 0.75rem; flex-wrap: wrap; justify-content: center;">
        <a href="<?= url('/home.php') ?>" class="btn btn-primary" style="padding: 0.75rem 1.5rem; font-size: 0.95rem;">
            <i class="fas fa-home"></i> Back to Home
        </a>
        <a href="<?= url('/shop.php') ?>" class="btn btn-secondary" style="padding: 0.75rem 1.5rem; font-size: 0.95rem;">
            <i class="fas fa-store"></i> Browse Costumes
        </a>
    </div>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>
