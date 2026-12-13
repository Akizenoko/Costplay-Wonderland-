<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
startSession();
$page_title = 'Stores';
$viewer = getCurrentUser();
$store_cta_href = match ($viewer['role'] ?? 'guest') {
    'seller' => url('/seller/dashboard.php'),
    'customer' => url('/open-store.php'),
    'admin', 'super_admin' => url('/admin/dashboard.php'),
    default => url('/register.php?role=seller'),
};
$store_cta_label = ($viewer['role'] ?? '') === 'seller' ? 'Manage Your Creator Store' : 'Open a Creator Store';

$search = trim($_GET['q'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = 10;
$offset = ($page - 1) * $per_page;
$where  = ["s.is_active=1"];
$params = []; $types = '';
if ($search) {
    $where[] = "(s.store_name LIKE ? OR s.description LIKE ?)";
    $like = "%$search%"; $params = [$like,$like]; $types = 'ss';
}
$where_sql = implode(' AND ', $where);
$store_total = (int)(db_query_one($conn, "SELECT COUNT(*) AS total FROM stores s WHERE $where_sql", $types ?: null, $params ?: null)['total'] ?? 0);
$total_pages = max(1, (int)ceil($store_total / $per_page));

$stores = db_query($conn,
    "SELECT s.*, u.username,
            (SELECT COUNT(*) FROM products p WHERE p.store_id=s.store_id AND p.is_active=1) AS product_count,
            (SELECT COUNT(*) FROM orders o WHERE o.store_id=s.store_id) AS total_orders
     FROM stores s JOIN user_accounts u ON u.user_id=s.user_id
     WHERE $where_sql
     ORDER BY s.rating DESC, s.total_sales DESC LIMIT ? OFFSET ?", ($types ?: '') . 'ii', array_merge($params, [$per_page, $offset]));

require_once __DIR__ . '/includes/header.php';
?>

<h1 class="page-title"><i class="fas fa-store"></i> Verified Cosplay Stores &amp; Workshops</h1>
<p class="page-subtitle">Discover independent prop makers, costume tailors, and convention outfitters across the Philippines</p>
<?php if (!empty($_GET['unavailable'])): ?><div class="alert alert-info"><i class="fas fa-info-circle"></i> That store is not currently available to the public.</div><?php endif; ?>

<!-- Search -->
<form method="GET" action="<?= url('/stores.php') ?>" style="max-width:520px;margin-bottom:2rem;display:flex;gap:0.75rem;">
  <div style="flex:1;position:relative;">
    <i class="fas fa-search" style="position:absolute;left:1rem;top:50%;transform:translateY(-50%);color:var(--text-muted);font-size:0.875rem;"></i>
    <input type="text" name="q" class="form-control" style="padding-left:2.6rem;" placeholder="Search by store name or description..."
           value="<?= htmlspecialchars($search) ?>">
  </div>
  <button type="submit" class="btn btn-primary"><i class="fas fa-search"></i> Search</button>
</form>

<?php if (!$stores): ?>
<div class="empty-state card">
  <span class="empty-icon"><i class="fas fa-store"></i></span>
  <h3>No Stores Found</h3>
  <?php if ($search): ?>
  <p>No stores match "<?= htmlspecialchars($search) ?>". <a href="<?= url('/stores.php') ?>">View all stores</a></p>
  <?php else: ?>
  <p>No stores available yet. <a href="<?= $store_cta_href ?>"><?= htmlspecialchars($store_cta_label) ?>!</a></p>
  <?php endif; ?>
</div>
<?php else: ?>
<div class="grid grid-3" style="gap:1.5rem;">
  <?php foreach ($stores as $st): ?>
  <a href="<?= url('/store.php?slug=' . urlencode($st['store_slug'])) ?>" style="text-decoration:none;">
    <div class="card p-0" style="overflow:hidden;border-radius:var(--radius-card);transition:var(--transition);" onmouseover="this.style.transform='translateY(-3px)'" onmouseout="this.style.transform=''">
      <!-- Banner -->
      <div style="height:100px;background:var(--bg-mid);position:relative;border-top-left-radius:13px;border-top-right-radius:13px;overflow:hidden;">
        <?php if ($st['banner_url']): ?>
        <img src="<?= htmlspecialchars($st['banner_url']) ?>" style="width:100%;height:100%;object-fit:cover;" alt="" loading="lazy">
        <?php endif; ?>
        <div style="position:absolute;bottom:-18px;left:1rem;width:42px;height:42px;border-radius:var(--radius-xs);background:#09090b;border:2px solid #ffffff;display:flex;align-items:center;justify-content:center;font-size:1.1rem;font-weight:800;color:#ffffff;box-shadow:var(--shadow-sm);">
          <?php if (!empty($st['logo_url'])): ?><img src="<?= htmlspecialchars($st['logo_url']) ?>" alt="" style="width:100%;height:100%;object-fit:cover;border-radius:inherit;"><?php else: ?><?= strtoupper(substr($st['store_name'],0,1)) ?><?php endif; ?>
        </div>
        <?php if ($st['is_verified']): ?>
        <div style="position:absolute;top:0.5rem;right:0.5rem;background:#ffffff;color:var(--text-primary);padding:2px 8px;border-radius:var(--radius-xs);font-size:0.6875rem;font-weight:700;border:1px solid var(--border-color);box-shadow:var(--shadow-sm);">
          <i class="fas fa-check-circle"></i> Verified
        </div>
        <?php endif; ?>
      </div>

      <div style="padding:1.5rem 1.25rem 1.25rem;">
        <h3 style="font-size:1.05rem;font-weight:700;color:var(--text-primary);margin-bottom:0.35rem;"><?= htmlspecialchars($st['store_name']) ?></h3>
        <div style="display:flex;align-items:center;gap:0.75rem;font-size:0.8125rem;color:var(--text-muted);margin-bottom:0.75rem;" class="tabular-nums">
          <span style="color:var(--text-primary);font-weight:600;"><i class="fas fa-star"></i> <?= number_format($st['rating'],1) ?></span>
          <span>&bull;</span>
          <span><?= $st['product_count'] ?> costumes</span>
          <span>&bull;</span>
          <span><?= $st['total_orders'] ?> sales</span>
        </div>
        <p style="font-size:0.875rem;color:var(--text-secondary);display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;line-height:1.5;margin-bottom:1rem;">
          <?= htmlspecialchars($st['description'] ?? 'Quality cosplay costumes and accessories.') ?>
        </p>
        <div style="padding-top:0.75rem;border-top:1px solid var(--border-subtle);display:flex;align-items:center;justify-content:space-between;">
          <span style="font-size:0.8125rem;color:var(--accent-primary);font-weight:600;">Visit Workshop</span>
          <i class="fas fa-arrow-right" style="font-size:0.75rem;color:var(--accent-primary);"></i>
        </div>
      </div>
    </div>
  </a>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- CTA: Open a store -->
<div style="margin-top:3.5rem;text-align:center;padding:3rem 2rem;background:#ffffff;border:1px solid var(--border-color);border-radius:var(--radius-card);box-shadow:var(--shadow-card);">
  <div style="display:inline-flex;align-items:center;justify-content:center;width:48px;height:48px;border-radius:var(--radius-sm);background:var(--accent-primary-subtle);color:var(--accent-primary);font-size:1.35rem;margin-bottom:1rem;">
    <i class="fas fa-store"></i>
  </div>
  <h2 style="font-size:1.35rem;font-weight:800;color:var(--text-primary);margin-bottom:0.5rem;">Are You a Cosplay Maker or Tailor?</h2>
  <p style="color:var(--text-secondary);max-width:480px;margin:0 auto 1.5rem;font-size:0.9375rem;line-height:1.6;">
    Launch your own storefront on Costplay Wonderland. List original outfits for sale or daily rental, manage orders, and connect with cosplayers nationwide.
  </p>
  <a href="<?= $store_cta_href ?>" class="btn btn-primary btn-lg">
    <i class="fas fa-plus-circle"></i> <?= htmlspecialchars($store_cta_label) ?>
  </a>
</div>
<?php if ($total_pages > 1): ?><nav class="pagination" aria-label="Store pages" style="justify-content:center;margin:1.5rem auto;">
  <?php for ($i=1; $i<=$total_pages; $i++): $query = $_GET; $query['page']=$i; ?><a class="page-btn <?= $i===$page?'active':'' ?>" href="<?= url('/stores.php?' . http_build_query($query)) ?>"><?= $i ?></a><?php endfor; ?>
</nav><?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
