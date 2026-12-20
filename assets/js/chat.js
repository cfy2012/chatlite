/**
 * ChatLite — 客户端脚本
 * 主题/抽屉/好友(本地)/消息/房间密码/导出/群详情
 */
'use strict';

// ====== 工具 ======
const $ = id => document.getElementById(id);
function pad2(n) { return n < 10 ? '0' + n : '' + n; }
const messagesEl = $('messages');
const msgInput = $('msgInput');
const sendBtn = $('sendBtn');
const appRoot = $('appRoot');
const drawer = $('drawer');
const emojiPop = $('emojiPop');
let currentRoom = 'lobby';
let currentRoomData = null;
let lastFetch = 0;
function openGuide() {
  if (typeof openModal === 'function') openModal('guideModal');
  else { const g = document.getElementById('guideModal'); if (g) g.classList.add('show'); }
}

// ====== 本地消息缓存（localStorage，按用户+房间分键）======
// 即使服务器清空、换服务器、断网，本设备仍能查看自己收到的历史
const CACHE_LIMIT = 500; // 每房间最多缓存 500 条
function cacheKey(roomId) {
  const uid = (window.USER && USER.id) || 'guest';
  return 'chat_cache_' + uid + '_' + roomId;
}
function loadCachedMsgs(roomId) {
  try {
    const raw = localStorage.getItem(cacheKey(roomId));
    if (!raw) return [];
    const arr = JSON.parse(raw);
    return Array.isArray(arr) ? arr : [];
  } catch (e) { return []; }
}
function saveCachedMsgs(roomId, msgs) {
  if (!Array.isArray(msgs) || !msgs.length) return;
  try {
    // 截取最后 CACHE_LIMIT 条，保留最新
    const slice = msgs.slice(-CACHE_LIMIT);
    localStorage.setItem(cacheKey(roomId), JSON.stringify(slice));
  } catch (e) {
    // localStorage 容量超限（5MB），清掉最早一半
    try {
      const slice = msgs.slice(-Math.floor(CACHE_LIMIT / 2));
      localStorage.setItem(cacheKey(roomId), JSON.stringify(slice));
    } catch (e2) {}
  }
}
let polling = null;
let emojiOpen = false;
const unlockedRooms = new Set(['lobby']);
let pendingRoom = null;

// ====== Toast ======
const toastTimer = { id: null };
function toast(text, ms = 2200) {
  const t = $('toast');
  t.textContent = text;
  t.classList.add('show');
  clearTimeout(toastTimer.id);
  toastTimer.id = setTimeout(() => t.classList.remove('show'), ms);
}
function escapeHtml(s) {
  const div = document.createElement('div');
  div.textContent = s == null ? '' : String(s);
  return div.innerHTML;
}
// 头像路径：preset_ 开头用 assets/avatars/，否则 uploads/avatars/
function avatarSrc(name) {
  if (!name) return '';
  return (String(name).indexOf('preset_') === 0) ? 'assets/avatars/' + name : 'uploads/avatars/' + name;
}

// ====== 本机头像(仅当前用户,存 localStorage,不上传服务器) ======
const LOCAL_AVATAR_KEY = 'cl_avatar_local';
function getLocalAvatar() { try { return localStorage.getItem(LOCAL_AVATAR_KEY) || ''; } catch (e) { return ''; } }
// 跨客户端头像同步缓存：id => 服务端最新头像文件名
const avatarCache = {};
async function refreshAvatarCache() {
  try {
    const r = await fetch(AUTH_API + '?action=avatars', { cache: 'no-store' });
    const d = await r.json();
    if (d.avatars) Object.assign(avatarCache, d.avatars);
  } catch (e) {}
}
function effectiveAvatar(userId, serverName) {
  if (userId && USER && userId === USER.id) {
    const local = getLocalAvatar();
    if (local) return local;
  }
  // 优先用服务端最新的头像（保证对方换头像后，历史消息也能显示最新）
  const fresh = avatarCache[userId];
  if (fresh) serverName = fresh;
  return avatarSrc(serverName);
}
function uploadLocalAvatar(input) {
  const file = input.files && input.files[0];
  if (!file) return;
  if (file.size > 4 * 1024 * 1024) { toast('图片需小于 4MB'); return; }
  const reader = new FileReader();
  reader.onload = e => {
    const img = new Image();
    img.onload = () => {
      const size = 128;
      const c = document.createElement('canvas');
      c.width = size; c.height = size;
      const ctx = c.getContext('2d');
      const ratio = Math.max(size / img.width, size / img.height);
      const w = img.width * ratio, h = img.height * ratio;
      ctx.drawImage(img, (size - w) / 2, (size - h) / 2, w, h);
      let data;
      try { data = c.toDataURL('image/jpeg', 0.82); }
      catch (er) { toast('图片处理失败'); return; }
      try { localStorage.setItem(LOCAL_AVATAR_KEY, data); }
      catch (er2) { toast('存储失败，图片可能太大'); return; }
      const wrap = document.querySelector('.me-avatar-lg');
      if (wrap && _drawerAvatarOriginal === null) {
        const origUrl = avatarSrc((typeof USER !== 'undefined' && USER && USER.avatar) || '');
        const initCh = ((typeof USER !== 'undefined' && USER && USER.name) || '?').charAt(0);
        _drawerAvatarOriginal = (origUrl ? '<img src="' + origUrl + '" alt="">' : '<span>' + escapeHtml(initCh) + '</span>') + '<div class="upload-hint">点击更换</div>';
      }
      applyDrawerLocalAvatar();
      updateAvatarPickers();
      if (document.getElementById('avatarModeTabs')) switchAvatarMode('local');
      refreshOwnAvatars();
      toast('已设置本机头像（仅你浏览器可见）');
    };
    img.onerror = () => toast('图片读取失败');
    img.src = e.target.result;
  };
  reader.readAsDataURL(file);
  input.value = '';
}
function clearLocalAvatar() {
  try { localStorage.removeItem(LOCAL_AVATAR_KEY); } catch (e) {}
  applyDrawerLocalAvatar();
  refreshOwnAvatars();
  updateAvatarPickers();
  if (document.getElementById('avatarModeTabs')) switchAvatarMode(avatarModeNow());
  toast('已清除本机头像');
}
// 抽屉大头像：优先显示本机上传（localStorage），无则还原服务器头像
let _drawerAvatarOriginal = null;
function applyDrawerLocalAvatar() {
  const wrap = document.querySelector('.me-avatar-lg');
  if (!wrap) return;
  if (_drawerAvatarOriginal === null) _drawerAvatarOriginal = wrap.innerHTML;
  const local = getLocalAvatar();
  if (local) {
    wrap.innerHTML = '<img src="' + local + '" alt=""><div class="upload-hint">点击上传/选择</div>';
  } else {
    wrap.innerHTML = _drawerAvatarOriginal;
  }
}
function refreshOwnAvatars() {
  const local = getLocalAvatar();
  document.querySelectorAll('.msg-row.self .msg-avatar').forEach(el => {
    if (local) {
      const existing = el.querySelector('img');
      if (existing) existing.src = local;
      else el.innerHTML = '<img src="' + local + '" onerror="this.parentElement.textContent=\'' + (USER.name||'?').charAt(0) + '\'">';
    } else {
      const img = el.querySelector('img');
      if (img) img.remove();
      const t = el.textContent.trim();
      if (!t) el.textContent = (USER.name||'?').charAt(0);
    }
  });
}
function formatTime(t) {
  if (!t) return '';
  const d = new Date(t.replace(/-/g, '/'));
  if (isNaN(d)) return '';
  const now = new Date();
  const h = String(d.getHours()).padStart(2, '0');
  const m = String(d.getMinutes()).padStart(2, '0');
  if (d.toDateString() === now.toDateString()) return h + ':' + m;
  return (d.getMonth() + 1) + '/' + d.getDate() + ' ' + h + ':' + m;
}

// 复制文本到剪贴板
function copyText(text) {
  if (!text) return;
  if (navigator.clipboard && navigator.clipboard.writeText) {
    navigator.clipboard.writeText(text).then(() => toast('已复制：' + text), () => fallbackCopy(text));
  } else fallbackCopy(text);
}
function fallbackCopy(text) {
  try {
    const ta = document.createElement('textarea');
    ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
    document.body.appendChild(ta); ta.select();
    document.execCommand('copy'); document.body.removeChild(ta);
    toast('已复制：' + text);
  } catch (e) { toast('复制失败，请手动复制'); }
}

// ====== 主题 ======
const THEMES = ['default','dark','warm','nature','ocean','sunset'];
function switchTheme(theme) {
  if (!THEMES.includes(theme)) theme = 'default';
  const link = $('theme-css');
  if (link) link.href = 'assets/css/themes/' + theme + '.css';
  localStorage.setItem('chat_theme', theme);
  document.documentElement.dataset.theme = theme;
  // 每个主题对应一套配色的小鸟图标（rail / 顶栏 / 登录后各处）
  document.querySelectorAll('.js-theme-logo').forEach(img => {
    var want = 'assets/icons/bird-' + theme + '.png?v=20261220s';
    if (img.getAttribute('src') !== want) img.setAttribute('src', want);
  });
}
function cycleTheme() {
  const cur = localStorage.getItem('chat_theme') || 'default';
  const next = THEMES[(THEMES.indexOf(cur) + 1) % THEMES.length];
  switchTheme(next);
  toast('已切换主题：' + next);
}
(function initTheme() {
  const saved = localStorage.getItem('chat_theme');
  if (saved) switchTheme(saved);
  renderThemeActive();
})();

// 聊天背景（localStorage 保存，仅本地生效）
const CHAT_BGS = {
  none: '',
  grad1: 'linear-gradient(135deg,#e0e7ff,#fce7f3)',
  grad2: 'linear-gradient(135deg,#d1fae5,#e0f2fe)',
  grad3: 'linear-gradient(135deg,#fef3c7,#ffe4e6)',
  dots: '#f8fafc url("data:image/svg+xml;utf8,<svg xmlns=\'http://www.w3.org/2000/svg\' width=\'20\' height=\'20\'><circle cx=\'3\' cy=\'3\' r=\'1.5\' fill=\'%23cbd5e1\'/></svg>")',
  bird: "center/cover no-repeat url('assets/backgrounds/bg_bird_pattern.jpg')"
};
// 聊天背景写入专用层 #chatBgLayer；模糊通过 filter 单独控制
// 按房间独立存储：chat_bg_<roomId> / chat_bg_custom_<roomId> / cl_bg_blur_<roomId>
function _bgKey(name) { return 'chat_bg_' + (currentRoom || 'lobby'); }
function _bgCustomKey() { return 'chat_bg_custom_' + (currentRoom || 'lobby'); }
function _bgBlurKey() { return 'cl_bg_blur_' + (currentRoom || 'lobby'); }
function applyChatBg(bg) {
  const layer = $('chatBgLayer');
  if (!layer) return;
  if (bg === 'custom') {
    const data = localStorage.getItem(_bgCustomKey()) || '';
    layer.style.background = data ? ('center/cover no-repeat url("' + data + '")') : '';
  } else if (bg === 'bird') {
    layer.style.background = "center/cover no-repeat url('assets/backgrounds/bg_bird_pattern.jpg?v=20260822g')";
  } else {
    layer.style.background = CHAT_BGS[bg] || '';
    if (bg === 'none' || !bg) layer.style.background = '';
  }
  applyChatBgBlur(parseInt(localStorage.getItem(_bgBlurKey()) || 0, 10));
}
function setChatBg(bg) {
  if (bg !== 'custom') localStorage.setItem(_bgKey(), bg);
  applyChatBg(bg);
  renderBgActive();
}
function setChatBgBlur(v) {
  v = parseInt(v, 10); if (isNaN(v)) v = 0;
  v = Math.max(0, Math.min(10, v));
  localStorage.setItem(_bgBlurKey(), v);
  applyChatBgBlur(v);
  const val = $('bgBlurVal'); if (val) val.textContent = v;
  const rng = $('bgBlurRange'); if (rng && rng.value != v) rng.value = v;
}
function applyChatBgBlur(v) {
  const layer = $('chatBgLayer');
  if (!layer) return;
  v = parseInt(v, 10) || 0;
  layer.style.setProperty('--bg-blur', v > 0 ? (v + 'px') : '0px');
}
function uploadChatBg(input) {
  const file = input.files && input.files[0];
  if (!file) return;
  if (file.size > 2 * 1024 * 1024) { toast('图片需小于 2MB'); return; }
  const reader = new FileReader();
  reader.onload = e => {
    const data = e.target.result;
    localStorage.setItem(_bgCustomKey(), data);
    localStorage.setItem(_bgKey(), 'custom');
    applyChatBg('custom');
    renderBgActive();
    toast('本房间聊天背景已设置');
  };
  reader.readAsDataURL(file);
  input.value = '';
}
function renderThemeActive() {
  const cur = localStorage.getItem('chat_theme') || 'default';
  document.querySelectorAll('#themeGrid .bg-swatch').forEach(s => {
    s.classList.toggle('active', s.dataset.theme === cur);
  });
}
function renderBgActive() {
  const cur = localStorage.getItem(_bgKey()) || 'none';
  document.querySelectorAll('#bgGrid .bg-swatch').forEach(s => {
    s.classList.toggle('active', s.dataset.bg === cur);
  });
}
// 进入某个房间时，重载该房间的背景 + 模糊
function loadRoomBg(roomId) {
  const bg = localStorage.getItem('chat_bg_' + roomId) || 'none';
  applyChatBg(bg);
  const b = parseInt(localStorage.getItem('cl_bg_blur_' + roomId) || 0, 10);
  applyChatBgBlur(b);
  const rng = $('bgBlurRange'); if (rng) rng.value = b;
  const val = $('bgBlurVal'); if (val) val.textContent = b;
  renderBgActive();
}
// 初始化聊天背景（在登录后首次进入房间时由 doEnterRoom 触发）
function initChatBgForRoom() { loadRoomBg(currentRoom || 'lobby'); }

// ====== 抽屉 ======
function openDrawer(tab = 'me') {
  appRoot.classList.add('with-drawer');
  document.body.classList.add('drawer-open');
  drawer.style.display = 'flex';
  switchDrawerTab(tab, document.querySelector(`.drawer-tab[data-tab="${tab}"]`));
  loadProfileData();
  if (tab === 'friends') renderFriends();
}
function closeDrawer() {
  appRoot.classList.remove('with-drawer');
  document.body.classList.remove('drawer-open');
  drawer.style.display = 'none';
}

// ===== 侧栏分区切换（兼容 build x 的前折叠分区与旧 tab）=====
function switchSidePane(pane, el) {
  const p = document.getElementById('pane-' + pane);
  if (p) {
    document.querySelectorAll('.sidebar-tab').forEach(t => t.classList.remove('active'));
    document.querySelectorAll('.sidebar-pane').forEach(x => x.classList.remove('active'));
    if (el) el.classList.add('active');
    p.classList.add('active');
  }
  if (pane === 'friends') renderSideFriends();
  if (pane === 'notices') {
    markNoticesRead();
    renderSideNotices();
  }
}
// 移动端：从房间返回侧栏列表
function backToRoomList() {
  document.body.classList.remove('mobile-room-selected');
  const roomsTab = document.querySelector('.sidebar-tab[data-pane="rooms"]');
  if (roomsTab) switchSidePane('rooms', roomsTab);
  const sb = document.querySelector('.sidebar');
  if (sb) {
    sb.style.display = '';
    sb.scrollTop = 0;
  }
}

// 系统通知：登录、新消息、好友申请、房间邀请、评论、通话失败等
const NOTICE_KEY = 'chatlite_notices';
function localNotices() {
  try { return JSON.parse(localStorage.getItem(NOTICE_KEY) || '[]'); } catch (e) { return []; }
}
function saveLocalNotices(arr) {
  try { localStorage.setItem(NOTICE_KEY, JSON.stringify(arr.slice(0, 50))); } catch (e) {}
}
function addNotice(title, content, type, action) {
  type = type || 'info';
  const arr = localNotices();
  arr.unshift({ id: 'n_' + Date.now() + '_' + Math.random().toString(36).slice(2, 6), title, content, type, action: action || null, ts: Math.floor(Date.now() / 1000), time: new Date().toISOString(), read: false });
  saveLocalNotices(arr);
  renderSideNotices();
}
let serverNotices = [];
async function renderSideNotices() {
  const local = localNotices();
  try {
    const r = await fetch('api/notices.php?action=list', { cache: 'no-store' });
    if (r.ok) {
      const d = await r.json();
      serverNotices = d.notices || [];
    }
  } catch (e) {}
  const wrap = document.getElementById('sideNoticeList');
  const c = document.getElementById('noticeUnreadCount');
  if (!wrap) return;
  const activeNotices = false; // build x：通知改为侧栏常驻分区，角标始终提示未读
  const serverUnread = serverNotices.filter(n => !n.read).length;
  const localUnread = local.filter(n => !n.read).length;
  const unread = serverUnread + localUnread;
  if (c) {
    if (unread > 0 && !activeNotices) { c.textContent = unread > 99 ? '99+' : unread; c.style.display = ''; }
    else c.style.display = 'none';
  }
  const merged = []
    .concat(serverNotices.map((n, i) => ({ ...n, _srv: i, _ts: n.ts || 0 })))
    .concat(local.map((n, i) => ({ ...n, _loc: i, _ts: n.ts || Math.floor(new Date(n.time || 0).getTime() / 1000) })))
    .sort((a, b) => b._ts - a._ts);
  if (!merged.length) {
    wrap.innerHTML = '<div class="empty-hint" style="padding:30px 0">暂无通知<br><span style="font-size:11px;opacity:.7">好友申请、群邀请、评论、系统提醒会显示在这</span></div>';
    return;
  }
  wrap.innerHTML = merged.map(n => {
    const t = new Date((n.ts || 0) * 1000 || n.time);
    const timeStr = isNaN(t.getTime()) ? '' : (pad2(t.getMonth() + 1) + '-' + pad2(t.getDate()) + ' ' + pad2(t.getHours()) + ':' + pad2(t.getMinutes()));
    const typeIcon = { login: '🔐', message: '💬', system: '⚙️', friend: '👥', invite: '📨', moment: '🖼️', call: '📞' }[n.type] || '🔔';
    const clickable = n._srv !== undefined ? (`onclick="openServerNotice(${n._srv})"`) : (n.action ? `onclick="openLocalNotice(${n._loc})"` : '');
    const act = n.action && n.action.label ? `<span class="notice-act">${esc(n.action.label)} ›</span>` : '';
    const delCall = n._srv !== undefined ? `deleteServerNotice(${n._srv})` : `deleteLocalNotice(${n._loc})`;
    return `<div class="room-item notice-item${n.read ? '' : ' unread'}" style="cursor:${clickable ? 'pointer' : 'default'};flex-direction:column;align-items:flex-start;gap:4px;padding:10px 12px" ${clickable}>
      <div style="display:flex;align-items:center;gap:6px;width:100%">
        <span style="font-size:14px">${typeIcon}</span>
        <b style="font-size:13px;flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${esc(n.title)}</b>
        <span style="font-size:10.5px;color:var(--text-secondary);flex-shrink:0">${timeStr}</span>
        <button type="button" class="notice-del" title="删除这条通知" onclick="event.stopPropagation();${delCall}">✕</button>
      </div>
      <div style="font-size:12px;color:var(--text-secondary);line-height:1.5;width:100%;padding-right:18px">${esc(n.content)}</div>
      ${act}
    </div>`;
  }).join('');
}
async function deleteServerNotice(idx) {
  const n = serverNotices[idx];
  if (!n) return;
  serverNotices.splice(idx, 1);
  renderSideNotices();
  try {
    await fetch('api/notices.php?action=delete', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ id: n.id }) });
  } catch (e) {}
  renderSideNotices();
}
function deleteLocalNotice(idx) {
  const arr = localNotices();
  if (idx < 0 || idx >= arr.length) return;
  arr.splice(idx, 1);
  saveLocalNotices(arr);
  renderSideNotices();
}
async function clearAllNotices() {
  if (!confirm('清空所有通知？此操作不可撤销')) return;
  try { localStorage.removeItem(NOTICE_KEY); } catch (e) {}
  try { await fetch('api/notices.php?action=clear', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: '{}' }); } catch (e) {}
  serverNotices = [];
  renderSideNotices();
}
async function markNoticesRead() {
  const local = localNotices();
  if (local.some(n => !n.read)) { local.forEach(n => { n.read = true; }); saveLocalNotices(local); }
  try { await fetch('api/notices.php?action=read_all', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: '{}' }); } catch (e) {}
  const c = document.getElementById('noticeUnreadCount');
  if (c) c.style.display = 'none';
}
async function openServerNotice(idx) {
  const n = serverNotices[idx];
  if (!n) return;
  try { fetch('api/notices.php?action=read', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ id: n.id }) }); } catch (e) {}
  n.read = true;
  const act = n.action || {};
  if (act.view === 'contacts') { if (typeof openAppView === 'function') openAppView('contacts'); return; }
  if (act.view === 'moments') { if (typeof openAppView === 'function') openAppView('moments'); return; }
  if (act.view === 'joinroom') {
    if (n.locked) {
      if (typeof openJoinRoomModal === 'function') openJoinRoomModal();
      const inp = document.getElementById('joinRoomId');
      if (inp) inp.value = n.room_id || '';
      toast('该房间已加密，请输入访问密码加入');
    } else if (n.room_id) {
      if (typeof closeAppView === 'function') { try { closeAppView(); } catch (e) {} }
      switchRoom(n.room_id);
    }
    return;
  }
  renderSideNotices();
}
function openLocalNotice(idx) {
  const arr = localNotices();
  const n = arr[idx];
  if (!n) return;
  n.read = true;
  saveLocalNotices(arr);
  if (n.action && n.action.view && typeof openAppView === 'function') openAppView(n.action.view);
  renderSideNotices();
}
function switchDrawerTab(tab, el) {
  document.querySelectorAll('.drawer-tab').forEach(t => t.classList.remove('active'));
  document.querySelectorAll('.drawer-pane').forEach(p => p.style.display = 'none');
  if (el) el.classList.add('active');
  else {
    const found = document.querySelector(`.drawer-tab[data-tab="${tab}"]`);
    if (found) found.classList.add('active');
  }
  const pane = $('pane-' + tab);
  if (pane) pane.style.display = '';
}

// ====== 个人资料（localStorage 优先） ======
const PROFILE_KEY = 'chatlite_profile';
function loadProfileData() {
  const p = JSON.parse(localStorage.getItem(PROFILE_KEY) || '{}');
  $('profileName').value = p.name || USER.name;
  $('profileBio').value = p.bio || '';
  $('profileQQ').value = p.qq || '';
  $('drawerName').textContent = p.name || USER.name;
  // 磁流体 / 快捷登录
  const magnetic = p.magnetic !== false;
  document.getElementById('toggle-magnetic').classList.toggle('on', magnetic);
  document.body.classList.toggle('page-gradient', magnetic);
  const fast = !!p.fastlogin;
  document.getElementById('toggle-fastlogin').classList.toggle('on', fast);
  // 安全等级
  const safety = p.safety || 'standard';
  document.querySelectorAll('#safetySeg button').forEach(b => {
    b.classList.toggle('active', b.dataset.level === safety);
  });
  // 主题 / 背景选中态
  renderThemeActive();
  renderBgActive();
  // 本机头像：优先显示在抽屉大头像
  applyDrawerLocalAvatar();
  if (document.getElementById('avatarModeTabs')) switchAvatarMode(avatarModeNow());
}
async function saveProfile() {
  const profile = {
    name: $('profileName').value.trim(),
    bio: $('profileBio').value.trim(),
    qq: $('profileQQ').value.trim()
  };
  if (!profile.name) { toast('昵称不能为空'); return; }
  // 同步到后端（昵称）
  try {
    const res = await fetch(AUTH_API + '?action=update_profile', {
      method: 'POST',
      headers: {'Content-Type':'application/json'},
      body: JSON.stringify({ name: profile.name, bio: profile.bio })
    });
    const data = await res.json();
    if (data.error) { toast(data.error); return; }
    localStorage.setItem(PROFILE_KEY, JSON.stringify({...JSON.parse(localStorage.getItem(PROFILE_KEY) || '{}'), ...profile}));
    document.querySelector('.me-name').textContent = profile.name;
    document.querySelector('.me-name-lg').textContent = profile.name;
    toast('资料已保存');
  } catch (e) { toast('保存失败：' + e.message); }
}
async function changePassword() {
  const oldP = $('pwdOld').value, newP = $('pwdNew').value, newP2 = $('pwdNew2').value;
  if (!oldP) { toast('请输入当前密码'); return; }
  if (newP.length < 6) { toast('新密码至少 6 个字符'); return; }
  if (newP !== newP2) { toast('两次新密码不一致'); return; }
  if (!window.ChatCrypto) { toast('加密组件未加载，请刷新页面'); return; }
  try {
    const meta = await ChatCrypto.prelogin('code', USER.code);
    if (meta.error) { toast(meta.error); return; }
    const oldProof = await ChatCrypto.makeProof(oldP, meta);
    const newSalt = ChatCrypto.randomSalt();
    const newDigest = await ChatCrypto.digestFor(newP, newSalt);
    const res = await fetch(AUTH_API + '?action=change_password', {
      method: 'POST', headers: {'Content-Type':'application/json'},
      body: JSON.stringify({
        old_password: oldProof.password,
        old_prehash: oldProof.prehash,
        new_password: newDigest,
        new_salt: newSalt,
        pwd_len: newP.length
      })
    });
    const d = await res.json();
    if (d.error) { toast(d.error); return; }
    toast('密码已修改（加盐哈希）');
    $('pwdOld').value = ''; $('pwdNew').value = ''; $('pwdNew2').value = '';
  } catch (e) { toast('修改失败：' + e.message); }
}
function togglePref(key) {
  const p = JSON.parse(localStorage.getItem(PROFILE_KEY) || '{}');
  if (key === 'magnetic') {
    p.magnetic = !(p.magnetic !== false);
    document.body.classList.toggle('page-gradient', p.magnetic);
    $('toggle-magnetic').classList.toggle('on', p.magnetic);
  } else if (key === 'fastlogin') {
    p.fastlogin = !p.fastlogin;
    $('toggle-fastlogin').classList.toggle('on', p.fastlogin);
  }
  localStorage.setItem(PROFILE_KEY, JSON.stringify(p));
}
function setSafety(level, el) {
  document.querySelectorAll('#safetySeg button').forEach(b => b.classList.remove('active'));
  el.classList.add('active');
  const p = JSON.parse(localStorage.getItem(PROFILE_KEY) || '{}');
  p.safety = level;
  localStorage.setItem(PROFILE_KEY, JSON.stringify(p));
  toast('安全等级：' + (level === 'easy' ? '便捷' : level === 'standard' ? '标准' : '严格'));
}

// ====== 好友（真实后端 API）======
// 侧栏好友列表
function renderSideFriends() {
  fetch('api/friends.php?action=list', { cache: 'no-store' })
    .then(r => r.json())
    .then(d => {
      const list = d.friends || [];
      window._friendsCache = list;
      const c = document.getElementById('friendCount');
      if (c) c.textContent = list.length;
      const wrap = document.getElementById('sideFriendList');
      if (!wrap) return;
      if (!list.length) {
        wrap.innerHTML = '<div class="empty-hint" style="padding:30px 0">暂未添加好友<br><span style="font-size:11px;opacity:.7">点上方按钮搜索添加</span></div>';
        return;
      }
      wrap.innerHTML = list.map(f => {
        const onlineDot = (window._onlineIds && window._onlineIds.has(f.id)) ? '🟢' : '⚪';
        return `
        <div class="room-item" data-friend-id="${esc(f.id)}" onclick="openDM('${esc(f.id)}')">
          <div class="room-icon" style="background:linear-gradient(135deg,#7bed9f,#2ed573);color:#1e272e">${esc((f.name||f.id).charAt(0).toUpperCase())}</div>
          <div class="room-body">
            <div class="room-name">${esc(f.name||f.id)} ${onlineDot}</div>
            <div class="room-sub">${esc(f.code||f.id)}</div>
          </div>
          <div class="room-right"><span class="room-online" style="cursor:pointer" onclick="event.stopPropagation();openProfileCard('${escapeHtml(f.id)}',event)">资料</span></div>
        </div>`;
      }).join('');
    })
    .catch(() => {});
}
function esc(s){const d=document.createElement('div');d.textContent=s==null?'':String(s);return d.innerHTML;}

