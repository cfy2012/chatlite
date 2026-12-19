/* ============================================================
   ChatLite · Discord 风格交互层
   - 左侧服务器栏高亮
   - 右侧成员列表（在线 / 离线分组）
   - 输入框高度自适应
   ============================================================ */
(function () {
  'use strict';
  const $d = id => document.getElementById(id);

  /* ---------- 服务器栏高亮 ---------- */
  function setRailActive(name) {
    document.querySelectorAll('.rail-btn').forEach(b => {
      const on = (name === 'chat' && b.id === 'rail-chat') ||
                 (b.dataset.rail && b.dataset.rail === name);
      b.classList.toggle('active', !!on);
    });
  }
  window.setRailActive = setRailActive;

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
    try {
      const [mr, or] = await Promise.all([
        fetch(API + '?action=members&room=lobby', { cache: 'no-store' }).then(r => r.json()),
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

  /* ---------- 初始化 ---------- */
  function bootDiscord() {
    setRailActive('chat');
    refreshMembers();
    setInterval(refreshMembers, 30000);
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