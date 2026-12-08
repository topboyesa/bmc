<?php
/**
 * Admin dashboard: giving records, project ledgers, the admin team, activity and account.
 * Photos, ministries and projects are edited directly on the website itself.
 */
define('APP_DEPTH', 1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/render.php';
require __DIR__ . '/../includes/mpesa.php';

$admin = require_admin_page();
$csrf = csrf_token();
$canFinance = admin_can($admin, 'finance');
$canUsers = admin_can($admin, 'users');
$canProjects = admin_can($admin, 'projects');
$canMedia = admin_can($admin, 'media');

$bundle = load_projects_bundle(true);
$photoCount = (int) db_val("SELECT COUNT(*) FROM images i JOIN galleries g ON g.id = i.gallery_id WHERE g.kind <> 'project'");

$mpesa = null;
if ($canFinance) {
    $statusFilter = (string) ($_GET['status'] ?? '');
    $allowed = ['success', 'pending', 'failed', 'cancelled', 'timeout'];
    $where = in_array($statusFilter, $allowed, true) ? 'WHERE t.status = ?' : '';
    $params = $where ? [$statusFilter] : [];
    $mpesa = [
        'filter' => $where ? $statusFilter : '',
        'rows' => db_all("SELECT t.*, p.title AS project_title FROM mpesa_transactions t LEFT JOIN projects p ON p.id = t.project_id $where ORDER BY t.id DESC LIMIT 60", $params),
        'month_total' => (float) db_val("SELECT COALESCE(SUM(amount), 0) FROM mpesa_transactions WHERE status = 'success' AND created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')"),
        'month_count' => (int) db_val("SELECT COUNT(*) FROM mpesa_transactions WHERE status = 'success' AND created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')"),
        'by_purpose' => db_all("SELECT purpose, COUNT(*) AS n, SUM(amount) AS total FROM mpesa_transactions WHERE status = 'success' AND created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01') GROUP BY purpose"),
        'test_count' => (int) db_val("SELECT COUNT(*) FROM mpesa_transactions WHERE env <> 'production'"),
    ];
}

$team = $canUsers ? db_all('SELECT id, name, email, role, is_active, must_change_password, last_login_at, created_at FROM admins ORDER BY is_active DESC, FIELD(role, \'super\', \'finance\', \'editor\'), name') : [];
$activeCount = $canUsers ? count(array_filter($team, fn ($t) => (int) $t['is_active'] === 1)) : 0;
$activity = $canUsers ? db_all('SELECT * FROM activity_log ORDER BY id DESC LIMIT 60') : [];

$statusLabels = ['success' => 'Received', 'pending' => 'Waiting', 'failed' => 'Failed', 'cancelled' => 'Cancelled', 'timeout' => 'No answer'];
$purposeLabels = ['tithe' => 'Tithe', 'offering' => 'Offering', 'thanksgiving' => 'Thanksgiving', 'project' => 'Project'];
$actionLabels = [
    'installed' => 'Set up the website', 'signed_in' => 'Signed in', 'signed_out' => 'Signed out',
    'photo_added' => 'Added a photo to', 'photo_deleted' => 'Removed a photo from', 'photos_reordered' => 'Reordered photos in',
    'ministry_added' => 'Added the ministry', 'ministry_updated' => 'Edited the ministry', 'ministry_deleted' => 'Deleted the ministry',
    'project_added' => 'Added the project', 'project_updated' => 'Edited the project', 'project_deleted' => 'Deleted the project',
    'samples_removed' => 'Removed', 'giving_recorded' => 'Recorded', 'giving_deleted' => 'Deleted an entry of',
    'test_payments_cleared' => 'Cleared', 'mpesa_exported' => 'Downloaded the M-Pesa records',
    'admin_added' => 'Added the admin', 'admin_updated' => 'Changed the account of', 'admin_password_reset' => 'Reset the password of',
    'admin_removed' => 'Removed the admin', 'password_changed' => 'Changed their password', 'password_reset_cli' => 'Password reset from the server for',
];
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex">
<meta name="csrf-token" content="<?= e($csrf) ?>">
<title>Dashboard · <?= e(SITE_NAME) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,500;9..144,600&family=Public+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(asset('admin/admin.css')) ?>">
</head>
<body class="dash-page">
<header class="dash-top">
    <div class="dash-top-inner">
        <a class="dash-brand" href="<?= e(url('admin/')) ?>"><?= e(SITE_NAME) ?> <span>Admin</span></a>
        <nav class="dash-nav" aria-label="Dashboard sections">
            <a href="#overview">Overview</a>
            <?php if ($canFinance): ?><a href="#giving">M-Pesa giving</a><a href="#ledger">Project giving</a><?php endif; ?>
            <?php if ($canUsers): ?><a href="#team">Team</a><a href="#activity">Activity</a><?php endif; ?>
            <a href="#account">My account</a>
        </nav>
        <div class="dash-top-actions">
            <a class="btn-gold btn-sm" href="<?= e(url('')) ?>"><?= icon('edit') ?> Edit the website</a>
            <form method="post" action="<?= e(url('admin/logout.php')) ?>"><input type="hidden" name="_csrf" value="<?= e($csrf) ?>"><button class="btn-ghost-light btn-sm" type="submit">Sign out</button></form>
        </div>
    </div>
</header>

<main class="dash-main" data-api-base="<?= e(url('api/')) ?>">
    <?php if ($admin['must_change_password']): ?>
    <div class="dash-banner dash-banner-warn" role="alert">
        <strong>Choose your own password to continue.</strong> You signed in with a temporary password. Set a new one under <a href="#account">My account</a> below.
    </div>
    <?php endif; ?>

    <section id="overview" class="dash-section">
        <div class="dash-hello">
            <?php
            $parts = preg_split('/\s+/', trim($admin['name']));
            $titles = ['pastor', 'rev', 'rev.', 'reverend', 'bishop', 'dr', 'dr.', 'deacon', 'elder', 'brother', 'sister', 'mr', 'mr.', 'mrs', 'mrs.', 'ms', 'ms.', 'mama', 'mzee'];
            $greetName = (count($parts) > 1 && in_array(strtolower($parts[0]), $titles, true)) ? $parts[0] . ' ' . $parts[1] : $parts[0];
            ?>
            <h1>Hello, <?= e($greetName) ?></h1>
            <p><?= e(ROLE_LABELS[$admin['role']]) ?> · <?= e(ROLE_HINTS[$admin['role']]) ?></p>
        </div>
        <?php if ($bundle['has_samples'] && $canUsers): ?>
        <div class="dash-banner">
            <span><strong>Sample projects are showing on the website.</strong> They were added during setup so you could see the charts. Remove them before you add real projects.</span>
            <button type="button" class="btn-ink btn-sm" data-dash-action="remove-samples">Remove sample projects</button>
        </div>
        <?php endif; ?>
        <dl class="dash-stats">
            <div><dt>Photos on the website</dt><dd><?= number_format($photoCount) ?></dd></div>
            <div><dt>Projects underway</dt><dd><?= (int) $bundle['ongoing'] ?></dd></div>
            <div><dt>Raised for projects</dt><dd><?= e(kes_compact($bundle['total_raised'])) ?></dd></div>
            <?php if ($canFinance): ?>
            <div><dt>M-Pesa gifts this month</dt><dd><?= e(kes_compact($mpesa['month_total'])) ?> <small><?= (int) $mpesa['month_count'] ?> <?= (int) $mpesa['month_count'] === 1 ? 'gift' : 'gifts' ?></small></dd></div>
            <?php endif; ?>
        </dl>
        <div class="dash-howto">
            <h2>Editing the website</h2>
            <ul>
                <?php if ($canMedia): ?><li><?= icon('photos') ?><span>Open the website while signed in. Every photo area shows <b>Add photos</b> and <b>Manage</b> buttons. You can also drag photos straight onto a slideshow.</span></li><?php endif; ?>
                <?php if ($canProjects): ?><li><?= icon('building') ?><span>Under Giving → Church projects, use <b>Add project</b>, and the buttons on each project card to edit it or add photos.</span></li><?php endif; ?>
                <?php if ($canFinance): ?><li><?= icon('coins') ?><span>M-Pesa gifts to a project are added to its total automatically. Record cash and bank deposits below, under Project giving.</span></li><?php endif; ?>
                <li><?= icon('eye') ?><span>Use <b>Preview as visitor</b> in the bar at the bottom of the website to hide the edit buttons and see what everyone else sees.</span></li>
            </ul>
        </div>
    </section>

    <?php if ($canFinance): ?>
    <section id="giving" class="dash-section">
        <div class="dash-section-head">
            <div>
                <h2>M-Pesa giving</h2>
                <p>Payments made with the “Give with M-Pesa” button. Mode: <b><?= e(ucfirst(mpesa_env())) ?></b><?= mpesa_env() === 'mock' ? ' — test payments only, no real money moves.' : '' ?></p>
            </div>
            <div class="dash-head-actions">
                <form method="get" class="inline-filter">
                    <label class="sr-only" for="statusFilter">Show</label>
                    <select id="statusFilter" name="status" onchange="this.form.submit()">
                        <option value="">All payments</option>
                        <?php foreach ($statusLabels as $k => $label): ?>
                        <option value="<?= e($k) ?>" <?= $mpesa['filter'] === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <noscript><button type="submit">Show</button></noscript>
                </form>
                <a class="btn-ghost btn-sm" href="<?= e(url('admin/export.php')) ?>">Download CSV</a>
            </div>
        </div>
        <?php if ($mpesa['test_count'] > 0 && $canUsers): ?>
        <div class="dash-banner">
            <span><strong><?= (int) $mpesa['test_count'] ?> test <?= $mpesa['test_count'] === 1 ? 'payment' : 'payments' ?></strong> from mock or sandbox mode <?= $mpesa['test_count'] === 1 ? 'is' : 'are' ?> listed below. Clear them before going live; any project totals they added are removed too.</span>
            <button type="button" class="btn-ink btn-sm" data-dash-action="clear-tests">Clear test payments</button>
        </div>
        <?php endif; ?>
        <?php if ($mpesa['by_purpose']): ?>
        <ul class="purpose-pills">
            <?php foreach ($mpesa['by_purpose'] as $bp): ?>
            <li><span><?= e($purposeLabels[$bp['purpose']] ?? $bp['purpose']) ?></span> <b><?= e(kes($bp['total'])) ?></b> <small>· <?= (int) $bp['n'] ?> this month</small></li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
        <div class="table-wrap">
            <table class="dash-table">
                <thead><tr><th>Date</th><th>Phone</th><th>For</th><th class="num">Amount</th><th>Status</th><th>Receipt</th></tr></thead>
                <tbody>
                <?php if (!$mpesa['rows']): ?>
                    <tr><td colspan="6" class="empty">No payments yet. They appear here as soon as someone gives with the M-Pesa button.</td></tr>
                <?php endif; ?>
                <?php foreach ($mpesa['rows'] as $t): ?>
                    <tr>
                        <td><?= e(date('j M Y, H:i', strtotime($t['created_at']))) ?></td>
                        <td><?= e('0' . substr($t['phone'], 3)) ?></td>
                        <td><?= e($t['purpose'] === 'project' ? ($t['project_title'] ?? 'Project (deleted)') : ($purposeLabels[$t['purpose']] ?? $t['purpose'])) ?></td>
                        <td class="num"><?= e(kes($t['amount'])) ?></td>
                        <td><span class="status-tag status-<?= e($t['status']) ?>"><?= e($statusLabels[$t['status']] ?? $t['status']) ?></span><?= $t['env'] !== 'production' ? ' <small class="muted">' . e($t['env']) . '</small>' : '' ?></td>
                        <td><?= e($t['mpesa_receipt'] ?: '—') ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section id="ledger" class="dash-section">
        <div class="dash-section-head">
            <div>
                <h2>Project giving</h2>
                <p>Record cash and bank deposits here. They update the totals and charts on the website straight away.</p>
            </div>
        </div>
        <div class="table-wrap">
            <table class="dash-table">
                <thead><tr><th>Project</th><th>Status</th><th class="num">Raised</th><th class="num">Goal</th><th class="num">Funded</th><th><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                <?php if (!$bundle['projects']): ?>
                    <tr><td colspan="6" class="empty">No projects yet. Add one from the Church projects section of the website.</td></tr>
                <?php endif; ?>
                <?php foreach ($bundle['projects'] as $p): ?>
                    <tr>
                        <td><span class="swatch" style="background:<?= e($p['color']) ?>"></span><?= e($p['title']) ?><?= (int) $p['is_sample'] ? ' <small class="muted">sample</small>' : '' ?></td>
                        <td><?= e(PROJECT_STATUS_LABELS[$p['status']]) ?></td>
                        <td class="num"><?= e(kes($p['raised'])) ?></td>
                        <td class="num"><?= e(kes($p['goal_amount'])) ?></td>
                        <td class="num"><?= (int) $p['pct'] ?>%</td>
                        <td class="row-actions">
                            <button type="button" class="btn-ghost btn-sm" data-dash-action="record" data-project-id="<?= (int) $p['id'] ?>" data-project-title="<?= e($p['title']) ?>">Record giving</button>
                            <button type="button" class="btn-link" data-dash-action="entries" data-project-id="<?= (int) $p['id'] ?>" data-project-title="<?= e($p['title']) ?>">Entries</button>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
    <?php endif; ?>

    <?php if ($canUsers): ?>
    <section id="team" class="dash-section">
        <div class="dash-section-head">
            <div>
                <h2>Admin team</h2>
                <p><?= (int) $activeCount ?> of <?= (int) MAX_ADMINS ?> active accounts in use. Give each person their own account, so you can see who changed what and switch one off without affecting anyone else.</p>
            </div>
            <button type="button" class="btn-gold btn-sm" data-dash-action="add-admin" <?= $activeCount >= MAX_ADMINS ? 'disabled' : '' ?>><?= icon('plus') ?> Add admin</button>
        </div>
        <ul class="role-key">
            <?php foreach (ROLE_LABELS as $key => $label): ?>
            <li><b><?= e($label) ?></b> <?= e(ROLE_HINTS[$key]) ?></li>
            <?php endforeach; ?>
        </ul>
        <div class="table-wrap">
            <table class="dash-table">
                <thead><tr><th>Name</th><th>Role</th><th>Status</th><th>Last sign-in</th><th><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                <?php foreach ($team as $t): $isMe = (int) $t['id'] === $admin['id']; ?>
                    <tr class="<?= (int) $t['is_active'] ? '' : 'is-off' ?>">
                        <td><b><?= e($t['name']) ?></b><?= $isMe ? ' <small class="muted">(you)</small>' : '' ?><br><small class="muted"><?= e($t['email']) ?></small></td>
                        <td>
                            <?php if ($isMe): ?><?= e(ROLE_LABELS[$t['role']]) ?>
                            <?php else: ?>
                            <label class="sr-only" for="role<?= (int) $t['id'] ?>">Role for <?= e($t['name']) ?></label>
                            <select id="role<?= (int) $t['id'] ?>" data-dash-action="role" data-admin-id="<?= (int) $t['id'] ?>" data-active="<?= (int) $t['is_active'] ?>">
                                <?php foreach (ROLE_LABELS as $key => $label): ?><option value="<?= e($key) ?>" <?= $t['role'] === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
                            </select>
                            <?php endif; ?>
                        </td>
                        <td><?= (int) $t['is_active'] ? ((int) $t['must_change_password'] ? 'Waiting for first sign-in' : 'Active') : 'Switched off' ?></td>
                        <td><?= $t['last_login_at'] ? e(date('j M Y, H:i', strtotime($t['last_login_at']))) : '<span class="muted">Never</span>' ?></td>
                        <td class="row-actions">
                            <?php if (!$isMe): ?>
                            <button type="button" class="btn-link" data-dash-action="toggle-admin" data-admin-id="<?= (int) $t['id'] ?>" data-role="<?= e($t['role']) ?>" data-active="<?= (int) $t['is_active'] ?>"><?= (int) $t['is_active'] ? 'Switch off' : 'Switch on' ?></button>
                            <button type="button" class="btn-link" data-dash-action="reset-admin" data-admin-id="<?= (int) $t['id'] ?>" data-name="<?= e($t['name']) ?>">Reset password</button>
                            <button type="button" class="btn-link danger" data-dash-action="delete-admin" data-admin-id="<?= (int) $t['id'] ?>" data-name="<?= e($t['name']) ?>">Remove</button>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section id="activity" class="dash-section">
        <div class="dash-section-head"><div><h2>Recent activity</h2><p>The last 60 changes made by admins.</p></div></div>
        <ol class="activity-list">
            <?php foreach ($activity as $a): ?>
            <li>
                <time datetime="<?= e($a['created_at']) ?>"><?= e(date('j M, H:i', strtotime($a['created_at']))) ?></time>
                <span><b><?= e($a['actor_name'] ?? 'Someone') ?></b> <?= e(strtolower($actionLabels[$a['action']] ?? str_replace('_', ' ', $a['action']))) ?> <?= e((string) $a['details']) ?></span>
            </li>
            <?php endforeach; ?>
        </ol>
    </section>
    <?php endif; ?>

    <section id="account" class="dash-section">
        <div class="dash-section-head"><div><h2>My account</h2><p>Signed in as <?= e($admin['email']) ?>.</p></div></div>
        <div class="account-grid">
            <form class="dash-form" data-api-form="account.php?action=profile" data-success="Name saved." data-reload="1">
                <h3>Your name</h3>
                <label>Name shown in the activity log<input name="name" value="<?= e($admin['name']) ?>" maxlength="100" required></label>
                <button class="btn-ink btn-sm" type="submit">Save name</button>
            </form>
            <form class="dash-form" data-api-form="account.php?action=password" data-success="Password changed." data-reload="1" autocomplete="off">
                <h3>Change password</h3>
                <label>Current password<input type="password" name="current" autocomplete="current-password" required></label>
                <label>New password<input type="password" name="new" minlength="10" autocomplete="new-password" required><small>At least 10 characters. A short sentence works well.</small></label>
                <label>Type the new password again<input type="password" name="confirm" minlength="10" autocomplete="new-password" required></label>
                <button class="btn-ink btn-sm" type="submit">Change password</button>
            </form>
        </div>
    </section>
</main>

<script>window.BMC_ADMIN = <?= json_encode([
    'api' => url('api/'),
    'csrf' => $csrf,
    'roles' => ROLE_LABELS,
    'roleHints' => ROLE_HINTS,
    'perms' => $admin['perms'],
    'page' => 'dashboard',
], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
<script src="<?= e(asset('admin/admin.js')) ?>" defer></script>
</body>
</html>
