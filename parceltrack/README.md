# ParcelTrack Lite

Secure parcel tracking system for RapidExpress Sdn. Bhd. (STTCK3033 Secure Software Development, group project). PHP 8.1+ and MySQL/MariaDB, no frameworks or external assets. Hosted on InfinityFree for the Week 14 demonstration.

| Module | Owner | Main files |
| --- | --- | --- |
| M1 Login and User Management | Muhammad Azfar Muiz Bin Ahmad Mahdzir | `actions.php`: `action_login`, `action_register`, `action_logout`, `action_password`, `action_create_rider`, `action_toggle_user`; `security.php`; `password_field()` in `helpers.php`; views `login`, `register`, `account`, `users` |
| M2 Parcel Registration and Public Tracking | Muhammad Haziq Bin Mohamad Fairuz (303559) | `action_create_parcel`; `page_parcels`, `page_parcel`, `page_tracking`; `parcel_for_user()`; views `new_parcel`, `parcels`, `parcel`, `tracking` |
| M3 Delivery Update and Admin Dashboard | Muhammad Aqil Hilman Bin Fahmy Hazim (307917) | `action_assign`, `action_status`, `store_proof`, `can_assign()`; `page_dashboard`, `page_photo`; views `dashboard`, delivery panel in `parcel` |
| Shared | All members | Schema, layout, `bootstrap.php`, `.htaccess` files, `retention.php`, `system` page, deployment, tests |

Starter kit: *(state what the group declared with the Week 5 allocation)*.

## Folder layout

```text
.htaccess        Routes every request into public/; blocks hidden and config-like files
index.php        Fallback redirect to public/ if URL rewriting is unavailable
public/          The only web-facing code: index.php (fixed route map) and assets/
app/             Application code (blocked from the web)
config/          example.php template; local.php holds the real secrets (never committed)
storage/         Proof photos, sessions, logs, retention state (blocked from the web)
database/        schema.sql
scripts/         setup.php (Laragon), prepare-hosting.php (InfinityFree), retention.php, demo-data.php
tests/smoke.php  Security test suite (77 tests, local only)
docs/            Test results (Markdown + JSON), live-site checklist, ERD
```

## Run locally (Laragon)

1. Start Laragon Apache and MySQL.
2. In a Laragon terminal inside this folder: `php scripts/setup.php`
   It creates the database, a database user limited to that database, `config/local.php` and fake demo data. **The demo passwords are printed once in the terminal**: copy them somewhere private. No password is written in any file (P4).
3. Open the site through Laragon Apache (for example `http://localhost/parceltrack/`). The root `.htaccess` sends requests into `public/`.

On Linux, MySQL `root` usually cannot sign in with a password. Create a setup account and run `PARCELTRACK_SETUP_DB_PASSWORD=... php scripts/setup.php --root-user=NAME`.

## Deploy to InfinityFree

InfinityFree only serves files inside `htdocs`, has no command line, no cron jobs, one database user per account, and blocks non-browser clients such as curl. The project is built around those limits.

1. **Control panel → MySQL Databases:** create a database (e.g. `parceltrack`). Note the MySQL hostname, database name, username and password shown there.
2. **On your laptop** (Laragon terminal, in this folder):
   `php scripts/prepare-hosting.php --db-host=sqlXXX.infinityfree.com --db-name=if0_XXXXXXXX_parceltrack --db-user=if0_XXXXXXXX`
   Type the database password when asked. This creates `deploy/upload/`, `deploy/upload.zip`, `deploy/install.sql` and `deploy/DEMO-ACCOUNTS.txt`.
3. **phpMyAdmin:** open the new database → Import → choose `deploy/install.sql` → Import. Do this once.
4. **Upload:** put the *contents* of `deploy/upload/` into `htdocs/` (FileZilla, or File Manager: upload `upload.zip` into `htdocs` and extract). Delete InfinityFree's default `index2.html` if present. Make sure the hidden `.htaccess` files were uploaded.
5. Open `http://your-site/`, sign in as Admin (password in `deploy/DEMO-ACCOUNTS.txt`) and open **System check**.
6. **HTTPS:** a free InfinityFree subdomain (e.g. `name.infinityfreeapp.com`) already has SSL; use the address without `www.`. Your own domain needs a certificate from the client area (dash.infinityfree.com → Free SSL Certificates). When `https://your-site/` opens without a warning, edit `htdocs/config/local.php`, set `'force_https' => true`, and check that **System check** shows HTTPS OK.
7. Run the live-site checklist in `docs/security-test-plan.md` and record the actual results.

