<?php
declare(strict_types=1);

function page_tracking(): void
{
    $history = [];
    $searched = isset($_GET['tracking']);
    $tracking = is_string($_GET['tracking'] ?? null) ? strtoupper(trim($_GET['tracking'])) : '';
    if ($searched) {
        enforce_rate('tracking', request_ip(), 30, 300);
        if (preg_match('/^PT-[A-F0-9]{24}$/D', $tracking)) {
            // Explicit column selection prevents accidental disclosure of recipient details.
            $history = query('SELECT h.status,h.changed_at FROM status_history h JOIN parcels p ON p.id=h.parcel_id '
                . 'WHERE p.tracking_number=? ORDER BY h.id DESC', [$tracking])->fetchAll();
        }
    }
    render('tracking', compact('history', 'searched', 'tracking') + ['title' => 'Track a parcel']);
}

function page_parcels(): void
{
    $user = require_user();
    $search = is_string($_GET['search'] ?? null) ? mb_substr(trim($_GET['search']), 0, 100) : '';
    $filter = is_string($_GET['status'] ?? null) && in_array($_GET['status'], statuses(), true) ? $_GET['status'] : '';
    $page = max(1, min(100000, (int) ($_GET['page'] ?? 1)));
    $where = ['1=1']; $parameters = [];
    if ($user['role'] === 'seller') { $where[] = 'p.seller_id=?'; $parameters[] = $user['id']; }
    if ($user['role'] === 'rider') { $where[] = 'p.assigned_rider_id=?'; $parameters[] = $user['id']; }
    if ($search !== '') {
        $where[] = '(p.tracking_number LIKE ? OR p.recipient_name LIKE ?)';
        $parameters[] = '%' . $search . '%'; $parameters[] = '%' . $search . '%';
    }
    if ($filter) { $where[] = 'p.current_status=?'; $parameters[] = $filter; }
    $clause = implode(' AND ', $where);
    $total = (int) query('SELECT COUNT(*) FROM parcels p WHERE ' . $clause, $parameters)->fetchColumn();
    $page = min($page, max(1, (int) ceil($total / 12)));
    $offset = ($page - 1) * 12;
    $parcels = query('SELECT p.*,r.fullname AS rider_name FROM parcels p LEFT JOIN users r ON r.id=p.assigned_rider_id '
        . 'WHERE ' . $clause . ' ORDER BY p.id DESC LIMIT 12 OFFSET ' . $offset, $parameters)->fetchAll();
    render('parcels', compact('parcels', 'user', 'search', 'filter', 'page', 'total') + ['title' => $user['role'] === 'rider' ? 'My deliveries' : 'Parcels']);
}

function page_parcel(): void
{
    $user = require_user();
    $parcel = parcel_for_user(positive_id($_GET['id'] ?? null), $user);
    $history = query('SELECT h.*,u.fullname AS actor_name FROM status_history h JOIN users u ON u.id=h.changed_by WHERE parcel_id=? ORDER BY h.id DESC', [$parcel['id']])->fetchAll();
    $riders = $user['role'] === 'admin' ? query("SELECT id,fullname FROM users WHERE role='rider' AND is_active=1 ORDER BY fullname")->fetchAll() : [];
    render('parcel', compact('user', 'parcel', 'history', 'riders') + ['title' => $parcel['tracking_number']]);
}

function page_dashboard(): void
{
    $admin = require_user(['admin']);
    try {
        run_retention_if_due((int) $admin['id']);
    } catch (Throwable $error) {
        technical_error($error); // The dashboard still opens; the Admin can retry with the button.
    }
    $retention = ['eligible' => run_retention(false)['eligible'], 'last_run' => retention_last_run()];
    $counts = array_fill_keys(statuses(), 0);
    foreach (query('SELECT current_status,COUNT(*) AS total FROM parcels GROUP BY current_status')->fetchAll() as $row) {
        $counts[$row['current_status']] = (int) $row['total'];
    }
    $activeRiders = (int) query("SELECT COUNT(*) FROM users WHERE role='rider' AND is_active=1")->fetchColumn();
    $recent = query('SELECT p.*,r.fullname AS rider_name FROM parcels p LEFT JOIN users r ON r.id=p.assigned_rider_id ORDER BY p.id DESC LIMIT 6')->fetchAll();
    $stranded = (int) query("SELECT COUNT(*) FROM parcels p JOIN users r ON r.id=p.assigned_rider_id WHERE r.is_active=0 AND p.current_status IN ('Assigned','Out for Delivery')")->fetchColumn();
    render('dashboard', compact('counts', 'activeRiders', 'recent', 'retention', 'stranded') + ['title' => 'Overview']);
}

