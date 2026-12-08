<?php
/**
 * Public: the giver's page asks here every few seconds how their prompt is going.
 */
define('APP_DEPTH', 2);
require __DIR__ . '/../../includes/bootstrap.php';
require __DIR__ . '/../../includes/mpesa.php';
api_bootstrap();

$token = preg_replace('/[^a-f0-9]/', '', (string) ($_GET['t'] ?? ''));
$txn = strlen($token) === 32 ? db_one('SELECT * FROM mpesa_transactions WHERE public_token = ?', [$token]) : null;
if (!$txn) {
    json_fail('We couldn’t find that payment request.', 404);
}

$age = time() - strtotime($txn['created_at']);

if ($txn['status'] === 'pending' && $txn['checkout_request_id']) {
    if ($txn['env'] === 'mock') {
        // Pretend the giver answered after a few seconds.
        if ($age >= 5) {
            $cancel = str_ends_with($txn['phone'], '000');
            $txn = $cancel
                ? mpesa_finalize($txn, 1032, 'Request cancelled by user')
                : mpesa_finalize($txn, 0, 'The service request is processed successfully.', 'MOCK' . strtoupper(substr(random_hex(4), 0, 6)));
        }
    } else {
        $lastQueried = $txn['last_queried_at'] ? time() - strtotime($txn['last_queried_at']) : PHP_INT_MAX;
        // Give the callback a head start, then ask Daraja directly every 5 seconds at most.
        if ($age >= 8 && $lastQueried >= 5) {
            db_exec('UPDATE mpesa_transactions SET last_queried_at = NOW() WHERE id = ?', [(int) $txn['id']]);
            $q = mpesa_stk_query($txn['checkout_request_id']);
            if ($q['state'] === 'done') {
                $txn = mpesa_finalize($txn, (int) $q['code'], (string) ($q['desc'] ?? ''));
            } elseif ($q['state'] === 'error') {
                error_log('[bmc] STK query: ' . ($q['desc'] ?? ''));
            }
        }
        if ($txn['status'] === 'pending' && $age > 150) {
            db_exec("UPDATE mpesa_transactions SET status = 'timeout' WHERE id = ? AND status = 'pending'", [(int) $txn['id']]);
            $txn = db_one('SELECT * FROM mpesa_transactions WHERE id = ?', [(int) $txn['id']]);
        }
    }
}

json_out(mpesa_public_status($txn));
