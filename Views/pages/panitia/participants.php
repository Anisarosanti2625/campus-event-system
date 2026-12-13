<?php
/** @var array<int,array<string,mixed>> $events */
/** @var array<string,mixed>|null $selectedEvent */
/** @var array<int,array<string,mixed>> $participants */
$events = is_array($events ?? null) ? $events : [];
$participants = is_array($participants ?? null) ? $participants : [];
$selectedEvent = is_array($selectedEvent ?? null) ? $selectedEvent : null;
$selectedEventId = (int) ($selectedEventId ?? 0);
$errorMessage = (string) ($errorMessage ?? '');
?>
<div class="page-header">
    <div class="eyebrow">Panitia</div>
    <h2>Data Peserta</h2>
    <p>Lihat peserta yang telah mengklaim tiket dan status check-in mereka.</p>
</div>

<div class="table-shell">
    <div class="p-4 border-bottom d-flex flex-column flex-md-row gap-3 justify-content-between" style="border-color:var(--line)!important;">
        <div class="input-icon" style="max-width:340px;width:100%;">
            <i class="bi bi-search"></i>
            <input type="text" id="participantSearch" class="form-control" placeholder="Cari nama, NIM, atau kode tiket..." aria-label="Cari peserta">
        </div>
        <form method="get" action="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/panitia/participants" style="max-width:360px;width:100%;">
            <select class="form-select" name="event_id" aria-label="Filter event" onchange="this.form.submit()">
                <option value="">Pilih Event</option>
                <?php foreach ($events as $ev): ?>
                    <?php $eid = (int) ($ev['id'] ?? 0); ?>
                    <option value="<?= $eid ?>" <?= $eid === $selectedEventId ? 'selected' : '' ?>>
                        <?= htmlspecialchars((string) ($ev['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>

    <?php if ($errorMessage !== ''): ?>
        <div class="p-4"><div class="alert alert-danger mb-0"><?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8') ?></div></div>
    <?php endif; ?>

    <?php if ($selectedEvent): ?>
        <div class="p-4 border-bottom" style="border-color:var(--line)!important;">
            <div class="d-flex flex-wrap gap-3 align-items-center justify-content-between">
                <div>
                    <div class="fw-semibold"><?= htmlspecialchars((string) $selectedEvent['name'], ENT_QUOTES, 'UTF-8') ?></div>
                    <div class="small text-muted-soft"><?= htmlspecialchars((string) $selectedEvent['date'], ENT_QUOTES, 'UTF-8') ?> &bull; <?= htmlspecialchars((string) $selectedEvent['location'], ENT_QUOTES, 'UTF-8') ?></div>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <span class="pill pill-teal">Tiket Terbit: <?= (int) ($selectedEvent['tickets_issued'] ?? 0) ?></span>
                    <span class="pill pill-orange">Sisa: <?= (int) ($selectedEvent['remaining'] ?? 0) ?></span>
                    <span class="pill">Check-in: <?= (int) ($selectedEvent['checked_in_count'] ?? 0) ?></span>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($selectedEventId <= 0): ?>
        <div class="empty-state py-5">
            <div class="empty-icon"><i class="bi bi-people"></i></div>
            <h4>Pilih event terlebih dahulu</h4>
            <p>Data peserta akan ditampilkan berdasarkan event yang Anda pilih.</p>
        </div>
    <?php elseif (empty($participants)): ?>
        <div class="empty-state py-5">
            <div class="empty-icon"><i class="bi bi-person-x"></i></div>
            <h4>Belum ada peserta</h4>
            <p>Belum ada mahasiswa yang mengklaim tiket untuk event ini.</p>
        </div>
    <?php else: ?>
    <div class="table-responsive">
        <table class="table align-middle table-stack" id="participantsTable">
            <thead><tr><th>Peserta</th><th>Event</th><th>Kode Tiket</th><th>Status</th></tr></thead>
            <tbody>
            <?php foreach ($participants as $p):
                $name = (string) ($p['participant_name'] ?? '');
                $nim = (string) ($p['participant_nim'] ?? '');
                $parts = preg_split('/\s+/', trim($name)) ?: [];
                $initials = strtoupper(substr((string) ($parts[0] ?? ''), 0, 1) . substr((string) ($parts[1] ?? ''), 0, 1));
                $checked = ($p['status'] ?? '') === 'checked_in';
                $searchText = strtolower($name . ' ' . $nim . ' ' . (string) ($p['ticket_code'] ?? ''));
            ?>
                <tr data-participant-row data-search="<?= htmlspecialchars($searchText, ENT_QUOTES, 'UTF-8') ?>">
                    <td data-label="Peserta">
                        <div class="d-flex align-items-center gap-3">
                            <div class="avatar avatar-sm"><?= htmlspecialchars($initials, ENT_QUOTES, 'UTF-8') ?></div>
                            <div>
                                <div class="fw-semibold"><?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?></div>
                                <div class="small text-muted-soft"><?= htmlspecialchars($nim, ENT_QUOTES, 'UTF-8') ?></div>
                            </div>
                        </div>
                    </td>
                    <td data-label="Event"><?= htmlspecialchars((string) ($p['event_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                    <td data-label="Kode Tiket"><code class="ticket-code"><?= htmlspecialchars((string) ($p['ticket_code'] ?? ''), ENT_QUOTES, 'UTF-8') ?></code></td>
                    <td data-label="Status"><span class="pill <?= $checked ? 'pill-teal' : 'pill-gray' ?>"><?= htmlspecialchars((string) ($p['status_label'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>
