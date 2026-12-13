<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
startSession();

$slug = trim($_GET['slug'] ?? '');
if (!$slug) { header('Location: ' . url('/stores.php')); exit; }

$viewer = getCurrentUser();

$store = db_query_one($conn,
    "SELECT s.*, u.username, u.email
     FROM stores s JOIN user_accounts u ON u.user_id=s.user_id
     WHERE s.store_slug=?", 's', [$slug]);
if (!$store) { header('Location: ' . url('/stores.php?unavailable=1')); exit; }
$is_store_owner = $viewer && (int)$viewer['user_id'] === (int)$store['user_id'];
$is_admin_viewer = $viewer && in_array($viewer['role'], ['admin', 'super_admin'], true);
$can_preview = $is_store_owner || $is_admin_viewer;
if ($is_store_owner && !(int)$store['is_active'] && trim($store['suspension_reason'] ?? '') !== '') {
    header('Location: ' . url('/seller/store-suspended.php'));
    exit;
}
if (!(int)$store['is_active'] && !$can_preview) {
    header('Location: ' . url('/stores.php?unavailable=1'));
    exit;
}

$page_title = $store['store_name'];

// Products
$type     = $_GET['type']     ?? '';
$category = $_GET['category'] ?? '';
$sort     = $_GET['sort']     ?? 'newest';
$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = 10;
$offset = ($page - 1) * $per_page;

$where  = ["p.store_id=? AND p.is_active=1"];
$params = [$store['store_id']]; $types = 'i';

if ($type === 'rent') { $where[] = "p.listing_type IN ('rent','both')"; }
elseif ($type === 'sale') { $where[] = "p.listing_type IN ('sale','both')"; }

$order_sql = match($sort) {
    'price_asc'  => 'p.sale_price ASC',
    'price_desc' => 'p.sale_price DESC',
    'popular'    => 'p.view_count DESC',
    default      => 'p.created_at DESC',
};

$product_total = (int)(db_query_one($conn, "SELECT COUNT(*) AS total FROM products p WHERE " . implode(' AND ', $where), $types, $params)['total'] ?? 0);
$total_pages = max(1, (int)ceil($product_total / $per_page));
$products = db_query($conn,
    "SELECT p.*, s.store_name, m.title AS franchise,
            COALESCE((SELECT AVG(r.rating) FROM reviews r WHERE r.product_id=p.product_id),0) AS avg_rating
     FROM products p
     JOIN stores s ON s.store_id=p.store_id
     LEFT JOIN media_titles m ON m.media_id=p.media_id
     WHERE ".implode(' AND ',$where)."
     ORDER BY $order_sql LIMIT ? OFFSET ?",
    $types . 'ii', array_merge($params, [$per_page,$offset]));

$stats = db_query_one($conn,
    "SELECT COUNT(*) AS total,
            SUM(CASE WHEN listing_type IN ('sale','both') THEN 1 ELSE 0 END) AS for_sale,
            SUM(CASE WHEN listing_type IN ('rent','both') THEN 1 ELSE 0 END) AS for_rent
     FROM products WHERE store_id=? AND is_active=1", 'i', [$store['store_id']]);

require_once __DIR__ . '/includes/header.php';
?>

<?php if (!(int)$store['is_active']): ?><div class="alert alert-info"><i class="fas fa-eye"></i> Preview only — <?= empty($store['is_verified']) ? 'this store is hidden from customers until an admin approves it.' : 'this store is currently disabled and hidden from customers.' ?></div><?php endif; ?>

<!-- Store Header Card -->
<div class="card" style="margin-bottom:2rem;padding:0;overflow:hidden;">
  <div style="height:160px;position:relative;background:var(--bg-mid);border-bottom:1px solid var(--border-color);">
    <?php if ($store['banner_url']): ?>
    <img src="<?= htmlspecialchars($store['banner_url']) ?>" style="width:100%;height:100%;object-fit:cover;" alt="Store Banner">
    <div style="position:absolute;inset:0;background:linear-gradient(to top,rgba(0,0,0,0.3) 0%,transparent 60%);"></div>
    <?php endif; ?>
  </div>

  <div style="padding:1.5rem;display:flex;align-items:flex-start;justify-content:space-between;gap:1.5rem;flex-wrap:wrap;">
    <div style="display:flex;align-items:flex-start;gap:1.25rem;margin-top:-3rem;position:relative;z-index:2;">
      <div style="width:76px;height:76px;border-radius:var(--radius-md);background:#09090b;border:4px solid #ffffff;display:flex;align-items:center;justify-content:center;font-size:1.9rem;font-weight:800;color:#ffffff;box-shadow:var(--shadow-sm);flex-shrink:0;">
        <?php if (!empty($store['logo_url'])): ?><img src="<?= htmlspecialchars($store['logo_url']) ?>" alt="<?= htmlspecialchars($store['store_name']) ?> logo" style="width:100%;height:100%;object-fit:cover;border-radius:inherit;"><?php else: ?><?= strtoupper(substr($store['store_name'],0,1)) ?><?php endif; ?>
      </div>
      <div style="padding-top:1.75rem;">
        <div style="display:flex;align-items:center;gap:0.6rem;flex-wrap:wrap;">
          <h1 style="font-size:1.5rem;font-weight:800;color:var(--text-primary);letter-spacing:-0.02em;margin:0;"><?= htmlspecialchars($store['store_name']) ?></h1>
          <?php if ($store['is_verified']): ?>
          <span class="badge" style="background:#f4f4f5;color:#09090b;border:1px solid #d4d4d8;font-weight:700;"><i class="fas fa-check-circle"></i> Verified</span>
          <?php endif; ?>
        </div>
        <div style="display:flex;align-items:center;gap:1rem;font-size:0.88rem;color:var(--text-secondary);flex-wrap:wrap;margin-top:0.4rem;">
          <span style="color:var(--text-primary);font-weight:700;"><i class="fas fa-star"></i> <?= number_format($store['rating'],1) ?></span>
          <span>·</span>
          <span class="tabular-nums"><?= $stats['total'] ?> products</span>
          <span>·</span>
          <span class="tabular-nums"><i class="fas fa-shopping-bag"></i> <?= $stats['for_sale'] ?> for sale</span>
          <span>·</span>
          <span class="tabular-nums"><i class="fas fa-calendar-alt"></i> <?= $stats['for_rent'] ?> for rent</span>
        </div>
      </div>
    </div>
  </div>
</div>

<?php if (!$is_store_owner && !$is_admin_viewer): ?>
<div style="display:flex;justify-content:flex-end;gap:.5rem;flex-wrap:wrap;margin:-1rem 0 1.25rem;">
  <a class="btn btn-outline btn-sm" href="<?= url('/report.php?type=store&id=' . (int)$store['store_id']) ?>"><i class="fas fa-flag"></i> Report store</a>
  <a class="btn btn-outline btn-sm" href="<?= url('/report.php?type=account&id=' . (int)$store['user_id']) ?>"><i class="fas fa-user-flag"></i> Report owner</a>
</div>
<?php endif; ?>

<div style="max-width:1200px;margin:0 auto;">

  <!-- Store Description -->
  <?php if ($store['description']): ?>
  <div class="card" style="margin-bottom:2rem;">
    <p style="color:var(--text-secondary);font-size:0.95rem;line-height:1.75;"><?= htmlspecialchars($store['description']) ?></p>
    <?php if ($store['contact_phone']): ?>
    <div style="margin-top:0.75rem;font-size:0.85rem;color:var(--text-muted);">
      <i class="fas fa-phone-alt"></i> <?= htmlspecialchars($store['contact_phone']) ?>
    </div>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <!-- Filters Toolbar -->
  <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:1rem;margin-bottom:1.5rem;">
    <div class="filter-tags">
      <a href="<?= url('/store.php?slug=' . urlencode($slug)) ?>" class="filter-tag <?= !$type?'active':'' ?>">All</a>
      <a href="<?= url('/store.php?slug=' . urlencode($slug) . '&type=sale') ?>" class="filter-tag <?= $type==='sale'?'active':'' ?>"><i class="fas fa-shopping-bag"></i> For Sale</a>
      <a href="<?= url('/store.php?slug=' . urlencode($slug) . '&type=rent') ?>" class="filter-tag <?= $type==='rent'?'active':'' ?>"><i class="fas fa-calendar-alt"></i> For Rent</a>
    </div>
    <select class="form-control" style="width:auto;" onchange="window.location.href='<?= url('/store.php?slug=' . urlencode($slug) . '&type=' . urlencode($type) . '&sort=') ?>'+encodeURIComponent(this.value)">
      <option value="newest"     <?= $sort==='newest'    ?'selected':'' ?>>Newest</option>
      <option value="popular"    <?= $sort==='popular'   ?'selected':'' ?>>Most Popular</option>
      <option value="price_asc"  <?= $sort==='price_asc' ?'selected':'' ?>>Price: Low → High</option>
      <option value="price_desc" <?= $sort==='price_desc'?'selected':'' ?>>Price: High → Low</option>
    </select>
  </div>

  <!-- Products -->
  <?php if ($products): ?>
  <div class="products-grid">
    <?php foreach ($products as $p): ?>
    <?php include __DIR__ . '/includes/product_card.php'; ?>
    <?php endforeach; ?>
  </div>
  <?php if ($total_pages > 1): ?><nav class="pagination" aria-label="Product pages" style="justify-content:center;margin:1.5rem auto;">
    <?php for ($i=1; $i<=$total_pages; $i++): $query = $_GET; $query['page']=$i; ?><a class="page-btn <?= $i===$page?'active':'' ?>" href="<?= url('/store.php?' . http_build_query($query)) ?>"><?= $i ?></a><?php endfor; ?>
  </nav><?php endif; ?>
  <?php else: ?>
  <div class="empty-state card">
    <span class="empty-icon"><i class="fas fa-masks-theater"></i></span>
    <h3>No Products Found</h3>
    <p>This store hasn't listed any costumes yet.</p>
  </div>
  <?php endif; ?>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
