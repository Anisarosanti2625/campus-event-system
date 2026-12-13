<?php
/** @var string $title */
/** @var string $content */
/** @var string $baseUrl */
/** @var string $layout */
/** @var string $activePage */

$appName = $appName ?? 'Campus Event System';
$layout = $layout ?? 'public';
$activePage = $activePage ?? '';
$bodyClass = 'layout-' . preg_replace('/[^a-z-]/', '', $layout);

$currentUser = is_array($currentUser ?? null) ? $currentUser : null;
$userRole = $currentUser !== null ? strtolower((string) ($currentUser['role'] ?? '')) : '';
$displayName = $currentUser !== null ? (string) ($currentUser['name'] ?? '') : '';
$displayEmail = $currentUser !== null ? (string) ($currentUser['email'] ?? '') : '';
$displayNim = $currentUser !== null ? (string) ($currentUser['nim'] ?? '') : '';
$displayMeta = $userRole === 'panitia' ? $displayEmail : ($displayNim !== '' ? $displayNim : $displayEmail);
$initials = '?';

if ($displayName !== '') {
    $nameParts = preg_split('/\s+/', trim($displayName)) ?: [];
    $initials = strtoupper(substr((string) ($nameParts[0] ?? ''), 0, 1) . substr((string) ($nameParts[1] ?? ''), 0, 1));
}

$mahasiswaNav = [
    ['key' => 'dashboard', 'label' => 'Dashboard', 'href' => $baseUrl . '/mahasiswa/dashboard', 'icon' => 'bi-grid-1x2'],
    ['key' => 'events', 'label' => 'Jelajah Event', 'href' => $baseUrl . '/mahasiswa/events', 'icon' => 'bi-compass'],
    ['key' => 'tickets', 'label' => 'Tiket Saya', 'href' => $baseUrl . '/mahasiswa/tickets', 'icon' => 'bi-ticket-perforated'],
    ['key' => 'profile', 'label' => 'Profil', 'href' => $baseUrl . '/mahasiswa/profile', 'icon' => 'bi-person'],
];

$panitiaNav = [
    ['key' => 'dashboard', 'label' => 'Dashboard', 'href' => $baseUrl . '/panitia/dashboard', 'icon' => 'bi-grid-1x2'],
    ['key' => 'manage-events', 'label' => 'Kelola Event', 'href' => $baseUrl . '/panitia/events', 'icon' => 'bi-calendar-event'],
    ['key' => 'participants', 'label' => 'Data Peserta', 'href' => $baseUrl . '/panitia/participants', 'icon' => 'bi-people'],
    ['key' => 'scan', 'label' => 'Scan QR', 'href' => $baseUrl . '/panitia/scan', 'icon' => 'bi-qr-code-scan'],
];

$navItems = $layout === 'panitia' ? $panitiaNav : ($layout === 'mahasiswa' ? $mahasiswaNav : []);
$roleLabel = $userRole === 'panitia'
    ? 'Panitia'
    : ($userRole === 'mahasiswa' ? 'Mahasiswa' : ($layout === 'panitia' ? 'Panitia' : ($layout === 'mahasiswa' ? 'Mahasiswa' : '')));
