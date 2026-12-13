<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
startSession();
requireLogin();
if (!in_array($_SESSION['role'] ?? '', ['seller','customer'], true)) { header('Location: ' . url('/home.php')); exit; }
$store = db_query_one($conn, "SELECT store_name, is_active, is_verified, created_at FROM stores WHERE user_id=?", 'i', [(int)$_SESSION['user_id']]);
if (!$store) { header('Location: ' . url('/open-store.php')); exit; }
if ((int)$store['is_active'] && (int)$store['is_verified']) { header('Location: ' . url('/seller/dashboard.php')); exit; }
$page_title = 'Store Application Pending';
require_once __DIR__ . '/../includes/header.php';
?>
<div style="max-width:680px;margin:4rem auto;">
  <section class="card" style="text-align:center;padding:2.5rem;">
    <div style="width:64px;height:64px;margin:0 auto 1rem;border-radius:50%;display:grid;place-items:center;background:var(--bg-mid);color:var(--text-primary);font-size:1.5rem;"><i class="fas fa-hourglass-half"></i></div>
    <h1 class="page-title" style="justify-content:center;">Store review in progress</h1>
    <p style="color:var(--text-secondary);margin:.5rem 0 1rem;"><strong><?= htmlspecialchars($store['store_name']) ?></strong> is read-only until an admin approves the application.</p>
    <p class="form-hint">Submitted <?= htmlspecialchars(date('M j, Y', strtotime($store['created_at']))) ?>. You’ll receive a notification when the review is complete.</p>
    <a class="btn btn-outline" href="<?= url('/home.php') ?>" style="margin-top:1.25rem;">Return to marketplace</a>
  </section>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
