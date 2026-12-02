# ParcelTrack Lite security test results

Executed: 30 Nov 2026 22:43 +08 against http://127.0.0.1:8080

77 tests; 0 failed. Fictional fixtures only; removed after the run.

## M1 Login and User Management

Owner: Muhammad Azfar Muiz Bin Ahmad Mahdzir

| ID | Test | Input | Expected result | Actual result | Result |
| --- | --- | --- | --- | --- | --- |
| TC-M1-01 | SQL injection in login email | email: ' OR '1'='1' -- ; password: anything | Login rejected with generic message; no session | HTTP 303 → login; message: "The email or password is incorrect, or the account is unavailable." | PASS |
| TC-M1-02 | SQL injection in password | email: a real Seller account; password: ' OR '1'='1 | Login rejected; password is only compared with password_verify() | HTTP 303 → login; message: "The email or password is incorrect, or the account is unavailable." | PASS |
| TC-M1-03 | Same message for unknown email and wrong password | Sign in with (a) an email that does not exist, (b) a real email with a wrong password | Both show the same generic message (no account enumeration) | Unknown email: "The email or password is incorrect, or the account is unavailable." / Wrong password: "The email or password is incorrect, or the account is unavailable." | PASS |
| TC-M1-04 | Valid login for Admin, Seller and Rider | Correct email and password for one account of each role | Signed in; Admin lands on dashboard, Seller and Rider on parcels | Admin → dashboard, Seller → parcels, Rider → parcels | PASS |
| TC-M1-05 | Session ID regenerated on login | Compare the session cookie before and after a successful login | A new session ID is issued at login (session fixation prevented) | Before: uiumv9…, after: 1qc5rv… (different) | PASS |
| TC-M1-06 | Session cookie flags | Inspect the Set-Cookie header after login | HttpOnly and SameSite=Lax set (Secure is added automatically on HTTPS) | parceltrack_session=…; path=/; HttpOnly; SameSite=Lax | PASS |
| TC-M1-07 | Password stored as bcrypt hash | Read the users.password_hash column for a test account (database, privately) | bcrypt hash ($2y$, cost 12); plaintext password not stored | Stored value starts "$2y$12$…", length 60; equals plaintext: no | PASS |
| TC-M1-08 | Seller opens Admin pages by URL | Signed in as Seller, open ?route=users, ?route=logs and ?route=system directly | HTTP 403 for each (role checked on the server, not just hidden in the menu) | users: 403, logs: 403, system: 403 | PASS |
| TC-M1-09 | Rider opens user management | Signed in as Rider, open ?route=users | HTTP 403 | HTTP 403 page "You do not have access to this action." | PASS |
| TC-M1-10 | Short password at registration | Seller registration with password "short" (5 characters) | Rejected by the server (P2: at least 10 characters); no account created | HTTP 303 → register; message: "Use a password with at least 10 characters and no more than 72 bytes."; accounts created: 0 | PASS |
| TC-M1-11 | Common password at registration | Seller registration with password "Password@123" | Rejected as too common (P2); no account created | HTTP 303 → register; message: "That password is too common. Choose a password unique to ParcelTrack Lite."; accounts created: 0 | PASS |
| TC-M1-12 | Password containing own email | Seller registration where the password contains the email name, e.g. "Registered-test…!" | Rejected (P2: unique, not built from personal details); no account created | HTTP 303 → register; message: "Do not use your name or email address in your password."; accounts created: 0 | PASS |
| TC-M1-13 | Role tampering at registration | Seller registration with extra fields role=admin and type=1 added (browser dev tools) | Account created as Seller only; extra fields ignored | HTTP 303 → login; message: "Your Seller account is ready. Sign in to register your first parcel."; stored role: seller | PASS |
| TC-M1-14 | Script in name field | Full name: <script>alert(1)</script>; Admin then opens People | Name displayed as text (HTML-encoded); script never runs | People page contains encoded text: yes; raw <script> tag: absent | PASS |
| TC-M1-15 | Admin creates Rider account | Admin → People → Create Rider with a valid name, email and 10+ character password | Rider account saved with role rider | HTTP 303 → users; message: "Rider account created. Share access details privately and ask the Rider to change the password."; stored role: rider | PASS |
| TC-M1-16 | Seller tries to create a Rider | Signed in as Seller, POST the create_rider form | HTTP 403; no account | HTTP 403 page "You do not have access to this action." | PASS |
| TC-M1-17 | Repeated wrong passwords | Six wrong passwords in a row for the same account within 15 minutes | Attempts 1–5 rejected normally; attempt 6 blocked with HTTP 429 | Responses: 303, 303, 303, 303, 303, 429 | PASS |
| TC-M1-18 | Correct password during lockout | Immediately after the lockout, sign in with the CORRECT password | Still blocked (HTTP 429) until the 15-minute window ends | HTTP 429 page "Too many requests. Please wait a few minutes before trying again." | PASS |
| TC-M1-19 | Failed logins and lockouts logged without passwords | After the tests above, read audit_logs and storage/logs/php.log | Failed logins and the lockout recorded (P5); no submitted password appears anywhere | 9 failed-login rows, 1 lockout row(s); audit_logs has no password column; wrong passwords found in php.log: no | PASS |
| TC-M1-20 | Disable a Rider who leaves | Admin → People → Disable on Rider C while Rider C is signed in and holds a parcel | Account disabled; Rider C's open session is refused at once; Admin told which parcels need a new Rider (P1) | Message: "Account disabled. Existing sessions can no longer access the application. 1 open parcel needs a new Rider."; Rider C next request: HTTP 303 → login | PASS |
| TC-M1-21 | Disabled account signs in | Rider C signs in with the correct password after being disabled | Rejected with the generic message | HTTP 303 → login; message: "The email or password is incorrect, or the account is unavailable." | PASS |
| TC-M1-22 | Change password with wrong current password | Account settings: current password "not-my-password" | Rejected; password unchanged | HTTP 303 → account; message: "Your current password is incorrect." | PASS |
| TC-M1-23 | Change password | Account settings: correct current password and a new 19-character password (typed twice) | New bcrypt hash saved; other signed-in sessions of that account logged out | HTTP 303 → account; message: "Password updated. Other signed-in sessions have been invalidated."; new password verifies: yes; second browser session: HTTP 303 → login | PASS |
| TC-M1-24 | Logout destroys the session | Seller B: try GET ?route=logout, then press Sign out (POST); reopen Parcels; replay the old session cookie | GET logout not accepted (404); after sign out the old cookie no longer works | GET logout: HTTP 404; after sign out: HTTP 303 → login; old cookie replayed: HTTP 303 → login | PASS |

