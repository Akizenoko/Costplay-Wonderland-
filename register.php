<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
startSession();
if (isLoggedIn()) { header('Location: ' . url('/home.php')); exit; }
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';
    $first = trim($_POST['first_name'] ?? '');
    $middle = strtoupper(trim($_POST['middle_initial'] ?? ''));
    $last = trim($_POST['last_name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $otp = trim($_POST['phone_otp'] ?? '');
    if (strlen($username) < 3 || !preg_match('/^[A-Za-z0-9_.-]{3,50}$/', $username)) $error = 'Use a username with at least 3 letters or numbers.';
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $error = 'Enter a valid email address.';
    elseif ($first === '' || strlen($first) > 60 || $last === '' || strlen($last) > 60) $error = 'Enter your first and last name.';
    elseif ($middle !== '' && !preg_match('/^[A-Z]\\.?$/', $middle)) $error = 'Enter only one middle initial.';
    elseif (!preg_match('/^[+0-9() .-]{7,24}$/', $phone)) $error = 'Enter a valid phone number.';
    elseif ($otp !== '123456') $error = 'The demo OTP is incorrect. Enter 123456 to verify this phone number.';
    elseif (strlen($password) < 8 || !preg_match('/[A-Z]/', $password) || !preg_match('/[a-z]/', $password) || !preg_match('/[0-9]/', $password)) $error = 'Use at least 8 characters with uppercase, lowercase, and a number.';
    elseif ($password !== $confirm) $error = 'Passwords do not match.';
    else {
        try {
            $conn->begin_transaction();
            $result = register($conn, ['username'=>$username,'email'=>$email,'password'=>$password,'role'=>'customer']);
            if (!$result['success']) throw new RuntimeException($result['message']);
            $uid = (int)$result['user_id'];
            db_execute($conn, "UPDATE user_accounts SET first_name=?, middle_initial=?, last_name=?, phone=?, phone_verified=1, is_approved=1, approval_status='approved', approved_at=NOW() WHERE user_id=?", 'ssssi', [$first,$middle,$last,$phone,$uid]);
            $conn->commit();
            $signed_in = login($conn, $email, $password);
            if ($signed_in['success']) { header('Location: ' . url('/home.php?registered=1')); exit; }
            header('Location: ' . url('/login.php?registered=1'));
            exit;
        } catch (Throwable $e) {
            $conn->rollback();
            $error = $e instanceof RuntimeException ? $e->getMessage() : 'Could not create your account. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Create Account — Costplay Wonderland</title>
  <base href="<?= BASE_URL ?>/">
  <script src="<?= url('/assets/js/theme.js') ?>?v=1"></script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@300;400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <link rel="stylesheet" href="<?= url('/assets/css/main.css') ?>?v=<?= filemtime(__DIR__ . '/assets/css/main.css') ?: 1 ?>">
  <script>window.BASE_URL = <?= json_encode(BASE_URL) ?>;</script>
  <style>
    body {
      display: flex;
      min-height: 100vh;
      align-items: center;
      justify-content: center;
      padding: 1.5rem;
      background-color: var(--bg-deep);
    }
    .auth-card {
      width: 100%;
      max-width: 760px;
      background: #ffffff;
      border: 1px solid var(--border-color);
      border-radius: var(--radius-card);
      padding: 2.5rem 2.25rem;
      box-shadow: var(--shadow-elevated);
      position: relative;
    }
    .registration-review-note { padding:.8rem 1rem; margin:1rem 0; border:1px solid var(--border-color); border-radius:var(--radius-sm); background:var(--bg-mid); color:var(--text-secondary); font-size:.82rem; line-height:1.5; }
  </style>
</head>
<body>

<div class="auth-top-actions">
  <a class="auth-home-link" href="<?= url('/home.php') ?>"><i class="fas fa-house" aria-hidden="true"></i><span>Home</span></a>
  <button type="button" class="theme-toggle-floating" data-theme-toggle aria-label="Switch to dark mode" title="Switch to dark mode" aria-pressed="false"><i class="fas fa-moon" aria-hidden="true"></i></button>
</div>

<div class="auth-card">
  <div style="text-align:center;margin-bottom:1.75rem;">
    <a href="<?= url('/index.php') ?>" style="display:inline-flex;align-items:center;justify-content:center;width:48px;height:48px;border-radius:var(--radius-sm);background:var(--accent-primary);color:#fff;font-size:1.35rem;margin-bottom:1rem;box-shadow:var(--shadow-sm);text-decoration:none;">
      <i class="fas fa-masks-theater"></i>
    </a>
    <h1 style="font-size:1.5rem;font-weight:800;color:var(--text-primary);letter-spacing:-0.02em;">Create Your Account</h1>
    <p style="color:var(--text-muted);font-size:0.875rem;margin-top:0.25rem;">Join the Costplay Wonderland marketplace</p>
  </div>

  <?php if ($error): ?>
  <div class="alert alert-error"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?></div>
  <?php endif; ?>

  <form method="POST" enctype="multipart/form-data" action="<?= url('/register.php') ?>" id="register-form">
    <?= csrfField() ?>

    <div class="grid grid-3" style="gap:1rem;">
      <div class="form-group"><label class="form-label" for="first-name">First name</label><input id="first-name" name="first_name" class="form-control" maxlength="60" autocomplete="given-name" required value="<?= htmlspecialchars($_POST['first_name'] ?? '') ?>"></div>
      <div class="form-group"><label class="form-label" for="middle-initial">Middle initial</label><input id="middle-initial" name="middle_initial" class="form-control" maxlength="2" autocomplete="additional-name" value="<?= htmlspecialchars($_POST['middle_initial'] ?? '') ?>" placeholder="Optional"></div>
      <div class="form-group"><label class="form-label" for="last-name">Last name</label><input id="last-name" name="last_name" class="form-control" maxlength="60" autocomplete="family-name" required value="<?= htmlspecialchars($_POST['last_name'] ?? '') ?>"></div>
    </div>
    <div class="grid grid-2" style="gap:1rem;">
      <div class="form-group">
        <label class="form-label" for="phone">Mobile number</label>
        <input id="phone" name="phone" class="form-control" type="tel" pattern="[+0-9() .-]{7,24}" autocomplete="tel" required value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>" placeholder="09XX XXX XXXX">
        <button type="button" class="btn btn-outline btn-sm" id="send-otp-button" style="margin-top:.55rem;"><i class="fas fa-comment-sms"></i> Send OTP</button>
      </div>
      <div class="form-group"><label class="form-label" for="phone-otp">Phone verification OTP</label><input id="phone-otp" name="phone_otp" class="form-control" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required placeholder="6-digit code" value="<?= htmlspecialchars($_POST['phone_otp'] ?? '') ?>"></div>
    </div>
    <div class="registration-review-note"><i class="fas fa-shield-alt"></i> Verify your phone to create your account. Submit a valid ID later if you apply to create a store.</div>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;">
      <div class="form-group" style="margin-bottom:0.75rem;">
        <label class="form-label">Username</label>
        <input type="text" name="username" class="form-control" placeholder="your_handle"
               value="<?= htmlspecialchars($_POST['username'] ?? '') ?>" required minlength="3">
      </div>
      <div class="form-group" style="margin-bottom:0.75rem;">
        <label class="form-label">Email Address</label>
        <input type="email" name="email" class="form-control" placeholder="you@email.com"
               value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required>
      </div>
    </div>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;margin-top:0.5rem;">
      <div class="form-group" style="margin-bottom:0.75rem;">
        <label class="form-label">Password</label>
        <input type="password" name="password" class="form-control" placeholder="8+ characters, upper/lowercase and number" required minlength="8">
      </div>
      <div class="form-group" style="margin-bottom:0.75rem;">
        <label class="form-label">Confirm Password</label>
        <input type="password" name="confirm_password" class="form-control" placeholder="Repeat password" required>
      </div>
    </div>

    <div style="margin:1.25rem 0;padding:0.75rem 1rem;background:var(--bg-mid);border:1px solid var(--border-color);border-radius:var(--radius-sm);font-size:0.8125rem;color:var(--text-secondary);line-height:1.5;">
      <i class="fas fa-shield-alt" style="color:var(--accent-primary);margin-right:0.3rem;"></i>
      By continuing, you agree to the <a href="#" style="color:var(--accent-primary);font-weight:600;">Terms of Service</a> and <a href="#" style="color:var(--accent-primary);font-weight:600;">Rental Protection Policy</a>.
    </div>

    <button type="submit" class="btn btn-primary btn-block btn-lg">
      Create Account
    </button>
  </form>

  <div style="text-align:center;margin-top:1.5rem;color:var(--text-secondary);font-size:0.875rem;">
    Already have an account?
    <a href="<?= url('/login.php') ?>" style="color:var(--accent-primary);font-weight:600;">Sign in here</a>
  </div>
</div>

<div class="modal-overlay" id="demo-otp-modal" role="dialog" aria-modal="true" aria-labelledby="demo-otp-title">
  <section class="modal" style="max-width:420px;">
    <header class="modal-header">
      <h2 class="modal-title" id="demo-otp-title"><i class="fas fa-comment-sms"></i> Demo verification code</h2>
      <button type="button" class="modal-close" aria-label="Close" onclick="closeModal('demo-otp-modal')"><i class="fas fa-times"></i></button>
    </header>
    <div class="modal-body" style="text-align:center;">
      <p id="otp-phone-copy" style="color:var(--text-secondary);">Use this code to verify your phone number.</p>
      <div style="margin:1rem 0;padding:1rem;border:1px dashed var(--border-color);border-radius:12px;background:var(--bg-mid);font-size:2rem;font-weight:800;letter-spacing:.35em;color:var(--text-primary);">123456</div>
      <p class="form-hint">SMS delivery is not configured in this prototype. Enter this code in the phone verification field.</p>
    </div>
    <footer class="modal-footer"><button type="button" class="btn btn-primary" onclick="closeModal('demo-otp-modal');document.getElementById('phone-otp').focus();">Enter code</button></footer>
  </section>
</div>

<script src="<?= url('/assets/js/main.js') ?>"></script>
<script>
document.getElementById('send-otp-button').addEventListener('click', () => {
  const phone = document.getElementById('phone');
  if (!phone.checkValidity()) { phone.reportValidity(); return; }
  document.getElementById('otp-phone-copy').textContent = 'Demo code for ' + phone.value + ':';
  openModal('demo-otp-modal');
});
document.getElementById('register-form').addEventListener('submit', function(e) {
  const pw  = this.querySelector('[name="password"]').value;
  const cpw = this.querySelector('[name="confirm_password"]').value;
  if (pw !== cpw) {
    e.preventDefault();
    Toast.error('Passwords do not match.');
  }
});
</script>
</body>
</html>
