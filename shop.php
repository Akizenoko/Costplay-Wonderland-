<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
startSession();
$page_title = 'Shop';
$user = getCurrentUser();
$shopping_preferences = null;
$preferred_media_ids = [];
if ($user && ($user['role'] ?? '') === 'customer') {
    $shopping_preferences = db_query_one($conn, "SELECT listing_preference FROM user_shopping_preferences WHERE user_id=?", 'i', [(int)$user['user_id']]);
    if ($shopping_preferences) {
        $preferred_media_ids = array_map('intval', array_column(db_query($conn, "SELECT media_id FROM user_media_preferences WHERE user_id=?", 'i', [(int)$user['user_id']]), 'media_id'));
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_shopping_preferences') {
        requireCsrf();
        $show_all_preferences = !empty($_POST['show_all_preferences']);
        $listing_preference = $show_all_preferences ? 'any' : ($_POST['listing_preference'] ?? 'any');
        if (!in_array($listing_preference, ['any','purchase','rental','both'], true)) $listing_preference = 'any';
        $valid_media_ids = array_map('intval', array_column(db_query($conn, "SELECT media_id FROM media_titles"), 'media_id'));
        $selected_media_ids = $show_all_preferences ? [] : array_values(array_unique(array_filter(array_map('intval', $_POST['media_ids'] ?? []), fn($id) => in_array($id, $valid_media_ids, true))));
        $conn->begin_transaction();
        try {
            db_execute($conn, "INSERT INTO user_shopping_preferences (user_id, listing_preference) VALUES (?, ?) ON DUPLICATE KEY UPDATE listing_preference=VALUES(listing_preference), updated_at=CURRENT_TIMESTAMP", 'is', [(int)$user['user_id'], $listing_preference]);
            db_execute($conn, "DELETE FROM user_media_preferences WHERE user_id=?", 'i', [(int)$user['user_id']]);
            foreach ($selected_media_ids as $media_id) db_execute($conn, "INSERT INTO user_media_preferences (user_id, media_id) VALUES (?, ?)", 'ii', [(int)$user['user_id'], $media_id]);
            $conn->commit();
            header('Location: ' . url('/shop.php?preferences=saved'));
            exit;
        } catch (Throwable $e) {
            $conn->rollback();
            $preference_error = 'We could not save your preferences. Please try again.';
        }
    }
}
$all_media_preferences = db_query($conn, "SELECT m.media_id, m.title, mt.name AS media_type FROM media_titles m JOIN media_types mt ON mt.media_type_id=m.media_type_id ORDER BY m.title");

// Filters
$q        = trim($_GET['q']        ?? '');
$category = trim($_GET['category'] ?? '');
$type     = trim($_GET['type']     ?? '');
$media    = trim($_GET['media']    ?? '');
$sort     = trim($_GET['sort']     ?? 'newest');
$min_p    = (float)($_GET['min_price'] ?? 0);
$max_p    = (float)($_GET['max_price'] ?? 99999);
$page_num = max(1,(int)($_GET['page'] ?? 1));
$per_page = 10;
$offset   = ($page_num - 1) * $per_page;

// Build WHERE
$where  = ["p.is_active = 1", "s.is_active = 1"];
$params = [];
$types  = '';
if ($shopping_preferences) {
    if ($shopping_preferences['listing_preference'] === 'purchase') $where[] = "p.listing_type IN ('sale','both')";
    elseif ($shopping_preferences['listing_preference'] === 'rental') $where[] = "p.listing_type IN ('rent','both')";
    elseif ($shopping_preferences['listing_preference'] === 'both') $where[] = "p.listing_type = 'both'";
    if ($preferred_media_ids) {
        $where[] = 'p.media_id IN (' . implode(',', array_fill(0, count($preferred_media_ids), '?')) . ')';
        foreach ($preferred_media_ids as $preferred_media_id) { $params[] = $preferred_media_id; $types .= 'i'; }
    }
}

if ($q) {
    $where[] = "(p.product_name LIKE ? OR p.character_name LIKE ? OR m.title LIKE ?)";
    $like = "%$q%";
    $params = array_merge($params, [$like, $like, $like]);
    $types .= 'sss';
}
if ($category) {
    $where[] = "c.slug = ?";
    $params[] = $category; $types .= 's';
}
if ($type === 'rent') {
    $where[] = "p.listing_type IN ('rent','both')";
} elseif ($type === 'sale') {
    $where[] = "p.listing_type IN ('sale','both')";
}
if ($media) {
    $where[] = "m.media_id = ?";
    $params[] = (int)$media; $types .= 'i';
}
if ($min_p > 0) {
    $where[] = "(p.sale_price >= ? OR p.rental_price_per_day >= ?)";
    $params[] = $min_p; $params[] = $min_p; $types .= 'dd';
}
if ($max_p < 99999) {
    $where[] = "(p.sale_price <= ? OR p.rental_price_per_day <= ?)";
    $params[] = $max_p; $params[] = $max_p; $types .= 'dd';
}
if (!empty($_GET['featured'])) {
    $where[] = "p.is_featured = 1";
}

