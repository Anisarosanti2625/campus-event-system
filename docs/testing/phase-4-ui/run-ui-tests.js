'use strict';

/**
 * Phase 4 - Registration UI/JS end-to-end tests.
 *
 * Drives a real headless Chrome browser through Chrome DevTools Protocol
 * against the isolated test copy:
 *   app      : C:\xampp\htdocs\campus-event-system-test
 *   database : campus_event_system_test
 *   mail     : Mailpit (http://127.0.0.1:8025)
 *
 * The main application and the main database are never modified.
 */

const { spawn, execFileSync } = require('node:child_process');
const crypto = require('node:crypto');
const fs = require('node:fs');
const path = require('node:path');

const ROOT = 'C:\\xampp\\htdocs\\campus-event-system';
const APP_DIR = 'C:\\xampp\\htdocs\\campus-event-system-test';
const BASE_URL = 'http://localhost:8080/campus-event-system-test/Public';
const MAIN_URL = 'http://localhost:8080/campus-event-system/Public';
const MAILPIT_URL = 'http://127.0.0.1:8025';
const MYSQL = 'C:\\xampp\\mysql\\bin\\mysql.exe';
const CHROME = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
const MAIN_DB = 'campus_event_system';
const TEST_DB = 'campus_event_system_test';
const TEMP_DIR = 'C:\\Users\\Rosan\\AppData\\Local\\Temp\\opencode\\phase4-ui-browser';
const DEVTOOLS_PORT = 9334;

const EVIDENCE_DIR = path.join(ROOT, 'docs', 'testing', 'phase-4-ui');
const SHOT_DIR = path.join(EVIDENCE_DIR, 'screenshots');
const EVIDENCE_SUB = path.join(EVIDENCE_DIR, 'evidence');

const DESKTOP_NIM = '20240001';
const DESKTOP_NAME = 'Mahasiswa Demo';
const DESKTOP_EMAIL = 'mahasiswa@campus.test';
const MOBILE_NIM = '20240002';
const MOBILE_NAME = 'Budi Santoso';
const MOBILE_EMAIL = 'budi.santoso@campus.test';
const EXISTING_NIM = '20249918';
const EXISTING_NAME = 'Existing Account';
const EXISTING_EMAIL = 'existing.account@test.local';
const UNKNOWN_NIM = '99999999';
const PANITIA_EMAIL = 'panitia@campus.test';
const PANITIA_PASSWORD = 'panitia123';
const DEMO_PASSWORD_HASH = '$2y$10$2bhzoFVLHYkzgzFPgL1.8ezzYAX2PLd8xfEnMgDAdn26AS7TjrS7q';
const PASSWORD = `P4-${crypto.randomBytes(9).toString('base64url')}!aA1`;

const results = [];
const networkLog = [];
const screenshots = [];
const mailpitSeen = [];
let currentScenario = 'setup';
let fatalError = null;

const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

function check(name, pass, details = null) {
  results.push({ name, pass: Boolean(pass), details });
  const suffix = details ? ' :: ' + JSON.stringify(details) : '';
  console.log(`${pass ? 'PASS' : 'FAIL'} - ${name}${suffix}`);
}

function maskEmail(email) {
  const [local, domain] = String(email).split('@');
  if (!domain) return '***';
  const visible = local.slice(0, 1);
  return `${visible}${'*'.repeat(Math.max(1, local.length - 1))}@${domain}`;
}

function dbQuery(sql, database = TEST_DB) {
  return execFileSync(MYSQL, ['-u', 'root', '-N', '-B', database, '-e', sql], {
    encoding: 'utf8',
    timeout: 30000,
  }).replace(/\r/g, '').trim();
}

function dbRows(sql, database = TEST_DB) {
  const raw = dbQuery(sql, database);
  if (raw === '') return [];
  return raw.split('\n').map((line) => line.split('\t'));
}

function dbJson(sql, database = TEST_DB) {
  const raw = dbQuery(sql, database);
  return raw === '' ? null : JSON.parse(raw);
}

function snapshotDatabase(database) {
  return dbJson(`SELECT JSON_OBJECT(
    'users', (SELECT COUNT(*) FROM users),
    'students', (SELECT COUNT(*) FROM students),
    'registration_otps', (SELECT COUNT(*) FROM registration_otps),
    'events', (SELECT COUNT(*) FROM events),
    'tickets', (SELECT COUNT(*) FROM tickets),
    'student_activations', (SELECT COUNT(*) FROM student_activations)
  )`, database);
}

function clearRateLimitCache() {
  const dir = path.join(APP_DIR, 'Storage', 'cache', 'ratelimit');
  if (!fs.existsSync(dir)) return;
  for (const name of fs.readdirSync(dir)) {
    const file = path.join(dir, name);
    try {
      if (fs.statSync(file).isFile()) fs.unlinkSync(file);
    } catch (error) {
      // Ignore files that are locked by another process.
    }
  }
}

function clearSessionFiles() {
  const dir = path.join(APP_DIR, 'Storage', 'sessions');
  if (!fs.existsSync(dir)) return;
  for (const name of fs.readdirSync(dir)) {
    if (name === '.gitkeep') continue;
    try {
      fs.unlinkSync(path.join(dir, name));
    } catch (error) {
      // Ignore locked session files.
    }
  }
}

function resetTestData() {
  dbQuery(`DELETE FROM users WHERE nim IN ('${DESKTOP_NIM}','${MOBILE_NIM}','20240003','${EXISTING_NIM}') OR email IN ('${DESKTOP_EMAIL}','${MOBILE_EMAIL}','siti.aminah@campus.test','${EXISTING_EMAIL}')`);
  dbQuery(`DELETE FROM registration_otps WHERE nim IN ('${DESKTOP_NIM}','${MOBILE_NIM}','20240003','${EXISTING_NIM}')`);
  dbQuery(`INSERT INTO students (nim, name, email, study_program, is_active)
    SELECT '${EXISTING_NIM}', '${EXISTING_NAME}', '${EXISTING_EMAIL}', 'Teknik Informatika', 1 FROM DUAL
    WHERE NOT EXISTS (SELECT 1 FROM students WHERE nim = '${EXISTING_NIM}' OR email = '${EXISTING_EMAIL}')`);
  dbQuery(`UPDATE students SET is_active = 1 WHERE nim IN ('${DESKTOP_NIM}','${MOBILE_NIM}','20240003','${EXISTING_NIM}')`);
  dbQuery(`INSERT INTO users (nim, name, email, password_hash, role)
    SELECT '${EXISTING_NIM}', '${EXISTING_NAME}', '${EXISTING_EMAIL}', '${DEMO_PASSWORD_HASH}', 'mahasiswa' FROM DUAL
    WHERE NOT EXISTS (SELECT 1 FROM users WHERE nim = '${EXISTING_NIM}' OR email = '${EXISTING_EMAIL}')`);
  clearRateLimitCache();
  clearSessionFiles();
}

