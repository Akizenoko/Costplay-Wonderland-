<?php
// ─────────────────────────────────────────────────────────────
// Sidebar Component — Costplay Wonderland
// Role-based navigation items
// ─────────────────────────────────────────────────────────────
if (!function_exists('startSession')) {
    require_once __DIR__ . '/auth.php';
}
startSession();

$user     = getCurrentUser();
$role     = $user['role'] ?? 'guest';
$cur_path = $_SERVER['PHP_SELF'];
$chat_unread_count = 0;
if (in_array($role, ['customer', 'seller'], true) && isset($conn) && $user) {
    if ($role === 'seller') {
        $unread = db_query_one($conn,
            "SELECT COUNT(*) AS total FROM order_messages om JOIN orders o ON o.order_id=om.order_id WHERE o.store_id=? AND om.sender_id<>? AND om.read_at IS NULL",
            'ii', [(int)($_SESSION['store_id'] ?? 0), (int)$user['user_id']]
        );
    } else {
        $unread = db_query_one($conn,
            "SELECT COUNT(*) AS total FROM order_messages om JOIN orders o ON o.order_id=om.order_id WHERE o.user_id=? AND om.sender_id<>? AND om.read_at IS NULL",
            'ii', [(int)$user['user_id'], (int)$user['user_id']]
        );
    }
    $support_unread = db_query_one($conn,
        "SELECT COUNT(*) AS total FROM support_messages sm JOIN support_conversations sc ON sc.conversation_id=sm.conversation_id WHERE sc.customer_id=? AND sm.sender_id<>? AND sm.read_at IS NULL",
        'ii', [(int)$user['user_id'], (int)$user['user_id']]
    );
    $chat_unread_count = (int)($unread['total'] ?? 0) + (int)($support_unread['total'] ?? 0);
} elseif (in_array($role, ['admin', 'super_admin'], true) && isset($conn) && $user) {
    $unread = db_query_one($conn,
        "SELECT COUNT(*) AS total FROM support_messages sm JOIN support_conversations sc ON sc.conversation_id=sm.conversation_id WHERE sm.sender_id<>? AND sm.read_at IS NULL",
        'i', [(int)$user['user_id']]
    );
    $chat_unread_count = (int)($unread['total'] ?? 0);
}

if (!function_exists('nav_active')) {
    function nav_active(string $file): string {
        global $cur_path;
        return str_ends_with($cur_path, $file) ? 'active' : '';
    }
}

if (!function_exists('nav_active_dir')) {
    function nav_active_dir(string $dir): string {
        global $cur_path;
        return str_contains($cur_path, $dir) ? 'active' : '';
    }
}
?>
<div id="sidebar-overlay" class="sidebar-overlay"></div>

