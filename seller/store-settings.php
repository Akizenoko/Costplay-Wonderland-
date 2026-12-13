<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/image_uploads.php';
startSession();
requireRole(['seller']);

$user_id    = $_SESSION['user_id'];
$store_id   = $_SESSION['store_id'];
$page_title = 'Store Settings';
$msg = $err = '';

$store = db_query_one($conn, "SELECT * FROM stores WHERE store_id=?", 'i', [$store_id]);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    $store_name = trim($_POST['store_name'] ?? '');
    $desc       = trim($_POST['description'] ?? '');
    $phone      = trim($_POST['contact_phone'] ?? '');
    $address    = trim($_POST['address'] ?? '');
    $logo       = trim($_POST['logo_url'] ?? '');
    $banner     = trim($_POST['banner_url'] ?? '');
    $new_logo = $new_banner = null;

    try {
        if (!empty($_FILES['logo_file']) && $_FILES['logo_file']['error'] !== UPLOAD_ERR_NO_FILE) {
            $logo = $new_logo = uploadPublicImage($_FILES['logo_file'], 'stores');
        }
        if (!empty($_FILES['banner_file']) && $_FILES['banner_file']['error'] !== UPLOAD_ERR_NO_FILE) {
            $banner = $new_banner = uploadPublicImage($_FILES['banner_file'], 'stores');
        }
    } catch (RuntimeException $upload_error) {
        if ($new_logo) deleteUploadedImage($new_logo);
        if ($new_banner) deleteUploadedImage($new_banner);
        $err = $upload_error->getMessage();
    }

    if (!$err && !$store_name) { $err = 'Store name is required.'; }
    if ($err) {
        if ($new_logo) deleteUploadedImage($new_logo);
        if ($new_banner) deleteUploadedImage($new_banner);
    }
    elseif (!$err) {
        $slug = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $store_name));
        $old_logo = $store['logo_url'] ?? null;
        $old_banner = $store['banner_url'] ?? null;
        db_execute($conn,
            "UPDATE stores SET store_name=?,store_slug=?,description=?,contact_phone=?,address=?,logo_url=?,banner_url=?
             WHERE store_id=?",
            'sssssssi',
            [$store_name, $slug, $desc, $phone, $address, $logo, $banner, $store_id]);
        if ($old_logo !== $logo) deleteUploadedImage($old_logo);
        if ($old_banner !== $banner) deleteUploadedImage($old_banner);
        $store = db_query_one($conn, "SELECT * FROM stores WHERE store_id=?", 'i', [$store_id]);
        $msg   = 'Store settings updated successfully!';
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<h1 class="page-title"><i class="fas fa-cog"></i> Store Settings</h1>
<p class="page-subtitle">Customize your Costplay Wonderland store</p>

<?php if ($msg): ?><div class="alert alert-success"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-error"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($err) ?></div><?php endif; ?>
<?php if (empty($store['is_verified'])): ?><div class="alert alert-info"><i class="fas fa-hourglass-half"></i> Your creator application is awaiting admin approval. Your store and product listings stay hidden until it is approved.</div><?php elseif (empty($store['is_active'])): ?><div class="alert alert-info"><i class="fas fa-store-slash"></i> Your store is currently disabled and is not visible to customers.</div><?php endif; ?>

