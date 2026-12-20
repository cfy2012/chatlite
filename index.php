<?php
require_once 'config.php';
if (empty($_SESSION['user'])) { header('Location: login.php'); exit; }
$user = $_SESSION['user'];
$allRooms = array_values(array_filter(read_json('rooms.json'), function ($r) {
    return chatlite_can_access_room($r['id'] ?? '');
}));
// 群聊 = 不隶属于任何服务器的普通房间；服务器频道在服务器侧栏里显示
$rooms = array_values(array_filter($allRooms, function ($r) { return empty($r['server_id']); }));
$roleNames = ['超级管理员','管理员','版主','VIP','用户','访客'];
$roleName = $roleNames[$user['role']] ?? '用户';
$isAdmin = ($user['role'] <= ROLE_ADMIN);
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, interactive-widget=resizes-content">
<title>ChatLite · <?php echo htmlspecialchars($user['name']); ?></title>
<link rel="stylesheet" href="assets/css/style.css?v=20260822i">
<link rel="stylesheet" href="assets/css/app.css?v=20261220a">
<link rel="stylesheet" href="assets/css/themes/default.css" id="theme-css">
<link rel="manifest" href="manifest.json?v=20260822h">
<link rel="apple-touch-icon" href="assets/icons/icon-512.png?v=20260822h">
<meta name="theme-color" content="#5a8cff">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="ChatLite">
<meta name="application-name" content="ChatLite">
<meta name="format-detection" content="telephone=no">
<meta name="msapplication-TileColor" content="#5a8cff">
<meta name="msapplication-TileImage" content="assets/logo.jpg?v=20260822i">
<link rel="icon" type="image/jpeg" href="assets/logo.jpg?v=20260822i">
<link rel="icon" type="image/jpeg" href="assets/logo.jpg?v=20260822i">
<link rel="shortcut icon" type="image/jpeg" href="assets/logo.jpg?v=20260822i">
<link rel="apple-touch-icon" href="assets/logo.jpg?v=20260822i">
<link rel="apple-touch-icon" sizes="152x152" href="assets/logo.jpg?v=20260822i">
<link rel="apple-touch-icon" sizes="167x167" href="assets/logo.jpg?v=20260822i">
<link rel="apple-touch-icon" sizes="180x180" href="assets/logo.jpg?v=20260822i">
<style>
/* ===== 基础重置 ===== */
*{box-sizing:border-box}
html,body{height:100%;margin:0;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,'PingFang SC','Microsoft YaHei',sans-serif;-webkit-font-smoothing:antialiased}
body{overflow:hidden;color:var(--text-primary);background:var(--page-bg)}
button{font-family:inherit;cursor:pointer;border:none;background:none;color:inherit;padding:0}
input,textarea,select{font-family:inherit}
::-webkit-scrollbar{width:6px;height:6px}
::-webkit-scrollbar-thumb{background:rgba(255,255,255,.18);border-radius:3px}
::-webkit-scrollbar-thumb:hover{background:rgba(255,255,255,.28)}
::-webkit-scrollbar-track{background:transparent}

