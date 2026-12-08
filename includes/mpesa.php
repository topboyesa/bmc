<?php
defined('BMC') || exit;

/**
 * M-Pesa Express (STK push) through Safaricom Daraja.
 *
 * Flow: the website asks Daraja to send a payment prompt to the giver's phone (stk_push),
 * the giver enters their PIN, and Safaricom reports the result to our callback URL.
 * The browser polls api/mpesa/status.php; when a callback can't reach us (e.g. on XAMPP),
 * that endpoint asks Daraja directly with the STK query API instead.
 */

const MPESA_FINAL_STATES = ['success', 'failed', 'cancelled', 'timeout'];

function mpesa_env(): string
{
    return in_array(MPESA_ENV, ['mock', 'sandbox', 'production'], true) ? MPESA_ENV : 'mock';
}

function mpesa_base_url(): string
{
    return mpesa_env() === 'production' ? 'https://api.safaricom.co.ke' : 'https://sandbox.safaricom.co.ke';
}

/** Accepts 0712 345 678, +254712345678, 254712345678, 712345678 (and 01xx numbers). */
function normalize_ke_phone(string $raw): ?string
{
    $digits = preg_replace('/\D+/', '', $raw);
    if (strlen($digits) === 10 && $digits[0] === '0') {
        $digits = '254' . substr($digits, 1);
    } elseif (strlen($digits) === 9 && ($digits[0] === '7' || $digits[0] === '1')) {
        $digits = '254' . $digits;
    }
    return preg_match('/^254(7|1)\d{8}$/', $digits) ? $digits : null;
}

function mask_phone(string $phone): string
{
    return strlen($phone) >= 12 ? substr($phone, 0, 6) . '•••' . substr($phone, -3) : $phone;
}

function mpesa_timestamp(): string
{
    return (new DateTime('now', new DateTimeZone('Africa/Nairobi')))->format('YmdHis');
}

function mpesa_password(string $timestamp): string
{
    return base64_encode(MPESA_SHORTCODE . MPESA_PASSKEY . $timestamp);
}

/** Address Safaricom posts results to. Includes a secret so forged callbacks are rejected. */
function mpesa_callback_url(): string
{
    $base = MPESA_CALLBACK_BASE !== '' ? rtrim(MPESA_CALLBACK_BASE, '/') : public_url();
    return $base . '/api/mpesa/callback.php?key=' . rawurlencode(mpesa_callback_secret());
}

function mpesa_callback_secret(): string
{
    $secret = kv_get('mpesa_callback_secret');
    if (!$secret) {
        $secret = random_hex(20);
        kv_set('mpesa_callback_secret', $secret);
    }
    return $secret;
}

function url_is_public_https(string $url): bool
{
    $parts = parse_url($url);
    if (!$parts || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])) {
        return false;
    }
    $host = strtolower($parts['host']);
    if (in_array($host, ['localhost', '127.0.0.1', '::1'], true) || str_ends_with($host, '.local') || str_ends_with($host, '.test')) {
        return false;
    }
    if (filter_var($host, FILTER_VALIDATE_IP) && !filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        return false;
    }
    return true;
}

/** CA bundle for cURL. XAMPP ships one next to httpd.exe but doesn't point PHP at it. */
function curl_ca_bundle(): ?string
{
    if (CURL_CA_BUNDLE !== '' && is_file(CURL_CA_BUNDLE)) {
        return CURL_CA_BUNDLE;
    }
    if (ini_get('curl.cainfo')) {
        return null; // php.ini already handles it
    }
    $candidates = [
        dirname(PHP_BINARY) . DIRECTORY_SEPARATOR . 'curl-ca-bundle.crt',
        'C:\\xampp\\apache\\bin\\curl-ca-bundle.crt',
        'C:\\xampp\\php\\extras\\ssl\\cacert.pem',
    ];
    foreach ($candidates as $path) {
        if (@is_file($path)) {
            return $path;
        }
    }
    return null;
}

