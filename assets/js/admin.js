/**
 * 管理面板模块
 */
const ADMIN_IS_SUPER = window.ADMIN_IS_SUPER === true;
const ADMIN_ME_ID = window.ADMIN_ME_ID || '';
let currentTab = 'main';
let adminUsersCache = [];
let coinAdjustUserId = '';

// 主题切换
function switchTheme(theme) {
  const link = document.getElementById('theme-css');
  if (link) link.href = 'assets/css/themes/' + theme + '.css';
  localStorage.setItem('chat_theme', theme);
}

(function() {
  const saved = localStorage.getItem('chat_theme');
  if (saved) switchTheme(saved);
  loadStats();
  loadMainServer();
  loadUsers();
})();

// 切换Tab
function switchTab(tab, el) {
  const target = document.getElementById('tab-' + tab);
  if (!target) return;
  currentTab = tab;
  document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
  document.querySelectorAll('.tab-content').forEach(c => c.classList.remove('active'));
  if (el) el.classList.add('active');
  target.classList.add('active');

  if (tab === 'main') loadMainServer();
  else if (tab === 'users') loadUsers();
  else if (tab === 'rooms') loadRooms();
  else if (tab === 'logs') loadLogs();
  else if (tab === 'economy') { loadEconomyAdmin(); loadEventsAdmin(); }
  else if (tab === 'storage') loadStorageAdmin();
}

// ===== build x：主服务器面板 =====
async function loadMainServer() {
  const st = document.getElementById('mainServerStats');
  const top = document.getElementById('mainServerTop');
  if (st) st.innerHTML = '<div><b>—</b><span>加载中</span></div>';
  try {
    const r = await fetch('api/admin.php?action=main_server_get', { cache: 'no-store' });
    const d = await r.json();
    if (d.error) { if (st) st.innerHTML = '<div><b>!</b><span>' + escapeHtml(d.error) + '</span></div>'; return; }
    const s = d.settings || {}, x = d.stats || {};
    const f = (id, v) => { const el = document.getElementById(id); if (el) el.value = v; };
    f('msName', s.name || 'ChatLite 主服务器');
    f('msDaily', s.lobby_daily_limit);
    f('msMaxMsg', s.lobby_max_messages);
    f('msMaxMb', s.lobby_max_mb);
    const nd = document.getElementById('msNameDisplay'); if (nd) nd.textContent = s.name || 'ChatLite 主服务器';
    if (st) st.innerHTML = ''
      + '<div><b>' + (x.lobby_messages || 0) + '</b><span>大厅当前消息</span></div>'
      + '<div><b>' + (x.lobby_today || 0) + '</b><span>今日大厅消息</span></div>'
      + '<div><b>' + escapeHtml(x.lobby_bytes_fmt || '0 B') + '</b><span>大厅占用</span></div>'
      + '<div><b>' + (s.lobby_daily_limit ? s.lobby_daily_limit : '∞') + '</b><span>每人每日上限</span></div>'
      + '<div><b>' + (s.lobby_max_messages || '∞') + '</b><span>保留条数上限</span></div>'
      + '<div><b>' + (s.lobby_max_mb || '∞') + ' MB</b><span>保留体积上限</span></div>'
      + '<div><b>' + (x.communities || 0) + ' / ' + (x.servers || 0) + '</b><span>社区 / 服务器</span></div>'
      + '<div><b>' + (x.rooms || 0) + '</b><span>群聊与频道</span></div>';
    if (top) {
      const arr = d.top_today || [];
      top.innerHTML = arr.length ? arr.map(u => '<div class="ms-top-row"><b>' + escapeHtml(u.name || u.id) + '</b><em>今日发言</em><span>' + (u.count || 0) + ' 条</span></div>').join('') : '<div class="tiny-empty">今天大厅还没人发言</div>';
    }
  } catch (e) {
    if (st) st.innerHTML = '<div><b>!</b><span>加载失败</span></div>';
  }
}
async function saveMainServer() {
  const body = {
    name: (document.getElementById('msName') || {}).value || '',
    lobby_daily_limit: parseInt((document.getElementById('msDaily') || {}).value || '0', 10),
    lobby_max_messages: parseInt((document.getElementById('msMaxMsg') || {}).value || '0', 10),
    lobby_max_mb: parseFloat((document.getElementById('msMaxMb') || {}).value || '0')
  };
  try {
    const r = await fetch('api/admin.php?action=main_server_save', {
      method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body)
    });
    const d = await r.json();
    const hint = document.getElementById('msSaveHint');
    if (d.error) { if (hint) { hint.style.color = 'var(--danger)'; hint.textContent = d.error; } return; }
    if (hint) { hint.style.color = 'var(--success)'; hint.textContent = '✅ 已保存'; setTimeout(() => { hint.textContent = ''; }, 2200); }
    loadMainServer();
  } catch (e) {
    const hint = document.getElementById('msSaveHint');
    if (hint) { hint.style.color = 'var(--danger)'; hint.textContent = '保存失败'; }
  }
}

