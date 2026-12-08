<?php
define('APP_DEPTH', 1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/render.php';

if (!app_installed()) {
    redirect(url('install/'));
}

/** Only follow ?next= links that point back into this site. */
function safe_next(string $next): string
{
    $base = base_path() . '/';
    if ($next !== '' && str_starts_with($next, $base) && !str_starts_with($next, '//') && !preg_match('/[\r\n]/', $next)) {
        return $next;
    }
    return url('');
}

if (current_admin()) {
    redirect(safe_next((string) ($_GET['next'] ?? '')));
}

session_start_safe(true);
$error = '';
$email = '';
$next = (string) ($_POST['next'] ?? $_GET['next'] ?? '');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $email = input_str('email', 190);
    if (!csrf_valid()) {
        $error = 'The sign-in form expired. Please try again.';
    } else {
        $result = attempt_login($email, (string) ($_POST['password'] ?? ''));
        if ($result['ok']) {
            $mustChange = (int) db_val('SELECT must_change_password FROM admins WHERE id = ?', [(int) ($_SESSION['admin_id'] ?? 0)]);
            if ($mustChange) {
                redirect(url('admin/#account'));
            }
            redirect(safe_next($next) . (str_contains(safe_next($next), '?') ? '&' : '?') . 'signed_in=1');
        }
        $error = $result['error'];
    }
}

$hero = null;
try {
    $hero = db_one("SELECT i.* FROM images i JOIN galleries g ON g.id = i.gallery_id WHERE g.slug = 'hero' ORDER BY i.sort_order, i.id LIMIT 1");
} catch (Throwable $ex) {
    $hero = null;
}
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex">
<title>Staff sign in · <?= e(SITE_NAME) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,500;9..144,600&family=Public+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(asset('admin/admin.css')) ?>">
</head>
<body class="login-page">
<?php if ($hero): ?>
<div class="login-photo" aria-hidden="true"><?= render_img($hero, SIZES_HERO, ['eager' => true, 'decorative' => true]) ?></div>
<?php endif; ?>
<main class="login-card">
    <a class="login-back" href="<?= e(url('')) ?>"><?= icon('arrow', 'icon flip') ?> Back to the website</a>
    <h1>Staff sign in</h1>
    <p class="login-lede">For the pastor and church admins who keep the website up to date.</p>
    <?php if ($error): ?><p class="form-error" role="alert"><?= e($error) ?></p><?php endif; ?>
    <?php if (isset($_GET['signed_out'])): ?><p class="form-ok" role="status">You’re signed out.</p><?php endif; ?>
    <?php if (isset($_GET['expired'])): ?><p class="form-error" role="status">Your session ended. Sign in again to continue.</p><?php endif; ?>
    <form method="post" class="login-form" novalidate>
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="next" value="<?= e($next) ?>">
        <label>Email<input type="email" name="email" value="<?= e($email) ?>" autocomplete="username" required autofocus></label>
        <label>Password<input type="password" name="password" autocomplete="current-password" required></label>
        <button type="submit" class="btn-gold btn-block">Sign in</button>
    </form>
    <p class="login-help">Forgot your password? Ask the pastor to reset it from the dashboard.</p>
</main>
</body>
</html>
