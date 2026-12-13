<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
startSession();

$page_title = 'Costplay Wonderland — Cosplay Costumes & Rentals';

// Fetch featured products
$featured = db_query($conn,
    "SELECT p.*, s.store_name, m.title AS franchise,
            COALESCE((SELECT AVG(r.rating) FROM reviews r WHERE r.product_id=p.product_id),0) AS avg_rating
     FROM products p
     JOIN stores s ON s.store_id = p.store_id
     LEFT JOIN media_titles m ON m.media_id = p.media_id
     WHERE p.is_featured=1 AND p.is_active=1 AND s.is_active=1
     ORDER BY p.view_count DESC LIMIT 8"
);

// Fetch categories
$categories = db_query($conn, "SELECT * FROM categories LIMIT 6");

// Fetch featured stores
$stores = db_query($conn,
    "SELECT s.*, u.username,
            (SELECT COUNT(*) FROM products p WHERE p.store_id=s.store_id AND p.is_active=1) AS product_count
     FROM stores s JOIN user_accounts u ON u.user_id=s.user_id
     WHERE s.is_active=1 ORDER BY s.rating DESC LIMIT 4"
);

// Stats
$stats = db_query_one($conn,
    "SELECT
        (SELECT COUNT(*) FROM products WHERE is_active=1) AS total_products,
        (SELECT COUNT(*) FROM stores WHERE is_active=1) AS total_stores,
        (SELECT COUNT(*) FROM user_accounts WHERE role='customer') AS total_customers,
        (SELECT COUNT(*) FROM rentals WHERE rental_status='returned') AS total_rentals"
);

// Latest products
$latest = db_query($conn,
    "SELECT p.*, s.store_name, m.title AS franchise
     FROM products p
     JOIN stores s ON s.store_id = p.store_id
     LEFT JOIN media_titles m ON m.media_id = p.media_id
     WHERE p.is_active=1 AND s.is_active=1 ORDER BY p.created_at DESC LIMIT 8"
);

require_once __DIR__ . '/includes/header.php';
?>

<!-- ═══ HERO SECTION (Enlarged Main Feature) ════════════════════════════════════════════ -->
<section class="hero-banner editorial-hero">
  <div class="hero-layout">
    <div class="hero-copy">
      <div class="hero-eyebrow">
        <i class="fas fa-shield-alt"></i> Verified Cosplay Makers &bull; Deposit-Safe Rentals
      </div>
      <h1 class="hero-title">
        Your next cosplay adventure starts here.
      </h1>
      <p class="hero-desc">
        Costplay Wonderland brings cosplayers and independent creators together. Discover handcrafted costumes, rent a look for your next event, or find the makers behind your favorite pieces.
      </p>

      <div class="hero-cta-group">
        <a href="<?= url('/shop.php') ?>" class="btn btn-primary btn-lg">
          <i class="fas fa-compass"></i> Explore the marketplace
        </a>
        <a href="<?= url('/shop.php?type=rent') ?>" class="btn btn-secondary btn-lg">
          <i class="fas fa-calendar-alt"></i> Rent for Convention
        </a>
      </div>

      <!-- Key Metrics -->
      <div class="hero-metrics">
        <div>
          <div class="stat-value tabular-nums" style="font-size:1.75rem;font-weight:800;color:var(--text-primary);" data-animate-num="<?= $stats['total_products'] ?? 0 ?>">
            <?= number_format($stats['total_products'] ?? 0) ?>+
          </div>
          <div style="font-size:0.8125rem;color:var(--text-muted);font-weight:500;">Active Costumes</div>
        </div>
        <div>
          <div class="stat-value tabular-nums" style="font-size:1.75rem;font-weight:800;color:var(--text-primary);" data-animate-num="<?= $stats['total_stores'] ?? 0 ?>">
            <?= number_format($stats['total_stores'] ?? 0) ?>
          </div>
          <div style="font-size:0.8125rem;color:var(--text-muted);font-weight:500;">Verified Stores</div>
        </div>
        <div>
          <div class="stat-value tabular-nums" style="font-size:1.75rem;font-weight:800;color:var(--text-primary);" data-animate-num="<?= $stats['total_customers'] ?? 0 ?>">
            <?= number_format($stats['total_customers'] ?? 0) ?>+
          </div>
          <div style="font-size:0.8125rem;color:var(--text-muted);font-weight:500;">Registered Cosplayers</div>
        </div>
        <div>
          <div class="stat-value tabular-nums" style="font-size:1.75rem;font-weight:800;color:var(--text-primary);" data-animate-num="<?= $stats['total_rentals'] ?? 0 ?>">
            <?= number_format($stats['total_rentals'] ?? 0) ?>
          </div>
          <div style="font-size:0.8125rem;color:var(--text-muted);font-weight:500;">Completed Rentals</div>
        </div>
      </div>
    </div>

    <!-- Featured Visual Showcase -->
    <div class="hero-showcase" aria-label="Featured costumes">
      <div class="hero-product-grid">
        <?php foreach(array_slice($featured, 0, 4) as $i => $p): ?>
        <a href="<?= url('/product.php?id=' . $p['product_id']) ?>" class="hero-product">
          <div class="hero-product-image">
            <img src="<?= htmlspecialchars(cosplayPlaceholderImage($p['main_image'] ?? null, (int)$p['product_id'])) ?>"
                 alt="<?= htmlspecialchars($p['product_name']) ?>"
                 style="width:100%;height:100%;object-fit:cover;" loading="lazy">
          </div>
          <div class="hero-product-info">
            <div class="hero-product-name">
              <?= htmlspecialchars($p['product_name']) ?>
            </div>
            <div class="hero-product-price tabular-nums">
              <?= $p['sale_price'] ? '₱' . number_format($p['sale_price'], 2) : '₱' . number_format($p['rental_price_per_day'], 2) . '/day' ?>
            </div>
          </div>
        </a>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</section>

