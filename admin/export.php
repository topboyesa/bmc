<?php
/** CSV download of M-Pesa payments, for the treasurer's records (opens in Excel). */
define('APP_DEPTH', 1);
require __DIR__ . '/../includes/bootstrap.php';

$admin = require_admin_page('finance');
log_activity($admin, 'mpesa_exported');

$rows = db_all('SELECT t.created_at, t.phone, t.amount, t.purpose, p.title AS project, t.status, t.mpesa_receipt, t.account_ref, t.env, t.result_desc
                FROM mpesa_transactions t LEFT JOIN projects p ON p.id = t.project_id ORDER BY t.id DESC');

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="mpesa-giving-' . date('Y-m-d') . '.csv"');
header('Cache-Control: no-store');
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // so Excel reads the file as UTF-8
fputcsv($out, ['Date', 'Phone', 'Amount (KES)', 'Purpose', 'Project', 'Status', 'M-Pesa receipt', 'Account ref', 'Mode', 'Note']);
foreach ($rows as $r) {
    $cells = [$r['created_at'], '0' . substr($r['phone'], 3), $r['amount'], $r['purpose'], $r['project'] ?? '', $r['status'], $r['mpesa_receipt'] ?? '', $r['account_ref'], $r['env'], $r['result_desc'] ?? ''];
    // Stop spreadsheet apps from treating any cell as a formula.
    $cells = array_map(fn ($c) => preg_match('/^[=+\-@]/', (string) $c) ? "'" . $c : $c, $cells);
    fputcsv($out, $cells);
}
fclose($out);
