<?php
/** @var array<string,mixed>|null $event */
/** @var bool $isEdit */
$isEdit = $isEdit ?? false;
$event = is_array($event ?? null) ? $event : null;
$formAction = $isEdit ? 'Edit' : 'Tambah';
$eventId = $event ? (int) $event['id'] : 0;
$startsDate = $event && !empty($event['starts_at']) ? date('Y-m-d', strtotime((string) $event['starts_at'])) : '';
$startsTime = $event && !empty($event['starts_at']) ? date('H:i', strtotime((string) $event['starts_at'])) : '';
?>
<div class="page-header">
    <a href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/panitia/events" class="btn btn-ghost btn-sm mb-3"><i class="bi bi-arrow-left"></i> Kembali</a>
    <div class="eyebrow">Panitia</div>
    <h2><?= $isEdit ? 'Edit Event' : 'Form Event' ?></h2>
    <p><?= $isEdit ? 'Perbarui informasi event. Kuota tidak boleh lebih kecil dari tiket yang sudah diterbitkan.' : 'Lengkapi informasi event sebelum dipublikasikan ke mahasiswa.' ?></p>
</div>

<div class="row g-4">
    <div class="col-lg-8">
        <div class="surface">
            <form id="panitiaEventForm"
                  data-mode="<?= $isEdit ? 'edit' : 'create' ?>"
                  data-event-id="<?= $eventId ?>"
                  novalidate>
                <div id="eventFormAlert" class="alert alert-danger" style="display:none;"></div>
                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label" for="event-name">Nama Event</label>
                        <input class="form-control" id="event-name" name="name" type="text" placeholder="Contoh: Campus Tech Festival 2026" required maxlength="150" value="<?= htmlspecialchars((string) ($event['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="event-category">Kategori</label>
                        <select class="form-select" id="event-category">
                            <option selected>Seminar</option><option>Workshop</option><option>Kompetisi</option><option>Musik</option>
                        </select>
                        <div class="form-text">Label tampilan (tidak mengubah skema data).</div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="event-date">Tanggal</label>
                        <input class="form-control" id="event-date" type="date" required value="<?= htmlspecialchars($startsDate, ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="event-time">Waktu</label>
                        <input class="form-control" id="event-time" type="time" required value="<?= htmlspecialchars($startsTime, ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="event-quota">Kuota Tiket</label>
                        <input class="form-control" id="event-quota" name="quota" type="number" min="<?= $isEdit ? (int) ($event['tickets_issued'] ?? 0) : 1 ?>" max="100000" placeholder="100" required value="<?= htmlspecialchars((string) ($event['quota'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                        <?php if ($isEdit): ?>
                            <div class="form-text">Tiket sudah diterbitkan: <strong><?= (int) ($event['tickets_issued'] ?? 0) ?></strong>. Kuota tidak boleh lebih kecil dari angka ini.</div>
                        <?php endif; ?>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="event-location">Lokasi</label>
                        <input class="form-control" id="event-location" name="location" type="text" placeholder="Nama gedung / ruangan" required maxlength="255" value="<?= htmlspecialchars((string) ($event['location'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="event-status">Status</label>
                        <select class="form-select" id="event-status">
                            <?php $eventStatus = (string) ($event['status'] ?? 'Aktif'); ?>
                            <option <?= $eventStatus === 'Aktif' ? 'selected' : '' ?>>Aktif</option>
                            <option <?= $eventStatus === 'Mendatang' ? 'selected' : '' ?>>Mendatang</option>
                            <option <?= $eventStatus === 'Selesai' ? 'selected' : '' ?>>Selesai</option>
                        </select>
                        <div class="form-text">Status ditampilkan berdasarkan waktu event.</div>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="event-desc">Deskripsi</label>
                        <textarea class="form-control" id="event-desc" name="description" rows="5" placeholder="Jelaskan detail event, manfaat, dan informasi penting untuk peserta." required><?= htmlspecialchars((string) ($event['description'] ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea>
                    </div>
                </div>
                <div class="d-flex flex-wrap gap-2 mt-4">
                    <button type="submit" class="btn btn-primary" id="eventFormSubmit"><i class="bi bi-check2-circle"></i> <?= $isEdit ? 'Simpan Perubahan' : 'Simpan Event' ?></button>
                    <a href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/panitia/events" class="btn btn-ghost">Batal</a>
                </div>
            </form>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="surface soft h-100">
            <div class="eyebrow">Panduan</div>
            <h3 class="h5 mb-3"><?= $isEdit ? 'Ringkasan Event' : 'Tips Pengisian' ?></h3>
            <?php if ($isEdit && $event): ?>
                <ul class="guide-list">
                    <li><i class="bi bi-ticket-perforated"></i><span>Tiket diterbitkan: <strong><?= (int) $event['tickets_issued'] ?></strong></span></li>
                    <li><i class="bi bi-box-seam"></i><span>Sisa kuota: <strong><?= (int) $event['remaining'] ?></strong></span></li>
                    <li><i class="bi bi-people"></i><span>Sudah check-in: <strong><?= (int) ($event['checked_in_count'] ?? 0) ?></strong></span></li>
                    <li><i class="bi bi-shield-check"></i><span>Kuota hanya bisa ditambah atau tetap; tidak boleh di bawah tiket terbit.</span></li>
                </ul>
            <?php else: ?>
                <ul class="guide-list">
                    <li><i class="bi bi-check2-circle"></i><span>Gunakan nama event yang jelas dan mudah dikenali.</span></li>
                    <li><i class="bi bi-check2-circle"></i><span>Pastikan kuota sesuai kapasitas venue.</span></li>
                    <li><i class="bi bi-check2-circle"></i><span>Tulis deskripsi singkat namun informatif.</span></li>
                    <li><i class="bi bi-check2-circle"></i><span>Periksa kembali tanggal, waktu, dan lokasi.</span></li>
                </ul>
            <?php endif; ?>
        </div>
    </div>
</div>
