<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/image_uploads.php';
startSession();
requireRole(['seller']);

$user_id  = $_SESSION['user_id'];
$store_id = $_SESSION['store_id'];
$page_title = 'My Products';

// Handle actions
$msg = $err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $save_as_draft = ($_POST['save_mode'] ?? 'publish') === 'draft';
        $discount_percent = ($_POST['listing_type'] ?? '') === 'rent' ? 0 : max(0, min(90, (float)($_POST['discount_percent'] ?? 0)));
        $pid         = (int)($_POST['product_id'] ?? 0);
        $name        = trim($_POST['product_name'] ?? '');
        $character   = trim($_POST['character_name'] ?? '');
        $desc        = trim($_POST['description'] ?? '');
        $ltype       = $_POST['listing_type'] ?? 'both';
        $sale_price  = $_POST['sale_price']  ? (float)$_POST['sale_price']  : null;
        $rent_price  = $_POST['rental_price'] ? (float)$_POST['rental_price'] : null;
        $deposit     = $_POST['deposit']      ? (float)$_POST['deposit']      : null;
        $size        = trim($_POST['size'] ?? '');
        $stock       = (int)($_POST['stock_quantity'] ?? 1);
        $rent_stock  = (int)($_POST['rental_stock']   ?? 1);
        $condition   = $_POST['condition_rating'] ?? 'new';
        $media_id    = ($_POST['media_id'] ?? '') !== '' ? (int)$_POST['media_id'] : null;
        $category_id = ($_POST['category_id'] ?? '') !== '' ? (int)$_POST['category_id'] : null;
        $is_featured = isset($_POST['is_featured']) ? 1 : 0;
        $main_img    = trim($_POST['main_image'] ?? '');
        $new_product_image = null;
        $size_options = [];
        $selected_sizes = $_POST['available_sizes'] ?? [];
        $size_quantities = $_POST['size_quantity'] ?? [];
        if (is_array($selected_sizes)) foreach ($selected_sizes as $label) {
            $label = trim((string)$label);
            $quantity = max(0, min(100000, (int)($size_quantities[$label] ?? 0)));
            if ($label !== '') $size_options[strtolower($label)] = ['label' => $label, 'stock' => $quantity];
        }
        if (!$size_options && $size !== '' && !str_contains($size, ',')) {
            $size_options[strtolower($size)] = ['label' => $size, 'stock' => $stock];
        }        if ($size_options) {
            $size = substr(array_column(array_values($size_options), 'label')[0] ?? '', 0, 50);
        }

        if (!$err && !empty($_FILES['main_image_file']) && $_FILES['main_image_file']['error'] !== UPLOAD_ERR_NO_FILE) {
            try {
                $main_img = $new_product_image = uploadPublicImage($_FILES['main_image_file'], 'products');
            } catch (RuntimeException $upload_error) {
                $err = $upload_error->getMessage();
            }
        }

        $new_gallery_images = [];
        if (!$err && !empty($_FILES['gallery_image_files']['name']) && is_array($_FILES['gallery_image_files']['name'])) {
            foreach ($_FILES['gallery_image_files']['name'] as $i => $filename) {
                if (($_FILES['gallery_image_files']['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
                $file = ['name' => $filename, 'type' => $_FILES['gallery_image_files']['type'][$i] ?? '', 'tmp_name' => $_FILES['gallery_image_files']['tmp_name'][$i] ?? '', 'error' => $_FILES['gallery_image_files']['error'][$i] ?? UPLOAD_ERR_NO_FILE, 'size' => $_FILES['gallery_image_files']['size'][$i] ?? 0];
                try { $new_gallery_images[] = uploadPublicImage($file, 'products'); }
                catch (RuntimeException $upload_error) { $err = $upload_error->getMessage(); break; }
            }
        }

        if ($err) { if ($new_product_image) deleteUploadedImage($new_product_image); foreach ($new_gallery_images as $image) deleteUploadedImage($image); }
        elseif (!$name) { if ($new_product_image) deleteUploadedImage($new_product_image); foreach ($new_gallery_images as $image) deleteUploadedImage($image); $err = 'Product name is required.'; }
        else {
            $saved_product_id = 0;
            $existing_gallery = [];
            if ($pid) {
                $previous_main = db_query_one($conn, "SELECT main_image FROM products WHERE product_id=? AND store_id=?", 'ii', [$pid, $store_id]);
                $existing_gallery = array_column(db_query($conn, "SELECT image_url FROM product_images WHERE product_id=? ORDER BY sort_order, product_image_id", 'i', [$pid]), 'image_url');
                db_execute($conn,
                    "UPDATE products SET product_name=?,character_name=?,description=?,listing_type=?,
                     sale_price=?,rental_price_per_day=?,rental_deposit=?,size=?,stock_quantity=?,
                     rental_stock=?,condition_rating=?,media_id=?,category_id=?,is_featured=?,main_image=?
                     WHERE product_id=? AND store_id=?",
                    'ssssdddsiisiiisii',
                    [$name,$character,$desc,$ltype,$sale_price,$rent_price,$deposit,$size,
                     $stock,$rent_stock,$condition,$media_id,$category_id,$is_featured,$main_img,$pid,$store_id]);
                $saved_product_id = $pid;
                if ($previous_main && $previous_main['main_image'] !== $main_img) deleteUploadedImage($previous_main['main_image']);
                $msg = 'Product updated successfully!';
            } else {
                $new_id = db_execute($conn,
                    "INSERT INTO products (store_id,product_name,character_name,description,listing_type,
                     sale_price,rental_price_per_day,rental_deposit,size,stock_quantity,rental_stock,
                     condition_rating,media_id,category_id,is_featured,main_image)
                     VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
                    'issssdddsiisiiis',
                    [$store_id,$name,$character,$desc,$ltype,$sale_price,$rent_price,$deposit,$size,
                     $stock,$rent_stock,$condition,$media_id,$category_id,$is_featured,$main_img]);
                $saved_product_id = $new_id;
                if ($new_id) $msg = "Product #$new_id added successfully!";
                else $err = 'The product could not be saved. Please check the details and try again.';
            }
            if ($saved_product_id) {
                db_execute($conn, "UPDATE products SET is_draft=?, is_active=?, discount_percent=? WHERE product_id=? AND store_id=?", 'iidii', [(int)$save_as_draft, (int)!$save_as_draft, $discount_percent, $saved_product_id, $store_id]);
                $gallery = array_values(array_unique(array_filter(array_merge($existing_gallery, $new_gallery_images))));
                db_execute($conn, "DELETE FROM product_images WHERE product_id=?", 'i', [$saved_product_id]);
                foreach ($gallery as $gallery_index => $gallery_image) {
                    if ($gallery_image === $main_img) continue;
                    db_execute($conn, "INSERT INTO product_images (product_id, image_url, sort_order) VALUES (?,?,?)", 'isi', [$saved_product_id, $gallery_image, $gallery_index]);
                }
                db_execute($conn, "DELETE FROM product_size_options WHERE product_id=?", 'i', [$saved_product_id]);
                foreach ($size_options as $option) {
                    db_execute($conn, "INSERT INTO product_size_options (product_id, size_label, stock_quantity) VALUES (?, ?, ?)", 'isi', [$saved_product_id, $option['label'], $option['stock']]);
                }
            }
        }
    } elseif ($action === 'publish_draft') {
        $pid = (int)($_POST['product_id'] ?? 0);
        db_execute($conn, "UPDATE products SET is_draft=0,is_active=1 WHERE product_id=? AND store_id=?", 'ii', [$pid,$store_id]);
        $msg = 'Draft published to your store.';
    } elseif ($action === 'toggle_active') {
        $pid = (int)($_POST['product_id'] ?? 0);
        $conn->query("UPDATE products SET is_active = 1-is_active WHERE product_id=$pid AND store_id=$store_id");
        $msg = 'Product status updated.';
    } elseif ($action === 'delete') {
        $pid = (int)($_POST['product_id'] ?? 0);
        $conn->query("UPDATE products SET is_active=0 WHERE product_id=$pid AND store_id=$store_id");
        $msg = 'Product removed.';
    }
}

