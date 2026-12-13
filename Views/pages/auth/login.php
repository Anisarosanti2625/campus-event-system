<div class="row justify-content-center">
    <div class="col-md-8 col-lg-6 col-xl-5">
        <div class="auth-card">
            <div class="eyebrow">Selamat Datang</div>
            <h1 class="auth-title">Masuk ke akunmu</h1>
            <p class="auth-desc">Akses event, tiket digital, dan dashboard sesuai peran kamu.</p>

            <form id="loginForm" action="#" method="post" novalidate>
                <div id="authError" class="auth-alert d-none mb-3" role="alert" aria-live="polite"></div>
                <div class="mb-3">
                    <label class="form-label" for="identifier">NIM / Email</label>
                    <div class="input-icon">
                        <i class="bi bi-person-badge"></i>
                        <input class="form-control" type="text" id="identifier" name="identifier" placeholder="NIM (Mahasiswa) atau email (Panitia)" autocomplete="username">
                    </div>
                    <div class="form-hint">Mahasiswa masuk dengan NIM, Panitia masuk dengan email.</div>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="password">Password</label>
                    <div class="input-icon">
                        <i class="bi bi-lock"></i>
                        <input class="form-control" type="password" id="password" name="password" placeholder="Masukkan password" autocomplete="current-password">
                    </div>
                </div>
                <div class="d-flex justify-content-between align-items-center gap-2 mb-4 small">
                    <label class="d-flex align-items-center gap-2 text-muted-soft">
                        <input type="checkbox" class="form-check-input mt-0" checked> Ingat saya
                    </label>
                    <span class="text-muted-soft">Lupa password?</span>
                </div>
                <button type="submit" class="btn btn-primary w-100 mb-3" data-submit-label="Masuk">
                    <span class="btn-label">Masuk</span>
                </button>
            </form>

            <p class="text-center mt-4 mb-0 small text-muted-soft">Belum punya akun? <a href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/register" class="text-teal fw-semibold">Daftar Mahasiswa</a></p>
        </div>
    </div>
</div>
