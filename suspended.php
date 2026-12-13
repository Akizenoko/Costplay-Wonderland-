<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
startSession();

$suspended_user_id = (int)($_SESSION['suspended_account_id'] ?? 0);
if (!$suspended_user_id) {
    header('Location: ' . url('/login.php'));
    exit;
}

$account = db_query_one($conn,
    "SELECT username, is_active, suspension_reason FROM user_accounts WHERE user_id=?",
    'i', [$suspended_user_id]);

if (!$account) {
    $_SESSION = [];
    header('Location: ' . url('/login.php'));
    exit;
}

if ((int)$account['is_active']) {
    unset($_SESSION['suspended_account_id']);
    header('Location: ' . url('/login.php?account_reactivated=1'));
    exit;
}

$page_title = 'Account Suspended';
require_once __DIR__ . '/includes/header.php';
?>

<main style="max-width:640px;margin:3rem auto;padding:0 1rem;">
  <section class="card" style="text-align:center;padding:2.25rem;">
    <div style="width:64px;height:64px;margin:0 auto 1rem;border-radius:50%;display:grid;place-items:center;background:var(--bg-mid);color:var(--text-primary);font-size:1.5rem;">
      <i class="fas fa-user-lock"></i>
    </div>
    <h1 class="page-title" style="margin-bottom:.5rem;">Account suspended</h1>
    <p style="color:var(--text-secondary);margin:0 0 1.25rem;">
      Hi <?= htmlspecialchars($account['username']) ?>. This account is currently suspended, so you cannot sign in.
    </p>
    <p style="color:var(--text-secondary);margin:-.75rem 0 1.25rem;">If you believe this suspension is a mistake, contact customer support to request a review.</p>
    <div style="text-align:left;padding:1rem;background:var(--bg-mid);border:1px solid var(--border-color);border-radius:var(--radius-sm);">
      <strong style="display:block;margin-bottom:.35rem;color:var(--text-primary);">Reason</strong>
      <p style="margin:0;color:var(--text-secondary);white-space:pre-wrap;"><?= htmlspecialchars(trim($account['suspension_reason'] ?? '') ?: 'No reason was provided. Contact marketplace support for help.') ?></p>
    </div>
    <div style="display:flex;justify-content:center;gap:.65rem;flex-wrap:wrap;margin-top:1.25rem;">
      <a href="<?= url('/chat.php?support=1') ?>" class="btn btn-primary"><i class="fas fa-headset"></i> Contact customer support</a>
      <a href="<?= url('/logout.php') ?>" class="btn btn-outline">Return to sign in</a>
    </div>
  </section>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