/**
 * Small HTTP helper for Daraja.
 * @return array{status: int, body: array, raw: string, error: string}
 */
function mpesa_http(string $method, string $path, ?array $json = null, array $headers = []): array
{
    if (!function_exists('curl_init')) {
        return ['status' => 0, 'body' => [], 'raw' => '', 'error' => 'The PHP cURL extension is not enabled.'];
    }
    $ch = curl_init(mpesa_base_url() . $path);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_HTTPHEADER     => array_merge(['Accept: application/json'], $headers),
    ];
    if ($json !== null) {
        $opts[CURLOPT_POSTFIELDS] = json_encode($json);
        $opts[CURLOPT_HTTPHEADER][] = 'Content-Type: application/json';
    }
    $ca = curl_ca_bundle();
    if ($ca) {
        $opts[CURLOPT_CAINFO] = $ca;
    }
    curl_setopt_array($ch, $opts);
    $raw = curl_exec($ch);
    $error = $raw === false ? curl_error($ch) : '';
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $body = is_string($raw) ? json_decode($raw, true) : null;
    return ['status' => $status, 'body' => is_array($body) ? $body : [], 'raw' => is_string($raw) ? $raw : '', 'error' => $error];
}

/** OAuth token, cached until shortly before it expires (Daraja tokens last about an hour). */
function mpesa_access_token(): string
{
    $cacheKey = 'mpesa_token_' . mpesa_env();
    $cached = kv_get($cacheKey);
    if ($cached) {
        return $cached;
    }
    if (MPESA_CONSUMER_KEY === '' || MPESA_CONSUMER_SECRET === '') {
        throw new RuntimeException('M-Pesa keys are missing. Add the Daraja Consumer Key and Secret in includes/config.php.');
    }
    $res = mpesa_http('GET', '/oauth/v1/generate?grant_type=client_credentials', null, [
        'Authorization: Basic ' . base64_encode(MPESA_CONSUMER_KEY . ':' . MPESA_CONSUMER_SECRET),
    ]);
    $token = $res['body']['access_token'] ?? '';
    if ($token === '') {
        $why = $res['error'] !== '' ? $res['error'] : ('HTTP ' . $res['status'] . ' ' . substr($res['raw'], 0, 200));
        throw new RuntimeException('Could not sign in to Daraja: ' . $why);
    }
    $ttl = max(60, (int) ($res['body']['expires_in'] ?? 3599) - 120);
    kv_set($cacheKey, $token, $ttl);
    return $token;
}

/**
 * Sends the payment prompt.
 * @return array{ok: bool, merchant_request_id?: string, checkout_request_id?: string, error?: string, detail?: string}
 */
