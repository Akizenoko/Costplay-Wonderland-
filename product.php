<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
startSession();

$id = (int)($_GET['id'] ?? 0);
if (!$id) { header('Location: ' . url('/shop.php')); exit; }
$viewer = getCurrentUser();

$p = db_query_one($conn,
    "SELECT p.*, s.store_name, s.store_slug, s.user_id AS store_user_id, s.is_active AS store_is_active, s.is_verified AS store_verified, s.suspension_reason AS store_suspension_reason, s.rating AS store_rating,
            m.title AS franchise, mt.name AS media_type,
            c.name AS category_name,
            COALESCE((SELECT AVG(r.rating) FROM reviews r WHERE r.product_id=p.product_id),0) AS avg_rating,
            (SELECT COUNT(*) FROM reviews r WHERE r.product_id=p.product_id) AS review_count
     FROM products p
     JOIN stores s ON s.store_id=p.store_id
     LEFT JOIN media_titles m ON m.media_id=p.media_id
     LEFT JOIN media_types mt ON mt.media_type_id=m.media_type_id
     LEFT JOIN categories c ON c.category_id=p.category_id
     WHERE p.product_id=? AND p.is_active=1", 'i', [$id]);

if (!$p) { header('Location: ' . url('/shop.php')); exit; }
$sale_original_price = (float)($p['sale_price'] ?? 0);
$sale_discount_percent = max(0, min(90, (float)($p['discount_percent'] ?? 0)));
$p['sale_price'] = $sale_original_price * (1 - $sale_discount_percent / 100);
$size_options = db_query($conn, "SELECT size_label, stock_quantity FROM product_size_options WHERE product_id=? ORDER BY product_size_id", 'i', [$id]);
$has_size_options = count($size_options) > 0;
$available_size_options = array_values(array_filter($size_options, fn($option) => (int)$option['stock_quantity'] > 0));
$sale_stock_total = $has_size_options ? array_sum(array_map(fn($option) => (int)$option['stock_quantity'], $size_options)) : (int)$p['stock_quantity'];
$can_preview_store = $viewer && ((int)$viewer['user_id'] === (int)$p['store_user_id'] || in_array($viewer['role'], ['admin', 'super_admin'], true));
if ($viewer && (int)$viewer['user_id'] === (int)$p['store_user_id'] && !(int)$p['store_is_active'] && trim($p['store_suspension_reason'] ?? '') !== '') {
    header('Location: ' . url('/seller/store-suspended.php'));
    exit;
}
if (!(int)$p['store_is_active'] && !$can_preview_store) { header('Location: ' . url('/shop.php?unavailable=1')); exit; }
$preview_mode = !(int)$p['store_is_active'];

// Increment view count
$conn->query("UPDATE products SET view_count=view_count+1 WHERE product_id=$id");

$user = $viewer;
$review_success = '';
$review_error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_review') {
    requireCsrf();
    if (!$user) {
        $review_error = 'Please log in to submit a review.';
    } else {
        $rating = max(1, min(5, (int)($_POST['rating'] ?? 5)));
        $title  = trim($_POST['title'] ?? '');
        $body   = trim($_POST['body'] ?? '');
        if (empty($body)) {
            $review_error = 'Please enter your review comments.';
        } else {
            $already = db_query_one($conn, "SELECT review_id FROM reviews WHERE product_id=? AND user_id=?", 'ii', [$id, $user['user_id']]);
            if ($already) {
                $review_error = 'You have already reviewed this product.';
            } else {
                $has_purchased = db_query_one($conn,
                    "SELECT oi.order_item_id FROM order_items oi
                     JOIN orders o ON o.order_id=oi.order_id
                     WHERE oi.product_id=? AND o.user_id=? LIMIT 1",
                    'ii', [$id, $user['user_id']]
                );
                $is_verified = $has_purchased ? 1 : 0;

                db_execute($conn,
                    "INSERT INTO reviews (product_id, user_id, rating, title, body, is_verified_purchase)
                     VALUES (?, ?, ?, ?, ?, ?)",
                    'iiissi', [$id, $user['user_id'], $rating, $title, $body, $is_verified]
                );
                $review_success = 'Thank you! Your cosplay review has been submitted.';
            }
        }
    }
}

