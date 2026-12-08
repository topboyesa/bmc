<?php
/**
 * Emergency password reset, for when the pastor (or the only super admin) is locked out.
 * Runs only from the command line, never from the browser:
 *
 *   C:\xampp\php\php.exe C:\xampp\htdocs\bmc\tools\reset-password.php pastor@example.com "new long password"
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
define('APP_DEPTH', 1);
require __DIR__ . '/../includes/bootstrap.php';

[$script, $email, $password] = array_pad($argv, 3, '');
$email = strtolower(trim($email));
if ($email === '' || $password === '') {
    fwrite(STDERR, "Usage: php tools/reset-password.php <email> \"<new password>\"\n");
    exit(1);
}
if ($problem = password_problem($password)) {
    fwrite(STDERR, $problem . "\n");
    exit(1);
}
$admin = db_one('SELECT id, name FROM admins WHERE email = ?', [$email]);
if (!$admin) {
    fwrite(STDERR, "No admin account uses $email.\n");
    exit(1);
}
db_exec('UPDATE admins SET password_hash = ?, must_change_password = 0, is_active = 1 WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), (int) $admin['id']]);
db_exec('DELETE FROM login_attempts WHERE email = ?', [$email]);
log_activity(null, 'password_reset_cli', $admin['name']);
echo "Password updated for {$admin['name']}. They can sign in now.\n";