// 加载统计（仪表盘）
async function loadStats() {
  try {
    const res = await fetch('api/admin.php?action=stats');
    const data = await res.json();
    // 简单数字字段：严格按 data-k 取值，避免字段串位
    ['user_count', 'msg_count', 'today_msg', 'room_count', 'banned_count'].forEach(k => {
      const el = document.querySelector('#statsGrid [data-k="' + k + '"]');
      if (el) el.textContent = (data[k] !== undefined && data[k] !== '') ? data[k] : '-';
    });
    // 数据大小：在前端按字节格式化（结构化字段，不会串位）
    const sz = document.querySelector('#statsGrid [data-k="data_size"]');
    if (sz && typeof data.data_size_bytes === 'number') {
      const b = data.data_size_bytes;
      let v, u;
      if (b < 1024) { v = b; u = 'B'; }
      else if (b < 1048576) { v = (b / 1024).toFixed(1); u = 'KB'; }
      else { v = (b / 1048576).toFixed(2); u = 'MB'; }
      sz.innerHTML = v + ' <span style="font-size:13px;font-weight:500;opacity:.75;margin-left:2px">' + u + '</span>';
    }
  } catch (e) { console.error(e); }
}

// 加载用户列表
async function loadUsers() {
  const tbody = document.getElementById('userTableBody');
  if (!tbody) return;
  tbody.innerHTML = '<tr><td colspan="9" style="text-align:center;color:var(--text-secondary)">加载中...</td></tr>';

  try {
    const res = await fetch('api/admin.php?action=users');
    const data = await res.json();
    if (data.error) {
      tbody.innerHTML = '<tr><td colspan="9" style="text-align:center;color:var(--danger)">' + escapeHtml(data.error) + '</td></tr>';
      return;
    }
    adminUsersCache = data.users || [];
    if (!data.users || data.users.length === 0) {
      tbody.innerHTML = '<tr><td colspan="9" style="text-align:center;color:var(--text-secondary)">暂无用户</td></tr>';
      return;
    }

    const roleNames = ['超级管理员','管理员','版主','VIP','普通用户','访客'];
    const roleClasses = ['role-0','role-1','role-2','role-3','role-4','role-5'];

    tbody.innerHTML = data.users.map(u => {
      const initial = escapeHtml((u.name || '?').charAt(0).toUpperCase());
      const avUrl = u.avatar
        ? (u.avatar.indexOf('preset_') === 0 ? 'assets/avatars/' + encodeURIComponent(u.avatar) : 'uploads/avatars/' + encodeURIComponent(u.avatar))
        : '';
      const avatar = avUrl
        ? '<span style="position:relative;display:inline-flex;align-items:center;justify-content:center;width:30px;height:30px;border-radius:50%;overflow:hidden;background:var(--accent);color:#fff;font-size:12px;font-weight:700">' + initial + '<img src="' + escapeHtml(avUrl) + '" alt="" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;z-index:1" onerror="this.remove()"></span>'
        : '<div style="width:30px;height:30px;border-radius:50%;background:var(--accent);display:flex;align-items:center;justify-content:center;color:#fff;font-size:12px;font-weight:700">' + initial + '</div>';
      const role = Number(u.role);
      const isSelf = u.id === ADMIN_ME_ID;
      let ops = '';
      if (ADMIN_IS_SUPER) {
        if (!isSelf) ops += '<button class="btn-sm" onclick="toggleUser(\'' + u.id + '\')">' + (u.status ? '禁用' : '启用') + '</button>';
        ops += '<button class="btn-sm" onclick="openCoinModal(\'' + u.id + '\')">🪙 积分</button>';
        if (!isSelf) {
          ops += '<button class="btn-sm" onclick="changeRole(\'' + u.id + '\',' + u.role + ')">改角色</button>';
          ops += '<button class="btn-sm danger" onclick="deleteUser(\'' + u.id + '\')">删除</button>';
        }
      } else if (role > 0) {
        if (!isSelf) ops += '<button class="btn-sm" onclick="toggleUser(\'' + u.id + '\')">' + (u.status ? '禁用' : '启用') + '</button>';
        ops += '<button class="btn-sm" onclick="openCoinModal(\'' + u.id + '\')">🪙 积分</button>';
      } else {
        ops = '<span style="font-size:12px;color:var(--text-secondary)">无权操作</span>';
      }

      return '<tr>' +
        '<td>' + avatar + '</td>' +
        '<td>' + escapeHtml(u.name) + '</td>' +
        '<td><code>' + escapeHtml(u.code || '-') + '</code></td>' +
        '<td>' + escapeHtml(u.email || '-') + '</td>' +
        '<td><span class="role-badge ' + (roleClasses[role] || 'role-4') + '">' + (roleNames[role] || '用户') + '</span></td>' +
        '<td><b>🪙 ' + Number(u.coins || 0) + '</b></td>' +
        '<td><span class="' + (u.status ? 'status-active' : 'status-banned') + '">' + (u.status ? '正常' : '禁用') + '</span></td>' +
        '<td style="font-size:12px;color:var(--text-secondary)">' + escapeHtml(u.created_at || '-') + '</td>' +
        '<td>' + ops + '</td></tr>';
    }).join('');
  } catch(e) {
    tbody.innerHTML = '<tr><td colspan="9" style="text-align:center;color:var(--danger)">加载失败</td></tr>';
  }
}