// ====== 真实 WebRTC 语音 / 视频通话（信令走 api/call.php 轮询，零数据库） ======
const CALL_API = 'api/call.php';
let vcStream = null, vcPeer = null, vcTimer = null;
let vcMuted = false, vcMicOn = false, vcCamOn = true, vcMode = 'audio';
let vcCurrentCall = null, vcPollTimer = null, vcTimer0 = 0;
let incomingCall = null, vcAccepting = false;
const vcDismissed = {};

function vcSetStatus(t) { const el = $('vcStatus'); if (el) el.textContent = t; }
function vcApplyTracks() {
  if (!vcStream) return;
  vcStream.getAudioTracks().forEach(t => { t.enabled = vcMicOn && !vcMuted; });
  vcStream.getVideoTracks().forEach(t => { t.enabled = vcCamOn; });
}
function vcMedia(mode) {
  if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
    return Promise.reject(new Error('当前浏览器不支持 getUserMedia'));
  }
  if (mode === 'video') {
    return navigator.mediaDevices.getUserMedia({
      video: { width: { ideal: 640 }, height: { ideal: 480 }, facingMode: 'user' },
      audio: true
    });
  }
  return navigator.mediaDevices.getUserMedia({ audio: true });
}
function vcWaitIce(pc) {
  return new Promise(resolve => {
    if (pc.iceGatheringState === 'complete') return resolve();
    let done = false;
    const finish = () => { if (!done) { done = true; resolve(); } };
    pc.addEventListener('icegatheringstatechange', () => { if (pc.iceGatheringState === 'complete') finish(); });
    setTimeout(finish, 1500);
  });
}
function vcNewPeer() {
  const pc = new RTCPeerConnection({
    iceServers: [{ urls: 'stun:stun.l.google.com:19302' }, { urls: 'stun:stun1.l.google.com:19302' }]
  });
  pc.ontrack = ev => {
    const stream = (ev.streams && ev.streams[0]) || new MediaStream([ev.track]);
    const hasVideo = stream.getVideoTracks().length > 0;
    const rv = $('vcRemoteVideo');
    const ra = $('vcRemoteAudio');
    if (vcMode === 'video' && hasVideo && rv) {
      rv.srcObject = stream;
      rv.style.display = 'block';
      rv.play().catch(() => {});
    } else if (ra) {
      ra.srcObject = stream;
      ra.play().catch(() => {});
    }
    vcSetStatus('已连接');
  };
  pc.onconnectionstatechange = () => {
    if (!vcPeer || vcPeer !== pc) return;
    const st = pc.connectionState;
    if (st === 'connected') { vcSetStatus('已连接'); }
    else if (st === 'disconnected') { vcSetStatus('连接不稳定…'); }
    else if (st === 'failed') { vcSetStatus('连接失败'); addNotice('📞 通话连接失败', '点对点连接失败，可能是网络/NAT 限制，请稍后重试', 'call'); }
  };
  return pc;
}
function vcStartTimer() {
  if (vcTimer) return;
  vcTimer0 = Date.now();
  const el = $('vcTimer');
  if (el) el.style.display = '';
  vcTimer = setInterval(() => {
    const s = Math.floor((Date.now() - vcTimer0) / 1000);
    const mm = String(Math.floor(s / 60)).padStart(2, '0');
    const ss = String(s % 60).padStart(2, '0');
    if (el) el.textContent = mm + ':' + ss;
  }, 1000);
}
function vcCleanupMedia() {
  clearInterval(vcTimer); vcTimer = null;
  clearInterval(vcPollTimer); vcPollTimer = null;
  if (vcPeer) {
    const pc = vcPeer; vcPeer = null;
    try { pc.ontrack = null; pc.onconnectionstatechange = null; pc.close(); } catch (e) {}
  }
  if (vcStream) { vcStream.getTracks().forEach(t => { try { t.stop(); } catch (e) {} }); vcStream = null; }
  const lv = $('vcVideo'); if (lv) lv.srcObject = null;
  const rv = $('vcRemoteVideo'); if (rv) { rv.srcObject = null; rv.style.display = 'none'; }
  const ra = $('vcRemoteAudio'); if (ra) ra.srcObject = null;
  if ($('vcVideoWrap')) $('vcVideoWrap').style.display = 'none';
  if ($('vcAvatar')) $('vcAvatar').style.display = '';
}
function vcFinish(quiet) {
  const call = vcCurrentCall;
  vcCurrentCall = null;
  if (call && call.id) {
    try { fetch(CALL_API + '?action=hangup', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ id: call.id }), keepalive: true }); } catch (e) {}
  }
  vcCleanupMedia();
  closeModal('voiceCallModal');
  if (quiet !== true) toast('通话已结束');
}
function endVoiceCall(ev) { vcFinish(ev === true || (ev && ev.type && ev.target !== ev.currentTarget)); }
function vcStartPoll() {
  clearInterval(vcPollTimer);
  vcPollTimer = setInterval(async () => {
    if (!vcCurrentCall || !vcPeer) return;
    try {
      const r = await fetch(CALL_API + '?action=state&id=' + encodeURIComponent(vcCurrentCall.id), { cache: 'no-store' });
      const d = await r.json();
      if (d.error) {
        if (d.status === 'gone') { vcFinish(true); toast('通话已结束'); }
        return;
      }
      const c = d.call;
      vcCurrentCall.status = c.status;
      if (c.status === 'ended' || c.status === 'declined' || c.status === 'missed') {
        const other = c.from_name || '对方';
        const rejected = c.status === 'declined';
        vcFinish(true);
        toast(rejected ? '对方拒绝了通话' : '通话已结束');
        if (rejected) addNotice('📞 通话被拒绝', other + ' 拒绝了你的通话邀请', 'call');
        return;
      }
      if (c.status === 'active' && c.answer && !vcPeer.currentRemoteDescription) {
        await vcPeer.setRemoteDescription(new RTCSessionDescription(c.answer));
        vcSetStatus('正在建立点对点连接…');
      }
    } catch (e) {}
  }, 1500);
}
async function vcStartCall(mode) {
  if (!currentRoom) { toast('请先进入一个房间'); return; }
  if (vcCurrentCall || vcAccepting) { toast('当前已有通话进行中'); return; }
  vcMode = mode === 'video' ? 'video' : 'audio';
  vcMuted = false; vcMicOn = true; vcCamOn = true;
  const roomLabel = currentRoom === 'lobby' ? '大厅' : (currentRoom.indexOf('dm_') === 0 ? '私聊' : '房间');
  $('vcName').textContent = roomLabel + (vcMode === 'video' ? '视频通话' : '语音通话');
  vcSetStatus('正在申请麦克风' + (vcMode === 'video' ? '/摄像头' : '') + '…');
  $('vcTimer').style.display = 'none';
  $('vcBody').innerHTML = '<div class="voice-call-hint">' + (vcMode === 'video' ? '🎥 等待房间里的其他人接听…' : '🎙️ 等待房间里的其他人接听…') + '</div>';
  $('vcMicBtn').classList.add('on'); $('vcMuteBtn').classList.remove('muted'); $('vcVideoBtn').classList.remove('muted');
  $('vcRemoteVideo').style.display = 'none';
  openModal('voiceCallModal');

  let stream = null;
  try {
    stream = await vcMedia(vcMode);
  } catch (err) {
    if (vcMode === 'video') {
      try { stream = await vcMedia('audio'); vcMode = 'audio'; toast('摄像头不可用，已切换为语音通话'); }
      catch (e2) {}
    }
    if (!stream) {
      const reason = (err && (err.name || err.message)) || '权限被拒绝';
      toast('无法开始通话：' + reason);
      addNotice('📞 通话失败', '无法获取麦克风/摄像头：' + reason + '。请检查系统/浏览器权限，或确认使用 HTTPS 访问', 'call');
      vcFinish(true);
      return;
    }
  }
  vcStream = stream;
  if (vcMode === 'video' && stream.getVideoTracks().length) {
    const lv = $('vcVideo');
    if (lv) { lv.srcObject = stream; lv.play().catch(() => {}); }
    if ($('vcVideoWrap')) $('vcVideoWrap').style.display = 'block';
    if ($('vcAvatar')) $('vcAvatar').style.display = 'none';
  }
  const pc = vcNewPeer();
  vcPeer = pc;
  stream.getTracks().forEach(t => pc.addTrack(t, stream));
  try {
    const offer = await pc.createOffer();
    await pc.setLocalDescription(offer);
    await vcWaitIce(pc);
    const res = await fetch(CALL_API + '?action=start', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ room: currentRoom, mode: vcMode, offer: pc.localDescription })
    });
    const d = await res.json();
    if (d.error) {
      toast(d.error); addNotice('📞 通话失败', d.error, 'call');
      vcFinish(true);
      return;
    }
    vcCurrentCall = d.call;
    vcSetStatus('正在呼叫房间里的成员…');
    vcStartPoll();
  } catch (err) {
    toast('发起通话失败');
    addNotice('📞 通话失败', '发起通话时出错：' + ((err && err.message) || '网络异常'), 'call');
    vcFinish(true);
  }
}
function startVoiceCall() { vcStartCall('audio'); }
function startVideoCall() { vcStartCall('video'); }
function toggleVcMic() {
  vcMicOn = !vcMicOn;
  $('vcMicBtn').classList.toggle('on', vcMicOn);
  vcApplyTracks();
  vcSetStatus(vcMicOn ? '麦克风已开启' : '麦克风已关闭');
  toast(vcMicOn ? '麦克风已开启' : '麦克风已关闭');
}
function toggleVcMute() {
  vcMuted = !vcMuted;
  $('vcMuteBtn').classList.toggle('muted', vcMuted);
  vcApplyTracks();
  toast(vcMuted ? '已静音' : '已取消静音');
}
function toggleVcCam() {
  if (!vcStream || !vcStream.getVideoTracks().length) { toast('当前不是视频通话'); return; }
  vcCamOn = !vcCamOn;
  vcApplyTracks();
  $('vcVideoBtn').classList.toggle('muted', !vcCamOn);
  toast(vcCamOn ? '摄像头已开启' : '摄像头已关闭');
}
async function acceptIncomingCall() {
  const inc = incomingCall;
  if (!inc || vcAccepting) return;
  vcAccepting = true;
  closeModal('incomingCallModal');
  vcMode = inc.mode === 'video' ? 'video' : 'audio';
  vcMuted = false; vcMicOn = true; vcCamOn = true;
  $('vcName').textContent = (inc.from_name || '对方') + (vcMode === 'video' ? ' · 视频通话' : ' · 语音通话');
  vcSetStatus('正在接听…');
  $('vcTimer').style.display = 'none';
  $('vcRemoteVideo').style.display = 'none';
  $('vcMicBtn').classList.add('on'); $('vcMuteBtn').classList.remove('muted'); $('vcVideoBtn').classList.remove('muted');
  $('vcBody').innerHTML = '<div class="voice-call-hint">' + (vcMode === 'video' ? '🎥 正在建立视频连接…' : '🎙️ 正在建立语音连接…') + '</div>';
  openModal('voiceCallModal');

  let stream = null;
  try {
    stream = await vcMedia(vcMode);
  } catch (err) {
    if (vcMode === 'video') { try { stream = await vcMedia('audio'); vcMode = 'audio'; } catch (e2) {} }
    if (!stream) {
      const reason = (err && (err.name || err.message)) || '权限被拒绝';
      addNotice('📞 来电接听失败', '无法获取麦克风/摄像头：' + reason, 'call');
      toast('接听失败：无法使用麦克风/摄像头');
      vcAccepting = false;
      try { fetch(CALL_API + '?action=hangup', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ id: inc.id }) }); } catch (e) {}
      incomingCall = null;
      vcFinish(true);
      return;
    }
  }
  vcStream = stream;
  if (vcMode === 'video' && stream.getVideoTracks().length) {
    const lv = $('vcVideo');
    if (lv) { lv.srcObject = stream; lv.play().catch(() => {}); }
    if ($('vcVideoWrap')) $('vcVideoWrap').style.display = 'block';
    if ($('vcAvatar')) $('vcAvatar').style.display = 'none';
  }
  try {
    const r = await fetch(CALL_API + '?action=state&id=' + encodeURIComponent(inc.id), { cache: 'no-store' });
    const d = await r.json();
    if (d.error || !d.call || !d.call.offer) {
      toast(d.error || '来电已取消');
      vcAccepting = false; incomingCall = null; vcFinish(true);
      return;
    }
    const pc = vcNewPeer();
    vcPeer = pc;
    stream.getTracks().forEach(t => pc.addTrack(t, stream));
    await pc.setRemoteDescription(new RTCSessionDescription(d.call.offer));
    const answer = await pc.createAnswer();
    await pc.setLocalDescription(answer);
    await vcWaitIce(pc);
    const res = await fetch(CALL_API + '?action=answer', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ id: inc.id, sdp: pc.localDescription })
    });
    const da = await res.json();
    if (da.error) { toast(da.error); vcAccepting = false; incomingCall = null; vcFinish(true); return; }
    vcCurrentCall = da.call;
    incomingCall = null; vcAccepting = false;
    vcSetStatus('正在建立点对点连接…');
    vcStartPoll();
    vcStartTimer();
  } catch (err) {
    toast('接听失败');
    addNotice('📞 接听失败', (err && err.message) || '建立连接时出错', 'call');
    vcAccepting = false; incomingCall = null;
    vcFinish(true);
  }
}
function declineIncomingCall() {
  const inc = incomingCall;
  incomingCall = null;
  closeModal('incomingCallModal');
  if (inc && inc.id) {
    vcDismissed[inc.id] = true;
    try { fetch(CALL_API + '?action=hangup', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ id: inc.id }) }); } catch (e) {}
    toast('已拒绝通话');
  }
}
async function pollIncomingCalls() {
  if (!currentRoom || vcCurrentCall || vcAccepting || incomingCall || document.hidden) return;
  try {
    const r = await fetch(CALL_API + '?action=incoming&room=' + encodeURIComponent(currentRoom), { cache: 'no-store' });
    if (!r.ok) return;
    const d = await r.json();
    const list = d.calls || [];
    const c = list.find(x => !vcDismissed[x.id]);
    if (!c) return;
    incomingCall = c;
    $('incomingCallIcon').textContent = c.mode === 'video' ? '🎥' : '📞';
    $('incomingCallTitle').textContent = (c.from_name || '有人') + (c.mode === 'video' ? ' 邀请你视频通话' : ' 邀请你语音通话');
    $('incomingCallSub').textContent = '同一房间 · 点击接听建立点对点连接';
    openModal('incomingCallModal');
    addNotice('📞 来电提醒', (c.from_name || '有人') + (c.mode === 'video' ? ' 邀请你视频通话' : ' 邀请你语音通话'), 'call');
  } catch (e) {}
}
setInterval(pollIncomingCalls, 2200);

// 打开与好友的私聊（虚拟房间：dm_两人id排序拼接，无需在 rooms.json 注册）
function openDM(friendId) {
  const me = USER.id;
  const pair = [me, friendId].sort();
  const roomId = 'dm_' + pair[0] + '_' + pair[1];
  // 构造一个临时 room-item 元素并进入
  const fakeEl = document.createElement('div');
  fakeEl.dataset.name = '私聊';
  fakeEl.dataset.room = roomId;
  fakeEl.dataset.locked = '0';
  currentRoom = roomId;
  loadRoomBg(roomId);
  document.querySelectorAll('.room-item').forEach(x => x.classList.remove('active'));
  // 移动端切换
  if (window.innerWidth <= 880) document.body.classList.add('mobile-room-selected');
  $('currentRoomName').textContent = '💬 私聊';
  $('currentRoomSub').textContent = 'PRIVATE · 仅两人可见';
  $('headerIcon').textContent = '🔒';
  messagesEl.innerHTML = '<div class="empty-state"><div class="emoji">💬</div><div>加载中...</div></div>';
  lastFetch = 0;
  const cached = loadCachedMsgs(roomId);
  if (cached && cached.length) { messagesEl.innerHTML = ''; appendMessages(cached, true); }
  fetchMessages();
  toast('已进入私聊（消息仅你二人可见）');
}

// 搜索用户（主动加好友入口）
// 打开添加好友弹窗（默认列出全部可加用户）
async function openAddFriendModal() {
  const inp = document.getElementById('addFriendSearch');
  if (inp) inp.value = '';
  openModal('addFriendModal');
  await renderAddFriendList('');
}
// 弹窗内搜索（实时）
async function searchAddFriend() {
  const q = document.getElementById('addFriendSearch').value.trim();
  await renderAddFriendList(q);
}
// 渲染可加用户列表
async function renderAddFriendList(q) {
  const wrap = document.getElementById('addFriendList');
  if (!wrap) return;
  wrap.innerHTML = '<div class="empty-hint">加载中…</div>';
  try {
    const r = await fetch('api/friends.php?action=search&q=' + encodeURIComponent(q), { cache: 'no-store' });
    const d = await r.json();
    const users = d.users || [];
    if (!users.length) {
      wrap.innerHTML = '<div class="empty-hint">' + (q ? '未找到匹配的用户' : '暂无其他可添加的用户') + '</div>';
      return;
    }
    wrap.innerHTML = users.map(u => `
      <div class="friend-row" style="padding:8px 10px">
        ${u.avatar
          ? `<div class="friend-avatar" style="background:var(--accent);color:#fff;overflow:hidden"><img src="${esc(avatarSrc(u.avatar))}" style="width:100%;height:100%;object-fit:cover" onerror="this.remove()"><span class="av-fallback">${esc((u.name||'?').charAt(0).toUpperCase())}</span></div>`
          : `<div class="friend-avatar" style="background:var(--accent);color:#fff">${esc((u.name||'?').charAt(0).toUpperCase())}</div>`}
        <div class="friend-info">
          <div class="friend-name">${esc(u.name)}</div>
          <div class="friend-code">${esc(u.code || u.id)}</div>
        </div>
        <button class="btn-sm primary" onclick="applyFriend('${esc(u.id)}','${esc(u.name)}')">＋ 加好友</button>
      </div>
    `).join('');
  } catch (e) { wrap.innerHTML = '<div class="empty-hint">加载失败</div>'; }
}

// 主动申请加好友
async function applyFriend(uid, uname) {
  try {
    const r = await fetch('api/friends.php?action=apply', {
      method: 'POST', headers: {'Content-Type':'application/json'},
      body: JSON.stringify({ to: uid, msg: '' })
    });
    const d = await r.json();
    if (d.error) { toast(d.error); return; }
    toast('已向 ' + uname + ' 发送好友申请');
    renderFriends();
    // 刷新弹窗列表（该用户应消失，因为已是待验证状态）
    const inp = document.getElementById('addFriendSearch');
    if (inp && !document.getElementById('addFriendModal').classList.contains('hidden')) {
      await renderAddFriendList(inp.value.trim());
    }
  } catch (e) { toast('申请失败'); }
}

// 抽屉三个列表（好友/收到/已发）
async function renderFriends() {
  try {
    const [f, a, s] = await Promise.all([
      fetch('api/friends.php?action=list', { cache: 'no-store' }).then(r => r.json()),
      fetch('api/friends.php?action=list_apply', { cache: 'no-store' }).then(r => r.json()),
      fetch('api/friends.php?action=list_sent', { cache: 'no-store' }).then(r => r.json())
    ]);
    const list = f.friends || [];
    const recv = a.applies || [];
    const sent = s.sent || [];
    document.getElementById('friendCount').textContent = list.length;
    document.getElementById('recvCount').textContent = recv.length;
    document.getElementById('sentCount').textContent = sent.length;

    document.getElementById('friendList').innerHTML = list.length ? list.map(fl => `
      <div class="friend-row">
        <div class="friend-avatar" style="background:var(--accent);color:#fff">${esc((fl.name||fl.id).charAt(0).toUpperCase())}</div>
        <div class="friend-info">
          <div class="friend-name">${esc(fl.name||fl.id)}</div>
          <div class="friend-code">${esc(fl.code||'')}</div>
        </div>
        <div class="friend-actions">
          <button title="私聊" onclick="toast('私聊功能开发中')">💬</button>
          <button class="remove" title="删除" onclick="removeFriend('${esc(fl.id)}','${esc(fl.name||fl.id)}')">✕</button>
        </div>
      </div>
    `).join('') : '<div class="empty-hint">还没有好友，搜索添加吧</div>';

    document.getElementById('recvList').innerHTML = recv.length ? recv.map(r => `
      <div class="friend-row">
        <div class="friend-avatar" style="background:var(--accent);color:#fff">${esc((r.from_name||'?').charAt(0).toUpperCase())}</div>
        <div class="friend-info">
          <div class="friend-name">${esc(r.from_name)} <span style="font-size:11px;color:var(--danger);font-weight:500">申请中</span></div>
          <div class="friend-code">${esc(r.msg || '请求添加你为好友')}</div>
        </div>
        <div class="friend-actions">
          <button onclick="acceptFriend('${esc(r.id)}')">同意</button>
          <button class="remove" onclick="rejectFriend('${esc(r.id)}')">拒绝</button>
        </div>
      </div>
    `).join('') : '<div class="empty-hint">暂无收到的申请</div>';

    document.getElementById('sentList').innerHTML = sent.length ? sent.map(s => `
      <div class="friend-row">
        <div class="friend-avatar" style="background:var(--bg-card)">?</div>
        <div class="friend-info">
          <div class="friend-name">${esc(s.to)} <span style="font-size:11px;color:var(--text-secondary);font-weight:500">${s.status === 'pending' ? '等待验证' : s.status === 'accepted' ? '已通过' : '已拒绝'}</span></div>
          <div class="friend-code">${esc(s.msg || '已发送好友申请')}</div>
        </div>
      </div>
    `).join('') : '<div class="empty-hint">暂无已发送的申请</div>';
  } catch (e) {
    console.error(e);
  }
}
async function acceptFriend(id) {
  try {
    const r = await fetch('api/friends.php?action=accept', {
      method: 'POST', headers: {'Content-Type':'application/json'}, body: JSON.stringify({ id })
    });
    const d = await r.json();
    if (d.error) { toast(d.error); return; }
    toast(d.message || '已同意');
    renderFriends(); renderSideFriends();
  } catch (e) { toast('操作失败'); }
}
async function rejectFriend(id) {
  try {
    const r = await fetch('api/friends.php?action=reject', {
      method: 'POST', headers: {'Content-Type':'application/json'}, body: JSON.stringify({ id })
    });
    const d = await r.json();
    if (d.error) { toast(d.error); return; }
    toast('已拒绝');
    renderFriends();
  } catch (e) { toast('操作失败'); }
}
async function removeFriend(id, name) {
  try { if (!confirm('确认删除好友 ' + name + '？')) return; } catch (e) {}
  try {
    const r = await fetch('api/friends.php?action=remove', {
      method: 'POST', headers: {'Content-Type':'application/json'}, body: JSON.stringify({ uid: id })
    });
    const d = await r.json();
    if (d.error) { toast(d.error); return; }
    toast('已删除好友');
    renderFriends(); renderSideFriends();
  } catch (e) { toast('操作失败'); }
}

// ====== 房间 ======
function switchRoom(roomId) {
  let el = document.querySelector('.room-item[data-room="' + roomId + '"]');
  if (!el) el = document.querySelector('[data-room="' + roomId + '"]');
  if (!el) {
    // 服务器频道不在主页群聊列表里：交给服务器工作区定位并进入
    if (typeof window.wsEnterRoomById === 'function') { window.wsEnterRoomById(roomId); return; }
    return;
  }
  const locked = el.dataset.locked === '1';
  if (locked && !unlockedRooms.has(roomId)) {
    pendingRoom = roomId;
    openModal('roomPwdModal');
    setTimeout(() => $('roomPwdInput').focus(), 100);
    return;
  }
  doEnterRoom(roomId, el);
}
function doEnterRoom(roomId, el) {
  // 从主页/积分中心等全屏视图点击群聊时，先收起视图回到聊天界面
  if (typeof closeAppView === 'function') { try { closeAppView(); } catch (e) {} }
  currentRoom = roomId;
  currentRoomData = null;
  try { if (typeof cancelReply === 'function') cancelReply(); } catch (e) {}
  try { pinnedMsgs = []; const pb = document.getElementById('pinnedBar'); if (pb) pb.hidden = true; } catch (e) {}
  try { updateRoomPrefUI(); } catch (e) {}
  // 切换房间时立即按该房间的背景/模糊重载
  loadRoomBg(roomId);
  document.querySelectorAll('.room-item').forEach(x => x.classList.remove('active'));
  if (el) el.classList.add('active');
  if (typeof window.syncRailRoom === 'function') window.syncRailRoom(roomId);
  if (typeof window.sidebarOnRoomEnter === 'function') window.sidebarOnRoomEnter(roomId);
  // 移动端：标记已选房间，CSS 切换到主区显示
  if (window.innerWidth <= 880) {
    document.body.classList.add('mobile-room-selected');
    setTimeout(() => { messagesEl.scrollTop = messagesEl.scrollHeight; }, 100);
  }
  const name = el ? el.dataset.name : roomId;
  const desc = el ? el.dataset.desc : '';
  const srvId = el && el.dataset ? (el.dataset.serverId || '') : '';
  const srvName = el && el.dataset ? (el.dataset.serverName || '') : '';
  const isLobby = roomId === 'lobby';
  const roomAv = el && el.dataset ? (el.dataset.avatar || '') : '';
  $('currentRoomName').textContent = name;
  if (srvId) {
    // 服务器频道：醒目标出所属服务器，和普通群聊区分
    $('currentRoomSub').textContent = '服务器 · ' + (srvName || '未命名') + ' · 文字频道';
    $('headerIcon').textContent = '#';
    document.body.classList.add('in-server-channel');
  } else {
    $('currentRoomSub').textContent = isLobby
      ? '群聊 · 公开大厅'
      : (el && el.dataset.locked === '1' ? '群聊 · 加密群' : '群聊 · 已加入');
    const headerFallback = isLobby ? '🏠' : (el && el.dataset.locked === '1' ? '🔒' : '💬');
    if (roomAv) {
      $('headerIcon').innerHTML = '<img class="header-room-av" src="uploads/avatars/' + encodeURIComponent(roomAv) + '" alt="" onerror="this.remove()"><span class="room-fb">' + headerFallback + '</span>';
    } else {
      $('headerIcon').textContent = headerFallback;
    }
    document.body.classList.remove('in-server-channel');
  }
  // 通知服务器工作区：服务器频道保持工作区侧栏，普通群聊自动退出服务器模式
  if (typeof window.__wsOnRoomEntered === 'function') {
    try { window.__wsOnRoomEntered(roomId, el); } catch (e) {}
  }
  messagesEl.innerHTML = '<div class="empty-state"><div class="emoji">💬</div><div>加载中...</div></div>';
  messagesEl.dataset.lastDay = '';
  lastFetch = 0;
  // 先显示本地缓存（即使服务器数据被清，本设备仍能看自己的记录）
  const cached = loadCachedMsgs(roomId);
  if (cached && cached.length) {
    messagesEl.innerHTML = '';
    appendMessages(cached, true);
    setTimeout(() => { messagesEl.scrollTop = messagesEl.scrollHeight; }, 30);
  }
  fetchMessages();
  loadPinnedMessages(roomId);
  // 移动端点房间后由 CSS( body.mobile-room-selected .sidebar{display:none} )自动收起侧栏
  // 注意：不要用 inline style.display 隐藏，否则返回时无法被 class 恢复
}

// ====== 房间搜索 ======
$('roomSearch').addEventListener('input', e => {
  const q = e.target.value.trim().toLowerCase();
  document.querySelectorAll('.room-item').forEach(el => {
    const name = (el.dataset.name || '').toLowerCase();
    el.style.display = !q || name.includes(q) ? '' : 'none';
  });
});

// ====== 房间密码弹窗 ======
async function submitRoomPwd() {
  const input = $('roomPwdInput');
  const err = $('roomPwdErr');
  const pwd = input.value;
  if (!pwd) { err.textContent = '请输入密码'; err.style.display = 'block'; return; }
  try {
    const res = await fetch(API + '?action=join', {
      method: 'POST', headers: {'Content-Type':'application/json'},
      body: JSON.stringify({ room: pendingRoom, password: pwd })
    });
    const data = await res.json();
    if (data.error) { err.textContent = data.error; err.style.display = 'block'; return; }
    unlockedRooms.add(pendingRoom);
    closeModal('roomPwdModal');
    const el = document.querySelector('[data-room="' + pendingRoom + '"]');
    const r = pendingRoom; pendingRoom = null;
    doEnterRoom(r, el);
  } catch (e) { err.textContent = '验证失败'; err.style.display = 'block'; }
}