async function mailpitDeleteAll() {
  await fetch(`${MAILPIT_URL}/api/v1/messages`, { method: 'DELETE' });
}

async function mailpitMessages() {
  const response = await fetch(`${MAILPIT_URL}/api/v1/messages`);
  const json = await response.json();
  return Array.isArray(json.messages) ? json.messages : [];
}

async function mailpitCountTo(email) {
  const messages = await mailpitMessages();
  let count = 0;
  for (const message of messages) {
    const recipients = Array.isArray(message.To) ? message.To : [];
    if (recipients.some((recipient) => String(recipient.Address).toLowerCase() === email.toLowerCase())) count++;
  }
  return count;
}

async function mailpitOtpFor(email, timeoutMs = 15000) {
  const deadline = Date.now() + timeoutMs;
  do {
    const messages = await mailpitMessages();
    for (const message of messages) {
      const recipients = Array.isArray(message.To) ? message.To : [];
      const match = recipients.some((recipient) => String(recipient.Address).toLowerCase() === email.toLowerCase());
      if (!match) continue;
      const fullResponse = await fetch(`${MAILPIT_URL}/api/v1/message/${encodeURIComponent(message.ID)}`);
      const full = await fullResponse.json();
      const haystack = `${full.Text || ''}\n${full.HTML || ''}`;
      const otpMatch = haystack.match(/\b(\d{6})\b/);
      if (otpMatch) {
        mailpitSeen.push({
          id: String(message.ID),
          subject: String(message.Subject || ''),
          to_masked: maskEmail(email),
          created: String(message.Created || ''),
        });
        return otpMatch[1];
      }
    }
    await sleep(200);
  } while (Date.now() < deadline);
  return null;
}

function apiSummary(json) {
  if (!json || typeof json !== 'object') return { json: false };
  const summary = { success: json.success === true };
  if (typeof json.code === 'string') summary.code = json.code;
  if (typeof json.message === 'string') summary.message = json.message.replace(/[\w.+-]+@[\w.-]+/g, (value) => maskEmail(value));
  const data = json.data;
  if (data && typeof data === 'object') {
    summary.data_keys = Object.keys(data);
    if (data.student && typeof data.student === 'object') {
      summary.student = {
        nim: data.student.nim,
        name: data.student.name,
        email_masked: data.student.email_masked,
      };
    }
    for (const key of ['email_masked', 'expires_in', 'resend_after', 'retry_after', 'remaining_attempts', 'redirect']) {
      if (key in data) summary[key] = data[key];
    }
    if (data.user && typeof data.user === 'object') {
      summary.user = { nim: data.user.nim, role: data.user.role };
    }
  }
  return summary;
}

class Browser {
  constructor(wsUrl) {
    this.ws = new WebSocket(wsUrl);
    this.nextId = 0;
    this.pending = new Map();
    this.handlers = new Map();
    this.closed = false;
  }

  async connect() {
    await new Promise((resolve, reject) => {
      this.ws.onopen = resolve;
      this.ws.onerror = reject;
    });
    this.ws.onmessage = (event) => {
      let message;
      try {
        message = JSON.parse(event.data);
      } catch (error) {
        return;
      }
      if (message.id && this.pending.has(message.id)) {
        const resolve = this.pending.get(message.id);
        this.pending.delete(message.id);
        resolve(message);
        return;
      }
      if (message.method && this.handlers.has(message.method)) {
        for (const handler of this.handlers.get(message.method)) {
          Promise.resolve()
            .then(() => handler(message.params))
            .catch(() => {});
        }
      }
    };
    this.ws.onclose = () => {
      this.closed = true;
      for (const resolve of this.pending.values()) resolve({ error: { message: 'WebSocket closed' } });
      this.pending.clear();
    };
  }

  on(method, handler) {
    if (!this.handlers.has(method)) this.handlers.set(method, []);
    this.handlers.get(method).push(handler);
  }

  send(method, params = {}, timeoutMs = 30000) {
    if (this.closed) return Promise.reject(new Error('Browser connection closed'));
    const id = ++this.nextId;
    return new Promise((resolve, reject) => {
      const timer = setTimeout(() => {
        this.pending.delete(id);
        reject(new Error(`CDP timeout: ${method}`));
      }, timeoutMs);
      this.pending.set(id, (message) => {
        clearTimeout(timer);
        resolve(message);
      });
      this.ws.send(JSON.stringify({ id, method, params }));
    });
  }

  async evaluate(expression, options = {}) {
    const { awaitPromise = false, throwOnError = true } = options;
    const response = await this.send('Runtime.evaluate', {
      expression,
      returnByValue: true,
      awaitPromise,
      userGesture: true,
    });
    if (response.error) {
      if (throwOnError) throw new Error(response.error.message || 'Runtime error');
      return undefined;
    }
    if (response.result && response.result.exceptionDetails) {
      if (throwOnError) {
        const description = response.result.exceptionDetails.exception?.description
          || response.result.exceptionDetails.text
          || 'Evaluation error';
        throw new Error(description);
      }
      return undefined;
    }
    return response.result?.result?.value;
  }

  async waitFor(expression, timeoutMs = 15000, label = expression) {
    const deadline = Date.now() + timeoutMs;
    while (Date.now() < deadline) {
      const value = await this.evaluate(expression, { throwOnError: false });
      if (value) return value;
      await sleep(120);
    }
    throw new Error(`Timeout menunggu: ${label}`);
  }

  close() {
    try {
      this.ws.close();
    } catch (error) {
      // Ignore.
    }
  }
}

function json(value) {
  return JSON.stringify(value);
}

async function fill(browser, selector, value) {
  const ok = await browser.evaluate(`(() => {
    const element = document.querySelector(${json(selector)});
    if (!element) return false;
    element.focus();
    element.value = ${json(value)};
    element.dispatchEvent(new Event('input', { bubbles: true }));
    element.dispatchEvent(new Event('change', { bubbles: true }));
    return true;
  })()`);
  if (!ok) throw new Error(`Input tidak ditemukan: ${selector}`);
}

async function click(browser, selector) {
  const ok = await browser.evaluate(`(() => {
    const element = document.querySelector(${json(selector)});
    if (!element) return false;
    element.click();
    return true;
  })()`);
  if (!ok) throw new Error(`Tombol tidak ditemukan: ${selector}`);
}

async function textOf(browser, selector) {
  return browser.evaluate(`document.querySelector(${json(selector)})?.textContent?.trim() || ''`);
}

async function isVisible(browser, selector) {
  return browser.evaluate(`(() => {
    const element = document.querySelector(${json(selector)});
    if (!element) return false;
    if (element.classList.contains('d-none')) return false;
    const style = getComputedStyle(element);
    return style.display !== 'none' && style.visibility !== 'hidden';
  })()`);
}

