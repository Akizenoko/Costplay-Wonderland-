<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
startSession();
requireRole(['seller']);

$user_id  = $_SESSION['user_id'];
$store_id = $_SESSION['store_id'];
$page_title = 'Seller Dashboard';

// Stats
$stats = db_query_one($conn,
    "SELECT
       (SELECT COUNT(*) FROM products WHERE store_id=? AND is_active=1) AS total_products,
       (SELECT COUNT(*) FROM orders WHERE store_id=? AND order_status NOT IN ('cancelled')) AS total_orders,
       (SELECT COUNT(*) FROM rentals WHERE store_id=? AND rental_status NOT IN ('cancelled')) AS total_rentals,
       (SELECT COALESCE(SUM(total_amount),0) FROM orders WHERE store_id=? AND payment_status='paid') AS total_revenue,
       (SELECT COUNT(*) FROM orders WHERE store_id=? AND order_status='pending') AS pending_orders,
       (SELECT COUNT(*) FROM rentals WHERE store_id=? AND rental_status='active') AS active_rentals",
    'iiiiii', [$store_id,$store_id,$store_id,$store_id,$store_id,$store_id]);

$store = db_query_one($conn, "SELECT * FROM stores WHERE store_id=?", 'i', [$store_id]);

// Recent orders
$recent_orders = db_query($conn,
    "SELECT o.*, u.username, COUNT(oi.order_item_id) AS item_count
     FROM orders o JOIN user_accounts u ON u.user_id=o.user_id
     LEFT JOIN order_items oi ON oi.order_id=o.order_id
     WHERE o.store_id=?
     GROUP BY o.order_id ORDER BY o.created_at DESC LIMIT 5", 'i', [$store_id]);

// Recent rentals
$recent_rentals = db_query($conn,
    "SELECT r.*, u.username, MAX(ri.rental_end_date) AS due_date
     FROM rentals r JOIN user_accounts u ON u.user_id=r.user_id
     LEFT JOIN rental_items ri ON ri.rental_id=r.rental_id
     WHERE r.store_id=?
     GROUP BY r.rental_id ORDER BY r.created_at DESC LIMIT 5", 'i', [$store_id]);

// Top products
$top_products = db_query($conn,
    "SELECT p.product_name, p.view_count, p.main_image,
            COUNT(oi.order_item_id) AS sold_count,
            COALESCE(SUM(oi.unit_price*oi.quantity),0) AS revenue
     FROM products p
     LEFT JOIN order_items oi ON oi.product_id=p.product_id
     LEFT JOIN orders o ON o.order_id=oi.order_id AND o.payment_status='paid'
     WHERE p.store_id=?
     GROUP BY p.product_id ORDER BY sold_count DESC LIMIT 5", 'i', [$store_id]);

require_once __DIR__ . '/../includes/header.php';
?>

<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:2rem;flex-wrap:wrap;gap:1rem;">
  <div>
    <h1 class="page-title"><i class="fas fa-chart-line"></i> Seller Dashboard</h1>
    <p class="page-subtitle">Welcome back, <span style="color:var(--text-primary);font-weight:700;"><?= htmlspecialchars($_SESSION['username']) ?></span>! Here's your store overview.</p>
  </div>
  <div style="display:flex;gap:0.75rem;">
    <a href="<?= url('/seller/products.php?action=new') ?>" class="btn btn-primary"><i class="fas fa-plus"></i> Add Product</a>
    <a href="<?= url('/store.php?slug=' . urlencode($store['store_slug'] ?? '')) ?>" class="btn btn-outline" target="_blank"><i class="fas fa-eye"></i> <?= !empty($store['is_active']) ? 'View Store' : 'Preview Store' ?></a>
  </div>
</div>

<!-- Stats -->
<div class="grid grid-3" style="margin-bottom:2rem;">
  <?php
  $stat_cards = [
    ['<i class="fas fa-box"></i>','Total Products',  $stats['total_products'],  'neutral', null],
    ['<i class="fas fa-shopping-cart"></i>','Total Orders',    $stats['total_orders'],    'cyan',   null],
    ['<i class="fas fa-calendar-alt"></i>','Total Rentals',   $stats['total_rentals'],   'neutral',   null],
    ['<i class="fas fa-coins"></i>','Total Revenue',   '₱'.number_format($stats['total_revenue'],2), 'gold', null],
    ['<i class="fas fa-clock"></i>','Pending Orders',  $stats['pending_orders'],  'gold',   url('/seller/orders.php?status=pending')],
    ['<i class="fas fa-play-circle"></i>','Active Rentals',  $stats['active_rentals'],  'green',  url('/seller/rentals.php?status=active')],
  ];
  foreach ($stat_cards as [$icon,$label,$val,$color,$link]):
  ?>
  <?php if ($link): ?>
  <a href="<?= $link ?>" style="text-decoration:none;">
  <?php endif; ?>
  <div class="stat-card">
    <div class="stat-icon <?= $color ?>"><?= $icon ?></div>
    <div>
      <div class="stat-value" style="font-size:1.5rem;"><?= $val ?></div>
      <div class="stat-label"><?= $label ?></div>
    </div>
  </div>
  <?php if ($link): ?></a><?php endif; ?>
  <?php endforeach; ?>
</div>

<div class="grid grid-2" style="gap:2rem;align-items:start;">

  <!-- Recent Orders -->
  <div class="card">
    <div class="section-header" style="margin-bottom:1rem;">
      <h3 class="section-title" style="font-size:1rem;"><i class="fas fa-box"></i> Recent Orders</h3>
      <a href="<?= url('/seller/orders.php') ?>" class="btn btn-outline btn-sm" style="font-size:0.75rem;">View All</a>
    </div>
    <?php if ($recent_orders): ?>
    <div style="display:flex;flex-direction:column;gap:0.75rem;">
      <?php foreach ($recent_orders as $o): ?>
      <div style="display:flex;align-items:center;justify-content:space-between;padding:0.75rem;background:var(--bg-mid);border:1px solid var(--border-color);border-radius:var(--radius-sm);gap:0.75rem;">
        <div>
          <div class="font-mono" style="font-weight:700;font-size:0.88rem;color:var(--text-primary);">#<?= $o['order_id'] ?></div>
          <div style="font-size:0.78rem;color:var(--text-secondary);margin-top:0.15rem;"><i class="fas fa-user"></i> <?= htmlspecialchars($o['username']) ?> · <?= $o['item_count'] ?> items</div>
          <div style="font-size:0.75rem;color:var(--text-muted);" class="tabular-nums"><?= date('M d, Y',strtotime($o['created_at'])) ?></div>
        </div>
        <div style="text-align:right;">
          <div style="font-weight:700;color:var(--text-primary);font-size:0.92rem;" class="tabular-nums">₱<?= number_format($o['total_amount'],2) ?></div>
          <span class="status <?= match($o['order_status']){'pending'=>'status-pending','confirmed','processing'=>'status-confirmed','shipped'=>'status-shipped','delivered'=>'status-delivered',default=>'status-cancelled'} ?>" style="font-size:0.68rem;"><?= ucfirst($o['order_status']) ?></span>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php else: ?>
    <div class="empty-state" style="padding:1.5rem;"><span style="font-size:2rem;"><i class="fas fa-box-open"></i></span><p>No orders yet</p></div>
    <?php endif; ?>
  </div>

  <!-- Recent Rentals -->
  <div class="card">
    <div class="section-header" style="margin-bottom:1rem;">
      <h3 class="section-title" style="font-size:1rem;"><i class="fas fa-calendar-alt"></i> Active Rentals</h3>
      <a href="<?= url('/seller/rentals.php') ?>" class="btn btn-outline btn-sm" style="font-size:0.75rem;">View All</a>
    </div>
    <?php if ($recent_rentals): ?>
    <div style="display:flex;flex-direction:column;gap:0.75rem;">
      <?php foreach ($recent_rentals as $r):
        $due      = strtotime($r['due_date']);
        $overdue  = $r['rental_status']==='active' && $due < strtotime('today');
      ?>
      <div style="display:flex;align-items:center;justify-content:space-between;padding:0.75rem;background:var(--bg-mid);border:1px solid <?= $overdue?'var(--border-dark)':'var(--border-color)' ?>;border-radius:var(--radius-sm);gap:0.75rem;">
        <div>
          <div class="font-mono" style="font-weight:700;font-size:0.88rem;color:var(--text-primary);">#<?= $r['rental_id'] ?><?= $overdue?' <i class="fas fa-exclamation-triangle" style="color:var(--text-primary);"></i>':'' ?></div>
          <div style="font-size:0.78rem;color:var(--text-secondary);margin-top:0.15rem;"><i class="fas fa-user"></i> <?= htmlspecialchars($r['username']) ?></div>
          <div style="font-size:0.75rem;color:<?= $overdue?'var(--text-primary);font-weight:700;':'var(--text-muted);' ?>" class="tabular-nums">
            Due: <?= $r['due_date'] ? date('M d, Y',strtotime($r['due_date'])) : '—' ?>
          </div>
        </div>
        <div style="text-align:right;">
          <div style="font-weight:700;color:var(--text-primary);font-size:0.92rem;" class="tabular-nums">₱<?= number_format($r['total_amount'],2) ?></div>
          <span class="status <?= match($r['rental_status']){'pending'=>'status-pending','confirmed'=>'status-confirmed','active'=>'status-active','returned'=>'status-returned',default=>'status-cancelled'} ?>" style="font-size:0.68rem;"><?= ucfirst($r['rental_status']) ?></span>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php else: ?>
    <div class="empty-state" style="padding:1.5rem;"><span style="font-size:2rem;"><i class="fas fa-calendar-times"></i></span><p>No rentals yet</p></div>
    <?php endif; ?>
  </div>

</div>

<!-- Top Products -->
<?php if ($top_products): ?>
<div class="card" style="margin-top:2rem;">
  <div class="section-header" style="margin-bottom:1rem;">
    <h3 class="section-title" style="font-size:1rem;"><i class="fas fa-star"></i> Top Selling Products</h3>
    <a href="<?= url('/seller/products.php') ?>" class="btn btn-outline btn-sm" style="font-size:0.75rem;">Manage All</a>
  </div>
  <div class="table-wrapper">
    <table>
      <thead><tr>
        <th>Product</th><th>Views</th><th>Sold</th><th>Revenue</th>
      </tr></thead>
      <tbody>
        <?php foreach ($top_products as $tp): ?>
        <tr>
          <td>
            <div style="display:flex;align-items:center;gap:0.6rem;">
              <div style="width:38px;height:46px;border-radius:6px;overflow:hidden;background:var(--bg-mid);border:1px solid var(--border-color);flex-shrink:0;">
                <img src="<?= htmlspecialchars($tp['main_image']??'https://picsum.photos/38/46') ?>" style="width:100%;height:100%;object-fit:cover;">
              </div>
              <span style="font-size:0.88rem;font-weight:600;"><?= htmlspecialchars($tp['product_name']) ?></span>
            </div>
          </td>
          <td style="color:var(--text-secondary);" class="tabular-nums"><?= number_format($tp['view_count']) ?></td>
          <td style="color:var(--text-primary);font-weight:600;" class="tabular-nums"><?= $tp['sold_count'] ?></td>
          <td style="color:var(--text-primary);font-weight:700;" class="tabular-nums">₱<?= number_format($tp['revenue'],2) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
