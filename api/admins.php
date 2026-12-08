<?php
/**
 * The admin team (super admin only): add, change role, switch off/on, reset password, remove.
 */
define('APP_DEPTH', 1);
require __DIR__ . '/../includes/bootstrap.php';
api_bootstrap();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    json_fail('Unknown request.', 405);
}
$admin = require_admin_api('users');
$action = (string) ($_GET['action'] ?? '');

function target_or_fail(int $id): array
{
    $t = db_one('SELECT id, name, email, role, is_active FROM admins WHERE id = ?', [$id]);
    if (!$t) {
        json_fail('That account no longer exists. Refresh the page.', 404);
    }
    return $t;
}

function active_count(): int
{
    return (int) db_val('SELECT COUNT(*) FROM admins WHERE is_active = 1');
}

function other_active_supers(int $exceptId): int
{
    return (int) db_val("SELECT COUNT(*) FROM admins WHERE role = 'super' AND is_active = 1 AND id <> ?", [$exceptId]);
}

switch ($action) {
    case 'create':
        $name = input_str('name', 100);
        $email = strtolower(input_str('email', 190));
        $role = input_str('role', 10);
        if ($name === '') {
            json_fail('Enter their name.', 422);
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            json_fail('Enter a valid email address. They will use it to sign in.', 422);
        }
        if (!array_key_exists($role, ROLE_PERMS)) {
            json_fail('Choose a role.', 422);
        }
        if (active_count() >= MAX_ADMINS) {
            json_fail('You already have ' . MAX_ADMINS . ' active accounts. Switch one off before adding another.', 422);
        }
        if (db_val('SELECT COUNT(*) FROM admins WHERE email = ?', [$email]) > 0) {
            json_fail('An account with that email already exists.', 422);
        }
        $temp = temp_password();
        db_exec('INSERT INTO admins (name, email, password_hash, role, must_change_password) VALUES (?, ?, ?, ?, 1)',
            [$name, $email, password_hash($temp, PASSWORD_DEFAULT), $role]);
        log_activity($admin, 'admin_added', "$name ($email) as " . ROLE_LABELS[$role]);
        json_out(['ok' => true, 'temp_password' => $temp, 'name' => $name, 'email' => $email]);

    case 'update':
        $t = target_or_fail(input_int('id'));
        $role = input_str('role', 10);
        $active = input_int('is_active') === 1 ? 1 : 0;
        if (!array_key_exists($role, ROLE_PERMS)) {
            json_fail('Choose a role.', 422);
        }
        if ((int) $t['id'] === $admin['id'] && ($role !== 'super' || !$active)) {
            json_fail('You can’t remove your own super admin access. Ask another super admin to do it.', 422);
        }
        if ($t['role'] === 'super' && ($role !== 'super' || !$active) && other_active_supers((int) $t['id']) === 0) {
            json_fail('The site needs at least one active super admin.', 422);
        }
        if ($active && !(int) $t['is_active'] && active_count() >= MAX_ADMINS) {
            json_fail('You already have ' . MAX_ADMINS . ' active accounts. Switch one off first.', 422);
        }
        db_exec('UPDATE admins SET role = ?, is_active = ? WHERE id = ?', [$role, $active, (int) $t['id']]);
        log_activity($admin, 'admin_updated', $t['name'] . ': ' . ROLE_LABELS[$role] . ($active ? '' : ', switched off'));
        json_out(['ok' => true]);

    case 'reset_password':
        $t = target_or_fail(input_int('id'));
        if ((int) $t['id'] === $admin['id']) {
            json_fail('Change your own password under “My account”.', 422);
        }
        $temp = temp_password();
        db_exec('UPDATE admins SET password_hash = ?, must_change_password = 1 WHERE id = ?', [password_hash($temp, PASSWORD_DEFAULT), (int) $t['id']]);
        db_exec('DELETE FROM login_attempts WHERE email = ?', [$t['email']]);
        log_activity($admin, 'admin_password_reset', $t['name']);
        json_out(['ok' => true, 'temp_password' => $temp, 'name' => $t['name'], 'email' => $t['email']]);

    case 'delete':
        $t = target_or_fail(input_int('id'));
        if ((int) $t['id'] === $admin['id']) {
            json_fail('You can’t remove your own account.', 422);
        }
        if ($t['role'] === 'super' && other_active_supers((int) $t['id']) === 0) {
            json_fail('The site needs at least one active super admin.', 422);
        }
        db_exec('DELETE FROM admins WHERE id = ?', [(int) $t['id']]);
        log_activity($admin, 'admin_removed', $t['name'] . ' (' . $t['email'] . ')');
        json_out(['ok' => true]);

    default:
        json_fail('Unknown request.', 400);
}
