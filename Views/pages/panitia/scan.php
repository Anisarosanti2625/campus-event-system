<?php
$events = is_array($events ?? null) ? $events : [];
$selectedEventId = (int) ($selectedEventId ?? 0);
?>
<div class="page-header">
    <div class="eyebrow">Panitia</div>
    <h2>Scan QR Check-in</h2>
    <p>Verifikasi tiket peserta dengan cepat menggunakan pemindaian QR Code.</p>
</div>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="surface h-100">
            <div class="section-head">
                <div>
                    <h3 class="h5">Area Pemindaian</h3>
                    <p>Arahkan kamera ke QR Code tiket peserta, atau gunakan input manual.</p>
                </div>
                <span class="pill pill-teal" id="scanCameraStatus"><i class="bi bi-camera-video"></i> Kamera belum aktif</span>
            </div>

            <div class="mb-3">
                <label class="form-label" for="scanEventId">Event yang diverifikasi</label>
                <select class="form-select" id="scanEventId">
                    <option value="">Pilih event</option>
                    <?php foreach ($events as $ev): ?>
                        <?php $eid = (int) ($ev['id'] ?? 0); ?>
                        <option value="<?= $eid ?>" <?= $eid === $selectedEventId ? 'selected' : '' ?>>
                            <?= htmlspecialchars((string) ($ev['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div class="form-text">Tiket hanya valid untuk event yang dipilih.</div>
            </div>

            <div class="scan-frame mb-4" id="scanFrame">
                <video id="scanVideo" autoplay playsinline muted style="display:none;width:100%;height:100%;object-fit:cover;border-radius:inherit;"></video>
                <div class="scan-line" id="scanLine" style="display:none;"></div>
                <div class="scan-center" id="scanPlaceholder">
                    <i class="bi bi-qr-code-scan"></i>
                    <div class="fw-semibold text-white">Menunggu QR Code</div>
                    <div class="small">Klik "Mulai Kamera" untuk pemindaian nyata, atau masukkan kode tiket secara manual.</div>
                </div>
            </div>

            <div class="d-flex flex-wrap gap-2 justify-content-center mb-3">
                <button class="btn btn-primary" type="button" id="startScanBtn"><i class="bi bi-camera"></i> Mulai Kamera</button>
                <button class="btn btn-ghost" type="button" id="stopScanBtn"><i class="bi bi-stop-circle"></i> Hentikan</button>
            </div>

            <div class="border-top pt-3" style="border-color:var(--line)!important;">
                <label class="form-label" for="manualTicketCode">Kode tiket (manual / hasil scan)</label>
                <div class="d-flex gap-2 flex-column flex-md-row">
                    <input type="text" class="form-control" id="manualTicketCode" placeholder="Contoh: CES-2026-ABC123DEF456" autocomplete="off">
                    <button class="btn btn-outline-soft" type="button" id="verifyTicketBtn"><i class="bi bi-shield-check"></i> Verifikasi</button>
                    <button class="btn btn-primary" type="button" id="checkInBtn"><i class="bi bi-check2-square"></i> Check-in</button>
                </div>
                <div class="form-text">Pemindaian kamera menggunakan BarcodeDetector browser (jika tersedia). Jika tidak tersedia, gunakan input manual.</div>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="surface h-100">
            <div class="section-head">
                <div>
                    <h3 class="h5">Hasil Verifikasi</h3>
                    <p>Status tiket akan muncul di sini.</p>
                </div>
            </div>
            <div id="scanResult" class="result-card result-idle mb-3">
                <div class="result-icon"><i class="bi bi-hourglass-split"></i></div>
                <div class="result-label" id="scanResultLabel">Menunggu Pemindaian</div>
                <p class="result-text" id="scanResultText">Belum ada tiket yang diverifikasi. Pilih event lalu scan QR atau masukkan kode tiket.</p>
            </div>
            <div class="detail-list" id="scanResultDetail">
                <div class="detail-row"><span>Nama</span><strong id="scanResName">-</strong></div>
                <div class="detail-row"><span>NIM</span><strong id="scanResNim">-</strong></div>
                <div class="detail-row"><span>Event</span><strong id="scanResEvent">-</strong></div>
                <div class="detail-row"><span>Kode Tiket</span><strong id="scanResCode" class="text-teal">-</strong></div>
                <div class="detail-row"><span>Status</span><strong id="scanResStatus">-</strong></div>
                <div class="detail-row"><span>Waktu Check-in</span><strong id="scanResCheckedInAt">-</strong></div>
            </div>
        </div>
    </div>
</div>
