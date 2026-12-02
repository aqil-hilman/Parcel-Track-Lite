<?php
declare(strict_types=1);
// ParcelTrack Lite security test suite: real HTTP requests against a LOCAL copy of the site.
// Records ID, input, expected result and actual result for every test, organised by module (rubric criterion 3).
// Uses temporary fictional fixtures only and removes them afterwards. P4: fixture passwords are random per run.
// InfinityFree blocks command-line HTTP clients, so on the live site the same cases are run by hand in a browser.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
ini_set('memory_limit', '512M');
require dirname(__DIR__) . '/app/bootstrap.php';

const OWNERS = [
    'M1' => 'Muhammad Azfar Muiz Bin Ahmad Mahdzir',
    'M2' => 'Muhammad Haziq Bin Mohamad Fairuz (303559)',
    'M3' => 'Muhammad Aqil Hilman Bin Fahmy Hazim (307917)',
    'Shared' => 'All members',
];
const MODULE_TITLES = [
    'M1' => 'M1 Login and User Management', 'M2' => 'M2 Parcel Registration and Public Tracking',
    'M3' => 'M3 Delivery Update and Admin Dashboard', 'Shared' => 'Shared: integration, deployment and policies',
];

$siteRoot = rtrim($argv[1] ?? 'http://localhost/parceltrack', '/');
$base = $siteRoot . '/index.php';
if (!in_array(parse_url($base, PHP_URL_HOST), ['localhost', '127.0.0.1'], true)) {
    fwrite(STDERR, "This fixture-changing suite may only run against localhost.\n"); exit(1);
}
$tag = 'test' . bin2hex(random_bytes(5));
$password = 'Fx-' . bin2hex(random_bytes(6)) . '-Qz9';
$ids = []; $registeredId = null; $jars = []; $temporaryFiles = []; $results = []; $sessions = []; $counters = [];
$auditStart = (int) query('SELECT COALESCE(MAX(id),0) FROM audit_logs')->fetchColumn();

function record(string $module, string $test, string $input, string $expected, string $actual, bool $passed): void
{
    global $results, $counters;
    $counters[$module] = ($counters[$module] ?? 0) + 1;
    $id = 'TC-' . ($module === 'Shared' ? 'SH' : $module) . '-' . str_pad((string) $counters[$module], 2, '0', STR_PAD_LEFT);
    $results[] = compact('module', 'id', 'test', 'input', 'expected', 'actual') + ['result' => $passed ? 'PASS' : 'FAIL'];
    echo ($passed ? 'PASS' : 'FAIL') . " $id $test\n";
}
function client(string $key, string $route, array $data = [], bool $postRequest = false, ?string $rawUrl = null, ?string $cookie = null): array
{
    global $base, $jars, $tag;
    if (!isset($jars[$key])) { $jars[$key] = sys_get_temp_dir() . '/parceltrack-' . $tag . '-' . $key . '.cookies'; }
    $url = $rawUrl ?? ($base . '?' . http_build_query(['route' => $route] + (!$postRequest ? $data : [])));
    $handle = curl_init($url);
    $headers = []; $cookies = [];
    curl_setopt_array($handle, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 30,
        CURLOPT_HEADERFUNCTION => function ($handle, $line) use (&$headers, &$cookies) {
            $parts = explode(':', $line, 2);
            if (count($parts) === 2) {
                $name = strtolower(trim($parts[0]));
                $headers[$name] = trim($parts[1]);
                if ($name === 'set-cookie') { $cookies[] = trim($parts[1]); }
            }
            return strlen($line);
        }]);
    if ($cookie !== null) { curl_setopt($handle, CURLOPT_COOKIE, $cookie); }
    else { curl_setopt_array($handle, [CURLOPT_COOKIEFILE => $jars[$key], CURLOPT_COOKIEJAR => $jars[$key]]); }
    if ($postRequest) {
        curl_setopt($handle, CURLOPT_POST, true);
        $multipart = false;
        foreach ($data as $value) { if ($value instanceof CURLFile) { $multipart = true; } }
        curl_setopt($handle, CURLOPT_POSTFIELDS, $multipart ? $data : http_build_query($data));
    }
    $body = curl_exec($handle);
    if ($body === false) { throw new RuntimeException('Local HTTP request failed: ' . curl_error($handle)); }
    $code = curl_getinfo($handle, CURLINFO_HTTP_CODE);
    curl_close($handle);
    return ['code' => $code, 'body' => $body, 'headers' => $headers, 'cookies' => $cookies];
}
function raw(string $key, string $path): array { global $siteRoot; return client($key, '', [], false, $siteRoot . $path); }
function token(string $client, string $route = 'account', array $params = []): string
{
    $response = client($client, $route, $params);
    if (!preg_match('/name="csrf" value="([a-f0-9]{64})"/', $response['body'], $match)) {
        throw new RuntimeException("No CSRF token on $route for $client (HTTP {$response['code']}).");
    }
    return $match[1];
}
function sign_in(string $key, string $email, string $password): array
{
    return client($key, 'login', ['csrf' => token($key, 'login'), 'email' => $email, 'password' => $password], true);
}
function form_result(string $key, string $route, array $data, string $tokenRoute = 'account'): array
{
    return client($key, $route, ['csrf' => token($key, $tokenRoute)] + $data, true);
}
function route_of(array $response): string
{
    parse_str((string) parse_url($response['headers']['location'] ?? '', PHP_URL_QUERY), $query);
    return (string) ($query['route'] ?? '');
}
/** Follows a redirect and returns the message shown to the user (flash alert), or ''. */
function flash_of(string $key, array $response): string
{
    global $siteRoot;
    $location = $response['headers']['location'] ?? '';
    if ($location === '') { return ''; }
    $scheme = parse_url($siteRoot, PHP_URL_SCHEME) . '://' . parse_url($siteRoot, PHP_URL_HOST) . (parse_url($siteRoot, PHP_URL_PORT) ? ':' . parse_url($siteRoot, PHP_URL_PORT) : '');
    $next = client($key, '', [], false, str_starts_with($location, 'http') ? $location : $scheme . $location);
    return preg_match('/<div class="alert [a-z]+" role="[a-z]+">(.*?)<\/div>/s', $next['body'], $match)
        ? html_entity_decode(strip_tags($match[1]), ENT_QUOTES, 'UTF-8') : '';
}
function outcome(string $key, array $response): string
{
    $text = 'HTTP ' . $response['code'];
    if (route_of($response) !== '') { $text .= ' → ' . route_of($response); }
    $message = flash_of($key, $response);
    return $message !== '' ? $text . '; message: "' . $message . '"' : $text;
}
function error_title(array $response): string
{
    return preg_match('/<h1>(.*?)<\/h1>\s*<p>(.*?)<\/p>/s', $response['body'], $m) ? 'HTTP ' . $response['code'] . ' page "' . html_entity_decode(strip_tags($m[2]), ENT_QUOTES, 'UTF-8') . '"' : 'HTTP ' . $response['code'];
}
function status_of(int $id): string { return (string) query('SELECT current_status FROM parcels WHERE id=?', [$id])->fetchColumn(); }
function session_cookie(array $response): ?string
{
    foreach ($response['cookies'] as $cookie) {
        if (preg_match('/^parceltrack_session=([^;]+)/', $cookie, $m) && $m[1] !== 'deleted') { return $m[1]; }
    }
    return null;
}
function jar_session(string $key): ?string
{
    global $jars;
    return preg_match('/parceltrack_session\s+([^\s]+)/', (string) @file_get_contents($jars[$key]), $m) ? $m[1] : null;
}