$where_sql = implode(' AND ', $where);

$order_sql = match($sort) {
    'price_asc'  => 'COALESCE(p.sale_price, p.rental_price_per_day) ASC',
    'price_desc' => 'COALESCE(p.sale_price, p.rental_price_per_day) DESC',
    'popular'    => 'p.view_count DESC',
    'rating'     => 'avg_rating DESC',
    default      => 'p.created_at DESC',
};

// Count
$count_sql = "SELECT COUNT(*) as total
              FROM products p
              JOIN stores s ON s.store_id = p.store_id
              LEFT JOIN media_titles m ON m.media_id = p.media_id
              LEFT JOIN categories c ON c.category_id = p.category_id
              WHERE $where_sql";
$count_stmt = $conn->prepare($count_sql);
if ($types) $count_stmt->bind_param($types, ...$params);
$count_stmt->execute();
$total_products = $count_stmt->get_result()->fetch_assoc()['total'];
$count_stmt->close();
$total_pages = ceil($total_products / $per_page);

// Products
$sql = "SELECT p.*, s.store_name, m.title AS franchise, c.name AS category_name,
               COALESCE((SELECT AVG(r.rating) FROM reviews r WHERE r.product_id=p.product_id),0) AS avg_rating
        FROM products p
        JOIN stores s ON s.store_id = p.store_id
        LEFT JOIN media_titles m ON m.media_id = p.media_id
        LEFT JOIN categories c ON c.category_id = p.category_id
        WHERE $where_sql
        ORDER BY $order_sql
        LIMIT ? OFFSET ?";
