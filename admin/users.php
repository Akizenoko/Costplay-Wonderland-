<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
startSession();
requireRole(['admin','super_admin']);

$page_title = 'Manage Users';
$msg = $err = '';
$user_flash = $_SESSION['manage_users_flash'] ?? [];
unset($_SESSION['manage_users_flash']);
$msg = $user_flash['msg'] ?? '';
$err = $user_flash['err'] ?? '';

// Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    $action  = $_POST['action']  ?? '';
    $user_id = (int)($_POST['user_id'] ?? 0);

    if (in_array($action, ['suspend_account', 'activate_account'], true) && $user_id) {
        $target = db_query_one($conn, "SELECT role, is_active FROM user_accounts WHERE user_id=?", 'i', [$user_id]);
        if (!$target || $target['role'] === 'super_admin') {
            $err = 'This account cannot be suspended or reactivated here.';
        } elseif ($action === 'suspend_account') {
            $reason = trim($_POST['suspension_reason'] ?? '');
            if ($reason === '' || strlen($reason) > 1000) {
                $err = 'Enter a suspension reason of up to 1,000 characters.';
            } else {
                db_execute($conn, "UPDATE user_accounts SET is_active=0, suspension_reason=?, suspended_at=NOW() WHERE user_id=?", 'si', [$reason, $user_id]);
                $msg = 'Account suspended. The user will see this reason when they try to sign in.';
            }
        } else {
            db_execute($conn, "UPDATE user_accounts SET is_active=1, suspension_reason=NULL, suspended_at=NULL WHERE user_id=?", 'i', [$user_id]);
            $msg = 'Account reactivated.';
        }
    } elseif ($action === 'change_role' && $user_id) {
        $role    = $_POST['new_role'] ?? '';
        $allowed = ['customer','seller','admin'];
        if ($_SESSION['role'] === 'super_admin') $allowed[] = 'super_admin';
        if (in_array($role, $allowed)) {
            db_execute($conn,"UPDATE user_accounts SET role=? WHERE user_id=?","si",[$role,$user_id]);
            $msg = 'User role updated.';
        }
    } elseif ($action === 'delete_account' && $user_id) {
        if (($_SESSION['role'] ?? '') !== 'super_admin') {
            $err = 'Only a superadmin can delete accounts.';
        } elseif ($user_id === (int)($_SESSION['user_id'] ?? 0)) {
            $err = 'You cannot delete the account you are currently signed in with.';
        } else {
            $target = db_query_one($conn, "SELECT role FROM user_accounts WHERE user_id=?", 'i', [$user_id]);
            if (!$target || $target['role'] === 'super_admin') {
                $err = 'Superadmin accounts cannot be deleted here.';
            } else {
                try {
                    $store = db_query_one($conn, "SELECT id_document_path FROM stores WHERE user_id=?", 'i', [$user_id]);
                    $account_id = db_query_one($conn, "SELECT registration_id_path FROM user_accounts WHERE user_id=?", 'i', [$user_id]);
                    $deleted = db_execute($conn, "DELETE FROM user_accounts WHERE user_id=? AND role<>'super_admin'", 'i', [$user_id]);
                    if (!$deleted) throw new RuntimeException('The account was not deleted.');
                    if ($store && !empty($store['id_document_path']) && preg_match('#^creator_ids/[a-f0-9]{48}\\.(jpg|png|webp|pdf)$#', $store['id_document_path'])) {
                        $id_file = __DIR__ . '/../storage/private/' . $store['id_document_path'];
                        if (is_file($id_file)) @unlink($id_file);
                    }
                    if ($account_id && !empty($account_id['registration_id_path']) && preg_match('#^creator_ids/[a-f0-9]{48}\\.(jpg|png|webp|pdf)$#', $account_id['registration_id_path'])) {
                        $id_file = __DIR__ . '/../storage/private/' . $account_id['registration_id_path'];
                        if (is_file($id_file)) @unlink($id_file);
                    }
                    $msg = 'Account permanently deleted. It can no longer sign in.';
                } catch (Throwable $delete_error) {
                    $err = 'Could not delete this account because some related records could not be removed.';
                }
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $_SESSION['manage_users_flash'] = ['msg' => $msg, 'err' => $err];
    $query = http_build_query($_GET);
    header('Location: ' . url('/admin/users.php' . ($query !== '' ? '?' . $query : '')));
    exit;
}

// Filters
$role_filter   = $_GET['role'] ?? '';
$search        = trim($_GET['q'] ?? '');
$status_filter = $_GET['status'] ?? '';
$page_num      = max(1,(int)($_GET['page']??1));
$per_page      = 10;
$offset        = ($page_num-1)*$per_page;

$where  = ["1=1"]; $params = []; $types = '';
if ($role_filter) { $where[] = "u.role=?"; $params[]=$role_filter; $types.='s'; }
if ($search) {
    $where[] = "(u.username LIKE ? OR u.email LIKE ?)";
    $like    = "%$search%"; $params=array_merge($params,[$like,$like]); $types.='ss';
}
if ($status_filter === 'active')   $where[] = "u.is_active=1";
if ($status_filter === 'inactive') $where[] = "u.is_active=0";

$where_sql = implode(' AND ', $where);

$total = db_query_one($conn,"SELECT COUNT(*) AS c FROM user_accounts u WHERE $where_sql",$types?:null,$params?:null)['c'];
$pages = ceil($total/$per_page);

$users = db_query($conn,
    "SELECT u.*, s.store_name, s.store_id, s.store_slug, s.is_active AS store_active, s.is_verified AS store_verified
     FROM user_accounts u
     LEFT JOIN stores s ON s.user_id=u.user_id
     WHERE $where_sql
     ORDER BY u.created_at DESC LIMIT ? OFFSET ?",
    ($types?:'').'ii', array_merge($params?:[], [$per_page,$offset]));

require_once __DIR__ . '/../includes/header.php';
?>

<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:2rem;flex-wrap:wrap;gap:1rem;">
  <div>
    <h1 class="page-title"><i class="fas fa-users"></i> Manage Users</h1>
    <p class="page-subtitle"><?= number_format($total) ?> total users</p>
  </div>
</div>

<?php if ($msg): ?><div class="alert alert-success"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-error"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($err) ?></div><?php endif; ?>

<!-- Filters -->
<form method="GET" action="<?= url('/admin/users.php') ?>" style="display:flex;gap:0.75rem;flex-wrap:wrap;margin-bottom:1.5rem;align-items:flex-end;">
  <div style="flex:1;min-width:200px;">
    <input type="text" name="q" class="form-control" placeholder="Search username or email…" value="<?= htmlspecialchars($search) ?>">
  </div>
  <select name="role" class="form-control" style="width:auto;">
    <option value="">All Roles</option>
    <?php foreach(['customer','seller','admin','super_admin'] as $r): ?>
    <option value="<?= $r ?>" <?= $role_filter===$r?'selected':'' ?>><?= ucwords(str_replace('_',' ',$r)) ?></option>
    <?php endforeach; ?>
  </select>
  <select name="status" class="form-control" style="width:auto;">
    <option value="">All Status</option>
    <option value="active"   <?= $status_filter==='active'?'selected':'' ?>>Active</option>
    <option value="inactive" <?= $status_filter==='inactive'?'selected':'' ?>>Suspended</option>
  </select>
  <button type="submit" class="btn btn-primary"><i class="fas fa-search"></i> Search</button>
  <a href="<?= url('/admin/users.php') ?>" class="btn btn-outline">Reset</a>
</form>

<div class="card p-0">
  <div class="table-wrapper">
    <table>
      <thead>
        <tr><th>User</th><th>Role</th><th>Store</th><th>Status</th><th>Joined</th><th>Actions</th></tr>
      </thead>
      <tbody>
        <?php foreach ($users as $u): ?>
        <tr>
          <td>
            <div style="display:flex;align-items:center;gap:0.6rem;">
              <div style="width:36px;height:36px;border-radius:50%;background:var(--accent-primary);display:flex;align-items:center;justify-content:center;font-weight:700;font-size:0.85rem;color:#fff;flex-shrink:0;">
                <?= strtoupper(substr($u['username'],0,1)) ?>
              </div>
              <div>
                <div style="font-weight:700;font-size:0.9rem;"><?= htmlspecialchars($u['username']) ?></div>
                <div style="font-size:0.75rem;color:var(--text-muted);"><?= htmlspecialchars($u['email']) ?></div>
                <?php if (!empty($u['first_name'])): ?><div style="font-size:.72rem;color:var(--text-secondary);"><?= htmlspecialchars(trim($u['first_name'] . ' ' . $u['middle_initial'] . ' ' . $u['last_name'])) ?> · <?= htmlspecialchars($u['phone'] ?? '') ?></div><?php endif; ?>
              </div>
            </div>
          </td>
          <td>
            <span class="chip <?= match($u['role']){'super_admin','admin'=>'chip-sale','seller'=>'chip-both',default=>'chip-rent'} ?>" style="font-size:0.72rem;">
              <?= ucwords(str_replace('_',' ',$u['role'])) ?>
            </span>
          </td>
          <td>
            <?php if ($u['store_name']): ?>
            <a href="<?= url('/store.php?slug=' . urlencode($u['store_slug'] ?? '')) ?>" style="font-size:0.85rem;color:var(--accent-primary);font-weight:600;"><?= htmlspecialchars($u['store_name']) ?></a>
            <?php if (!$u['store_verified']): ?>
            <a href="<?= url('/admin/stores.php?q=' . urlencode($u['store_name'])) ?>" class="btn btn-sm btn-outline" style="font-size:0.68rem;padding:2px 8px;border-radius:9999px;margin-left:.4rem;"><i class="fas fa-file-alt"></i> Review</a>
            <?php else: ?>
            <span style="font-size:0.75rem;color:var(--accent-emerald);margin-left:0.3rem;"><i class="fas fa-check-circle"></i></span>
            <?php endif; ?>
            <?php else: ?>
            <span style="color:var(--text-muted);font-size:0.82rem;">—</span>
            <?php endif; ?>
          </td>
          <td>
            <span class="status <?= $u['is_active'] ? 'status-active' : 'status-cancelled' ?>">
              <?= $u['is_active'] ? 'Active' : 'Suspended' ?>
            </span>
            <?php if (!$u['is_active'] && !empty($u['suspension_reason'])): ?>
            <div style="max-width:220px;margin-top:.25rem;font-size:.72rem;color:var(--text-muted);" title="<?= htmlspecialchars($u['suspension_reason']) ?>"><?= htmlspecialchars(mb_strimwidth($u['suspension_reason'], 0, 80, '…')) ?></div>
            <?php endif; ?>
          </td>
          <td style="color:var(--text-muted);font-size:0.82rem;"><?= date('M d, Y',strtotime($u['created_at'])) ?></td>
          <td>
            <div style="display:flex;gap:0.4rem;flex-wrap:wrap;">
              <?php if ($u['role'] !== 'super_admin' || $_SESSION['role']==='super_admin'): ?>
              <!-- Change role -->
              <form method="POST" action="<?= url('/admin/users.php') ?>" style="display:flex;gap:0.3rem;">
                <?= csrfField() ?>
                <input type="hidden" name="action"  value="change_role">
                <input type="hidden" name="user_id" value="<?= $u['user_id'] ?>">
                <select name="new_role" class="form-control" style="padding:0.2rem 0.4rem;font-size:0.75rem;width:auto;">
                  <?php foreach(array_filter(['customer','seller','admin', $_SESSION['role']==='super_admin'?'super_admin':null]) as $r): ?>
                  <option value="<?= $r ?>" <?= $u['role']===$r?'selected':'' ?>><?= ucwords(str_replace('_',' ',$r)) ?></option>
                  <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-secondary btn-sm" title="Change role"><i class="fas fa-user-tag"></i></button>
              </form>
              <?php if ($u['is_active']): ?>
              <button type="button" class="btn btn-sm btn-danger js-suspend-user" data-user-id="<?= (int)$u['user_id'] ?>" data-user-name="<?= htmlspecialchars($u['username'], ENT_QUOTES) ?>" style="font-size:0.75rem;"><i class="fas fa-ban"></i> Suspend</button>
              <?php else: ?>
              <form method="POST" action="<?= url('/admin/users.php') ?>" style="display:inline;">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="activate_account">
                <input type="hidden" name="user_id" value="<?= (int)$u['user_id'] ?>">
                <button type="submit" class="btn btn-sm btn-success" style="font-size:0.75rem;"><i class="fas fa-check"></i> Activate</button>
              </form>
              <?php endif; ?>
              <?php if (($_SESSION['role'] ?? '') === 'super_admin' && $u['role'] !== 'super_admin' && (int)$u['user_id'] !== (int)$_SESSION['user_id']): ?>
              <button type="button" class="btn btn-sm btn-danger js-delete-user" data-user-id="<?= (int)$u['user_id'] ?>" data-user-name="<?= htmlspecialchars($u['username'], ENT_QUOTES) ?>" title="Permanently delete account"><i class="fas fa-trash"></i></button>
              <?php endif; ?>
              <?php endif; ?>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Pagination -->
<?php if ($pages > 1): ?>
<div class="pagination">
  <?php $base = url('/admin/users.php?'.http_build_query(array_merge($_GET,['page'=>'__P__']))); ?>
  <?php if ($page_num>1): ?><a href="<?= str_replace('__P__',$page_num-1,$base) ?>" class="page-btn"><i class="fas fa-chevron-left"></i></a><?php endif; ?>
  <?php for($i=max(1,$page_num-2);$i<=min($pages,$page_num+2);$i++): ?>
  <a href="<?= str_replace('__P__',$i,$base) ?>" class="page-btn <?= $i===$page_num?'active':'' ?>"><?= $i ?></a>
  <?php endfor; ?>
  <?php if ($page_num<$pages): ?><a href="<?= str_replace('__P__',$page_num+1,$base) ?>" class="page-btn"><i class="fas fa-chevron-right"></i></a><?php endif; ?>
</div>
<?php endif; ?>

<div class="modal-overlay" id="suspend-user-modal" role="dialog" aria-modal="true" aria-labelledby="suspend-user-title">
  <section class="modal" style="max-width:520px;">
    <header class="modal-header">
      <h2 class="modal-title" id="suspend-user-title"><i class="fas fa-user-lock"></i> Suspend account</h2>
      <button type="button" class="modal-close" aria-label="Close" onclick="closeModal('suspend-user-modal')"><i class="fas fa-times"></i></button>
    </header>
    <form method="POST" action="<?= url('/admin/users.php') ?>">
      <?= csrfField() ?>
      <div class="modal-body">
        <input type="hidden" name="action" value="suspend_account">
        <input type="hidden" name="user_id" id="suspend-user-id" value="">
        <p>Suspending <strong id="suspend-user-name"></strong> will prevent sign in. The user will see the reason below.</p>
        <div class="form-group">
          <label class="form-label" for="suspension-reason">Reason for suspension</label>
          <textarea id="suspension-reason" name="suspension_reason" class="form-control" rows="4" maxlength="1000" required placeholder="Explain why this account is suspended."></textarea>
        </div>
      </div>
      <footer class="modal-footer">
        <button type="button" class="btn btn-outline" onclick="closeModal('suspend-user-modal')">Keep account active</button>
        <button type="submit" class="btn btn-danger"><i class="fas fa-ban"></i> Suspend account</button>
      </footer>
    </form>
  </section>
</div>

<?php if (($_SESSION['role'] ?? '') === 'super_admin'): ?>
<div class="modal-overlay" id="delete-user-modal" role="dialog" aria-modal="true" aria-labelledby="delete-user-title">
  <section class="modal" style="max-width:500px;">
    <header class="modal-header">
      <h2 class="modal-title" id="delete-user-title"><i class="fas fa-trash"></i> Delete account permanently?</h2>
      <button type="button" class="modal-close" aria-label="Close" onclick="closeModal('delete-user-modal')"><i class="fas fa-times"></i></button>
    </header>
    <form method="POST" action="<?= url('/admin/users.php') ?>">
      <?= csrfField() ?>
      <div class="modal-body">
        <input type="hidden" name="action" value="delete_account">
        <input type="hidden" name="user_id" id="delete-user-id" value="">
        <p>This permanently deletes <strong id="delete-user-name"></strong> and its account-owned records. The account will no longer be able to sign in. This cannot be undone.</p>
      </div>
      <footer class="modal-footer">
        <button type="button" class="btn btn-outline" onclick="closeModal('delete-user-modal')">Keep account</button>
        <button type="submit" class="btn btn-danger"><i class="fas fa-trash"></i> Delete account</button>
      </footer>
    </form>
  </section>
</div>
<?php endif; ?>

<script>
document.querySelectorAll('.js-suspend-user').forEach(button => button.addEventListener('click', () => {
  document.getElementById('suspend-user-id').value = button.dataset.userId;
  document.getElementById('suspend-user-name').textContent = button.dataset.userName;
  document.getElementById('suspension-reason').value = '';
  openModal('suspend-user-modal');
}));
document.querySelectorAll('.js-delete-user').forEach(button => button.addEventListener('click', () => {
  document.getElementById('delete-user-id').value = button.dataset.userId;
  document.getElementById('delete-user-name').textContent = button.dataset.userName;
  openModal('delete-user-modal');
}));
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