// ====== 创建群聊（独立群聊 · 多父级 · 按身份计价） ======
function renderParentPick(box, options, selected, nameAttr) {
  if (!box) return;
  if (!options || !options.length) options = [{ id: 'main', type: 'main', name: '主服务器', icon: '🏛️' }];
  box.innerHTML = options.map(function (p) {
    const on = selected.indexOf(p.id) >= 0;
    const sub = p.type === 'community' ? '社区' : (p.type === 'server' ? '服务器' : '官方');
    return '<label class="parent-pick-item' + (on ? ' on' : '') + '">' +
      '<input type="checkbox" ' + (nameAttr || '') + ' value="' + esc(p.id) + '"' + (on ? ' checked' : '') + ' onchange="this.parentNode.classList.toggle(\'on\',this.checked)">' +
      '<span>' + esc(p.icon || '🏛️') + '</span><b>' + esc(p.name || p.id) + '</b><i>' + sub + '</i></label>';
  }).join('');
}
function openCreateRoomModal() {
  openModal('createRoomModal');
  const box = $('newRoomParents');
  const active = (typeof window.sbGetActiveParent === 'function') ? window.sbGetActiveParent() : 'main';
  const options = (typeof window.sbParentOptions === 'function') ? window.sbParentOptions() : [];
  const sel = [];
  if (active && options.some(function (p) { return p.id === active; })) sel.push(active);
  if (!sel.length) sel.push('main');
  renderParentPick(box, options, sel);
  const costEl = $('newRoomCost');
  fetch('api/economy.php?action=wallet', { cache: 'no-store' }).then(function (r) { return r.json(); }).then(function (w) {
    if (!costEl || w.error) return;
    const c = parseInt(w.room_cost || 0, 10);
    costEl.innerHTML = c > 0
      ? '当前身份「' + esc(w.role_name || '普通用户') + '」：创建群聊 <b>' + c + ' 积分</b>（余额 ' + parseInt(w.coins || 0, 10) + '）；VIP 40 / 版主 30 / 管理员免费'
      : '当前身份「' + esc(w.role_name || '管理员') + '」：创建群聊免费';
    costEl.dataset.cost = c;
  }).catch(function () {});
  setTimeout(() => { try { $('newRoomName').focus(); } catch (e) {} }, 100);
}
async function submitCreateRoom() {
  const name = $('newRoomName').value.trim();
  const desc = $('newRoomDesc').value.trim();
  const pwd = $('newRoomPwd').value.trim();
  if (!name) { toast('请输入房间名称'); return; }
  const parent_ids = Array.from(document.querySelectorAll('#newRoomParents input[type=checkbox]:checked')).map(function (c) { return c.value; });
  if (!parent_ids.length) parent_ids.push('main');
  try {
    const res = await fetch(API + '?action=create', {
      method: 'POST', headers: {'Content-Type':'application/json'},
      body: JSON.stringify({ name, desc, password: pwd, parent_ids })
    });
    const data = await res.json();
    if (data.error) { toast(data.error); return; }
    closeModal('createRoomModal');
    toast(data.cost ? '群聊已创建（花费 ' + data.cost + ' 积分）' : '群聊已创建');
    if (data.room) {
      showRoomInviteCard(data.room);
      try { refreshRoomListAfterCreate(data.room); } catch (e) {}
    } else {
      setTimeout(() => location.reload(), 500);
    }
  } catch (e) { toast('创建失败'); }
}

// ====== 创建成功后的邀请卡片（Canvas 生成图片 + 链接 + 通知好友） ======
let currentInviteRoom = null;
function inviteRoomLink(room) {
  const base = location.origin + location.pathname;
  return base + '?join=' + encodeURIComponent(room.id) + (room.password ? '&pwd=' + encodeURIComponent(room.password) : '');
}
function wrapCanvasText(ctx, text, maxWidth, maxLines) {
  const lines = [];
  let cur = '';
  for (const ch of String(text || '')) {
    if (ctx.measureText(cur + ch).width > maxWidth && cur) {
      lines.push(cur); cur = ch;
      if (lines.length >= maxLines) break;
    } else cur += ch;
  }
  if (cur && lines.length < maxLines) lines.push(cur);
  return lines;
}
function drawRoomInviteCard(room) {
  const W = 720, H = 960;
  const cv = document.createElement('canvas');
  cv.width = W; cv.height = H;
  const ctx = cv.getContext('2d');
  const g = ctx.createLinearGradient(0, 0, W, H);
  g.addColorStop(0, '#5865f2'); g.addColorStop(.55, '#7b4ff2'); g.addColorStop(1, '#1e2140');
  ctx.fillStyle = g; ctx.fillRect(0, 0, W, H);
  // 装饰圆
  ctx.globalAlpha = .12; ctx.fillStyle = '#fff';
  ctx.beginPath(); ctx.arc(W - 60, 40, 220, 0, Math.PI * 2); ctx.fill();
  ctx.beginPath(); ctx.arc(40, H - 40, 180, 0, Math.PI * 2); ctx.fill();
  ctx.globalAlpha = 1;
  // 主卡片
  ctx.fillStyle = 'rgba(17,18,20,.86)';
  ctx.beginPath(); ctx.roundRect(54, 150, W - 108, H - 300, 36); ctx.fill();
  ctx.fillStyle = '#fff'; ctx.textAlign = 'center';
  ctx.font = '800 40px system-ui,-apple-system,"Microsoft YaHei",sans-serif';
  ctx.fillText('ChatLite', W / 2, 86);
  ctx.font = '500 22px system-ui,-apple-system,"Microsoft YaHei",sans-serif';
  ctx.fillStyle = 'rgba(255,255,255,.75)';
  ctx.fillText('邀请你加入房间', W / 2, 122);
  // 房间图标
  ctx.font = '84px "Apple Color Emoji","Segoe UI Emoji",sans-serif';
  ctx.fillText(room.locked ? '🔒' : '💬', W / 2, 300);
  // 房间名
  ctx.fillStyle = '#fff'; ctx.font = '800 46px system-ui,-apple-system,"Microsoft YaHei",sans-serif';
  const titleLines = wrapCanvasText(ctx, room.name, W - 190, 2);
  let y = 382;
  titleLines.forEach(line => { ctx.fillText(line, W / 2, y); y += 58; });
  if (room.desc) {
    ctx.fillStyle = 'rgba(255,255,255,.68)'; ctx.font = '400 24px system-ui,-apple-system,"Microsoft YaHei",sans-serif';
    wrapCanvasText(ctx, room.desc, W - 190, 2).forEach(line => { ctx.fillText(line, W / 2, y + 8); y += 34; });
  }
  // 信息框
  const boxY = Math.min(y + 34, 640);
  ctx.fillStyle = 'rgba(255,255,255,.08)';
  ctx.beginPath(); ctx.roundRect(110, boxY, W - 220, room.locked ? 176 : 136, 22); ctx.fill();
  ctx.textAlign = 'left'; ctx.font = '600 21px system-ui,-apple-system,"Microsoft YaHei",sans-serif';
  ctx.fillStyle = 'rgba(255,255,255,.55)';
  ctx.fillText('房间 ID', 142, boxY + 44);
  ctx.fillStyle = '#fff'; ctx.font = '700 27px ui-monospace,Consolas,monospace';
  ctx.fillText(room.id, 142, boxY + 80);
  let infoY = boxY + 118;
  if (room.locked) {
    ctx.fillStyle = 'rgba(255,255,255,.55)'; ctx.font = '600 21px system-ui,-apple-system,"Microsoft YaHei",sans-serif';
    ctx.fillText('访问密码', 142, boxY + 120);
    ctx.fillStyle = '#ffd166'; ctx.font = '700 27px ui-monospace,Consolas,monospace';
    ctx.fillText(room.password || '', 142, boxY + 156);
  } else {
    ctx.fillStyle = 'rgba(255,255,255,.55)'; ctx.font = '500 20px system-ui,-apple-system,"Microsoft YaHei",sans-serif';
    ctx.fillText('公开房间 · 打开链接即可加入', 142, boxY + 116);
  }
  // 链接
  ctx.textAlign = 'center'; ctx.fillStyle = 'rgba(255,255,255,.72)';
  ctx.font = '400 19px system-ui,-apple-system,"Microsoft YaHei",sans-serif';
  const link = inviteRoomLink(room);
  wrapCanvasText(ctx, link, W - 130, 2).forEach((line, i) => ctx.fillText(line, W / 2, H - 100 + i * 26));
  return { canvas: cv, dataUrl: cv.toDataURL('image/png') };
}
function showRoomInviteCard(room) {
  currentInviteRoom = room;
  const card = drawRoomInviteCard(room);
  const img = document.getElementById('roomInvitePreview');
  if (img) img.src = card.dataUrl;
  const n = document.getElementById('roomInviteName'); if (n) n.textContent = room.name || '';
  const i = document.getElementById('roomInviteId'); if (i) i.textContent = room.id || '';
  openModal('roomInviteModal');
}
function downloadRoomInvite() {
  if (!currentInviteRoom) return;
  const { dataUrl } = drawRoomInviteCard(currentInviteRoom);
  const a = document.createElement('a');
  a.href = dataUrl;
  a.download = 'ChatLite-邀请-' + (currentInviteRoom.name || '房间') + '.png';
  document.body.appendChild(a); a.click(); a.remove();
  toast('邀请图片已保存');
}
function shareRoomInvite() {
  if (!currentInviteRoom) return;
  const link = inviteRoomLink(currentInviteRoom);
  if (navigator.share) {
    navigator.share({ title: 'ChatLite 房间邀请', text: '来 ChatLite 加入「' + currentInviteRoom.name + '」', url: link }).catch(() => {});
  } else copyText(link);
}
function copyRoomInviteText() {
  if (!currentInviteRoom) return;
  const r = currentInviteRoom;
  const txt = '来 ChatLite 加入我的房间「' + r.name + '」\n房间 ID：' + r.id +
    (r.locked && r.password ? '\n访问密码：' + r.password : '') + '\n链接：' + inviteRoomLink(r);
  copyText(txt);
}
async function sendRoomInviteToFriends() {
  if (!currentInviteRoom) return;
  try {
    const res = await fetch('api/notices.php?action=send_room_invite', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ room: currentInviteRoom.id, to: 'all' })
    });
    const d = await res.json();
    if (d.error) { toast(d.error); return; }
    toast(d.message || '已通知好友');
  } catch (e) { toast('发送邀请失败'); }
}
function refreshRoomListAfterCreate(room) {
  // 群聊不再占左侧服务器栏：创建后刷新主页侧栏里的群聊列表
  if (typeof window.sidebarRefresh === 'function') { try { window.sidebarRefresh(true); } catch (e) {} }
  const list = document.getElementById('roomListMobile');
  if (list && !list.querySelector('[data-room="' + room.id + '"]')) {
    const div = document.createElement('div');
    div.className = 'room-item rich';
    div.dataset.room = room.id; div.dataset.locked = room.locked ? '1' : '0';
    div.dataset.name = room.name; div.dataset.desc = room.desc || '';
    div.dataset.ownerName = room.owner_name || USER.name || '';
    div.dataset.ownerId = room.owner || room.owner_id || USER.id || '';
    div.setAttribute('onclick', "switchRoom('" + room.id + "')");
    div.innerHTML = '<div class="room-body"><div class="room-name-row"><span class="room-hash">' + (room.locked ? '🔒' : '💬') + '</span><span class="room-name">' + (room.name || '').replace(/</g, '&lt;') + '</span></div><div class="room-preview">' + (room.desc || '群聊').replace(/</g, '&lt;') + '</div></div>';
    list.appendChild(div);
  }
}
function enterCreatedRoom() {
  const id = currentInviteRoom && currentInviteRoom.id;
  closeModal('roomInviteModal');
  if (id) {
    unlockedRooms.add(id); // 刚创建的房间直接进入，不再要求输一遍密码
    if (typeof closeAppView === 'function') { try { closeAppView(); } catch (e) {} }
    setTimeout(() => { try { switchRoom(id); } catch (e) {} }, 80);
  } else location.reload();
}

function openJoinRoomModal() {
  openModal('joinRoomModal');
  setTimeout(() => $('joinRoomId').focus(), 100);
}
async function submitJoinRoom() {
  const id = $('joinRoomId').value.trim();
  const pwd = $('joinRoomPwd').value;
  if (!id) { toast('请输入房间 ID'); return; }
  try {
    const res = await fetch(API + '?action=join', {
      method: 'POST', headers: {'Content-Type':'application/json'},
      body: JSON.stringify({ room: id, password: pwd })
    });
    const data = await res.json();
    if (data.error) { toast(data.error); return; }
    closeModal('joinRoomModal');
    toast('已加入房间');
    setTimeout(() => location.reload(), 400);
  } catch (e) { toast('加入失败'); }
}

// ====== 消息 ======
async function fetchMessages() {
  try {
    const wasInitialFetch = !lastFetch;
    const res = await fetch(API + '?action=fetch&since=' + lastFetch + '&room=' + encodeURIComponent(currentRoom));
    const data = await res.json();
    lastFetch = data.server_time || Math.floor(Date.now() / 1000);
    // 保存本房间已读状态（用于已读回执计算）
    window._roomReads = data.reads || {};
    if (data.messages && data.messages.length) {
      // 上报已读（取最新一条消息的时间戳）
      const maxTs = data.messages.reduce((a, m) => Math.max(a, m.timestamp || 0), 0);
      if (maxTs > 0) markRead(currentRoom, maxTs);
      appendMessages(data.messages);
      // 系统通知：非自己发的新消息 → 桌面弹窗（页面失焦/后台 时必弹；
      // 若正看着本房间则不弹桌面，避免打扰，仍写通知中心）
      try {
        const newOnes = data.messages.filter(m => m.user_id !== USER.id);
        if (newOnes.length) { try { checkKeywordAlert(newOnes); } catch (e) {} }
        if (newOnes.length && !isRoomMuted(currentRoom)) {
          const m = newOnes[newOnes.length - 1];
          const hidden = document.hidden || (typeof document.hasFocus === 'function' && !document.hasFocus());
          const roomLabel = (currentRoomData && currentRoomData.name) ? currentRoomData.name : ((document.getElementById('currentRoomName') || {}).textContent || currentRoom);
          if (window.notifyEnabled && hidden) {
            showSystemNotify((m.name || '新消息') + ' 在 ' + roomLabel, m.type === 'image' ? '🖼️ 发送了一张图片' : (m.content || '').slice(0, 80));
          }
          // 写一条系统通知到侧栏通知中心
          addNotice(
            (m.name || '新消息') + ' · ' + roomLabel,
            m.type === 'image' ? '[图片]' : (m.content || '').slice(0, 60),
            'message'
          );
          // 最左图标栏新消息头像由侧栏轮询统一处理（Discord 式插入 + 数字角标）
          // 若当前有焦点且就在本房间，用轻量 toast 提示
          if (!hidden && window.notifyEnabled) {
            toast('💬 ' + (m.name || '') + '：' + (m.type === 'image' ? '[图片]' : (m.content || '').slice(0, 30)));
          }
        }
      } catch (e) {}
    }
    // 旧消息变更（表情回应等）增量刷新
    if (Array.isArray(data.updated) && data.updated.length) {
      data.updated.forEach(um => {
        if (!um || !um.id) return;
        if (um.recalled) return;
        updateMessageReactions(um.id, um.reactions || {});
        updateMessageDynamic(um);
      });
    }
    // 空频道/新服务器频道：去掉「加载中...」占位，给出空状态
    if (messagesEl.querySelector('.empty-state') && messagesEl.textContent.indexOf('加载中') >= 0) {
      messagesEl.innerHTML = '<div class="empty-state"><div class="emoji">💬</div><div>还没有消息，来发第一句吧</div></div>';
    }
  } catch (e) { console.warn('fetch error', e); }
}

// ====== 系统桌面通知（Notification API）======
let notifyEnabled = false;
function requestNotificationPermission() {
  if (!('Notification' in window)) {
    toast('当前浏览器不支持桌面通知');
    return;
  }
  if (Notification.permission === 'granted') {
    notifyEnabled = true;
    toast('通知已开启');
    return;
  }
  Notification.requestPermission().then(p => {
    if (p === 'granted') {
      notifyEnabled = true;
      toast('通知已开启，新消息会有桌面弹窗');
      // 测试一条
      try { new Notification('ChatLite 通知', { body: '新消息提醒已开启 🎉', icon: 'assets/icons/icon-192.png?v=20260822h' }); } catch (e) {}
    } else {
      toast('通知权限被拒绝');
    }
  });
}
// 启动后若之前已经授予过权限，直接启用（无需用户再点按钮）
function syncNotificationState() {
  if ('Notification' in window && Notification.permission === 'granted') {
    window.notifyEnabled = true;
  }
}
function showSystemNotify(title, body) {
  if (!('Notification' in window) || Notification.permission !== 'granted') return;
  try {
    const n = new Notification(title, { body: body || '', icon: 'assets/logo.jpg?v=20260822g', badge: 'assets/logo.jpg?v=20260822g', tag: 'chatlite-' + currentRoom });
    n.onclick = () => { try { window.focus(); } catch (e) {} n.close(); };
    setTimeout(() => n.close(), 5000);
  } catch (e) {}
}

// ====== 表情回应（Discord 风格） ======
const REACT_EMOJIS = ['👍', '❤️', '😂', '😮', '😢', '🔥'];
function reactionsHtml(m) {
  const rx = (m && m.reactions) || {};
  return Object.keys(rx).filter(k => Array.isArray(rx[k]) && rx[k].length).map(k => {
    const mine = rx[k].includes(USER.id);
    return `<button type="button" class="rx-chip${mine ? ' mine' : ''}" data-emoji="${escapeHtml(k)}" onclick="toggleReaction('${escapeHtml(m.id)}','${escapeHtml(k)}',event)" title="点击切换回应">${k}<span class="rx-count">${rx[k].length}</span></button>`;
  }).join('');
}
function closeReactionPicker() {
  const p = $('reactionPicker');
  if (p) p.style.display = 'none';
}
function openReactionPicker(id, btn, ev) {
  if (ev && ev.stopPropagation) ev.stopPropagation();
  let p = $('reactionPicker');
  if (!p) {
    p = document.createElement('div');
    p.id = 'reactionPicker';
    p.className = 'reaction-picker';
    p.innerHTML = REACT_EMOJIS.map(e => `<button type="button" data-emoji="${e}" title="回应">${e}</button>`).join('');
    document.body.appendChild(p);
    p.addEventListener('click', e => {
      const b = e.target.closest('button[data-emoji]');
      if (!b) return;
      const mid = p.dataset.msgId;
      const emoji = b.dataset.emoji;
      closeReactionPicker();
      if (mid) toggleReaction(mid, emoji, e);
    });
  }
  if (p.style.display === 'flex' && p.dataset.msgId === id) { closeReactionPicker(); return; }
  p.dataset.msgId = id;
  p.style.display = 'flex';
  const r = btn.getBoundingClientRect();
  const pw = 238;
  const left = Math.min(window.innerWidth - pw - 8, Math.max(8, r.left - 30));
  let top = r.bottom + 6;
  if (top + 48 > window.innerHeight) top = r.top - 54;
  p.style.left = left + 'px';
  p.style.top = Math.max(8, top) + 'px';
}
async function toggleReaction(id, emoji, ev) {
  if (ev && ev.stopPropagation) ev.stopPropagation();
  try {
    const res = await fetch(API + '?action=react', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ id, emoji })
    });
    const d = await res.json();
    if (d.error) { toast(d.error); return; }
    updateMessageReactions(id, d.reactions || {});
  } catch (e) { toast('回应失败'); }
}
function updateMessageReactions(id, reactions) {
  const row = $('m_' + id);
  if (!row) return;
  row.dataset.reactions = JSON.stringify(reactions || {});
  const body = row.querySelector('.msg-body');
  if (!body) return;
  let box = row.querySelector('.msg-reactions');
  if (!box) { box = document.createElement('div'); box.className = 'msg-reactions'; body.appendChild(box); }
  box.innerHTML = reactionsHtml({ id, reactions });
  try {
    const cached = loadCachedMsgs(currentRoom);
    let hit = false;
    cached.forEach(mm => { if (mm.id === id) { mm.reactions = reactions || {}; hit = true; } });
    if (hit) saveCachedMsgs(currentRoom, cached);
  } catch (e) {}
}
document.addEventListener('click', e => {
  const p = $('reactionPicker');
  if (p && p.style.display !== 'none' && !p.contains(e.target) && !(e.target.closest && e.target.closest('.msg-react-btn'))) closeReactionPicker();
});

// 日期分隔线
function formatDayLabel(day) {
  const today = new Date(); const pad = pad2;
  const tKey = today.getFullYear() + '-' + pad(today.getMonth() + 1) + '-' + pad(today.getDate());
  if (day === tKey) return '今天';
  const y = new Date(today.getTime() - 86400000);
  const yKey = y.getFullYear() + '-' + pad(y.getMonth() + 1) + '-' + pad(y.getDate());
  if (day === yKey) return '昨天';
  const parts = day.split('-');
  return parts.length === 3 ? (parts[0] + '年' + parseInt(parts[1], 10) + '月' + parseInt(parts[2], 10) + '日') : day;
}

function appendMessages(msgs, fromCache) {
  const empty = messagesEl.querySelector('.empty-state');
  if (empty) empty.remove();
  const atBottom = messagesEl.scrollTop + messagesEl.clientHeight >= messagesEl.scrollHeight - 80;

  msgs.forEach(m => {
    if ($('m_' + m.id)) return;
    if (m.type === 'system') {
      const row = document.createElement('div');
      row.className = 'system-msg';
      row.id = 'm_' + m.id;
      row.innerHTML = escapeHtml(m.content);
      messagesEl.appendChild(row);
      return;
    }
    // 拍一拍 / 戳一戳（微信 / QQ）
    if (m.type === 'poke') {
      const pk = document.createElement('div');
      pk.className = 'poke-msg';
      pk.id = 'm_' + m.id;
      pk.innerHTML = `<span class="poke-hand">👋</span> <b>${escapeHtml(m.name || '有人')}</b> 拍了拍 <b>${escapeHtml(m.target_name || m.content || '对方')}</b>`;
      messagesEl.appendChild(pk);
      return;
    }
    // 日期分隔线（Discord 风格）
    const day = String(m.time || '').slice(0, 10);
    if (day && messagesEl.dataset.lastDay !== day) {
      messagesEl.dataset.lastDay = day;
      const dv = document.createElement('div');
      dv.className = 'date-divider';
      dv.innerHTML = `<span>${escapeHtml(formatDayLabel(day))}</span>`;
      messagesEl.appendChild(dv);
    }
    const isSelf = m.user_id === USER.id;
    // Discord 式连续消息分组：同一发送者 7 分钟内连续发的消息自动续在下面
    let grouped = false;
    const prevEl = messagesEl.lastElementChild;
    const prevMsg = prevEl && prevEl._msg;
    if (prevMsg && prevEl.classList && prevEl.classList.contains('msg-row') && !prevEl.classList.contains('system-msg')) {
      const gapSec = (m.timestamp || 0) - (prevMsg.timestamp || 0);
      if (prevMsg.user_id === m.user_id && gapSec >= 0 && gapSec <= 420 && !m.reply_to && !prevMsg.recalled) grouped = true;
    }
    const row = document.createElement('div');
    row.className = 'msg-row' + (isSelf ? ' self' : '') + (grouped ? ' grouped' : '');
    row.id = 'm_' + m.id;
    row.dataset.reactions = JSON.stringify(m.reactions || {});
    row._msg = m;
    if (m.pinned) row.classList.add('pinned-msg');

    // 撤回显示
    if (m.recalled) {
      const sys = document.createElement('div');
      sys.className = 'system-msg recalled';
      sys.id = 'm_' + m.id;
      sys.textContent = (m.recalled_by ? escapeHtml(m.recalled_by) + ' ' : '') + '撤回了一条消息';
      const cached = window._reeditCache && window._reeditCache[m.id];
      if (m.user_id === USER.id && cached) {
        const rb = document.createElement('button');
        rb.type = 'button'; rb.className = 'sys-reedit-btn'; rb.textContent = '重新编辑';
        rb.onclick = (ev) => { ev.stopPropagation(); reeditToInput(cached); };
        sys.appendChild(document.createTextNode(' '));
        sys.appendChild(rb);
      }
      messagesEl.appendChild(sys);
      return;
    }

    const localSelf = (m.user_id === USER.id) ? getLocalAvatar() : '';
    const showAvatar = m.avatar || localSelf;
    const avatarHtml = showAvatar
      ? `<div class="msg-avatar" onclick="openProfileCard('${escapeHtml(m.user_id)}',event)" style="cursor:pointer"><img src="${effectiveAvatar(m.user_id, m.avatar)}" onerror="this.parentElement.textContent='${escapeHtml((m.name||'?').charAt(0))}'"></div>`
      : `<div class="msg-avatar" onclick="openProfileCard('${escapeHtml(m.user_id)}',event)" style="cursor:pointer">${escapeHtml((m.name||'?').charAt(0))}</div>`;

    let badge = '';
    if (m.role === 0) badge = '<span class="role-badge role-0">超管</span>';
    else if (m.role === 1) badge = '<span class="role-badge role-1">管理</span>';
    else if (m.role === 2) badge = '<span class="role-badge role-2">版主</span>';
    else if (m.role === 3) badge = '<span class="role-badge role-3">VIP</span>';

    // @提醒高亮 + 被@则标记
    const bubbleHtml = renderBubbleWithMention(m) + todoStripHtml(m);
    const mentionedMe = isMentionedMe(m);

    // 已读回执（仅自己的消息显示）
    let receipt = '';
    if (isSelf) {
      const st = readStateOf(m);
      receipt = `<div class="msg-receipt ${st === 'read' ? 'read' : 'sent'}">${st === 'read' ? '已读' : '送达'}</div>`;
    }

    // 撤回按钮（本人 2 分钟内）
    let recallBtn = '';
    const canRecall = isSelf && (Math.floor(Date.now() / 1000) - (m.timestamp || 0)) < 120;
    if (canRecall) {
      recallBtn = `<span class="msg-recall" data-id="${m.id}" onclick="recallMessage('${m.id}')">撤回</span>`;
    }

    // Discord 风格：引用回复的原文预览
    let replyRef = '';
    if (m.reply_to && m.reply_to.id) {
      const rt = m.reply_to;
      const shortTxt = rt.content || (rt.type === 'image' ? '[图片]' : rt.type === 'voice' ? '[语音]' : rt.type === 'location' ? '[位置]' : '[消息]');
      replyRef = `<div class="msg-reply-ref" onclick="jumpToMessage('${escapeHtml(rt.id)}')"><span class="mrr-line"></span><span class="mrr-arrow">↩</span><span class="mrr-text"><b>${escapeHtml(rt.name || '匿名')}</b>：${escapeHtml(shortTxt)}</span></div>`;
    }
    // Discord 风格：悬停快捷操作条
    const hoverActions = `<div class="msg-hover-actions" onclick="event.stopPropagation()">
      <button type="button" title="引用回复" onclick="replyToMessage('${escapeHtml(m.id)}')">↩</button>
      <button type="button" title="添加表情回应" onclick="openReactionPicker('${escapeHtml(m.id)}', this, event)">😀</button>
      <button type="button" title="更多操作" onclick="openMsgMore(event,'${escapeHtml(m.id)}')">⋯</button>
    </div>`;

    row.innerHTML = hoverActions + avatarHtml +
      `<div class="msg-body">
        ${replyRef}
        <div class="msg-meta">
          <span class="msg-name">${escapeHtml(m.name||'匿名')}</span>
          ${badge}
          <span class="msg-time">${formatTime(m.time)}</span>
          ${m.edited_at ? '<span class="msg-edited">已编辑</span>' : ''}
          ${recallBtn}
          <button type="button" class="msg-react-btn" title="添加表情回应" onclick="openReactionPicker('${escapeHtml(m.id)}', this, event)">😀+</button>
        </div>
        <div class="msg-bubble ${m.type === 'image' ? 'bubble-image' : ''} ${mentionedMe ? 'mentioned' : ''}">${bubbleHtml}</div>
        <div class="msg-reactions" id="rx_${escapeHtml(m.id)}">${reactionsHtml(m)}</div>
        ${receipt}
      </div>`;
    // 挂载长按 / 右击 菜单
    bindMessageContextMenu(row, m);
    messagesEl.appendChild(row);
  });

  // 服务器数据时：合并到本地缓存（即使服务器清空，本设备仍能看）
  if (!fromCache && msgs.length) {
    try {
      const existing = loadCachedMsgs(currentRoom);
      const map = new Map();
      [...existing, ...msgs].forEach(m => { if (m && m.id) map.set(m.id, m); });
      const merged = [...map.values()].sort((a, b) => (a.timestamp || 0) - (b.timestamp || 0));
      saveCachedMsgs(currentRoom, merged);
    } catch (e) {}
  }

  if (atBottom) messagesEl.scrollTop = messagesEl.scrollHeight;
}

