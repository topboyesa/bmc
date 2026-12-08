# Bumala Miracle Centre website (full-stack version)

Plain PHP + MySQL + vanilla JavaScript. No frameworks or Composer, so it runs on XAMPP and on any ordinary PHP host (cPanel etc.).

What it adds to the old static site:

- **Admin sign-in** for the pastor and up to 9 more people, each with their own account and role.
- **Edit in place.** Signed-in admins see *Add photos* / *Manage* on every photo area (welcome banner, "Inside our gatherings", each ministry, the M-Pesa poster, each project), can add/rename ministries, and can add projects. Visitors never download any of the admin code.
- **Church projects section** under Giving: headline figures, a donut of where project giving has gone, a progress bar per project, and a monthly / running-total chart. The same figures are also available as a table.
- **Give with M-Pesa**: tap the button, enter amount and number, and an STK push prompt appears on the giver's phone (Daraja M-Pesa Express). Gifts to a project add to its total and charts automatically.
- **Dashboard** (`/admin/`): M-Pesa payments (with CSV download), project giving ledger, admin team, activity log, account settings.

---

## 1. Run it on XAMPP

1. Start **Apache** and **MySQL** in the XAMPP Control Panel.
2. Open **http://localhost/bmc/install/** in your browser.
3. Fill in the pastor's name, email and a password (10+ characters). Keep both boxes ticked:
   - *Import the photos already on the site* resizes everything in `/images` into fast web versions.
   - *Add 4 sample projects* lets you see the charts straight away (remove them later from the dashboard with one click).
4. Press **Set up the website**, then **Sign in**. You land back on the website with edit buttons showing.

`includes/config.php` already has XAMPP's defaults (user `root`, no password, database `bmc`, which the installer creates).

If the setup page shows a **✕** or **!** next to GD, EXIF or cURL: open `C:\xampp\php\php.ini`, remove the `;` in front of `extension=gd` (or `exif`, `curl`), save, and restart Apache.

---

## 2. Admin accounts and roles

| Role | Can do |
|---|---|
| **Super admin** (the pastor) | Everything, including adding/removing admins, deleting projects and ministries, clearing test payments |
| **Editor** (media team, ministry leaders) | Photos, ministries, projects. No money records |
| **Treasurer** | Records cash/bank giving to projects, sees M-Pesa payments, downloads CSV |

- At most **10 active accounts** (`MAX_ADMINS` in config). For a church of 100–150, 3–5 is plenty: pastor, treasurer, one or two media/ministry people.
- Add people under **Dashboard → Team**. They get a temporary password (shown once) and must choose their own at first sign-in.
- When someone stops serving, **switch the account off**; their past changes stay in the activity log.
- 5 wrong passwords lock that email for 15 minutes. Sessions end after 2 hours idle.

**Resetting a password:** the pastor resets anyone's from Dashboard → Team. If the pastor is locked out, run this on the server:

```
C:\xampp\php\php.exe C:\xampp\htdocs\bmc\tools\reset-password.php pastor@example.com "new long password"
```

---

## 3. M-Pesa (Daraja STK push)

`MPESA_ENV` in `includes/config.php` has three modes:

| Mode | What happens | Needs |
|---|---|---|
| `mock` (default) | No calls to Safaricom. The prompt "succeeds" after ~5 s so you can try the whole flow. A number ending in `000` simulates a cancel. | Nothing |
| `sandbox` | Real Daraja test system, real prompt on a Safaricom phone. | Free app on developer.safaricom.co.ke → put its Consumer Key + Secret in config. Keep shortcode `174379` and the sandbox passkey already in config. |
| `production` | Real money. | The church's **own** paybill or till, taken live on Daraja (see below). |

Test payments show as *mock* / *sandbox* in the dashboard. Before going live, the super admin can remove them (and any project totals they added) with **Clear test payments**.

### Important: the current poster's paybill can't be used for STK push

The poster uses **Pay Bill 247247, account 137608**. 247247 is Equity Bank's shared paybill; 137608 is the church's Equity till under it. STK push only works with a shortcode the church itself owns, because Safaricom issues the passkey to the shortcode's owner. To switch on real prompts, one of these is needed:

