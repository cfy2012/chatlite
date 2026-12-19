<?php
/**
 * 房间设置 API + 页面
 * 每群一条设置：背景、屏蔽名单、强制背景（管理员）
 * 存储：data/room_settings.json
 */
require_once __DIR__ . '/../config.php';

define('ROOM_SETTING_FILE', 'room_settings.json');

// 加载
function _load_room_settings() { return read_json(ROOM_SETTING_FILE); }
function _save_room_settings($d) { return write_json(ROOM_SETTING_FILE, $d); }

// 获取 / 保存 / 清空消息接口（用 JSON API 处理）
if (isset($_GET['action']) && !isset($_GET['render'])) {
    header('Content-Type: application/json; charset=utf-8');
    require_login();
    $action = $_GET['action'] ?? '';
    $input  = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $room   = trim($input['room'] ?? $_GET['room'] ?? '');
    if ($room === '') { echo json_encode(['error' => '房间参数缺失']); return; }

    $settings = _load_room_settings();
    $cur = $settings[$room] ?? null;

    // 当前用户是否能「强制」设置（仅超管 / 群主）
    $role  = $_SESSION['user']['role'] ?? ROLE_USER;
    $uid   = $_SESSION['user']['id'];
    $is_super = ($role === ROLE_SUPER);
    $is_owner = false;
    if ($room !== 'lobby') {
        $rooms = read_json('rooms.json');
        foreach ($rooms as $r) {
            if (($r['id'] ?? '') === $room && ($r['owner_id'] ?? '') === $uid) { $is_owner = true; break; }
        }
    }
    $can_force = $is_super || $is_owner;

    if ($action === 'get') {
        echo json_encode(['success' => true, 'room' => $room, 'settings' => $cur, 'can_force' => $can_force, 'role' => $role]);
        return;
    }

    if ($action === 'save') {
        // 保存个人可见部分（背景 / 屏蔽名单）——任何人
        $bg = trim($input['bg'] ?? '');
        $blur = intval($input['blur'] ?? 0);
        $block_list = is_array($input['block_list'] ?? null) ? $input['block_list'] : null;

        if (!$cur) $cur = ['bg' => '', 'blur' => 0, 'block_list' => [], 'forced_bg' => '', 'forced_blur' => 0];
        if ($bg !== '' || $blur > 0) {
            $cur['bg'] = $bg;
            $cur['blur'] = $blur;
        }
        if ($block_list !== null) {
            // 限制最多 30 个
            $cur['block_list'] = array_values(array_slice(array_unique(array_map('strval', $block_list)), 0, 30));
        }

        if ($can_force) {
            $fbg = trim($input['forced_bg'] ?? '');
            $fblur = intval($input['forced_blur'] ?? 0);
            if ($fbg !== '' || $fblur > 0) {
                $cur['forced_bg'] = $fbg;
                $cur['forced_blur'] = $fblur;
            }
        }

        $settings[$room] = $cur;
        _save_room_settings($settings);
        echo json_encode(['success' => true, 'settings' => $cur]);
        return;
    }

    if ($action === 'block_user') {
        $target = trim($input['target'] ?? '');
        if ($target === '' || $target === $uid) { echo json_encode(['error' => '无效目标']); return; }
        if (!$cur) $cur = ['bg' => '', 'blur' => 0, 'block_list' => []];
        if (!in_array($target, $cur['block_list'])) {
            array_unshift($cur['block_list'], $target);
            $cur['block_list'] = array_slice($cur['block_list'], 0, 30);
            $settings[$room] = $cur;
            _save_room_settings($settings);
        }
        echo json_encode(['success' => true, 'block_list' => $cur['block_list']]);
        return;
    }

    if ($action === 'unblock_user') {
        $target = trim($input['target'] ?? '');
        if (!$cur) { echo json_encode(['success' => true, 'block_list' => []]); return; }
        $cur['block_list'] = array_values(array_filter($cur['block_list'], function($u) use ($target){ return $u !== $target; }));
        $settings[$room] = $cur;
        _save_room_settings($settings);
        echo json_encode(['success' => true, 'block_list' => $cur['block_list']]);
        return;
    }

    echo json_encode(['error' => '未知操作']);
    return;
}

// =============== 独立页面渲染 ===============
$room = trim($_GET['room'] ?? 'lobby');
if ($room === '') $room = 'lobby';
$user = $_SESSION['user'] ?? null;
if (!$user) { header('Location: login.php'); exit; }