<section class="landing-intro" aria-labelledby="platform-intro-title">
  <div class="landing-intro-heading">
    <span class="landing-kicker">A marketplace made for cosplay</span>
    <h2 id="platform-intro-title">Find your look. Meet your people. Make the moment yours.</h2>
    <p>Whether you are building a costume, getting ready for a convention, or sharing your craft, everything you need is in one place.</p>
  </div>
  <div class="landing-feature-grid">
    <a class="landing-feature" href="<?= url('/shop.php') ?>">
      <span class="landing-feature-number">01</span>
      <span class="landing-feature-icon"><i class="fas fa-shirt"></i></span>
      <h3>Shop costumes &amp; props</h3>
      <p>Explore creator-made outfits, accessories, and props. Filter by category, character, size, and availability.</p>
      <span class="landing-feature-link">Discover the catalog <i class="fas fa-arrow-right"></i></span>
    </a>
    <a class="landing-feature" href="<?= url('/shop.php?type=rent') ?>">
      <span class="landing-feature-number">02</span>
      <span class="landing-feature-icon"><i class="fas fa-calendar-days"></i></span>
      <h3>Rent for your next event</h3>
      <p>Choose a costume and dates that work for you, then keep track of your booking and return in your account.</p>
      <span class="landing-feature-link">Browse rentals <i class="fas fa-arrow-right"></i></span>
    </a>
    <a class="landing-feature" href="<?= url('/stores.php') ?>">
      <span class="landing-feature-number">03</span>
      <span class="landing-feature-icon"><i class="fas fa-store"></i></span>
      <h3>Support independent creators</h3>
      <p>Visit creator stores, learn about their work, and find pieces made with care by the cosplay community.</p>
      <span class="landing-feature-link">Meet the stores <i class="fas fa-arrow-right"></i></span>
    </a>
    <div class="landing-feature landing-feature-community">
      <span class="landing-feature-number">04</span>
      <span class="landing-feature-icon"><i class="fas fa-comments"></i></span>
      <h3>Stay connected</h3>
      <p>Manage orders, message sellers, get updates, and contact customer support from your account.</p>
      <span class="landing-feature-link"><?= $user ? 'Your account tools' : 'Join the community' ?> <i class="fas fa-arrow-right"></i></span>
      <?php if (!$user): ?><a class="landing-feature-hit" href="<?= url('/register.php') ?>" aria-label="Create an account"></a><?php else: ?><a class="landing-feature-hit" href="<?= url('/profile.php') ?>" aria-label="Open your account"></a><?php endif; ?>
    </div>
  </div>
  <div class="landing-trust-note"><i class="fas fa-shield-halved"></i><span><strong>Creator stores are reviewed.</strong> Store applications are checked before a shop goes live, helping make the marketplace safer for everyone.</span></div>
</section>

<!-- ═══ CATEGORIES ════════════════════════════════════════════ -->
<section style="margin-bottom:3.5rem;">
  <div class="section-header">
    <div>
      <h2 class="section-title"><i class="fas fa-layer-group" style="color:var(--accent-primary);"></i> Explore by Category</h2>
      <p style="font-size:0.875rem;color:var(--text-muted);margin-top:0.2rem;">Find outfits by series genre and accessory category</p>
    </div>
    <a href="<?= url('/shop.php') ?>" class="btn btn-secondary btn-sm">All Categories</a>
  </div>
  <div class="grid category-grid" style="grid-template-columns:repeat(auto-fill,minmax(170px,1fr));gap:1rem;">
    <?php foreach ($categories as $cat): ?>
    <a href="<?= url('/shop.php?category=' . urlencode($cat['slug'])) ?>" class="card category-card" style="
      display:flex;flex-direction:column;align-items:center;justify-content:center;
      gap:0.75rem;padding:1.5rem 1rem;text-decoration:none;text-align:center;border-radius:var(--radius-sm);
    ">
      <span style="font-size:1.75rem;color:var(--accent-primary);"><?= getCategoryIcon($cat['slug']) ?></span>
      <span style="font-size:0.875rem;font-weight:600;color:var(--text-primary);"><?= htmlspecialchars($cat['name']) ?></span>
    </a>
    <?php endforeach; ?>
  </div>