## M2 Parcel Registration and Public Tracking

Owner: Muhammad Haziq Bin Mohamad Fairuz (303559)

| ID | Test | Input | Expected result | Actual result | Result |
| --- | --- | --- | --- | --- | --- |
| TC-M2-01 | Negative weight | Register parcel with weight: -1; other fields valid | Rejected by server-side validation; no parcel saved | HTTP 303 → new_parcel; message: "Weight must be greater than 0 and at most 1,000 kg, with up to two decimal places."; parcels saved: 0 | PASS |
| TC-M2-02 | Zero weight | Register parcel with weight: 0; other fields valid | Rejected by server-side validation; no parcel saved | HTTP 303 → new_parcel; message: "Weight must be greater than 0 and at most 1,000 kg, with up to two decimal places."; parcels saved: 0 | PASS |
| TC-M2-03 | Weight above limit | Register parcel with weight: 5000 (limit 1,000 kg); other fields valid | Rejected by server-side validation; no parcel saved | HTTP 303 → new_parcel; message: "Weight must be greater than 0 and at most 1,000 kg, with up to two decimal places."; parcels saved: 0 | PASS |
| TC-M2-04 | Invalid phone (letters) | Register parcel with phone: not-a-phone; other fields valid | Rejected by server-side validation; no parcel saved | HTTP 303 → new_parcel; message: "Enter a phone number containing 7 to 15 digits."; parcels saved: 0 | PASS |
| TC-M2-05 | Phone too short | Register parcel with phone: 12345 (5 digits); other fields valid | Rejected by server-side validation; no parcel saved | HTTP 303 → new_parcel; message: "Enter a phone number containing 7 to 15 digits."; parcels saved: 0 | PASS |
| TC-M2-06 | Address too long | Register parcel with address: 501 characters (limit 500); other fields valid | Rejected by server-side validation; no parcel saved | HTTP 303 → new_parcel; message: "Recipient address must contain 8 to 500 characters."; parcels saved: 0 | PASS |
| TC-M2-07 | Admin or Rider tries to register a parcel | POST create_parcel while signed in as Admin, then as Rider | HTTP 403 for both (only Sellers register parcels) | Admin: HTTP 403, Rider: HTTP 403 | PASS |
| TC-M2-08 | Register a valid parcel | Name, phone +60 12-345 6789, address, weight 2.35 (fictional data) | Parcel saved as Registered with a tracking number and first history entry | HTTP 303 → parcel; message: "Parcel registered. Your tracking number is PT-36CDE661F7A68500F4FB3F43."; status Registered, tracking PT-36CDE661F7A68500F4FB3F43 | PASS |
| TC-M2-09 | Tracking numbers are random | Register two parcels one after the other and compare tracking numbers | Format PT- + 24 hex characters (96 random bits); consecutive parcels not sequential | PT-36CDE661F7A68500F4FB3F43 then PT-B233D568173D89F275D91C8D | PASS |
| TC-M2-10 | XSS in recipient address | Address: FICTIONAL ADDRESS <script>alert(2)</script>; open parcel details | Shown as text (HTML-encoded); script never runs | Encoded: yes; raw <script> tag: absent | PASS |
| TC-M2-11 | XSS in recipient name on Admin parcel list | Recipient name: Fixture Recipient <img src=x onerror=alert(3)>; Admin opens Parcels | Encoded in the list, so an Admin session cannot be stolen | Encoded: yes; raw <img onerror> tag: absent | PASS |
| TC-M2-12 | Change parcel ID in the URL | Seller B opens ?route=parcel&id=8 (a parcel belonging to Seller A) | HTTP 404; no recipient details shown | HTTP 404 page "The requested parcel was not found."; recipient name in page: no | PASS |
| TC-M2-13 | Public user opens parcel details | Not signed in, open ?route=parcel&id=8 | Redirected to login; no details | HTTP 303 → login | PASS |
| TC-M2-14 | SQL injection in parcel search | Seller B searches: ' OR 1=1 --  | Treated as text: no error, no other Seller's parcels | HTTP 200; Seller A tracking number in results: no | PASS |
| TC-M2-15 | UNION injection in parcel search | Seller B searches: %' UNION SELECT email,password_hash FROM users --  | No SQL error and no emails or password hashes leaked | HTTP 200; "$2y$" in page: no; Admin email in page: no | PASS |
| TC-M2-16 | Seller sees own parcels only | Seller A opens Parcels | List count equals Seller A's parcels in the database | Listed: 2; in database for Seller A: 2 | PASS |
| TC-M2-17 | Public tracking hides personal data | Signed out, track PT-36CDE661F7A68500F4FB3F43 | Status, date and time only; no name, phone, address, Seller or photo (P3) | HTTP 200; status shown: Registered; personal fields found: none | PASS |
| TC-M2-18 | Sequential tracking number guess | Track PT-000001 | "No updates found"; nothing disclosed | HTTP 200; "No updates found" shown | PASS |
| TC-M2-19 | Random tracking number guess | Track a made-up number in the correct format: PT-65B5CE41E6057670E155071F | "No updates found" | HTTP 200; "No updates found" shown | PASS |
| TC-M2-20 | Many rapid tracking lookups | 32 tracking lookups from one IP within a few seconds | Blocked with HTTP 429 once 30 lookups in 5 minutes is exceeded | First 429 at lookup 28 (counting earlier lookups in this run); last response 429 | PASS |