async function activeStage(browser) {
  return browser.evaluate(`document.querySelector('.auth-stage:not(.d-none)')?.dataset?.stage || ''`);
}

async function noHorizontalOverflow(browser) {
  return browser.evaluate('document.documentElement.scrollWidth <= window.innerWidth + 1');
}

async function clearBrowserState(browser) {
  await browser.send('Network.clearBrowserCookies');
  await browser.send('Storage.clearDataForOrigin', {
    origin: 'http://localhost:8080',
    storageTypes: 'all',
  }).catch(() => {});
}

async function setViewport(browser, { width, height, mobile }) {
  await browser.send('Emulation.setDeviceMetricsOverride', {
    width,
    height,
    deviceScaleFactor: mobile ? 2 : 1,
    mobile,
    screenWidth: width,
    screenHeight: height,
  });
  await browser.send('Emulation.setTouchEmulationEnabled', {
    enabled: mobile,
    maxTouchPoints: mobile ? 5 : 1,
  });
}

async function navigate(browser, url, readyExpression) {
  await browser.send('Page.navigate', { url });
  await browser.waitFor(
    `document.readyState === 'complete' && (${readyExpression})`,
    20000,
    url
  );
  await sleep(250);
}

async function openRegister(browser) {
  await clearBrowserState(browser);
  await navigate(browser, `${BASE_URL}/register`, "!!document.getElementById('registerForm')");
}

async function screenshot(browser, name) {
  const metricsResponse = await browser.send('Page.getLayoutMetrics');
  const metrics = metricsResponse.result || {};
  const size = metrics.cssContentSize || metrics.contentSize || { width: 1280, height: 900 };
  const clip = {
    x: 0,
    y: 0,
    width: Math.max(1, Math.ceil(size.width)),
    height: Math.max(1, Math.ceil(size.height)),
    scale: 1,
  };
  const response = await browser.send('Page.captureScreenshot', {
    format: 'png',
    captureBeyondViewport: true,
    fromSurface: true,
    clip,
  });
  if (!response.result?.data) throw new Error(`Screenshot gagal: ${name}`);
  fs.writeFileSync(path.join(SHOT_DIR, name), Buffer.from(response.result.data, 'base64'));
  screenshots.push({ file: `screenshots/${name}`, width: clip.width, height: clip.height });
}

async function login(browser, identifier, password) {
  await clearBrowserState(browser);
  await navigate(browser, `${BASE_URL}/login`, "!!document.getElementById('loginForm')");
  await fill(browser, '#identifier', identifier);
  await fill(browser, '#password', password);
  await click(browser, '#loginForm button[type="submit"]');
}

function setupNetworkCapture(browser) {
  const requests = new Map();

  browser.on('Network.requestWillBeSent', (params) => {
    try {
      const url = new URL(params.request.url);
      const marker = url.pathname.indexOf('/Public');
      if (marker === -1) return;
      const endpoint = url.pathname.slice(marker + '/Public'.length);
      if (!endpoint.startsWith('/api/auth/registration/')) return;
      requests.set(params.requestId, {
        scenario: currentScenario,
        endpoint,
        method: params.request.method,
        started_at: new Date().toISOString(),
        duration_ms: null,
        status: null,
        response: null,
      });
    } catch (error) {
      // Ignore malformed URLs.
    }
  });

  browser.on('Network.responseReceived', (params) => {
    const record = requests.get(params.requestId);
    if (record) record.status = params.response.status;
  });

  browser.on('Network.loadingFinished', async (params) => {
    const record = requests.get(params.requestId);
    if (!record) return;
    requests.delete(params.requestId);
    try {
      const response = await browser.send('Network.getResponseBody', { requestId: params.requestId });
      const raw = response.result?.body || '';
      let parsed = null;
      try {
        parsed = JSON.parse(raw);
      } catch (error) {
        parsed = null;
      }
      record.response = apiSummary(parsed);
    } catch (error) {
      record.response = { body_unavailable: true };
    }
    networkLog.push(record);
  });
}

