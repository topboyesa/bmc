<?php
defined('BMC') || exit;

/**
 * Roles. Each admin has exactly one.
 *   super   — the pastor: everything, including managing the admin team.
 *   editor  — media / ministry leaders: photos, ministries and projects.
 *   finance — the treasurer: records project giving and sees M-Pesa payments.
 */
const ROLE_PERMS = [
    'super'   => ['media', 'projects', 'finance', 'users'],
    'editor'  => ['media', 'projects'],
    'finance' => ['finance'],
];

const ROLE_LABELS = [
    'super'   => 'Super admin',
    'editor'  => 'Editor',
    'finance' => 'Treasurer',
];

const ROLE_HINTS = [
    'super'   => 'Everything, including adding and removing admins.',
    'editor'  => 'Photos, ministries and projects. No money records.',
    'finance' => 'Records project giving and sees M-Pesa payments.',
];

const SESSION_COOKIE = 'bmc_admin';
const SESSION_MAX_HOURS = 12;

/**
 * Starts the admin session. Ordinary visitors never get a session (or cookie),
 * which keeps public pages light; pass $force on the login page.
 */
function session_start_safe(bool $force = false): bool
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return true;
    }
    if (!$force && empty($_COOKIE[SESSION_COOKIE])) {
        return false;
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name(SESSION_COOKIE);
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => base_path() . '/',
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
    return true;
}

function end_admin_session(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return;
    }
    $_SESSION = [];
    $params = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires'  => time() - 42000,
        'path'     => $params['path'],
        'secure'   => $params['secure'],
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_destroy();
}

/** The signed-in admin (fresh from the database), or null. */
function current_admin(): ?array
{
    static $cached = false;
    if ($cached !== false) {
        return $cached;
    }
    $cached = null;
    if (!session_start_safe()) {
        return null;
    }
    $id = (int) ($_SESSION['admin_id'] ?? 0);
    if ($id <= 0) {
        return null;
    }
    $now = time();
    $idle = $now - (int) ($_SESSION['last_seen'] ?? 0);
    $age = $now - (int) ($_SESSION['login_at'] ?? 0);
    if ($idle > SESSION_IDLE_MINUTES * 60 || $age > SESSION_MAX_HOURS * 3600) {
        end_admin_session();
        return null;
    }
    $admin = db_one('SELECT id, name, email, role, is_active, must_change_password, last_login_at FROM admins WHERE id = ?', [$id]);
    if (!$admin || !(int) $admin['is_active']) {
        end_admin_session();
        return null;
    }
    $_SESSION['last_seen'] = $now;
    $admin['id'] = (int) $admin['id'];
    $admin['must_change_password'] = (int) $admin['must_change_password'];
    $admin['perms'] = ROLE_PERMS[$admin['role']] ?? [];
    return $cached = $admin;
}

function admin_can(?array $admin, string $perm): bool
{
    return $admin !== null && in_array($perm, $admin['perms'] ?? [], true);
}

function csrf_token(): string
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return '';
    }
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = random_hex(32);
    }
    return $_SESSION['csrf'];
}

function csrf_valid(): bool
{
    $sent = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['_csrf'] ?? ''));
    $expected = (string) ($_SESSION['csrf'] ?? '');
    return $expected !== '' && $sent !== '' && hash_equals($expected, $sent);
}

/**
 * Guard for JSON API endpoints. Checks sign-in, permission and (for POST) the CSRF token,
 * then releases the session lock so several uploads can run side by side.
 */
function require_admin_api(?string $perm = null, bool $allowPendingPassword = false): array
{
    $admin = current_admin();
    if (!$admin) {
        json_fail('Your session has ended. Sign in again to continue.', 401);
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && !csrf_valid()) {
        json_fail('This page has expired. Refresh it and try again.', 403);
    }
    if ($admin['must_change_password'] && !$allowPendingPassword) {
        json_fail('Choose a new password in your account settings before making changes.', 403);
    }
    if ($perm !== null && !admin_can($admin, $perm)) {
        json_fail("Your account doesn't have permission to do that.", 403);
    }
    session_write_close();
    return $admin;
}

/** Guard for admin pages: sends visitors to the sign-in page. */
function require_admin_page(?string $perm = null): array
{
    $admin = current_admin();
    if (!$admin) {
        redirect(url('admin/login.php?next=' . rawurlencode($_SERVER['REQUEST_URI'] ?? url('admin/'))));
    }
    if ($perm !== null && !admin_can($admin, $perm)) {
        http_response_code(403);
        exit("Your account doesn't have permission to open this page.");
    }
    return $admin;
}