$edit_product = null;
if (!empty($_GET['edit'])) {
    $edit_product = db_query_one($conn,
        "SELECT * FROM products WHERE product_id=? AND store_id=?",
        'ii', [(int)$_GET['edit'], $store_id]);
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save' && !empty($_POST['product_id'])) {
    $edit_product = db_query_one($conn,
        "SELECT * FROM products WHERE product_id=? AND store_id=?",
        'ii', [(int)$_POST['product_id'], $store_id]);
}

$save_error_post = $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save' && $err !== '';
if ($save_error_post) {
    $posted_fields = [
        'product_name' => 'product_name', 'character_name' => 'character_name', 'description' => 'description',
        'listing_type' => 'listing_type', 'sale_price' => 'sale_price', 'rental_price_per_day' => 'rental_price',
        'rental_deposit' => 'deposit', 'discount_percent' => 'discount_percent', 'size' => 'size',
        'stock_quantity' => 'stock_quantity', 'rental_stock' => 'rental_stock', 'condition_rating' => 'condition_rating',
        'media_id' => 'media_id', 'category_id' => 'category_id', 'main_image' => 'main_image',
    ];
    foreach ($posted_fields as $field => $post_key) {
        if (array_key_exists($post_key, $_POST)) $edit_product[$field] = $_POST[$post_key];
    }
    $edit_product['is_featured'] = isset($_POST['is_featured']) ? 1 : 0;
    $edit_size_options = [];
    foreach (($_POST['available_sizes'] ?? []) as $label) {
        $label = trim((string)$label);
        if ($label !== '') $edit_size_options[] = ['size_label' => $label, 'stock_quantity' => (int)($_POST['size_quantity'][$label] ?? 0)];
    }
} else {
    $edit_size_options = $edit_product ? db_query($conn, "SELECT size_label, stock_quantity FROM product_size_options WHERE product_id=? ORDER BY product_size_id", 'i', [(int)$edit_product['product_id']]) : [];
}
$is_editing = !empty($edit_product['product_id']);
$show_form = (!empty($_GET['action']) && $_GET['action']==='new') || $is_editing || $save_error_post;

