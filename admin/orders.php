<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
startSession();
requireRole(['admin','super_admin']);

$page_title = 'Manage Orders';
$msg = '';
$action_error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    $oid    = (int)($_POST['order_id'] ?? 0);
    $status = $_POST['new_status'] ?? '';
    $allowed = ['pending','confirmed','processing','shipped','delivered','cancelled','refunded'];
    if ($oid && in_array($status, $allowed, true)) {
        $conn->begin_transaction();
        try {
            $order = db_query_one($conn,
                "SELECT order_id,user_id,store_id,order_status,payment_status,payment_method,total_amount
                 FROM orders WHERE order_id=? FOR UPDATE",
                'i', [$oid]);
            if (!$order) throw new RuntimeException('Order not found.');
            if (in_array($order['order_status'], ['cancelled','refunded'], true) && $status !== $order['order_status']) {
                throw new RuntimeException('A closed order cannot be changed.');
            }
            if (!orderStatusTransitionAllowed($order['order_status'], $status)) {
                throw new RuntimeException('That status change is not allowed for this order.');
            }

            db_execute($conn, "UPDATE orders SET order_status=? WHERE order_id=?", 'si', [$status, $oid]);

            if ($status === 'cancelled' && !in_array($order['order_status'], ['cancelled','refunded'], true)) {
                if ($order['order_status'] !== 'shipped') {
                    $items = db_query($conn, "SELECT product_id, selected_size, quantity FROM order_items WHERE order_id=?", 'i', [$oid]);
                    foreach ($items as $item) {
                        if ($item['selected_size'] !== null) {
                            db_execute($conn, "UPDATE product_size_options SET stock_quantity=stock_quantity+? WHERE product_id=? AND size_label=?", 'iis', [(int)$item['quantity'], (int)$item['product_id'], $item['selected_size']]);
                        } else {
                            db_execute($conn, "UPDATE products SET stock_quantity=stock_quantity+? WHERE product_id=?", 'ii', [(int)$item['quantity'], (int)$item['product_id']]);
                        }
                    }
                }
                if ($order['payment_status'] === 'paid') {
                    db_execute($conn, "UPDATE orders SET payment_status='refunded' WHERE order_id=?", 'i', [$oid]);
                    db_execute($conn, "UPDATE payments SET status='refunded' WHERE reference_type='order' AND reference_id=? AND status='completed'", 'i', [$oid]);
                }
            }

            if ($status === 'refunded' && $order['payment_status'] === 'paid') {
                db_execute($conn, "UPDATE orders SET payment_status='refunded' WHERE order_id=?", 'i', [$oid]);
                db_execute($conn, "UPDATE payments SET status='refunded' WHERE reference_type='order' AND reference_id=? AND status='completed'", 'i', [$oid]);
            }

            if ($status === 'delivered' && $order['payment_status'] === 'unpaid' && $order['payment_method'] === 'cod') {
                db_execute($conn, "UPDATE orders SET payment_status='paid' WHERE order_id=?", 'i', [$oid]);
                db_execute($conn, "INSERT INTO payments (reference_type,reference_id,amount,payment_method,status,paid_at) VALUES ('order',?,?,'cod','completed',NOW())", 'id', [$oid, $order['total_amount']]);
                db_execute($conn, "INSERT INTO notifications(user_id,title,message,type,link) VALUES(?,?,?,'payment',?)",
                    'isss', [(int)$order['user_id'], 'Cash on delivery collected', "Payment for order #{$oid} was collected on delivery.", url('/orders.php')]);
            }

            db_execute($conn, "INSERT INTO notifications(user_id,title,message,type,link) VALUES(?,?,?,'order',?)",
                'isss', [(int)$order['user_id'], "Order #$oid updated", "An administrator set your order status to " . ucfirst($status) . ".", url('/orders.php')]);

            $conn->commit();
            $msg = "Order #$oid updated to ".ucfirst($status).".";
        } catch (Throwable $e) {
            $conn->rollback();
            $action_error = $e instanceof RuntimeException ? $e->getMessage() : 'Could not update the order.';
        }
    }
}

$status_f = $_GET['status'] ?? '';
$search   = trim($_GET['q'] ?? '');
$page_num = max(1,(int)($_GET['page']??1));
$per_page = 10; $offset = ($page_num-1)*$per_page;

$where=[]; $params=[]; $types='';
if ($status_f) { $where[]="o.order_status=?"; $params[]=$status_f; $types.='s'; }
if ($search)   { $where[]="(u.username LIKE ? OR u.email LIKE ? OR o.order_id=?)"; $like="%$search%"; $params=array_merge($params,[$like,$like,(int)$search]); $types.='ssi'; }
$w = $where ? implode(' AND ',$where) : '1=1';

$total = db_query_one($conn,"SELECT COUNT(*) AS c FROM orders o JOIN user_accounts u ON u.user_id=o.user_id WHERE $w",$types?:null,$params?:null)['c'];
$pages = ceil($total/$per_page);

$orders = db_query($conn,
    "SELECT o.*, u.username, s.store_name, COUNT(oi.order_item_id) AS item_count
     FROM orders o
     JOIN user_accounts u ON u.user_id=o.user_id
     JOIN stores s ON s.store_id=o.store_id
     LEFT JOIN order_items oi ON oi.order_id=o.order_id
     WHERE $w
     GROUP BY o.order_id ORDER BY o.created_at DESC LIMIT ? OFFSET ?",
    ($types?:'').'ii', array_merge($params?:[], [$per_page,$offset]));

