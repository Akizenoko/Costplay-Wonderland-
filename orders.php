<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
startSession();
requireLogin();

$user_id    = $_SESSION['user_id'];
$page_title = 'My Orders';
$action_error = '';
$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = 10;
$offset = ($page - 1) * $per_page;
$total_orders = (int)(db_query_one($conn, "SELECT COUNT(*) AS n FROM orders WHERE user_id=?", 'i', [$user_id])['n'] ?? 0);
$total_pages = max(1, (int)ceil($total_orders / $per_page));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cancel_order') {
    requireCsrf();
    $cancel_id = (int)($_POST['order_id'] ?? 0);
    $conn->begin_transaction();
    try {
        $cancel_order = db_query_one($conn,
            "SELECT order_id, store_id, total_amount, order_status, payment_status
             FROM orders WHERE order_id=? AND user_id=? FOR UPDATE",
            'ii', [$cancel_id, $user_id]
        );
        if (!$cancel_order || in_array($cancel_order['order_status'], ['delivered', 'cancelled', 'refunded'], true)) {
            throw new RuntimeException('This order can no longer be canceled.');
        }

        $fee_applies = in_array($cancel_order['order_status'], ['processing', 'shipped'], true);
        $cancellation_fee = $fee_applies ? round((float)$cancel_order['total_amount'] * 0.05, 2) : 0.00;
        if (!in_array($cancel_order['order_status'], ['shipped'], true)) {
            $cancel_items = db_query($conn, "SELECT product_id, selected_size, quantity FROM order_items WHERE order_id=?", 'i', [$cancel_id]);
            foreach ($cancel_items as $cancel_item) {
                if ($cancel_item['selected_size'] !== null) {
                    db_execute($conn, "UPDATE product_size_options SET stock_quantity=stock_quantity+? WHERE product_id=? AND size_label=?", 'iis', [(int)$cancel_item['quantity'], (int)$cancel_item['product_id'], $cancel_item['selected_size']]);
                } else {
                    db_execute($conn, "UPDATE products SET stock_quantity=stock_quantity+? WHERE product_id=?", 'ii', [(int)$cancel_item['quantity'], (int)$cancel_item['product_id']]);
                }
            }
        }
        $fee_note = $fee_applies ? ' Cancellation fee: PHP ' . number_format($cancellation_fee, 2) . '.' : ' No cancellation fee; order had not entered processing.';
        db_execute($conn, "UPDATE orders SET order_status='cancelled', cancellation_fee=?, notes=CONCAT(COALESCE(notes,''), ?) WHERE order_id=?", 'dsi', [$cancellation_fee, "\nCanceled by customer." . $fee_note, $cancel_id]);

        // Close out any captured demo payment so the order's payment state
        // matches its cancelled state.
        if ($cancel_order['payment_status'] === 'paid') {
            db_execute($conn, "UPDATE orders SET payment_status='refunded' WHERE order_id=?", 'i', [$cancel_id]);
            db_execute($conn, "UPDATE payments SET status='refunded' WHERE reference_type='order' AND reference_id=? AND status='completed'", 'i', [$cancel_id]);
        }

        $store_owner = db_query_one($conn, "SELECT user_id FROM stores WHERE store_id=?", 'i', [(int)$cancel_order['store_id']]);
        if ($store_owner) {
            $refund_note = $cancel_order['payment_status'] === 'paid'
                ? ' The captured demo payment has been marked refunded' . ($fee_applies ? ', with the PHP ' . number_format($cancellation_fee, 2) . ' cancellation fee retained.' : '.')
                : ($fee_applies ? ' A PHP ' . number_format($cancellation_fee, 2) . ' cancellation fee applies.' : ' No cancellation fee applies because the order had not entered processing.');
            db_execute($conn, "INSERT INTO notifications (user_id,title,message,type,link) VALUES (?,?,?,'order',?)", 'isss', [
                (int)$store_owner['user_id'], 'Order canceled', "Customer canceled order #$cancel_id.$refund_note", url('/seller/orders.php')
            ]);
        }
        $conn->commit();
        header('Location: ' . url('/orders.php?canceled=1'));
        exit;
    } catch (Throwable $e) {
        $conn->rollback();
        $action_error = $e instanceof RuntimeException ? $e->getMessage() : 'Could not cancel the order. Please try again.';
    }
}