// 积分调整弹窗（管理员可扣分/加分）
function openCoinModal(userId) {
  const u = adminUsersCache.find(x => x.id === userId);
  if (!u) { alert('找不到该用户，请刷新列表'); return; }
  const modal = document.getElementById('coinAdjustModal');
  if (!modal) return;
  coinAdjustUserId = u.id;
  document.getElementById('caUser').value = (u.name || '') + '（' + (u.code || u.id) + '）';
  document.getElementById('caBalance').value = '🪙 ' + Number(u.coins || 0);
  document.getElementById('caMode').value = '1';
  document.getElementById('caAmount').value = '';
  document.getElementById('caReason').value = '';
  document.getElementById('caMsg').textContent = '';
  modal.classList.add('show');
}
function closeCoinModal() {
  const modal = document.getElementById('coinAdjustModal');
  if (modal) modal.classList.remove('show');
}
async function submitCoinAdjust() {
  const u = adminUsersCache.find(x => x.id === coinAdjustUserId);
  if (!u) { document.getElementById('caMsg').textContent = '找不到该用户，请关闭后重试'; return; }
  const mode = parseInt(document.getElementById('caMode').value, 10) || 1;
  const num = parseInt(document.getElementById('caAmount').value, 10);
  const reason = (document.getElementById('caReason').value || '').trim();
  const msg = document.getElementById('caMsg');
  if (!(num >= 1 && num <= 100000)) { msg.style.color = 'var(--danger)'; msg.textContent = '积分数量需在 1~100000 之间'; return; }
  try {
    const res = await fetch('api/admin.php?action=economy_grant', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ user_id: u.id, amount: mode < 0 ? -num : num, reason: reason || (mode < 0 ? '违规扣除' : '管理员发放') })
    });
    const data = await res.json();
    if (data.error) { msg.style.color = 'var(--danger)'; msg.textContent = '❌ ' + data.error; return; }
    msg.style.color = 'var(--success)';
    msg.textContent = '✅ 已' + (mode < 0 ? '扣除 ' + num : '发放 ' + num) + ' 积分，当前余额 🪙 ' + data.coins;
    document.getElementById('caAmount').value = '';
    loadUsers();
    if (document.getElementById('tab-economy') && document.getElementById('tab-economy').classList.contains('active')) loadEconomyAdmin();
    setTimeout(closeCoinModal, 650);
  } catch (e) {
    msg.style.color = 'var(--danger)'; msg.textContent = '❌ 操作失败，请检查网络';
  }
}

// 创建用户：打开/关闭模态
function openCreateUser() {
  document.getElementById('createUserModal').classList.add('show');
}
function closeCreateUser() {
  document.getElementById('createUserModal').classList.remove('show');
}
async function submitCreateUser() {
  const name = document.getElementById('cuName').value.trim();
  const email = document.getElementById('cuEmail').value.trim();
  const role = parseInt(document.getElementById('cuRole').value);
  const code = document.getElementById('cuCode').value.trim();
  if (!name) { alert('请输入昵称'); return; }
  if (!email) { alert('请输入邮箱'); return; }

  try {
    const res = await fetch('api/admin.php?action=create_user', {
      method: 'POST',
      headers: {'Content-Type': 'application/json'},
      body: JSON.stringify({ name, email, role, code })
    });
    const data = await res.json();
    if (data.error) { alert(data.error); return; }
    alert(data.message || '创建成功');
    closeCreateUser();
    document.getElementById('cuName').value = '';
    document.getElementById('cuEmail').value = '';
    document.getElementById('cuCode').value = '';
    document.getElementById('cuRole').value = '4';
    loadUsers(); loadStats();
  } catch(e) { alert('创建失败'); }
}

// 切换用户状态
async function toggleUser(userId) {
  if (!confirm('确定要切换该用户状态？')) return;
  try {
    const res = await fetch('api/admin.php?action=toggle_user', {
      method: 'POST',
      headers: {'Content-Type': 'application/json'},
      body: JSON.stringify({ user_id: userId })
    });
    const data = await res.json();
    if (data.error) { alert(data.error); return; }
    loadUsers();
  } catch(e) { alert('操作失败'); }
}

// 修改角色
async function changeRole(userId, currentRole) {
  const roleNames = ['超级管理员','管理员','版主','VIP','普通用户','访客'];
  const options = roleNames.map((n, i) => i + ': ' + n).join('\n');
  const newRole = prompt('选择新角色（输入数字 0-5）：\n' + options, currentRole);
  if (newRole === null) return;
  const role = parseInt(newRole);
  if (isNaN(role) || role < 0 || role > 5) { alert('无效角色'); return; }

  try {
    const res = await fetch('api/admin.php?action=update_role', {
      method: 'POST',
      headers: {'Content-Type': 'application/json'},
      body: JSON.stringify({ user_id: userId, role })
    });
    const data = await res.json();
    if (data.error) { alert(data.error); return; }
    loadUsers();
  } catch(e) { alert('操作失败'); }
}