Never upload `deploy/DEMO-ACCOUNTS.txt`, `install.sql`, `docs/`, `tests/` or `scripts/` (prepare-hosting already leaves them out). Change the demo passwords after the demonstration.

## Run the security tests

Against the Laragon **Apache** address, so the `.htaccess` protections are tested too:

```powershell
php tests/smoke.php http://localhost/parceltrack
```

The suite creates fictional accounts and parcels with random passwords, runs 77 HTTP tests (input, expected and actual result for each), removes its fixtures, and writes `docs/test-results.md` and `docs/test-results.json`. It refuses non-local hosts; InfinityFree also blocks scripted clients, so live checks are done by hand in a browser.

## Security controls

| Area | Control |
| --- | --- |
| SQL injection | PDO prepared statements everywhere, native prepares, multi-statements off |
| XSS | Every output passes through `e()` (`htmlspecialchars`); strict Content-Security-Policy, no inline script |
| Access control (P1) | Role and ownership checked on the server for every request (`require_user`, `parcel_for_user`); hidden menu items are not relied on; disabling an account ends its sessions at once |
| Passwords (P2) | bcrypt cost 12; at least 10 characters; common passwords and passwords containing the person's name or email rejected; change password needs the current one |
| Brute force | 5 attempts per account per 15 minutes; 30 failed attempts per IP per 15 minutes (successful logins do not count); public tracking 30 lookups per IP per 5 minutes; registration 10 per IP per hour |
| Sessions | New ID at login and password change; destroyed at logout (POST + CSRF only); HttpOnly, SameSite=Lax, Secure on HTTPS; 30-minute idle timeout |
| CSRF | Token on every state-changing form |
| Tracking numbers | `PT-` + 96 random bits from `random_bytes`, unique constraint |
| Public tracking (P3) | Selects only status and time; no name, phone, address, Seller, Rider or photo |
| Uploads | Extension allow-list, script and double extensions refused, 5 MB, content checked (fileinfo + getimagesize), 16 MP limit, image re-drawn with GD (removes hidden code and EXIF/GPS data), scaled to 1600 px, random 192-bit name, stored in `storage/proofs` and served only after an access check |
| Personal data (P3) | Recipient details anonymised and photos deleted 12 months after delivery: automatic daily run when an Admin opens the dashboard (no cron on free hosting), plus a manual button |
| Secrets and errors (P4) | Secrets only in `config/local.php` (generated, git-ignored, web-blocked); no passwords in code; users see generic messages with a reference; details go to `storage/logs/php.log` |
| Logging (P5) | Logins, failed logins, lockouts, account changes, status changes and retention runs in `audit_logs` (who, what, when); no passwords or addresses; status history records who changed each status and when |
| Hosting | All private folders blocked twice (root rewrite + their own deny rule); security headers; HSTS when HTTPS is on |

Incident procedure (P5): a suspected compromise is reported to the Admin within one hour; the Admin disables the affected accounts in People (their sessions end immediately), checks the Activity log and `storage/logs/php.log`, and resets access. Incident notes never include passwords or full addresses.

## Hosting limitations (for Q&A)

- One database user per InfinityFree account, so the database account cannot be limited to SELECT/INSERT/UPDATE/DELETE as `setup.php` does locally. It can still only reach this account's databases.
- No cron jobs, so retention runs when an Admin opens the dashboard (at most once a day) or presses the button.
- If **System check** shows the same address for every visitor, InfinityFree is passing its proxy address. IP limits then apply to all visitors together; the per-account lockout still protects each account.

See `CHANGES.md` for what changed in the hosting-ready version.
