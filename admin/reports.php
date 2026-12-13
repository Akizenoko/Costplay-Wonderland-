<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
startSession();
requireRole(['admin','super_admin']);

$msg = $err = '';
$flash = $_SESSION['admin_reports_flash'] ?? [];
unset($_SESSION['admin_reports_flash']);
$msg = $flash['msg'] ?? '';
$err = $flash['err'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'review_report') {
    requireCsrf();
    $report_id = (int)($_POST['report_id'] ?? 0);
    $decision = $_POST['decision'] ?? '';
    $decision_reason = trim($_POST['decision_reason'] ?? '');
    $report = db_query_one($conn, "SELECT * FROM user_reports WHERE report_id=? AND status='pending'", 'i', [$report_id]);
    if (!$report) {
        $err = 'This report is no longer pending review.';
    } elseif (!in_array($decision, ['dismiss','suspend_account','disable_store'], true)) {
        $err = 'Choose an admin action.';
    } elseif (($decision === 'suspend_account' && $report['target_type'] !== 'account') || ($decision === 'disable_store' && $report['target_type'] !== 'store')) {
        $err = 'That action does not match the report target.';
    } elseif ($decision !== 'dismiss' && ($decision_reason === '' || strlen($decision_reason) > 1000)) {
        $err = 'Enter a reason of up to 1,000 characters before taking action.';
    } else {
        try {
            $conn->begin_transaction();
            $target_owner_id = 0;
            if ($decision === 'suspend_account') {
                $target = db_query_one($conn, "SELECT user_id,role FROM user_accounts WHERE user_id=? FOR UPDATE", 'i', [(int)$report['target_id']]);
                if (!$target || $target['role'] === 'super_admin') throw new RuntimeException('This account cannot be suspended.');
                $target_owner_id = (int)$target['user_id'];
                db_execute($conn, "UPDATE user_accounts SET is_active=0,suspension_reason=?,suspended_at=NOW() WHERE user_id=?", 'si', [$decision_reason,$target_owner_id]);
            } elseif ($decision === 'disable_store') {
                $target = db_query_one($conn, "SELECT store_id,user_id FROM stores WHERE store_id=? FOR UPDATE", 'i', [(int)$report['target_id']]);
                if (!$target) throw new RuntimeException('This store no longer exists.');
                $target_owner_id = (int)$target['user_id'];
                db_execute($conn, "UPDATE stores SET is_active=0,suspension_reason=?,suspended_at=NOW() WHERE store_id=?", 'si', [$decision_reason,(int)$target['store_id']]);
            }

            $status = $decision === 'dismiss' ? 'dismissed' : 'actioned';
            $decision_text = $decision === 'dismiss' ? 'Report reviewed and dismissed.' : $decision_reason;
            db_execute($conn, "UPDATE user_reports SET status=?,admin_decision=?,reviewed_by=?,reviewed_at=NOW() WHERE report_id=?", 'ssii', [$status,$decision_text,(int)$_SESSION['user_id'],$report_id]);
            $outcome = $decision === 'dismiss'
                ? 'Your report #' . $report_id . ' was dismissed after admin review. No account or store action was taken.'
                : 'Your report #' . $report_id . ' was reviewed and action was taken: ' . ($decision === 'disable_store' ? 'the store was disabled.' : 'the account was suspended.') . ' Admin note: ' . $decision_reason;
            db_execute($conn, "INSERT INTO notifications (user_id,title,message,type,link) VALUES (?,?,?,?,?)",
                'issss', [(int)$report['reporter_id'],$decision === 'dismiss' ? 'Report dismissed' : 'Report action taken',$outcome, 'report',url('/my-reports.php')]);
            if ($target_owner_id && $decision !== 'dismiss') {
                db_execute($conn, "INSERT INTO notifications (user_id,title,message,type,link) VALUES (?,?,?,?,?)",
                    'issss', [$target_owner_id, $decision === 'disable_store' ? 'Store disabled' : 'Account suspended', $decision_reason,
                        $decision === 'disable_store' ? 'store' : 'account', $decision === 'disable_store' ? url('/seller/store-suspended.php') : url('/suspended.php')]);
            }
            $conn->commit();
            $msg = $decision === 'dismiss' ? 'Report dismissed after review.' : ($decision === 'disable_store' ? 'Store disabled after report review.' : 'Account suspended after report review.');
        } catch (Throwable $review_error) {
            $conn->rollback();
            $err = $review_error instanceof RuntimeException ? $review_error->getMessage() : 'Could not complete the review.';
        }
    }
    $_SESSION['admin_reports_flash'] = ['msg'=>$msg,'err'=>$err];
    header('Location: ' . url('/admin/reports.php'));
    exit;
}

