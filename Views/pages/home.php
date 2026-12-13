<section class="hero">
    <div class="container-xl">
        <div class="row align-items-center g-4">
            <div class="col-lg-6">
                <div class="eyebrow">Platform Event Kampus</div>
                <h1 class="hero-title">Kelola event kampus dengan cara yang <span class="line-accent">lebih modern.</span></h1>
                <p class="hero-desc">Campus Event System membantu mahasiswa menemukan event, mengklaim tiket digital, dan memudahkan panitia mengelola peserta dengan check-in QR yang cepat.</p>
                <div class="hero-actions">
                    <a href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/mahasiswa/events" class="btn btn-primary"><i class="bi bi-compass"></i> Jelajahi Event</a>
                    <a href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/register" class="btn btn-outline-soft"><i class="bi bi-person-plus"></i> Daftar Mahasiswa</a>
                </div>
                <div class="hero-stats">
                    <?php foreach ($stats as $stat): ?>
                        <div class="mini-stat">
                            <div class="value"><?= htmlspecialchars($stat['value'], ENT_QUOTES, 'UTF-8') ?></div>
                            <div class="label"><?= htmlspecialchars($stat['label'], ENT_QUOTES, 'UTF-8') ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="hero-visual">
                    <div class="hero-panel">
                        <div class="hero-panel-top">
                            <div>
                                <div class="text-muted-soft small fw-semibold">Event Unggulan</div>
                                <div class="fw-bold fs-5">Campus Tech Festival 2026</div>
                            </div>
                            <span class="pill pill-teal"><i class="bi bi-broadcast"></i> Live Soon</span>
                        </div>
                        <img class="hero-event-img" src="https://images.unsplash.com/photo-1540575467063-178a50c2df87?auto=format&fit=crop&w=1200&q=80" alt="Suasana event kampus">
                        <div class="d-flex flex-wrap gap-3 text-muted-soft small">
                            <span><i class="bi bi-calendar3 text-teal me-1"></i> 12 Mei 2026</span>
                            <span><i class="bi bi-geo-alt text-teal me-1"></i> Auditorium Utama</span>
                            <span><i class="bi bi-ticket-perforated text-teal me-1"></i> 42 tiket tersisa</span>
                        </div>
                    </div>
                    <div class="hero-float ticket">
                        <div class="ic ic-teal"><i class="bi bi-qr-code"></i></div>
                        <strong>Tiket Digital</strong>
                        <span class="text-muted-soft">QR unik siap check-in</span>
                    </div>
                    <div class="hero-float checkin">
                        <div class="ic ic-orange"><i class="bi bi-shield-check"></i></div>
                        <strong>Check-in Aman</strong>
                        <span class="text-muted-soft">Verifikasi cepat oleh panitia</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="py-4 py-lg-5">
    <div class="container-xl">
        <div class="section-head">
            <div>
                <div class="eyebrow">Event Terbaru</div>
                <h2>Jangan lewatkan acara kampus</h2>
                <p>Pilih event yang kamu minati dan klaim tiket sebelum kuota habis.</p>
            </div>
            <a href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/mahasiswa/events" class="btn btn-outline-soft">Lihat Semua</a>
        </div>
        <div class="row g-4">
            <?php foreach ($events as $event): ?>
                <?php
                    $remaining = (int) $event['remaining'];
                    $quota = (int) $event['quota'];
                    $usedPct = $quota > 0 ? (($quota - $remaining) / $quota) * 100 : 0;
                    $quotaClass = $remaining === 0 ? 'danger' : ($remaining <= 10 ? 'warn' : '');
                ?>
                <div class="col-md-6 col-xl-4">
                    <article class="event-card">
                        <div class="event-media">
                            <img src="<?= htmlspecialchars($event['image'], ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($event['name'], ENT_QUOTES, 'UTF-8') ?>">
                            <div class="event-badges">
                                <span class="pill pill-teal"><?= htmlspecialchars($event['category'], ENT_QUOTES, 'UTF-8') ?></span>
                                <span class="pill <?= $remaining === 0 ? 'pill-danger' : 'pill-dark' ?>"><?= $remaining === 0 ? 'Kuota Habis' : $remaining . ' tersisa' ?></span>
                            </div>
                        </div>
                        <div class="event-body">
                            <h3 class="event-title"><?= htmlspecialchars($event['name'], ENT_QUOTES, 'UTF-8') ?></h3>
                            <div class="event-meta">
                                <span><i class="bi bi-calendar3"></i><?= htmlspecialchars($event['date'], ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars($event['time'], ENT_QUOTES, 'UTF-8') ?></span>
                                <span><i class="bi bi-geo-alt"></i><?= htmlspecialchars($event['location'], ENT_QUOTES, 'UTF-8') ?></span>
                            </div>
                            <div class="event-footer">
                                <div class="flex-grow-1">
                                    <div class="quota"><strong><?= htmlspecialchars((string) $remaining, ENT_QUOTES, 'UTF-8') ?></strong> dari <?= htmlspecialchars((string) $quota, ENT_QUOTES, 'UTF-8') ?> tiket</div>
                                    <div class="quota-bar <?= $quotaClass ?>"><span style="width: <?= htmlspecialchars((string) $usedPct, ENT_QUOTES, 'UTF-8') ?>%"></span></div>
                                </div>
                                <a href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/mahasiswa/events/detail/<?= (int) $event['id'] ?>" class="btn btn-sm btn-outline-soft">Detail</a>
                            </div>
                        </div>
                    </article>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<section class="py-4 py-lg-5">
    <div class="container-xl">
        <div class="surface">
            <div class="row g-4 align-items-center">
                <div class="col-lg-5">
                    <div class="eyebrow">Cara Kerja</div>
                    <h2 class="fw-bold mb-3" style="letter-spacing:-.03em;">Dari daftar event sampai check-in, semua dalam satu alur.</h2>
                    <p class="mb-0">Dirancang untuk pengalaman mahasiswa yang simpel dan kontrol panitia yang jelas.</p>
                </div>
                <div class="col-lg-7">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <div class="panel h-100">
                                <div class="stat-icon ic-teal mb-3"><i class="bi bi-search"></i></div>
                                <h3 class="h6 fw-bold">Temukan Event</h3>
                                <p class="small mb-0">Jelajahi event kampus dan lihat detail serta kuota secara jelas.</p>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="panel h-100">
                                <div class="stat-icon ic-orange mb-3"><i class="bi bi-ticket-perforated"></i></div>
                                <h3 class="h6 fw-bold">Klaim Tiket</h3>
                                <p class="small mb-0">Mahasiswa mengklaim tiket digital dengan QR unik untuk setiap event.</p>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="panel h-100">
                                <div class="stat-icon ic-success"><i class="bi bi-qr-code-scan"></i></div>
                                <h3 class="h6 fw-bold">Scan Check-in</h3>
                                <p class="small mb-0">Panitia memverifikasi kehadiran peserta dengan pemindaian QR.</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>
