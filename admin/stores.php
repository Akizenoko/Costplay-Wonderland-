<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
startSession();
requireRole(['admin','super_admin']);

$page_title = 'Manage Stores';
$store_flash = $_SESSION['admin_stores_flash'] ?? [];
unset($_SESSION['admin_stores_flash']);
$msg = $store_flash['msg'] ?? '';
$action_error = $store_flash['err'] ?? '';

// Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    $action   = $_POST['action']   ?? '';
    $store_id = (int)($_POST['store_id'] ?? 0);
    if ($action === 'toggle_verified' && $store_id) {
        $current = db_query_one($conn, "SELECT is_verified, id_document_path FROM stores WHERE store_id=?", 'i', [$store_id]);
        if ($current) {
            $approve = !(int)$current['is_verified'];
            $has_id_file = preg_match('#^creator_ids/[a-f0-9]{48}\.(jpg|png|webp|pdf)$#', $current['id_document_path'] ?? '')
                && is_file(__DIR__ . '/../storage/private/' . $current['id_document_path']);
            if ($approve && !$has_id_file) {
                $action_error = 'A valid government ID must be submitted before approving this application.';
            } else {
                db_execute($conn, "UPDATE stores SET is_verified=?, is_active=?, suspension_reason=NULL, suspended_at=NULL WHERE store_id=?", 'iii', [(int)$approve, (int)$approve, $store_id]);
                if ($approve) db_execute($conn, "UPDATE user_accounts SET role='seller' WHERE user_id=(SELECT user_id FROM stores WHERE store_id=?) AND approval_status='approved'", 'i', [$store_id]);
                $msg = $approve ? 'Creator application approved and store published.' : 'Store verification removed and store unpublished.';
            }
            if ($approve && $has_id_file) {
                $owner = db_query_one($conn, "SELECT user_id FROM stores WHERE store_id=?", 'i', [$store_id]);
                if ($owner) db_execute($conn, "INSERT INTO notifications (user_id,title,message,type,link) VALUES (?, ?, ?, 'store', ?)", 'isss', [(int)$owner['user_id'], 'Creator application approved', 'Your store is verified and now public.', url('/seller/store-settings.php')]);
            }
        }
    } elseif ($action === 'approve_store' && $store_id) {
        $application = db_query_one($conn, "SELECT user_id, id_document_path FROM stores WHERE store_id=?", 'i', [$store_id]);
        $has_id_file = $application && preg_match('#^creator_ids/[a-f0-9]{48}\.(jpg|png|webp|pdf)$#', $application['id_document_path'] ?? '')
            && is_file(__DIR__ . '/../storage/private/' . $application['id_document_path']);
        if (!$has_id_file) {
            $action_error = 'A valid government ID must be submitted before approving this application.';
        } else {
            db_execute($conn, "UPDATE stores SET is_verified=1, is_active=1, suspension_reason=NULL, suspended_at=NULL WHERE store_id=?", 'i', [$store_id]);
            db_execute($conn, "UPDATE user_accounts SET role='seller' WHERE user_id=? AND approval_status='approved'", 'i', [(int)$application['user_id']]);
            db_execute($conn, "INSERT INTO notifications (user_id,title,message,type,link) VALUES (?, ?, ?, 'store', ?)", 'isss', [(int)$application['user_id'], 'Creator application approved', 'Your store is verified and now public.', url('/seller/store-settings.php')]);
            $msg = 'Creator application approved. The store is now public.';
        }
    } elseif (in_array($action, ['enable_store', 'disable_store'], true) && $store_id) {
        $current = db_query_one($conn, "SELECT is_verified, application_agreed_at, user_id FROM stores WHERE store_id=?", 'i', [$store_id]);
        if (!$current) {
            $action_error = 'Store not found.';
        } elseif ($action === 'enable_store' && (int)$current['is_verified'] !== 1 && !empty($current['application_agreed_at'])) {
            $action_error = 'This store cannot be enabled until its application is approved. Review the submitted application first.';
        } elseif ($action === 'enable_store' && (int)$current['is_verified'] !== 1) {
            // Legacy stores created before creator applications existed can be approved by an admin here.
            db_execute($conn, "UPDATE stores SET is_verified=1, is_active=1, suspension_reason=NULL, suspended_at=NULL WHERE store_id=?", 'i', [$store_id]);
            $msg = 'Legacy store approved and enabled.';
        } elseif ($action === 'disable_store') {
            $reason = trim($_POST['suspension_reason'] ?? '');
            if ($reason === '' || strlen($reason) > 1000) {
                $action_error = 'Enter a reason of up to 1,000 characters before disabling the store.';
            } else {
                db_execute($conn, "UPDATE stores SET is_active=0, suspension_reason=?, suspended_at=NOW() WHERE store_id=?", 'si', [$reason,$store_id]);
                db_execute($conn, "INSERT INTO notifications (user_id,title,message,type,link) VALUES (?,?,?,?,?)",
                    'issss', [(int)$current['user_id'],'Store disabled',$reason,'store',url('/seller/store-suspended.php')]);
                $msg = 'Store disabled. Its owner will see the reason when they access the seller area.';
            }
        } else {
            db_execute($conn, "UPDATE stores SET is_active=1, suspension_reason=NULL, suspended_at=NULL WHERE store_id=?", 'i', [$store_id]);
            db_execute($conn, "INSERT INTO notifications (user_id,title,message,type,link) VALUES (?,?,?,?,?)",
                'issss', [(int)$current['user_id'],'Store re-enabled','An admin re-enabled your store.','store',url('/seller/dashboard.php')]);
            $msg = 'Store enabled and visible to customers.';
        }
    } elseif ($action === 'delete_store' && $store_id) {
        try {
            $conn->begin_transaction();
            $store = db_query_one($conn, "SELECT user_id, id_document_path FROM stores WHERE store_id=? FOR UPDATE", 'i', [$store_id]);
            if (!$store) throw new RuntimeException('Store not found.');
            $owner_id_document = db_query_one($conn, "SELECT registration_id_path FROM user_accounts WHERE user_id=?", 'i', [(int)$store['user_id']]);
            $order_count = db_query_one($conn, "SELECT COUNT(*) AS total FROM orders WHERE store_id=?", 'i', [$store_id]);
            $rental_count = db_query_one($conn, "SELECT COUNT(*) AS total FROM rentals WHERE store_id=?", 'i', [$store_id]);
            if ((int)$order_count['total'] > 0 || (int)$rental_count['total'] > 0) {
                throw new RuntimeException('This store has order or rental history and cannot be deleted. Disable it instead.');
            }
            $owner_id = (int)$store['user_id'];
            db_execute($conn, "DELETE FROM stores WHERE store_id=?", 'i', [$store_id]);
            db_execute($conn, "UPDATE user_accounts SET role='customer' WHERE user_id=? AND role='seller'", 'i', [$owner_id]);
            db_execute($conn, "INSERT IGNORE INTO customer_profiles (user_id) VALUES (?)", 'i', [$owner_id]);
            db_execute($conn, "INSERT INTO notifications (user_id,title,message,type,link) VALUES (?, ?, ?, 'store', ?)", 'isss', [$owner_id, 'Store application removed', 'An admin removed your store. You can submit a new creator application.', url('/open-store.php')]);
            $conn->commit();
            if (!empty($store['id_document_path']) && ($owner_id_document['registration_id_path'] ?? null) !== $store['id_document_path'] && preg_match('#^creator_ids/[a-f0-9]{48}\.(jpg|png|webp|pdf)$#', $store['id_document_path'])) {
                $id_file = __DIR__ . '/../storage/private/' . $store['id_document_path'];
                if (is_file($id_file)) @unlink($id_file);
            }
            $msg = 'Store deleted. Its owner can apply for a new store.';
        } catch (Throwable $e) {
            $conn->rollback();
            $action_error = $e instanceof RuntimeException ? $e->getMessage() : 'Could not delete the store.';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $_SESSION['admin_stores_flash'] = ['msg'=>$msg,'err'=>$action_error];
    $query = http_build_query($_GET);
    header('Location: ' . url('/admin/stores.php' . ($query !== '' ? '?' . $query : '')));
    exit;
}

$search   = trim($_GET['q'] ?? '');
$verified = $_GET['verified'] ?? '';
$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = 10;
$offset = ($page - 1) * $per_page;
$where    = ["1=1"]; $params=[]; $types='';
if ($search)   { $where[]="(s.store_name LIKE ? OR u.username LIKE ?)"; $like="%$search%"; $params=array_merge($params,[$like,$like]); $types.='ss'; }
if ($verified === '0') $where[] = "s.is_verified=0";
if ($verified === '1') $where[] = "s.is_verified=1";
$w = implode(' AND ', $where);
$total_stores = (int)(db_query_one($conn, "SELECT COUNT(*) AS total FROM stores s JOIN user_accounts u ON u.user_id=s.user_id WHERE $w", $types?:null, $params?:null)['total'] ?? 0);
$total_pages = max(1, (int)ceil($total_stores / $per_page));

$stores = db_query($conn,
    "SELECT s.*, u.username, u.email,
            TRIM(CONCAT(COALESCE(u.first_name,''), ' ', COALESCE(u.last_name,''))) AS owner_name,
            COUNT(DISTINCT p.product_id) AS product_count,
            COUNT(DISTINCT o.order_id)   AS order_count
     FROM stores s
     JOIN user_accounts u ON u.user_id=s.user_id
     LEFT JOIN products p ON p.store_id=s.store_id AND p.is_active=1
     LEFT JOIN orders o ON o.store_id=s.store_id
     WHERE $w
     GROUP BY s.store_id ORDER BY s.created_at DESC LIMIT ? OFFSET ?",
    ($types?:'').'ii', array_merge($params, [$per_page,$offset]));

require_once __DIR__ . '/../includes/header.php';
?>

<h1 class="page-title"><i class="fas fa-store"></i> Manage Stores</h1>
<p class="page-subtitle"><?= number_format($total_stores) ?> stores found</p>

<?php if ($msg): ?><div class="alert alert-success"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($msg) ?></div><?php endif; ?>
<?php if ($action_error): ?><div class="alert alert-error"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($action_error) ?></div><?php endif; ?>

<form method="GET" action="<?= url('/admin/stores.php') ?>" style="display:flex;gap:0.75rem;flex-wrap:wrap;margin-bottom:1.5rem;align-items:flex-end;">
  <div style="flex:1;min-width:200px;">
    <input type="text" name="q" class="form-control" placeholder="Search store name or seller…" value="<?= htmlspecialchars($search) ?>">
  </div>
  <select name="verified" class="form-control" style="width:auto;">
    <option value="">All</option>
    <option value="1" <?= $verified==='1'?'selected':'' ?>>Verified</option>
    <option value="0" <?= $verified==='0'?'selected':'' ?>>Unverified</option>
  </select>
  <button type="submit" class="btn btn-primary"><i class="fas fa-search"></i> Search</button>
  <a href="<?= url('/admin/stores.php') ?>" class="btn btn-outline">Reset</a>
</form>

<div class="card p-0">
  <div class="table-wrapper">
    <table>
      <thead><tr><th>Store</th><th>Seller</th><th>Products</th><th>Orders</th><th>Rating</th><th>Verified</th><th>Status</th><th>Actions</th></tr></thead>
      <tbody>
        <?php foreach ($stores as $st): ?>
        <tr>
          <td>
            <div style="font-weight:700;font-size:0.9rem;color:var(--text-primary);"><?= htmlspecialchars($st['store_name']) ?></div>
            <a href="<?= url('/store.php?slug=' . urlencode($st['store_slug'])) ?>" target="_blank" class="font-mono" style="font-size:0.75rem;color:var(--accent-primary);font-weight:500;"><?= htmlspecialchars($st['store_slug']) ?></a>
            <?php if (!empty($st['application_agreed_at'])): ?>
            <button type="button" class="btn btn-outline btn-sm js-review-application" style="margin-top:.5rem;font-size:.75rem;"
              data-store="<?= htmlspecialchars($st['store_name'], ENT_QUOTES) ?>"
              data-name="<?= htmlspecialchars(trim($st['owner_name'] ?? '') !== '' ? $st['owner_name'] : $st['username'], ENT_QUOTES) ?>"
              data-email="<?= htmlspecialchars($st['email'], ENT_QUOTES) ?>"
              data-phone="<?= htmlspecialchars($st['contact_phone'] ?? '', ENT_QUOTES) ?>"
              data-address="<?= htmlspecialchars($st['address'] ?? '', ENT_QUOTES) ?>"
              data-social="<?= htmlspecialchars($st['social_link'] ?? '', ENT_QUOTES) ?>"
              data-description="<?= htmlspecialchars($st['description'] ?? '', ENT_QUOTES) ?>"
              data-id-type="<?= htmlspecialchars($st['id_type'] ?? '', ENT_QUOTES) ?>"
              data-id-image="<?= preg_match('/\.(jpg|jpeg|png|webp)$/i', $st['id_document_path'] ?? '') ? '1' : '0' ?>"
              data-has-id="<?= !empty($st['id_document_path']) ? '1' : '0' ?>"
              data-store-id="<?= (int)$st['store_id'] ?>"
              data-verified="<?= (int)$st['is_verified'] ?>"
              data-submitted="<?= htmlspecialchars(date('M j, Y g:i A', strtotime($st['created_at'])), ENT_QUOTES) ?>"
              data-agreed="<?= htmlspecialchars(!empty($st['application_agreed_at']) ? date('M j, Y g:i A', strtotime($st['application_agreed_at'])) : 'Not recorded', ENT_QUOTES) ?>"
              data-id-url="<?= url('/admin/creator-id.php?store_id=' . (int)$st['store_id']) ?>">
              <i class="fas fa-file-alt"></i> Review application
            </button>
            <?php endif; ?>
          </td>
          <td>
            <div style="font-size:0.88rem;color:var(--text-primary);font-weight:600;"><?= htmlspecialchars($st['username']) ?></div>
            <div style="font-size:0.75rem;color:var(--text-muted);"><?= htmlspecialchars($st['email']) ?></div>
            <?php if (!empty($st['contact_phone'])): ?><div style="font-size:.75rem;color:var(--text-muted);">Phone: <?= htmlspecialchars($st['contact_phone']) ?></div><?php endif; ?>
            <?php if (!empty($st['address'])): ?><div style="font-size:.75rem;color:var(--text-muted);">Address: <?= htmlspecialchars($st['address']) ?></div><?php endif; ?>
          </td>
          <td style="color:var(--text-secondary);" class="tabular-nums"><?= $st['product_count'] ?></td>
          <td style="color:var(--text-secondary);" class="tabular-nums"><?= $st['order_count'] ?></td>
          <td style="color:var(--text-primary);font-weight:600;" class="tabular-nums"><i class="fas fa-star"></i> <?= number_format($st['rating'],1) ?></td>
          <td>
            <span class="status <?= $st['is_verified']?'status-delivered':'status-pending' ?>">
              <?= $st['is_verified'] ? '<i class="fas fa-check"></i> Verified' : ((int)$st['is_active'] === 0 && !empty($st['application_agreed_at']) ? 'Pending review' : 'Unverified') ?>
            </span>
          </td>
          <td>
            <span class="status <?= $st['is_active']?'status-active':'status-cancelled' ?>">
              <?= $st['is_active'] ? 'Active' : 'Inactive' ?>
            </span>
            <?php if (!$st['is_active'] && !empty($st['suspension_reason'])): ?><div class="form-hint" style="max-width:180px;"><?= htmlspecialchars(mb_strimwidth($st['suspension_reason'],0,70,'…')) ?></div><?php endif; ?>
          </td>
          <td>
            <div style="display:flex;gap:0.4rem;flex-wrap:wrap;">
              <?php if ($st['is_verified']): ?>
              <form method="POST" action="<?= url('/admin/stores.php') ?>" style="display:inline;"><?= csrfField() ?>
                <input type="hidden" name="action" value="toggle_verified">
                <input type="hidden" name="store_id" value="<?= (int)$st['store_id'] ?>">
                <button type="submit" class="btn btn-sm btn-outline" style="font-size:0.75rem;"><i class="fas fa-times"></i> Unverify</button>
              </form>
              <?php endif; ?>
              <form method="POST" action="<?= url('/admin/stores.php') ?>" style="display:inline;"><?= csrfField() ?>
                <input type="hidden" name="action" value="delete_store">
                <input type="hidden" name="store_id" value="<?= (int)$st['store_id'] ?>">
                <button type="button" class="btn btn-sm btn-outline" style="font-size:.75rem;" onclick="confirmAction('Delete this store and return its owner account to customer status? The owner can apply again. Stores with order or rental history cannot be deleted.', () => this.form.submit())">
                  <i class="fas fa-trash"></i> Delete
                </button>
              </form>
              <?php if ($st['is_active']): ?>
              <button type="button" class="btn btn-sm btn-danger js-disable-store" data-store-id="<?= (int)$st['store_id'] ?>" data-store-name="<?= htmlspecialchars($st['store_name'], ENT_QUOTES) ?>" style="font-size:.75rem;"><i class="fas fa-ban"></i> Disable</button>
              <?php else: ?>
              <form method="POST" action="<?= url('/admin/stores.php') ?>" style="display:inline;"><?= csrfField() ?>
                <input type="hidden" name="action" value="enable_store">
                <input type="hidden" name="store_id" value="<?= $st['store_id'] ?>">
                <button type="submit" class="btn btn-sm btn-success" style="font-size:0.75rem;" <?= !$st['is_verified'] && !empty($st['application_agreed_at']) ? 'disabled title="Approve this application first"' : '' ?>>
                  <i class="fas fa-check"></i> Enable
                </button>
              </form>
              <?php endif; ?>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if ($total_pages > 1): ?><nav class="pagination" aria-label="Store pages" style="justify-content:center;margin:1.5rem auto;">
  <?php for ($i=1; $i<=$total_pages; $i++): $page_query = $_GET; $page_query['page'] = $i; ?><a class="page-btn <?= $i===$page?'active':'' ?>" href="<?= url('/admin/stores.php?' . http_build_query($page_query)) ?>"><?= $i ?></a><?php endfor; ?>
</nav><?php endif; ?>

<div class="modal-overlay" id="disable-store-modal" role="dialog" aria-modal="true" aria-labelledby="disable-store-title">
  <section class="modal" style="max-width:520px;">
    <header class="modal-header">
      <h2 class="modal-title" id="disable-store-title"><i class="fas fa-store-slash"></i> Disable store</h2>
      <button type="button" class="modal-close" aria-label="Close" onclick="closeModal('disable-store-modal')"><i class="fas fa-times"></i></button>
    </header>
    <form method="POST" action="<?= url('/admin/stores.php') ?>">
      <?= csrfField() ?>
      <div class="modal-body">
        <input type="hidden" name="action" value="disable_store">
        <input type="hidden" name="store_id" id="disable-store-id" value="">
        <p>Disable <strong id="disable-store-name"></strong>? Its public listings will be hidden. The owner will see this reason when they access the seller area.</p>
        <div class="form-group"><label class="form-label" for="disable-store-reason">Reason</label><textarea id="disable-store-reason" name="suspension_reason" class="form-control" rows="4" maxlength="1000" required placeholder="Explain why this store is being disabled."></textarea></div>
      </div>
      <footer class="modal-footer">
        <button type="button" class="btn btn-outline" onclick="closeModal('disable-store-modal')">Keep store active</button>
        <button type="submit" class="btn btn-danger"><i class="fas fa-ban"></i> Disable store</button>
      </footer>
    </form>
  </section>
</div>

<div class="modal-overlay" id="creator-application-modal" role="dialog" aria-modal="true" aria-labelledby="creator-application-title">
  <section class="modal">
    <header class="modal-header">
      <h2 class="modal-title" id="creator-application-title"><i class="fas fa-file-alt"></i> Creator application</h2>
      <button type="button" class="modal-close" aria-label="Close" onclick="closeModal('creator-application-modal')"><i class="fas fa-times"></i></button>
    </header>
    <div class="modal-body" style="display:grid;gap:.75rem;">
      <div><strong>Store:</strong> <span id="application-store"></span></div>
      <div><strong>Applicant:</strong> <span id="application-name"></span></div>
      <div><strong>Account email:</strong> <span id="application-email"></span></div>
      <div><strong>Phone:</strong> <span id="application-phone"></span></div>
      <div><strong>Business / return address:</strong> <span id="application-address"></span></div>
      <div><strong>Portfolio / social:</strong> <a id="application-social" target="_blank" rel="noopener noreferrer">Open profile</a></div>
      <div><strong>What they make:</strong><p id="application-description" style="white-space:pre-wrap;margin:.25rem 0 0;"></p></div>
      <div><strong>Government ID:</strong> <span id="application-id-type"></span> · <a id="application-id-link" target="_blank" rel="noopener noreferrer">View submitted ID</a><span id="application-no-id" hidden>No ID on file</span></div>
      <img id="application-id-preview" alt="Submitted government ID" hidden style="max-width:100%;max-height:360px;object-fit:contain;border:1px solid var(--border-color);border-radius:var(--radius-sm);">
      <div><strong>Submitted:</strong> <span id="application-submitted"></span></div>
      <div><strong>Agreement confirmed:</strong> <span id="application-agreed"></span></div>
    </div>
    <footer class="modal-footer">
      <button type="button" class="btn btn-outline" onclick="closeModal('creator-application-modal')">Close review</button>
      <form id="application-approve-form" method="POST" action="<?= url('/admin/stores.php') ?>" hidden>
        <?= csrfField() ?>
        <input type="hidden" name="action" value="approve_store">
        <input type="hidden" name="store_id" id="application-approve-store-id" value="">
        <button type="submit" class="btn btn-primary"><i class="fas fa-check"></i> Approve &amp; publish</button>
      </form>
    </footer>
  </section>
</div>

<script>
document.querySelectorAll('.js-review-application').forEach(button => {
  button.addEventListener('click', () => {
    const fields = {
      'application-store': button.dataset.store,
      'application-name': button.dataset.name,
      'application-email': button.dataset.email,
      'application-phone': button.dataset.phone || 'Not provided',
      'application-address': button.dataset.address || 'Not provided',
      'application-description': button.dataset.description || 'Not provided',
      'application-id-type': button.dataset.idType,
      'application-submitted': button.dataset.submitted,
      'application-agreed': button.dataset.agreed
    };
    Object.entries(fields).forEach(([id, value]) => { document.getElementById(id).textContent = value; });
    const social = document.getElementById('application-social');
    social.href = button.dataset.social || '#';
    social.hidden = !button.dataset.social;
    const idLink = document.getElementById('application-id-link');
    idLink.href = button.dataset.idUrl;
    idLink.hidden = button.dataset.hasId !== '1';
    document.getElementById('application-no-id').hidden = button.dataset.hasId === '1';
    const idPreview = document.getElementById('application-id-preview');
    idPreview.hidden = button.dataset.idImage !== '1';
    idPreview.src = idPreview.hidden ? '' : button.dataset.idUrl;
    document.getElementById('application-approve-store-id').value = button.dataset.storeId;
    document.getElementById('application-approve-form').hidden = button.dataset.verified === '1' || button.dataset.hasId !== '1';
    openModal('creator-application-modal');
  });
});
document.querySelectorAll('.js-disable-store').forEach(button => {
  button.addEventListener('click', () => {
    document.getElementById('disable-store-id').value = button.dataset.storeId;
    document.getElementById('disable-store-name').textContent = button.dataset.storeName;
    document.getElementById('disable-store-reason').value = '';
    openModal('disable-store-modal');
  });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