// 房间信息
$rooms = read_json('rooms.json');
$roomInfo = null;
foreach ($rooms as $r) if (($r['id'] ?? '') === $room) { $roomInfo = $r; break; }
if (!$roomInfo) {
    $roomInfo = ['id' => $room, 'name' => $room === 'lobby' ? '大厅' : $room, 'owner_id' => ''];
}

$role = $user['role'] ?? ROLE_USER;
$uid  = $user['id'];
$is_super = ($role === ROLE_SUPER);
$is_owner = (($roomInfo['owner_id'] ?? '') === $uid);
$can_force = $is_super || $is_owner;

// 读取设置
$settings = _load_room_settings();
$cur = $settings[$room] ?? ['bg' => '', 'blur' => 0, 'block_list' => [], 'forced_bg' => '', 'forced_blur' => 0];

// 屏蔽列表解析为名字
$usersAll = read_json('users.json');
$byId = [];
foreach ($usersAll as $u) $byId[$u['id']] = $u;
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0,viewport-fit=cover">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="theme-color" content="#0f172a">
<title>房间设置 · <?php echo htmlspecialchars($roomInfo['name']); ?></title>
<link rel="icon" type="image/jpeg" href="assets/logo.jpg?v=20260822h">
<link rel="stylesheet" href="assets/css/style.css?v=20260822h">
<link rel="stylesheet" href="assets/css/themes/default.css" id="theme-css">
<style>
:root{--accent:#2575eb;--accent-light:#36a3ff;--bg:#0f172a;--text-primary:#e6edf3;--text-secondary:#94a3b8;--border:rgba(255,255,255,.12);--glass-bg:rgba(15,23,42,.62);--shadow-lg:0 18px 50px rgba(0,0,0,.45)}
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:"Microsoft YaHei",system-ui,sans-serif;background:#050b1a;color:var(--text-primary);min-height:100vh;padding:24px 16px;-webkit-tap-highlight-color:transparent}
.container{max-width:780px;margin:0 auto}
.header{display:flex;align-items:center;gap:12px;padding:14px 18px;border-radius:14px;background:var(--glass-bg);backdrop-filter:blur(18px) saturate(180%);-webkit-backdrop-filter:blur(18px) saturate(180%);border:1px solid var(--border);margin-bottom:18px}
.header .avatar{width:42px;height:42px;border-radius:12px;background:linear-gradient(135deg,var(--accent),var(--accent-light));display:flex;align-items:center;justify-content:center;font-size:22px;color:#fff;font-weight:700;flex-shrink:0}
.header h1{font-size:18px;font-weight:700;flex:1;min-width:0}
.header .meta{font-size:11.5px;color:var(--text-secondary);margin-top:2px}
.header .back{background:transparent;border:1px solid var(--border);color:var(--text-secondary);padding:7px 14px;border-radius:9px;font-size:12.5px;cursor:pointer;text-decoration:none}
.header .back:hover{background:var(--accent);color:#fff;border-color:var(--accent)}
.card{border-radius:14px;background:var(--glass-bg);backdrop-filter:blur(18px) saturate(180%);-webkit-backdrop-filter:blur(18px) saturate(180%);border:1px solid var(--border);padding:18px 20px;margin-bottom:14px}
.card h2{font-size:14px;font-weight:700;margin-bottom:12px;display:flex;align-items:center;gap:8px}
.card h2 small{font-weight:400;color:var(--text-secondary);font-size:11.5px;margin-left:auto}
.bg-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:8px;margin:8px 0 12px}
.bg-swatch{height:54px;border-radius:10px;cursor:pointer;border:2px solid transparent;position:relative;overflow:hidden;background-size:cover;background-position:center}
.bg-swatch.active{border-color:var(--accent);box-shadow:0 0 0 3px rgba(37,117,235,.35)}
.bg-actions{display:flex;gap:8px;flex-wrap:wrap;margin-top:4px}
.btn{padding:9px 16px;border-radius:10px;font-size:13px;font-weight:600;cursor:pointer;border:1px solid var(--border);background:rgba(255,255,255,.08);color:var(--text-primary);transition:.15s}
.btn:hover{background:var(--accent);border-color:var(--accent);color:#fff}
.btn-primary{background:linear-gradient(135deg,var(--accent),var(--accent-light));border:none;color:#fff}
.btn-primary:hover{filter:brightness(1.1)}
.btn-danger{background:rgba(255,71,87,.15);border-color:rgba(255,71,87,.45);color:#ff6b7a}
.btn-danger:hover{background:var(--accent);color:#fff;border-color:var(--accent)}
.row{display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-top:8px}
.row input,.row select{background:rgba(255,255,255,.06);border:1px solid var(--border);color:var(--text-primary);padding:8px 11px;border-radius:9px;font-size:13px;outline:none;flex:1;min-width:140px;font-family:inherit}
.tag{display:inline-flex;align-items:center;gap:6px;padding:5px 10px 5px 12px;border-radius:999px;background:rgba(255,71,87,.12);border:1px solid rgba(255,71,87,.35);color:#ff8088;font-size:12.5px;margin:4px 4px 0 0}
.tag button{background:transparent;border:none;color:inherit;font-size:13px;cursor:pointer;padding:0 2px;line-height:1}
.toast{position:fixed;bottom:24px;left:50%;transform:translateX(-50%) translateY(20px);background:var(--glass-bg);backdrop-filter:blur(16px);border:1px solid rgba(255,255,255,.3);padding:10px 18px;border-radius:12px;font-size:13px;color:var(--text-primary);box-shadow:0 18px 50px rgba(0,0,0,.45);opacity:0;transition:all .25s;pointer-events:none;z-index:2000}
.toast.show{opacity:1;transform:translateX(-50%) translateY(0)}
.warn{font-size:12.5px;color:#ffaa55;line-height:1.6;margin-top:6px}
.label{display:flex;justify-content:space-between;align-items:center;font-size:12.5px;color:var(--text-secondary);margin-bottom:6px}
.input-row{display:flex;gap:6px;align-items:center}
.slider-row{margin-top:8px}
input[type=range]{width:100%}
@media (max-width:880px){
  body{padding:14px 10px}
  .card{padding:14px 14px}
  .bg-grid{grid-template-columns:repeat(3,1fr)}
}
</style>
</head>
<body>
<div class="container">
  <div class="header">
    <div class="avatar">⚙️</div>
    <div style="flex:1;min-width:0">
      <h1>房间设置 · <?php echo htmlspecialchars($roomInfo['name']); ?></h1>
      <div class="meta">房间 ID: <?php echo htmlspecialchars($room); ?><?php if($can_force): ?> · <span style="color:var(--accent)">您可强制设置</span><?php endif; ?></div>
    </div>
    <a href="index.php" class="back" onclick="if(window.opener){window.close();return false;}">← 返回</a>
  </div>

  <!-- 个人可见：本群背景 -->
  <div class="card">
    <h2>🎨 本房间背景 <small>仅自己看到</small></h2>
    <div class="bg-grid" id="bgGrid">
      <?php
        // 预设背景：取 assets/backgrounds 下所有 jpg/png（仅文件名展示，不递归）
        $presets = [];
        $bgDir = __DIR__ . '/assets/backgrounds';
        if (is_dir($bgDir)) {
          foreach (glob($bgDir . '/*.{jpg,jpeg,png,webp}', GLOB_BRACE) as $f) {
            $presets[] = 'assets/backgrounds/' . basename($f);
          }
        }
        foreach ($presets as $i => $p):
      ?>
      <div class="bg-swatch<?php echo ($cur['bg'] ?? '') === $p ? ' active' : ''; ?>" data-bg="<?php echo htmlspecialchars($p); ?>" style="background-image:url('<?php echo htmlspecialchars($p); ?>')"></div>
      <?php endforeach; ?>
      <div class="bg-swatch<?php echo ($cur['bg'] ?? '') === '' ? ' active' : ''; ?>" data-bg="" style="background:linear-gradient(135deg,rgba(99,102,241,.4),rgba(37,117,235,.3))">默认</div>
    </div>
    <div class="bg-actions">
      <input type="file" id="bgUpload" accept="image/*" style="display:none">
      <button class="btn" onclick="document.getElementById('bgUpload').click()">📁 上传背景</button>
      <button class="btn btn-danger" onclick="clearBg()">清除背景</button>
    </div>
    <div class="slider-row">
      <div class="label"><span>背景模糊</span><span id="blurVal"><?php echo intval($cur['blur'] ?? 0); ?>px</span></div>
      <input type="range" id="bgBlur" min="0" max="12" step="1" value="<?php echo intval($cur['blur'] ?? 0); ?>">
    </div>
  </div>

  <?php if ($can_force): ?>
  <!-- 强制背景：仅超管 / 群主可见 -->
  <div class="card">
    <h2>👑 强制背景 <small>全体强制使用</small></h2>
    <div class="warn">⚠️ 管理员设置后，本群所有成员只能看到这个背景，禁止自行更换。</div>
    <div class="bg-grid" id="forcedBgGrid">
      <?php foreach ($presets as $p): ?>
      <div class="bg-swatch<?php echo ($cur['forced_bg'] ?? '') === $p ? ' active' : ''; ?>" data-fbg="<?php echo htmlspecialchars($p); ?>" style="background-image:url('<?php echo htmlspecialchars($p); ?>')"></div>
      <?php endforeach; ?>
      <div class="bg-swatch<?php echo ($cur['forced_bg'] ?? '') === '' ? ' active' : ''; ?>" data-fbg="" style="background:linear-gradient(135deg,rgba(99,102,241,.4),rgba(37,117,235,.3))">无强制</div>
    </div>
    <div class="slider-row">
      <div class="label"><span>强制模糊</span><span id="fBlurVal"><?php echo intval($cur['forced_blur'] ?? 0); ?>px</span></div>
      <input type="range" id="forcedBlur" min="0" max="12" step="1" value="<?php echo intval($cur['forced_blur'] ?? 0); ?>">
    </div>
    <div class="row" style="margin-top:10px">
      <button class="btn btn-primary" onclick="saveForced()">💾 保存强制设置</button>
    </div>
  </div>
  <?php endif; ?>

  <!-- 屏蔽名单 -->
  <div class="card">
    <h2>🚫 屏蔽成员 <small>屏蔽后看不到对方消息</small></h2>
    <div class="input-row">
      <input type="text" id="blockInput" placeholder="输入对方用户编码或昵称…">
      <button class="btn" onclick="addBlock()">添加</button>
    </div>
    <div id="blockList" style="margin-top:10px">
      <?php
      $blockList = $cur['block_list'] ?? [];
      foreach ($blockList as $bid):
        $bu = $byId[$bid] ?? ['name' => $bid, 'code' => ''];
      ?>
      <span class="tag" data-id="<?php echo htmlspecialchars($bid); ?>"><?php echo htmlspecialchars($bu['name']); ?>（<?php echo htmlspecialchars($bu['code']); ?>）<button onclick="removeBlock('<?php echo htmlspecialchars($bid); ?>')" title="移除">×</button></span>
      <?php endforeach; ?>
      <?php if (empty($blockList)): ?>
      <div style="color:var(--text-secondary);font-size:12.5px">暂无屏蔽</div>
      <?php endif; ?>
    </div>
  </div>

  <?php if ($can_force): ?>
  <!-- 危险区 -->
  <div class="card">
    <h2>⚠️ 危险操作 <small style="color:#ff8088">不可恢复</small></h2>
    <div class="warn">清空消息将永久删除本群所有聊天记录（房间本身保留）。</div>
    <button class="btn btn-danger" onclick="clearMessages()">🧹 清空本群全部消息</button>
  </div>
  <?php endif; ?>
</div>

<div class="toast" id="toast"></div>

<script>
const ROOM = <?php echo json_encode($room); ?>;
const CAN_FORCE = <?php echo $can_force ? 'true' : 'false'; ?>;

function toast(t, ms=2200){const el=document.getElementById('toast');el.textContent=t;el.classList.add('show');clearTimeout(window._tt);window._tt=setTimeout(()=>el.classList.remove('show'),ms);}

// 个人背景选择
document.querySelectorAll('#bgGrid .bg-swatch').forEach(el=>{
  el.addEventListener('click',()=>{
    document.querySelectorAll('#bgGrid .bg-swatch').forEach(e=>e.classList.remove('active'));
    el.classList.add('active');
    saveBg();
  });
});
// 模糊
document.getElementById('bgBlur').addEventListener('input',(e)=>{
  document.getElementById('blurVal').textContent = e.target.value + 'px';
});
document.getElementById('bgBlur').addEventListener('change',saveBg);
// 自定义上传
document.getElementById('bgUpload').addEventListener('change',(e)=>{
  const file = e.target.files[0];
  if(!file) return;
  if(file.size > 4*1024*1024){toast('背景不能超过 4MB');return;}
  const fd = new FormData(); fd.append('image', file);
  toast('上传中...');
  fetch('api/upload.php?action=image',{method:'POST',body:fd,credentials:'same-origin'})
    .then(r=>r.json()).then(d=>{
      if(d.error){toast(d.error);return;}
      // 把上传的图作为当前背景
      const url = d.url;
      // 替换 swatch — 加一项「我的上传」
      const grid = document.getElementById('bgGrid');
      grid.querySelectorAll('.bg-swatch').forEach(s=>s.classList.remove('active'));
      let mine = grid.querySelector('[data-bg="'+url+'"]');
      if(!mine){
        mine = document.createElement('div');
        mine.className = 'bg-swatch';
        mine.dataset.bg = url;
        mine.style.backgroundImage = `url('${url}')`;
        grid.insertBefore(mine, grid.firstChild);
      }
      mine.classList.add('active');
      saveBg(url);
    }).catch(()=>toast('上传失败'));
});

function saveBg(customBg){
  const swatch = document.querySelector('#bgGrid .bg-swatch.active');
  const bg = customBg !== undefined ? customBg : (swatch ? swatch.dataset.bg : '');
  const blur = parseInt(document.getElementById('bgBlur').value, 10);
  return fetch('api/room_settings.php?action=save',{
    method:'POST',headers:{'Content-Type':'application/json'},credentials:'same-origin',
    body: JSON.stringify({room:ROOM, bg, blur})
  }).then(r=>r.json()).then(d=>{
    if(d.error){toast(d.error);return;}
    toast('背景已保存');
  });
}

function clearBg(){
  document.querySelectorAll('#bgGrid .bg-swatch').forEach(s=>{
    if(s.dataset.bg==='') s.classList.add('active'); else s.classList.remove('active');
  });
  saveBg('');
  toast('已清除背景');
}

// 强制背景
if(CAN_FORCE){
  document.querySelectorAll('#forcedBgGrid .bg-swatch').forEach(el=>{
    el.addEventListener('click',()=>{
      document.querySelectorAll('#forcedBgGrid .bg-swatch').forEach(e=>e.classList.remove('active'));
      el.classList.add('active');
    });
  });
  const fb = document.getElementById('forcedBlur');
  if(fb) fb.addEventListener('input',(e)=>document.getElementById('fBlurVal').textContent=e.target.value+'px');

  window.saveForced = function(){
    const swatch = document.querySelector('#forcedBgGrid .bg-swatch.active');
    const fbg = swatch ? swatch.dataset.fbg : '';
    const fblur = parseInt(document.getElementById('forcedBlur').value, 10);
    fetch('api/room_settings.php?action=save',{
      method:'POST',headers:{'Content-Type':'application/json'},credentials:'same-origin',
      body: JSON.stringify({room:ROOM, forced_bg:fbg, forced_blur:fblur})
    }).then(r=>r.json()).then(d=>{
      if(d.error){toast(d.error);return;}
      toast('强制背景已设置，所有成员将看到此背景');
    });
  };
}

// 屏蔽名单
function addBlock(){
  const inp = document.getElementById('blockInput');
  const q = inp.value.trim();
  if(!q){toast('请输入用户编码或昵称');return;}
  // 查用户
  fetch('api/chat.php?action=members&room='+encodeURIComponent(ROOM),{credentials:'same-origin'})
    .then(r=>r.json()).then(d=>{
      const all = (d.members||[]).concat([]);
      const target = all.find(u => (u.code||'').toUpperCase() === q.toUpperCase() || u.name === q);
      if(!target){toast('未找到该用户');return;}
      fetch('api/room_settings.php?action=block_user',{
        method:'POST',headers:{'Content-Type':'application/json'},credentials:'same-origin',
        body: JSON.stringify({room:ROOM, target:target.id})
      }).then(r=>r.json()).then(dd=>{
        if(dd.error){toast(dd.error);return;}
        location.reload();
      });
    });
}
window.removeBlock = function(id){
  fetch('api/room_settings.php?action=unblock_user',{
    method:'POST',headers:{'Content-Type':'application/json'},credentials:'same-origin',
    body: JSON.stringify({room:ROOM, target:id})
  }).then(r=>r.json()).then(d=>{
    if(d.error){toast(d.error);return;}
    const tag = document.querySelector('.tag[data-id="'+id+'"]');
    if(tag) tag.remove();
  });
};

window.clearMessages = function(){
  if(!confirm('确定清空本群全部消息？此操作不可恢复')) return;
  fetch('api/chat.php?action=clear_messages',{
    method:'POST',headers:{'Content-Type':'application/json'},credentials:'same-origin',
    body: JSON.stringify({room:ROOM})
  }).then(r=>r.json()).then(d=>{
    if(d.error){toast(d.error);return;}
    toast('已清空 '+ (d.cleared||0) +' 条消息');
  });
};

// 初始化
fetch('api/room_settings.php?action=get&room='+encodeURIComponent(ROOM),{credentials:'same-origin'})
  .then(r=>r.json()).then(d=>{
    if(d.settings){
      const fbg = d.settings.forced_bg||'';
      if(fbg !== ''){
        document.querySelectorAll('#forcedBgGrid .bg-swatch').forEach(s=>{
          if(s.dataset.fbg===fbg) s.classList.add('active'); else s.classList.remove('active');
        });
      }
    }
  });
</script>
</body>
</html>
