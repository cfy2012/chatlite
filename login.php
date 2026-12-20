<?php require_once 'config.php'; ?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>ChatLite - 登录</title>
<link rel="stylesheet" href="assets/css/style.css?v=20260822l">
<link rel="stylesheet" href="assets/css/themes/default.css" id="theme-css">
<link rel="manifest" href="manifest.json">
<meta name="theme-color" content="#0f172a">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<link rel="icon" type="image/png" href="assets/icons/bird-logo.png?v=20260822l">
<link rel="shortcut icon" type="image/png" href="assets/icons/bird-logo.png?v=20260822l">
<link rel="apple-touch-icon" href="assets/icons/bird-logo.png?v=20260822l">
<style>
.login-container{min-height:100vh;display:flex;align-items:center;justify-content:center;padding:20px}
.login-box{background:var(--glass-bg);backdrop-filter:blur(22px) saturate(160%);-webkit-backdrop-filter:blur(22px) saturate(160%);border-radius:24px;padding:40px;width:100%;max-width:420px;box-shadow:var(--shadow-lg);border:1px solid rgba(255,255,255,0.35)}
.login-box h1{text-align:center;font-size:28px;margin-bottom:8px;color:var(--text-primary)}
.login-box .sub{text-align:center;color:var(--text-secondary);font-size:13px;margin-bottom:28px}
.form-group{margin-bottom:18px}
.form-group label{display:block;margin-bottom:6px;font-size:13px;font-weight:600;color:var(--text-secondary)}
.form-group input,.form-group select{width:100%;padding:10px 14px;border:1px solid var(--border);border-radius:10px;font-size:14px;background:var(--bg);color:var(--text-primary);transition:border .2s;box-sizing:border-box}
.form-group input:focus,.form-group select:focus{outline:none;border-color:var(--accent);box-shadow:0 0 0 3px var(--accent-light)}
.btn{width:100%;padding:12px;border:none;border-radius:10px;font-size:15px;font-weight:600;cursor:pointer;transition:all .2s}
.btn-primary{background:var(--accent);color:#fff}
.btn-primary:hover{opacity:.9;transform:translateY(-1px)}
.btn-primary:disabled{opacity:.5;cursor:not-allowed;transform:none}
.login-tabs{display:flex;gap:8px;margin-bottom:24px}
.login-tab{flex:1;padding:10px;border:1px solid var(--border);border-radius:10px;background:var(--bg);color:var(--text-secondary);cursor:pointer;text-align:center;font-size:14px;transition:all .2s}
.login-tab.active{background:var(--accent);color:#fff;border-color:var(--accent)}
.math-captcha{display:flex;align-items:center;gap:10px;margin-bottom:18px;padding:10px 14px;background:var(--bg);border:1px solid var(--border);border-radius:10px}
.math-captcha .math-q{flex:1;font-size:15px;font-weight:600;color:var(--text-primary);letter-spacing:1px}
.math-captcha .math-q.ok{color:var(--success)}
.math-captcha .math-q.err{color:var(--danger);animation:shake .3s}
@keyframes shake{0%,100%{transform:translateX(0)}25%,75%{transform:translateX(-3px)}50%{transform:translateX(3px)}}
.math-captcha .math-input{width:80px;padding:8px 12px;border:1px solid var(--border);border-radius:8px;font-size:15px;background:var(--bg-card);color:var(--text-primary);text-align:center;font-weight:600}
.math-captcha .math-input:focus{outline:none;border-color:var(--accent);box-shadow:0 0 0 2px var(--accent-light)}
.math-captcha .math-input.ok{border-color:var(--success);background:var(--success-bg, rgba(51,193,146,0.1))}
.math-captcha .math-input.err{border-color:var(--danger)}
.math-captcha .math-verify{padding:8px 14px;border:none;border-radius:8px;background:var(--accent);color:#fff;font-size:13px;font-weight:500;cursor:pointer;transition:all .2s;white-space:nowrap}
.math-captcha .math-verify:hover{transform:translateY(-1px);box-shadow:0 4px 12px rgba(0,0,0,0.2)}
.math-captcha .math-verify:active{transform:translateY(0)}
.math-captcha .math-verify:disabled{opacity:.5;cursor:not-allowed;transform:none;box-shadow:none}
.math-captcha .math-refresh{padding:6px 8px;border:1px solid var(--border);border-radius:8px;background:var(--bg-card);cursor:pointer;color:var(--text-secondary);font-size:13px;display:flex;align-items:center;justify-content:center;transition:all .2s}
.math-captcha .math-refresh:hover{color:var(--accent);border-color:var(--accent)}
.error-msg{color:var(--danger);font-size:13px;margin-top:6px;display:none}
.error-msg.show{display:block}
.link-text{text-align:center;margin-top:16px;font-size:13px;color:var(--text-secondary)}
.link-text a{color:var(--accent);text-decoration:none}
.theme-picker{position:fixed;top:16px;right:16px;z-index:100}
.theme-picker select{padding:8px 12px;border-radius:8px;border:1px solid var(--border);font-size:13px;background:var(--bg-card);color:var(--text-primary);cursor:pointer}
.blob{position:fixed;border-radius:50%;filter:blur(60px);opacity:.5;z-index:0;pointer-events:none;animation:float 14s ease-in-out infinite}
.blob-1{width:340px;height:340px;background:var(--accent);top:-80px;left:-60px}
.blob-2{width:300px;height:300px;background:#ff6a88;bottom:-90px;right:-50px;animation-delay:-7s}
@keyframes float{0%,100%{transform:translate(0,0)}50%{transform:translate(24px,30px)}}
.login-container{position:relative;z-index:1}
.pwa-modal{position:fixed;inset:0;z-index:1000;display:none;align-items:center;justify-content:center;padding:20px;background:rgba(15,23,42,.55);backdrop-filter:blur(4px);-webkit-backdrop-filter:blur(4px)}
.pwa-modal.show{display:flex;animation:fade .2s ease}
@keyframes fade{from{opacity:0}to{opacity:1}}
.pwa-card{position:relative;background:var(--glass-bg);backdrop-filter:blur(22px) saturate(160%);-webkit-backdrop-filter:blur(22px) saturate(160%);border:1px solid rgba(255,255,255,.35);border-radius:22px;padding:28px 26px 24px;max-width:360px;width:100%;text-align:center;box-shadow:var(--shadow-lg)}
.pwa-close{position:absolute;top:10px;right:14px;border:none;background:transparent;font-size:22px;line-height:1;color:var(--text-secondary);cursor:pointer}
.pwa-icon{width:72px;height:72px;border-radius:18px;margin:0 auto 14px;display:block;box-shadow:var(--shadow-sm)}
.pwa-title{font-size:19px;margin:0 0 8px;color:var(--text-primary)}
.pwa-desc{font-size:13px;color:var(--text-secondary);margin:0 0 20px;line-height:1.5}
.pwa-install{margin-bottom:12px}
.pwa-hint{display:none;font-size:12px;color:var(--text-secondary);background:var(--bg);border:1px solid var(--border);border-radius:12px;padding:12px;margin-bottom:12px;text-align:left;line-height:1.6}
.pwa-hint.show{display:block;animation:fade .2s ease}
.pwa-cancel{border:none;background:transparent;color:var(--text-secondary);font-size:13px;cursor:pointer;text-decoration:underline}
.brand-logo{display:flex;align-items:center;justify-content:center;gap:12px;margin-bottom:6px}
.brand-logo img{width:48px;height:48px;border-radius:14px;box-shadow:0 6px 18px rgba(15,23,42,.18);background:#fff}
.brand-logo h1{display:flex;align-items:center;font-size:26px;margin:0;color:var(--text-primary);letter-spacing:.5px}
.brand-logo h1 span{background:linear-gradient(120deg,var(--accent),#ff6a88);-webkit-background-clip:text;background-clip:text;color:transparent}
.pwd-wrap{position:relative;display:flex;align-items:center}
.pwd-wrap input{padding-right:44px}
.pwd-eye{position:absolute;right:6px;width:34px;height:34px;border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:15px;color:var(--text-secondary);cursor:pointer;background:transparent}
.pwd-eye:hover{background:var(--bg-hover);color:var(--text-primary)}
.pwd-meter{height:4px;border-radius:4px;background:var(--border);overflow:hidden;margin-top:7px}
.pwd-meter i{display:block;height:100%;width:0;transition:width .2s,background .2s}
.pwd-meter-label{font-size:11px;color:var(--text-secondary);margin-top:4px;min-height:14px}
.hash-badge{display:flex;align-items:center;gap:6px;margin:-4px 0 14px;padding:8px 10px;border-radius:10px;background:var(--accent-light);color:var(--accent);font-size:11.5px;line-height:1.45}
.hash-badge b{font-weight:700}
.login-foot{margin-top:18px;display:flex;align-items:center;justify-content:center;gap:10px;font-size:11.5px;color:var(--text-secondary)}
.gh-cat{display:inline-flex;align-items:center;justify-content:center;width:34px;height:34px;border-radius:50%;background:var(--text-primary);color:var(--bg-card);transition:transform .15s,opacity .15s}
.gh-cat:hover{transform:translateY(-2px) scale(1.05);opacity:.9}
.gh-cat svg{width:20px;height:20px;fill:currentColor}
@media (max-width:480px){.login-box{padding:26px 20px;border-radius:18px}.brand-logo h1{font-size:24px}.login-container{padding:12px}}
.hello-modal{position:fixed;inset:0;z-index:999;display:flex;align-items:center;justify-content:center;padding:20px;background:rgba(15,23,42,.45);backdrop-filter:blur(3px);-webkit-backdrop-filter:blur(3px)}
.hello-card{background:#fff;border-radius:18px;padding:28px 24px;max-width:320px;width:100%;text-align:center;box-shadow:0 20px 60px rgba(0,0,0,.3);animation:helloIn .3s ease}
@keyframes helloIn{from{opacity:0;transform:scale(.9) translateY(10px)}to{opacity:1;transform:scale(1) translateY(0)}}
.hello-card h2{margin:0 0 8px;font-size:20px;color:#333}
.hello-card p{margin:0 0 18px;font-size:14px;color:#999}
.hello-btns{display:grid;grid-template-columns:1fr 1fr;gap:10px}
.hello-btns button{padding:11px;border:none;border-radius:12px;font-size:15px;cursor:pointer;font-weight:600;transition:all .15s}
.hello-yes{background:#6366f1;color:#fff}
.hello-yes:hover{background:#4f46e5}
.hello-no{background:#f1f5f9;color:#64748b}
.hello-no:hover{background:#e2e8f0}
</style>
</head>
<body class="page-gradient">
<div class="blob blob-1"></div>
<div class="blob blob-2"></div>
<div class="theme-picker">
  <select id="themeSelect" onchange="switchTheme(this.value)">
    <option value="default">🎨 默认风格</option>
    <option value="dark">🌙 暗黑模式</option>
    <option value="warm">☀️ 暖色阳光</option>
    <option value="nature">🌿 自然清新</option>
    <option value="ocean">🌊 海洋微风</option>
    <option value="sunset">🌅 日落黄昏</option>
  </select>
</div>

<div class="login-container">
  <div class="login-box">
    <div class="brand-logo">
      <img class="js-theme-logo" src="assets/icons/bird-default.png?v=20261220s" alt="ChatLite">
      <h1><span>ChatLite</span></h1>
    </div>
    <p class="sub">选择登录方式，开启聊天</p>

    <div class="login-tabs">
      <div class="login-tab active" data-type="email" onclick="switchTab('email', this)">📧 邮箱登录</div>
      <div class="login-tab" data-type="code" onclick="switchTab('code', this)">🔑 用户编码登录</div>
    </div>

    <div id="emailForm">
      <div class="form-group">
        <label>邮箱</label>
        <input type="email" id="emailInput" placeholder="you@example.com">
      </div>
    </div>

    <div id="codeForm" style="display:none">
      <div class="form-group">
        <label>用户编码</label>
        <input type="text" id="codeInput" placeholder="输入用户编码" maxlength="20">
      </div>
    </div>

    <div id="sharedPasswordForm">
      <div class="form-group" id="passwordGroup">
        <label id="passwordLabel">密码</label>
        <div class="pwd-wrap">
          <input type="password" id="passwordInput" placeholder="输入密码" autocomplete="current-password">
          <button type="button" class="pwd-eye" onclick="togglePwd('passwordInput',this)" aria-label="显示密码">👁</button>
        </div>
      </div>
      <div class="hash-badge">
        <span>🔐</span>
        <span>密码在浏览器内完成 <b>SHA-256 加盐哈希</b>，服务端再用 <b>bcrypt</b> 存储；服务器不保存明文。旧账号首次登录会自动升级。</span>
      </div>
    </div>

    <div class="math-captcha" id="mathCaptcha">
      <span class="math-q" id="mathQ">6 + 3 = ?</span>
      <input type="number" class="math-input" id="mathInput" placeholder="答案" inputmode="numeric" autocomplete="off">
      <button class="math-verify" id="mathVerify">确认</button>
      <button class="math-refresh" id="mathRefresh" title="换一题">↻</button>
    </div>

    <button class="btn btn-primary" id="loginBtn" onclick="doLogin()" disabled>请先完成人机验证</button>
    <div class="error-msg" id="errorMsg"></div>

    <div class="link-text" id="registerLink">
      还没有账号？<a href="javascript:void(0)" onclick="showRegister()">立即注册</a>
    </div>
    <div class="login-foot">
      <a class="gh-cat" href="<?php echo GITHUB_URL; ?>" target="_blank" rel="noopener" title="在 GitHub 上找到我">
        <svg viewBox="0 0 16 16" aria-hidden="true"><path d="M8 0C3.58 0 0 3.58 0 8c0 3.54 2.29 6.53 5.47 7.59.4.07.55-.17.55-.38 0-.19-.01-.82-.01-1.49-2.01.37-2.53-.49-2.69-.94-.09-.23-.48-.94-.82-1.13-.28-.15-.68-.52-.01-.53.63-.01 1.08.58 1.23.82.72 1.21 1.87.87 2.33.66.07-.52.28-.87.51-1.07-1.78-.2-3.64-.89-3.64-3.95 0-.87.31-1.59.82-2.15-.08-.2-.36-1.02.08-2.12 0 0 .67-.21 2.2.82a7.42 7.42 0 0 1 2-.27c.68 0 1.36.09 2 .27 1.53-1.04 2.2-.82 2.2-.82.44 1.1.16 1.92.08 2.12.51.56.82 1.27.82 2.15 0 3.07-1.87 3.75-3.65 3.95.29.25.54.73.54 1.48 0 1.07-.01 1.93-.01 2.2 0 .21.15.46.55.38A8.01 8.01 0 0 0 16 8c0-4.42-3.58-8-8-8Z"/></svg>
      </a>
      <span>开源项目 · <?php echo htmlspecialchars(SITE_NAME); ?></span>
    </div>
  </div>
</div>

<div class="pwa-modal" id="pwaModal" onclick="if(event.target===this)closePwaModal()">
  <div class="pwa-card">
    <button class="pwa-close" onclick="closePwaModal()" aria-label="关闭">&times;</button>
    <img class="pwa-icon js-theme-logo" src="assets/icons/bird-default.png?v=20261220s" alt="ChatLite">
    <h3 class="pwa-title">把 ChatLite 装到主屏 📲</h3>
    <p class="pwa-desc">添加到桌面，离线也能打开，像原生 App 一样随时聊天。</p>
    <button class="btn btn-primary pwa-install" onclick="installPwa()">一键安装 / 下载</button>
    <div class="pwa-hint" id="pwaHint">
      <b>手动安装指引：</b><br>
      📱 iPhone：点底部「分享」图标 →「添加到主屏幕」<br>
      🤖 Android Chrome：右上角「⋮」→「安装应用」
    </div>
    <button class="pwa-cancel" onclick="closePwaModal()">暂不，不用了</button>
  </div>
</div>

<div class="pwa-modal" id="registerModal" onclick="if(event.target===this)closeRegisterModal()">
  <div class="pwa-card" style="max-width:380px;text-align:left">
    <button class="pwa-close" onclick="closeRegisterModal()" aria-label="关闭">&times;</button>
    <h3 class="pwa-title" style="text-align:center">📝 注册新账号</h3>
    <p class="pwa-desc" style="text-align:center">密码至少 6 位，注册时即完成加盐哈希</p>
    <div class="form-group" style="margin-bottom:12px">
      <label>邮箱</label>
      <input type="email" id="regEmail" placeholder="you@example.com">
    </div>
    <div class="form-group" style="margin-bottom:12px">
      <label>昵称（1-20 字）</label>
      <input type="text" id="regName" placeholder="您的昵称" maxlength="20">
    </div>
    <div class="form-group" style="margin-bottom:12px">
      <label>密码（至少 6 位）</label>
      <div class="pwd-wrap">
        <input type="password" id="regPwd" placeholder="建议字母 + 数字" autocomplete="new-password">
        <button type="button" class="pwd-eye" onclick="togglePwd('regPwd',this)" aria-label="显示密码">👁</button>
      </div>
      <div class="pwd-meter"><i id="regPwdBar"></i></div>
      <div class="pwd-meter-label" id="regPwdLabel"></div>
    </div>
    <div class="form-group" style="margin-bottom:18px">
      <label>确认密码</label>
      <div class="pwd-wrap">
        <input type="password" id="regPwd2" placeholder="再次输入密码" autocomplete="new-password">
        <button type="button" class="pwd-eye" onclick="togglePwd('regPwd2',this)" aria-label="显示密码">👁</button>
      </div>
    </div>
    <button class="btn btn-primary" id="regBtn" onclick="doRegister()">注 册</button>
    <div class="error-msg" id="regErr" style="margin-top:10px"></div>
    <div style="text-align:center;margin-top:14px;font-size:12.5px">
      已有账号？<a href="javascript:void(0)" onclick="closeRegisterModal()" style="color:var(--accent);text-decoration:none">返回登录</a>
    </div>
  </div>
</div>

<script src="assets/js/pwd.js?v=20261213a"></script>
<script src="assets/js/auth.js?v=20261220s"></script>
<script src="assets/js/pwa.js?v=20260822l"></script>
<script>
window.addEventListener('pwa:installable', () => {
  if (!localStorage.getItem('pwa_install_dismissed')) {
    setTimeout(() => document.getElementById('pwaModal').classList.add('show'), 1800);
  }
});
window.addEventListener('pwa:installed', () => {
  document.getElementById('pwaModal').classList.remove('show');
});
window.addEventListener('pwa:error', e => { console.warn('PWA 初始化失败：', e.detail); });
function installPwa() {
  if (!window.__pwaPromptEvent) { document.getElementById('pwaHint').classList.add('show'); return; }
  window.__pwaPromptEvent.prompt();
  window.__pwaPromptEvent.userChoice.then(c => { if (c.outcome === 'accepted') console.log('ok'); });
  closePwaModal();
}
function closePwaModal() {
  document.getElementById('pwaModal').classList.remove('show');
  localStorage.setItem('pwa_install_dismissed', '1');
}
</script>
</body>
</html>