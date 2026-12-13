<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/image_uploads.php';
startSession();
requireLogin();

$user_id    = $_SESSION['user_id'];
$page_title = 'My Profile';

$user    = db_query_one($conn,"SELECT * FROM user_accounts WHERE user_id=?","i",[$user_id]);
$profile = db_query_one($conn,"SELECT * FROM customer_profiles WHERE user_id=?","i",[$user_id]);
$msg = $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'update_profile') {
        $first = trim($_POST['first_name'] ?? '');
        $last  = trim($_POST['last_name']  ?? '');
        $phone = trim($_POST['phone']      ?? '');
        $addr  = trim($_POST['address']    ?? '');
        $avatar_url = trim($_POST['avatar_url'] ?? ($user['avatar_url'] ?? ''));
        $new_avatar = null;
        if (!empty($_FILES['avatar_file']) && $_FILES['avatar_file']['error'] !== UPLOAD_ERR_NO_FILE) {
            try {
                $new_avatar = uploadPublicImage($_FILES['avatar_file'], 'avatars');
            } catch (RuntimeException $upload_error) {
                $err = $upload_error->getMessage();
            }
        }

        if (!$err) {
            // Name and phone are account facts: keep one source of truth.
            db_execute($conn,"UPDATE user_accounts SET first_name=?,last_name=?,phone=? WHERE user_id=?",
                'sssi',[$first,$last,$phone,$user_id]);
            if ($profile) {
                db_execute($conn,"UPDATE customer_profiles SET address=? WHERE user_id=?",'si',[$addr,$user_id]);
            } else {
                db_execute($conn,"INSERT INTO customer_profiles (user_id,address) VALUES (?,?)",'is',[$user_id,$addr]);
            }
        }
        if (!$err) {
            $old_avatar = $user['avatar_url'] ?? null;
            $final_avatar = $new_avatar ?? $avatar_url;
            if ($final_avatar !== $old_avatar) {
                db_execute($conn, "UPDATE user_accounts SET avatar_url=? WHERE user_id=?", 'si', [$final_avatar, $user_id]);
                deleteUploadedImage($old_avatar);
            }
            // Reload the saved value so the read-only profile card and account menu
            // always render the avatar currently stored for this account.
            $user = db_query_one($conn, "SELECT * FROM user_accounts WHERE user_id=?", 'i', [$user_id]);
            $_SESSION['avatar'] = $user['avatar_url'] ?? null;
            $profile = db_query_one($conn,"SELECT * FROM customer_profiles WHERE user_id=?","i",[$user_id]);
            $msg = 'Profile updated!';
        }

    } elseif ($action === 'change_password') {
        $current = $_POST['current_password'] ?? '';
        $new_pw  = $_POST['new_password']     ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        if (!password_verify($current, $user['password_hash'])) {
            $err = 'Current password is incorrect.';
        } elseif (strlen($new_pw) < 6) {
            $err = 'New password must be at least 6 characters.';
        } elseif ($new_pw !== $confirm) {
            $err = 'Passwords do not match.';
        } else {
            $hash = password_hash($new_pw, PASSWORD_BCRYPT);
            db_execute($conn,"UPDATE user_accounts SET password_hash=? WHERE user_id=?","si",[$hash,$user_id]);
            $msg = 'Password changed successfully!';
        }
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<div style="max-width:800px;margin:0 auto;">
  <h1 class="page-title"><i class="fas fa-user"></i> My Profile</h1>
  <p class="page-subtitle">Manage your Costplay Wonderland account</p>

  <?php if ($msg): ?><div class="alert alert-success"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($msg) ?></div><?php endif; ?>
  <?php if ($err): ?><div class="alert alert-error"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($err) ?></div><?php endif; ?>

  <div class="grid grid-2" style="gap:1.5rem;align-items:start;">

    <!-- Profile Info -->
    <div class="card">
      <!-- Avatar Section -->
      <div style="text-align:center;margin-bottom:1.5rem;padding-bottom:1.5rem;border-bottom:1px solid var(--border-color);">
        <div id="profile-picture-display" data-initial="<?= htmlspecialchars(strtoupper(substr($user['username'],0,1)), ENT_QUOTES) ?>" style="width:80px;height:80px;border-radius:50%;background:var(--accent-primary);display:flex;align-items:center;justify-content:center;font-size:2rem;font-weight:800;color:#ffffff;margin:0 auto 0.75rem;box-shadow:var(--shadow-sm);overflow:hidden;">
          <?php if (!empty($user['avatar_url'])): ?><img src="<?= htmlspecialchars($user['avatar_url']) ?>" alt="Profile picture" style="width:100%;height:100%;object-fit:cover;"><?php else: ?><?= strtoupper(substr($user['username'],0,1)) ?><?php endif; ?>
        </div>
        <div style="font-weight:800;font-size:1.15rem;color:var(--text-primary);letter-spacing:-0.01em;"><?= htmlspecialchars($user['username']) ?></div>
        <div style="color:var(--text-muted);font-size:0.85rem;margin-top:0.15rem;"><?= htmlspecialchars($user['email']) ?></div>
        <span class="chip <?= match($user['role']){'super_admin','admin'=>'chip-sale','seller'=>'chip-both',default=>'chip-rent'} ?>" style="margin-top:0.5rem;display:inline-flex;">
          <?= ucwords(str_replace('_',' ',$user['role'])) ?>
        </span>
      </div>

      <div style="display:grid;gap:.65rem;margin-bottom:1rem;">
        <?php foreach ([
          ['First name', $user['first_name'] ?? ''],
          ['Last name', $user['last_name'] ?? ''],
          ['Phone number', $user['phone'] ?? ''],
          ['Delivery address', $profile['address'] ?? ''],
        ] as [$label, $value]): ?>
        <div style="padding:.7rem .85rem;background:var(--bg-mid);border:1px solid var(--border-color);border-radius:var(--radius-sm);">
          <div style="font-size:.72rem;color:var(--text-muted);margin-bottom:.15rem;"><?= htmlspecialchars($label) ?></div>
          <div style="font-size:.9rem;color:var(--text-primary);white-space:pre-wrap;"><?= $value !== '' ? nl2br(htmlspecialchars($value)) : '<span style="color:var(--text-muted);">Not provided</span>' ?></div>
        </div>
        <?php endforeach; ?>
      </div>
      <button type="button" class="btn btn-primary" onclick="openModal('edit-profile-modal')"><i class="fas fa-edit"></i> Edit profile</button>
    </div>

    <div class="modal-overlay" id="edit-profile-modal" role="dialog" aria-modal="true" aria-labelledby="edit-profile-title">
      <section class="modal" style="max-width:620px;">
        <header class="modal-header">
          <h2 class="modal-title" id="edit-profile-title"><i class="fas fa-user-edit"></i> Edit your profile</h2>
          <button type="button" class="modal-close" aria-label="Close" onclick="closeModal('edit-profile-modal')"><i class="fas fa-times"></i></button>
        </header>
        <div class="modal-body">
      <form method="POST" enctype="multipart/form-data" action="<?= url('/profile.php') ?>">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="update_profile">
        <div id="profile-picture-preview" data-initial="<?= htmlspecialchars(strtoupper(substr($user['username'],0,1)), ENT_QUOTES) ?>" style="width:72px;height:72px;border-radius:50%;background:var(--accent-primary);display:flex;align-items:center;justify-content:center;font-size:1.8rem;font-weight:800;color:#fff;margin:0 auto 1rem;overflow:hidden;">
          <?php if (!empty($user['avatar_url'])): ?><img src="<?= htmlspecialchars($user['avatar_url']) ?>" alt="Profile picture preview" style="width:100%;height:100%;object-fit:cover;"><?php else: ?><?= strtoupper(substr($user['username'],0,1)) ?><?php endif; ?>
        </div>
        <div class="form-group">
          <label class="form-label" for="avatar-file">Profile picture (optional)</label>
          <input type="text" inputmode="url" name="avatar_url" class="form-control" value="<?= htmlspecialchars($user['avatar_url'] ?? '') ?>" placeholder="Image URL, or choose a file below">
          <label class="form-label" for="avatar-file" style="margin-top:.5rem;">Or choose a picture file</label>
          <input id="avatar-file" type="file" name="avatar_file" class="form-control" accept="image/jpeg,image/png,image/webp">
          <div class="form-hint">JPG, PNG, or WebP · up to 5 MB</div>
        </div>
        <div class="grid grid-2" style="gap:0.75rem;">
          <div class="form-group">
            <label class="form-label">First Name</label>
            <input type="text" name="first_name" class="form-control" value="<?= htmlspecialchars($user['first_name'] ?? '') ?>">
          </div>
          <div class="form-group">
            <label class="form-label">Last Name</label>
            <input type="text" name="last_name" class="form-control" value="<?= htmlspecialchars($user['last_name'] ?? '') ?>">
          </div>
        </div>
        <div class="form-group">
          <label class="form-label">Phone Number</label>
          <input type="text" name="phone" class="form-control" placeholder="09XXXXXXXXX" value="<?= htmlspecialchars($user['phone'] ?? '') ?>">
        </div>
        <div class="form-group">
          <label class="form-label">Delivery Address</label>
          <textarea name="address" class="form-control" rows="2"><?= htmlspecialchars($profile['address'] ?? '') ?></textarea>
        </div>
        <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Save Profile</button>
      </form>
        </div>
      </section>
    </div>

    <div>
      <!-- Change Password -->
      <div class="card" style="margin-bottom:1.5rem;">
        <h3 style="font-size:0.95rem;font-weight:700;margin-bottom:1.25rem;color:var(--text-primary);"><i class="fas fa-key" style="color:var(--accent-primary);"></i> Change Password</h3>
        <form method="POST" action="<?= url('/profile.php') ?>">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="change_password">
          <div class="form-group">
            <label class="form-label">Current Password</label>
            <input type="password" name="current_password" class="form-control" required>
          </div>
          <div class="form-group">
            <label class="form-label">New Password</label>
            <input type="password" name="new_password" class="form-control" required minlength="6">
          </div>
          <div class="form-group">
            <label class="form-label">Confirm New Password</label>
            <input type="password" name="confirm_password" class="form-control" required>
          </div>
          <button type="submit" class="btn btn-secondary"><i class="fas fa-key"></i> Update Password</button>
        </form>
      </div>

      <!-- Account Stats -->
      <div class="card">
        <h3 style="font-size:0.95rem;font-weight:700;margin-bottom:1rem;color:var(--text-primary);"><i class="fas fa-chart-line" style="color:var(--accent-primary);"></i> Account Stats</h3>
        <?php
        $acct_stats = db_query_one($conn,
            "SELECT
               (SELECT COUNT(*) FROM orders WHERE user_id=?) AS total_orders,
               (SELECT COUNT(*) FROM rentals WHERE user_id=?) AS total_rentals,
               (SELECT COUNT(*) FROM wishlists WHERE user_id=?) AS wishlist_count,
               (SELECT COUNT(*) FROM reviews WHERE user_id=?) AS reviews_count",
            'iiii', [$user_id,$user_id,$user_id,$user_id]);
        $acct_items = [
            ['fas fa-box','Total Orders',   $acct_stats['total_orders']],
            ['fas fa-calendar-check','Total Rentals',  $acct_stats['total_rentals']],
            ['fas fa-heart','Wishlist Items', $acct_stats['wishlist_count']],
            ['fas fa-star','Reviews Written',$acct_stats['reviews_count']],
        ];
        ?>
        <div style="display:flex;flex-direction:column;gap:0.5rem;">
          <?php foreach ($acct_items as [$icon,$label,$val]): ?>
          <div style="display:flex;justify-content:space-between;align-items:center;padding:0.6rem 0.85rem;background:var(--bg-mid);border:1px solid var(--border-color);border-radius:var(--radius-sm);">
            <span style="color:var(--text-secondary);font-size:0.88rem;display:flex;align-items:center;gap:0.5rem;"><i class="<?= $icon ?>" style="color:var(--accent-primary);"></i> <?= $label ?></span>
            <span style="font-weight:700;color:var(--text-primary);" class="tabular-nums"><?= number_format($val) ?></span>
          </div>
          <?php endforeach; ?>
        </div>
        <div style="margin-top:1rem;font-size:0.78rem;color:var(--text-muted);" class="tabular-nums">
          Member since <?= !empty($user['created_at']) ? date('F Y', strtotime($user['created_at'])) : date('F Y') ?>
        </div>
      </div>
    </div>

  </div>
</div>

<script>
const avatarUrlInput = document.querySelector('input[name="avatar_url"]');
const avatarFileInput = document.getElementById('avatar-file');
const avatarPreview = document.getElementById('profile-picture-preview');
const avatarDisplay = document.getElementById('profile-picture-display');
const headerAvatarDisplay = document.getElementById('header-user-avatar');
function showAvatarPreview(src) {
  if (!avatarPreview) return;
  [avatarPreview, avatarDisplay, headerAvatarDisplay].forEach(container => {
    if (!container) return;
    if (!src) {
      const initial = document.createElement('span');
      initial.textContent = container.dataset.initial || '';
      container.replaceChildren(initial);
      return;
    }
    let image = container.querySelector('img');
    if (!image) {
      image = document.createElement('img');
      image.alt = 'Profile picture preview';
      image.style.cssText = 'width:100%;height:100%;object-fit:cover;';
      container.replaceChildren(image);
    }
    image.src = src;
  });
}
avatarUrlInput?.addEventListener('input', () => {
  if (avatarFileInput) avatarFileInput.value = '';
  showAvatarPreview(avatarUrlInput.value.trim());
});
avatarFileInput?.addEventListener('change', () => {
  const file = avatarFileInput.files?.[0];
  if (file) showAvatarPreview(URL.createObjectURL(file));
});
<?php if (($_POST['action'] ?? '') === 'update_profile' && $err): ?>openModal('edit-profile-modal');<?php endif; ?>
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
