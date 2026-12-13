<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
startSession();
requireRole(['admin','super_admin']);
$error = $success = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'add_media') {
        $title = trim($_POST['title'] ?? '');
        $type = $_POST['media_type'] ?? 'anime';
        if ($title === '' || strlen($title) > 200 || !in_array($type, ['anime','manga','game','movie','series','other'], true)) $error = 'Enter a valid media title and type.';
        else {
            db_execute($conn, "INSERT INTO media_titles (title,media_type_id) VALUES (?,(SELECT media_type_id FROM media_types WHERE name=?))", 'ss', [$title,$type]);
            $success = 'Media option added.';
        }
    } elseif ($action === 'delete_media') {
        db_execute($conn, "DELETE FROM media_titles WHERE media_id=?", 'i', [(int)($_POST['media_id'] ?? 0)]);
        $success = 'Media option removed.';
    } elseif ($action === 'add_category') {
        $name = trim($_POST['name'] ?? '');
        $slug = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $name), '-'));
        if ($name === '' || strlen($name) > 100 || $slug === '') $error = 'Enter a valid category name.';
        else {
            try { db_execute($conn, "INSERT INTO categories (name,slug) VALUES (?,?)", 'ss', [$name,$slug]); $success = 'Category added.'; }
            catch (Throwable $e) { $error = 'That category already exists or could not be saved.'; }
        }
    } elseif ($action === 'delete_category') {
        db_execute($conn, "DELETE FROM categories WHERE category_id=?", 'i', [(int)($_POST['category_id'] ?? 0)]);
        $success = 'Category removed.';
    }
}
$media = db_query($conn, "SELECT m.*, mt.name AS media_type FROM media_titles m JOIN media_types mt ON mt.media_type_id=m.media_type_id ORDER BY mt.name,m.title");
$categories = db_query($conn, "SELECT * FROM categories ORDER BY name");
$page_title = 'Catalog Options';
require_once __DIR__ . '/../includes/header.php';
?>
<h1 class="page-title"><i class="fas fa-list"></i> Catalog Options</h1>
<p class="page-subtitle">Manage the media and category choices used in product forms.</p>
<?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<div class="grid grid-2" style="gap:1rem;align-items:start;">
  <section class="card"><h2 class="section-title">Media and anime</h2><form method="POST" style="display:grid;gap:.7rem;margin:1rem 0;"><?= csrfField() ?><input type="hidden" name="action" value="add_media"><input name="title" class="form-control" maxlength="200" placeholder="e.g. Jujutsu Kaisen" required><div style="display:flex;gap:.5rem;"><select name="media_type" class="form-control"><?php foreach (['anime','manga','game','movie','series','other'] as $type): ?><option value="<?= $type ?>"><?= ucfirst($type) ?></option><?php endforeach; ?></select><button class="btn btn-primary">Add media</button></div></form><div style="display:grid;gap:.45rem;"><?php foreach ($media as $row): ?><div style="display:flex;justify-content:space-between;align-items:center;padding:.55rem;border:1px solid var(--border-color);border-radius:8px;"><span><?= htmlspecialchars($row['title']) ?> <small class="form-hint"><?= htmlspecialchars($row['media_type']) ?></small></span><form method="POST"><?= csrfField() ?><input type="hidden" name="action" value="delete_media"><input type="hidden" name="media_id" value="<?= (int)$row['media_id'] ?>"><button class="btn btn-outline btn-sm" title="Remove"><i class="fas fa-trash"></i></button></form></div><?php endforeach; ?></div></section>
  <section class="card"><h2 class="section-title">Product categories</h2><form method="POST" style="display:flex;gap:.5rem;margin:1rem 0;"><?= csrfField() ?><input type="hidden" name="action" value="add_category"><input name="name" class="form-control" maxlength="100" placeholder="e.g. Props" required><button class="btn btn-primary">Add category</button></form><div style="display:grid;gap:.45rem;"><?php foreach ($categories as $row): ?><div style="display:flex;justify-content:space-between;align-items:center;padding:.55rem;border:1px solid var(--border-color);border-radius:8px;"><span><?= htmlspecialchars($row['name']) ?></span><form method="POST"><?= csrfField() ?><input type="hidden" name="action" value="delete_category"><input type="hidden" name="category_id" value="<?= (int)$row['category_id'] ?>"><button class="btn btn-outline btn-sm" title="Remove"><i class="fas fa-trash"></i></button></form></div><?php endforeach; ?></div></section>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