<aside id="sidebar" class="sidebar">
  <!-- Logo -->
  <div class="sidebar-logo">
    <div class="sidebar-logo-icon">
      <i class="fas fa-masks-theater" style="color:#fff; font-size:1.1rem;"></i>
    </div>
    <div class="sidebar-logo-text">
      <span class="logo-title">Costplay</span>
      <span class="logo-sub">Wonderland</span>
    </div>
    <button class="burger-btn" id="burger-btn" title="Toggle Sidebar"><i class="fas fa-bars"></i></button>
  </div>

  <!-- Navigation -->
  <nav class="sidebar-nav">

    <!-- Main -->
    <div class="nav-section-label">Main</div>

    <a href="<?= url('/home.php') ?>" class="nav-item <?= nav_active('home.php') ?>">
      <span class="nav-icon"><i class="fas fa-home"></i></span>
      <span class="nav-label">Home</span>
    </a>

    <a href="<?= url('/shop.php') ?>" class="nav-item <?= nav_active('shop.php') ?>">
      <span class="nav-icon"><i class="fas fa-shopping-bag"></i></span>
      <span class="nav-label">Shop</span>
    </a>

    <a href="<?= url('/stores.php') ?>" class="nav-item <?= nav_active('stores.php') ?>">
      <span class="nav-icon"><i class="fas fa-store"></i></span>
      <span class="nav-label">Stores</span>
    </a>

    <?php if ($role === 'guest'): ?>
    <!-- Guest -->
    <div class="nav-section-label">Account</div>

    <a href="<?= url('/login.php') ?>" class="nav-item <?= nav_active('login.php') ?>">
      <span class="nav-icon"><i class="fas fa-sign-in-alt"></i></span>
      <span class="nav-label">Login</span>
    </a>
    <a href="<?= url('/register.php') ?>" class="nav-item <?= nav_active('register.php') ?>">
      <span class="nav-icon"><i class="fas fa-user-plus"></i></span>
      <span class="nav-label">Register</span>
    </a>

    <?php elseif ($role === 'customer'): ?>
    <!-- Customer -->
    <div class="nav-section-label">Shopping</div>

    <a href="<?= url('/cart.php') ?>" class="nav-item <?= nav_active('cart.php') ?>">
      <span class="nav-icon"><i class="fas fa-shopping-cart"></i></span>
      <span class="nav-label">My Cart</span>
      <?php
        global $conn;
        if (isset($conn)) {
            $cnt = getCartCount($conn);
            if ($cnt > 0) echo "<span class='nav-badge'>{$cnt}</span>";
        }
      ?>
    </a>

    <a href="<?= url('/orders.php') ?>" class="nav-item <?= nav_active('orders.php') ?>">
      <span class="nav-icon"><i class="fas fa-box"></i></span>
      <span class="nav-label">My Orders</span>
    </a>

    <a href="<?= url('/chat.php') ?>" class="nav-item chat-nav-item <?= nav_active('chat.php') ?>">
      <span class="nav-icon"><i class="fas fa-comments"></i></span>
      <span class="nav-label">Chats</span>
      <?php if ($chat_unread_count > 0): ?><span class="nav-badge chat-unread-badge" aria-label="<?= $chat_unread_count ?> unread messages"><?= min($chat_unread_count, 99) ?><?= $chat_unread_count > 99 ? '+' : '' ?></span><?php endif; ?>
    </a>

    <a href="<?= url('/rentals.php') ?>" class="nav-item <?= nav_active('rentals.php') ?>">
      <span class="nav-icon"><i class="fas fa-calendar-check"></i></span>
      <span class="nav-label">My Rentals</span>
    </a>

    <a href="<?= url('/wishlist.php') ?>" class="nav-item <?= nav_active('wishlist.php') ?>">
      <span class="nav-icon"><i class="fas fa-heart"></i></span>
      <span class="nav-label">Wishlist</span>
    </a>

    <div class="nav-section-label">Account</div>
    <a href="<?= url('/profile.php') ?>" class="nav-item <?= nav_active('profile.php') ?>">
      <span class="nav-icon"><i class="fas fa-user"></i></span>
      <span class="nav-label">Profile</span>
    </a>
    <a href="<?= url('/my-reports.php') ?>" class="nav-item <?= nav_active('my-reports.php') ?>">
      <span class="nav-icon"><i class="fas fa-flag"></i></span>
      <span class="nav-label">My Reports</span>
    </a>

    <?php elseif ($role === 'seller'): ?>
    <!-- Seller -->
    <div class="nav-section-label">My Store</div>

    <a href="<?= url('/seller/dashboard.php') ?>" class="nav-item <?= nav_active('dashboard.php') ?>">
      <span class="nav-icon"><i class="fas fa-chart-line"></i></span>
      <span class="nav-label">Dashboard</span>
    </a>
    <a href="<?= url('/seller/products.php') ?>" class="nav-item <?= nav_active_dir('/seller/products') ?>">
      <span class="nav-icon"><i class="fas fa-tshirt"></i></span>
      <span class="nav-label">My Products</span>
    </a>
    <a href="<?= url('/seller/orders.php') ?>" class="nav-item <?= nav_active_dir('/seller/orders') ?>">
      <span class="nav-icon"><i class="fas fa-boxes"></i></span>
      <span class="nav-label">Store Orders</span>
    </a>
    <a href="<?= url('/chat.php') ?>" class="nav-item chat-nav-item <?= nav_active('chat.php') ?>">
      <span class="nav-icon"><i class="fas fa-comments"></i></span>
      <span class="nav-label">Chats</span>
      <?php if ($chat_unread_count > 0): ?><span class="nav-badge chat-unread-badge" aria-label="<?= $chat_unread_count ?> unread messages"><?= min($chat_unread_count, 99) ?><?= $chat_unread_count > 99 ? '+' : '' ?></span><?php endif; ?>
    </a>
    <a href="<?= url('/seller/rentals.php') ?>" class="nav-item <?= nav_active_dir('/seller/rentals') ?>">
      <span class="nav-icon"><i class="fas fa-calendar-alt"></i></span>
      <span class="nav-label">Store Rentals</span>
    </a>
    <a href="<?= url('/seller/store-settings.php') ?>" class="nav-item <?= nav_active('store-settings.php') ?>">
      <span class="nav-icon"><i class="fas fa-cog"></i></span>
      <span class="nav-label">Store Settings</span>
    </a>

    <div class="nav-section-label">Browsing</div>
    <a href="<?= url('/cart.php') ?>" class="nav-item <?= nav_active('cart.php') ?>">
      <span class="nav-icon"><i class="fas fa-shopping-cart"></i></span>
      <span class="nav-label">My Cart</span>
    </a>
    <a href="<?= url('/orders.php') ?>" class="nav-item">
      <span class="nav-icon"><i class="fas fa-receipt"></i></span>
      <span class="nav-label">My Purchases</span>
    </a>

    <div class="nav-section-label">Account</div>
    <a href="<?= url('/profile.php') ?>" class="nav-item <?= nav_active('profile.php') ?>">
      <span class="nav-icon"><i class="fas fa-user"></i></span>
      <span class="nav-label">Profile</span>
    </a>
    <a href="<?= url('/my-reports.php') ?>" class="nav-item <?= nav_active('my-reports.php') ?>">
      <span class="nav-icon"><i class="fas fa-flag"></i></span>
      <span class="nav-label">My Reports</span>
    </a>

    <?php elseif ($role === 'admin' || $role === 'super_admin'): ?>
    <!-- Admin / Super Admin -->
    <div class="nav-section-label">Administration</div>

    <a href="<?= url('/admin/dashboard.php') ?>" class="nav-item <?= nav_active('dashboard.php') ?>">
      <span class="nav-icon"><i class="fas fa-chart-line"></i></span>
      <span class="nav-label">Dashboard</span>
    </a>
    <a href="<?= url('/admin/users.php') ?>" class="nav-item <?= nav_active('users.php') ?>">
      <span class="nav-icon"><i class="fas fa-users"></i></span>
      <span class="nav-label">Users</span>
    </a>
    <a href="<?= url('/admin/reports.php') ?>" class="nav-item <?= nav_active('reports.php') ?>">
      <span class="nav-icon"><i class="fas fa-flag"></i></span>
      <span class="nav-label">Reports</span>
    </a>
    <a href="<?= url('/chat.php') ?>" class="nav-item chat-nav-item <?= nav_active('chat.php') ?>">
      <span class="nav-icon"><i class="fas fa-headset"></i></span>
      <span class="nav-label">Customer Support</span>
      <?php if ($chat_unread_count > 0): ?><span class="nav-badge chat-unread-badge" aria-label="<?= $chat_unread_count ?> unread support messages"><?= min($chat_unread_count, 99) ?><?= $chat_unread_count > 99 ? '+' : '' ?></span><?php endif; ?>
    </a>
    <a href="<?= url('/admin/stores.php') ?>" class="nav-item <?= nav_active_dir('/admin/stores') ?>">
      <span class="nav-icon"><i class="fas fa-store"></i></span>
      <span class="nav-label">Stores</span>
    </a>
    <a href="<?= url('/admin/products.php') ?>" class="nav-item <?= nav_active_dir('/admin/products') ?>">
      <span class="nav-icon"><i class="fas fa-tshirt"></i></span>
      <span class="nav-label">Products</span>
    </a>
    <a href="<?= url('/admin/catalog-options.php') ?>" class="nav-item <?= nav_active('catalog-options.php') ?>">
      <span class="nav-icon"><i class="fas fa-list"></i></span>
      <span class="nav-label">Catalog Options</span>
    </a>
    <a href="<?= url('/admin/orders.php') ?>" class="nav-item <?= nav_active_dir('/admin/orders') ?>">
      <span class="nav-icon"><i class="fas fa-boxes"></i></span>
      <span class="nav-label">Orders</span>
    </a>
    <a href="<?= url('/admin/rentals.php') ?>" class="nav-item <?= nav_active_dir('/admin/rentals') ?>">
      <span class="nav-icon"><i class="fas fa-calendar-check"></i></span>
      <span class="nav-label">Rentals</span>
    </a>
    <a href="<?= url('/admin/returns.php') ?>" class="nav-item <?= nav_active_dir('/admin/returns') ?>">
      <span class="nav-icon"><i class="fas fa-undo"></i></span>
      <span class="nav-label">Return Records</span>
    </a>

    <?php if ($role === 'super_admin'): ?>
    <div class="nav-section-label">System</div>
    <a href="<?= url('/admin/settings.php') ?>" class="nav-item <?= nav_active('settings.php') ?>">
      <span class="nav-icon"><i class="fas fa-cog"></i></span>
      <span class="nav-label">Settings</span>
    </a>
    <a href="<?= url('/admin/logs.php') ?>" class="nav-item <?= nav_active('logs.php') ?>">
      <span class="nav-icon"><i class="fas fa-clipboard-list"></i></span>
      <span class="nav-label">Activity Logs</span>
    </a>
    <?php endif; ?>

    <?php endif; ?>

  </nav><!-- /sidebar-nav -->

  <!-- Sidebar Footer -->
  <div class="sidebar-footer">
    <?php if ($user): ?>
    <div class="nav-item" style="cursor:default; margin-bottom: 0.4rem;">
      <span class="nav-icon">
        <div style="width:28px;height:28px;border-radius:var(--radius-xs);background:var(--accent-primary);display:flex;align-items:center;justify-content:center;font-size:0.75rem;font-weight:700;color:#fff;overflow:hidden;">
          <?php if (!empty($user['avatar'])): ?><img src="<?= htmlspecialchars($user['avatar']) ?>" alt="Profile picture" style="width:100%;height:100%;object-fit:cover;"><?php else: ?><?= strtoupper(substr($user['username'], 0, 1)) ?><?php endif; ?>
        </div>
      </span>
      <div class="nav-label" style="line-height:1.2; overflow:hidden;">
        <div style="font-weight:700;font-size:0.85rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= htmlspecialchars($user['username']) ?></div>
        <div style="font-size:0.68rem;color:var(--text-muted);text-transform:capitalize;"><?= str_replace('_', ' ', $user['role']) ?></div>
      </div>
    </div>
    <a href="<?= url('/logout.php') ?>" class="nav-item" style="color:var(--text-muted);" data-logout-confirm>
      <span class="nav-icon"><i class="fas fa-sign-out-alt"></i></span>
      <span class="nav-label">Logout</span>
    </a>
    <?php else: ?>
    <a href="<?= url('/index.php') ?>" class="nav-item">
      <span class="nav-icon"><i class="fas fa-arrow-left"></i></span>
      <span class="nav-label">Go back</span>
    </a>
    <?php endif; ?>
  </div>

</aside>
