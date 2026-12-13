<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
startSession();
requireLogin();

$user_id    = $_SESSION['user_id'];
$page_title = 'My Rentals';
$flash_error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cancel_rental') {
    requireCsrf();
    $rental_id = (int)($_POST['rental_id'] ?? 0);
    $conn->begin_transaction();
    try {
        $rental = db_query_one($conn,
            "SELECT rental_id,store_id,rental_status,payment_status FROM rentals
             WHERE rental_id=? AND user_id=? FOR UPDATE",
            'ii', [$rental_id, $user_id]);
        if (!$rental) throw new RuntimeException('Rental not found.');
        if (!in_array($rental['rental_status'], ['pending','confirmed'], true)) {
            throw new RuntimeException('This rental can no longer be canceled. Please contact the store.');
        }

        $items = db_query($conn, "SELECT product_id FROM rental_items WHERE rental_id=?", 'i', [$rental_id]);
        foreach ($items as $item) {
            db_execute($conn, "UPDATE products SET rental_stock=rental_stock+1 WHERE product_id=?", 'i', [(int)$item['product_id']]);
        }
        db_execute($conn, "UPDATE rentals SET rental_status='cancelled' WHERE rental_id=? AND user_id=?", 'ii', [$rental_id, $user_id]);

        if (in_array($rental['payment_status'], ['fully_paid','deposit_paid'], true)) {
            db_execute($conn, "UPDATE rentals SET payment_status='refunded' WHERE rental_id=?", 'i', [$rental_id]);
            db_execute($conn, "UPDATE payments SET status='refunded' WHERE reference_type='rental' AND reference_id=? AND status='completed'", 'i', [$rental_id]);
        }

        $owner = db_query_one($conn, "SELECT user_id FROM stores WHERE store_id=?", 'i', [(int)$rental['store_id']]);
        if ($owner) {
            db_execute($conn, "INSERT INTO notifications(user_id,title,message,type,link) VALUES(?,?,?,'rental',?)",
                'isss', [(int)$owner['user_id'], 'Rental canceled', "Customer canceled rental #{$rental_id}. The reserved stock has been released.", url('/seller/rentals.php')]);
        }
        db_execute($conn, "INSERT INTO notifications(user_id,title,message,type,link) VALUES(?,?,?,'rental',?)",
            'isss', [$user_id, 'Rental canceled', "Rental #{$rental_id} was canceled. Any demo payment has been marked refunded.", url('/rentals.php')]);

        $conn->commit();
        header('Location: ' . url('/rentals.php?canceled=1'));
        exit;
    } catch (Throwable $e) {
        $conn->rollback();
        $flash_error = $e instanceof RuntimeException ? $e->getMessage() : 'Could not cancel the rental.';
    }
}

$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = 10;
$offset = ($page - 1) * $per_page;
$rental_total = (int)(db_query_one($conn, "SELECT COUNT(*) AS total FROM rentals WHERE user_id=?", 'i', [$user_id])['total'] ?? 0);
$total_pages = max(1, (int)ceil($rental_total / $per_page));