async function desktopScenario(browser) {
  currentScenario = 'desktop';
  await setViewport(browser, { width: 1440, height: 900, mobile: false });
  await openRegister(browser);

  const stepCount = await browser.evaluate("document.querySelectorAll('#registerStepper .auth-step').length");
  const stageCount = await browser.evaluate("document.querySelectorAll('#registerForm .auth-stage').length");
  check('Halaman registrasi memuat 5 tahap dan stepper', stepCount === 5 && stageCount === 5, { stepCount, stageCount });
  check('Tahap awal menampilkan input NIM', (await activeStage(browser)) === '1', { stage: await activeStage(browser) });

  const oldUi = await browser.evaluate(`(() => {
    const body = document.body.innerText;
    return {
      activationText: /kode aktivasi|activation code|activation_code/i.test(body),
      activationInput: !!document.querySelector('[name="activation_code"],#activationCode'),
      oldButton: !!document.getElementById('validateActivationBtn'),
    };
  })()`);
  check('UI lama kode aktivasi tidak ditemukan', !oldUi.activationText && !oldUi.activationInput && !oldUi.oldButton, oldUi);

  const manualInputs = await browser.evaluate(`(() => ({
    name: !!document.querySelector('input[name="name"],#name'),
    email: !!document.querySelector('input[name="email"],#email'),
    nim: !!document.getElementById('nim'),
    password: !!document.getElementById('reg-password'),
    otp: !!document.getElementById('otp'),
  }))()`);
  check('Tidak ada input nama/email manual', !manualInputs.name && !manualInputs.email && manualInputs.nim && manualInputs.password && manualInputs.otp, manualInputs);

  await screenshot(browser, '01-desktop-stage-nim.png');

  await click(browser, '#lookupNimBtn');
  await browser.waitFor("document.getElementById('authError') && !document.getElementById('authError').classList.contains('d-none')", 5000, 'error NIM kosong');
  const emptyError = await textOf(browser, '#authError');
  check('Validasi NIM kosong ditampilkan', emptyError.includes('NIM wajib diisi'), { message: emptyError });
  await screenshot(browser, '02-desktop-empty-nim.png');

  await fill(browser, '#nim', UNKNOWN_NIM);
  await click(browser, '#lookupNimBtn');
  await browser.waitFor("!document.getElementById('authError').classList.contains('d-none') && document.getElementById('authError').textContent.includes('tidak ditemukan')", 10000, 'error NIM tidak ditemukan');
  const unknownError = await textOf(browser, '#authError');
  check('NIM tidak ditemukan menampilkan pesan', unknownError.toLowerCase().includes('tidak ditemukan'), { message: unknownError });
  await screenshot(browser, '03-desktop-unknown-nim.png');

  await fill(browser, '#nim', DESKTOP_NIM);
  await browser.send('Network.emulateNetworkConditions', {
    offline: false,
    latency: 1500,
    downloadThroughput: -1,
    uploadThroughput: -1,
    connectionType: 'cellular3g',
  });
  await click(browser, '#lookupNimBtn');
  await sleep(250);
  const loadingState = await browser.evaluate(`(() => {
    const button = document.getElementById('lookupNimBtn');
    return { disabled: button.disabled, label: button.querySelector('.btn-label')?.textContent?.trim() || '' };
  })()`);
  check('Tombol lookup menampilkan status loading', loadingState.disabled && loadingState.label.includes('Memproses'), loadingState);
  await screenshot(browser, '04-desktop-loading-lookup.png');
  await browser.send('Network.emulateNetworkConditions', {
    offline: false,
    latency: 0,
    downloadThroughput: -1,
    uploadThroughput: -1,
    connectionType: 'wifi',
  });
  await browser.waitFor("document.querySelector('.auth-stage[data-stage=\"2\"]') && !document.querySelector('.auth-stage[data-stage=\"2\"]').classList.contains('d-none')", 15000, 'tahap identitas');
  await sleep(200);

  const identity = await browser.evaluate(`(() => ({
    name: document.getElementById('identityName')?.textContent?.trim() || '',
    nim: document.getElementById('identityNim')?.textContent?.trim() || '',
    email: document.getElementById('identityEmail')?.textContent?.trim() || '',
    stage: document.querySelector('.auth-stage:not(.d-none)')?.dataset?.stage || '',
  }))()`);
  check('Lookup NIM menampilkan identitas dari server', identity.name === DESKTOP_NAME && identity.nim === DESKTOP_NIM && identity.stage === '2', identity);
  check('Email pada identitas tersamarkan', identity.email.includes('*') && !identity.email.includes(DESKTOP_EMAIL), { email_masked: identity.email });
  await screenshot(browser, '05-desktop-identity.png');

  await click(browser, '#identityContinueBtn');
  await browser.waitFor("document.querySelector('.auth-stage[data-stage=\"3\"]') && !document.querySelector('.auth-stage[data-stage=\"3\"]').classList.contains('d-none')", 5000, 'tahap password');
  check('Tahap password tampil setelah identitas', (await activeStage(browser)) === '3');
  await fill(browser, '#reg-password', PASSWORD);
  await fill(browser, '#reg-password-confirmation', `${PASSWORD}-salah`);
  await click(browser, '#sendOtpBtn');
  await browser.waitFor("!document.getElementById('authError').classList.contains('d-none')", 5000, 'error konfirmasi password');
  const mismatchError = await textOf(browser, '#authError');
  check('Konfirmasi password tidak cocok ditolak', mismatchError.includes('tidak cocok'), { message: mismatchError });
  await screenshot(browser, '06-desktop-password-mismatch.png');

  await fill(browser, '#reg-password-confirmation', PASSWORD);
  await mailpitDeleteAll();
  await click(browser, '#sendOtpBtn');
  await browser.waitFor("document.querySelector('.auth-stage[data-stage=\"4\"]') && !document.querySelector('.auth-stage[data-stage=\"4\"]').classList.contains('d-none')", 15000, 'tahap OTP');
  await sleep(250);
  const otpStage = await browser.evaluate(`(() => ({
    email: document.getElementById('otpEmailMasked')?.textContent?.trim() || '',
    label: document.getElementById('resendOtpLabel')?.textContent?.trim() || '',
    disabled: document.getElementById('resendOtpBtn')?.disabled === true,
  }))()`);
  check('Permintaan OTP berpindah ke tahap verifikasi', (await activeStage(browser)) === '4');
  check('Email tersamarkan ditampilkan pada tahap OTP', otpStage.email.includes('*') && !otpStage.email.includes(DESKTOP_EMAIL), { email_masked: otpStage.email });
  const countdownMatch = otpStage.label.match(/(\d+)\s*dtk/);
  const countdownStart = countdownMatch ? Number(countdownMatch[1]) : 0;
  check('Countdown resend dimulai sekitar 60 detik dan tombol nonaktif', otpStage.disabled && countdownStart >= 55 && countdownStart <= 60, { label: otpStage.label });
  await screenshot(browser, '07-desktop-otp-countdown.png');

  const desktopOtp = await mailpitOtpFor(DESKTOP_EMAIL);
  check('Email OTP diterima Mailpit dengan 6 digit', typeof desktopOtp === 'string' && /^\d{6}$/.test(desktopOtp));
  if (!desktopOtp) throw new Error('OTP desktop tidak diterima');

  const wrongOtp = desktopOtp === '000000' ? '111111' : '000000';
  await fill(browser, '#otp', wrongOtp);
  await click(browser, '#verifyOtpBtn');
  await browser.waitFor("!document.getElementById('authError').classList.contains('d-none') && document.getElementById('authError').textContent.includes('Kode OTP salah')", 10000, 'error OTP salah');
  const wrongError = await textOf(browser, '#authError');
  check('OTP salah menampilkan sisa percobaan', /Kode OTP salah/.test(wrongError) && /Sisa percobaan/.test(wrongError), { message: wrongError });
  await screenshot(browser, '08-desktop-wrong-otp.png');

  const countBeforeCooldown = await mailpitCountTo(DESKTOP_EMAIL);
  await click(browser, '#resendOtpBtn');
  await sleep(600);
  check('Resend saat cooldown tidak mengirim email tambahan', (await mailpitCountTo(DESKTOP_EMAIL)) === countBeforeCooldown, { count: countBeforeCooldown });

  await browser.waitFor("document.getElementById('resendOtpBtn') && document.getElementById('resendOtpBtn').disabled === false", 70000, 'countdown resend selesai');
  const enabledLabel = await textOf(browser, '#resendOtpLabel');
  check('Tombol resend aktif setelah countdown selesai', enabledLabel.includes('Kirim ulang kode OTP'), { label: enabledLabel });
  await screenshot(browser, '09-desktop-resend-enabled.png');

  await mailpitDeleteAll();
  await click(browser, '#resendOtpBtn');
  await browser.waitFor("!document.getElementById('authSuccess').classList.contains('d-none') && document.getElementById('authSuccess').textContent.includes('dikirim')", 15000, 'sukses resend');
  await sleep(250);
  const resendState = await browser.evaluate(`(() => ({
    label: document.getElementById('resendOtpLabel')?.textContent?.trim() || '',
    disabled: document.getElementById('resendOtpBtn')?.disabled === true,
    info: document.getElementById('authSuccess')?.textContent?.trim() || '',
  }))()`);
  const resendMatch = resendState.label.match(/(\d+)\s*dtk/);
  const resendStart = resendMatch ? Number(resendMatch[1]) : 0;
  check('Resend mengirim OTP baru dan memulai countdown lagi', resendState.disabled && resendStart >= 55 && resendStart <= 60, { label: resendState.label });
  await screenshot(browser, '10-desktop-resend-sent.png');

  const resendOtp = await mailpitOtpFor(DESKTOP_EMAIL);
  check('Email OTP hasil resend diterima Mailpit', typeof resendOtp === 'string' && /^\d{6}$/.test(resendOtp));
  if (!resendOtp) throw new Error('OTP resend desktop tidak diterima');

  await fill(browser, '#otp', resendOtp);
  await click(browser, '#verifyOtpBtn');
  await browser.waitFor("document.querySelector('.auth-stage[data-stage=\"5\"]') && !document.querySelector('.auth-stage[data-stage=\"5\"]').classList.contains('d-none')", 15000, 'tahap selesai');

  const successState = await browser.evaluate(`(() => ({
    nim: document.getElementById('successNim')?.textContent?.trim() || '',
    email: document.getElementById('successEmail')?.textContent?.trim() || '',
    body: document.body.innerText,
    loginHref: document.querySelector('.auth-stage[data-stage="5"] a.btn')?.getAttribute('href') || '',
    otpValue: document.getElementById('otp')?.value || '',
  }))()`);
  check('Verifikasi OTP berhasil menampilkan tahap selesai', successState.nim === DESKTOP_NIM && successState.loginHref.endsWith('/login'), { nim: successState.nim, login_href: successState.loginHref });
  check(
    'Halaman sukses hanya menampilkan email tersamarkan',
    successState.email.includes('*')
      && !successState.body.includes(DESKTOP_EMAIL)
      && !successState.body.includes(desktopOtp)
      && !successState.body.includes(resendOtp),
    { email_masked: successState.email }
  );
  await screenshot(browser, '11-desktop-success.png');

  const createdRows = dbRows(`SELECT nim, name, email, role FROM users WHERE nim = '${DESKTOP_NIM}'`);
  const studentRows = dbRows(`SELECT nim, name, email FROM students WHERE nim = '${DESKTOP_NIM}'`);
  check(
    'Akun mahasiswa baru dibuat dari data students',
    createdRows.length === 1
      && createdRows[0][1] === studentRows[0]?.[1]
      && createdRows[0][2] === studentRows[0]?.[2]
      && createdRows[0][3] === 'mahasiswa',
    { account: createdRows.length === 1 ? { nim: createdRows[0][0], name: createdRows[0][1], role: createdRows[0][3], email_masked: maskEmail(createdRows[0][2]) } : null }
  );

  await login(browser, DESKTOP_NIM, PASSWORD);
  await browser.waitFor("location.pathname.endsWith('/mahasiswa/dashboard') && document.readyState === 'complete'", 15000, 'dashboard mahasiswa');
  const dashboard = await browser.evaluate(`(() => ({
    path: location.pathname,
    hasLogin: !!document.getElementById('loginForm'),
    nameVisible: document.body.innerText.includes(${json(DESKTOP_NAME)}),
  }))()`);
  check('Login mahasiswa baru berhasil', dashboard.path.endsWith('/mahasiswa/dashboard') && !dashboard.hasLogin && dashboard.nameVisible, dashboard);
  await screenshot(browser, '12-desktop-login-dashboard.png');

  await navigate(browser, `${BASE_URL}/mahasiswa/events`, "!!document.querySelector('.app-main')");
  const eventsPage = await browser.evaluate(`(() => ({
    path: location.pathname,
    hasLogin: !!document.getElementById('loginForm'),
    hasMain: !!document.querySelector('.app-main'),
    text: document.body.innerText.slice(0, 300),
  }))()`);
  check('Halaman event mahasiswa tetap dapat diakses', eventsPage.path.endsWith('/mahasiswa/events') && !eventsPage.hasLogin && eventsPage.hasMain, { path: eventsPage.path });
  await screenshot(browser, '13-desktop-mahasiswa-events.png');

  await navigate(browser, `${BASE_URL}/mahasiswa/tickets`, "document.readyState === 'complete'");
  const ticketsPage = await browser.evaluate(`(() => ({
    path: location.pathname,
    hasLogin: !!document.getElementById('loginForm'),
    hasMain: !!document.querySelector('.app-main'),
  }))()`);
  check('Halaman tiket mahasiswa tetap dapat diakses', ticketsPage.path.endsWith('/mahasiswa/tickets') && !ticketsPage.hasLogin && ticketsPage.hasMain, { path: ticketsPage.path });
}

