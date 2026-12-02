<?php
declare(strict_types=1);

function csrf_token(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}
function csrf_input(): string { return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">'; }
function verify_csrf(): void
{
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals(csrf_token(), $_POST['csrf'])) {
        throw new HttpError(403, 'Your form expired. Reload the page and try again.');
    }
}
function current_user(): ?array
{
    if (empty($_SESSION['user_id'])) { return null; }
    $user = query('SELECT id, fullname, email, role, is_active, session_version FROM users WHERE id=?', [$_SESSION['user_id']])->fetch();
    if (!$user || !$user['is_active'] || (int) $user['session_version'] !== (int) ($_SESSION['version'] ?? 0)) {
        unset($_SESSION['user_id'], $_SESSION['version']);
        return null;
    }
    return $user;
}
function require_user(array $roles = []): array
{
    $user = current_user();
    if (!$user) { redirect('login'); }
    if ($roles && !in_array($user['role'], $roles, true)) {
        throw new HttpError(403, 'You do not have access to this action.');
    }
    return $user;
}
function rate_key(string $scope, string $identity): string
{
    return hash_hmac('sha256', $scope . ':' . $identity, (string) config('app_key'));
}
function rate_hit(string $scope, string $identity, int $seconds): void
{
    $now = time();
    query('INSERT INTO rate_limits (bucket_key, window_started, attempts) VALUES (?, ?, 1) '
        . 'ON DUPLICATE KEY UPDATE attempts=IF(window_started <= ?, 1, attempts+1), '
        . 'window_started=IF(window_started <= ?, ?, window_started)',
        [rate_key($scope, $identity), $now, $now - $seconds, $now - $seconds, $now]);
}
/**
 * Client address used for IP rate limits. REMOTE_ADDR cannot be forged by the visitor.
 * Set 'client_ip_header' in config (e.g. 'HTTP_CF_CONNECTING_IP') only when the site
 * really sits behind that proxy; otherwise a visitor could invent a new IP per request.
 */
function request_ip(): string
{
    $header = (string) config('client_ip_header', '');
    if ($header !== '' && !empty($_SERVER[$header])) {
        $candidate = trim(explode(',', (string) $_SERVER[$header])[0]);
        if (filter_var($candidate, FILTER_VALIDATE_IP)) { return $candidate; }
    }
    return (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
}
function enforce_rate(string $scope, string $identity, int $maximum, int $seconds): void
{
    // Count first; the atomic increment also prevents parallel requests bypassing the threshold.
    rate_hit($scope, $identity, $seconds);
    $row = query('SELECT attempts FROM rate_limits WHERE bucket_key=?', [rate_key($scope, $identity)])->fetch();
    if ((int) $row['attempts'] > $maximum) {
        if ((int) $row['attempts'] === $maximum + 1) {
            // P5: record the moment a limit is first reached, once per window, without the identity itself.
            audit('throttled_' . str_replace('-', '_', $scope), 'blocked');
        }
        header('Retry-After: ' . $seconds);
        throw new HttpError(429, 'Too many requests. Please wait a few minutes before trying again.');
    }
}
/** Gives back one counted attempt, e.g. after a successful login, so normal use never trips the IP limit. */
function rate_release(string $scope, string $identity): void
{
    query('UPDATE rate_limits SET attempts=IF(attempts>0, attempts-1, 0) WHERE bucket_key=?', [rate_key($scope, $identity)]);
}