// ====== 已读回执 ======
function markRead(room, ts) {
  // 异步上报，不阻塞
  try {
    fetch(API + '?action=read', {
      method: 'POST', headers: {'Content-Type':'application/json'},
      body: JSON.stringify({ room, ts })
    }).catch(() => {});
  } catch (e) {}
}
// 判断某条"我的"消息是否已被对方读：存在其它用户已读时间 >= 该消息时间戳
function readStateOf(m) {
  const reads = window._roomReads || {};
  const ts = m.timestamp || 0;
  for (const uid in reads) {
    if (uid === USER.id) continue;
    if ((reads[uid] || 0) >= ts) return 'read';
  }
  return 'sent';
}
// 拉取最新已读状态后，刷新当前可见消息的回执
async function refreshReadReceipts() {
  const me = USER.id;
  const rows = messagesEl.querySelectorAll('.msg-row.self');
  let needFetch = false;
  rows.forEach(r => { if (r.querySelector('.msg-receipt')) needFetch = true; });
  if (!needFetch) return;
  try {
    const res = await fetch(API + '?action=fetch&since=' + (lastFetch - 1) + '&room=' + encodeURIComponent(currentRoom));
    const data = await res.json();
    window._roomReads = data.reads || window._roomReads;
    rows.forEach(r => {
      const id = r.id.replace('m_', '');
      const tsEl = r.querySelector('.msg-receipt');
      if (!tsEl) return;
      // 用消息自身时间戳判断（从 data 里找）
      const mm = (data.messages || []).find(x => x.id === id);
      if (!mm) return;
      const st = readStateOf(mm);
      tsEl.textContent = st === 'read' ? '已读' : '送达';
      tsEl.className = 'msg-receipt ' + (st === 'read' ? 'read' : 'sent');
    });
  } catch (e) {}
}

// 根据消息类型渲染气泡内容
function renderBubble(m) {
  if (m.type === 'image') {
    const url = m.content || '';
    return `<a href="${escapeHtml(url)}" target="_blank"><img src="${escapeHtml(url)}" alt="图片" loading="lazy" onerror="this.outerHTML='[图片加载失败]'"></a>`;
  }
  if (m.type === 'voice') {
    return renderVoiceBubble(m.content || '', m.duration || 0);
  }
  if (m.type === 'file') return fileHtml(m);
  if (m.type === 'location') {
    const parts = String(m.content || '').split(',');
    const lat = (parts[0] || '').trim();
    const lng = (parts[1] || '').trim();
    const coord = lat + ', ' + lng;
    const amap = `https://uri.amap.com/marker?position=${encodeURIComponent(lng)},${encodeURIComponent(lat)}&name=${encodeURIComponent('ChatLite 位置')}&src=chatlite&coordinate=gaode&callnative=0`;
    const gmap = `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(lat + ',' + lng)}`;
    const bmap = `https://www.bing.com/maps?cp=${encodeURIComponent(lat)}~${encodeURIComponent(lng)}&lvl=16&style=r`;
    return `<div class="loc-card" onclick="event.stopPropagation()">
      <div class="loc-head"><span class="loc-pin">📍</span><div class="loc-info"><div class="loc-title">共享位置</div><div class="loc-coord">${escapeHtml(coord)}</div></div></div>
      <div class="loc-actions">
        <a href="${amap}" target="_blank" rel="noopener">高德地图</a>
        <a href="${gmap}" target="_blank" rel="noopener">Google 地图</a>
        <a href="${bmap}" target="_blank" rel="noopener">必应地图</a>
        <button type="button" onclick="copyText('${escapeHtml(coord)}')">复制坐标</button>
      </div>
    </div>`;
  }
  // 默认文本（也兼容历史无 type 的消息）
  return escapeHtml(m.content || '');
}

function renderVoiceBubble(url, duration) {
  const dur = parseInt(duration, 10);
  const label = !isNaN(dur) && dur > 0 ? '<span class="voice-dur">' + dur + '″</span>' : '';
  return `<span class="voice-wrap">${label}<audio controls preload="metadata" src="${escapeHtml(url)}"></audio></span>`;
}

// ====== @提醒 ======
// 解析消息文本中的 @昵称 并高亮；同时支持 @all / @所有人
function renderBubbleWithMention(m) {
  let html;
  if (m.type === 'redpacket') return redpacketHtml(m);
  if (m.type === 'poll') return pollHtml(m);
  if (m.type === 'solitaire') return solitaireHtml(m);
  if (m.type === 'file') return renderBubble(m);
  if (m.type === 'image') return renderBubble(m);
  if (m.type === 'voice') return renderBubble(m);
  if (m.type === 'location') return renderBubble(m);
  const text = m.content || '';
  // 先把 @名称 转成占位高亮（正则匹配 @ 后非空白非@字符，最长 20 字）
  html = escapeHtml(text).replace(/@([^\s@]{1,20})/g, (full, name) => {
    return `<span class="mention">@${escapeHtml(name)}</span>`;
  });
  return html;
}
function isMentionedMe(m) {
  if (!m.content) return false;
  const me = (USER.name || '');
  if (!me) return false;
  // @all / @所有人
  if (/@(all|所有人|大家)/i.test(m.content)) return true;
  // @我的昵称
  if (m.content.indexOf('@' + me) !== -1) return true;
  return false;
}

// ====== 撤回 ======
function recallMessage(id) {
  const row = document.getElementById('m_' + id);
  const oldMsg = row && row._msg;
  if (oldMsg && oldMsg.user_id === USER.id && oldMsg.type === 'text' && oldMsg.content) {
    window._reeditCache = window._reeditCache || {};
    window._reeditCache[id] = oldMsg.content;
  }
  fetch(API + '?action=recall', {
    method: 'POST', headers: {'Content-Type':'application/json'},
    body: JSON.stringify({ id })
  }).then(r => r.json()).then(d => {
    if (d.error) { toast(d.error); return; }
    toast('已撤回');
    fetchMessages();
  }).catch(() => toast('撤回失败'));
}

// ====== 消息长按 / 右击 菜单（复制 / 收藏 / 转发 / 删除 / 撤回） ======
function bindMessageContextMenu(row, m) {
  if (!row || !m) return;
  let pressTimer = null, touchStartX = 0, touchStartY = 0, triggered = false;
  const bubble = row.querySelector('.msg-bubble');
  if (!bubble) return;

  // PC：右击直接弹
  bubble.addEventListener('contextmenu', (ev) => {
    ev.preventDefault();
    showMessageMenu(ev, m);
  });
  // 移动：长按 500ms
  bubble.addEventListener('touchstart', (ev) => {
    if (ev.touches.length !== 1) return;
    const t = ev.touches[0];
    touchStartX = t.clientX; touchStartY = t.clientY;
    triggered = false;
    pressTimer = setTimeout(() => {
      triggered = true;
      if (navigator.vibrate) navigator.vibrate(15);
      showMessageMenu({ clientX: touchStartX, clientY: touchStartY, pageY: touchStartY }, m);
    }, 500);
  }, { passive: true });
  const cancel = () => { if (pressTimer) { clearTimeout(pressTimer); pressTimer = null; } };
  bubble.addEventListener('touchmove', (ev) => {
    if (!pressTimer) return;
    const t = ev.touches[0];
    if (Math.abs(t.clientX - touchStartX) > 8 || Math.abs(t.clientY - touchStartY) > 8) cancel();
  }, { passive: true });
  bubble.addEventListener('touchend', () => { if (triggered) ev && ev.preventDefault && ev.preventDefault(); cancel(); });
  bubble.addEventListener('touchcancel', cancel);
}

function closeMessageMenu() {
  const old = document.getElementById('msgMenu');
  if (old) old.remove();
  document.removeEventListener('click', _msgMenuOutside, true);
}

// ====== Discord 风格：引用回复 / 快捷操作 ======
function replyToMessage(id) {
  const row = document.getElementById('m_' + id);
  if (!row || !row._msg) return;
  const m = row._msg;
  window._replyTarget = m;
  const bar = document.getElementById('replyBar');
  if (!bar) return;
  $('replyBarName').textContent = m.name || '匿名';
  const preview = m.content || (m.type === 'image' ? '[图片]' : m.type === 'voice' ? '[语音]' : m.type === 'location' ? '[位置]' : '[消息]');
  $('replyBarText').textContent = String(preview).replace(/\s+/g, ' ').slice(0, 100);
  bar.hidden = false;
  closeMessageMenu();
  msgInput.focus();
}
function cancelReply() {
  window._replyTarget = null;
  const bar = document.getElementById('replyBar');
  if (bar) bar.hidden = true;
}
function openMsgMore(ev, id) {
  const row = document.getElementById('m_' + id);
  if (!row || !row._msg) return;
  ev && ev.stopPropagation && ev.stopPropagation();
  const r = ev && ev.currentTarget ? ev.currentTarget.getBoundingClientRect() : { left: (ev && ev.clientX) || 100, bottom: (ev && ev.clientY) || 100 };
  showMessageMenu({ clientX: r.left, clientY: r.bottom + 4 }, row._msg);
}
function jumpToMessage(id) {
  const el = document.getElementById('m_' + id);
  if (!el) { toast('原消息不在当前聊天记录中'); return; }
  el.scrollIntoView({ behavior: 'smooth', block: 'center' });
  el.classList.remove('flash');
  void el.offsetWidth;
  el.classList.add('flash');
  setTimeout(() => el.classList.remove('flash'), 1400);
}

// ====== 红包（QQ / 微信） ======
let rpWalletCoins = null;
function rpYuan(cents) { return '¥' + (Number(cents || 0) / 100).toFixed(2); }
function rpIsCoins(rp) { return !!(rp && Object.prototype.hasOwnProperty.call(rp, 'total_coins')); }
function rpClaimText(rp, c) {
  return rpIsCoins(rp)
    ? '🪙 ' + (Number(c && c.amount_coins || 0)) + ' 金币'
    : rpYuan(c && c.amount_cents);
}
function rpTotalText(rp) {
  return rpIsCoins(rp)
    ? '🪙 ' + (Number(rp && rp.total_coins || 0)) + ' 金币'
    : rpYuan(rp && rp.total_cents);
}
function rpPreviewText(t) {
  return ({ image: '[图片]', voice: '[语音]', location: '[位置]', redpacket: '[红包]', poke: '[拍一拍]' }[t]) || '';
}
function redpacketHtml(m) {
  const rp = m.redpacket || {};
  const claims = rp.claims || [];
  const count = rp.count || 0;
  const done = count > 0 && claims.length >= count;
  const mine = claims.find(c => c.user_id === USER.id);
  const status = done ? '已领完' : (mine ? '已领取 ' + rpClaimText(rp, mine) : '点击领取');
  return `<div class="rp-card${done ? ' done' : ''}${mine ? ' mine' : ''}" onclick="event.stopPropagation();openRedPacket('${escapeHtml(m.id)}')">
    <div class="rp-card-left"><span class="rp-ico">🧧</span></div>
    <div class="rp-card-body">
      <div class="rp-card-bless">${escapeHtml(rp.bless || m.content || '恭喜发财，大吉大利')}</div>
      <div class="rp-card-sub">ChatLite 拼手气红包 · ${escapeHtml(rpTotalText(rp))}</div>
    </div>
    <div class="rp-card-status">${escapeHtml(status)}</div>
  </div>`;
}
async function openRedPacketModal() {
  rpWalletCoins = null;
  openModal('redPacketModal');
  const balEl = $('rpBalance');
  if (balEl) balEl.textContent = '当前余额：🪙 加载中…';
  try {
    const res = await fetch('api/economy.php?action=wallet', { cache: 'no-store' });
    const d = await res.json();
    rpWalletCoins = (typeof d.coins === 'number') ? d.coins : 0;
    if (balEl) balEl.textContent = '当前余额：🪙 ' + rpWalletCoins + ' 金币';
  } catch (e) {
    if (balEl) balEl.textContent = '当前余额：🪙 —';
  }
  setTimeout(() => { try { $('rpTotal').focus(); $('rpTotal').select(); } catch (e) {} }, 80);
}
function sendRedPacket() {
  const total = parseInt($('rpTotal').value, 10);
  const count = parseInt($('rpCount').value, 10);
  const bless = ($('rpBless').value || '').trim() || '恭喜发财，大吉大利';
  if (!(total >= 1 && total <= 100000)) { toast('红包总金币需在 1 ~ 100000 之间'); return; }
  if (!(count >= 1 && count <= 50)) { toast('红包个数需在 1 ~ 50 个之间'); return; }
  if (total < count) { toast('红包金币不能少于红包个数（每个至少 1 金币）'); return; }
  if (rpWalletCoins !== null && total > rpWalletCoins) { toast('金币不足：当前余额 ' + rpWalletCoins + ' 金币'); return; }
  const body = $('rpConfirmBody');
  if (body) {
    const after = rpWalletCoins !== null ? Math.max(0, rpWalletCoins - total) : null;
    body.innerHTML = '<div>红包总金币：<b>🪙 ' + total + ' 金币</b></div>'
      + '<div>红包个数：<b>' + count + ' 个</b>（拼手气，先到先得）</div>'
      + '<div>祝福语：<b>' + escapeHtml(bless) + '</b></div>'
      + (rpWalletCoins !== null ? '<div>当前余额：🪙 ' + rpWalletCoins + ' 金币 → 发送后：🪙 ' + after + ' 金币</div>' : '');
  }
  openModal('redPacketConfirmModal');
}
async function confirmSendRedPacket() {
  const total = parseInt($('rpTotal').value, 10);
  const count = parseInt($('rpCount').value, 10);
  const bless = ($('rpBless').value || '').trim();
  try {
    const res = await fetch(API + '?action=send', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ type: 'redpacket', room: currentRoom, rp_total: total, rp_count: count, rp_bless: bless })
    });
    const d = await res.json();
    if (d.error) { toast(d.error); return; }
    closeModal('redPacketConfirmModal');
    closeModal('redPacketModal');
    $('rpBless').value = '';
    rpWalletCoins = typeof d.coins === 'number' ? d.coins : rpWalletCoins;
    toast('🧧 红包已发出，已扣除 ' + total + ' 金币');
    fetchMessages();
  } catch (e) { toast('发红包失败'); }
}
function showRedPacketDetails(rp, myAmount, isBest) {
  rp = rp || {}; const claims = rp.claims || []; const count = rp.count || 0;
  const coins = rpIsCoins(rp);
  let html = '';
  if (myAmount !== null && myAmount !== undefined) {
    html += `<div class="rp-result-amount">${coins ? '🪙 ' + Number(myAmount) + ' 金币' : rpYuan(Math.round(myAmount * 100))}</div>
      <div class="rp-result-tip">${isBest ? '🎉 手气最佳！' : (coins ? '已存入你的金币余额' : '已存入零钱（虚拟）')}</div>`;
  }
  html += `<div class="rp-result-bless">🧧 ${escapeHtml(rp.bless || '恭喜发财，大吉大利')}</div>
    <div class="rp-result-meta">共 ${count} 个 · 总额 ${rpTotalText(rp)} · 已领 ${claims.length}/${count}</div>`;
  if (claims.length) {
    html += '<div class="rp-claim-list">' + claims.map(c =>
      `<div class="rp-claim-row"><span>${escapeHtml(c.name || '用户')}</span><span>${rpClaimText(rp, c)}</span></div>`
    ).join('') + '</div>';
  } else {
    html += '<div class="rp-claim-empty">还没有人领取</div>';
  }
  $('rpResultTitle').textContent = myAmount !== null && myAmount !== undefined ? '🧧 领取成功' : '🧧 红包详情';
  $('rpResultBody').innerHTML = html;
  openModal('redPacketOpenModal');
}
async function openRedPacket(id) {
  const row = document.getElementById('m_' + id);
  const m = row && row._msg;
  const rp0 = m && m.redpacket;
  if (rp0) {
    const claims = rp0.claims || [];
    const mine = claims.find(c => c.user_id === USER.id);
    if (m.user_id === USER.id || mine || claims.length >= (rp0.count || 0)) {
      const mineAmt = mine ? (rpIsCoins(rp0) ? Number(mine.amount_coins || 0) : Number(mine.amount_cents || 0) / 100) : null;
      showRedPacketDetails(rp0, mineAmt, false);
      return;
    }
  }
  try {
    const res = await fetch(API + '?action=redpacket_open', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ id })
    });
    const d = await res.json();
    if (d.error) {
      if (d.already) { toast('你已经领过这个红包了'); fetchMessages(); return; }
      toast(d.error);
      fetchMessages();
      return;
    }
    if (row && row._msg) {
      row._msg.redpacket = d.redpacket;
      const b = row.querySelector('.msg-bubble');
      if (b) b.innerHTML = redpacketHtml(row._msg);
    }
    showRedPacketDetails(d.redpacket, d.amount, d.is_best);
  } catch (e) { toast('领取红包失败'); }
}

// ====== 拍一拍 / 戳一戳（微信 / QQ） ======
async function pokeFromMessage(m) {
  if (!m || !m.user_id || m.user_id === USER.id) { toast('不能拍自己'); return; }
  try {
    const res = await fetch(API + '?action=send', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ type: 'poke', room: currentRoom, target_id: m.user_id })
    });
    const d = await res.json();
    if (d.error) { toast(d.error); return; }
    toast('👋 你拍了拍 ' + (m.name || 'TA'));
    fetchMessages();
  } catch (e) { toast('拍一拍失败'); }
}

// ====== 置顶消息（WhatsApp / 微信 / QQ） ======
let pinnedMsgs = [];
async function loadPinnedMessages(room) {
  if (!room || room !== currentRoom) return;
  try {
    const res = await fetch(API + '?action=pinned&room=' + encodeURIComponent(room), { cache: 'no-store' });
    const d = await res.json();
    if (room !== currentRoom) return;
    pinnedMsgs = d.pinned || [];
    renderPinnedBar();
  } catch (e) {}
}
function renderPinnedBar() {
  const bar = $('pinnedBar');
  if (!bar) return;
  if (!pinnedMsgs.length) { bar.hidden = true; return; }
  const top = pinnedMsgs[0];
  const preview = top.content || rpPreviewText(top.type) || '[消息]';
  $('pinnedPreview').textContent = (top.name || '匿名') + '：' + String(preview).replace(/\s+/g, ' ').slice(0, 60);
  $('pinnedCount').textContent = pinnedMsgs.length + ' 条';
  bar.hidden = false;
}
function renderPinnedList() {
  const wrap = $('pinnedList');
  if (!wrap) return;
  if (!pinnedMsgs.length) {
    wrap.innerHTML = '<div class="pinned-empty">当前频道还没有置顶消息<br><span>右键或长按消息 → 置顶消息</span></div>';
    return;
  }
  wrap.innerHTML = pinnedMsgs.map(p => {
    const txt = p.content || rpPreviewText(p.type) || '[消息]';
    return `<div class="pinned-item" onclick="jumpToMessageFromPinned('${escapeHtml(p.id)}')">
      <div class="pinned-item-head"><b>${escapeHtml(p.name || '匿名')}</b><span>${escapeHtml(formatTime(p.time))}</span></div>
      <div class="pinned-item-body">${escapeHtml(String(txt).slice(0, 140))}</div>
      <div class="pinned-item-go">点击跳转到原消息 ›</div>
    </div>`;
  }).join('');
}
async function openPinnedModal() {
  await loadPinnedMessages(currentRoom);
  renderPinnedList();
  openModal('pinnedModal');
}
function jumpToMessageFromPinned(id) {
  closeModal('pinnedModal');
  jumpToMessage(id);
}
async function toggleMessagePin(m) {
  if (!m || !m.id) return;
  try {
    const res = await fetch(API + '?action=pin', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ id: m.id, room: currentRoom })
    });
    const d = await res.json();
    if (d.error) { toast(d.error); return; }
    m.pinned = !!d.pinned;
    const row = document.getElementById('m_' + m.id);
    if (row) {
      if (row._msg) row._msg.pinned = m.pinned;
      row.classList.toggle('pinned-msg', m.pinned);
    }
    toast(m.pinned ? '📌 已置顶' : '已取消置顶');
    loadPinnedMessages(currentRoom);
  } catch (e) { toast('置顶操作失败'); }
}
function updateMessageDynamic(um) {
  if (!um || !um.id) return;
  const row = document.getElementById('m_' + um.id);
  if (!row) return;
  const oldPinned = !!(row._msg && row._msg.pinned);
  row._msg = um;
  if (um.type === 'redpacket' || um.type === 'poll' || um.type === 'solitaire' || um.type === 'file' || um.type === 'text') {
    const b = row.querySelector('.msg-bubble');
    if (b) b.innerHTML = renderBubbleWithMention(um) + todoStripHtml(um);
    const meta = row.querySelector('.msg-meta');
    if (meta && um.edited_at && !meta.querySelector('.msg-edited')) {
      const s = document.createElement('span'); s.className = 'msg-edited'; s.textContent = '已编辑';
      const t = meta.querySelector('.msg-time');
      if (t) t.insertAdjacentElement('afterend', s); else meta.appendChild(s);
    }
  }
  row.classList.toggle('pinned-msg', !!um.pinned);
  if (!!um.pinned !== oldPinned) loadPinnedMessages(currentRoom);
}

let _msgMenuOutside = (e) => {
  const old = document.getElementById('msgMenu');
  if (!old) return;
  if (old.contains(e.target)) return;
  closeMessageMenu();
};

function showMessageMenu(ev, m) {
  if (!m) return;
  closeMessageMenu();
  const isSelf = m.user_id === USER.id;
  const canRecall = isSelf && (Math.floor(Date.now() / 1000) - (m.timestamp || 0)) < 120;
  const isFavType = ['text','image','voice','file','emoji'].includes(m.type);

  const x = (ev && ev.clientX) || 100;
  const y = (ev && ev.clientY) || 200;
  const items = [];
  if (m.type !== 'system')               items.push({ key: 'reply',    icon: '↩',  label: '引用回复' });
  if (m.type !== 'system' && m.type !== 'poke') items.push({ key: 'pin', icon: '📌', label: m.pinned ? '取消置顶' : '置顶消息' });
  if (m.type !== 'system' && m.type !== 'poke' && m.user_id !== USER.id) items.push({ key: 'poke', icon: '👋', label: '拍一拍 TA' });
  if (isSelf && m.type === 'text' && !(Math.floor(Date.now() / 1000) - (m.timestamp || 0) > 86400)) items.push({ key: 'edit', icon: '✏️', label: '编辑消息' });
  if (isSelf && m.type === 'text') items.push({ key: 'reedit', icon: '📝', label: '重新编辑' });
  if (m.type !== 'system' && m.type !== 'poke') items.push({ key: 'todo', icon: '✅', label: m.todo ? '取消群待办' : '设为群待办' });
  if (m.type === 'text' && m.content) items.push({ key: 'copy',     icon: '📋', label: '复制' });
  if (isFavType)                         items.push({ key: 'fav',      icon: '⭐', label: '收藏' });
  items.push({ key: 'forward',  icon: '↗',  label: '转发到…' });
  if (m.type === 'file' && m.content)    items.push({ key: 'download', icon: '⬇️', label: '下载文件' });
  if (m.type === 'image' && m.content)   items.push({ key: 'open',     icon: '🔍', label: '查看大图' });
  if (isSelf)                            items.push({ key: 'delete',   icon: '🗑', label: '删除', danger: true });
  if (canRecall)                         items.push({ key: 'recall',   icon: '↶',  label: '撤回', danger: true });

  const menu = document.createElement('div');
  menu.id = 'msgMenu';
  menu.style.cssText = 'position:fixed;z-index:9999;background:#111214;border:1px solid rgba(255,255,255,.08);' +
    'border-radius:10px;box-shadow:0 12px 32px rgba(0,0,0,.55);padding:6px;min-width:168px;max-width:240px;font-size:13.5px;' +
    'color:#dbdee1;animation:popIn .15s ease;';
  menu.innerHTML = items.map(it =>
    `<div data-key="${it.key}" style="padding:9px 14px;border-radius:9px;cursor:pointer;display:flex;align-items:center;gap:8px;${it.danger?'color:var(--danger);':''}">${it.icon} <span>${it.label}</span></div>`
  ).join('') || '<div style="padding:14px;color:var(--text-secondary);text-align:center">无可用操作</div>';
  document.body.appendChild(menu);
  // 定位 + 边缘避让
  const rect = menu.getBoundingClientRect();
  const w = rect.width || 180, h = rect.height || 200;
  let posX = x, posY = y;
  if (posX + w > window.innerWidth - 8) posX = window.innerWidth - w - 8;
  if (posY + h > window.innerHeight - 8) posY = window.innerHeight - h - 8;
  if (posX < 8) posX = 8;
  if (posY < 8) posY = 8;
  menu.style.left = posX + 'px';
  menu.style.top  = posY + 'px';

  // 事件：菜单项
  menu.addEventListener('click', (e) => {
    const item = e.target.closest('[data-key]');
    if (!item) return;
    const k = item.getAttribute('data-key');
    closeMessageMenu();
    if (k === 'reply')    replyToMessage(m.id);
    else if (k === 'pin') toggleMessagePin(m);
    else if (k === 'poke') pokeFromMessage(m);
    else if (k === 'edit') openEditMessage(m);
    else if (k === 'reedit') { closeMessageMenu(); reeditToInput(m.content || ''); }
    else if (k === 'todo') toggleTodo(m);
    else if (k === 'copy')     copyMessage(m);
    else if (k === 'fav') favoriteMessage(m);
    else if (k === 'forward') forwardMessage(m);
    else if (k === 'download') downloadAttachment(m);
    else if (k === 'open') openImageLightbox(m);
    else if (k === 'delete') deleteMessage(m);
    else if (k === 'recall') recallMessage(m.id);
  });
  setTimeout(() => document.addEventListener('click', _msgMenuOutside, true), 0);
}

function copyMessage(m) {
  if (!m || m.type !== 'text') { toast('仅文本可复制'); return; }
  const txt = m.content || '';
  const finish = () => toast('已复制');
  if (navigator.clipboard && navigator.clipboard.writeText) {
    navigator.clipboard.writeText(txt).then(finish).catch(() => fallbackCopy(txt, finish));
  } else {
    fallbackCopy(txt, finish);
  }
}
function fallbackCopy(text, cb) {
  try {
    const ta = document.createElement('textarea');
    ta.value = text;
    ta.style.cssText = 'position:fixed;left:-9999px;top:-9999px;';
    document.body.appendChild(ta);
    ta.select();
    document.execCommand('copy');
    ta.remove();
    cb && cb();
  } catch (e) { toast('复制失败'); }
}

function favoriteMessage(m) {
  if (!m || !m.id) return;
  // 收集资源 meta
  const meta = collectMessageMeta(m);
  fetch('api/favorites.php?action=add', {
    method: 'POST', credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({
      msg_id: m.id,
      room: m.room || currentRoom,
      type: m.type,
      content: m.content || '',
      meta,
      sender_id: m.user_id || '',
      sender_name: m.name || '',
    })
  }).then(r => r.json()).then(d => {
    if (d.error) { toast(d.error); return; }
    toast(d.duplicate ? '已在收藏中' : '已收藏 ⭐');
  }).catch(() => toast('收藏失败'));
}

