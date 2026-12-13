<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
startSession();
requireLogin();

if (($_SESSION['role'] ?? '') !== 'seller') {
    header('Location: ' . url('/home.php'));
    exit;
}

$store = db_query_one($conn, "SELECT store_name, is_active, suspension_reason FROM stores WHERE user_id=?", 'i', [(int)$_SESSION['user_id']]);
if (!$store || (int)$store['is_active'] || trim($store['suspension_reason'] ?? '') === '') {
    header('Location: ' . url('/seller/dashboard.php'));
    exit;
}

$page_title = 'Store Suspended';
require_once __DIR__ . '/../includes/header.php';
?>
<main style="max-width:640px;margin:3rem auto;padding:0 1rem;">
  <section class="card" style="text-align:center;padding:2.25rem;">
    <div style="width:64px;height:64px;margin:0 auto 1rem;border-radius:50%;display:grid;place-items:center;background:var(--bg-mid);color:var(--text-primary);font-size:1.5rem;"><i class="fas fa-store-slash"></i></div>
    <h1 class="page-title" style="margin-bottom:.5rem;">Store disabled</h1>
    <p style="color:var(--text-secondary);margin:0 0 1.25rem;"><strong><?= htmlspecialchars($store['store_name']) ?></strong> is disabled and its products are hidden from customers.</p>
    <div style="text-align:left;padding:1rem;background:var(--bg-mid);border:1px solid var(--border-color);border-radius:var(--radius-sm);">
      <strong style="display:block;margin-bottom:.35rem;color:var(--text-primary);">Reason</strong>
      <p style="margin:0;color:var(--text-secondary);white-space:pre-wrap;"><?= htmlspecialchars($store['suspension_reason']) ?></p>
    </div>
    <p style="color:var(--text-secondary);margin:1rem 0 0;">If you believe this was a mistake, contact support to request a review.</p>
    <div style="display:flex;justify-content:center;gap:.65rem;flex-wrap:wrap;margin-top:1.25rem;">
      <a href="<?= url('/chat.php?support=1') ?>" class="btn btn-primary"><i class="fas fa-headset"></i> Contact support</a>
      <a href="<?= url('/logout.php') ?>" class="btn btn-outline">Sign out</a>
    </div>
  </section>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