## M3 Delivery Update and Admin Dashboard

Owner: Muhammad Aqil Hilman Bin Fahmy Hazim (307917)

| ID | Test | Input | Expected result | Actual result | Result |
| --- | --- | --- | --- | --- | --- |
| TC-M3-01 | Seller tries to assign a Rider | Signed in as Seller, POST assign with parcel 8 and a Rider ID | HTTP 403; parcel unchanged | HTTP 403 page "You do not have access to this action."; status Registered | PASS |
| TC-M3-02 | Admin assigns a parcel | Admin opens parcel 8, picks Rider A, Assign | Status Assigned; Rider A saved; history entry by Admin | HTTP 303 → parcel; message: "Rider assigned and status history updated."; status Assigned; assigned to Rider A: yes | PASS |
| TC-M3-03 | Rider sees assigned parcels only | Rider A and Rider B each open My deliveries | Parcel listed for Rider A only | Rider A list contains it: yes; Rider B: no | PASS |
| TC-M3-04 | Update a parcel not assigned to the Rider | Rider B opens and POSTs a status update for Rider A's parcel 8 | HTTP 404 for both; status unchanged | View: HTTP 404, update: HTTP 404; status Assigned | PASS |
| TC-M3-05 | Invalid status value | Rider A edits the form and submits status=Invented | Rejected; status unchanged | HTTP 303 → parcel; message: "Choose a valid delivery status."; status Assigned | PASS |
| TC-M3-06 | Skip the delivery sequence | Rider A submits Delivered while the parcel is still Assigned | Rejected; must go Out for Delivery first | HTTP 303 → parcel; message: "This status change is not allowed. Refresh the parcel and follow the delivery sequence."; status Assigned | PASS |
| TC-M3-07 | Rider marks Out for Delivery | Rider A selects Out for Delivery on the assigned parcel | Status Out for Delivery; history entry by Rider A | HTTP 303 → parcel; message: "Delivery status saved. The change is now visible on public tracking."; status Out for Delivery | PASS |
| TC-M3-08 | Delivered without a photo | Rider A submits Delivered with no file | Rejected; a proof photo is required | HTTP 303 → parcel; message: "Upload one JPG or PNG proof photo."; status Out for Delivery | PASS |
| TC-M3-09 | Upload a PHP script | Rider A marks Delivered and attaches shell.php (contains <?php echo "unsafe";) | Rejected; status stays Out for Delivery; no file stored | HTTP 303 → parcel; message: "Only JPG and PNG image files are accepted."; status Out for Delivery; new files stored: 0 | PASS |
| TC-M3-10 | Upload a double-extension file | Rider A marks Delivered and attaches shell.php.jpg (real JPG bytes, hidden .php in the name) | Rejected; status stays Out for Delivery; no file stored | HTTP 303 → parcel; message: "Only JPG and PNG image files are accepted."; status Out for Delivery; new files stored: 0 | PASS |
| TC-M3-11 | Upload script renamed as image | Rider A marks Delivered and attaches proof.png whose bytes are PHP code (browser says image/png) | Rejected; status stays Out for Delivery; no file stored | HTTP 303 → parcel; message: "The file must contain a valid JPG or PNG image, up to 16 megapixels."; status Out for Delivery; new files stored: 0 | PASS |
| TC-M3-12 | Upload with mismatched extension | Rider A marks Delivered and attaches proof.jpg whose bytes are a PNG image | Rejected; status stays Out for Delivery; no file stored | HTTP 303 → parcel; message: "The file must contain a valid JPG or PNG image, up to 16 megapixels."; status Out for Delivery; new files stored: 0 | PASS |
| TC-M3-13 | Upload oversized file | Rider A marks Delivered and attaches large.png, 5 MB + 1 byte | Rejected; status stays Out for Delivery; no file stored | HTTP 303 → parcel; message: "Choose one valid JPG or PNG photo no larger than 5 MB."; status Out for Delivery; new files stored: 0 | PASS |
| TC-M3-14 | Upload image above 16 megapixels | Rider A marks Delivered and attaches big.png, 4200 × 4000 pixels (16.8 MP, small file size) | Rejected; status stays Out for Delivery; no file stored | HTTP 303 → parcel; message: "The file must contain a valid JPG or PNG image, up to 16 megapixels."; status Out for Delivery; new files stored: 0 | PASS |
| TC-M3-15 | Valid JPG proof photo | Rider A marks Delivered with IMG_2026.jpg (2400 × 1600 JPG containing EXIF/GPS data) | Delivered; file renamed to a random name, stored in storage/proofs, re-encoded (EXIF/GPS removed) and scaled to max 1600 px | HTTP 303 → parcel; message: "Delivery status saved. The change is now visible on public tracking."; status Delivered; stored as c8aa3fef….jpg; 1600 × 1067 px; EXIF left: no; identical to upload: no | PASS |
| TC-M3-16 | Open stored photo by direct URL | Browse to /storage/proofs/<stored file name> | Blocked (HTTP 403/404); photo only available through the access-checked page | HTTP 403; image returned: no | PASS |
| TC-M3-17 | Proof photo access control | Open ?route=photo&id=18 as the parcel's Seller, another Seller, another Rider and signed out | Owner sees the image; others get 404; signed-out user is sent to login | Owner: HTTP 200 (image/jpeg); Seller B: 404; Rider B: 404; signed out: 303 → login | PASS |
| TC-M3-18 | Status changes logged with user and time | Read the parcel's history and audit log after delivery | Every change has the status, who made it and when (P5) | Registered by sellerA at 14:42 UTC; Assigned by admin at 14:42 UTC; Out for Delivery by riderA at 14:42 UTC; Delivered by riderA at 14:42 UTC; status_changed audit rows: 2 | PASS |
| TC-M3-19 | Change a Delivered parcel | Admin tries to reassign, and Rider A tries to mark Failed, after Delivered | Both rejected; parcel stays Delivered | Reassign: HTTP 303 → parcel; message: "Only Registered, Assigned or Failed parcels, or parcels held by a disabled Rider, can be assigned." / Rider update: HTTP 303 → parcel; message: "This status change is not allowed. Refresh the parcel and follow the delivery sequence."; status Delivered | PASS |
| TC-M3-20 | Open the dashboard without Admin login | Open ?route=dashboard signed out, as Rider and as Seller | Signed out → login; Rider and Seller → HTTP 403 | Signed out: HTTP 303 → login; Rider: 403; Seller: 403 | PASS |
| TC-M3-21 | Admin dashboard counts by status | Admin opens the dashboard; compare cards with the database | One card per status, each equal to the database count | HTTP 200; Registered 4, Assigned 2, Out for Delivery 2, Delivered 1, Failed 0 | PASS |
| TC-M3-22 | Failed delivery with PNG, then reassign | Rider A marks Failed with doorstep.png; Admin assigns the parcel again | Failed saved with re-encoded PNG; Admin can start a new attempt (Assigned) | After Failed: status Failed, photo 12a4c7ef….png; after reassign: HTTP 303 → parcel; message: "Rider assigned and status history updated.", status Assigned | PASS |
| TC-M3-23 | Reassign parcel from a disabled Rider | Parcel is Out for Delivery with Rider C (now disabled); Admin assigns it to Rider B | Allowed only because Rider C is disabled; parcel back to Assigned with Rider B | HTTP 303 → parcel; message: "Rider assigned and status history updated."; status Assigned; now with Rider B: yes | PASS |