$status_filter = $_GET['status'] ?? 'pending';
$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = 10;
$offset = ($page - 1) * $per_page;
$where = '';
$params = [];
$types = '';
if (in_array($status_filter, ['pending','dismissed','actioned'], true)) {
    $where = 'WHERE r.status=?';
    $params[] = $status_filter;
    $types = 's';
}
$report_total = (int)(db_query_one($conn, "SELECT COUNT(*) AS total FROM user_reports r $where", $types ?: null, $params ?: null)['total'] ?? 0);
$total_pages = max(1, (int)ceil($report_total / $per_page));
$reports = db_query($conn,
    "SELECT r.*, reporter.username AS reporter_name, reporter.email AS reporter_email,
            target_user.username AS account_name, target_store.store_name,
            owner.username AS store_owner
     FROM user_reports r
     JOIN user_accounts reporter ON reporter.user_id=r.reporter_id
     LEFT JOIN user_accounts target_user ON r.target_type='account' AND target_user.user_id=r.target_id
     LEFT JOIN stores target_store ON r.target_type='store' AND target_store.store_id=r.target_id
     LEFT JOIN user_accounts owner ON owner.user_id=target_store.user_id
     $where
     ORDER BY FIELD(r.status,'pending','actioned','dismissed'),r.created_at DESC LIMIT ? OFFSET ?",
    $types . 'ii', array_merge($params, [$per_page, $offset])
);
$page_title = 'Review Reports';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
  <div><h1 class="page-title"><i class="fas fa-flag"></i> Reports</h1><p class="page-subtitle">Review reports before suspending accounts or disabling stores.</p></div>
</div>
<?php if ($msg): ?><div class="alert alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-error"><?= htmlspecialchars($err) ?></div><?php endif; ?>
<form method="GET" action="<?= url('/admin/reports.php') ?>" style="margin-bottom:1rem;">
  <select name="status" class="form-control" style="width:auto;display:inline-block;">
    <?php foreach (['pending'=>'Pending review','actioned'=>'Actioned','dismissed'=>'Dismissed','all'=>'All reports'] as $value=>$label): ?>
    <option value="<?= $value ?>" <?= $status_filter===$value?'selected':'' ?>><?= $label ?></option>
    <?php endforeach; ?>
  </select>
  <button class="btn btn-outline" type="submit">Filter</button>
</form>
<?php if (!$reports): ?>
<div class="empty-state card"><span class="empty-icon"><i class="fas fa-flag-checkered"></i></span><h3>No reports in this view</h3></div>
<?php else: ?>
<div class="card p-0"><div class="table-wrapper"><table>
  <thead><tr><th>Reported target</th><th>Reason</th><th>Reporter</th><th>Status</th><th>Submitted</th><th>Review</th></tr></thead>
  <tbody>
  <?php foreach ($reports as $report):
    $target_name = $report['target_type'] === 'store' ? ($report['store_name'] ?? '[deleted store]') : ($report['account_name'] ?? '[deleted account]');
    $reason_labels = ['scam_or_fraud'=>'Scam or fraud','harassment'=>'Harassment or abuse','counterfeit_or_stolen'=>'Counterfeit or stolen items','misleading_information'=>'Misleading information','unsafe_behavior'=>'Unsafe behavior','other'=>'Other'];
  ?>
  <tr>
    <td><strong><?= htmlspecialchars(ucfirst($report['target_type'])) ?>:</strong> <?= htmlspecialchars($target_name) ?><?php if ($report['target_type']==='store' && $report['store_owner']): ?><div class="form-hint">Owner: <?= htmlspecialchars($report['store_owner']) ?></div><?php endif; ?></td>
    <td><?= htmlspecialchars($reason_labels[$report['reason']] ?? $report['reason']) ?></td>
    <td><?= htmlspecialchars($report['reporter_name']) ?><div class="form-hint"><?= htmlspecialchars($report['reporter_email']) ?></div></td>
    <td><span class="status <?= $report['status']==='pending'?'status-pending':($report['status']==='actioned'?'status-cancelled':'status-active') ?>"><?= ucfirst($report['status']) ?></span></td>
    <td><?= date('M j, Y', strtotime($report['created_at'])) ?></td>
    <td>
      <?php if ($report['status']==='pending'): ?>
      <button class="btn btn-primary btn-sm js-review-report" type="button"
        data-id="<?= (int)$report['report_id'] ?>" data-type="<?= htmlspecialchars($report['target_type'], ENT_QUOTES) ?>"
        data-target="<?= htmlspecialchars($target_name, ENT_QUOTES) ?>" data-reason="<?= htmlspecialchars($reason_labels[$report['reason']] ?? $report['reason'], ENT_QUOTES) ?>"
        data-details="<?= htmlspecialchars($report['details'] ?? '', ENT_QUOTES) ?>">
        <i class="fas fa-search"></i> Review
      </button>
      <?php else: ?><span class="form-hint"><?= htmlspecialchars($report['admin_decision'] ?? '') ?></span><?php endif; ?>
    </td>
  </tr>
  <?php endforeach; ?>
  </tbody>
