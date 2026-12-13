<div class="page-header d-flex flex-column flex-md-row justify-content-between align-items-md-end gap-3">
    <div>
        <div class="eyebrow">Panitia</div>
        <h2>Kelola Event</h2>
        <p>Buat, perbarui, dan pantau event yang dipublikasikan ke mahasiswa.</p>
    </div>
    <a href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/panitia/events/form" class="btn btn-primary"><i class="bi bi-plus-lg"></i> Tambah Event</a>
</div>

<div class="table-shell">
    <div class="p-4 border-bottom d-flex flex-column flex-md-row gap-3 justify-content-between" style="border-color:var(--line)!important;">
        <form method="get" action="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/panitia/events" class="input-icon" style="max-width:340px;width:100%;">
            <i class="bi bi-search"></i>
            <input type="text" name="q" class="form-control" placeholder="Cari event..." aria-label="Cari event" value="<?= htmlspecialchars((string) ($search ?? ''), ENT_QUOTES, 'UTF-8') ?>">
        </form>
        <div class="filter-bar" data-filter-group>
            <button type="button" class="filter-chip active" data-event-filter="all">Semua</button>
            <button type="button" class="filter-chip" data-event-filter="active">Aktif</button>
            <button type="button" class="filter-chip" data-event-filter="full">Penuh</button>
        </div>
    </div>
    <?php if (empty($events)): ?>
        <div class="empty-state py-5">
            <div class="empty-icon"><i class="bi bi-calendar-plus"></i></div>
            <h4>Belum ada event</h4>
            <p>Event yang Anda buat akan muncul di sini.</p>
        </div>
    <?php else: ?>
    <div class="table-responsive">
        <table class="table align-middle table-stack" id="panitiaEventsTable">
            <thead><tr><th>Event</th><th>Tanggal</th><th>Kuota</th><th>Terbit</th><th>Sisa</th><th>Status</th><th class="text-end">Aksi</th></tr></thead>
            <tbody>
            <?php foreach ($events as $event):
                $id = (int) $event['id'];
                $quota = (int) $event['quota'];
                $issued = (int) $event['tickets_issued'];
                $remaining = (int) $event['remaining'];
                $eventStatus = (string) ($event['status'] ?? 'Aktif');
                $isFull = $remaining <= 0 && $quota > 0;
                $statusLabel = $isFull && $eventStatus !== 'Selesai' ? 'Penuh' : $eventStatus;
                $pill = $eventStatus === 'Selesai' ? 'pill-gray' : ($isFull ? 'pill-orange' : ($eventStatus === 'Mendatang' ? 'pill-teal' : 'pill-teal'));
                $filterStatus = $isFull ? 'full' : ($eventStatus === 'Aktif' ? 'active' : ($eventStatus === 'Mendatang' ? 'active' : 'other'));
            ?>
                <tr data-event-row data-status="<?= htmlspecialchars($filterStatus, ENT_QUOTES, 'UTF-8') ?>" data-name="<?= htmlspecialchars(strtolower((string) $event['name']), ENT_QUOTES, 'UTF-8') ?>">
                    <td data-label="Event">
                        <div class="fw-semibold"><?= htmlspecialchars((string) $event['name'], ENT_QUOTES, 'UTF-8') ?></div>
                        <div class="small text-muted-soft"><?= htmlspecialchars((string) $event['location'], ENT_QUOTES, 'UTF-8') ?></div>
                    </td>
                    <td data-label="Tanggal"><?= htmlspecialchars((string) $event['date'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td data-label="Kuota"><?= $quota ?></td>
                    <td data-label="Terbit"><?= $issued ?></td>
                    <td data-label="Sisa"><?= $remaining ?></td>
                    <td data-label="Status"><span class="pill <?= $pill ?>"><?= htmlspecialchars($statusLabel, ENT_QUOTES, 'UTF-8') ?></span></td>
                    <td class="text-end" data-label="Aksi">
                        <div class="table-actions justify-content-end">
                            <a class="btn-icon" href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/panitia/participants/<?= $id ?>" aria-label="Peserta" title="Peserta"><i class="bi bi-people"></i></a>
                            <a class="btn-icon" href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/panitia/events/form/<?= $id ?>" aria-label="Edit" title="Edit"><i class="bi bi-pencil"></i></a>
                            <button type="button" class="btn-icon danger" aria-label="Hapus" title="Hapus"
                                data-delete-event
                                data-event-id="<?= $id ?>"
                                data-event-name="<?= htmlspecialchars((string) $event['name'], ENT_QUOTES, 'UTF-8') ?>"
                                data-issued="<?= $issued ?>">
                                <i class="bi bi-trash3"></i>
                            </button>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div id="panitiaEventsEmptyFilter" class="empty-state py-4" style="display:none;">
        <div class="empty-icon"><i class="bi bi-filter"></i></div>
        <h4>Tidak ada hasil</h4>
        <p>Tidak ada event yang cocok dengan filter ini.</p>
    </div>
    <?php endif; ?>
</div>