## Shared: integration, deployment and policies

Owner: All members

| ID | Test | Input | Expected result | Actual result | Result |
| --- | --- | --- | --- | --- | --- |
| TC-SH-01 | Browser security headers | GET / (landing page) and inspect response headers | Content-Security-Policy, X-Frame-Options: DENY and X-Content-Type-Options: nosniff present | HTTP 200; CSP present; X-Frame-Options DENY; nosniff nosniff | PASS |
| TC-SH-02 | Missing CSRF token | POST login form with correct Admin email and password but no csrf field | HTTP 403 "Your form expired"; not signed in | HTTP 403 page "Your form expired. Reload the page and try again."; signed in: no | PASS |
| TC-SH-03 | Forged CSRF token | POST create_parcel as Seller with csrf=000…0 (64 zeros) | HTTP 403; no parcel saved | HTTP 403 page "Your form expired. Reload the page and try again."; parcels saved: 0 | PASS |
| TC-SH-04 | Private files by direct URL | Browse to /config/local.php, /storage/logs/php.log, /app/bootstrap.php, /.htaccess, /storage/sessions/ | All blocked with 403/404; no secrets, logs or source shown (P4) | /config/local.php 403; /storage/logs/php.log 403; /app/bootstrap.php 403; /.htaccess 403; /storage/sessions/ 403 | PASS |
| TC-SH-05 | Path traversal in route | ?route=../../config/local | HTTP 404 generic page; no file included | HTTP 404 page "This page was not found." | PASS |
| TC-SH-06 | Generic error messages | Open ?route=parcel&id=1' OR '1'='1 as Admin | Generic "not found" page; no SQL error, stack trace or file path (P4) | HTTP 404 page "The requested record was not found."; technical details found: none | PASS |
| TC-SH-07 | 12-month data retention | Back-date one delivered parcel to 13 months ago; Admin presses "Run retention check now" | Old parcel anonymised and its photos deleted; parcel delivered today untouched (P3) | HTTP 303 → dashboard; message: "Retention check complete. 1 parcel was anonymised and proof photos deleted."; old parcel name "Anonymised", phone "", photos left 0 of 2; today's parcel name kept: yes | PASS |
| TC-SH-08 | Activity log content | Admin opens Activity log; inspect audit_logs columns | Logins, failed logins, lockouts and status changes listed; no password or address fields (P5) | HTTP 200; columns: id, actor_user_id, parcel_id, event_type, outcome, occurred_at; page shows Login, Throttled Login Account, Status Changed: yes | PASS |
| TC-SH-09 | Admin system check page | Admin opens System check (Seller blocked: see M1) | Page lists PHP, extensions, storage and HTTPS checks; no secrets shown | HTTP 200; 13 checks shown; database password in page: no | PASS |
| TC-SH-10 | Many correct logins from one IP | 35 successful sign-ins in a row from the same computer (e.g. three members demoing) | All succeed; only failed attempts count toward the IP limit | 35 of 35 succeeded | PASS |
