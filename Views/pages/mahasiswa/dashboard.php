<div class="page-header d-flex flex-column flex-md-row justify-content-between align-items-md-end gap-3">
    <div>
        <div class="eyebrow">Mahasiswa</div>
        <h2>Dashboard Mahasiswa</h2>
        <p>Selamat datang kembali, <?= htmlspecialchars($currentUser['name'] ?? 'Mahasiswa', ENT_QUOTES, 'UTF-8') ?>. Pantau event, tiket, dan aktivitas kampusmu.</p>
    </div>
    <a href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/mahasiswa/events" class="btn btn-primary"><i class="bi bi-compass"></i> Jelajahi Event</a>
</div>

<div class="row g-4 mb-4">
    <?php foreach ($stats as $stat): ?>
        <?php
            $tone = $stat['tone'] ?? 'teal';
            $iconStyle = $tone === 'orange' ? 'ic-orange' : ($tone === 'success' ? 'ic-success' : 'ic-teal');
        ?>
        <div class="col-6 col-xl-3">
            <div class="stat-card">
                <div class="stat-icon <?= htmlspecialchars($iconStyle, ENT_QUOTES, 'UTF-8') ?>"><i class="bi <?= htmlspecialchars($stat['icon'], ENT_QUOTES, 'UTF-8') ?>"></i></div>
                <div class="stat-label"><?= htmlspecialchars($stat['label'], ENT_QUOTES, 'UTF-8') ?></div>
                <div class="stat-value"><?= htmlspecialchars($stat['value'], ENT_QUOTES, 'UTF-8') ?></div>
                <div class="stat-meta"><?= htmlspecialchars($stat['meta'], ENT_QUOTES, 'UTF-8') ?></div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<div class="row g-4">
    <div class="col-xl-8">
        <div class="surface mb-4">
            <div class="section-head">
                <div>
                    <h3 class="h5">Event Mendatang</h3>
                    <p>Rekomendasi event yang bisa kamu ikuti selanjutnya.</p>
                </div>
                <a href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/mahasiswa/events" class="btn btn-sm btn-outline-soft">Lihat Semua</a>
            </div>
            <div class="row g-3">
                <?php if ($upcomingEvents === []): ?>
                    <div class="col-12">
                        <div class="empty-state"><i class="bi bi-calendar-x"></i><h3 class="h6 fw-bold mt-3">Belum ada event</h3><p class="mb-0">Event yang tersedia akan muncul di sini.</p></div>
                    </div>
                <?php endif; ?>
                <?php foreach (array_slice($upcomingEvents, 0, 2) as $event): ?>
                    <?php $remaining = (int) $event['remaining']; $quota = (int) $event['quota']; $usedPct = $quota > 0 ? (($quota - $remaining) / $quota) * 100 : 0; ?>
                    <div class="col-md-6">
                        <article class="event-card">
                            <div class="event-media">
                                <div class="event-badges">
                                    <span class="pill pill-teal"><?= htmlspecialchars($event['status'], ENT_QUOTES, 'UTF-8') ?></span>
                                    <span class="pill <?= $remaining === 0 ? 'pill-danger' : 'pill-dark' ?>"><?= $remaining === 0 ? 'Penuh' : $remaining . ' tersisa' ?></span>
                                </div>
                            </div>
                            <div class="event-body">
                                <h3 class="event-title"><?= htmlspecialchars($event['name'], ENT_QUOTES, 'UTF-8') ?></h3>
                                <div class="event-meta">
                                    <span><i class="bi bi-calendar3"></i><?= htmlspecialchars($event['date'], ENT_QUOTES, 'UTF-8') ?></span>
                                    <span><i class="bi bi-geo-alt"></i><?= htmlspecialchars($event['location'], ENT_QUOTES, 'UTF-8') ?></span>
                                </div>
                                <div class="quota-bar <?= $remaining <= 10 ? 'warn' : '' ?>"><span style="width: <?= htmlspecialchars((string) $usedPct, ENT_QUOTES, 'UTF-8') ?>%"></span></div>
                            </div>
                        </article>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <div class="col-xl-4">
        <div class="surface h-100">
            <div class="section-head">
                <div>
                    <h3 class="h5">Tiket Saya</h3>
                    <p>Status tiket terbaru.</p>
                </div>
            </div>
            <div class="d-flex flex-column gap-3">
                <?php if ($myTickets === []): ?>
                    <div class="empty-state py-4"><i class="bi bi-ticket-perforated"></i><p class="mb-0">Belum ada tiket yang diklaim.</p></div>
                <?php endif; ?>
                <?php foreach ($myTickets as $ticket): ?>
                    <div class="panel panel-flat">
                        <div class="d-flex justify-content-between gap-2 mb-2">
                            <span class="ticket-code mb-0"><?= htmlspecialchars($ticket['code'], ENT_QUOTES, 'UTF-8') ?></span>
                            <span class="status <?= htmlspecialchars($ticket['statusClass'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($ticket['status'], ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                        <div class="fw-semibold mb-1"><?= htmlspecialchars($ticket['event'], ENT_QUOTES, 'UTF-8') ?></div>
                        <div class="small text-muted-soft"><i class="bi bi-calendar3 me-1"></i><?= htmlspecialchars($ticket['date'], ENT_QUOTES, 'UTF-8') ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
            <a href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/mahasiswa/tickets" class="btn btn-outline-soft w-100 mt-4">Lihat Semua Tiket</a>
        </div>
    </div>
</div>
