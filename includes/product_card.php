<?php
// includes/product_card.php — reusable product card partial
// Expects $p array with product data
$badge = '';
if (!empty($p['is_featured'])) {
    $badge = '<span class="chip chip-featured"><i class="fas fa-star"></i> Featured</span>';
} elseif (($p['listing_type'] ?? '') === 'rent') {
    $badge = '<span class="chip chip-rent">Rent Only</span>';
} elseif (($p['listing_type'] ?? '') === 'sale') {
    $badge = '<span class="chip chip-sale">Buy Only</span>';
}

$avg = round($p['avg_rating'] ?? 0, 1);
$img = cosplayPlaceholderImage($p['main_image'] ?? null, (int)($p['product_id'] ?? 0));
$prod_url = url('/product.php?id=' . $p['product_id']);
$p['sale_price'] = (float)($p['sale_price'] ?? 0) * (1 - max(0, min(90, (float)($p['discount_percent'] ?? 0))) / 100);
?>
<div class="product-card" onclick="window.location='<?= $prod_url ?>'">
  <div class="product-card-image">
    <img src="<?= htmlspecialchars($img) ?>" alt="<?= htmlspecialchars($p['product_name']) ?>" loading="lazy">

    <?php if ($badge): ?>
    <div class="product-card-badges">
      <?= $badge ?>
    </div>
    <?php endif; ?>

    <div class="product-card-actions">
      <button class="product-action-btn" title="Add to Wishlist"
              onclick="event.stopPropagation(); toggleWishlist(<?= $p['product_id'] ?>, this)">
        <i class="far fa-heart"></i>
      </button>
      <button class="product-action-btn" title="Quick View"
              onclick="event.stopPropagation(); window.location='<?= $prod_url ?>'">
        <i class="fas fa-eye"></i>
      </button>
      <?php if (!empty($p['size'])): ?>
      <button class="product-action-btn" title="Choose size"
              onclick="event.stopPropagation(); window.location='<?= $prod_url ?>'">
        <i class="fas fa-ruler"></i>
      </button>
      <?php else: ?>
      <button class="product-action-btn" title="Add to Cart"
              onclick="event.stopPropagation(); Cart.addItem(<?= $p['product_id'] ?>, 'purchase')">
        <i class="fas fa-cart-plus"></i>
      </button>
      <?php endif; ?>
    </div>
  </div>

  <div class="product-card-info">
    <?php if (!empty($p['franchise'])): ?>
    <div class="product-card-franchise"><?= htmlspecialchars($p['franchise']) ?></div>
    <?php endif; ?>

    <div class="product-card-name"><?= htmlspecialchars($p['product_name']) ?></div>

    <?php if (!empty($p['character_name'])): ?>
    <div class="product-card-character"><?= htmlspecialchars($p['character_name']) ?></div>
    <?php endif; ?>

    <div class="product-card-pricing">
      <?php if (!empty($p['discount_percent'])): ?><span class="chip chip-sale" style="font-size:.68rem;">Save <?= rtrim(rtrim(number_format((float)$p['discount_percent'],1), '0'), '.') ?>%</span><?php endif; ?>
      <?php if ($p['sale_price']): ?>
      <span class="price-sale tabular-nums">₱<?= number_format($p['sale_price'], 2) ?></span>
      <?php endif; ?>
      <?php if ($p['rental_price_per_day']): ?>
      <span class="price-rent tabular-nums"><i class="fas fa-calendar-alt"></i> ₱<?= number_format($p['rental_price_per_day'], 2) ?>/day</span>
      <?php endif; ?>
    </div>

    <div class="product-card-footer">
      <span class="product-card-store">
        <i class="fas fa-store"></i>
        <?= htmlspecialchars($p['store_name'] ?? '') ?>
      </span>
      <?php if ($avg > 0): ?>
      <span class="product-card-rating tabular-nums">
        <i class="fas fa-star" style="color:var(--text-primary);"></i> <?= $avg ?>
      </span>
      <?php endif; ?>
    </div>
  </div>
</div>
