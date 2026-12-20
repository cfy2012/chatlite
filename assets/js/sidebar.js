/* ChatLite · 侧栏增强（纯前端 + api/sidebar.php）
 * 频道统一在左侧图标栏；桌面端侧栏只负责「好友 · 私信 / 通知 / 快捷工具」。
 * 手机端图标栏隐藏，侧栏顶部才显示一份频道列表（带消息预览与未读）。
 */
(function () {
  'use strict';

  let sbData = { rooms: [], friends: [], servers: [], parents: [], online_count: 0 };
  let sbCats = {};
  let sbLoading = false;
  let sbSig = '';
  let sbNewAt = {};
  let sbActiveParent = 'main';
  try { sbActiveParent = localStorage.getItem('cl_side_parent') || 'main'; } catch (e) { sbActiveParent = 'main'; }
  function sbIsNew(id) { return sbNewAt[id] && (Date.now() - sbNewAt[id] < 5000); }
  function sbHasUnread(r, muted) { return parseInt(r.unread || 0, 10) > 0 && !muted; }
  function sbTs(o) { return parseInt((o && o.last && o.last.timestamp) || 0, 10); }

  try { sbCats = JSON.parse(localStorage.getItem('cl_side_cats_v3') || '{}'); } catch (e) { sbCats = {}; }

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

  /* ---------- 最左图标栏：Discord 式新消息头像（插入 + 顺移 + 数字角标） ---------- */
  const sbRailItems = {};
  const sbRailDismissed = {};
  function sbRailBox() { return document.getElementById('railInbox'); }
  function sbRailCapacity() {
    const rail = document.getElementById('rail');
    const box = sbRailBox();
    if (!rail || !box) return 6;
    const cs = getComputedStyle(rail);
    const gap = parseFloat(cs.rowGap || cs.gap || '8') || 8;
    const pt = parseFloat(cs.paddingTop) || 0;
    const pb = parseFloat(cs.paddingBottom) || 0;
    let sum = pt + pb;
    let count = 0;
    Array.prototype.slice.call(rail.children).forEach(function (ch) {
      if (ch === box) return;
      if (getComputedStyle(ch).display === 'none') return;
      let h = ch.getBoundingClientRect().height;
      if (ch.classList.contains('rail-spacer')) h = 8;
      sum += h;
      count++;
    });
    const base = sum + Math.max(0, count - 1) * gap;
    const mobile = window.matchMedia('(max-width:880px)').matches;
    const step = mobile ? 46 : (window.matchMedia('(max-height:780px)').matches ? 50 : 56);
    // 多一个 gap 是图标区自身占位；再留 14px，保证不会贴到下面的 GitHub 按钮
    const fit = Math.floor((rail.clientHeight - base - gap - 14) / step);
    return Math.max(0, Math.min(12, fit));
  }
  function sbRailDrop(wrap, animate) {
    if (!wrap) return;
    const b = wrap.querySelector('.rail-msg-btn');
    const key = b && b.dataset.railMsgKey;
    if (key && sbRailItems[key]) {
      sbRailDismissed[key] = sbRailItems[key].opts && sbRailItems[key].opts.ts || 0;
      delete sbRailItems[key];
    }
    wrap.classList.remove('show');
    if (animate) setTimeout(function () { if (wrap.parentNode) wrap.parentNode.removeChild(wrap); }, 430);
    else if (wrap.parentNode) wrap.parentNode.removeChild(wrap);
  }
  function sbRailAvatarInner(o) {
    // 群聊用群名首字，私信用好友名首字，避免同一个人发言的不同群看起来一模一样
    const label = o.kind === 'room' ? (o.title || o.sender) : (o.sender || o.title);
    const ch = String(label || '?').trim().charAt(0).toUpperCase() || '💬';
    const fallback = '<span class="rail-msg-initial">' + sbEsc(ch) + '</span>';
    if (o.avatar) return '<img src="' + sbEsc(o.avatar) + '" alt="" onerror="this.remove()">' + fallback;
    return fallback;
  }
  function sbRailGradient(key) {
    const palettes = [
      'linear-gradient(145deg,#667eea,#764ba2)',
      'linear-gradient(145deg,#f093fb,#f5576c)',
      'linear-gradient(145deg,#4facfe,#00b4db)',
      'linear-gradient(145deg,#43e97b,#2bb673)',
      'linear-gradient(145deg,#fa709a,#fee140)',
      'linear-gradient(145deg,#f7971e,#ff5f6d)'
    ];
    let h = 0;
    for (let i = 0; i < key.length; i++) h = (h * 31 + key.charCodeAt(i)) >>> 0;
    return palettes[h % palettes.length];
  }
  function sbRailCreate(key, o) {
    const box = sbRailBox();
    if (!box) return null;
    const wrap = document.createElement('div');
    wrap.className = 'rail-msg-wrap';
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'rail-btn rail-room rail-msg-btn' + (o.kind === 'friend' ? ' rail-msg-friend' : '');
    btn.dataset.railRoom = o.roomId || '';
    btn.dataset.railMsgKey = key;
    btn.dataset.tip = o.tip || o.title || '新消息';
    btn.title = o.tip || o.title || '';
    const avSig = o.avatar || o.sender || o.title || '';
    btn.innerHTML =
      '<span class="rail-msg-av" data-avatar-sig="' + sbEsc(avSig) + '">' + sbRailAvatarInner(o) + '</span>' +
      '<span class="rail-msg-badge" style="display:none">0</span>';
    const avNode = btn.querySelector('.rail-msg-av');
    if (avNode) avNode.style.background = sbRailGradient(key);
    btn.addEventListener('click', function () {
      if (o.kind === 'friend' && o.friendId && typeof window.sidebarOpenDM === 'function') {
        window.sidebarOpenDM(o.friendId);
      } else if (o.roomId && typeof window.openRoomFromRail === 'function') {
        window.openRoomFromRail(o.roomId);
      } else if (o.roomId && typeof window.switchRoom === 'function') {
        try { if (typeof window.closeAppView === 'function') window.closeAppView(); } catch (e) {}
        window.switchRoom(o.roomId);
      }
      setTimeout(function () {
        if (o.roomId && typeof window.syncRailRoom === 'function') {
          try { window.syncRailRoom(o.roomId); } catch (e) {}
        }
      }, 80);
    });
    wrap.appendChild(btn);
    box.prepend(wrap);
    // 强制一次布局后再展开，保证下方按钮从 0 高度平滑顺移
    void wrap.offsetWidth;
    wrap.classList.add('show');
    const item = { key: key, el: wrap, btn: btn, badge: btn.querySelector('.rail-msg-badge'), opts: o };
    sbRailItems[key] = item;
    return item;
  }
  function sbRailEnsure(key, o) {
    let it = sbRailItems[key];
    if (!it || !it.el || !it.el.parentNode) it = sbRailCreate(key, o);
    if (!it) return null;
    delete sbRailDismissed[key];
    it.opts = o;
    const tip = o.tip || o.title || '新消息';
    it.btn.dataset.tip = tip;
    it.btn.title = tip;
    it.btn.dataset.railRoom = o.roomId || '';
    const av = it.btn.querySelector('.rail-msg-av');
    const avSig = o.avatar || o.sender || o.title || '';
    if (av && av.dataset.avatarSig !== avSig) {
      av.dataset.avatarSig = avSig;
      av.innerHTML = sbRailAvatarInner(o);
    }
    return it;
  }
  function sbRailBadge(key, count, bump) {
    const it = sbRailItems[key];
    if (!it || !it.badge) return;
    const n = parseInt(count || 0, 10);
    if (n > 0) {
      const label = n > 99 ? '99+' : String(n);
      const changed = it.badge.textContent !== label || it.badge.style.display === 'none';
      it.badge.textContent = label;
      it.badge.style.display = 'flex';
      if (bump && changed) {
        it.badge.classList.remove('bump');
        void it.badge.offsetWidth;
        it.badge.classList.add('bump');
        it.btn.classList.remove('rail-msg-pulse');
        void it.btn.offsetWidth;
        it.btn.classList.add('rail-msg-pulse');
      }
    } else {
      it.badge.style.display = 'none';
      it.badge.textContent = '0';
      it.btn.classList.remove('rail-msg-pulse');
    }
  }
  function sbRailMarkRead(roomId) {
    if (!roomId) return;
    Object.keys(sbRailItems).forEach(function (key) {
      const it = sbRailItems[key];
      if (it && it.opts && it.opts.roomId === roomId) sbRailBadge(key, 0, false);
    });
  }
  function sbRailSync(d, bumped) {
    const box = sbRailBox();
    if (!box || !d) return;
    bumped = bumped || {};
    const cur = sbCurrentRoom();
    const items = [];
    (d.rooms || []).forEach(function (r) {
      const key = 'room:' + r.id;
      const unread = r.id === cur ? 0 : parseInt(r.unread || 0, 10);
      const ts = sbTs(r);
      if (unread <= 0 && !sbRailItems[key]) return;
      if (!sbRailItems[key] && sbRailDismissed[key] && sbRailDismissed[key] >= ts) return;
      const sender = (r.last && r.last.name) || '';
      items.push({
        key: key, unread: unread, kind: 'room', roomId: r.id, ts: ts,
        title: r.name || '群聊', sender: sender, avatar: r.avatar_url || '',
        tip: sender ? sender + ' · ' + (r.name || '群聊') : (r.name || '群聊')
      });
    });
    (d.friends || []).forEach(function (f) {
      const key = 'friend:' + f.id;
      const unread = f.dm_room === cur ? 0 : parseInt(f.unread || 0, 10);
      const ts = sbTs(f);
      if (unread <= 0 && !sbRailItems[key]) return;
      if (!sbRailItems[key] && sbRailDismissed[key] && sbRailDismissed[key] >= ts) return;
      const sender = (f.last && f.last.name) || f.name || '';
      items.push({
        key: key, unread: unread, kind: 'friend', friendId: f.id, roomId: f.dm_room || '', ts: ts,
        title: f.name || '好友私聊', sender: sender,
        avatar: f.avatar ? sbAvatarSrc(f.avatar) : '',
        tip: f.name || '好友私聊'
      });
    });
    items.forEach(function (o) {
      const existed = !!(sbRailItems[o.key] && sbRailItems[o.key].el && sbRailItems[o.key].el.parentNode);
      sbRailEnsure(o.key, o);
      sbRailBadge(o.key, o.unread, !!bumped[o.key] || !existed);
    });
    // 高度不够时从最旧的一条开始平滑收起，保证不会碰到下面的 GitHub 按钮
    const cap = sbRailCapacity();
    const active = Array.prototype.slice.call(box.children).filter(function (w) {
      return w.classList.contains('show');
    });
    while (active.length > cap) sbRailDrop(active.pop(), true);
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
    const parents = (r.parents && r.parents.length) ? r.parents : ['主服务器'];
    const parentBadge = '<div class="room-parent-badge">' + parents.map(sbEsc).join(' · ') + '</div>';
    const searchText = (r.name || '') + ' ' + (preview || '') + ' ' + (r.desc || '') + ' ' + parents.join(' ') + (pref.pinned ? ' 置顶' : '') + (pref.muted ? ' 免打扰' : '');
    const hasUnread = sbHasUnread(r, pref.muted) && !active;
    const avFile = r.avatar || '';
    const avUrl = r.avatar_url || (avFile ? 'uploads/avatars/' + encodeURIComponent(avFile) : '');
    const roomIcon = r.id === 'lobby' ? '🏠' : (locked ? '🔒' : '💬');
    return '<div class="room-item rich' + (active ? ' active' : '') + (pref.pinned ? ' is-pinned' : '') + (pref.muted ? ' is-muted' : '') + (hasUnread ? ' has-unread' : '') + (sbIsNew(r.id) ? ' new-pop' : '') + '"' +
      ' data-room="' + sbEsc(r.id) + '" data-avatar="' + sbEsc(avFile) + '" data-locked="' + (locked ? '1' : '0') + '"' +
      ' data-name="' + sbEsc(r.name) + '" data-desc="' + sbEsc(r.desc || '') + '"' +
      ' data-owner-name="' + sbEsc(r.owner_name || '') + '" data-owner-id="' + sbEsc(r.owner_id || '') + '"' +
      ' data-preview="' + sbEsc(searchText) + '"' +
      ' onclick="switchRoom(\'' + sbEsc(r.id) + '\')">' +
        '<div class="room-body">' +
          '<div class="room-name-row">' +
            '<span class="room-hash">' + (avUrl ? '<img class="room-avatar-img" src="' + sbEsc(avUrl) + '" alt="" onerror="this.remove()"><span class="room-fb">' + roomIcon + '</span>' : roomIcon) + '</span>' +
            '<span class="room-name">' + sbEsc(r.name) + '</span>' +
            (pref.pinned ? '<span class="room-pref-ic" title="置顶聊天">📌</span>' : '') +
            (pref.muted ? '<span class="room-pref-ic" title="消息免打扰">🔕</span>' : '') +
            right +
          '</div>' +
          parentBadge +
          '<div class="room-preview">' + sbEsc(preview) + '</div>' +
        '</div>' +
      '</div>';
  }

  function sbParentDef(id) {
    const list = sbData.parents || [];
    for (let i = 0; i < list.length; i++) if (list[i].id === id) return list[i];
    return { id: 'main', type: 'main', name: '主服务器', icon: '🏛️', sub: '官方大厅 · 系统主服务器' };
  }
  function sbRoomInParent(r, pid) {
    if (r.id === 'lobby') return pid === 'main';
    const p = sbParentDef(pid);
    if (pid === 'main') {
      if (r.server_id) return false;
      const ids = r.parent_ids || [];
      return !ids.length || ids.indexOf('main') >= 0;
    }
    if (r.server_id && r.server_id === pid) return true;
    if (r.parent_ids && r.parent_ids.indexOf(pid) >= 0) return true;
    return false;
  }

  function sbRenderRooms() {
    const pid = sbActiveParent;
    const allRooms = sbData.rooms || [];
    const rooms = allRooms.filter(function (r) { return sbRoomInParent(r, pid); }).sort(function (a, b) {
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
        : '<div class="side-empty">这个父级下还没有群聊<br><button type="button" class="side-link" onclick="openCreateRoomModal()">新建一个 →</button></div>';
    }
    const rc = document.getElementById('roomCatCount');
    if (rc) rc.textContent = rooms.length;
    const rt = document.getElementById('roomTabCount');
    if (rt) rt.textContent = rooms.length;
    const hint = document.getElementById('roomScopeHint');
    if (hint) hint.textContent = '正在看：' + (sbParentDef(pid).name || '主服务器');
  }

  /* ---------- 当前父级切换器 ---------- */
  function sbRenderParentScope() {
    const cur = sbParentDef(sbActiveParent);
    const nm = document.getElementById('parentScopeName');
    const ic = document.getElementById('parentScopeIcon');
    const sub = document.getElementById('parentScopeSub');
    if (nm) nm.textContent = cur.name || '主服务器';
    if (ic) ic.textContent = cur.icon || '🏛️';
    if (sub) sub.textContent = cur.sub || (cur.type === 'community' ? '用户社区' : (cur.type === 'server' ? '服务器' : '官方大厅'));
    const menu = document.getElementById('parentScopeMenu');
    if (!menu) return;
    const list = (sbData.parents && sbData.parents.length) ? sbData.parents : [sbParentDef('main')];
    menu.innerHTML = '<div class="pm-title">要逛哪个圈子？</div>' + list.map(function (p) {
      return '<button type="button" class="pm-item' + (p.id === sbActiveParent ? ' active' : '') + '" onclick="switchParentScope(\'' + sbEsc(p.id) + '\')">' +
        '<span class="pm-ico">' + sbEsc(p.icon || '🏛️') + '</span>' +
        '<span class="pm-txt"><b>' + sbEsc(p.name || '') + '</b><i>' + sbEsc(p.sub || (p.type === 'community' ? '用户社区' : (p.type === 'server' ? '服务器' : '官方大厅'))) + '</i></span>' +
        (p.id === sbActiveParent ? '<span class="pm-check">✓</span>' : '') +
      '</button>';
    }).join('') + '<div class="pm-foot">切换后，下面「群聊」只显示这个圈子的群聊；好友私聊在「好友私聊」里，不受影响。</div>';
  }
  function toggleParentScope(ev) {
    if (ev) ev.stopPropagation();
    const m = document.getElementById('parentScopeMenu');
    if (!m) return;
    m.hidden = !m.hidden;
  }
  function switchParentScope(pid) {
    sbActiveParent = pid || 'main';
    try { localStorage.setItem('cl_side_parent', sbActiveParent); } catch (e) {}
    const m = document.getElementById('parentScopeMenu');
    if (m) m.hidden = true;
    sbRenderParentScope();
    sbRenderRooms();
    if (typeof sbToast === 'function') sbToast('已切到「' + (sbParentDef(sbActiveParent).name || '主服务器') + '」');
  }
  function openCreateRoomModalDefault() {
    if (typeof window.openCreateRoomModal === 'function') window.openCreateRoomModal();
  }

  /* ---------- 左栏服务器分区 ---------- */
  function sbRenderServers() {
    const wrap = document.getElementById('sideServersList');
    const list = sbData.servers || [];
    const cnt = document.getElementById('sideServerCount');
    if (cnt) cnt.textContent = list.length;
    if (!wrap) return;
    if (!list.length) {
      wrap.innerHTML = '<div class="side-empty">还没有服务器<br><button type="button" class="side-link" onclick="openAppView(\'servers\')">去服务器广场建一个 →</button></div>';
      return;
    }
    wrap.innerHTML = list.map(function (s) {
      const initial = String(s.name || 'S').trim().charAt(0).toUpperCase() || 'S';
      const sub = (s.community_name ? s.community_name + ' · ' : '') + s.channel_count + ' 频道 · ' + s.member_count + ' 人';
      const search = (s.name || '') + ' ' + (s.desc || '') + ' ' + (s.community_name || '');
      return '<button type="button" class="side-server-item" data-server-id="' + sbEsc(s.id) + '" data-search="' + sbEsc(search) + '" onclick="wsEnterServer(\'' + sbEsc(s.id) + '\')">' +
        '<span class="ssi-ico">' + sbEsc(initial) + '</span>' +
        '<span class="ssi-body"><b>' + sbEsc(s.name || '服务器') + '</b><i>' + sbEsc(sub) + '</i></span>' +
        (s.is_owner ? '<span class="ssi-tag">我的</span>' : '') +
        '<span class="ssi-go">›</span></button>';
    }).join('');
  }

  /* ---------- 首页烟火气卡片 ---------- */
  const SB_QUOTES = [
    '外面也许很冷，但这里有盏灯一直亮着。',
    '把今天过完就很棒了，剩下的明天再说。',
    '有人在认真生活，也有人在等你回一句消息。',
    '慢慢来，比较快；常来坐坐，就很好。',
    '日子是具体的：一杯热水，一句晚安，一个群聊。',
    '愿你说的话有人接，愿你发的消息有人回。',
    '不必每天都闪闪发光，偶尔发发呆也很好。',
    '热闹是大家的，这里也可以是你的。'
  ];
  function sbRenderVibe() {
    const box = document.getElementById('homeVibe');
    if (!box) return;
    const now = new Date();
    const h = now.getHours();
    let greet = '晚上好', gIcon = '🌙', sub = '今天也辛苦啦，回来就好。';
    if (h < 5) { greet = '夜深了'; gIcon = '🌌'; sub = '还没睡吗？聊两句就去休息吧。'; }
    else if (h < 9) { greet = '早上好'; gIcon = '🌅'; sub = '新的一天，从一句早安开始。'; }
    else if (h < 12) { greet = '上午好'; gIcon = '☀️'; sub = '喝口水，慢慢忙，这里一直开着。'; }
    else if (h < 14) { greet = '中午好'; gIcon = '🍵'; sub = '记得好好吃饭，别光顾着聊天。'; }
    else if (h < 18) { greet = '下午好'; gIcon = '🌤️'; sub = '犯困的话，来大厅听点热闹的。'; }
    else if (h < 23) { greet = '晚上好'; gIcon = '🌆'; sub = '今天也辛苦啦，回来就好。'; }
    const uname = (typeof USER !== 'undefined' && USER && USER.name) ? USER.name : '朋友';
    const wd = ['日', '一', '二', '三', '四', '五', '六'][now.getDay()];
    const dayIdx = Math.floor(now.getTime() / 86400000) % SB_QUOTES.length;
    const online = parseInt(sbData.online_count || 0, 10);
    const rooms = (sbData.rooms || []).filter(r => !r.server_id);
    box.innerHTML = `
      <div class="vibe-card vibe-compact">
        <div class="vibe-greet">
          <span class="vibe-emoji">${gIcon}</span>
          <div><b>${greet}，${sbEsc(uname)}</b><i>${sub}</i></div>
        </div>
        <div class="vibe-quote">“${SB_QUOTES[dayIdx]}”</div>
        <div class="vibe-stats">
          <span><b>${online}</b> 人在线</span><i>·</i>
          <span><b>${rooms.length}</b> 个群聊</span><i>·</i>
          <span>${now.getMonth() + 1}月${now.getDate()}日 周${wd}</span>
        </div>
      </div>`;
  }

  /* ---------- 好友 · 私信 ---------- */
  function sbFriendItem(f) {
    const active = sbCurrentRoom() === f.dm_room;
    const friendInitial = sbEsc((f.name || '?').charAt(0).toUpperCase());
    const av = f.avatar
      ? '<img src="' + sbEsc(sbAvatarSrc(f.avatar)) + '" alt="" onerror="this.remove()"><span class="av-fallback">' + friendInitial + '</span>'
      : '<span>' + friendInitial + '</span>';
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
    const map = { rooms: 'roomsSection', friends: 'friendsSection', servers: 'serversSection', apps: 'appsSection', notices: 'noticesSection' };
    Object.keys(map).forEach(k => {
      const el = document.getElementById(map[k]);
      if (el) el.classList.toggle('collapsed', !!sbCats[k]);
    });
  }
  function toggleSideCat(cat) {
    sbCats[cat] = !sbCats[cat];
    try { localStorage.setItem('cl_side_cats_v3', JSON.stringify(sbCats)); } catch (e) {}
    sbApplyCats();
  }
  function toggleSideAppsMore() {
    const grid = document.getElementById('sideAppsGrid');
    const btn = document.getElementById('sideAppsMore');
    if (!grid) return;
    const open = grid.classList.toggle('expanded');
    if (btn) btn.innerHTML = open ? '<span>▴</span>收起功能' : '<span>⋯</span>更多功能';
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
    const swrap = document.getElementById('sideServersList');
    if (swrap) {
      swrap.querySelectorAll('.side-server-item').forEach(el => {
        const ok = !q || (el.dataset.search || '').toLowerCase().indexOf(q) >= 0;
        el.style.display = ok ? '' : 'none';
        if (ok) shown++;
      });
    }
    const awrap = document.getElementById('sideAppsGrid');
    if (awrap) {
      awrap.classList.toggle('searching', !!q);
      awrap.querySelectorAll('button').forEach(el => {
        const ok = !q || (el.textContent || '').toLowerCase().indexOf(q) >= 0;
        el.style.display = ok ? '' : 'none';
        if (ok) shown++;
      });
    }
    ['roomsSection', 'friendsSection', 'serversSection', 'appsSection'].forEach(id => {
      const sec = document.getElementById(id);
      if (!sec) return;
      const items = sec.querySelectorAll('.room-item,.side-friend,.side-server-item,.side-apps-grid button');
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
        const pane = document.getElementById('homeSideScroll') || document.querySelector('.sidebar');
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
    sbRailMarkRead(roomId);
    // 手机端频道列表 / 私信列表高亮同步
    document.querySelectorAll('.room-item[data-room]').forEach(el => el.classList.toggle('active', el.dataset.room === roomId));
    document.querySelectorAll('.side-friend').forEach(el => el.classList.toggle('active', el.dataset.dmRoom === roomId));
    // 等服务端 handle_read 落盘后再拉一次最新数据
    setTimeout(sbRefresh, 1800);
  }
  function sbRenderAll() {
    const parents = sbData.parents || [];
    if (sbActiveParent !== 'main' && !parents.some(function (p) { return p.id === sbActiveParent; })) sbActiveParent = 'main';
    sbRenderOverview();
    sbRenderParentScope();
    sbRenderRooms();
    sbRenderServers();
    sbRenderFriends();
    sbRenderVibe();
    sbApplyCats();
    sbApplySearch();
  }
  function sbParentOptions() {
    return (sbData.parents || []).slice();
  }
  window.sbRenderVibe = sbRenderVibe;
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
        // 检测哪些房间/私信刚来了新消息 -> 图标栏插入头像并累加数字角标
        const bumped = {};
        if (sbSig && sbData && sbData.rooms && sig !== sbSig) {
          const oldR = {}; (sbData.rooms || []).forEach(x => { oldR[x.id] = sbTs(x); });
          (d.rooms || []).forEach(x => {
            if (x.id !== sbCurrentRoom() && sbTs(x) > (oldR[x.id] || 0)) {
              sbNewAt[x.id] = Date.now();
              bumped['room:' + x.id] = true;
            }
          });
          const oldF = {}; (sbData.friends || []).forEach(x => { oldF[x.dm_room] = sbTs(x); });
          (d.friends || []).forEach(x => {
            if (x.dm_room !== sbCurrentRoom() && sbTs(x) > (oldF[x.dm_room] || 0)) {
              sbNewAt[x.dm_room] = Date.now();
              bumped['friend:' + x.id] = true;
            }
          });
        }
        sbSig = sig;
        sbData = d;
        sbRenderAll();
        sbRailSync(d, bumped);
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
    if (!document.getElementById('homeSideScroll') && !document.getElementById('pane-rooms')) return;
    const input = document.getElementById('roomSearch');
    if (input) input.addEventListener('input', sbApplySearch);
    document.addEventListener('click', function (e) {
      const menu = document.getElementById('parentScopeMenu');
      const sw = document.getElementById('parentSwitch');
      if (menu && !menu.hidden && sw && !sw.contains(e.target)) menu.hidden = true;
    });
    sidebarRefresh().catch(() => {});
    setInterval(() => { if (document.visibilityState !== 'hidden') sbRefresh(); }, 5000);
    document.addEventListener('visibilitychange', () => {
      if (document.visibilityState === 'visible') sbRefresh();
    });
    let sbRailResizeTimer = null;
    window.addEventListener('resize', function () {
      clearTimeout(sbRailResizeTimer);
      sbRailResizeTimer = setTimeout(function () { sbRailSync(sbData, {}); }, 120);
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
  window.toggleSideAppsMore = toggleSideAppsMore;
  window.toggleParentScope = toggleParentScope;
  window.switchParentScope = switchParentScope;
  window.sbParentOptions = sbParentOptions;
  window.sbGetActiveParent = function () { return sbActiveParent; };
  window.sbGetData = function () { return sbData; };
  window.sbRailPruneNow = function () { sbRailSync(sbData, {}); };

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', sbInit);
  else sbInit();
})();