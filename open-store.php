<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
startSession();
requireLogin();
$user = getCurrentUser();
$account = db_query_one($conn, "SELECT * FROM user_accounts WHERE user_id=?", 'i', [(int)$user['user_id']]);
if (in_array($user['role'], ['admin','super_admin'], true)) { header('Location: ' . url('/admin/dashboard.php')); exit; }
$existing_store = db_query_one($conn, "SELECT * FROM stores WHERE user_id=?", 'i', [(int)$user['user_id']]);
if ($existing_store && (int)$existing_store['is_verified'] && (int)$existing_store['is_active']) { header('Location: ' . url('/seller/dashboard.php')); exit; }
$error = '';
$store_name = trim(($user['username'] ?? 'Creator') . "'s Store");
$description = '';
$address = '';
$address_town  = trim($_POST['address_town'] ?? '');
$address_city  = trim($_POST['address_city'] ?? '');
$address_country = trim($_POST['address_country'] ?? '');
$social_link = trim($_POST['social_link'] ?? '');
$id_type = trim($_POST['id_type'] ?? '');
    $id_upload = $_FILES['government_id'] ?? null;
    $valid_id_types = ['national_id','passport','drivers_license','postal_id','umid','other_government_id'];
    if ($existing_store) $error = 'This store application is pending review and cannot be edited.';
    elseif ($store_name === '' || strlen($store_name) > 100) $error = 'Enter a store name between 1 and 100 characters.';
    elseif (strlen($address) < 8 && strlen($address_town . ', ' . $address_city) < 8) $error = 'Enter a complete store or return address (or town/city).';
    elseif (!filter_var($social_link, FILTER_VALIDATE_URL) || !preg_match('/^https:\/\//i', $social_link)) $error = 'Enter a valid HTTPS store profile or website.';
    elseif (strlen($description) < 20 || strlen($description) > 2000) $error = 'Describe your store in at least 20 characters.';
    elseif (!in_array($id_type, $valid_id_types, true)) $error = 'Choose a valid government-issued photo ID type.';
    elseif (!$id_upload || $id_upload['error'] !== UPLOAD_ERR_OK) $error = 'Upload a clear image or PDF of your government-issued ID.';
    elseif ((int)$id_upload['size'] > 5 * 1024 * 1024) $error = 'Your ID file must be 5 MB or smaller.';
    elseif (empty($_POST['application_agreement'])) $error = 'Confirm the store application agreement to continue.';
    else {
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($id_upload['tmp_name']);
        $extensions = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','application/pdf'=>'pdf'];
        if (!isset($extensions[$mime])) $error = 'Use a JPG, PNG, WebP, or PDF file for your ID.';
        elseif (str_starts_with($mime, 'image/') && @getimagesize($id_upload['tmp_name']) === false) $error = 'The selected ID image is invalid.';
        else {
            $private_dir = __DIR__ . '/storage/private/creator_ids';
            if (!is_dir($private_dir) && !mkdir($private_dir, 0700, true) && !is_dir($private_dir)) $error = 'Secure ID storage is unavailable.';
            else {
                $id_filename = bin2hex(random_bytes(24)) . '.' . $extensions[$mime];
                $id_relative_path = 'creator_ids/' . $id_filename;
                $new_id_full_path = $private_dir . '/' . $id_filename;
                if (!move_uploaded_file($id_upload['tmp_name'], $new_id_full_path)) $error = 'Your ID could not be stored securely.';
            }
        }
    }

    if ($error === '' && $new_id_full_path) {
        $user_id = (int)$user['user_id'];
        $slug_base = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $store_name), '-'));
        $store_slug = substr(($slug_base ?: 'creator-store') . '-' . $user_id, 0, 100);
        try {
            $conn->begin_transaction();
            db_execute($conn,
                "INSERT INTO stores (user_id,store_name,store_slug,social_link,application_agreed_at,id_type,id_document_path,contact_phone,address,address_town,address_city,address_country,description,is_verified,is_active) VALUES (?,?,?,?,NOW(),?,?,?,?,?,?,?,?,0,0)",
                'isssssssssiii', [$user_id,$store_name,$store_slug,$social_link,$id_type,$id_relative_path,$account['phone'],$address,$address_town,$address_city,$address_country,$description]
            );
            db_execute($conn, "INSERT INTO notifications (user_id,title,message,type,link) VALUES (?,?,?,?,?)", 'issss', [$user_id,'Store application submitted','Your store details and ID are waiting for admin review. Store tools stay locked until approval.','store',url('/open-store.php')]);
            $conn->commit();
            header('Location: ' . url('/open-store.php?submitted=1')); exit;
        } catch (Throwable $e) {
            $conn->rollback();
            if (is_file($new_id_full_path)) @unlink($new_id_full_path);
            $error = 'Could not submit your store application. Please try again.';
        }
    } elseif ($new_id_full_path && is_file($new_id_full_path)) {
        @unlink($new_id_full_path);
    }
