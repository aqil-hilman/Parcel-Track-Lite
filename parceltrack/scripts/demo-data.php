<?php
declare(strict_types=1);
// Fictional demonstration data shared by setup.php (local) and prepare-hosting.php (InfinityFree).
// P4: no password is written in source code. Each run generates new random passwords,
// shows them once to the person running the script, and stores only bcrypt hashes.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

function demo_password(array $avoid): string
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
    do {
        $groups = [];
        for ($g = 0; $g < 4; $g++) {
            $chunk = '';
            for ($i = 0; $i < 4; $i++) { $chunk .= $alphabet[random_int(0, strlen($alphabet) - 1)]; }
            $groups[] = $chunk;
        }
        $password = implode('-', $groups);
        $clash = false;
        foreach ($avoid as $word) { if (strlen($word) >= 4 && stripos($password, $word) !== false) { $clash = true; } }
    } while ($clash);
    return $password;
}

/** @return list<array{name:string,email:string,role:string,password:string}> */
function demo_accounts(): array
{
    $people = [
        ['Maya Admin', 'admin@example.com', 'admin'],
        ['Aina Seller', 'seller@example.com', 'seller'],
        ['Danial Rider', 'rider@example.com', 'rider'],
        ['Nur Seller', 'seller2@example.com', 'seller'],
        ['Iman Rider', 'rider2@example.com', 'rider'],
        ['Spare Lockout Demo', 'lockout@example.com', 'seller'],
    ];
    $accounts = [];
    foreach ($people as [$name, $email, $role]) {
        $avoid = array_merge(explode(' ', strtolower($name)), [strtok($email, '@')]);
        $accounts[] = ['name' => $name, 'email' => $email, 'role' => $role, 'password' => demo_password($avoid)];
    }
    return $accounts;
}

/** Seven fictional parcels: [status, seller email, rider email or null]. */
function demo_parcels(): array
{
    $plan = [];
    foreach (['Registered', 'Assigned', 'Out for Delivery', 'Registered', 'Assigned', 'Registered', 'Out for Delivery'] as $index => $status) {
        $plan[] = [
            'status' => $status,
            'seller' => $index < 5 ? 'seller@example.com' : 'seller2@example.com',
            'rider' => $status === 'Registered' ? null : ($index < 5 ? 'rider@example.com' : 'rider2@example.com'),
            'tracking' => 'PT-' . strtoupper(bin2hex(random_bytes(12))),
            'name' => 'Demo Recipient ' . ($index + 1),
            'phone' => '+60 12-345 6789',
            'address' => ($index + 1) . ' Jalan Contoh, 06000 Changlun, Kedah (FICTIONAL DEMO)',
            'weight' => number_format(($index + 1) * 0.75, 2, '.', ''),
            'minutes_ago' => 60 * (10 - $index),
        ];
    }
    return $plan;
}

function demo_credentials_text(array $accounts, string $where): string
{
    $text = "ParcelTrack Lite - fake demonstration accounts ($where)\n"
        . "Generated " . gmdate('Y-m-d H:i') . " UTC. KEEP PRIVATE: do not upload, commit, screenshot or submit these passwords.\n"
        . "Use lockout@example.com for the brute-force demo so the real demo accounts stay usable.\n\n";
    foreach ($accounts as $account) {
        $text .= str_pad(ucfirst($account['role']), 8) . str_pad($account['email'], 24) . $account['password'] . "\n";
    }
    return $text;
}