function collectMessageMeta(m) {
  if (!m) return {};
  if (m.type === 'image' && m.content) return { url: 'uploads/images/' + m.content };
  if (m.type === 'voice' && m.content) return { url: 'uploads/voice/' + m.content, duration: m.duration || '' };
  if (m.type === 'file'  && m.content) return { url: 'uploads/files/' + m.content, name: m.content, size: m.size || '' };
  if (m.type === 'emoji' && m.content) return { url: 'assets/emoji/' + m.content, name: m.content };
  return {};
}

function forwardMessage(m) {
  if (!m) return;
  // 复用现有房间切换：跳到目标房间 + 在输入框预填"转发自XXX: <text>"
  // 简化：弹一个 prompt 让用户输入目标房间（lobby 或自建房间 ID），然后切过去 + 在输入框提示
  const target = (prompt('转发到哪个房间？\n（输入 lobby 或自建房间 ID）', m.room || 'lobby') || '').trim();
  if (!target) return;
  // 先保存 m 用于 sendMessage 发送
  window._pendingForward = m;
  // 切房间
  if (typeof switchRoom === 'function') {
    switchRoom(target);
  } else {
    location.href = 'index.php?room=' + encodeURIComponent(target);
  }
  toast('已切到「' + target + '」，点发送完成转发');
  // sendMessage 内部会优先消费 _pendingForward
}

function downloadAttachment(m) {
  if (!m || !m.content) return;
  const meta = collectMessageMeta(m);
  if (meta.url) window.open(meta.url, '_blank');
  else toast('文件链接缺失');
}

function openImageLightbox(m) {
  if (!m || m.type !== 'image' || !m.content) return;
  const url = 'uploads/images/' + m.content;
  // 复用全屏图片查看（如有 lightbox 调用）
  const lb = document.getElementById('lightbox');
  if (lb && document.getElementById('lightboxImg')) {
    document.getElementById('lightboxImg').src = url;
    lb.classList.add('show');
  } else {
    window.open(url, '_blank');
  }
}

function deleteMessage(m) {
  if (!confirm('确定删除这条消息？（仅你自己看不到）')) return;
  // 本地删除缓存这一条
  try {
    const arr = loadCachedMsgs(currentRoom) || [];
    const next = arr.filter(x => x.id !== m.id);
    saveCachedMsgs(currentRoom, next);
  } catch (e) {}
  const row = document.getElementById('m_' + m.id);
  if (row) row.remove();
  toast('已删除（仅本地）');
}

// ====== 头像小型弹窗(QQ风格) + 完整资料卡 ======
let _popoverUid = null;
let _popoverOutsideHandler = null;
async function openProfileCard(uid, ev) {
  if (!uid || uid === 'system') return;
  // 无事件对象时(如程序调用)走完整资料卡
  if (!ev) return openFullProfileCard(uid);
  _popoverUid = uid;
  const pop = $('avatarPopover');
  if (!pop) return openFullProfileCard(uid);

  let info = null;
  const all = [...(window._friendsCache || []), ...(window._membersCache || [])];
  for (const u of all) { if (u.id === uid) { info = u; break; } }
  if (!info) {
    try {
      const res = await fetch(API.replace('chat.php','friends.php') + '?action=list');
      const d = await res.json();
      const f = (d.friends || []).find(x => x.id === uid);
      if (f) info = f;
    } catch (e) {}
  }
  let isOnline = false;
  try {
    const res = await fetch(API + '?action=online_list');
    const d = await res.json();
    isOnline = (d.online || []).includes(uid);
  } catch (e) {}

  const avatar = effectiveAvatar(uid, info && info.avatar || '');
  const initial = (info && info.name ? info.name : '?').charAt(0);
  $('popoverAvatar').innerHTML = avatar
    ? `<img src="${avatar}" onerror="this.parentElement.textContent='${escapeHtml(initial)}'">`
    : escapeHtml(initial);
  $('popoverName').textContent = (info && info.name) ? info.name : '用户';
  $('popoverCode').textContent = (info && info.code) ? ('ID: ' + info.code) : '';
  $('popoverBio').textContent = (info && info.bio) ? info.bio : '这个人很懒，什么都没写~';
  $('popoverStatus').textContent = isOnline ? '🟢 在线' : '⚪ 离线';
  $('popoverStatus').className = 'popover-status ' + (isOnline ? 'online' : 'offline');

  const isSelf = (uid === USER.id);
  const isFriend = (window._friendsCache || []).some(f => f.id === uid);
  let actions = '';
  if (!isSelf) {
    actions += `<button class="primary" onclick="closeAvatarPopover();${isFriend ? `openDM('${escapeHtml(uid)}')` : `applyFriend('${escapeHtml(uid)}')`}">${isFriend ? '发消息' : '加好友'}</button>`;
  }
  actions += `<button onclick="closeAvatarPopover();openFullProfileCard('${escapeHtml(uid)}')">详细资料</button>`;
  $('popoverActions').innerHTML = actions;

  pop.style.display = 'block';
  pop.style.visibility = 'hidden';
  requestAnimationFrame(() => {
    const tgt = ev.currentTarget || ev.target;
    const r = tgt.getBoundingClientRect();
    const pr = pop.getBoundingClientRect();
    const vw = innerWidth, vh = innerHeight;
    let top = r.bottom + 8;
    let left = r.left + r.width / 2 - pr.width / 2;
    if (top + pr.height > vh - 8) top = r.top - pr.height - 8;
    if (top < 8) top = 8;
    if (left < 8) left = 8;
    if (left + pr.width > vw - 8) left = vw - pr.width - 8;
    pop.style.top = top + 'px';
    pop.style.left = left + 'px';
    pop.style.visibility = '';
  });
  setTimeout(() => {
    if (_popoverOutsideHandler) document.removeEventListener('click', _popoverOutsideHandler);
    _popoverOutsideHandler = (e) => { if (!pop.contains(e.target)) closeAvatarPopover(); };
    document.addEventListener('click', _popoverOutsideHandler);
  }, 0);
}
function closeAvatarPopover() {
  const pop = $('avatarPopover');
  if (pop) pop.style.display = 'none';
  if (_popoverOutsideHandler) { document.removeEventListener('click', _popoverOutsideHandler); _popoverOutsideHandler = null; }
  _popoverUid = null;
}

// 完整资料卡(沿用原 #profileCard 弹窗)
async function openFullProfileCard(uid) {
  if (!uid || uid === 'system') return;
  let info = null;
  const all = [...(window._friendsCache || []), ...(window._membersCache || [])];
  for (const u of all) { if (u.id === uid) { info = u; break; } }
  if (!info) {
    try {
      const res = await fetch(API.replace('chat.php','friends.php') + '?action=list');
      const d = await res.json();
      const f = (d.friends || []).find(x => x.id === uid);
      if (f) info = f;
    } catch (e) {}
  }
  let isOnline = false;
  try {
    const res = await fetch(API + '?action=online_list');
    const d = await res.json();
    isOnline = (d.online || []).includes(uid);
  } catch (e) {}
  const avatar = effectiveAvatar(uid, info && info.avatar || '');
  const initial = (info && info.name ? info.name : '?').charAt(0);
  $('profileCardAvatar').innerHTML = avatar
    ? `<img src="${avatar}" onerror="this.parentElement.textContent='${escapeHtml(initial)}'">`
    : escapeHtml(initial);
  $('profileCardName').textContent = (info && info.name) ? info.name : '用户';
  $('profileCardCode').textContent = (info && info.code) ? ('ID: ' + info.code) : '';
  $('profileCardBio').textContent = (info && info.bio) ? info.bio : '这个人很懒，什么都没写~';
  $('profileCardStatus').textContent = isOnline ? '🟢 在线' : '⚪ 离线';
  $('profileCardStatus').className = 'profile-status ' + (isOnline ? 'online' : 'offline');
  const isSelfCard = (uid === USER.id);
  const isFriend = (window._friendsCache || []).some(f => f.id === uid);
  const actionBtn = $('profileCardAction');
  if (isSelfCard) { actionBtn.style.display = 'none'; }
  else {
    actionBtn.style.display = '';
    if (isFriend) { actionBtn.textContent = '发送消息'; actionBtn.onclick = () => { closeProfileCard(); openDM(uid); }; }
    else { actionBtn.textContent = '加为好友'; actionBtn.onclick = () => { closeProfileCard(); applyFriend(uid); }; }
  }
  $('profileCard').style.display = 'flex';
}
function closeProfileCard() {
  const card = $('profileCard');
  if (card) card.style.display = 'none';
}

// ====== 在线心跳 + 在线列表轮询 ======
async function heartbeatLoop() {
  try { await fetch(API + '?action=heartbeat', { method: 'POST' }); } catch (e) {}
  // 周期性刷新在线状态到内存，供成员列表/好友列表展示
  try {
    const res = await fetch(API + '?action=online_list');
    const d = await res.json();
    window._onlineIds = new Set(d.online || []);
  } catch (e) {}
}

// ====== 搜索聊天记录 ======
let _searchTimer = null;
function openSearchModal() {
  openModal('searchModal');
  const inp = $('searchInput');
  if (inp) { inp.value = ''; inp.focus(); }
  $('searchResults').innerHTML = '<div class="search-empty">输入关键词开始搜索</div>';
}
function debouncedSearch() {
  clearTimeout(_searchTimer);
  _searchTimer = setTimeout(doSearch, 350);
}
async function doSearch() {
  const q = ($('searchInput').value || '').trim();
  const global = $('searchGlobal') && $('searchGlobal').checked;
  const box = $('searchResults');
  if (q.length < 1) { box.innerHTML = '<div class="search-empty">输入关键词开始搜索</div>'; return; }
  box.innerHTML = '<div class="search-empty">搜索中…</div>';
  try {
    const url = global
      ? (API + '?action=search_global&q=' + encodeURIComponent(q))
      : (API + '?action=search&room=' + encodeURIComponent(currentRoom) + '&q=' + encodeURIComponent(q));
    const res = await fetch(url);
    const d = await res.json();
    const list = d.messages || [];
    if (!list.length) { box.innerHTML = '<div class="search-empty">没有找到相关消息</div>'; return; }
    box.innerHTML = list.slice(-40).reverse().map(m => {
      const roomName = global ? ('<span class="sr-room">#' + escapeHtml(m.room_name || m.room || '') + '</span>') : '';
      const content = (m.type === 'image') ? '[图片]' : (m.type === 'voice' ? '[语音]' : escapeHtml(m.content || ''));
      return `<div class="search-item" onclick="jumpToSearch('${m.room||''}')">
        <div class="sr-meta">${escapeHtml(m.name || '匿名')} · ${formatTime(m.time)}${roomName}</div>
        <div class="sr-content">${content}</div>
      </div>`;
    }).join('');
  } catch (e) {
    box.innerHTML = '<div class="search-empty">搜索失败</div>';
  }
}
function jumpToSearch(room) {
  closeModal('searchModal');
  if (room && room !== currentRoom) {
    const el = document.querySelector('[data-room="' + room + '"]');
    if (el) doEnterRoom(room, el);
  }
  messagesEl.scrollTop = messagesEl.scrollHeight;
}

// ====== @ 提醒选人 ======
async function openMentionPicker() {
  openModal('mentionModal');
  renderMentionList();
}
async function renderMentionList() {
  const box = $('mentionList');
  const q = ($('mentionSearchInput').value || '').trim().toLowerCase();
  // 1. 优先用当前房间成员；2. 否则好友列表；3. 否则拉大厅全员（兜底）
  let users = window._membersCache || [];
  if (!users.length) users = window._friendsCache || [];
  if (!users.length) {
    try {
      const res = await fetch(API + '?action=members&room=lobby');
      const d = await res.json();
      users = d.members || [];
    } catch (e) { users = []; }
  }
  // 排除自己
  users = users.filter(u => u.id !== (USER && USER.id));
  const filtered = users.filter(u => !q || (u.name || '').toLowerCase().includes(q));
  // 顶部加「@所有人」
  let html = `<div class="mention-item" onclick="insertMention('all')"><div class="m-avatar">@</div><div><div class="friend-name">所有人</div><div class="friend-code">提醒本房间所有人</div></div></div>`;
  html += filtered.map(u => {
    const initial = (u.name || '?').charAt(0);
    const onlineDot = (window._onlineIds && window._onlineIds.has(u.id)) ? '🟢' : '⚪';
    return `<div class="mention-item" onclick="insertMention(${JSON.stringify(u.name || '')})">
      <div class="m-avatar">${escapeHtml(initial)}</div>
      <div style="flex:1"><div class="friend-name">${escapeHtml(u.name || u.id)}</div><div class="friend-code">${escapeHtml(u.code || '')}</div></div>
      <span style="font-size:11px">${onlineDot}</span>
    </div>`;
  }).join('');
  box.innerHTML = html || '<div class="search-empty">当前没有可提醒的成员</div>';
}
function insertMention(name) {
  const pre = '@' + name + ' ';
  const cur = msgInput.value;
  const sep = cur && !cur.endsWith(' ') && !cur.endsWith('\n') ? ' ' : '';
  msgInput.value = cur + sep + pre;
  msgInput.focus();
  closeModal('mentionModal');
}

// ====== 正在输入提示 ======
let _typingTimer = null;
let _typingSent = false;
function sendTyping(on) {
  try {
    fetch(API + '?action=typing', {
      method: 'POST', headers: {'Content-Type':'application/json'},
      body: JSON.stringify({ room: currentRoom, on: on ? 1 : 0 })
    }).catch(() => {});
  } catch (e) {}
  _typingSent = on;
}
function onInputTyping() {
  if (!_typingSent) sendTyping(true);
  clearTimeout(_typingTimer);
  _typingTimer = setTimeout(() => sendTyping(false), 2500); // 停止输入 2.5s 后取消
}
async function pollTyping() {
  if (!currentRoom) return;
  try {
    const res = await fetch(API + '?action=typing_list&room=' + encodeURIComponent(currentRoom));
    const d = await res.json();
    const ids = d.typing || [];
    const el = $('typingIndicator');
    if (!el) return;
    if (!ids.length) { el.style.display = 'none'; return; }
    // 解析昵称
    const users = [...(window._membersCache || []), ...(window._friendsCache || [])];
    const names = ids.map(id => {
      const u = users.find(x => x.id === id);
      return u ? u.name : (id === USER.id ? '' : '有人');
    }).filter(Boolean);
    const txt = names.length ? (names.join('、') + ' 正在输入…') : '对方正在输入…';
    el.textContent = txt;
    el.style.display = 'block';
    // 5 秒后自动隐藏（若无更新）
    clearTimeout(window._typingHide);
    window._typingHide = setTimeout(() => { el.style.display = 'none'; }, 6000);
  } catch (e) {}
}

function sendLocation() {
  if (!navigator.geolocation) { toast('当前浏览器不支持定位'); return; }
  toast('正在获取位置…');
  navigator.geolocation.getCurrentPosition(async pos => {
    const lat = pos.coords.latitude.toFixed(6);
    const lng = pos.coords.longitude.toFixed(6);
    sendBtn.disabled = true;
    try {
      const res = await fetch(API + '?action=send', {
        method: 'POST', headers: {'Content-Type':'application/json'},
        body: JSON.stringify({ type: 'location', msg: lat + ',' + lng, room: currentRoom })
      });
      const data = await res.json();
      if (data.error) { toast(data.error); return; }
      fetchMessages();
    } catch (e) { toast('发送位置失败'); }
    finally { sendBtn.disabled = false; msgInput.focus(); }
  }, () => { toast('定位失败，请检查定位权限'); }, { timeout: 8000 });
}

function sendMessage() {
  // 优先处理转发：把被转发的消息按原类型发到当前房间
  if (window._pendingForward) {
    const src = window._pendingForward;
    window._pendingForward = null;
    sendForwarded(src);
    return;
  }
  const msg = msgInput.value.trim();
  if (!msg) return;
  if (msg.length > 2000) { toast('消息过长（2000 字以内）'); return; }
  const replyId = window._replyTarget ? window._replyTarget.id : '';
  sendBtn.disabled = true;
  fetch(API + '?action=send', {
    method: 'POST', headers: {'Content-Type':'application/json'},
    body: JSON.stringify(replyId ? { msg, room: currentRoom, reply_to: replyId } : { msg, room: currentRoom })
  }).then(r => r.json()).then(data => {
    if (data.error) { toast(data.error); return; }
    msgInput.value = '';
    msgInput.style.height = 'auto';
    cancelReply();
    sendTyping(false); // 清除正在输入状态
    clearTimeout(_typingTimer);
    fetchMessages();
  }).catch(e => toast('发送失败')).finally(() => {
    sendBtn.disabled = false;
    msgInput.focus();
  });
}

// 转发一条已存在的消息到当前房间。
// 简单策略：文本/表情直接转写；图片/语音/文件复制文件到目标目录后发送新消息。
function sendForwarded(src) {
  if (!src) return;
  const senderTag = (src.name || '匿名') + (src.user_id ? `(${src.user_id})` : '');
  if (src.type === 'text') {
    // 直接发一段带 "转发自…" 前缀的文本
    const msg = '↪ 转发自 ' + senderTag + '：\n' + (src.content || '');
    sendBtn.disabled = true;
    fetch(API + '?action=send', {
      method: 'POST', headers: {'Content-Type':'application/json'},
      body: JSON.stringify({ msg, room: currentRoom })
    }).then(r => r.json()).then(d => {
      if (d.error) { toast(d.error); return; }
      toast('已转发');
      fetchMessages();
    }).catch(() => toast('转发失败'))
      .finally(() => { sendBtn.disabled = false; msgInput.focus(); });
    return;
  }
  if (src.type === 'emoji') {
    const msg = '↪ 转发自 ' + senderTag + '：[表情]';
    sendBtn.disabled = true;
    fetch(API + '?action=send', {
      method: 'POST', headers: {'Content-Type':'application/json'},
      body: JSON.stringify({ msg, room: currentRoom })
    }).then(r => r.json()).then(d => {
      if (d.error) { toast(d.error); return; }
      toast('已转发');
      fetchMessages();
    }).catch(() => toast('转发失败'))
      .finally(() => { sendBtn.disabled = false; msgInput.focus(); });
    return;
  }
  // 图片 / 语音 / 文件：调 api/chat.php 的 forward action 拷贝
  sendBtn.disabled = true;
  fetch(API + '?action=forward', {
    method: 'POST', headers: {'Content-Type':'application/json'},
    body: JSON.stringify({ msg_id: src.id, room: currentRoom })
  }).then(r => r.json()).then(d => {
    if (d.error) { toast(d.error); return; }
    toast('已转发');
    fetchMessages();
  }).catch(() => toast('转发失败'))
    .finally(() => { sendBtn.disabled = false; msgInput.focus(); });
}

msgInput.addEventListener('input', function () {
  this.style.height = 'auto';
  this.style.height = Math.min(this.scrollHeight, 140) + 'px';
  onInputTyping(); // 正在输入提示
});
msgInput.addEventListener('keydown', e => {
  if (e.key === 'Enter' && !e.shiftKey) {
    e.preventDefault();
    sendMessage();
  }
});
document.addEventListener('click', e => {
  if (emojiOpen && !emojiPop.contains(e.target) && !e.target.closest('[onclick="toggleEmoji()"]')) {
    emojiPop.style.display = 'none';
    emojiOpen = false;
  }
});

function startPolling() {
  fetchMessages();
  polling = setInterval(fetchMessages, 2500);
  setInterval(() => { refreshReadReceipts(); pollTyping(); }, 5000);
}

// ====== 表情 ======
const EMOJIS = ['😀','😁','😂','🤣','😃','😄','😅','😆','😉','😊','😋','😎','😍','😘','🥰','😗','😙','😚','🙂','🤗','🤩','🤔','🤨','😐','😑','😶','🙄','😏','😣','😥','😮','🤐','😯','😪','😫','🥱','😴','😌','😛','😜','😝','🤤','😒','😓','😔','😕','🙃','🤑','😲','☹️','🙁','😖','😞','😟','😤','😢','😭','😦','😧','😨','😩','🤯','😬','😰','😱','🥵','🥶','😳','🤪','😵','🥴','😠','😡','🤬','😷','🤒','🤕','🤢','🤮','🥳','🥺','🤠','🤡','🤥','🤫','🤭','🧐','🤓','😈','👿','👹','👺','💀','☠️','👻','👽','🤖','💩','😺','😸','😹','😻','😼','😽','🙀','😿','😾','❤️','🧡','💛','💚','💙','💜','🖤','🤍','🤎','💔','❣️','💕','💞','💓','💗','💖','💘','💝','💟','✨','💫','🔥','🎉','🎊','👍','👎','👏','🙌','🙏','💪','🤝','✌️','🤘','👌','🤞','🤟','🤙','👈','👉','👆','👇'];
function toggleEmoji() {
  if (emojiOpen) { emojiPop.style.display = 'none'; emojiOpen = false; return; }
  if (!emojiPop.children.length) {
    emojiPop.innerHTML = EMOJIS.map(e => `<button type="button">${e}</button>`).join('');
    emojiPop.querySelectorAll('button').forEach(b => {
      b.onclick = () => {
        msgInput.value += b.textContent;
        msgInput.focus();
      };
    });
  }
  // 固定在聊天主区底部居中浮起（不再用 absolute 在按钮上方，避免挤压消息区）
  const ta = document.getElementById('msgInput');
  const inputArea = ta ? ta.closest('.input-area') : null;
  let bottom = 80;
  if (inputArea) {
    const ar = inputArea.getBoundingClientRect();
    bottom = Math.max(12, window.innerHeight - ar.top + 8);
  }
  emojiPop.style.position = 'fixed';
  emojiPop.style.left = '50%';
  emojiPop.style.bottom = bottom + 'px';
  emojiPop.style.top = 'auto';
  emojiPop.style.transform = 'translateX(-50%)';
  emojiPop.style.maxWidth = 'none';
  emojiPop.style.display = 'grid';
  emojiPop.style.zIndex = '500';
  emojiPop.scrollTop = 0;
  emojiOpen = true;
}

// ====== 语音消息（MediaRecorder） ======
let mediaRecorder = null;
let mediaChunks = [];
let voiceTimer = null;
let voiceStartTime = 0;
let recording = false;

async function startVoice() {
  if (recording) return;
  if (!navigator.mediaDevices || !window.MediaRecorder) {
    toast('当前浏览器不支持录音');
    return;
  }
  try {
    const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
    mediaChunks = [];
    mediaRecorder = new MediaRecorder(stream);
    mediaRecorder.ondataavailable = e => { if (e.data.size) mediaChunks.push(e.data); };
    mediaRecorder.start();
    recording = true;
    voiceStartTime = Date.now();
    const btn = document.getElementById('voiceBtn');
    if (btn) { btn.style.color = 'var(--danger)'; btn.style.background = 'rgba(255,71,87,.15)'; }
    toast('🎙️ 录音中…松开发送');
    voiceTimer = setTimeout(() => { if (recording) stopVoice(); }, 60000); // 60s 上限
  } catch (e) {
    toast('录音权限被拒绝');
  }
}

async function stopVoice() {
  if (!recording || !mediaRecorder) return;
  recording = false;
  clearTimeout(voiceTimer);
  const btn = document.getElementById('voiceBtn');
  if (btn) { btn.style.color = ''; btn.style.background = ''; }
  const duration = Math.round((Date.now() - voiceStartTime) / 1000);
  if (duration < 1) {
    toast('录音太短，至少 1 秒');
    try { mediaRecorder.onstop = null; mediaRecorder.stop(); mediaRecorder.stream.getTracks().forEach(t => t.stop()); } catch (e) {}
    mediaRecorder = null;
    return;
  }
  mediaRecorder.onstop = async () => {
    try { mediaRecorder.stream.getTracks().forEach(t => t.stop()); } catch (e) {}
    const blob = new Blob(mediaChunks, { type: mediaRecorder.mimeType || 'audio/webm' });
    if (blob.size > 10 * 1024 * 1024) { toast('语音超过 10MB'); mediaRecorder = null; return; }
    toast('上传语音...');
    const fd = new FormData();
    fd.append('voice', blob, 'voice.webm');
    fd.append('duration', duration);
    try {
      const r = await fetch('api/upload.php?action=voice', { method: 'POST', body: fd });
      const d = await r.json();
      if (d.error) { toast(d.error); return; }
      // 发送语音消息
      const res = await fetch(API + '?action=send', {
        method: 'POST', headers: {'Content-Type':'application/json'},
        body: JSON.stringify({ type: 'voice', msg: d.url, room: currentRoom, duration: duration })
      });
      const sd = await res.json();
      if (sd.error) { toast(sd.error); return; }
      toast('✅ 语音已发送');
      fetchMessages();
    } catch (e) { toast('语音发送失败'); }
    mediaRecorder = null;
  };
  mediaRecorder.stop();
}

// 渲染语音消息气泡（WhatsApp 风格：波形 + 倍速）
function renderVoiceBubble(url, duration) {
  const dur = parseInt(duration, 10);
  const label = (!isNaN(dur) && dur > 0) ? (dur + '″') : '';
  const bars = '<span class="voice-wave">' + Array.from({ length: 14 }).map((_, i) => '<i style="height:' + (6 + ((i * 7) % 14)) + 'px"></i>').join('') + '</span>';
  return '<div class="voice-player">' +
    '<span class="voice-ico">🎤</span>' + bars +
    '<audio controls preload="metadata" src="' + escapeHtml(url) + '"></audio>' +
    '<span class="voice-dur">' + label + '</span>' +
    '<button type="button" class="voice-speed-btn" data-rate="1" onclick="cycleVoiceSpeed(this)" title="切换播放倍速">1×</button>' +
    '</div>';
}
function cycleVoiceSpeed(btn) {
  const box = btn.closest('.voice-player');
  const audio = box && box.querySelector('audio');
  if (!audio) return;
  const rates = [1, 1.5, 2];
  let cur = parseFloat(btn.dataset.rate || '1');
  let next = rates[(rates.indexOf(cur) + 1) % rates.length];
  audio.playbackRate = next;
  btn.dataset.rate = String(next);
  btn.textContent = next + '×';
}
async function uploadImage(input) {
  const file = input.files[0];
  if (!file) return;
  if (file.size > 5 * 1024 * 1024) { toast('图片不能超过 5MB'); return; }
  const fd = new FormData();
  fd.append('image', file);
  fd.append('room', currentRoom);
  toast('上传中...');
  try {
    const res = await fetch('api/upload.php?action=image', { method: 'POST', body: fd });
    const data = await res.json();
    if (data.error) { toast(data.error); return; }
    // 直接发送一条图片消息
    sendImage(data.url);
  } catch (e) { toast('上传失败'); }
  input.value = '';
}
async function sendImage(url) {
  sendBtn.disabled = true;
  try {
    const res = await fetch(API + '?action=send', {
      method: 'POST', headers: {'Content-Type':'application/json'},
      body: JSON.stringify({ type: 'image', msg: url, room: currentRoom })
    });
    const data = await res.json();
    if (data.error) { toast(data.error); return; }
    fetchMessages();
  } catch (e) { toast('发送图片失败'); }
  finally { sendBtn.disabled = false; msgInput.focus(); }
}

// ====== 语音消息（按住说话）======
let voiceStream = null;
let voiceRecorder = null;
let voiceChunks = [];
let voiceStartAt = 0;

async function startVoice() {
  if (!navigator.mediaDevices || !window.MediaRecorder) { toast('当前浏览器不支持录音，请用 Chrome/Edge'); return; }
  try {
    voiceStream = await navigator.mediaDevices.getUserMedia({ audio: true });
  } catch (e) {
    toast('无法访问麦克风，请检查浏览器权限');
    return;
  }
  voiceChunks = [];
  try {
    voiceRecorder = new MediaRecorder(voiceStream, { mimeType: 'audio/webm' });
  } catch (e2) {
    voiceRecorder = new MediaRecorder(voiceStream);
  }
  voiceRecorder.ondataavailable = e => { if (e.data && e.data.size > 0) voiceChunks.push(e.data); };
  voiceRecorder.start();
  voiceStartAt = Date.now();
  const btn = $('voiceBtn');
  if (btn) { btn.style.color = 'var(--danger)'; btn.style.background = 'rgba(255,71,87,.18)'; btn.style.borderRadius = '10px'; }
  toast('🎙️ 正在录音…松开结束');
}

