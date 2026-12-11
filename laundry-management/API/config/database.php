<?php
/**
 * Shared bootstrap for every API endpoint:
 * database connection, JSON responses, sessions, CSRF, role guards, helpers.
 * Change the four DB_* constants if your MySQL setup differs from XAMPP defaults.
 */
declare(strict_types=1);

const DB_HOST = '127.0.0.1';
const DB_NAME = 'laundry_management_db';
const DB_USER = 'root';
const DB_PASS = '';

const UPLOAD_DIR = __DIR__ . '/../../assets/images/uploads/';
const UPLOAD_URL = 'assets/images/uploads/';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

mb_internal_encoding('UTF-8');

// ---- Responses --------------------------------------------------------
function respond(bool $success, string $message, $data = null, int $code = 200): void
{
    http_response_code($code);
    echo json_encode(['success' => $success, 'message' => $message, 'data' => $data], JSON_UNESCAPED_UNICODE);
    exit;
}
function ok(string $message, $data = null): void { respond(true, $message, $data, 200); }
function fail(string $message, int $code = 400, $data = null): void { respond(false, $message, $data, $code); }

set_exception_handler(function (Throwable $e) {
    error_log('[laundry-api] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    fail('Something went wrong on the server. Please try again.', 500);
});

// ---- Database ---------------------------------------------------------
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        try {
            $pdo = new PDO(
                'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
                DB_USER,
                DB_PASS,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]
            );
        } catch (PDOException $e) {
            error_log('[laundry-api] DB connection failed: ' . $e->getMessage());
            fail('Cannot connect to the database. Start MySQL in XAMPP and import the SQL file.', 500);
        }
    }
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

// ---- Session ----------------------------------------------------------
function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    session_name('LAUNDRYSESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}
start_session();

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}

function verify_csrf(): void
{
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $sent)) {
        fail('Your session token is invalid or expired. Reload the page and try again.', 419);
    }
}

// ---- Request helpers --------------------------------------------------
function method(): string { return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'); }

function allow(array $methods): string
{
    $m = method();
    if (!in_array($m, $methods, true)) {
        header('Allow: ' . implode(', ', $methods));
        fail('Method not allowed.', 405);
    }
    return $m;
}

function input(): array
{
    static $data = null;
    if ($data !== null) return $data;
    $data = $_GET;
    $ct = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($ct, 'application/json') !== false) {
        $raw = file_get_contents('php://input');
        if ($raw !== '' && $raw !== false) {
            $json = json_decode($raw, true);
            if (!is_array($json)) fail('Request body must be valid JSON.', 400);
            $data = array_merge($data, $json);
        }
    } else {
        $data = array_merge($data, $_POST);
    }
    return $data;
}

function str_in(array $in, string $key, int $max = 255): string
{
    $v = $in[$key] ?? '';
    if (!is_scalar($v)) return '';
    $v = trim((string)$v);
    return mb_substr($v, 0, $max);
}

function int_in(array $in, string $key): int { return isset($in[$key]) && is_numeric($in[$key]) ? (int)$in[$key] : 0; }

function require_fields(array $in, array $keys): void
{
    foreach ($keys as $k) {
        if (!isset($in[$k]) || (is_string($in[$k]) && trim($in[$k]) === '')) {
            fail('Please fill in all required fields (' . str_replace('_', ' ', $k) . ' is missing).', 422);
        }
    }
}

function valid_date(string $d): bool
{
    $dt = DateTime::createFromFormat('Y-m-d', $d);
    return $dt && $dt->format('Y-m-d') === $d;
}
function valid_time(string $t): bool { return (bool)preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $t); }

// ---- Authentication / authorization ----------------------------------
/**
 * Loads the logged-in user fresh from the database on EVERY call, so a role or
 * status changed by an admin takes effect immediately. Nothing is trusted from JS.
 * $roles: allowed roles (empty = any). Non-GET requests must carry a valid CSRF token.
 */
function require_auth(array $roles = []): array
{
    if (empty($_SESSION['user_id'])) fail('Please log in to continue.', 401);

    $st = q('SELECT id, role, full_name, email, phone, address, account_status, status_reason FROM users WHERE id = ?', [$_SESSION['user_id']]);
    $u = $st->fetch();
    if (!$u) { destroy_session(); fail('Your account no longer exists.', 401); }

    if ($u['account_status'] !== 'Approved') {
        $why = $u['account_status'];
        destroy_session();
        fail("Your account is $why and cannot access this resource.", 403);
    }
    if ($roles && !in_array($u['role'], $roles, true)) fail('You do not have permission to do that.', 403);
    if (method() !== 'GET') verify_csrf();
    return $u;
}

function destroy_session(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'] ?? '', $p['secure'], $p['httponly']);
    }
    if (session_status() === PHP_SESSION_ACTIVE) session_destroy();
}

function shop_of(int $ownerId): array
{
    $s = q('SELECT * FROM laundry_shops WHERE owner_id = ?', [$ownerId])->fetch();
    if (!$s) fail('No laundry shop profile is linked to this account.', 404);
    return $s;
}

// ---- Domain helpers ---------------------------------------------------
function notify(int $userId, string $title, string $message): void
{
    q('INSERT INTO notifications (user_id, title, message) VALUES (?,?,?)', [$userId, mb_substr($title, 0, 120), mb_substr($message, 0, 255)]);
}

function notify_admins(string $title, string $message): void
{
    foreach (q("SELECT id FROM users WHERE role='admin' AND account_status='Approved'")->fetchAll() as $a) {
        notify((int)$a['id'], $title, $message);
    }
}

