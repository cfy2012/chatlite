/* ChatLite · 侧栏增强（纯前端 + api/sidebar.php）
 * 频道统一在左侧图标栏；桌面端侧栏只负责「好友 · 私信 / 通知 / 快捷工具」。
 * 手机端图标栏隐藏，侧栏顶部才显示一份频道列表（带消息预览与未读）。
 */
(function () {
  'use strict';

  let sbData = { rooms: [], friends: [], online_count: 0 };
  let sbCats = {};
  let sbLoading = false;
  let sbSig = '';
  let sbNewAt = {};
  function sbIsNew(id) { return sbNewAt[id] && (Date.now() - sbNewAt[id] < 5000); }
  function sbHasUnread(r, muted) { return parseInt(r.unread || 0, 10) > 0 && !muted; }
  function sbTs(o) { return parseInt((o && o.last && o.last.timestamp) || 0, 10); }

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

  /* ---------- 手机端频道列表 ---------- */
  function sbRoomPref(id) {
    try {
      const all = JSON.parse(localStorage.getItem('cl_room_prefs') || '{}');
      return (all && all[id]) || {};
    } catch (e) { return {}; }
  }
  function sbRoomItem(r) {
    const active = sbCurrentRoom() === r.id;
    const locked = !!r.locked;
    const pref = sbRoomPref(r.id);
    const last = r.last;
    const preview = last ? sbPreviewOf(last) : (r.desc ? r.desc : '还没有消息，来说第一句');
    const right = (r.unread > 0 && !active && !pref.muted) ? sbBadge(r.unread) : '<span class="room-time">' + sbEsc(last ? sbTime(last.timestamp) : '') + '</span>';
    const searchText = (r.name || '') + ' ' + (preview || '') + ' ' + (r.desc || '') + (pref.pinned ? ' 置顶' : '') + (pref.muted ? ' 免打扰' : '');
    const hasUnread = sbHasUnread(r, pref.muted) && !active;
    return '<div class="room-item rich' + (active ? ' active' : '') + (pref.pinned ? ' is-pinned' : '') + (pref.muted ? ' is-muted' : '') + (hasUnread ? ' has-unread' : '') + (sbIsNew(r.id) ? ' new-pop' : '') + '"' +
      ' data-room="' + sbEsc(r.id) + '" data-locked="' + (locked ? '1' : '0') + '"' +
      ' data-name="' + sbEsc(r.name) + '" data-desc="' + sbEsc(r.desc || '') + '"' +
      ' data-owner-name="' + sbEsc(r.owner_name || '') + '" data-owner-id="' + sbEsc(r.owner_id || '') + '"' +
      ' data-preview="' + sbEsc(searchText) + '"' +
      ' onclick="switchRoom(\'' + sbEsc(r.id) + '\')">' +
        '<div class="room-body">' +
          '<div class="room-name-row">' +
            '<span class="room-hash">' + (r.id === 'lobby' ? '🏠' : (locked ? '🔒' : '💬')) + '</span>' +
            '<span class="room-name">' + sbEsc(r.name) + '</span>' +
            (pref.pinned ? '<span class="room-pref-ic" title="置顶聊天">📌</span>' : '') +
            (pref.muted ? '<span class="room-pref-ic" title="消息免打扰">🔕</span>' : '') +
            right +
          '</div>' +
          '<div class="room-preview">' + sbEsc(preview) + '</div>' +
        '</div>' +
      '</div>';
  }

  function sbRenderRooms() {
    // 群聊只列不属于服务器的普通房间；服务器频道在各自服务器侧栏里显示
    const rooms = (sbData.rooms || []).filter(function (r) { return !r.server_id; }).slice().sort(function (a, b) {
      const pa = sbRoomPref(a.id).pinned ? 1 : 0;
      const pb = sbRoomPref(b.id).pinned ? 1 : 0;
      if (pb !== pa) return pb - pa;
      const ua = sbHasUnread(a, sbRoomPref(a.id).muted) ? 1 : 0;
      const ub = sbHasUnread(b, sbRoomPref(b.id).muted) ? 1 : 0;
      if (ub !== ua) return ub - ua;
      const ta = sbTs(a), tb = sbTs(b);
      if (ta !== tb) return tb - ta;
      return String(a.name || '').localeCompare(String(b.name || ''), 'zh');
    });
    const list = document.getElementById('roomListMobile');
    if (list) {
      list.innerHTML = rooms.length
        ? rooms.map(sbRoomItem).join('')
        : '<div class="side-empty">还没有频道，点右上角 ＋ 新建</div>';
    }
    const rc = document.getElementById('roomCatCount');
    if (rc) rc.textContent = rooms.length;
  }

  /* ---------- 好友 · 私信 ---------- */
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
    const fUnread = parseInt(f.unread || 0, 10) > 0 && !active;
    return '<div class="room-item rich side-friend' + (active ? ' active' : '') + (fUnread ? ' has-unread' : '') + (sbIsNew(f.dm_room) ? ' new-pop' : '') + '"' +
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
    // Discord 式私信排序：有新消息的浮到最上面，其次按最近聊天时间倒序
    const friends = (sbData.friends || []).slice().sort(function (a, b) {
      const ua = parseInt(a.unread || 0, 10) > 0 ? 1 : 0;
      const ub = parseInt(b.unread || 0, 10) > 0 ? 1 : 0;
      if (ub !== ua) return ub - ua;
      const ta = sbTs(a), tb = sbTs(b);
      if (ta !== tb) return tb - ta;
      if (a.online !== b.online) return a.online ? -1 : 1;
      return String(a.name || '').localeCompare(String(b.name || ''), 'zh');
    });
    const fc = document.getElementById('friendCatCount');
    if (fc) fc.textContent = friends.length;
    const ft = document.getElementById('friendTabCount');
    if (ft) ft.textContent = friends.length;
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
    if (src) src.textContent = (sbData.rooms || []).filter(function (r) { return !r.server_id; }).length;
  }

  /* ---------- 分组折叠 ---------- */
  function sbApplyCats() {
    const map = { rooms: 'roomsSection', friends: 'friendsSection' };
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
    const showRooms = window.innerWidth <= 880;
    const rlist = document.getElementById('roomListMobile');
    if (rlist) {
      rlist.querySelectorAll('.room-item').forEach(el => {
        const hay = ((el.dataset.name || '') + ' ' + (el.dataset.preview || '') + ' ' + (el.dataset.desc || '')).toLowerCase();
        const ok = !q || hay.indexOf(q) >= 0;
        el.style.display = ok ? '' : 'none';
        if (ok && showRooms) shown++;
      });
    }
    const fwrap = document.getElementById('sideFriendsList');
    if (fwrap) {
      fwrap.querySelectorAll('.side-friend').forEach(el => {
        const ok = !q || (el.dataset.search || '').toLowerCase().indexOf(q) >= 0;
        el.style.display = ok ? '' : 'none';
        if (ok) shown++;
      });
    }
    ['roomsSection', 'friendsSection'].forEach(id => {
      const sec = document.getElementById(id);
      if (!sec) return;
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
      noRes.textContent = '没有找到与「' + q + '」相关的内容';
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

  /* ---------- 私信 / 邀请 / 设置 / 刷新 ---------- */
  function sidebarOpenDM(id) {
    if (typeof window.openDM !== 'function') return;
    // 在服务器/发现等全屏视图里点左栏好友：直接收起视图进入私信
    try { if (document.body.classList.contains('view-open') && typeof window.closeAppView === 'function') window.closeAppView(); } catch (e) {}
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
    try { if (document.body.classList.contains('view-open') && typeof window.closeAppView === 'function') window.closeAppView(); } catch (e) {}
    if (target !== rid && typeof window.switchRoom === 'function') {
      window.switchRoom(target);
      setTimeout(function () { try { if (typeof window.openRoomDetail === 'function') window.openRoomDetail(); } catch (e) {} }, 500);
    } else if (typeof window.openRoomDetail === 'function') {
      window.openRoomDetail();
    }
  }
  function sidebarOnRoomEnter(roomId) {
    if (!roomId) return;
    (sbData.rooms || []).forEach(r => { if (r.id === roomId) r.unread = 0; });
    (sbData.friends || []).forEach(f => { if (f.dm_room === roomId) f.unread = 0; });
    // 手机端频道列表 / 私信列表高亮同步
    document.querySelectorAll('.room-item[data-room]').forEach(el => el.classList.toggle('active', el.dataset.room === roomId));
    document.querySelectorAll('.side-friend').forEach(el => el.classList.toggle('active', el.dataset.dmRoom === roomId));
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
        const sig = JSON.stringify(d);
        if (sig === sbSig && manual !== true) return;
        // 检测哪些房间/私信刚来了新消息 -> 高亮并自动浮到最上面
        if (sbData && sbData.rooms && sig !== sbSig) {
          const oldR = {}; (sbData.rooms || []).forEach(x => { oldR[x.id] = sbTs(x); });
          (d.rooms || []).forEach(x => {
            if (x.id !== sbCurrentRoom() && sbTs(x) > (oldR[x.id] || 0)) sbNewAt[x.id] = Date.now();
          });
          const oldF = {}; (sbData.friends || []).forEach(x => { oldF[x.dm_room] = sbTs(x); });
          (d.friends || []).forEach(x => {
            if (x.dm_room !== sbCurrentRoom() && sbTs(x) > (oldF[x.dm_room] || 0)) sbNewAt[x.dm_room] = Date.now();
          });
        }
        sbSig = sig;
        sbData = d;
        sbRenderAll();
        setTimeout(() => { if (Object.keys(sbNewAt).length) { sbNewAt = {}; sbRenderAll(); } }, 5200);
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
    setInterval(() => { if (document.visibilityState !== 'hidden') sbRefresh(); }, 5000);
    document.addEventListener('visibilitychange', () => {
      if (document.visibilityState === 'visible') sbRefresh();
    });
    if (input) input.addEventListener('input', () => setTimeout(sbApplySearch, 0));
  }

  window.sidebarRefresh = sbRefresh;
  window.sidebarOnRoomEnter = sidebarOnRoomEnter;
  window.sidebarOpenDM = sidebarOpenDM;
  window.sidebarCopyInvite = sidebarCopyInvite;
  window.sidebarOpenRoomSettings = sidebarOpenRoomSettings;
  window.sidebarClearSearch = sidebarClearSearch;
  window.toggleSideCat = toggleSideCat;

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', sbInit);
  else sbInit();
})();