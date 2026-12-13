<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
startSession();
requireRole(['admin','super_admin']);

$page_title = 'Manage Rentals';
$msg = '';
$action_error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    $rid    = (int)($_POST['rental_id'] ?? 0);
    $status = $_POST['new_status'] ?? '';
    $allowed = ['pending','confirmed','active','returned','overdue','cancelled'];
    if ($rid && in_array($status, $allowed, true)) {
        $conn->begin_transaction();
        try {
            $rental = db_query_one($conn,
                "SELECT rental_id,user_id,rental_status,payment_status FROM rentals WHERE rental_id=? FOR UPDATE",
                'i', [$rid]);
            if (!$rental) throw new RuntimeException('Rental not found.');
            $was_closed = in_array($rental['rental_status'], ['returned','cancelled'], true);
            if ($was_closed && $status !== $rental['rental_status']) {
                throw new RuntimeException('A closed rental cannot be changed.');
            }
            if (!rentalStatusTransitionAllowed($rental['rental_status'], $status)) {
                throw new RuntimeException('That rental status change is not allowed.');
            }

            db_execute($conn, "UPDATE rentals SET rental_status=? WHERE rental_id=?", 'si', [$status, $rid]);

            // Release reserved stock exactly once when a rental is closed.
            if (in_array($status, ['cancelled','returned'], true) && !$was_closed) {
                $items = db_query($conn, "SELECT product_id FROM rental_items WHERE rental_id=?", 'i', [$rid]);
                foreach ($items as $item) {
                    db_execute($conn, "UPDATE products SET rental_stock=rental_stock+1 WHERE product_id=?", 'i', [(int)$item['product_id']]);
                }
            }
            if ($status === 'cancelled' && in_array($rental['payment_status'], ['fully_paid','deposit_paid'], true)) {
                db_execute($conn, "UPDATE rentals SET payment_status='refunded' WHERE rental_id=?", 'i', [$rid]);
                db_execute($conn, "UPDATE payments SET status='refunded' WHERE reference_type='rental' AND reference_id=? AND status='completed'", 'i', [$rid]);
            }

            db_execute($conn, "INSERT INTO notifications(user_id,title,message,type,link) VALUES(?,?,?,'rental',?)",
                'isss', [(int)$rental['user_id'], "Rental #$rid updated", "An administrator set your rental status to " . ucfirst($status) . ".", url('/rentals.php')]);

            $conn->commit();
            $msg = "Rental #$rid updated to ".ucfirst($status).".";
        } catch (Throwable $e) {
            $conn->rollback();
            $action_error = $e instanceof RuntimeException ? $e->getMessage() : 'Could not update the rental.';
        }
    }
}

$status_f = $_GET['status'] ?? '';
$page_num = max(1,(int)($_GET['page']??1));
$per_page = 10; $offset = ($page_num-1)*$per_page;

$where=[]; $params=[]; $types='';
if ($status_f) { $where[]="r.rental_status=?"; $params[]=$status_f; $types.='s'; }
$w = $where ? implode(' AND ',$where) : '1=1';

$total = db_query_one($conn,"SELECT COUNT(*) AS c FROM rentals r WHERE $w",$types?:null,$params?:null)['c'];
$pages = ceil($total/$per_page);

$rentals = db_query($conn,
    "SELECT r.*, u.username, s.store_name,
            COUNT(ri.rental_item_id) AS item_count,
            MAX(ri.rental_end_date) AS due_date
     FROM rentals r
     JOIN user_accounts u ON u.user_id=r.user_id
     JOIN stores s ON s.store_id=r.store_id
     LEFT JOIN rental_items ri ON ri.rental_id=r.rental_id
     WHERE $w
     GROUP BY r.rental_id ORDER BY r.created_at DESC LIMIT ? OFFSET ?",
    ($types?:'').'ii', array_merge($params?:[], [$per_page,$offset]));

require_once __DIR__ . '/../includes/header.php';
?>

<h1 class="page-title"><i class="fas fa-calendar-alt"></i> Manage Rentals</h1>
<p class="page-subtitle"><?= number_format($total) ?> rentals total</p>

<?php if ($msg): ?><div class="alert alert-success"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($msg) ?></div><?php endif; ?>
<?php if ($action_error): ?><div class="alert alert-error"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($action_error) ?></div><?php endif; ?>

