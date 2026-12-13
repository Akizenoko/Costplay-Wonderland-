<?php
// Footer Component — Costplay Wonderland
?>
</div><!-- /main-content -->

<!-- Footer -->
<footer style="background:#ffffff; border-top:1px solid var(--border-color); padding:3.5rem 2rem 2rem; margin-top:4rem;">
  <div style="max-width:1200px; margin:0 auto;">
    <div class="grid grid-4" style="margin-bottom:2.5rem; gap:2rem;">
      <!-- Brand -->
      <div>
        <div style="display:flex;align-items:center;gap:0.75rem;margin-bottom:1rem;">
          <div style="width:38px;height:38px;border-radius:var(--radius-sm);background:var(--accent-primary);display:flex;align-items:center;justify-content:center;font-size:1.1rem;color:#fff;">
            <i class="fas fa-masks-theater"></i>
          </div>
          <div>
            <div style="font-weight:800;font-size:1rem;color:var(--text-primary);">Costplay Wonderland</div>
            <div style="font-size:0.75rem;color:var(--text-muted);">Authentic Cosplay &amp; Rentals</div>
          </div>
        </div>
        <p style="color:var(--text-secondary);font-size:0.875rem;line-height:1.6;">
          The premier cosplay e-commerce and costume rental platform. Discover screen-accurate costumes, armor, wigs, and props from verified makers.
        </p>
        <div style="display:flex;gap:0.5rem;margin-top:1.25rem;">
          <?php foreach(['fab fa-facebook-f','fab fa-instagram','fab fa-tiktok','fab fa-twitter'] as $icon): ?>
          <a href="#" style="width:34px;height:34px;border-radius:var(--radius-xs);background:var(--bg-mid);border:1px solid var(--border-color);display:inline-flex;align-items:center;justify-content:center;color:var(--text-secondary);font-size:0.875rem;transition:var(--transition);" onmouseover="this.style.background='var(--accent-primary)';this.style.color='#fff';this.style.borderColor='var(--accent-primary)'" onmouseout="this.style.background='var(--bg-mid)';this.style.color='var(--text-secondary)';this.style.borderColor='var(--border-color)'">
            <i class="<?= $icon ?>"></i>
          </a>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- Quick Links -->
      <div>
        <h4 style="font-size:0.875rem;font-weight:700;margin-bottom:1rem;color:var(--text-primary);letter-spacing:0.02em;">Explore Platform</h4>
        <?php foreach([
          ['fas fa-home','Marketplace Home','/home.php'],
          ['fas fa-sparkles','Welcome Page','/index.php'],
          ['fas fa-shopping-bag','Shop Costumes','/shop.php'],
          ['fas fa-store','Verified Stores','/stores.php'],
          ['fas fa-box','Order Tracking','/orders.php'],
          ['fas fa-calendar-check','Costume Rentals','/rentals.php'],
        ] as [$icon,$label,$href]): ?>
        <a href="<?= url($href) ?>" style="display:flex;align-items:center;gap:0.6rem;color:var(--text-secondary);font-size:0.875rem;padding:0.35rem 0;text-decoration:none;transition:var(--transition);" onmouseover="this.style.color='var(--accent-primary)'" onmouseout="this.style.color='var(--text-secondary)'">
          <i class="<?= $icon ?>" style="width:16px;color:var(--text-muted);font-size:0.8rem;"></i> <?= $label ?>
        </a>
        <?php endforeach; ?>
      </div>

      <!-- For Sellers -->
      <div>
        <h4 style="font-size:0.875rem;font-weight:700;margin-bottom:1rem;color:var(--text-primary);letter-spacing:0.02em;">For Creators</h4>
        <?php
        $creator_store_href = match ($user['role'] ?? 'guest') {
          'seller' => '/seller/dashboard.php',
          'customer' => '/open-store.php',
          'admin', 'super_admin' => '/admin/dashboard.php',
          default => '/register.php?role=seller',
        };
        $creator_store_label = ($user['role'] ?? '') === 'seller' ? 'Manage Store' : 'Open a Store';
        $creator_seller_href = match ($user['role'] ?? 'guest') {
          'seller' => '/seller/dashboard.php',
          'customer' => '/open-store.php',
          'admin', 'super_admin' => '/admin/stores.php',
          default => '/register.php?role=seller',
        };
        $creator_products_href = match ($user['role'] ?? 'guest') {
          'seller' => '/seller/products.php',
          'customer' => '/open-store.php',
          'admin', 'super_admin' => '/admin/products.php',
          default => '/register.php?role=seller',
        };
        foreach([
          ['fas fa-store',$creator_store_label,$creator_store_href],
          ['fas fa-chart-line',($user['role'] ?? '') === 'seller' ? 'Seller Dashboard' : 'Start Selling',$creator_seller_href],
          ['fas fa-tshirt',($user['role'] ?? '') === 'seller' ? 'List Costumes' : 'Seller Tools',$creator_products_href],
          ['fas fa-book-open','Maker Guide','#'],
          ['fas fa-headset','Creator Support','#'],
        ] as [$icon,$label,$href]): ?>
        <a href="<?= url($href) ?>" style="display:flex;align-items:center;gap:0.6rem;color:var(--text-secondary);font-size:0.875rem;padding:0.35rem 0;text-decoration:none;transition:var(--transition);" onmouseover="this.style.color='var(--accent-primary)'" onmouseout="this.style.color='var(--text-secondary)'">
          <i class="<?= $icon ?>" style="width:16px;color:var(--text-muted);font-size:0.8rem;"></i> <?= $label ?>
        </a>
        <?php endforeach; ?>
      </div>

      <!-- Rental Info -->
      <div>
        <h4 style="font-size:0.875rem;font-weight:700;margin-bottom:1rem;color:var(--text-primary);letter-spacing:0.02em;">Rental Standards</h4>
        <div style="background:var(--bg-mid);border:1px solid var(--border-color);border-radius:var(--radius-sm);padding:1rem;font-size:0.8125rem;color:var(--text-secondary);line-height:1.7;">
          <div style="display:flex;align-items:center;gap:0.5rem;margin-bottom:0.25rem;"><i class="fas fa-check" style="color:var(--text-primary);"></i> Return promptly by due date</div>
          <div style="display:flex;align-items:center;gap:0.5rem;margin-bottom:0.25rem;"><i class="fas fa-check" style="color:var(--text-primary);"></i> Cleaned and odor-free storage</div>
          <div style="display:flex;align-items:center;gap:0.5rem;margin-bottom:0.25rem;"><i class="fas fa-check" style="color:var(--text-primary);"></i> Full security deposit refund on return</div>
          <div style="display:flex;align-items:center;gap:0.5rem;"><i class="fas fa-shield-alt" style="color:var(--text-primary);"></i> Verified buyer &amp; renter protection</div>
        </div>
      </div>
    </div>

    <!-- Bottom Bar -->
    <div style="border-top:1px solid var(--border-color); padding-top:1.5rem; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:1rem;">
      <div style="color:var(--text-muted);font-size:0.8125rem;">
        © <?= date('Y') ?> Costplay Wonderland. All rights reserved.
      </div>
      <div style="display:flex;gap:1.25rem;">
        <?php foreach(['Privacy Policy','Terms of Service','Rental Agreement'] as $link): ?>
        <a href="#" style="color:var(--text-muted);font-size:0.8125rem;text-decoration:none;" onmouseover="this.style.color='var(--accent-primary)'" onmouseout="this.style.color='var(--text-muted)'"><?= $link ?></a>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</footer>

<!-- Toast Container -->
<div id="toast-container"></div>

<!-- Scripts -->
<script src="<?= url('/assets/js/main.js') ?>?v=<?= filemtime(__DIR__ . '/../assets/js/main.js') ?: 1 ?>"></script>
<?php if (isset($extra_js)): ?>
  <?php foreach ((array)$extra_js as $js): ?>
  <script src="<?= url($js) ?>"></script>
  <?php endforeach; ?>
<?php endif; ?>

</body>
</html>