function log_admin(int $adminId, string $action, ?string $type = null, ?int $targetId = null, ?string $details = null): void
{
    q('INSERT INTO admin_logs (admin_id, action, target_type, target_id, details, ip_address) VALUES (?,?,?,?,?,?)',
        [$adminId, $action, $type, $targetId, $details, $_SERVER['REMOTE_ADDR'] ?? null]);
}

function add_history(int $orderId, string $status, ?string $note, ?int $userId): void
{
    q('INSERT INTO order_status_history (order_id, status, note, changed_by) VALUES (?,?,?,?)', [$orderId, $status, $note, $userId]);
}

function role_home(string $role): string
{
    return [
        'admin' => 'admin/dashboard.html',
        'customer' => 'customer/dashboard.html',
        'shop_owner' => 'laundry-shop/dashboard.html',
        'rider' => 'rider/dashboard.html',
    ][$role] ?? 'login.html';
}

function rider_of(int $userId): array
{
    $r = q('SELECT * FROM riders WHERE user_id = ?', [$userId])->fetch();
    if (!$r) fail('No rider profile is linked to this account.', 404);
    return $r;
}

/** Validates and stores an uploaded image. Returns relative URL or null if no file sent. */
function save_image(string $field): ?string
{
    if (empty($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) return null;
    $f = $_FILES[$field];
    if ($f['error'] !== UPLOAD_ERR_OK) fail('The image could not be uploaded. Try a smaller file.', 422);
    if ($f['size'] > 2 * 1024 * 1024) fail('The image must be 2 MB or smaller.', 422);
    if (!is_uploaded_file($f['tmp_name'])) fail('Invalid upload.', 422);

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
    if (!$ext || @getimagesize($f['tmp_name']) === false) fail('Only JPG, PNG or WebP images are allowed.', 422);

    if (!is_dir(UPLOAD_DIR) && !mkdir(UPLOAD_DIR, 0755, true)) fail('Upload folder is not writable.', 500);
    $name = bin2hex(random_bytes(12)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], UPLOAD_DIR . $name)) fail('The image could not be saved.', 500);
    return UPLOAD_URL . $name;
}

function money(float $v): float { return round($v, 2); }

// ---- Order workflow (shared by shop endpoints) ------------------------
const ORDER_FLOW = [
    'Pending' => ['Accepted', 'Rejected'],
    'Accepted' => ['Picked Up', 'Cancelled'],
    'Picked Up' => ['Processing'],
    'Processing' => ['Ready for Delivery'],
    'Ready for Delivery' => ['Out for Delivery'],
    'Out for Delivery' => ['Delivered'],
];

/**
 * Moves an order to a new status after checking the allowed flow, keeps the pickup
 * and delivery schedules in sync, writes history and notifies the customer.
 * Call inside the caller's own transaction if more writes must be atomic.
 */
function set_order_status(array $order, string $new, ?string $note, int $userId): void
{
    $allowed = ORDER_FLOW[$order['status']] ?? [];
    if (!in_array($new, $allowed, true)) {
        fail('This order is "' . $order['status'] . '" and cannot move to "' . $new . '".'
            . ($allowed ? ' Next allowed: ' . implode(' or ', $allowed) . '.' : ' It is already closed.'), 409);
    }
    $id = (int)$order['id'];
    q('UPDATE orders SET status = ? WHERE id = ?', [$new, $id]);

    if ($new === 'Picked Up') q("UPDATE pickup_schedules SET status='Picked Up' WHERE order_id = ?", [$id]);
    if ($new === 'Out for Delivery') q("UPDATE delivery_schedules SET status='Out for Delivery' WHERE order_id = ?", [$id]);
    if ($new === 'Delivered') q("UPDATE delivery_schedules SET status='Delivered' WHERE order_id = ?", [$id]);
    if (in_array($new, ['Rejected', 'Cancelled'], true)) {
        q("UPDATE pickup_schedules SET status='Cancelled' WHERE order_id = ? AND status='Scheduled'", [$id]);
        q("UPDATE delivery_schedules SET status='Cancelled' WHERE order_id = ? AND status='Scheduled'", [$id]);
        q("UPDATE payments SET status = IF(status='Paid','Refunded',status) WHERE order_id = ?", [$id]);
    }
    add_history($id, $new, $note, $userId);

    $text = [
        'Accepted' => 'The shop accepted your order and will pick up your laundry as scheduled.',
        'Rejected' => 'The shop could not take this order.' . ($note ? ' Reason: ' . $note : ''),
        'Cancelled' => 'The shop cancelled this order.' . ($note ? ' Reason: ' . $note : ''),
        'Picked Up' => 'Your laundry was picked up.',
        'Processing' => 'Your laundry is being cleaned.',
        'Ready for Delivery' => 'Your laundry is clean and waiting for delivery.',
        'Out for Delivery' => 'Your laundry is on its way to you.',
        'Delivered' => 'Your laundry was delivered. Tell us how it went by leaving a review.',
    ][$new] ?? ('Status changed to ' . $new . '.');
    notify((int)$order['customer_id'], 'Order ' . $order['order_no'] . ': ' . $new, $text);
}

/** Fetches an order that belongs to the given shop or stops with 404. */
function shop_order(int $orderId, int $shopId): array
{
    $o = q('SELECT * FROM orders WHERE id = ? AND shop_id = ?', [$orderId, $shopId])->fetch();
    if (!$o) fail('Order not found for your shop.', 404);
    return $o;
}
