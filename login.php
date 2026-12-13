<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
startSession();

// Already logged in? Redirect
if (isLoggedIn()) {
    requireLogin();
    $role = $_SESSION['role'];
    $dest = match($role) {
        'seller'      => url('/seller/dashboard.php'),
        'admin','super_admin' => url('/admin/dashboard.php'),
        default       => url('/home.php')
    };
    header("Location: $dest");
    exit;
}

$error   = '';
$success = '';
$redirect_target = trim($_POST['redirect'] ?? $_GET['redirect'] ?? '');
if ($redirect_target !== '' && (!str_starts_with($redirect_target, '/') || str_starts_with($redirect_target, '//'))) $redirect_target = '';
$redirect = htmlspecialchars($redirect_target, ENT_QUOTES, 'UTF-8');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    $email    = trim($_POST['email']    ?? '');
    $password = $_POST['password']       ?? '';

    if (!$email || !$password) {
        $error = 'Please fill in all fields.';
    } else {
        $result = login($conn, $email, $password);
        if ($result['success']) {
            $role = $_SESSION['role'];
            $dest = $redirect_target !== '' ? $redirect_target : match($role) {
                'seller'      => url('/seller/dashboard.php'),
                'admin','super_admin' => url('/admin/dashboard.php'),
                default       => url('/home.php')
            };
            header("Location: $dest");
            exit;
        } elseif (!empty($result['suspended'])) {
            header('Location: ' . url('/suspended.php'));
            exit;
        } else {
            $error = $result['message'];
        }
    }
}
$email_value = $_POST['email'] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Login — Costplay Wonderland</title>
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
      max-width: 440px;
      background: #ffffff;
      border: 1px solid var(--border-color);
      border-radius: var(--radius-card);
      padding: 2.5rem 2.25rem;
      box-shadow: var(--shadow-elevated);
      position: relative;
    }

    .password-wrapper { position: relative; }
    .password-toggle {
      position: absolute; right: 0.85rem; top: 50%; transform: translateY(-50%);
      background: none; border: none; color: var(--text-muted); cursor: pointer; font-size: 0.95rem;
      padding: 0.2rem;
    }
    .password-toggle:hover { color: var(--text-primary); }
  </style>
</head>
<body>

<div class="auth-top-actions">
  <a class="auth-home-link" href="<?= url('/home.php') ?>"><i class="fas fa-house" aria-hidden="true"></i><span>Home</span></a>
  <button type="button" class="theme-toggle-floating" data-theme-toggle aria-label="Switch to dark mode" title="Switch to dark mode" aria-pressed="false"><i class="fas fa-moon" aria-hidden="true"></i></button>
</div>