$product_page = max(1, (int)($_GET['page'] ?? 1));
$products_per_page = 10;
$products_offset = ($product_page - 1) * $products_per_page;
$product_total = (int)(db_query_one($conn, "SELECT COUNT(*) AS total FROM products WHERE store_id=?", 'i', [$store_id])['total'] ?? 0);
$product_pages = max(1, (int)ceil($product_total / $products_per_page));

// Products list
$products = db_query($conn,
    "SELECT p.*, m.title AS franchise, c.name AS cat_name,
            (SELECT GROUP_CONCAT(CONCAT(pso.size_label, ': ', pso.stock_quantity) ORDER BY pso.product_size_id SEPARATOR ' · ')
             FROM product_size_options pso WHERE pso.product_id=p.product_id) AS size_stock_summary
     FROM products p
     LEFT JOIN media_titles m ON m.media_id=p.media_id
     LEFT JOIN categories c ON c.category_id=p.category_id
     WHERE p.store_id=?
     ORDER BY p.created_at DESC LIMIT ? OFFSET ?", 'iii', [$store_id,$products_per_page,$products_offset]);

$media_list    = db_query($conn, "SELECT m.*, mt.name AS media_type FROM media_titles m JOIN media_types mt ON mt.media_type_id=m.media_type_id ORDER BY m.title");
$category_list = db_query($conn, "SELECT * FROM categories ORDER BY name");

require_once __DIR__ . '/../includes/header.php';
?>

<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:2rem;flex-wrap:wrap;gap:1rem;">
  <div>
    <h1 class="page-title"><i class="fas fa-mask"></i> My Products</h1>
    <p class="page-subtitle"><?= number_format($product_total) ?> products in your store</p>
  </div>
  <a href="<?= url('/seller/products.php?action=new') ?>" class="btn btn-primary"><i class="fas fa-plus"></i> Add New Product</a>
</div>

<?php if ($msg): ?><div class="alert alert-success"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-error"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($err) ?></div><?php endif; ?>

<!-- ═══ ADD / EDIT FORM ════════════════════════════════════════ -->
<?php $preview_image = cosplayPlaceholderImage($edit_product['main_image'] ?? null, (int)($edit_product['product_id'] ?? 0)); ?>
<div id="product-form-modal" class="modal-overlay<?= $show_form ? ' active' : '' ?>">
<div class="modal product-editor-modal" role="dialog" aria-modal="true" aria-labelledby="product-editor-title">
  <div class="modal-header">
  <h2 id="product-editor-title" class="modal-title">
    <?= $is_editing ? '<i class="fas fa-edit" style="color:var(--accent-primary);"></i> Edit Product' : '<i class="fas fa-plus" style="color:var(--accent-primary);"></i> Add New Product' ?>
  </h2>
  <button type="button" class="modal-close" onclick="window.location.href='<?= url('/seller/products.php') ?>'" aria-label="Close product editor"><i class="fas fa-times"></i></button>
  </div>
  <div class="modal-body">
  <form method="POST" enctype="multipart/form-data" action="<?= url('/seller/products.php') ?>">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="save">
    <?php if ($save_error_post): ?><div class="alert alert-error" role="alert"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($err) ?></div><?php endif; ?>
    <?php if ($is_editing): ?>
    <input type="hidden" name="product_id" value="<?= $edit_product['product_id'] ?>">
    <?php endif; ?>

    <div class="grid grid-2" style="gap:1rem;">
      <div class="form-group">
        <label class="form-label">Product Name *</label>
        <input type="text" name="product_name" class="form-control" required
               value="<?= htmlspecialchars($edit_product['product_name'] ?? '') ?>" placeholder="e.g. Tanjiro Full Set">
      </div>
      <div class="form-group">
        <label class="form-label">Character Name</label>
        <input type="text" name="character_name" class="form-control"
               value="<?= htmlspecialchars($edit_product['character_name'] ?? '') ?>" placeholder="e.g. Tanjiro Kamado">
      </div>
      <div class="form-group">
        <label class="form-label">Franchise / Series</label>
        <select name="media_id" class="form-control">
          <option value="">— Select Franchise —</option>
          <?php foreach ($media_list as $m): ?>
          <option value="<?= $m['media_id'] ?>" <?= ($edit_product['media_id']??'')==$m['media_id']?'selected':'' ?>>
            <?= htmlspecialchars($m['title']) ?> (<?= $m['media_type'] ?>)
          </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label">Category</label>
        <select name="category_id" class="form-control">
          <option value="">— Select Category —</option>
          <?php foreach ($category_list as $c): ?>
          <option value="<?= $c['category_id'] ?>" <?= ($edit_product['category_id']??'')==$c['category_id']?'selected':'' ?>>
            <?= htmlspecialchars($c['name']) ?>
          </option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <div class="form-group">
      <label class="form-label">Description</label>
      <textarea name="description" class="form-control" rows="3"><?= htmlspecialchars($edit_product['description'] ?? '') ?></textarea>
    </div>

    <div class="form-group">
      <label class="form-label">Listing Type *</label>
      <div style="display:flex;gap:1rem;flex-wrap:wrap;">
        <?php foreach (['both'=>'<i class="fas fa-sync-alt"></i> Both (Sale & Rent)','sale'=>'<i class="fas fa-shopping-cart"></i> For Sale Only','rent'=>'<i class="fas fa-calendar-alt"></i> For Rent Only'] as $val=>$lbl): ?>
        <label style="display:flex;align-items:center;gap:0.4rem;cursor:pointer;font-size:0.9rem;color:var(--text-secondary);">
          <input type="radio" name="listing_type" value="<?= $val ?>" style="accent-color:var(--accent-primary);"
                 <?= (($edit_product['listing_type']??'both')===$val)?'checked':'' ?> onchange="togglePriceFields()">
          <?= $lbl ?>
        </label>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="grid grid-4" style="gap:1rem;">
      <div class="form-group" id="sale-price-field">
        <label class="form-label"><i class="fas fa-coins"></i> Sale Price (₱)</label>
        <input type="number" name="sale_price" class="form-control" min="0" step="0.01"
               value="<?= $edit_product['sale_price'] ?? '' ?>" placeholder="0.00">
      </div>
      <div class="form-group" id="rent-price-field">
        <label class="form-label"><i class="fas fa-calendar-alt"></i> Rental Price/Day (₱)</label>
        <input type="number" name="rental_price" class="form-control" min="0" step="0.01"
               value="<?= $edit_product['rental_price_per_day'] ?? '' ?>" placeholder="0.00">
      </div>
      <div class="form-group" id="deposit-field">
        <label class="form-label"><i class="fas fa-shield-alt"></i> Rental Deposit (₱)</label>
        <input type="number" name="deposit" class="form-control" min="0" step="0.01"
               value="<?= $edit_product['rental_deposit'] ?? '' ?>" placeholder="0.00">
      </div>
      <div class="form-group">
        <label class="form-label" for="discount-percent">Discount (%)</label>
        <input id="discount-percent" type="number" name="discount_percent" class="form-control" min="0" max="90" step="1" value="<?= (float)($edit_product['discount_percent'] ?? 0) ?>">
        <div class="form-hint">Discount applies to the sale price.</div>
      </div>
    </div>

    <?php $size_stock_map = []; foreach ($edit_size_options as $option) $size_stock_map[strtoupper($option['size_label'])] = (int)$option['stock_quantity']; ?>
    <div class="form-group">
      <label class="form-label">Available sizes and quantity</label>
      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(115px,1fr));gap:.65rem;">
        <?php foreach (['XS','S','M','L','XL','2XL','3XL'] as $size_option): $checked = array_key_exists($size_option, $size_stock_map); ?>
        <label style="display:flex;align-items:center;gap:.5rem;padding:.65rem;border:1px solid var(--border-color);border-radius:10px;cursor:pointer;">
          <input type="checkbox" name="available_sizes[]" value="<?= $size_option ?>" <?= $checked?'checked':'' ?> onchange="this.closest('label').querySelector('input[type=number]').disabled=!this.checked">
          <span style="font-weight:600;min-width:2rem;"><?= $size_option ?></span>
          <input type="number" name="size_quantity[<?= $size_option ?>]" min="0" max="100000" value="<?= $size_stock_map[$size_option] ?? 0 ?>" aria-label="<?= $size_option ?> quantity" style="width:4.2rem;" <?= $checked?'':'disabled' ?>>
        </label>
        <?php endforeach; ?>
      </div>
      <div class="form-hint">Select each size you offer, then set the available quantity.</div>
    </div>
    <div class="grid grid-2" style="gap:1rem;">
      <div class="form-group">
        <label class="form-label">Legacy size label (optional)</label>
        <input type="text" name="size" class="form-control" value="<?= htmlspecialchars($edit_product['size'] ?? '') ?>" placeholder="e.g. One Size">
        <div class="form-hint">Use this only when the product has a single size; size inventory above takes precedence.</div>
      </div>
      <div class="form-group">
        <label class="form-label">Stock Qty (Sale)</label>
        <input type="number" name="stock_quantity" class="form-control" min="0"
               value="<?= $edit_product['stock_quantity'] ?? 1 ?>">
      </div>
      <div class="form-group">
        <label class="form-label">Rental Stock</label>
        <input type="number" name="rental_stock" class="form-control" min="0"
               value="<?= $edit_product['rental_stock'] ?? 1 ?>">
      </div>
    </div>

    <div class="grid grid-2" style="gap:1rem;">
      <div class="form-group">
        <label class="form-label">Condition</label>
        <select name="condition_rating" class="form-control">
          <?php foreach (['new'=>'New','like_new'=>'Like New','good'=>'Good','fair'=>'Fair'] as $val=>$lbl): ?>
          <option value="<?= $val ?>" <?= ($edit_product['condition_rating']??'new')===$val?'selected':'' ?>><?= $lbl ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group product-image-editor">
        <?php $existing_images = $edit_product ? array_column(db_query($conn, "SELECT image_url FROM product_images WHERE product_id=? ORDER BY sort_order, product_image_id", 'i', [(int)$edit_product['product_id']]), 'image_url') : []; ?>
        <section class="product-main-image-panel" aria-label="Main product photo">
          <div id="product-image-preview-wrap" class="product-image-preview<?= !empty($edit_product['main_image']) ? '' : ' is-hidden' ?>">
            <img id="product-image-preview" src="<?= htmlspecialchars($preview_image) ?>" alt="Product image preview">
            <span><?= !empty($edit_product['main_image']) ? 'Main photo' : 'Preview' ?></span>
          </div>
          <div class="product-image-controls">
            <div>
              <label class="form-label" for="main-image-input">Main image URL <span class="form-hint-inline">(optional)</span></label>
              <input id="main-image-input" type="url" inputmode="url" name="main_image" class="form-control" placeholder="https://example.com/photo.jpg"
                     value="<?= htmlspecialchars($edit_product['main_image'] ?? '') ?>">
            </div>
            <div class="product-image-or"><span>or upload a photo</span></div>
            <div class="product-file-picker">
              <input id="main-image-file" class="sr-only" type="file" name="main_image_file" accept="image/jpeg,image/png,image/webp">
              <label class="btn btn-outline" for="main-image-file"><i class="fas fa-image"></i> Choose main photo</label>
              <span id="main-image-file-name" class="product-file-name">JPG, PNG, or WebP &middot; up to 5 MB</span>
            </div>
            <p class="form-hint">An uploaded main photo replaces the URL image.</p>
          </div>
        </section>

        <section class="product-gallery-panel" aria-label="Additional product photos">
          <div class="product-gallery-heading">
            <div><h3>Add more product photos</h3><p>These appear in the product photo gallery.</p></div>
            <span class="product-gallery-count" id="gallery-image-count"><?= count($existing_images) ?> saved</span>
          </div>
          <input id="gallery-image-files" class="sr-only" type="file" name="gallery_image_files[]" accept="image/jpeg,image/png,image/webp" multiple>
          <label class="product-gallery-picker" for="gallery-image-files"><i class="fas fa-cloud-arrow-up"></i><span><strong>Choose photos</strong><small>JPG, PNG, or WebP &middot; up to 5 MB each</small></span><i class="fas fa-plus"></i></label>
          <div class="product-gallery-thumbnails" id="product-gallery-thumbnails">
            <?php foreach ($existing_images as $gallery_image): ?><img src="<?= htmlspecialchars($gallery_image) ?>" alt="Saved product photo" loading="lazy"><?php endforeach; ?>
          </div>
          <p class="form-hint">New photos are added to the saved gallery when you save this product.</p>
        </section>
      </div>
    </div>

    <div class="form-group">
      <label style="display:flex;align-items:center;gap:0.5rem;cursor:pointer;">
        <input type="checkbox" name="is_featured" style="accent-color:var(--accent-primary);"
               <?= !empty($edit_product['is_featured'])?'checked':'' ?>>
        <span style="font-size:0.9rem;color:var(--text-secondary);"><i class="fas fa-star" style="color:var(--text-primary);"></i> Mark as Featured Product</span>
      </label>
    </div>

    <div class="product-editor-actions">
      <button type="submit" name="save_mode" value="publish" class="btn btn-primary"><i class="fas fa-cloud-upload-alt"></i> <?= $is_editing ? 'Save & Publish' : 'Add & Publish' ?></button>
      <button type="submit" name="save_mode" value="draft" class="btn btn-outline"><i class="fas fa-file-alt"></i> Save as Draft</button>
      <a href="<?= url('/seller/products.php') ?>" class="btn btn-outline">Cancel</a>
    </div>
  </form>
