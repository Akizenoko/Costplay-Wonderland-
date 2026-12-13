<?php
// ─────────────────────────────────────────────────────────────
// DB Connection & Base Configuration — Costplay Wonderland
// ─────────────────────────────────────────────────────────────
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'costplay_wonderland');

require_once __DIR__ . '/placeholder_images.php';

// Dynamic BASE_URL detection
if (!defined('BASE_URL')) {
    $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT']) ?: $_SERVER['DOCUMENT_ROOT']) : '';
    $projDir = str_replace('\\', '/', realpath(dirname(__DIR__)) ?: dirname(__DIR__));

    $base = '';
    if ($docRoot && $projDir && str_starts_with($projDir, $docRoot)) {
        $base = substr($projDir, strlen($docRoot));
    } else {
        $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
        $dir = basename($projDir);
        $pos = strpos($script, '/' . $dir);
        if ($pos !== false) {
            $base = substr($script, 0, $pos + strlen('/' . $dir));
        }
    }
    define('BASE_URL', rtrim($base, '/'));
}

if (!function_exists('url')) {
    function url(string $path = ''): string {
        if ($path === '' || $path === '#') return $path;
        if (preg_match('#^(https?:)?//#i', $path) || str_starts_with($path, 'javascript:')) {
            return $path;
        }
        $path = '/' . ltrim($path, '/');
        return BASE_URL . $path;
    }
}

if (!function_exists('getCategoryIcon')) {
    function getCategoryIcon(string $slug): string {
        return match($slug) {
            'full-set'    => '<i class="fas fa-tshirt"></i>',
            'weapons'     => '<i class="fas fa-khanda"></i>',
            'accessories' => '<i class="fas fa-gem"></i>',
            'footwear'    => '<i class="fas fa-shoe-prints"></i>',
            'wigs'        => '<i class="fas fa-user-ninja"></i>',
            'armor'       => '<i class="fas fa-shield-alt"></i>',
            default       => '<i class="fas fa-mask"></i>',
        };
    }
}

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

if ($conn->connect_error) {
    http_response_code(500);
    die(json_encode(['error' => 'Database connection failed: ' . $conn->connect_error]));
}

$conn->set_charset('utf8mb4');

/**
 * Helper: Run a prepared statement and return results
 */
function db_query(mysqli $conn, string $sql, ?string $types = '', ?array $params = []): array {
    $stmt = $conn->prepare($sql);
    if (!$stmt) return [];
    if (!empty($types) && !empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $rows = [];
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            if (array_key_exists('main_image', $row)) {
                $row['main_image'] = cosplayPlaceholderImage(
                    $row['main_image'],
                    (int)($row['product_id'] ?? $row['return_id'] ?? 0)
                );
            }
            $rows[] = $row;
        }
    }
    $stmt->close();
    return $rows;
}

/**
 * Helper: Run a prepared statement and return first row
 */
function db_query_one(mysqli $conn, string $sql, ?string $types = '', ?array $params = []): ?array {
    $rows = db_query($conn, $sql, $types, $params);
    return $rows[0] ?? null;
}

/**
 * Helper: Run a prepared insert/update/delete and return affected rows or insert ID
 */
function db_execute(mysqli $conn, string $sql, ?string $types = '', ?array $params = []): int {
    $stmt = $conn->prepare($sql);
    if (!$stmt) return 0;
    if (!empty($types) && !empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $id = $stmt->insert_id ?: $stmt->affected_rows;
    $stmt->close();
    return $id;
}
