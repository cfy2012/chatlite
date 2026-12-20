/**
 * 认证模块 - 登录 / 注册 / 数学人机验证
 * v3：密码在前端加盐 SHA-256，后端 bcrypt；旧账号首次登录自动升级。
 */
console.log('[ChatLite auth.js] v3 loaded');

let loginType = 'email';
let mathVerified = false;
let currentAnswer = null;

function switchTheme(theme) {
  const link = document.getElementById('theme-css');
  if (link) link.href = 'assets/css/themes/' + theme + '.css';
  localStorage.setItem('chat_theme', theme);
  document.documentElement.dataset.theme = theme;
  const meta = document.querySelector('meta[name="theme-color"]');
  if (meta) {
    const colors = { default: '#5b6cf7', dark: '#0f172a', warm: '#f59e0b', nature: '#10b981', ocean: '#0ea5e9', sunset: '#fb7185' };
    meta.setAttribute('content', colors[theme] || '#5b6cf7');
  }
  document.querySelectorAll('.js-theme-logo').forEach(img => {
    var want = 'assets/icons/bird-' + (theme || 'default') + '.png?v=20261220r';
    if (img.getAttribute('src') !== want) img.setAttribute('src', want);
  });
}

(function () {
  const saved = localStorage.getItem('chat_theme');
  if (saved) switchTheme(saved);
})();

function switchTab(type, el) {
  loginType = type;
  document.querySelectorAll('.login-tab').forEach(t => t.classList.remove('active'));
  if (el) el.classList.add('active');
  else { const a = document.querySelector('.login-tab[data-type="' + type + '"]'); if (a) a.classList.add('active'); }
  document.getElementById('emailForm').style.display = type === 'email' ? '' : 'none';
  document.getElementById('codeForm').style.display = type === 'code' ? '' : 'none';
  document.getElementById('registerLink').style.display = type === 'email' ? '' : 'none';
  resetCaptcha();
}

// ===== 按钮状态 =====
function setBtnState() {
  const btn = document.getElementById('loginBtn');
  if (!btn) return;
  btn.disabled = !mathVerified;
  btn.textContent = !mathVerified
    ? '请先完成人机验证'
    : (loginType === 'email' ? '登 录' : '用户编码登录');
}

// ===== 出题 =====
function newQuestion() {
  const a = Math.floor(Math.random() * 9) + 2;
  const b = Math.floor(Math.random() * 9) + 2;
  const ops = ['+', '-', '×'];
  const op = ops[Math.floor(Math.random() * ops.length)];
  let ans;
  if (op === '+') ans = a + b;
  else if (op === '-') ans = a - b;
  else ans = a * b;
  currentAnswer = ans;
  const q = document.getElementById('mathQ');
  const input = document.getElementById('mathInput');
  if (q) q.textContent = a + ' ' + op + ' ' + b + ' = ?';
  if (input) { input.value = ''; input.classList.remove('ok', 'err'); }
  if (q) q.classList.remove('ok', 'err');
  mathVerified = false;
  setBtnState();
}

function checkMathAnswer() {
  const input = document.getElementById('mathInput');
  const q = document.getElementById('mathQ');
  if (!input) return;
  const raw = input.value.trim();
  const val = Number(raw);
  if (raw === '' || isNaN(val)) {
    input.classList.remove('ok', 'err');
    if (q) q.classList.remove('ok', 'err');
    mathVerified = false;
    setBtnState();
    return;
  }
  if (val === currentAnswer) {
    mathVerified = true;
    input.classList.add('ok');
    input.classList.remove('err');
    if (q) { q.textContent = '✓ 验证通过'; q.classList.add('ok'); q.classList.remove('err'); }
    setBtnState();
    const pwd = document.getElementById(loginType === 'email' ? 'emailInput' : 'codeInput');
    if (pwd) pwd.focus();
  } else {
    input.classList.add('err');
    input.classList.remove('ok');
    mathVerified = false;
    setBtnState();
    if (q) { q.textContent = '✗ 正确答案是 ' + currentAnswer; q.classList.add('err'); }
    setTimeout(newQuestion, 1600);
  }
}

function initMathCaptcha() {
  const input = document.getElementById('mathInput');
  const refresh = document.getElementById('mathRefresh');
  const verify = document.getElementById('mathVerify');
  if (input) {
    input.addEventListener('keydown', e => {
      if (e.key === 'Enter' || e.key === 'Done' || e.key === 'Next') {
        e.preventDefault();
        if (mathVerified) doLogin(); else checkMathAnswer();
      }
    });
    input.addEventListener('blur', () => {
      if (!mathVerified && input.value.trim() !== '') checkMathAnswer();
    });
  }
  if (verify) verify.addEventListener('click', () => { mathVerified ? doLogin() : checkMathAnswer(); });
  if (refresh) refresh.addEventListener('click', newQuestion);
  newQuestion();
}

function resetCaptcha() { newQuestion(); }

function togglePwd(id, btn) {
  const el = document.getElementById(id);
  if (!el) return;
  const show = el.type === 'password';
  el.type = show ? 'text' : 'password';
  if (btn) btn.textContent = show ? '🙈' : '👁';
}

function pwdStrength(v) {
  let score = 0;
  if (v.length >= 6) score++;
  if (v.length >= 10) score++;
  if (/[a-z]/.test(v) && /[A-Z]/.test(v)) score++;
  if (/\d/.test(v)) score++;
  if (/[^A-Za-z0-9]/.test(v)) score++;
  return Math.min(4, score);
}

