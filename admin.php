<?php
require_once 'config.php';
if (empty($_SESSION['user']) || $_SESSION['user']['role'] > ROLE_ADMIN) {
    header('Location: login.php'); exit;
}
$user = $_SESSION['user'];
$isSuper = (intval($user['role'] ?? ROLE_ADMIN) === ROLE_SUPER);
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>管理面板 - 轻量聊天室</title>
<link rel="stylesheet" href="assets/css/style.css?v=20261220u">
<link rel="stylesheet" href="assets/css/themes/default.css" id="theme-css">
<link rel="manifest" href="manifest.json">
<meta name="theme-color" content="#0f172a">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<link rel="icon" type="image/jpeg" href="assets/logo.jpg?v=20261220u">
<link rel="shortcut icon" type="image/jpeg" href="assets/logo.jpg?v=20261220u">
<link rel="apple-touch-icon" href="assets/logo.jpg?v=20261220u">
<style>
.admin-layout{max-width:1200px;margin:0 auto;padding:24px}
.admin-header{display:flex;align-items:center;justify-content:space-between;margin-bottom:24px;flex-wrap:wrap;gap:12px}
.admin-header h1{font-size:24px;color:var(--text-primary);margin:0;display:flex;align-items:center;gap:10px}
.admin-header .nav{display:flex;gap:8px;flex-wrap:wrap;align-items:center}
.admin-header .nav a,.admin-header .nav button{padding:8px 16px;border-radius:10px;font-size:13px;text-decoration:none;border:1px solid var(--border);background:var(--bg);color:var(--text-primary);cursor:pointer;transition:all .15s}
.admin-header .nav a:hover,.admin-header .nav button:hover{background:var(--bg-hover)}
/* 仪表盘 */
.stats-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:16px;margin-bottom:24px}
.stat-card{background:var(--glass-bg);backdrop-filter:blur(16px) saturate(160%);-webkit-backdrop-filter:blur(16px) saturate(160%);border:1px solid rgba(255,255,255,0.28);border-radius:18px;padding:18px 20px;display:flex;align-items:center;gap:14px;box-shadow:var(--shadow-lg)}
.stat-icon{width:48px;height:48px;border-radius:14px;display:flex;align-items:center;justify-content:center;font-size:22px;flex-shrink:0}
.stat-body{display:flex;flex-direction:column;min-width:0}
.stat-num{font-size:26px;font-weight:700;color:var(--text-primary);line-height:1.1}
.stat-label{font-size:12px;color:var(--text-secondary);margin-top:3px}
/* 面板 */
.panel-card{background:var(--glass-bg);backdrop-filter:blur(16px) saturate(160%);-webkit-backdrop-filter:blur(16px) saturate(160%);border:1px solid rgba(255,255,255,0.28);border-radius:18px;padding:22px;margin-bottom:20px;box-shadow:var(--shadow-lg)}
.panel-card h3{margin:0 0 16px;font-size:16px;color:var(--text-primary);display:flex;align-items:center;gap:8px}
.panel-head{display:flex;align-items:center;justify-content:space-between;margin-bottom:16px;flex-wrap:wrap;gap:10px}
.panel-head h3{margin:0}
table{width:100%;border-collapse:collapse;font-size:13px}
th,td{padding:11px 12px;text-align:left;border-bottom:1px solid var(--border)}
th{color:var(--text-secondary);font-weight:600;font-size:12px}
td{color:var(--text-primary)}
/* 表格防溢出：长邮箱/编码在单元格内换行，窄屏在卡片内部横向滚动，不再露到卡片外 */
.panel-card{overflow-x:auto}
.admin-table th,.admin-table td{overflow-wrap:anywhere;word-break:break-word;vertical-align:middle}
.admin-table td code{word-break:break-all}
.users-table td:nth-child(3){max-width:150px}
.users-table td:nth-child(4){max-width:210px;word-break:break-all}
.logs-table td:nth-child(1){max-width:200px}
@media (max-width:760px){.admin-table{min-width:620px}}
.role-badge{font-size:10px;padding:2px 8px;border-radius:10px;font-weight:600;display:inline-block}
.role-0{background:#e84393;color:#fff}
.role-1{background:#ff4757;color:#fff}
.role-2{background:#ffa502;color:#fff}
.role-3{background:#7bed9f;color:#333}
.role-4{background:#dfe6e9;color:#333}
.role-5{background:#b2bec3;color:#fff}
.status-active{color:var(--success);font-weight:600}
.status-banned{color:var(--danger);font-weight:600}
.btn-sm{padding:6px 12px;border-radius:8px;font-size:12px;border:1px solid var(--border);background:var(--bg);color:var(--text-primary);cursor:pointer;margin:2px;transition:all .15s}
.btn-sm:hover{background:var(--bg-hover)}
.btn-sm.danger{color:var(--danger);border-color:var(--danger)}
.btn-sm.danger:hover{background:var(--danger);color:#fff}
.btn-sm.primary{background:var(--accent);color:#fff;border:none}
.btn-sm.primary:hover{opacity:.9}
select.role-select{padding:5px 8px;border-radius:6px;font-size:12px;border:1px solid var(--border);background:var(--bg);color:var(--text-primary)}
.form-inline{display:flex;gap:8px;align-items:center;flex-wrap:wrap}
.form-inline input{padding:9px 12px;border:1px solid var(--border);border-radius:9px;font-size:13px;background:var(--bg);color:var(--text-primary);flex:1;min-width:140px}
.form-inline input.pwd{flex:0 1 200px}
/* Tab */
.tab-bar{display:flex;gap:4px;margin-bottom:20px;border-bottom:1px solid var(--border);flex-wrap:wrap}
.tab-btn{padding:10px 20px;border:none;background:none;color:var(--text-secondary);font-size:14px;cursor:pointer;border-bottom:2px solid transparent;transition:all .2s}
.tab-btn.active{color:var(--accent);border-bottom-color:var(--accent);font-weight:600}
.tab-content{display:none}
.tab-content.active{display:block}
/* 系统工具 */
.tool-row{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:16px;margin-bottom:16px}
.tool-item{background:var(--bg);border:1px solid var(--border);border-radius:14px;padding:16px}
.tool-title{font-size:14px;font-weight:600;color:var(--text-primary);margin-bottom:6px}
.tool-desc{font-size:12px;color:var(--text-secondary);line-height:1.5;margin-bottom:12px}
.danger-zone{background:rgba(255,71,87,.08);border:1px solid rgba(255,71,87,.35);border-radius:14px;padding:16px}
/* 模态 */
.modal-overlay{position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(15,23,42,.55);backdrop-filter:blur(4px);-webkit-backdrop-filter:blur(4px);display:flex;align-items:center;justify-content:center;z-index:1000;display:none;padding:20px}
.modal-overlay.show{display:flex;animation:fade .2s ease}
.modal-box{background:var(--glass-bg);backdrop-filter:blur(18px) saturate(160%);-webkit-backdrop-filter:blur(18px) saturate(160%);border:1px solid rgba(255,255,255,0.3);border-radius:20px;padding:24px;width:90%;max-width:420px;box-shadow:var(--shadow-lg)}
.modal-box h3{margin:0 0 18px;color:var(--text-primary)}
.form-group{margin-bottom:14px}
.form-group label{display:block;margin-bottom:6px;font-size:13px;font-weight:600;color:var(--text-secondary)}
.form-group input,.form-group select{width:100%;padding:10px 12px;border:1px solid var(--border);border-radius:10px;font-size:14px;background:var(--bg);color:var(--text-primary);box-sizing:border-box}
.btn-row{display:flex;gap:8px;justify-content:flex-end;margin-top:18px}
.btn-cancel{padding:9px 20px;border:1px solid var(--border);border-radius:10px;background:var(--bg);color:var(--text-primary);cursor:pointer}
.btn-confirm{padding:9px 20px;border:none;border-radius:10px;background:var(--accent);color:#fff;cursor:pointer;font-weight:600}
@keyframes fade{from{opacity:0}to{opacity:1}}
.event-admin-row{padding:12px 13px;border-radius:12px;background:var(--bg);border:1px solid var(--border);margin-bottom:10px}
.event-admin-head{display:flex;align-items:center;justify-content:space-between;margin-bottom:8px;font-size:13.5px}
.event-admin-head span{font-size:11px;color:var(--text-secondary);background:var(--bg-hover);padding:2px 8px;border-radius:999px}
.event-admin-row input[type=text],.event-admin-row input[type=number],.form-inline select,.form-inline input{padding:7px 9px;border-radius:9px;border:1px solid var(--border);font-size:12.5px;background:var(--bg);color:var(--text-primary)}
.tiny-empty{text-align:center;font-size:12px;color:var(--text-secondary);padding:12px}
/* build v 存储管理 */
.st-totals{display:grid;grid-template-columns:repeat(auto-fit,minmax(120px,1fr));gap:10px;margin-bottom:14px}
.st-totals > div{background:rgba(255,255,255,.06);border:1px solid var(--border);border-radius:14px;padding:10px 12px;display:flex;flex-direction:column;gap:2px}
.st-totals b{font-size:16px;color:var(--text-primary);line-height:1.2;word-break:break-all}
.st-totals span{font-size:11px;color:var(--text-secondary)}
.st-root-card{background:rgba(255,255,255,.04);border:1px solid var(--border);border-radius:18px;padding:14px;margin-bottom:14px}
.st-root-head{display:flex;align-items:center;gap:10px;padding-bottom:10px;border-bottom:1px dashed var(--border);margin-bottom:10px}
.st-root-head b{display:block;font-size:15px;color:var(--text-primary)}
.st-root-head i{font-style:normal;font-size:11.5px;color:var(--text-secondary)}
.st-root-sec{margin-bottom:14px}
.st-root-sec:last-child{margin-bottom:0}
.st-sec-title{display:flex;align-items:center;gap:6px;font-size:12.5px;font-weight:700;color:var(--text-primary);margin-bottom:8px}
.st-sec-title em{font-style:normal;font-size:11px;font-weight:600;color:var(--text-secondary);background:rgba(255,255,255,.08);border-radius:99px;padding:1px 7px}
.st-ico{width:28px;height:28px;border-radius:9px;display:inline-flex;align-items:center;justify-content:center;background:rgba(255,255,255,.08);font-size:14px;flex-shrink:0}
.st-ico.big{width:38px;height:38px;border-radius:12px;font-size:20px}
.st-room{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;background:rgba(255,255,255,.045);border:1px solid var(--border);border-radius:12px;padding:8px 10px;margin-bottom:6px}
.st-room-main{display:flex;align-items:center;gap:8px;min-width:0;flex:1}
.st-room-info{min-width:0}
.st-room-info b{display:block;font-size:12.5px;color:var(--text-primary);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:min(58vw,520px)}
.st-room-info i{display:block;font-style:normal;font-size:11px;color:var(--text-secondary);margin-top:2px;line-height:1.4;word-break:break-word}
.st-tag{font-style:normal;font-size:10px;font-weight:600;color:#93c5fd;background:rgba(96,165,250,.14);border-radius:6px;padding:1px 6px;margin-left:4px}
.st-ops{display:flex;gap:6px;flex-shrink:0;flex-wrap:wrap}
.st-server{background:rgba(255,255,255,.035);border:1px solid var(--border);border-radius:14px;padding:8px 10px;margin-bottom:8px}
.st-server summary{display:flex;align-items:center;gap:8px;cursor:pointer;list-style:none}
.st-server summary::-webkit-details-marker{display:none}
.st-srv-name{min-width:0}
.st-srv-name b{display:block;font-size:13px;color:var(--text-primary)}
.st-srv-name i{display:block;font-style:normal;font-size:11px;color:var(--text-secondary);line-height:1.5;word-break:break-word}
.st-channels{margin-top:8px;padding-left:6px;border-left:2px solid rgba(99,102,241,.35)}
.st-com{background:rgba(255,255,255,.035);border:1px solid var(--border);border-radius:14px;padding:8px 10px;margin-bottom:8px}
.st-com summary{display:flex;align-items:center;gap:8px;cursor:pointer;list-style:none}
.st-com summary::-webkit-details-marker{display:none}
.st-com-body{margin-top:8px;padding-left:8px;border-left:2px solid rgba(251,191,36,.35)}
.st-empty{font-size:11.5px;color:var(--text-secondary);padding:6px 8px;opacity:.8}
.st-badge{font-size:11px;font-weight:600;color:var(--text-secondary);background:rgba(255,255,255,.07);border-radius:99px;padding:2px 8px;flex-shrink:0}
.st-badge.on{color:#86efac;background:rgba(34,197,94,.14)}
.st-files{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.st-file{font-size:11.5px;color:var(--text-secondary);background:rgba(255,255,255,.05);border:1px solid var(--border);border-radius:99px;padding:4px 10px}
.st-file b{color:var(--text-primary);font-weight:600}
@media (max-width:640px){.st-room-info b{max-width:70vw}.st-ops{width:100%}.st-ops .btn-sm{flex:1;justify-content:center}}

/* ===== build x：管理面板高级感精修 ===== */
body.page-gradient{background-attachment:fixed}
body.page-gradient::before{content:"";position:fixed;inset:0;pointer-events:none;background:radial-gradient(900px 500px at 12% -8%,rgba(99,102,241,.22),transparent 60%),radial-gradient(800px 480px at 92% 4%,rgba(34,211,238,.15),transparent 58%);z-index:0}
.admin-layout{position:relative;z-index:1;max-width:1240px;padding:26px 24px 48px}
.admin-header{margin-bottom:18px;padding:16px 20px;border-radius:20px;background:var(--glass-bg);backdrop-filter:blur(20px) saturate(160%);-webkit-backdrop-filter:blur(20px) saturate(160%);border:1px solid rgba(255,255,255,.22);box-shadow:var(--shadow-lg)}
.admin-header h1{font-size:21px;letter-spacing:.2px}
.admin-header h1::after{content:"ChatLite Console";font-size:10px;letter-spacing:1.4px;font-weight:700;opacity:.5;margin-left:8px;text-transform:uppercase}
.admin-header .nav a,.admin-header .nav button{border-radius:11px;padding:8px 14px;font-size:12.5px;transition:all .18s}
.admin-header .nav a:hover,.admin-header .nav button:hover{transform:translateY(-1px);border-color:color-mix(in srgb,var(--accent) 45%,var(--border))}
.stats-grid{gap:12px;margin-bottom:18px}
.stat-card{border-radius:16px;padding:14px 16px;background:linear-gradient(160deg,rgba(255,255,255,.10),rgba(255,255,255,.03));border:1px solid rgba(255,255,255,.16);box-shadow:0 8px 26px rgba(0,0,0,.14);transition:transform .18s,box-shadow .18s}
.stat-card:hover{transform:translateY(-2px);box-shadow:0 14px 32px rgba(0,0,0,.2)}
.stat-icon{width:42px;height:42px;border-radius:12px;font-size:19px}
.stat-num{font-size:23px}
.tab-bar{position:sticky;top:10px;z-index:30;display:flex;gap:4px;margin-bottom:18px;padding:6px;border-radius:16px;background:rgba(15,23,42,.55);backdrop-filter:blur(18px) saturate(170%);-webkit-backdrop-filter:blur(18px) saturate(170%);border:1px solid rgba(255,255,255,.14);box-shadow:0 10px 28px rgba(0,0,0,.18);flex-wrap:wrap}
.tab-btn{padding:8px 14px;border-radius:11px;font-size:12.5px;font-weight:600;border:none;transition:all .16s;white-space:nowrap}
.tab-btn:hover:not(.active){background:rgba(255,255,255,.07);color:var(--text-primary)}
.tab-btn.active{background:linear-gradient(135deg,var(--accent),color-mix(in srgb,var(--accent) 62%,#8b5cf6));color:#fff;border-bottom:none;box-shadow:0 6px 18px color-mix(in srgb,var(--accent) 34%,transparent)}
.panel-card{border-radius:18px;padding:20px;background:linear-gradient(165deg,rgba(255,255,255,.085),rgba(255,255,255,.025));border:1px solid rgba(255,255,255,.15);box-shadow:0 10px 30px rgba(0,0,0,.14);margin-bottom:16px}
.panel-card h3{font-size:15px;letter-spacing:.1px}
.panel-head{padding-bottom:12px;border-bottom:1px solid rgba(255,255,255,.08)}
.admin-table th{font-size:11px;letter-spacing:.5px;text-transform:uppercase;opacity:.78}
.admin-table tr{transition:background .15s}
.admin-table tbody tr:hover{background:rgba(255,255,255,.035)}
.btn-sm{border-radius:9px;padding:6px 12px;font-weight:600;transition:all .15s}
.btn-sm:hover{transform:translateY(-1px)}
.btn-sm.primary{background:linear-gradient(135deg,var(--accent),color-mix(in srgb,var(--accent) 65%,#8b5cf6));box-shadow:0 5px 14px color-mix(in srgb,var(--accent) 28%,transparent)}
.form-inline input,.form-inline select{border-radius:10px;background:rgba(0,0,0,.16)}
/* 主服务器面板 */
.main-hero{display:flex;gap:18px;align-items:flex-start;padding:22px;border-radius:22px;margin-bottom:16px;background:radial-gradient(700px 260px at 8% 0%,rgba(129,140,248,.30),transparent 64%),linear-gradient(150deg,rgba(255,255,255,.10),rgba(255,255,255,.025));border:1px solid rgba(255,255,255,.18);box-shadow:0 16px 40px rgba(0,0,0,.18);position:relative;overflow:hidden}
.main-hero::after{content:"";position:absolute;right:-70px;top:-80px;width:260px;height:260px;border-radius:50%;background:radial-gradient(circle,rgba(129,140,248,.24),transparent 66%);pointer-events:none}
.mh-icon{width:62px;height:62px;border-radius:18px;display:flex;align-items:center;justify-content:center;font-size:30px;background:linear-gradient(145deg,rgba(129,140,248,.42),rgba(99,102,241,.16));border:1px solid rgba(255,255,255,.24);flex-shrink:0;box-shadow:inset 0 1px 0 rgba(255,255,255,.22)}
.mh-body{min-width:0}
.mh-kicker{font-size:10px;letter-spacing:1.6px;font-weight:800;color:#a5b4fc;margin-bottom:4px}
.mh-body h2{margin:0 0 6px;font-size:21px;letter-spacing:.2px}
.mh-body p{margin:0 0 10px;font-size:12.5px;line-height:1.7;color:var(--text-secondary);max-width:76ch}
.mh-chips{display:flex;gap:6px;flex-wrap:wrap}
.mh-chips span{font-size:10.5px;font-weight:600;padding:4px 9px;border-radius:99px;background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.14);color:var(--text-secondary)}
.ms-grid{display:grid;grid-template-columns:minmax(0,1.05fr) minmax(0,.95fr);gap:16px}
.ms-card{margin-bottom:0}
.ms-form{display:flex;flex-direction:column;gap:12px}
.ms-form label{display:flex;flex-direction:column;gap:5px;font-size:12.5px;font-weight:600;color:var(--text-primary)}
.ms-form label span{font-size:11.5px;color:var(--text-secondary);font-weight:600}
.ms-form input[type=text],.ms-form input[type=number]{width:100%;box-sizing:border-box;padding:10px 12px;border-radius:11px;border:1px solid rgba(255,255,255,.15);background:rgba(0,0,0,.18);color:var(--text-primary);font-size:13.5px;outline:none;transition:border-color .15s,box-shadow .15s}
.ms-form input:focus{border-color:var(--accent);box-shadow:0 0 0 3px color-mix(in srgb,var(--accent) 22%,transparent)}
.ms-form label i{font-style:normal;font-size:10.5px;font-weight:400;color:var(--text-secondary);opacity:.78;line-height:1.45}
.ms-form-actions{display:flex;align-items:center;gap:10px;margin-top:2px;flex-wrap:wrap}
#msSaveHint{font-size:11.5px;color:var(--success)}
.ms-top-row{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:8px 10px;border-radius:10px;background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.07);margin-bottom:6px;font-size:12.5px}
.ms-top-row b{font-weight:600}.ms-top-row em{font-style:normal;color:var(--text-secondary);font-size:11px}.ms-top-row span{font-weight:700;color:#a5b4fc}
@media (max-width:820px){.ms-grid{grid-template-columns:1fr}.main-hero{flex-direction:column;gap:12px;padding:18px}.admin-layout{padding:16px 12px 36px}.tab-bar{top:4px}.tab-btn{padding:7px 10px;font-size:11.5px}}
</style>
</head>
<body class="page-gradient">
<div class="admin-layout">
  <div class="admin-header">
    <h1>⚙️ 管理面板 <span style="font-size:11px;font-weight:700;padding:3px 9px;border-radius:99px;background:rgba(255,255,255,.10);border:1px solid rgba(255,255,255,.18);color:<?php echo $isSuper ? '#f9a8d4' : '#93c5fd'; ?>"><?php echo $isSuper ? '超级管理员 · 全部权限' : '管理员 · 非破坏性管理'; ?></span></h1>
    <div class="nav">
      <a href="index.php">← 返回聊天</a>
      <select id="adminTheme" onchange="switchTheme(this.value)" style="padding:8px 10px;border-radius:10px;border:1px solid var(--border);font-size:12px;background:var(--bg);color:var(--text-primary)">
        <option value="default">🎨 默认</option><option value="dark">🌙 暗黑</option><option value="warm">☀️ 暖色</option>
        <option value="nature">🌿 自然</option><option value="ocean">🌊 海洋</option><option value="sunset">🌅 日落</option>
      </select>
    </div>
  </div>

  <!-- 仪表盘 -->
  <div class="stats-grid" id="statsGrid">
    <div class="stat-card"><div class="stat-icon" style="background:rgba(34,211,238,.18)">👥</div><div class="stat-body"><div class="stat-num" data-k="user_count">-</div><div class="stat-label">用户总数</div></div></div>
    <div class="stat-card"><div class="stat-icon" style="background:rgba(129,140,248,.18)">💬</div><div class="stat-body"><div class="stat-num" data-k="msg_count">-</div><div class="stat-label">消息总数</div></div></div>
    <div class="stat-card"><div class="stat-icon" style="background:rgba(126,237,159,.18)">📅</div><div class="stat-body"><div class="stat-num" data-k="today_msg">-</div><div class="stat-label">今日消息</div></div></div>
    <div class="stat-card"><div class="stat-icon" style="background:rgba(255,166,2,.18)">🏠</div><div class="stat-body"><div class="stat-num" data-k="room_count">-</div><div class="stat-label">房间数</div></div></div>
    <div class="stat-card"><div class="stat-icon" style="background:rgba(255,71,87,.18)">🚫</div><div class="stat-body"><div class="stat-num" data-k="banned_count">-</div><div class="stat-label">禁用用户</div></div></div>
    <div class="stat-card"><div class="stat-icon" style="background:rgba(255,255,255,.18)">💾</div><div class="stat-body"><div class="stat-num" data-k="data_size">-</div><div class="stat-label">数据占用</div></div></div>
  </div>

  <div class="tab-bar">
    <button class="tab-btn active" onclick="switchTab('main', this)">🏛️ 主服务器</button>
    <button class="tab-btn" onclick="switchTab('users', this)">👥 用户管理</button>
    <button class="tab-btn" onclick="switchTab('rooms', this)">🏠 房间管理</button>
    <button class="tab-btn" onclick="switchTab('logs', this)">📋 登录日志</button>
    <button class="tab-btn" onclick="switchTab('economy', this)">🪙 金币 / 活动</button>
    <button class="tab-btn" onclick="switchTab('storage', this)">💾 存储管理</button>
    <button class="tab-btn" onclick="switchTab('tools', this)">🔧 系统工具</button>
    <button class="tab-btn" onclick="switchTab('about', this)">ℹ️ 关于系统</button>
  </div>

  <!-- ===== build x：主服务器（不可删除 / 大厅限流与自动清理） ===== -->
  <div class="tab-content active" id="tab-main">
    <div class="main-hero">
      <div class="mh-icon">🏛️</div>
      <div class="mh-body">
        <div class="mh-kicker">PLATFORM ROOT · 不可删除</div>
        <h2 id="msNameDisplay">ChatLite 主服务器</h2>
        <p>整个网站的最顶层：官方大厅 + 所有用户社区 / 服务器 / 群聊都放在这里。官方大厅固定在里面，任何人都不能删除；用户之间的私信不走这里。</p>
        <div class="mh-chips"><span>🔒 主服务器不可删除</span><span>🏠 官方大厅不可删除</span><span>🧹 大厅自动清理可在下方配置</span></div>
      </div>
    </div>
    <div class="ms-grid">
      <div class="panel-card ms-card">
        <div class="panel-head"><h3>📊 大厅运行状态</h3><button class="btn-sm" onclick="loadMainServer()">⟳ 刷新</button></div>
        <div id="mainServerStats" class="st-totals"><div><b>—</b><span>加载中</span></div></div>
        <div class="section-title" style="margin-top:14px">今日大厅发言排行</div>
        <div id="mainServerTop"><div class="tiny-empty">加载中...</div></div>
      </div>
      <div class="panel-card ms-card">
        <div class="panel-head"><h3>⚙️ 大厅规则</h3></div>
        <div class="ms-form">
          <label><span>主服务器名称</span><input type="text" id="msName" maxlength="30" placeholder="ChatLite 主服务器"></label>
          <label><span>每人每日大厅发言上限</span><input type="number" id="msDaily" min="0" max="1000" step="1"><i>0 = 不限制；管理员 / 超管不受限制</i></label>
          <label><span>大厅最多保留消息条数</span><input type="number" id="msMaxMsg" min="0" max="50000" step="50"><i>超出后自动删除最早的大厅消息；0 = 不按条数裁剪</i></label>
          <label><span>大厅消息体积上限（MB）</span><input type="number" id="msMaxMb" min="0" max="200" step="0.1"><i>超出后自动删除最早的大厅消息；0 = 不按体积裁剪</i></label>
          <div class="ms-form-actions">
            <button class="btn-sm primary" onclick="saveMainServer()">💾 保存主服务器设置</button>
            <span id="msSaveHint"></span>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- 用户管理 -->
  <div class="tab-content" id="tab-users">
    <div class="panel-card">
      <div class="panel-head">
        <h3>👥 用户列表 <span style="font-size:12px;color:var(--text-secondary);font-weight:400">（<?php echo $isSuper ? '超级管理员可执行全部操作' : '管理员可禁用/启用用户、创建普通用户、发放或扣除积分'; ?>）</span></h3>
        <button class="btn-sm primary" onclick="openCreateUser()">＋ 创建用户</button>
      </div>
      <?php if (!$isSuper): ?>
      <div class="tool-desc" style="background:rgba(96,165,250,.10);border:1px solid rgba(96,165,250,.28);border-radius:12px;padding:10px 12px;margin-bottom:12px">
        🛡️ 当前为<b>管理员</b>：可使用所有非破坏性管理功能（用户积分/账号状态、房间与公告、主服务器规则、活动、存储查看、导出等）；<b>修改角色、删除用户、清空/删除消息或房间、删除节日文件、导入覆盖、清空全站数据</b>仅<b>超级管理员</b>可用。
      </div>
      <?php endif; ?>
      <table class="admin-table users-table">
        <thead><tr><th>头像</th><th>昵称</th><th>编码</th><th>邮箱</th><th>角色</th><th>金币</th><th>状态</th><th>注册时间</th><th>操作</th></tr></thead>
        <tbody id="userTableBody"><tr><td colspan="9" style="text-align:center;color:var(--text-secondary)">加载中...</td></tr></tbody>
      </table>
    </div>
  </div>

  <!-- 房间管理 -->
  <div class="tab-content" id="tab-rooms">
    <div class="panel-card">
      <h3>🏠 房间管理</h3>
      <div class="form-inline" style="margin-bottom:16px">
        <input type="text" id="newRoomName" placeholder="新房间名称" maxlength="20">
        <input type="text" id="newRoomPwd" class="pwd" placeholder="访问密码（可选，留空则公开）" maxlength="30">
        <button class="btn-sm primary" onclick="addRoom()">＋ 创建房间</button>
      </div>
      <table class="admin-table">
        <thead><tr><th>房间名</th><th>ID</th><th>状态</th><th>创建时间</th><th>操作</th></tr></thead>
        <tbody id="roomTableBody"><tr><td colspan="5" style="text-align:center;color:var(--text-secondary)">加载中...</td></tr></tbody>
      </table>
    </div>

    <!-- 群公告管理 -->
    <div class="panel-card">
      <h3>📢 群公告</h3>
      <p style="font-size:12.5px;color:var(--text-secondary);margin:0 0 12px">选择一个房间，输入或修改公告内容，会员在该房间聊天页可见。</p>
      <div class="form-inline" style="margin-bottom:12px">
        <select id="noticeRoomSelect" style="padding:8px 10px;border-radius:10px;border:1px solid var(--border);font-size:13px;background:var(--bg);color:var(--text-primary)"></select>
        <input type="text" id="noticeContent" placeholder="公告内容（500 字以内，留空清除）" maxlength="500" style="flex:1">
        <button class="btn-sm primary" onclick="setNotice()">💾 保存公告</button>
      </div>
      <div id="noticeCurrent" style="font-size:12px;color:var(--text-secondary);line-height:1.5"></div>
    </div>
  </div>

  <!-- 登录日志 -->
  <div class="tab-content" id="tab-logs">
    <div class="panel-card">
      <div class="panel-head">
        <h3><span>📋 最近登录日志（<span id="logCountLabel">10</span> 条）</span></h3>
        <select id="logLimitSelect" class="role-select" onchange="changeLogLimit()" title="显示条数">
          <option value="10">显示 10 条</option>
          <option value="20">显示 20 条</option>
          <option value="30">显示 30 条</option>
          <option value="40">显示 40 条</option>
          <option value="50">显示 50 条</option>
        </select>
      </div>
      <table class="admin-table logs-table">
        <thead><tr><th>用户</th><th>时间</th><th>IP</th></tr></thead>
        <tbody id="logTableBody"><tr><td colspan="3" style="text-align:center;color:var(--text-secondary)">加载中...</td></tr></tbody>
      </table>
    </div>
  </div>

  <!-- 金币 / 节日活动 -->
  <div class="tab-content" id="tab-economy">
    <div class="panel-card">
      <h3>🪙 发放 / 扣除金币</h3>
      <p style="font-size:12.5px;color:var(--text-secondary);margin:0 0 12px">可给用户发放金币，也可以扣除指定数量金币；发放/扣除记录都会计入用户金币账单，扣除不会让余额变成负数。</p>
      <div class="form-inline" style="margin-bottom:12px;flex-wrap:wrap">
        <select id="grantUserSelect" style="padding:8px 10px;border-radius:10px;border:1px solid var(--border);font-size:13px;background:var(--bg);color:var(--text-primary);min-width:170px"></select>
        <select id="grantMode" style="padding:8px 10px;border-radius:10px;border:1px solid var(--border);font-size:13px;background:var(--bg);color:var(--text-primary)">
          <option value="1">🎁 发放</option>
          <option value="-1">➖ 扣除</option>
        </select>
        <input type="number" id="grantAmount" min="1" max="100000" placeholder="金币数量" style="width:120px">
        <input type="text" id="grantReason" maxlength="40" placeholder="理由（如：活动奖励 / 违规扣除）" style="flex:1;min-width:170px">
        <button class="btn-sm primary" onclick="adminGrantCoins()">执行</button>
      </div>
      <div id="grantResult" style="font-size:12.5px;color:var(--text-secondary);margin-bottom:8px"></div>
      <table class="admin-table">
        <thead><tr><th>用户</th><th>编码</th><th>角色</th><th>金币</th><th>连续签到</th><th>VIP 至</th></tr></thead>
        <tbody id="econTableBody"><tr><td colspan="6" style="text-align:center;color:var(--text-secondary)">加载中...</td></tr></tbody>
      </table>
    </div>
    <div class="panel-card">
      <h3>🎪 文件节日特效（一个节日 = 一个 HTML 文件）</h3>
      <p style="font-size:12.5px;color:var(--text-secondary);margin:0 0 12px;line-height:1.7">
        把写好的节日 HTML 文件放进服务器的 <code>festivals/</code> 目录，或在下面直接上传：<b>文件在 → 到时间自动出现特效；删掉文件 → 自动恢复普通</b>，不用改代码、不用重新部署。<br>
        文件头部写一段 <code>&lt;!-- chatlite-festival { ... } --&gt;</code> 元数据（格式见 <code>festivals/README.md</code> 和自带的 <code>christmas.html</code>）。首页圣诞树就是 <code>festivals/christmas.html</code>。
      </p>
      <div class="form-inline" style="flex-wrap:wrap;margin-bottom:12px">
        <input type="file" id="festivalUploadInput" accept=".html,.htm,text/html" style="font-size:12px;flex:1;min-width:200px">
        <button class="btn-sm primary" onclick="adminUploadFestival()">⬆️ 上传节日文件</button>
        <span id="festivalUploadMsg" style="font-size:12px;color:var(--text-secondary)"></span>
      </div>
      <div id="festivalAdminList"><div class="tiny-empty">加载中...</div></div>
    </div>
    <div class="panel-card">
      <h3>🎮 内置活动时间（游戏限免等）</h3>
      <p style="font-size:12.5px;color:var(--text-secondary);margin:0 0 12px">按开始/结束时间自动生效，不需要重新部署；游戏限免活动期间所有小游戏免费。</p>
      <div id="eventsAdminList"><div class="tiny-empty">加载中...</div></div>
    </div>
  </div>

  <!-- 存储管理 -->
  <div class="tab-content" id="tab-storage">
    <div class="panel-card">
      <div class="panel-head">
        <h3>💾 服务器存储分级管理</h3>
        <button class="btn-sm primary" onclick="loadStorageAdmin()">⟳ 刷新</button>
      </div>
      <p style="font-size:12.5px;color:var(--text-secondary);margin:0 0 14px;line-height:1.7">
        层级：<b>ChatLite 主服务器（含系统大厅）</b> → <b>用户社区 / 直接用户服务器</b> → <b>服务器频道（群聊）</b> / <b>主服务器下的用户群聊</b>。每个服务器可以建多个频道；可以按房间清理消息或删除普通群聊。
      </p>
      <div id="storageRoot"><div class="tiny-empty">加载中...</div></div>
    </div>
  </div>

  <!-- 系统工具 -->
  <div class="tab-content" id="tab-tools">
    <div class="panel-card">
      <h3>🔧 数据迁移 / 维护</h3>
      <div class="tool-row">
        <div class="tool-item">
          <div class="tool-title">⬇️ 导出数据</div>
          <div class="tool-desc">将用户、房间、消息、日志打包成一个 JSON 文件，方便迁移到其它服务器。</div>
          <a class="btn-sm primary" href="api/admin.php?action=export">下载备份</a>
        </div>
        <?php if ($isSuper): ?>
        <div class="tool-item">
          <div class="tool-title">⬆️ 导入数据</div>
          <div class="tool-desc">从备份 JSON 恢复数据（将覆盖当前所有数据）。</div>
          <input type="file" id="importFile" accept="application/json,.json" style="font-size:12px;margin-bottom:10px;width:100%">
          <button class="btn-sm primary" onclick="importData()">选择文件并导入</button>
        </div>
        <?php else: ?>
        <div class="tool-item">
          <div class="tool-title">⬆️ 导入数据 🔒</div>
          <div class="tool-desc">导入会覆盖当前所有数据，属于破坏性操作，仅超级管理员可用。</div>
        </div>
        <?php endif; ?>
      </div>
      <div class="tool-row">
        <div class="tool-item">
          <div class="tool-title">🧹 清理过期临时文件</div>
          <div class="tool-desc">聊天图片与语音消息默认 6 小时后自动删除。可在此手动立即清理一次。</div>
          <button class="btn-sm primary" onclick="runCleanup()">立即清理</button>
        </div>
      </div>
      <?php if ($isSuper): ?>
      <div class="danger-zone">
        <div class="tool-title" style="color:var(--danger)">⚠️ 危险区域</div>
        <div class="tool-desc">清空网站全部数据（用户、房间、消息、日志），操作不可撤销，需要反复确认。清空后会重建默认管理员 ADMIN001。</div>
        <button class="btn-sm danger" onclick="clearAll()">🗑️ 清空所有数据</button>
      </div>
      <?php else: ?>
      <div class="tool-item">
        <div class="tool-title">🔒 危险区域</div>
        <div class="tool-desc">清空全站数据仅超级管理员可用。</div>
      </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- 关于系统 -->
  <div class="tab-content" id="tab-about">
    <div class="panel-card" style="text-align:center;padding:36px 22px 28px">
      <img id="adminThemeLogo" class="js-theme-logo" src="assets/icons/bird-default.png?v=20261220u" alt="ChatLite Logo"
           onerror="this.onerror=null;this.src='assets/logo.jpg';"
           style="width:140px;height:140px;border-radius:32px;object-fit:cover;
                  box-shadow:0 14px 40px rgba(20,30,60,.18);
                  background:linear-gradient(135deg,#5a8cff,#7ed3ff);">
      <div style="margin-top:14px;font-size:24px;font-weight:800;letter-spacing:.5px">ChatLite</div>
      <div style="margin-top:4px;font-size:12.5px;color:var(--text-secondary)">轻量聊天室 · 清新聊天</div>
      <div style="margin-top:14px;display:inline-flex;align-items:center;gap:8px;
                  background:var(--accent-light);color:var(--accent);
                  padding:6px 14px;border-radius:99px;font-size:13px;font-weight:700">
        🐦 v2026.12.21 <span style="opacity:.5">·</span> build 20261221z7
      </div>
      <div style="margin-top:18px;font-size:12.5px;color:var(--text-secondary);line-height:1.85;max-width:520px;margin-left:auto;margin-right:auto">
        ChatLite 是一款零数据库、轻量级的 PWA 即时通讯系统，<br>
        支持公开大厅/加密房间/联机游戏/朋友圈/收藏/文件快传，<br>
        单机或低成本 PHP 主机即可部署，所有数据保存在 JSON 文件。
      </div>
    </div>

    <div class="panel-card">
      <h3>🖥️ 客户端与运行环境</h3>
      <table id="clientInfoTable">
        <tbody>
          <tr><th style="width:140px">当前用户</th><td><?php echo htmlspecialchars($user['name']); ?> <span style="color:var(--text-secondary)">（ID: <?php echo htmlspecialchars($user['id']); ?>）</span></td></tr>
          <tr><th>浏览器</th><td id="ci-ua">—</td></tr>
          <tr><th>屏幕</th><td id="ci-screen">—</td></tr>
          <tr><th>网络</th><td id="ci-net">—</td></tr>
          <tr><th>PWA 状态</th><td id="ci-pwa">—</td></tr>
          <tr><th>通知权限</th><td id="ci-notify">—</td></tr>
          <tr><th>SW 版本</th><td id="ci-sw">—</td></tr>
        </tbody>
      </table>
      <script>
        (function(){
          const ua=navigator.userAgent;
          let br='未知';
          if(/Edg\//.test(ua)) br='Microsoft Edge';
          else if(/Chrome\//.test(ua)) br='Google Chrome';
          else if(/Firefox\//.test(ua)) br='Mozilla Firefox';
          else if(/Safari\//.test(ua)&&!/Chrome/.test(ua)) br='Apple Safari';
          else if(/MicroMessenger/i.test(ua)) br='微信内置';
          const os=/Windows/.test(ua)?'Windows':(/Mac/.test(ua)?'macOS':(/Android/.test(ua)?'Android':(/iPhone|iPad|iPod/.test(ua)?'iOS':'其它')));
          document.getElementById('ci-ua').textContent=br+' · '+os;
          document.getElementById('ci-screen').textContent=screen.width+'×'+screen.height+'（视口 '+window.innerWidth+'×'+window.innerHeight+'，DPR '+window.devicePixelRatio+'）';
          const conn=navigator.connection||navigator.mozConnection||navigator.webkitConnection;
          document.getElementById('ci-net').textContent=conn?(conn.effectiveType||'?')+' · 下行 '+(conn.downlink||'?')+'Mbps':'navigator.connection 不可用';
          document.getElementById('ci-pwa').textContent=('standalone' in navigator&&(navigator.standalone||window.matchMedia('(display-mode:standalone)').matches))?'已安装为 PWA':'浏览器中运行';
          document.getElementById('ci-notify').textContent='Notification.permission='+(Notification&&Notification.permission||'不支持');
          if('serviceWorker' in navigator){
            navigator.serviceWorker.getRegistration().then(r=>{
              document.getElementById('ci-sw').textContent=r?(r.active?'已激活 ('+r.scope+')':'已注册,激活中'):'未注册';
            });
          }else{
            document.getElementById('ci-sw').textContent='不支持';
          }
        })();
      </script>
    </div>

    <div class="panel-card">
      <h3>🔗 快捷入口</h3>
      <div class="tool-row">
        <div class="tool-item">
          <div class="tool-title">💬 回到聊天</div>
          <div class="tool-desc">返回主界面继续聊天 / 玩游戏 / 发朋友圈。</div>
          <a class="btn-sm primary" href="index.php">打开 ChatLite</a>
        </div>
        <div class="tool-item">
          <div class="tool-title">⭐ 我的收藏</div>
          <div class="tool-desc">查看已收藏的消息、文件、图片、语音。</div>
          <a class="btn-sm primary" href="favorites.html?v=20261220u" target="_blank">打开收藏页</a>
        </div>
        <div class="tool-item">
          <div class="tool-title">📖 朋友圈</div>
          <div class="tool-desc">看好友动态、点赞、评论。</div>
          <a class="btn-sm primary" href="moments.html" target="_blank">打开朋友圈</a>
        </div>
        <div class="tool-item">
          <div class="tool-title">👥 好友</div>
          <div class="tool-desc">添加好友、查看申请、好友列表。</div>
          <a class="btn-sm primary" href="friends.html" target="_blank">打开好友页</a>
        </div>
      </div>
    </div>

    <div class="panel-card">
      <h3>📜 版本历史</h3>
      <ul style="margin:0;padding-left:22px;line-height:1.95;font-size:13px;color:var(--text-primary)">
        <li><b>v2026.12.21 build z7</b> · 红包改为使用金币余额：发红包前展示当前余额并二次确认，确认后自动扣除对应金币；领取红包的金币自动存入领取人余额（旧版红包保持兼容显示）</li>
    <li><b>v2026.12.21 build z6</b> · 调整权限边界：管理员可做所有非破坏性管理（积分/用户状态/房间公告/主服务器规则/活动/存储查看/导出等），仅修改角色、删除用户、清空/删除房间消息、删除节日文件、导入覆盖、清空全站数据保留给超级管理员</li>
    <li><b>v2026.12.21 build z5</b> · 管理员/超级管理员权限分层：管理员只能管理版主及以下用户的账号状态与积分（新增发放/扣除指定积分），改角色、删除用户和房间/活动/存储/导入导出等系统操作仅超级管理员可用；后台按身份只显示有权使用的标签页</li>
    <li><b>v2026.12.21 build z4</b> · 点小鸟/ChatLite 回主页（横幅 + 社区 + 服务器广场）；主页圣诞许愿树卡片（取消悬浮按钮和自动弹窗）；游戏中心增加限免横幅；新增「我的」管理页（我的服务器 / 我的群聊 / 社区）；群主可在群详情或「我的」里换群聊头像；侧栏重新分区美化，主题设置移出服务器页</li>
    <li><b>v2026.12.21 build z3</b> · 积分系统独立成「积分中心」整页：概览 / 每日任务 / 积分商店 / 收支明细四个标签页，不再和签到、商店弹层混在一起；左侧功能栏与最左导航栏均增加直接入口，统一文案为「积分」</li>
    <li><b>v2026.12.21 build y</b> · 圣诞许愿树重做为全屏主舞台：按照片重绘大圣诞树插画，祝福纸条直接挂在树枝上，每天首次打开自动展示一次，收起后可从右下角「圣诞许愿树」随时再开；左栏人性化精简：常用工具收进「更多功能」、烟火气卡片压缩、文案改直白（当前位置/正在看/好友私聊），新增「❓ 一分钟看懂 ChatLite」新手指引</li>
        <li><b>v2026.12.21 build x</b> · 层级重构：主服务器（不可删）→ 大厅（不可删，每人每日发言上限 + 条数/体积自动清理，后台可调）→ 社区/服务器 → 群聊（可隶属多个父级）→ 用户私信；左栏分区为 父级切换 / 用户 / 服务器 / 系统功能 / 常用群聊 / 通知；每个群聊标注所属父级；群主可改归属、清空/删除群聊；查找聊天记录升级为微信式多条件筛选（类型/发送人/日期）；VIP·版主可建社区，身份阶梯定价（建群 60/40/30/0，建服 200/150/120/0），成长线自动升 VIP；公开界面隐藏归属人；管理后台新增主服务器面板并整体升级视觉</li>
        <li><b>v2026.12.21 build w</b> · 群聊界面精修：700~880px 中窄屏改为「左侧栏常驻 + 聊天/服务器广场等视图在右栏打开」，不再点开群聊就把侧栏挤掉；聊天背景图降为低调纹理，标题栏/输入框/消息区层次收紧，更像正经 IM</li>
        <li><b>v2026.12.20 build v</b> · 首页大圣诞树移入侧栏空白区（放节日文件即生效、删文件即恢复）；通知可单条删除/一键清空；侧栏恢复干净的三分页（群聊/私信/通知）+ 首页烟火气卡片；取消服务器创建数量限制（仅金币约束）；后台新增存储分级管理（主服务器→社区/服务器→频道/群聊→用户群聊）与节日文件上传/删除</li>
<li><b>v2026.12.20 build u</b> · 服务器与群聊彻底分开：左侧图标栏只放服务器，进入服务器后侧栏切换为频道列表，普通群聊/好友私信回到主页侧栏；AI 机器人新增 OpenClaw Gateway 一键预设</li>
<li><b>v2026.12.20 build t</b> · 平台化大版本：主页改为全站服务器广场 + 社区→服务器→频道层级；新增金币经济（注册100、每日签到10~30、任务、商店、建服200、游戏10/次、节假日限免）与后台金币发放；新增节日活动配置（圣诞许愿树自动上线、全站飘雪、树上挂祝福，无需重新部署）；新增小程序平台（iframe 沙箱 + SDK 金币桥接）；服务器可接 OpenAI 兼容 AI 机器人</li>
<li><b>v2026.12.20 build r</b> · 「我」页面替换为 Discord 式服务器中心（个人横幅/统计/快捷入口/我的服务器/主题与设置），旧「我」入口自动落到服务器中心；桌面端视图层保留左侧好友·私信栏，点左栏好友直接进私聊；六套主题各配一枚同色系小鸟图标（rail/顶栏/登录/后台同步切换）；全站视觉升级（主题渐变背景、玻璃顶栏、卡片高光、渐变按钮、聚焦光晕、细腻滚动条）</li>
<li><b>v2026.12.20 build q</b> · 管理后台「最近登录日志」条数可调（10/20/30/40/50，默认 10，本机记住选择）；用户/日志表格长邮箱与编码自动换行、卡片内横向滚动，修复文字露到卡片外；后台表格字段统一转义</li>
<li><b>v2026.12.20 build p</b> · 修复头部「⋯」菜单被消息遮挡（层级置顶）；新增 Discord 式「服务器」概念与服主管理面板（频道/成员/邀请码/解散）；新增 Open API v1（令牌/读写权限/限流/审计/CORS 白名单）；新增服务器频道访问控制与 IDOR 防护</li>
        <li><b>v2026.12.20 build o</b> · Discord 式侧栏：有新消息的房间/私信自动浮到最上面并弹出高亮动画，侧栏改为每 5 秒轮询，未读房间加粗白字</li>
        <li><b>v2026.12.20 build n</b> · 手机端聊天头部新增「⋯」更多菜单：语音/视频通话、主题、朋友圈、游戏中心、导出、成员、管理后台、退出全部收进三点菜单，手机端功能不再缺失</li>
        <li><b>v2026.12.20 build m</b> · 彻底去掉手机/窄屏遮挡：GitHub 悬浮球所有尺寸强制隐藏；窄屏隐藏消息悬停操作条（改用表情按钮/长按菜单），不再盖住消息文字</li>
        <li><b>v2026.12.20 build l</b> · ChatLite 顶栏箭头不再是摆设：点击展开应用菜单（复制邀请/我的收藏/当前房间设置/切换主题/刷新侧栏/返回聊天），箭头旋转+点外部/Esc收起</li>
        <li><b>v2026.12.20 build k</b> · 手机端输入工具栏优化：表情/图片/语音常驻，文件/位置/红包/投票/接龙/@/搜索收进「⋯」面板展开，修掉工具栏被截断与 GitHub 悬浮球遮挡</li>
        <li><b>v2026.12.20 build j</b> · 位置消息升级为地图卡片（高德/Google/必应一键打开+复制坐标）、我的收藏并入主应用视图（侧栏/发现/我 内直接打开，旧独立页统一跳回主应用）、旧好友/朋友圈/房间设置页全部收口到主应用</li>
        <li><b>v2026.12.20 build i</b> · QQ 群文件列表弹窗（房间内全部文件集中查看与下载）、关键词提醒（命中自定义关键词时免打扰也会弹通知）、撤回/右键“重新编辑”一键放回输入框</li>
        <li><b>v2026.12.20 build h</b> · 群待办（消息挂待办标记+成员完成名单与进度）、设备锁（4~6 位 PIN 应用锁，刷新/重开需解锁）、截屏提醒（PrintScreen / Ctrl+Shift+S 自动在群内发出截屏提示）</li>
        <li><b>v2026.12.20 build g</b> · QQ/微信文件传输（附件上传 20MB、文件卡片点击下载、敏感类型拦截与 24h 自动清理）、微信群接龙（多人报名+修改自己的条目）、每日群签到（连续/累计天数+今日排行+群内系统播报）</li>
        <li><b>v2026.12.20 build f</b> · QQ/微信群投票（单选/多选+实时结果条）、消息编辑（24 小时内、显示“已编辑”）、微信式置顶聊天与消息免打扰（侧栏排序/🔕 静默）、WhatsApp 语音条波形+倍速（1×/1.5×/2×）</li>
        <li><b>v2026.12.20 build e</b> · 融合 QQ/微信/WhatsApp 亮点：拼手气红包（可领取/查看手气榜）、拍一拍/戳一戳、置顶消息（顶部置顶栏+置顶列表+跳转原消息+自动同步）</li>
        <li><b>v2026.12.20 build d</b> · 贴近 Discord：消息悬停快捷操作条（引用回复 / 表情回应 / 更多）、引用回复引用条与原文跳转高亮、右键菜单深色统一、回复输入预览条</li>
        <li><b>v2026.12.20 build c</b> · 导出聊天记录新增「导出我的全部数据」：服务端一键打包账号资料、好友与申请、房间与消息、朋友圈及互动、收藏、通知、社区站点、自建游戏、通话记录、登录日志与相关上传文件（JSON 备份，排除密码哈希）</li>
        <li><b>v2026.12.20 build b</b> · 手机端左侧常驻竖向 Dock（朋友圈/游戏/社区/通讯录/我直达，移除底部四键） / 通知中心汇总好友申请、房间邀请、评论与通话/PWA 异常 / 朋友圈全员可见+评论自动通知 / 新建房间邀请卡片（图片/链接/通知好友） / 真实 WebRTC 语音视频通话+来电弹窗 / 游戏中心支持用户接入任意网址+内置接入文档</li>
        <li><b>v2026.12.20 build a</b> · 频道只保留左侧图标栏（手机端侧栏兜底） / 侧栏改为好友私信 + 通知 + 快捷工具 / 表情面板网格修复 / 登录限流提示剩余次数与等待时间 / 新增命令行解锁脚本</li>
        <li><b>v2026.12.20</b> · 哈希密码登录（浏览器 SHA-256 加盐摘要 + 服务端 bcrypt） / 自定义头像模式 / 朋友圈并入主界面 / GitHub 开源与部署包 / 游戏库改版</li>
        <li><b>v2026.08.22 build j</b> · 收藏页上线 / 消息菜单接入收藏 / 管理面板新增「关于系统」</li>
        <li><b>v2026.08.22 build i</b> · 移动端布局修复（退出全屏后绿色「下巴」消失） / 废墟生存联机自动重试</li>
        <li><b>v2026.08.22 build h</b> · 朋友圈独立页 / PWA 安装横幅 / 6 小时文件自动清理 / 头像双向同步</li>
        <li><b>v2026.08.22 build g</b> · 废墟深空生存 2D 版 / 系统通知接入 / 房间设置</li>
        <li><b>v2026.08.22 build f</b> · 群公告 / 已读回执 / 正在输入</li>
      </ul>
    </div>
  </div>
</div>

<!-- 创建用户模态 -->
<div class="modal-overlay" id="createUserModal" onclick="if(event.target===this)closeCreateUser()">
  <div class="modal-box">
    <h3>➕ 创建用户</h3>
    <div class="form-group"><label>昵称</label><input type="text" id="cuName" maxlength="20" placeholder="用户昵称"></div>
    <div class="form-group"><label>邮箱</label><input type="email" id="cuEmail" placeholder="user@example.com"></div>
    <div class="form-group"><label>角色</label>
      <select id="cuRole">
        <option value="4">普通用户</option>
        <option value="3">VIP</option>
        <option value="2">版主</option>
        <?php if ($isSuper): ?>
        <option value="1">管理员</option>
        <option value="0">超级管理员</option>
        <?php endif; ?>
      </select>
      <?php if (!$isSuper): ?><div style="font-size:11.5px;color:var(--text-secondary);margin-top:5px">管理员只能创建版主及以下角色</div><?php endif; ?>
    </div>
    <div class="form-group"><label>用户编码（留空自动生成）</label><input type="text" id="cuCode" maxlength="20" placeholder="留空则系统生成"></div>
    <div class="btn-row">
      <button class="btn-cancel" onclick="closeCreateUser()">取消</button>
      <button class="btn-confirm" onclick="submitCreateUser()">创建</button>
    </div>
  </div>
</div>

<!-- 积分调整模态（管理员/超管） -->
<div class="modal-overlay" id="coinAdjustModal" onclick="if(event.target===this)closeCoinModal()">
  <div class="modal-box">
    <h3>🪙 调整积分</h3>
    <div class="form-group"><label>用户</label><input type="text" id="caUser" readonly style="opacity:.9"></div>
    <div class="form-group"><label>当前余额</label><input type="text" id="caBalance" readonly style="opacity:.9"></div>
    <div class="form-group"><label>操作</label>
      <select id="caMode">
        <option value="1">🎁 发放积分</option>
        <option value="-1">➖ 扣除积分</option>
      </select>
    </div>
    <div class="form-group"><label>积分数量（1~100000）</label><input type="number" id="caAmount" min="1" max="100000" placeholder="输入要发放或扣除的积分"></div>
    <div class="form-group"><label>理由（可选）</label><input type="text" id="caReason" maxlength="40" placeholder="如：活动奖励 / 违规扣除"></div>
    <div id="caMsg" style="font-size:12.5px;color:var(--text-secondary);min-height:18px"></div>
    <div class="btn-row">
      <button class="btn-cancel" onclick="closeCoinModal()">取消</button>
      <button class="btn-confirm" onclick="submitCoinAdjust()">确定</button>
    </div>
  </div>
</div>

<script>window.ADMIN_IS_SUPER = <?php echo $isSuper ? 'true' : 'false'; ?>; window.ADMIN_ME_ID = <?php echo json_encode((string)$user['id']); ?>;</script>
<script src="assets/js/admin.js?v=20261221z"></script>
<script src="assets/js/pwa.js?v=20261221x"></script>
<script>
(function(){
  try {
    var th = localStorage.getItem('chat_theme') || 'default';
    document.documentElement.dataset.theme = th;
    var link = document.getElementById('theme-css');
    if (link) link.href = 'assets/css/themes/' + th + '.css';
    document.querySelectorAll('.js-theme-logo').forEach(function(img){
      img.src = 'assets/icons/bird-' + th + '.png?v=20261220u';
    });
  } catch(e) {}
})();
</script>
</body>
</html>