<div class="filter-tags" style="margin-bottom:1.5rem;">
  <?php foreach([''  =>'All','pending'=>'<i class="fas fa-clock"></i> Pending','confirmed'=>'<i class="fas fa-check-circle"></i> Confirmed','active'=>'<i class="fas fa-play-circle"></i> Active','returned'=>'<i class="fas fa-box"></i> Returned','overdue'=>'<i class="fas fa-exclamation-triangle"></i> Overdue','cancelled'=>'<i class="fas fa-times-circle"></i> Cancelled'] as $v=>$l): ?>
  <a href="<?= url('/admin/rentals.php?status=' . urlencode($v)) ?>" class="filter-tag <?= $status_f===$v?'active':'' ?>"><?= $l ?></a>
  <?php endforeach; ?>
</div>

<div class="card p-0">
  <div class="table-wrapper">
    <table>
      <thead><tr><th>Rental</th><th>Customer</th><th>Store</th><th>Items</th><th>Due Date</th><th>Amount</th><th>Status</th><th>Update</th></tr></thead>
      <tbody>
        <?php foreach ($rentals as $r):
          $overdue = $r['rental_status']==='active' && strtotime($r['due_date']) < strtotime('today');
        ?>
        <tr style="<?= $overdue?'background:var(--bg-mid);':'' ?>">
          <td>
            <div class="font-mono" style="font-weight:700;color:var(--text-primary);">#<?= $r['rental_id'] ?><?= $overdue?' <i class="fas fa-exclamation-triangle" style="color:var(--text-primary);"></i>':'' ?></div>
            <div style="font-size:0.75rem;color:var(--text-muted);margin-top:0.15rem;" class="tabular-nums"><?= date('M d, Y',strtotime($r['created_at'])) ?></div>
          </td>
          <td style="font-size:0.88rem;color:var(--text-primary);font-weight:600;"><?= htmlspecialchars($r['username']) ?></td>
          <td style="font-size:0.85rem;color:var(--text-secondary);"><?= htmlspecialchars($r['store_name']) ?></td>
          <td style="color:var(--text-secondary);" class="tabular-nums"><?= $r['item_count'] ?></td>
          <td style="color:<?= $overdue?'var(--text-primary);font-weight:700;':'var(--text-secondary);' ?>font-size:0.85rem;" class="tabular-nums">
            <?= $r['due_date'] ? date('M d, Y',strtotime($r['due_date'])) : '—' ?>
          </td>
          <td>
            <div style="color:var(--text-primary);font-weight:700;font-size:0.88rem;" class="tabular-nums">₱<?= number_format($r['total_amount'],2) ?></div>
            <div style="color:var(--text-muted);font-size:0.75rem;" class="tabular-nums">+₱<?= number_format($r['deposit_amount'],2) ?> dep.</div>
          </td>
          <td>
            <span class="status <?= $overdue?'status-overdue':match($r['rental_status']){'pending'=>'status-pending','confirmed'=>'status-confirmed','active'=>'status-active','returned'=>'status-returned',default=>'status-cancelled'} ?>">
              <?= $overdue ? '<i class="fas fa-exclamation-triangle"></i> Overdue' : ucfirst($r['rental_status']) ?>
            </span>
          </td>
          <td>
            <?php if (!in_array($r['rental_status'],['returned','cancelled'])): ?>
            <form method="POST" action="<?= url('/admin/rentals.php') ?>" style="display:flex;gap:0.3rem;">
              <?= csrfField() ?>
              <input type="hidden" name="rental_id" value="<?= $r['rental_id'] ?>">
              <select name="new_status" class="form-control" style="padding:0.25rem 0.4rem;font-size:0.75rem;width:auto;">
                <?php foreach(['pending','confirmed','active','returned','overdue','cancelled'] as $s): ?>
                <?php if ($s !== $r['rental_status'] && !rentalStatusTransitionAllowed($r['rental_status'], $s)) continue; ?>
                <option value="<?= $s ?>" <?= $r['rental_status']===$s?'selected':'' ?>><?= ucfirst($s) ?></option>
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
  <?php $base=url('/admin/rentals.php?'.http_build_query(array_merge($_GET,['page'=>'__P__']))); ?>
  <?php if ($page_num>1): ?><a href="<?= str_replace('__P__',$page_num-1,$base) ?>" class="page-btn"><i class="fas fa-chevron-left"></i></a><?php endif; ?>
  <?php for($i=max(1,$page_num-2);$i<=min($pages,$page_num+2);$i++): ?>
  <a href="<?= str_replace('__P__',$i,$base) ?>" class="page-btn <?= $i===$page_num?'active':'' ?>"><?= $i ?></a>
  <?php endfor; ?>
  <?php if ($page_num<$pages): ?><a href="<?= str_replace('__P__',$page_num+1,$base) ?>" class="page-btn"><i class="fas fa-chevron-right"></i></a><?php endif; ?>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