$orders = db_query($conn,
    "SELECT o.*, s.store_name, s.store_slug,
            COUNT(oi.order_item_id) AS item_count
     FROM orders o
     JOIN stores s ON s.store_id=o.store_id
     LEFT JOIN order_items oi ON oi.order_id=o.order_id
     WHERE o.user_id=?
     GROUP BY o.order_id
     ORDER BY o.created_at DESC LIMIT ? OFFSET ?", 'iii', [$user_id, $per_page, $offset]);

require_once __DIR__ . '/includes/header.php';

$status_map = [
    'pending'    => 'status-pending',
    'confirmed'  => 'status-confirmed',
    'processing' => 'status-confirmed',
    'shipped'    => 'status-shipped',
    'delivered'  => 'status-delivered',
    'cancelled'  => 'status-cancelled',
    'refunded'   => 'status-cancelled',
];
?>

<h1 class="page-title"><i class="fas fa-box"></i> My Orders</h1>
<p class="page-subtitle">Track your cosplay purchases</p>
<?php if (!empty($_GET['placed'])): ?>
<div class="alert alert-success"><i class="fas fa-check-circle"></i> Your order has been placed successfully! You can track its status on this page.</div>
<?php endif; ?>
<?php if (($_GET['paid'] ?? '') === 'demo'): ?><div class="alert alert-success"><i class="fas fa-circle-check"></i> Demo payment successful. Your payment status is marked paid; no money was charged. A payment confirmation is also in your notifications.</div><?php endif; ?>
<?php if (!empty($_GET['canceled'])): ?><div class="alert alert-success">Order canceled. Any applicable cancellation fee was recorded, and any captured demo payment is marked refunded.</div><?php endif; ?>
<?php if ($action_error): ?><div class="alert alert-error"><?= htmlspecialchars($action_error) ?></div><?php endif; ?>

<?php if (!$orders): ?>
<div class="empty-state card">
  <span class="empty-icon"><i class="fas fa-box"></i></span>
  <h3>No Orders Yet</h3>
  <p>Your purchased cosplay costumes will appear here.</p>
  <a href="<?= url('/shop.php') ?>" class="btn btn-primary" style="margin-top:1rem;">Start Shopping</a>
</div>
<?php else: ?>

<div style="display:flex;flex-direction:column;gap:1.25rem;">
  <?php foreach ($orders as $order):
    $sc = $status_map[$order['order_status']] ?? 'status-pending';
    $ps = $order['payment_status'];
  ?>
  <div class="card">
    <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:1rem;margin-bottom:1rem;padding-bottom:0.75rem;border-bottom:1px solid var(--border-color);">
      <div>
        <span style="font-size:0.72rem;color:var(--text-muted);font-weight:700;letter-spacing:0.05em;">ORDER ID</span>
        <div class="font-mono" style="font-weight:700;font-size:1rem;color:var(--text-primary);">#<?= $order['order_id'] ?></div>
        <div style="font-size:0.8rem;color:var(--text-muted);margin-top:0.15rem;" class="tabular-nums"><?= date('M d, Y · h:i A',strtotime($order['created_at'])) ?></div>
      </div>
      <div style="display:flex;gap:0.5rem;flex-wrap:wrap;align-items:center;">
        <span class="status <?= $sc ?>"><?= ucfirst($order['order_status']) ?></span>
        <span class="status <?= $ps==='paid'?'status-delivered':'status-pending' ?>">
          <?= ucfirst($ps) ?>
        </span>
      </div>
    </div>

    <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:1rem;">
      <div style="display:flex;flex-direction:column;gap:0.35rem;">
        <div style="font-size:0.88rem;color:var(--text-secondary);">
          <i class="fas fa-store" style="color:var(--accent-primary);margin-right:0.3rem;"></i> <strong><?= htmlspecialchars($order['store_name']) ?></strong>
        </div>
        <div style="font-size:0.85rem;color:var(--text-muted);">
          <i class="fas fa-box" style="margin-right:0.3rem;"></i> <?= $order['item_count'] ?> item<?= $order['item_count']!==1?'s':'' ?>
        </div>
        <?php if ($order['payment_method']): ?>
        <div style="font-size:0.82rem;color:var(--text-muted);">
          <i class="fas fa-wallet" style="margin-right:0.3rem;"></i> <?= ucwords(str_replace('_',' ',$order['payment_method'])) ?>
        </div>
        <?php endif; ?>
        <?php if ($order['order_status'] === 'cancelled'): ?>
        <div class="form-hint"><?= (float)$order['cancellation_fee'] > 0 ? 'Cancellation fee: ₱' . number_format((float)$order['cancellation_fee'], 2) . ($order['payment_status'] === 'paid' ? '. Any refund is processed separately, minus this fee.' : '') : 'No cancellation fee applied.' ?></div>
        <?php endif; ?>
      </div>
      <div style="text-align:right;">
        <div style="font-size:0.75rem;color:var(--text-muted);font-weight:600;">Total</div>
        <div style="font-size:1.25rem;font-weight:800;color:var(--accent-primary);" class="tabular-nums">
          ₱<?= number_format($order['total_amount'],2) ?>
        </div>
        <button onclick="toggleOrderItems(<?= $order['order_id'] ?>)"
          class="btn btn-outline btn-sm" style="margin-top:0.5rem;font-size:0.78rem;">
          <i class="fas fa-chevron-down" id="chevron-<?= $order['order_id'] ?>"></i> View Items
        </button>
        <div class="order-action-buttons">
          <a href="<?= url('/chat.php?order_id=' . (int)$order['order_id']) ?>" class="btn btn-outline btn-sm" style="margin-top:.5rem;"><i class="fas fa-comments"></i> Chat with seller</a>
          <?php if (!in_array($order['order_status'], ['delivered', 'cancelled', 'refunded'], true)): ?>
          <button type="button" class="btn btn-outline btn-sm js-cancel-order" style="margin-top:.5rem;"
            data-order-id="<?= (int)$order['order_id'] ?>"
            data-fee="<?= number_format(in_array($order['order_status'], ['processing', 'shipped'], true) ? (float)$order['total_amount'] * 0.05 : 0, 2, '.', '') ?>"
            data-paid="<?= $order['payment_status'] === 'paid' ? '1' : '0' ?>"
            data-shipped="<?= $order['order_status'] === 'shipped' ? '1' : '0' ?>">
            <i class="fas fa-times"></i> Cancel order
          </button>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <!-- Order Items (collapsed) -->
    <div id="order-items-<?= $order['order_id'] ?>" style="display:none;margin-top:1rem;padding-top:1rem;border-top:1px solid var(--border-color);">
      <?php
      $items = db_query($conn,
          "SELECT oi.*, p.product_name, p.main_image, p.character_name
           FROM order_items oi JOIN products p ON p.product_id=oi.product_id
           WHERE oi.order_id=?", 'i', [$order['order_id']]);
      foreach ($items as $item):
      ?>
      <div style="display:flex;gap:0.75rem;align-items:center;padding:0.6rem 0;border-bottom:1px solid var(--border-color);">
        <div style="width:50px;height:60px;border-radius:calc(var(--radius-sm) - 2px);overflow:hidden;background:var(--bg-mid);border:1px solid var(--border-color);flex-shrink:0;">
          <img src="<?= htmlspecialchars($item['main_image']??'https://picsum.photos/50/60') ?>"
               style="width:100%;height:100%;object-fit:cover;">
        </div>
        <div style="flex:1;">
          <div style="font-size:0.9rem;font-weight:600;color:var(--text-primary);"><?= htmlspecialchars($item['product_name']) ?></div>
          <?php if ($item['character_name']): ?>
          <div style="font-size:0.78rem;color:var(--accent-primary);font-weight:600;"><i class="fas fa-mask"></i> <?= htmlspecialchars($item['character_name']) ?></div>
          <?php endif; ?>
          <?php if ($item['selected_size']): ?><div style="font-size:0.8rem;color:var(--text-secondary);">Size: <?= htmlspecialchars($item['selected_size']) ?></div><?php endif; ?>
          <div style="font-size:0.8rem;color:var(--text-muted);" class="tabular-nums">Qty: <?= $item['quantity'] ?></div>
        </div>
        <div style="font-weight:700;color:var(--text-primary);font-size:0.92rem;" class="tabular-nums">
          ₱<?= number_format($item['unit_price']*$item['quantity'],2) ?>
        </div>
      </div>
      <?php endforeach; ?>
    </div>

  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($total_pages > 1): ?><nav class="pagination" aria-label="Order pages" style="justify-content:center;margin:1.5rem auto;">
  <?php for ($i=1; $i<=$total_pages; $i++): ?><a class="page-btn <?= $i===$page?'active':'' ?>" href="<?= url('/orders.php?page='.$i) ?>"><?= $i ?></a><?php endfor; ?>
</nav><?php endif; ?>

<div class="modal-overlay" id="cancel-order-modal" role="dialog" aria-modal="true" aria-labelledby="cancel-order-title">
  <div class="modal">
    <div class="modal-header">
      <h2 class="modal-title" id="cancel-order-title"><i class="fas fa-circle-exclamation"></i> Cancel order?</h2>
      <button type="button" class="modal-close" aria-label="Close" onclick="closeModal('cancel-order-modal')"><i class="fas fa-times"></i></button>
    </div>
    <div class="modal-body">
      <p id="cancel-order-fee-copy">Cancel this order?</p>
      <p class="form-hint" id="cancel-order-no-fee-note" hidden>No cancellation fee applies before the order enters processing.</p>
      <p class="form-hint" id="cancel-order-shipped-note" hidden>This order has shipped. Stock will not be restored automatically, and any paid refund must be processed separately after deducting the fee.</p>
      <p class="form-hint" id="cancel-order-paid-note" hidden>If you already paid online, your refund must be processed separately; any applicable fee is deducted from it.</p>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn btn-outline" onclick="closeModal('cancel-order-modal')">Keep order</button>
      <form method="POST" action="<?= url('/orders.php') ?>">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="cancel_order">
        <input type="hidden" name="order_id" id="cancel-order-id" value="">
        <button type="submit" class="btn btn-primary"><i class="fas fa-times"></i> Confirm cancellation</button>
      </form>
    </div>
  </div>
</div>


</div>

<script>
document.querySelectorAll('.js-cancel-order').forEach(button => {
  button.addEventListener('click', () => {
    document.getElementById('cancel-order-id').value = button.dataset.orderId;
    const fee = Number(button.dataset.fee);
    document.getElementById('cancel-order-fee-copy').innerHTML = fee > 0
      ? 'Cancel order <strong>#' + button.dataset.orderId + '</strong>? A 5% cancellation fee of <strong>₱' + fee.toFixed(2) + '</strong> will be recorded.'
      : 'Cancel order <strong>#' + button.dataset.orderId + '</strong>?';
    document.getElementById('cancel-order-no-fee-note').hidden = fee > 0;
    document.getElementById('cancel-order-shipped-note').hidden = button.dataset.shipped !== '1';
    document.getElementById('cancel-order-paid-note').hidden = button.dataset.paid !== '1';
    openModal('cancel-order-modal');
  });
});

function toggleOrderItems(id) {
  const el  = document.getElementById('order-items-'+id);
  const ch  = document.getElementById('chevron-'+id);
  const vis = el.style.display !== 'none';
  el.style.display = vis ? 'none' : 'block';
  ch.className = vis ? 'fas fa-chevron-down' : 'fas fa-chevron-up';
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
