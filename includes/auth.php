<?php
// ─────────────────────────────────────────────────────────────
// Auth Functions — Costplay Wonderland
// ─────────────────────────────────────────────────────────────

if (!function_exists('url')) {
    require_once __DIR__ . '/db.php';
}

function startSession(): void {
    if (session_status() === PHP_SESSION_NONE) {
        $https = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
            || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

/**
 * Return (and lazily create) the per-session CSRF token.
 */
function csrfToken(): string {
    startSession();
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Hidden field for regular HTML forms.
 */
function csrfField(): string {
    return '<input type="hidden" name="csrf_token" value="'
        . htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') . '">';
}

/**
 * Validate a token from the POST body or the X-CSRF-Token header.
 */
function csrfValid(?string $token = null): bool {
    startSession();
    if ($token === null) {
        $token = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    }
    return is_string($token)
        && $token !== ''
        && !empty($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Stop an invalid state-changing request. Call before handling any POST.
 */
function requireCsrf(bool $json = false): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || csrfValid()) {
        return;
    }
    http_response_code(419);
    if ($json) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Your session expired. Refresh the page and try again.']);
    } else {
        echo '<!DOCTYPE html><html lang="en"><body style="font-family:sans-serif;padding:2rem;">'
            . '<h1>Request could not be verified</h1>'
            . '<p>Your session expired or the form token was missing. Please go back, refresh the page, and try again.</p>'
            . '</body></html>';
    }
    exit;
}

/**
 * Validate a rental window. Returns [start, end, days] or null when invalid.
 */
function rentalDateRange(?string $start, ?string $end): ?array {
    $start = trim((string)$start);
    $end   = trim((string)$end);
    $s = DateTime::createFromFormat('!Y-m-d', $start);
    $e = DateTime::createFromFormat('!Y-m-d', $end);
    if (!$s || !$e) return null;
    if ($s->format('Y-m-d') !== $start || $e->format('Y-m-d') !== $end) return null;
    $today = new DateTime('today');
    if ($s < $today) return null;
    if ($e <= $s) return null;
    $days = (int)$s->diff($e)->days;
    if ($days < 1) return null;
    return ['start' => $start, 'end' => $end, 'days' => $days];
}

/**
 * Keep order fulfilment moving forward only (pending → … → delivered → refunded).
 * Admin and seller screens use this so an order cannot jump or roll backwards.
 */
function orderStatusTransitionAllowed(string $from, string $to): bool {
    if ($from === $to) return true;
    $map = [
        'pending'    => ['confirmed', 'processing', 'cancelled'],
        'confirmed'  => ['processing', 'shipped', 'cancelled'],
        'processing' => ['shipped', 'cancelled'],
        'shipped'    => ['delivered', 'cancelled'],
        'delivered'  => ['refunded'],
        'cancelled'  => [],
        'refunded'   => [],
    ];
    return in_array($to, $map[$from] ?? [], true);
}

/**
 * Keep rental status moving forward only (pending → confirmed → active → returned).
 * Admins may additionally flag active/overdue rentals as overdue.
 */
function rentalStatusTransitionAllowed(string $from, string $to): bool {
    if ($from === $to) return true;
    $map = [
        'pending'   => ['confirmed', 'cancelled'],
        'confirmed' => ['active', 'cancelled'],
        'active'    => ['overdue', 'returned', 'cancelled'],
        'overdue'   => ['returned', 'cancelled'],
        'returned'  => [],
        'cancelled' => [],
    ];
    return in_array($to, $map[$from] ?? [], true);
}

function isLoggedIn(): bool {
    startSession();
    return isset($_SESSION['user_id']);
}

function syncSessionAccountRole(array $account): void {
    global $conn;
    $role = $account['role'] ?? 'customer';
    if (($_SESSION['role'] ?? '') !== $role) {
        $_SESSION['role'] = $role;
        unset($_SESSION['store_id']);
    }
    if ($role === 'seller' && empty($_SESSION['store_id']) && isset($conn) && $conn instanceof mysqli) {
        $store = db_query_one($conn, "SELECT store_id FROM stores WHERE user_id=? LIMIT 1", 'i', [(int)$_SESSION['user_id']]);
        $_SESSION['store_id'] = $store ? (int)$store['store_id'] : null;
    }
}

function getCurrentUser(): ?array {
    startSession();
    if (!isset($_SESSION['user_id'])) return null;
    global $conn;
    if (isset($conn) && $conn instanceof mysqli) {
        $uid = (int)$_SESSION['user_id'];
        $stmt = $conn->prepare("SELECT is_active, role FROM user_accounts WHERE user_id=?");
        $stmt->bind_param('i', $uid);
        $stmt->execute();
        $account = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$account || !(int)$account['is_active']) {
            session_regenerate_id(true);
            $_SESSION = $account ? ['suspended_account_id' => $uid] : [];
            header('Location: ' . url($account ? '/suspended.php' : '/login.php'));
            exit;
        }
        syncSessionAccountRole($account);
    }
    return [
        'user_id'  => $_SESSION['user_id'],
        'username' => $_SESSION['username'] ?? '',
        'email'    => $_SESSION['email'] ?? '',
        'role'     => $_SESSION['role'] ?? 'customer',
        'store_id' => $_SESSION['store_id'] ?? null,
        'avatar'   => $_SESSION['avatar']   ?? null,
    ];
}

function hasRole(string ...$roles): bool {
    startSession();
    return isset($_SESSION['role']) && in_array($_SESSION['role'], $roles);
}

function requireLogin(string $redirect = ''): void {
    if (!isLoggedIn()) {
        $target = $redirect ? (function_exists('url') ? url($redirect) : $redirect) : (function_exists('url') ? url('/login.php') : '/login.php');
        $back = urlencode($_SERVER['REQUEST_URI']);
        header("Location: {$target}?redirect={$back}");
        exit;
    }

    // Recheck the account on protected requests so an already signed-in user
    // is also stopped as soon as an administrator suspends the account.
    global $conn;
    if (isset($conn) && $conn instanceof mysqli) {
        $uid = (int)$_SESSION['user_id'];
        $stmt = $conn->prepare("SELECT is_active, role FROM user_accounts WHERE user_id=?");
        $stmt->bind_param('i', $uid);
        $stmt->execute();
        $account = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$account || !(int)$account['is_active']) {
            session_regenerate_id(true);
            $_SESSION = $account ? ['suspended_account_id' => $uid] : [];
            $target = function_exists('url') ? url($account ? '/suspended.php' : '/login.php') : ($account ? '/suspended.php' : '/login.php');
            header('Location: ' . $target);
            exit;
        }
        syncSessionAccountRole($account);
    }
}