<div style="display:grid;grid-template-columns:1fr 320px;gap:2rem;align-items:start;">
  <form method="POST" enctype="multipart/form-data" action="<?= url('/seller/store-settings.php') ?>">
    <?= csrfField() ?>
    <div class="card" style="margin-bottom:1.5rem;">
      <h3 style="font-size:1rem;font-weight:700;margin-bottom:1.5rem;color:var(--text-primary);"><i class="fas fa-store" style="color:var(--accent-primary);"></i> Basic Info</h3>
      <div class="grid grid-2" style="gap:1rem;">
        <div class="form-group">
          <label class="form-label">Store Name *</label>
          <input type="text" name="store_name" class="form-control" required value="<?= htmlspecialchars($store['store_name'] ?? '') ?>">
        </div>
        <div class="form-group">
          <label class="form-label">Contact Phone</label>
          <input type="text" name="contact_phone" class="form-control" value="<?= htmlspecialchars($store['contact_phone'] ?? '') ?>" placeholder="09XXXXXXXXX">
        </div>
      </div>
      <div class="form-group">
        <label class="form-label">Store Description</label>
        <textarea name="description" class="form-control" rows="4" placeholder="Tell customers about your store..."><?= htmlspecialchars($store['description'] ?? '') ?></textarea>
      </div>
      <div class="form-group">
        <label class="form-label">Address / Location</label>
        <input type="text" name="address" class="form-control" value="<?= htmlspecialchars($store['address'] ?? '') ?>" placeholder="City, Province">
      </div>
    </div>

    <div class="card" style="margin-bottom:1.5rem;">
      <h3 style="font-size:1rem;font-weight:700;margin-bottom:1.5rem;color:var(--text-primary);"><i class="fas fa-image" style="color:var(--accent-primary);"></i> Store Branding</h3>
      <div class="form-group">
        <label class="form-label">Logo Image URL (optional)</label>
        <input type="text" inputmode="url" name="logo_url" class="form-control" value="<?= htmlspecialchars($store['logo_url'] ?? '') ?>" placeholder="https://...">
        <label class="form-label" style="margin-top:.5rem;">Or choose a logo file</label>
        <input type="file" name="logo_file" class="form-control" accept="image/jpeg,image/png,image/webp">
        <div class="form-hint">Square JPG, PNG, or WebP, up to 5 MB</div>
      </div>
      <div class="form-group">
        <label class="form-label">Banner Image URL (optional)</label>
        <input type="text" inputmode="url" name="banner_url" class="form-control" value="<?= htmlspecialchars($store['banner_url'] ?? '') ?>" placeholder="https://...">
        <label class="form-label" style="margin-top:.5rem;">Or choose a banner file</label>
        <input type="file" name="banner_file" class="form-control" accept="image/jpeg,image/png,image/webp">
        <div class="form-hint">Wide banner image shown at top of your store page (1200×300 recommended)</div>
      </div>
    </div>

    <button type="submit" class="btn btn-primary btn-lg"><i class="fas fa-save"></i> Save Changes</button>
  </form>

  <!-- Preview -->
  <div style="position:sticky;top:calc(var(--header-h)+1rem);">
    <div class="card">
      <h3 style="font-size:0.95rem;font-weight:700;margin-bottom:1rem;color:var(--text-primary);"><i class="fas fa-eye" style="color:var(--accent-primary);"></i> Store Preview</h3>
      <div style="border-radius:var(--radius-sm);overflow:hidden;border:1px solid var(--border-color);background:var(--bg-card);">
        <div style="height:80px;background:var(--bg-mid);position:relative;">
          <?php if ($store['banner_url']): ?>
          <img src="<?= htmlspecialchars($store['banner_url']) ?>" style="width:100%;height:100%;object-fit:cover;">
          <?php endif; ?>
          <div style="position:absolute;bottom:-18px;left:0.75rem;width:38px;height:38px;border-radius:50%;background:var(--accent-primary);border:2px solid #ffffff;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:0.9rem;color:#ffffff;box-shadow:var(--shadow-sm);">
            <?php if (!empty($store['logo_url'])): ?><img src="<?= htmlspecialchars($store['logo_url']) ?>" alt="" style="width:100%;height:100%;object-fit:cover;border-radius:inherit;"><?php else: ?><?= strtoupper(substr($store['store_name'] ?? '?', 0, 1)) ?><?php endif; ?>
          </div>
        </div>
        <div style="padding:1.5rem 0.75rem 0.75rem;">
          <div style="font-weight:700;font-size:0.9rem;color:var(--text-primary);"><?= htmlspecialchars($store['store_name'] ?? '') ?></div>
          <div style="display:flex;align-items:center;gap:0.4rem;font-size:0.75rem;color:var(--text-muted);margin:0.3rem 0;">
            <span style="color:var(--text-primary);font-weight:600;"><i class="fas fa-star"></i> <?= number_format($store['rating'] ?? 0, 1) ?></span>
            <?php if ($store['is_verified']): ?><span>· <i class="fas fa-check" style="color:var(--text-primary);"></i> Verified</span><?php endif; ?>
          </div>
          <p style="font-size:0.78rem;color:var(--text-secondary);line-height:1.5;"><?= htmlspecialchars(substr($store['description'] ?? 'No description yet.', 0, 100)) ?><?= strlen($store['description'] ?? '') > 100 ? '...' : '' ?></p>
        </div>
      </div>
      <div style="margin-top:1rem;">
        <a href="<?= url('/store.php?slug=' . urlencode($store['store_slug'] ?? '')) ?>" target="_blank" class="btn btn-outline btn-block btn-sm" style="justify-content:center;">
          <i class="fas fa-eye"></i> <?= $store['is_active'] ? 'View Live Store' : 'Preview Store' ?>
        </a>
      </div>
    </div>

    <div class="card" style="margin-top:1rem;">
      <h3 style="font-size:0.95rem;font-weight:700;margin-bottom:0.75rem;color:var(--text-primary);"><i class="fas fa-chart-bar" style="color:var(--accent-primary);"></i> Store Status</h3>
      <div style="font-size:0.85rem;line-height:2.2;color:var(--text-secondary);">
        <div style="display:flex;justify-content:space-between;align-items:center;">
          <span>Verification</span>
          <span><?= $store['is_verified'] ? '<span class="status status-delivered"><i class="fas fa-check-circle"></i> Verified</span>' : '<span class="status status-pending"><i class="fas fa-clock"></i> Pending</span>' ?></span>
        </div>
        <div style="display:flex;justify-content:space-between;align-items:center;">
          <span>Store Status</span>
          <span><?= $store['is_active'] ? '<span class="status status-active">Active</span>' : '<span class="status status-cancelled">Inactive</span>' ?></span>
        </div>
        <div style="display:flex;justify-content:space-between;align-items:center;">
          <span>Rating</span>
          <span style="color:var(--text-primary);font-weight:600;" class="tabular-nums"><i class="fas fa-star"></i> <?= number_format($store['rating'] ?? 0, 1) ?></span>
        </div>
        <div style="display:flex;justify-content:space-between;align-items:center;">
          <span>Total Sales</span>
          <span class="tabular-nums font-semibold"><?= number_format($store['total_sales'] ?? 0) ?></span>
        </div>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