</table></div></div>
<?php endif; ?>
<?php if ($total_pages > 1): ?><nav class="pagination" aria-label="Report pages" style="justify-content:center;margin:1.5rem auto;">
  <?php for ($i=1; $i<=$total_pages; $i++): ?><a class="page-btn <?= $i===$page?'active':'' ?>" href="<?= url('/admin/reports.php?status='.urlencode($status_filter).'&page='.$i) ?>"><?= $i ?></a><?php endfor; ?>
</nav><?php endif; ?>

<div class="modal-overlay" id="review-report-modal" role="dialog" aria-modal="true" aria-labelledby="review-report-title">
  <section class="modal" style="max-width:620px;">
    <header class="modal-header"><h2 class="modal-title" id="review-report-title"><i class="fas fa-flag"></i> Review report</h2><button type="button" class="modal-close" aria-label="Close" onclick="closeModal('review-report-modal')"><i class="fas fa-times"></i></button></header>
    <form method="POST" action="<?= url('/admin/reports.php') ?>">
      <?= csrfField() ?>
      <div class="modal-body">
        <input type="hidden" name="action" value="review_report"><input type="hidden" name="report_id" id="review-report-id">
        <div style="display:grid;gap:.5rem;margin-bottom:1rem;">
          <div><strong>Target:</strong> <span id="review-report-target"></span></div>
          <div><strong>Reported for:</strong> <span id="review-report-reason"></span></div>
          <div><strong>Details from reporter:</strong><p id="review-report-details" style="white-space:pre-wrap;margin:.25rem 0 0;"></p></div>
        </div>
        <div class="form-group"><label class="form-label" for="report-decision">Decision</label><select class="form-control" name="decision" id="report-decision" required></select></div>
        <div class="form-group" id="decision-reason-wrap"><label class="form-label" for="decision-reason">Reason shown to affected account/store</label><textarea class="form-control" name="decision_reason" id="decision-reason" rows="3" maxlength="1000"></textarea></div>
        <p class="form-hint">No action is taken until you choose a decision and submit this review.</p>
      </div>
      <footer class="modal-footer"><button type="button" class="btn btn-outline" onclick="closeModal('review-report-modal')">Close</button><button type="submit" class="btn btn-primary"><i class="fas fa-check"></i> Save review</button></footer>
    </form>
  </section>
</div>
<script>
document.querySelectorAll('.js-review-report').forEach(button => button.addEventListener('click', () => {
  const account = button.dataset.type === 'account';
  document.getElementById('review-report-id').value = button.dataset.id;
  document.getElementById('review-report-target').textContent = (account ? 'Account: ' : 'Store: ') + button.dataset.target;
  document.getElementById('review-report-reason').textContent = button.dataset.reason;
  document.getElementById('review-report-details').textContent = button.dataset.details;
  const select = document.getElementById('report-decision');
  select.innerHTML = account
    ? '<option value=\"\">Choose decision</option><option value=\"dismiss\">Dismiss report</option><option value=\"suspend_account\">Suspend account</option>'
    : '<option value=\"\">Choose decision</option><option value=\"dismiss\">Dismiss report</option><option value=\"disable_store\">Disable store</option>';
  document.getElementById('decision-reason').required = true;
  select.onchange = () => { document.getElementById('decision-reason-wrap').hidden = select.value === 'dismiss'; document.getElementById('decision-reason').required = select.value !== 'dismiss'; };
  document.getElementById('decision-reason-wrap').hidden = false;
  document.getElementById('decision-reason').value = '';
  openModal('review-report-modal');
}));
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