function requireRole(array $roles, string $redirect = ''): void {
    requireLogin();
    if (!hasRole(...$roles)) {
        $target = $redirect ? (function_exists('url') ? url($redirect) : $redirect) : (function_exists('url') ? url('/home.php') : '/home.php');
        header("Location: {$target}?error=unauthorized");
        exit;
    }

    if (in_array('seller', $roles, true) && ($_SESSION['role'] ?? '') === 'seller') {
        global $conn;
        $store_id = (int)($_SESSION['store_id'] ?? 0);
        if ($store_id && isset($conn) && $conn instanceof mysqli
            && !str_ends_with(str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? ''), '/seller/store-suspended.php')) {
            $store = db_query_one($conn, "SELECT is_active, is_verified, suspension_reason FROM stores WHERE store_id=? AND user_id=?", 'ii', [$store_id, (int)$_SESSION['user_id']]);
            if ($store && !(int)$store['is_active'] && trim($store['suspension_reason'] ?? '') !== '') {
                header('Location: ' . url('/seller/store-suspended.php'));
                exit;
            }
            if ($store && !(int)$store['is_verified']) {
                header('Location: ' . url('/seller/store-pending.php'));
                exit;
            }
        }
    }
}

function login(mysqli $conn, string $email, string $password): array {
    $stmt = $conn->prepare(
        "SELECT user_id, username, email, password_hash, role, avatar_url, is_active, suspension_reason
         FROM user_accounts WHERE email = ? LIMIT 1"
    );
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $result = $stmt->get_result();
    $user   = $result->fetch_assoc();
    $stmt->close();

    if (!$user) {
        return ['success' => false, 'message' => 'Invalid email or password.'];
    }

    // Throttle repeated failures for this account (15 minute window).
    $recent_failures = db_query_one($conn,
        "SELECT COUNT(*) AS n FROM login_logs
         WHERE user_id=? AND status='failed' AND login_time > (NOW() - INTERVAL 15 MINUTE)",
        'i', [(int)$user['user_id']]);
    if ((int)($recent_failures['n'] ?? 0) >= 5) {
        return ['success' => false, 'message' => 'Too many failed sign-in attempts. Please wait 15 minutes and try again.'];
    }

    if (!password_verify($password, $user['password_hash'])) {
        // Log failed attempt
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
        $stmt2 = $conn->prepare("INSERT INTO login_logs (user_id, ip_address, user_agent, status) VALUES (?,?,?,'failed')");
        $stmt2->bind_param('iss', $user['user_id'], $ip, $ua);
        $stmt2->execute();
        $stmt2->close();
        return ['success' => false, 'message' => 'Invalid email or password.'];
    }

    if (!(int)$user['is_active']) {
        startSession();
        session_regenerate_id(true);
        $_SESSION = ['suspended_account_id' => (int)$user['user_id']];
        return ['success' => false, 'suspended' => true, 'message' => 'Your account has been suspended.'];
    }

    // Load store_id if seller
    $store_id = null;
    if ($user['role'] === 'seller') {
        $st = $conn->prepare("SELECT store_id FROM stores WHERE user_id = ? LIMIT 1");
        $st->bind_param('i', $user['user_id']);
        $st->execute();
        $sr = $st->get_result()->fetch_assoc();
        $st->close();
        $store_id = $sr['store_id'] ?? null;
    }

    startSession();
    session_regenerate_id(true);
    $_SESSION['user_id']  = $user['user_id'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['email']    = $user['email'];
    $_SESSION['role']     = $user['role'];
    $_SESSION['store_id'] = $store_id;
    $_SESSION['avatar']   = $user['avatar_url'];

    // Log success
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
    $stmt3 = $conn->prepare("INSERT INTO login_logs (user_id, ip_address, user_agent, status) VALUES (?,?,?,'success')");
    $stmt3->bind_param('iss', $user['user_id'], $ip, $ua);
    $stmt3->execute();
    $stmt3->close();

    return ['success' => true, 'user' => $user];
}

function logout(): void {
    startSession();
    $_SESSION = [];
    session_destroy();
    header('Location: ' . url('/home.php'));
    exit;
}

function register(mysqli $conn, array $data): array {
    $username = trim($data['username'] ?? '');
    $email    = trim($data['email']    ?? '');
    $password = $data['password']       ?? '';
    $role     = in_array($data['role'] ?? '', ['customer', 'seller']) ? $data['role'] : 'customer';

    // Validate
    if (strlen($username) < 3)  return ['success' => false, 'message' => 'Username must be at least 3 characters.'];
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return ['success' => false, 'message' => 'Invalid email address.'];
    if (strlen($password) < 6)  return ['success' => false, 'message' => 'Password must be at least 6 characters.'];

    // Check duplicates
    $check = $conn->prepare("SELECT user_id FROM user_accounts WHERE email = ? OR username = ?");
    $check->bind_param('ss', $email, $username);
    $check->execute();
    if ($check->get_result()->num_rows > 0) {
        $check->close();
        return ['success' => false, 'message' => 'Email or username already taken.'];
    }
    $check->close();

    $hash = password_hash($password, PASSWORD_BCRYPT);
    $stmt = $conn->prepare("INSERT INTO user_accounts (username, email, password_hash, role) VALUES (?,?,?,?)");
    $stmt->bind_param('ssss', $username, $email, $hash, $role);
    $stmt->execute();
    $user_id = $conn->insert_id;
    $stmt->close();

    if (!$user_id) return ['success' => false, 'message' => 'Registration failed. Please try again.'];

    // Create customer profile
    if ($role === 'customer') {
        $cp = $conn->prepare("INSERT INTO customer_profiles (user_id) VALUES (?)");
        $cp->bind_param('i', $user_id);
        $cp->execute();
        $cp->close();
    }

    // Create store if seller
    if ($role === 'seller') {
        $store_name = $username . "'s Store";
        $slug       = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $username)) . '-store';
        $sv = $conn->prepare("INSERT INTO stores (user_id, store_name, store_slug) VALUES (?,?,?)");
        $sv->bind_param('iss', $user_id, $store_name, $slug);
        $sv->execute();
        $sv->close();
    }

    // Welcome notification
    $title   = 'Welcome to Costplay Wonderland!';
    $message = 'Your account is ready. Start exploring amazing cosplay costumes!';
    $wn = $conn->prepare("INSERT INTO notifications (user_id, title, message, type) VALUES (?,?,?,'welcome')");
    $wn->bind_param('iss', $user_id, $title, $message);
    $wn->execute();
    $wn->close();

    return ['success' => true, 'user_id' => $user_id];
}

function getCartCount(mysqli $conn): int {
    if (!isLoggedIn()) return 0;
    $uid  = $_SESSION['user_id'];
    $stmt = $conn->prepare("SELECT SUM(quantity) as cnt FROM cart_items WHERE user_id = ?");
    $stmt->bind_param('i', $uid);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return (int)($row['cnt'] ?? 0);
}

function getUnreadNotifCount(mysqli $conn): int {
    if (!isLoggedIn()) return 0;
    $uid  = $_SESSION['user_id'];
    $stmt = $conn->prepare("SELECT COUNT(*) as cnt FROM notifications WHERE user_id = ? AND is_read = 0");
    $stmt->bind_param('i', $uid);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return (int)($row['cnt'] ?? 0);
}