try {
    foreach (['admin', 'sellerA', 'sellerB', 'riderA', 'riderB', 'riderC', 'lockout'] as $key) {
        $role = str_starts_with($key, 'seller') || $key === 'lockout' ? 'seller' : (str_starts_with($key, 'rider') ? 'rider' : 'admin');
        $email = strtolower($key) . '-' . $tag . '@example.com';
        query('INSERT INTO users(fullname,email,password_hash,role) VALUES (?,?,?,?)', ['Fixture ' . $key, $email, password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]), $role]);
        $ids[$key] = (int) db()->lastInsertId();
        $sessions[$key] = $email;
    }

    // ---------------- Shared: headers and CSRF ----------------
    $welcome = client('guest', 'welcome');
    $h = $welcome['headers'];
    record('Shared', 'Browser security headers', 'GET / (landing page) and inspect response headers',
        'Content-Security-Policy, X-Frame-Options: DENY and X-Content-Type-Options: nosniff present',
        'HTTP ' . $welcome['code'] . '; CSP ' . (isset($h['content-security-policy']) ? 'present' : 'missing') . '; X-Frame-Options ' . ($h['x-frame-options'] ?? 'missing') . '; nosniff ' . ($h['x-content-type-options'] ?? 'missing'),
        $welcome['code'] === 200 && isset($h['content-security-policy']) && ($h['x-frame-options'] ?? '') === 'DENY' && ($h['x-content-type-options'] ?? '') === 'nosniff');
    $csrf = client('guest', 'login', ['email' => $sessions['admin'], 'password' => $password], true);
    record('Shared', 'Missing CSRF token', 'POST login form with correct Admin email and password but no csrf field',
        'HTTP 403 "Your form expired"; not signed in', error_title($csrf) . '; signed in: ' . (client('guest', 'dashboard')['code'] === 200 ? 'yes' : 'no'),
        $csrf['code'] === 403 && client('guest', 'dashboard')['code'] === 303);

    // ---------------- M1: authentication ----------------
    $injection = sign_in('injection', "' OR '1'='1' -- ", 'anything');
    record('M1', 'SQL injection in login email', "email: ' OR '1'='1' -- ; password: anything",
        'Login rejected with generic message; no session', outcome('injection', $injection),
        $injection['code'] === 303 && route_of($injection) === 'login');
    $injection2 = sign_in('injection2', $sessions['sellerA'], "' OR '1'='1");
    record('M1', 'SQL injection in password', "email: a real Seller account; password: ' OR '1'='1",
        'Login rejected; password is only compared with password_verify()', outcome('injection2', $injection2),
        $injection2['code'] === 303 && route_of($injection2) === 'login');
    $unknown = flash_of('enum1', sign_in('enum1', 'nobody-' . $tag . '@example.com', 'Wrong-Pass-123'));
    $wrong = flash_of('enum2', sign_in('enum2', $sessions['sellerA'], 'Wrong-Pass-123'));
    record('M1', 'Same message for unknown email and wrong password', 'Sign in with (a) an email that does not exist, (b) a real email with a wrong password',
        'Both show the same generic message (no account enumeration)', 'Unknown email: "' . $unknown . '" | Wrong password: "' . $wrong . '"',
        $unknown !== '' && $unknown === $wrong);
    $roles = [];
    foreach (['admin', 'sellerA', 'riderA', 'sellerB', 'riderB', 'riderC'] as $key) {
        $login = sign_in($key, $sessions[$key], $password);
        if ($login['code'] !== 303 || route_of($login) !== 'home') { throw new RuntimeException('Valid login failed for ' . $key); }
        $landing = client($key, 'home');
        $roles[$key] = route_of($landing);
    }
    record('M1', 'Valid login for Admin, Seller and Rider', 'Correct email and password for one account of each role',
        'Signed in; Admin lands on dashboard, Seller and Rider on parcels', 'Admin → ' . $roles['admin'] . ', Seller → ' . $roles['sellerA'] . ', Rider → ' . $roles['riderA'],
        $roles['admin'] === 'dashboard' && $roles['sellerA'] === 'parcels' && $roles['riderA'] === 'parcels');
    $beforeLogin = client('renewal', 'login');
    preg_match('/name="csrf" value="([a-f0-9]{64})"/', $beforeLogin['body'], $renewalToken);
    $afterLogin = client('renewal', 'login', ['csrf' => $renewalToken[1], 'email' => $sessions['sellerA'], 'password' => $password], true);
    $before = session_cookie($beforeLogin); $after = session_cookie($afterLogin);
    record('M1', 'Session ID regenerated on login', 'Compare the session cookie before and after a successful login',
        'A new session ID is issued at login (session fixation prevented)', 'Before: ' . substr((string) $before, 0, 6) . '…, after: ' . substr((string) $after, 0, 6) . '… (' . ($before && $after && $before !== $after ? 'different' : 'same') . ')',
        $before && $after && $before !== $after);
    $cookieLine = '';
    foreach ($afterLogin['cookies'] as $line) { if (str_starts_with($line, 'parceltrack_session=')) { $cookieLine = $line; } }
    record('M1', 'Session cookie flags', 'Inspect the Set-Cookie header after login',
        'HttpOnly and SameSite=Lax set (Secure is added automatically on HTTPS)', preg_replace('/=[^;]+;/', '=…;', $cookieLine, 1),
        stripos($cookieLine, 'httponly') !== false && stripos($cookieLine, 'samesite=lax') !== false);
    $hash = (string) query('SELECT password_hash FROM users WHERE id=?', [$ids['sellerA']])->fetchColumn();
    record('M1', 'Password stored as bcrypt hash', 'Read the users.password_hash column for a test account (database, privately)',
        'bcrypt hash ($2y$, cost 12); plaintext password not stored', 'Stored value starts "' . substr($hash, 0, 7) . '…", length ' . strlen($hash) . '; equals plaintext: ' . ($hash === $password ? 'yes' : 'no'),
        password_get_info($hash)['algoName'] === 'bcrypt' && str_starts_with($hash, '$2y$12$') && $hash !== $password);
    $pages = [];
    foreach (['users', 'logs', 'system'] as $page) { $pages[$page] = client('sellerA', $page)['code']; }
    record('M1', 'Seller opens Admin pages by URL', 'Signed in as Seller, open ?route=users, ?route=logs and ?route=system directly',
        'HTTP 403 for each (role checked on the server, not just hidden in the menu)', 'users: ' . $pages['users'] . ', logs: ' . $pages['logs'] . ', system: ' . $pages['system'],
        $pages === ['users' => 403, 'logs' => 403, 'system' => 403]);
    $riderPeople = client('riderA', 'users');
    record('M1', 'Rider opens user management', 'Signed in as Rider, open ?route=users', 'HTTP 403', error_title($riderPeople), $riderPeople['code'] === 403);
    $registrationEmail = 'registered-' . $tag . '@example.com';
    $count = fn() => (int) query('SELECT COUNT(*) FROM users WHERE email=?', [$registrationEmail])->fetchColumn();
    $short = form_result('registration', 'register', ['fullname' => 'Fixture Registration', 'email' => $registrationEmail, 'password' => 'short', 'password_confirm' => 'short'], 'register');
    record('M1', 'Short password at registration', 'Seller registration with password "short" (5 characters)',
        'Rejected by the server (P2: at least 10 characters); no account created', outcome('registration', $short) . '; accounts created: ' . $count(),
        $short['code'] === 303 && route_of($short) === 'register' && $count() === 0);
    $common = form_result('registration', 'register', ['fullname' => 'Fixture Registration', 'email' => $registrationEmail, 'password' => 'Password@123', 'password_confirm' => 'Password@123'], 'register');
    record('M1', 'Common password at registration', 'Seller registration with password "Password@123"',
        'Rejected as too common (P2); no account created', outcome('registration', $common) . '; accounts created: ' . $count(),
        $common['code'] === 303 && route_of($common) === 'register' && $count() === 0);
    $personal = form_result('registration', 'register', ['fullname' => 'Fixture Registration', 'email' => $registrationEmail, 'password' => 'Registered-' . $tag . '!', 'password_confirm' => 'Registered-' . $tag . '!'], 'register');
    record('M1', 'Password containing own email', 'Seller registration where the password contains the email name, e.g. "Registered-test…!"',
        'Rejected (P2: unique, not built from personal details); no account created', outcome('registration', $personal) . '; accounts created: ' . $count(),
        $personal['code'] === 303 && route_of($personal) === 'register' && $count() === 0);
    $registration = form_result('registration', 'register', ['fullname' => '<script>alert(1)</script>', 'email' => $registrationEmail, 'password' => $password, 'password_confirm' => $password, 'role' => 'admin', 'type' => '1'], 'register');
    $registered = query('SELECT id,role FROM users WHERE email=?', [$registrationEmail])->fetch();
    $registeredId = $registered ? (int) $registered['id'] : null;
    record('M1', 'Role tampering at registration', 'Seller registration with extra fields role=admin and type=1 added (browser dev tools)',
        'Account created as Seller only; extra fields ignored', outcome('registration', $registration) . '; stored role: ' . ($registered['role'] ?? 'none'),
        $registered && $registered['role'] === 'seller');
    $adminUsers = client('admin', 'users');
    $encoded = str_contains($adminUsers['body'], '&lt;script&gt;alert(1)&lt;/script&gt;'); $rawScript = str_contains($adminUsers['body'], '<script>alert(1)</script>');
    record('M1', 'Script in name field', 'Full name: <script>alert(1)</script>; Admin then opens People',
        'Name displayed as text (HTML-encoded); script never runs', 'People page contains encoded text: ' . ($encoded ? 'yes' : 'no') . '; raw <script> tag: ' . ($rawScript ? 'present' : 'absent'),
        $encoded && !$rawScript);
    $createRiderEmail = 'newrider-' . $tag . '@example.com';
    $riderCreate = form_result('admin', 'create_rider', ['fullname' => 'Fixture New Rider', 'email' => $createRiderEmail, 'password' => $password, 'password_confirm' => $password]);
    $createdRider = query('SELECT id,role FROM users WHERE email=?', [$createRiderEmail])->fetch();
    if ($createdRider) { $ids['newRider'] = (int) $createdRider['id']; }
    record('M1', 'Admin creates Rider account', 'Admin → People → Create Rider with a valid name, email and 10+ character password',
        'Rider account saved with role rider', outcome('admin', $riderCreate) . '; stored role: ' . ($createdRider['role'] ?? 'none'),
        $createdRider && $createdRider['role'] === 'rider');
    $sellerCreate = form_result('sellerA', 'create_rider', ['fullname' => 'Blocked', 'email' => 'blocked-' . $tag . '@example.com', 'password' => $password, 'password_confirm' => $password]);
    record('M1', 'Seller tries to create a Rider', 'Signed in as Seller, POST the create_rider form', 'HTTP 403; no account', error_title($sellerCreate), $sellerCreate['code'] === 403);
    $codes = [];
    for ($attempt = 0; $attempt < 6; $attempt++) { $blocked = sign_in('lockout', $sessions['lockout'], 'wrong-password-' . $attempt); $codes[] = $blocked['code']; }
    record('M1', 'Repeated wrong passwords', 'Six wrong passwords in a row for the same account within 15 minutes',
        'Attempts 1–5 rejected normally; attempt 6 blocked with HTTP 429', 'Responses: ' . implode(', ', $codes),
        array_slice($codes, 0, 5) === [303, 303, 303, 303, 303] && $codes[5] === 429);
    $correctWhileLocked = sign_in('lockout', $sessions['lockout'], $password);
    record('M1', 'Correct password during lockout', 'Immediately after the lockout, sign in with the CORRECT password',
        'Still blocked (HTTP 429) until the 15-minute window ends', error_title($correctWhileLocked), $correctWhileLocked['code'] === 429);
    $throttleRows = (int) query("SELECT COUNT(*) FROM audit_logs WHERE id>? AND event_type='throttled_login_account' AND outcome='blocked'", [$auditStart])->fetchColumn();
    $failedRows = (int) query("SELECT COUNT(*) FROM audit_logs WHERE id>? AND event_type='login' AND outcome='failed'", [$auditStart])->fetchColumn();
    $logText = (string) @file_get_contents(APP_ROOT . '/storage/logs/php.log');
    record('M1', 'Failed logins and lockouts logged without passwords', 'After the tests above, read audit_logs and storage/logs/php.log',
        'Failed logins and the lockout recorded (P5); no submitted password appears anywhere', "$failedRows failed-login rows, $throttleRows lockout row(s); audit_logs has no password column; wrong passwords found in php.log: " . (str_contains($logText, 'wrong-password-') ? 'yes' : 'no'),
        $failedRows >= 5 && $throttleRows === 1 && !str_contains($logText, 'wrong-password-'));

    // ---------------- M2: parcel registration ----------------
    $parcelInput = ['recipient_name' => 'Fixture Recipient <img src=x onerror=alert(3)>', 'recipient_phone' => '+60 12-345 6789', 'recipient_address' => 'FICTIONAL ADDRESS <script>alert(2)</script>', 'weight' => '2.35'];
    $sellerParcels = fn(string $key = 'sellerA') => (int) query('SELECT COUNT(*) FROM parcels WHERE seller_id=?', [$ids[$key]])->fetchColumn();
    foreach ([['weight' => '-1', 'Negative weight', 'weight: -1'], ['weight' => '0', 'Zero weight', 'weight: 0'], ['weight' => '5000', 'Weight above limit', 'weight: 5000 (limit 1,000 kg)'],
              ['recipient_phone' => 'not-a-phone', 'Invalid phone (letters)', 'phone: not-a-phone'], ['recipient_phone' => '12345', 'Phone too short', 'phone: 12345 (5 digits)'],
              ['recipient_address' => str_repeat('A', 501), 'Address too long', 'address: 501 characters (limit 500)']] as $case) {
        $title = $case[0]; $input = $case[1]; unset($case[0], $case[1]);
        $response = form_result('sellerA', 'create_parcel', array_merge($parcelInput, $case));
        record('M2', $title, 'Register parcel with ' . $input . '; other fields valid',
            'Rejected by server-side validation; no parcel saved', outcome('sellerA', $response) . '; parcels saved: ' . $sellerParcels(),
            $response['code'] === 303 && route_of($response) === 'new_parcel' && $sellerParcels() === 0);
    }
    $adminParcel = form_result('admin', 'create_parcel', $parcelInput);
    $riderParcel = form_result('riderA', 'create_parcel', $parcelInput);
    record('M2', 'Admin or Rider tries to register a parcel', 'POST create_parcel while signed in as Admin, then as Rider',
        'HTTP 403 for both (only Sellers register parcels)', 'Admin: HTTP ' . $adminParcel['code'] . ', Rider: HTTP ' . $riderParcel['code'],
        $adminParcel['code'] === 403 && $riderParcel['code'] === 403);
    $badToken = client('sellerA', 'create_parcel', ['csrf' => str_repeat('0', 64)] + $parcelInput, true);
    record('Shared', 'Forged CSRF token', 'POST create_parcel as Seller with csrf=000…0 (64 zeros)',
        'HTTP 403; no parcel saved', error_title($badToken) . '; parcels saved: ' . $sellerParcels(), $badToken['code'] === 403 && $sellerParcels() === 0);
    $created = form_result('sellerA', 'create_parcel', $parcelInput);
    $parcel = query('SELECT * FROM parcels WHERE seller_id=? ORDER BY id DESC LIMIT 1', [$ids['sellerA']])->fetch();
    if (!$parcel) { throw new RuntimeException('Valid parcel was not created.'); }
    $id = (int) $parcel['id'];
    record('M2', 'Register a valid parcel', 'Name, phone +60 12-345 6789, address, weight 2.35 (fictional data)',
        'Parcel saved as Registered with a tracking number and first history entry', outcome('sellerA', $created) . '; status ' . $parcel['current_status'] . ', tracking ' . $parcel['tracking_number'],
        $created['code'] === 303 && $parcel['current_status'] === 'Registered');
    form_result('sellerA', 'create_parcel', array_merge($parcelInput, ['recipient_name' => 'Second Fixture']));
    $second = (string) query('SELECT tracking_number FROM parcels WHERE seller_id=? ORDER BY id DESC LIMIT 1', [$ids['sellerA']])->fetchColumn();
    record('M2', 'Tracking numbers are random', 'Register two parcels one after the other and compare tracking numbers',
        'Format PT- + 24 hex characters (96 random bits); consecutive parcels not sequential', $parcel['tracking_number'] . ' then ' . $second,
        (bool) preg_match('/^PT-[A-F0-9]{24}$/D', $parcel['tracking_number']) && (bool) preg_match('/^PT-[A-F0-9]{24}$/D', $second)
        && abs(hexdec(substr($second, -6)) - hexdec(substr($parcel['tracking_number'], -6))) > 1);
    $details = client('sellerA', 'parcel', ['id' => $id]);
    $encodedAddress = str_contains($details['body'], '&lt;script&gt;alert(2)&lt;/script&gt;'); $rawAddress = str_contains($details['body'], '<script>alert(2)</script>');
    record('M2', 'XSS in recipient address', 'Address: FICTIONAL ADDRESS <script>alert(2)</script>; open parcel details',
        'Shown as text (HTML-encoded); script never runs', 'Encoded: ' . ($encodedAddress ? 'yes' : 'no') . '; raw <script> tag: ' . ($rawAddress ? 'present' : 'absent'),
        $encodedAddress && !$rawAddress);
    $adminList = client('admin', 'parcels');
    $encodedName = str_contains($adminList['body'], '&lt;img src=x onerror=alert(3)&gt;'); $rawName = str_contains($adminList['body'], '<img src=x onerror=alert(3)>');
    record('M2', 'XSS in recipient name on Admin parcel list', 'Recipient name: Fixture Recipient <img src=x onerror=alert(3)>; Admin opens Parcels',
        'Encoded in the list, so an Admin session cannot be stolen', 'Encoded: ' . ($encodedName ? 'yes' : 'no') . '; raw <img onerror> tag: ' . ($rawName ? 'present' : 'absent'),
        $encodedName && !$rawName);
    $other = client('sellerB', 'parcel', ['id' => $id]);
    record('M2', 'Change parcel ID in the URL', 'Seller B opens ?route=parcel&id=' . $id . ' (a parcel belonging to Seller A)',
        'HTTP 404; no recipient details shown', error_title($other) . '; recipient name in page: ' . (str_contains($other['body'], 'Fixture Recipient') ? 'yes' : 'no'),
        $other['code'] === 404 && !str_contains($other['body'], 'Fixture Recipient'));
    $guestParcel = client('guest', 'parcel', ['id' => $id]);
    record('M2', 'Public user opens parcel details', 'Not signed in, open ?route=parcel&id=' . $id, 'Redirected to login; no details', outcome('guest', $guestParcel), $guestParcel['code'] === 303 && route_of($guestParcel) === 'login');
    $search = client('sellerB', 'parcels', ['search' => "' OR 1=1 -- "]);
    record('M2', 'SQL injection in parcel search', "Seller B searches: ' OR 1=1 -- ",
        'Treated as text: no error, no other Seller\'s parcels', 'HTTP ' . $search['code'] . '; Seller A tracking number in results: ' . (str_contains($search['body'], $parcel['tracking_number']) ? 'yes' : 'no'),
        $search['code'] === 200 && !str_contains($search['body'], $parcel['tracking_number']));
    $union = client('sellerB', 'parcels', ['search' => "%' UNION SELECT email,password_hash FROM users -- "]);
    record('M2', 'UNION injection in parcel search', "Seller B searches: %' UNION SELECT email,password_hash FROM users -- ",
        'No SQL error and no emails or password hashes leaked', 'HTTP ' . $union['code'] . '; "$2y$" in page: ' . (str_contains($union['body'], '$2y$') ? 'yes' : 'no') . '; Admin email in page: ' . (str_contains($union['body'], $sessions['admin']) ? 'yes' : 'no'),
        $union['code'] === 200 && !str_contains($union['body'], '$2y$') && !str_contains($union['body'], $sessions['admin']));
    $ownList = client('sellerA', 'parcels');
    preg_match('/<strong>(\d+) parcels?<\/strong>/', $ownList['body'], $listed);
    record('M2', 'Seller sees own parcels only', 'Seller A opens Parcels', 'List count equals Seller A\'s parcels in the database',
        'Listed: ' . ($listed[1] ?? '?') . '; in database for Seller A: ' . $sellerParcels(), isset($listed[1]) && (int) $listed[1] === $sellerParcels());
    $tracking = client('guest', 'tracking', ['tracking' => $parcel['tracking_number']]);
    $leaks = array_filter(['name' => 'Fixture Recipient', 'address' => 'FICTIONAL ADDRESS', 'phone' => '+60 12-345 6789', 'seller' => 'Fixture sellerA', 'proof' => 'route=photo'], fn($needle) => str_contains($tracking['body'], $needle));
    record('M2', 'Public tracking hides personal data', 'Signed out, track ' . $parcel['tracking_number'],
        'Status, date and time only; no name, phone, address, Seller or photo (P3)', 'HTTP ' . $tracking['code'] . '; status shown: ' . (str_contains($tracking['body'], 'Registered') ? 'Registered' : 'none') . '; personal fields found: ' . ($leaks ? implode(', ', array_keys($leaks)) : 'none'),
        $tracking['code'] === 200 && str_contains($tracking['body'], 'Registered') && !$leaks);
    $guessed = client('guest', 'tracking', ['tracking' => 'PT-000001']);
    record('M2', 'Sequential tracking number guess', 'Track PT-000001', '"No updates found"; nothing disclosed', 'HTTP ' . $guessed['code'] . '; ' . (str_contains($guessed['body'], 'No updates found') ? '"No updates found" shown' : 'result shown'), $guessed['code'] === 200 && str_contains($guessed['body'], 'No updates found'));
    $randomGuess = 'PT-' . strtoupper(bin2hex(random_bytes(12)));
    $guessed2 = client('guest', 'tracking', ['tracking' => $randomGuess]);
    record('M2', 'Random tracking number guess', 'Track a made-up number in the correct format: ' . $randomGuess, '"No updates found"', 'HTTP ' . $guessed2['code'] . '; ' . (str_contains($guessed2['body'], 'No updates found') ? '"No updates found" shown' : 'result shown'), $guessed2['code'] === 200 && str_contains($guessed2['body'], 'No updates found'));

    // ---------------- M3: assignment and delivery ----------------
    $sellerAssign = form_result('sellerA', 'assign', ['id' => $id, 'rider_id' => $ids['riderA']]);
    record('M3', 'Seller tries to assign a Rider', 'Signed in as Seller, POST assign with parcel ' . $id . ' and a Rider ID', 'HTTP 403; parcel unchanged', error_title($sellerAssign) . '; status ' . status_of($id), $sellerAssign['code'] === 403 && status_of($id) === 'Registered');
    $assign = form_result('admin', 'assign', ['id' => $id, 'rider_id' => $ids['riderA']]);
    $assignedTo = (int) query('SELECT assigned_rider_id FROM parcels WHERE id=?', [$id])->fetchColumn();
    record('M3', 'Admin assigns a parcel', 'Admin opens parcel ' . $id . ', picks Rider A, Assign', 'Status Assigned; Rider A saved; history entry by Admin',
        outcome('admin', $assign) . '; status ' . status_of($id) . '; assigned to Rider A: ' . ($assignedTo === $ids['riderA'] ? 'yes' : 'no'), status_of($id) === 'Assigned' && $assignedTo === $ids['riderA']);
    $riderAList = client('riderA', 'parcels'); $riderBList = client('riderB', 'parcels');
    record('M3', 'Rider sees assigned parcels only', 'Rider A and Rider B each open My deliveries', 'Parcel listed for Rider A only',
        'Rider A list contains it: ' . (str_contains($riderAList['body'], $parcel['tracking_number']) ? 'yes' : 'no') . '; Rider B: ' . (str_contains($riderBList['body'], $parcel['tracking_number']) ? 'yes' : 'no'),
        str_contains($riderAList['body'], $parcel['tracking_number']) && !str_contains($riderBList['body'], $parcel['tracking_number']));
    $riderBView = client('riderB', 'parcel', ['id' => $id]);
    $riderBUpdate = form_result('riderB', 'status', ['id' => $id, 'status' => 'Out for Delivery']);
    record('M3', 'Update a parcel not assigned to the Rider', 'Rider B opens and POSTs a status update for Rider A\'s parcel ' . $id,
        'HTTP 404 for both; status unchanged', 'View: HTTP ' . $riderBView['code'] . ', update: HTTP ' . $riderBUpdate['code'] . '; status ' . status_of($id),
        $riderBView['code'] === 404 && $riderBUpdate['code'] === 404 && status_of($id) === 'Assigned');
    $invalidStatus = form_result('riderA', 'status', ['id' => $id, 'status' => 'Invented']);
    record('M3', 'Invalid status value', 'Rider A edits the form and submits status=Invented', 'Rejected; status unchanged', outcome('riderA', $invalidStatus) . '; status ' . status_of($id), $invalidStatus['code'] === 303 && status_of($id) === 'Assigned');
    $skip = form_result('riderA', 'status', ['id' => $id, 'status' => 'Delivered']);
    record('M3', 'Skip the delivery sequence', 'Rider A submits Delivered while the parcel is still Assigned', 'Rejected; must go Out for Delivery first', outcome('riderA', $skip) . '; status ' . status_of($id), $skip['code'] === 303 && status_of($id) === 'Assigned');
    $out = form_result('riderA', 'status', ['id' => $id, 'status' => 'Out for Delivery']);
    record('M3', 'Rider marks Out for Delivery', 'Rider A selects Out for Delivery on the assigned parcel', 'Status Out for Delivery; history entry by Rider A', outcome('riderA', $out) . '; status ' . status_of($id), status_of($id) === 'Out for Delivery');
    $noPhoto = form_result('riderA', 'status', ['id' => $id, 'status' => 'Delivered']);
    record('M3', 'Delivered without a photo', 'Rider A submits Delivered with no file', 'Rejected; a proof photo is required', outcome('riderA', $noPhoto) . '; status ' . status_of($id), status_of($id) === 'Out for Delivery');

    $temp = sys_get_temp_dir() . '/parceltrack-' . $tag;
    $png = $temp . '.png'; $jpg = $temp . '.jpg'; $php = $temp . '.php'; $large = $temp . '-large.png'; $huge = $temp . '-17mp.png'; $exif = $temp . '-exif.jpg';
    $temporaryFiles = [$png, $jpg, $php, $large, $huge, $exif];
    $image = imagecreatetruecolor(120, 80); imagefill($image, 0, 0, imagecolorallocate($image, 220, 240, 200)); imagestring($image, 4, 20, 30, 'DEMO ONLY', imagecolorallocate($image, 30, 60, 30)); imagepng($image, $png); imagejpeg($image, $jpg, 85); imagedestroy($image);
    file_put_contents($php, '<?php echo "unsafe";');
    file_put_contents($large, str_repeat('X', 5 * 1024 * 1024 + 1));
    $image = imagecreate(4200, 4000); imagecolorallocate($image, 200, 200, 200); imagepng($image, $huge, 9); imagedestroy($image);
    $image = imagecreatetruecolor(2400, 1600); imagefill($image, 0, 0, imagecolorallocate($image, 180, 210, 230)); imagestring($image, 5, 40, 40, 'DEMO DELIVERY PROOF', imagecolorallocate($image, 20, 40, 60)); imagejpeg($image, $exif, 80); imagedestroy($image);
    $exifPayload = "Exif\0\0MM\0\x2A\0\0\0\x08\0\0\0\0\0\0GPS-DEMO-LOCATION";
    $bytes = file_get_contents($exif); file_put_contents($exif, substr($bytes, 0, 2) . "\xFF\xE1" . pack('n', strlen($exifPayload) + 2) . $exifPayload . substr($bytes, 2));
    $uploads = [
        ['Upload a PHP script', 'shell.php (contains <?php echo "unsafe";)', new CURLFile($php, 'application/x-php', 'shell.php')],
        ['Upload a double-extension file', 'shell.php.jpg (real JPG bytes, hidden .php in the name)', new CURLFile($jpg, 'image/jpeg', 'shell.php.jpg')],
        ['Upload script renamed as image', 'proof.png whose bytes are PHP code (browser says image/png)', new CURLFile($php, 'image/png', 'proof.png')],
        ['Upload with mismatched extension', 'proof.jpg whose bytes are a PNG image', new CURLFile($png, 'image/jpeg', 'proof.jpg')],
        ['Upload oversized file', 'large.png, 5 MB + 1 byte', new CURLFile($large, 'image/png', 'large.png')],
        ['Upload image above 16 megapixels', 'big.png, 4200 × 4000 pixels (16.8 MP, small file size)', new CURLFile($huge, 'image/png', 'big.png')],
    ];
    foreach ($uploads as [$title, $input, $file]) {
        $before = count(glob(APP_ROOT . '/storage/proofs/*') ?: []);
        $response = form_result('riderA', 'status', ['id' => $id, 'status' => 'Delivered', 'proof' => $file]);
        $afterCount = count(glob(APP_ROOT . '/storage/proofs/*') ?: []);
        record('M3', $title, 'Rider A marks Delivered and attaches ' . $input, 'Rejected; status stays Out for Delivery; no file stored',
            outcome('riderA', $response) . '; status ' . status_of($id) . '; new files stored: ' . ($afterCount - $before),
            in_array($response['code'], [303, 413], true) && status_of($id) === 'Out for Delivery' && $afterCount === $before);
    }
    $exifHash = sha1_file($exif);
    $delivered = form_result('riderA', 'status', ['id' => $id, 'status' => 'Delivered', 'proof' => new CURLFile($exif, 'image/jpeg', 'IMG_2026.jpg')]);
    $proof = query('SELECT * FROM status_history WHERE parcel_id=? AND proof_photo_key IS NOT NULL', [$id])->fetch();
    $stored = $proof ? APP_ROOT . '/storage/proofs/' . $proof['proof_photo_key'] : '';
    $storedSize = $proof && is_file($stored) ? getimagesize($stored) : [0, 0];
    record('M3', 'Valid JPG proof photo', 'Rider A marks Delivered with IMG_2026.jpg (2400 × 1600 JPG containing EXIF/GPS data)',
        'Delivered; file renamed to a random name, stored in storage/proofs, re-encoded (EXIF/GPS removed) and scaled to max 1600 px',
        outcome('riderA', $delivered) . '; status ' . status_of($id) . '; stored as ' . ($proof ? substr($proof['proof_photo_key'], 0, 8) . '….' . pathinfo($proof['proof_photo_key'], PATHINFO_EXTENSION) : 'none') . '; ' . $storedSize[0] . ' × ' . $storedSize[1] . ' px; EXIF left: ' . ($proof && str_contains((string) file_get_contents($stored), 'Exif') ? 'yes' : 'no') . '; identical to upload: ' . ($proof && sha1_file($stored) === $exifHash ? 'yes' : 'no'),
        status_of($id) === 'Delivered' && $proof && preg_match('/^[a-f0-9]{48}\.jpg$/D', $proof['proof_photo_key']) && max($storedSize[0], $storedSize[1]) <= 1600 && !str_contains((string) file_get_contents($stored), 'Exif') && sha1_file($stored) !== $exifHash);
    if ($proof) {
        $direct = raw('guest', '/storage/proofs/' . $proof['proof_photo_key']);
        record('M3', 'Open stored photo by direct URL', 'Browse to /storage/proofs/<stored file name>', 'Blocked (HTTP 403/404); photo only available through the access-checked page', 'HTTP ' . $direct['code'] . '; image returned: ' . (str_starts_with($direct['body'], "\xFF\xD8") ? 'yes' : 'no'), in_array($direct['code'], [403, 404], true));
        $ownPhoto = client('sellerA', 'photo', ['id' => $proof['id']]);
        $otherPhoto = client('sellerB', 'photo', ['id' => $proof['id']]);
        $riderBPhoto = client('riderB', 'photo', ['id' => $proof['id']]);
        $guestPhoto = client('guest', 'photo', ['id' => $proof['id']]);
        record('M3', 'Proof photo access control', 'Open ?route=photo&id=' . $proof['id'] . ' as the parcel\'s Seller, another Seller, another Rider and signed out',
            'Owner sees the image; others get 404; signed-out user is sent to login', 'Owner: HTTP ' . $ownPhoto['code'] . ' (' . ($ownPhoto['headers']['content-type'] ?? '') . '); Seller B: ' . $otherPhoto['code'] . '; Rider B: ' . $riderBPhoto['code'] . '; signed out: ' . $guestPhoto['code'] . ' → ' . route_of($guestPhoto),
            $ownPhoto['code'] === 200 && ($ownPhoto['headers']['content-type'] ?? '') === 'image/jpeg' && $otherPhoto['code'] === 404 && $riderBPhoto['code'] === 404 && route_of($guestPhoto) === 'login');
    }
    $history = query('SELECT h.status,h.changed_by,h.changed_at FROM status_history h WHERE parcel_id=? ORDER BY id', [$id])->fetchAll();
    $actors = array_map(fn($row) => array_search((int) $row['changed_by'], $ids, true), $history);
    $statusEvents = (int) query("SELECT COUNT(*) FROM audit_logs WHERE parcel_id=? AND event_type='status_changed'", [$id])->fetchColumn();
    record('M3', 'Status changes logged with user and time', 'Read the parcel\'s history and audit log after delivery',
        'Every change has the status, who made it and when (P5)', implode('; ', array_map(fn($row, $actor) => $row['status'] . ' by ' . $actor . ' at ' . substr($row['changed_at'], 11, 5) . ' UTC', $history, $actors)) . '; status_changed audit rows: ' . $statusEvents,
        array_column($history, 'status') === ['Registered', 'Assigned', 'Out for Delivery', 'Delivered'] && $actors === ['sellerA', 'admin', 'riderA', 'riderA'] && $statusEvents === 2);
    $reassignDelivered = form_result('admin', 'assign', ['id' => $id, 'rider_id' => $ids['riderB']]);
    $updateDelivered = form_result('riderA', 'status', ['id' => $id, 'status' => 'Failed', 'proof' => new CURLFile($png, 'image/png', 'proof.png')]);
    record('M3', 'Change a Delivered parcel', 'Admin tries to reassign, and Rider A tries to mark Failed, after Delivered', 'Both rejected; parcel stays Delivered',
        'Reassign: ' . outcome('admin', $reassignDelivered) . ' | Rider update: ' . outcome('riderA', $updateDelivered) . '; status ' . status_of($id), status_of($id) === 'Delivered');
    $guestDash = client('guest', 'dashboard'); $riderDash = client('riderA', 'dashboard'); $sellerDash = client('sellerA', 'dashboard');
    record('M3', 'Open the dashboard without Admin login', 'Open ?route=dashboard signed out, as Rider and as Seller', 'Signed out → login; Rider and Seller → HTTP 403',
        'Signed out: HTTP ' . $guestDash['code'] . ' → ' . route_of($guestDash) . '; Rider: ' . $riderDash['code'] . '; Seller: ' . $sellerDash['code'],
        route_of($guestDash) === 'login' && $riderDash['code'] === 403 && $sellerDash['code'] === 403);
    $dashboard = client('admin', 'dashboard');
    $dbCounts = array_fill_keys(statuses(), 0);
    foreach (query('SELECT current_status, COUNT(*) total FROM parcels GROUP BY current_status')->fetchAll() as $row) { $dbCounts[$row['current_status']] = (int) $row['total']; }
    preg_match_all('/<span class="stat-label">([^<]+)<\/span><strong>(\d+)<\/strong>/', $dashboard['body'], $cards, PREG_SET_ORDER);
    $shown = []; foreach ($cards as $card) { $shown[html_entity_decode($card[1])] = (int) $card[2]; }
    record('M3', 'Admin dashboard counts by status', 'Admin opens the dashboard; compare cards with the database', 'One card per status, each equal to the database count',
        'HTTP ' . $dashboard['code'] . '; ' . implode(', ', array_map(fn($k, $v) => "$k $v", array_keys($shown), $shown)), $dashboard['code'] === 200 && $shown === $dbCounts);
    form_result('sellerA', 'create_parcel', array_merge($parcelInput, ['recipient_name' => 'Retry Fixture']));
    $retryId = (int) query('SELECT id FROM parcels WHERE seller_id=? ORDER BY id DESC LIMIT 1', [$ids['sellerA']])->fetchColumn();
    form_result('admin', 'assign', ['id' => $retryId, 'rider_id' => $ids['riderA']]);
    form_result('riderA', 'status', ['id' => $retryId, 'status' => 'Out for Delivery']);
    $failed = form_result('riderA', 'status', ['id' => $retryId, 'status' => 'Failed', 'proof' => new CURLFile($png, 'image/png', 'doorstep.png')]);
    $failedProof = (string) query('SELECT proof_photo_key FROM status_history WHERE parcel_id=? AND proof_photo_key IS NOT NULL', [$retryId])->fetchColumn();
    $statusAfterFail = status_of($retryId);
    $reassign = form_result('admin', 'assign', ['id' => $retryId, 'rider_id' => $ids['riderA']]);
    record('M3', 'Failed delivery with PNG, then reassign', 'Rider A marks Failed with doorstep.png; Admin assigns the parcel again',
        'Failed saved with re-encoded PNG; Admin can start a new attempt (Assigned)', 'After Failed: status ' . $statusAfterFail . ', photo ' . ($failedProof !== '' ? substr($failedProof, 0, 8) . '….png' : 'none') . '; after reassign: ' . outcome('admin', $reassign) . ', status ' . status_of($retryId),
        $statusAfterFail === 'Failed' && str_ends_with($failedProof, '.png') && status_of($retryId) === 'Assigned');
    form_result('riderA', 'status', ['id' => $retryId, 'status' => 'Out for Delivery']);
    form_result('riderA', 'status', ['id' => $retryId, 'status' => 'Delivered', 'proof' => new CURLFile($jpg, 'image/jpeg', 'proof.jpg')]);

    // Rider leaves (P1): disable a Rider who holds a parcel that is Out for Delivery, then hand it over.
    form_result('sellerA', 'create_parcel', array_merge($parcelInput, ['recipient_name' => 'Handover Fixture']));
    $handoverId = (int) query('SELECT id FROM parcels WHERE seller_id=? ORDER BY id DESC LIMIT 1', [$ids['sellerA']])->fetchColumn();
    form_result('admin', 'assign', ['id' => $handoverId, 'rider_id' => $ids['riderC']]);
    form_result('riderC', 'status', ['id' => $handoverId, 'status' => 'Out for Delivery']);
    $disable = form_result('admin', 'toggle_user', ['id' => $ids['riderC']]);
    $disableMessage = flash_of('admin', $disable);
    $kicked = client('riderC', 'parcels');
    record('M1', 'Disable a Rider who leaves', 'Admin → People → Disable on Rider C while Rider C is signed in and holds a parcel',
        'Account disabled; Rider C\'s open session is refused at once; Admin told which parcels need a new Rider (P1)', 'Message: "' . $disableMessage . '"; Rider C next request: HTTP ' . $kicked['code'] . ' → ' . route_of($kicked),
        str_contains($disableMessage, 'disabled') && str_contains($disableMessage, '1 open parcel') && route_of($kicked) === 'login');
    $disabledLogin = sign_in('riderC2', $sessions['riderC'], $password);
    record('M1', 'Disabled account signs in', 'Rider C signs in with the correct password after being disabled', 'Rejected with the generic message', outcome('riderC2', $disabledLogin), route_of($disabledLogin) === 'login');
    $handover = form_result('admin', 'assign', ['id' => $handoverId, 'rider_id' => $ids['riderB']]);
    $newRider = (int) query('SELECT assigned_rider_id FROM parcels WHERE id=?', [$handoverId])->fetchColumn();
    record('M3', 'Reassign parcel from a disabled Rider', 'Parcel is Out for Delivery with Rider C (now disabled); Admin assigns it to Rider B',
        'Allowed only because Rider C is disabled; parcel back to Assigned with Rider B', outcome('admin', $handover) . '; status ' . status_of($handoverId) . '; now with Rider B: ' . ($newRider === $ids['riderB'] ? 'yes' : 'no'),
        status_of($handoverId) === 'Assigned' && $newRider === $ids['riderB']);

    // ---------------- M1: password change and logout ----------------
    $unused = 'Nx-' . bin2hex(random_bytes(6)) . '-Wq7';
    $wrongCurrent = form_result('sellerA', 'password', ['current_password' => 'not-my-password', 'password' => $unused, 'password_confirm' => $unused]);
    record('M1', 'Change password with wrong current password', 'Account settings: current password "not-my-password"', 'Rejected; password unchanged', outcome('sellerA', $wrongCurrent), route_of($wrongCurrent) === 'account' && password_verify($password, (string) query('SELECT password_hash FROM users WHERE id=?', [$ids['sellerA']])->fetchColumn()));
    $newPassword = 'Nx-' . bin2hex(random_bytes(6)) . '-Wq7';
    $change = form_result('sellerA', 'password', ['current_password' => $password, 'password' => $newPassword, 'password_confirm' => $newPassword]);
    $otherSession = client('renewal', 'parcels');
    record('M1', 'Change password', 'Account settings: correct current password and a new ' . strlen($newPassword) . '-character password (typed twice)',
        'New bcrypt hash saved; other signed-in sessions of that account logged out', outcome('sellerA', $change) . '; new password verifies: ' . (password_verify($newPassword, (string) query('SELECT password_hash FROM users WHERE id=?', [$ids['sellerA']])->fetchColumn()) ? 'yes' : 'no') . '; second browser session: HTTP ' . $otherSession['code'] . ' → ' . route_of($otherSession),
        route_of($change) === 'account' && route_of($otherSession) === 'login');
    $getLogout = client('sellerB', 'logout');
    $oldCookie = jar_session('sellerB');
    $logout = form_result('sellerB', 'logout', []);
    $afterLogout = client('sellerB', 'parcels');
    $replay = client('replay', 'parcels', [], false, null, 'parceltrack_session=' . $oldCookie);
    record('M1', 'Logout destroys the session', 'Seller B: try GET ?route=logout, then press Sign out (POST); reopen Parcels; replay the old session cookie',
        'GET logout not accepted (404); after sign out the old cookie no longer works', 'GET logout: HTTP ' . $getLogout['code'] . '; after sign out: HTTP ' . $afterLogout['code'] . ' → ' . route_of($afterLogout) . '; old cookie replayed: HTTP ' . $replay['code'] . ' → ' . route_of($replay),
        $getLogout['code'] === 404 && route_of($logout) === 'login' && route_of($afterLogout) === 'login' && route_of($replay) === 'login');

    // ---------------- Shared: deployment protections, errors, retention, logging ----------------
    $probes = [];
    foreach (['/config/local.php', '/storage/logs/php.log', '/app/bootstrap.php', '/.htaccess', '/storage/sessions/'] as $path) {
        $response = raw('guest', $path);
        $probes[$path] = $response['code'] . (str_contains($response['body'], 'db_password') ? ' (SECRET SHOWN)' : '');
    }
    record('Shared', 'Private files by direct URL', 'Browse to /config/local.php, /storage/logs/php.log, /app/bootstrap.php, /.htaccess, /storage/sessions/',
        'All blocked with 403/404; no secrets, logs or source shown (P4)', implode('; ', array_map(fn($p, $c) => "$p $c", array_keys($probes), $probes)),
        !array_filter($probes, fn($c) => !in_array(substr($c, 0, 3), ['403', '404'], true) || str_contains($c, 'SECRET')));
    $traversal = client('guest', '../../config/local');
    record('Shared', 'Path traversal in route', '?route=../../config/local', 'HTTP 404 generic page; no file included', error_title($traversal), $traversal['code'] === 404);
    $bad = client('admin', 'parcel', ['id' => "1' OR '1'='1"]);
    $technical = array_filter(['SQLSTATE', 'Stack trace', 'Fatal error', 'Warning:', '/var/www', 'PDOException'], fn($needle) => str_contains($bad['body'], $needle));
    record('Shared', 'Generic error messages', "Open ?route=parcel&id=1' OR '1'='1 as Admin", 'Generic "not found" page; no SQL error, stack trace or file path (P4)',
        error_title($bad) . '; technical details found: ' . ($technical ? implode(', ', $technical) : 'none'), $bad['code'] === 404 && !$technical);
    query('UPDATE parcels SET delivered_at=DATE_SUB(UTC_TIMESTAMP(), INTERVAL 13 MONTH) WHERE id=?', [$retryId]);
    $retryPhotos = array_column(query('SELECT proof_photo_key FROM status_history WHERE parcel_id=? AND proof_photo_key IS NOT NULL', [$retryId])->fetchAll(), 'proof_photo_key');
    $retention = form_result('admin', 'retention', [], 'dashboard');
    $retained = query('SELECT recipient_name, recipient_phone, recipient_address, anonymised_at FROM parcels WHERE id=?', [$retryId])->fetch();
    $recent = query('SELECT recipient_name FROM parcels WHERE id=?', [$id])->fetchColumn();
    $photosLeft = count(array_filter($retryPhotos, fn($key) => is_file(APP_ROOT . '/storage/proofs/' . $key)));
    record('Shared', '12-month data retention', 'Back-date one delivered parcel to 13 months ago; Admin presses "Run retention check now"',
        'Old parcel anonymised and its photos deleted; parcel delivered today untouched (P3)', outcome('admin', $retention) . '; old parcel name "' . $retained['recipient_name'] . '", phone "' . $retained['recipient_phone'] . '", photos left ' . $photosLeft . ' of ' . count($retryPhotos) . '; today\'s parcel name kept: ' . (str_starts_with((string) $recent, 'Fixture Recipient') ? 'yes' : 'no'),
        $retained['recipient_name'] === 'Anonymised' && $retained['recipient_phone'] === '' && $retained['anonymised_at'] && $photosLeft === 0 && count($retryPhotos) === 2 && str_starts_with((string) $recent, 'Fixture Recipient'));
    $columns = array_column(query('SHOW COLUMNS FROM audit_logs')->fetchAll(), 'Field');
    $logs = client('admin', 'logs');
    record('Shared', 'Activity log content', 'Admin opens Activity log; inspect audit_logs columns', 'Logins, failed logins, lockouts and status changes listed; no password or address fields (P5)',
        'HTTP ' . $logs['code'] . '; columns: ' . implode(', ', $columns) . '; page shows Login, Throttled Login Account, Status Changed: ' . (str_contains($logs['body'], 'Login') && str_contains($logs['body'], 'Throttled Login Account') && str_contains($logs['body'], 'Status Changed') ? 'yes' : 'no'),
        $logs['code'] === 200 && $columns === ['id', 'actor_user_id', 'parcel_id', 'event_type', 'outcome', 'occurred_at'] && str_contains($logs['body'], 'Throttled Login Account'));
    $system = client('admin', 'system');
    preg_match_all('/<span class="badge (delivered|failed)">/', $system['body'], $badges);
    record('Shared', 'Admin system check page', 'Admin opens System check (Seller blocked: see M1)', 'Page lists PHP, extensions, storage and HTTPS checks; no secrets shown',
        'HTTP ' . $system['code'] . '; ' . count($badges[1]) . ' checks shown; database password in page: ' . (str_contains($system['body'], (string) config('db_password')) ? 'yes' : 'no'),
        $system['code'] === 200 && count($badges[1]) >= 10 && !str_contains($system['body'], (string) config('db_password')));
    $ok = 0;
    for ($i = 0; $i < 35; $i++) { if (route_of(sign_in('busy', $sessions['admin'], $password)) === 'home') { $ok++; } @unlink($jars['busy']); unset($jars['busy']); }
    record('Shared', 'Many correct logins from one IP', '35 successful sign-ins in a row from the same computer (e.g. three members demoing)', 'All succeed; only failed attempts count toward the IP limit', $ok . ' of 35 succeeded', $ok === 35);

    // ---------------- M2: public lookup rate limit (last: it blocks this IP for 5 minutes) ----------------
    $codes = [];
    for ($attempt = 0; $attempt < 32; $attempt++) { $codes[] = client('guest', 'tracking', ['tracking' => $parcel['tracking_number']])['code']; }
    $firstBlocked = array_search(429, $codes, true);
    record('M2', 'Many rapid tracking lookups', '32 tracking lookups from one IP within a few seconds', 'Blocked with HTTP 429 once 30 lookups in 5 minutes is exceeded',
        'First 429 at lookup ' . ($firstBlocked === false ? 'never' : $firstBlocked + 1) . ' (counting earlier lookups in this run); last response ' . end($codes), $firstBlocked !== false && end($codes) === 429);
} catch (Throwable $error) {
    record('Shared', 'Test harness', 'Run the full suite', 'Completes', get_class($error) . ': ' . $error->getMessage() . ' (line ' . $error->getLine() . ')', false);
} finally {
    $cleanupIds = array_values($ids);
    if ($registeredId) { $cleanupIds[] = $registeredId; }
    if ($cleanupIds) {
        $marks = implode(',', array_fill(0, count($cleanupIds), '?'));
        foreach (query("SELECT id FROM parcels WHERE seller_id IN ($marks)", $cleanupIds)->fetchAll() as $item) {
            foreach (query('SELECT proof_photo_key FROM status_history WHERE parcel_id=? AND proof_photo_key IS NOT NULL', [$item['id']])->fetchAll() as $photo) {
                $path = APP_ROOT . '/storage/proofs/' . basename($photo['proof_photo_key']);
                if (is_file($path)) { unlink($path); }
            }
            query('DELETE FROM audit_logs WHERE parcel_id=?', [$item['id']]);
            query('DELETE FROM status_history WHERE parcel_id=?', [$item['id']]);
            query('DELETE FROM parcels WHERE id=?', [$item['id']]);
        }
        query("DELETE FROM audit_logs WHERE actor_user_id IN ($marks)", $cleanupIds);
        query("DELETE FROM users WHERE id IN ($marks)", $cleanupIds);
    }
    query('DELETE FROM audit_logs WHERE id>? AND actor_user_id IS NULL AND parcel_id IS NULL', [$auditStart]);
    foreach (array_merge(array_values($jars), $temporaryFiles) as $file) { if (is_file($file)) { unlink($file); } }
    foreach (['127.0.0.1', '::1'] as $ip) {
        foreach (['tracking', 'login-ip', 'register'] as $scope) { query('DELETE FROM rate_limits WHERE bucket_key=?', [rate_key($scope, $ip)]); }
    }
}

