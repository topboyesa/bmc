<?php
/**
 * Public: sends an M-Pesa payment prompt (STK push) to the giver's phone.
 */
define('APP_DEPTH', 2);
require __DIR__ . '/../../includes/bootstrap.php';
require __DIR__ . '/../../includes/mpesa.php';
api_bootstrap();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    json_fail('Unknown request.', 405);
}

// Only accept requests made from this website's own pages.
$origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
if ($origin !== '' && strcasecmp((string) parse_url($origin, PHP_URL_HOST), explode(':', (string) ($_SERVER['HTTP_HOST'] ?? ''))[0]) !== 0) {
    json_fail('Please give from the church website.', 403);
}

$data = request_data();
if (input_str('website', 50, $data) !== '') { // hidden field that only bots fill in
    json_out(['ok' => true, 'token' => random_hex(16), 'message' => 'Check your phone.']);
}

$phone = normalize_ke_phone(input_str('phone', 20, $data));
if (!$phone) {
    json_fail('Enter a Safaricom number like 0712 345 678.', 422, ['field' => 'phone']);
}
$amountRaw = input_money('amount', $data);
$amount = $amountRaw !== null ? (int) floor($amountRaw) : 0;
if ($amount < MPESA_MIN_AMOUNT) {
    json_fail('Enter an amount of at least KES ' . MPESA_MIN_AMOUNT . '.', 422, ['field' => 'amount']);
}
if ($amount > MPESA_MAX_AMOUNT) {
    json_fail('M-Pesa allows up to ' . kes(MPESA_MAX_AMOUNT) . ' per payment. Split larger gifts or use the bank.', 422, ['field' => 'amount']);
}

$purposes = ['tithe' => ['TITHE', 'Tithe'], 'offering' => ['OFFERING', 'Offering'], 'thanksgiving' => ['THANKS', 'Thanksgiving'], 'project' => ['', 'Project gift']];
$purpose = input_str('purpose', 20, $data);
if (!isset($purposes[$purpose])) {
    $purpose = 'offering';
}
$projectId = null;
if ($purpose === 'project') {
    $project = db_one("SELECT id, title FROM projects WHERE id = ? AND status IN ('ongoing', 'planned')", [input_int('project_id', $data)]);
    if (!$project) {
        json_fail('Choose which project to give to.', 422, ['field' => 'purpose']);
    }
    $projectId = (int) $project['id'];
}
$prefix = substr(preg_replace('/[^A-Z0-9]/', '', strtoupper(MPESA_ACCOUNT_PREFIX)), 0, 4);
$accountRef = $purpose === 'project' ? $prefix . '-P' . $projectId : $prefix . '-' . $purposes[$purpose][0];
$accountRef = substr($accountRef, 0, 12);

// Limit how often prompts can be sent, so nobody can flood a phone with requests.
$ip = client_ip();
$recentIp = (int) db_val('SELECT COUNT(*) FROM mpesa_transactions WHERE ip = ? AND created_at > (NOW() - INTERVAL 10 MINUTE)', [$ip]);
$recentPhone = (int) db_val('SELECT COUNT(*) FROM mpesa_transactions WHERE phone = ? AND created_at > (NOW() - INTERVAL 10 MINUTE)', [$phone]);
if ($recentIp >= 6 || $recentPhone >= 3) {
    json_fail('Several prompts were sent recently. Wait a few minutes before trying again.', 429);
}

$token = random_hex(16);
db_exec('INSERT INTO mpesa_transactions (public_token, phone, amount, purpose, project_id, account_ref, env, status, ip)
         VALUES (?, ?, ?, ?, ?, ?, ?, \'pending\', ?)',
    [$token, $phone, $amount, $purpose, $projectId, $accountRef, mpesa_env(), $ip]);
$txnId = (int) db()->lastInsertId();

$res = mpesa_stk_push($phone, $amount, $accountRef, $purposes[$purpose][1]);
if (!$res['ok']) {
    db_exec("UPDATE mpesa_transactions SET status = 'failed', result_desc = ? WHERE id = ?", [str_limit((string) ($res['detail'] ?? $res['error']), 255), $txnId]);
    error_log('[bmc] STK push failed: ' . ($res['detail'] ?? ''));
    $extra = app_debug() && !empty($res['detail']) ? ['detail' => $res['detail']] : [];
    json_fail($res['error'], 502, $extra);
}
db_exec('UPDATE mpesa_transactions SET merchant_request_id = ?, checkout_request_id = ? WHERE id = ?',
    [$res['merchant_request_id'], $res['checkout_request_id'], $txnId]);

json_out([
    'ok'      => true,
    'token'   => $token,
    'amount'  => $amount,
    'phone'   => mask_phone($phone),
    'mock'    => mpesa_env() === 'mock',
]);
