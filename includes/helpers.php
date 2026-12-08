<?php
defined('BMC') || exit;

/** Escape text for HTML output. */
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** URL path of the site root, e.g. '' on a domain or '/bmc' on XAMPP. */
function base_path(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }
    if (BASE_PATH !== null) {
        return $base = rtrim((string) BASE_PATH, '/');
    }
    $dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
    $depth = defined('APP_DEPTH') ? (int) APP_DEPTH : 0;
    for ($i = 0; $i < $depth; $i++) {
        $dir = str_replace('\\', '/', dirname($dir));
    }
    return $base = rtrim($dir, '/');
}

/** Site-relative URL, e.g. url('admin/') => '/bmc/admin/'. */
function url(string $path = ''): string
{
    return base_path() . '/' . ltrim($path, '/');
}

/** URL for a static file with a version stamp so browsers can cache it for a year. */
function asset(string $path): string
{
    $file = BMC_ROOT . '/' . ltrim($path, '/');
    $version = is_file($file) ? (string) filemtime($file) : '1';
    return url($path) . '?v=' . $version;
}

function is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if (($_SERVER['SERVER_PORT'] ?? '') === '443') {
        return true;
    }
    // Common on shared hosts behind a proxy / Cloudflare.
    return strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

function site_origin(): string
{
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return (is_https() ? 'https' : 'http') . '://' . $host;
}

/** Absolute address of the site root, used for links that leave the browser (e.g. M-Pesa callbacks). */
function public_url(): string
{
    return PUBLIC_URL !== '' ? rtrim(PUBLIC_URL, '/') : site_origin() . base_path();
}

function client_ip(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
}

function is_local_host(): bool
{
    $host = strtolower(explode(':', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost'))[0]);
    return in_array($host, ['localhost', '127.0.0.1', '::1', '[::1]'], true) || str_ends_with($host, '.local') || str_ends_with($host, '.test');
}

function app_debug(): bool
{
    return is_local_host();
}

function str_limit(string $text, int $max): string
{
    if (function_exists('mb_substr')) {
        return mb_substr($text, 0, $max);
    }
    return substr($text, 0, $max);
}

function random_hex(int $bytes = 16): string
{
    return bin2hex(random_bytes($bytes));
}

// ---------------------------------------------------------------------------
// Request input
// ---------------------------------------------------------------------------

/** POST fields, or the decoded JSON body when the request sent JSON. */
function request_data(): array
{
    static $data = null;
    if ($data !== null) {
        return $data;
    }
    $type = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
    if (str_contains($type, 'application/json')) {
        $decoded = json_decode((string) file_get_contents('php://input'), true);
        $data = is_array($decoded) ? $decoded : [];
    } else {
        $data = $_POST;
    }
    return $data;
}

function input_str(string $key, int $max = 255, ?array $src = null): string
{
    $src = $src ?? request_data();
    $value = $src[$key] ?? '';
    if (!is_scalar($value)) {
        return '';
    }
    $value = trim(str_replace("\0", '', (string) $value));
    return str_limit($value, $max);
}

function input_int(string $key, ?array $src = null): int
{
    $src = $src ?? request_data();
    $value = $src[$key] ?? 0;
    return is_numeric($value) ? (int) $value : 0;
}

/** Parses amounts like "1,200,000" or "KES 450000". Returns null when not a number. */
function input_money(string $key, ?array $src = null): ?float
{
    $raw = input_str($key, 40, $src);
    $clean = preg_replace('/[^0-9.]/', '', $raw);
    if ($clean === '' || !is_numeric($clean)) {
        return null;
    }
    return round((float) $clean, 2);
}

/** Returns a Y-m-d date string, or null when empty / invalid. */
function input_date(string $key, ?array $src = null): ?string
{
    $raw = input_str($key, 20, $src);
    if ($raw === '') {
        return null;
    }
    $d = DateTime::createFromFormat('!Y-m-d', $raw);
    return ($d && $d->format('Y-m-d') === $raw) ? $raw : null;
}

// ---------------------------------------------------------------------------
// Output
// ---------------------------------------------------------------------------

function json_out(array $data, int $status = 200): void
{
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
    }
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function json_fail(string $message, int $status = 400, array $extra = []): void
{
    json_out(['ok' => false, 'error' => $message] + $extra, $status);
}

/** Turns uncaught errors in API endpoints into a JSON reply instead of an HTML error page. */
function api_bootstrap(): void
{
    ini_set('display_errors', '0');
    set_exception_handler(function (Throwable $ex): void {
        error_log('[bmc] ' . $ex->getMessage() . ' in ' . $ex->getFile() . ':' . $ex->getLine());
        $msg = app_debug() ? 'Server error: ' . $ex->getMessage() : 'Something went wrong on the server. Please try again.';
        json_fail($msg, 500);
    });
}

function redirect(string $to): void
{
    header('Location: ' . $to, true, 303);
    exit;
}

// ---------------------------------------------------------------------------
// Money & dates
// ---------------------------------------------------------------------------

function kes($amount): string
{
    return 'KES ' . number_format((float) $amount, 0);
}

/** 1,284 / 12.9K / 1.2M — for headline figures and chart labels. */
function kes_compact($amount, bool $prefix = true): string
{
    $n = (float) $amount;
    $abs = abs($n);
    if ($abs >= 1000000) {
        $txt = rtrim(rtrim(number_format($n / 1000000, $abs >= 10000000 ? 1 : 2), '0'), '.') . 'M';
    } elseif ($abs >= 10000) {
        $txt = rtrim(rtrim(number_format($n / 1000, 1), '0'), '.') . 'K';
    } else {
        $txt = number_format($n, 0);
    }
    return ($prefix ? 'KES ' : '') . $txt;
}

function nice_date(?string $ymd, string $format = 'j M Y'): string
{
    if (!$ymd) {
        return '';
    }
    $ts = strtotime($ymd);
    return $ts ? date($format, $ts) : '';
}

// ---------------------------------------------------------------------------
// Key/value store (settings and short-lived cache, e.g. the Daraja token)
// ---------------------------------------------------------------------------

function kv_get(string $key): ?string
{
    $st = db()->prepare('SELECT v, expires_at FROM app_kv WHERE k = ?');
    $st->execute([$key]);
    $row = $st->fetch();
    if (!$row) {
        return null;
    }
    if ($row['expires_at'] !== null && strtotime($row['expires_at']) <= time()) {
        return null;
    }
    return $row['v'];
}

function kv_set(string $key, string $value, ?int $ttlSeconds = null): void
{
    $expires = $ttlSeconds ? date('Y-m-d H:i:s', time() + $ttlSeconds) : null;
    $st = db()->prepare('INSERT INTO app_kv (k, v, expires_at) VALUES (?, ?, ?)
                         ON DUPLICATE KEY UPDATE v = VALUES(v), expires_at = VALUES(expires_at)');
    $st->execute([$key, $value, $expires]);
}

// ---------------------------------------------------------------------------
// Activity log (who did what, shown to the super admin)
// ---------------------------------------------------------------------------

function log_activity(?array $admin, string $action, string $details = ''): void
{
    try {
        $st = db()->prepare('INSERT INTO activity_log (admin_id, actor_name, action, details, ip) VALUES (?, ?, ?, ?, ?)');
        $st->execute([
            $admin['id'] ?? null,
            $admin['name'] ?? null,
            $action,
            str_limit($details, 500),
            client_ip(),
        ]);
    } catch (Throwable $ex) {
        error_log('[bmc] activity log failed: ' . $ex->getMessage());
    }
}