// Reviews
$reviews = db_query($conn,
    "SELECT r.*, u.username, u.avatar_url FROM reviews r
     JOIN user_accounts u ON u.user_id=r.user_id
     WHERE r.product_id=? ORDER BY r.created_at DESC LIMIT 10", 'i', [$id]);

// Related products
$related = db_query($conn,
    "SELECT p.*, s.store_name, m.title AS franchise,
            COALESCE((SELECT AVG(r.rating) FROM reviews r WHERE r.product_id=p.product_id),0) AS avg_rating
     FROM products p JOIN stores s ON s.store_id=p.store_id
     LEFT JOIN media_titles m ON m.media_id=p.media_id
     WHERE p.store_id=? AND p.product_id!=? AND p.is_active=1 AND s.is_active=1 LIMIT 4",
    'ii', [$p['store_id'], $id]);

$page_title = $p['product_name'];
require_once __DIR__ . '/includes/header.php';

$img  = cosplayPlaceholderImage($p['main_image'] ?? null, (int)$id);
$gallery_rows = db_query($conn, "SELECT image_url FROM product_images WHERE product_id=? ORDER BY sort_order, product_image_id", 'i', [$id]);
$imgs = array_column($gallery_rows, 'image_url') ?: [$img];
if (!in_array($img, $imgs)) array_unshift($imgs, $img);
?>

<div style="max-width:1100px;margin:0 auto;">
  <?php if ($preview_mode): ?><div class="alert alert-info"><i class="fas fa-eye"></i> Store preview only. <?= empty($p['store_is_active']) && empty($p['store_verified']) ? 'Customers cannot order until an admin approves the store.' : 'This store is currently disabled.' ?></div><?php endif; ?>

  <!-- Breadcrumb -->
  <div style="font-size:0.82rem;color:var(--text-muted);margin-bottom:1.5rem;display:flex;align-items:center;gap:0.4rem;flex-wrap:wrap;">
    <a href="<?= url('/home.php') ?>" style="color:var(--text-muted);text-decoration:none;">Home</a> /
    <a href="<?= url('/shop.php') ?>"  style="color:var(--text-muted);text-decoration:none;">Shop</a> /
    <?php if ($p['franchise']): ?>
    <a href="<?= url('/shop.php?media=' . $p['media_id']) ?>" style="color:var(--text-muted);text-decoration:none;"><?= htmlspecialchars($p['franchise']) ?></a> /
    <?php endif; ?>
    <span style="color:var(--text-primary);font-weight:600;"><?= htmlspecialchars($p['product_name']) ?></span>
  </div>

  <div style="display:grid;grid-template-columns:1fr 1fr;gap:3rem;margin-bottom:3rem;">

    <!-- ── LEFT: Images ── -->
    <div>
      <div id="main-image-wrap" style="border-radius:var(--radius-lg);overflow:hidden;border:1px solid var(--border-color);aspect-ratio:3/4;background:var(--bg-mid);margin-bottom:0.75rem;">
        <img id="main-img" src="<?= htmlspecialchars($imgs[0]) ?>" alt="<?= htmlspecialchars($p['product_name']) ?>"
             style="width:100%;height:100%;object-fit:cover;transition:opacity 0.3s;">
      </div>
      <!-- Thumbnails -->
      <div style="display:flex;gap:0.5rem;flex-wrap:wrap;">
        <?php foreach ($imgs as $i => $imgUrl): ?>
        <div onclick="switchImg('<?= htmlspecialchars($imgUrl) ?>',this)"
             style="width:70px;height:85px;border-radius:var(--radius-xs);overflow:hidden;border:2px solid <?= $i===0?'#09090b':'var(--border-color)' ?>;cursor:pointer;transition:border-color 0.2s;">
          <img src="<?= htmlspecialchars($imgUrl) ?>" style="width:100%;height:100%;object-fit:cover;">
        </div>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- ── RIGHT: Info ── -->
    <div>
      <?php if ($p['franchise']): ?>
      <div style="display:inline-flex;align-items:center;gap:0.4rem;background:var(--bg-mid);border:1px solid var(--border-color);border-radius:var(--radius-xs);padding:0.25rem 0.75rem;font-size:0.75rem;color:var(--text-secondary);font-weight:600;margin-bottom:0.75rem;">
        <i class="fas fa-film"></i> <?= htmlspecialchars($p['franchise']) ?> &bull; <?= ucfirst($p['media_type'] ?? '') ?>
      </div>
      <?php endif; ?>

      <h1 class="page-title" style="font-size:1.75rem;line-height:1.2;margin-bottom:0.35rem;">
        <?= htmlspecialchars($p['product_name']) ?>
      </h1>

      <?php if ($p['character_name']): ?>
      <div style="color:var(--text-secondary);font-size:0.95rem;margin-bottom:0.75rem;">
        Character: <strong style="color:var(--text-primary);"><?= htmlspecialchars($p['character_name']) ?></strong>
      </div>
      <?php endif; ?>

      <!-- Rating & Metrics -->
      <div style="display:flex;align-items:center;gap:0.6rem;margin-bottom:1.25rem;font-size:0.875rem;" class="tabular-nums">
        <div style="display:flex;gap:2px;">
          <?php for ($i=1;$i<=5;$i++): ?>
          <span style="color:<?= $i<=$p['avg_rating']?'#09090b':'#d4d4d8' ?>;font-size:0.875rem;"><i class="fas fa-star"></i></span>
          <?php endfor; ?>
        </div>
        <span style="color:var(--text-primary);font-weight:700;"><?= number_format($p['avg_rating'],1) ?></span>
        <span style="color:var(--text-muted);">(<?= $p['review_count'] ?> reviews)</span>
        <span style="color:var(--border-strong);">&bull;</span>
        <span style="color:var(--text-muted);"><?= number_format($p['view_count']) ?> views</span>
      </div>

      <!-- Pricing Summary -->
      <div style="background:var(--bg-mid);border:1px solid var(--border-color);border-radius:var(--radius-card);padding:1.25rem;margin-bottom:1.5rem;">
        <?php if ($p['listing_type'] !== 'rent'): ?>
        <div style="display:flex;align-items:baseline;gap:0.75rem;margin-bottom:<?= $p['listing_type']==='both'?'0.6rem':'0' ?>;">
          <span class="price-sale tabular-nums" style="font-size:1.85rem;font-weight:800;color:var(--text-primary);">
            ₱<?= number_format($p['sale_price'],2) ?>
          </span>
          <span class="chip chip-sale">Buy to Own</span>
          <?php if ($sale_discount_percent > 0): ?><span style="color:var(--text-muted);text-decoration:line-through;font-size:.85rem;">₱<?= number_format($sale_original_price,2) ?></span><span class="chip chip-sale" style="font-size:.7rem;">-<?= rtrim(rtrim(number_format($sale_discount_percent,1), '0'), '.') ?>%</span><?php endif; ?>
        </div>
        <?php endif; ?>
        <?php if ($p['listing_type'] !== 'sale'): ?>
        <div style="display:flex;align-items:center;gap:0.75rem;flex-wrap:wrap;">
          <span class="price-rent tabular-nums" style="font-size:1.35rem;font-weight:700;color:var(--text-primary);">
            ₱<?= number_format($p['rental_price_per_day'],2) ?><span style="font-size:0.8125rem;font-weight:500;color:var(--text-muted);">/day</span>
          </span>
          <span class="chip chip-rent">Daily Rental</span>
          <span style="font-size:0.8125rem;color:var(--text-muted);" class="tabular-nums">Deposit: ₱<?= number_format($p['rental_deposit'],2) ?></span>
        </div>
        <?php endif; ?>
      </div>

      <!-- Costume Specifications -->
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:0.6rem;margin-bottom:1.5rem;font-size:0.875rem;">
        <?php $details = [
          ['fas fa-ruler-combined','Costume Sizes', $has_size_options ? implode(', ', array_column($available_size_options, 'size_label')) : ($p['size'] ?? 'Standard')],
          ['fas fa-star','Condition', ucfirst(str_replace('_',' ',$p['condition_rating'] ?? 'new'))],
          ['fas fa-box','Sale Stock', $sale_stock_total.' units available'],
          ['fas fa-calendar-check','Rental Stock', ($p['rental_stock'] ?? 0).' units available'],
        ]; ?>
        <?php foreach ($details as [$icon,$label,$val]): ?>
        <div style="background:#ffffff;border:1px solid var(--border-color);border-radius:var(--radius-xs);padding:0.65rem 0.85rem;">
          <div style="color:var(--text-muted);font-size:0.72rem;margin-bottom:0.15rem;display:flex;align-items:center;gap:0.35rem;"><i class="<?= $icon ?>" style="color:var(--accent-primary);"></i> <?= $label ?></div>
          <div style="color:var(--text-primary);font-weight:600;" class="tabular-nums"><?= htmlspecialchars($val) ?></div>
        </div>
        <?php endforeach; ?>
      </div>

      <?php if (!$preview_mode): ?>
      <!-- Add to Cart (Purchase) -->
      <?php if ($p['listing_type'] !== 'rent'): ?>
      <div style="margin-bottom:1rem;">
        <?php if ($sale_stock_total < 1): ?><div class="alert alert-error"><i class="fas fa-box-open"></i> This item is currently out of stock and cannot be purchased.</div><?php endif; ?>
        <?php if ($has_size_options): ?>
        <div class="form-group">
          <label class="form-label" for="selected-size">Available size</label>
          <select id="selected-size" class="form-control" required <?= !$available_size_options ? 'disabled' : '' ?>>
            <option value="">Choose a size</option>
            <?php foreach ($available_size_options as $option): ?>
            <option value="<?= htmlspecialchars($option['size_label'], ENT_QUOTES) ?>" data-stock="<?= (int)$option['stock_quantity'] ?>"><?= htmlspecialchars($option['size_label']) ?> · <?= (int)$option['stock_quantity'] ?> available</option>
            <?php endforeach; ?>
          </select>
        </div>
        <?php endif; ?>
        <div style="display:flex;align-items:center;gap:0.75rem;margin-bottom:0.75rem;">
          <div style="display:inline-flex;align-items:center;border:1px solid var(--border-color);border-radius:var(--radius-sm);overflow:hidden;background:#ffffff;">
            <button onclick="adjustQty(-1)" style="width:38px;height:38px;background:none;border:none;color:var(--text-primary);cursor:pointer;font-size:1.1rem;font-weight:600;">−</button>
            <input type="number" id="qty-input" value="1" min="1" max="<?= max(1,$sale_stock_total) ?>"
                   style="width:50px;text-align:center;background:transparent;border:none;color:var(--text-primary);font-size:0.95rem;outline:none;font-weight:600;" class="tabular-nums">
            <button onclick="adjustQty(1)" style="width:38px;height:38px;background:none;border:none;color:var(--text-primary);cursor:pointer;font-size:1.1rem;font-weight:600;">+</button>
          </div>
          <span style="font-size:0.8125rem;color:var(--text-muted);">Quantity</span>
        </div>
        <button class="btn btn-primary btn-block btn-lg" onclick="addToCartSale()" <?= $sale_stock_total < 1 ? 'disabled' : '' ?>>
          <i class="fas fa-shopping-bag"></i> Add to Cart
        </button>
        <button class="btn btn-outline btn-block" onclick="buyNowSale()" <?= $sale_stock_total < 1 ? 'disabled' : '' ?> style="margin-top:.5rem;"><i class="fas fa-bolt"></i> Buy Now</button>
      </div>
      <?php endif; ?>

      <?php if ($p['listing_type'] !== 'sale'): ?>
      <!-- Rental Booking Box -->
      <div style="background:#ffffff;border:1px solid var(--border-color);border-radius:var(--radius-card);padding:1.25rem;margin-bottom:1rem;box-shadow:var(--shadow-sm);">
        <div style="font-weight:700;font-size:0.95rem;color:var(--text-primary);margin-bottom:0.75rem;"><i class="fas fa-calendar-alt" style="color:var(--accent-primary);margin-right:0.35rem;"></i> Select Rental Dates</div>
        <?php if ((int)$p['rental_stock'] < 1): ?><div class="alert alert-error"><i class="fas fa-box-open"></i> This item is currently unavailable to rent.</div><?php endif; ?>
        <?php if ($has_size_options): ?>
        <div class="form-group">
          <label class="form-label" for="rental-selected-size">Available size</label>
          <select id="rental-selected-size" class="form-control" required <?= !$available_size_options ? 'disabled' : '' ?>>
            <option value="">Choose a size</option>
            <?php foreach ($available_size_options as $option): ?>
            <option value="<?= htmlspecialchars($option['size_label'], ENT_QUOTES) ?>"><?= htmlspecialchars($option['size_label']) ?> · <?= (int)$option['stock_quantity'] ?> available</option>
            <?php endforeach; ?>
          </select>
        </div>
        <?php endif; ?>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:0.75rem;margin-bottom:0.75rem;">
          <div>
            <label class="form-label">Start Date</label>
            <input type="date" id="rent-start" class="form-control"
                   min="<?= date('Y-m-d') ?>" onchange="updateRentalCost()">
          </div>
          <div>
            <label class="form-label">Return Date</label>
            <input type="date" id="rent-end" class="form-control"
                   min="<?= date('Y-m-d',strtotime('+1 day')) ?>" onchange="updateRentalCost()">
          </div>
        </div>
        <div id="rental-summary" style="display:none;font-size:0.875rem;color:var(--text-secondary);margin-bottom:0.75rem;padding:0.85rem;background:var(--bg-mid);border-radius:var(--radius-sm);line-height:1.8;">
          <div>Duration: <strong id="rent-days" class="tabular-nums">0 days</strong></div>
          <div>Rental Total: <strong id="rent-total" style="color:var(--accent-primary);" class="tabular-nums">₱0.00</strong></div>
          <div>Refundable Deposit: <strong style="color:var(--text-primary);" class="tabular-nums">₱<?= number_format($p['rental_deposit'],2) ?></strong></div>
        </div>
        <button class="btn btn-primary btn-block btn-lg" onclick="addToCartRent()" <?= (int)$p['rental_stock'] < 1 ? 'disabled' : '' ?>>
          <i class="fas fa-calendar-check"></i> Book Rental Dates
        </button>
      </div>
      <?php endif; ?>

      <?php endif; // Keep order controls unavailable in a private store preview ?>

      <button class="btn btn-outline btn-block" onclick="toggleWishlist(<?= $id ?>, this)">
        <i class="far fa-heart"></i> Save to Wishlist
      </button>

      <!-- Store Info -->
      <div style="margin-top:1.5rem;padding:1rem;background:#ffffff;border:1px solid var(--border-color);border-radius:var(--radius-card);display:flex;align-items:center;gap:0.75rem;box-shadow:var(--shadow-sm);">
        <div style="width:42px;height:42px;border-radius:var(--radius-xs);background:var(--accent-primary);display:flex;align-items:center;justify-content:center;font-weight:700;color:#fff;font-size:1rem;flex-shrink:0;">
          <?= strtoupper(substr($p['store_name'],0,1)) ?>
        </div>
        <div style="flex:1;">
          <div style="font-weight:700;font-size:0.9rem;color:var(--text-primary);"><?= htmlspecialchars($p['store_name']) ?></div>
          <div style="font-size:0.75rem;color:var(--text-primary);font-weight:600;"><i class="fas fa-star"></i> <?= number_format($p['store_rating'],1) ?> Store Rating</div>
        </div>
        <a href="<?= url('/store.php?slug=' . urlencode($p['store_slug'])) ?>" class="btn btn-secondary btn-sm">Visit Store</a>
      </div>
    </div>
  </div><!-- /product grid -->

  <!-- Description -->
  <div class="card" style="margin-bottom:2rem;">
    <h2 class="section-title" style="margin-bottom:1rem;"><i class="fas fa-book-open"></i> Description</h2>
    <p style="color:var(--text-secondary);line-height:1.85;font-size:0.95rem;">
      <?= nl2br(htmlspecialchars($p['description'] ?? 'No description available.')) ?>
    </p>
    <?php if ($p['listing_type'] !== 'sale'): ?>
    <div style="margin-top:1.5rem;padding:1.25rem;background:var(--bg-mid);border:1px solid var(--border-color);border-radius:var(--radius-sm);">
      <div style="font-weight:700;color:var(--text-primary);margin-bottom:0.6rem;"><i class="fas fa-file-contract"></i> Rental Terms</div>
      <ul style="color:var(--text-secondary);font-size:0.88rem;line-height:2;padding-left:1.2rem;">
        <li>Costume must be returned on or before the agreed return date.</li>
        <li>No alterations, cutting, dyeing, or permanent modifications allowed.</li>
        <li>Minor wear is acceptable; major damage or stains will incur fees.</li>
        <li>Deposit of <strong style="color:var(--text-primary);" class="tabular-nums">₱<?= number_format($p['rental_deposit'],2) ?></strong> is required and refunded after inspection.</li>
        <li>Lost items are charged at full replacement cost.</li>
      </ul>
    </div>
    <?php endif; ?>
  </div>

  <!-- Reviews -->
  <div class="card" style="margin-bottom:2rem;">
    <div class="section-header" style="margin-bottom:1.5rem;">
      <h2 class="section-title"><i class="fas fa-star" style="color:var(--text-primary);"></i> Customer Reviews</h2>
      <span style="color:var(--text-muted);font-size:0.85rem;"><?= count($reviews) ?> reviews</span>
    </div>

    <?php if ($review_success): ?>
    <div class="alert alert-success" style="margin-bottom:1.5rem;">
      <i class="fas fa-check-circle"></i> <?= htmlspecialchars($review_success) ?>
    </div>
    <?php endif; ?>

    <?php if ($review_error): ?>
    <div class="alert alert-error" style="margin-bottom:1.5rem;">
      <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($review_error) ?>
    </div>
    <?php endif; ?>

    <!-- Review Form -->
    <?php if ($user): ?>
    <div style="background:var(--bg-mid);border:1px solid var(--border-color);border-radius:var(--radius-sm);padding:1.5rem;margin-bottom:2rem;">
      <h3 style="font-size:1rem;font-weight:700;margin-bottom:1rem;color:var(--text-primary);"><i class="fas fa-pen-nib" style="color:var(--accent-primary);"></i> Write a Review</h3>
      <form method="POST" action="<?= url('/product.php?id=' . $id . '#reviews') ?>">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="add_review">
        <div style="display:grid;grid-template-columns:160px 1fr;gap:1rem;margin-bottom:1rem;">
          <div class="form-group" style="margin:0;">
            <label class="form-label">Rating</label>
            <select name="rating" class="form-control" style="font-size:0.875rem;">
              <option value="5">5 Stars (Excellent)</option>
              <option value="4">4 Stars (Good)</option>
              <option value="3">3 Stars (Average)</option>
              <option value="2">2 Stars (Poor)</option>
              <option value="1">1 Star (Terrible)</option>
            </select>
          </div>
          <div class="form-group" style="margin:0;">
            <label class="form-label">Headline (optional)</label>
            <input type="text" name="title" class="form-control" placeholder="e.g. Great stitching and screen-accurate details" style="font-size:0.875rem;">
          </div>
        </div>
        <div class="form-group" style="margin-bottom:1rem;">
          <label class="form-label">Review Details</label>
          <textarea name="body" class="form-control" rows="3" placeholder="Share your experience with fit, materials, fabric quality, and packaging..." required style="font-size:0.875rem;"></textarea>
        </div>
        <button type="submit" class="btn btn-primary">
          <i class="fas fa-paper-plane"></i> Submit Review
        </button>
      </form>
    </div>
    <?php else: ?>
    <div style="background:var(--bg-mid);border:1px dashed var(--border-color);border-radius:var(--radius-sm);padding:1.25rem;text-align:center;margin-bottom:2rem;">
      <span style="color:var(--text-muted);font-size:0.875rem;">Want to share your experience with this costume? </span>
      <a href="<?= url('/login.php?redirect=' . urlencode($_SERVER['REQUEST_URI'])) ?>" style="color:var(--accent-primary);font-weight:600;text-decoration:none;">Log in to write a review</a>
    </div>
    <?php endif; ?>

    <div id="reviews">

    <?php if ($reviews): ?>
    <div style="display:flex;flex-direction:column;gap:1.25rem;">
      <?php foreach ($reviews as $rv): ?>
      <div style="padding-bottom:1.25rem;border-bottom:1px solid var(--border-color);">
        <div style="display:flex;align-items:center;gap:0.75rem;margin-bottom:0.5rem;">
          <div style="width:36px;height:36px;border-radius:50%;background:var(--accent-primary);display:flex;align-items:center;justify-content:center;font-size:0.85rem;font-weight:700;color:#ffffff;">
            <?= strtoupper(substr($rv['username'],0,1)) ?>
          </div>
          <div>
            <div style="font-weight:700;font-size:0.88rem;color:var(--text-primary);"><?= htmlspecialchars($rv['username']) ?></div>
            <div style="display:flex;gap:2px;">
              <?php for ($i=1;$i<=5;$i++): ?>
              <span style="color:<?= $i<=$rv['rating']?'#09090b':'#e4e4e7' ?>;font-size:0.85rem;"><i class="fas fa-star"></i></span>
              <?php endfor; ?>
            </div>
          </div>
          <?php if ($rv['is_verified_purchase']): ?>
          <span class="status status-confirmed" style="margin-left:auto;"><i class="fas fa-check"></i> Verified Purchase</span>
          <?php endif; ?>
        </div>
        <?php if ($rv['title']): ?>
        <div style="font-weight:700;margin-bottom:0.3rem;font-size:0.9rem;"><?= htmlspecialchars($rv['title']) ?></div>
        <?php endif; ?>
        <p style="color:var(--text-secondary);font-size:0.88rem;line-height:1.65;"><?= htmlspecialchars($rv['body']) ?></p>
        <div style="font-size:0.75rem;color:var(--text-muted);margin-top:0.4rem;"><?= date('M d, Y',strtotime($rv['created_at'])) ?></div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php else: ?>
    <div class="empty-state" style="padding:2rem;">
      <span class="empty-icon"><i class="fas fa-comments"></i></span>
      <p>No reviews yet. Be the first to review!</p>
    </div>
    <?php endif; ?>
    </div><!-- /#reviews -->
  </div>

  <!-- Related Products -->
  <?php if ($related): ?>
  <div>
    <div class="section-header"><h2 class="section-title"><i class="fas fa-store"></i> More from <?= htmlspecialchars($p['store_name']) ?></h2></div>
    <div class="products-grid">
      <?php foreach ($related as $p): ?>
      <?php include __DIR__ . '/includes/product_card.php'; ?>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>

</div><!-- /max-width -->

<script>
const PRODUCT_ID = <?= $id ?>;
const SALE_PRICE = <?= (float)($p['sale_price'] ?? 0) ?>;
const RENT_RATE  = <?= (float)($p['rental_price_per_day'] ?? 0) ?>;
const DEPOSIT    = <?= (float)($p['rental_deposit'] ?? 0) ?>;

function switchImg(src, thumb) {
  document.getElementById('main-img').style.opacity = 0;
  setTimeout(() => {
    document.getElementById('main-img').src = src;
    document.getElementById('main-img').style.opacity = 1;
  }, 200);
  document.querySelectorAll('[onclick*="switchImg"]').forEach(t => t.style.borderColor = 'var(--border-color)');
  thumb.style.borderColor = 'var(--accent-purple)';
}

function adjustQty(delta) {
  const inp = document.getElementById('qty-input');
  const sizeSelect = document.getElementById('selected-size');
  const selectedStock = sizeSelect?.selectedOptions?.[0]?.dataset.stock;
  const max = parseInt(selectedStock || inp.max) || 99;
  inp.value = Math.max(1, Math.min(max, parseInt(inp.value||1) + delta));
}

document.getElementById('selected-size')?.addEventListener('change', event => {
  const quantity = document.getElementById('qty-input');
  const max = parseInt(event.target.selectedOptions[0]?.dataset.stock || quantity.max) || 1;
  quantity.max = max;
  quantity.value = Math.min(parseInt(quantity.value || 1), max);
});

function addToCartSale() {
  const qty = parseInt(document.getElementById('qty-input')?.value || 1);
  const size = document.getElementById('selected-size')?.value || '';
  if (document.getElementById('selected-size') && !size) { Toast.error('Please choose an available size.'); return; }
  Cart.addItem(PRODUCT_ID, 'purchase', qty, null, null, size);
}

async function buyNowSale() {
  const qty = parseInt(document.getElementById('qty-input')?.value || 1);
  const size = document.getElementById('selected-size')?.value || '';
  if (document.getElementById('selected-size') && !size) { Toast.error('Please choose an available size.'); return; }
  const body = new FormData();
  body.append('action', 'buy_now'); body.append('product_id', PRODUCT_ID); body.append('item_type', 'purchase'); body.append('quantity', qty); body.append('selected_size', size);
  const response = await fetch((window.BASE_URL || '') + '/api/cart.php', {method:'POST', body});
  const result = await response.json();
  if (!result.success) { Toast.error(result.message || 'Could not start checkout.'); return; }
  window.location.href = result.redirect || ((window.BASE_URL || '') + '/checkout.php');
}

function addToCartRent() {
  const s = document.getElementById('rent-start')?.value;
  const e = document.getElementById('rent-end')?.value;
  if (!s || !e) { Toast.error('Please select rental dates.'); return; }
  if (new Date(e) <= new Date(s)) { Toast.error('End date must be after start date.'); return; }
  const size = document.getElementById('rental-selected-size')?.value || '';
  if (document.getElementById('rental-selected-size') && !size) { Toast.error('Please choose an available size.'); return; }
  Cart.addItem(PRODUCT_ID, 'rental', 1, s, e, size);
}

function updateRentalCost() {
  const s = document.getElementById('rent-start')?.value;
  const e = document.getElementById('rent-end')?.value;
  const summary = document.getElementById('rental-summary');
  if (!s || !e) { summary.style.display='none'; return; }
  const days = Math.ceil((new Date(e)-new Date(s))/(1000*60*60*24));
  if (days <= 0) { summary.style.display='none'; return; }
  document.getElementById('rent-days').textContent  = days + ' day' + (days>1?'s':'');
  document.getElementById('rent-total').textContent = '₱' + (days * RENT_RATE).toLocaleString('en-PH',{minimumFractionDigits:2});
  summary.style.display = 'block';
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
