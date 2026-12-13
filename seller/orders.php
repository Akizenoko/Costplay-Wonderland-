<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
startSession();
requireRole(['seller']);

$store_id   = $_SESSION['store_id'];
$page_title = 'Store Orders';
$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = 10;
$offset = ($page - 1) * $per_page;

$status_filter = $_GET['status'] ?? '';
$where = ["o.store_id=?"];
$params = [$store_id]; $types = 'i';
if ($status_filter) { $where[] = "o.order_status=?"; $params[]=$status_filter; $types.='s'; }

// Handle status update
$msg = '';
$action_error = '';
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['order_id'])) {
    requireCsrf();
    $oid    = (int)$_POST['order_id'];
    $action = $_POST['action'] ?? 'update_status';
    if ($action === 'cancel_order') {
        $conn->begin_transaction();
        try {
            $cancel_order = db_query_one($conn,
                "SELECT order_id, user_id, order_status, payment_status FROM orders
                 WHERE order_id=? AND store_id=? FOR UPDATE",
                'ii', [$oid, $store_id]
            );
            if (!$cancel_order || in_array($cancel_order['order_status'], ['delivered', 'cancelled', 'refunded'], true)) {
                throw new RuntimeException('This order can no longer be canceled.');
            }
            if ($cancel_order['order_status'] !== 'shipped') {
                $cancel_items = db_query($conn, "SELECT product_id, selected_size, quantity FROM order_items WHERE order_id=?", 'i', [$oid]);
                foreach ($cancel_items as $cancel_item) {
                    if ($cancel_item['selected_size'] !== null) {
                        db_execute($conn, "UPDATE product_size_options SET stock_quantity=stock_quantity+? WHERE product_id=? AND size_label=?", 'iis', [(int)$cancel_item['quantity'], (int)$cancel_item['product_id'], $cancel_item['selected_size']]);
                    } else {
                        db_execute($conn, "UPDATE products SET stock_quantity=stock_quantity+? WHERE product_id=?", 'ii', [(int)$cancel_item['quantity'], (int)$cancel_item['product_id']]);
                    }
                }
            }
            db_execute($conn, "UPDATE orders SET order_status='cancelled', cancellation_fee=0, notes=CONCAT(COALESCE(notes,''), ?) WHERE order_id=?", 'si', ["\nCanceled by seller. No customer cancellation fee.", $oid]);
            if ($cancel_order['payment_status'] === 'paid') {
                db_execute($conn, "UPDATE orders SET payment_status='refunded' WHERE order_id=?", 'i', [$oid]);
                db_execute($conn, "UPDATE payments SET status='refunded' WHERE reference_type='order' AND reference_id=? AND status='completed'", 'i', [$oid]);
            }
            $refund_note = $cancel_order['payment_status'] === 'paid' ? ' A full refund has been recorded for this demo payment.' : '';
            db_execute($conn, "INSERT INTO notifications (user_id,title,message,type,link) VALUES (?,?,?,'order',?)", 'isss', [
                (int)$cancel_order['user_id'], 'Order canceled', "Seller canceled order #$oid.$refund_note", url('/orders.php')
            ]);
            $conn->commit();
            header('Location: ' . url('/seller/orders.php?canceled=1'));
            exit;
        } catch (Throwable $e) {
            $conn->rollback();
            $action_error = $e instanceof RuntimeException ? $e->getMessage() : 'Could not cancel the order. Please try again.';
        }
    } else {
      $status = $_POST['new_status'] ?? '';
      $allowed = ['confirmed','processing','shipped','delivered'];
      if (in_array($status,$allowed, true)) {
        $current = db_query_one($conn,"SELECT order_status FROM orders WHERE order_id=? AND store_id=?","ii",[$oid,$store_id]);
        if (!$current || in_array($current['order_status'],['cancelled','refunded'],true)) {
            $action_error = 'That order can no longer be updated.';
        } elseif (!orderStatusTransitionAllowed($current['order_status'], $status)) {
            $action_error = 'That status change is not allowed for this order.';
        } else {
            db_execute($conn,"UPDATE orders SET order_status=? WHERE order_id=? AND store_id=?","sii",[$status,$oid,$store_id]);
            $order = db_query_one($conn,"SELECT user_id,payment_status,payment_method,total_amount FROM orders WHERE order_id=?","i",[$oid]);
            if ($order) {
                // Cash on delivery is collected when the order is delivered.
                if ($status === 'delivered' && $order['payment_status'] === 'unpaid' && $order['payment_method'] === 'cod') {
                    db_execute($conn,"UPDATE orders SET payment_status='paid' WHERE order_id=?","i",[$oid]);
                    db_execute($conn,"INSERT INTO payments (reference_type,reference_id,amount,payment_method,status,paid_at) VALUES ('order',?,?,'cod','completed',NOW())","id",[$oid,$order['total_amount']]);
                    db_execute($conn,"INSERT INTO notifications(user_id,title,message,type,link) VALUES(?,?,?,?,?)",
                        "issss",[(int)$order['user_id'],'Cash on delivery collected',"Payment for order #{$oid} was collected on delivery.",'payment',url('/orders.php')]);
                }
                db_execute($conn,"INSERT INTO notifications(user_id,title,message,type,link) VALUES(?,?,?,?,?)",
                    "issss",[$order['user_id'],"Order #{$oid} Updated","Your order status is now: ".ucfirst($status),"order",url("/orders.php")]);
            }
            $msg = "Order #$oid updated to ".ucfirst($status).".";
        }
      }
    }
}

