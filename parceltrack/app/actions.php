<?php
declare(strict_types=1);

function action_login(): never
{
    enforce_rate('login-ip', request_ip(), 30, 900);
    $email = mb_strtolower(post('email'));
    enforce_rate('login-account', $email, 5, 900);
    $password = $_POST['password'] ?? '';
    $user = query('SELECT * FROM users WHERE email=?', [$email])->fetch();
    $hash = $user['password_hash'] ?? config('dummy_hash');
    $valid = is_string($password) && strlen($password) <= 72 && password_verify($password, $hash);
    if (!$valid || !$user || !$user['is_active']) {
        audit('login', 'failed', $user ? (int) $user['id'] : null);
        throw new ValidationError('The email or password is incorrect, or the account is unavailable.');
    }
    session_regenerate_id(true);
    $_SESSION = ['user_id' => (int) $user['id'], 'version' => (int) $user['session_version'],
        'csrf' => bin2hex(random_bytes(32)), 'last_active' => time()];
    query('DELETE FROM rate_limits WHERE bucket_key=?', [rate_key('login-account', $email)]);
    // A successful sign-in does not use up the shared IP allowance (e.g. three members demoing on one laptop).
    rate_release('login-ip', request_ip());
    audit('login', 'success', (int) $user['id']);
    redirect('home');
}

function action_register(): never
{
    enforce_rate('register', request_ip(), 10, 3600);
    $name = text_field('fullname', 'Your name', 2, 100);
    $email = email_field();
    $password = password_field($email, $name);
    if (query('SELECT id FROM users WHERE email=?', [$email])->fetch()) {
        throw new ValidationError('Unable to create an account with those details. Try signing in or use another email.');
    }
    query("INSERT INTO users (fullname,email,password_hash,role) VALUES (?,?,?,'seller')",
        [$name, $email, password_hash($password, PASSWORD_BCRYPT, ['cost' => 12])]);
    audit('seller_registered', 'success', (int) db()->lastInsertId());
    flash('Your Seller account is ready. Sign in to register your first parcel.');
    redirect('login');
}

function action_logout(): never
{
    $user = current_user();
    if ($user) { audit('logout', 'success', (int) $user['id']); }
    $_SESSION = [];
    $cookie = session_get_cookie_params();
    setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => $cookie['path'],
        'secure' => $cookie['secure'], 'httponly' => true, 'samesite' => 'Lax']);
    session_destroy();
    redirect('login');
}

function action_password(): never
{
    $user = require_user();
    enforce_rate('password', (string) $user['id'], 5, 900);
    $password = password_field((string) $user['email'], (string) $user['fullname']);
    $current = $_POST['current_password'] ?? '';
    $record = query('SELECT password_hash FROM users WHERE id=?', [$user['id']])->fetch();
    if (!is_string($current) || !password_verify($current, $record['password_hash'])) {
        throw new ValidationError('Your current password is incorrect.');
    }
    if (password_verify($password, $record['password_hash'])) {
        throw new ValidationError('Choose a different password for your new password.');
    }
    db()->beginTransaction();
    try {
        query('UPDATE users SET password_hash=?,session_version=session_version+1 WHERE id=?',
            [password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]), $user['id']]);
        audit('password_changed', 'success', (int) $user['id']);
        db()->commit();
    } catch (Throwable $error) { db()->rollBack(); throw $error; }
    $_SESSION['version'] = (int) $user['session_version'] + 1;
    session_regenerate_id(true);
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    flash('Password updated. Other signed-in sessions have been invalidated.');
    redirect('account');
}

function action_create_rider(): never
{
    $admin = require_user(['admin']);
    $name = text_field('fullname', 'Rider name', 2, 100);
    $email = email_field();
    $password = password_field($email, $name);
    if (query('SELECT id FROM users WHERE email=?', [$email])->fetch()) {
        throw new ValidationError('An account already uses that email.');
    }
    db()->beginTransaction();
    try {
        query("INSERT INTO users(fullname,email,password_hash,role) VALUES (?,?,?,'rider')",
            [$name, $email, password_hash($password, PASSWORD_BCRYPT, ['cost' => 12])]);
        audit('rider_created', 'success', (int) $admin['id']);
        db()->commit();
    } catch (Throwable $error) { db()->rollBack(); throw $error; }
    flash('Rider account created. Share access details privately and ask the Rider to change the password.');
    redirect('users');
}

