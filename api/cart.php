<?php
// api/cart.php — Cart API
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
startSession();

header('Content-Type: application/json');

if (!isLoggedIn()) {
    echo json_encode(['success'=>false,'message'=>'Please login first.','redirect'=>url('/login.php')]);
    exit;
}

requireCsrf(true);

$user_id = $_SESSION['user_id'];
$action  = $_GET['action'] ?? $_POST['action'] ?? '';

switch ($action) {

    case 'add':
    case 'buy_now':
        $buy_now = $action === 'buy_now';
        $product_id  = (int)($_POST['product_id'] ?? 0);
        $item_type   = $_POST['item_type'] ?? 'purchase';
        $quantity    = max(1,(int)($_POST['quantity'] ?? 1));
        $start_date  = $_POST['rental_start_date'] ?? null;
        $end_date    = $_POST['rental_end_date']   ?? null;
        $selected_size = trim($_POST['selected_size'] ?? '');
        $selected_size = $selected_size !== '' ? $selected_size : null;

        if (!$product_id) { echo json_encode(['success'=>false,'message'=>'Invalid product.']); exit; }

        // Validate product
        $product = db_query_one($conn,"SELECT p.* FROM products p JOIN stores s ON s.store_id=p.store_id WHERE p.product_id=? AND p.is_active=1 AND p.is_draft=0 AND s.is_active=1","i",[$product_id]);
        if (!$product) { echo json_encode(['success'=>false,'message'=>'Product not found.']); exit; }
        if ($item_type === 'purchase' && $product['listing_type'] === 'rent') { echo json_encode(['success'=>false,'message'=>'This item is available for rental only.']); exit; }
        if ($item_type === 'rental' && $product['listing_type'] === 'sale') { echo json_encode(['success'=>false,'message'=>'This item is available for purchase only.']); exit; }

        if (!in_array($item_type, ['purchase','rental'], true)) { echo json_encode(['success'=>false,'message'=>'Invalid item type.']); exit; }
        if ($item_type === 'rental') {
            if (!$start_date || !$end_date) {
                echo json_encode(['success'=>false,'message'=>'Please select rental dates.']); exit;
            }
            $rental_range = rentalDateRange($start_date, $end_date);
            if (!$rental_range) {
                echo json_encode(['success'=>false,'message'=>'Choose valid rental dates. The return date must be after the start date and cannot be in the past.']); exit;
            }
            $start_date = $rental_range['start'];
            $end_date   = $rental_range['end'];
            if ((int)$product['rental_stock'] < 1) { echo json_encode(['success'=>false,'message'=>'This item is currently unavailable to rent.']); exit; }
            $quantity = 1;
        }

        $size_option = null;
        $has_sizes = db_query_one($conn, "SELECT product_size_id FROM product_size_options WHERE product_id=? LIMIT 1", 'i', [$product_id]);
        if ($has_sizes) {
            if ($selected_size === null) { echo json_encode(['success'=>false,'message'=>'Please choose an available size.']); exit; }
            $size_option = db_query_one($conn, "SELECT stock_quantity FROM product_size_options WHERE product_id=? AND size_label=?", 'is', [$product_id, $selected_size]);
            if (!$size_option || (int)$size_option['stock_quantity'] < 1) { echo json_encode(['success'=>false,'message'=>'That size is currently unavailable.']); exit; }
        } elseif ($selected_size !== null) {
            echo json_encode(['success'=>false,'message'=>'This product has no size options.']); exit;
        }

        // Check if already in cart
        $existing = db_query_one($conn,
            "SELECT * FROM cart_items WHERE user_id=? AND product_id=? AND item_type=? AND selected_size <=> ?",
            'iiss', [$user_id, $product_id, $item_type, $selected_size]);

        if ($item_type === 'purchase') {
            $already_quantity = (!$buy_now && $existing) ? (int)$existing['quantity'] : 0;
            $available = $size_option ? (int)$size_option['stock_quantity'] : (int)$product['stock_quantity'];
            if ($already_quantity + $quantity > $available) {
                echo json_encode(['success'=>false,'message'=>'The selected size does not have enough stock.']); exit;
            }
        }

        if ($buy_now) {
            $_SESSION['buy_now_item'] = ['product_id'=>$product_id,'item_type'=>$item_type,'quantity'=>$quantity,'selected_size'=>$selected_size,'rental_start_date'=>$start_date,'rental_end_date'=>$end_date];
            echo json_encode(['success'=>true,'message'=>'Proceeding to checkout.','cart_count'=>getCartCount($conn),'redirect'=>url('/checkout.php')]);
            exit;
        }

        if ($existing && !$buy_now) {
            if ($item_type === 'purchase') {
                db_execute($conn,"UPDATE cart_items SET quantity=quantity+? WHERE cart_item_id=?","ii",[$quantity,$existing['cart_item_id']]);
            }
            // For rentals, update dates
            if ($item_type === 'rental' && $start_date && $end_date) {
                db_execute($conn,"UPDATE cart_items SET rental_start_date=?,rental_end_date=? WHERE cart_item_id=?","ssi",[$start_date,$end_date,$existing['cart_item_id']]);
            }
        } else {
            db_execute($conn,
                "INSERT INTO cart_items (user_id,product_id,selected_size,quantity,item_type,rental_start_date,rental_end_date) VALUES (?,?,?,?,?,?,?)",
                'iisisss', [$user_id,$product_id,$selected_size,$quantity,$item_type,$start_date,$end_date]);
        }

        $count = getCartCount($conn);
        echo json_encode(['success'=>true,'message'=>$buy_now ? 'Proceeding to checkout.' : 'Added to cart!','cart_count'=>$count,'redirect'=>$buy_now ? url('/checkout.php') : null]);
        break;

    case 'update':
        $cart_item_id = (int)($_POST['cart_item_id'] ?? 0);
        $delta        = (int)($_POST['delta'] ?? 0);

        $item = db_query_one($conn,"SELECT * FROM cart_items WHERE cart_item_id=? AND user_id=?","ii",[$cart_item_id,$user_id]);
        if (!$item) { echo json_encode(['success'=>false,'message'=>'Item not found.']); exit; }

        $new_qty = max(1, $item['quantity'] + $delta);
        if ($item['item_type'] === 'rental') {
            // Rentals reserve a single costume unit per booking.
            $new_qty = 1;
        }
        if ($item['item_type'] === 'purchase') {
            $stock = $item['selected_size'] !== null
                ? db_query_one($conn, "SELECT stock_quantity FROM product_size_options WHERE product_id=? AND size_label=?", 'is', [(int)$item['product_id'], $item['selected_size']])
                : db_query_one($conn, "SELECT stock_quantity FROM products WHERE product_id=?", 'i', [(int)$item['product_id']]);
            if (!$stock || $new_qty > (int)$stock['stock_quantity']) { echo json_encode(['success'=>false,'message'=>'That quantity is not currently available.']); exit; }
        }
        db_execute($conn,"UPDATE cart_items SET quantity=? WHERE cart_item_id=?","ii",[$new_qty,$cart_item_id]);
        $count = getCartCount($conn);
        echo json_encode(['success'=>true,'cart_count'=>$count]);
        break;

    case 'remove':
        $cart_item_id = (int)($_POST['cart_item_id'] ?? 0);
        db_execute($conn,"DELETE FROM cart_items WHERE cart_item_id=? AND user_id=?","ii",[$cart_item_id,$user_id]);
        $count = getCartCount($conn);
        echo json_encode(['success'=>true,'cart_count'=>$count]);
        break;

    case 'clear':
        db_execute($conn,"DELETE FROM cart_items WHERE user_id=?","i",[$user_id]);
        echo json_encode(['success'=>true,'cart_count'=>0]);
        break;

    case 'count':
        echo json_encode(['success'=>true,'count'=>getCartCount($conn)]);
        break;

    default:
        echo json_encode(['success'=>false,'message'=>'Unknown action.']);
}
