<?php
declare(strict_types=1);

class ValidationError extends RuntimeException {}
class HttpError extends RuntimeException
{
    public function __construct(public int $status, string $message) { parent::__construct($message); }
}

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function base_path(): string
{
    static $base = null;
    if ($base !== null) { return $base; }
    $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php')), '/.');
    // On shared hosting the root .htaccess silently routes /index.php to /public/index.php.
    // Links then stay at the site root instead of exposing /public in every URL.
    $requestPath = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    if (str_ends_with($base, '/public') && !str_starts_with($requestPath, $base . '/') && $requestPath !== $base) {
        $base = substr($base, 0, -strlen('/public'));
    }
    return $base;
}
function url(string $route = 'welcome', array $parameters = []): string
{
    return base_path() . '/index.php?' . http_build_query(['route' => $route] + $parameters);
}
function asset(string $path): string { return base_path() . '/assets/' . $path; }
function redirect(string $route, array $parameters = []): never
{
    header('Location: ' . url($route, $parameters), true, 303);
    exit;
}
function flash(string $message, string $type = 'success'): void
{
    $_SESSION['flash'] = ['message' => $message, 'type' => $type];
}
function post(string $key): string
{
    $value = $_POST[$key] ?? '';
    if (!is_string($value)) { throw new ValidationError('Please check the submitted form.'); }
    return trim($value);
}
function positive_id(mixed $value): int
{
    if (!is_scalar($value) || !ctype_digit((string) $value) || (int) $value < 1) {
        throw new HttpError(404, 'The requested record was not found.');
    }
    return (int) $value;
}
function text_field(string $key, string $label, int $min, int $max): string
{
    $value = post($key);
    if (mb_strlen($value) < $min || mb_strlen($value) > $max || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $value)) {
        throw new ValidationError("$label must contain $min to $max characters.");
    }
    return $value;
}
function email_field(): string
{
    $email = mb_strtolower(post('email'));
    if (strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new ValidationError('Enter a valid email address.');
    }
    return $email;
}
/** P2: at least 10 characters, not a well-known password and not built from the person's own details. */
function password_field(string $email = '', string $name = ''): string
{
    $password = $_POST['password'] ?? '';
    if (!is_string($password) || mb_strlen($password) < 10 || strlen($password) > 72 || str_contains($password, "\0")) {
        throw new ValidationError('Use a password with at least 10 characters and no more than 72 bytes.');
    }
    if (!isset($_POST['password_confirm']) || !is_string($_POST['password_confirm']) || !hash_equals($password, $_POST['password_confirm'])) {
        throw new ValidationError('The password confirmation does not match.');
    }
    $lower = mb_strtolower($password);
    $common = ['password', 'passw0rd', '1234567890', '0123456789', '12345678910', 'qwertyuiop', 'qwerty1234',
        'abcdefghij', 'iloveyou', 'admin12345', 'administrator', 'welcome123', 'letmein123', 'parceltrack',
        'rapidexpress', 'aaaaaaaaaa', '1111111111', 'abc1234567', 'malaysia123', 'changeme'];
    foreach ($common as $word) {
        if (str_contains($lower, $word)) {
            throw new ValidationError('That password is too common. Choose a password unique to ParcelTrack Lite.');
        }
    }
    if (count(count_chars($lower, 1)) < 4) {
        throw new ValidationError('That password is too easy to guess. Use a mix of different characters.');
    }
    $personal = [strtok(mb_strtolower($email), '@') ?: ''];
    foreach (preg_split('/\s+/', mb_strtolower($name)) ?: [] as $part) { $personal[] = $part; }
    foreach ($personal as $part) {
        if (mb_strlen($part) >= 4 && str_contains($lower, $part)) {
            throw new ValidationError('Do not use your name or email address in your password.');
        }
    }
    return $password;
}
function time_label(?string $utc): string
{
    if (!$utc) { return '—'; }
    return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))
        ->setTimezone(new DateTimeZone((string) config('timezone', 'Asia/Kuala_Lumpur')))->format('d M Y · h:i A');
}
function statuses(): array { return ['Registered', 'Assigned', 'Out for Delivery', 'Delivered', 'Failed']; }
function badge(string $status): string
{
    $class = ['Registered' => 'registered', 'Assigned' => 'assigned', 'Out for Delivery' => 'transit',
        'Delivered' => 'delivered', 'Failed' => 'failed'][$status] ?? 'registered';
    return '<span class="badge ' . $class . '"><span class="status-dot"></span>' . e($status) . '</span>';
}
function render(string $template, array $data = []): void
{
    // Template names are supplied only by the application, never by a request.
    extract($data, EXTR_SKIP);
    $view = __DIR__ . '/views/' . $template . '.php';
    require __DIR__ . '/views/layout.php';
}
function parcel_for_user(int $id, array $user, bool $lock = false): array
{
    $sql = 'SELECT p.*, s.fullname AS seller_name, r.fullname AS rider_name, r.is_active AS rider_active FROM parcels p '
        . 'JOIN users s ON s.id=p.seller_id LEFT JOIN users r ON r.id=p.assigned_rider_id WHERE p.id=?';
    $parameters = [$id];
    if ($user['role'] === 'seller') { $sql .= ' AND p.seller_id=?'; $parameters[] = $user['id']; }
    if ($user['role'] === 'rider') { $sql .= ' AND p.assigned_rider_id=?'; $parameters[] = $user['id']; }
    if ($lock) { $sql .= ' FOR UPDATE'; }
    $parcel = query($sql, $parameters)->fetch();
    if (!$parcel) { throw new HttpError(404, 'The requested parcel was not found.'); }
    return $parcel;
}

/** Admin may (re)assign before pickup, after a failed attempt, or when the current Rider has been disabled (P1). */
function can_assign(array $parcel): bool
{
    if (in_array($parcel['current_status'], ['Registered', 'Assigned', 'Failed'], true)) { return true; }
    return $parcel['current_status'] === 'Out for Delivery' && $parcel['assigned_rider_id'] !== null
        && !(int) ($parcel['rider_active'] ?? 1);
}
