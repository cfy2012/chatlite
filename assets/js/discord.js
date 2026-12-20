/* ============================================================
   ChatLite · Discord 风格交互层
   - 左侧服务器栏高亮
   - 右侧成员列表（在线 / 离线分组）
   - 输入框高度自适应
   ============================================================ */
(function () {
  'use strict';
  const $d = id => document.getElementById(id);

  /* ---------- 服务器栏高亮（含聊天频道图标） ---------- */
  function syncRailRoom(roomId) {
    const cur = roomId || (typeof currentRoom !== 'undefined' ? currentRoom : 'lobby');
    let hit = false;
    document.querySelectorAll('.rail-room').forEach(b => {
      const on = b.dataset.railRoom === cur && !document.body.classList.contains('view-open');
      b.classList.toggle('active', on);
      if (on) hit = true;
    });
    const inServer = document.body.classList.contains('server-mode');
    const brand = $d('rail-chat');
    if (brand) brand.classList.toggle('active', !hit && !inServer && !document.body.classList.contains('view-open') && !document.querySelector('.rail-btn[data-rail].active'));
    if (typeof window.wsSyncRail === 'function') { try { window.wsSyncRail(); } catch (e) {} }
  }
  function setRailActive(name) {
    const inChat = name === 'chat';
    document.querySelectorAll('.rail-btn').forEach(b => {
      if (b.dataset.srvId || b.dataset.railRoom || b.id === 'rail-chat') return;
      const on = inChat ? false : (b.dataset.rail && b.dataset.rail === name);
      b.classList.toggle('active', !!on);
    });
    if (inChat) syncRailRoom();
    else {
      document.querySelectorAll('.rail-room').forEach(b => b.classList.remove('active'));
      const brand = $d('rail-chat');
      if (brand) brand.classList.remove('active');
      if (typeof window.wsSyncRail === 'function') { try { window.wsSyncRail(); } catch (e) {} }
    }
  }
  window.setRailActive = setRailActive;
  window.syncRailRoom = syncRailRoom;

  /* ---------- 图标栏直接切换聊天频道 ---------- */
  function openRoomFromRail(roomId) {
    if (!roomId) return;
    if (document.body.classList.contains('view-open') && typeof window.closeAppView === 'function') {
      window.closeAppView();
    }
    if (window.innerWidth <= 880) document.body.classList.remove('mobile-room-selected');
    // 通过现有 switchRoom 走加锁房间密码校验，进入成功后由 doEnterRoom 回调 syncRailRoom
    if (typeof window.switchRoom === 'function') window.switchRoom(roomId);
  }
  window.openRoomFromRail = openRoomFromRail;

  /* ---------- 右侧成员栏 ---------- */
  const ROLE_NAMES = ['管理', '管理', '版主', 'VIP', '用户', '访客'];
  let _members = null;
  let _online = new Set();

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, c => ({
      '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    }[c]));
  }

  function memberRow(m, online) {
    let url = '';
    try {
      if (typeof effectiveAvatar === 'function') url = effectiveAvatar(m.id, m.avatar || '');
    } catch (e) {}
    const ch = esc((m.name || '?').charAt(0));
    const av = url
      ? `<div class="mi-av">${ch}<img src="${esc(url)}" alt="" onerror="this.remove()"><span class="mi-dot"></span></div>`
      : `<div class="mi-av">${ch}<span class="mi-dot"></span></div>`;
    let role = '';
    if (typeof m.role === 'number' && m.role <= 2) {
      role = `<span class="mi-role">${ROLE_NAMES[m.role] || ''}</span>`;
    }
    const isMe = window.USER && m.id === USER.id;
    return `<div class="member-item ${online ? 'online' : 'offline'}" onclick="openProfileCard('${esc(m.id)}',event)" title="${esc(m.name || m.id)}${online ? ' · 在线' : ' · 离线'}">
      ${av}
      <span class="mi-name">${esc(m.name || m.id)}${isMe ? '（我）' : ''}</span>
      ${role}
    </div>`;
  }

  function renderMembers() {
    const box = $d('membersList');
    const cnt = $d('membersCount');
    if (!box) return;
    const list = _members || [];
    if (cnt) cnt.textContent = list.length || '—';
    if (!list.length) {
      box.innerHTML = '<div class="members-empty">暂无成员信息</div>';
      return;
    }
    const on = [], off = [];
    list.forEach(m => {
      if (_online.has(m.id)) on.push(m); else off.push(m);
    });
    const sortFn = (a, b) => (a.role - b.role) || String(a.name || '').localeCompare(String(b.name || ''), 'zh');
    on.sort(sortFn); off.sort(sortFn);
    let html = '';
    if (on.length) {
      html += `<div class="members-group">在线 — ${on.length}</div>` + on.map(m => memberRow(m, true)).join('');
    }
    if (off.length) {
      html += `<div class="members-group">离线 — ${off.length}</div>` + off.map(m => memberRow(m, false)).join('');
    }
    box.innerHTML = html;
  }

  async function refreshMembers() {
    const curRoom = (typeof currentRoom !== 'undefined' && currentRoom && String(currentRoom).indexOf('dm_') !== 0) ? currentRoom : 'lobby';
    try {
      const [mr, or] = await Promise.all([
        fetch(API + '?action=members&room=' + encodeURIComponent(curRoom), { cache: 'no-store' }).then(r => r.json()),
        fetch(API + '?action=online_list', { cache: 'no-store' }).then(r => r.json())
      ]);
      if (mr && Array.isArray(mr.members)) _members = mr.members;
      if (or && Array.isArray(or.online)) {
        _online = new Set(or.online);
        window._onlineIds = _online;
      }
      renderMembers();
    } catch (e) { /* 保持上次渲染 */ }
  }
  window.refreshMembersPanel = refreshMembers;
  window.renderMembersPanel = renderMembers;

  /* ---------- 输入框高度自适应 ---------- */
  function autoGrowComposer() {
    const ta = $d('msgInput');
    if (!ta) return;
    ta.style.height = 'auto';
    ta.style.height = Math.min(180, Math.max(24, ta.scrollHeight)) + 'px';
  }
  window.autoGrowComposer = autoGrowComposer;

  /* ---------- 个人状态（本地展示） ---------- */
  const PRESENCE_LIST = [
    { key: 'online', label: '在线' },
    { key: 'idle', label: '离开' },
    { key: 'dnd', label: '请勿打扰' },
    { key: 'invisible', label: '隐身' }
  ];
  function applyPresence(key) {
    const footer = document.querySelector('.sidebar-footer');
    if (footer) footer.dataset.presence = key && key !== 'online' ? key : '';
  }
  function cyclePresence(e) {
    if (e && e.stopPropagation) e.stopPropagation();
    let cur = 'online';
    try { cur = localStorage.getItem('cl_presence') || 'online'; } catch (er) {}
    const idx = PRESENCE_LIST.findIndex(p => p.key === cur);
    const next = PRESENCE_LIST[(idx + 1) % PRESENCE_LIST.length];
    try { localStorage.setItem('cl_presence', next.key); } catch (er) {}
    applyPresence(next.key);
    if (window.toast) toast('状态已切换：' + next.label + '（点击头像可继续切换）');
    renderMembers();
  }
  window.cyclePresence = cyclePresence;

  /* ---------- 手机端成员面板（底部弹出） ---------- */
  function openMembersPanel() {
    if (window.innerWidth <= 880) {
      document.body.classList.add('members-open');
      refreshMembers();
      return;
    }
    // 桌面端：成员栏未显示时直接打开「群详情」兜底
    const panel = $d('membersPanel');
    if (panel && getComputedStyle(panel).display === 'none' && typeof openRoomDetail === 'function') {
      openRoomDetail();
    } else if (panel) {
      panel.scrollTop = 0;
    }
  }
  function closeMembersPanel() {
    document.body.classList.remove('members-open');
  }
  window.openMembersPanel = openMembersPanel;
  window.closeMembersPanel = closeMembersPanel;

  /* ---------- 手机键盘 / 可视视口高度 ---------- */
  function syncViewportHeight() {
    const root = document.documentElement;
    if (window.innerWidth > 880) { root.style.removeProperty('--app-vvh'); return; }
    const vv = window.visualViewport;
    let h = vv ? Math.min(vv.height, window.innerHeight) : window.innerHeight;
    if (!h || h <= 0) h = window.innerHeight;
    // 取整，避免软键盘弹出时地址栏抖动
    root.style.setProperty('--app-vvh', Math.round(h) + 'px');
  }

  /* ---------- 全局快捷键 ---------- */
  function bindShortcuts() {
    document.addEventListener('keydown', e => {
      const tag = (e.target && e.target.tagName || '').toLowerCase();
      const typing = tag === 'input' || tag === 'textarea' || tag === 'select' || (e.target && e.target.isContentEditable);
      // Esc：依次关闭表情回应 / 成员面板 / 抽屉 / 弹窗
      if (e.key === 'Escape') {
        let acted = false;
        if (typeof window.closeReactionPicker === 'function' && $d('reactionPicker') && $d('reactionPicker').style.display !== 'none') {
          window.closeReactionPicker(); acted = true;
        }
        if (document.body.classList.contains('members-open')) { closeMembersPanel(); acted = true; }
        const openModalEl = document.querySelector('.modal-overlay.show');
        if (openModalEl && openModalEl.id && typeof window.closeModal === 'function') {
          window.closeModal(openModalEl.id); acted = true;
        } else if ($d('drawer') && $d('drawer').style.display !== 'none' && typeof window.closeDrawer === 'function') {
          window.closeDrawer(); acted = true;
        }
        if (acted) e.preventDefault();
        return;
      }
      // Ctrl/Cmd + K：搜索消息
      if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault();
        if (typeof window.openMessageSearch === 'function') window.openMessageSearch();
        else if (typeof window.openSearchModal === 'function') window.openSearchModal();
        return;
      }
      // 桌面端按 / 聚焦输入框
      if (e.key === '/' && !typing && window.innerWidth > 880 && !document.body.classList.contains('view-open')) {
        const inp = $d('msgInput');
        if (inp) { e.preventDefault(); inp.focus(); }
      }
    });
  }

  /* ---------- 初始化 ---------- */
  function bootDiscord() {
    setRailActive('chat');
    refreshMembers();
    setInterval(refreshMembers, 30000);
    // 恢复本地状态 + 头像点击切换状态
    try { applyPresence(localStorage.getItem('cl_presence') || 'online'); } catch (e) {}
    const meAv = document.querySelector('.sidebar-footer .me-avatar');
    if (meAv) {
      meAv.title = '点击切换状态：在线 / 离开 / 勿扰 / 隐身';
      meAv.style.cursor = 'pointer';
      meAv.addEventListener('click', cyclePresence);
    }
    bindShortcuts();
    // 手机端可视视口（软键盘弹出时收紧高度）
    syncViewportHeight();
    if (window.visualViewport) {
      window.visualViewport.addEventListener('resize', syncViewportHeight);
      window.visualViewport.addEventListener('scroll', syncViewportHeight);
    }
    window.addEventListener('resize', syncViewportHeight);
    window.addEventListener('orientationchange', () => setTimeout(syncViewportHeight, 200));
    // 成员面板遮罩点击关闭
    document.addEventListener('click', e => {
      if (document.body.classList.contains('members-open') && !e.target.closest('.members') && !e.target.closest('#membersBtn')) {
        closeMembersPanel();
      }
    });
    // 切换服务器 / 进入聊天时刷新成员
    document.addEventListener('click', e => {
      const b = e.target.closest && e.target.closest('.rail-btn, .server-head');
      if (b) setTimeout(refreshMembers, 400);
    });
    const ta = $d('msgInput');
    if (ta) {
      ta.addEventListener('input', autoGrowComposer);
      autoGrowComposer();
    }
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', bootDiscord);
  else bootDiscord();
})();