/* ===== 顶部 PWA 横幅 ===== */
.pwa-banner{position:fixed;top:14px;left:50%;transform:translateX(-50%);z-index:200;display:flex;align-items:center;gap:10px;padding:10px 16px;background:var(--glass-bg);backdrop-filter:blur(20px) saturate(180%);-webkit-backdrop-filter:blur(20px) saturate(180%);border:1px solid rgba(255,255,255,.3);border-radius:14px;box-shadow:var(--shadow-lg);font-size:13px;color:var(--text-primary);max-width:92vw}
.pwa-banner button{padding:5px 12px;border-radius:8px;background:var(--accent);color:#fff;font-weight:600;font-size:12px}
.pwa-banner .ghost{background:transparent;color:var(--text-secondary);border:1px solid var(--border)}
.pwa-banner .close{background:transparent;color:var(--text-secondary);padding:0 6px;font-size:16px}

/* ===== 总体三栏布局 ===== */
.app{display:grid;grid-template-columns:280px 1fr;height:100vh;height:100dvh;width:100vw;width:100dvw}
.app.with-drawer{grid-template-columns:280px 1fr 380px}

/* ===== 侧栏 ===== */
.sidebar{background:var(--glass-bg);backdrop-filter:blur(20px) saturate(180%);-webkit-backdrop-filter:blur(20px) saturate(180%);border-right:1px solid rgba(255,255,255,.18);display:flex;flex-direction:column;overflow:hidden}
.brand{padding:18px 18px 14px;display:flex;align-items:center;gap:12px;border-bottom:1px solid rgba(255,255,255,.12)}
.brand-logo{width:38px;height:38px;border-radius:11px;background:var(--page-bg);display:flex;align-items:center;justify-content:center;flex-shrink:0;overflow:hidden}
.brand-logo img{width:100%;height:100%;object-fit:cover}
.brand-text{display:flex;flex-direction:column;min-width:0}
.brand-name{font-weight:700;font-size:16px;color:var(--text-primary);line-height:1.1}
.brand-sub{font-size:11px;color:var(--text-secondary);margin-top:2px;letter-spacing:.3px}

.search{padding:12px 16px 8px}
.search-inner{display:flex;align-items:center;gap:8px;background:var(--bg);border:1px solid var(--border);border-radius:10px;padding:8px 12px;transition:border .15s}
.search-inner:focus-within{border-color:var(--accent)}
.search-inner svg{width:14px;height:14px;color:var(--text-secondary);flex-shrink:0}
.search-inner input{flex:1;background:transparent;border:none;outline:none;color:var(--text-primary);font-size:13px;min-width:0}
.search-inner input::placeholder{color:var(--text-secondary)}

.actions{display:flex;gap:8px;padding:4px 16px 12px}
.actions button{flex:1;padding:8px 0;border-radius:10px;font-size:12.5px;font-weight:600;display:flex;align-items:center;justify-content:center;gap:5px;transition:transform .12s,opacity .15s}
.actions button:active{transform:scale(.96)}
.btn-create{background:var(--accent);color:#fff}
.btn-join{background:var(--bg);border:1px solid var(--border);color:var(--text-primary)}
.btn-create:hover{filter:brightness(1.08)}
.btn-join:hover{background:var(--bg-hover)}

.panel-section{padding:6px 14px 6px;font-size:11px;font-weight:700;color:var(--text-secondary);letter-spacing:1.5px;text-transform:uppercase;display:flex;align-items:center;justify-content:space-between}
.panel-section .count-pill{background:var(--accent-light);color:var(--accent);padding:1px 8px;border-radius:10px;font-size:11px;letter-spacing:0}

.room-list{flex:1;overflow-y:auto;padding:0 8px 8px}
.sidebar-tabs{display:flex;border-bottom:1px solid var(--border);background:rgba(0,0,0,.04)}
.sidebar-tab{flex:1;padding:10px 4px 8px;text-align:center;font-size:11.5px;font-weight:600;color:var(--text-secondary);cursor:pointer;border-bottom:2px solid transparent;transition:all .15s;display:flex;align-items:center;justify-content:center;gap:4px}
.sidebar-tab.active{color:var(--accent);border-bottom-color:var(--accent);background:rgba(255,255,255,.06)}
.sidebar-tab:hover:not(.active){color:var(--text-primary);background:rgba(255,255,255,.04)}
.sidebar-pane{display:none;flex:1;flex-direction:column;overflow:hidden}
.sidebar-pane.active{display:flex}
.room-item{display:flex;align-items:center;gap:11px;padding:10px 12px;border-radius:12px;cursor:pointer;transition:background .15s;margin-bottom:2px;position:relative}
.room-item:hover{background:var(--bg-hover)}
.room-item.active{background:var(--accent-light)}
.room-item.active .room-icon{box-shadow:0 0 0 2px var(--accent)}
.room-icon{width:42px;height:42px;border-radius:11px;background:var(--page-bg);display:flex;align-items:center;justify-content:center;font-size:20px;flex-shrink:0;position:relative;overflow:hidden}
.room-icon .lock{position:absolute;bottom:-2px;right:-2px;background:var(--danger);color:#fff;font-size:10px;width:16px;height:16px;border-radius:50%;display:flex;align-items:center;justify-content:center;border:2px solid var(--bg-card)}
.room-body{flex:1;min-width:0;display:flex;flex-direction:column;gap:2px}
.room-name{font-size:14px;font-weight:600;color:var(--text-primary);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;display:flex;align-items:center;gap:6px}
.room-sub{font-size:11.5px;color:var(--text-secondary);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.room-right{display:flex;flex-direction:column;align-items:flex-end;gap:4px;flex-shrink:0}
.room-badge{font-size:10px;background:var(--accent);color:#fff;padding:2px 7px;border-radius:10px;font-weight:600;min-width:20px;text-align:center}
.room-online{font-size:10.5px;color:var(--text-secondary);display:flex;align-items:center;gap:3px}
.room-online::before{content:"";width:6px;height:6px;border-radius:50%;background:var(--success)}

.sidebar-footer{padding:10px 12px;border-top:1px solid rgba(255,255,255,.12);display:flex;align-items:center;gap:10px;background:rgba(0,0,0,.06)}
.sidebar-footer .me{display:flex;align-items:center;gap:10px;flex:1;min-width:0;cursor:pointer;border-radius:10px;padding:4px;transition:background .15s}
.sidebar-footer .me:hover{background:var(--bg-hover)}
.me-avatar{width:36px;height:36px;border-radius:50%;background:var(--accent);display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:14px;flex-shrink:0;overflow:hidden}
.me-avatar img{width:100%;height:100%;object-fit:cover}
.me-info{flex:1;min-width:0;display:flex;flex-direction:column;gap:1px}
.me-name{font-size:13px;font-weight:600;color:var(--text-primary);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.me-code{font-size:10.5px;color:var(--text-secondary);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;font-family:'SF Mono',Consolas,monospace}
.me-icon{padding:8px;color:var(--text-secondary);border-radius:10px;transition:background .15s,color .15s}
.me-icon:hover{background:var(--bg-hover);color:var(--accent)}
.me-icon svg{width:18px;height:18px}
.sidebar-gh{width:32px;height:32px;border-radius:10px;display:flex;align-items:center;justify-content:center;color:var(--text-secondary);flex-shrink:0;transition:background .15s,color .15s}
.sidebar-gh:hover{background:var(--bg-hover);color:var(--text-primary)}
.sidebar-gh svg{width:19px;height:19px;fill:currentColor}

/* ===== 主区 ===== */
.main{display:flex;flex-direction:column;min-width:0;background:transparent;position:relative;overflow:hidden}
.chat-header{padding:14px 24px;background:var(--glass-bg);backdrop-filter:blur(18px) saturate(180%);-webkit-backdrop-filter:blur(18px) saturate(180%);border-bottom:1px solid rgba(255,255,255,.15);display:flex;align-items:center;gap:14px;flex-shrink:0}
.room-info{display:flex;align-items:center;gap:12px;flex:1;min-width:0}
.room-info .room-icon{width:42px;height:42px;font-size:20px}
.room-titles{display:flex;flex-direction:column;min-width:0;gap:2px}
.room-titles .title{font-size:15px;font-weight:600;color:var(--text-primary);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.room-titles .subtitle{font-size:11.5px;color:var(--text-secondary);letter-spacing:.4px;text-transform:uppercase;font-weight:500}
.room-actions{display:flex;gap:4px;align-items:center}
.icon-btn{width:36px;height:36px;border-radius:10px;display:flex;align-items:center;justify-content:center;color:var(--text-secondary);transition:all .15s}
.icon-btn:hover{background:var(--bg-hover);color:var(--accent)}
.icon-btn.active{background:var(--accent-light);color:var(--accent)}
.icon-btn svg{width:18px;height:18px}
.icon-btn.divider{position:relative;margin-left:6px}
.icon-btn.divider::before{content:"";position:absolute;left:-5px;top:25%;height:50%;width:1px;background:var(--border)}

.messages{flex:1;overflow-y:auto;padding:20px 28px;display:flex;flex-direction:column;gap:14px;scroll-behavior:smooth}
.msg-row{display:flex;gap:11px;max-width:78%;animation:msgIn .25s ease}
.msg-row.self{flex-direction:row-reverse;align-self:flex-end}
.msg-avatar{width:38px;height:38px;border-radius:50%;background:var(--accent);display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:15px;flex-shrink:0;overflow:hidden;align-self:flex-end;position:relative}
.msg-avatar img{width:100%;height:100%;object-fit:cover}
.msg-online{position:absolute;bottom:0;right:0;width:11px;height:11px;border-radius:50%;background:var(--success);border:2px solid var(--bg-card);display:none}
.msg-row .msg-body{display:flex;flex-direction:column;gap:4px;min-width:0;max-width:100%}
.msg-row.self .msg-body{align-items:flex-end}
.msg-meta{display:flex;align-items:center;gap:8px;font-size:11.5px;color:var(--text-secondary);padding:0 4px}
.msg-row.self .msg-meta{flex-direction:row-reverse}
.msg-name{font-weight:600;color:var(--text-primary);font-size:13px}
.msg-time{font-variant-numeric:tabular-nums}
.msg-bubble{background:rgba(255,255,255,.85);padding:10px 14px;border-radius:18px;font-size:14px;line-height:1.55;word-break:break-word;border:1px solid rgba(255,255,255,.6);position:relative;max-width:100%;white-space:pre-wrap;color:var(--text-primary);box-shadow:0 2px 8px rgba(15,23,42,.06);backdrop-filter:blur(10px);-webkit-backdrop-filter:blur(10px)}
.msg-bubble.bubble-image{padding:4px;background:transparent;border:none;box-shadow:none}
.msg-bubble.bubble-image img{max-width:280px;max-height:320px;border-radius:10px;display:block;cursor:zoom-in}
.voice-wrap{display:inline-flex;align-items:center;gap:8px}
.voice-wrap audio{height:34px;max-width:200px}
.voice-dur{font-size:11px;opacity:.75;white-space:nowrap}
.msg-row.self .msg-bubble{background:linear-gradient(135deg,var(--accent),var(--accent-2));color:#fff;border-color:transparent;box-shadow:0 4px 14px rgba(99,102,241,.25)}
.msg-bubble.tail-left::before{content:"";position:absolute;left:-6px;bottom:6px;width:12px;height:12px;background:inherit;border-left:1px solid rgba(255,255,255,.6);border-bottom:1px solid rgba(255,255,255,.6);border-bottom-left-radius:11px;transform:rotate(45deg)}
.msg-row.self .msg-bubble::after{content:"";position:absolute;right:-6px;bottom:6px;width:12px;height:12px;background:inherit;border-bottom-right-radius:11px;transform:rotate(45deg)}

@keyframes msgIn{from{opacity:0;transform:translateY(6px)}to{opacity:1;transform:translateY(0)}}

/* 系统消息 */
.system-msg{align-self:center;display:flex;align-items:center;gap:8px;padding:5px 14px;border-radius:14px;background:var(--bg);font-size:12px;color:var(--text-secondary);border:1px dashed var(--border)}

/* 角色徽章 */
.role-badge{font-size:9.5px;padding:2px 7px;border-radius:8px;font-weight:700;letter-spacing:.4px;text-transform:uppercase}
.role-0{background:linear-gradient(135deg,#e84393,#fd79a8);color:#fff}
.role-1{background:linear-gradient(135deg,#ff4757,#ff6b81);color:#fff}
.role-2{background:linear-gradient(135deg,#ffa502,#ff7f50);color:#fff}
.role-3{background:linear-gradient(135deg,#7bed9f,#2ed573);color:#1e272e}
.role-4{background:rgba(255,255,255,.15);color:var(--text-secondary)}
.role-5{background:rgba(255,255,255,.1);color:var(--text-secondary)}

/* ===== 输入区 ===== */
.input-area{padding:12px 24px 16px;background:var(--glass-bg);backdrop-filter:blur(18px) saturate(180%);-webkit-backdrop-filter:blur(18px) saturate(180%);border-top:1px solid rgba(255,255,255,.15);flex-shrink:0}
.input-toolbar{display:flex;align-items:center;gap:4px;margin-bottom:6px;padding:0 4px}
.input-toolbar .icon-btn{width:34px;height:34px;border-radius:9px}
.input-row{display:flex;gap:10px;align-items:flex-end}
.input-row textarea{flex:1;padding:11px 16px;border:1px solid var(--border);border-radius:14px;font-size:14px;background:var(--bg);color:var(--text-primary);resize:none;max-height:140px;min-height:44px;line-height:1.5;outline:none;transition:border .15s,box-shadow .15s;font-family:inherit}
.input-row textarea:focus{border-color:var(--accent);box-shadow:0 0 0 3px var(--accent-light)}
.send-btn{width:44px;height:44px;border-radius:14px;background:linear-gradient(135deg,var(--accent),var(--accent-light,#22d3ee));display:flex;align-items:center;justify-content:center;color:#fff;flex-shrink:0;transition:transform .12s,opacity .15s,filter .15s}
.send-btn:hover{filter:brightness(1.1)}
.send-btn:active{transform:scale(.94)}
.send-btn:disabled{opacity:.4;cursor:not-allowed;filter:grayscale(.5)}
.send-btn svg{width:20px;height:20px}

/* ===== 抽屉（设置/好友） ===== */
.drawer{background:var(--glass-bg);backdrop-filter:blur(20px) saturate(180%);-webkit-backdrop-filter:blur(20px) saturate(180%);border-left:1px solid rgba(255,255,255,.18);display:flex;flex-direction:column;overflow:hidden;animation:drawerIn .25s ease}
@keyframes drawerIn{from{transform:translateX(20px);opacity:0}to{transform:translateX(0);opacity:1}}
.drawer-header{padding:18px 20px 14px;border-bottom:1px solid rgba(255,255,255,.12);display:flex;align-items:center;justify-content:space-between}
.drawer-title{font-size:17px;font-weight:700;color:var(--text-primary);display:flex;align-items:center;gap:10px}
.drawer-close{padding:6px;border-radius:8px;color:var(--text-secondary);transition:background .15s}
.drawer-close:hover{background:var(--bg-hover);color:var(--text-primary)}
.drawer-tabs{display:flex;padding:0 16px;border-bottom:1px solid var(--border)}
.drawer-tab{flex:1;padding:10px;text-align:center;font-size:13px;font-weight:600;color:var(--text-secondary);border-bottom:2px solid transparent;transition:all .15s;cursor:pointer}
.drawer-tab.active{color:var(--accent);border-bottom-color:var(--accent)}
.drawer-body{flex:1;overflow-y:auto;padding:18px 20px}

/* 我的资料 */
.me-hero{display:flex;flex-direction:column;align-items:center;gap:10px;padding:8px 0 18px;border-bottom:1px solid var(--border);margin-bottom:14px}
.me-avatar-lg{width:84px;height:84px;border-radius:50%;background:var(--accent);display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:32px;position:relative;overflow:hidden;cursor:pointer}
.me-avatar-lg img{width:100%;height:100%;object-fit:cover}
.me-avatar-lg .upload-hint{position:absolute;inset:0;background:rgba(0,0,0,.45);color:#fff;font-size:11px;display:flex;align-items:center;justify-content:center;opacity:0;transition:opacity .15s}
.me-avatar-lg:hover .upload-hint{opacity:1}

/* 头像模式（预设 / 自定义上传 / 本机图片） */
.avatar-mode-tabs{display:flex;gap:6px;background:var(--bg);border:1px solid var(--border);border-radius:10px;padding:4px;margin-bottom:12px}
.avatar-mode-tab{flex:1;padding:7px 4px;border-radius:7px;font-size:12px;font-weight:600;color:var(--text-secondary);transition:all .15s;cursor:pointer;background:transparent;border:none}
.avatar-mode-tab.active{background:var(--accent);color:#fff}
.avatar-mode-pane[hidden]{display:none}
.avatar-opt-row{display:flex;gap:10px;align-items:center;margin-bottom:8px}
.avatar-opt{width:52px;height:52px;border-radius:50%;overflow:hidden;background:var(--accent);color:#fff;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:18px;border:2px solid transparent;cursor:pointer;padding:0}
.avatar-opt img{width:100%;height:100%;object-fit:cover;display:block}
.avatar-opt.active{border-color:var(--accent);box-shadow:0 0 0 2px rgba(88,101,242,.35)}
.avatar-mode-hint{font-size:11.5px;color:var(--text-secondary);line-height:1.5}
.avatar-drop{display:flex;align-items:center;gap:12px;padding:12px;border:1.5px dashed var(--border);border-radius:12px;cursor:pointer;transition:border-color .15s,background .15s}
.avatar-drop:hover,.avatar-drop.dragover{border-color:var(--accent);background:rgba(88,101,242,.08)}
.avatar-drop-preview{width:56px;height:56px;border-radius:14px;background:var(--bg);border:1px solid var(--border);display:flex;align-items:center;justify-content:center;font-size:24px;overflow:hidden;flex-shrink:0}
.avatar-drop-preview img{width:100%;height:100%;object-fit:cover;display:block}
.avatar-drop-text{min-width:0}
.avatar-drop-text b{display:block;font-size:13px;color:var(--text-primary);margin-bottom:3px}
.avatar-drop-text small{font-size:11px;color:var(--text-secondary);line-height:1.45;display:block}
.avatar-custom-actions{display:flex;gap:8px;margin-top:10px}
.avatar-mini-btn{flex:1;padding:8px;border-radius:9px;font-size:12px;font-weight:600;background:var(--bg);border:1px solid var(--border);color:var(--text-primary);cursor:pointer;transition:filter .15s}
.avatar-mini-btn.primary{background:var(--accent);border-color:var(--accent);color:#fff}
.avatar-mini-btn:hover{filter:brightness(1.1)}
.me-name-lg{font-size:18px;font-weight:700;color:var(--text-primary)}
.me-meta{font-size:11.5px;color:var(--text-secondary);font-family:'SF Mono',Consolas,monospace;text-align:center;line-height:1.6}
.section-title{font-size:11px;font-weight:700;color:var(--text-secondary);letter-spacing:1.5px;text-transform:uppercase;margin:14px 0 8px}
.field{display:flex;flex-direction:column;gap:5px;margin-bottom:12px}
.field label{font-size:12px;color:var(--text-secondary);font-weight:600}
.field input,.field textarea{padding:9px 12px;border:1px solid var(--border);border-radius:10px;background:var(--bg);color:var(--text-primary);font-size:13px;outline:none;transition:border .15s;font-family:inherit}
.field input:focus,.field textarea:focus{border-color:var(--accent)}
.field textarea{resize:vertical;min-height:60px;line-height:1.5}

.toggle-row{display:flex;align-items:center;justify-content:space-between;padding:11px 0;border-bottom:1px solid var(--border);cursor:pointer}
.toggle-row:last-child{border-bottom:none}
.toggle-row .label-main{font-size:13.5px;color:var(--text-primary);font-weight:500}
.toggle-row .label-sub{font-size:11px;color:var(--text-secondary);margin-top:2px}
.toggle{position:relative;width:40px;height:22px;background:var(--bg);border-radius:11px;border:1px solid var(--border);transition:background .2s;cursor:pointer;flex-shrink:0}
.toggle::after{content:"";position:absolute;top:1px;left:1px;width:18px;height:18px;background:#fff;border-radius:50%;transition:transform .2s;box-shadow:0 1px 3px rgba(0,0,0,.2)}
.toggle.on{background:var(--accent)}
.toggle.on::after{transform:translateX(18px)}

.seg{display:flex;gap:0;border:1px solid var(--border);border-radius:10px;overflow:hidden;margin-top:6px}
.seg button{flex:1;padding:8px 4px;font-size:12px;color:var(--text-secondary);background:var(--bg);border-right:1px solid var(--border);transition:all .15s}
.seg button:last-child{border-right:none}
.seg button.active{background:var(--accent);color:#fff;font-weight:600}

.logout-btn{width:100%;margin-top:18px;padding:12px;border-radius:11px;background:rgba(255,71,87,.12);color:var(--danger);font-size:14px;font-weight:600;border:1px solid rgba(255,71,87,.3);transition:all .15s}
.logout-btn:hover{background:rgba(255,71,87,.22)}

/* 好友 tab */
.friend-list{display:flex;flex-direction:column;gap:6px}
.friend-row{display:flex;align-items:center;gap:10px;padding:9px 10px;border-radius:10px;background:var(--bg);transition:background .15s}
.friend-row:hover{background:var(--bg-hover)}
.friend-avatar{width:36px;height:36px;border-radius:50%;background:var(--accent);display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:14px;flex-shrink:0}
.friend-info{flex:1;min-width:0;display:flex;flex-direction:column}
.friend-name{font-size:13px;font-weight:600;color:var(--text-primary);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.friend-code{font-size:10.5px;color:var(--text-secondary);font-family:'SF Mono',Consolas,monospace}
.friend-actions{display:flex;gap:5px}
.friend-actions button{padding:5px 10px;border-radius:8px;font-size:11.5px;border:1px solid var(--border);background:var(--bg-card);color:var(--text-primary)}
.friend-actions .remove{color:var(--danger);border-color:rgba(255,71,87,.35)}
.empty-hint{text-align:center;color:var(--text-secondary);font-size:12.5px;padding:24px 0}

/* ===== 模态框 ===== */
.modal-overlay{position:fixed;inset:0;background:rgba(15,23,42,.55);backdrop-filter:blur(6px);-webkit-backdrop-filter:blur(6px);display:flex;align-items:center;justify-content:center;z-index:1000;padding:20px;opacity:0;pointer-events:none;transition:opacity .2s}
.modal-overlay.show{opacity:1;pointer-events:auto}
.modal-box{background:var(--glass-bg);backdrop-filter:blur(22px) saturate(180%);-webkit-backdrop-filter:blur(22px) saturate(180%);border:1px solid rgba(255,255,255,.3);border-radius:22px;padding:24px;width:100%;max-width:440px;box-shadow:var(--shadow-lg);transform:scale(.95);transition:transform .2s;color:var(--text-primary)}
.modal-overlay.show .modal-box{transform:scale(1)}
.modal-box h3{margin:0 0 16px;font-size:17px;font-weight:700;display:flex;align-items:center;gap:9px}
.modal-box .form-group{margin-bottom:14px}
.modal-box label{display:block;margin-bottom:6px;font-size:12.5px;font-weight:600;color:var(--text-secondary)}
.modal-box input,.modal-box textarea,.modal-box select{width:100%;padding:10px 13px;border:1px solid var(--border);border-radius:10px;background:var(--bg);color:var(--text-primary);font-size:14px;outline:none;box-sizing:border-box;font-family:inherit}
.modal-box input:focus,.modal-box textarea:focus{border-color:var(--accent);box-shadow:0 0 0 3px var(--accent-light)}
.modal-box .btn-row{display:flex;gap:8px;justify-content:flex-end;margin-top:18px}
.modal-box .btn-cancel{padding:9px 18px;border:1px solid var(--border);border-radius:10px;background:var(--bg);color:var(--text-primary);font-weight:600}
.modal-box .btn-confirm{padding:9px 18px;border:none;border-radius:10px;background:var(--accent);color:#fff;font-weight:600}
.modal-box .btn-danger{background:var(--danger);color:#fff}

/* 表情选择器 - 固定在输入区上方居中浮起 */
.emoji-pop{position:fixed;box-sizing:border-box;width:min(368px,92vw);max-height:min(360px,46vh);overflow-y:auto;overflow-x:hidden;overscroll-behavior:contain;background:#2b2d31;border:1px solid rgba(255,255,255,.08);border-radius:12px;padding:10px;box-shadow:0 10px 30px rgba(0,0,0,.55);display:grid;grid-template-columns:repeat(8,minmax(0,1fr));gap:4px;z-index:500;scrollbar-width:thin;scrollbar-color:rgba(255,255,255,.18) transparent}
.emoji-pop::-webkit-scrollbar{width:8px}
.emoji-pop::-webkit-scrollbar-thumb{background:rgba(255,255,255,.16);border-radius:4px}
.emoji-pop button{display:flex;align-items:center;justify-content:center;width:100%;min-width:0;aspect-ratio:1/1;padding:0;margin:0;border:none;background:transparent;cursor:pointer;border-radius:8px;font-size:22px;line-height:1;font-family:"Apple Color Emoji","Segoe UI Emoji","Noto Color Emoji",sans-serif;transition:background .12s,transform .12s}
.emoji-pop button:hover{background:var(--bg-hover);transform:scale(1.12)}
@media (max-width:880px){
  .emoji-pop{width:min(344px,92vw);max-height:min(330px,44vh);padding:8px;gap:3px;
    grid-template-columns:repeat(8,minmax(0,1fr))}
  .emoji-pop button{font-size:20px;border-radius:6px}
}

/* 群详情 */
.room-detail-hero{display:flex;flex-direction:column;align-items:center;gap:8px;padding:8px 0 16px;border-bottom:1px solid var(--border);margin-bottom:14px}
.room-detail-hero .room-icon{width:64px;height:64px;font-size:30px;border-radius:18px}
.room-detail-hero .name{font-size:17px;font-weight:700}
.room-detail-hero .desc{font-size:12.5px;color:var(--text-secondary);text-align:center;line-height:1.5;max-width:300px}
.member-list{display:flex;flex-direction:column;gap:8px;max-height:300px;overflow-y:auto}
.member-row{display:flex;align-items:center;gap:10px;padding:8px 10px;border-radius:10px;background:var(--bg)}
.member-avatar{width:36px;height:36px;border-radius:50%;background:var(--accent);display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:14px;flex-shrink:0}

/* 导出 */
.export-card{display:flex;flex-direction:column;gap:14px}
.export-tip{padding:12px;border-radius:11px;background:rgba(255,166,2,.12);border:1px solid rgba(255,166,2,.3);font-size:12.5px;color:var(--text-primary);line-height:1.55}
.export-tip b{color:#ffa502}
.export-btn{padding:14px;border-radius:12px;font-size:14px;font-weight:600;display:flex;align-items:center;justify-content:center;gap:8px;border:none;color:#fff}
.export-current{background:var(--accent)}
.export-all{background:rgba(255,255,255,.1);border:1px solid var(--border);color:var(--text-primary)}

/* 危险操作提示 */
.danger-card{padding:14px;border-radius:11px;background:rgba(255,71,87,.1);border:1px solid rgba(255,71,87,.35);font-size:13px;line-height:1.6;color:var(--text-primary);margin-bottom:14px}
.danger-card b{color:var(--danger)}

/* Empty state */
.empty-state{flex:1;display:flex;flex-direction:column;align-items:center;justify-content:center;color:var(--text-secondary);gap:10px;padding:40px}
.empty-state .emoji{font-size:48px;opacity:.7}
.empty-state .hint{font-size:13px}

/* Toast */
.toast{position:fixed;bottom:24px;left:50%;transform:translateX(-50%) translateY(20px);background:var(--glass-bg);backdrop-filter:blur(16px);border:1px solid rgba(255,255,255,.3);padding:10px 18px;border-radius:12px;font-size:13px;color:var(--text-primary);box-shadow:var(--shadow-lg);opacity:0;transition:all .25s;pointer-events:none;z-index:2000}
.toast.show{opacity:1;transform:translateX(-50%) translateY(0)}

/* 响应式 */
@media (max-width: 880px){
  .app,.app.with-drawer{grid-template-columns:1fr;height:100dvh;height:100vh}
  /* 移动端：未选房间时侧栏占满整个视口（避免下半屏露出 body 绿色背景"下巴"） */
  body:not(.mobile-room-selected) .sidebar{
    display:flex;position:relative;border-right:none;border-bottom:1px solid rgba(255,255,255,.15);
    height:100dvh;height:100vh;max-height:none;overflow-y:auto;-webkit-overflow-scrolling:touch
  }
  .sidebar-footer{position:sticky;bottom:0;background:var(--glass-bg)}
  .chat-header{padding:10px 12px;min-height:54px}
  .chat-header h2{font-size:16px}
  .messages{padding:12px 14px;gap:12px}
  .input-area{padding:8px 10px 10px}
  .icon-btn,.icon-btn.divider{display:flex;width:42px;height:42px;min-width:42px;min-height:42px}
  .send-btn{width:42px;height:42px;min-width:42px;min-height:42px}
  .drawer{position:fixed;right:0;top:0;bottom:0;width:90vw;max-width:380px;z-index:100;box-shadow:var(--shadow-lg)}
  /* 移动端选中房间后切换 */
  body.mobile-room-selected .sidebar{display:none}
  body.mobile-room-selected .main{display:flex;height:100dvh;height:100vh}
  body:not(.mobile-room-selected) .main{display:none}
  body.mobile-room-selected .mobile-back{display:flex !important}
  .msg-bubble.bubble-image img{max-width:200px;max-height:240px}
  /* 防止 iOS 双击放大、橡皮筋 */
  html{ touch-action:manipulation; -webkit-text-size-adjust:100% }
  body{ overscroll-behavior-y:contain }
}
/* PWA 安装提示横幅：移动端顶部留出空间 */
@media (max-width: 880px){
  .pwa-banner{max-width:90vw;font-size:12px;padding:8px 12px}
}

/* ===== 撤回 / @提醒 ===== */
.msg-recall{font-size:11px;color:var(--danger);cursor:pointer;margin-left:6px;opacity:.75}
.msg-recall:hover{opacity:1;text-decoration:underline}
.system-msg.recalled{color:var(--text-secondary);font-style:italic;font-size:12px}
.msg-bubble.mentioned{box-shadow:0 0 0 2px var(--accent);background:var(--accent-soft)}
.mention{display:inline-block;padding:1px 8px;margin:0 2px;border-radius:10px;background:rgba(99,102,241,.18);color:var(--accent);font-weight:600;font-size:13px;line-height:1.4}
.msg-row.self .msg-bubble .mention{background:rgba(255,255,255,.28);color:#fff;font-weight:700}

/* ===== 个人资料卡 ===== */
.profile-card{width:300px;max-width:90vw;text-align:center;padding:26px 22px}
.profile-card-avatar{width:84px;height:84px;border-radius:50%;margin:0 auto 12px;display:flex;align-items:center;justify-content:center;font-size:34px;font-weight:700;color:#fff;background:linear-gradient(135deg,var(--accent),var(--accent-2));overflow:hidden}
.profile-card-avatar img{width:100%;height:100%;object-fit:cover}
.profile-card-name{font-size:19px;font-weight:700}
.profile-card-code{font-size:12.5px;color:var(--text-secondary);margin-top:2px}
.profile-status{display:inline-block;margin-top:8px;font-size:12.5px;padding:2px 10px;border-radius:20px}
.profile-status.online{color:#16a34a;background:rgba(22,163,74,.12)}
.profile-status.offline{color:var(--text-secondary);background:rgba(128,128,128,.12)}
.profile-card-bio{margin:14px 0 18px;font-size:13.5px;color:var(--text-secondary);line-height:1.6;word-break:break-word}
.profile-card .btn-primary,.profile-card .btn-cancel{width:100%;margin-top:8px}

/* ===== 搜索结果 ===== */
.search-row{display:flex;gap:10px;align-items:center;margin-bottom:12px;flex-wrap:wrap}
.search-row input[type=text]{flex:1;min-width:160px}
.search-results{max-height:300px;overflow:auto;display:flex;flex-direction:column;gap:8px}
.search-item{padding:10px 12px;border-radius:10px;background:var(--bg);border:1px solid var(--border)}
.search-item .sr-meta{font-size:12px;color:var(--text-secondary);margin-bottom:3px}
.search-item .sr-room{color:var(--accent);font-size:11.5px;margin-left:6px}
.search-item .sr-content{font-size:13.5px;line-height:1.5;word-break:break-word}
.search-empty{padding:20px;text-align:center;color:var(--text-secondary);font-size:13px}

/* ===== @选人列表 ===== */
.mention-list{max-height:320px;overflow:auto;display:flex;flex-direction:column;gap:6px}
.mention-item{display:flex;align-items:center;gap:10px;padding:8px 10px;border-radius:10px;cursor:pointer;background:var(--bg)}
.mention-item:hover{background:var(--accent-soft)}
.mention-item .m-avatar{width:34px;height:34px;border-radius:50%;background:linear-gradient(135deg,var(--accent),var(--accent-2));color:#fff;display:flex;align-items:center;justify-content:center;font-weight:600}

/* ===== 正在输入 / 已读回执 ===== */
.typing-indicator{font-size:12.5px;color:var(--text-secondary);padding:2px 4px 6px;margin-left:8px;min-height:16px;display:flex;align-items:center;gap:6px}
.typing-indicator::before{content:'';width:6px;height:6px;border-radius:50%;background:var(--accent);animation:typingBlink 1s infinite}
@keyframes typingBlink{0%,100%{opacity:.3}50%{opacity:1}}
.msg-receipt{font-size:11px;color:var(--text-secondary);margin-top:2px;text-align:right;opacity:.7}
.msg-receipt.read{color:var(--accent)}

/* ===== 聊天背景选择 ===== */
.bg-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:8px;margin:8px 0 12px}
.bg-swatch{height:46px;border-radius:10px;cursor:pointer;border:2px solid transparent;position:relative;overflow:hidden}
.bg-swatch.active{border-color:var(--accent)}
.bg-swatch span{position:absolute;right:3px;bottom:2px;font-size:11px;color:#fff;text-shadow:0 1px 2px rgba(0,0,0,.4)}
.bg-actions{display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-top:4px}

/* ===== 成员管理按钮 ===== */
.member-actions{display:flex;gap:6px;margin-top:6px}
.mini-btn{font-size:11.5px;padding:3px 10px;border-radius:8px;border:1px solid var(--border);background:var(--bg);color:var(--text);cursor:pointer}

/* ===== 侧栏"应用"tab 入口 ===== */
.app-link{display:flex;align-items:center;gap:12px;padding:12px;border-radius:12px;background:var(--bg);border:1px solid var(--border);text-decoration:none;color:var(--text-primary);transition:all .15s}
.app-link:hover{background:var(--accent-soft);border-color:var(--accent);transform:translateX(2px)}
.app-link .al-icon{width:38px;height:38px;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:22px;background:var(--glass-bg);flex-shrink:0}
.app-link .al-info{flex:1;display:flex;flex-direction:column;gap:2px;min-width:0}
.app-link .al-info b{font-size:13.5px;font-weight:600}
.app-link .al-info small{font-size:11.5px;color:var(--text-secondary)}
.app-link .al-arrow{font-size:18px;color:var(--text-secondary);opacity:.5;flex-shrink:0}
@media (max-width:880px){
  .app-link{padding:10px}
  .app-link .al-icon{width:34px;height:34px;font-size:20px}
  .app-link .al-info b{font-size:13px}
}

/* ===== 房间设置按钮（侧栏房间项内） ===== */
.room-settings-btn{position:absolute;right:6px;top:50%;transform:translateY(-50%);width:26px;height:26px;border-radius:8px;background:rgba(255,255,255,.08);display:none;align-items:center;justify-content:center;font-size:13px;cursor:pointer;border:none;color:var(--text-secondary);transition:all .15s}
.room-settings-btn:hover{background:var(--accent);color:#fff}
.room-item:hover .room-settings-btn{display:flex}
@media (max-width:880px){.room-settings-btn{display:flex}}
.mini-btn:hover{background:var(--accent-soft)}
.mini-btn.danger{color:var(--danger);border-color:var(--danger)}
.mini-btn.danger:hover{background:rgba(255,71,87,.12)}
/* v=20260822g 新增 */
.chat-bg-layer{position:absolute;inset:0;z-index:0;pointer-events:none;background-size:cover;background-position:center;transition:filter .2s}
.chat-header,.input-area,.typing-indicator,.messages{position:relative;z-index:1}
.avatar-popover{position:fixed;z-index:1500;width:240px;background:var(--glass-bg);backdrop-filter:blur(20px) saturate(180%);-webkit-backdrop-filter:blur(20px) saturate(180%);border:1px solid rgba(255,255,255,.3);border-radius:14px;padding:14px;box-shadow:var(--shadow-lg);color:var(--text-primary);text-align:center;animation:popIn .15s ease}
.avatar-popover .popover-avatar{width:56px;height:56px;border-radius:50%;margin:0 auto 8px;background:var(--accent);color:#fff;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:22px;overflow:hidden}
.avatar-popover .popover-avatar img{width:100%;height:100%;object-fit:cover}
.avatar-popover .popover-name{font-size:14px;font-weight:700;margin-bottom:2px}
.avatar-popover .popover-code{font-size:11px;color:var(--text-secondary);font-family:'SF Mono',Consolas,monospace;margin-bottom:6px}
.avatar-popover .popover-status{font-size:11.5px;margin-bottom:8px}
.avatar-popover .popover-status.online{color:#22c55e}
.avatar-popover .popover-status.offline{color:var(--text-secondary)}
.avatar-popover .popover-bio{font-size:11.5px;color:var(--text-secondary);line-height:1.5;margin-bottom:10px;max-height:50px;overflow:hidden}
.avatar-popover .popover-actions{display:flex;gap:6px;flex-wrap:wrap;justify-content:center}
.avatar-popover .popover-actions button{padding:6px 10px;border-radius:8px;font-size:11.5px;border:1px solid var(--border);background:var(--bg-card);color:var(--text-primary)}
.avatar-popover .popover-actions .primary{background:var(--accent);color:#fff;border-color:transparent}
.avatar-popover .popover-actions .danger{color:var(--danger);border-color:rgba(255,71,87,.35)}
@keyframes popIn{from{transform:scale(.92);opacity:0}to{transform:scale(1);opacity:1}}
.bg-blur-row{display:flex;align-items:center;gap:8px;margin-top:8px;font-size:12px;color:var(--text-secondary)}
.bg-blur-row input[type=range]{flex:1;accent-color:var(--accent)}
.owner-badge{display:inline-block;background:linear-gradient(135deg,#fbbf24,#f59e0b);color:#fff;font-size:10px;padding:2px 6px;border-radius:6px;margin-left:4px;font-weight:700}
.group-info-panel{background:var(--bg);border:1px solid var(--border);border-radius:12px;padding:12px;margin-bottom:14px;font-size:12.5px;line-height:1.7}
.group-info-panel .gi-row{display:flex;justify-content:space-between;gap:8px;padding:3px 0}
.group-info-panel .gi-label{color:var(--text-secondary);flex-shrink:0}
.group-info-panel .gi-val{color:var(--text-primary);font-family:'SF Mono',Consolas,monospace;word-break:break-all;text-align:right}
.group-info-panel .gi-input{flex:1;min-width:0;background:var(--bg-card);border:1px solid var(--border);border-radius:8px;padding:5px 8px;color:var(--text-primary);font-family:'SF Mono',Consolas,monospace;font-size:11px}
.group-info-panel .gi-copy{cursor:pointer;color:var(--accent);font-size:11px;margin-left:4px}
.muted-badge{display:inline-block;background:rgba(255,71,87,.15);color:var(--danger);font-size:9.5px;padding:1px 5px;border-radius:5px;margin-left:4px;font-weight:600}
.local-avatar-hint{font-size:10.5px;color:var(--text-secondary);margin-top:6px;line-height:1.4}

/* 语音通话 */
.voice-call-modal{max-width:340px;text-align:center;color:var(--text-primary);padding:22px 22px 16px}
.voice-call-header{padding-bottom:14px;border-bottom:1px dashed var(--border);margin-bottom:14px}
.voice-call-avatar{width:64px;height:64px;border-radius:50%;background:linear-gradient(135deg,var(--accent),var(--accent-2));color:#fff;display:flex;align-items:center;justify-content:center;font-size:30px;margin:0 auto 10px;animation:vcPulse 1.8s ease-in-out infinite}
@keyframes vcPulse{0%,100%{transform:scale(1);box-shadow:0 0 0 0 rgba(99,102,241,.45)}50%{transform:scale(1.05);box-shadow:0 0 0 14px rgba(99,102,241,0)}}
.voice-call-name{font-size:16px;font-weight:700;margin-bottom:4px}
.voice-call-status{font-size:12px;color:var(--text-secondary)}
.voice-call-timer{font-size:13px;color:var(--accent);font-family:'SF Mono',Consolas,monospace;font-weight:600;margin-top:6px}
.voice-call-body{min-height:70px;display:flex;align-items:center;justify-content:center;font-size:13px;color:var(--text-secondary)}
.voice-call-body .voice-call-hint{opacity:.85}
.voice-call-controls{display:flex;gap:14px;justify-content:center;margin:18px 0 12px}
.vc-btn{width:50px;height:50px;border-radius:50%;border:none;display:flex;align-items:center;justify-content:center;cursor:pointer;transition:all .15s}
.vc-btn svg{width:22px;height:22px}
.vc-mic{background:var(--bg-card);color:var(--text-primary);border:1px solid var(--border)}
.vc-mic:hover{background:var(--accent-light);color:var(--accent)}
.vc-mic.on{background:var(--accent);color:#fff;border-color:transparent;animation:vcPulse 1.6s infinite}
.vc-mute{background:var(--bg-card);color:var(--text-primary);border:1px solid var(--border)}
.vc-mute.muted{background:rgba(255,71,87,.15);color:var(--danger);border-color:rgba(255,71,87,.3)}
.vc-end{background:var(--danger);color:#fff;transform:rotate(135deg)}
.vc-end:hover{background:#e63946}
.voice-call-note{font-size:10.5px;color:var(--text-secondary);line-height:1.4;background:var(--bg);border:1px dashed var(--border);border-radius:8px;padding:8px 10px}
.voice-call-btn{color:var(--accent) !important}
@media (max-width:880px){.voice-call-modal{max-width:92vw}}
.vc-video-wrap{margin:8px auto 0;display:flex;justify-content:center}
.vc-video-wrap video{box-shadow:0 6px 20px rgba(0,0,0,.4)}
</style>
<link rel="stylesheet" href="assets/css/discord.css?v=20261221z20">
</head>
<body class="page-gradient">

<!-- PWA 横幅 -->
<div id="pwaBanner" class="pwa-banner" style="display:none">
  <span id="pwaBannerText">新版本已就绪</span>
  <button onclick="applyPwaUpdate()">立即更新</button>
  <button class="ghost" onclick="dismissPwaBanner()">稍后</button>
  <button class="close" onclick="dismissPwaBanner()">×</button>
</div>
<div id="pwaInstallBanner" class="pwa-banner" style="display:none">
  <span id="installBannerText">把 ChatLite 装到桌面 🚀</span>
  <button id="installBannerBtn" onclick="installPwaFromBanner()">立即安装</button>
  <button class="ghost" onclick="dismissInstallBanner()">稍后</button>
  <button class="close" onclick="dismissInstallBanner()">×</button>
</div>

<div class="app" id="appRoot">
  <!-- ============ 服务器栏（Discord 风格最左侧） ============ -->
  <nav class="rail" id="rail" aria-label="导航栏">
    <button class="rail-btn rail-brand" id="rail-chat" data-tip="主页 · 私信与群聊" onclick="goHomeWorkspace()">
      <img class="js-theme-logo" src="assets/icons/bird-default.png?v=20261220s" alt="ChatLite">
    </button>
    <div class="rail-sep"></div>
    <!-- Discord 式临时新消息头像：来消息时从顶部滑入，下方图标自动顺延 -->
    <div class="rail-inbox" id="railInbox"></div>
    <!-- Discord 式服务器图标栏：只放服务器，群聊在主页侧栏 -->
    <div class="rail-servers" id="railServers"></div>
    <button class="rail-btn rail-add" data-tip="创建服务器" onclick="wsQuickCreateServer()">
      <svg viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg>
    </button>
    <button class="rail-btn" data-rail="servers" data-tip="发现服务器" onclick="openAppView('servers')">
      <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="m15.5 8.5-2 5-5 2 2-5 5-2z"/></svg>
    </button>
    <div class="rail-sep"></div>
    <button class="rail-btn" data-rail="moments" data-tip="朋友圈" onclick="openAppView('moments')">
      <svg viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="m21 15-5-5L5 21"/></svg>
    </button>
    <button class="rail-btn" data-rail="favorites" data-tip="我的收藏" onclick="openAppView('favorites')">
      <svg viewBox="0 0 24 24"><path d="M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1L3.2 9.5l6.1-.9L12 3z"/></svg>
    </button>
    <button class="rail-btn" data-rail="games" data-tip="游戏中心" onclick="openAppView('games')">
      <svg viewBox="0 0 24 24"><rect x="2" y="6" width="20" height="12" rx="4"/><path d="M6 12h4m-2-2v4M15 11h.01M18 13h.01"/></svg>
    </button>
    <button class="rail-btn" data-rail="points" data-tip="积分中心" onclick="openPointsCenter()">
      <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v10M9.5 9.5h4a1.5 1.5 0 0 1 0 3h-3a1.5 1.5 0 0 0 0 3h4"/></svg>
    </button>
    <button class="rail-btn" data-rail="community" data-tip="社区广场" onclick="openAppView('community')">
      <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.5 2.6 3.8 5.6 3.8 9s-1.3 6.4-3.8 9c-2.5-2.6-3.8-5.6-3.8-9S9.5 5.6 12 3z"/></svg>
    </button>
    <button class="rail-btn" data-rail="contacts" data-tip="通讯录" onclick="openAppView('contacts')">
      <svg viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9.5" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg>
    </button>
    <div class="rail-spacer"></div>
    <a class="rail-btn rail-gh" href="<?php echo GITHUB_URL; ?>" target="_blank" rel="noopener" data-tip="GitHub · @<?php echo GITHUB_USER; ?>">
      <svg viewBox="0 0 16 16" aria-hidden="true"><path d="M8 0C3.58 0 0 3.58 0 8c0 3.54 2.29 6.53 5.47 7.59.4.07.55-.17.55-.38 0-.19-.01-.82-.01-1.49-2.01.37-2.53-.49-2.69-.94-.09-.23-.48-.94-.82-1.13-.28-.15-.68-.52-.01-.53.63-.01 1.08.58 1.23.82.72 1.21 1.87.87 2.33.66.07-.52.28-.87.51-1.07-1.78-.2-3.64-.89-3.64-3.95 0-.87.31-1.59.82-2.15-.08-.2-.36-1.02.08-2.12 0 0 .67-.21 2.2.82a7.42 7.42 0 0 1 2-.27c.68 0 1.36.09 2 .27 1.53-1.04 2.2-.82 2.2-.82.44 1.1.16 1.92.08 2.12.51.56.82 1.27.82 2.15 0 3.07-1.87 3.75-3.65 3.95.29.25.54.73.54 1.48 0 1.07-.01 1.93-.01 2.2 0 .21.15.46.55.38A8.01 8.01 0 0 0 16 8c0-4.42-3.58-8-8-8Z"/></svg>
    </a>
  </nav>

  <!-- ============ 左侧栏（频道栏） ============ -->
  <aside class="sidebar">
    <!-- ============ 服务器工作区侧栏（进入服务器时替换普通侧栏） ============ -->
    <div id="serverSidebar" class="server-sidebar" hidden>
      <div class="ws-head">
        <div class="ws-icon" id="wsServerIcon">S</div>
        <div class="ws-title">
          <b id="wsServerName">服务器</b>
          <span id="wsServerDesc">服务器工作区</span>
        </div>
        <button type="button" class="ws-head-btn" onclick="wsOpenManage()" title="服务器设置">⚙</button>
      </div>
      <div class="ws-actions" id="wsActions"></div>
      <div class="ws-section"><span>文字频道</span><button type="button" id="wsAddChannelBtn" onclick="wsAddChannelSheet()" title="新建频道">＋</button></div>
      <div class="ws-channels" id="wsChannels"></div>
      <div class="ws-members-line" id="wsMembersLine"></div>
    </div>

    <div class="server-head" id="serverHead" onclick="toggleServerMenu(event)" title="ChatLite 菜单">
      <div class="sh-logo" onclick="event.stopPropagation();goHomeWorkspace()" title="回主页"><img class="js-theme-logo" src="assets/icons/bird-default.png?v=20261220s" alt="ChatLite"></div>
      <div class="sh-name" onclick="event.stopPropagation();goHomeWorkspace()" title="回主页">ChatLite</div>
      <span class="sh-sub">主页</span>
      <button type="button" class="sh-chev-btn" onclick="event.stopPropagation();toggleServerMenu(event)" title="打开菜单" aria-label="打开菜单">
        <svg class="sh-chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="m6 9 6 6 6-6"/></svg>
      </button>
      <div class="server-menu" id="serverMenu" hidden onclick="event.stopPropagation()">
        <button type="button" onclick="serverMenuAction('invite')"><span>🔗</span>复制邀请链接</button>
        <button type="button" onclick="serverMenuAction('favorites')"><span>⭐</span>我的收藏</button>
        <button type="button" onclick="serverMenuAction('servers')"><span>🖥️</span>服务器广场</button>
        <button type="button" onclick="serverMenuAction('api')"><span>🔌</span>开放 API</button>
        <button type="button" onclick="serverMenuAction('roomSettings')"><span>⚙️</span>当前房间设置</button>
        <button type="button" onclick="serverMenuAction('theme')"><span>🎨</span>切换主题</button>
        <button type="button" onclick="serverMenuAction('refresh')"><span>🔄</span>刷新侧栏</button>
        <div class="server-menu-sep"></div>
        <button type="button" onclick="serverMenuAction('chat')"><span>💬</span>返回聊天</button>
      </div>
    </div>

    <div class="search">
      <div class="search-inner">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.35-4.35"/></svg>
        <input type="text" placeholder="搜索好友 / 私信 / 群聊" id="roomSearch">
        <button type="button" class="search-clear" id="roomSearchClear" onclick="sidebarClearSearch()" title="清空" style="display:none">✕</button>
      </div>
    </div>

    <div class="side-overview" id="sideOverview">
      <span class="so-live"><i></i><b id="sideOnlineCount">–</b> 在线</span>
      <span class="so-sep">·</span>
      <span><b id="sideRoomCount"><?php echo count($rooms); ?></b> 个群聊</span>
      <span class="so-spacer"></span>
      <button type="button" class="so-btn" onclick="openGuide()" title="新手指引：每个区域是干嘛的">❓</button>
      <button type="button" class="so-btn" onclick="cycleTheme()" title="快速切换主题（不影响已保存设置）">🎨</button>
      <button type="button" class="so-btn" onclick="sidebarRefresh(true)" title="刷新侧栏">⟳</button>
    </div>

    <!-- ===== build x：父级切换器（主服务器 / 社区 / 服务器） ===== -->
    <div class="parent-switch" id="parentSwitch">
      <button type="button" class="parent-switch-btn" id="parentSwitchBtn" onclick="toggleParentScope(event)">
        <span class="ps-ico" id="parentScopeIcon">🏛️</span>
        <span class="ps-main"><small>当前位置</small><b id="parentScopeName">主服务器</b></span>
        <span class="ps-sub" id="parentScopeSub">官方大厅</span>
        <span class="ps-chev">▾</span>
      </button>
      <div class="parent-menu" id="parentScopeMenu" hidden></div>
    </div>

    <div class="actions">
      <button class="btn-create" onclick="openCreateRoomModal()">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" width="13" height="13"><path d="M12 5v14M5 12h14"/></svg>
        新建群聊
      </button>
      <button class="btn-join" onclick="openJoinRoomModal()">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" width="13" height="13"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M22 11h-6M19 8v6"/><circle cx="9" cy="7" r="4"/></svg>
        加入群聊
      </button>
    </div>

    <!-- ===== 左栏分区：用户 / 服务器 / 系统功能 / 常用群聊 / 通知 ===== -->
    <div class="sidebar-scroll" id="homeSideScroll">

      <section class="side-sec" id="friendsSection">
        <div class="side-sec-head">
          <button type="button" class="cat-toggle" onclick="toggleSideCat('friends')">
            <svg class="cat-chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><path d="m6 9 6 6 6-6"/></svg>
            <span>👤 好友私聊</span>
            <em class="cat-count" id="friendTabCount">0</em>
          </button>
          <button type="button" class="side-sec-add" onclick="openAppView('contacts')" title="通讯录 / 加好友">＋</button>
        </div>
        <div class="side-sec-body">
          <div class="side-friends" id="sideFriendsList">
            <div class="side-empty">正在加载好友…</div>
          </div>
          <div class="side-sec-note">私信只属于你和对方，不受当前位置影响。</div>
        </div>
      </section>

      <section class="side-sec" id="serversSection">
        <div class="side-sec-head">
          <button type="button" class="cat-toggle" onclick="toggleSideCat('servers')">
            <svg class="cat-chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><path d="m6 9 6 6 6-6"/></svg>
            <span>🖥️ 我的服务器</span>
            <em class="cat-count" id="sideServerCount">0</em>
          </button>
          <button type="button" class="side-sec-add" onclick="openAppView('servers')" title="服务器广场">🧭</button>
        </div>
        <div class="side-sec-body">
          <div class="side-servers-list" id="sideServersList">
            <div class="side-empty">正在加载服务器…</div>
          </div>
        </div>
      </section>

      <section class="side-sec" id="appsSection">
        <div class="side-sec-head">
          <button type="button" class="cat-toggle" onclick="toggleSideCat('apps')">
            <svg class="cat-chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><path d="m6 9 6 6 6-6"/></svg>
            <span>✨ 工具与功能</span>
          </button>
        </div>
        <div class="side-sec-body">
          <div class="side-apps-grid" id="sideAppsGrid">
            <button type="button" onclick="openAppView('servers')"><span>🧭</span>服务器广场</button>
            <button type="button" onclick="openAppView('contacts')"><span>📇</span>通讯录</button>
            <button type="button" onclick="openPointsCenter()"><span>🪙</span>积分中心</button>
            <button type="button" onclick="openAppView('games')"><span>🎮</span>游戏中心</button>
            <button type="button" class="easy-extra" onclick="openAppView('moments')"><span>🖼️</span>朋友圈</button>
            <button type="button" class="easy-extra" onclick="openAppView('favorites')"><span>⭐</span>我的收藏</button>
            <button type="button" class="easy-extra" onclick="openAppView('api')"><span>🔌</span>开放 API</button>
            <button type="button" class="easy-extra" onclick="openAppView('miniapps')"><span>🧩</span>小程序</button>
            <?php if ($isAdmin): ?><button type="button" class="easy-extra" onclick="location.href='admin.php'"><span>⚙️</span>管理后台</button><?php endif; ?>
            <button type="button" id="sideAppsMore" class="apps-more-btn" onclick="toggleSideAppsMore()"><span>⋯</span>更多功能</button>
          </div>
          <div class="side-sec-note">常用入口先放着，其他工具点「更多功能」展开。</div>
        </div>
      </section>

      <section class="side-sec" id="roomsSection">
        <div class="side-sec-head">
          <button type="button" class="cat-toggle" onclick="toggleSideCat('rooms')">
            <svg class="cat-chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><path d="m6 9 6 6 6-6"/></svg>
            <span>💬 群聊</span>
            <em class="cat-count" id="roomCatCount"><?php echo count($rooms); ?></em>
            <span class="side-count-ghost" id="roomTabCount" style="display:none"><?php echo count($rooms); ?></span>
          </button>
          <button type="button" class="side-sec-add" onclick="openCreateRoomModal()" title="新建群聊">＋</button>
        </div>
        <div class="side-sec-body">
          <div class="side-scope-hint" id="roomScopeHint">正在看：主服务器</div>
          <div class="room-list" id="roomListMobile">
            <?php foreach ($rooms as $r):
              $locked = !empty($r['password']);
              $active = ($r['id'] === 'lobby');
              $icon = $r['id'] === 'lobby' ? '🏠' : ($locked ? '🔒' : '💬');
              $ravatar = (string)($r['avatar'] ?? '');
              $plabels = chatlite_room_parent_labels($r);
            ?>
            <div class="room-item rich <?php echo $active?'active':''; ?>"
                 data-room="<?php echo htmlspecialchars($r['id']); ?>"
                 data-avatar="<?php echo htmlspecialchars($ravatar); ?>"
                 data-locked="<?php echo $locked?'1':'0'; ?>"
                 data-name="<?php echo htmlspecialchars($r['name']); ?>"
                 data-desc="<?php echo htmlspecialchars($r['desc'] ?? ''); ?>"
                 data-owner-name="<?php echo htmlspecialchars($r['owner_name'] ?? ''); ?>"
                 data-owner-id="<?php echo htmlspecialchars($r['owner_id'] ?? ''); ?>"
                 onclick="switchRoom('<?php echo htmlspecialchars($r['id']); ?>')">
              <div class="room-body">
                <div class="room-name-row">
                  <span class="room-hash"><?php if ($ravatar !== ''): ?><img class="room-avatar-img" src="uploads/avatars/<?php echo htmlspecialchars(rawurlencode($ravatar)); ?>" alt="" onerror="this.remove()"><span class="room-fb"><?php echo htmlspecialchars($icon); ?></span><?php else: echo $icon; endif; ?></span>
                  <span class="room-name"><?php echo htmlspecialchars($r['name']); ?></span>
                </div>
                <div class="room-parent-badge"><?php echo htmlspecialchars(implode(' · ', $plabels)); ?></div>
                <div class="room-preview"><?php echo htmlspecialchars($r['desc'] ?? ($r['id']==='lobby' ? '公开大厅 · 所有用户都在这里' : '群聊')); ?></div>
              </div>
            </div>
            <?php endforeach; ?>
          </div>
        </div>
      </section>

      <section class="side-sec" id="noticesSection">
        <div class="side-sec-head">
          <button type="button" class="cat-toggle" onclick="toggleSideCat('notices')">
            <svg class="cat-chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><path d="m6 9 6 6 6-6"/></svg>
            <span>🔔 通知</span>
            <em class="cat-count" id="noticeUnreadCount" style="display:none">0</em>
          </button>
          <button type="button" class="side-sec-add" onclick="clearAllNotices()" title="清空通知">🧹</button>
        </div>
        <div class="side-sec-body">
          <div class="side-notice-tools">
            <button class="btn-sm primary" onclick="requestNotificationPermission()">🔔 桌面通知</button>
            <button class="btn-sm" onclick="markNoticesRead()">✓ 全部已读</button>
          </div>
          <div class="room-list" id="sideNoticeList">
            <div class="empty-hint" style="padding:20px 0">暂无系统通知<br><span style="font-size:11px;opacity:.7">登录、新消息等会显示在这</span></div>
          </div>
        </div>
      </section>

      <!-- 首页下半区：节日特效 + 烟火气 -->
      <div class="home-bottom" id="homeBottom">
        <div id="homeSeasonSlot" class="home-season-slot"></div>
        <div id="homeVibe" class="home-vibe"></div>
      </div>
    </div>

    <div class="sidebar-footer">
      <div class="me" onclick="openDrawer('me')">
        <!-- 头像可点击切换状态：在线 / 离开 / 勿扰 / 隐身 -->
        <?php
          $me_avatar_src = '';
          if (!empty($user['avatar'])) {
            $me_avatar_src = (strpos($user['avatar'], 'preset_') === 0)
              ? 'assets/avatars/' . $user['avatar']
              : 'uploads/avatars/' . $user['avatar'];
          }
        ?>
        <?php if ($me_avatar_src && file_exists(__DIR__ . '/' . $me_avatar_src)): ?>
          <div class="me-avatar"><img src="<?php echo $me_avatar_src; ?>" alt=""></div>
        <?php else: ?>
          <div class="me-avatar" id="meAvatarFallback"><?php echo mb_substr($user['name'], 0, 1); ?></div>
        <?php endif; ?>
        <div class="me-info">
          <div class="me-name"><?php echo htmlspecialchars($user['name']); ?></div>
          <div class="me-code">ID: <?php echo htmlspecialchars($user['code']); ?></div>
        </div>
      </div>
      <button class="me-icon" onclick="openDrawer('me');event.stopPropagation()" title="设置">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09a1.65 1.65 0 0 0-1-1.51 1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
      </button>
      <a class="sidebar-gh" href="<?php echo GITHUB_URL; ?>" target="_blank" rel="noopener" title="GitHub · @<?php echo GITHUB_USER; ?>">
        <svg viewBox="0 0 16 16" aria-hidden="true"><path d="M8 0C3.58 0 0 3.58 0 8c0 3.54 2.29 6.53 5.47 7.59.4.07.55-.17.55-.38 0-.19-.01-.82-.01-1.49-2.01.37-2.53-.49-2.69-.94-.09-.23-.48-.94-.82-1.13-.28-.15-.68-.52-.01-.53.63-.01 1.08.58 1.23.82.72 1.21 1.87.87 2.33.66.07-.52.28-.87.51-1.07-1.78-.2-3.64-.89-3.64-3.95 0-.87.31-1.59.82-2.15-.08-.2-.36-1.02.08-2.12 0 0 .67-.21 2.2.82a7.42 7.42 0 0 1 2-.27c.68 0 1.36.09 2 .27 1.53-1.04 2.2-.82 2.2-.82.44 1.1.16 1.92.08 2.12.51.56.82 1.27.82 2.15 0 3.07-1.87 3.75-3.65 3.95.29.25.54.73.54 1.48 0 1.07-.01 1.93-.01 2.2 0 .21.15.46.55.38A8.01 8.01 0 0 0 16 8c0-4.42-3.58-8-8-8Z"/></svg>
      </a>
    </div>
  </aside>

  <!-- ============ 主区 ============ -->
  <main class="main">
    <div class="chat-header">
      <button class="icon-btn mobile-back" title="返回房间列表" onclick="backToRoomList()" style="display:none">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M15 18l-6-6 6-6"/></svg>
      </button>
      <div class="room-info">
        <div class="room-icon" id="headerIcon">🏠</div>
        <div class="room-titles">
          <div class="title" id="currentRoomName">大厅</div>
          <div class="subtitle" id="currentRoomSub">PUBLIC · 公开大厅</div>
        </div>
      </div>
      <div class="room-actions">
        <button class="icon-btn voice-call-btn" id="voiceCallBtn" title="语音通话" onclick="startVoiceCall()">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
        </button>
        <button class="icon-btn voice-call-btn" id="videoCallBtn" title="视频通话" onclick="startVideoCall()">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="23 7 16 12 23 17 23 7"/><rect x="1" y="5" width="15" height="14" rx="2"/></svg>
        </button>
        <button class="icon-btn" title="搜索消息" onclick="openMessageSearch()">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.35-4.35"/></svg>
        </button>
        <button class="icon-btn" title="置顶消息" onclick="openPinnedModal()">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 17v5M9 10.76V6.41a1 1 0 0 1 .7-.95 1 1 0 0 0 .7-.95V4M14 4v.51a1 1 0 0 0 .7.95 1 1 0 0 1 .7.95v4.35M15 12c-.83 1.33-2 2.6-3 4-1 1.5-1 4 0 5 1.5 1 5 1 5-1V12"/></svg>
        </button>
        <button class="icon-btn" title="主题" onclick="cycleTheme()">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="13.5" cy="6.5" r=".5"/><circle cx="17.5" cy="10.5" r=".5"/><circle cx="8.5" cy="7.5" r=".5"/><circle cx="6.5" cy="12.5" r=".5"/><path d="M12 2C6.5 2 2 6.5 2 12s4.5 10 10 10c.926 0 1.648-.746 1.648-1.688 0-.437-.18-.835-.437-1.125-.29-.289-.438-.652-.438-1.125a1.64 1.64 0 0 1 1.668-1.668h1.996c3.051 0 5.555-2.503 5.555-5.554C21.965 6.012 17.461 2 12 2z"/></svg>
        </button>
        <button class="icon-btn divider" title="群详情" onclick="openRoomDetail()">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 7v10a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-6l-2-2H5a2 2 0 0 0-2 2z"/></svg>
        </button>
        <button class="icon-btn" title="朋友圈" onclick="openAppView('moments')">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20V3H6.5A2.5 2.5 0 0 0 4 5.5v14z"/><path d="M8 7h8M8 11h8M8 15h4"/></svg>
        </button>
        <button class="icon-btn" title="游戏中心" onclick="openAppView('games')">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="6" width="20" height="12" rx="2"/><path d="M6 12h4m-2-2v4M15 11h.01M18 13h.01"/></svg>
        </button>
        <button class="icon-btn" id="muteBtn" title="消息免打扰" onclick="toggleMute()">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9M13.73 21a2 2 0 0 1-3.46 0"/></svg>
        </button>
        <button class="icon-btn" title="导出聊天记录" onclick="openExportModal()">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3"/></svg>
        </button>
        <button class="icon-btn" title="成员" id="membersBtn" onclick="openMembersPanel()">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg>
        </button>
        <?php if ($isAdmin): ?>
        <button class="icon-btn" title="管理后台" onclick="location.href='admin.php'">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 20h9M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4z"/></svg>
        </button>
        <?php endif; ?>
        <button class="icon-btn" title="退出" onclick="doLogout()">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/></svg>
        </button>
      </div>
    </div>

    <div class="chat-bg-layer" id="chatBgLayer"></div>
    <div class="pinned-bar" id="pinnedBar" hidden onclick="openPinnedModal()">
      <span class="pin-ic">📌</span><span class="pin-txt" id="pinnedPreview"></span><span class="pin-count" id="pinnedCount"></span>
    </div>
    <div class="typing-indicator" id="typingIndicator" style="display:none"></div>
    <div class="messages" id="messages">
      <div class="empty-state">
        <div class="emoji">💬</div>
        <div>还没有消息，来发第一条吧～</div>
        <div class="hint">按 Enter 发送 · Shift+Enter 换行</div>
      </div>
    </div>

    <div class="input-area" style="position:relative">
      <div class="composer" id="composerBox">
        <div class="reply-bar" id="replyBar" hidden>
          <span class="reply-bar-arrow">↩</span>
          <div class="reply-bar-body"><span class="reply-bar-label">回复 <b id="replyBarName"></b></span><span class="reply-bar-text" id="replyBarText"></span></div>
          <button type="button" class="reply-bar-cancel" onclick="cancelReply()" title="取消回复">✕</button>
        </div>
        <textarea id="msgInput" rows="1" placeholder="给本频道发消息... (Enter 发送, Shift+Enter 换行)"></textarea>
        <div class="composer-bar">
          <div class="input-toolbar">
            <button class="icon-btn" title="表情" onclick="toggleEmoji()">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M8 14s1.5 2 4 2 4-2 4-2M9 9h.01M15 9h.01"/></svg>
            </button>
            <button class="icon-btn" title="发送图片" onclick="document.getElementById('imgUpload').click()">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="m21 15-5-5L5 21"/></svg>
            </button>
            <input type="file" id="imgUpload" accept="image/*" style="display:none" onchange="uploadImage(this)">
            <button class="icon-btn" id="voiceBtn" title="按住说话" onmousedown="startVoice()" onmouseup="stopVoice()" ontouchstart="startVoice()" ontouchend="stopVoice()">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="9" y="2" width="6" height="12" rx="3"/><path d="M5 10a7 7 0 0 0 14 0M12 17v4m-3 0h6"/></svg>
            </button>
            <!-- 手机端：其余功能收进「⋯」面板，避免工具栏被截断 -->
            <div class="composer-secondary" id="composerSecondary">
              <button class="icon-btn" title="发送文件" onclick="document.getElementById('fileUpload').click()">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m21.44 11.05-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48"/></svg>
              </button>
              <input type="file" id="fileUpload" style="display:none" onchange="uploadFile(this)">
              <button class="icon-btn" id="locBtn" title="发送位置" onclick="sendLocation()">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 21s-7-5.1-7-11a7 7 0 0 1 14 0c0 5.9-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/></svg>
              </button>
              <button class="icon-btn" id="redpacketBtn" title="发红包" onclick="openRedPacketModal()">🧧</button>
              <button class="icon-btn" id="pollBtn" title="发起群投票" onclick="openPollModal()">📊</button>
              <button class="icon-btn" id="solitaireBtn" title="发起群接龙" onclick="openSolitaireModal()">📋</button>
              <button class="icon-btn" id="mentionBtn" title="@ 提醒某人" onclick="openMentionPicker()">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="4"/><path d="M16 8v5a3 3 0 0 0 6 0v-1a10 10 0 1 0-3.92 7.94"/></svg>
              </button>
              <button class="icon-btn" id="searchBtn" title="搜索聊天记录" onclick="openSearchModal()">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
              </button>
            </div>
            <button class="icon-btn composer-more-btn" id="composerMoreBtn" title="更多功能" onclick="toggleComposerMore(event)">⋯</button>
          </div>
          <button class="send-btn" id="sendBtn" onclick="sendMessage()" title="发送">
            <svg viewBox="0 0 24 24" fill="currentColor"><path d="M2.01 21 23 12 2.01 3 2 10l15 2-15 2z"/></svg>
          </button>
        </div>
      </div>
    </div>
  </main>

  <!-- ============ 右侧成员栏（Discord 风格） ============ -->
  <aside class="members" id="membersPanel" aria-label="成员列表">
    <div class="members-head"><span>成员</span><span class="mh-count" id="membersCount">—</span><button class="members-close" onclick="closeMembersPanel()" title="关闭">✕</button></div>
    <div id="membersList"><div class="members-empty">加载中…</div></div>
  </aside>

  <!-- ============ 右抽屉 ============ -->
  <aside class="drawer" id="drawer" style="display:none">
    <div class="drawer-header">
      <div class="drawer-title">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="20" height="20"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
        我的 ChatLite
      </div>
      <button class="drawer-close" onclick="closeDrawer()">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" width="20" height="20"><path d="M18 6 6 18M6 6l12 12"/></svg>
      </button>
    </div>

    <div class="drawer-tabs">
      <div class="drawer-tab active" data-tab="me" onclick="switchDrawerTab('me',this)">个人资料</div>
      <div class="drawer-tab" data-tab="friends" onclick="switchDrawerTab('friends',this)">好友与申请</div>
    </div>

    <div class="drawer-body">
      <!-- 个人资料 tab -->
      <div class="drawer-pane" id="pane-me">
        <div class="me-hero">
          <div class="me-avatar-lg" onclick="document.getElementById('avatarUploadDrawer').click()">
            <?php
              $avatar_src = '';
              if (!empty($user['avatar'])) {
                $avatar_src = (strpos($user['avatar'], 'preset_') === 0)
                  ? 'assets/avatars/' . $user['avatar']
                  : 'uploads/avatars/' . $user['avatar'];
              }
            ?>
            <?php if ($avatar_src && file_exists(__DIR__ . '/' . $avatar_src)): ?>
              <img id="drawerAvatarImg" src="<?php echo $avatar_src; ?>" alt="">
            <?php else: ?>
              <span id="drawerAvatarFallback"><?php echo mb_substr($user['name'], 0, 1); ?></span>
            <?php endif; ?>
            <div class="upload-hint">点击上传/选择</div>
          </div>
          <input type="file" id="avatarUploadDrawer" accept="image/*" style="display:none" onchange="uploadAvatar(this)">
          <div class="me-name-lg" id="drawerName"><?php echo htmlspecialchars($user['name']); ?></div>
          <div class="me-meta">
            好友号: <?php echo htmlspecialchars($user['code']); ?><br>
            邮箱: <?php echo htmlspecialchars($user['email'] ?? '—'); ?>
          </div>
        </div>

        <!-- 头像模式：预设 / 自定义上传 / 本机图片 -->
        <div class="section-title">头像模式</div>
        <div class="avatar-mode-tabs" id="avatarModeTabs">
          <button type="button" class="avatar-mode-tab" data-avmode="preset" onclick="switchAvatarMode('preset')">预设头像</button>
          <button type="button" class="avatar-mode-tab" data-avmode="custom" onclick="switchAvatarMode('custom')">自定义头像</button>
          <button type="button" class="avatar-mode-tab" data-avmode="local" onclick="switchAvatarMode('local')">本机图片</button>
        </div>

        <div class="avatar-mode-pane" id="avPane-preset">
          <div class="avatar-opt-row">
            <button type="button" class="avatar-opt" data-av="" onclick="setPresetAvatar('')" title="默认（名字首字）"><?php echo htmlspecialchars(mb_substr($user['name'], 0, 1)); ?></button>
            <button type="button" class="avatar-opt" data-av="preset_bear.png" onclick="setPresetAvatar('preset_bear.png')" title="🐻 小熊"><img src="assets/avatars/preset_bear.png" alt="小熊"></button>
          </div>
          <div class="avatar-mode-hint">系统自带头像，不占服务器空间，所有设备可见。</div>
        </div>

        <div class="avatar-mode-pane" id="avPane-custom" hidden>
          <div class="avatar-drop" id="avatarDrop" onclick="document.getElementById('avatarUploadDrawer').click()">
            <div class="avatar-drop-preview" id="avatarCustomPreview">📷</div>
            <div class="avatar-drop-text">
              <b>点击上传 / 把图片拖到这里</b>
              <small>支持 JPG / PNG / GIF / WebP，不超过 2MB<br>静态图自动居中裁成方形，GIF 保留动图</small>
            </div>
          </div>
          <div class="avatar-custom-actions">
            <button type="button" class="avatar-mini-btn primary" onclick="document.getElementById('avatarUploadDrawer').click()">选择图片</button>
            <button type="button" class="avatar-mini-btn" onclick="setPresetAvatar('')">恢复默认</button>
          </div>
        </div>

        <div class="avatar-mode-pane" id="avPane-local" hidden>
          <div class="avatar-drop" id="avatarLocalDrop" onclick="document.getElementById('avatarLocalUpload').click()">
            <div class="avatar-drop-preview" id="avatarLocalPreview">🖼️</div>
            <div class="avatar-drop-text">
              <b>选择本机图片</b>
              <small>只保存在你的浏览器（localStorage），不上传服务器，别人看不到</small>
            </div>
          </div>
          <input type="file" id="avatarLocalUpload" accept="image/*" style="display:none" onchange="uploadLocalAvatar(this)">
          <div class="avatar-custom-actions">
            <button type="button" class="avatar-mini-btn" onclick="clearLocalAvatar();updateAvatarPickers();">清除本机图片</button>
          </div>
        </div>

        <div class="field">
          <label>显示名称</label>
          <input type="text" id="profileName" value="<?php echo htmlspecialchars($user['name']); ?>" maxlength="20">
        </div>
        <div class="field">
          <label>个人简介</label>
          <textarea id="profileBio" maxlength="120" placeholder="介绍一下自己..."></textarea>
        </div>
        <div class="field">
          <label>QQ 号</label>
          <input type="text" id="profileQQ" maxlength="15" placeholder="QQ 号（可选）">
        </div>

        <div class="section-title">🔑 修改密码</div>
        <div class="field">
          <label>当前密码</label>
          <input type="password" id="pwdOld" maxlength="64" placeholder="输入当前密码" autocomplete="current-password">
        </div>
        <div class="field">
          <label>新密码</label>
          <input type="password" id="pwdNew" maxlength="64" placeholder="至少 4 个字符" autocomplete="new-password">
        </div>
        <div class="field">
          <label>确认新密码</label>
          <input type="password" id="pwdNew2" maxlength="64" placeholder="再输一遍新密码" autocomplete="new-password">
        </div>
        <button class="mini-btn" style="width:100%;padding:11px;margin-top:4px" onclick="changePassword()">修改密码</button>

        <div class="section-title">主题</div>
        <div class="bg-grid" id="themeGrid">
          <div class="bg-swatch" data-theme="default" style="background:linear-gradient(135deg,#5865f2,#313338)" onclick="switchTheme('default');renderThemeActive()"><span>默认</span></div>
          <div class="bg-swatch" data-theme="dark" style="background:linear-gradient(135deg,#8e9aff,#111214)" onclick="switchTheme('dark');renderThemeActive()"><span>午夜</span></div>
          <div class="bg-swatch" data-theme="warm" style="background:linear-gradient(135deg,#f08c3c,#241a15)" onclick="switchTheme('warm');renderThemeActive()"><span>暖阳</span></div>
          <div class="bg-swatch" data-theme="nature" style="background:linear-gradient(135deg,#4caf50,#142118)" onclick="switchTheme('nature');renderThemeActive()"><span>松林</span></div>
          <div class="bg-swatch" data-theme="ocean" style="background:linear-gradient(135deg,#00b4d8,#0c1620)" onclick="switchTheme('ocean');renderThemeActive()"><span>深海</span></div>
          <div class="bg-swatch" data-theme="sunset" style="background:linear-gradient(135deg,#e07050,#1c131c)" onclick="switchTheme('sunset');renderThemeActive()"><span>暮紫</span></div>
        </div>

        <div class="section-title">聊天背景</div>
        <div class="bg-grid" id="bgGrid">
          <div class="bg-swatch" data-bg="none" style="background:var(--bg)" onclick="setChatBg('none')"><span>默认</span></div>
          <div class="bg-swatch" data-bg="grad1" style="background:linear-gradient(135deg,#e0e7ff,#fce7f3)" onclick="setChatBg('grad1')"><span>淡紫</span></div>
          <div class="bg-swatch" data-bg="grad2" style="background:linear-gradient(135deg,#d1fae5,#e0f2fe)" onclick="setChatBg('grad2')"><span>清新</span></div>
          <div class="bg-swatch" data-bg="grad3" style="background:linear-gradient(135deg,#fef3c7,#ffe4e6)" onclick="setChatBg('grad3')"><span>暖黄</span></div>
          <div class="bg-swatch" data-bg="dots" style="background:#f8fafc url('data:image/svg+xml;utf8,<svg xmlns=\"http://www.w3.org/2000/svg\" width=\"20\" height=\"20\"><circle cx=\"3\" cy=\"3\" r=\"1.5\" fill=\"%23cbd5e1\"/></svg>')" onclick="setChatBg('dots')"><span>圆点</span></div>
          <div class="bg-swatch" data-bg="bird" style="background:url('assets/backgrounds/bg_bird_pattern.jpg') center/cover" onclick="setChatBg('bird')"><span>小鸟</span></div>
          <div class="bg-swatch" data-bg="custom" style="background:linear-gradient(135deg,#94a3b8,#64748b);display:flex;align-items:center;justify-content:center;color:#fff;font-size:11px" onclick="document.getElementById('bgUpload').click()">＋自定义</div>
        </div>
        <input type="file" id="bgUpload" accept="image/*" style="display:none" onchange="uploadChatBg(this)">
        <div class="bg-actions">
          <button class="mini-btn" onclick="setChatBg('none')">恢复默认背景</button>
        </div>
        <div class="bg-blur-row">
          <span>背景模糊</span>
          <input type="range" id="bgBlurRange" min="0" max="10" step="1" value="0" oninput="setChatBgBlur(this.value)">
          <span id="bgBlurVal" style="min-width:22px;text-align:right">0</span>
        </div>

        <div class="section-title">偏好设置</div>
        <div class="toggle-row" onclick="togglePref('magnetic')">
          <div>
            <div class="label-main">磁流体暗效果</div>
            <div class="label-sub">关闭后将使用纯色背景</div>
          </div>
          <div class="toggle" id="toggle-magnetic"></div>
        </div>
        <div class="toggle-row" onclick="togglePref('fastlogin')">
          <div>
            <div class="label-main">快捷登录设置</div>
            <div class="label-sub">自动登录免输入密码</div>
          </div>
          <div class="toggle" id="toggle-fastlogin"></div>
        </div>
        <div class="toggle-row" onclick="openAppLockModal()">
          <div>
            <div class="label-main">🔒 应用锁（设备锁）</div>
            <div class="label-sub" id="appLockSub">设置 PIN 后打开 ChatLite 需验证</div>
          </div>
          <div class="toggle" id="toggle-applock"></div>
        </div>
        <div class="toggle-row" onclick="openKeywordModal()">
          <div>
            <div class="label-main">🔑 关键词提醒</div>
            <div class="label-sub" id="keywordSub">命中关键词时即使免打扰也会提醒</div>
          </div>
          <div class="toggle" id="toggle-keyword"></div>
        </div>

        <div class="section-title">安全等级</div>
        <div class="seg" id="safetySeg">
          <button data-level="easy" onclick="setSafety('easy',this)">便捷</button>
          <button data-level="standard" class="active" onclick="setSafety('standard',this)">标准</button>
          <button data-level="strict" onclick="setSafety('strict',this)">严格</button>
        </div>
        <div style="font-size:11px;color:var(--text-secondary);margin-top:6px;line-height:1.5">
          便捷不验证，标准滑块验证，严格滑块+邮箱双验证
        </div>

        <button class="logout-btn" onclick="doLogout()">🚪 退出登录</button>
      </div>

      <!-- 好友与申请 tab -->
      <div class="drawer-pane" id="pane-friends" style="display:none">
        <button class="add-btn" style="width:100%;justify-content:center;margin-bottom:14px" onclick="openAddFriendModal()">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" width="14" height="14"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M19 8v6M22 11h-6"/></svg>
          添加好友
        </button>
        <button class="add-btn" style="width:100%;justify-content:center;margin-bottom:14px;background:var(--bg);color:var(--text-primary);border:1px solid var(--border)" onclick="openAppView('contacts')">
          👥 打开通讯录
        </button>

        <div class="section-title">我的好友 <span id="friendCount" style="font-size:11px;color:var(--accent);text-transform:none;letter-spacing:0;margin-left:4px">0</span></div>
        <div class="friend-list" id="friendList"></div>

        <div class="section-title">收到的申请 <span id="recvCount" style="font-size:11px;color:var(--accent);text-transform:none;letter-spacing:0;margin-left:4px">0</span></div>
        <div class="friend-list" id="recvList"></div>

        <div class="section-title">已发送的申请 <span id="sentCount" style="font-size:11px;color:var(--accent);text-transform:none;letter-spacing:0;margin-left:4px">0</span></div>
        <div class="friend-list" id="sentList"></div>
      </div>
    </div>
  </aside>
</div>

<!-- ============ 微信式底部导航（移动端） ============ -->
<nav class="tabbar" id="tabbar" aria-label="主导航">
  <button class="tabbar-btn active" data-tab="chat" onclick="appSwitchTab('chat')">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>
    <span>消息</span>
  </button>
  <button class="tabbar-btn" data-tab="contacts" onclick="appSwitchTab('contacts')">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M17 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9.5" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg>
    <span>通讯录</span>
  </button>
  <button class="tabbar-btn" data-tab="discover" onclick="appSwitchTab('discover')">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><circle cx="12" cy="12" r="9"/><path d="m15.5 8.5-2 5-5 2 2-5 5-2z"/></svg>
    <span>发现</span>
  </button>
  <button class="tabbar-btn" data-tab="servers" onclick="appSwitchTab('servers')">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><rect x="3" y="4" width="18" height="7" rx="2"/><rect x="3" y="13" width="18" height="7" rx="2"/><path d="M7 7.5h.01M7 16.5h.01"/></svg>
    <span>服务器</span>
  </button>
</nav>

<!-- ============ 社交视图层（朋友圈 / 发现 / 通讯录 / 我 / 游戏 / 社区） ============ -->
<div class="view-layer" id="viewLayer" hidden>
  <div class="view-head" id="viewHead"></div>
  <div class="view-body" id="viewBody"></div>
</div>

<!-- ============ 游戏运行层 ============ -->
<div class="game-overlay" id="gameOverlay" hidden>
  <div class="game-bar">
    <button onclick="closeGameOverlay()" title="关闭游戏">✕</button>
    <div class="gb-title" id="gameTitle">游戏</div>
    <button onclick="reloadGame()" title="重新加载">↻</button>
    <button onclick="toggleGameFullscreen()" title="全屏">⛶</button>
    <a id="gameRepoLink" href="#" target="_blank" rel="noopener" title="查看源码" style="display:none">源</a>
    <a id="gameOpenLink" href="#" target="_blank" rel="noopener" title="新窗口打开">↗</a>
  </div>
  <div class="game-frame-wrap">
    <div class="game-loading" id="gameLoading">
      <div class="spinner"></div>
      <span>正在加载游戏…</span>
      <span style="font-size:11px;opacity:.7">打不开就点右上角 ↗ 新窗口运行</span>
    </div>
    <iframe id="gameFrame" src="about:blank" allow="fullscreen; autoplay; gamepad; clipboard-write" referrerpolicy="no-referrer" title="游戏画面"></iframe>
  </div>
</div>

<!-- ============ GitHub 小猫入口 ============ -->
<a class="github-cat" href="<?php echo GITHUB_URL; ?>" target="_blank" rel="noopener" title="GitHub 开源主页">
  <span class="gh-tip">GitHub · @<?php echo GITHUB_USER; ?></span>
  <svg viewBox="0 0 16 16" aria-hidden="true"><path d="M8 0C3.58 0 0 3.58 0 8c0 3.54 2.29 6.53 5.47 7.59.4.07.55-.17.55-.38 0-.19-.01-.82-.01-1.49-2.01.37-2.53-.49-2.69-.94-.09-.23-.48-.94-.82-1.13-.28-.15-.68-.52-.01-.53.63-.01 1.08.58 1.23.82.72 1.21 1.87.87 2.33.66.07-.52.28-.87.51-1.07-1.78-.2-3.64-.89-3.64-3.95 0-.87.31-1.59.82-2.15-.08-.2-.36-1.02.08-2.12 0 0 .67-.21 2.2.82a7.42 7.42 0 0 1 2-.27c.68 0 1.36.09 2 .27 1.53-1.04 2.2-.82 2.2-.82.44 1.1.16 1.92.08 2.12.51.56.82 1.27.82 2.15 0 3.07-1.87 3.75-3.65 3.95.29.25.54.73.54 1.48 0 1.07-.01 1.93-.01 2.2 0 .21.15.46.55.38A8.01 8.01 0 0 0 16 8c0-4.42-3.58-8-8-8Z"/></svg>
</a>

<!-- 添加好友弹窗 -->
<div class="modal-overlay" id="addFriendModal">
  <div class="modal-box" style="max-width:420px">
    <h3>👥 添加好友</h3>
    <div style="position:relative;margin-bottom:10px">
      <input type="text" id="addFriendSearch" placeholder="搜索好友号或昵称…" maxlength="20"
             style="width:100%;padding:11px 13px 11px 38px;border:1px solid var(--border);border-radius:10px;background:var(--bg);color:var(--text-primary);font-size:14px;outline:none;box-sizing:border-box"
             oninput="searchAddFriend()">
      <svg viewBox="0 0 24 24" fill="none" stroke="var(--text-secondary)" stroke-width="2" width="16" height="16" style="position:absolute;left:12px;top:50%;transform:translateY(-50%)"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
    </div>
    <div class="hint-line" style="margin-bottom:8px">以下为当前可添加的用户（已是好友的不会显示）</div>
    <div id="addFriendList" style="max-height:46vh;overflow-y:auto;display:flex;flex-direction:column;gap:8px"></div>
    <div class="btn-row" style="margin-top:14px">
      <button class="btn-cancel" onclick="closeModal('addFriendModal')">关闭</button>
    </div>
  </div>
</div>

<!-- 联机对战邀请弹窗 -->
<div class="modal-overlay" id="inviteModal">
  <div class="modal-box">
    <h3>⚔️ 发起联机对战</h3>
    <div class="form-group">
      <label>选择对手（好友）</label>
      <select id="inviteFriendSel" style="width:100%;padding:10px 13px;border:1px solid var(--border);border-radius:10px;background:var(--bg);color:var(--text-primary);font-size:14px;outline:none;box-sizing:border-box"><option value="">加载中…</option></select>
    </div>
    <div class="form-group">
      <label>游戏类型</label>
      <select id="inviteTypeSel" style="width:100%;padding:10px 13px;border:1px solid var(--border);border-radius:10px;background:var(--bg);color:var(--text-primary);font-size:14px;outline:none;box-sizing:border-box">
        <option value="gomoku">五子棋</option>
        <option value="reversi">黑白棋</option>
        <option value="chess">国际象棋</option>
      </select>
    </div>
    <div class="hint-line">对方同意后自动开局，双方轮流落子</div>
    <div class="btn-row">
      <button class="btn-cancel" onclick="closeModal('inviteModal')">取消</button>
      <button class="btn-confirm" onclick="sendInvite()">发送邀请</button>
    </div>
  </div>
</div>

<!-- 收到的对战邀请弹窗 -->
<div class="modal-overlay" id="inviteInModal">
  <div class="modal-box">
    <h3>⚔️ 对战邀请</h3>
    <p id="inviteInText" style="font-size:14px;color:var(--text-primary);line-height:1.6;margin:0 0 8px">收到对战邀请</p>
    <div class="btn-row">
      <button class="btn-cancel" onclick="declineInvite()">拒绝</button>
      <button class="btn-confirm" onclick="acceptInvite()">同意开战</button>
    </div>
  </div>
</div>

<!-- 联机对局视图 -->
<div class="modal-overlay" id="onlineGameModal">
  <div class="modal-box" style="max-width:520px">
    <h3>⚔️ <span id="ogTitle">联机对局</span></h3>
    <div id="ogStage" style="display:flex;justify-content:center;min-height:120px"></div>
    <div id="ogStatus" style="font-size:13px;color:var(--text-secondary);margin-top:10px;text-align:center;line-height:1.6"></div>
    <div class="btn-row">
      <button class="btn-cancel" onclick="closeOnlineGame()">退出对局</button>
      <button class="btn-confirm btn-danger" style="background:var(--danger)" onclick="resignOnlineGame()">认输</button>
    </div>
  </div>
</div>

<!-- ============ 模态：新手指引 ============ -->
<div class="modal-overlay" id="guideModal" onclick="if(event.target===this)closeModal('guideModal')">
  <div class="modal-box guide-box">
    <h3>🧭 一分钟看懂 ChatLite</h3>
    <div class="guide-list">
      <div class="guide-step"><span class="gs-n">1</span><div><b>先看左上角「当前位置」</b><p>它决定左侧「群聊」里显示哪个圈子的群聊：主服务器 = 官方大厅；也可以切到某个社区或服务器。好友私聊永远不受影响。</p></div></div>
      <div class="guide-step"><span class="gs-n">2</span><div><b>想聊天：新建 / 加入群聊</b><p>点蓝色「新建群聊」或「加入群聊」。新建时可以勾选多个归属，一个群聊能同时出现在几个圈子里。</p></div></div>
      <div class="guide-step"><span class="gs-n">3</span><div><b>想有自己的圈子：建服务器 / 建社区</b><p>「服务器广场」里可以建服务器、在服务器里开频道；VIP 和版主还能建社区，把多个服务器收进来。不想公开归属人，所以别人的服务器不会写是谁建的。</p></div></div>
      <div class="guide-step"><span class="gs-n">4</span><div><b>想赚积分：去「积分中心」</b><p>积分（积分）不能充值：在独立的「积分中心」里每日签到、做任务、在积分商店兑换，玩小游戏也能赚。建群聊 / 建服务器会花积分，身份越高越便宜；连续签到和做任务还能自动升 VIP。</p></div></div>
      <div class="guide-step"><span class="gs-n">5</span><div><b>管群和找记录</b><p>群主或管理员点右上角「群详情」，可以改群归属、清空或删除群聊；点放大镜「🔍」可以按关键词、类型、发送人、日期找聊天记录。</p></div></div>
    </div>
    <div class="btn-row"><button class="btn-confirm" onclick="closeModal('guideModal')">知道啦，开始聊天</button></div>
  </div>
</div>

<!-- ============ 模态：新建群聊 ============ -->
<div class="modal-overlay" id="createRoomModal">
  <div class="modal-box">
    <h3>➕ 新建群聊</h3>
    <div class="form-group">
      <label>群聊名称</label>
      <input type="text" id="newRoomName" maxlength="20" placeholder="例如：技术交流">
    </div>
    <div class="form-group">
      <label>群聊描述（可选）</label>
      <textarea id="newRoomDesc" maxlength="80" placeholder="简单介绍一下这个房间..." style="min-height:60px;padding:9px 12px;border:1px solid var(--border);border-radius:9px;background:var(--bg);color:var(--text-primary);font-family:inherit;width:100%;box-sizing:border-box;outline:none"></textarea>
    </div>
    <div class="form-group">
      <label>访问密码（可选，留空则公开）</label>
      <input type="text" id="newRoomPwd" maxlength="30" placeholder="留空则不需要密码">
    </div>
    <div class="form-group">
      <label>归属父级（可多选，群聊可同时挂在多个父级下）</label>
      <div class="parent-pick" id="newRoomParents"><div class="tiny-empty">加载中…</div></div>
    </div>
    <div class="create-cost-line" id="newRoomCost">普通用户 60 积分 / 群聊 · VIP 40 · 版主 30 · 管理员免费</div>
    <div class="btn-row">
      <button class="btn-cancel" onclick="closeModal('createRoomModal')">取消</button>
      <button class="btn-confirm" onclick="submitCreateRoom()">创建</button>
    </div>
  </div>
</div>

<!-- ============ 模态：群聊创建成功 · 邀请卡片 ============ -->
<div class="modal-overlay" id="roomInviteModal" onclick="if(event.target===this)enterCreatedRoom()">
  <div class="modal-box" style="max-width:400px">
    <h3>🎉 群聊创建成功</h3>
    <div style="text-align:center;margin:6px 0 10px">
      <img id="roomInvitePreview" alt="邀请卡片" style="width:100%;max-width:300px;border-radius:14px;border:1px solid var(--border);display:block;margin:0 auto;box-shadow:var(--shadow-lg)">
    </div>
    <div style="font-size:12px;color:var(--text-secondary);line-height:1.6;margin-bottom:10px;text-align:center">
      群聊：<b id="roomInviteName" style="color:var(--text-primary)"></b> · ID：<code id="roomInviteId"></code>
    </div>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:10px">
      <button class="btn-sm" type="button" onclick="downloadRoomInvite()">⬇️ 保存邀请图片</button>
      <button class="btn-sm" type="button" onclick="shareRoomInvite()">🔗 复制/分享链接</button>
      <button class="btn-sm" type="button" onclick="sendRoomInviteToFriends()">📨 通知我的好友</button>
      <button class="btn-sm" type="button" onclick="copyRoomInviteText()">📋 复制邀请文案</button>
    </div>
    <div class="btn-row">
      <button class="btn-cancel" onclick="enterCreatedRoom()">稍后</button>
      <button class="btn-confirm" onclick="enterCreatedRoom()">进入房间</button>
    </div>
  </div>
</div>

<!-- ============ 模态：加入群聊 ============ -->
<div class="modal-overlay" id="joinRoomModal">
  <div class="modal-box">
    <h3>🚪 加入群聊</h3>
    <div class="form-group">
      <label>群聊 ID</label>
      <input type="text" id="joinRoomId" placeholder="请输入群聊 ID" maxlength="40">
    </div>
    <div class="form-group">
      <label>群聊密码（如有）</label>
      <input type="password" id="joinRoomPwd" placeholder="密码" maxlength="30">
    </div>
    <div class="btn-row">
      <button class="btn-cancel" onclick="closeModal('joinRoomModal')">取消</button>
      <button class="btn-confirm" onclick="submitJoinRoom()">加入</button>
    </div>
  </div>
</div>

<!-- ============ 模态：群聊密码（已存在加锁房间） ============ -->
<div class="modal-overlay" id="roomPwdModal">
  <div class="modal-box">
    <h3>🔒 房间已加锁</h3>
    <p style="font-size:13px;color:var(--text-secondary);margin:0 0 14px">该房间需要密码才能加入，请输入访问密码。</p>
    <input type="password" id="roomPwdInput" placeholder="群聊密码" maxlength="30" style="width:100%;padding:10px 13px;border:1px solid var(--border);border-radius:10px;background:var(--bg);color:var(--text-primary);font-size:14px;outline:none;box-sizing:border-box">
    <div id="roomPwdErr" style="color:var(--danger);font-size:12px;margin-top:6px;display:none"></div>
    <div class="btn-row">
      <button class="btn-cancel" onclick="closeModal('roomPwdModal')">取消</button>
      <button class="btn-confirm" onclick="submitRoomPwd()">加入</button>
    </div>
  </div>
</div>

<!-- ============ 模态：群详情 ============ -->
<div class="modal-overlay" id="roomDetailModal">
  <div class="modal-box" style="max-width:520px">
    <h3>📌 详情管理</h3>
    <div class="room-detail-hero">
      <div class="room-icon" id="detailIcon">🏠</div>
      <div class="name" id="detailName">大厅</div>
      <div class="desc" id="detailDesc">所有用户会自动加入此聊天室</div>
      <div style="font-size:11px;color:var(--text-secondary);font-family:'SF Mono',Consolas,monospace">ID: <span id="detailId">lobby</span></div>
      <div class="room-detail-stats" id="detailStatsLine"></div>
    </div>
    <div class="room-manage-card" id="detailManageBox" style="display:none">
      <div class="section-title" style="margin-top:0">🛠️ 管理群聊</div>
      <div class="rm-label">群聊头像</div>
      <div class="rm-avatar-row">
        <div class="rm-avatar-preview" id="detailAvatarPreview">💬</div>
        <label class="btn-sm primary rm-avatar-btn">上传头像<input type="file" accept="image/*" style="display:none" onchange="uploadRoomAvatar(this)"></label>
        <span class="rm-avatar-hint">仅群主 / 管理员可换，建议正方形图片，2MB 内</span>
      </div>
      <div class="rm-label">归属父级（可多选）</div>
      <div class="parent-pick" id="detailParents"></div>
      <div class="rm-row">
        <button type="button" class="btn-sm primary" onclick="saveRoomParents()">💾 保存归属</button>
        <button type="button" class="btn-sm" onclick="closeModal('roomDetailModal');openMessageSearch()">🔎 查找聊天记录</button>
      </div>
      <div class="rm-danger-row">
        <button type="button" class="btn-sm" onclick="clearCurrentRoomMessages()">🧹 清空本群消息</button>
        <button type="button" class="btn-sm danger" onclick="deleteCurrentRoom()">🗑️ 删除本群聊</button>
      </div>
    </div>
    <!-- 群信息 / 分享：所有成员可见 -->
    <div class="group-info-panel" id="groupInfoPanel" style="margin-top:12px;padding:12px;border-radius:10px;background:var(--bg);border:1px solid var(--border)">
      <div class="section-title" style="margin-top:0">🔗 群信息 / 分享</div>
      <div class="gi-row"><span class="gi-label">群 ID</span><span class="gi-val" id="detailId2">—</span></div>
      <div class="gi-row" id="giInviteRow"><span class="gi-label">邀请码</span><span class="gi-val" id="detailInvite">—</span><button class="mini-btn" onclick="copyText(document.getElementById('detailInvite').textContent)">复制</button></div>
      <div class="gi-row" id="giShareRow"><span class="gi-label">分享链接</span><input class="gi-input" id="detailShare" readonly value="—"><button class="mini-btn" onclick="copyText(document.getElementById('detailShare').value)">复制</button></div>
      <div class="gi-row"><span class="gi-label">👑 群主</span><span class="gi-val" id="detailOwnerAll">—</span></div>
      <div id="groupInfoHint" style="font-size:11px;color:var(--text-secondary);margin-top:6px"></div>
    </div>
    <!-- 微信式：置顶聊天 / 消息免打扰（本机偏好） -->
    <div class="room-pref-row">
      <button type="button" class="room-pref-btn" id="prefPinBtn" onclick="toggleRoomPin()">📌 置顶聊天</button>
      <button type="button" class="room-pref-btn" id="prefMuteBtn" onclick="toggleMute()">🔕 消息免打扰</button>
      <button type="button" class="room-pref-btn" id="prefCheckinBtn" onclick="openCheckinModal()">📅 群签到</button>
      <button type="button" class="room-pref-btn" id="prefFilesBtn" onclick="openRoomFiles()">📁 群文件</button>
    </div>
    <div class="section-title" style="margin-top:14px">群公告</div>
    <div id="detailNotice" style="padding:10px 12px;border-radius:10px;background:var(--bg);font-size:13px;color:var(--text-secondary);line-height:1.6;margin-bottom:10px">还没有群公告</div>
    <div id="detailNoticeEdit" style="display:none;margin-bottom:14px">
      <textarea id="detailNoticeInput" maxlength="500" placeholder="输入群公告（500 字以内，留空可清除）" style="width:100%;min-height:80px;padding:10px 12px;border:1px solid var(--border);border-radius:10px;background:var(--bg);color:var(--text-primary);font-size:13px;font-family:inherit;resize:vertical;box-sizing:border-box"></textarea>
      <div style="display:flex;gap:8px;margin-top:8px;justify-content:flex-end">
        <button class="btn-cancel" onclick="cancelEditNotice()">取消</button>
        <button class="btn-confirm" onclick="saveNotice()">💾 保存</button>
      </div>
    </div>
    <button id="detailNoticeEditBtn" class="btn-sm" style="display:none;margin-bottom:14px" onclick="editNotice()">✏️ 编辑公告</button>
    <div class="section-title" style="display:flex;justify-content:space-between;align-items:center">
      <span>群成员 <span id="detailMemberCount" style="font-size:11px;color:var(--accent);margin-left:4px">4</span></span>
    </div>
    <div class="member-list" id="detailMembers"></div>
    <div style="margin-top:14px;padding:12px;border-radius:10px;background:rgba(255,71,87,.08);border:1px solid rgba(255,71,87,.25);display:none" id="detailOwnerBox">
      <div style="font-size:12.5px;color:var(--text-primary);line-height:1.6">👑 群主：<b id="detailOwnerName">—</b><br><span style="color:var(--text-secondary);font-size:11.5px">群主可以管理群成员、公告、消息与归属；大厅由主服务器统一管理。</span></div>
    </div>
    <div class="btn-row">
      <button class="btn-cancel" onclick="closeModal('roomDetailModal')">关闭</button>
    </div>
  </div>
</div>

<!-- ============ 模态：发红包（QQ / 微信，使用金币余额） ============ -->
<div class="modal-overlay" id="redPacketModal">
  <div class="modal-box" style="max-width:380px">
    <h3>🧧 发红包</h3>
    <div class="rp-form">
      <label>红包总金币（1 ~ 100000，从你的金币余额自动扣除）</label>
      <input id="rpTotal" type="number" min="1" max="100000" step="1" value="100" inputmode="numeric">
      <label>红包个数（1 ~ 50）</label>
      <input id="rpCount" type="number" min="1" max="50" step="1" value="5" inputmode="numeric">
      <label>祝福语（选填）</label>
      <input id="rpBless" type="text" maxlength="40" placeholder="恭喜发财，大吉大利">
      <div class="rp-note" id="rpBalance">当前余额：🪙 加载中…</div>
      <div class="rp-note">拼手气红包 · 每个至少 1 金币 · 发出时自动扣除你的金币，领取后进入对方金币余额</div>
    </div>
    <div class="btn-row">
      <button class="btn-cancel" onclick="closeModal('redPacketModal')">取消</button>
      <button class="btn-confirm" onclick="sendRedPacket()">下一步：确认发红包</button>
    </div>
  </div>
</div>

<!-- ============ 模态：确认扣除金币发红包 ============ -->
<div class="modal-overlay" id="redPacketConfirmModal">
  <div class="modal-box" style="max-width:380px">
    <h3>🧧 确认发红包</h3>
    <div id="rpConfirmBody" class="rp-note" style="line-height:1.95;font-size:13.5px;color:var(--text-primary)"></div>
    <div class="rp-note" style="margin-top:10px">确认后会立即从你的金币余额扣除，不可撤销。</div>
    <div class="btn-row">
      <button class="btn-cancel" onclick="closeModal('redPacketConfirmModal')">再想想</button>
      <button class="btn-confirm" onclick="confirmSendRedPacket()">确认扣除并发送</button>
    </div>
  </div>
</div>

<!-- ============ 模态：红包领取结果 / 详情 ============ -->
<div class="modal-overlay" id="redPacketOpenModal">
  <div class="modal-box" style="max-width:400px">
    <h3 id="rpResultTitle">🧧 红包详情</h3>
    <div id="rpResultBody"></div>
    <div class="btn-row">
      <button class="btn-cancel" onclick="closeModal('redPacketOpenModal')">关闭</button>
    </div>
  </div>
</div>

<!-- ============ 模态：编辑消息 ============ -->
<div class="modal-overlay" id="editMsgModal">
  <div class="modal-box" style="max-width:420px">
    <h3>✏️ 编辑消息</h3>
    <textarea id="editMsgInput" maxlength="2000" style="width:100%;min-height:90px;box-sizing:border-box;padding:10px 12px;font-family:inherit;resize:vertical"></textarea>
    <div class="rp-note">仅可编辑自己 24 小时内的文本消息，保存后消息会显示“已编辑”。</div>
    <div class="btn-row">
      <button class="btn-cancel" onclick="closeModal('editMsgModal')">取消</button>
      <button class="btn-confirm" onclick="saveEditMessage()">保存修改</button>
    </div>
  </div>
</div>

<!-- ============ 模态：发起群投票（QQ / 微信） ============ -->
<div class="modal-overlay" id="pollModal">
  <div class="modal-box" style="max-width:420px">
    <h3>📊 发起群投票</h3>
    <div class="rp-form">
      <label>投票问题</label>
      <input id="pollQuestion" type="text" maxlength="80" placeholder="例如：周末几点开黑？">
      <label>选项（每行一个，2 ~ 6 个）</label>
      <textarea id="pollOptions" maxlength="300" placeholder="晚上 7 点&#10;晚上 8 点&#10;晚上 9 点" style="width:100%;min-height:96px;box-sizing:border-box;padding:9px 10px;font-family:inherit;resize:vertical"></textarea>
      <label class="poll-multi-label"><input id="pollMulti" type="checkbox" style="width:auto"> 允许多选</label>
    </div>
    <div class="btn-row">
      <button class="btn-cancel" onclick="closeModal('pollModal')">取消</button>
      <button class="btn-confirm" onclick="sendPoll()">发布投票</button>
    </div>
  </div>
</div>

<!-- ============ 模态：发起群接龙（微信） ============ -->
<div class="modal-overlay" id="solitaireModal">
  <div class="modal-box" style="max-width:420px">
    <h3>📋 发起群接龙</h3>
    <div class="rp-form">
      <label>接龙标题</label>
      <input id="solTitle" type="text" maxlength="100" placeholder="例如：周末聚餐报名">
      <label>首条内容（可选，自己作为第 1 位）</label>
      <input id="solContent" type="text" maxlength="200" placeholder="例如：张三 2 人参加">
    </div>
    <div class="btn-row">
      <button class="btn-cancel" onclick="closeModal('solitaireModal')">取消</button>
      <button class="btn-confirm" onclick="sendSolitaire()">发布接龙</button>
    </div>
  </div>
</div>

<!-- ============ 模态：每日群签到（QQ） ============ -->
<div class="modal-overlay" id="checkinModal">
  <div class="modal-box" style="max-width:400px">
    <h3>📅 每日群签到</h3>
    <div class="checkin-head">
      <div class="checkin-room" id="checkinRoomName">—</div>
      <div class="checkin-streak" id="checkinMyStreak">点击下方按钮完成今日签到</div>
    </div>
    <button type="button" class="checkin-btn" id="checkinBtn" onclick="doCheckin()">✅ 立即签到</button>
    <div class="section-title" style="margin-top:14px">今日已签到</div>
    <div class="checkin-list" id="checkinList"></div>
    <div class="btn-row">
      <button class="btn-cancel" onclick="closeModal('checkinModal')">关闭</button>
    </div>
  </div>
</div>

<!-- ============ 应用锁（设备锁） ============ -->
<div class="applock-overlay" id="appLockOverlay" style="display:none">
  <div class="applock-box">
    <div class="applock-logo">🔒</div>
    <h3>ChatLite 已锁定</h3>
    <p>请输入应用锁 PIN 解锁</p>
    <input id="appLockInput" type="password" inputmode="numeric" maxlength="6" placeholder="输入 4~6 位 PIN" onkeydown="if(event.key==='Enter')verifyAppLock()">
    <div id="appLockErr" class="applock-err"></div>
    <button class="checkin-btn" onclick="verifyAppLock()">解锁</button>
  </div>
</div>
<div class="modal-overlay" id="appLockModal">
  <div class="modal-box" style="max-width:380px">
    <h3>🔒 应用锁（设备锁）</h3>
    <div class="rp-note" id="appLockStateHint">设置 4~6 位数字 PIN，之后每次打开 ChatLite 都需要输入解锁（仅本设备生效）。</div>
    <div class="rp-form">
      <label>PIN 码（4~6 位数字）</label>
      <input id="appLockNewPin" type="password" inputmode="numeric" maxlength="6" placeholder="例如 1234">
    </div>
    <div class="btn-row">
      <button class="btn-cancel" onclick="closeModal('appLockModal')">取消</button>
      <button class="btn-cancel" id="appLockRemoveBtn" style="display:none;color:#f23f43;border-color:rgba(242,63,67,.4)" onclick="removeAppLock()">关闭应用锁</button>
      <button class="btn-confirm" onclick="saveAppLockPin()">保存 PIN</button>
    </div>
  </div>
</div>

<!-- ============ 模态：群文件（QQ 群文件） ============ -->
<div class="modal-overlay" id="roomFilesModal">
  <div class="modal-box" style="max-width:460px">
    <h3>📁 群文件 <span id="roomFilesCount" class="pin-count">0</span></h3>
    <div class="room-files-list" id="roomFilesList"></div>
    <div class="btn-row">
      <button class="btn-cancel" onclick="closeModal('roomFilesModal')">关闭</button>
    </div>
  </div>
</div>

<!-- ============ 模态：关键词提醒 ============ -->
<div class="modal-overlay" id="keywordModal">
  <div class="modal-box" style="max-width:400px">
    <h3>🔑 关键词提醒</h3>
    <div class="rp-note">多个关键词用逗号或空格分隔，例如：开会, 作业, 接龙。新消息命中后即使房间开了免打扰也会提醒你（仅本机生效）。</div>
    <div class="rp-form">
      <label>提醒关键词</label>
      <input id="keywordInput" type="text" maxlength="200" placeholder="例如：开会, 作业, 接龙">
    </div>
    <div class="btn-row">
      <button class="btn-cancel" onclick="closeModal('keywordModal')">取消</button>
      <button class="btn-confirm" onclick="saveKeywords()">保存</button>
    </div>
  </div>
</div>

<!-- ============ 模态：置顶消息 ============ -->
<div class="modal-overlay" id="pinnedModal">
  <div class="modal-box" style="max-width:480px">
    <h3>📌 置顶消息</h3>
    <div id="pinnedList" class="pinned-list"></div>
    <div class="btn-row">
      <button class="btn-cancel" onclick="closeModal('pinnedModal')">关闭</button>
    </div>
  </div>
</div>

<!-- ============ 模态：导出聊天记录 ============ -->
<div class="modal-overlay" id="exportModal">
  <div class="modal-box">
    <h3>📥 导出聊天记录</h3>
    <div class="export-card">
      <div class="export-tip">
        <b>📌 保存到本地后将永久保留</b><br>
        导出的备份包含你的账号资料与服务器个人数据，请妥善保管，不要上传到公开网络或转发给无关人员。
      </div>
      <button class="export-btn export-full" onclick="exportMyServerData()">🗂️ 导出我的全部数据（服务器完整备份）</button>
      <button class="export-btn export-current" onclick="exportCurrentRoom()">📄 导出当前聊天室</button>
      <button class="export-btn export-all" onclick="exportAllRooms()">📚 导出全部可见会话</button>
    </div>
    <div class="btn-row">
      <button class="btn-cancel" onclick="closeModal('exportModal')">关闭</button>
    </div>
  </div>
</div>

<!-- ============ 个人资料卡 ============ -->
<div class="modal-overlay" id="profileCard" style="display:none;align-items:center;justify-content:center" onclick="if(event.target===this)closeProfileCard()">
  <div class="profile-card glass">
    <div class="profile-card-avatar" id="profileCardAvatar">?</div>
    <div class="profile-card-name" id="profileCardName">用户</div>
    <div class="profile-card-code" id="profileCardCode"></div>
    <div class="profile-status offline" id="profileCardStatus">⚪ 离线</div>
    <div class="profile-card-bio" id="profileCardBio"></div>
    <button class="btn-primary" id="profileCardAction" onclick="">发送消息</button>
    <button class="btn-cancel" onclick="closeProfileCard()">关闭</button>
  </div>
</div>

<!-- ============ 头像小型弹窗(QQ风格) ============ -->
<div class="avatar-popover" id="avatarPopover" style="display:none" onclick="event.stopPropagation()">
  <div class="popover-avatar" id="popoverAvatar">?</div>
  <div class="popover-name" id="popoverName">用户</div>
  <div class="popover-code" id="popoverCode"></div>
  <div class="popover-status offline" id="popoverStatus">⚪ 离线</div>
  <div class="popover-bio" id="popoverBio"></div>
  <div class="popover-actions" id="popoverActions"></div>
</div>

<!-- ============ 搜索聊天记录 ============ -->
<div class="modal-overlay" id="searchModal" style="display:none" onclick="if(event.target===this)closeModal('searchModal')">
  <div class="modal glass">
    <div class="modal-header">
      <h3>🔍 搜索聊天记录</h3>
      <button class="modal-close" onclick="closeModal('searchModal')">×</button>
    </div>
    <div class="modal-body">
      <div class="search-row">
        <input type="text" id="searchInput" placeholder="输入关键词（内容或昵称）…" oninput="debouncedSearch()">
        <label style="font-size:12.5px;color:var(--text-secondary)">
          <input type="checkbox" id="searchGlobal" onchange="doSearch()"> 全局（所有房间）
        </label>
      </div>
      <div id="searchResults" class="search-results"></div>
    </div>
  </div>
</div>

<!-- ============ @ 提醒选人 ============ -->
<div class="modal-overlay" id="mentionModal" style="display:none" onclick="if(event.target===this)closeModal('mentionModal')">
  <div class="modal glass" style="max-width:380px">
    <div class="modal-header">
      <h3>@ 提醒</h3>
      <button class="modal-close" onclick="closeModal('mentionModal')">×</button>
    </div>
    <div class="modal-body">
      <div class="search-row">
        <input type="text" id="mentionSearchInput" placeholder="搜索成员昵称…" oninput="renderMentionList()">
      </div>
      <div id="mentionList" class="mention-list"></div>
    </div>
  </div>
</div>

<!-- ============ 表情选择器 ============ -->
<div class="emoji-pop" id="emojiPop" style="display:none"></div>

<!-- ============ 语音通话 / 视频通话 ============ -->
<div class="modal-overlay" id="voiceCallModal" style="display:none" onclick="if(event.target===this)endVoiceCall()">
  <div class="modal glass voice-call-modal">
    <div class="voice-call-header">
      <!-- 视频通话时本地画面会替换 avatar 显示 -->
      <div class="voice-call-avatar" id="vcAvatar">📞</div>
      <div class="vc-video-wrap" id="vcVideoWrap" style="display:none">
        <video id="vcVideo" autoplay muted playsinline style="width:240px;height:180px;border-radius:14px;background:#000;object-fit:cover;border:2px solid rgba(255,255,255,.2)"></video>
      </div>
      <video id="vcRemoteVideo" autoplay playsinline style="display:none;width:100%;max-width:300px;max-height:240px;border-radius:14px;background:#000;object-fit:cover;border:2px solid rgba(255,255,255,.25);margin:6px auto"></video>
      <audio id="vcRemoteAudio" autoplay></audio>
      <div class="voice-call-name" id="vcName">语音通话</div>
      <div class="voice-call-status" id="vcStatus">正在连接…</div>
      <div class="voice-call-timer" id="vcTimer" style="display:none">00:00</div>
    </div>
    <div class="voice-call-body" id="vcBody">
      <div class="voice-call-hint">🎙️ 点击下方按钮开始说话</div>
    </div>
    <div class="voice-call-controls">
      <button class="vc-btn vc-mic" id="vcMicBtn" onclick="toggleVcMic()" title="麦克风">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="9" y="2" width="6" height="12" rx="3"/><path d="M5 10a7 7 0 0 0 14 0M12 19v3"/></svg>
      </button>
      <button class="vc-btn vc-video" id="vcVideoBtn" onclick="toggleVcCam()" title="摄像头">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="23 7 16 12 23 17 23 7"/><rect x="1" y="5" width="15" height="14" rx="2"/></svg>
      </button>
      <button class="vc-btn vc-end" id="vcEndBtn" onclick="endVoiceCall()" title="挂断">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.12.94.34 1.88.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.93.36 1.87.58 2.81.7A2 2 0 0 1 22 16.92z" transform="rotate(135 12 12)"/></svg>
      </button>
      <button class="vc-btn vc-mute" id="vcMuteBtn" onclick="toggleVcMute()" title="静音">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"/><path d="M19.07 4.93a10 10 0 0 1 0 14.14M15.54 8.46a5 5 0 0 1 0 7.07"/></svg>
      </button>
    </div>
    <div class="voice-call-note" id="vcNote">📡 真实 WebRTC 点对点通话：同一房间的在线成员会收到来电，接听后建立加密直连。首次使用需允许麦克风/摄像头。</div>
  </div>
</div>

<!-- ============ 来电弹窗 ============ -->
<div class="modal-overlay" id="incomingCallModal" style="display:none" onclick="if(event.target===this)declineIncomingCall()">
  <div class="modal-box" style="max-width:330px;text-align:center">
    <div style="font-size:42px;margin-bottom:6px" id="incomingCallIcon">📞</div>
    <h3 style="margin-bottom:6px" id="incomingCallTitle">来电</h3>
    <p style="font-size:13px;color:var(--text-secondary);margin:0 0 14px" id="incomingCallSub">有人邀请你通话</p>
    <div class="btn-row" style="justify-content:center;gap:12px">
      <button class="btn-cancel" style="background:var(--danger);color:#fff;border-radius:10px;padding:10px 22px" onclick="declineIncomingCall()">拒绝</button>
      <button class="btn-confirm" style="border-radius:10px;padding:10px 22px" onclick="acceptIncomingCall()">接听</button>
    </div>
  </div>
</div>

<!-- ============ Toast ============ -->
<div class="toast" id="toast"></div>

<script>
const USER = {
  id: '<?php echo $user['id']; ?>',
  name: <?php echo json_encode($user['name'], JSON_UNESCAPED_UNICODE); ?>,
  avatar: <?php echo json_encode($user['avatar'] ?? '', JSON_UNESCAPED_UNICODE); ?>,
  role: <?php echo (int)$user['role']; ?>,
  code: <?php echo json_encode($user['code'], JSON_UNESCAPED_UNICODE); ?>,
  bio: <?php echo json_encode($user['bio'] ?? '', JSON_UNESCAPED_UNICODE); ?>,
  isAdmin: <?php echo $isAdmin ? 'true' : 'false'; ?>
};
window.GITHUB_URL = <?php echo json_encode(GITHUB_URL); ?>;
window.GITHUB_USER = <?php echo json_encode(GITHUB_USER); ?>;
window.REPO_URL = <?php echo json_encode(REPO_URL); ?>;
window.APP_VERSION = <?php echo json_encode(APP_VERSION); ?>;
const API = 'api/chat.php';
const AUTH_API = 'api/auth.php';
</script>
<script src="assets/js/pwd.js?v=20261213c"></script>
<script src="assets/js/chat.js?v=20261221z10"></script>
<script src="assets/js/social.js?v=20261221z8"></script>
<script src="assets/js/xmas.js?v=20261221d"></script>
<script src="assets/js/server-workspace.js?v=20261221z"></script>
<script src="assets/js/discord.js?v=20261221x"></script>
<script src="assets/js/sidebar.js?v=20261221z13"></script>
<script src="assets/js/season.js?v=20261221z2"></script>
<script src="assets/js/pwa.js?v=20260822e"></script>
<script>
// PWA：监听安装可用事件
window.addEventListener('pwa:installable', () => {
  if (!localStorage.getItem('pwa_install_dismissed')) {
    const banner = document.getElementById('pwaInstallBanner');
    const btn = document.getElementById('installBannerBtn');
    const txt = document.getElementById('installBannerText');
    if (window.__pwaIos) {
      // iOS Safari 无原生安装弹窗，引导「添加到主屏幕」
      txt.innerHTML = '点 Safari 底部「分享」→「添加到主屏幕」📲';
      btn.style.display = 'none';
    }
    banner.style.display = 'flex';
  }
});
window.addEventListener('pwa:installed', () => {
  document.getElementById('pwaInstallBanner').style.display = 'none';
  toast('已安装到桌面 🎉');
});
window.addEventListener('pwa:update-ready', () => {
  document.getElementById('pwaBanner').style.display = 'flex';
});
function installPwaFromBanner(){
  if (window.__pwaPromptEvent) {
    window.__pwaPromptEvent.prompt();
    window.__pwaPromptEvent.userChoice.then(c => {
      if (c.outcome === 'accepted') console.log('PWA 安装已接受');
      window.__pwaPromptEvent = null;
    });
  } else if (window.__pwaIos) {
    toast('请点 Safari 底部「分享」按钮，选「添加到主屏幕」');
  } else {
    toast('当前环境暂不支持一键安装：请用 Chrome/Edge 桌面或 Android Chrome，且需通过 https 或 localhost 访问');
  }
}
function dismissInstallBanner(){
  document.getElementById('pwaInstallBanner').style.display = 'none';
  localStorage.setItem('pwa_install_dismissed', '1');
}
function applyPwaUpdate(){
  if (navigator.serviceWorker.controller) {
    navigator.serviceWorker.controller.postMessage({type: 'SKIP_WAITING'});
    location.reload();
  }
}
function dismissPwaBanner(){
  document.getElementById('pwaBanner').style.display = 'none';
}
</script>
</body>
</html>