1. **Apply for the church's own M-Pesa paybill or till** (M-Pesa for Business). It can still settle into the Equity account. Then on the Daraja portal choose **Go Live**, verify with the shortcode, and Safaricom emails the production passkey.
2. Or ask Equity about collecting through their own STK/API service. That uses Equity's API, not Daraja, and would need a different integration.

Until then, keep the Pay Bill details on the page (they show under the M-Pesa button and on the "payment didn't go through" screen).

### Going live checklist

1. The site is online with **https** (Safaricom must reach `https://your-site/api/mpesa/callback.php`).
2. In `includes/config.php`:
   ```php
   define('PUBLIC_URL', 'https://your-domain');      // no trailing slash
   define('MPESA_ENV', 'production');
   define('MPESA_CONSUMER_KEY', '...');                // production app keys
   define('MPESA_CONSUMER_SECRET', '...');
   define('MPESA_SHORTCODE', 'your paybill (or store number for a till)');
   define('MPESA_PASSKEY', 'the passkey Safaricom emailed');
   define('MPESA_TYPE', 'paybill');                    // or 'till' + MPESA_TILL_NUMBER
   ```
3. Give KES 1 to yourself and check that it shows in Dashboard → M-Pesa giving with a receipt number.

### How a payment flows

1. `api/mpesa/stk.php` checks the number and amount, records a *pending* payment, and asks Daraja to send the prompt.
2. The giver's page polls `api/mpesa/status.php` every 3 seconds.
3. Safaricom posts the result to `api/mpesa/callback.php?key=…`. The secret key is generated at install. A result is only accepted for a prompt this site sent, for the same amount, and is processed once.
4. If no callback arrives (e.g. on XAMPP, which Safaricom can't reach), `status.php` asks Daraja directly using the STK query API, so sandbox testing works on localhost too.
5. A successful project gift is added to that project's total, and the charts update.

To receive real callbacks while testing on XAMPP, run a tunnel such as ngrok (`ngrok http 80`) and set `MPESA_CALLBACK_BASE` to e.g. `https://abcd.ngrok-free.app/bmc`.

Safeguards: at most 3 prompts per phone and 6 per device every 10 minutes (stops prompt-spamming), same-site requests only, and a hidden bot trap field.

If cURL says *"unable to get local issuer certificate"*, set `CURL_CA_BUNDLE` to `C:\xampp\apache\bin\curl-ca-bundle.crt` (the site tries that path automatically).

---

## 4. Putting it online (cPanel or similar)

1. Upload all files (including the `images` folder) to `public_html` (or a subfolder).
2. In cPanel create a MySQL database and user; put the details in `includes/config.php` and set `PUBLIC_URL`.
3. Open `https://your-domain/install/`. On a live server it also asks for the database password, as proof you control the server.
4. **Delete the `install` folder** afterwards.
5. Make sure the `uploads` folder is writable by PHP.

Backups: export the database from phpMyAdmin and copy the `uploads` folder. Those two hold everything admins add.

---

## 5. Why it stays fast

- Every photo is re-encoded on upload (in the browser first, then on the server) into 480 / 960 / 1600 px **WebP** files. Phones get the small ones. EXIF data, including GPS location from phone photos, is stripped.
- Slideshows load only the photo on screen plus the next one, and only autoplay while visible.
- Charts are about 6 KB of hand-written SVG code. The donut, bars and table are drawn on the server.
- CSS, JS and photos are cached by browsers for a year (file names/versions change when the content does). Pages are gzip-compressed.
- Admin scripts and styles load only for signed-in admins.

Measured on a phone-sized screen in testing: the first screen went from about 2 MB to about 170 KB.

---

## 6. File map

```
index.php              public site (reads photos/ministries/projects from the database)
style.css, script.js   public styles and behaviour (carousels, tabs, Give with M-Pesa)
js/charts.js           project charts (loaded only when there are projects)
admin/                 login, dashboard, CSV export, admin.css + admin.js (admins only)
api/                   JSON endpoints: images, galleries (ministries), projects, admins, account
api/mpesa/             stk.php (send prompt), status.php (poll), callback.php (Safaricom)
includes/              config.php and the PHP code (blocked from the web by .htaccess)
install/               one-time setup + schema.sql (delete after setup on a live server)
tools/                 reset-password.php (command line only)
uploads/               resized photos (scripts can't run here)
images/                the original photos (used by the installer)
_backup_static_site/   the old index.html, style.css and script.js, untouched
```