async function mobileScenario(browser) {
  currentScenario = 'mobile';
  await setViewport(browser, { width: 390, height: 844, mobile: true });
  await openRegister(browser);
  check('Tampilan mobile tidak memiliki overflow horizontal', await noHorizontalOverflow(browser), { viewport: '390x844' });
  await screenshot(browser, '20-mobile-stage-nim.png');

  await fill(browser, '#nim', EXISTING_NIM);
  await click(browser, '#lookupNimBtn');
  await browser.waitFor("!document.getElementById('authError').classList.contains('d-none')", 10000, 'error akun sudah ada');
  await browser.waitFor("!document.getElementById('loginRedirect').classList.contains('d-none')", 5000, 'tautan login');
  const existing = await browser.evaluate(`(() => ({
    error: document.getElementById('authError')?.textContent?.trim() || '',
    redirectVisible: !document.getElementById('loginRedirect').classList.contains('d-none'),
    loginHref: document.querySelector('#loginRedirect a')?.getAttribute('href') || '',
    stage: document.querySelector('.auth-stage:not(.d-none)')?.dataset?.stage || '',
  }))()`);
  check(
    'NIM sudah terdaftar menampilkan pesan dan tautan login',
    existing.error.includes('sudah terdaftar') && existing.redirectVisible && existing.loginHref.endsWith('/login') && existing.stage === '1',
    { message: existing.error, login_href: existing.loginHref }
  );
  await screenshot(browser, '21-mobile-account-exists.png');

  await fill(browser, '#nim', MOBILE_NIM);
  await click(browser, '#lookupNimBtn');
  await browser.waitFor("document.querySelector('.auth-stage[data-stage=\"2\"]') && !document.querySelector('.auth-stage[data-stage=\"2\"]').classList.contains('d-none')", 15000, 'tahap identitas mobile');
  const mobileIdentity = await browser.evaluate(`(() => ({
    name: document.getElementById('identityName')?.textContent?.trim() || '',
    nim: document.getElementById('identityNim')?.textContent?.trim() || '',
    email: document.getElementById('identityEmail')?.textContent?.trim() || '',
    overflow: document.documentElement.scrollWidth <= window.innerWidth + 1,
  }))()`);
  check('Identitas mahasiswa tampil pada mobile', mobileIdentity.name === MOBILE_NAME && mobileIdentity.nim === MOBILE_NIM && mobileIdentity.email.includes('*'), { nim: mobileIdentity.nim, name: mobileIdentity.name, email_masked: mobileIdentity.email });
  check('Tahap identitas mobile tidak overflow', mobileIdentity.overflow);
  await screenshot(browser, '22-mobile-identity.png');

  await click(browser, '#identityContinueBtn');
  await browser.waitFor("document.querySelector('.auth-stage[data-stage=\"3\"]') && !document.querySelector('.auth-stage[data-stage=\"3\"]').classList.contains('d-none')", 5000, 'tahap password mobile');
  check('Tahap password tampil pada mobile', (await activeStage(browser)) === '3' && (await noHorizontalOverflow(browser)));
  await screenshot(browser, '23-mobile-password.png');

  await fill(browser, '#reg-password', PASSWORD);
  await fill(browser, '#reg-password-confirmation', PASSWORD);
  await mailpitDeleteAll();
  await click(browser, '#sendOtpBtn');
  await browser.waitFor("document.querySelector('.auth-stage[data-stage=\"4\"]') && !document.querySelector('.auth-stage[data-stage=\"4\"]').classList.contains('d-none')", 15000, 'tahap OTP mobile');
  await sleep(250);
  const mobileOtpStage = await browser.evaluate(`(() => ({
    email: document.getElementById('otpEmailMasked')?.textContent?.trim() || '',
    label: document.getElementById('resendOtpLabel')?.textContent?.trim() || '',
    overflow: document.documentElement.scrollWidth <= window.innerWidth + 1,
  }))()`);
  const mobileMatch = mobileOtpStage.label.match(/(\d+)\s*dtk/);
  check(
    'Tahap OTP tampil dan responsif pada mobile',
    mobileOtpStage.email.includes('*') && mobileOtpStage.overflow && mobileMatch && Number(mobileMatch[1]) >= 55,
    { email_masked: mobileOtpStage.email, label: mobileOtpStage.label }
  );
  await screenshot(browser, '24-mobile-otp-countdown.png');

  const mobileOtp = await mailpitOtpFor(MOBILE_EMAIL);
  check('Email OTP mobile diterima Mailpit', typeof mobileOtp === 'string' && /^\d{6}$/.test(mobileOtp));
  if (!mobileOtp) throw new Error('OTP mobile tidak diterima');

  dbQuery(`UPDATE registration_otps SET expires_at = UTC_TIMESTAMP() - INTERVAL 60 SECOND WHERE nim = '${MOBILE_NIM}'`);
  await fill(browser, '#otp', mobileOtp);
  await click(browser, '#verifyOtpBtn');
  await browser.waitFor("!document.getElementById('authError').classList.contains('d-none') && document.getElementById('authError').textContent.includes('kedaluwarsa')", 10000, 'error OTP kedaluwarsa');
  const expiredError = await textOf(browser, '#authError');
  check('OTP kedaluwarsa menampilkan pesan', expiredError.toLowerCase().includes('kedaluwarsa'), { message: expiredError });
  await screenshot(browser, '25-mobile-otp-expired.png');

  await browser.waitFor("document.getElementById('resendOtpBtn') && document.getElementById('resendOtpBtn').disabled === false", 70000, 'countdown resend mobile selesai');
  await mailpitDeleteAll();
  await click(browser, '#resendOtpBtn');
  await browser.waitFor("!document.getElementById('authSuccess').classList.contains('d-none') && document.getElementById('authSuccess').textContent.includes('dikirim')", 15000, 'sukses resend mobile');
  const mobileResendOtp = await mailpitOtpFor(MOBILE_EMAIL);
  check('Resend setelah kedaluwarsa mengirim OTP baru', typeof mobileResendOtp === 'string' && /^\d{6}$/.test(mobileResendOtp) && mobileResendOtp !== mobileOtp);
  if (!mobileResendOtp) throw new Error('OTP resend mobile tidak diterima');

  await fill(browser, '#otp', mobileResendOtp);
  await click(browser, '#verifyOtpBtn');
  await browser.waitFor("document.querySelector('.auth-stage[data-stage=\"5\"]') && !document.querySelector('.auth-stage[data-stage=\"5\"]').classList.contains('d-none')", 15000, 'tahap selesai mobile');
  const mobileSuccess = await browser.evaluate(`(() => ({
    nim: document.getElementById('successNim')?.textContent?.trim() || '',
    email: document.getElementById('successEmail')?.textContent?.trim() || '',
    body: document.body.innerText,
    overflow: document.documentElement.scrollWidth <= window.innerWidth + 1,
  }))()`);
  check('Registrasi mobile berhasil', mobileSuccess.nim === MOBILE_NIM && mobileSuccess.overflow, { nim: mobileSuccess.nim });
  check(
    'Tidak ada email lengkap/OTP pada DOM halaman sukses mobile',
    mobileSuccess.email.includes('*')
      && !mobileSuccess.body.includes(MOBILE_EMAIL)
      && !mobileSuccess.body.includes(mobileOtp)
      && !mobileSuccess.body.includes(mobileResendOtp),
    { email_masked: mobileSuccess.email }
  );
  await screenshot(browser, '26-mobile-success.png');

  const mobileRows = dbRows(`SELECT nim, name, email, role FROM users WHERE nim = '${MOBILE_NIM}'`);
  const mobileStudent = dbRows(`SELECT nim, name, email FROM students WHERE nim = '${MOBILE_NIM}'`);
  check(
    'Akun mahasiswa kedua dibuat dari data students',
    mobileRows.length === 1
      && mobileRows[0][1] === mobileStudent[0]?.[1]
      && mobileRows[0][2] === mobileStudent[0]?.[2]
      && mobileRows[0][3] === 'mahasiswa',
    { account: mobileRows.length === 1 ? { nim: mobileRows[0][0], name: mobileRows[0][1], role: mobileRows[0][3], email_masked: maskEmail(mobileRows[0][2]) } : null }
  );

  await login(browser, MOBILE_NIM, PASSWORD);
  await browser.waitFor("location.pathname.endsWith('/mahasiswa/dashboard') && document.readyState === 'complete'", 15000, 'dashboard mahasiswa mobile');
  check('Login mahasiswa baru pada mobile berhasil', await browser.evaluate("location.pathname.endsWith('/mahasiswa/dashboard') && !document.getElementById('loginForm')"));
  await screenshot(browser, '27-mobile-login-dashboard.png');
}