</div>
</div>
</div>

<!-- ═══ PRODUCTS TABLE ═════════════════════════════════════════ -->
<?php if ($products): ?>
<div class="card p-0">
  <div class="table-wrapper">
    <table>
      <thead>
        <tr>
          <th>Product</th><th>Type</th><th>Price</th>
          <th>Stock</th><th>Status</th><th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($products as $p): ?>
        <tr>
          <td>
            <div style="display:flex;align-items:center;gap:0.75rem;">
              <div style="width:44px;height:54px;border-radius:8px;overflow:hidden;background:var(--bg-mid);flex-shrink:0;">
                <img src="<?= htmlspecialchars($p['main_image']??'https://picsum.photos/44/54') ?>"
                     style="width:100%;height:100%;object-fit:cover;">
              </div>
              <div>
                <div style="font-weight:700;font-size:0.9rem;color:var(--text-primary);"><?= htmlspecialchars($p['product_name']) ?></div>
                <?php if ($p['character_name']): ?>
                <div style="font-size:0.78rem;color:var(--accent-primary);font-weight:600;"><i class="fas fa-mask"></i> <?= htmlspecialchars($p['character_name']) ?></div>
                <?php endif; ?>
                <div style="font-size:0.72rem;color:var(--text-muted);"><?= htmlspecialchars($p['franchise']??$p['cat_name']??'') ?></div>
              </div>
            </div>
          </td>
          <td><?= match($p['listing_type']){'sale'=>'<span class="chip chip-sale"><i class="fas fa-shopping-cart"></i> Sale</span>','rent'=>'<span class="chip chip-rent"><i class="fas fa-calendar-alt"></i> Rent</span>',default=>'<span class="chip chip-both"><i class="fas fa-sync-alt"></i> Both</span>'} ?></td>
          <td class="tabular-nums">
            <?php if ($p['sale_price']): ?><div style="color:var(--text-primary);font-weight:700;font-size:0.88rem;">₱<?= number_format($p['sale_price'],2) ?></div><?php endif; ?>
            <?php if ($p['rental_price_per_day']): ?><div style="color:var(--accent-primary);font-size:0.82rem;font-weight:500;">₱<?= number_format($p['rental_price_per_day'],2) ?>/day</div><?php endif; ?>
          </td>
          <td class="tabular-nums">
            <?php if (!empty($p['size_stock_summary'])): ?><div style="font-size:.78rem;color:var(--text-secondary);margin-bottom:.2rem;"><?= htmlspecialchars($p['size_stock_summary']) ?></div><?php endif; ?>
            <div style="font-size:0.85rem;color:var(--text-secondary);"><i class="fas fa-shopping-cart"></i> <?= $p['stock_quantity'] ?></div>
            <div style="font-size:0.82rem;color:var(--text-muted);"><i class="fas fa-calendar-alt"></i> <?= $p['rental_stock'] ?></div>
          </td>
          <td>
            <?php if (!empty($p['is_draft'])): ?>
            <span class="status status-pending">Draft</span>
            <?php elseif ($p['is_active']): ?>
            <span class="status status-active">Active</span>
            <?php else: ?>
            <span class="status status-cancelled">Inactive</span>
            <?php endif; ?>
            <?php if ($p['is_featured']): ?>
            <div><span class="chip chip-featured" style="font-size:0.68rem;margin-top:3px;"><i class="fas fa-star"></i> Featured</span></div>
            <?php endif; ?>
          </td>
          <td>
            <div style="display:flex;gap:0.4rem;flex-wrap:wrap;">
              <?php if (!empty($p['is_draft'])): ?><form method="POST" action="<?= url('/seller/products.php') ?>"><?= csrfField() ?><input type="hidden" name="action" value="publish_draft"><input type="hidden" name="product_id" value="<?= (int)$p['product_id'] ?>"><button type="submit" class="btn btn-primary btn-sm" title="Publish draft"><i class="fas fa-cloud-upload-alt"></i> Publish</button></form><?php endif; ?>
              <?php if (empty($p['is_draft'])): ?><a href="<?= url('/product.php?id=' . $p['product_id']) ?>" class="btn btn-outline btn-sm" title="View" target="_blank"><i class="fas fa-eye"></i></a><?php endif; ?>
              <a href="<?= url('/seller/products.php?edit=' . $p['product_id']) ?>" class="btn btn-secondary btn-sm" title="Edit"><i class="fas fa-edit"></i></a>
              <?php if (empty($p['is_draft'])): ?><form method="POST" action="<?= url('/seller/products.php') ?>" style="display:inline;">
                <?= csrfField() ?>
                <input type="hidden" name="action"     value="toggle_active">
                <input type="hidden" name="product_id" value="<?= $p['product_id'] ?>">
                <button type="submit" class="btn btn-outline btn-sm" title="<?= $p['is_active']?'Deactivate':'Activate' ?>">
                  <i class="fas fa-<?= $p['is_active']?'toggle-on':'toggle-off' ?>"></i>
                </button>
              </form><?php endif; ?>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php else: ?>
