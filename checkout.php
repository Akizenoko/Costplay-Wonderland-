<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
startSession();
requireLogin();

$user_id    = $_SESSION['user_id'];
$page_title = 'Checkout';

$buy_now_item = $_SESSION['buy_now_item'] ?? null;
$is_buy_now = is_array($buy_now_item) && (int)($buy_now_item['product_id'] ?? 0) > 0;
$cart_items = db_query($conn,
    "SELECT ci.*, p.product_name, p.character_name, p.main_image,
            (p.sale_price * (1 - COALESCE(p.discount_percent,0)/100)) AS sale_price, p.rental_price_per_day, p.rental_deposit,
            p.listing_type, s.store_name, s.store_id, p.stock_quantity, p.rental_stock,
            (SELECT pso.stock_quantity FROM product_size_options pso WHERE pso.product_id=ci.product_id AND pso.size_label=ci.selected_size LIMIT 1) AS selected_size_stock
     FROM cart_items ci
     JOIN products p ON p.product_id=ci.product_id
     JOIN stores s ON s.store_id=p.store_id
     WHERE ci.user_id=? AND s.is_active=1 AND p.is_active=1 AND p.is_draft=0
     ORDER BY s.store_id", 'i', [$user_id]);

if ($is_buy_now) {
    $buy_product = db_query_one($conn,
        "SELECT p.*, (p.sale_price * (1 - COALESCE(p.discount_percent,0)/100)) AS discounted_sale_price,
                s.store_name, s.store_id,
                (SELECT pso.stock_quantity FROM product_size_options pso WHERE pso.product_id=p.product_id AND pso.size_label=? LIMIT 1) AS selected_size_stock
         FROM products p JOIN stores s ON s.store_id=p.store_id
         WHERE p.product_id=? AND p.is_active=1 AND p.is_draft=0 AND s.is_active=1",
        'si', [(string)($buy_now_item['selected_size'] ?? ''),(int)$buy_now_item['product_id']]
    );
    if ($buy_product) {
        $buy_product['sale_price'] = (float)$buy_product['discounted_sale_price'];
        $buy_product['cart_item_id'] = 0;
        $buy_product['user_id'] = $user_id;
        $buy_product['quantity'] = max(1,(int)($buy_now_item['quantity'] ?? 1));
        $buy_product['item_type'] = $buy_now_item['item_type'] ?? 'purchase';
        $buy_product['selected_size'] = $buy_now_item['selected_size'] ?? null;
        $buy_product['rental_start_date'] = $buy_now_item['rental_start_date'] ?? null;
        $buy_product['rental_end_date'] = $buy_now_item['rental_end_date'] ?? null;
        $cart_items = [$buy_product];
    } else {
        unset($_SESSION['buy_now_item']);
        $is_buy_now = false;
        $cart_items = [];
    }
}

if (!$cart_items) { header('Location: ' . url('/cart.php')); exit; }

$profile = db_query_one($conn,
    "SELECT * FROM customer_profiles WHERE user_id=?", 'i', [$user_id]);
$payment_preference = db_query_one($conn,
    "SELECT default_method FROM user_payment_preferences WHERE user_id=?", 'i', [$user_id]);
$default_payment_method = $payment_preference['default_method'] ?? '';

$error = $success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    $address = trim($_POST['shipping_address'] ?? '');
    $method  = $_POST['payment_method'] ?? '';
    $allowed_methods = ['gcash', 'maya', 'bank_transfer', 'cod', 'credit_card'];
    if (!$address) { $error = 'Please enter a shipping/pickup address.'; }
    elseif (!in_array($method, $allowed_methods, true)) { $error = 'Please select a valid payment method.'; }
    elseif ($method !== 'cod' && ($_POST['payment_completed'] ?? '') !== '1') { $error = 'Complete the payment step before placing your order.'; }
    else {
        $paid_online = $method !== 'cod' && ($_POST['payment_completed'] ?? '') === '1';

        // Validate rental windows before touching the database.
        foreach ($cart_items as $item) {
            if ($item['item_type'] === 'purchase') {
                $available = $item['selected_size'] !== null ? (int)$item['selected_size_stock'] : (int)$item['stock_quantity'];
                if ((int)$item['quantity'] > $available) {
                    $error = 'Stock changed for ' . $item['product_name'] . ($item['selected_size'] ? ' (' . $item['selected_size'] . ')' : '') . '. Please update your cart.';
                    break;
                }
            } elseif ($item['item_type'] === 'rental') {
                if ((int)$item['rental_stock'] < 1) {
                    $error = 'Rental stock changed for ' . $item['product_name'] . '. Please remove it from your cart.';
                    break;
                }
                if (!rentalDateRange($item['rental_start_date'] ?? null, $item['rental_end_date'] ?? null)) {
                    $error = 'Your rental dates for ' . $item['product_name'] . ' are no longer valid. Please update your cart.';
                    break;
                }
            }
        }

        if (!$error) {
            // Group by store and create orders/rentals atomically.
            $grouped = [];
            foreach ($cart_items as $item) {
                $grouped[$item['store_id']][] = $item;
            }

            $conn->begin_transaction();
            try {
                foreach ($grouped as $store_id => $items) {
                    $store_id  = (int)$store_id;
                    $purchases = array_filter($items, fn($i) => $i['item_type']==='purchase');
                    $rentals   = array_filter($items, fn($i) => $i['item_type']==='rental');
                    $store_owner = db_query_one($conn, "SELECT user_id FROM stores WHERE store_id=?", 'i', [$store_id]);

                    // ── Purchases ───────────────────────────────────────────
                    if ($purchases) {
                        $order_total = 0.0;
                        foreach ($purchases as $item) {
                            $order_total += ($item['sale_price'] ?? 0) * (int)$item['quantity'];
                        }
                        $order_id = db_execute($conn,
                            "INSERT INTO orders (user_id,store_id,total_amount,shipping_address,payment_method,order_status,payment_status)
                             VALUES (?,?,?,?,?,'pending',?)",
                            'iidsss', [$user_id,$store_id,$order_total,$address,$method,$paid_online ? 'paid' : 'unpaid']);
                        if (!$order_id) throw new RuntimeException('Could not create your order.');

                        foreach ($purchases as $item) {
                            $qty = (int)$item['quantity'];
                            db_execute($conn,
                                "INSERT INTO order_items (order_id,product_id,selected_size,quantity,unit_price) VALUES (?,?,?,?,?)",
                                'iisid', [$order_id,$item['product_id'],$item['selected_size'],$qty,$item['sale_price']]);

                            // Atomic decrement: fails when another buyer took the stock first.
                            if ($item['selected_size'] !== null) {
                                $moved = db_execute($conn,
                                    "UPDATE product_size_options SET stock_quantity=stock_quantity-? WHERE product_id=? AND size_label=? AND stock_quantity>=?",
                                    'iisi', [$qty, (int)$item['product_id'], $item['selected_size'], $qty]);
                            } else {
                                $moved = db_execute($conn,
                                    "UPDATE products SET stock_quantity=stock_quantity-? WHERE product_id=? AND stock_quantity>=?",
                                    'iii', [$qty, (int)$item['product_id'], $qty]);
                            }
                            if ($moved < 1) {
                                throw new RuntimeException('Stock changed for ' . $item['product_name'] . '. Please review your cart and try again.');
                            }
                        }

                        db_execute($conn,"INSERT INTO notifications(user_id,title,message,type,link) VALUES(?,?,?,?,?)",
                            'issss',[$user_id,'Order Placed!',"Your order #{$order_id} has been placed successfully.",'order',url('/orders.php')]);
                        if ($store_owner) {
                            db_execute($conn,"INSERT INTO notifications(user_id,title,message,type,link) VALUES(?,?,?,?,?)",
                                'issss',[(int)$store_owner['user_id'],'New order received',"Order #{$order_id} was placed in your store.",'order',url('/seller/orders.php')]);
                        }
                        if ($paid_online) {
                            $reference = 'DEMO-' . strtoupper(bin2hex(random_bytes(6)));
                            db_execute($conn, "INSERT INTO payments (reference_type,reference_id,amount,payment_method,transaction_id,status,paid_at) VALUES ('order',?,?,?,?, 'completed', NOW())",
                                'idss', [$order_id, $order_total, $method, $reference]);
                            db_execute($conn, "INSERT INTO notifications(user_id,title,message,type,link) VALUES(?,?,?,?,?)",
                                'issss', [$user_id, 'Payment successful', "Demo payment for order #{$order_id} succeeded. No money was charged. Reference: {$reference}", 'payment', url('/orders.php')]);
                        }
                    }

                    // ── Rentals ─────────────────────────────────────────────
                    if ($rentals) {
                        $rental_fee  = 0.0;
                        $deposit_sum = 0.0;
                        $rental_rows = [];
                        foreach ($rentals as $item) {
                            $range = rentalDateRange($item['rental_start_date'] ?? null, $item['rental_end_date'] ?? null);
                            if (!$range) throw new RuntimeException('Invalid rental dates for ' . $item['product_name'] . '.');
                            $qty = 1; // one costume unit per rental booking
                            $rental_fee  += ($item['rental_price_per_day'] ?? 0) * $range['days'] * $qty;
                            $deposit_sum += ($item['rental_deposit'] ?? 0) * $qty;
                            $rental_rows[] = ['item'=>$item, 'range'=>$range, 'qty'=>$qty];
                        }

                        $rental_id = db_execute($conn,
                            "INSERT INTO rentals (user_id,store_id,total_amount,deposit_amount,payment_method,rental_status,payment_status)
                             VALUES (?,?,?,?,?,'pending',?)",
                            'iiddss', [$user_id,$store_id,$rental_fee,$deposit_sum,$method,$paid_online ? 'fully_paid' : 'unpaid']);
                        if (!$rental_id) throw new RuntimeException('Could not create your rental.');

                        foreach ($rental_rows as $row) {
                            $item  = $row['item'];
                            $range = $row['range'];
                            $qty   = $row['qty'];
                            db_execute($conn,
                                "INSERT INTO rental_items (rental_id,product_id,selected_size,rental_start_date,rental_end_date,days_count,daily_rate,deposit_per_item)
                                 VALUES (?,?,?,?,?,?,?,?)",
                                'iisssiid', [$rental_id,$item['product_id'],$item['selected_size'],$range['start'],$range['end'],$range['days'],$item['rental_price_per_day'],($item['rental_deposit'] ?? 0) * $qty]);

                            $reserved = db_execute($conn,
                                "UPDATE products SET rental_stock=rental_stock-1 WHERE product_id=? AND rental_stock>0",
                                'i', [(int)$item['product_id']]);
                            if ($reserved < 1) {
                                throw new RuntimeException('Rental stock changed for ' . $item['product_name'] . '. Please review your cart and try again.');
                            }
                        }

                        db_execute($conn,"INSERT INTO notifications(user_id,title,message,type,link) VALUES(?,?,?,?,?)",
                            'issss',[$user_id,'Rental Confirmed!',"Your rental #{$rental_id} has been created.",'rental',url('/rentals.php')]);
                        if ($store_owner) {
                            db_execute($conn,"INSERT INTO notifications(user_id,title,message,type,link) VALUES(?,?,?,?,?)",
                                'issss',[(int)$store_owner['user_id'],'New rental booking',"Rental #{$rental_id} was booked in your store.",'rental',url('/seller/rentals.php')]);
                        }
                        if ($paid_online) {
                            $reference = 'DEMO-' . strtoupper(bin2hex(random_bytes(6)));
                            $rental_payment_total = $rental_fee + $deposit_sum;
                            db_execute($conn, "INSERT INTO payments (reference_type,reference_id,amount,payment_method,transaction_id,status,paid_at) VALUES ('rental',?,?,?,?, 'completed', NOW())",
                                'idss', [$rental_id, $rental_payment_total, $method, $reference]);
                            db_execute($conn, "INSERT INTO notifications(user_id,title,message,type,link) VALUES(?,?,?,?,?)",
                                'issss', [$user_id, 'Payment successful', "Demo payment for rental #{$rental_id} succeeded. No money was charged. Reference: {$reference}", 'payment', url('/rentals.php')]);
                        }
                    }
                }

                if (isset($_POST['save_payment_method'])) {
                    db_execute($conn,
                        "INSERT INTO user_payment_preferences (user_id, default_method) VALUES (?, ?)
                         ON DUPLICATE KEY UPDATE default_method=VALUES(default_method)",
                        'is', [$user_id, $method]
                    );
                }

                // Preserve the customer's existing cart when checking out a single Buy Now item.
                if ($is_buy_now) unset($_SESSION['buy_now_item']);
                else db_execute($conn,"DELETE FROM cart_items WHERE user_id=?","i",[$user_id]);

                $conn->commit();
            } catch (Throwable $e) {
                $conn->rollback();
                $error = $e instanceof RuntimeException ? $e->getMessage() : 'We could not complete your order. Please try again.';
            }

            if (!$error) {
                header('Location: ' . url('/orders.php?placed=1' . ($paid_online ? '&paid=demo' : '')));
                exit;
            }
        }
    }
}