async function stopVoice() {
  const btn = $('voiceBtn');
  if (btn) { btn.style.color = ''; btn.style.background = ''; }
  if (!voiceRecorder || voiceRecorder.state !== 'recording') {
    if (voiceStream) { voiceStream.getTracks().forEach(t => t.stop()); voiceStream = null; }
    return;
  }
  return new Promise(resolve => {
    voiceRecorder.onstop = async () => {
      if (voiceStream) { voiceStream.getTracks().forEach(t => t.stop()); voiceStream = null; }
      const dur = Math.round((Date.now() - voiceStartAt) / 1000);
      if (dur < 1) { toast('录音太短，请按住 1 秒以上'); resolve(); return; }
      const blob = new Blob(voiceChunks, { type: 'audio/webm' });
      toast('上传语音…');
      const fd = new FormData();
      fd.append('voice', blob, 'voice_' + Date.now() + '.webm');
      try {
        const r = await fetch('api/upload.php?action=voice', { method: 'POST', body: fd });
        const d = await r.json();
        if (d.error) { toast(d.error); return; }
        await sendVoiceMsg(d.url, dur);
      } catch (e) { toast('语音上传失败'); }
      resolve();
    };
    voiceRecorder.stop();
  });
}
async function sendVoiceMsg(url, duration) {
  sendBtn.disabled = true;
  try {
    const res = await fetch(API + '?action=send', {
      method: 'POST', headers: {'Content-Type':'application/json'},
      body: JSON.stringify({ type: 'voice', msg: url, room: currentRoom, duration: duration })
    });
    const data = await res.json();
    if (data.error) { toast(data.error); return; }
    fetchMessages();
  } catch (e) { toast('发送失败'); }
  finally { sendBtn.disabled = false; msgInput.focus(); }
}
// ====== 头像模式：预设 / 自定义上传 / 本机图片 ======
function clearLocalAvatarSilent() {
  try { localStorage.removeItem(LOCAL_AVATAR_KEY); } catch (e) {}
  _drawerAvatarOriginal = null;
}
function avatarModeNow() {
  if (getLocalAvatar()) return 'local';
  const a = (typeof USER !== 'undefined' && USER && USER.avatar) ? USER.avatar : '';
  return (a && a.indexOf('preset_') !== 0) ? 'custom' : 'preset';
}
function switchAvatarMode(mode) {
  if (['preset','custom','local'].indexOf(mode) < 0) mode = 'preset';
  try { localStorage.setItem('cl_avatar_mode', mode); } catch (e) {}
  document.querySelectorAll('.avatar-mode-tab').forEach(b => b.classList.toggle('active', b.dataset.avmode === mode));
  document.querySelectorAll('.avatar-mode-pane').forEach(p => { p.hidden = p.id !== ('avPane-' + mode); });
  updateAvatarPickers();
}
function updateAvatarPickers() {
  const cur = (typeof USER !== 'undefined' && USER && USER.avatar) ? USER.avatar : '';
  const local = getLocalAvatar();
  document.querySelectorAll('.avatar-opt').forEach(b => {
    const on = !local && ((b.dataset.av === '' && !cur) || (b.dataset.av && b.dataset.av === cur));
    b.classList.toggle('active', !!on);
  });
  const prev = document.getElementById('avatarCustomPreview');
  if (prev) {
    const u = (cur && cur.indexOf('preset_') !== 0) ? (avatarSrc(cur) + '?t=' + Date.now()) : '';
    prev.innerHTML = u ? '<img src="' + u + '" alt="">' : '📷';
  }
  const lp = document.getElementById('avatarLocalPreview');
  if (lp) lp.innerHTML = local ? '<img src="' + local + '" alt="">' : '🖼️';
}
// 本地即时替换头像（侧栏、资料抽屉、自己发的消息），无需刷新页面
function applyOwnAvatar(name) {
  name = name || '';
  if (typeof USER !== 'undefined' && USER) USER.avatar = name;
  if (typeof avatarCache === 'object') { if (name) avatarCache[USER.id] = name; else delete avatarCache[USER.id]; }
  _drawerAvatarOriginal = null;
  const url = avatarSrc(name);
  const initial = ((typeof USER !== 'undefined' && USER && USER.name) || '?').charAt(0);
  const bust = url ? (url + '?t=' + Date.now()) : '';
  const meAv = document.querySelector('.sidebar-footer .me-avatar');
  if (meAv) meAv.innerHTML = bust ? '<img src="' + bust + '" alt="">' : initial;
  const lg = document.querySelector('.me-avatar-lg');
  if (lg) lg.innerHTML = (bust ? '<img src="' + bust + '" alt="">' : '<span>' + escapeHtml(initial) + '</span>') + '<div class="upload-hint">点击更换</div>';
  document.querySelectorAll('.msg-row.self .msg-avatar').forEach(el => {
    if (bust) el.innerHTML = '<img src="' + bust + '" alt="">';
    else el.textContent = initial;
  });
  updateAvatarPickers();
}
function initAvatarMode() {
  if (!document.getElementById('avatarModeTabs')) return;
  switchAvatarMode(avatarModeNow());
  const drop = document.getElementById('avatarDrop');
  if (drop) {
    ['dragenter','dragover'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.add('dragover'); }));
    ['dragleave','drop'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.remove('dragover'); }));
    drop.addEventListener('drop', e => {
      const f = e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0];
      if (f) uploadAvatarFile(f);
    });
  }
  const ldrop = document.getElementById('avatarLocalDrop');
  if (ldrop) {
    ['dragenter','dragover'].forEach(ev => ldrop.addEventListener(ev, e => { e.preventDefault(); ldrop.classList.add('dragover'); }));
    ['dragleave','drop'].forEach(ev => ldrop.addEventListener(ev, e => { e.preventDefault(); ldrop.classList.remove('dragover'); }));
    ldrop.addEventListener('drop', e => {
      const f = e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0];
      if (f) uploadLocalAvatar({ files: [f], value: '' });
    });
  }
}
// 上传前处理：GIF 原样保留动图；静态图居中裁成 256x256 方图后再传
function prepareAvatarFile(file) {
  return new Promise((resolve, reject) => {
    if (file.type === 'image/gif' || /\.gif$/i.test(file.name || '')) { resolve(file); return; }
    const reader = new FileReader();
    reader.onerror = () => reject(new Error('图片读取失败'));
    reader.onload = e => {
      const img = new Image();
      img.onerror = () => reject(new Error('浏览器无法识别这张图片，请换成 JPG/PNG/WebP/GIF'));
      img.onload = () => {
        try {
          const size = 256;
          const c = document.createElement('canvas'); c.width = size; c.height = size;
          const ctx = c.getContext('2d');
          const ratio = Math.max(size / img.width, size / img.height);
          const w = img.width * ratio, h = img.height * ratio;
          ctx.drawImage(img, (size - w) / 2, (size - h) / 2, w, h);
          const keepPng = /png/i.test(file.type || '') || /\.png$/i.test(file.name || '');
          c.toBlob(b => b ? resolve(b) : reject(new Error('图片处理失败')), keepPng ? 'image/png' : 'image/jpeg', 0.88);
        } catch (er) { reject(new Error('图片处理失败')); }
      };
      img.src = e.target.result;
    };
    reader.readAsDataURL(file);
  });
}
async function uploadAvatarFile(file) {
  if (!file) return;
  if (!/^image\//.test(file.type || '') && !/\.(jpe?g|png|gif|webp|bmp)$/i.test(file.name || '')) { toast('请选择图片文件'); return; }
  if (file.size > 4 * 1024 * 1024) { toast('图片太大了，请选 2MB 以内的图片'); return; }
  toast('正在处理头像...');
  try {
    const blob = await prepareAvatarFile(file);
    if (blob.size > 2 * 1024 * 1024) { toast('处理后的头像仍超过 2MB，请换一张小一点的图'); return; }
    const ext = blob.type === 'image/png' ? 'png' : (blob.type === 'image/gif' ? 'gif' : 'jpg');
    const fd = new FormData();
    fd.append('avatar', blob, 'avatar.' + ext);
    const res = await fetch('api/upload.php?action=avatar', { method: 'POST', body: fd });
    const data = await res.json();
    if (data.error) { toast(data.error); return; }
    clearLocalAvatarSilent();
    applyOwnAvatar(data.avatar);
    switchAvatarMode('custom');
    toast('自定义头像已更新，所有人可见');
    refreshAvatarCache();
  } catch (e) { toast(e.message || '上传失败'); }
}
async function uploadAvatar(input) {
  const file = input.files && input.files[0];
  if (!file) return;
  await uploadAvatarFile(file);
  input.value = '';
}

// 选择预设头像（不占服务器上传空间）
async function setPresetAvatar(avatar) {
  try {
    const r = await fetch('api/auth.php?action=set_avatar', {
      method: 'POST', headers: {'Content-Type':'application/json'},
      body: JSON.stringify({ avatar })
    });
    const d = await r.json();
    if (d.error) { toast(d.error); return; }
    clearLocalAvatarSilent();
    applyOwnAvatar(avatar);
    switchAvatarMode('preset');
    toast(avatar ? '已切换为小熊头像 🐻' : '已恢复默认头像');
    refreshAvatarCache();
  } catch (e) { toast('设置失败'); }
}

// ====== 群详情 ======
async function openRoomDetail() {
  const el = document.querySelector('[data-room="' + currentRoom + '"]');
  if (!el) return;
  const id = currentRoom;
  const name = el.dataset.name || id;
  const desc = el.dataset.desc || '所有用户自动加入此聊天室';
  $('detailName').textContent = name;
  $('detailDesc').textContent = desc;
  $('detailId').textContent = id;
  $('detailIcon').textContent = id === 'lobby' ? '🏠' : (el.dataset.locked === '1' ? '🔒' : '💬');
  $('detailNotice').textContent = '加载中...';
  $('detailNoticeEdit').style.display = 'none';
  $('detailNoticeEditBtn').style.display = 'none';
  $('detailNoticeInput').value = '';

  // build x：权限 / 归属 / 统计
  let roomInfo = null;
  try {
    const rr = await fetch(API + '?action=room_info&room=' + encodeURIComponent(id), { cache: 'no-store' });
    const rd = await rr.json();
    if (!rd.error) roomInfo = rd;
  } catch (e) {}
  window._roomInfoCache = roomInfo;
  if (roomInfo && roomInfo.room) currentRoomData = roomInfo.room;
  const roomAvNow = (roomInfo && roomInfo.room && roomInfo.room.avatar) || (el && el.dataset ? (el.dataset.avatar || '') : '');
  const roomFallbackIcon = id === 'lobby' ? '🏠' : (el && el.dataset && el.dataset.locked === '1' ? '🔒' : '💬');
  const avHtml = roomAvNow ? '<img src="uploads/avatars/' + encodeURIComponent(roomAvNow) + '" alt="" onerror="this.remove()"><span class="room-fb">' + roomFallbackIcon + '</span>' : roomFallbackIcon;
  const dIcon = $('detailIcon'); if (dIcon) dIcon.innerHTML = avHtml;
  const dPrev = $('detailAvatarPreview'); if (dPrev) dPrev.innerHTML = avHtml;
  const canManageRoom = !!(roomInfo && roomInfo.can_manage) || !!(USER && USER.isAdmin);
  const stats = $('detailStatsLine');
  if (stats) {
    if (roomInfo && roomInfo.room) {
      const rr = roomInfo.room;
      stats.innerHTML = '<span>💬 ' + (rr.msg_count || 0) + ' 条消息</span><span>🧭 ' + esc((rr.parents || []).join(' · ') || '主服务器') + '</span><span>📅 ' + esc((rr.created_at || '').slice(0, 10) || '—') + '</span>';
    } else stats.innerHTML = '';
  }
  const mbox = $('detailManageBox');
  if (mbox) {
    const isLobby = id === 'lobby';
    // 官方大厅属于主服务器，归属固定，不提供改归属/清空/删除
    mbox.style.display = (canManageRoom && !isLobby) ? '' : 'none';
    if (canManageRoom && !isLobby && roomInfo) {
      const cur = (roomInfo.room && roomInfo.room.parent_ids) || ['main'];
      renderParentPick($('detailParents'), roomInfo.options || [], cur);
    }
  }

  // 拉取公告（任何用户可看）
  try {
    const r = await fetch(API + '?action=notice&room=' + encodeURIComponent(id));
    const d = await r.json();
    if (d.notice && d.notice.content) {
      $('detailNotice').textContent = d.notice.content;
      $('detailNotice').style.color = 'var(--text-primary)';
      $('detailNoticeInput').value = d.notice.content;
    } else {
      $('detailNotice').textContent = '还没有群公告';
      $('detailNotice').style.color = 'var(--text-secondary)';
    }
  } catch (e) {
    $('detailNotice').textContent = '加载失败';
  }
  // 管理员及以上，或群主，可编辑公告
  const editBtn = $('detailNoticeEditBtn');
  if (editBtn && USER && (USER.isAdmin || canManageRoom)) {
    editBtn.style.display = '';
  }

  // 拉取成员
  $('detailMembers').innerHTML = '<div class="empty-hint">加载中...</div>';
  try {
    const res = await fetch(API + '?action=members&room=' + encodeURIComponent(id));
    const data = await res.json();
    const list = (data.members || []);
    window._membersCache = list;
    $('detailMemberCount').textContent = list.length || 1;
    if (!list.length) {
      $('detailMembers').innerHTML = '<div class="empty-hint">仅大厅可见全员</div>';
    } else {
      const ownerId = el.dataset.ownerId || '';
      const isAdminMe = USER && (USER.isAdmin || USER.role === 0 || USER.role === 1);
      const isOwnerMe = ownerId && ownerId === USER.id;
      const isManager = isAdminMe || isOwnerMe;
      $('detailMembers').innerHTML = list.map(m => {
        const onlineDot = (window._onlineIds && window._onlineIds.has(m.id)) ? '🟢' : '⚪';
        const isTargetAdmin = (m.role ?? 4) <= 1; // 不能操作管理员/超管
        const isSelfRow = m.id === USER.id;
        const isTargetOwner = !!m.is_owner;
        const badges = [];
        if (isTargetOwner) badges.push('<span class="owner-badge">群主</span>');
        if (m.muted) badges.push('<span class="muted-badge">已禁言</span>');
        if (!isTargetOwner) badges.push('<span class="role-badge role-' + (m.role||4) + '">' + (['','超管','管理','版主','VIP','用户'][m.role] || '用户') + '</span>');
        let actions = '';
        if (isManager && !isSelfRow && !isTargetAdmin && !isTargetOwner && id !== 'lobby') {
          actions = `<div class="member-actions">
            <button class="mini-btn" onclick="event.stopPropagation();muteMember('${escapeHtml(id)}','${escapeHtml(m.id)}')">禁言</button>
            <button class="mini-btn danger" onclick="event.stopPropagation();kickMember('${escapeHtml(id)}','${escapeHtml(m.id)}')">移出</button>
          </div>`;
        }
        return `
        <div class="member-row" onclick="openProfileCard('${escapeHtml(m.id)}',event)" style="cursor:pointer">
          <div class="member-avatar">${escapeHtml((m.name||'?').charAt(0))}</div>
          <div class="friend-info">
            <div class="friend-name">${escapeHtml(m.name||m.id)} ${onlineDot} ${badges.join(' ')}</div>
            <div class="friend-code">${escapeHtml(m.code||'')}</div>
          </div>
          ${actions}
        </div>`;
      }).join('');
    }
  } catch (e) {
    $('detailMembers').innerHTML = '<div class="empty-hint">成员加载失败</div>';
  }

  // ===== 群信息 / 分享：所有成员可见 =====
  const ownerId = el.dataset.ownerId || '';
  const ownerName = el.dataset.ownerName || '';
  const isSuper = USER && USER.role === 0;
  const isOwnerMe = ownerId && ownerId === USER.id;
  $('detailId2').textContent = id;
  $('detailOwnerAll').textContent = (id === 'lobby') ? '官方大厅' : (ownerName || '—');
  if (id === 'lobby') {
    if ($('giInviteRow')) $('giInviteRow').style.display = 'none';
    if ($('giShareRow')) $('giShareRow').style.display = 'none';
    const hint = $('groupInfoHint'); if (hint) hint.textContent = '公开大厅，所有人自动加入，无需邀请码。';
  } else {
    if ($('giInviteRow')) $('giInviteRow').style.display = '';
    if ($('giShareRow')) $('giShareRow').style.display = '';
    $('detailInvite').textContent = id;
    const shareEl = $('detailShare');
    if (shareEl) shareEl.value = location.origin + location.pathname + '?join=' + encodeURIComponent(id);
    const hint = $('groupInfoHint');
    if (hint) hint.textContent = '把邀请码或链接发给好友，对方在 App 内即可看到并进入本群。';
  }

  // 群主信息（仅群主或超管可见；普通成员不展示归属人，保持干净）
  const ownerBox = $('detailOwnerBox');
  if (ownerBox) {
    if (ownerName && (isOwnerMe || isSuper) && id !== 'lobby') {
      $('detailOwnerName').textContent = ownerName + (isOwnerMe ? '（你）' : '');
      ownerBox.style.display = 'block';
    } else {
      ownerBox.style.display = 'none';
    }
  }

  openModal('roomDetailModal');
  try { updateRoomPrefUI(); } catch (e) {}
}

// 群主 / 管理员上传群聊头像（可从群详情或「我的」页面调用）
async function uploadRoomAvatar(input, roomId) {
  const rid = roomId || currentRoom;
  const file = input && input.files && input.files[0];
  if (!file) return;
  if (!/^image\//.test(file.type)) { toast('请选择图片文件'); input.value = ''; return; }
  if (file.size > 2 * 1024 * 1024) { toast('群头像不能超过 2MB'); input.value = ''; return; }
  const fd = new FormData();
  fd.append('room', rid);
  fd.append('avatar', file);
  try {
    const r = await fetch('api/upload.php?action=room_avatar&room=' + encodeURIComponent(rid), { method: 'POST', body: fd, credentials: 'same-origin' });
    const d = await r.json();
    if (d.error) { toast(d.error); input.value = ''; return; }
    const url = d.url || ('uploads/avatars/' + encodeURIComponent(d.avatar || ''));
    document.querySelectorAll('[data-room="' + rid + '"]').forEach(function (item) {
      item.dataset.avatar = d.avatar || '';
      const h = item.querySelector('.room-hash');
      if (h) h.innerHTML = '<img class="room-avatar-img" src="' + url + '" alt="">';
    });
    if (currentRoom === rid) {
      const hi = $('headerIcon'); if (hi) hi.innerHTML = '<img class="header-room-av" src="' + url + '" alt="">';
      const di = $('detailIcon'); if (di) di.innerHTML = '<img src="' + url + '" alt="">';
      const pr = $('detailAvatarPreview'); if (pr) pr.innerHTML = '<img src="' + url + '" alt="">';
      if (currentRoomData) currentRoomData.avatar = d.avatar || '';
    }
    toast('群聊头像已更新');
    if (typeof window.sidebarRefresh === 'function') window.sidebarRefresh(true);
    if (typeof window.refreshMineIfOpen === 'function') { try { window.refreshMineIfOpen(); } catch (e) {} }
  } catch (e) {
    toast('头像上传失败');
  } finally {
    if (input) input.value = '';
  }
}
function openRoomDetailById(id) {
  if (!id) return;
  currentRoom = id;
  openRoomDetail();
}

// 删除当前房间（群主/管理员）
async function deleteCurrentRoom() {
  const id = currentRoom;
  if (id === 'lobby') { toast('大厅不能删除'); return; }
  if (!confirm('确认删除群聊「' + currentRoomData.name + '」？\n该房间的所有消息将被清除（你自己的本地缓存不受影响）。')) return;
  if (!confirm('再次确认：此操作不可恢复！')) return;
  try {
    const r = await fetch(API + '?action=delete_room', {
      method: 'POST', headers: {'Content-Type':'application/json'},
      body: JSON.stringify({ room: id })
    });
    const d = await r.json();
    if (d.error) { toast(d.error); return; }
    toast('群聊已删除');
    closeModal('roomDetailModal');
    location.reload();
  } catch (e) { toast('删除失败'); }
}
async function saveRoomParents() {
  const id = currentRoom;
  if (id === 'lobby') { toast('大厅固定属于主服务器'); return; }
  const ids = Array.from(document.querySelectorAll('#detailParents input[type=checkbox]:checked')).map(function (c) { return c.value; });
  if (!ids.length) ids.push('main');
  try {
    const r = await fetch(API + '?action=set_room_parents', {
      method: 'POST', headers: {'Content-Type':'application/json'},
      body: JSON.stringify({ room: id, parent_ids: ids })
    });
    const d = await r.json();
    if (d.error) { toast(d.error); return; }
    toast('归属已保存：' + (d.parents || []).join(' · '));
    if (typeof window.sidebarRefresh === 'function') window.sidebarRefresh(true);
    const stats = $('detailStatsLine');
    if (stats) {
      const msgSpan = stats.querySelector('span:first-child');
      stats.innerHTML = (msgSpan ? msgSpan.outerHTML : '') + '<span>🧭 ' + esc((d.parents || []).join(' · ')) + '</span>';
    }
  } catch (e) { toast('保存失败'); }
}
async function clearCurrentRoomMessages() {
  const id = currentRoom;
  if (id === 'lobby') { toast('大厅消息请到管理后台清理'); return; }
  if (!confirm('清空本群聊的全部消息？此操作不可恢复。')) return;
  try {
    const r = await fetch(API + '?action=clear_messages', {
      method: 'POST', headers: {'Content-Type':'application/json'},
      body: JSON.stringify({ room: id })
    });
    const d = await r.json();
    if (d.error) { toast(d.error); return; }
    toast('已清空 ' + (d.cleared || 0) + ' 条消息');
    messagesEl.innerHTML = '';
    lastFetch = 0;
    if (typeof window.sidebarRefresh === 'function') window.sidebarRefresh(true);
    closeModal('roomDetailModal');
  } catch (e) { toast('清空失败'); }
}

// ====== 群管理：禁言 / 移出 ======
async function muteMember(room, uid) {
  const mins = prompt('禁言时长（分钟，输入 0 为永久，输入 -1 解除禁言）：', '10');
  if (mins === null) return;
  const minutes = parseInt(mins, 10);
  if (isNaN(minutes)) { toast('请输入数字'); return; }
  try {
    const r = await fetch(API + '?action=mute', {
      method: 'POST', headers: {'Content-Type':'application/json'},
      body: JSON.stringify({ room, uid, minutes })
    });
    const d = await r.json();
    if (d.error) { toast(d.error); return; }
    toast(d.message || '操作成功');
    openRoomDetail();
  } catch (e) { toast('操作失败'); }
}
async function kickMember(room, uid) {
  if (!confirm('确定将该成员移出房间吗？（30 天内无法在此房间发言）')) return;
  try {
    const r = await fetch(API + '?action=kick', {
      method: 'POST', headers: {'Content-Type':'application/json'},
      body: JSON.stringify({ room, uid })
    });
    const d = await r.json();
    if (d.error) { toast(d.error); return; }
    toast(d.message || '已移出');
    openRoomDetail();
  } catch (e) { toast('操作失败'); }
}

// 群公告：管理员编辑
function editNotice() {
  $('detailNotice').style.display = 'none';
  $('detailNoticeEditBtn').style.display = 'none';
  $('detailNoticeEdit').style.display = '';
  $('detailNoticeInput').focus();
}
function cancelEditNotice() {
  $('detailNotice').style.display = '';
  $('detailNoticeEdit').style.display = 'none';
  $('detailNoticeEditBtn').style.display = USER && USER.isAdmin ? '' : 'none';
}
async function saveNotice() {
  const room = currentRoom;
  const content = $('detailNoticeInput').value.trim();
  try {
    const r = await fetch('api/admin.php?action=set_notice', {
      method: 'POST',
      headers: {'Content-Type': 'application/json'},
      body: JSON.stringify({ room, content })
    });
    const d = await r.json();
    if (d.error) { toast(d.error); return; }
    toast(content ? '公告已保存' : '公告已清除');
    cancelEditNotice();
    openRoomDetail();
  } catch (e) { toast('保存失败'); }
}
// ====== 微信式查找聊天记录：关键词 + 类型 + 发送人 + 日期范围 ======
let msgSearchTimer = null;
function closeMsgSearch() {
  const ov = document.getElementById('msgSearchOverlay');
  if (ov) ov.remove();
}
function msgSearchPreview(m) {
  const t = m.type || 'text';
  if (t === 'image') return '[图片]';
  if (t === 'voice') return '[语音 ' + (m.duration || 0) + '″]';
  if (t === 'file') return '[文件] ' + (m.file_name || m.content || '');
  if (t === 'redpacket') return '[红包] ' + (m.content || '');
  if (t === 'poll') return '[投票] ' + (m.content || '');
  if (t === 'system') return '[系统] ' + (m.content || '');
  return m.content || '';
}
function openMessageSearch() {
  closeMsgSearch();
  const ov = document.createElement('div');
  ov.className = 'msg-search-overlay';
  ov.id = 'msgSearchOverlay';
  ov.innerHTML = `
    <div class="msg-search-panel" onclick="event.stopPropagation()">
      <div class="ms-head">
        <div class="ms-title"><b>🔎 查找聊天记录</b><span>当前群聊：${esc((currentRoomData && currentRoomData.name) || (document.getElementById('currentRoomName') || {}).textContent || currentRoom)}</span></div>
        <button type="button" class="ms-close" onclick="closeMsgSearch()" title="关闭">✕</button>
      </div>
      <div class="ms-searchbar">
        <span>🔍</span>
        <input type="text" id="msQ" placeholder="输入关键词（留空则按下面的筛选条件找）" oninput="runMsgSearch()" autocomplete="off">
      </div>
      <div class="ms-chips" id="msChips">
        <button type="button" class="ms-chip active" data-type="all" onclick="setMsgSearchType(this,'all')">全部</button>
        <button type="button" class="ms-chip" data-type="text" onclick="setMsgSearchType(this,'text')">文字</button>
        <button type="button" class="ms-chip" data-type="image" onclick="setMsgSearchType(this,'image')">图片</button>
        <button type="button" class="ms-chip" data-type="file" onclick="setMsgSearchType(this,'file')">文件</button>
        <button type="button" class="ms-chip" data-type="voice" onclick="setMsgSearchType(this,'voice')">语音</button>
        <button type="button" class="ms-chip" data-type="redpacket" onclick="setMsgSearchType(this,'redpacket')">红包</button>
        <button type="button" class="ms-chip" data-type="poll" onclick="setMsgSearchType(this,'poll')">投票</button>
      </div>
      <div class="ms-filters">
        <label><span>发送人</span><select id="msSender" onchange="runMsgSearch()"><option value="">所有人</option></select></label>
        <label><span>从</span><input type="date" id="msFrom" onchange="runMsgSearch()"></label>
        <label><span>到</span><input type="date" id="msTo" onchange="runMsgSearch()"></label>
        <button type="button" class="ms-reset" onclick="resetMsgSearch()">重置</button>
      </div>
      <div class="ms-summary" id="msSummary">输入关键词或选择筛选条件开始查找</div>
      <div class="ms-results" id="msResults"><div class="ms-empty">支持按关键词、消息类型、发送人和日期范围查找；点击结果跳转到原消息。</div></div>
    </div>`;
  ov.addEventListener('click', closeMsgSearch);
  document.body.appendChild(ov);
  fetch(API + '?action=members&room=' + encodeURIComponent(currentRoom), { cache: 'no-store' })
    .then(function (r) { return r.json(); })
    .then(function (d) {
      const sel = document.getElementById('msSender');
      if (!sel || !d.members) return;
      sel.innerHTML = '<option value="">所有人</option>' + d.members.map(function (m) {
        return '<option value="' + esc(m.id) + '">' + esc(m.name || m.id) + '</option>';
      }).join('');
    }).catch(function () {});
  setTimeout(function () { const q = document.getElementById('msQ'); if (q) q.focus(); }, 80);
}
function resetMsgSearch() {
  const q = document.getElementById('msQ'); if (q) q.value = '';
  const s = document.getElementById('msSender'); if (s) s.value = '';
  const f = document.getElementById('msFrom'); if (f) f.value = '';
  const t = document.getElementById('msTo'); if (t) t.value = '';
  document.querySelectorAll('#msChips .ms-chip').forEach(function (b) { b.classList.toggle('active', b.dataset.type === 'all'); });
  const sum = document.getElementById('msSummary'); if (sum) sum.textContent = '输入关键词或选择筛选条件开始查找';
  const res = document.getElementById('msResults'); if (res) res.innerHTML = '<div class="ms-empty">支持按关键词、消息类型、发送人和日期范围查找；点击结果跳转到原消息。</div>';
}
function setMsgSearchType(btn, type) {
  document.querySelectorAll('#msChips .ms-chip').forEach(function (b) { b.classList.remove('active'); });
  if (btn) btn.classList.add('active');
  runMsgSearch();
}
function runMsgSearch() {
  clearTimeout(msgSearchTimer);
  msgSearchTimer = setTimeout(async function () {
    const qEl = document.getElementById('msQ');
    if (!qEl) return;
    const q = qEl.value.trim();
    const activeChip = document.querySelector('#msChips .ms-chip.active');
    const type = activeChip ? activeChip.dataset.type : 'all';
    const sender = (document.getElementById('msSender') || {}).value || '';
    const from = (document.getElementById('msFrom') || {}).value || '';
    const to = (document.getElementById('msTo') || {}).value || '';
    const sum = document.getElementById('msSummary');
    const res = document.getElementById('msResults');
    if (!q && type === 'all' && !sender && !from && !to) {
      if (sum) sum.textContent = '输入关键词或选择筛选条件开始查找';
      if (res) res.innerHTML = '<div class="ms-empty">支持按关键词、消息类型、发送人和日期范围查找；点击结果跳转到原消息。</div>';
      return;
    }
    if (sum) sum.textContent = '查找中…';
    if (res) res.innerHTML = '<div class="ms-empty">查找中…</div>';
    try {
      const url = API + '?action=search&room=' + encodeURIComponent(currentRoom) + '&q=' + encodeURIComponent(q) + '&type=' + encodeURIComponent(type) + '&sender=' + encodeURIComponent(sender) + '&from=' + encodeURIComponent(from) + '&to=' + encodeURIComponent(to);
      const r = await fetch(url, { cache: 'no-store' });
      const d = await r.json();
      if (d.error) { if (sum) sum.textContent = d.error; if (res) res.innerHTML = ''; return; }
      const list = (d.messages || []).slice().sort(function (a, b) { return (b.timestamp || 0) - (a.timestamp || 0); });
      if (sum) sum.textContent = list.length ? ('找到 ' + (d.total || list.length) + ' 条' + ((d.total || list.length) > list.length ? '（显示最近 ' + list.length + ' 条）' : '')) : '没有找到匹配的聊天记录';
      if (!list.length) { if (res) res.innerHTML = '<div class="ms-empty">换个关键词或放宽筛选条件试试</div>'; return; }
      let html = '', lastDay = '';
      list.forEach(function (m) {
        const day = String(m.time || '').slice(0, 10) || '未知日期';
        if (day !== lastDay) { html += '<div class="ms-day">' + esc(day) + '</div>'; lastDay = day; }
        const tm = String(m.time || '').slice(11, 16);
        const typeTag = { image: '图片', file: '文件', voice: '语音', redpacket: '红包', poll: '投票', system: '系统' }[m.type] || '';
        html += '<button type="button" class="ms-result" onclick="jumpToMessage(\'' + esc(m.id) + '\')">' +
          '<span class="ms-av">' + esc((m.name || '?').charAt(0)) + '</span>' +
          '<span class="ms-r-main"><span class="ms-r-top"><b>' + esc(m.name || '未知') + '</b>' + (typeTag ? '<em>' + typeTag + '</em>' : '') + '<i>' + esc(tm) + '</i></span>' +
          '<span class="ms-r-txt">' + esc(msgSearchPreview(m)) + '</span></span><span class="ms-r-go">跳转 ›</span></button>';
      });
      if (res) res.innerHTML = html;
    } catch (e) {
      if (sum) sum.textContent = '搜索失败，请重试';
      if (res) res.innerHTML = '';
    }
  }, 180);
}
function jumpToMessage(id) {
  closeMsgSearch();
  function go() {
    const el = document.getElementById('m_' + id);
    if (!el) return false;
    el.scrollIntoView({ behavior: 'smooth', block: 'center' });
    el.classList.add('msg-flash');
    setTimeout(function () { el.classList.remove('msg-flash'); }, 1800);
    return true;
  }
  if (!go()) {
    messagesEl.innerHTML = '';
    lastFetch = 0;
    fetchMessages();
    setTimeout(function () { go(); }, 650);
  }
}
// ====== 群投票（QQ / 微信） ======
function pollHtml(m) {
  const p = m.poll || {};
  const opts = p.options || [];
  let total = 0;
  opts.forEach(o => { total += (o.voters || []).length; });
  const rows = opts.map((o, i) => {
    const voters = o.voters || [];
    const mine = voters.includes(USER.id);
    const pct = total > 0 ? Math.round(voters.length * 100 / total) : 0;
    return `<button type="button" class="poll-opt${mine ? ' mine' : ''}" onclick="event.stopPropagation();votePoll('${escapeHtml(m.id)}',${i})" title="${voters.length} 票">
      <span class="poll-bar" style="width:${pct}%"></span>
      <span class="poll-opt-txt">${mine ? '✓ ' : ''}${escapeHtml(o.text || '')}</span>
      <span class="poll-opt-cnt">${voters.length} · ${pct}%</span>
    </button>`;
  }).join('');
  return `<div class="poll-card" onclick="event.stopPropagation()">
    <div class="poll-head"><span class="poll-ic">📊</span><span class="poll-q">${escapeHtml(p.question || m.content || '群投票')}</span></div>
    <div class="poll-opts">${rows}</div>
    <div class="poll-foot">${total} 人参与 · ${p.multi ? '可多选' : '单选'} · 点击选项投票</div>
  </div>`;
}
function openPollModal() {
  openModal('pollModal');
  setTimeout(() => { try { $('pollQuestion').focus(); } catch (e) {} }, 80);
}
async function sendPoll() {
  const q = ($('pollQuestion').value || '').trim();
  const lines = ($('pollOptions').value || '').split(/\r?\n/).map(s => s.trim()).filter(Boolean);
  const multi = !!$('pollMulti').checked;
  if (!q) { toast('请填写投票问题'); return; }
  if (lines.length < 2) { toast('至少填写 2 个选项'); return; }
  if (lines.length > 6) { toast('最多 6 个选项'); return; }
  try {
    const res = await fetch(API + '?action=send', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ type: 'poll', room: currentRoom, poll_question: q, poll_options: lines, poll_multi: multi })
    });
    const d = await res.json();
    if (d.error) { toast(d.error); return; }
    closeModal('pollModal');
    $('pollQuestion').value = ''; $('pollOptions').value = ''; $('pollMulti').checked = false;
    toast('📊 投票已发布');
    fetchMessages();
  } catch (e) { toast('发布投票失败'); }
}
async function votePoll(id, idx) {
  try {
    const res = await fetch(API + '?action=poll_vote', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ id, option: idx })
    });
    const d = await res.json();
    if (d.error) { toast(d.error); return; }
    const row = document.getElementById('m_' + id);
    if (row && row._msg) {
      row._msg.poll = d.poll;
      const b = row.querySelector('.msg-bubble');
      if (b) b.innerHTML = pollHtml(row._msg);
    }
  } catch (e) { toast('投票失败'); }
}