<div class="auth-card">
  <!-- Logo & Title -->
  <div style="text-align:center;margin-bottom:2rem;">
    <a href="<?= url('/index.php') ?>" style="display:inline-flex;align-items:center;justify-content:center;width:48px;height:48px;border-radius:var(--radius-sm);background:var(--accent-primary);color:#fff;font-size:1.35rem;margin-bottom:1rem;box-shadow:var(--shadow-sm);text-decoration:none;">
      <i class="fas fa-masks-theater"></i>
    </a>
    <h1 style="font-size:1.5rem;font-weight:800;color:var(--text-primary);letter-spacing:-0.02em;">Welcome Back</h1>
    <p style="color:var(--text-muted);font-size:0.875rem;margin-top:0.25rem;">Sign in to your Costplay Wonderland account</p>
  </div>

  <?php if ($error): ?>
  <div class="alert alert-error"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?></div>
  <?php endif; ?>
  <?php if (isset($_GET['registered'])): ?>
  <div class="alert alert-success"><i class="fas fa-check-circle"></i> Your account has been created and phone verified. You can sign in now.</div>
  <?php endif; ?>
  <?php if (isset($_GET['account_reactivated'])): ?>
  <div class="alert alert-success"><i class="fas fa-check-circle"></i> Your account has been reactivated. Please sign in.</div>
  <?php endif; ?>
  <?php if (($_GET['application'] ?? '') === 'pending'): ?>
  <div class="alert alert-info"><i class="fas fa-hourglass-half"></i> Your creator store application and ID were submitted for admin review. The store will remain hidden until approval.</div>
  <?php endif; ?>

  <form method="POST" action="<?= url('/login.php') ?>" id="login-form" novalidate>
    <?= csrfField() ?>
    <?php if ($redirect): ?>
    <input type="hidden" name="redirect" value="<?= $redirect ?>">
    <?php endif; ?>

    <div class="form-group">
      <label class="form-label">Email Address</label>
      <input type="email" name="email" class="form-control" placeholder="name@example.com"
             value="<?= htmlspecialchars($email_value) ?>" required autofocus>
    </div>

    <div class="form-group">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:0.35rem;">
        <label class="form-label" style="margin:0;">Password</label>
        <a href="#" style="font-size:0.8125rem;color:var(--accent-primary);font-weight:500;">Forgot password?</a>
      </div>
      <div class="password-wrapper">
        <input type="password" name="password" id="password-input" class="form-control"
               placeholder="Enter your password" required style="padding-right:2.8rem;">
        <button type="button" class="password-toggle" onclick="togglePw()" title="Show/Hide Password">
          <i class="far fa-eye" id="pw-icon"></i>
        </button>
      </div>
    </div>

    <div style="margin-bottom:1.5rem;">
      <label style="display:inline-flex;align-items:center;gap:0.4rem;cursor:pointer;font-size:0.8125rem;color:var(--text-secondary);">
        <input type="checkbox" name="remember" style="accent-color:var(--accent-primary);"> Keep me signed in
      </label>
    </div>

    <button type="submit" class="btn btn-primary btn-block btn-lg">
      Sign In
    </button>
  </form>

  <div style="text-align:center;margin-top:1.5rem;color:var(--text-secondary);font-size:0.875rem;">
    Don't have an account?
    <a href="<?= url('/register.php') ?>" style="color:var(--accent-primary);font-weight:600;">Create an account</a>
  </div>

  <!-- Demo Accounts Reference -->
  <details style="margin-top:1.5rem;background:var(--bg-mid);border:1px solid var(--border-color);border-radius:var(--radius-sm);padding:0.75rem 1rem;">
    <summary style="cursor:pointer;font-size:0.8125rem;color:var(--accent-primary);font-weight:600;">
      <i class="fas fa-key"></i> Quick Demo Accounts
    </summary>
    <div style="margin-top:0.75rem;font-size:0.8125rem;color:var(--text-secondary);line-height:1.9;">
      <div><strong>Super Admin:</strong> <span class="font-mono">superadmin@costplay.com</span></div>
      <div><strong>Admin:</strong> <span class="font-mono">admin@costplay.com</span></div>
      <div><strong>Seller:</strong> <span class="font-mono">otakustore@example.com</span></div>
      <div><strong>Customer:</strong> <span class="font-mono">sakura_chan@example.com</span></div>
      <div style="margin-top:0.35rem;padding:0.35rem 0.6rem;background:#ffffff;border:1px solid var(--border-color);border-radius:var(--radius-xs);font-size:0.75rem;">
        Password for all: <code class="font-mono" style="font-weight:700;">password</code>
      </div>
    </div>
  </details>

</div>

<script src="<?= url('/assets/js/main.js') ?>"></script>
<script>
function togglePw() {
  const input = document.getElementById('password-input');
  const icon  = document.getElementById('pw-icon');
  if (input.type === 'password') {
    input.type = 'text';
    icon.className = 'far fa-eye-slash';
  } else {
    input.type = 'password';
    icon.className = 'far fa-eye';
  }
}
</script>
</body>
</html>