function mpesa_stk_push(string $phone, int $amount, string $accountRef, string $description): array
{
    if (mpesa_env() === 'mock') {
        return ['ok' => true, 'merchant_request_id' => 'MOCK-' . random_hex(6), 'checkout_request_id' => 'ws_CO_MOCK_' . random_hex(10)];
    }

    $callback = mpesa_callback_url();
    if (!url_is_public_https($callback)) {
        if (mpesa_env() === 'production') {
            return ['ok' => false, 'error' => 'Online giving is not set up yet. Please use the Pay Bill details instead.',
                    'detail' => 'Set PUBLIC_URL in includes/config.php to the site\'s https address.'];
        }
        // Sandbox on XAMPP: Safaricom can't reach localhost. Give it an address that can never resolve
        // (.invalid is reserved) and read the result with the STK query API instead.
        $callback = 'https://mpesa-callback.invalid/bmc';
    }

    try {
        $token = mpesa_access_token();
    } catch (RuntimeException $ex) {
        return ['ok' => false, 'error' => 'M-Pesa is not available right now. Please use the Pay Bill details instead.', 'detail' => $ex->getMessage()];
    }

    $ts = mpesa_timestamp();
    $isTill = MPESA_TYPE === 'till';
    $payload = [
        'BusinessShortCode' => MPESA_SHORTCODE,
        'Password'          => mpesa_password($ts),
        'Timestamp'         => $ts,
        'TransactionType'   => $isTill ? 'CustomerBuyGoodsOnline' : 'CustomerPayBillOnline',
        'Amount'            => $amount,
        'PartyA'            => $phone,
        'PartyB'            => $isTill ? MPESA_TILL_NUMBER : MPESA_SHORTCODE,
        'PhoneNumber'       => $phone,
        'CallBackURL'       => $callback,
        'AccountReference'  => substr($accountRef, 0, 12),
        'TransactionDesc'   => substr($description, 0, 13),
    ];
    $res = mpesa_http('POST', '/mpesa/stkpush/v1/processrequest', $payload, ['Authorization: Bearer ' . $token]);
    $body = $res['body'];

    if (($body['ResponseCode'] ?? '') === '0' && !empty($body['CheckoutRequestID'])) {
        return ['ok' => true, 'merchant_request_id' => (string) ($body['MerchantRequestID'] ?? ''), 'checkout_request_id' => (string) $body['CheckoutRequestID']];
    }
    if ($res['status'] === 401 || str_contains(strtolower((string) ($body['errorMessage'] ?? '')), 'access token')) {
        kv_set('mpesa_token_' . mpesa_env(), '', 1); // force a fresh token next time
    }
    $detail = $res['error'] !== '' ? $res['error'] : trim(($body['errorCode'] ?? '') . ' ' . ($body['errorMessage'] ?? $body['ResponseDescription'] ?? substr($res['raw'], 0, 200)));
    return ['ok' => false, 'error' => 'M-Pesa could not send the prompt. Check the number and try again.', 'detail' => $detail];
}

/**
 * Asks Daraja how a prompt ended.
 * @return array{state: string, code?: int, desc?: string}  state: pending | done | error
 */
function mpesa_stk_query(string $checkoutRequestId): array
{
    try {
        $token = mpesa_access_token();
    } catch (RuntimeException $ex) {
        return ['state' => 'error', 'desc' => $ex->getMessage()];
    }
    $ts = mpesa_timestamp();
    $res = mpesa_http('POST', '/mpesa/stkpushquery/v1/query', [
        'BusinessShortCode' => MPESA_SHORTCODE,
        'Password'          => mpesa_password($ts),
        'Timestamp'         => $ts,
        'CheckoutRequestID' => $checkoutRequestId,
    ], ['Authorization: Bearer ' . $token]);
    $body = $res['body'];
    if (isset($body['ResultCode']) && $body['ResultCode'] !== '') {
        return ['state' => 'done', 'code' => (int) $body['ResultCode'], 'desc' => (string) ($body['ResultDesc'] ?? '')];
    }
    // "The transaction is being processed" (errorCode 500.001.1001) means the giver hasn't answered yet.
    $msg = strtolower((string) ($body['errorMessage'] ?? ''));
    if (str_contains($msg, 'being processed') || ($body['errorCode'] ?? '') === '500.001.1001') {
        return ['state' => 'pending'];
    }
    return ['state' => 'error', 'desc' => trim(($body['errorCode'] ?? '') . ' ' . ($body['errorMessage'] ?? $res['error']))];
}

