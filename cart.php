<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
startSession();
requireLogin();

$user_id    = $_SESSION['user_id'];
$page_title = 'My Cart';

// Fetch cart items with product info
$cart_items = db_query($conn,
    "SELECT ci.*, p.product_name, p.character_name, p.main_image, (p.sale_price * (1 - COALESCE(p.discount_percent,0)/100)) AS sale_price,
            p.rental_price_per_day, p.rental_deposit, p.stock_quantity, p.rental_stock,
            p.listing_type, s.store_name, s.store_id,
            (SELECT pso.stock_quantity FROM product_size_options pso WHERE pso.product_id=ci.product_id AND pso.size_label=ci.selected_size LIMIT 1) AS selected_size_stock,
            m.title AS franchise
     FROM cart_items ci
     JOIN products p ON p.product_id = ci.product_id
     JOIN stores s ON s.store_id = p.store_id
     LEFT JOIN media_titles m ON m.media_id = p.media_id
     WHERE ci.user_id = ? AND s.is_active=1 AND p.is_active=1 AND p.is_draft=0
     ORDER BY s.store_id, ci.added_at DESC", 'i', [$user_id]);

// Group by store
$items_per_page = 10;
$current_page = max(1, (int)($_GET['page'] ?? 1));
$cart_item_count = count($cart_items);
$total_pages = max(1, (int)ceil($cart_item_count / $items_per_page));
$current_page = min($current_page, $total_pages);
$display_items = array_slice($cart_items, ($current_page - 1) * $items_per_page, $items_per_page);
$grouped = [];
$grand_total = 0;
foreach ($cart_items as $item) {
    if ($item['item_type'] === 'purchase') {
        $grand_total += ($item['sale_price'] ?? 0) * $item['quantity'];
    } else {
        $days = max(1, (int)round((strtotime($item['rental_end_date']) - strtotime($item['rental_start_date'])) / 86400));
        $grand_total += ($item['rental_price_per_day'] ?? 0) * $days * $item['quantity']
            + ($item['rental_deposit'] ?? 0) * $item['quantity'];
    }
}
foreach ($display_items as $item) {
    $key = $item['store_id'];
    if (!isset($grouped[$key])) {
        $grouped[$key] = ['store_name' => $item['store_name'], 'items' => []];
    }
    if ($item['item_type'] === 'purchase') {
        $sub = ($item['sale_price'] ?? 0) * $item['quantity'];
    } else {
        $days = max(1, (int)round((strtotime($item['rental_end_date']) - strtotime($item['rental_start_date'])) / 86400));
        $sub  = ($item['rental_price_per_day'] ?? 0) * $days * $item['quantity']
              + ($item['rental_deposit'] ?? 0) * $item['quantity'];
    }
    $item['subtotal'] = $sub;
    $grouped[$key]['items'][] = $item;
}

require_once __DIR__ . '/includes/header.php';
?>

<div style="max-width:1000px;margin:0 auto;">
  <h1 class="page-title"><i class="fas fa-shopping-cart"></i> My Cart</h1>
  <p class="page-subtitle"><?= $cart_item_count ?> item<?= $cart_item_count!==1?'s':'' ?> in your cart</p>

  <?php if (!$cart_items): ?>
  <div class="empty-state card">
    <span class="empty-icon"><i class="fas fa-shopping-cart"></i></span>
    <h3>Your Cart is Empty</h3>
    <p>Add some amazing cosplay costumes to get started!</p>
    <a href="<?= url('/shop.php') ?>" class="btn btn-primary" style="margin-top:1rem;">Browse Costumes</a>
  </div>
  <?php else: ?>

  <div style="display:grid;grid-template-columns:1fr 320px;gap:2rem;align-items:start;">

    <!-- Cart Items -->
    <div>
      <?php foreach ($grouped as $store_id => $group): ?>
      <div class="card" style="margin-bottom:1.5rem;">
        <div style="display:flex;align-items:center;gap:0.5rem;margin-bottom:1rem;padding-bottom:0.75rem;border-bottom:1px solid var(--border-color);">
          <span style="font-size:1rem;color:var(--accent-primary);"><i class="fas fa-store"></i></span>
          <span style="font-weight:700;font-size:0.95rem;color:var(--text-primary);"><?= htmlspecialchars($group['store_name']) ?></span>
        </div>

        <?php foreach ($group['items'] as $item): ?>
        <div id="cart-row-<?= $item['cart_item_id'] ?>" style="display:flex;gap:1rem;padding:1rem 0;border-bottom:1px solid var(--border-color);align-items:center;">
          <!-- Image -->
          <a href="<?= url('/product.php?id=' . $item['product_id']) ?>" style="flex-shrink:0;">
            <div style="width:80px;height:100px;border-radius:calc(var(--radius-md) - 2px);overflow:hidden;background:var(--bg-mid);border:1px solid var(--border-color);">
              <img src="<?= htmlspecialchars($item['main_image'] ?? 'https://picsum.photos/seed/cp'.$item['product_id'].'/80/100') ?>"
                   style="width:100%;height:100%;object-fit:cover;" alt="">
            </div>
          </a>

          <!-- Info -->
          <div style="flex:1;min-width:0;">
            <div style="font-weight:700;font-size:0.95rem;margin-bottom:0.25rem;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:var(--text-primary);">
              <?= htmlspecialchars($item['product_name']) ?>
            </div>
            <?php if ($item['character_name']): ?>
            <div style="font-size:0.8rem;color:var(--accent-primary);font-weight:600;margin-bottom:0.35rem;">
              <i class="fas fa-mask"></i> <?= htmlspecialchars($item['character_name']) ?>
            </div>
            <?php endif; ?>
            <?php if ($item['selected_size']): ?>
            <div style="font-size:.82rem;color:var(--text-secondary);margin:.2rem 0;">Size: <strong><?= htmlspecialchars($item['selected_size']) ?></strong><?php if ($item['selected_size_stock'] !== null): ?> · <?= (int)$item['selected_size_stock'] ?> available<?php endif; ?></div>
            <?php endif; ?>

            <?php if ($item['item_type'] === 'rental'): ?>
            <div style="font-size:0.82rem;color:var(--text-secondary);display:flex;align-items:center;gap:0.4rem;margin-bottom:0.25rem;">
              <i class="fas fa-calendar-alt" style="color:var(--accent-primary);"></i> <?= date('M d',strtotime($item['rental_start_date'])) ?> → <?= date('M d, Y',strtotime($item['rental_end_date'])) ?>
            </div>
            <div style="font-size:0.8rem;color:var(--text-muted);line-height:1.4;" class="tabular-nums">
              ₱<?= number_format($item['rental_price_per_day'],2) ?>/day + ₱<?= number_format($item['rental_deposit'],2) ?> deposit
            </div>
            <span class="chip chip-rent" style="margin-top:0.4rem;"><i class="fas fa-calendar-alt"></i> Rental</span>
            <?php else: ?>
            <div style="font-size:0.88rem;color:var(--text-primary);font-weight:600;" class="tabular-nums">
              ₱<?= number_format($item['sale_price'],2) ?> each
            </div>
            <span class="chip chip-sale" style="margin-top:0.4rem;"><i class="fas fa-shopping-bag"></i> Purchase</span>
            <?php endif; ?>
          </div>

          <!-- Qty + Subtotal + Remove -->
          <div style="display:flex;flex-direction:column;align-items:flex-end;gap:0.5rem;flex-shrink:0;">
            <?php if ($item['item_type'] === 'purchase'): ?>
            <div style="display:flex;align-items:center;border:1px solid var(--border-color);border-radius:var(--radius-sm);overflow:hidden;background:var(--bg-mid);">
              <button onclick="updateQty(<?= $item['cart_item_id'] ?>, -1)"
                style="width:30px;height:30px;background:none;border:none;color:var(--text-primary);font-weight:700;cursor:pointer;">−</button>
              <span style="padding:0 0.6rem;font-size:0.9rem;min-width:28px;text-align:center;font-weight:600;" class="tabular-nums"><?= $item['quantity'] ?></span>
              <button onclick="updateQty(<?= $item['cart_item_id'] ?>, 1)"
                style="width:30px;height:30px;background:none;border:none;color:var(--text-primary);font-weight:700;cursor:pointer;">+</button>
            </div>
            <?php endif; ?>
            <div style="font-weight:800;color:var(--text-primary);font-size:1.05rem;" class="tabular-nums">
              ₱<?= number_format($item['subtotal'],2) ?>
            </div>
            <button onclick="removeItem(<?= $item['cart_item_id'] ?>)"
              style="background:none;border:none;color:var(--text-muted);cursor:pointer;font-size:0.8rem;display:flex;align-items:center;gap:0.3rem;"
              onmouseover="this.style.color='var(--text-primary)'" onmouseout="this.style.color='var(--text-muted)'">
              <i class="fas fa-trash-alt"></i> Remove
            </button>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
      <?php endforeach; ?>

      <?php if ($total_pages > 1): ?>
      <nav class="pagination" aria-label="Cart pages" style="justify-content:center;margin:1.5rem auto;">
        <?php if ($current_page > 1): ?><a class="page-btn" href="<?= url('/cart.php?page=' . ($current_page - 1)) ?>" aria-label="Previous page">&laquo;</a><?php endif; ?>
        <?php for ($page = 1; $page <= $total_pages; $page++): ?><a class="page-btn<?= $page === $current_page ? ' active' : '' ?>" href="<?= url('/cart.php?page=' . $page) ?>"<?= $page === $current_page ? ' aria-current="page"' : '' ?>><?= $page ?></a><?php endfor; ?>
        <?php if ($current_page < $total_pages): ?><a class="page-btn" href="<?= url('/cart.php?page=' . ($current_page + 1)) ?>" aria-label="Next page">&raquo;</a><?php endif; ?>
      </nav>
      <?php endif; ?>

      <a href="<?= url('/shop.php') ?>" style="display:inline-flex;align-items:center;gap:0.5rem;color:var(--text-secondary);font-size:0.88rem;text-decoration:none;font-weight:600;" onmouseover="this.style.color='var(--accent-primary)'" onmouseout="this.style.color='var(--text-secondary)'">
        <i class="fas fa-arrow-left"></i> Continue Shopping
      </a>
    </div>

    <!-- Order Summary -->
    <div class="card" style="position:sticky;top:calc(var(--header-h) + 1rem);">
      <h3 style="font-size:1rem;font-weight:700;margin-bottom:1.25rem;color:var(--text-primary);"><i class="fas fa-clipboard-list" style="color:var(--accent-primary);"></i> Order Summary</h3>

      <?php
      $purchase_total = 0; $rental_total = 0; $deposit_total = 0;
      foreach ($cart_items as $item) {
          if ($item['item_type'] === 'purchase') {
              $purchase_total += ($item['sale_price'] ?? 0) * $item['quantity'];
          } else {
              $days = max(1,(int)round((strtotime($item['rental_end_date'])-strtotime($item['rental_start_date']))/86400));
              $rental_total  += ($item['rental_price_per_day'] ?? 0) * $days;
              $deposit_total += ($item['rental_deposit'] ?? 0);
          }
      }
      ?>

      <div style="font-size:0.9rem;line-height:2.2;">
        <?php if ($purchase_total > 0): ?>
        <div style="display:flex;justify-content:space-between;color:var(--text-secondary);">
          <span><i class="fas fa-shopping-bag" style="color:var(--accent-primary);margin-right:0.3rem;"></i> Purchases</span>
          <span class="tabular-nums font-semibold">₱<?= number_format($purchase_total,2) ?></span>
        </div>
        <?php endif; ?>
        <?php if ($rental_total > 0): ?>
        <div style="display:flex;justify-content:space-between;color:var(--text-secondary);">
          <span><i class="fas fa-calendar-alt" style="color:var(--accent-sky);margin-right:0.3rem;"></i> Rental Fees</span>
          <span class="tabular-nums font-semibold">₱<?= number_format($rental_total,2) ?></span>
        </div>
        <div style="display:flex;justify-content:space-between;color:var(--text-secondary);">
          <span><i class="fas fa-shield-alt" style="color:var(--accent-rose);margin-right:0.3rem;"></i> Deposits</span>
          <span class="tabular-nums font-semibold">₱<?= number_format($deposit_total,2) ?></span>
        </div>
        <?php endif; ?>
        <div style="border-top:1px solid var(--border-color);margin:0.75rem 0;"></div>
        <div style="display:flex;justify-content:space-between;font-size:1.1rem;font-weight:800;color:var(--text-primary);">
          <span>Grand Total</span>
          <span class="tabular-nums" style="color:var(--accent-primary);">₱<?= number_format($grand_total,2) ?></span>
        </div>
      </div>

      <?php if ($deposit_total > 0): ?>
      <div style="margin-top:0.75rem;padding:0.75rem;background:var(--bg-mid);border:1px solid var(--border-color);border-radius:var(--radius-sm);font-size:0.8rem;color:var(--text-secondary);line-height:1.5;">
        <i class="fas fa-info-circle" style="margin-right:0.3rem;"></i> ₱<?= number_format($deposit_total,2) ?> deposit is refundable after rental return & inspection.
      </div>
      <?php endif; ?>

      <div style="margin-top:1.25rem;display:flex;flex-direction:column;gap:0.6rem;">
        <a href="<?= url('/checkout.php') ?>" class="btn btn-primary btn-block btn-lg" style="justify-content:center;">
          <i class="fas fa-credit-card"></i> Proceed to Checkout
        </a>
        <button type="button" onclick="openModal('clear-cart-modal')" class="btn btn-outline btn-block" style="justify-content:center;">
          <i class="fas fa-trash"></i> Clear Cart
        </button>
      </div>
    </div>

  </div>
  <?php endif; ?>
</div>

<div class="modal-overlay" id="clear-cart-modal" role="dialog" aria-modal="true" aria-labelledby="clear-cart-title">
  <div class="modal">
    <div class="modal-header">
      <h2 class="modal-title" id="clear-cart-title"><i class="fas fa-trash"></i> Clear your cart?</h2>
      <button type="button" class="modal-close" aria-label="Close" onclick="closeModal('clear-cart-modal')"><i class="fas fa-times"></i></button>
    </div>
    <div class="modal-body"><p>This will remove all items from your cart.</p></div>
    <div class="modal-footer">
      <button type="button" class="btn btn-outline" onclick="closeModal('clear-cart-modal')">Keep items</button>
      <button type="button" class="btn btn-primary" onclick="clearCart()"><i class="fas fa-trash"></i> Clear cart</button>
    </div>
  </div>
</div>

<script>
async function updateQty(cartItemId, delta) {
  const body = new FormData();
  body.append('action', 'update');
  body.append('cart_item_id', cartItemId);
  body.append('delta', delta);
  const apiBase = window.BASE_URL || '';
  const res  = await fetch(apiBase + '/api/cart.php', {method:'POST', body});
  const data = await res.json();
  if (data.success) { location.reload(); }
  else Toast.error(data.message || 'Could not update quantity.');
}

async function removeItem(cartItemId) {
  const body = new FormData();
  body.append('action', 'remove');
  body.append('cart_item_id', cartItemId);
  const apiBase = window.BASE_URL || '';
  const res  = await fetch(apiBase + '/api/cart.php', {method:'POST', body});
  const data = await res.json();
  if (data.success) {
    document.getElementById('cart-row-' + cartItemId)?.remove();
    Cart.updateBadge(data.cart_count);
    Toast.success('Item removed.');
    setTimeout(() => location.reload(), 600);
  }
}

async function clearCart() {
  closeModal('clear-cart-modal');
  const body = new FormData();
  body.append('action', 'clear');
  const apiBase = window.BASE_URL || '';
  const res  = await fetch(apiBase + '/api/cart.php', {method:'POST', body});
  const data = await res.json();
  if (data.success) { location.reload(); }
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