// 删除用户
async function deleteUser(userId) {
  if (!confirm('确定要删除该用户？此操作不可撤销！')) return;
  try {
    const res = await fetch('api/admin.php?action=delete_user', {
      method: 'POST',
      headers: {'Content-Type': 'application/json'},
      body: JSON.stringify({ user_id: userId })
    });
    const data = await res.json();
    if (data.error) { alert(data.error); return; }
    loadUsers(); loadStats();
  } catch(e) { alert('操作失败'); }
}

// 加载房间
async function loadRooms() {
  const tbody = document.getElementById('roomTableBody');
  if (!tbody) return;
  try {
    const res = await fetch('api/chat.php?action=rooms');
    const data = await res.json();
    if (!data.rooms || data.rooms.length === 0) {
      tbody.innerHTML = '<tr><td colspan="5" style="text-align:center;color:var(--text-secondary)">暂无房间</td></tr>';
      return;
    }
    tbody.innerHTML = data.rooms.map(r =>
      '<tr>' +
      '<td>' + escapeHtml(r.name) + '</td>' +
      '<td><code>' + r.id + '</code></td>' +
      '<td>' + (r.locked ? '<span class="status-active">🔒 已加锁</span>' : '<span style="color:var(--text-secondary)">🔓 公开</span>') + '</td>' +
      '<td style="font-size:12px;color:var(--text-secondary)">' + (r.created_at || '-') + '</td>' +
      '<td><button class="btn-sm" onclick="setRoomPwd(\'' + r.id + '\')">重置密码</button></td>' +
      '</tr>'
    ).join('');
    // 填充公告管理下拉框
    const sel = document.getElementById('noticeRoomSelect');
    if (sel) {
      sel.innerHTML = data.rooms.map(r => '<option value="' + r.id + '">' + escapeHtml(r.name) + '（' + r.id + '）</option>').join('');
      sel.onchange = loadCurrentNotice;
      loadCurrentNotice();
    }
  } catch(e) { tbody.innerHTML = '<tr><td colspan="5" style="text-align:center;color:var(--danger)">加载失败</td></tr>'; }
}

// 加载当前房间的公告到编辑框
async function loadCurrentNotice() {
  const room = document.getElementById('noticeRoomSelect')?.value;
  if (!room) return;
  try {
    const r = await fetch('api/chat.php?action=notice&room=' + encodeURIComponent(room));
    const d = await r.json();
    const input = document.getElementById('noticeContent');
    const cur = document.getElementById('noticeCurrent');
    if (d.notice && d.notice.content) {
      if (input) input.value = d.notice.content;
      if (cur) cur.innerHTML = '<b>当前公告：</b>' + escapeHtml(d.notice.content) +
        (d.notice.updated_at ? ' <span style="opacity:.7">（' + escapeHtml(d.notice.updated_at) + ' 更新）</span>' : '');
    } else {
      if (input) input.value = '';
      if (cur) cur.innerHTML = '<span style="opacity:.6">该房间暂无公告</span>';
    }
  } catch(e) {}
}

// 保存公告
async function setNotice() {
  const room = document.getElementById('noticeRoomSelect')?.value;
  const content = document.getElementById('noticeContent')?.value.trim();
  if (!room) { alert('请选择房间'); return; }
  try {
    const r = await fetch('api/admin.php?action=set_notice', {
      method: 'POST',
      headers: {'Content-Type': 'application/json'},
      body: JSON.stringify({ room, content })
    });
    const d = await r.json();
    if (d.error) { alert(d.error); return; }
    alert(content ? '✅ 公告已保存' : '✅ 公告已清除');
    loadCurrentNotice();
  } catch(e) { alert('保存失败'); }
}

// 添加房间（支持密码）
async function addRoom() {
  const name = document.getElementById('newRoomName').value.trim();
  const password = document.getElementById('newRoomPwd').value;
  if (!name) { alert('请输入房间名'); return; }
  try {
    const res = await fetch('api/admin.php?action=add_room', {
      method: 'POST',
      headers: {'Content-Type': 'application/json'},
      body: JSON.stringify({ name, password })
    });
    const data = await res.json();
    if (data.error) { alert(data.error); return; }
    document.getElementById('newRoomName').value = '';
    document.getElementById('newRoomPwd').value = '';
    loadRooms(); loadStats();
  } catch(e) { alert('创建失败'); }
}

// 设置/重置房间密码
async function setRoomPwd(roomId) {
  const pwd = prompt('设置房间「' + roomId + '」的访问密码：\n（留空则取消密码锁）');
  if (pwd === null) return;
  try {
    const res = await fetch('api/admin.php?action=set_room_pwd', {
      method: 'POST',
      headers: {'Content-Type': 'application/json'},
      body: JSON.stringify({ room: roomId, password: pwd.trim() })
    });
    const data = await res.json();
    if (data.error) { alert(data.error); return; }
    alert(data.locked ? '已设置密码锁' : '已取消密码锁');
    loadRooms();
  } catch(e) { alert('操作失败'); }
}