// ====== 编辑消息（WhatsApp / QQ / 微信） ======
let _editingMsg = null;
function openEditMessage(m) {
  if (!m) return;
  _editingMsg = m;
  $('editMsgInput').value = m.content || '';
  closeMessageMenu();
  openModal('editMsgModal');
  setTimeout(() => { try { $('editMsgInput').focus(); } catch (e) {} }, 80);
}
async function saveEditMessage() {
  if (!_editingMsg) return;
  const content = ($('editMsgInput').value || '').trim();
  if (!content) { toast('内容不能为空'); return; }
  try {
    const res = await fetch(API + '?action=edit', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ id: _editingMsg.id, content })
    });
    const d = await res.json();
    if (d.error) { toast(d.error); return; }
    const row = document.getElementById('m_' + _editingMsg.id);
    if (row && row._msg) {
      row._msg.content = content;
      row._msg.edited_at = d.edited_at || Math.floor(Date.now() / 1000);
      row._msg.updated_at = row._msg.edited_at;
      updateMessageDynamic(row._msg);
    }
    closeModal('editMsgModal');
    _editingMsg = null;
    toast('已保存修改');
  } catch (e) { toast('编辑失败'); }
}

// ====== 微信式：置顶聊天 / 消息免打扰（本机偏好） ======
const ROOM_PREFS_KEY = 'cl_room_prefs';
function getRoomPrefs() {
  try { const p = JSON.parse(localStorage.getItem(ROOM_PREFS_KEY) || '{}'); return p && typeof p === 'object' ? p : {}; } catch (e) { return {}; }
}
function getRoomPref(room) { return getRoomPrefs()[room] || {}; }
function isRoomMuted(room) { return !!getRoomPref(room).muted; }
function setRoomPref(room, key, val) {
  if (!room) return;
  const all = getRoomPrefs();
  all[room] = all[room] || {};
  all[room][key] = !!val;
  try { localStorage.setItem(ROOM_PREFS_KEY, JSON.stringify(all)); } catch (e) {}
  updateRoomPrefUI();
  if (typeof window.sidebarRefresh === 'function') window.sidebarRefresh();
}
function updateRoomPrefUI() {
  const room = currentRoom;
  const muted = isRoomMuted(room);
  const pinned = !!getRoomPref(room).pinned;
  const mb = document.getElementById('muteBtn');
  if (mb) {
    mb.classList.toggle('active', muted);
    mb.title = muted ? '消息免打扰已开启（点击关闭）' : '消息免打扰';
  }
  const pb = document.getElementById('prefPinBtn');
  if (pb) {
    pb.classList.toggle('active', pinned);
    pb.textContent = pinned ? '📌 已置顶（点击取消）' : '📌 置顶聊天';
  }
  const mub = document.getElementById('prefMuteBtn');
  if (mub) {
    mub.classList.toggle('active', muted);
    mub.textContent = muted ? '🔕 免打扰中（点击关闭）' : '🔕 消息免打扰';
  }
}
function toggleMute() {
  if (!currentRoom) return;
  const next = !isRoomMuted(currentRoom);
  setRoomPref(currentRoom, 'muted', next);
  toast(next ? '🔕 已开启消息免打扰，本机不再弹出提醒' : '🔔 已关闭消息免打扰');
}
function toggleRoomPin() {
  if (!currentRoom) return;
  const next = !getRoomPref(currentRoom).pinned;
  setRoomPref(currentRoom, 'pinned', next);
  toast(next ? '📌 已置顶聊天，将排在房间列表最前' : '已取消置顶聊天');
}
function togglePin() { openPinnedModal(); }

// ====== 导出聊天记录 / 账号全量备份 ======
function openExportModal() { openModal('exportModal'); }
async function exportMyServerData() {
  toast('正在打包服务器上的全部个人数据…');
  try {
    const res = await fetch('api/export.php', { cache: 'no-store', credentials: 'include' });
    const text = await res.text();
    let data = null;
    try { data = JSON.parse(text); } catch (e) {}
    if (!res.ok || !data || data.error) {
      toast((data && data.error) || '导出失败，请确认登录状态');
      return;
    }
    const code = (USER && (USER.code || USER.id)) ? String(USER.code || USER.id).replace(/[^A-Za-z0-9_-]/g, '') : 'account';
    const blob = new Blob([text], { type: 'application/json;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `ChatLite_Backup_${code || 'account'}_${formatDate()}.json`;
    a.click();
    setTimeout(() => URL.revokeObjectURL(url), 800);
    const s = data.summary || {};
    toast(`已导出全部数据：${s.messages || 0} 条消息 / ${s.rooms || 0} 个房间 / ${s.moments || 0} 条动态 / ${s.favorites || 0} 条收藏`);
    closeModal('exportModal');
  } catch (e) { toast('导出失败：网络异常'); }
}
async function exportCurrentRoom() {
  toast('准备导出...');
  try {
    const res = await fetch(API + '?action=fetch&since=0&room=' + encodeURIComponent(currentRoom));
    const data = await res.json();
    const msgs = data.messages || [];
    const name = document.querySelector('[data-room="' + currentRoom + '"]')?.dataset.name || currentRoom;
    const text = formatExport(messagesEl.querySelectorAll('.msg-row, .system-msg'), name);
    downloadText(text, `ChatLite_${name}_${formatDate()}.txt`);
    toast('已导出 ' + msgs.length + ' 条消息');
  } catch (e) { toast('导出失败'); }
}
async function exportAllRooms() {
  toast('导出全部房间，请稍候...');
  try {
    // 拉取当前可见房间列表
    const rooms = Array.from(document.querySelectorAll('.room-item')).map(el => ({
      id: el.dataset.room, name: el.dataset.name, locked: el.dataset.locked === '1'
    }));
    let combined = '# ChatLite 全部可见会话导出\n# 时间：' + new Date().toLocaleString() + '\n\n';
    for (const r of rooms) {
      if (r.locked) continue;
      const res = await fetch(API + '?action=fetch&since=0&room=' + encodeURIComponent(r.id));
      const data = await res.json();
      const msgs = data.messages || [];
      combined += `\n========== ${r.name} (${r.id}) · ${msgs.length} 条 ==========\n\n`;
      msgs.forEach(m => {
        if (m.type === 'system') {
          combined += `[系统] ${m.content}\n`;
        } else {
          combined += `[${formatTime(m.time)}] ${m.name || '匿名'}：${m.content}\n`;
        }
      });
    }
    downloadText(combined, `ChatLite_全部会话_${formatDate()}.txt`);
    toast('导出完成');
  } catch (e) { toast('导出失败'); }
}
function formatExport(rows, name) {
  let out = `# ChatLite 聊天室导出\n# 房间：${name}\n# 时间：${new Date().toLocaleString()}\n\n`;
  rows.forEach(r => {
    if (r.classList.contains('system-msg')) {
      out += `[系统] ${r.textContent.trim()}\n`;
    } else {
      const name = r.querySelector('.msg-name')?.textContent || '匿名';
      const time = r.querySelector('.msg-time')?.textContent || '';
      const body = r.querySelector('.msg-bubble')?.textContent || '';
      out += `[${time}] ${name}：${body}\n`;
    }
  });
  return out;
}
function formatDate() {
  const d = new Date();
  return `${d.getFullYear()}${String(d.getMonth()+1).padStart(2,'0')}${String(d.getDate()).padStart(2,'0')}_${String(d.getHours()).padStart(2,'0')}${String(d.getMinutes()).padStart(2,'0')}`;
}
function downloadText(text, filename) {
  const blob = new Blob([text], { type: 'text/plain;charset=utf-8' });
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = filename;
  a.click();
  setTimeout(() => URL.revokeObjectURL(url), 500);
}

// ====== 模态开关 ======
function openModal(id) {
  document.getElementById(id).classList.add('show');
}
function closeModal(id) {
  document.getElementById(id).classList.remove('show');
}
document.querySelectorAll('.modal-overlay').forEach(o => {
  o.addEventListener('click', e => { if (e.target === o) o.classList.remove('show'); });
});

// ====== 退出 ======
function doLogout() {
  // 安卓/移动端 confirm 可能被拦截，用 try 包裹；fetch 失败也要强制跳转
  try { if (!confirm('确认退出登录？')) return; } catch (e) {}
  try {
    fetch(AUTH_API + '?action=logout', { cache: 'no-store' })
      .then(() => { location.href = 'login.php'; })
      .catch(() => { location.href = 'login.php'; });
    // 兜底：无论 fetch 是否成功，1.5 秒后强制跳登录页
    setTimeout(() => { location.href = 'login.php'; }, 1500);
  } catch (e) {
    location.href = 'login.php';
  }
}

// ====== 游戏中心 / 社区 / 朋友圈视图见 assets/js/social.js ======

// ====== 初始化 ======
document.addEventListener('DOMContentLoaded', () => {
  syncNotificationState(); // 若已授权通知，直接启用
  refreshAvatarCache();    // 拉取最新头像映射，保证对方换头像后可见
  setInterval(refreshAvatarCache, 60000); // 每分钟同步一次头像
  loadProfileData();
  initAvatarMode();
  // 桌面端默认进大厅；手机端先停留在会话列表（微信式一级页）
  const initParams = new URLSearchParams(location.search);
  const lobby = document.querySelector('[data-room="lobby"]');
  const hasDeepLink = !!(initParams.get('room') || initParams.get('join'));
  if (lobby && (window.innerWidth > 880 || (hasDeepLink && !initParams.get('view')))) {
    doEnterRoom('lobby', lobby);
  }
  startPolling();
  if (window.innerWidth > 880) msgInput.focus();
  // 在线心跳（每 60 秒上报一次 + 刷新在线列表）
  heartbeatLoop();
  setInterval(heartbeatLoop, 60000);
  // 临时文件清理：聊天图片/语音 6 小时后自动删除（每 30 分钟扫一次）
  setInterval(() => { try { fetch('api/cleanup.php', { cache: 'no-store' }); } catch (e) {} }, 30 * 60 * 1000);
  // 初始化侧栏好友+通知
  renderSideFriends();
  renderSideNotices();
  // PWA 快捷方式：?new=1 自动打开新建房间
  if (location.search.indexOf('new=1') !== -1) {
    setTimeout(openCreateRoomModal, 600);
  }
  // 登录欢迎通知（仅首次）
  try {
    if (!localStorage.getItem('chatlite_login_notice_shown')) {
      addNotice('欢迎回来 ' + (USER.name || '同学'), '点这里查看「侧栏 → 通知」了解系统消息', 'login');
      localStorage.setItem('chatlite_login_notice_shown', '1');
    }
  } catch (e) {}
  // 首次访问 5 秒后请求通知权限（不打扰用户）
  setTimeout(() => {
    if ('Notification' in window && Notification.permission === 'default') {      const banner = document.createElement('div');
      banner.style.cssText = 'position:fixed;bottom:24px;left:24px;right:24px;z-index:2000;background:var(--glass-bg);backdrop-filter:blur(20px);border:1px solid rgba(255,255,255,.3);border-radius:14px;padding:14px 18px;display:flex;align-items:center;gap:12px;box-shadow:var(--shadow-lg);max-width:480px;margin:0 auto;font-size:13.5px';
      banner.innerHTML = '<span style="flex:1">🔔 开启<strong>桌面通知</strong>，新消息有弹窗提醒（不影响消息内容）</span>' +
        '<button class="btn-sm primary" onclick="requestNotificationPermission();this.parentElement.remove()">开启</button>' +
        '<button class="btn-sm" onclick="this.parentElement.remove()">暂不</button>';
      document.body.appendChild(banner);
    }
  }, 5000);

  // URL 直达（PWA 快捷方式 / 分享链接）：?view=* 由 social.js 统一处理
  try {
    const params = new URLSearchParams(location.search);
    if (params.get('new') === '1') openCreateRoomModal();
    const roomParam = params.get('room');
    if (roomParam) setTimeout(() => switchRoom(roomParam), 300);
    if (params.get('detail') === '1') {
      setTimeout(() => { try { openRoomDetail(); } catch (e) {} }, roomParam ? 1200 : 700);
    }
    const joinRoom = params.get('join');
    if (joinRoom) {
      const joinPwd = params.get('pwd') || '';
      setTimeout(async () => {
        const el = document.querySelector('[data-room="' + joinRoom + '"]');
        if (!el) { toast('分享的房间不存在或已解散'); return; }
        if (joinPwd && el.dataset.locked === '1' && !unlockedRooms.has(joinRoom)) {
          try {
            const r = await fetch(API + '?action=join', {
              method: 'POST', headers: { 'Content-Type': 'application/json' },
              body: JSON.stringify({ room: joinRoom, password: joinPwd })
            });
            const d = await r.json();
            if (!d.error) {
              unlockedRooms.add(joinRoom);
              closeModal('roomPwdModal');
            }
          } catch (e) {}
        }
        switchRoom(joinRoom);
        if (unlockedRooms.has(joinRoom)) openRoomDetail();
      }, 800);
    }
    const dmId = params.get('dm');
    if (dmId) {
      setTimeout(() => { try { openDM(dmId); } catch (e) {} }, 700);
    }
  } catch (e) {}
  // 联机对战：轮询收到的邀请
  setInterval(pollGameInvites, 4000);
  // PWA / 能力异常写入通知中心，桌面和手机上都能看到
  if (!('serviceWorker' in navigator)) {
    try { addNotice('📲 PWA 不可用', '当前浏览器不支持 Service Worker，离线安装与本机通知能力不可用', 'system'); } catch (e) {}
  }
  window.addEventListener('pwa:error', e => {
    try { addNotice('📲 PWA 离线功能异常', 'Service Worker 注册失败：' + ((e.detail && e.detail.message) || '未知错误'), 'system'); } catch (err) {}
  });
});

// ====== 联机对战 ======
let onlineGameId = null;
let onlinePollTimer = null;
let currentInvite = null;

// 打开邀请弹窗（加载好友）
async function openInviteModal() {
  try {
    const r = await fetch('api/friends.php?action=list', { cache: 'no-store' });
    const d = await r.json();
    const friends = d.friends || [];
    const sel = document.getElementById('inviteFriendSel');
    if (!friends.length) {
      sel.innerHTML = '<option value="">你还没有好友，先加好友再对战</option>';
    } else {
      sel.innerHTML = friends.map(f => '<option value="' + f.id + '">' + f.name + '（' + (f.code || f.id) + '）</option>').join('');
    }
  } catch (e) {}
  // 确保邀请类型含「废墟生存联机」
  const typeSel = document.getElementById('inviteTypeSel');
  if (typeSel && !typeSel.querySelector('option[value=survival]')) {
    const opt = document.createElement('option');
    opt.value = 'survival';
    opt.textContent = '废墟生存（联机合作）';
    typeSel.appendChild(opt);
  }
  openModal('inviteModal');
}

async function sendInvite() {
  const to = document.getElementById('inviteFriendSel').value;
  const type = document.getElementById('inviteTypeSel').value;
  if (!to) { toast('请先选择好友'); return; }
  try {
    const r = await fetch('api/game.php?action=invite', {
      method: 'POST', headers: {'Content-Type':'application/json'},
      body: JSON.stringify({ to, type })
    });
    const d = await r.json();
    if (d.error) { toast(d.error); return; }
    closeModal('inviteModal');
    toast('邀请已发送，等待对方同意…');
  } catch (e) { toast('发送失败'); }
}

// 轮询收到的对战邀请
async function pollGameInvites() {
  try {
    const r = await fetch('api/game.php?action=list_invites', { cache: 'no-store' });
    const d = await r.json();
    const invites = d.invites || [];
    if (invites.length && !currentInvite) {
      currentInvite = invites[0];
      const typeName = currentInvite.type === 'chess' ? '国际象棋'
        : currentInvite.type === 'reversi' ? '黑白棋'
        : currentInvite.type === 'survival' ? '废墟生存（联机）'
        : '五子棋';
      const txt = currentInvite.from_name + ' 邀请你玩「' + typeName + '」，是否接受？';
      document.getElementById('inviteInText').textContent = txt;
      openModal('inviteInModal');
      addNotice('⚔️ 对战邀请', txt, 'system');
      // 发送系统桌面通知，点通知直接聚焦并打开邀请
      if ('Notification' in window && Notification.permission === 'granted') {
        try {
          const n = new Notification('⚔️ 游戏邀请', {
            body: txt,
            icon: 'assets/icons/icon-192.png?v=20260822h',
            badge: 'assets/icons/icon-192.png?v=20260822h',
            tag: 'chatlite-invite-' + currentInvite.id,
            requireInteraction: true
          });
          n.onclick = () => {
            try { window.focus(); } catch (e) {}
            if (document.getElementById('inviteInModal')) openModal('inviteInModal');
            n.close();
          };
          setTimeout(() => n.close(), 15000);
        } catch (e) {}
      }
    }
  } catch (e) {}
}

async function acceptInvite() {
  if (!currentInvite) return;
  const inv = currentInvite;
  try {
    const r = await fetch('api/game.php?action=accept', {
      method: 'POST', headers: {'Content-Type':'application/json'},
      body: JSON.stringify({ id: inv.id })
    });
    const d = await r.json();
    if (d.error) { toast(d.error); currentInvite = null; closeModal('inviteInModal'); return; }
    closeModal('inviteInModal');
    currentInvite = null;
    if (inv.type === 'survival') {
      // 旧的「废墟深空生存」已下线，指到新的游戏中心
      toast('废墟生存已下线，去游戏中心玩点别的吧');
      openAppView('games');
    } else {
      openOnlineGame(d.game.id);
      toast('已接受，对局开始！');
    }
  } catch (e) { toast('操作失败'); }
}
async function declineInvite() {
  if (!currentInvite) return;
  try {
    await fetch('api/game.php?action=decline', {
      method: 'POST', headers: {'Content-Type':'application/json'},
      body: JSON.stringify({ id: currentInvite.id })
    });
  } catch (e) {}
  currentInvite = null;
  closeModal('inviteInModal');
  toast('已拒绝邀请');
}

function openOnlineGame(id) {
  onlineGameId = id;
  openModal('onlineGameModal');
  clearInterval(onlinePollTimer);
  onlinePollTimer = setInterval(fetchOnlineGame, 1200);
  fetchOnlineGame();
}
function closeOnlineGame() {
  onlineGameId = null;
  clearInterval(onlinePollTimer);
  closeModal('onlineGameModal');
}
async function resignOnlineGame() {
  if (!onlineGameId) return;
  try {
    await fetch('api/game.php?action=resign', {
      method: 'POST', headers: {'Content-Type':'application/json'},
      body: JSON.stringify({ id: onlineGameId })
    });
    toast('你认输了');
    fetchOnlineGame();
  } catch (e) {}
}

async function fetchOnlineGame() {
  if (!onlineGameId) return;
  try {
    const r = await fetch('api/game.php?action=get&id=' + onlineGameId, { cache: 'no-store' });
    const d = await r.json();
    if (d.error) { toast(d.error); closeOnlineGame(); return; }
    renderOnlineGame(d.game);
  } catch (e) {}
}

// 联机棋盘：chess 用两步选子（选 from → 选 to），其它游戏一步
let _ogSelected = null;

function renderOnlineGame(g) {
  const stage = document.getElementById('ogStage');
  const status = document.getElementById('ogStatus');
  if (!stage || !status) return;
  const isP0 = g.p0 === USER.id;
  const myIdx = isP0 ? 0 : 1;
  const myColor = isP0 ? 'w' : 'b';
  const typeName = g.type === 'chess' ? '国际象棋' : g.type === 'reversi' ? '黑白棋' : '五子棋';
  document.getElementById('ogTitle').textContent = typeName + ' · ' + g.p0_name + ' vs ' + (g.p1_name || '对方');
  if (g.status === 'waiting') { status.textContent = '等待对方同意…'; return; }
  if (g.status !== 'active') { status.textContent = '对局已结束'; return; }
  if (g.winner !== null) {
    if (g.winner === -1) status.textContent = '平局';
    else status.textContent = (g.winner === 0 ? g.p0_name : g.p1_name) + ' 获胜！🎉';
  } else {
    status.textContent = (g.turn === 0 ? g.p0_name : g.p1_name) + ' 回合' + (g.turn === myIdx ? '（轮到你）' : '（等待对方…）');
  }

  const isChess = g.type === 'chess';
  const N = isChess ? 8 : (g.type === 'reversi' ? 8 : 15);
  const size = isChess ? 56 : (g.type === 'reversi' ? 50 : 30);
  const px = N * size;
  // 棋盘类型切换时重置选中
  if (stage.dataset.type !== g.type) {
    stage.dataset.type = g.type;
    _ogSelected = null;
    stage.innerHTML = '<canvas id="ogCanvas" width="' + px + '" height="' + px + '" style="border-radius:10px;cursor:pointer"></canvas>';
  }
  const cv = document.getElementById('ogCanvas');
  if (!cv) return;
  const ctx = cv.getContext('2d');
  ctx.clearRect(0, 0, px, px);
  // 背景
  if (isChess) {
    for (let y = 0; y < 8; y++) for (let x = 0; x < 8; x++) {
      ctx.fillStyle = (y + x) % 2 === 0 ? '#f0d9b5' : '#b58863';
      ctx.fillRect(x * size, y * size, size, size);
    }
  } else {
    ctx.fillStyle = g.type === 'reversi' ? '#14532d' : '#d9b38c';
    ctx.fillRect(0, 0, px, px);
  }
  // 网格线（非国际象棋）
  if (!isChess) {
    ctx.strokeStyle = g.type === 'reversi' ? '#0f172a' : '#8b5e3c';
    ctx.lineWidth = 1;
    for (let i = 0; i < N; i++) {
      ctx.beginPath(); ctx.moveTo(i*size + size/2, size/2); ctx.lineTo(i*size + size/2, px - size/2); ctx.stroke();
      ctx.beginPath(); ctx.moveTo(size/2, i*size + size/2); ctx.lineTo(px - size/2, i*size + size/2); ctx.stroke();
    }
  }
  // 选中高亮
  if (isChess && _ogSelected) {
    ctx.strokeStyle = '#22d3ee'; ctx.lineWidth = 3;
    ctx.strokeRect(_ogSelected.c * size + 2, _ogSelected.r * size + 2, size - 4, size - 4);
  }
  // 棋子
  for (let y = 0; y < N; y++) for (let x = 0; x < N; x++) {
    const v = g.board[y][x];
    if (!v) continue;
    if (isChess) {
      const pieces = {k:'♚',q:'♛',r:'♜',b:'♝',n:'♞',p:'♟'};
      ctx.font = (size * 0.7) + 'px serif';
      ctx.textAlign = 'center';
      ctx.textBaseline = 'middle';
      ctx.fillStyle = v.c === 'w' ? '#ffffff' : '#1e293b';
      ctx.fillText(pieces[v.p], x * size + size/2, y * size + size/2 + 2);
      ctx.strokeStyle = v.c === 'w' ? '#64748b' : '#0f172a';
      ctx.lineWidth = 1;
      ctx.strokeText(pieces[v.p], x * size + size/2, y * size + size/2 + 2);
    } else {
      ctx.beginPath();
      ctx.arc(x*size + size/2, y*size + size/2, size*0.36, 0, Math.PI*2);
      ctx.fillStyle = v === 1 ? '#0f172a' : '#f8fafc';
      ctx.fill();
      ctx.strokeStyle = v === 1 ? '#0f172a' : '#94a3b8';
      ctx.stroke();
    }
  }
  // 点击走子
  cv.onclick = async e => {
    if (g.status !== 'active' || g.winner !== null) return;
    if (g.turn !== myIdx) { toast('还没轮到你'); return; }
    const rect = cv.getBoundingClientRect();
    const x = Math.floor((e.clientX - rect.left) / size);
    const y = Math.floor((e.clientY - rect.top) / size);
    if (x < 0 || x >= N || y < 0 || y >= N) return;
    try {
      let body = { id: onlineGameId };
      if (isChess) {
        const pc = g.board[y][x];
        if (!_ogSelected) {
          // 第一步：选己方棋子
          if (!pc || pc.c !== myColor) { toast('请选己方棋子'); return; }
          _ogSelected = { r: y, c: x };
          renderOnlineGame(g);
          return;
        }
        // 第二步：选目标（如果又点己方另一子，换选择）
        if (pc && pc.c === myColor && (_ogSelected.r !== y || _ogSelected.c !== x)) {
          _ogSelected = { r: y, c: x };
          renderOnlineGame(g);
          return;
        }
        body.from_r = _ogSelected.r; body.from_c = _ogSelected.c;
        body.r = y; body.c = x;
        _ogSelected = null;
      } else {
        body.r = y; body.c = x;
      }
      const r = await fetch('api/game.php?action=move', {
        method: 'POST', headers: {'Content-Type':'application/json'},
        body: JSON.stringify(body)
      });
      const d = await r.json();
      if (d.error) { toast(d.error); return; }
      fetchOnlineGame();
    } catch (e) {}
  };
}

// ====== build g: 文件传输 / 群接龙 / 每日群签到 ======
function formatFileSize(n) {
  n = parseInt(n || 0, 10);
  if (!n || n < 0) return '';
  if (n < 1024) return n + ' B';
  if (n < 1024 * 1024) return (n / 1024).toFixed(1) + ' KB';
  return (n / 1024 / 1024).toFixed(2) + ' MB';
}
function fileIconByName(name) {
  const ext = String(name || '').split('.').pop().toLowerCase();
  if (['pdf'].includes(ext)) return '📕';
  if (['doc', 'docx'].includes(ext)) return '📘';
  if (['xls', 'xlsx', 'csv'].includes(ext)) return '📗';
  if (['ppt', 'pptx'].includes(ext)) return '📙';
  if (['zip', 'rar', '7z', 'tar', 'gz'].includes(ext)) return '🗜️';
  if (['mp3', 'wav', 'm4a', 'ogg', 'flac'].includes(ext)) return '🎵';
  if (['mp4', 'mov', 'mkv', 'avi', 'webm'].includes(ext)) return '🎬';
  if (['txt', 'md', 'log'].includes(ext)) return '📄';
  if (['apk', 'exe', 'msi'].includes(ext)) return '📦';
  return '📎';
}
function fileHtml(m) {
  const url = escapeHtml(m.content || '');
  const name = m.file_name || decodeURIComponent((m.content || '').split('/').pop() || '文件');
  const size = formatFileSize(m.file_size);
  return `<div class="file-card" onclick="event.stopPropagation()">
    <div class="file-ico">${fileIconByName(name)}</div>
    <div class="file-info">
      <div class="file-name" title="${escapeHtml(name)}">${escapeHtml(name)}</div>
      <div class="file-sub">${size || '文件'}</div>
    </div>
    <a class="file-dl" href="${url}" target="_blank" rel="noopener" download="${escapeHtml(name)}" title="下载文件">⬇</a>
  </div>`;
}
async function uploadFile(input) {
  const f = input && input.files && input.files[0];
  if (!f) return;
  if (f.size > 20 * 1024 * 1024) { toast('文件不能超过 20MB'); input.value = ''; return; }
  const fd = new FormData();
  fd.append('file', f);
  toast('正在上传 ' + f.name + ' …');
  try {
    const res = await fetch('api/upload.php?action=file', { method: 'POST', body: fd });
    const d = await res.json();
    if (d.error) { toast(d.error); input.value = ''; return; }
    const r2 = await fetch(API + '?action=send', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ type: 'file', msg: d.url, file_name: d.name, file_size: d.size, room: currentRoom })
    });
    const d2 = await r2.json();
    if (d2.error) { toast(d2.error); input.value = ''; return; }
    input.value = '';
    toast('📎 文件已发送');
    fetchMessages();
  } catch (e) { toast('文件上传失败'); input.value = ''; }
}

