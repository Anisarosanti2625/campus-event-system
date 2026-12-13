<div class="page-header">
    <div class="eyebrow">Mahasiswa</div>
    <h2>Tiket Saya</h2>
    <p>Simpan dan tunjukkan QR Code tiketmu saat check-in di lokasi event.</p>
</div>

<?php if ($tickets === []): ?>
    <div class="surface">
        <div class="empty-state">
            <i class="bi bi-ticket-perforated"></i>
            <h3 class="h5 fw-bold mt-3">Belum ada tiket</h3>
            <p class="mb-4">Klaim tiket event yang masih tersedia untuk mulai mengumpulkan tiketmu.</p>
            <a href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/mahasiswa/events" class="btn btn-primary"><i class="bi bi-compass"></i> Jelajahi Event</a>
        </div>
    </div>
<?php endif; ?>

<div class="row g-4">
    <?php foreach ($tickets as $ticket): ?>
        <div class="col-md-6 col-xl-4">
            <article class="ticket-card">
                <div class="ticket-top">
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                        <span class="ticket-code"><?= htmlspecialchars($ticket['code'], ENT_QUOTES, 'UTF-8') ?></span>
                        <span class="status <?= htmlspecialchars($ticket['statusClass'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($ticket['status'], ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                    <h3 class="ticket-event"><?= htmlspecialchars($ticket['event'], ENT_QUOTES, 'UTF-8') ?></h3>
                    <div class="ticket-meta">
                        <span><i class="bi bi-calendar3"></i> <?= htmlspecialchars($ticket['date'], ENT_QUOTES, 'UTF-8') ?></span>
                        <span><i class="bi bi-geo-alt"></i> <?= htmlspecialchars($ticket['location'], ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                </div>
                <div class="ticket-bottom">
                    <div>
                        <div class="small text-muted-soft mb-1">Tunjukkan saat check-in</div>
                        <div class="fw-semibold">QR Code Tiket</div>
                        <div class="small text-muted-soft mt-1">Status: <span class="text-white fw-semibold"><?= htmlspecialchars($ticket['status_code'], ENT_QUOTES, 'UTF-8') ?></span></div>
                    </div>
                    <div class="qr-box">
                        <img src="<?= htmlspecialchars($baseUrl . '/mahasiswa/tickets/' . (int) $ticket['id'] . '/qr', ENT_QUOTES, 'UTF-8') ?>" width="160" height="160" loading="lazy" alt="QR Code <?= htmlspecialchars($ticket['code'], ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                </div>
            </article>
        </div>
    <?php endforeach; ?>
</div>