</section>

<!-- ═══ FEATURED PRODUCTS ════════════════════════════════════ -->
<section style="margin-bottom:3.5rem;">
  <div class="section-header">
    <div>
      <h2 class="section-title"><i class="fas fa-star" style="color:var(--text-primary);"></i> Featured Costumes</h2>
      <p style="font-size:0.875rem;color:var(--text-muted);margin-top:0.2rem;">Handpicked outfits with verified craftsmanship ratings</p>
    </div>
    <a href="<?= url('/shop.php?featured=1') ?>" class="btn btn-secondary btn-sm">View All Featured</a>
  </div>
  <div class="products-grid">
    <?php foreach ($featured as $p): ?>
    <?php include __DIR__ . '/includes/product_card.php'; ?>
    <?php endforeach; ?>
  </div>
</section>

<!-- ═══ HOW IT WORKS ══════════════════════════════════════════ -->
<section class="how-it-works" style="margin-bottom:3.5rem;padding:2.75rem 2rem;background:#ffffff;border:1px solid var(--border-color);border-radius:var(--radius-card);box-shadow:var(--shadow-card);">
  <div style="text-align:center;max-width:600px;margin:0 auto 2.5rem;">
    <h2 class="section-title" style="justify-content:center;margin-bottom:0.4rem;">How Buying &amp; Renting Works</h2>
    <p style="font-size:0.9375rem;color:var(--text-muted);">Simple steps to get convention-ready with complete buyer protection</p>
  </div>
  <div class="grid grid-3" style="gap:2rem;">
    <?php
    $hiw = [
      ['fas fa-shopping-bag','Buy Handcrafted Costumes','Browse pieces from marketplace creators, choose an available size, and follow your order status from your account.', 'var(--text-primary)'],
      ['fas fa-calendar-check','Rent Costumes by the Day','Choose an available costume and rental dates, then manage your booking and return from your account.', 'var(--text-primary)'],
      ['fas fa-store','Create a Creator Store','Submit your store details for admin review. Once approved, you can publish products for sale or rent and manage customer orders.', 'var(--text-primary)'],
    ];
    foreach ($hiw as $i => [$icon,$title,$desc,$color]):
    ?>
    <div class="process-card" style="text-align:left;padding:1.5rem;background:var(--bg-mid);border-radius:var(--radius-sm);border:1px solid var(--border-color);">
      <div style="width:44px;height:44px;border-radius:var(--radius-xs);background:#ffffff;border:1px solid var(--border-color);display:inline-flex;align-items:center;justify-content:center;font-size:1.2rem;color:<?= $color ?>;margin-bottom:1rem;box-shadow:var(--shadow-sm);">
        <i class="<?= $icon ?>"></i>
      </div>
      <div style="font-size:0.75rem;font-weight:700;color:var(--text-muted);text-transform:uppercase;letter-spacing:0.05em;margin-bottom:0.25rem;">Step 0<?= $i+1 ?></div>
      <h3 style="font-size:1.05rem;font-weight:700;margin-bottom:0.5rem;color:var(--text-primary);"><?= $title ?></h3>
      <p style="color:var(--text-secondary);font-size:0.875rem;line-height:1.6;"><?= $desc ?></p>
    </div>
    <?php endforeach; ?>
  </div>
</section>

<!-- ═══ LATEST ARRIVALS ════════════════════════════════════════ -->
<section style="margin-bottom:3.5rem;">
  <div class="section-header">
    <div>
      <h2 class="section-title"><i class="fas fa-sparkles" style="color:var(--accent-primary);"></i> Latest Arrivals</h2>
      <p style="font-size:0.875rem;color:var(--text-muted);margin-top:0.2rem;">Recently cataloged costumes, wigs, and props</p>
    </div>
    <a href="<?= url('/shop.php?sort=newest') ?>" class="btn btn-secondary btn-sm">Browse Latest</a>
  </div>
  <div class="products-grid">
    <?php foreach ($latest as $p): ?>
    <?php include __DIR__ . '/includes/product_card.php'; ?>
    <?php endforeach; ?>
  </div>
</section>