function solitaireHtml(m) {
  const s = m.solitaire || {};
  const items = s.items || [];
  const rows = items.length
    ? items.map((it, i) => `<div class="sol-row"><span class="sol-num">${i + 1}.</span><span class="sol-txt">${escapeHtml(it.name || '')}：${escapeHtml(it.text || '')}</span></div>`).join('')
    : '<div class="sol-empty">还没有人接龙，来做第一个吧</div>';
  const mine = items.some(it => it.uid === USER.id);
  return `<div class="sol-card" onclick="event.stopPropagation()">
    <div class="sol-head"><span class="sol-ic">📋</span><span class="sol-title">${escapeHtml(s.title || m.content || '群接龙')}</span></div>
    <div class="sol-list">${rows}</div>
    <div class="sol-foot">
      <span class="sol-count">已接龙 ${items.length} 人</span>
      <button type="button" class="sol-join-btn" onclick="joinSolitaire('${escapeHtml(m.id)}')">${mine ? '✏️ 修改我的接龙' : '✍️ 我要接龙'}</button>
    </div>
  </div>`;
}
function openSolitaireModal() {
  openModal('solitaireModal');
  setTimeout(() => { try { $('solTitle').focus(); } catch (e) {} }, 80);
}
async function sendSolitaire() {
  const title = ($('solTitle').value || '').trim();
  const first = ($('solContent').value || '').trim();
  if (!title) { toast('请填写接龙标题'); return; }
  try {
    const res = await fetch(API + '?action=send', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ type: 'solitaire', room: currentRoom, sol_title: title, sol_content: first })
    });
    const d = await res.json();
    if (d.error) { toast(d.error); return; }
    closeModal('solitaireModal');
    $('solTitle').value = ''; $('solContent').value = '';
    toast('📋 接龙已发布');
    fetchMessages();
  } catch (e) { toast('发布接龙失败'); }
}
async function joinSolitaire(id) {
  const row = document.getElementById('m_' + id);
  const cur = row && row._msg && row._msg.solitaire;
  const myItem = cur && (cur.items || []).find(it => it.uid === USER.id);
  const text = prompt('填写接龙内容（例如：张三 2 人参加）', myItem ? (myItem.text || '') : ((USER.name || '') + ' 参加'));
  if (text === null) return;
  const t = String(text).trim();
  if (!t) { toast('接龙内容不能为空'); return; }
  try {
    const res = await fetch(API + '?action=solitaire_join', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ id, text: t })
    });
    const d = await res.json();
    if (d.error) { toast(d.error); return; }
    if (row && row._msg) {
      row._msg.solitaire = d.solitaire;
      const b = row.querySelector('.msg-bubble');
      if (b) b.innerHTML = solitaireHtml(row._msg);
    }
    toast('📋 接龙成功');
  } catch (e) { toast('接龙失败'); }
}

function renderCheckinList(list) {
  const box = document.getElementById('checkinList');
  if (!box) return;
  if (!list || !list.length) { box.innerHTML = '<div class="checkin-empty">今天还没有人签到</div>'; return; }
  box.innerHTML = list.map((u, i) => `<div class="checkin-item"><span class="checkin-rank">${i === 0 ? '👑' : (i + 1)}</span><span class="checkin-name">${escapeHtml(u.name || '')}</span><span class="checkin-days">🔥 连续 ${parseInt(u.streak || 1, 10)} 天</span></div>`).join('');
}
function openCheckinModal() {
  const n = document.getElementById('checkinRoomName');
  if (n) n.textContent = (currentRoomData && currentRoomData.name) ? currentRoomData.name : currentRoom;
  const st = document.getElementById('checkinMyStreak'); if (st) st.textContent = '点击下方按钮完成今日签到';
  const l = document.getElementById('checkinList'); if (l) l.innerHTML = '<div class="checkin-empty">今日签到记录将在这里显示</div>';
  const btn = document.getElementById('checkinBtn');
  if (btn) { btn.disabled = false; btn.textContent = '✅ 立即签到'; }
  openModal('checkinModal');
}
async function doCheckin() {
  const btn = document.getElementById('checkinBtn');
  if (btn) { btn.disabled = true; btn.textContent = '签到中…'; }
  try {
    const res = await fetch(API + '?action=checkin', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ room: currentRoom })
    });
    const d = await res.json();
    if (d.error) {
      toast(d.error);
      if (btn) { btn.disabled = false; btn.textContent = '✅ 立即签到'; }
      return;
    }
    renderCheckinList(d.today || []);
    if (d.already) {
      document.getElementById('checkinMyStreak').textContent = '今天已经签过啦 · 已连续签到 ' + d.streak + ' 天 · 累计 ' + d.total + ' 天';
      if (btn) { btn.disabled = true; btn.textContent = '今日已签到 ✓'; }
      toast('今天已经签到过了');
    } else {
      document.getElementById('checkinMyStreak').textContent = '🎉 签到成功！已连续签到 ' + d.streak + ' 天 · 累计 ' + d.total + ' 天';
      if (btn) { btn.disabled = true; btn.textContent = '今日已签到 ✓'; }
      toast('📅 签到成功，已连续 ' + d.streak + ' 天');
      fetchMessages();
    }
  } catch (e) {
    toast('签到失败');
    if (btn) { btn.disabled = false; btn.textContent = '✅ 立即签到'; }
  }
}

// ====== build h: 群待办 / 应用锁 / 截屏提醒 ======
function todoStripHtml(m) {
  if (!m || !m.todo) return '';
  const done = m.todo.done || [];
  const mine = done.some(d => d.uid === USER.id);
  const names = done.length ? done.map(d => escapeHtml(d.name || '成员')).join('、') : '还没有人完成';
  return `<div class="todo-strip" onclick="event.stopPropagation()">
    <div class="todo-strip-head"><span class="todo-tag">✅ 群待办</span><span class="todo-strip-cnt">${done.length} 人已完成</span></div>
    <div class="todo-strip-names">${names}</div>
    <button type="button" class="todo-done-btn${mine ? ' done' : ''}" onclick="toggleTodoDone('${escapeHtml(m.id)}')">${mine ? '✓ 已完成（点击取消）' : '✔ 标记完成'}</button>
  </div>`;
}
async function toggleTodo(m) {
  if (!m) return;
  const on = !m.todo;
  try {
    const res = await fetch(API + '?action=todo_set', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ id: m.id, on })
    });
    const d = await res.json();
    if (d.error) { toast(d.error); return; }
    const row = document.getElementById('m_' + m.id);
    if (row && row._msg) {
      if (d.todo) row._msg.todo = d.todo; else delete row._msg.todo;
      updateMessageDynamic(row._msg);
    }
    toast(on ? '✅ 已设为群待办' : '已取消群待办');
  } catch (e) { toast('操作失败'); }
}
async function toggleTodoDone(id) {
  try {
    const res = await fetch(API + '?action=todo_done', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ id })
    });
    const d = await res.json();
    if (d.error) { toast(d.error); return; }
    const row = document.getElementById('m_' + id);
    if (row && row._msg) {
      row._msg.todo = d.todo;
      updateMessageDynamic(row._msg);
    }
    const mine = (d.todo && d.todo.done || []).some(x => x.uid === USER.id);
    toast(mine ? '✅ 已标记完成' : '已取消完成标记');
  } catch (e) { toast('操作失败'); }
}

// ====== 应用锁（设备锁） ======
function hashPin(pin, salt) {
  let h = 5381 >>> 0;
  const s = salt + ':' + pin;
  for (let i = 0; i < s.length; i++) h = (((h << 5) + h) ^ s.charCodeAt(i)) >>> 0;
  return h.toString(16);
}
function getAppLock() {
  try { return JSON.parse(localStorage.getItem('cl_app_lock') || 'null'); } catch (e) { return null; }
}
function updateAppLockUI() {
  const lk = getAppLock();
  const tg = document.getElementById('toggle-applock');
  if (tg) tg.classList.toggle('on', !!lk);
  const sub = document.getElementById('appLockSub');
  if (sub) sub.textContent = lk ? '已开启 · 打开 ChatLite 需输入 PIN 解锁' : '设置 PIN 后打开 ChatLite 需验证';
}
function openAppLockModal() {
  const lk = getAppLock();
  const inp = document.getElementById('appLockNewPin');
  if (inp) inp.value = '';
  const rm = document.getElementById('appLockRemoveBtn');
  if (rm) rm.style.display = lk ? '' : 'none';
  const hint = document.getElementById('appLockStateHint');
  if (hint) hint.textContent = lk ? '应用锁已开启，输入新的 4~6 位数字 PIN 可修改，或点击“关闭应用锁”停用。' : '设置 4~6 位数字 PIN，之后每次打开 ChatLite 都需要输入解锁（仅本设备生效）。';
  openModal('appLockModal');
  setTimeout(() => { try { if (inp) inp.focus(); } catch (e) {} }, 80);
}
function saveAppLockPin() {
  const inp = document.getElementById('appLockNewPin');
  const pin = (inp && inp.value || '').replace(/\D/g, '');
  if (!/^\d{4,6}$/.test(pin)) { toast('PIN 需为 4~6 位数字'); return; }
  const salt = String(Math.floor(Math.random() * 1e9));
  try { localStorage.setItem('cl_app_lock', JSON.stringify({ salt, hash: hashPin(pin, salt) })); } catch (e) {}
  try { sessionStorage.setItem('cl_unlocked', '1'); } catch (e) {}
  updateAppLockUI();
  closeModal('appLockModal');
  toast('🔒 应用锁已开启');
}
function removeAppLock() {
  try { localStorage.removeItem('cl_app_lock'); } catch (e) {}
  try { sessionStorage.removeItem('cl_unlocked'); } catch (e) {}
  updateAppLockUI();
  closeModal('appLockModal');
  toast('应用锁已关闭');
}
function verifyAppLock() {
  const inp = document.getElementById('appLockInput');
  const err = document.getElementById('appLockErr');
  const pin = (inp && inp.value || '').replace(/\D/g, '');
  const lk = getAppLock();
  if (!lk) { hideAppLock(); return; }
  if (pin && hashPin(pin, lk.salt) === lk.hash) {
    try { sessionStorage.setItem('cl_unlocked', '1'); } catch (e) {}
    hideAppLock();
    toast('已解锁');
  } else {
    if (err) err.textContent = 'PIN 不正确，请重试';
    if (inp) { inp.value = ''; inp.focus(); }
  }
}
function hideAppLock() {
  const ov = document.getElementById('appLockOverlay');
  if (ov) ov.style.display = 'none';
  const inp = document.getElementById('appLockInput');
  if (inp) inp.value = '';
  const err = document.getElementById('appLockErr');
  if (err) err.textContent = '';
}
function showAppLockIfNeeded() {
  const lk = getAppLock();
  if (!lk) { hideAppLock(); return; }
  let unlocked = false;
  try { unlocked = sessionStorage.getItem('cl_unlocked') === '1'; } catch (e) {}
  if (unlocked) { hideAppLock(); return; }
  const ov = document.getElementById('appLockOverlay');
  if (ov) ov.style.display = 'flex';
  setTimeout(() => { try { const inp = document.getElementById('appLockInput'); if (inp) inp.focus(); } catch (e) {} }, 100);
}

// ====== 截屏提醒（QQ / 钉钉隐私保护） ======
let _ssLastSent = 0;
async function notifyScreenshot() {
  const now = Date.now();
  if (now - _ssLastSent < 5000) return;
  if (!currentRoom || !USER || !USER.id) return;
  _ssLastSent = now;
  try {
    const res = await fetch(API + '?action=screenshot', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ room: currentRoom })
    });
    const d = await res.json();
    if (d.success) { toast('👀 已发出截屏提醒'); fetchMessages(); }
  } catch (e) {}
}
document.addEventListener('DOMContentLoaded', () => {
  try { updateAppLockUI(); showAppLockIfNeeded(); } catch (e) {}
  document.addEventListener('keyup', (e) => {
    if (e.key === 'PrintScreen') { notifyScreenshot(); }
  });
  document.addEventListener('keydown', (e) => {
    if ((e.ctrlKey || e.metaKey) && e.shiftKey && (e.key === 'S' || e.key === 's')) {
      setTimeout(() => { try { notifyScreenshot(); } catch (err) {} }, 500);
    }
  });
});

// ====== build i: 群文件 / 关键词提醒 / 重新编辑 ======
function reeditToInput(text) {
  const inp = document.getElementById('msgInput');
  if (!inp || !text) return;
  inp.value = text;
  inp.focus();
  try { inp.dispatchEvent(new Event('input', { bubbles: true })); } catch (e) {}
  toast('📝 已放回输入框，可修改后重新发送');
}

function getKeywords() {
  try {
    const a = JSON.parse(localStorage.getItem('cl_keywords') || '[]');
    return Array.isArray(a) ? a.filter(Boolean) : [];
  } catch (e) { return []; }
}
function updateKeywordUI() {
  const kws = getKeywords();
  const tg = document.getElementById('toggle-keyword');
  if (tg) tg.classList.toggle('on', kws.length > 0);
  const sub = document.getElementById('keywordSub');
  if (sub) sub.textContent = kws.length ? ('已开启 · 当前关键词：' + kws.join('、')) : '命中关键词时即使免打扰也会提醒';
}
function openKeywordModal() {
  const inp = document.getElementById('keywordInput');
  if (inp) inp.value = getKeywords().join(', ');
  openModal('keywordModal');
  setTimeout(() => { try { if (inp) inp.focus(); } catch (e) {} }, 80);
}
function saveKeywords() {
  const raw = (document.getElementById('keywordInput').value || '');
  const list = raw.split(/[,，\s]+/).map(x => x.trim()).filter(Boolean).slice(0, 30);
  try { localStorage.setItem('cl_keywords', JSON.stringify(list)); } catch (e) {}
  updateKeywordUI();
  closeModal('keywordModal');
  toast(list.length ? ('🔑 已保存 ' + list.length + ' 个关键词') : '已关闭关键词提醒');
}
function checkKeywordAlert(newOnes) {
  const kws = getKeywords();
  if (!kws.length) return;
  let hitMsg = null, hitKw = '';
  for (const m of newOnes) {
    if (!m || m.type === 'system' || m.type === 'poke') continue;
    const txt = String(m.content || '').toLowerCase();
    if (!txt) continue;
    for (const kw of kws) {
      if (txt.indexOf(String(kw).toLowerCase()) !== -1) { hitMsg = m; hitKw = kw; break; }
    }
    if (hitMsg) break;
  }
  if (!hitMsg) return;
  const preview = String(hitMsg.content || '').slice(0, 60);
  showSystemNotify('🔑 关键词提醒：' + hitKw, (hitMsg.name || '') + '：' + preview);
  toast('🔑 命中关键词「' + hitKw + '」：' + preview.slice(0, 30));
  try { addNotice('🔑 关键词提醒 · ' + hitKw, (hitMsg.name || '') + '：' + preview, 'keyword'); } catch (e) {}
}

async function openRoomFiles() {
  try { closeModal('roomDetailModal'); } catch (e) {}
  const list = document.getElementById('roomFilesList');
  const cnt = document.getElementById('roomFilesCount');
  if (list) list.innerHTML = '<div class="room-files-empty">加载中…</div>';
  if (cnt) cnt.textContent = '…';
  openModal('roomFilesModal');
  try {
    const res = await fetch(API + '?action=files&room=' + encodeURIComponent(currentRoom), { cache: 'no-store' });
    const d = await res.json();
    if (d.error) { if (list) list.innerHTML = '<div class="room-files-empty">' + escapeHtml(d.error) + '</div>'; return; }
    const files = d.files || [];
    if (cnt) cnt.textContent = files.length;
    if (!files.length) { if (list) list.innerHTML = '<div class="room-files-empty">这个房间还没有文件<br><span>在输入框点 📎 附件按钮即可上传文件</span></div>'; return; }
    if (list) list.innerHTML = files.map(f => {
      const name = f.name || '文件';
      return `<div class="room-file-item">
        <div class="file-ico">${fileIconByName(name)}</div>
        <div class="file-info">
          <div class="file-name" title="${escapeHtml(name)}">${escapeHtml(name)}</div>
          <div class="file-sub">${formatFileSize(f.size) || '文件'} · ${escapeHtml(f.user_name || '成员')} · ${escapeHtml((f.time || '').slice(5, 16))}</div>
        </div>
        <a class="file-dl" href="${escapeHtml(f.url)}" target="_blank" rel="noopener" download="${escapeHtml(name)}" title="下载文件">⬇</a>
      </div>`;
    }).join('');
  } catch (e) {
    if (list) list.innerHTML = '<div class="room-files-empty">加载群文件失败</div>';
  }
}
document.addEventListener('DOMContentLoaded', () => {
  try { updateKeywordUI(); } catch (e) {}
});

// ====== build k: 手机端「⋯」更多功能面板 ======
function closeComposerMore() {
  const p = document.getElementById('composerSecondary');
  const b = document.getElementById('composerMoreBtn');
  if (p) p.classList.remove('open');
  if (b) b.classList.remove('active');
}
function toggleComposerMore(ev) {
  if (ev) ev.stopPropagation();
  const p = document.getElementById('composerSecondary');
  const b = document.getElementById('composerMoreBtn');
  if (!p) return;
  const open = !p.classList.contains('open');
  p.classList.toggle('open', open);
  if (b) b.classList.toggle('active', open);
}
document.addEventListener('click', (e) => {
  const p = document.getElementById('composerSecondary');
  if (!p || !p.classList.contains('open')) return;
  const b = document.getElementById('composerMoreBtn');
  if (b && b.contains(e.target)) return;
  if (p.contains(e.target)) { setTimeout(closeComposerMore, 0); return; }
  closeComposerMore();
});
document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closeComposerMore(); });

// ====== build l: ChatLite 顶栏下拉菜单 ======
function closeServerMenu() {
  const m = document.getElementById('serverMenu');
  const h = document.getElementById('serverHead');
  if (m) m.hidden = true;
  if (h) h.classList.remove('menu-open');
}
function toggleServerMenu(ev) {
  if (ev) ev.stopPropagation();
  const m = document.getElementById('serverMenu');
  const h = document.getElementById('serverHead');
  if (!m) return;
  const willOpen = m.hidden;
  m.hidden = !willOpen;
  if (h) h.classList.toggle('menu-open', willOpen);
}
function serverMenuAction(action) {
  closeServerMenu();
  try {
    if (action === 'invite') { if (typeof sidebarCopyInvite === 'function') sidebarCopyInvite(); }
    else if (action === 'favorites') { if (typeof openAppView === 'function') openAppView('favorites'); }
    else if (action === 'servers') { if (typeof openAppView === 'function') openAppView('servers'); }
    else if (action === 'api') { if (typeof openAppView === 'function') openAppView('api'); }
    else if (action === 'roomSettings') { if (typeof sidebarOpenRoomSettings === 'function') sidebarOpenRoomSettings(); }
    else if (action === 'theme') { if (typeof cycleTheme === 'function') cycleTheme(); }
    else if (action === 'refresh') { if (typeof sidebarRefresh === 'function') sidebarRefresh(true); if (typeof window.toast === 'function') window.toast('侧栏已刷新'); }
    else if (action === 'chat') { if (typeof closeAppView === 'function') closeAppView(); }
  } catch (e) {}
}
document.addEventListener('click', (e) => {
  const m = document.getElementById('serverMenu');
  if (!m || m.hidden) return;
  const h = document.getElementById('serverHead');
  if (h && h.contains(e.target)) return;
  closeServerMenu();
});
document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closeServerMenu(); });

// ====== build n: 手机端头部「⋯」更多功能菜单 ======
function closeHeaderMore() {
  const m = document.getElementById('headerMoreMenu');
  const b = document.getElementById('headerMoreBtn');
  if (m) m.hidden = true;
  if (b) b.classList.remove('active');
}
function toggleHeaderMore(ev) {
  if (ev) ev.stopPropagation();
  const m = document.getElementById('headerMoreMenu');
  const b = document.getElementById('headerMoreBtn');
  if (!m) return;
  const willOpen = m.hidden;
  // 打开时只显示当前被手机端 CSS 隐藏掉的头部功能
  if (willOpen) {
    m.querySelectorAll('.hmm-item').forEach(it => {
      const o = it._orig;
      it.style.display = (o && getComputedStyle(o).display === 'none') ? '' : 'none';
    });
  }
  m.hidden = !willOpen;
  if (b) b.classList.toggle('active', willOpen);
}
function initHeaderMore() {
  const acts = document.querySelector('.room-actions');
  if (!acts || document.getElementById('headerMoreBtn')) return;
  const btn = document.createElement('button');
  btn.type = 'button';
  btn.className = 'icon-btn head-more-btn';
  btn.id = 'headerMoreBtn';
  btn.title = '更多功能';
  btn.textContent = '⋯';
  btn.addEventListener('click', toggleHeaderMore);
  const menu = document.createElement('div');
  menu.className = 'header-more-menu';
  menu.id = 'headerMoreMenu';
  menu.hidden = true;
  menu.addEventListener('click', e => e.stopPropagation());
  acts.querySelectorAll(':scope > .icon-btn').forEach(o => {
    if (o === btn) return;
    const t = o.getAttribute('title') || '';
    if (!t) return;
    const item = document.createElement('button');
    item.type = 'button';
    item.className = 'hmm-item';
    const ic = o.querySelector('svg');
    if (ic) { const c = ic.cloneNode(true); c.removeAttribute('width'); c.removeAttribute('height'); item.appendChild(c); }
    const sp = document.createElement('span');
    sp.textContent = t;
    item.appendChild(sp);
    item._orig = o;
    item.addEventListener('click', e => {
      e.stopPropagation();
      closeHeaderMore();
      o.click();
    });
    menu.appendChild(item);
  });
  acts.appendChild(btn);
  acts.appendChild(menu);
}
document.addEventListener('DOMContentLoaded', initHeaderMore);
document.addEventListener('click', (e) => {
  const m = document.getElementById('headerMoreMenu');
  if (!m || m.hidden) return;
  const b = document.getElementById('headerMoreBtn');
  if (b && b.contains(e.target)) return;
  closeHeaderMore();
});
document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closeHeaderMore(); });
