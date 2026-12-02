<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';
$route = is_string($_GET['route'] ?? null) ? $_GET['route'] : 'welcome';
$method = $_SERVER['REQUEST_METHOD'];
try {
    if ($method === 'POST') {
        if (isset($_SERVER['CONTENT_LENGTH']) && (int) $_SERVER['CONTENT_LENGTH'] > 6 * 1024 * 1024) {
            throw new HttpError(413, 'The submitted form is too large. Choose a photo no larger than 5 MB.');
        }
        verify_csrf();
        // Fixed action map: no request-supplied filenames or callable names.
        $actions = ['login' => 'action_login', 'register' => 'action_register', 'logout' => 'action_logout',
            'password' => 'action_password', 'create_rider' => 'action_create_rider', 'toggle_user' => 'action_toggle_user',
            'create_parcel' => 'action_create_parcel', 'assign' => 'action_assign', 'status' => 'action_status',
            'retention' => 'action_retention'];
        if (!isset($actions[$route])) { throw new HttpError(404, 'This page was not found.'); }
        $actions[$route]();
    }
    if ($method !== 'GET') { header('Allow: GET, POST'); throw new HttpError(405, 'This request method is not allowed.'); }
    switch ($route) {
        case 'welcome': render('welcome', ['title' => 'Every parcel, accounted for']); break;
        case 'login':
        case 'register':
            if (current_user()) { redirect('home'); }
            render($route, ['title' => $route === 'login' ? 'Welcome back' : 'Create a Seller account']); break;
        case 'home':
            $user = require_user(); redirect($user['role'] === 'admin' ? 'dashboard' : 'parcels');
        case 'tracking': page_tracking(); break;
        case 'parcels': page_parcels(); break;
        case 'parcel': page_parcel(); break;
        case 'dashboard': page_dashboard(); break;
        case 'new_parcel': require_user(['seller']); render('new_parcel', ['title' => 'Register a parcel']); break;
        case 'users': page_users(); break;
        case 'logs': page_logs(); break;
        case 'photo': page_photo(); break;
        case 'system': page_system(); break;
        case 'account': require_user(); render('account', ['title' => 'Account settings']); break;
        default: throw new HttpError(404, 'This page was not found.');
    }
} catch (ValidationError $error) {
    flash($error->getMessage(), 'error');
    // Passwords and recipient details are not copied into session flash data.
    $destinations = ['login' => 'login', 'register' => 'register', 'password' => 'account',
        'create_rider' => 'users', 'toggle_user' => 'users', 'create_parcel' => 'new_parcel', 'assign' => 'parcel', 'status' => 'parcel', 'retention' => 'dashboard'];
    $destination = $destinations[$route] ?? 'home';
    $parameters = $destination === 'parcel' && ctype_digit((string) ($_POST['id'] ?? '')) ? ['id' => (int) $_POST['id']] : [];
    redirect($destination, $parameters);
} catch (HttpError $error) {
    http_response_code($error->status);
    render('error', ['title' => (string) $error->status, 'message' => $error->getMessage(), 'reference' => null]);
} catch (Throwable $error) {
    $reference = technical_error($error);
    http_response_code(500);
    // A database outage must not cause the error renderer to open another connection.
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>ParcelTrack · Request unavailable</title><link rel="stylesheet" href="' . e(asset('app.css')) . '"><body><main class="error-page panel"><h1>We could not complete that request.</h1><p>Please try again or contact the administrator.</p><p class="form-note">Support reference: ' . e($reference) . '</p><a class="button" href="' . e(url()) . '">Return to ParcelTrack</a></main></body></html>';
}