$dashboardHref = $baseUrl . ($userRole === 'panitia' ? '/panitia/dashboard' : '/mahasiswa/dashboard');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#F8F6F0">
    <meta name="csrf-token" content="<?= htmlspecialchars(\App\Core\Csrf::token(), ENT_QUOTES, 'UTF-8') ?>">
    <meta name="app-base-url" content="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>">
    <title><?= htmlspecialchars($title . ' | ' . $appName, ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,500;9..144,600;9..144,700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/assets/css/app.css">
</head>
<body class="<?= htmlspecialchars($bodyClass, ENT_QUOTES, 'UTF-8') ?>">
<div class="app-bg" aria-hidden="true">
    <span class="bg-aura bg-aura-mint"></span>
    <span class="bg-aura bg-aura-gold"></span>
    <span class="bg-campus"></span>
    <span class="bg-leaves"></span>
    <span class="bg-waves"></span>
</div>

<?php if ($layout === 'public'): ?>
    <nav class="navbar navbar-expand-lg site-nav sticky-top">
        <div class="container-xl">
            <a class="brand" href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/">
                <span class="brand-mark"><i class="bi bi-hexagon-fill"></i></span>
                <span>Campus<span class="text-teal">Event</span></span>
            </a>
            <button class="navbar-toggler nav-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#publicNav" aria-controls="publicNav" aria-expanded="false" aria-label="Toggle navigation">
                <i class="bi bi-list"></i>
            </button>
            <div class="collapse navbar-collapse" id="publicNav">
                <ul class="navbar-nav ms-auto align-items-lg-center gap-lg-2 nav-links">
                    <li class="nav-item"><a class="nav-link <?= $activePage === 'home' ? 'active' : '' ?>" href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/">Beranda</a></li>
                    <?php if ($currentUser === null): ?>
                        <li class="nav-item"><a class="nav-link" href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/mahasiswa/events">Event</a></li>
                        <li class="nav-item"><a class="nav-link <?= $activePage === 'login' ? 'active' : '' ?>" href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/login">Masuk</a></li>
                        <li class="nav-item ms-lg-2"><a class="btn btn-primary-soft" href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/register">Daftar Mahasiswa</a></li>
                    <?php else: ?>
                        <?php if ($userRole === 'mahasiswa'): ?>
                            <li class="nav-item"><a class="nav-link" href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/mahasiswa/events">Event</a></li>
                        <?php endif; ?>
                        <li class="nav-item"><a class="nav-link" href="<?= htmlspecialchars($dashboardHref, ENT_QUOTES, 'UTF-8') ?>">Dashboard</a></li>
                        <li class="nav-item ms-lg-2"><button type="button" id="logoutBtn" class="btn btn-outline-soft"><i class="bi bi-box-arrow-right"></i> Keluar</button></li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </nav>
    <main class="page-main"><?= $content ?></main>
    <footer class="site-footer">
        <div class="container-xl d-flex flex-column flex-md-row gap-2 justify-content-between align-items-md-center">
            <div class="brand brand-sm"><span class="brand-mark"><i class="bi bi-hexagon-fill"></i></span><span>Campus<span class="text-teal">Event</span></span></div>
            <p class="mb-0 footer-copy">Platform event kampus dengan tiket digital dan check-in QR.</p>
        </div>
    </footer>

<?php elseif ($layout === 'auth'): ?>
    <main class="auth-main">
        <div class="container-xl">
            <a class="brand auth-brand" href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/">
                <span class="brand-mark"><i class="bi bi-hexagon-fill"></i></span>
                <span>Campus<span class="text-teal">Event</span></span>
            </a>
            <?= $content ?>
        </div>
    </main>

<?php else: ?>
    <div class="app-shell">
        <aside class="app-sidebar" id="appSidebar" aria-label="Navigasi utama">
            <div class="sidebar-head">
                <a class="brand" href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/">
                    <span class="brand-mark"><i class="bi bi-hexagon-fill"></i></span>
                    <span>Campus<span class="text-teal">Event</span></span>
                </a>
                <button class="sidebar-close d-xl-none" type="button" data-sidebar-close aria-label="Tutup menu"><i class="bi bi-x-lg"></i></button>
            </div>
            <div class="sidebar-role">
                <span class="role-pill"><i class="bi bi-shield-check"></i> <?= htmlspecialchars($roleLabel, ENT_QUOTES, 'UTF-8') ?></span>
                <p class="mb-0">Kelola aktivitas event kampus dengan cepat dan teratur.</p>
            </div>
            <nav class="sidebar-nav">
                <?php foreach ($navItems as $item): ?>
                    <a class="sidebar-link <?= $activePage === $item['key'] ? 'active' : '' ?>" href="<?= htmlspecialchars($item['href'], ENT_QUOTES, 'UTF-8') ?>">
                        <i class="bi <?= htmlspecialchars($item['icon'], ENT_QUOTES, 'UTF-8') ?>"></i>
                        <span><?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?></span>
                    </a>
                <?php endforeach; ?>
            </nav>
            <div class="sidebar-foot">
                <div class="sidebar-user">
                    <div class="avatar"><?= htmlspecialchars($initials, ENT_QUOTES, 'UTF-8') ?></div>
                    <div>
                        <div class="name"><?= htmlspecialchars($displayName !== '' ? $displayName : 'Pengguna', ENT_QUOTES, 'UTF-8') ?></div>
                        <div class="meta"><?= htmlspecialchars($displayMeta, ENT_QUOTES, 'UTF-8') ?></div>
                    </div>
                </div>
                <button type="button" id="logoutBtn" class="btn btn-ghost w-100"><i class="bi bi-box-arrow-right"></i> Keluar</button>
            </div>
        </aside>
        <div class="sidebar-backdrop" data-sidebar-close aria-hidden="true"></div>

        <div class="app-content">
            <header class="app-topbar">
                <button class="sidebar-toggle d-xl-none" type="button" data-sidebar-open aria-controls="appSidebar" aria-expanded="false" aria-label="Buka menu"><i class="bi bi-list"></i></button>
                <div>
                    <div class="topbar-eyebrow"><?= htmlspecialchars($roleLabel, ENT_QUOTES, 'UTF-8') ?> Area</div>
                    <h1 class="topbar-title"><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></h1>
                </div>
                <div class="topbar-actions">
                    <div class="search-shell d-none d-md-flex">
                        <i class="bi bi-search"></i>
                        <input type="text" class="form-control" placeholder="Cari event, tiket, peserta..." aria-label="Cari">
                    </div>
                    <button class="icon-btn" type="button" aria-label="Notifikasi"><i class="bi bi-bell"></i><span class="dot"></span></button>
                </div>
            </header>
            <main class="app-main"><?= $content ?></main>
        </div>
    </div>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/assets/js/app.js"></script>
</body>
</html>
