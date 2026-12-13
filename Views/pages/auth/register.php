<div class="row justify-content-center">
    <div class="col-md-10 col-lg-8 col-xl-6">
        <div class="auth-card auth-card-wide">
            <div class="eyebrow">Registrasi Mahasiswa</div>
            <h1 class="auth-title">Buat akun baru</h1>
            <p class="auth-desc">Verifikasi NIM, buat password, lalu masukkan kode OTP yang dikirim ke email kampusmu.</p>

            <ol class="auth-stepper" id="registerStepper" aria-label="Tahapan registrasi">
                <li class="auth-step is-active" data-step="1" aria-current="step">
                    <span class="auth-step-dot">1</span>
                    <span class="auth-step-label">NIM</span>
                </li>
                <li class="auth-step" data-step="2">
                    <span class="auth-step-dot">2</span>
                    <span class="auth-step-label">Identitas</span>
                </li>
                <li class="auth-step" data-step="3">
                    <span class="auth-step-dot">3</span>
                    <span class="auth-step-label">Password</span>
                </li>
                <li class="auth-step" data-step="4">
                    <span class="auth-step-dot">4</span>
                    <span class="auth-step-label">OTP</span>
                </li>
                <li class="auth-step" data-step="5">
                    <span class="auth-step-dot">5</span>
                    <span class="auth-step-label">Selesai</span>
                </li>
            </ol>

            <div id="authError" class="auth-alert d-none mb-3" role="alert" aria-live="polite"></div>
            <div id="authSuccess" class="auth-alert success d-none mb-3" role="status" aria-live="polite"></div>
            <div id="authInfo" class="auth-alert info d-none mb-3" role="status" aria-live="polite"></div>
            <div id="loginRedirect" class="auth-alert info d-none mb-3" role="status" aria-live="polite">
                NIM atau email sudah memiliki akun. <a href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/login" class="fw-semibold text-teal">Masuk ke akun Anda</a>.
            </div>

            <form id="registerForm" action="#" method="post" novalidate>
                <section class="auth-stage" data-stage="1">
                    <div class="mb-3">
                        <label class="form-label" for="nim">NIM</label>
                        <div class="input-icon">
                            <i class="bi bi-card-text"></i>
                            <input class="form-control" type="text" id="nim" name="nim" placeholder="Contoh: 20240001" autocomplete="username" inputmode="numeric" maxlength="20">
                        </div>
                        <div class="form-hint">Gunakan NIM yang terdaftar pada data mahasiswa kampus.</div>
                    </div>
                    <button type="button" id="lookupNimBtn" class="btn btn-primary w-100" data-submit-label="Lanjutkan">
                        <span class="btn-label">Lanjutkan</span>
                    </button>
                </section>

                <section class="auth-stage d-none" data-stage="2">
                    <div class="identity-card">
                        <div class="identity-head">
                            <span class="identity-badge"><i class="bi bi-person-check"></i></span>
                            <div>
                                <strong>Identitas mahasiswa ditemukan</strong>
                                <span>Data diambil dari data resmi mahasiswa kampus.</span>
                            </div>
                        </div>
                        <dl class="identity-list mb-0">
                            <div class="identity-row">
                                <dt>Nama</dt>
                                <dd id="identityName">-</dd>
                            </div>
                            <div class="identity-row">
                                <dt>NIM</dt>
                                <dd id="identityNim">-</dd>
                            </div>
                            <div class="identity-row">
                                <dt>Email</dt>
                                <dd id="identityEmail">-</dd>
                            </div>
                        </dl>
                    </div>
                    <div class="auth-stack">
                        <button type="button" id="identityContinueBtn" class="btn btn-primary w-100" data-submit-label="Buat Password">
                            <span class="btn-label">Buat Password</span>
                        </button>
                        <button type="button" id="changeNimBtn" class="btn btn-ghost w-100">Ubah NIM</button>
                    </div>
                </section>

                <section class="auth-stage d-none" data-stage="3">
                    <div class="mb-3">
                        <label class="form-label" for="reg-password">Password</label>
                        <div class="input-icon">
                            <i class="bi bi-lock"></i>
                            <input class="form-control" type="password" id="reg-password" name="password" placeholder="Buat password (minimal 8 karakter)" autocomplete="new-password" maxlength="72">
                        </div>
                    </div>
                    <div class="mb-4">
                        <label class="form-label" for="reg-password-confirmation">Konfirmasi Password</label>
                        <div class="input-icon">
                            <i class="bi bi-shield-lock"></i>
                            <input class="form-control" type="password" id="reg-password-confirmation" name="password_confirmation" placeholder="Ulangi password" autocomplete="new-password" maxlength="72">
                        </div>
                    </div>
                    <button type="submit" id="sendOtpBtn" class="btn btn-primary w-100" data-submit-label="Kirim Kode OTP">
                        <span class="btn-label">Kirim Kode OTP</span>
                    </button>
                </section>

                <section class="auth-stage d-none" data-stage="4">
                    <div class="mb-3">
                        <p class="mb-1 small text-muted-soft">Kode OTP telah dikirim ke email terdaftar:</p>
                        <p class="otp-email mb-0" id="otpEmailMasked">-</p>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="otp">Kode OTP</label>
                        <input class="form-control otp-input" type="text" id="otp" name="otp" placeholder="000000" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" aria-describedby="otpHint">
                        <div class="form-hint" id="otpHint">Masukkan 6 digit angka. Kode berlaku selama 10 menit.</div>
                    </div>
                    <div class="auth-stack mb-3">
                        <button type="button" id="verifyOtpBtn" class="btn btn-primary w-100" data-submit-label="Verifikasi &amp; Buat Akun">
                            <span class="btn-label">Verifikasi &amp; Buat Akun</span>
                        </button>
                        <button type="button" id="resendOtpBtn" class="btn btn-outline-soft w-100" disabled>
                            <i class="bi bi-arrow-clockwise"></i>
                            <span id="resendOtpLabel">Kirim ulang kode OTP</span>
                        </button>
                    </div>
                    <button type="button" id="restartRegistrationBtn" class="btn btn-ghost w-100">Mulai ulang registrasi</button>
                </section>

                <section class="auth-stage d-none" data-stage="5">
                    <div class="text-center">
                        <div class="auth-success-icon"><i class="bi bi-check2-circle"></i></div>
                        <h2 class="auth-title">Registrasi berhasil</h2>
                        <p class="auth-desc">Akun Mahasiswa Anda sudah dibuat. Silakan masuk menggunakan NIM dan password yang baru saja Anda buat.</p>
                    </div>
                    <dl class="identity-list identity-list-compact mb-4">
                        <div class="identity-row">
                            <dt>NIM</dt>
                            <dd id="successNim">-</dd>
                        </div>
                        <div class="identity-row">
                            <dt>Email</dt>
                            <dd id="successEmail">-</dd>
                        </div>
                    </dl>
                    <a href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/login" class="btn btn-primary w-100">
                        <i class="bi bi-box-arrow-in-right"></i> Masuk ke Halaman Login
                    </a>
                </section>
            </form>

            <p class="text-center mt-4 mb-0 small text-muted-soft">Sudah punya akun? <a href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/login" class="text-teal fw-semibold">Masuk</a></p>
        </div>
    </div>
</div>
