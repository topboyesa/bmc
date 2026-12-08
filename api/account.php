<?php
/**
 * The signed-in admin's own account: name and password.
 */
define('APP_DEPTH', 1);
require __DIR__ . '/../includes/bootstrap.php';
api_bootstrap();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    json_fail('Unknown request.', 405);
}
$action = (string) ($_GET['action'] ?? '');

switch ($action) {
    case 'password':
        $admin = require_admin_api(null, true);
        $current = (string) (request_data()['current'] ?? '');
        $new = (string) (request_data()['new'] ?? '');
        $confirm = (string) (request_data()['confirm'] ?? '');
        $row = db_one('SELECT password_hash FROM admins WHERE id = ?', [$admin['id']]);
        if (!$row || !password_verify($current, $row['password_hash'])) {
            json_fail('Your current password is not right.', 422);
        }
        if ($problem = password_problem($new, $confirm)) {
            json_fail($problem, 422);
        }
        if (password_verify($new, $row['password_hash'])) {
            json_fail('Choose a password different from the current one.', 422);
        }
        db_exec('UPDATE admins SET password_hash = ?, must_change_password = 0 WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $admin['id']]);
        log_activity($admin, 'password_changed');
        json_out(['ok' => true]);

    case 'profile':
        $admin = require_admin_api(null, true);
        $name = input_str('name', 100);
        if ($name === '') {
            json_fail('Enter your name.', 422);
        }
        db_exec('UPDATE admins SET name = ? WHERE id = ?', [$name, $admin['id']]);
        json_out(['ok' => true]);

    default:
        json_fail('Unknown request.', 400);
}