/** Maps Daraja result codes to a status and a message for the giver. */
function mpesa_result(int $code, string $desc = ''): array
{
    switch ($code) {
        case 0:
            return ['status' => 'success', 'message' => 'Payment received.'];
        case 1032:
            return ['status' => 'cancelled', 'message' => 'The request was cancelled on the phone.'];
        case 1037:
            return ['status' => 'timeout', 'message' => 'The phone could not be reached in time. Make sure it is on and has network, then try again.'];
        case 1:
            return ['status' => 'failed', 'message' => 'The M-Pesa balance is too low for this amount.'];
        case 2001:
            return ['status' => 'failed', 'message' => 'The M-Pesa PIN entered was wrong. Try again.'];
        case 1019:
            return ['status' => 'timeout', 'message' => 'The request expired before it was completed. Try again.'];
        case 1001:
            return ['status' => 'failed', 'message' => 'Another M-Pesa transaction is in progress on that phone. Wait a minute and try again.'];
        case 1025:
        case 9999:
            return ['status' => 'failed', 'message' => 'M-Pesa could not send the prompt. Try again in a moment.'];
        default:
            return ['status' => 'failed', 'message' => 'The payment did not go through' . ($desc !== '' ? ': ' . $desc : '.')];
    }
}

/**
 * Records the outcome of a prompt exactly once. A successful project gift is added to that
 * project's total, so the charts update by themselves.
 */
function mpesa_finalize(array $txn, int $code, string $desc, ?string $receipt = null, ?string $payload = null): array
{
    $result = mpesa_result($code, $desc);
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $row = db_one('SELECT * FROM mpesa_transactions WHERE id = ? FOR UPDATE', [(int) $txn['id']]);
        if (!$row) {
            $pdo->rollBack();
            return $txn;
        }
        $alreadySuccess = $row['status'] === 'success';
        if (!$alreadySuccess) {
            db_exec('UPDATE mpesa_transactions SET status = ?, result_code = ?, result_desc = ?, mpesa_receipt = COALESCE(?, mpesa_receipt),
                     callback_payload = COALESCE(?, callback_payload) WHERE id = ?',
                [$result['status'], $code, str_limit($desc, 255), $receipt, $payload, (int) $row['id']]);
        } elseif ($receipt !== null || $payload !== null) {
            // A late callback after a successful status check: keep the receipt number.
            db_exec('UPDATE mpesa_transactions SET mpesa_receipt = COALESCE(?, mpesa_receipt), callback_payload = COALESCE(?, callback_payload) WHERE id = ?',
                [$receipt, $payload, (int) $row['id']]);
        }
        if ($result['status'] === 'success' && $row['purpose'] === 'project' && $row['project_id']) {
            if ($row['env'] === 'mock') {
                $note = 'Test payment (mock mode)';
            } elseif ($row['env'] === 'sandbox') {
                $note = 'Sandbox test payment ' . ($receipt ?: '');
            } else {
                $note = 'M-Pesa ' . ($receipt ?: 'payment') . ' from ' . mask_phone($row['phone']);
            }
            db_exec('INSERT IGNORE INTO contributions (project_id, amount, source, note, received_on, mpesa_txn_id)
                     VALUES (?, ?, \'mpesa\', ?, CURDATE(), ?)', [(int) $row['project_id'], $row['amount'], $note, (int) $row['id']]);
        }
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    return db_one('SELECT * FROM mpesa_transactions WHERE id = ?', [(int) $txn['id']]) ?? $txn;
}

/** What the browser sees while it waits. */
function mpesa_public_status(array $txn): array
{
    $status = $txn['status'];
    $message = '';
    if ($status === 'success') {
        $message = 'Your gift of ' . kes($txn['amount']) . ' was received. God bless you.';
    } elseif (in_array($status, MPESA_FINAL_STATES, true)) {
        $message = $txn['result_code'] !== null ? mpesa_result((int) $txn['result_code'], (string) $txn['result_desc'])['message'] : 'The payment was not completed.';
        if ($status === 'timeout' && $txn['result_code'] === null) {
            $message = 'We didn’t hear back from M-Pesa. If you entered your PIN, check your SMS before trying again.';
        }
    }
    return [
        'ok'      => true,
        'status'  => $status,
        'message' => $message,
        'receipt' => $txn['mpesa_receipt'] ?: null,
        'amount'  => (float) $txn['amount'],
    ];
}
