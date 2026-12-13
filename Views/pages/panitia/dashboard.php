<div class="page-header d-flex flex-column flex-md-row justify-content-between align-items-md-end gap-3">
    <div>
        <div class="eyebrow">Panitia</div>
        <h2>Dashboard Panitia</h2>
        <p>Pantau performa event, tiket terbit, dan aktivitas check-in secara ringkas.</p>
    </div>
    <a href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/panitia/events/form" class="btn btn-primary"><i class="bi bi-plus-lg"></i> Buat Event</a>
</div>

<div class="row g-4 mb-4">
    <?php
    $fallbackIcons = ['bi-calendar-event', 'bi-ticket-perforated', 'bi-qr-code-scan', 'bi-box-seam'];
    $fallbackTones = ['ic-teal', 'ic-orange', 'ic-success', 'ic-teal'];
    foreach ($stats as $i => $stat):
        $icon = (string) ($stat['icon'] ?? ($fallbackIcons[$i] ?? 'bi-bar-chart'));
        $tone = (string) ($stat['tone'] ?? '');
        $toneClass = $fallbackTones[$i] ?? 'ic-teal';
        if ($tone === 'orange') $toneClass = 'ic-orange';
        if ($tone === 'success') $toneClass = 'ic-success';
        if ($tone === 'teal') $toneClass = 'ic-teal';
    ?>
        <div class="col-6 col-xl-3">
            <div class="stat-card">
                <div class="stat-icon <?= htmlspecialchars($toneClass, ENT_QUOTES, 'UTF-8') ?>"><i class="bi <?= htmlspecialchars($icon, ENT_QUOTES, 'UTF-8') ?>"></i></div>
                <div class="stat-label"><?= htmlspecialchars((string) $stat['label'], ENT_QUOTES, 'UTF-8') ?></div>
                <div class="stat-value"><?= htmlspecialchars((string) $stat['value'], ENT_QUOTES, 'UTF-8') ?></div>
                <div class="stat-meta"><?= htmlspecialchars((string) ($stat['meta'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<div class="row g-4">
    <div class="col-xl-8">
        <div class="surface h-100">
            <div class="section-head">
                <div>
                    <h3 class="h5">Event Terbaru</h3>
                    <p>Ringkasan event yang Anda kelola.</p>
                </div>
                <a href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/panitia/events" class="btn btn-ghost btn-sm">Kelola Semua</a>
            </div>
            <?php if (empty($recentEvents)): ?>
                <div class="empty-state py-4">
                    <div class="empty-icon"><i class="bi bi-calendar-plus"></i></div>
                    <h4>Belum ada event</h4>
                    <p>Buat event pertama Anda agar mahasiswa dapat mulai mendaftar.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table align-middle mb-0 table-stack" id="recentEventsTable">
                        <thead><tr><th>Event</th><th>Tanggal</th><th>Kuota</th><th>Sisa</th><th>Status</th></tr></thead>
                        <tbody>
                        <?php foreach ($recentEvents as $event):
                            $quota = (int) ($event['quota'] ?? 0);
                            $remaining = (int) ($event['remaining'] ?? 0);
                            $issued = (int) ($event['tickets_issued'] ?? 0);
                            $eventStatus = (string) ($event['status'] ?? 'Aktif');
                            $pill = $eventStatus === 'Selesai' ? 'pill-gray' : ($eventStatus === 'Mendatang' ? 'pill-teal' : ($remaining <= 0 && $quota > 0 ? 'pill-orange' : 'pill-teal'));
                        ?>
                            <tr>
                                <td data-label="Event">
                                    <div class="fw-semibold"><?= htmlspecialchars((string) $event['name'], ENT_QUOTES, 'UTF-8') ?></div>
                                    <div class="small text-muted-soft"><?= htmlspecialchars((string) $event['location'], ENT_QUOTES, 'UTF-8') ?></div>
                                </td>
                                <td data-label="Tanggal"><?= htmlspecialchars((string) $event['date'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td data-label="Kuota"><?= $issued ?> / <?= $quota ?></td>
                                <td data-label="Sisa"><?= $remaining ?></td>
                                <td data-label="Status"><span class="pill <?= $pill ?>"><?= htmlspecialchars($remaining <= 0 && $quota > 0 && $eventStatus !== 'Selesai' ? 'Penuh' : $eventStatus, ENT_QUOTES, 'UTF-8') ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="surface h-100">
            <div class="section-head">
                <div>
                    <h3 class="h5">Aksi Cepat</h3>
                    <p>Pintasan untuk tugas panitia.</p>
                </div>
            </div>
            <div class="d-grid gap-3">
                <a href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/panitia/events/form" class="quick-action">
                    <div class="quick-icon ic-teal"><i class="bi bi-plus-circle"></i></div>
                    <div><div class="fw-semibold">Tambah Event Baru</div><div class="small text-muted-soft">Buat dan publikasikan event.</div></div>
                    <i class="bi bi-chevron-right ms-auto text-muted-soft"></i>
                </a>
                <a href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/panitia/scan" class="quick-action">
                    <div class="quick-icon ic-orange"><i class="bi bi-qr-code-scan"></i></div>
                    <div><div class="fw-semibold">Mulai Scan QR</div><div class="small text-muted-soft">Verifikasi tiket peserta.</div></div>
                    <i class="bi bi-chevron-right ms-auto text-muted-soft"></i>
                </a>
                <a href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/panitia/participants" class="quick-action">
                    <div class="quick-icon ic-success"><i class="bi bi-people"></i></div>
                    <div><div class="fw-semibold">Lihat Peserta</div><div class="small text-muted-soft">Pantau pendaftar dan check-in.</div></div>
                    <i class="bi bi-chevron-right ms-auto text-muted-soft"></i>
                </a>
            </div>
        </div>
    </div>
</div>