<div class="empty-state card">
  <span class="empty-icon"><i class="fas fa-mask"></i></span>
  <h3>No Products Yet</h3>
  <p>Add your first cosplay costume to your store!</p>
  <a href="<?= url('/seller/products.php?action=new') ?>" class="btn btn-primary" style="margin-top:1rem;"><i class="fas fa-plus"></i> Add Product</a>
</div>
<?php endif; ?>

<?php if ($product_pages > 1): ?><nav class="pagination" aria-label="Product pages" style="justify-content:center;margin:1.5rem auto;">
  <?php for ($i=1; $i<=$product_pages; $i++): ?><a class="page-btn <?= $i===$product_page?'active':'' ?>" href="<?= url('/seller/products.php?page='.$i) ?>"><?= $i ?></a><?php endfor; ?>
</nav><?php endif; ?>

<script>
function togglePriceFields() {
  const type = document.querySelector('[name="listing_type"]:checked')?.value;
  document.getElementById('sale-price-field').style.opacity = type==='rent'  ? '0.4' : '1';
  document.getElementById('rent-price-field').style.opacity = type==='sale'  ? '0.4' : '1';
  document.getElementById('deposit-field').style.opacity    = type==='sale'  ? '0.4' : '1';
}
document.addEventListener('DOMContentLoaded', togglePriceFields);
document.querySelectorAll('[name="listing_type"]').forEach(r => r.addEventListener('change', togglePriceFields));