// 登录日志显示条数（10/20/30/40/50，本机记住选择）
let logLimit = parseInt(localStorage.getItem('cl_admin_log_limit') || '10', 10);
if ([10, 20, 30, 40, 50].indexOf(logLimit) < 0) logLimit = 10;
function changeLogLimit() {
  const sel = document.getElementById('logLimitSelect');
  const v = parseInt(sel ? sel.value : '10', 10);
  logLimit = [10, 20, 30, 40, 50].indexOf(v) >= 0 ? v : 10;
  try { localStorage.setItem('cl_admin_log_limit', String(logLimit)); } catch (e) {}
  loadLogs();
}
// 加载日志
async function loadLogs() {
  const tbody = document.getElementById('logTableBody');
  if (!tbody) return;
  const sel = document.getElementById('logLimitSelect');
  if (sel) sel.value = String(logLimit);
  const lbl = document.getElementById('logCountLabel');
  if (lbl) lbl.textContent = String(logLimit);
  try {
    const res = await fetch('api/admin.php?action=logs&limit=' + logLimit, {cache:'no-store'});
    const data = await res.json();
    if (!data.logs || data.logs.length === 0) {
      tbody.innerHTML = '<tr><td colspan="3" style="text-align:center;color:var(--text-secondary)">暂无日志</td></tr>';
      return;
    }
    tbody.innerHTML = data.logs.map(l =>
      '<tr><td>' + escapeHtml(l.name) + '</td><td>' + escapeHtml(l.time) + '</td><td style="font-size:12px;color:var(--text-secondary)">' + escapeHtml(l.ip || '-') + '</td></tr>'
    ).join('');
  } catch(e) { tbody.innerHTML = '<tr><td colspan="3" style="text-align:center;color:var(--danger)">加载失败</td></tr>'; }
}
// ===== 金币管理 / 节日活动（build t） =====
async function loadEconomyAdmin() {
  const tbody = document.getElementById('econTableBody');
  const sel = document.getElementById('grantUserSelect');
  if (!tbody) return;
  tbody.innerHTML = '<tr><td colspan="6" style="text-align:center;color:var(--text-secondary)">加载中...</td></tr>';
  try {
    const data = await fetch('api/admin.php?action=economy_list', {cache:'no-store'}).then(r => r.json());
    const users = data.users || [];
    const roleNames = ['超级管理员','管理员','版主','VIP','普通用户','访客'];
    if (sel) {
      const cur = sel.value;
      sel.innerHTML = '<option value="">选择用户…</option>' + users.map(u => `<option value="${escapeHtml(u.id)}">${escapeHtml(u.name)}（${escapeHtml(u.code)}）· 🪙${u.coins}</option>`).join('');
      if (cur) sel.value = cur;
    }
    if (!users.length) { tbody.innerHTML = '<tr><td colspan="6" style="text-align:center;color:var(--text-secondary)">暂无用户</td></tr>'; return; }
    tbody.innerHTML = users.map(u => `<tr>
      <td>${escapeHtml(u.name)}</td>
      <td><code>${escapeHtml(u.code)}</code></td>
      <td><span class="role-badge role-${u.role}">${roleNames[u.role] || '普通用户'}</span></td>
      <td><b>🪙 ${u.coins}</b></td>
      <td>${u.streak} 天</td>
      <td>${u.vip_until ? new Date(u.vip_until * 1000).toLocaleDateString('zh-CN') : '—'}</td>
    </tr>`).join('');
  } catch (e) {
    tbody.innerHTML = '<tr><td colspan="6" style="text-align:center;color:var(--danger)">加载失败</td></tr>';
  }
}
async function adminGrantCoins() {
  const uid = (document.getElementById('grantUserSelect') || {}).value || '';
  const mode = parseInt((document.getElementById('grantMode') || {}).value || '1', 10) || 1;
  const num = parseInt((document.getElementById('grantAmount') || {}).value || '0', 10);
  const amount = mode < 0 ? -num : num;
  const reason = ((document.getElementById('grantReason') || {}).value || '').trim();
  const out = document.getElementById('grantResult');
  if (!uid) { if (out) out.textContent = '请先选择用户'; return; }
  if (!(num >= 1 && num <= 100000)) { if (out) out.textContent = '积分数量需在 1~100000 之间'; return; }
  try {
    const res = await fetch('api/admin.php?action=economy_grant', {
      method: 'POST', headers: {'Content-Type': 'application/json'},
      body: JSON.stringify({ user_id: uid, amount, reason: reason || (mode < 0 ? '管理员扣除' : '管理员发放') })
    });
    const data = await res.json();
    if (data.error) { if (out) out.textContent = '❌ ' + data.error; return; }
    if (out) out.textContent = (mode < 0 ? '✅ 已扣除 ' + num : '✅ 已发放 ' + num) + ' 积分，对方当前余额 🪙 ' + data.coins;
    const amtEl = document.getElementById('grantAmount'); if (amtEl) amtEl.value = '';
    const reasonEl = document.getElementById('grantReason'); if (reasonEl) reasonEl.value = '';
    loadEconomyAdmin();
    loadUsers();
  } catch (e) { if (out) out.textContent = '❌ 操作失败，请检查网络'; }
}
async function loadEventsAdmin() {
  const box = document.getElementById('eventsAdminList');
  try {
    const data = await fetch('api/events.php?action=list', {cache:'no-store'}).then(r => r.json());
    if (data && data.error) {
      if (box) box.innerHTML = '<div class="tiny-empty">' + escapeHtml(data.error) + '</div>';
      return;
    }
    // 文件节日列表
    const fbox = document.getElementById('festivalAdminList');
    if (fbox) {
      const files = (data && data.festivals) || [];
      if (!files.length) {
        fbox.innerHTML = '<div class="tiny-empty">festivals/ 里还没有节日文件；上传一个 HTML 就会自动生效</div>';
      } else {
        fbox.innerHTML = files.map(f => `<div class="event-admin-row">
          <div class="event-admin-head">
            <b>🎪 ${escapeHtml(f.title || f.id)} <span style="font-weight:400;color:var(--text-secondary);font-size:11.5px">· ${escapeHtml(f.file)}</span></b>
            <span class="st-badge ${f.active ? 'on' : ''}">${f.active ? '✅ 生效中' : '⏳ 未生效/已停用'}</span>
          </div>
          <div style="font-size:12px;color:var(--text-secondary);line-height:1.7;margin-bottom:8px">
            ${f.desc ? escapeHtml(f.desc) + '<br>' : ''}
            时间：${escapeHtml(f.start || '文件在即生效')} ~ ${escapeHtml(f.end || '长期')} · 模式：${escapeHtml(f.mode)} · ${f.wishes ? '支持许愿' : '纯展示'}
          </div>
          <div class="form-inline">
            ${ADMIN_IS_SUPER
              ? `<button class="btn-sm danger" onclick="adminDeleteFestival('${escapeHtml(f.file)}', this)">🗑️ 删除这个节日文件</button><span style="font-size:11.5px;color:var(--text-secondary)">删掉文件后，首页特效会立刻消失</span>`
              : `<span style="font-size:11.5px;color:var(--text-secondary)">🔒 删除节日文件属于破坏性操作，仅超级管理员可用</span>`}
          </div>
        </div>`).join('');
      }
    }
    if (!box) return;
    const events = (data && data.events) || [];
    if (!events.length) { box.innerHTML = '<div class="tiny-empty">暂无内置活动</div>'; return; }
    box.innerHTML = events.map(ev => `<div class="event-admin-row" data-id="${escapeHtml(ev.id)}">
      <div class="event-admin-head"><b>🎮 ${escapeHtml(ev.title || ev.id)}</b><span>${escapeHtml(ev.type)}</span></div>
      <div class="form-inline" style="flex-wrap:wrap;margin-bottom:8px">
        <input type="text" class="ev-title" value="${escapeHtml(ev.title || '')}" placeholder="活动标题" style="flex:1;min-width:150px">
        <input type="text" class="ev-desc" value="${escapeHtml(ev.desc || '')}" placeholder="活动说明" style="flex:2;min-width:180px">
      </div>
      <div class="form-inline" style="flex-wrap:wrap">
        <label style="font-size:12px;color:var(--text-secondary)">开始 <input type="text" class="ev-start" value="${escapeHtml(ev.start || '')}" placeholder="2026-12-20 00:00" style="width:150px;margin-left:4px"></label>
        <label style="font-size:12px;color:var(--text-secondary)">结束 <input type="text" class="ev-end" value="${escapeHtml(ev.end || '')}" placeholder="2026-12-27 23:59" style="width:150px;margin-left:4px"></label>
        <label style="font-size:12px;color:var(--text-secondary)"><input type="checkbox" class="ev-enabled" ${ev.enabled ? 'checked' : ''}> 启用</label>
        <button class="btn-sm primary" onclick="adminSaveEvent('${escapeHtml(ev.id)}', this)">💾 保存活动</button>
        <span class="ev-msg" style="font-size:12px;color:var(--text-secondary)"></span>
      </div>
    </div>`).join('');
  } catch (e) {
    if (box) box.innerHTML = '<div class="tiny-empty">活动配置加载失败</div>';
  }
}
async function adminUploadFestival() {
  const inp = document.getElementById('festivalUploadInput');
  const msg = document.getElementById('festivalUploadMsg');
  if (!inp || !inp.files || !inp.files.length) { if (msg) msg.textContent = '请先选择一个 .html 文件'; return; }
  const fd = new FormData();
  fd.append('file', inp.files[0]);
  if (msg) msg.textContent = '上传中…';
  try {
    const res = await fetch('api/events.php?action=upload_festival', { method: 'POST', body: fd });
    const data = await res.json();
    if (data.error) { if (msg) msg.textContent = '❌ ' + data.error; return; }
    if (msg) msg.textContent = '✅ 已上传，按文件里的时间自动生效';
    inp.value = '';
    loadEventsAdmin();
  } catch (e) { if (msg) msg.textContent = '❌ 上传失败，请检查网络'; }
}
async function adminDeleteFestival(file, btn) {
  if (!confirm('确定删除节日文件 ' + file + '？删除后对应特效会立即消失（重新上传即可恢复）')) return;
  try {
    const res = await fetch('api/events.php?action=delete_festival', {
      method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ file })
    });
    const data = await res.json();
    if (data.error) { alert(data.error); return; }
    loadEventsAdmin();
  } catch (e) { alert('删除失败'); }
}

