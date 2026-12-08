<?php
/**
 * Bumala Miracle Centre: site settings.
 *
 * Edit the values below for your computer or web host, then open /install/ in the browser.
 * This file holds passwords and M-Pesa keys, so never share it or upload it anywhere public.
 */
defined('BMC') || exit;

// ---------------------------------------------------------------------------
// Database. XAMPP's defaults are user "root" with an empty password.
// On a web host, create a database + user in cPanel and put those details here.
// ---------------------------------------------------------------------------
define('DB_HOST', '127.0.0.1');
define('DB_PORT', 3306);
define('DB_NAME', 'bmc');
define('DB_USER', 'root');
define('DB_PASS', '');

// ---------------------------------------------------------------------------
// Site
// ---------------------------------------------------------------------------
define('SITE_NAME', 'Bumala Miracle Centre');
define('APP_TIMEZONE', 'Africa/Nairobi');

// The site's full public address with no trailing slash, e.g. 'https://bumalamiraclecentre.org'.
// Leave it empty on XAMPP: it is worked out from the address in the browser.
define('PUBLIC_URL', '');

// Leave as null. Only set it (e.g. '/bmc') if links break because of an unusual host setup.
define('BASE_PATH', null);

// Admin accounts: the most active accounts allowed at once, the pastor included.
define('MAX_ADMINS', 10);
// Sign an admin out after this many minutes without activity.
define('SESSION_IDLE_MINUTES', 120);

// Largest photo an admin may upload, in megabytes (photos are shrunk in the browser first,
// so most uploads are well under 1 MB).
define('MAX_UPLOAD_MB', 10);

// ---------------------------------------------------------------------------
// Manual giving details, shown under the M-Pesa button for people who prefer
// paying from the M-Pesa menu.
// ---------------------------------------------------------------------------
define('GIVING_PAYBILL', '247247');
define('GIVING_ACCOUNT', '137608');
define('GIVING_ACCOUNT_NAME', 'Lawrence, Selpha & Clementine');

// ---------------------------------------------------------------------------
// M-Pesa Express (STK push) through Safaricom Daraja.
//
//   'mock'       No calls to Safaricom. Simulates the phone prompt so you can try the whole
//                flow on XAMPP. Phone numbers ending in 000 simulate a cancelled payment.
//   'sandbox'    Safaricom's test system. Needs a free app on developer.safaricom.co.ke
//                (put its Consumer Key and Secret below). Keep the test shortcode and passkey.
//   'production' Real money. Needs the church's OWN paybill or till, taken live on Daraja.
//                Safaricom then emails the production passkey.
// ---------------------------------------------------------------------------
define('MPESA_ENV', 'mock');
define('MPESA_CONSUMER_KEY', '');
define('MPESA_CONSUMER_SECRET', '');

// Sandbox test values (public, from Safaricom's Daraja docs). Replace both for production.
define('MPESA_SHORTCODE', '174379');
define('MPESA_PASSKEY', 'bfb279f9aa9bdbcf158e97dd71a467cd2e0c893059b10f78e6b72ada1ed2c919');

// 'paybill' or 'till'. For a till (Buy Goods), MPESA_SHORTCODE is the store number
// and MPESA_TILL_NUMBER is the till that receives the money.
define('MPESA_TYPE', 'paybill');
define('MPESA_TILL_NUMBER', '');

// Shown to the giver as the account (paybill only), e.g. BMC-TITHE. Max 3-4 letters.
define('MPESA_ACCOUNT_PREFIX', 'BMC');
define('MPESA_MIN_AMOUNT', 1);
define('MPESA_MAX_AMOUNT', 250000); // check Safaricom's current per-transaction limit

// Optional. Where Safaricom should send payment results while you test on XAMPP, e.g. an
// ngrok address like 'https://abcd-41-90-1-2.ngrok-free.app/bmc'. Empty = use PUBLIC_URL.
define('MPESA_CALLBACK_BASE', '');

// Optional. Full path to a CA certificate bundle, only if cURL reports
// "unable to get local issuer certificate". On XAMPP this is found automatically.
define('CURL_CA_BUNDLE', '');
