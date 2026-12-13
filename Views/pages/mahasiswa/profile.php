<?php
$nameParts = preg_split('/\s+/', trim((string) $user['name'])) ?: [];
$profileInitials = strtoupper(substr((string) ($nameParts[0] ?? ''), 0, 1) . substr((string) ($nameParts[1] ?? ''), 0, 1));
?>
<div class="page-header">
    <div class="eyebrow">Mahasiswa</div>
    <h2>Profil Saya</h2>
    <p>Kelola informasi akun mahasiswa kamu.</p>
</div>

<div class="row g-4">
    <div class="col-lg-4">
        <div class="surface text-center h-100">
            <div class="mx-auto mb-3" style="width:72px;height:72px;border-radius:20px;background:linear-gradient(135deg,rgba(201,162,75,.22),rgba(15,118,110,.16));display:grid;place-items:center;font-size:1.5rem;font-weight:800;"><?= htmlspecialchars($profileInitials, ENT_QUOTES, 'UTF-8') ?></div>
            <h3 class="h4 fw-bold mb-1"><?= htmlspecialchars($user['name'], ENT_QUOTES, 'UTF-8') ?></h3>
            <p class="mb-3"><?= htmlspecialchars($user['email'], ENT_QUOTES, 'UTF-8') ?></p>
            <span class="pill pill-teal"><i class="bi bi-mortarboard"></i> <?= htmlspecialchars($user['role'], ENT_QUOTES, 'UTF-8') ?></span>
            <div class="soft-divider"></div>
            <div class="d-flex justify-content-between small py-1"><span class="text-muted-soft">NIM</span><span class="fw-semibold"><?= htmlspecialchars($user['nim'], ENT_QUOTES, 'UTF-8') ?></span></div>
            <div class="d-flex justify-content-between small py-1"><span class="text-muted-soft">Bergabung</span><span class="fw-semibold"><?= htmlspecialchars($user['joined'], ENT_QUOTES, 'UTF-8') ?></span></div>
        </div>
    </div>
    <div class="col-lg-8">
        <div class="surface h-100">
            <div class="section-head mb-4">
                <div>
                    <h3 class="h4">Informasi Akun</h3>
                    <p>Data profil kamu tersimpan pada akun yang sedang login.</p>
                </div>
            </div>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label" for="profile-name">Nama Lengkap</label>
                    <input class="form-control" id="profile-name" type="text" value="<?= htmlspecialchars($user['name'], ENT_QUOTES, 'UTF-8') ?>" readonly>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="profile-nim">NIM</label>
                    <input class="form-control" id="profile-nim" type="text" value="<?= htmlspecialchars($user['nim'], ENT_QUOTES, 'UTF-8') ?>" readonly>
                    <div class="form-hint">NIM bersifat unik dan digunakan sebagai identitas mahasiswa.</div>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="profile-email">Email</label>
                    <input class="form-control" id="profile-email" type="email" value="<?= htmlspecialchars($user['email'], ENT_QUOTES, 'UTF-8') ?>" readonly>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="profile-role">Role</label>
                    <input class="form-control" id="profile-role" type="text" value="<?= htmlspecialchars($user['role'], ENT_QUOTES, 'UTF-8') ?>" readonly>
                </div>
            </div>
            <div class="form-hint mt-3">Nama, NIM, dan email berasal langsung dari akun Mahasiswa yang sedang login.</div>
        </div>
    </div>
</div>