// ===== build v: 存储分级管理 =====
function stEsc(s) { return escapeHtml(String(s == null ? '' : s)); }
function stRoomRow(r, kind) {
  const canDel = !r.is_lobby && !r.server_id && kind !== 'channel';
  return `<div class="st-room">
    <div class="st-room-main">
      <span class="st-ico">${r.is_lobby ? '🏠' : (r.locked ? '🔒' : (kind === 'channel' ? '#' : '💬'))}</span>
      <div class="st-room-info">
        <b>${stEsc(r.name)} ${r.is_lobby ? '<em class="st-tag">系统大厅</em>' : ''}</b>
        <i>${r.owner_name ? '创建者 ' + stEsc(r.owner_name) + ' · ' : ''}${r.msg_count} 条消息 · ${stEsc(r.bytes_fmt)}${r.last_time ? ' · 最后 ' + stEsc(r.last_time.slice(5, 16)) : ''}</i>
      </div>
    </div>
    <div class="st-ops">
      ${ADMIN_IS_SUPER
        ? `<button class="btn-sm" onclick="adminStorageClearRoom('${stEsc(r.id)}', this)">🧹 清空消息</button>${canDel ? `<button class="btn-sm danger" onclick="adminStorageDeleteRoom('${stEsc(r.id)}', this)">🗑️ 删除群聊</button>` : ''}`
        : '<span class="st-badge">🔒 清空/删除仅超管可用</span>'}
    </div>
  </div>`;
}
function stServerCard(s) {
  const chans = (s.channels || []).map(c => stRoomRow(c, 'channel')).join('') || '<div class="st-empty">这个服务器还没有频道</div>';
  return `<details class="st-server" open>
    <summary>
      <span class="st-ico">🖥️</span>
      <span class="st-srv-name"><b>${stEsc(s.name)}</b><i>服主 ${stEsc(s.owner_name || '—')} · ${s.member_count} 成员 · ${s.channel_count} 频道 · ${s.msg_count} 条消息 · ${stEsc(s.bytes_fmt)}</i></span>
    </summary>
    <div class="st-channels">${chans}</div>
  </details>`;
}
async function loadStorageAdmin() {
  const root = document.getElementById('storageRoot');
  if (!root) return;
  root.innerHTML = '<div class="tiny-empty">加载存储结构…</div>';
  try {
    const d = await fetch('api/admin.php?action=storage_tree', { cache: 'no-store' }).then(r => r.json());
    if (d.error) { root.innerHTML = '<div class="tiny-empty">' + stEsc(d.error) + '</div>'; return; }
    const r = d.root || {};
    const t = d.totals || {};
    const coms = (r.direct_communities || []).map(c => `<details class="st-com" open>
      <summary><span class="st-ico">🏛️</span><span class="st-srv-name"><b>${stEsc(c.name)}</b><i>社区创建者 ${stEsc(c.owner_name || '—')} · ${c.server_count} 个服务器 · ${c.msg_count} 条消息 · ${stEsc(c.bytes_fmt)}</i></span></summary>
      <div class="st-com-body">${(c.servers || []).map(stServerCard).join('') || '<div class="st-empty">这个社区还没有挂服务器</div>'}</div>
    </details>`).join('');
    const directSrvs = (r.direct_servers || []).map(stServerCard).join('');
    const directRooms = (r.direct_rooms || []).map(x => stRoomRow(x, 'room')).join('');
    const filesHtml = (d.files || []).map(f => `<span class="st-file">${stEsc(f.name)} <b>${stEsc(f.bytes_fmt)}</b></span>`).join('');
    root.innerHTML = `
      <div class="st-totals">
        <div><b>${t.communities || 0}</b><span>社区</span></div>
        <div><b>${t.servers || 0}</b><span>服务器</span></div>
        <div><b>${t.rooms || 0}</b><span>房间 / 频道</span></div>
        <div><b>${t.messages || 0}</b><span>消息总数</span></div>
        <div><b>${stEsc(t.bytes_fmt || '0 B')}</b><span>逻辑占用</span></div>
        <div><b>${stEsc(t.message_bytes_file_fmt || '0 B')}</b><span>messages.json</span></div>
      </div>
      <div class="st-root-card">
        <div class="st-root-head"><span class="st-ico big">🌐</span><div><b>${stEsc(r.name || 'ChatLite 主服务器')}（含系统大厅）</b><i>整站存储根节点</i></div></div>
        <div class="st-root-sec">
          <div class="st-sec-title">🏠 系统大厅</div>
          ${r.lobby ? stRoomRow(r.lobby, 'lobby') : '<div class="st-empty">没有大厅</div>'}
        </div>
        <div class="st-root-sec">
          <div class="st-sec-title">🏛️ 用户社区 <em>${(r.direct_communities || []).length}</em></div>
          ${coms || '<div class="st-empty">还没有社区（版主可创建社区，社区下挂多个服务器）</div>'}
        </div>
        <div class="st-root-sec">
          <div class="st-sec-title">🖥️ 直接挂在主服务器下的用户服务器 <em>${(r.direct_servers || []).length}</em></div>
          ${directSrvs || '<div class="st-empty">还没有直接归属主服务器的用户服务器</div>'}
        </div>
        <div class="st-root-sec">
          <div class="st-sec-title">💬 主服务器下的用户群聊（不属于服务器的普通群聊） <em>${(r.direct_rooms || []).length}</em></div>
          ${directRooms || '<div class="st-empty">还没有普通群聊</div>'}
        </div>
      </div>
      <div class="st-files"><span class="st-sec-title" style="margin:0">📦 数据文件</span>${filesHtml}</div>`;
  } catch (e) {
    root.innerHTML = '<div class="tiny-empty">存储结构加载失败</div>';
  }
}
async function adminStorageClearRoom(rid, btn) {
  const row = btn && btn.closest('.st-room');
  const name = (row && row.querySelector('.st-room-info b') ? row.querySelector('.st-room-info b').textContent : rid).trim();
  if (!confirm('清空「' + name + '」里的全部聊天消息？房间本身保留，此操作不可撤销')) return;
  try {
    const res = await fetch('api/admin.php?action=storage_clear_room', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ room: rid }) });
    const d = await res.json();
    if (d.error) { alert(d.error); return; }
    loadStorageAdmin(); loadStats();
  } catch (e) { alert('清空失败'); }
}
async function adminStorageDeleteRoom(rid, btn) {
  const row = btn && btn.closest('.st-room');
  const name = (row && row.querySelector('.st-room-info b') ? row.querySelector('.st-room-info b').textContent : rid).trim();
  if (!confirm('删除普通群聊「' + name + '」及其全部消息？此操作不可撤销')) return;
  try {
    const res = await fetch('api/admin.php?action=storage_delete_room', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ room: rid }) });
    const d = await res.json();
    if (d.error) { alert(d.error); return; }
    loadStorageAdmin(); loadStats(); loadRooms();
  } catch (e) { alert('删除失败'); }
}
async function adminSaveEvent(id, btn) {
  const row = btn && btn.closest('.event-admin-row');
  if (!row) return;
  const payload = {
    id,
    title: row.querySelector('.ev-title').value.trim(),
    desc: row.querySelector('.ev-desc').value.trim(),
    start: row.querySelector('.ev-start').value.trim(),
    end: row.querySelector('.ev-end').value.trim(),
    enabled: row.querySelector('.ev-enabled').checked,
  };
  const msg = row.querySelector('.ev-msg');
  try {
    const res = await fetch('api/events.php?action=save', {method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(payload)});
    const data = await res.json();
    if (data.error) { if (msg) msg.textContent = '❌ ' + data.error; return; }
    if (msg) msg.textContent = '✅ 已保存，立即生效';
  } catch (e) { if (msg) msg.textContent = '❌ 保存失败'; }
}

