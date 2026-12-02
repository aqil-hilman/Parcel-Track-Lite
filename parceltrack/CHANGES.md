# Changes in the hosting-ready version (30 Nov 2026)

Each owner should read the changes in their module and be able to explain them in the Q&A.

## M1 Login and User Management
- `password_field()` (helpers.php): rejects common passwords and passwords containing the person's name or email (P2). Registration, Rider creation and password change pass the person's details in.
- `action_login`: a successful login gives back its IP-limit count (`rate_release`), so signing in many times from one laptop during the demo never blocks the IP. Failed attempts still count.
- `enforce_rate` (security.php): the first blocked attempt in each window is written to the audit log as `throttled_…` (P5).
- `request_ip()`: optional `client_ip_header` setting for a trusted proxy; off by default.
- `action_toggle_user`: when a Rider is disabled, the Admin is told how many open parcels need a new Rider (P1).
- Admin-only **System check** page (`page_system`, `views/system.php`).

## M2 Parcel Registration and Public Tracking
- `parcel_for_user()` also returns whether the assigned Rider is still active (used by M3).
- No behaviour change to the M2 controls; the new tests cover zero and too-large weight, short phone, too-long address, name XSS on the Admin list, UNION injection and random tracking guesses.

## M3 Delivery Update and Admin Dashboard
- `store_proof()`: clearer message when the photo is over the server limit; wider list of refused script extensions; fileinfo fallback; photos scaled to at most 1600 px; comments explain the four checks. Re-encoding removes EXIF/GPS data (P3).
- `can_assign()` + `action_assign`: Admin can hand over a parcel that is Out for Delivery when its Rider has been disabled (P1); before this it was stuck.
- Dashboard: warning for parcels held by disabled Riders, and the **Personal data retention** panel.

## Shared
- Root `.htaccess` routes all requests into `public/` (InfinityFree cannot point the website at `public/`); every private folder also denies access by itself.
- `bootstrap.php`: HTTPS detection behind InfinityFree's proxy, optional `force_https` redirect, Secure cookies and HSTS on HTTPS, session clean-up without cron.
- `base_path()`: keeps links at the site root when the root rewrite is used.
- `app/retention.php`: one retention function for the dashboard button, the daily automatic run and the command-line script (no cron on free hosting).
- `scripts/setup.php` and new `scripts/prepare-hosting.php`: demo passwords are random and shown once instead of being written in code or the README (P4).
- `tests/smoke.php`: 77 tests with ID, input, expected and actual result per module and owner; fixture passwords random per run.