function action_toggle_user(): never
{
    $admin = require_user(['admin']);
    $id = positive_id($_POST['id'] ?? null);
    $user = query('SELECT * FROM users WHERE id=?', [$id])->fetch();
    if (!$user || $user['role'] === 'admin') { throw new HttpError(403, 'This account cannot be changed here.'); }
    db()->beginTransaction();
    try {
        query('UPDATE users SET is_active=1-is_active,session_version=session_version+1 WHERE id=?', [$id]);
        audit($user['is_active'] ? 'account_disabled' : 'account_enabled', 'success', (int) $admin['id']);
        db()->commit();
    } catch (Throwable $error) { db()->rollBack(); throw $error; }
    $message = $user['is_active'] ? 'Account disabled. Existing sessions can no longer access the application.' : 'Account enabled.';
    if ($user['is_active'] && $user['role'] === 'rider') {
        // P1: a Rider who leaves must not keep parcels; tell the Admin what needs reassigning.
        $open = (int) query("SELECT COUNT(*) FROM parcels WHERE assigned_rider_id=? AND current_status IN ('Assigned','Out for Delivery')", [$id])->fetchColumn();
        if ($open > 0) { $message .= " $open open " . ($open === 1 ? 'parcel needs' : 'parcels need') . ' a new Rider.'; }
    }
    flash($message);
    redirect('users');
}

function action_create_parcel(): never
{
    $user = require_user(['seller']);
    $name = text_field('recipient_name', 'Recipient name', 2, 100);
    $phone = post('recipient_phone');
    $address = text_field('recipient_address', 'Recipient address', 8, 500);
    if (!preg_match('/^\+?[0-9][0-9 ()-]{6,23}$/D', $phone)
        || strlen(preg_replace('/\D/', '', $phone)) < 7 || strlen(preg_replace('/\D/', '', $phone)) > 15) {
        throw new ValidationError('Enter a phone number containing 7 to 15 digits.');
    }
    $weight = post('weight');
    if (!preg_match('/^\d{1,4}(\.\d{1,2})?$/D', $weight) || (float) $weight <= 0 || (float) $weight > 1000) {
        throw new ValidationError('Weight must be greater than 0 and at most 1,000 kg, with up to two decimal places.');
    }
    db()->beginTransaction();
    try {
        $tracking = 'PT-' . strtoupper(bin2hex(random_bytes(12)));
        query('INSERT INTO parcels(tracking_number,seller_id,recipient_name,recipient_phone,recipient_address,weight) VALUES (?,?,?,?,?,?)',
            [$tracking, $user['id'], $name, $phone, $address, $weight]);
        $id = (int) db()->lastInsertId();
        query("INSERT INTO status_history(parcel_id,status,changed_by) VALUES (?,'Registered',?)", [$id, $user['id']]);
        audit('parcel_registered', 'success', (int) $user['id'], $id);
        db()->commit();
    } catch (Throwable $error) { db()->rollBack(); throw $error; }
    flash('Parcel registered. Your tracking number is ' . $tracking . '.');
    redirect('parcel', ['id' => $id]);
}

function action_assign(): never
{
    $admin = require_user(['admin']);
    $id = positive_id($_POST['id'] ?? null);
    $riderId = positive_id($_POST['rider_id'] ?? null);
    db()->beginTransaction();
    try {
        $parcel = parcel_for_user($id, $admin, true);
        if (!can_assign($parcel)) {
            throw new ValidationError('Only Registered, Assigned or Failed parcels, or parcels held by a disabled Rider, can be assigned.');
        }
        $rider = query("SELECT id FROM users WHERE id=? AND role='rider' AND is_active=1 FOR UPDATE", [$riderId])->fetch();
        if (!$rider) { throw new ValidationError('Choose an active Rider.'); }
        if ((int) $parcel['assigned_rider_id'] === $riderId && $parcel['current_status'] === 'Assigned') {
            throw new ValidationError('This parcel is already assigned to that Rider.');
        }
        query("UPDATE parcels SET assigned_rider_id=?,current_status='Assigned' WHERE id=?", [$riderId, $id]);
        query("INSERT INTO status_history(parcel_id,status,changed_by) VALUES (?,'Assigned',?)", [$id, $admin['id']]);
        audit('rider_assigned', 'success', (int) $admin['id'], $id);
        db()->commit();
    } catch (Throwable $error) { db()->rollBack(); throw $error; }
    flash('Rider assigned and status history updated.');
    redirect('parcel', ['id' => $id]);
}