async function panitiaScenario(browser) {
  currentScenario = 'panitia';
  await setViewport(browser, { width: 1440, height: 900, mobile: false });
  await login(browser, PANITIA_EMAIL, PANITIA_PASSWORD);
  await browser.waitFor("location.pathname.endsWith('/panitia/dashboard') && document.readyState === 'complete'", 15000, 'dashboard panitia');
  const panitiaDashboard = await browser.evaluate(`(() => ({
    path: location.pathname,
    hasLogin: !!document.getElementById('loginForm'),
    nameVisible: document.body.innerText.includes('Panitia Demo'),
  }))()`);
  check('Login Panitia tetap berhasil', panitiaDashboard.path.endsWith('/panitia/dashboard') && !panitiaDashboard.hasLogin && panitiaDashboard.nameVisible, panitiaDashboard);
  await screenshot(browser, '28-desktop-panitia-dashboard.png');

  await navigate(browser, `${BASE_URL}/panitia/events`, "!!document.querySelector('.app-main')");
  const panitiaEvents = await browser.evaluate(`(() => ({
    path: location.pathname,
    hasLogin: !!document.getElementById('loginForm'),
    hasMain: !!document.querySelector('.app-main'),
  }))()`);
  check('Halaman event Panitia tetap dapat diakses', panitiaEvents.path.endsWith('/panitia/events') && !panitiaEvents.hasLogin && panitiaEvents.hasMain, { path: panitiaEvents.path });
  await screenshot(browser, '29-desktop-panitia-events.png');
}

