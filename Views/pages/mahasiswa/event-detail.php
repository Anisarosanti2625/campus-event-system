<?php
$remaining = (int) $event['remaining'];
$quota = (int) $event['quota'];
$usedPct = $quota > 0 ? (($quota - $remaining) / $quota) * 100 : 0;
$claimed = (bool) ($event['claimed'] ?? false);
?>
<div class="mb-4">
    <a href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/mahasiswa/events" class="btn btn-ghost btn-sm"><i class="bi bi-arrow-left"></i> Kembali ke Event</a>
</div>

<div class="detail-hero mb-4">
    <div class="detail-hero-content">
        <div class="d-flex flex-wrap gap-2 mb-2">
            <span class="pill pill-teal"><?= htmlspecialchars($event['status'], ENT_QUOTES, 'UTF-8') ?></span>
            <span class="pill pill-dark"><i class="bi bi-ticket-perforated"></i> <?= htmlspecialchars((string) $remaining, ENT_QUOTES, 'UTF-8') ?> tiket tersisa</span>
        </div>
        <h1><?= htmlspecialchars($event['name'], ENT_QUOTES, 'UTF-8') ?></h1>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-8">
        <div class="surface mb-4">
            <div class="eyebrow">Tentang Event</div>
            <h2 class="h4 fw-bold mb-3">Deskripsi</h2>
            <p class="mb-0"><?= nl2br(htmlspecialchars($event['description'], ENT_QUOTES, 'UTF-8')) ?></p>
        </div>

        <div class="surface">
            <div class="eyebrow">Penyelenggara</div>
            <h2 class="h4 fw-bold mb-3">Informasi Event</h2>
            <div class="info-list">
                <div class="info-item">
                    <div class="info-ic"><i class="bi bi-person-badge"></i></div>
                    <div><div class="label">Penyelenggara</div><div class="value"><?= htmlspecialchars($event['organizer'], ENT_QUOTES, 'UTF-8') ?></div></div>
                </div>
                <div class="info-item">
                    <div class="info-ic"><i class="bi bi-calendar3"></i></div>
                    <div><div class="label">Tanggal & Waktu</div><div class="value"><?= htmlspecialchars($event['date'], ENT_QUOTES, 'UTF-8') ?>, <?= htmlspecialchars($event['time'], ENT_QUOTES, 'UTF-8') ?></div></div>
                </div>
                <div class="info-item">
                    <div class="info-ic"><i class="bi bi-geo-alt"></i></div>
                    <div><div class="label">Lokasi</div><div class="value"><?= htmlspecialchars($event['location'], ENT_QUOTES, 'UTF-8') ?></div></div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="surface detail-aside">
            <div class="eyebrow">Informasi Tiket</div>
            <div class="info-list mb-4">
                <div class="info-item">
                    <div class="info-ic"><i class="bi bi-calendar3"></i></div>
                    <div><div class="label">Tanggal & Waktu</div><div class="value"><?= htmlspecialchars($event['date'], ENT_QUOTES, 'UTF-8') ?>, <?= htmlspecialchars($event['time'], ENT_QUOTES, 'UTF-8') ?></div></div>
                </div>
                <div class="info-item">
                    <div class="info-ic"><i class="bi bi-geo-alt"></i></div>
                    <div><div class="label">Lokasi</div><div class="value"><?= htmlspecialchars($event['location'], ENT_QUOTES, 'UTF-8') ?></div></div>
                </div>
                <div class="info-item">
                    <div class="info-ic"><i class="bi bi-people"></i></div>
                    <div><div class="label">Kuota</div><div class="value"><?= htmlspecialchars((string) $remaining, ENT_QUOTES, 'UTF-8') ?> dari <?= htmlspecialchars((string) $quota, ENT_QUOTES, 'UTF-8') ?> tersedia</div></div>
                </div>
            </div>

            <div class="mb-4">
                <div class="d-flex justify-content-between small mb-2"><span class="text-muted-soft">Progress kuota</span><span class="text-teal fw-semibold"><?= htmlspecialchars((string) round($usedPct), ENT_QUOTES, 'UTF-8') ?>% terisi</span></div>
                <div class="quota-bar <?= $remaining <= 10 ? 'warn' : '' ?>"><span style="width: <?= htmlspecialchars((string) $usedPct, ENT_QUOTES, 'UTF-8') ?>%"></span></div>
            </div>

            <div id="claimFeedback" class="auth-alert mb-3 d-none" role="status" aria-live="polite"></div>

            <?php if ($claimed): ?>
                <a href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/mahasiswa/tickets" class="btn btn-outline-soft w-100 mb-2"><i class="bi bi-check2-circle"></i> Kamu Sudah Punya Tiket</a>
            <?php elseif ($remaining <= 0): ?>
                <button type="button" class="btn btn-ghost w-100 mb-2" disabled><i class="bi bi-x-circle"></i> Kuota Habis</button>
            <?php else: ?>
                <button type="button" id="claimTicketBtn" class="btn btn-primary w-100 mb-2" data-event-id="<?= (int) $event['id'] ?>"><i class="bi bi-ticket-perforated"></i> Klaim Tiket</button>
            <?php endif; ?>
            <p class="small text-muted-soft mb-0 text-center">Satu mahasiswa hanya dapat memiliki satu tiket untuk setiap event.</p>
        </div>
    </div>
</div>
