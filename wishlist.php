<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
startSession();
requireLogin();

$user_id    = $_SESSION['user_id'];
$page_title = 'My Wishlist';
$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = 10;
$offset = ($page - 1) * $per_page;
$wishlist_total = (int)(db_query_one($conn, "SELECT COUNT(*) AS total FROM wishlists w JOIN products p ON p.product_id=w.product_id JOIN stores s ON s.store_id=p.store_id WHERE w.user_id=? AND p.is_active=1 AND s.is_active=1", 'i', [$user_id])['total'] ?? 0);
$total_pages = max(1, (int)ceil($wishlist_total / $per_page));

$items = db_query($conn,
    "SELECT p.*, s.store_name, m.title AS franchise,
            COALESCE((SELECT AVG(r.rating) FROM reviews r WHERE r.product_id=p.product_id),0) AS avg_rating,
            w.wishlist_id
     FROM wishlists w
     JOIN products p ON p.product_id=w.product_id
     JOIN stores s ON s.store_id=p.store_id
     LEFT JOIN media_titles m ON m.media_id=p.media_id
     WHERE w.user_id=? AND p.is_active=1 AND s.is_active=1
     ORDER BY w.added_at DESC LIMIT ? OFFSET ?", 'iii', [$user_id, $per_page, $offset]);

require_once __DIR__ . '/includes/header.php';
?>

<h1 class="page-title"><i class="fas fa-heart" style="color:var(--text-primary);"></i> My Wishlist</h1>
<p class="page-subtitle"><?= count($items) ?> saved costume<?= count($items)!==1?'s':'' ?></p>

<?php if (!$items): ?>
<div class="empty-state card">
  <span class="empty-icon"><i class="fas fa-heart" style="color:var(--text-primary);"></i></span>
  <h3>Your Wishlist is Empty</h3>
  <p>Save your favorite costumes to come back to them later!</p>
  <a href="<?= url('/shop.php') ?>" class="btn btn-primary" style="margin-top:1rem;">Browse Costumes</a>
</div>
<?php else: ?>
<div class="products-grid">
  <?php foreach ($items as $p): ?>
  <?php include __DIR__ . '/includes/product_card.php'; ?>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($total_pages > 1): ?><nav class="pagination" aria-label="Wishlist pages" style="justify-content:center;margin:1.5rem auto;">
  <?php for ($i=1; $i<=$total_pages; $i++): ?><a class="page-btn <?= $i===$page?'active':'' ?>" href="<?= url('/wishlist.php?page='.$i) ?>"><?= $i ?></a><?php endfor; ?>
</nav><?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