const mainImageInput = document.getElementById('main-image-input');
const mainImageFile = document.getElementById('main-image-file');
const imagePreview = document.getElementById('product-image-preview');
const imagePreviewWrap = document.getElementById('product-image-preview-wrap');
const mainImageFileName = document.getElementById('main-image-file-name');
const galleryImageFiles = document.getElementById('gallery-image-files');
const galleryThumbnails = document.getElementById('product-gallery-thumbnails');
const galleryImageCount = document.getElementById('gallery-image-count');

if (mainImageInput && imagePreview && imagePreviewWrap) {
  mainImageInput.addEventListener('input', () => {
    const imageUrl = mainImageInput.value.trim();
    imagePreviewWrap.classList.toggle('is-hidden', !imageUrl);
    if (imageUrl) imagePreview.src = imageUrl;
  });

  mainImageFile?.addEventListener('change', () => {
    const file = mainImageFile.files?.[0];
    if (!file) return;
    if (mainImageFileName) mainImageFileName.textContent = file.name;
    imagePreviewWrap.classList.remove('is-hidden', 'image-load-error');
    imagePreview.src = URL.createObjectURL(file);
    imagePreviewWrap.querySelector('span').textContent = 'Selected image preview';
  });

  imagePreview.addEventListener('error', () => {
    imagePreviewWrap.classList.add('image-load-error');
  });

  imagePreview.addEventListener('load', () => {
    imagePreviewWrap.classList.remove('image-load-error');
  });
}


if (galleryImageFiles && galleryThumbnails) {
  galleryImageFiles.addEventListener('change', () => {
    const selectedFiles = [...(galleryImageFiles.files || [])];
    galleryThumbnails.querySelectorAll('[data-new-gallery-preview]').forEach(image => image.remove());
    selectedFiles.forEach(file => {
      if (!file.type.startsWith('image/')) return;
      const image = document.createElement('img');
      image.src = URL.createObjectURL(file);
      image.alt = file.name;
      image.title = file.name;
      image.dataset.newGalleryPreview = 'true';
      galleryThumbnails.appendChild(image);
    });
    if (galleryImageCount) galleryImageCount.textContent = `${galleryThumbnails.querySelectorAll('img').length} photos`;
  });
}

<?php if ($show_form): ?>
document.body.style.overflow = 'hidden';
<?php endif; ?>
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