require_once __DIR__ . '/../includes/header.php';
?>

<h1 class="page-title"><i class="fas fa-boxes"></i> Manage Orders</h1>
<p class="page-subtitle"><?= number_format($total) ?> orders total</p>

<?php if ($msg): ?><div class="alert alert-success"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($msg) ?></div><?php endif; ?>
<?php if ($action_error): ?><div class="alert alert-error"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($action_error) ?></div><?php endif; ?>

<div style="display:flex;gap:0.75rem;flex-wrap:wrap;margin-bottom:1.5rem;align-items:center;">
  <form method="GET" action="<?= url('/admin/orders.php') ?>" style="display:flex;gap:0.6rem;flex:1;flex-wrap:wrap;">
    <input type="text" name="q" class="form-control" style="flex:1;min-width:180px;" placeholder="Search username, email, or order ID…" value="<?= htmlspecialchars($search) ?>">
    <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-search"></i></button>
  </form>
  <div class="filter-tags" style="margin-bottom:0;">
    <?php foreach([''=>'All','pending'=>'Pending','confirmed'=>'Confirmed','shipped'=>'Shipped','delivered'=>'Delivered','cancelled'=>'Cancelled'] as $v=>$l): ?>
    <a href="<?= url('/admin/orders.php?status=' . urlencode($v)) ?>" class="filter-tag <?= $status_f===$v?'active':'' ?>"><?= $l ?></a>
    <?php endforeach; ?>
  </div>
</div>

<div class="card p-0">
  <div class="table-wrapper">
    <table>
      <thead><tr><th>Order</th><th>Customer</th><th>Store</th><th>Items</th><th>Amount</th><th>Payment</th><th>Status</th><th>Update</th></tr></thead>
      <tbody>
        <?php foreach ($orders as $o): ?>
        <tr>
          <td>
            <div class="font-mono" style="font-weight:700;color:var(--text-primary);">#<?= $o['order_id'] ?></div>
            <div style="font-size:0.75rem;color:var(--text-muted);margin-top:0.15rem;" class="tabular-nums"><?= date('M d, Y',strtotime($o['created_at'])) ?></div>
          </td>
          <td style="font-size:0.88rem;color:var(--text-primary);font-weight:600;"><?= htmlspecialchars($o['username']) ?></td>
          <td style="font-size:0.85rem;color:var(--text-secondary);"><?= htmlspecialchars($o['store_name']) ?></td>
          <td style="color:var(--text-secondary);" class="tabular-nums"><?= $o['item_count'] ?></td>
          <td style="color:var(--text-primary);font-weight:700;" class="tabular-nums">₱<?= number_format($o['total_amount'],2) ?></td>
          <td><span class="status <?= $o['payment_status']==='paid'?'status-delivered':'status-pending' ?>"><?= ucfirst($o['payment_status']) ?></span></td>
          <td><span class="status <?= match($o['order_status']){'pending'=>'status-pending','confirmed','processing'=>'status-confirmed','shipped'=>'status-shipped','delivered'=>'status-delivered',default=>'status-cancelled'} ?>"><?= ucfirst($o['order_status']) ?></span></td>
          <td>
            <?php if ($o['order_status'] === 'delivered'): ?>
            <form method="POST" action="<?= url('/admin/orders.php') ?>" onsubmit="return confirm('Mark order #<?= (int)$o['order_id'] ?> as refunded?');">
              <?= csrfField() ?>
              <input type="hidden" name="order_id" value="<?= (int)$o['order_id'] ?>">
              <input type="hidden" name="new_status" value="refunded">
              <button type="submit" class="btn btn-outline btn-sm"><i class="fas fa-rotate-left"></i> Refund</button>
            </form>
            <?php elseif (!in_array($o['order_status'],['cancelled','refunded'])): ?>
            <form method="POST" action="<?= url('/admin/orders.php') ?>" style="display:flex;gap:0.3rem;">
              <?= csrfField() ?>
              <input type="hidden" name="order_id" value="<?= $o['order_id'] ?>">
              <select name="new_status" class="form-control" style="padding:0.25rem 0.4rem;font-size:0.75rem;width:auto;">
                <?php foreach(['pending','confirmed','processing','shipped','delivered','cancelled'] as $s): ?>
                <?php if ($s !== $o['order_status'] && !orderStatusTransitionAllowed($o['order_status'], $s)) continue; ?>
                <option value="<?= $s ?>" <?= $o['order_status']===$s?'selected':'' ?>><?= ucfirst($s) ?></option>
                <?php endforeach; ?>
              </select>
              <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-check"></i></button>
            </form>
            <?php else: ?>—<?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if ($pages > 1): ?>
<div class="pagination">
  <?php $base=url('/admin/orders.php?'.http_build_query(array_merge($_GET,['page'=>'__P__']))); ?>
  <?php if ($page_num>1): ?><a href="<?= str_replace('__P__',$page_num-1,$base) ?>" class="page-btn"><i class="fas fa-chevron-left"></i></a><?php endif; ?>
  <?php for($i=max(1,$page_num-2);$i<=min($pages,$page_num+2);$i++): ?>
  <a href="<?= str_replace('__P__',$i,$base) ?>" class="page-btn <?= $i===$page_num?'active':'' ?>"><?= $i ?></a>
  <?php endfor; ?>
  <?php if ($page_num<$pages): ?><a href="<?= str_replace('__P__',$page_num+1,$base) ?>" class="page-btn"><i class="fas fa-chevron-right"></i></a><?php endif; ?>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