$total_orders = (int)(db_query_one($conn, "SELECT COUNT(*) AS n FROM orders o WHERE ".implode(' AND ',$where), $types, $params)['n'] ?? 0);
$total_pages = max(1, (int)ceil($total_orders / $per_page));
$orders = db_query($conn,
    "SELECT o.*, u.username, u.email, COUNT(oi.order_item_id) AS item_count
     FROM orders o JOIN user_accounts u ON u.user_id=o.user_id
     LEFT JOIN order_items oi ON oi.order_id=o.order_id
     WHERE ".implode(' AND ',$where)."
     GROUP BY o.order_id ORDER BY o.created_at DESC LIMIT ? OFFSET ?",
    $types . 'ii', array_merge($params, [$per_page,$offset]));

require_once __DIR__ . '/../includes/header.php';
?>

<h1 class="page-title"><i class="fas fa-boxes"></i> Store Orders</h1>
<p class="page-subtitle">Manage orders from your store</p>
<?php if ($msg): ?><div class="alert alert-success"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($msg) ?></div><?php endif; ?>
<?php if ($action_error): ?><div class="alert alert-error"><?= htmlspecialchars($action_error) ?></div><?php endif; ?>
<?php if (!empty($_GET['canceled'])): ?><div class="alert alert-success">Order canceled. No cancellation fee was charged to the customer.</div><?php endif; ?>

<!-- Filter tabs -->
<div class="filter-tags" style="margin-bottom:1.5rem;">
  <?php foreach ([''  =>'All',
                  'pending'   =>'<i class="fas fa-clock"></i> Pending',
                  'confirmed' =>'<i class="fas fa-check-circle"></i> Confirmed',
                  'shipped'   =>'<i class="fas fa-truck"></i> Shipped',
                  'delivered' =>'<i class="fas fa-box"></i> Delivered',
                  'cancelled' =>'<i class="fas fa-times-circle"></i> Cancelled'] as $val=>$lbl): ?>
  <a href="<?= url('/seller/orders.php?status=' . urlencode($val)) ?>" class="filter-tag <?= $status_filter===$val?'active':'' ?>"><?= $lbl ?></a>
  <?php endforeach; ?>
</div>

