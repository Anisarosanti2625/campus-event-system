// Campus Event System - lightweight UI interactions and auth integration.
document.addEventListener('DOMContentLoaded', () => {
  const metaContent = (name) => document.querySelector(`meta[name="${name}"]`)?.content || '';
  const appBase = metaContent('app-base-url').replace(/\/+$/, '');
  const csrfToken = metaContent('csrf-token');

  const sidebar = document.getElementById('appSidebar');
  const backdrop = document.querySelector('.sidebar-backdrop');
  const openBtn = document.querySelector('[data-sidebar-open]');
  const closeBtns = document.querySelectorAll('[data-sidebar-close]');

  const syncSidebarState = () => {
    const isOpen = Boolean(sidebar?.classList.contains('open'));
    document.body.classList.toggle('sidebar-open', isOpen);
    openBtn?.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
  };

  const closeSidebar = () => {
    sidebar?.classList.remove('open');
    backdrop?.classList.remove('open');
    syncSidebarState();
  };

  const openSidebar = () => {
    sidebar?.classList.add('open');
    backdrop?.classList.add('open');
    syncSidebarState();
  };

  openBtn?.addEventListener('click', openSidebar);
  closeBtns.forEach((btn) => btn.addEventListener('click', closeSidebar));
  document.querySelectorAll('.sidebar-link').forEach((link) => link.addEventListener('click', closeSidebar));
  backdrop?.addEventListener('click', closeSidebar);
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') closeSidebar();
  });

  const desktopSidebarQuery = window.matchMedia('(min-width: 1200px)');
  const handleSidebarBreakpoint = (event) => {
    if (event.matches) closeSidebar();
  };
  if (typeof desktopSidebarQuery.addEventListener === 'function') {
    desktopSidebarQuery.addEventListener('change', handleSidebarBreakpoint);
  } else if (typeof desktopSidebarQuery.addListener === 'function') {
    desktopSidebarQuery.addListener(handleSidebarBreakpoint);
  }
  handleSidebarBreakpoint(desktopSidebarQuery);

  document.querySelectorAll('[data-filter-group]').forEach((group) => {
    group.querySelectorAll('.filter-chip').forEach((chip) => {
      chip.addEventListener('click', () => {
        group.querySelectorAll('.filter-chip').forEach((c) => c.classList.remove('active'));
        chip.classList.add('active');
      });
    });
  });


  // ---------------------------------------------------------------------------
  // REST API helpers (used by authentication and Mahasiswa features).
  // ---------------------------------------------------------------------------
  const apiRequest = async (method, path, payload = null) => {
    const options = {
      method,
      credentials: 'same-origin',
      headers: {
        Accept: 'application/json',
        'X-CSRF-Token': csrfToken,
      },
    };

    if (payload !== null) {
      options.headers['Content-Type'] = 'application/json';
      options.body = JSON.stringify(payload);
    }

    const response = await fetch(`${appBase}${path}`, options);

    let data = null;
    try {
      data = await response.json();
    } catch (error) {
      data = null;
    }

    return { response, data };
  };

  const apiPost = (path, payload) => apiRequest('POST', path, payload);

  const errorMessage = (data, fallback) => {
    if (!data) return fallback;
    const parts = [];
    if (data.message) parts.push(data.message);
    if (data.errors && typeof data.errors === 'object') {
      Object.values(data.errors).forEach((message) => {
        if (typeof message === 'string' && !parts.includes(message)) parts.push(message);
      });
    }
    return parts.length > 0 ? parts.join(' ') : fallback;
  };

  const setBusy = (button, busy) => {
    if (!button) return;
    const label = button.querySelector('.btn-label');
    const defaultLabel = button.dataset.submitLabel || '';

    if (busy) {
      button.dataset.originalLabel = label ? label.textContent : '';
      button.disabled = true;
      if (label) label.textContent = 'Memproses...';
    } else {
      button.disabled = false;
      if (label && button.dataset.originalLabel) {
        label.textContent = button.dataset.originalLabel || defaultLabel;
      }
    }
  };

  const showFeedback = (element, message, success = false) => {
    if (!element) return;
    element.textContent = message;
    element.classList.toggle('success', success);
    element.classList.remove('d-none');
  };

  const loginForm = document.getElementById('loginForm');
  if (loginForm) {
    const errorBox = document.getElementById('authError');
    const submitBtn = loginForm.querySelector('button[type="submit"]');

    loginForm.addEventListener('submit', async (event) => {
      event.preventDefault();
      if (errorBox) errorBox.classList.add('d-none');

      const identifier = loginForm.querySelector('[name="identifier"]')?.value.trim() || '';
      const password = loginForm.querySelector('[name="password"]')?.value || '';

      if (identifier === '' || password === '') {
        showFeedback(errorBox, 'NIM/email dan password wajib diisi.');
        return;
      }

      setBusy(submitBtn, true);

      try {
        const { response, data } = await apiPost('/api/auth/login', { identifier, password });

        if (response.ok && data?.success) {
          const role = data.data?.user?.role;
          const target = role === 'panitia' ? '/panitia/dashboard' : '/mahasiswa/dashboard';
          window.location.assign(`${appBase}${target}`);
          return;
        }

        showFeedback(errorBox, errorMessage(data, 'Login gagal. Silakan coba lagi.'));
      } catch (error) {
        showFeedback(errorBox, 'Tidak dapat terhubung ke server. Periksa koneksi Anda.');
      } finally {
        setBusy(submitBtn, false);
      }
    });
  }

  const registerForm = document.getElementById('registerForm');
  if (registerForm) {
    const errorBox = document.getElementById('authError');
    const successBox = document.getElementById('authSuccess');
    const infoBox = document.getElementById('authInfo');
    const loginRedirect = document.getElementById('loginRedirect');
    const stepper = document.getElementById('registerStepper');
    const stages = Array.from(registerForm.querySelectorAll('.auth-stage'));
    const stepItems = stepper ? Array.from(stepper.querySelectorAll('.auth-step')) : [];
    const lookupBtn = document.getElementById('lookupNimBtn');
    const identityContinueBtn = document.getElementById('identityContinueBtn');
    const changeNimBtn = document.getElementById('changeNimBtn');
    const sendOtpBtn = document.getElementById('sendOtpBtn');
    const verifyBtn = document.getElementById('verifyOtpBtn');
    const resendBtn = document.getElementById('resendOtpBtn');
    const resendLabel = document.getElementById('resendOtpLabel');
    const restartBtn = document.getElementById('restartRegistrationBtn');
    const nimInput = document.getElementById('nim');
    const passwordInput = document.getElementById('reg-password');
    const passwordConfirmInput = document.getElementById('reg-password-confirmation');
    const otpInput = document.getElementById('otp');
    const identityName = document.getElementById('identityName');
    const identityNim = document.getElementById('identityNim');
    const identityEmail = document.getElementById('identityEmail');
    const otpEmailMasked = document.getElementById('otpEmailMasked');
    const successNim = document.getElementById('successNim');
    const successEmail = document.getElementById('successEmail');

    const state = {
      stage: 1,
      nim: '',
      student: null,
      emailMasked: '',
      resendRemaining: 0,
      resendTimer: null,
      resendBusy: false,
      otpLocked: false,
    };

    const hideAlerts = () => {
      [errorBox, successBox, infoBox].forEach((element) => element?.classList.add('d-none'));
    };

    const showError = (message) => {
      if (!errorBox) return;
      errorBox.textContent = message;
      errorBox.classList.remove('d-none');
    };

    const showInfo = (message) => {
      if (!infoBox) return;
      infoBox.textContent = message;
      infoBox.classList.remove('d-none');
    };

    const showLoginRedirect = (visible) => {
      loginRedirect?.classList.toggle('d-none', !visible);
    };

    const clearIdentity = () => {
      if (identityName) identityName.textContent = '-';
      if (identityNim) identityNim.textContent = '-';
      if (identityEmail) identityEmail.textContent = '-';
      if (otpEmailMasked) otpEmailMasked.textContent = '-';
      if (successNim) successNim.textContent = '-';
      if (successEmail) successEmail.textContent = '-';
    };

    const setStage = (stage, focus = true) => {
      state.stage = stage;

      stages.forEach((section) => {
        section.classList.toggle('d-none', Number(section.dataset.stage) !== stage);
      });

      stepItems.forEach((item) => {
        const index = Number(item.dataset.step);
        item.classList.toggle('is-active', index === stage);
        item.classList.toggle('is-complete', index < stage);

        if (index === stage) {
          item.setAttribute('aria-current', 'step');
        } else {
          item.removeAttribute('aria-current');
        }
      });

      if (!focus) return;

      const focusTarget = stage === 1
        ? nimInput
        : (stage === 3 ? passwordInput : (stage === 4 ? otpInput : null));

      if (focusTarget) {
        window.setTimeout(() => focusTarget.focus(), 60);
      }
    };

    const stopResendTimer = () => {
      if (state.resendTimer !== null) {
        window.clearInterval(state.resendTimer);
        state.resendTimer = null;
      }
    };

    const updateResendButton = () => {
      if (!resendBtn) return;

      if (state.resendBusy) {
        resendBtn.disabled = true;
        if (resendLabel) resendLabel.textContent = 'Mengirim...';
        return;
      }

      if (state.resendRemaining > 0) {
        resendBtn.disabled = true;
        if (resendLabel) resendLabel.textContent = `Kirim ulang dalam ${state.resendRemaining} dtk`;
        return;
      }

      resendBtn.disabled = false;
      if (resendLabel) resendLabel.textContent = 'Kirim ulang kode OTP';
    };

    const startResendCountdown = (seconds) => {
      stopResendTimer();
      state.resendRemaining = Math.max(0, Math.ceil(Number(seconds) || 0));
      updateResendButton();

      if (state.resendRemaining <= 0) return;

      state.resendTimer = window.setInterval(() => {
        state.resendRemaining = Math.max(0, state.resendRemaining - 1);
        updateResendButton();

        if (state.resendRemaining <= 0) stopResendTimer();
      }, 1000);
    };

    const resetRegistration = (focus = true) => {
      stopResendTimer();
      state.stage = 1;
      state.nim = '';
      state.student = null;
      state.emailMasked = '';
      state.resendRemaining = 0;
      state.resendBusy = false;
      state.otpLocked = false;

      registerForm.reset();

      if (otpInput) otpInput.value = '';
      if (verifyBtn) verifyBtn.disabled = false;
      if (resendBtn) resendBtn.disabled = true;
      if (resendLabel) resendLabel.textContent = 'Kirim ulang kode OTP';
      if (sendOtpBtn) setBusy(sendOtpBtn, false);

      clearIdentity();
      hideAlerts();
      showLoginRedirect(false);
      setStage(1, focus);
    };

    const performLookup = async () => {
      hideAlerts();
      showLoginRedirect(false);

      const nim = nimInput?.value.trim() || '';

      if (nim === '') {
        showError('NIM wajib diisi.');
        nimInput?.focus();
        return;
      }

      setBusy(lookupBtn, true);

      try {
        const { response, data } = await apiPost('/api/auth/registration/lookup', { nim });

        if (response.ok && data?.success) {
          const student = data.data?.student || {};
          state.nim = student.nim || nim;
          state.student = student;
          state.emailMasked = student.email_masked || '';

          if (identityName) identityName.textContent = student.name || '-';
          if (identityNim) identityNim.textContent = state.nim;
          if (identityEmail) identityEmail.textContent = state.emailMasked || '***';

          setStage(2);
          showFeedback(successBox, data.message || 'NIM ditemukan. Lanjutkan membuat password.', true);
          return;
        }

        showError(errorMessage(data, 'NIM tidak ditemukan. Periksa kembali NIM Anda.'));

        if (data?.code === 'ACCOUNT_EXISTS') {
          showLoginRedirect(true);
        }
      } catch (error) {
        showError('Tidak dapat terhubung ke server. Periksa koneksi Anda.');
      } finally {
        setBusy(lookupBtn, false);
      }
    };

    const goToPassword = () => {
      hideAlerts();
      showLoginRedirect(false);
      setStage(3);
    };

    const requestOtp = async () => {
      hideAlerts();
      showLoginRedirect(false);

      const password = passwordInput?.value || '';
      const passwordConfirmation = passwordConfirmInput?.value || '';

      if (state.nim === '') {
        showError('Sesi NIM tidak ditemukan. Silakan mulai ulang registrasi.');
        setStage(1);
        return;
      }

      if (password === '' || passwordConfirmation === '') {
        showError('Password dan konfirmasi password wajib diisi.');
        return;
      }

      if (password.length < 8) {
        showError('Password minimal 8 karakter.');
        passwordInput?.focus();
        return;
      }

      if (password !== passwordConfirmation) {
        showError('Konfirmasi password tidak cocok.');
        passwordConfirmInput?.focus();
        return;
      }

      setBusy(sendOtpBtn, true);

      try {
        const { response, data } = await apiPost('/api/auth/registration/request-otp', {
          nim: state.nim,
          password,
          password_confirmation: passwordConfirmation,
        });

        if (response.ok && data?.success) {
          const result = data.data || {};
          state.emailMasked = result.email_masked || state.student?.email_masked || '***';

          if (otpEmailMasked) otpEmailMasked.textContent = state.emailMasked;
          if (otpInput) otpInput.value = '';
          if (verifyBtn) verifyBtn.disabled = false;

          setStage(4);
          startResendCountdown(Number(result.resend_after) || 60);
          showFeedback(
            successBox,
            data.message || `Kode OTP telah dikirim ke ${state.emailMasked}.`,
            true
          );
          return;
        }

        if (data?.code === 'OTP_COOLDOWN') {
          state.emailMasked = state.emailMasked || state.student?.email_masked || '***';

          if (otpEmailMasked) otpEmailMasked.textContent = state.emailMasked;
          if (verifyBtn) verifyBtn.disabled = false;

          setStage(4);
          startResendCountdown(Number(data.data?.retry_after) || 60);
          showInfo('Kode OTP sudah dikirim sebelumnya. Gunakan kode terbaru yang Anda terima.');
          return;
        }

        if (data?.code === 'ACCOUNT_EXISTS') {
          showLoginRedirect(true);
        }

        showError(errorMessage(data, 'Kode OTP gagal dikirim. Silakan coba lagi.'));
      } catch (error) {
        showError('Tidak dapat terhubung ke server. Periksa koneksi Anda.');
      } finally {
        setBusy(sendOtpBtn, false);
      }
    };

    const verifyOtp = async () => {
      hideAlerts();
      showLoginRedirect(false);

      const otp = otpInput?.value.trim() || '';

      if (!/^\d{6}$/.test(otp)) {
        showError('Kode OTP harus 6 digit angka.');
        otpInput?.focus();
        return;
      }

      setBusy(verifyBtn, true);

      try {
        const { response, data } = await apiPost('/api/auth/registration/verify', {
          nim: state.nim,
          otp,
        });

        if (response.ok && data?.success) {
          const user = data.data?.user || {};

          if (successNim) successNim.textContent = user.nim || state.nim;
          if (successEmail) successEmail.textContent = state.emailMasked || '***';

          stopResendTimer();
          hideAlerts();
          setStage(5);
          return;
        }

        const code = data?.code || '';

        if (code === 'OTP_INVALID') {
          const remaining = Number(data?.data?.remaining_attempts ?? 0);
          showError(
            remaining > 0
              ? `Kode OTP salah. Sisa percobaan: ${remaining}.`
              : 'Kode OTP salah.'
          );
          if (otpInput) otpInput.value = '';
          otpInput?.focus();
          return;
        }

        if (code === 'OTP_EXPIRED') {
          showError('Kode OTP sudah kedaluwarsa. Silakan kirim ulang kode OTP.');
          return;
        }

        if (code === 'OTP_ATTEMPTS_EXCEEDED') {
          state.otpLocked = true;
          showError('Batas percobaan verifikasi tercapai. Silakan kirim ulang kode OTP.');
          return;
        }

        if (code === 'ACCOUNT_EXISTS') {
          showLoginRedirect(true);
          showError(errorMessage(data, 'NIM atau email sudah terdaftar. Silakan login.'));
          return;
        }

        if (code === 'REGISTRATION_SESSION_INVALID' || code === 'OTP_NOT_FOUND') {
          showError(errorMessage(data, 'Sesi verifikasi tidak valid. Silakan mulai ulang registrasi.'));
          return;
        }

        showError(errorMessage(data, 'Verifikasi OTP gagal. Silakan coba lagi.'));
      } catch (error) {
        showError('Tidak dapat terhubung ke server. Periksa koneksi Anda.');
      } finally {
        setBusy(verifyBtn, false);

        if (state.otpLocked && verifyBtn) {
          verifyBtn.disabled = true;
        }
      }
    };

    const resendOtp = async () => {
      if (state.resendBusy || state.resendRemaining > 0) return;

      hideAlerts();
      showLoginRedirect(false);
      state.resendBusy = true;
      updateResendButton();

      try {
        const { response, data } = await apiPost('/api/auth/registration/resend-otp', {
          nim: state.nim,
        });

        if (response.ok && data?.success) {
          const result = data.data || {};
          state.emailMasked = result.email_masked || state.emailMasked || '***';
          state.otpLocked = false;

          if (otpEmailMasked) otpEmailMasked.textContent = state.emailMasked;
          if (otpInput) otpInput.value = '';
          if (verifyBtn) verifyBtn.disabled = false;

          startResendCountdown(Number(result.resend_after) || 60);
          showFeedback(
            successBox,
            data.message || `Kode OTP baru telah dikirim ke ${state.emailMasked}.`,
            true
          );
          otpInput?.focus();
          return;
        }

        if (data?.code === 'OTP_COOLDOWN') {
          startResendCountdown(Number(data.data?.retry_after) || 60);
          showInfo('Kode OTP baru saja dikirim. Tunggu sebentar sebelum meminta ulang.');
          return;
        }

        if (data?.code === 'OTP_HOURLY_LIMIT' || data?.code === 'RATE_LIMITED') {
          startResendCountdown(Number(data.data?.retry_after) || 60);
          showError(errorMessage(data, 'Batas pengiriman OTP tercapai. Silakan coba lagi nanti.'));
          return;
        }

        if (data?.code === 'ACCOUNT_EXISTS') {
          showLoginRedirect(true);
          showError(errorMessage(data, 'NIM atau email sudah terdaftar. Silakan login.'));
          return;
        }

        if (data?.code === 'REGISTRATION_SESSION_INVALID' || data?.code === 'OTP_NOT_FOUND') {
          showError(errorMessage(data, 'Sesi verifikasi tidak valid. Silakan mulai ulang registrasi.'));
          return;
        }

        showError(errorMessage(data, 'Gagal mengirim ulang kode OTP. Silakan coba lagi.'));
      } catch (error) {
        showError('Tidak dapat terhubung ke server. Periksa koneksi Anda.');
      } finally {
        state.resendBusy = false;
        updateResendButton();
      }
    };

    lookupBtn?.addEventListener('click', performLookup);
    identityContinueBtn?.addEventListener('click', goToPassword);
    verifyBtn?.addEventListener('click', verifyOtp);
    resendBtn?.addEventListener('click', resendOtp);

    changeNimBtn?.addEventListener('click', () => {
      resetRegistration();
      showInfo('Silakan masukkan NIM lain.');
    });

    restartBtn?.addEventListener('click', () => {
      resetRegistration();
      showInfo('Registrasi dimulai ulang. Silakan masukkan NIM Anda.');
    });

    registerForm.addEventListener('submit', (event) => {
      event.preventDefault();

      if (state.stage === 1) {
        performLookup();
        return;
      }

      if (state.stage === 2) {
        goToPassword();
        return;
      }

      if (state.stage === 3) {
        requestOtp();
        return;
      }

      if (state.stage === 4) {
        verifyOtp();
      }
    });

    [nimInput, passwordInput, passwordConfirmInput, otpInput].forEach((input) => {
      input?.addEventListener('input', () => {
        errorBox?.classList.add('d-none');
      });
    });

    otpInput?.addEventListener('input', () => {
      otpInput.value = otpInput.value.replace(/\D/g, '').slice(0, 6);
    });

    setStage(1, false);
  }

  const claimTicketBtn = document.getElementById('claimTicketBtn');
  if (claimTicketBtn) {
    const claimFeedback = document.getElementById('claimFeedback');
    const eventId = Number(claimTicketBtn.dataset.eventId || 0);

    claimTicketBtn.addEventListener('click', async () => {
      if (claimTicketBtn.disabled || eventId <= 0) return;

      claimTicketBtn.disabled = true;
      const originalHtml = claimTicketBtn.innerHTML;
      claimTicketBtn.innerHTML = '<i class="bi bi-hourglass-split"></i> Memproses...';

      if (claimFeedback) {
        claimFeedback.classList.add('d-none');
        claimFeedback.classList.remove('success');
      }

      try {
        const { response, data } = await apiPost('/api/mahasiswa/tickets/claim', { event_id: eventId });

        if (response.ok && data?.success) {
          claimTicketBtn.classList.remove('btn-primary');
          claimTicketBtn.classList.add('btn-outline-soft');
          claimTicketBtn.innerHTML = '<i class="bi bi-check2-circle"></i> Tiket Berhasil Diklaim';
          claimTicketBtn.disabled = true;

          if (claimFeedback) {
            claimFeedback.textContent = data.message || 'Tiket berhasil diklaim.';
            claimFeedback.classList.add('success');
            claimFeedback.classList.remove('d-none');
          }

          const ticketLink = document.createElement('a');
          ticketLink.href = `${appBase}/mahasiswa/tickets`;
          ticketLink.className = 'btn btn-outline-soft w-100 mt-2';
          ticketLink.innerHTML = '<i class="bi bi-ticket-perforated"></i> Lihat Tiket Saya';
          claimTicketBtn.insertAdjacentElement('afterend', ticketLink);
          return;
        }

        if (claimFeedback) {
          claimFeedback.textContent = errorMessage(data, 'Klaim tiket gagal. Silakan coba lagi.');
          claimFeedback.classList.remove('success');
          claimFeedback.classList.remove('d-none');
        }

        claimTicketBtn.innerHTML = originalHtml;
        claimTicketBtn.disabled = false;
      } catch (error) {
        if (claimFeedback) {
          claimFeedback.textContent = 'Tidak dapat terhubung ke server. Periksa koneksi Anda.';
          claimFeedback.classList.remove('success');
          claimFeedback.classList.remove('d-none');
        }

        claimTicketBtn.innerHTML = originalHtml;
        claimTicketBtn.disabled = false;
      }
    });
  }

  // ---------- Panitia: Event form (create/edit) ----------
  const panitiaEventForm = document.getElementById('panitiaEventForm');
  if (panitiaEventForm) {
    panitiaEventForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      const alertBox = document.getElementById('eventFormAlert');
      const submitBtn = document.getElementById('eventFormSubmit');
      const mode = panitiaEventForm.dataset.mode || 'create';
      const eventId = panitiaEventForm.dataset.eventId || '';
      const name = document.getElementById('event-name')?.value.trim() || '';
      const date = document.getElementById('event-date')?.value || '';
      const time = document.getElementById('event-time')?.value || '';
      const quota = document.getElementById('event-quota')?.value || '';
      const location = document.getElementById('event-location')?.value.trim() || '';
      const description = document.getElementById('event-desc')?.value.trim() || '';

      const showError = (msg) => {
        if (alertBox) {
          alertBox.textContent = msg;
          alertBox.style.display = 'block';
        } else {
          window.alert(msg);
        }
      };
      if (alertBox) alertBox.style.display = 'none';

      if (!name || !date || !time || !quota || !location || !description) {
        showError('Semua field wajib diisi.');
        return;
      }

      const startsAt = `${date}T${time}`;
      const payload = { name, description, location, starts_at: startsAt, quota: Number(quota) };
      const endpoint = mode === 'edit' ? `/api/panitia/events/${encodeURIComponent(eventId)}` : '/api/panitia/events';
      const method = mode === 'edit' ? 'PUT' : 'POST';

      if (submitBtn) {
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Menyimpan...';
      }

      try {
        const res = await fetch(`${appBase}${endpoint}`, {
          method,
          credentials: 'same-origin',
          headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            ...(csrfToken ? { 'X-CSRF-Token': csrfToken } : {}),
          },
          body: JSON.stringify(payload),
        });
        const data = await res.json().catch(() => null);
        const nextToken = res.headers.get('X-CSRF-Token');
        if (nextToken) {
          const meta = document.querySelector('meta[name="csrf-token"]');
          if (meta) meta.setAttribute('content', nextToken);
        }
        if (res.ok && data?.success) {
          window.location.assign(`${appBase}/panitia/events`);
          return;
        }
        const fieldErrors = data?.errors && typeof data.errors === 'object' ? Object.values(data.errors) : [];
        showError(fieldErrors.length ? fieldErrors.join(' ') : errorMessage(data, 'Gagal menyimpan event.'));
      } catch (err) {
        showError('Tidak dapat terhubung ke server.');
      } finally {
        if (submitBtn) {
          submitBtn.disabled = false;
          submitBtn.innerHTML = mode === 'edit' ? '<i class="bi bi-check2-circle"></i> Simpan Perubahan' : '<i class="bi bi-check2-circle"></i> Simpan Event';
        }
      }
    });
  }

  // ---------- Panitia: Delete event ----------
  document.querySelectorAll('[data-delete-event]').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const eventId = btn.getAttribute('data-event-id');
      const name = btn.getAttribute('data-event-name') || 'event ini';
      const issued = Number(btn.getAttribute('data-issued') || '0');
      if (issued > 0) {
        window.alert(`Event "${name}" tidak dapat dihapus karena sudah memiliki ${issued} tiket terbit.`);
        return;
      }
      if (!window.confirm(`Hapus event "${name}"? Tindakan ini tidak dapat dibatalkan.`)) return;

      btn.disabled = true;
      try {
        const res = await fetch(`${appBase}/api/panitia/events/${encodeURIComponent(eventId)}`, {
          method: 'DELETE',
          credentials: 'same-origin',
          headers: {
            Accept: 'application/json',
            ...(csrfToken ? { 'X-CSRF-Token': csrfToken } : {}),
          },
        });
        const data = await res.json().catch(() => null);
        const nextToken = res.headers.get('X-CSRF-Token');
        if (nextToken) {
          const meta = document.querySelector('meta[name="csrf-token"]');
          if (meta) meta.setAttribute('content', nextToken);
        }
        if (res.ok && data?.success) {
          window.location.reload();
          return;
        }
        window.alert(errorMessage(data, 'Gagal menghapus event.'));
      } catch (err) {
        window.alert('Tidak dapat terhubung ke server.');
      } finally {
        btn.disabled = false;
      }
    });
  });

  // ---------- Panitia: Events filter chips ----------
  const eventFilterChips = document.querySelectorAll('[data-event-filter]');
  if (eventFilterChips.length) {
    eventFilterChips.forEach((chip) => {
      chip.addEventListener('click', () => {
        eventFilterChips.forEach((c) => c.classList.remove('active'));
        chip.classList.add('active');
        const filter = chip.getAttribute('data-event-filter') || 'all';
        const rows = document.querySelectorAll('[data-event-row]');
        let visible = 0;
        rows.forEach((row) => {
          const status = row.getAttribute('data-status');
          const show = filter === 'all' || status === filter || (filter === 'active' && status === 'active');
          row.style.display = show ? '' : 'none';
          if (show) visible++;
        });
        const empty = document.getElementById('panitiaEventsEmptyFilter');
        if (empty) empty.style.display = visible === 0 ? '' : 'none';
      });
    });
  }

  // ---------- Panitia: Participants search ----------
  const participantSearch = document.getElementById('participantSearch');
  if (participantSearch) {
    participantSearch.addEventListener('input', () => {
      const q = participantSearch.value.trim().toLowerCase();
      document.querySelectorAll('[data-participant-row]').forEach((row) => {
        const hay = (row.getAttribute('data-search') || '').toLowerCase();
        row.style.display = !q || hay.includes(q) ? '' : 'none';
      });
    });
  }

  // ---------- Panitia: Scan / Verify / Check-in ----------
  const scanEventId = document.getElementById('scanEventId');
  const manualTicketCode = document.getElementById('manualTicketCode');
  const verifyTicketBtn = document.getElementById('verifyTicketBtn');
  const checkInBtn = document.getElementById('checkInBtn');
  const startScanBtn = document.getElementById('startScanBtn');
  const stopScanBtn = document.getElementById('stopScanBtn');
  const scanVideo = document.getElementById('scanVideo');
  const scanPlaceholder = document.getElementById('scanPlaceholder');
  const scanLine = document.getElementById('scanLine');
  const scanCameraStatus = document.getElementById('scanCameraStatus');

  const setScanResult = (state, label, text, ticket) => {
    const box = document.getElementById('scanResult');
    const labelEl = document.getElementById('scanResultLabel');
    const textEl = document.getElementById('scanResultText');
    if (box) {
      box.className = `result-card ${state}`;
      const icon = box.querySelector('.result-icon i');
      if (icon) {
        icon.className = state === 'result-success' ? 'bi bi-check-circle-fill' : (state === 'result-error' ? 'bi bi-x-circle-fill' : 'bi bi-hourglass-split');
      }
    }
    if (labelEl) labelEl.textContent = label;
    if (textEl) textEl.textContent = text;

    const set = (id, val) => { const el = document.getElementById(id); if (el) el.textContent = val || '-'; };
    set('scanResName', ticket?.participant_name || '-');
    set('scanResNim', ticket?.participant_nim || '-');
    set('scanResEvent', ticket?.event_name || '-');
    set('scanResCode', ticket?.ticket_code || '-');
    set('scanResStatus', ticket?.status_label || (ticket?.status === 'checked_in' ? 'Sudah Check-in' : (ticket?.status === 'issued' ? 'Belum Check-in' : '-')));
    set('scanResCheckedInAt', ticket?.checked_in_at || '-');
  };

  let scanStream = null;
  let scanInterval = null;
  let lastScannedCode = '';
  let lastScanAt = 0;

  const stopCameraScan = () => {
    if (scanInterval) {
      clearInterval(scanInterval);
      scanInterval = null;
    }
    if (scanStream) {
      scanStream.getTracks().forEach((t) => t.stop());
      scanStream = null;
    }
    if (scanVideo) {
      scanVideo.pause();
      scanVideo.srcObject = null;
      scanVideo.style.display = 'none';
    }
    if (scanPlaceholder) scanPlaceholder.style.display = '';
    if (scanLine) scanLine.style.display = 'none';
    if (scanCameraStatus) scanCameraStatus.innerHTML = '<i class="bi bi-camera-video-off"></i> Kamera nonaktif';
  };

  const startCameraScan = async () => {
    if (!scanEventId || !scanEventId.value) {
      window.alert('Pilih event terlebih dahulu sebelum memulai scan.');
      return;
    }
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
      window.alert('Kamera tidak tersedia di browser ini. Gunakan input kode tiket manual.');
      if (scanCameraStatus) scanCameraStatus.innerHTML = '<i class="bi bi-exclamation-triangle"></i> Kamera tidak tersedia';
      return;
    }
    if (!('BarcodeDetector' in window)) {
      window.alert('Browser ini tidak mendukung BarcodeDetector untuk pemindaian QR otomatis. Kamera tidak akan dipakai; silakan gunakan input kode tiket manual.');
      if (scanCameraStatus) scanCameraStatus.innerHTML = '<i class="bi bi-exclamation-triangle"></i> BarcodeDetector tidak didukung';
      return;
    }

    try {
      const formats = await window.BarcodeDetector.getSupportedFormats?.();
      if (Array.isArray(formats) && !formats.includes('qr_code')) {
        window.alert('BarcodeDetector tidak mendukung QR code di perangkat ini. Gunakan input kode tiket manual.');
        if (scanCameraStatus) scanCameraStatus.innerHTML = '<i class="bi bi-exclamation-triangle"></i> QR tidak didukung';
        return;
      }

      scanStream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false });
      if (scanVideo) {
        scanVideo.srcObject = scanStream;
        scanVideo.style.display = 'block';
        await scanVideo.play();
      }
      if (scanPlaceholder) scanPlaceholder.style.display = 'none';
      if (scanLine) scanLine.style.display = '';
      if (scanCameraStatus) scanCameraStatus.innerHTML = '<i class="bi bi-camera-video"></i> Kamera aktif';

      const detector = new window.BarcodeDetector({ formats: ['qr_code'] });
      scanInterval = setInterval(async () => {
        if (!scanVideo || scanVideo.readyState < 2) return;
        try {
          const barcodes = await detector.detect(scanVideo);
          if (!barcodes || !barcodes.length) return;
          const value = (barcodes[0].rawValue || '').trim();
          if (!value) return;
          const now = Date.now();
          if (value === lastScannedCode && (now - lastScanAt) < 3000) return;
          lastScannedCode = value;
          lastScanAt = now;
          if (manualTicketCode) manualTicketCode.value = value;
          // Auto-verify on real scan (no simulation)
          await submitTicketAction('verify');
        } catch (err) {
          // ignore frame detection errors
        }
      }, 500);
    } catch (err) {
      stopCameraScan();
      window.alert('Gagal mengakses kamera. Pastikan izin kamera diberikan, lalu coba lagi atau gunakan input manual.');
      if (scanCameraStatus) scanCameraStatus.innerHTML = '<i class="bi bi-camera-video-off"></i> Kamera gagal';
    }
  };

  async function submitTicketAction(action) {
    const eventId = scanEventId?.value || '';
    const ticketCode = manualTicketCode?.value.trim() || '';
    if (!eventId) {
      window.alert('Pilih event terlebih dahulu.');
      return;
    }
    if (!ticketCode) {
      window.alert('Masukkan atau scan kode tiket terlebih dahulu.');
      return;
    }

    const endpoint = action === 'checkin' ? '/api/panitia/tickets/check-in' : '/api/panitia/tickets/verify';
    const btn = action === 'checkin' ? checkInBtn : verifyTicketBtn;
    const original = btn ? btn.innerHTML : '';
    if (btn) { btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Memproses...'; }

    try {
      const res = await fetch(`${appBase}${endpoint}`, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          ...(document.querySelector('meta[name="csrf-token"]')?.content ? { 'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]').content } : {}),
        },
        body: JSON.stringify({ event_id: Number(eventId), ticket_code: ticketCode }),
      });
      const data = await res.json().catch(() => null);
      const nextToken = res.headers.get('X-CSRF-Token');
      if (nextToken) {
        const meta = document.querySelector('meta[name="csrf-token"]');
        if (meta) meta.setAttribute('content', nextToken);
      }

      const result = data?.data?.result || {};
      const ticket = result.ticket || null;
      const ok = Boolean(data?.success);
      const code = data?.code || result.reason || '';
      const message = data?.message || (ok ? 'Berhasil.' : 'Gagal.');

      if (ok) {
        setScanResult('result-success', action === 'checkin' ? 'Check-in Berhasil' : 'Tiket Valid', message, ticket);
      } else {
        const labelMap = {
          NOT_FOUND: 'Tiket Tidak Ditemukan',
          WRONG_EVENT: 'Event Tidak Sesuai',
          ALREADY_CHECKED_IN: 'Tiket Sudah Digunakan',
          INVALID_STATUS: 'Status Tiket Tidak Valid',
          EVENT_NOT_FOUND: 'Event Tidak Ditemukan',
        };
        setScanResult('result-error', labelMap[code] || 'Verifikasi Gagal', message, ticket);
      }
    } catch (err) {
      setScanResult('result-error', 'Kesalahan Koneksi', 'Tidak dapat terhubung ke server. Coba lagi.', null);
    } finally {
      if (btn) { btn.disabled = false; btn.innerHTML = original; }
    }
  }

  if (startScanBtn) startScanBtn.addEventListener('click', startCameraScan);
  if (stopScanBtn) stopScanBtn.addEventListener('click', stopCameraScan);
  if (verifyTicketBtn) verifyTicketBtn.addEventListener('click', () => submitTicketAction('verify'));
  if (checkInBtn) checkInBtn.addEventListener('click', () => submitTicketAction('checkin'));

  const logoutBtn = document.getElementById('logoutBtn');
  if (logoutBtn) {
    logoutBtn.addEventListener('click', async () => {
      logoutBtn.disabled = true;

      try {
        const { response, data } = await apiPost('/api/auth/logout', {});

        if (response.ok && data?.success) {
          window.location.assign(`${appBase}/login`);
          return;
        }

        window.alert(errorMessage(data, 'Logout gagal. Silakan coba lagi.'));
      } catch (error) {
        window.alert('Tidak dapat terhubung ke server. Periksa koneksi Anda.');
      } finally {
        logoutBtn.disabled = false;
      }
    });
  }
});