async function mainAppChecks() {
  currentScenario = 'main-app';
  const register = await fetch(`${MAIN_URL}/register`);
  const registerHtml = await register.text();
  check(
    'Aplikasi utama tetap menyajikan UI registrasi baru',
    register.status === 200
      && registerHtml.includes('id="registerStepper"')
      && !/Kode Aktivasi/i.test(registerHtml)
      && !registerHtml.includes('activation_code'),
    { status: register.status, bytes: registerHtml.length }
  );
  const loginPage = await fetch(`${MAIN_URL}/login`);
  const loginHtml = await loginPage.text();
  check('Halaman login aplikasi utama tetap tersedia', loginPage.status === 200 && loginHtml.includes('id="loginForm"'), { status: loginPage.status });
  const home = await fetch(`${MAIN_URL}/`);
  check('Halaman utama aplikasi utama tetap tersedia', home.status === 200, { status: home.status });
}

function verifyBackendIntegration() {
  const calls = networkLog.filter((call) => call.status !== null);
  const find = (endpoint, status) => calls.some((call) => call.endpoint === endpoint && call.status === status);

  check('UI memanggil endpoint lookup NIM', find('/api/auth/registration/lookup', 200), { count: calls.filter((c) => c.endpoint === '/api/auth/registration/lookup').length });
  check('UI menangani lookup NIM tidak ditemukan (404)', find('/api/auth/registration/lookup', 404));
  check('UI menangani NIM sudah terdaftar (409)', find('/api/auth/registration/lookup', 409));
  check('UI memanggil endpoint request-otp', find('/api/auth/registration/request-otp', 200));
  check('UI memanggil endpoint resend-otp', find('/api/auth/registration/resend-otp', 200));
  check('UI menerima OTP salah (422 OTP_INVALID)', calls.some((call) => call.endpoint === '/api/auth/registration/verify' && call.status === 422 && call.response?.code === 'OTP_INVALID'));
  check('UI menerima OTP kedaluwarsa (422 OTP_EXPIRED)', calls.some((call) => call.endpoint === '/api/auth/registration/verify' && call.status === 422 && call.response?.code === 'OTP_EXPIRED'));
  check('UI menerima verifikasi berhasil (201)', calls.some((call) => call.endpoint === '/api/auth/registration/verify' && call.status === 201 && call.response?.success === true));

  const lookup = calls.find((call) => call.endpoint === '/api/auth/registration/lookup' && call.status === 200);
  check(
    'Respons lookup berisi identitas server dan email tersamarkan',
    Boolean(lookup?.response?.student?.name)
      && lookup.response.student.nim === DESKTOP_NIM
      && String(lookup.response.student.email_masked).includes('*'),
    lookup?.response?.student || null
  );

  const created = calls.filter((call) => call.endpoint === '/api/auth/registration/verify' && call.status === 201);
  check('Verifikasi 201 mengembalikan redirect ke /login tanpa data sensitif', created.length >= 2 && created.every((call) => String(call.response?.redirect || '').endsWith('/login') && call.response?.user?.role === 'mahasiswa'), { count: created.length });
}

function finalDatabaseChecks(mainBefore, mainAfter) {
  currentScenario = 'database';
  check('Database utama tidak berubah', JSON.stringify(mainBefore) === JSON.stringify(mainAfter), { before: mainBefore, after: mainAfter });

  const studentRows = dbRows(`SELECT nim, name, email FROM students WHERE nim IN ('${DESKTOP_NIM}','${MOBILE_NIM}') ORDER BY nim`);
  const accountRows = dbRows(`SELECT nim, name, email, role FROM users WHERE nim IN ('${DESKTOP_NIM}','${MOBILE_NIM}') ORDER BY nim`);
  const otpRows = dbRows(`SELECT nim, (consumed_at IS NOT NULL), (expires_at > UTC_TIMESTAMP()) FROM registration_otps WHERE nim IN ('${DESKTOP_NIM}','${MOBILE_NIM}') ORDER BY nim`);
  const extraRows = dbRows(`SELECT COUNT(*) FROM users WHERE nim = '20240003'`);

  check(
    'Tepat dua akun baru dibuat pada database uji',
    accountRows.length === 2
      && accountRows.every((row) => row[3] === 'mahasiswa')
      && accountRows[0][1] === studentRows[0]?.[1]
      && accountRows[1][1] === studentRows[1]?.[1]
      && accountRows[0][2] === studentRows[0]?.[2]
      && accountRows[1][2] === studentRows[1]?.[2],
    { accounts: accountRows.map((row) => ({ nim: row[0], name: row[1], role: row[3], email_masked: maskEmail(row[2]) })) }
  );
  check('OTP yang dipakai sudah consumed', otpRows.length === 2 && otpRows.every((row) => row[1] === '1'), { otp_rows: otpRows.map((row) => ({ nim: row[0], consumed: row[1] === '1' })) });
  check('NIM yang tidak diregistrasi tidak memiliki akun', extraRows[0]?.[0] === '0', { count: extraRows[0]?.[0] });

  const dbSummary = {
    database: TEST_DB,
    students: { total: Number(dbQuery('SELECT COUNT(*) FROM students')), unchanged: Number(dbQuery('SELECT COUNT(*) FROM students')) === 6 },
    accounts_created: accountRows.map((row) => ({
      nim: row[0],
      name: row[1],
      email_masked: maskEmail(row[2]),
      role: row[3],
    })),
    registration_otps: Number(dbQuery('SELECT COUNT(*) FROM registration_otps')),
    otp_consumed: otpRows.map((row) => ({ nim: row[0], consumed: row[1] === '1' })),
    untouched_counts: snapshotDatabase(TEST_DB),
  };
  fs.writeFileSync(path.join(EVIDENCE_SUB, 'test-db-summary.json'), JSON.stringify(dbSummary, null, 2));

  fs.writeFileSync(
    path.join(EVIDENCE_SUB, 'main-db-unchanged.txt'),
    [
      `Database utama: ${MAIN_DB}`,
      `Sebelum: ${JSON.stringify(mainBefore)}`,
      `Sesudah: ${JSON.stringify(mainAfter)}`,
      `Identik: ${JSON.stringify(mainBefore) === JSON.stringify(mainAfter) ? 'YA' : 'TIDAK'}`,
      '',
    ].join('\n')
  );
}

