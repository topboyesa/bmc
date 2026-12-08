<?php
/**
 * One-time setup: creates the database tables, imports the photos already on the site,
 * and creates the pastor's super admin account. It locks itself once that account exists.
 */
define('APP_DEPTH', 1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/images.php';
require __DIR__ . '/../includes/content.php';
require __DIR__ . '/seed.php';

$checks = install_checks();
$blocking = array_filter($checks, fn ($c) => $c['level'] === 'fail');
$errors = [];
$done = null;

$alreadyInstalled = false;
try {
    $alreadyInstalled = app_installed();
} catch (Throwable $ex) {
    $alreadyInstalled = false;
}

if (!$alreadyInstalled && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && !$blocking) {
    $name = input_str('name', 100);
    $email = strtolower(input_str('email', 190));
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['password_confirm'] ?? '');
    $importPhotos = !empty($_POST['import_photos']);
    $samples = !empty($_POST['sample_projects']);

    if (!is_local_host() && !hash_equals((string) DB_PASS, (string) ($_POST['db_password'] ?? ''))) {
        $errors[] = 'The database password doesn’t match the one in includes/config.php.';
    }
    if ($name === '') {
        $errors[] = 'Enter the pastor’s name.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Enter a valid email address. It is used to sign in.';
    }
    if ($problem = password_problem($password, $confirm)) {
        $errors[] = $problem;
    }

    if (!$errors) {
        try {
            @set_time_limit(300);
            create_database_if_missing();
            run_schema(__DIR__ . '/schema.sql');
            if (app_installed()) {
                $alreadyInstalled = true;
            } else {
                $imported = seed_content($importPhotos);
                db_exec("INSERT INTO admins (name, email, password_hash, role) VALUES (?, ?, ?, 'super')",
                    [$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
                $adminId = (int) db()->lastInsertId();
                $sampleCount = $samples ? seed_samples($adminId) : 0;
                mpesa_secret_init();
                log_activity(['id' => $adminId, 'name' => $name], 'installed', "Imported $imported photos, $sampleCount sample projects");
                $done = ['photos' => $imported, 'samples' => $sampleCount, 'email' => $email];
            }
        } catch (Throwable $ex) {
            $errors[] = 'Setup stopped: ' . $ex->getMessage();
        }
    }
}

// ---------------------------------------------------------------------------

function install_checks(): array
{
    $c = [];
    $c[] = ['label' => 'PHP 8.0 or newer (you have ' . PHP_VERSION . ')', 'level' => version_compare(PHP_VERSION, '8.0.0', '>=') ? 'ok' : 'fail'];
    $c[] = ['label' => 'PDO MySQL extension', 'level' => extension_loaded('pdo_mysql') ? 'ok' : 'fail',
            'fix' => 'Enable extension=pdo_mysql in php.ini and restart Apache.'];
    $gd = extension_loaded('gd');
    $c[] = ['label' => 'GD image extension (resizes uploaded photos)', 'level' => $gd ? 'ok' : 'warn',
            'fix' => 'In C:\\xampp\\php\\php.ini remove the ; in front of extension=gd, then restart Apache. Without it photos are stored full size.'];
    $c[] = ['label' => 'WebP support (smaller photo files)', 'level' => function_exists('imagewebp') ? 'ok' : 'warn',
            'fix' => 'Photos will be saved as JPEG instead. That works, the files are just a little larger.'];
    $c[] = ['label' => 'EXIF extension (turns sideways phone photos upright)', 'level' => function_exists('exif_read_data') ? 'ok' : 'warn',
            'fix' => 'Enable extension=exif in php.ini. Photos uploaded through the website are already turned upright by the browser.'];
    $c[] = ['label' => 'cURL extension (talks to M-Pesa)', 'level' => function_exists('curl_init') ? 'ok' : 'warn',
            'fix' => 'Enable extension=curl in php.ini. Needed for sandbox and live M-Pesa, not for mock mode.'];
    $c[] = ['label' => 'Fileinfo extension (checks uploads are really photos)', 'level' => class_exists('finfo') ? 'ok' : 'warn',
            'fix' => 'Enable extension=fileinfo in php.ini.'];
    $writable = is_dir(uploads_dir()) ? is_writable(uploads_dir()) : is_writable(BMC_ROOT);
    $c[] = ['label' => 'The uploads folder can be written to', 'level' => $writable ? 'ok' : 'fail',
            'fix' => 'Give the web server permission to write to the uploads folder.'];
    return $c;
}

function create_database_if_missing(): void
{
    try {
        $pdo = new PDO(sprintf('mysql:host=%s;port=%d;charset=utf8mb4', DB_HOST, DB_PORT), DB_USER, DB_PASS,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '', DB_NAME) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    } catch (PDOException $ex) {
        // On shared hosting the database is created in cPanel and the user can't create one; that's fine.
        if (stripos($ex->getMessage(), 'access denied') === false) {
            throw new RuntimeException('Could not reach MySQL. Is it running in the XAMPP control panel? (' . $ex->getMessage() . ')');
        }
    }
}

function run_schema(string $file): void
{
    $sql = (string) file_get_contents($file);
    $sql = preg_replace('/^\s*--.*$/m', '', $sql);
    foreach (preg_split('/;\s*(\n|$)/', $sql) as $statement) {
        if (trim($statement) !== '') {
            db()->exec($statement);
        }
    }
}

function mpesa_secret_init(): void
{
    if (!kv_get('mpesa_callback_secret')) {
        kv_set('mpesa_callback_secret', random_hex(20));
    }
}

/** Creates the galleries and imports the existing photos. Returns how many photos were placed. */
function seed_content(bool $importPhotos): int
{
    $placed = 0;
    foreach (seed_galleries() as $g) {
        $existing = db_one('SELECT id FROM galleries WHERE slug = ?', [$g['slug']]);
        if ($existing) {
            $galleryId = (int) $existing['id'];
        } else {
            db_exec('INSERT INTO galleries (slug, kind, title, blurb, sort_order) VALUES (?, ?, ?, ?, ?)',
                [$g['slug'], $g['kind'], $g['title'], $g['blurb'], $g['sort']]);
            $galleryId = (int) db()->lastInsertId();
        }
        if (!$importPhotos || (int) db_val('SELECT COUNT(*) FROM images WHERE gallery_id = ?', [$galleryId]) > 0) {
            continue;
        }
        foreach ($g['photos'] as $order => [$file, $alt]) {
            $info = import_original($file);
            if (!$info) {
                continue;
            }
            insert_image_row($galleryId, $info, $alt, $order);
            $placed++;
        }
    }
    return $placed;
}

/** Resizes a photo from /images once, even when it appears in several galleries. */
function import_original(string $file): ?array
{
    static $done = [];
    if (array_key_exists($file, $done)) {
        return $done[$file];
    }
    $path = BMC_ROOT . '/images/' . $file;
    return $done[$file] = is_file($path) ? make_image_variants($path) : null;
}

function insert_image_row(int $galleryId, array $info, string $alt, int $order, ?int $adminId = null): void
{
    db_exec('INSERT INTO images (gallery_id, file_base, ext, widths, width, height, color, alt, sort_order, uploaded_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [$galleryId, $info['file_base'], $info['ext'], $info['widths'], $info['width'], $info['height'], $info['color'], $alt, $order, $adminId]);
}

function seed_samples(int $adminId): int
{
    $sources = ['mpesa', 'cash', 'bank'];
    $count = 0;
    foreach (seed_sample_projects() as $i => $sp) {
        db_exec("INSERT INTO galleries (slug, kind, title) VALUES (?, 'project', ?)", ['project-sample-' . ($i + 1) . '-' . random_hex(3), $sp['title']]);
        $galleryId = (int) db()->lastInsertId();
        $start = new DateTime('first day of this month');
        $start->modify('-' . $sp['months_ago_start'] . ' months');
        $target = null;
        if ($sp['target_months'] !== null) {
            $t = new DateTime('last day of this month');
            $t->modify('+' . $sp['target_months'] . ' months');
            $target = $t->format('Y-m-d');
        }
        db_exec('INSERT INTO projects (gallery_id, title, summary, goal_amount, status, color_slot, start_date, target_date, sort_order, is_sample, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)',
            [$galleryId, $sp['title'], $sp['summary'], $sp['goal'], $sp['status'], free_color_slot(), $start->format('Y-m-d'), $target, $i, $adminId]);
        $projectId = (int) db()->lastInsertId();

        $match = import_original($sp['photo']);
        if ($match) {
            insert_image_row($galleryId, $match, $sp['title'], 0, $adminId);
        }

        $today = (int) date('j');
        foreach ($sp['monthly'] as $m => $amount) {
            $month = clone $start;
            $month->modify("+$m months");
            $isCurrent = $month->format('Y-m') === date('Y-m');
            $parts = [0.5, 0.3, 0.2];
            $days = [6, 15, 24];
            foreach ($parts as $k => $share) {
                $day = $days[$k];
                if ($isCurrent && $day > $today) {
                    $day = max(1, $today - (2 - $k));
                }
                $date = $month->format('Y-m-') . str_pad((string) $day, 2, '0', STR_PAD_LEFT);
                db_exec('INSERT INTO contributions (project_id, amount, source, note, received_on, recorded_by) VALUES (?, ?, ?, ?, ?, ?)',
                    [$projectId, round($amount * $share), $sources[$k], 'Sample entry', $date, $adminId]);
            }
        }
        $count++;
    }
    return $count;
}

$suggestSamples = is_local_host();
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex">
<title>Set up the website · <?= e(SITE_NAME) ?></title>
<link rel="stylesheet" href="<?= e(asset('admin/admin.css')) ?>">
</head>
<body class="setup-page">
<main class="setup-card">
    <p class="setup-kicker"><?= e(SITE_NAME) ?></p>
<?php if ($done): ?>
    <h1>The website is ready</h1>
    <p class="setup-lede">Imported <?= (int) $done['photos'] ?> photos<?= $done['samples'] ? ' and added ' . (int) $done['samples'] . ' sample projects' : '' ?>.
        Sign in with <strong><?= e($done['email']) ?></strong> to start editing.</p>
    <div class="setup-actions">
        <a class="btn-gold" href="<?= e(url('admin/login.php')) ?>">Sign in</a>
        <a class="btn-ghost" href="<?= e(url('')) ?>">Open the website</a>
    </div>
    <p class="setup-note">For safety, delete the <code>install</code> folder before putting the site online. It also refuses to run again now that an admin exists.</p>
<?php elseif ($alreadyInstalled): ?>
    <h1>Already set up</h1>
    <p class="setup-lede">This website already has a super admin account, so setup won’t run again.</p>
    <div class="setup-actions">
        <a class="btn-gold" href="<?= e(url('admin/login.php')) ?>">Sign in</a>
        <a class="btn-ghost" href="<?= e(url('')) ?>">Open the website</a>
    </div>
    <p class="setup-note">Forgot the password? See “Resetting a password” in README.md.</p>
<?php else: ?>
    <h1>Set up the website</h1>
    <p class="setup-lede">This creates the database tables, brings in the photos already on the site, and makes the pastor’s admin account.</p>

    <ul class="check-list">
        <?php foreach ($checks as $c): ?>
        <li class="check-<?= e($c['level']) ?>">
            <span class="check-mark" aria-hidden="true"><?= $c['level'] === 'ok' ? '✓' : ($c['level'] === 'warn' ? '!' : '✕') ?></span>
            <span><?= e($c['label']) ?><?php if ($c['level'] !== 'ok' && !empty($c['fix'])): ?><small><?= e($c['fix']) ?></small><?php endif; ?></span>
        </li>
        <?php endforeach; ?>
    </ul>

    <?php if ($errors): ?>
    <div class="form-error" role="alert"><?php foreach ($errors as $err): ?><p><?= e($err) ?></p><?php endforeach; ?></div>
    <?php endif; ?>

    <?php if ($blocking): ?>
    <p class="form-error">Fix the items marked ✕ above, restart Apache, then reload this page.</p>
    <?php else: ?>
    <form method="post" class="setup-form" autocomplete="off">
        <h2>Pastor’s admin account</h2>
        <label>Full name<input name="name" required maxlength="100" value="<?= e($_POST['name'] ?? '') ?>" placeholder="e.g. Pastor James Omemo"></label>
        <label>Email (used to sign in)<input name="email" type="email" required maxlength="190" value="<?= e($_POST['email'] ?? '') ?>"></label>
        <label>Password<input name="password" type="password" required minlength="10" autocomplete="new-password"><small>At least 10 characters. A short sentence is easy to remember and hard to guess.</small></label>
        <label>Type the password again<input name="password_confirm" type="password" required minlength="10" autocomplete="new-password"></label>
        <?php if (!is_local_host()): ?>
        <label>Database password from includes/config.php<input name="db_password" type="password" required><small>Proves you control this server.</small></label>
        <?php endif; ?>
        <label class="check-row"><input type="checkbox" name="import_photos" value="1" checked> Import the photos already on the site (recommended)</label>
        <label class="check-row"><input type="checkbox" name="sample_projects" value="1" <?= $suggestSamples ? 'checked' : '' ?>> Add 4 sample projects so the charts have something to show (remove them later in one click)</label>
        <button class="btn-gold" type="submit">Set up the website</button>
        <p class="setup-note">Importing photos takes up to a minute while each one is resized.</p>
    </form>
    <?php endif; ?>
<?php endif; ?>
</main>
</body>
</html>
