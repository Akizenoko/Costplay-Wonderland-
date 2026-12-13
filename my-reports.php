<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
startSession();
requireLogin();

$user_id = (int)$_SESSION['user_id'];
$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = 10;
$offset = ($page - 1) * $per_page;
$report_total = (int)(db_query_one($conn, "SELECT COUNT(*) AS total FROM user_reports WHERE reporter_id=?", 'i', [$user_id])['total'] ?? 0);
$total_pages = max(1, (int)ceil($report_total / $per_page));
$reports = db_query($conn,
    "SELECT r.*, account_target.username AS account_name, store_target.store_name
     FROM user_reports r
     LEFT JOIN user_accounts account_target ON r.target_type='account' AND account_target.user_id=r.target_id
     LEFT JOIN stores store_target ON r.target_type='store' AND store_target.store_id=r.target_id
     WHERE r.reporter_id=?
     ORDER BY r.created_at DESC LIMIT ? OFFSET ?",
    'iii', [$user_id, $per_page, $offset]
);
$reason_labels = [
    'scam_or_fraud'=>'Scam or fraud',
    'harassment'=>'Harassment or abuse',
    'counterfeit_or_stolen'=>'Counterfeit or stolen items',
    'misleading_information'=>'Misleading information',
    'unsafe_behavior'=>'Unsafe behavior',
    'other'=>'Other',
];
$page_title = 'My Reports';
require_once __DIR__ . '/includes/header.php';
?>
<div class="page-header">
  <div><h1 class="page-title"><i class="fas fa-flag"></i> My reports</h1><p class="page-subtitle">Check the review status and outcome of reports you submitted.</p></div>
</div>
<?php if (!$reports): ?>
<div class="empty-state card"><span class="empty-icon"><i class="fas fa-flag"></i></span><h3>No reports submitted</h3><p>Reports you submit will appear here with their review status.</p></div>
<?php else: ?>
<div class="grid" style="gap:1rem;">
  <?php foreach ($reports as $report):
    $target_name = $report['target_type'] === 'store' ? ($report['store_name'] ?? '[deleted store]') : ($report['account_name'] ?? '[deleted account]');
    $status_label = match($report['status']) {'pending'=>'Pending admin review','actioned'=>'Action taken','dismissed'=>'Dismissed',default=>ucfirst($report['status'])};
  ?>
  <article class="card">
    <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:1rem;flex-wrap:wrap;">
      <div>
        <div style="font-weight:700;color:var(--text-primary);"><?= htmlspecialchars(ucfirst($report['target_type'])) ?>: <?= htmlspecialchars($target_name) ?></div>
        <div class="form-hint"><?= htmlspecialchars($reason_labels[$report['reason']] ?? $report['reason']) ?> · Submitted <?= date('M j, Y', strtotime($report['created_at'])) ?></div>
      </div>
      <span class="status <?= $report['status']==='pending'?'status-pending':($report['status']==='actioned'?'status-delivered':'status-cancelled') ?>"><?= htmlspecialchars($status_label) ?></span>
    </div>
    <p style="color:var(--text-secondary);margin:.75rem 0;white-space:pre-wrap;"><?= htmlspecialchars($report['details']) ?></p>
    <?php if ($report['status'] !== 'pending'): ?>
    <div style="padding:.8rem;background:var(--bg-mid);border:1px solid var(--border-color);border-radius:var(--radius-sm);">
      <strong style="font-size:.82rem;">Admin update<?= $report['reviewed_at'] ? ' · ' . date('M j, Y', strtotime($report['reviewed_at'])) : '' ?></strong>
      <p style="margin:.25rem 0 0;color:var(--text-secondary);white-space:pre-wrap;"><?= htmlspecialchars($report['admin_decision'] ?? ($report['status']==='dismissed' ? 'No action was taken.' : 'An admin action was taken.')) ?></p>
    </div>
    <?php else: ?>
    <div class="form-hint"><i class="fas fa-clock"></i> We’ll notify you when an admin reviews this report.</div>
    <?php endif; ?>
  </article>
  <?php endforeach; ?>
</div>
<?php endif; ?>
<?php if ($total_pages > 1): ?><nav class="pagination" aria-label="Report pages" style="justify-content:center;margin:1.5rem auto;">
  <?php for ($i=1; $i<=$total_pages; $i++): ?><a class="page-btn <?= $i===$page?'active':'' ?>" href="<?= url('/my-reports.php?page='.$i) ?>"><?= $i ?></a><?php endfor; ?>
</nav><?php endif; ?>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
