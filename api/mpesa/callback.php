<?php
/**
 * Safaricom posts the result of each payment prompt here.
 * The URL carries a secret key (see mpesa_callback_url) so forged results are rejected,
 * and a result is only accepted for a prompt this site actually sent, for the same amount.
 */
define('APP_DEPTH', 2);
require __DIR__ . '/../../includes/bootstrap.php';
require __DIR__ . '/../../includes/mpesa.php';
api_bootstrap();

$accepted = ['ResultCode' => 0, 'ResultDesc' => 'Accepted'];

if (!hash_equals(mpesa_callback_secret(), (string) ($_GET['key'] ?? ''))) {
    json_out(['ResultCode' => 1, 'ResultDesc' => 'Rejected'], 403);
}

$raw = (string) file_get_contents('php://input');
$body = json_decode($raw, true);
$cb = $body['Body']['stkCallback'] ?? null;
if (!is_array($cb) || empty($cb['CheckoutRequestID'])) {
    json_out($accepted);
}

$txn = db_one('SELECT * FROM mpesa_transactions WHERE checkout_request_id = ?', [(string) $cb['CheckoutRequestID']]);
if (!$txn) {
    error_log('[bmc] M-Pesa callback for unknown CheckoutRequestID ' . $cb['CheckoutRequestID']);
    json_out($accepted);
}

$code = (int) ($cb['ResultCode'] ?? -1);
$desc = (string) ($cb['ResultDesc'] ?? '');
$meta = [];
foreach (($cb['CallbackMetadata']['Item'] ?? []) as $item) {
    if (isset($item['Name'])) {
        $meta[$item['Name']] = $item['Value'] ?? null;
    }
}

if ($code === 0) {
    $paid = (float) ($meta['Amount'] ?? 0);
    if (abs($paid - (float) $txn['amount']) > 0.01) {
        error_log('[bmc] M-Pesa callback amount mismatch for txn ' . $txn['id'] . ": expected {$txn['amount']}, got $paid");
        db_exec('UPDATE mpesa_transactions SET callback_payload = ? WHERE id = ?', [$raw, (int) $txn['id']]);
        json_out($accepted);
    }
    $receipt = isset($meta['MpesaReceiptNumber']) ? substr(preg_replace('/[^A-Z0-9]/i', '', (string) $meta['MpesaReceiptNumber']), 0, 20) : null;
    mpesa_finalize($txn, 0, $desc, $receipt, $raw);
} else {
    mpesa_finalize($txn, $code, $desc, null, $raw);
}

json_out($accepted);