$stmt = $conn->prepare($sql);
$all_params = array_merge($params, [$per_page, $offset]);
$all_types  = $types . 'ii';
$stmt->bind_param($all_types, ...$all_params);
$stmt->execute();
$products = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Sidebar filters data
$categories_all = db_query($conn, "SELECT * FROM categories ORDER BY name");
$media_all      = db_query($conn, "SELECT * FROM media_titles ORDER BY title LIMIT 30");
$selected_media_title = '';
if ($media !== '') {
    foreach ($media_all as $media_item) {
        if ((int)$media_item['media_id'] === (int)$media) {
            $selected_media_title = $media_item['title'];
            break;
        }
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<div style="display:grid;grid-template-columns:240px 1fr;gap:2rem;align-items:start;">

<!-- â•â•â• FILTERS SIDEBAR â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â• -->
<aside>
  <form method="GET" action="<?= url('/shop.php') ?>" id="filter-form">
    <?php if ($q): ?><input type="hidden" name="q" value="<?= htmlspecialchars($q) ?>"><?php endif; ?>

    <div class="card" style="position:sticky;top:calc(var(--header-h) + 1rem);">
      <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:1.2rem;">
        <h3 style="font-size:0.95rem;font-weight:700;color:var(--text-primary);"><i class="fas fa-filter" style="color:var(--accent-primary);"></i> Filters</h3>
        <a href="<?= url('/shop.php') ?>" class="btn btn-outline btn-sm" style="font-size:0.75rem;">Reset</a>
      </div>

      <!-- Type -->
      <div style="margin-bottom:1.5rem;">
        <div class="form-label">Listing Type</div>
        <div style="display:flex;flex-direction:column;gap:0.4rem;">
          <?php foreach ([''=>'All','sale'=>'For Sale','rent'=>'For Rent','both'=>'Buy & Rent'] as $val=>$lbl): ?>
          <label style="display:flex;align-items:center;gap:0.5rem;cursor:pointer;font-size:0.88rem;color:var(--text-secondary);padding:0.4rem 0.6rem;border-radius:var(--radius-xs);transition:var(--transition);" onmouseover="this.style.background='var(--bg-mid)'" onmouseout="this.style.background=''">
            <input type="radio" name="type" value="<?= $val ?>" <?= ($type===$val)?'checked':'' ?> onchange="document.getElementById('filter-form').submit()" style="accent-color:var(--accent-primary);">
            <?= $lbl ?>
          </label>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- Category -->
      <div style="margin-bottom:1.5rem;">
        <div class="form-label">Category</div>
        <select name="category" class="form-control" onchange="this.form.submit()">
          <option value="">All Categories</option>
          <?php foreach ($categories_all as $cat): ?>
          <option value="<?= htmlspecialchars($cat['slug']) ?>" <?= ($category===$cat['slug'])?'selected':'' ?>>
            <?= htmlspecialchars($cat['name']) ?>
          </option>
          <?php endforeach; ?>
        </select>
      </div>

      <!-- Franchise -->
      <div style="margin-bottom:1.5rem;">
        <div class="form-label">Franchise / Series</div>
        <select name="media" class="form-control" onchange="this.form.submit()">
          <option value="">All Franchises</option>
          <?php foreach ($media_all as $med): ?>
          <option value="<?= $med['media_id'] ?>" <?= ((int)$media===$med['media_id'])?'selected':'' ?>>
            <?= htmlspecialchars($med['title']) ?>
          </option>
          <?php endforeach; ?>
        </select>
      </div>

      <!-- Price -->
      <div style="margin-bottom:1.5rem;">
        <div class="form-label">Price Range (â‚±)</div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:0.5rem;">
          <input type="number" name="min_price" class="form-control" placeholder="Min" value="<?= $min_p ?: '' ?>" min="0">
          <input type="number" name="max_price" class="form-control" placeholder="Max" value="<?= ($max_p < 99999) ? $max_p : '' ?>" min="0">
        </div>
      </div>

      <button type="submit" class="btn btn-primary btn-block"><i class="fas fa-filter"></i> Apply Filters</button>
    </div>
  </form>
</aside>

<!-- â•â•â• MAIN PRODUCTS AREA â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â• -->
<div>
  <!-- Toolbar -->
  <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:1rem;margin-bottom:1.5rem;">
    <div>
      <h1 class="page-title" style="font-size:1.5rem;margin-bottom:0.15rem;">
        <?= $q ? "Search Results for \"".htmlspecialchars($q)."\"" : ($category ? ucwords(str_replace('-',' ',$category)) . " Costumes" : ($selected_media_title ? htmlspecialchars($selected_media_title) . " Costumes" : 'All Costumes &amp; Accessories')) ?>
      </h1>
      <p style="color:var(--text-muted);font-size:0.875rem;" class="tabular-nums"><?= number_format($total_products) ?> costumes found</p>
    </div>
    <div style="display:flex;align-items:center;gap:0.75rem;">
      <?php if ($user && ($user['role'] ?? '') === 'customer' && $shopping_preferences): ?><button type="button" class="btn btn-outline btn-sm" onclick="openModal('shopping-preferences-modal')"><i class="fas fa-sliders"></i> My picks</button><?php endif; ?>
      <label style="font-size:0.875rem;color:var(--text-secondary);font-weight:500;">Sort:</label>
      <select class="form-control" style="width:auto;padding:0.4rem 0.75rem;font-size:0.875rem;" onchange="const params=new URLSearchParams(window.location.search);params.set('sort',this.value);params.set('page','1');window.location.href='<?= url('/shop.php') ?>?'+params.toString()">
        <?php foreach(['newest'=>'Newest Added','popular'=>'Most Popular','rating'=>'Highest Rated','price_asc'=>'Price: Low to High','price_desc'=>'Price: High to Low'] as $val=>$lbl): ?>
        <option value="<?= $val ?>" <?= ($sort===$val)?'selected':'' ?>><?= $lbl ?></option>
        <?php endforeach; ?>
      </select>
    </div>
  </div>

  <!-- Active filter tags -->
  <?php $active = array_filter(['q'=>$q,'category'=>$category,'type'=>$type,'media'=>$selected_media_title ?: $media]); ?>
  <?php if ($active): ?>
  <div class="filter-tags" style="margin-bottom:1.5rem;">
    <?php foreach ($active as $k=>$v): ?>
    <a href="<?= url('/shop.php?' . http_build_query(array_diff_key($_GET,[$k=>1]))) ?>" class="filter-tag active">
      <?= htmlspecialchars($v) ?> <i class="fas fa-times" style="font-size:0.75rem;margin-left:0.2rem;"></i>
    </a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <!-- Products Grid -->
  <?php if ($products): ?>
  <div class="products-grid">
    <?php foreach ($products as $p): ?>
    <?php include __DIR__ . '/includes/product_card.php'; ?>
    <?php endforeach; ?>
  </div>

  <!-- Pagination -->
  <?php if ($total_pages > 1): ?>
  <div class="pagination">
    <?php
    $base = url('/shop.php?' . http_build_query(array_merge($_GET, ['page' => '__P__'])));
    if ($page_num > 1): ?>
    <a href="<?= str_replace('__P__', $page_num-1, $base) ?>" class="page-btn"><i class="fas fa-chevron-left"></i></a>
    <?php endif;
    for ($i = max(1,$page_num-2); $i <= min($total_pages,$page_num+2); $i++): ?>
    <a href="<?= str_replace('__P__', $i, $base) ?>" class="page-btn <?= $i===$page_num?'active':'' ?>"><?= $i ?></a>
    <?php endfor;
    if ($page_num < $total_pages): ?>
    <a href="<?= str_replace('__P__', $page_num+1, $base) ?>" class="page-btn"><i class="fas fa-chevron-right"></i></a>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <?php else: ?>
  <div class="empty-state">
    <span class="empty-icon"><i class="fas fa-masks-theater"></i></span>
    <h3>No Costumes Found</h3>
    <p>Try adjusting your filters or search term.</p>
    <a href="<?= url('/shop.php') ?>" class="btn btn-primary" style="margin-top:1rem;">Browse All</a>
  </div>
  <?php endif; ?>
</div>
</div><!-- /grid -->

<?php if ($user && ($user['role'] ?? '') === 'customer'): ?>
<div class="modal-overlay <?= !$shopping_preferences ? 'active' : '' ?>" id="shopping-preferences-modal" role="dialog" aria-modal="true" aria-labelledby="shopping-preferences-title">
  <section class="modal" style="max-width:620px;max-height:90vh;overflow:auto;">
    <header class="modal-header"><h2 class="modal-title" id="shopping-preferences-title"><i class="fas fa-wand-magic-sparkles"></i> Make the shop yours</h2><?php if ($shopping_preferences): ?><button type="button" class="modal-close" onclick="closeModal('shopping-preferences-modal')" aria-label="Close"><i class="fas fa-times"></i></button><?php endif; ?></header>
    <form method="post" action="<?= url('/shop.php') ?>">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="save_shopping_preferences">
      <div class="modal-body">
        <p style="color:var(--text-secondary);margin-bottom:1rem;">What do you like to cosplay? Choose series and how you prefer to shop. You can change these filters any time.</p>
        <?php if (!empty($preference_error)): ?><div class="alert alert-error"><?= htmlspecialchars($preference_error) ?></div><?php endif; ?>
        <label class="form-label" for="listing-preference">I prefer</label>
        <select class="form-control" id="listing-preference" name="listing_preference" style="margin-bottom:1rem;">
          <option value="any" <?= ($shopping_preferences['listing_preference'] ?? 'any') === 'any' ? 'selected' : '' ?>>Buying and renting</option><option value="purchase" <?= ($shopping_preferences['listing_preference'] ?? '') === 'purchase' ? 'selected' : '' ?>>Buying costumes</option><option value="rental" <?= ($shopping_preferences['listing_preference'] ?? '') === 'rental' ? 'selected' : '' ?>>Renting costumes</option><option value="both" <?= ($shopping_preferences['listing_preference'] ?? '') === 'both' ? 'selected' : '' ?>>Items available to buy and rent</option>
        </select>
        <div class="form-label">Favorite anime, games, and series <span style="color:var(--text-muted);font-weight:400;">(optional, choose any)</span></div>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:.45rem;max-height:260px;overflow:auto;padding:.25rem;">
          <?php foreach ($all_media_preferences as $media_option): ?>
          <label style="display:flex;align-items:center;gap:.55rem;padding:.65rem;border:1px solid var(--border-color);border-radius:var(--radius-sm);cursor:pointer;"><input type="checkbox" name="media_ids[]" value="<?= (int)$media_option['media_id'] ?>" <?= in_array((int)$media_option['media_id'], $preferred_media_ids, true) ? 'checked' : '' ?>><span><?= htmlspecialchars($media_option['title']) ?><small style="display:block;color:var(--text-muted);"><?= htmlspecialchars(ucfirst($media_option['media_type'])) ?></small></span></label>
          <?php endforeach; ?>
        </div>
      </div>
      <footer class="modal-footer"><button class="btn btn-outline" type="submit" name="show_all_preferences" value="1">Show me everything</button><button class="btn btn-primary" type="submit"><i class="fas fa-check"></i> Show my picks</button></footer>
    </form>
  </section>
</div>
<?php endif; ?>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const modal = document.getElementById('shopping-preferences-modal');
  if (!modal) return;
  if (modal.classList.contains('active')) openModal('shopping-preferences-modal');
  const form = modal.querySelector('form');
  form?.addEventListener('submit', event => {
    const submitter = event.submitter;
    if (submitter) {
      submitter.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saving...';
    }
  });
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

