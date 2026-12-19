/* ChatLite · 侧栏增强（纯前端 + api/sidebar.php）
 * - 房间：最新消息预览、真实未读、时间、置顶/取消置顶、折叠分组
 * - 好友 · 私信：在线状态、私信预览、未读、点击直达私聊
 * - 顶部概览：在线人数 / 频道数 / 快速换主题 / 刷新
 * - 搜索：同时过滤频道与好友
 */
(function () {
  'use strict';

  let sbData = { rooms: [], friends: [], online_count: 0 };
  let sbPinned = [];
  let sbCats = {};
  let sbLoading = false;
  let sbTimer = null;

  try { sbPinned = JSON.parse(localStorage.getItem('cl_pinned_rooms') || '[]'); } catch (e) { sbPinned = []; }
  if (!Array.isArray(sbPinned)) sbPinned = [];
  try { sbCats = JSON.parse(localStorage.getItem('cl_side_cats') || '{}'); } catch (e) { sbCats = {}; }

  function sbEsc(s) {
    return String(s == null ? '' : s)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  }
  function sbAvatarSrc(name) {
    if (!name) return '';
    return String(name).indexOf('preset_') === 0 ? 'assets/avatars/' + name : 'uploads/avatars/' + name;
  }
  function sbCurrentRoom() {
    try { return (typeof currentRoom !== 'undefined' && currentRoom) ? currentRoom : 'lobby'; } catch (e) { return 'lobby'; }
  }
  function sbTime(ts) {
    ts = parseInt(ts || 0, 10);
    if (!ts) return '';
    const d = new Date(ts * 1000);
    const now = new Date();
    const day0 = new Date(now.getFullYear(), now.getMonth(), now.getDate()).getTime() / 1000;
    const hm = String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0');
    if (ts >= day0) return hm;
    if (ts >= day0 - 86400) return '昨天';
    return (d.getMonth() + 1) + '/' + d.getDate();
  }
  function sbPreviewOf(last) {
    if (!last) return '';
    return (last.name ? last.name + '：' : '') + (last.preview || '');
  }
  function sbToast(msg) {
    if (typeof window.toast === 'function') window.toast(msg);
  }
  function sbBadge(n) {
    const v = parseInt(n || 0, 10);
    if (!v) return '';
    return '<span class="room-badge">' + (v > 99 ? '99+' : v) + '</span>';
  }

  /* ---------- 渲染房间 ---------- */
  function sbRoomItem(r, pinned) {
    const active = sbCurrentRoom() === r.id;
    const locked = !!r.locked;
    const last = r.last;
    const preview = last ? sbPreviewOf(last) : (r.desc ? r.desc : '还没有消息，来说第一句');
    const right = (r.unread > 0 && !active) ? sbBadge(r.unread) : '<span class="room-time">' + sbEsc(last ? sbTime(last.timestamp) : '') + '</span>';
    const gear = (r.id === 'lobby' || r.owner_id)
      ? '<button type="button" class="room-settings-btn" onclick="event.stopPropagation();location.href=\'room_settings.php?room=' + encodeURIComponent(r.id) + '\'" title="房间设置">⚙</button>'
      : '';
    const searchText = (r.name || '') + ' ' + (preview || '') + ' ' + (r.desc || '');
    return '<div class="room-item rich' + (active ? ' active' : '') + (pinned ? ' pinned' : '') + '"' +
      ' data-room="' + sbEsc(r.id) + '" data-locked="' + (locked ? '1' : '0') + '"' +
      ' data-name="' + sbEsc(r.name) + '" data-desc="' + sbEsc(r.desc || '') + '"' +
      ' data-owner-name="' + sbEsc(r.owner_name || '') + '" data-owner-id="' + sbEsc(r.owner_id || '') + '"' +
      ' data-preview="' + sbEsc(searchText) + '"' +
      ' onclick="switchRoom(\'' + sbEsc(r.id) + '\')">' +
        '<div class="room-body">' +
          '<div class="room-name-row">' +
            '<span class="room-hash">' + (locked ? '🔒' : '#') + '</span>' +
            '<span class="room-name">' + sbEsc(r.name) + '</span>' +
            right +
          '</div>' +
          '<div class="room-preview">' + sbEsc(preview) + '</div>' +
        '</div>' +
        '<button type="button" class="room-pin-btn' + (pinned ? ' on' : '') + '" onclick="event.stopPropagation();togglePinRoom(\'' + sbEsc(r.id) + '\')" title="' + (pinned ? '取消置顶' : '置顶频道') + '">' + (pinned ? '★' : '☆') + '</button>' +
        gear +
      '</div>';
  }

  function sbRenderRooms() {
    const cur = sbCurrentRoom();
    const rooms = sbData.rooms || [];
    const pinnedRooms = rooms.filter(r => sbPinned.indexOf(r.id) >= 0);
    const normalRooms = rooms.filter(r => sbPinned.indexOf(r.id) < 0);

    const pinSec = document.getElementById('pinSection');
    const pinList = document.getElementById('pinRoomList');
    if (pinSec && pinList) {
      pinSec.hidden = pinnedRooms.length === 0;
      pinList.innerHTML = pinnedRooms.map(r => sbRoomItem(r, true)).join('');
    }
    const list = document.getElementById('roomList');
    if (list) {
      if (normalRooms.length) list.innerHTML = normalRooms.map(r => sbRoomItem(r, false)).join('');
      else if (rooms.length) list.innerHTML = '<div class="side-empty">全部频道都已置顶</div>';
      else list.innerHTML = '<div class="side-empty">还没有频道，点右上角 ＋ 新建</div>';
    }
    const pc = document.getElementById('pinCount');
    if (pc) pc.textContent = pinnedRooms.length;
    const rc = document.getElementById('roomCatCount');
    if (rc) rc.textContent = normalRooms.length;
    const total = document.getElementById('roomCount');
    if (total) total.textContent = rooms.length;
    const src = document.getElementById('sideRoomCount');
    if (src) src.textContent = rooms.length;
    void cur;
  }

  /* ---------- 渲染好友 · 私信 ---------- */
  function sbFriendItem(f) {
    const active = sbCurrentRoom() === f.dm_room;
    const av = f.avatar
      ? '<img src="' + sbEsc(sbAvatarSrc(f.avatar)) + '" alt="">'
      : '<span>' + sbEsc((f.name || '?').charAt(0).toUpperCase()) + '</span>';
    const last = f.last;
    const preview = last ? sbPreviewOf(last) : (f.online ? '在线，打个招呼吧' : '离线');
    const right = (f.unread > 0 && !active)
      ? sbBadge(f.unread)
      : '<span class="room-time">' + sbEsc(last ? sbTime(last.timestamp) : '') + '</span>';
    const searchText = (f.name || '') + ' ' + (f.code || '') + ' ' + (preview || '');
    return '<div class="room-item rich side-friend' + (active ? ' active' : '') + '"' +
      ' data-friend-id="' + sbEsc(f.id) + '" data-dm-room="' + sbEsc(f.dm_room) + '" data-name="' + sbEsc(f.name) + '"' +
      ' data-search="' + sbEsc(searchText) + '"' +
      ' onclick="sidebarOpenDM(\'' + sbEsc(f.id) + '\')">' +
        '<div class="friend-av">' + av + '<span class="presence-dot' + (f.online ? ' on' : '') + '"></span></div>' +
        '<div class="room-body">' +
          '<div class="room-name-row">' +
            '<span class="room-name">' + sbEsc(f.name || '好友') + '</span>' +
            right +
          '</div>' +
          '<div class="room-preview">' + sbEsc(preview) + '</div>' +
        '</div>' +
        '<button type="button" class="room-pin-btn friend-more" onclick="event.stopPropagation();if(typeof openProfileCard===\'function\')openProfileCard(\'' + sbEsc(f.id) + '\',event)" title="查看资料">⋯</button>' +
      '</div>';
  }

  function sbRenderFriends() {
    const wrap = document.getElementById('sideFriendsList');
    const friends = sbData.friends || [];
    const fc = document.getElementById('friendCatCount');
    if (fc) fc.textContent = friends.length;
    if (!wrap) return;
    if (!friends.length) {
      wrap.innerHTML = '<div class="side-empty">还没有好友<br><button type="button" class="side-link" onclick="openAppView(\'contacts\')">去通讯录添加 →</button></div>';
      return;
    }
    wrap.innerHTML = friends.map(sbFriendItem).join('');
  }

  function sbRenderOverview() {
    const oc = document.getElementById('sideOnlineCount');
    if (oc) oc.textContent = parseInt(sbData.online_count || 0, 10);
    const src = document.getElementById('sideRoomCount');
    if (src) src.textContent = (sbData.rooms || []).length;
  }

  /* ---------- 分组折叠 ---------- */
  function sbApplyCats() {
    const map = { pinned: 'pinSection', rooms: 'roomsSection', friends: 'friendsSection' };
    Object.keys(map).forEach(k => {
      const el = document.getElementById(map[k]);
      if (el) el.classList.toggle('collapsed', !!sbCats[k]);
    });
  }
  function toggleSideCat(cat) {
    sbCats[cat] = !sbCats[cat];
    try { localStorage.setItem('cl_side_cats', JSON.stringify(sbCats)); } catch (e) {}
    sbApplyCats();
  }

  /* ---------- 搜索过滤 ---------- */
  function sbApplySearch() {
    const input = document.getElementById('roomSearch');
    const q = (input && input.value ? input.value : '').trim().toLowerCase();
    const clear = document.getElementById('roomSearchClear');
    if (clear) clear.style.display = q ? 'flex' : 'none';

    let shown = 0;
    ['pinRoomList', 'roomList'].forEach(id => {
      const list = document.getElementById(id);
      if (!list) return;
      list.querySelectorAll('.room-item').forEach(el => {
        const hay = ((el.dataset.name || '') + ' ' + (el.dataset.preview || '') + ' ' + (el.dataset.desc || '')).toLowerCase();
        const ok = !q || hay.indexOf(q) >= 0;
        el.style.display = ok ? '' : 'none';
        if (ok) shown++;
      });
    });
    const fwrap = document.getElementById('sideFriendsList');
    if (fwrap) {
      fwrap.querySelectorAll('.side-friend').forEach(el => {
        const ok = !q || (el.dataset.search || '').toLowerCase().indexOf(q) >= 0;
        el.style.display = ok ? '' : 'none';
        if (ok) shown++;
      });
    }
    ['pinSection', 'roomsSection', 'friendsSection'].forEach(id => {
      const sec = document.getElementById(id);
      if (!sec) return;
      if (id === 'pinSection' && sec.hidden) { sec.classList.remove('search-empty', 'search-open'); return; }
      const items = sec.querySelectorAll('.room-item');
      const any = Array.prototype.some.call(items, el => el.style.display !== 'none');
      sec.classList.toggle('search-empty', !!q && !any);
      sec.classList.toggle('search-open', !!q);
    });
    let noRes = document.getElementById('sideNoResult');
    if (q && shown === 0) {
      if (!noRes) {
        noRes = document.createElement('div');
        noRes.id = 'sideNoResult';
        noRes.className = 'side-empty';
        const pane = document.getElementById('pane-rooms');
        if (pane) pane.appendChild(noRes);
      }
      noRes.textContent = '没有找到与「' + q + '」相关的频道或好友';
      noRes.style.display = '';
    } else if (noRes) {
      noRes.style.display = 'none';
    }
  }
  function sidebarClearSearch() {
    const input = document.getElementById('roomSearch');
    if (input) { input.value = ''; input.focus(); }
    sbApplySearch();
  }

  /* ---------- 置顶 / 私信 / 邀请 / 刷新 ---------- */
  function togglePinRoom(id) {
    const i = sbPinned.indexOf(id);
    if (i >= 0) sbPinned.splice(i, 1); else sbPinned.unshift(id);
    try { localStorage.setItem('cl_pinned_rooms', JSON.stringify(sbPinned)); } catch (e) {}
    sbRenderRooms();
    sbApplySearch();
    sbToast(i >= 0 ? '已取消置顶' : '已置顶该频道');
  }
  function sidebarOpenDM(id) {
    if (typeof window.openDM !== 'function') return;
    window.openDM(id);
    let dmRoom = '';
    try {
      const pair = [USER.id, id].sort();
      dmRoom = 'dm_' + pair[0] + '_' + pair[1];
    } catch (e) {}
    sidebarOnRoomEnter(dmRoom);
  }
  function sidebarCopyInvite() {
    const rid = sbCurrentRoom();
    const base = location.origin + location.pathname;
    const url = rid.indexOf('dm_') === 0 ? base : (base + '?room=' + encodeURIComponent(rid));
    if (navigator.share && window.innerWidth <= 880) {
      navigator.share({ title: 'ChatLite 邀请', text: '来 ChatLite 找我聊天：', url: url }).catch(() => {});
      return;
    }
    if (typeof window.copyText === 'function') window.copyText(url);
    else sbToast('邀请链接：' + url);
  }
  function sidebarOpenRoomSettings() {
    const rid = sbCurrentRoom();
    const target = rid.indexOf('dm_') === 0 ? 'lobby' : rid;
    window.open('room_settings.php?room=' + encodeURIComponent(target), '_blank', 'noopener');
  }
  function sidebarOnRoomEnter(roomId) {
    if (!roomId) return;
    (sbData.rooms || []).forEach(r => { if (r.id === roomId) r.unread = 0; });
    (sbData.friends || []).forEach(f => { if (f.dm_room === roomId) f.unread = 0; });
    sbRenderRooms();
    sbRenderFriends();
    sbApplyCats();
    sbApplySearch();
    // 等服务端 handle_read 落盘后再拉一次最新数据
    setTimeout(sbRefresh, 1800);
  }
  function sbRenderAll() {
    sbRenderOverview();
    sbRenderRooms();
    sbRenderFriends();
    sbApplyCats();
    sbApplySearch();
  }
  async function sbRefresh(manual) {
    if (sbLoading) return;
    sbLoading = true;
    const ov = document.getElementById('sideOverview');
    if (ov) ov.classList.add('refreshing');
    try {
      const r = await fetch('api/sidebar.php', { cache: 'no-store', credentials: 'same-origin' });
      const d = await r.json();
      if (d && d.rooms) {
        sbData = d;
        sbRenderAll();
        if (manual === true) sbToast('侧栏已刷新');
      } else if (manual === true) {
        sbToast('刷新失败：' + ((d && d.error) || '返回异常'));
      }
    } catch (e) {
      if (manual === true) sbToast('刷新失败，请检查网络');
    } finally {
      sbLoading = false;
      if (ov) setTimeout(() => ov.classList.remove('refreshing'), 350);
    }
  }

  /* ---------- 初始化 ---------- */
  function sbInit() {
    if (!document.getElementById('pane-rooms')) return;
    const input = document.getElementById('roomSearch');
    if (input) input.addEventListener('input', sbApplySearch);
    sidebarRefresh().catch(() => {});
    sbTimer = setInterval(() => { if (document.visibilityState !== 'hidden') sbRefresh(); }, 15000);
    document.addEventListener('visibilitychange', () => {
      if (document.visibilityState === 'visible') sbRefresh();
    });
    // 旧版 chat.js 的搜索监听只按名字过滤，这里在它之后重新计算一次，保证预览/好友也能搜到
    if (input) input.addEventListener('input', () => setTimeout(sbApplySearch, 0));
  }

  // 兼容 chat.js 中调用的全局入口名
  window.sidebarRefresh = sbRefresh;
  window.sidebarOnRoomEnter = sidebarOnRoomEnter;
  window.sidebarOpenDM = sidebarOpenDM;
  window.sidebarCopyInvite = sidebarCopyInvite;
  window.sidebarOpenRoomSettings = sidebarOpenRoomSettings;
  window.sidebarClearSearch = sidebarClearSearch;
  window.toggleSideCat = toggleSideCat;
  window.togglePinRoom = togglePinRoom;

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', sbInit);
  else sbInit();
})();