document.addEventListener('DOMContentLoaded', () => {
  const sel = document.getElementById('logLimitSelect');
  if (sel) sel.value = String(logLimit);
  const lbl = document.getElementById('logCountLabel');
  if (lbl) lbl.textContent = String(logLimit);
});

// 导入数据
async function importData() {
  const fileInput = document.getElementById('importFile');
  if (!fileInput.files.length) { alert('请先选择备份 JSON 文件'); return; }
  if (!confirm('导入将覆盖当前所有数据，确定继续？')) return;
  const formData = new FormData();
  formData.append('file', fileInput.files[0]);
  try {
    const res = await fetch('api/admin.php?action=import', { method: 'POST', body: formData });
    const data = await res.json();
    if (data.error) { alert(data.error); return; }
    alert(data.message || '导入成功');
    loadStats(); loadUsers(); loadRooms();
  } catch(e) { alert('导入失败'); }
}

// 手动清理过期临时文件（聊天图片/语音 6 小时后自动删除）
async function runCleanup() {
  try {
    const res = await fetch('api/cleanup.php', { cache: 'no-store' });
    const data = await res.json();
    if (data.error) { alert(data.error); return; }
    alert('已清理 ' + (data.removed || 0) + ' 个过期文件（图片/语音，6 小时自动过期）');
  } catch (e) { alert('清理失败'); }
}

// 清空所有数据（多次确认）
async function clearAll() {
  if (!confirm('⚠️ 此操作将清空网站全部数据（用户 / 房间 / 消息 / 日志）！\n此操作不可撤销，确定继续？')) return;
  const phrase = prompt('为防止误操作，请输入大写 CONFIRM 以确认清空：');
  if (phrase !== 'CONFIRM') { alert('确认短语不正确，已取消'); return; }
  if (!confirm('最后一次确认：真的要清空所有数据吗？')) return;
  try {
    const res = await fetch('api/admin.php?action=clear_all', {
      method: 'POST',
      headers: {'Content-Type': 'application/json'},
      body: '{}'
    });
    const data = await res.json();
    if (data.error) { alert(data.error); return; }
    alert(data.message || '已清空');
    loadStats(); loadUsers(); loadRooms();
  } catch(e) { alert('操作失败'); }
}

function escapeHtml(str) {
  const div = document.createElement('div');
  div.textContent = str || '';
  return div.innerHTML;
}