// ---------------------------------------------------------------------------
// Signing in
// ---------------------------------------------------------------------------

const LOGIN_WINDOW_MINUTES = 15;
const LOGIN_MAX_PER_EMAIL = 5;
const LOGIN_MAX_PER_IP = 20;

function login_is_throttled(string $email, string $ip): bool
{
    $byEmail = (int) db_val('SELECT COUNT(*) FROM login_attempts WHERE email = ? AND attempted_at > (NOW() - INTERVAL ' . LOGIN_WINDOW_MINUTES . ' MINUTE)', [$email]);
    if ($byEmail >= LOGIN_MAX_PER_EMAIL) {
        return true;
    }
    $byIp = (int) db_val('SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND attempted_at > (NOW() - INTERVAL ' . LOGIN_WINDOW_MINUTES . ' MINUTE)', [$ip]);
    return $byIp >= LOGIN_MAX_PER_IP;
}

/** @return array{ok: bool, error?: string} */
function attempt_login(string $email, string $password): array
{
    $email = strtolower(trim($email));
    $ip = client_ip();

    if ($email === '' || $password === '') {
        return ['ok' => false, 'error' => 'Enter your email and password.'];
    }
    // Tidy up old attempts now and then.
    if (random_int(1, 20) === 1) {
        db_exec('DELETE FROM login_attempts WHERE attempted_at < (NOW() - INTERVAL 1 DAY)');
    }
    if (login_is_throttled($email, $ip)) {
        return ['ok' => false, 'error' => 'Too many attempts. Wait 15 minutes, then try again.'];
    }

    $admin = db_one('SELECT id, name, password_hash, role, is_active FROM admins WHERE email = ?', [$email]);
    // Verify against a dummy hash when the account doesn't exist, so timing doesn't reveal valid emails.
    $hash = $admin['password_hash'] ?? '$2y$10$Hh6CnQPkZYhye3oBWjNi/.ZCaNsb6wpOjdDCHwsH3hfsr2kkol5hm';
    $valid = password_verify($password, $hash);

    if (!$admin || !$valid) {
        db_exec('INSERT INTO login_attempts (email, ip) VALUES (?, ?)', [$email, $ip]);
        return ['ok' => false, 'error' => 'That email and password don’t match an admin account.'];
    }
    if (!(int) $admin['is_active']) {
        return ['ok' => false, 'error' => 'This account has been switched off. Ask the pastor to turn it back on.'];
    }

    if (password_needs_rehash($admin['password_hash'], PASSWORD_DEFAULT)) {
        db_exec('UPDATE admins SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $admin['id']]);
    }
    db_exec('DELETE FROM login_attempts WHERE email = ?', [$email]);
    db_exec('UPDATE admins SET last_login_at = NOW() WHERE id = ?', [$admin['id']]);

    session_start_safe(true);
    session_regenerate_id(true);
    $_SESSION['admin_id'] = (int) $admin['id'];
    $_SESSION['login_at'] = time();
    $_SESSION['last_seen'] = time();
    $_SESSION['csrf'] = random_hex(32);

    log_activity(['id' => (int) $admin['id'], 'name' => $admin['name']], 'signed_in');
    return ['ok' => true];
}

/** Password rules, shared by the installer, account page and team management. */
function password_problem(string $password, ?string $confirm = null): ?string
{
    if (strlen($password) < 10) {
        return 'Use at least 10 characters for the password.';
    }
    if ($confirm !== null && $password !== $confirm) {
        return 'The two passwords don’t match.';
    }
    $common = ['password12', 'password123', '1234567890', 'qwertyuiop', 'jesus12345', 'church1234'];
    if (in_array(strtolower($password), $common, true)) {
        return 'That password is too easy to guess. Try a short sentence instead.';
    }
    return null;
}

/** Readable temporary password for new team members, e.g. "Kx7p-Qm2w-R9tz". */
function temp_password(): string
{
    $alphabet = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789';
    $out = '';
    for ($group = 0; $group < 3; $group++) {
        for ($i = 0; $i < 4; $i++) {
            $out .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        if ($group < 2) {
            $out .= '-';
        }
    }
    return $out;
}
