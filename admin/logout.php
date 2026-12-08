<?php
define('APP_DEPTH', 1);
require __DIR__ . '/../includes/bootstrap.php';

$admin = current_admin();
if ($admin && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && csrf_valid()) {
    log_activity($admin, 'signed_out');
    end_admin_session();
    redirect(url('admin/login.php?signed_out=1'));
}
// Anything else (old link, expired form): just go back.
redirect($admin ? url('admin/') : url(''));