// Totals
$grand_total = 0;
foreach ($cart_items as $item) {
    if ($item['item_type']==='purchase') {
        $grand_total += ($item['sale_price']??0)*$item['quantity'];
    } else {
        $days = max(1,(int)round((strtotime($item['rental_end_date'])-strtotime($item['rental_start_date']))/86400));
        $grand_total += (($item['rental_price_per_day']??0)*$days + ($item['rental_deposit']??0)) * (int)$item['quantity'];
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<div style="max-width:960px;margin:0 auto;">
  <h1 class="page-title"><i class="fas fa-credit-card" style="color:var(--accent-primary);"></i> Checkout</h1>
  <p class="page-subtitle">Review your order and select your preferred payment method</p>

  <?php if ($error): ?>
  <div class="alert alert-error"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?></div>
  <?php endif; ?>

  <form method="POST" action="<?= url('/checkout.php') ?>">
    <?= csrfField() ?>
    <input type="hidden" name="payment_completed" id="payment-completed" value="0">
    <div style="display:grid;grid-template-columns:1fr 340px;gap:2rem;align-items:start;">

      <div>
        <!-- Shipping Address -->
        <div class="card" style="margin-bottom:1.5rem;">
          <h3 style="font-size:1rem;font-weight:700;margin-bottom:1rem;color:var(--text-primary);"><i class="fas fa-map-marker-alt" style="color:var(--accent-primary);"></i> Delivery / Pickup Address</h3>
          <div class="form-group" style="margin-bottom:0;">
            <textarea name="shipping_address" class="form-control" rows="3"
              placeholder="Enter your complete delivery address, contact number, or store pickup details..."
              required><?= htmlspecialchars($profile['address'] ?? '') ?></textarea>
          </div>
        </div>

        <div class="card checkout-payment-summary">
          <h3><i class="fas fa-wallet"></i> Payment</h3>
          <p id="selected-payment-label"><?= $default_payment_method ? 'Default: ' . htmlspecialchars(ucwords(str_replace('_', ' ', $default_payment_method))) : 'Choose a payment method to continue.' ?></p>
          <button type="button" class="btn btn-outline" onclick="openModal('payment-method-modal')"><i class="fas fa-exchange-alt"></i> Choose payment method</button>
        </div>

        <!-- Order Items Summary -->
        <div class="card">
          <h3 style="font-size:1rem;font-weight:700;margin-bottom:1rem;color:var(--text-primary);"><i class="fas fa-box" style="color:var(--accent-primary);"></i> Order Items</h3>
          <?php foreach ($cart_items as $item): ?>
          <div style="display:flex;gap:0.75rem;padding:0.75rem 0;border-bottom:1px solid var(--border-color);align-items:center;">
            <div style="width:50px;height:60px;border-radius:calc(var(--radius-sm) - 2px);overflow:hidden;background:var(--bg-mid);border:1px solid var(--border-color);flex-shrink:0;">
              <img src="<?= htmlspecialchars($item['main_image']??'https://picsum.photos/50/60') ?>" style="width:100%;height:100%;object-fit:cover;">
            </div>
            <div style="flex:1;">
              <div style="font-size:0.9rem;font-weight:600;color:var(--text-primary);"><?= htmlspecialchars($item['product_name']) ?></div>
              <div style="font-size:0.78rem;color:var(--text-muted);"><?= htmlspecialchars($item['store_name']) ?> ? Qty <?= (int)$item['quantity'] ?></div>
              <?php if ($item['selected_size']): ?><div style="font-size:.78rem;color:var(--text-secondary);">Size: <?= htmlspecialchars($item['selected_size']) ?></div><?php endif; ?>
              <?php if ($item['item_type']==='rental'): ?>
              <div style="font-size:0.78rem;color:var(--accent-primary);margin-top:0.15rem;"><i class="fas fa-calendar-alt"></i> <?= date('M d',strtotime($item['rental_start_date'])) ?> → <?= date('M d, Y',strtotime($item['rental_end_date'])) ?></div>
              <?php endif; ?>
            </div>
            <?php
            if ($item['item_type']==='purchase') {
                $sub = ($item['sale_price']??0)*$item['quantity'];
            } else {
                $days=max(1,(int)round((strtotime($item['rental_end_date'])-strtotime($item['rental_start_date']))/86400));
                $sub = (($item['rental_price_per_day']??0)*$days + ($item['rental_deposit']??0)) * (int)$item['quantity'];
            }
            ?>
            <span style="font-weight:700;color:var(--text-primary);font-size:0.95rem;" class="tabular-nums">₱<?= number_format($sub,2) ?></span>
          </div>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- Summary Sidebar -->
      <div class="card" style="position:sticky;top:calc(var(--header-h)+1rem);">
        <h3 style="font-size:1rem;font-weight:700;margin-bottom:1.25rem;color:var(--text-primary);"><i class="fas fa-clipboard-list" style="color:var(--accent-primary);"></i> Summary</h3>
        <div style="font-size:0.9rem;line-height:2.4;">
          <div style="display:flex;justify-content:space-between;color:var(--text-secondary);">
            <span>Items (<?= count($cart_items) ?>)</span>
            <span class="tabular-nums font-semibold">₱<?= number_format($grand_total,2) ?></span>
          </div>
          <div style="display:flex;justify-content:space-between;color:var(--text-secondary);">
            <span>Shipping</span>
            <span style="color:var(--text-primary);font-weight:700;">FREE</span>
          </div>
          <div style="border-top:1px solid var(--border-color);margin:0.5rem 0;"></div>
          <div style="display:flex;justify-content:space-between;font-weight:800;font-size:1.1rem;color:var(--text-primary);">
            <span>Total</span>
            <span class="tabular-nums" style="color:var(--text-primary);">₱<?= number_format($grand_total,2) ?></span>
          </div>
        </div>
        <div style="margin-top:1.25rem;padding:0.75rem;background:var(--bg-mid);border:1px solid var(--border-color);border-radius:var(--radius-sm);font-size:0.8rem;color:var(--text-secondary);line-height:1.6;">
          <div><i class="fas fa-info-circle" style="margin-right:0.3rem;"></i> Online payment is simulated for this demo. No real charge is made.</div>
          <div><i class="fas fa-calendar-check" style="margin-right:0.3rem;"></i> Deposits refunded upon inspection.</div>
        </div>
        <button type="button" class="btn btn-primary btn-block btn-lg" style="margin-top:1.25rem;justify-content:center;" onclick="openModal('payment-method-modal')">
          <i class="fas fa-lock"></i> Review payment &amp; place order
        </button>
        <a href="<?= url('/cart.php') ?>" class="btn btn-outline btn-block" style="margin-top:0.6rem;justify-content:center;"><i class="fas fa-arrow-left"></i> Back to Cart</a>
      </div>

    </div>

    <div id="payment-method-modal" class="modal-overlay">
      <section class="modal payment-method-modal" role="dialog" aria-modal="true" aria-labelledby="payment-modal-title">
        <header class="modal-header">
          <h2 id="payment-modal-title" class="modal-title"><i class="fas fa-wallet"></i> Payment &amp; order confirmation</h2>
          <button type="button" class="modal-close" onclick="closeModal('payment-method-modal')" aria-label="Close">&times;</button>
        </header>
        <div class="modal-body">
          <div class="alert alert-info" style="margin-bottom:1rem;">
            <i class="fas fa-info-circle"></i> Review your items, delivery address, and total before placing the order. Online payment is simulated; no real charge is made.
          </div>
          <?php $methods = [
            'gcash' => ['fas fa-mobile-alt', 'GCash', 'Continue to demo wallet authorization'],
            'maya' => ['fas fa-wallet', 'Maya', 'Continue to demo wallet authorization'],
            'bank_transfer' => ['fas fa-university', 'Online bank / bank transfer', 'Continue to demo bank authorization'],
            'credit_card' => ['fas fa-credit-card', 'Credit or debit card', 'Enter demo-only card details'],
            'cod' => ['fas fa-money-bill-wave', 'Cash on delivery', 'Pay when your order arrives'],
          ]; ?>
          <div class="payment-method-options">
          <?php foreach ($methods as $value => [$icon, $label, $description]): ?>
            <label class="payment-method-option">
              <input type="radio" name="payment_method" value="<?= $value ?>" required <?= $default_payment_method === $value ? 'checked' : '' ?> onchange="document.getElementById('selected-payment-label').textContent='Selected: <?= htmlspecialchars($label, ENT_QUOTES) ?>'">
              <span class="payment-method-icon"><i class="<?= $icon ?>"></i></span>
              <span><strong><?= htmlspecialchars($label) ?></strong><small><?= htmlspecialchars($description) ?></small></span>
            </label>
          <?php endforeach; ?>
          </div>
          <label class="save-payment-choice"><input type="checkbox" name="save_payment_method" value="1"> Save this as my default payment choice</label>
          <p class="payment-safety-note"><i class="fas fa-triangle-exclamation"></i> Demo checkout only. Do not enter real card or bank details. These forms do not contact a payment provider and no money will be charged.</p>
          <div class="payment-modal-actions">
            <button type="button" class="btn btn-outline" onclick="closeModal('payment-method-modal')">Back</button>
            <button type="button" class="btn btn-primary" onclick="continueWithPaymentMethod()"><i class="fas fa-lock"></i> Continue securely</button>
          </div>
        </div>
      </section>
    </div>

    <div id="payment-details-modal" class="modal-overlay" role="dialog" aria-modal="true" aria-labelledby="payment-details-title">
      <section class="modal" style="max-width:520px;">
        <header class="modal-header">
          <h2 class="modal-title" id="payment-details-title">Demo payment</h2>
          <button type="button" class="modal-close" onclick="closeModal('payment-details-modal')" aria-label="Close"><i class="fas fa-times"></i></button>
        </header>
        <div class="modal-body">
          <div class="alert alert-info"><i class="fas fa-circle-info"></i> Demo only. Use sample information; never enter real card, bank, PIN, or one-time password details. Nothing in this form is sent to the server or charged.</div>

          <div data-payment-panel="credit_card" hidden>
            <div class="form-group"><label class="form-label">Cardholder name</label><input class="form-control" autocomplete="off" data-required="true"></div>
            <div class="form-group"><label class="form-label">Card number</label><input class="form-control" inputmode="numeric" autocomplete="off" maxlength="23" placeholder="Demo card number" data-card-number data-required="true"></div>
            <div class="grid grid-2" style="gap:.75rem;">
              <div class="form-group"><label class="form-label">Expiry month</label><input class="form-control" type="month" data-required="true"></div>
              <div class="form-group"><label class="form-label">Security code</label><input class="form-control" inputmode="numeric" autocomplete="off" maxlength="4" data-card-cvv data-required="true"></div>
            </div>
          </div>

          <div data-payment-panel="gcash" hidden>
            <div class="form-group"><label class="form-label">Demo GCash mobile number</label><input class="form-control" inputmode="tel" autocomplete="off" placeholder="09XXXXXXXXX" data-mobile data-required="true"></div>
            <p class="form-hint">No wallet PIN or OTP is requested.</p>
          </div>
          <div data-payment-panel="maya" hidden>
            <div class="form-group"><label class="form-label">Demo Maya mobile number</label><input class="form-control" inputmode="tel" autocomplete="off" placeholder="09XXXXXXXXX" data-mobile data-required="true"></div>
            <p class="form-hint">No wallet PIN or OTP is requested.</p>
          </div>
          <div data-payment-panel="bank_transfer" hidden>
            <div class="form-group"><label class="form-label">Bank</label><select class="form-control" data-required="true"><option value="">Choose a bank</option><option>BDO</option><option>BPI</option><option>Metrobank</option><option>UnionBank</option><option>Other</option></select></div>
            <div class="form-group"><label class="form-label">Account holder name</label><input class="form-control" autocomplete="off" data-required="true"></div>
            <p class="form-hint">Do not enter an account number, password, PIN, or OTP.</p>
          </div>

          <div class="payment-modal-actions">
            <button type="button" class="btn btn-outline" onclick="closeModal('payment-details-modal');openModal('payment-method-modal')">Back</button>
            <button type="button" class="btn btn-primary" id="confirm-demo-payment" onclick="confirmDemoPayment()"><i class="fas fa-lock"></i> Confirm demo payment</button>
          </div>
        </div>
      </section>
    </div>
  </form>
</div>

<script>
const checkoutForm = document.querySelector('form[action$="/checkout.php"]');
function continueWithPaymentMethod() {
  const selected = document.querySelector('input[name="payment_method"]:checked');
  if (!selected) { Toast.error('Choose a payment method first.'); return; }
  const completed = document.getElementById('payment-completed');
  if (selected.value === 'cod') {
    completed.value = '0';
    closeModal('payment-method-modal');
    checkoutForm?.requestSubmit();
    return;
  }
  document.querySelectorAll('[data-payment-panel]').forEach(panel => { panel.hidden = panel.dataset.paymentPanel !== selected.value; });
  document.getElementById('payment-details-title').textContent = 'Demo ' + selected.closest('.payment-method-option').querySelector('strong').textContent + ' payment';
  closeModal('payment-method-modal');
  openModal('payment-details-modal');
}

function confirmDemoPayment() {
  const selected = document.querySelector('input[name="payment_method"]:checked');
  const panel = selected && document.querySelector('[data-payment-panel="' + selected.value + '"]');
  if (!panel) { Toast.error('Choose a payment method first.'); return; }
  const missing = [...panel.querySelectorAll('[data-required]')].some(input => !input.value.trim());
  if (missing) { Toast.error('Complete the demo payment fields to continue.'); return; }
  if (selected.value === 'credit_card') {
    const digits = panel.querySelector('[data-card-number]').value.replace(/\D/g, '');
    const cvv = panel.querySelector('[data-card-cvv]').value.replace(/\D/g, '');
    if (digits.length < 13 || digits.length > 19 || cvv.length < 3 || cvv.length > 4) {
      Toast.error('Enter valid demo card details.'); return;
    }
  }
  if (panel.querySelector('[data-mobile]') && panel.querySelector('[data-mobile]').value.replace(/\D/g, '').length < 10) {
    Toast.error('Enter a valid demo mobile number.'); return;
  }
  document.getElementById('payment-completed').value = '1';
  const button = document.getElementById('confirm-demo-payment');
  button.disabled = true;
  button.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Processing demo payment…';
  closeModal('payment-details-modal');
  checkoutForm?.requestSubmit();
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