$failures = count(array_filter($results, fn($row) => $row['result'] === 'FAIL'));
$executed = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kuala_Lumpur')))->format('d M Y H:i T');
$cell = fn($value) => str_replace(['|', "\n"], ['/', ' '], (string) $value);
$report = "# ParcelTrack Lite security test results\n\nExecuted: $executed against $siteRoot\n\n" . count($results) . " tests; $failures failed. Fictional fixtures only; removed after the run.\n";
foreach (MODULE_TITLES as $module => $title) {
    $rows = array_filter($results, fn($row) => $row['module'] === $module);
    if (!$rows) { continue; }
    $report .= "\n## $title\n\nOwner: " . OWNERS[$module] . "\n\n| ID | Test | Input | Expected result | Actual result | Result |\n| --- | --- | --- | --- | --- | --- |\n";
    foreach ($rows as $row) { $report .= '| ' . implode(' | ', array_map($cell, [$row['id'], $row['test'], $row['input'], $row['expected'], $row['actual'], $row['result']])) . " |\n"; }
}
file_put_contents(APP_ROOT . '/docs/test-results.md', $report);
file_put_contents(APP_ROOT . '/docs/test-results.json', json_encode(['executed' => $executed, 'site' => $siteRoot, 'php' => PHP_VERSION, 'owners' => OWNERS, 'results' => $results], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
echo "\n" . count($results) . " tests; $failures failed. Report: docs/test-results.md\n";
exit($failures ? 1 : 0);
