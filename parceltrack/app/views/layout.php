<?php $viewer = current_user(); $notification = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); $active = is_string($_GET['route'] ?? null) ? $_GET['route'] : 'welcome'; ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#123c36">
    <meta name="description" content="ParcelTrack Lite — parcel registration, delivery updates and private public tracking.">
    <title><?= e($title ?? 'ParcelTrack') ?> · ParcelTrack Lite</title>
    <link rel="icon" href="<?= e(asset('favicon.svg')) ?>" type="image/svg+xml">
    <link rel="stylesheet" href="<?= e(asset('app.css')) ?>">
    <script src="<?= e(asset('app.js')) ?>" defer></script>
</head>
<body class="<?= $viewer ? 'workspace' : 'public-site' ?>">
<a class="skip-link" href="#main">Skip to content</a>
<?php if ($viewer): ?>
<aside class="sidebar" id="sidebar">
    <button class="sidebar-close" type="button" aria-label="Close navigation">×</button>
    <a class="brand" href="<?= e(url('home')) ?>"><span class="brand-mark">P<span>↗</span></span><span>ParcelTrack<small>LITE / RAPIDEXPRESS</small></span></a>
    <p class="nav-label">WORKSPACE</p>
    <nav aria-label="Workspace navigation">
        <?php if ($viewer['role'] === 'admin'): ?><a class="nav-link <?= $active === 'dashboard' ? 'active' : '' ?>" href="<?= e(url('dashboard')) ?>"><span aria-hidden="true">▦</span> Overview</a><?php endif ?>
        <a class="nav-link <?= in_array($active, ['parcels','parcel']) ? 'active' : '' ?>" href="<?= e(url('parcels')) ?>"><span aria-hidden="true">▱</span> <?= $viewer['role'] === 'rider' ? 'My deliveries' : 'Parcels' ?></a>
        <?php if ($viewer['role'] === 'seller'): ?><a class="nav-link <?= $active === 'new_parcel' ? 'active' : '' ?>" href="<?= e(url('new_parcel')) ?>"><span aria-hidden="true">＋</span> Register parcel</a><?php endif ?>
        <?php if ($viewer['role'] === 'admin'): ?>
        <a class="nav-link <?= $active === 'users' ? 'active' : '' ?>" href="<?= e(url('users')) ?>"><span aria-hidden="true">♙</span> People</a>
        <a class="nav-link <?= $active === 'logs' ? 'active' : '' ?>" href="<?= e(url('logs')) ?>"><span aria-hidden="true">≡</span> Activity log</a>
        <a class="nav-link <?= $active === 'system' ? 'active' : '' ?>" href="<?= e(url('system')) ?>"><span aria-hidden="true">✓</span> System check</a>
        <?php endif ?>
        <p class="nav-label">QUICK ACCESS</p>
        <a class="nav-link <?= $active === 'tracking' ? 'active' : '' ?>" href="<?= e(url('tracking')) ?>"><span aria-hidden="true">⌕</span> Public tracking</a>
        <a class="nav-link <?= $active === 'account' ? 'active' : '' ?>" href="<?= e(url('account')) ?>"><span aria-hidden="true">⚙</span> Account settings</a>
    </nav>
    <div class="sidebar-note"><span class="live-dot"></span> Every parcel, accounted for.<p>A clear view from registration to the final doorstep.</p></div>
    <div class="sidebar-user"><span class="avatar"><?= e(mb_strtoupper(mb_substr($viewer['fullname'], 0, 1))) ?></span><div><strong><?= e($viewer['fullname']) ?></strong><small><?= e(ucfirst($viewer['role'])) ?> workspace</small></div></div>
</aside>
<div class="workspace-main">
    <header class="topbar"><div><button class="menu-toggle" type="button" aria-controls="sidebar" aria-expanded="false" aria-label="Toggle navigation">☰</button><span class="breadcrumb">Workspace <span>/</span> <?= e($title ?? '') ?></span></div><div class="topbar-actions"><span class="role-pill"><?= e(ucfirst($viewer['role'])) ?></span><form method="post" action="<?= e(url('logout')) ?>"><?= csrf_input() ?><button class="text-button" type="submit">Sign out ↗</button></form></div></header>
<?php else: ?>
<header class="public-header"><a class="brand" href="<?= e(url()) ?>"><span class="brand-mark">P<span>↗</span></span><span>ParcelTrack<small>LITE / RAPIDEXPRESS</small></span></a><nav aria-label="Main navigation"><a href="<?= e(url('tracking')) ?>">Track a parcel</a><a class="button small secondary" href="<?= e(url('login')) ?>">Sign in <span>↗</span></a></nav></header>
<?php endif ?>
<main id="main" class="<?= $viewer ? 'content' : 'public-content' ?>">
    <?php if ($notification): ?><div class="alert <?= $notification['type'] === 'error' ? 'error' : 'success' ?>" role="<?= $notification['type'] === 'error' ? 'alert' : 'status' ?>"><?= e($notification['message']) ?></div><?php endif ?>
    <?php require $view; ?>
</main>
<footer class="footer"><span>© <?= date('Y') ?> ParcelTrack Lite · RapidExpress</span><span>Coursework demonstration · fictional data only</span></footer>
<?php if ($viewer): ?></div><?php endif ?>
</body>
</html>