function store_proof(): string
{
    if (!isset($_FILES['proof']) || is_array($_FILES['proof']['error'] ?? null)) {
        throw new ValidationError('Upload one JPG or PNG proof photo.');
    }
    $file = $_FILES['proof'];
    if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
        throw new ValidationError('The photo is larger than 5 MB. Choose a smaller JPG or PNG photo.');
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']) || $file['size'] < 1 || $file['size'] > 5 * 1024 * 1024) {
        throw new ValidationError('Choose one valid JPG or PNG photo no larger than 5 MB.');
    }
    // 1. Name check: only .jpg/.jpeg/.png, and no hidden script extension such as shell.php.jpg.
    $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($extension, ['jpg', 'jpeg', 'png'], true) || preg_match('/\.(php\d*|phtml|phar|pht|shtml|cgi|pl|py|asp|aspx|jsp|htaccess)(\.|$)/i', $file['name'])) {
        throw new ValidationError('Only JPG and PNG image files are accepted.');
    }
    // 2. Content check: the bytes must really be a JPG/PNG image, whatever the name or browser says.
    $dimensions = @getimagesize($file['tmp_name']);
    $mime = class_exists('finfo') ? (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) : ($dimensions['mime'] ?? '');
    if (!$dimensions || !in_array($mime, ['image/jpeg', 'image/png'], true)
        || $dimensions['mime'] !== $mime || $dimensions[0] * $dimensions[1] > 16000000
        || $dimensions[0] < 1 || $dimensions[1] < 1
        || ($mime === 'image/png') !== ($extension === 'png')) {
        throw new ValidationError('The file must contain a valid JPG or PNG image, up to 16 megapixels.');
    }
    $image = $mime === 'image/png' ? @imagecreatefrompng($file['tmp_name']) : @imagecreatefromjpeg($file['tmp_name']);
    if (!$image) { throw new ValidationError('This image could not be processed. Choose another photo.'); }
    // 3. Re-encode: a new image is drawn from the pixels only, so hidden code and EXIF data
    //    (including the phone's GPS location, P3) are not kept. Large photos are scaled down.
    $width = imagesx($image); $height = imagesy($image);
    $scale = min(1, 1600 / max($width, $height));
    if ($scale < 1) {
        $resized = imagescale($image, max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));
        if ($resized) { imagedestroy($image); $image = $resized; }
    }
    // 4. Random 192-bit name, stored in storage/proofs (not web-accessible; served only through page_photo()).
    $key = bin2hex(random_bytes(24)) . ($mime === 'image/png' ? '.png' : '.jpg');
    $path = APP_ROOT . '/storage/proofs/' . $key;
    try {
        if ($mime === 'image/png') { imagesavealpha($image, true); $saved = imagepng($image, $path, 6); }
        else { $saved = imagejpeg($image, $path, 85); }
        if (!$saved) { throw new RuntimeException('Image storage failed.'); }
    } finally { imagedestroy($image); }
    return $key;
}

function action_status(): never
{
    $rider = require_user(['rider']);
    $id = positive_id($_POST['id'] ?? null);
    $status = post('status');
    if (!in_array($status, ['Out for Delivery', 'Delivered', 'Failed'], true)) {
        throw new ValidationError('Choose a valid delivery status.');
    }
    $proof = null;
    db()->beginTransaction();
    try {
        $parcel = parcel_for_user($id, $rider, true);
        $allowed = ['Assigned' => ['Out for Delivery'], 'Out for Delivery' => ['Delivered', 'Failed']];
        if (!in_array($status, $allowed[$parcel['current_status']] ?? [], true)) {
            throw new ValidationError('This status change is not allowed. Refresh the parcel and follow the delivery sequence.');
        }
        if (in_array($status, ['Delivered', 'Failed'], true)) { $proof = store_proof(); }
        elseif (isset($_FILES['proof']) && $_FILES['proof']['error'] !== UPLOAD_ERR_NO_FILE) {
            throw new ValidationError('Add the proof photo when recording Delivered or Failed.');
        }
        query('UPDATE parcels SET current_status=?, delivered_at=IF(?=\'Delivered\',UTC_TIMESTAMP(),delivered_at) WHERE id=?', [$status, $status, $id]);
        query('INSERT INTO status_history(parcel_id,status,changed_by,proof_photo_key) VALUES (?,?,?,?)', [$id, $status, $rider['id'], $proof]);
        audit('status_changed', 'success', (int) $rider['id'], $id);
        db()->commit();
    } catch (Throwable $error) {
        db()->rollBack();
        if ($proof && is_file(APP_ROOT . '/storage/proofs/' . $proof)) { unlink(APP_ROOT . '/storage/proofs/' . $proof); }
        throw $error;
    }
    flash('Delivery status saved. The change is now visible on public tracking.');
    redirect('parcel', ['id' => $id]);
}

function action_retention(): never
{
    $admin = require_user(['admin']);
    $result = run_retention(true, null, (int) $admin['id']);
    audit('retention_run', 'success', (int) $admin['id']);
    flash($result['anonymised'] === 0 ? 'Retention check complete. No delivered parcels are older than 12 months.'
        : 'Retention check complete. ' . $result['anonymised'] . ($result['anonymised'] === 1 ? ' parcel was' : ' parcels were') . ' anonymised and proof photos deleted.');
    redirect('dashboard');
}