<?php if (!$orders): ?>
<div class="empty-state card"><span class="empty-icon"><i class="fas fa-box-open"></i></span><h3>No Orders Found</h3></div>
<?php else: ?>
<div class="card p-0">
  <div class="table-wrapper">
    <table>
      <thead><tr><th>Order</th><th>Customer</th><th>Items</th><th>Amount</th><th>Payment</th><th>Status</th><th>Update</th></tr></thead>
      <tbody>
        <?php foreach ($orders as $o): ?>
        <tr>
          <td>
            <div class="font-mono" style="font-weight:700;color:var(--text-primary);">#<?= $o['order_id'] ?></div>
            <div style="font-size:0.75rem;color:var(--text-muted);margin-top:0.15rem;" class="tabular-nums"><?= date('M d, Y',strtotime($o['created_at'])) ?></div>
          </td>
          <td>
            <div style="font-size:0.88rem;font-weight:600;color:var(--text-primary);"><?= htmlspecialchars($o['username']) ?></div>
            <div style="font-size:0.75rem;color:var(--text-muted);"><?= htmlspecialchars($o['email']) ?></div>
          </td>
          <td style="color:var(--text-secondary);" class="tabular-nums"><?= $o['item_count'] ?> item<?= $o['item_count']!==1?'s':'' ?></td>
          <td style="color:var(--text-primary);font-weight:700;" class="tabular-nums">
            ₱<?= number_format($o['total_amount'],2) ?>
            <?php if ($o['order_status'] === 'cancelled'): ?><div class="form-hint"><?= (float)$o['cancellation_fee'] > 0 ? 'Cancellation fee: ₱' . number_format((float)$o['cancellation_fee'], 2) : 'No cancellation fee' ?></div><?php endif; ?>
          </td>
          <td>
            <span class="status <?= $o['payment_status']==='paid'?'status-delivered':'status-pending' ?>">
              <?= ucfirst($o['payment_status']) ?>
            </span>
          </td>
          <td>
            <span class="status <?= match($o['order_status']){'pending'=>'status-pending','confirmed','processing'=>'status-confirmed','shipped'=>'status-shipped','delivered'=>'status-delivered',default=>'status-cancelled'} ?>">
              <?= ucfirst($o['order_status']) ?>
            </span>
          </td>
          <td>
            <?php if (!in_array($o['order_status'],['delivered','cancelled','refunded'])): ?>
            <form method="POST" action="<?= url('/seller/orders.php') ?>" style="display:flex;gap:0.4rem;">
              <?= csrfField() ?>
              <input type="hidden" name="order_id" value="<?= $o['order_id'] ?>">
              <select name="new_status" class="form-control" style="padding:0.3rem 0.5rem;font-size:0.8rem;width:auto;">
                <?php foreach (['pending','confirmed','processing','shipped','delivered'] as $st): ?>
                <?php if ($st !== $o['order_status'] && !orderStatusTransitionAllowed($o['order_status'], $st)) continue; ?>
                <option value="<?= $st ?>" <?= $o['order_status']===$st?'selected':'' ?>><?= ucfirst($st) ?></option>
                <?php endforeach; ?>
              </select>
              <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-check"></i></button>
            </form>
            <div class="order-action-buttons">
              <a href="<?= url('/chat.php?order_id=' . (int)$o['order_id']) ?>" class="btn btn-outline btn-sm" title="Chat with customer"><i class="fas fa-comments"></i></a>
              <?php if (!in_array($o['order_status'], ['delivered', 'cancelled', 'refunded'], true)): ?>
              <button type="button" class="btn btn-outline btn-sm js-cancel-order" title="Cancel order"
                data-order-id="<?= (int)$o['order_id'] ?>" data-shipped="<?= $o['order_status'] === 'shipped' ? '1' : '0' ?>">
                <i class="fas fa-times"></i>
              </button>
              <?php endif; ?>
            </div>
            <?php else: ?>
            <span style="color:var(--text-muted);font-size:0.8rem;">—</span>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

<?php if ($total_pages > 1): ?><nav class="pagination" aria-label="Order pages" style="justify-content:center;margin:1.5rem auto;">
  <?php for ($i=1; $i<=$total_pages; $i++): ?><a class="page-btn <?= $i===$page?'active':'' ?>" href="<?= url('/seller/orders.php?status='.urlencode($status_filter).'&page='.$i) ?>"><?= $i ?></a><?php endfor; ?>
</nav><?php endif; ?>

<div class="modal-overlay" id="cancel-order-modal" role="dialog" aria-modal="true" aria-labelledby="cancel-order-title">
  <div class="modal">
    <div class="modal-header">
      <h2 class="modal-title" id="cancel-order-title"><i class="fas fa-circle-exclamation"></i> Cancel order?</h2>
      <button type="button" class="modal-close" aria-label="Close" onclick="closeModal('cancel-order-modal')"><i class="fas fa-times"></i></button>
    </div>
    <div class="modal-body">
      <p>Cancel order <strong id="cancel-order-number"></strong>? The customer will not be charged a cancellation fee.</p>
      <p class="form-hint" id="cancel-order-shipped-note" hidden>This order has shipped. Its stock will not be restored automatically.</p>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn btn-outline" onclick="closeModal('cancel-order-modal')">Keep order</button>
      <form method="POST" action="<?= url('/seller/orders.php') ?>">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="cancel_order">
        <input type="hidden" name="order_id" id="cancel-order-id" value="">
        <button type="submit" class="btn btn-primary"><i class="fas fa-times"></i> Confirm cancellation</button>
      </form>
    </div>
  </div>
</div>



<script>
document.querySelectorAll('.js-cancel-order').forEach(button => {
  button.addEventListener('click', () => {
    document.getElementById('cancel-order-id').value = button.dataset.orderId;
    document.getElementById('cancel-order-number').textContent = '#' + button.dataset.orderId;
    document.getElementById('cancel-order-shipped-note').hidden = button.dataset.shipped !== '1';
    openModal('cancel-order-modal');
  });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