function page_users(): void
{
    require_user(['admin']);
    $users = query('SELECT id,fullname,email,role,is_active,created_at FROM users ORDER BY FIELD(role,\'admin\',\'rider\',\'seller\'),id DESC')->fetchAll();
    render('users', compact('users') + ['title' => 'People']);
}

function page_logs(): void
{
    require_user(['admin']);
    $events = query('SELECT a.*,u.fullname FROM audit_logs a LEFT JOIN users u ON u.id=a.actor_user_id ORDER BY a.id DESC LIMIT 100')->fetchAll();
    render('logs', compact('events') + ['title' => 'Activity log']);
}

function page_photo(): never
{
    $user = require_user();
    $id = positive_id($_GET['id'] ?? null);
    $row = query('SELECT id,parcel_id,proof_photo_key FROM status_history WHERE id=?', [$id])->fetch();
    if (!$row || !$row['proof_photo_key']) { throw new HttpError(404, 'Photo not found.'); }
    parcel_for_user((int) $row['parcel_id'], $user);
    if (!preg_match('/^[a-f0-9]{48}\.(jpg|png)$/D', $row['proof_photo_key'])) { throw new HttpError(404, 'Photo not found.'); }
    $path = APP_ROOT . '/storage/proofs/' . $row['proof_photo_key'];
    if (!is_file($path)) { throw new HttpError(404, 'Photo not found.'); }
    header('Content-Type: ' . (str_ends_with($path, '.png') ? 'image/png' : 'image/jpeg'));
    header('Content-Length: ' . filesize($path));
    header('Content-Disposition: inline; filename="delivery-proof.' . pathinfo($path, PATHINFO_EXTENSION) . '"');
    readfile($path);
    exit;
}

/** Admin-only deployment check: shows what the hosting provides without revealing any secret values. */
function page_system(): void
{
    require_user(['admin']);
    $writable = fn(string $folder) => is_dir(APP_ROOT . '/storage/' . $folder) && is_writable(APP_ROOT . '/storage/' . $folder);
    $tables = array_column(query('SHOW TABLES')->fetchAll(PDO::FETCH_NUM), 0);
    $checks = [
        ['PHP version 8.1 or newer', PHP_VERSION_ID >= 80100, PHP_VERSION],
        ['PDO MySQL extension', extension_loaded('pdo_mysql'), extension_loaded('pdo_mysql') ? 'Loaded' : 'Missing'],
        ['GD image extension (photo re-encoding)', extension_loaded('gd'), extension_loaded('gd') ? 'Loaded' : 'Missing'],
        ['Fileinfo extension (content check)', class_exists('finfo'), class_exists('finfo') ? 'Loaded' : 'Missing (getimagesize fallback in use)'],
        ['Database tables', count(array_intersect(['users', 'parcels', 'status_history', 'audit_logs', 'rate_limits'], $tables)) === 5, count($tables) . ' tables found'],
        ['storage/proofs writable', $writable('proofs'), $writable('proofs') ? 'Yes' : 'No'],
        ['storage/logs writable', $writable('logs'), $writable('logs') ? 'Yes' : 'No'],
        ['storage/sessions writable', $writable('sessions'), $writable('sessions') ? 'Yes' : 'No (PHP default session folder in use)'],
        ['Connection uses HTTPS', is_https(), is_https() ? 'Yes' : 'No'],
        ['HTTPS enforced (force_https)', (bool) config('force_https', false), config('force_https', false) ? 'On' : 'Off: turn on after SSL works'],
        ['Upload limit at least 5 MB', ini_bytes('upload_max_filesize') >= 5 * 1024 * 1024, (string) ini_get('upload_max_filesize')],
        ['POST limit at least 6 MB', ini_bytes('post_max_size') >= 6 * 1024 * 1024, (string) ini_get('post_max_size')],
        ['Errors hidden from visitors', ini_get('display_errors') === '0' || ini_get('display_errors') === '', 'display_errors=' . var_export(ini_get('display_errors'), true)],
    ];
    $clientIp = request_ip();
    render('system', compact('checks', 'clientIp') + ['title' => 'System check']);
}

/** Converts php.ini sizes such as 8M or 1G to bytes (works on PHP 8.1). */
function ini_bytes(string $name): int
{
    $value = trim((string) ini_get($name));
    $number = (int) $value;
    return match (strtoupper(substr($value, -1))) { 'G' => $number * 1073741824, 'M' => $number * 1048576, 'K' => $number * 1024, default => $number };
}
