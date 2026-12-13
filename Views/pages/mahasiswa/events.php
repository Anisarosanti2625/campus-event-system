<div class="page-header">
    <div class="eyebrow">Mahasiswa</div>
    <h2>Jelajah Event Kampus</h2>
    <p>Temukan event menarik, cek kuota tiket, dan klaim tempatmu sebelum penuh.</p>
</div>

<div class="surface mb-4">
    <form method="get" action="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/mahasiswa/events" class="row g-3 align-items-center">
        <div class="col-lg-8">
            <div class="input-icon">
                <i class="bi bi-search"></i>
                <input type="search" name="q" value="<?= htmlspecialchars($search ?? '', ENT_QUOTES, 'UTF-8') ?>" class="form-control" placeholder="Cari nama event, deskripsi, atau lokasi..." aria-label="Cari event">
            </div>
        </div>
        <div class="col-lg-4 d-flex gap-2 justify-content-lg-end">
            <button type="submit" class="btn btn-primary"><i class="bi bi-search"></i> Cari</button>
            <?php if (($search ?? '') !== ''): ?>
                <a href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/mahasiswa/events" class="btn btn-outline-soft">Reset</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<?php if (($search ?? '') !== ''): ?>
    <p class="text-muted-soft">Hasil pencarian untuk <strong class="text-white">"<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>"</strong>: <?= count($events) ?> event.</p>
<?php endif; ?>

<div class="row g-4">
    <?php if ($events === []): ?>
        <div class="col-12">
            <div class="surface">
                <div class="empty-state"><i class="bi bi-calendar-x"></i><h3 class="h5 fw-bold mt-3">Belum ada event</h3><p class="mb-0">Event yang sesuai dengan pencarianmu belum tersedia.</p></div>
            </div>
        </div>
    <?php endif; ?>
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
                    <div class="event-badges">
                        <span class="pill pill-teal"><?= htmlspecialchars($event['status'], ENT_QUOTES, 'UTF-8') ?></span>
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
                            <div class="quota"><strong><?= htmlspecialchars((string) $remaining, ENT_QUOTES, 'UTF-8') ?></strong> / <?= htmlspecialchars((string) $quota, ENT_QUOTES, 'UTF-8') ?> tiket</div>
                            <div class="quota-bar <?= $quotaClass ?>"><span style="width: <?= htmlspecialchars((string) $usedPct, ENT_QUOTES, 'UTF-8') ?>%"></span></div>
                        </div>
                        <a href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/mahasiswa/events/detail/<?= (int) $event['id'] ?>" class="btn btn-sm <?= $remaining === 0 ? 'btn-ghost' : 'btn-primary' ?>"><?= $remaining === 0 ? 'Habis' : 'Detail' ?></a>
                    </div>
                </div>
            </article>
        </div>
    <?php endforeach; ?>
</div>