function renderStrength(inputId, barId) {
  const el = document.getElementById(inputId);
  const v = el ? el.value : '';
  const bar = document.getElementById(barId);
  if (!bar) return;
  const s = pwdStrength(v);
  const colors = ['#e2e6ef', '#ef4444', '#f59e0b', '#22c55e', '#16a34a'];
  bar.style.width = (v ? (s / 4 * 100) : 0) + '%';
  bar.style.background = colors[s];
  const label = bar.parentElement && bar.parentElement.nextElementSibling;
  if (label) label.textContent = v ? ['太弱', '较弱', '一般', '不错', '很强'][s] : '';
}

// ===== 登录 =====
async function doLogin() {
  if (!mathVerified) { showError('请先完成人机验证'); return; }

  const btn = document.getElementById('loginBtn');
  const email = document.getElementById('emailInput').value.trim();
  const code = document.getElementById('codeInput').value.trim();
  const password = document.getElementById('passwordInput')?.value || '';
  const identifier = loginType === 'email' ? email : code;

  if (loginType === 'code' && !code) { showError('请输入用户编码'); return; }
  if (loginType === 'email' && !email) { showError('请输入邮箱地址'); return; }
  if (!password) { showError('请输入密码'); return; }

  btn.disabled = true; btn.textContent = '正在加密…';

  try {
    let meta;
    try {
      meta = await ChatCrypto.prelogin(loginType, identifier);
    } catch (e) {
      showError('无法连接服务器'); btn.disabled = false; setBtnState(); return;
    }
    if (meta.error) { showError(meta.error); btn.disabled = false; setBtnState(); return; }
    if (meta.exists === false) {
      showError(loginType === 'email' ? '该邮箱未注册，请先注册' : '用户编码不存在');
      btn.disabled = false; btn.textContent = '登 录'; return;
    }

    const proof = await ChatCrypto.makeProof(password, meta);
    btn.textContent = '登录中…';
    const res = await fetch('api/auth.php?action=login', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      cache: 'no-store',
      body: JSON.stringify(Object.assign({ type: loginType, email, code }, proof))
    });
    const data = await res.json();
    if (data.error) {
      showError(data.error);
      btn.disabled = false; btn.textContent = '登 录';
      return;
    }
    if (data.pwd_default) {
      try { sessionStorage.setItem('cl_pwd_default', '1'); } catch (e) {}
    }
    if (data.upgraded) console.info('[ChatLite] 该账号已升级为加盐 SHA-256 + bcrypt 存储');
    window.location.href = data.redirect || 'index.php';
  } catch (e) {
    showError('网络错误，请重试');
    btn.disabled = false; btn.textContent = '登 录';
  }
}

// ===== 注册 =====
function showRegister() {
  const e = document.getElementById('emailInput').value.trim();
  if (e) document.getElementById('regEmail').value = e;
  document.getElementById('registerModal').classList.add('show');
}
function closeRegisterModal() {
  document.getElementById('registerModal').classList.remove('show');
  const err = document.getElementById('regErr');
  if (err) err.classList.remove('show');
}

async function doRegister() {
  if (!mathVerified) {
    const e = document.getElementById('regErr');
    e.textContent = '请先完成页面上的人机验证';
    e.classList.add('show');
    return;
  }

  const email = document.getElementById('regEmail').value.trim();
  const name = document.getElementById('regName').value.trim();
  const pwd = document.getElementById('regPwd').value;
  const pwd2 = document.getElementById('regPwd2').value;
  const err = document.getElementById('regErr');
  const btn = document.getElementById('regBtn');

  err.classList.remove('show');

  if (!email) { err.textContent = '请填写邮箱'; err.classList.add('show'); return; }
  if (!name) { err.textContent = '请填写昵称'; err.classList.add('show'); return; }
  if (pwd.length < 6) { err.textContent = '密码至少 6 个字符'; err.classList.add('show'); return; }
  if (pwd !== pwd2) { err.textContent = '两次输入的密码不一致'; err.classList.add('show'); return; }

  btn.disabled = true; btn.textContent = '加密中…';

  try {
    const salt = ChatCrypto.randomSalt();
    const digest = await ChatCrypto.digestFor(pwd, salt);
    btn.textContent = '注册中…';
    const res = await fetch('api/auth.php?action=register', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      cache: 'no-store',
      body: JSON.stringify({ name, email, password: digest, salt, prehash: 1, pwd_len: pwd.length })
    });
    const data = await res.json();
    if (data.error) {
      err.textContent = data.error;
      err.classList.add('show');
      btn.disabled = false; btn.textContent = '注 册';
      return;
    }
    alert(data.message || '注册成功');
    if (data.redirect) window.location.href = data.redirect;
  } catch (e) {
    err.textContent = '网络错误，请重试';
    err.classList.add('show');
    btn.disabled = false; btn.textContent = '注 册';
  }
}

function showError(msg) {
  const el = document.getElementById('errorMsg');
  el.textContent = msg; el.classList.add('show');
  clearTimeout(el._t);
  el._t = setTimeout(() => el.classList.remove('show'), 3200);
}

function doLogout() {
  fetch('api/auth.php?action=logout', { cache: 'no-store' })
    .catch(() => {})
    .finally(() => { window.location.href = 'login.php'; });
}

// ===== DOM Ready =====
function bootAuthForm() {
  if (document.getElementById('mathCaptcha')) initMathCaptcha();
  ['emailInput', 'codeInput', 'passwordInput', 'mathInput'].forEach(id => {
    const el = document.getElementById(id);
    if (!el) return;
    el.addEventListener('keydown', e => {
      if (e.key === 'Enter' && mathVerified) { e.preventDefault(); doLogin(); }
    });
  });
  ['regPwd', 'regPwd2'].forEach(id => {
    const el = document.getElementById(id);
    if (el) el.addEventListener('input', () => renderStrength(id, id === 'regPwd' ? 'regPwdBar' : 'regPwd2Bar'));
  });
}
if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', bootAuthForm);
} else {
  bootAuthForm();
}