$rentals = db_query($conn,
    "SELECT r.*, s.store_name,
            COUNT(ri.rental_item_id) AS item_count,
            MIN(ri.rental_start_date) AS earliest_start,
            MAX(ri.rental_end_date)   AS latest_end
     FROM rentals r
     JOIN stores s ON s.store_id=r.store_id
     LEFT JOIN rental_items ri ON ri.rental_id=r.rental_id
     WHERE r.user_id=?
     GROUP BY r.rental_id
     ORDER BY r.created_at DESC LIMIT ? OFFSET ?", 'iii', [$user_id, $per_page, $offset]);

require_once __DIR__ . '/includes/header.php';

$status_map = [
    'pending'   => 'status-pending',
    'confirmed' => 'status-confirmed',
    'active'    => 'status-active',
    'returned'  => 'status-returned',
    'overdue'   => 'status-overdue',
    'cancelled' => 'status-cancelled',
];
?>

<h1 class="page-title"><i class="fas fa-calendar-check"></i> My Rentals</h1>
<p class="page-subtitle">Track your cosplay costume rentals</p>

<?php if (!empty($_GET['canceled'])): ?><div class="alert alert-success"><i class="fas fa-check-circle"></i> Rental canceled. Any reserved stock has been released and a paid demo deposit is marked refunded.</div><?php endif; ?>
<?php if ($flash_error): ?><div class="alert alert-error"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($flash_error) ?></div><?php endif; ?>

<div style="margin-bottom:1.5rem;padding:0.9rem 1.25rem;background:var(--bg-mid);border:1px solid var(--border-color);border-radius:var(--radius-sm);">
  <strong style="color:var(--text-primary);"><i class="fas fa-info-circle"></i> Rental Reminder:</strong>
  <span style="color:var(--text-secondary);font-size:0.9rem;"> Return costumes on time and in original condition. Security deposits are refunded after inspection.</span>
</div>

<?php if (!$rentals): ?>
<div class="empty-state card">
  <span class="empty-icon"><i class="fas fa-calendar-check"></i></span>
  <h3>No Rentals Yet</h3>
  <p>Rent authentic cosplay costumes for your next convention or shoot!</p>
  <a href="<?= url('/shop.php?type=rent') ?>" class="btn btn-primary" style="margin-top:1rem;">Browse Rentals</a>
</div>
<?php else: ?>

<div style="display:flex;flex-direction:column;gap:1.25rem;">
  <?php foreach ($rentals as $r):
    $sc  = $status_map[$r['rental_status']] ?? 'status-pending';
    $now = strtotime('today');
    $due = strtotime($r['latest_end']);
    $days_left = (int)(($due - $now) / 86400);
    $overdue   = $r['rental_status'] === 'active' && $days_left < 0;
  ?>
  <div class="card">
    <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:1rem;margin-bottom:1rem;padding-bottom:0.75rem;border-bottom:1px solid var(--border-color);">
      <div>
        <span style="font-size:0.72rem;color:var(--text-muted);font-weight:700;letter-spacing:0.05em;">RENTAL ID</span>
        <div class="font-mono" style="font-weight:700;font-size:1rem;color:var(--text-primary);">#<?= $r['rental_id'] ?></div>
        <div style="font-size:0.8rem;color:var(--text-muted);margin-top:0.15rem;" class="tabular-nums"><?= date('M d, Y',strtotime($r['created_at'])) ?></div>
      </div>
      <div style="display:flex;gap:0.5rem;flex-wrap:wrap;align-items:center;">
        <?php if ($overdue): ?>
        <span class="status status-overdue"><i class="fas fa-exclamation-triangle"></i> Overdue</span>
        <?php else: ?>
        <span class="status <?= $sc ?>"><?= ucfirst($r['rental_status']) ?></span>
        <?php endif; ?>
        <span class="status <?= $r['payment_status']==='fully_paid'?'status-delivered':'status-pending' ?>">
          <?= ucwords(str_replace('_',' ',$r['payment_status'])) ?>
        </span>
      </div>
    </div>

    <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:1rem;margin-bottom:1rem;font-size:0.85rem;">
      <div>
        <div style="color:var(--text-muted);font-size:0.75rem;"><i class="fas fa-store"></i> Store</div>
        <div style="font-weight:600;color:var(--text-primary);margin-top:0.15rem;"><?= htmlspecialchars($r['store_name']) ?></div>
      </div>
      <div>
        <div style="color:var(--text-muted);font-size:0.75rem;"><i class="fas fa-calendar-alt"></i> Rental Period</div>
        <div style="font-weight:600;color:var(--text-primary);margin-top:0.15rem;" class="tabular-nums">
          <?= date('M d',strtotime($r['earliest_start'])) ?> → <?= date('M d, Y',strtotime($r['latest_end'])) ?>
        </div>
      </div>
      <div>
        <div style="color:var(--text-muted);font-size:0.75rem;"><i class="fas fa-shield-alt"></i> Deposit</div>
        <div style="font-weight:600;color:var(--text-primary);margin-top:0.15rem;" class="tabular-nums">₱<?= number_format($r['deposit_amount'],2) ?></div>
      </div>
    </div>

    <?php if ($r['rental_status'] === 'active'): ?>
    <div style="margin-bottom:1rem;padding:0.75rem 1rem;border-radius:var(--radius-sm);background:var(--bg-mid);border:1px solid <?= $overdue?'#09090b':'var(--border-color)' ?>;">
      <?php if ($overdue): ?>
      <span style="color:#09090b;font-weight:700;"><i class="fas fa-exclamation-circle"></i> OVERDUE by <?= abs($days_left) ?> day<?= abs($days_left)!==1?'s':'' ?>! Please return immediately.</span>
      <?php else: ?>
      <span style="color:var(--text-primary);font-weight:600;">
        <i class="fas fa-check-circle"></i> Due in <b><?= $days_left ?></b> day<?= $days_left!==1?'s':'' ?> (<?= date('M d, Y',strtotime($r['latest_end'])) ?>)
      </span>
      <?php endif; ?>
    </div>
    <?php endif; ?>

    <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:0.75rem;">
      <div style="font-size:0.85rem;color:var(--text-muted);">
        <?= $r['item_count'] ?> item<?= $r['item_count']!==1?'s':'' ?>
        · <?= ucwords(str_replace('_',' ',$r['payment_method'] ?? '')) ?>
      </div>
      <div style="display:flex;align-items:center;gap:0.75rem;">
        <div style="text-align:right;">
          <div style="font-size:0.75rem;color:var(--text-muted);font-weight:600;">Total</div>
          <div style="font-weight:800;font-size:1.25rem;color:var(--accent-primary);" class="tabular-nums">₱<?= number_format($r['total_amount']+$r['deposit_amount'],2) ?></div>
        </div>
        <?php if (in_array($r['rental_status'], ['pending','confirmed'], true)): ?>
        <form method="POST" action="<?= url('/rentals.php') ?>" onsubmit="return confirm('Cancel rental #<?= (int)$r['rental_id'] ?>?');" style="display:inline;">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="cancel_rental">
          <input type="hidden" name="rental_id" value="<?= (int)$r['rental_id'] ?>">
          <button type="submit" class="btn btn-outline btn-sm"><i class="fas fa-times"></i> Cancel</button>
        </form>
        <?php endif; ?>
        <button onclick="toggleRentalItems(<?= $r['rental_id'] ?>)" class="btn btn-outline btn-sm">
          <i class="fas fa-chevron-down" id="rchevron-<?= $r['rental_id'] ?>"></i> Details
        </button>
      </div>
    </div>

    <!-- Rental Items (collapsed) -->
    <div id="rental-items-<?= $r['rental_id'] ?>" style="display:none;margin-top:1rem;padding-top:1rem;border-top:1px solid var(--border-color);">
      <?php
      $ritems = db_query($conn,
          "SELECT ri.*, p.product_name, p.main_image, p.character_name,
                  (ri.daily_rate * ri.days_count) AS subtotal,
                  rr.condition_status, rr.inspection_notes, rr.damage_fee, rr.deposit_returned
           FROM rental_items ri
           JOIN products p ON p.product_id=ri.product_id
           LEFT JOIN return_records rr ON rr.rental_item_id=ri.rental_item_id
           WHERE ri.rental_id=?", 'i', [$r['rental_id']]);
      foreach ($ritems as $ri):
      ?>
      <div style="display:flex;gap:0.75rem;align-items:flex-start;padding:0.75rem 0;border-bottom:1px solid var(--border-color);">
        <div style="width:55px;height:68px;border-radius:calc(var(--radius-sm) - 2px);overflow:hidden;background:var(--bg-mid);border:1px solid var(--border-color);flex-shrink:0;">
          <img src="<?= htmlspecialchars($ri['main_image']??'https://picsum.photos/55/68') ?>"
               style="width:100%;height:100%;object-fit:cover;">
        </div>
        <div style="flex:1;">
          <div style="font-weight:600;font-size:0.9rem;color:var(--text-primary);"><?= htmlspecialchars($ri['product_name']) ?></div>
          <?php if ($ri['character_name']): ?>
          <div style="font-size:0.78rem;color:var(--text-secondary);font-weight:600;"><i class="fas fa-mask"></i> <?= htmlspecialchars($ri['character_name']) ?></div>
          <?php endif; ?>
          <?php if ($ri['selected_size']): ?><div style="font-size:0.82rem;color:var(--text-secondary);">Size: <?= htmlspecialchars($ri['selected_size']) ?></div><?php endif; ?>
          <div style="font-size:0.82rem;color:var(--text-secondary);margin-top:0.2rem;" class="tabular-nums">
            <i class="fas fa-calendar-alt"></i> <?= date('M d',strtotime($ri['rental_start_date'])) ?> → <?= date('M d, Y',strtotime($ri['rental_end_date'])) ?>
            (<?= $ri['days_count'] ?> days × ₱<?= number_format($ri['daily_rate'],2) ?>)
          </div>
          <?php if ($ri['condition_status']): ?>
          <div style="margin-top:0.3rem;font-size:0.8rem;color:var(--text-primary);font-weight:600;">
            <i class="fas fa-search"></i> Returned: <?= ucwords(str_replace('_',' ',$ri['condition_status'])) ?>
          </div>
          <?php if ($ri['inspection_notes']): ?>
          <div style="font-size:0.78rem;color:var(--text-muted);font-style:normal;">"<?= htmlspecialchars($ri['inspection_notes']) ?>"</div>
          <?php endif; ?>
          <?php if ($ri['damage_fee'] > 0): ?>
          <div style="font-size:0.8rem;color:var(--text-primary);font-weight:600;" class="tabular-nums"><i class="fas fa-exclamation-triangle"></i> Damage fee: ₱<?= number_format($ri['damage_fee'],2) ?></div>
          <?php endif; ?>
          <?php if ($ri['deposit_returned'] > 0): ?>
          <div style="font-size:0.8rem;color:var(--text-primary);" class="tabular-nums"><i class="fas fa-check-circle"></i> Deposit returned: ₱<?= number_format($ri['deposit_returned'],2) ?></div>
          <?php endif; ?>
          <?php endif; ?>
        </div>
        <div style="font-weight:700;color:var(--text-primary);font-size:0.92rem;text-align:right;" class="tabular-nums">
          ₱<?= number_format($ri['subtotal'],2) ?>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<script>
function toggleRentalItems(id) {
  const el = document.getElementById('rental-items-'+id);
  const ch = document.getElementById('rchevron-'+id);
  const vis = el.style.display !== 'none';
  el.style.display = vis ? 'none' : 'block';
  ch.className = vis ? 'fas fa-chevron-down' : 'fas fa-chevron-up';
}
</script>

<?php if ($total_pages > 1): ?><nav class="pagination" aria-label="Rental pages" style="justify-content:center;margin:1.5rem auto;">
  <?php for ($i=1; $i<=$total_pages; $i++): ?><a class="page-btn <?= $i===$page?'active':'' ?>" href="<?= url('/rentals.php?page='.$i) ?>"><?= $i ?></a><?php endfor; ?>
</nav><?php endif; ?>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