$page_title = 'Open a Creator Store';
require_once __DIR__ . '/includes/header.php';
?>

<div style="max-width:680px;margin:0 auto;">
  <h1 class="page-title"><i class="fas fa-store"></i> Open a Creator Store</h1>
  <p class="page-subtitle">Apply to sell on Costplay Wonderland. An admin must review and approve your application before your store or listings become public.</p>
  <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
  <?php if (!empty($_GET['submitted'])): ?><div class="alert alert-success"><i class="fas fa-check-circle"></i> Your store application was submitted for review.</div><?php endif; ?>
  <?php if ($existing_store): ?>
  <div class="card"><div class="alert alert-info"><i class="fas fa-lock"></i> <strong><?= htmlspecialchars($existing_store['store_name']) ?></strong> is pending admin approval. Store settings, products, and orders remain read-only until the application is approved.</div><p class="form-hint">Submitted <?= htmlspecialchars(date('M j, Y', strtotime($existing_store['created_at']))) ?>. You will receive a notification when an admin reviews it.</p></div>
  <?php else: ?>
  <form method="POST" enctype="multipart/form-data" action="<?= url('/open-store.php') ?>" class="card" style="display:grid;gap:1rem;">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="open_store">
    <div class="form-group"><label for="store-name" class="form-label">Store name</label><input id="store-name" name="store_name" class="form-control" maxlength="100" required value="<?= htmlspecialchars($store_name) ?>"></div>
    <div class="form-group"><label for="store-address" class="form-label">Store or return address</label><input id="store-address" name="address" class="form-control" maxlength="255" value="<?= htmlspecialchars($address) ?>" placeholder="City and street"></div>
    <div class="form-group"><label for="store-town" class="form-label">Town / City</label><input id="store-town" name="address_town" class="form-control" maxlength="100" value="<?= htmlspecialchars($address_town) ?>" placeholder="e.g. Metro Manila"></div>
    <div class="form-group"><label for="store-country" class="form-label">Country</label><input id="store-country" name="address_country" class="form-control" maxlength="100" value="<?= htmlspecialchars($address_country) ?>" placeholder="e.g. Philippines"></div>
    <div class="form-group"><label for="store-social" class="form-label">Store website or social profile</label><input id="store-social" name="social_link" class="form-control" type="url" required value="<?= htmlspecialchars($social_link) ?>" placeholder="https://..."></div>
    <div class="grid grid-2" style="gap:1rem;">
      <div class="form-group"><label for="store-id-type" class="form-label">Government-issued ID type</label><select id="store-id-type" name="id_type" class="form-control" required><option value="">Choose ID type</option><?php foreach (['national_id'=>'National ID / PhilSys','passport'=>'Passport','drivers_license'=>"Driver's license",'postal_id'=>'Postal ID','umid'=>'UMID','other_government_id'=>'Other government ID'] as $value=>$label): ?><option value="<?= $value ?>" <?= $id_type===$value?'selected':'' ?>><?= htmlspecialchars($label) ?></option><?php endforeach; ?></select></div>
      <div class="form-group"><label for="government-id" class="form-label">ID image or PDF</label><input id="government-id" name="government_id" type="file" class="form-control" accept="image/jpeg,image/png,image/webp,application/pdf" required><small class="form-hint">JPG, PNG, WebP, or PDF · up to 5 MB. Admins review it privately.</small></div>
    </div>
    <div class="form-group"><label for="store-description" class="form-label">About the store</label><textarea id="store-description" name="description" class="form-control" rows="4" minlength="20" maxlength="2000" required placeholder="What does your store make or offer?"><?= htmlspecialchars($description) ?></textarea></div>
    <label style="display:flex;align-items:flex-start;gap:.65rem;line-height:1.5;color:var(--text-secondary);"><input type="checkbox" name="application_agreement" value="1" required style="margin-top:.25rem;"><span>I confirm this store information and ID are accurate and agree to the marketplace rules.</span></label>
    <div class="alert alert-info"><i class="fas fa-id-card"></i> Your account name and phone are attached automatically. Submit your ID here for private admin review. Store tools stay locked until your application is approved.</div>
    <button type="submit" name="action" value="open_store" class="btn btn-primary"><i class="fas fa-paper-plane"></i> Submit for admin review</button>
  </form>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