<!-- ═══ FEATURED STORES ════════════════════════════════════════ -->
<section style="margin-bottom:3.5rem;">
  <div class="section-header">
    <div>
      <h2 class="section-title"><i class="fas fa-store" style="color:var(--accent-primary);"></i> Verified Independent Stores</h2>
      <p style="font-size:0.875rem;color:var(--text-muted);margin-top:0.2rem;">Official workshops and community cosplayers offering rentals</p>
    </div>
    <a href="<?= url('/stores.php') ?>" class="btn btn-secondary btn-sm">Explore All Stores</a>
  </div>
  <div class="grid grid-4" style="gap:1.25rem;">
    <?php foreach ($stores as $st): ?>
    <a href="<?= url('/store.php?slug=' . urlencode($st['store_slug'])) ?>" class="card p-0" style="
      display:block;overflow:hidden;text-decoration:none;border-radius:var(--radius-md);
    ">
      <!-- Banner -->
      <div style="height:88px;background:var(--bg-mid);position:relative;border-top-left-radius:11px;border-top-right-radius:11px;">
        <?php if ($st['banner_url']): ?>
        <img src="<?= htmlspecialchars($st['banner_url']) ?>" style="width:100%;height:100%;object-fit:cover;" alt="" loading="lazy">
        <?php endif; ?>
        <!-- Logo -->
        <div style="position:absolute;bottom:-18px;left:1rem;width:40px;height:40px;border-radius:var(--radius-xs);background:var(--accent-primary);border:2px solid #ffffff;display:flex;align-items:center;justify-content:center;font-size:1rem;font-weight:700;color:#fff;box-shadow:var(--shadow-sm);">
          <?php if (!empty($st['logo_url'])): ?><img src="<?= htmlspecialchars($st['logo_url']) ?>" alt="" style="width:100%;height:100%;object-fit:cover;border-radius:inherit;"><?php else: ?><?= strtoupper(substr($st['store_name'],0,1)) ?><?php endif; ?>
        </div>
        <?php if ($st['is_verified']): ?>
        <div style="position:absolute;top:0.5rem;right:0.5rem;background:#ffffff;color:var(--text-primary);padding:2px 8px;border-radius:var(--radius-xs);font-size:0.6875rem;font-weight:700;border:1px solid var(--border-color);box-shadow:var(--shadow-sm);">
          <i class="fas fa-check"></i> Verified
        </div>
        <?php endif; ?>
      </div>
      <div style="padding:1.5rem 1rem 1rem;">
        <h3 style="font-size:0.95rem;font-weight:700;color:var(--text-primary);margin-bottom:0.25rem;"><?= htmlspecialchars($st['store_name']) ?></h3>
        <div style="display:flex;align-items:center;gap:0.4rem;font-size:0.75rem;color:var(--text-muted);margin-bottom:0.5rem;">
          <span style="color:var(--text-primary);font-weight:600;"><i class="fas fa-star"></i> <?= number_format($st['rating'],1) ?></span>
          <span>&bull;</span>
          <span class="tabular-nums"><?= $st['product_count'] ?> costumes</span>
        </div>
        <p style="font-size:0.8125rem;color:var(--text-secondary);display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;line-height:1.45;">
          <?= htmlspecialchars($st['description'] ?? 'Quality cosplay costumes and accessories.') ?>
        </p>
      </div>
    </a>
    <?php endforeach; ?>
  </div>
</section>

<!-- ═══ RENTAL CONVENTION CTA ════════════════════════════════ -->
<section style="margin-bottom:3.5rem;padding:3rem 2rem;background:#ffffff;border:1px solid var(--border-color);border-radius:var(--radius-card);box-shadow:var(--shadow-card);text-align:center;">
  <div style="max-width:580px;margin:0 auto;">
    <div style="display:inline-flex;align-items:center;justify-content:center;width:52px;height:52px;border-radius:var(--radius-sm);background:var(--accent-primary-subtle);color:var(--accent-primary);font-size:1.5rem;margin-bottom:1.25rem;">
      <i class="fas fa-calendar-check"></i>
    </div>
    <h2 class="section-title" style="justify-content:center;font-size:1.75rem;margin-bottom:0.6rem;">
      Rent Costumes for Your Next Convention
    </h2>
    <p style="color:var(--text-secondary);font-size:0.9375rem;line-height:1.6;margin-bottom:1.75rem;">
      Save thousands on one-time convention outfits. Book your costume rental in advance, enjoy your event, and receive your security deposit back immediately upon return inspection.
    </p>
    <div style="display:flex;gap:0.75rem;justify-content:center;flex-wrap:wrap;">
      <a href="<?= url('/shop.php?type=rent') ?>" class="btn btn-primary btn-lg">
        <i class="fas fa-calendar-alt"></i> Browse Rental Costumes
      </a>
      <a href="<?= url('/rentals.php') ?>" class="btn btn-secondary btn-lg">
        <i class="fas fa-book-open"></i> Read Rental Terms
      </a>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
