# Live-site checklist (InfinityFree)

`tests/smoke.php` runs 77 tests locally (results in `test-results.md`). InfinityFree blocks scripted clients, so repeat these checks by hand in a browser on the live site, write the actual result, and take a screenshot of each. Use fictional data only. Never show passwords, `config/local.php` or `DEMO-ACCOUNTS.txt` in screenshots.

Site URL: ______________________  Date: ____________

| ID | Owner | Input or action (live site) | Expected result | Actual result |
| --- | --- | --- | --- | --- |
| L-01 | All | Admin → System check | Every row OK (HTTPS rows OK after `force_https` is on) | |
| L-02 | All | Open `http://` address | Redirected to `https://` | |
| L-03 | All | Browser dev tools → Application → Cookies after login | `parceltrack_session` is Secure, HttpOnly, SameSite Lax | |
| L-04 | All | Open `/config/local.php`, `/storage/logs/php.log`, `/app/bootstrap.php` | 403 or 404; no content | |
| L-05 | All | Open public tracking on an Android phone over mobile data | Page works; status and time shown | |
| L-06 | M1 | Login email `' OR '1'='1' -- `, any password | Generic "email or password is incorrect" message | |
| L-07 | M1 | Six wrong passwords on `lockout@example.com` | Sixth shows "Too many requests" (429) | |
| L-08 | M1 | Signed in as Seller, open `?route=users` | 403 "You do not have access" | |
| L-09 | M1 | Register with password `Password@123` | "That password is too common" | |
| L-10 | M2 | Register parcel with weight `-1` | "Weight must be greater than 0…" | |
| L-11 | M2 | Address `<script>alert(2)</script>`, open the parcel | Text shown; no pop-up | |
| L-12 | M2 | Seller B changes `id=` in the URL to Seller A's parcel | 404 "parcel was not found" | |
| L-13 | M2 | Track `PT-000001` signed out | "No updates found" | |
| L-14 | M3 | Rider uploads `shell.php` (and `shell.php.jpg`) as proof | "Only JPG and PNG image files are accepted" | |
| L-15 | M3 | Rider opens/updates a parcel assigned to another Rider | 404 | |
| L-16 | M3 | Rider uploads a real phone photo for Delivered | Saved; photo opens only for Seller/Admin/assigned Rider | |
| L-17 | M3 | Open `?route=dashboard` signed out and as Rider | Login page / 403 | |
| L-18 | All | Admin → Activity log after the checks above | Logins, failed logins, lockout and status changes listed | |
