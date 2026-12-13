<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
startSession();
requireLogin();

$reporter_id = (int)$_SESSION['user_id'];
$target_type = $_POST['target_type'] ?? $_GET['type'] ?? '';
$target_id = (int)($_POST['target_id'] ?? $_GET['id'] ?? 0);
$error = '';
$target = null;

if (!in_array($target_type, ['account','store'], true) || $target_id <= 0) {
    http_response_code(400);
    exit('Invalid report target.');
}
if ($target_type === 'account') {
    $target = db_query_one($conn, "SELECT user_id AS id, username AS name, role FROM user_accounts WHERE user_id=?", 'i', [$target_id]);
    if (!$target || $target_id === $reporter_id || $target['role'] === 'super_admin') {
        http_response_code(404);
        exit('This account cannot be reported.');
    }
} else {
    $target = db_query_one($conn, "SELECT store_id AS id, store_name AS name, user_id FROM stores WHERE store_id=?", 'i', [$target_id]);
    if (!$target || (int)$target['user_id'] === $reporter_id) {
        http_response_code(404);
        exit('This store cannot be reported.');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    $reason = trim($_POST['reason'] ?? '');
    $details = trim($_POST['details'] ?? '');
    $valid_reasons = ['scam_or_fraud','harassment','counterfeit_or_stolen','misleading_information','unsafe_behavior','other'];
    if (!in_array($reason, $valid_reasons, true)) {
        $error = 'Choose a reason for your report.';
    } elseif (strlen($details) < 10 || strlen($details) > 2000) {
        $error = 'Describe what happened in 10 to 2,000 characters.';
    } else {
        $existing = db_query_one($conn,
            "SELECT report_id FROM user_reports WHERE reporter_id=? AND target_type=? AND target_id=? AND status='pending' LIMIT 1",
            'isi', [$reporter_id,$target_type,$target_id]
        );
        if ($existing) {
            $error = 'You already have a pending report about this ' . $target_type . '.';
        } else {
            $new_report_id = db_execute($conn,
                "INSERT INTO user_reports (reporter_id,target_type,target_id,reason,details) VALUES (?,?,?,?,?)",
                'isiss', [$reporter_id,$target_type,$target_id,$reason,$details]
            );
            db_execute($conn, "INSERT INTO notifications (user_id,title,message,type,link) VALUES (?,?,?,?,?)",
                'issss', [$reporter_id,'Report received','Your report is pending admin review.', 'report',url('/my-reports.php')]);
            $admins = db_query($conn, "SELECT user_id FROM user_accounts WHERE role IN ('admin','super_admin') AND is_active=1");
            foreach ($admins as $admin) {
                db_execute($conn, "INSERT INTO notifications (user_id,title,message,type,link) VALUES (?,?,?,?,?)",
                    'issss', [(int)$admin['user_id'],'New report submitted','A ' . $target_type . ' report is waiting for review.', 'report',url('/admin/reports.php')]);
            }
            header('Location: ' . url('/report.php?submitted=1&type=' . $target_type . '&id=' . $target_id));
            exit;
        }
    }
}

$page_title = 'Report ' . ucfirst($target_type);
require_once __DIR__ . '/includes/header.php';
?>
<main style="max-width:680px;margin:2rem auto;padding:0 1rem;">
  <div class="page-header">
    <div><h1 class="page-title"><i class="fas fa-flag"></i> Report <?= htmlspecialchars($target_type) ?></h1><p class="page-subtitle"><?= htmlspecialchars($target['name']) ?></p></div>
    <a href="<?= url('/chat.php') ?>" class="btn btn-outline">Back</a>
  </div>
  <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
  <?php if (!empty($_GET['submitted'])): ?>
  <div class="alert alert-success"><i class="fas fa-check-circle"></i> Report received. An admin will review it before taking any action.</div>
  <?php else: ?>
  <form method="POST" action="<?= url('/report.php') ?>" class="card" style="display:grid;gap:1rem;">
    <?= csrfField() ?>
    <input type="hidden" name="target_type" value="<?= htmlspecialchars($target_type) ?>">
    <input type="hidden" name="target_id" value="<?= (int)$target_id ?>">
    <div class="alert alert-info"><i class="fas fa-info-circle"></i> Reports are reviewed by an admin. Submitting a report does not automatically suspend an account or disable a store.</div>
    <div class="form-group">
      <label class="form-label" for="report-reason">Reason</label>
      <select id="report-reason" name="reason" class="form-control" required>
        <option value="">Choose a reason</option>
        <?php foreach (['scam_or_fraud'=>'Scam or fraud','harassment'=>'Harassment or abuse','counterfeit_or_stolen'=>'Counterfeit or stolen items','misleading_information'=>'Misleading information','unsafe_behavior'=>'Unsafe behavior','other'=>'Other'] as $value=>$label): ?>
        <option value="<?= $value ?>" <?= ($_POST['reason'] ?? '') === $value ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-group">
      <label class="form-label" for="report-details">What happened?</label>
      <textarea id="report-details" name="details" class="form-control" rows="5" minlength="10" maxlength="2000" required placeholder="Include useful details such as dates or order numbers."><?= htmlspecialchars($_POST['details'] ?? '') ?></textarea>
    </div>
    <button type="submit" class="btn btn-primary"><i class="fas fa-paper-plane"></i> Submit report</button>
  </form>
  <?php endif; ?>
</main>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