function writeEvidence(mainBefore, mainAfter, fatal) {
  const passed = results.filter((result) => result.pass).length;
  const failed = results.length - passed;
  const summary = {
    phase: 'FASE 4 - UI/JS Registrasi OTP',
    date: new Date().toISOString(),
    environment: {
      app: APP_DIR,
      base_url: BASE_URL,
      database: TEST_DB,
      main_database: MAIN_DB,
      browser: 'Google Chrome headless (CDP)',
      mailpit: MAILPIT_URL,
      desktop_viewport: '1440x900',
      mobile_viewport: '390x844 (DPR 2)',
    },
    summary: {
      total: results.length,
      passed,
      failed,
      overall_pass: failed === 0 && fatal === null,
    },
    checks: results,
    api_calls: networkLog,
    screenshots,
    mailpit_messages: mailpitSeen,
    fatal_error: fatal ? String(fatal.message || fatal) : null,
  };

  fs.writeFileSync(path.join(EVIDENCE_DIR, 'result.json'), JSON.stringify(summary, null, 2));
  const lines = [];
  lines.push('FASE 4 - UI/JS Registrasi OTP');
  lines.push(`Total: ${results.length} | Lulus: ${passed} | Gagal: ${failed}`);
  lines.push(`Verdict: ${summary.summary.overall_pass ? 'LULUS' : 'GAGAL'}`);
  lines.push('');
  for (const result of results) {
    lines.push(`${result.pass ? 'PASS' : 'FAIL'} - ${result.name}${result.details ? ' :: ' + JSON.stringify(result.details) : ''}`);
  }
  if (fatal) lines.push('', `FATAL: ${fatal.message || fatal}`);
  lines.push('');
  fs.writeFileSync(path.join(EVIDENCE_DIR, 'run-tests-output.txt'), lines.join('\n'));

  fs.writeFileSync(
    path.join(EVIDENCE_SUB, 'mailpit-messages.json'),
    JSON.stringify({ count: mailpitSeen.length, messages: mailpitSeen }, null, 2)
  );

  console.log('');
  console.log(`TOTAL=${results.length} PASS=${passed} FAIL=${failed} VERDICT=${summary.summary.overall_pass ? 'LULUS' : 'GAGAL'}`);
}

function prepareEvidenceDirs() {
  for (const dir of [EVIDENCE_DIR, SHOT_DIR, EVIDENCE_SUB]) {
    fs.mkdirSync(dir, { recursive: true });
  }
  for (const name of fs.readdirSync(SHOT_DIR)) {
    if (name.toLowerCase().endsWith('.png')) fs.unlinkSync(path.join(SHOT_DIR, name));
  }
  fs.mkdirSync(TEMP_DIR, { recursive: true });
}

async function launchChrome() {
  const profile = path.join(TEMP_DIR, `profile-${Date.now()}`);
  fs.mkdirSync(profile, { recursive: true });
  const chrome = spawn(CHROME, [
    '--headless=new',
    '--disable-gpu',
    '--disable-dev-shm-usage',
    '--no-first-run',
    '--no-default-browser-check',
    '--disable-background-networking',
    '--disable-component-update',
    '--disable-features=Translate,MediaRouter',
    `--remote-debugging-port=${DEVTOOLS_PORT}`,
    `--user-data-dir=${profile}`,
    'about:blank',
  ], { stdio: 'ignore' });

  let target = null;
  for (let attempt = 0; attempt < 80; attempt++) {
    await sleep(200);
    try {
      const response = await fetch(`http://127.0.0.1:${DEVTOOLS_PORT}/json/list`);
      const list = await response.json();
      target = list.find((item) => item.type === 'page' && item.webSocketDebuggerUrl);
      if (target) break;
    } catch (error) {
      // Chrome is still starting.
    }
  }
  if (!target) {
    try {
      execFileSync('taskkill', ['/PID', String(chrome.pid), '/T', '/F'], { stdio: 'ignore' });
    } catch (error) {
      // Ignore.
    }
    throw new Error('Chrome DevTools endpoint tidak tersedia');
  }

  return { chrome, target, profile };
}

async function run() {
  prepareEvidenceDirs();
  currentScenario = 'setup';
  resetTestData();
  await mailpitDeleteAll();

  const mainBefore = snapshotDatabase(MAIN_DB);
  console.log(`MAIN_DB_BEFORE ${JSON.stringify(mainBefore)}`);

  const launched = await launchChrome();
  const browser = new Browser(launched.target.webSocketDebuggerUrl);
  await browser.connect();

  try {
    await browser.send('Page.enable');
    await browser.send('Runtime.enable');
    await browser.send('Network.enable');
    await browser.send('Log.enable').catch(() => {});
    setupNetworkCapture(browser);

    try {
      await desktopScenario(browser);
    } catch (error) {
      fatalError = fatalError || error;
      check('Skenario desktop selesai tanpa error', false, { error: String(error.message || error) });
      console.error('DESKTOP_ERROR', error);
    }

    try {
      await mobileScenario(browser);
    } catch (error) {
      fatalError = fatalError || error;
      check('Skenario mobile selesai tanpa error', false, { error: String(error.message || error) });
      console.error('MOBILE_ERROR', error);
    }

    try {
      await panitiaScenario(browser);
    } catch (error) {
      fatalError = fatalError || error;
      check('Skenario Panitia selesai tanpa error', false, { error: String(error.message || error) });
      console.error('PANITIA_ERROR', error);
    }

    await sleep(600);

    try {
      await mainAppChecks();
    } catch (error) {
      check('Pemeriksaan aplikasi utama selesai tanpa error', false, { error: String(error.message || error) });
    }

    verifyBackendIntegration();

    const mainAfter = snapshotDatabase(MAIN_DB);
    finalDatabaseChecks(mainBefore, mainAfter);
    writeEvidence(mainBefore, mainAfter, fatalError);
  } finally {
    browser.close();
    try {
      execFileSync('taskkill', ['/PID', String(launched.chrome.pid), '/T', '/F'], { stdio: 'ignore' });
    } catch (error) {
      // Chrome may already be closed.
    }
    try {
      fs.rmSync(launched.profile, { recursive: true, force: true });
    } catch (error) {
      // Profile cleanup is best-effort.
    }
  }

  const failed = results.filter((result) => !result.pass).length;
  process.exit(fatalError === null && failed === 0 ? 0 : 1);
}

run().catch((error) => {
  console.error('FATAL', error);
  try {
    writeEvidence(null, null, error);
  } catch (writeError) {
    console.error('EVIDENCE_WRITE_FAILED', writeError);
  }
  process.exit(1);
});
