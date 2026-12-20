/**
 * ChatLite · 服务器工作区（build u）
 * 真正的 Discord 式工作区：左侧 rail 只放服务器，点服务器后侧栏切换为该服务器的频道列表，
 * 主区域显示对应的服务器频道；主页（小鸟）则回到好友私信 + 群聊。
 * 数据接口：api/servers.php / api/chat.php / api/sidebar.php / api/communities.php / api/bots.php
 */
(function () {
  'use strict';

  var srvList = [];
  var activeId = '';
  var activeServer = null;
  var activeRoom = '';
  var manageId = '';
  var railTimer = null;

  function $(id) { return document.getElementById(id); }
  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function toastW(msg) { if (typeof window.toast === 'function') window.toast(msg); }
  async function getJSON(url) {
    var r = await fetch(url, { cache: 'no-store', credentials: 'same-origin' });
    return r.json();
  }
  async function postJSON(url, body) {
    var r = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body || {}), credentials: 'same-origin' });
    return r.json();
  }

  function colorOf(str) {
    var h = 0;
    str = String(str || '');
    for (var i = 0; i < str.length; i++) h = (h * 31 + str.charCodeAt(i)) >>> 0;
    return 'srv-c' + (h % 6);
  }
  function initialOf(name) {
    var t = String(name || 'S').trim();
    return t ? t.charAt(0).toUpperCase() : 'S';
  }

  async function loadServers() {
    try {
      var d = await getJSON('api/servers.php?action=list');
      srvList = (d && d.servers) || [];
    } catch (e) { srvList = []; }
    if (activeId) {
      var hit = null;
      for (var i = 0; i < srvList.length; i++) if (srvList[i].id === activeId) { hit = srvList[i]; break; }
      if (hit) activeServer = hit;
      else { activeId = ''; activeServer = null; }
    }
    renderRail();
  }

  function renderRail() {
    var box = $('railServers');
    if (!box) return;
    var inView = document.body.classList.contains('view-open');
    box.innerHTML = srvList.map(function (s) {
      var on = s.id === activeId && document.body.classList.contains('server-mode') && !inView;
      return '<button type="button" class="rail-btn rail-srv ' + colorOf(s.id) + (on ? ' active' : '') + '" data-srv-id="' + esc(s.id) + '" title="' + esc(s.name) + '" onclick="wsEnterServer(\'' + esc(s.id) + '\')">' +
        '<span class="rail-srv-letter">' + esc(initialOf(s.name)) + '</span></button>';
    }).join('');
    if (typeof window.sbRailPruneNow === 'function') setTimeout(window.sbRailPruneNow, 0);
  }

  function wsSyncRail() {
    var inView = document.body.classList.contains('view-open');
    var inServer = document.body.classList.contains('server-mode');
    document.querySelectorAll('.rail-srv').forEach(function (b) {
      b.classList.toggle('active', inServer && !inView && b.dataset.srvId === activeId);
    });
    var brand = $('rail-chat');
    if (brand) {
      var activeViewIcon = document.querySelector('.rail-btn[data-rail].active');
      var homeActive = !inView && !inServer && !activeViewIcon;
      brand.classList.toggle('active', !!homeActive);
    }
  }

  function findServer(id) {
    for (var i = 0; i < srvList.length; i++) if (srvList[i].id === id) return srvList[i];
    return null;
  }
  function findServerByRoom(rid) {
    for (var i = 0; i < srvList.length; i++) {
      var chs = srvList[i].channels || [];
      for (var j = 0; j < chs.length; j++) if (chs[j].id === rid) return srvList[i];
    }
    return null;
  }

  function renderServerSidebar() {
    var s = activeServer;
    var box = $('serverSidebar');
    if (!box) return;
    if (!s) { box.hidden = true; return; }
    box.hidden = false;
    var icon = $('wsServerIcon');
    if (icon) { icon.textContent = initialOf(s.name); icon.className = 'ws-icon ' + colorOf(s.id); }
    var nm = $('wsServerName'); if (nm) nm.textContent = s.name || '服务器';
    var ds = $('wsServerDesc'); if (ds) ds.textContent = s.desc || (s.can_manage ? '你是这个服务器的管理员' : '服务器成员');
    var acts = $('wsActions');
    if (acts) {
      var btns = [];
      if (s.can_manage) {
        btns.push('<button type="button" onclick="wsCopyInvite()">🔗 邀请</button>');
        btns.push('<button type="button" onclick="wsOpenBot()">🤖 AI 机器人</button>');
      }
      btns.push('<button type="button" onclick="openAppView(\'servers\')">🧭 服务器广场</button>');
      acts.innerHTML = btns.join('');
    }
    var addBtn = $('wsAddChannelBtn');
    if (addBtn) addBtn.style.display = s.can_manage ? '' : 'none';
    var chs = s.channels || [];
    var list = $('wsChannels');
    if (list) {
      list.innerHTML = chs.length ? chs.map(function (c) {
        var on = c.id === activeRoom || c.id === activeCurrentRoom();
        return '<button type="button" class="ws-chan' + (on ? ' active' : '') + '" data-room="' + esc(c.id) + '" data-server-id="' + esc(s.id) + '" data-server-name="' + esc(s.name) + '" data-name="' + esc(c.name) + '" data-desc="' + esc(c.desc || '') + '" data-locked="' + (c.locked ? '1' : '0') + '" onclick="wsSelectChannel(\'' + esc(c.id) + '\')">' +
          '<span class="ws-hash">' + (c.locked ? '🔒' : '#') + '</span><span class="ws-chan-name">' + esc(c.name) + '</span></button>';
      }).join('') : '<div class="ws-empty">还没有频道' + (s.can_manage ? '，点上方 ＋ 新建一个' : '') + '</div>';
    }
    var ml = $('wsMembersLine');
    if (ml) {
      var cnt = (s.members || []).length;
      ml.innerHTML = '<span>👥 ' + cnt + ' 名成员</span>' + (s.can_manage ? '<button type="button" onclick="wsOpenManage()">⚙️ 设置</button>' : '<button type="button" onclick="wsOpenManage()">查看成员</button>');
    }
  }

  function activeCurrentRoom() {
    try { return (typeof currentRoom !== 'undefined' && currentRoom) ? currentRoom : ''; } catch (e) { return ''; }
  }

  async function wsEnterServer(id, roomId) {
    if (typeof window.closeAppView === 'function' && document.body.classList.contains('view-open')) {
      try { window.closeAppView(); } catch (e) {}
    }
    if (typeof window.closeDrawer === 'function') { try { window.closeDrawer(); } catch (e) {} }
    await loadServers();
    var s = findServer(id);
    if (!s) { toastW('服务器不存在或你已不在其中'); return; }
    activeId = id; activeServer = s;
    document.body.classList.add('server-mode');
    renderRail(); renderServerSidebar(); wsSyncRail();
    var chs = s.channels || [];
    if (!chs.length) { document.body.classList.remove('mobile-room-selected'); return; }
    var target = roomId;
    if (!target) {
      for (var i = 0; i < chs.length; i++) if (chs[i].id === activeCurrentRoom()) { target = chs[i].id; break; }
    }
    if (!target) target = chs[0].id;
    if (window.innerWidth <= 880 && !roomId) {
      // 手机端先看到服务器频道列表，点频道再进聊天
      document.body.classList.remove('mobile-room-selected');
      activeRoom = target;
      renderServerSidebar();
      return;
    }
    wsSelectChannel(target);
  }

  function wsSelectChannel(rid) {
    var s = activeServer;
    if (!s) return;
    activeRoom = rid;
    if (typeof window.closeAppView === 'function' && document.body.classList.contains('view-open')) {
      try { window.closeAppView(); } catch (e) {}
    }
    document.querySelectorAll('.ws-chan').forEach(function (b) { b.classList.toggle('active', b.dataset.room === rid); });
    if (typeof window.switchRoom === 'function') window.switchRoom(rid);
  }

  function wsEnterRoomById(rid) {
    // 从服务器广场 / 邀请 / 链接进入：先确认服务器列表里有这个频道
    function go() {
      var s = findServerByRoom(rid);
      if (!s) return false;
      wsEnterServer(s.id, rid);
      return true;
    }
    if (go()) return true;
    loadServers().then(function () {
      if (!go()) toastW('找不到这个频道，可能已被删除或你没有权限');
    });
    return true;
  }

  function wsGoHome() {
    if (typeof window.closeAppView === 'function' && document.body.classList.contains('view-open')) {
      try { window.closeAppView(); } catch (e) {}
    }
    if (typeof window.closeDrawer === 'function') { try { window.closeDrawer(); } catch (e) {} }
    document.body.classList.remove('server-mode');
    document.body.classList.remove('in-server-channel');
    var box = $('serverSidebar'); if (box) box.hidden = true;
    activeId = ''; activeServer = null; activeRoom = '';
    wsSyncRail();
    document.body.classList.remove('mobile-room-selected');
    // 点小鸟 / ChatLite 一律回主页（全站发现页），不再停在某个群聊里
    if (typeof window.openHome === 'function') { try { window.openHome(); return; } catch (e) {} }
    if (typeof window.openAppView === 'function' && window.openAppView !== wsGoHome) { try { window.openAppView('servers'); return; } catch (e) {} }
    if (typeof window.switchRoom === 'function') window.switchRoom('lobby');
  }

  // 进入任意房间时由 chat.js 回调：服务器频道保持 server-mode，普通群聊自动退出服务器模式
  function wsOnRoomEntered(roomId, el) {
    var sid = el && el.dataset ? el.dataset.serverId : '';
    var box = $('serverSidebar');
    if (sid) {
      activeId = sid;
      activeRoom = roomId;
      document.body.classList.add('server-mode');
      document.body.classList.add('in-server-channel');
      if (box) box.hidden = false;
      if (!activeServer || activeServer.id !== sid) {
        var hit = findServer(sid);
        if (hit) activeServer = hit;
      }
      if (activeServer) renderServerSidebar();
      wsSyncRail();
    } else {
      document.body.classList.remove('server-mode');
      document.body.classList.remove('in-server-channel');
      if (box) box.hidden = true;
      activeId = ''; activeServer = null; activeRoom = '';
      wsSyncRail();
      document.querySelectorAll('.ws-chan').forEach(function (b) { b.classList.remove('active'); });
    }
  }

  function wsQuickCreateServer() {
    if (typeof window.openAppView === 'function') window.openAppView('mine');
    setTimeout(function () {
      try { if (typeof window.srvOpenCreate === 'function') window.srvOpenCreate(); } catch (e) {}
    }, 160);
  }

  // ---------- 侧栏快捷：邀请 / AI / 新建频道 ----------
  async function wsCopyInvite() {
    var s = activeServer;
    if (!s) return;
    var code = s.invite_code || '';
    if (!code) {
      try {
        var d = await getJSON('api/servers.php?action=get&id=' + encodeURIComponent(s.id));
        if (d && d.server) code = d.server.invite_code || '';
      } catch (e) {}
    }
    if (!code) { toastW('没有可用邀请码'); return; }
    if (typeof window.copyText === 'function') window.copyText(code); else toastW('邀请码：' + code);
  }
  function wsOpenBot() {
    if (!activeId) return;
    if (typeof window.openBotSheet === 'function') window.openBotSheet(activeId);
  }
  function wsAddChannelSheet() {
    var s = activeServer;
    if (!s) return;
    if (!s.can_manage) { toastW('只有服主或管理员可以新建频道'); return; }
    if (typeof window.openSheet !== 'function') return;
    window.openSheet('新建频道 · ' + s.name, '<div class="ws-form-box"><label>频道名称</label><input type="text" id="wsNewChannelName" maxlength="20" placeholder="例如：闲聊 / 公告 / 资源"><div class="srv-row-btns"><button class="vh-btn primary" onclick="wsSubmitChannel()">创建频道</button></div></div>');
  }
  async function wsSubmitChannel() {
    var inp = $('wsNewChannelName');
    var name = (inp && inp.value || '').trim();
    if (!name) { toastW('请输入频道名'); return; }
    var d = await postJSON('api/servers.php?action=add_channel', { id: activeId, name: name });
    if (d.error) { toastW(d.error); return; }
    if (typeof window.closeSheet === 'function') window.closeSheet();
    toastW('频道已创建 # ' + name);
    await loadServers();
    var s = findServer(activeId);
    if (s) { activeServer = s; renderServerSidebar(); }
  }

  // ---------- 服务器设置弹层 ----------
  async function wsOpenManage(sid) {
    manageId = sid || activeId;
    if (!manageId) return;
    var reqs = [
      getJSON('api/servers.php?action=get&id=' + encodeURIComponent(manageId)),
      getJSON('api/communities.php?action=list').catch(function () { return {}; }),
      getJSON('api/bots.php?action=get&server_id=' + encodeURIComponent(manageId)).catch(function () { return {}; })
    ];
    var res = await Promise.all(reqs);
    if (res[0].error) { toastW(res[0].error); return; }
    var s = res[0].server;
    var coms = ((res[1] && res[1].communities) || []).filter(function (c) { return c.can_manage; });
    var bot = (res[2] && res[2].bot) || null;
    if (typeof window.openSheet !== 'function') return;
    window.openSheet((s.name || '服务器') + ' · 服务器设置', wsManageHtml(s, coms, bot));
  }

  function wsManageHtml(s, coms, bot) {
    var chs = (s.channels || []).map(function (c) {
      return '<div class="srv-item"><span class="ws-mi-name"># ' + esc(c.name) + (c.locked ? ' 🔒' : '') + '</span>' +
        (s.can_manage && (s.channels || []).length > 1 ? '<button class="srv-mini danger" onclick="wsDeleteChannel(\'' + esc(c.id) + '\')">删除</button>' : '') + '</div>';
    }).join('') || '<div class="tiny-empty">还没有频道</div>';
    var mems = (s.members || []).map(function (m) {
      return '<span class="srv-chip">' + (m.role === 'owner' ? '👑 ' : '') + esc(m.name) +
        (s.can_manage && m.role !== 'owner' ? ' <button class="srv-chip-x" onclick="wsRemoveMember(\'' + esc(m.id) + '\')" title="移除">×</button>' : '') + '</span>';
    }).join('');
    var botLine = bot && bot.enabled
      ? '<span class="ws-ok">已启用</span> · ' + esc(bot.model || '默认模型') + ' · 触发词 <code>' + esc(bot.trigger || 'AI:') + '</code>'
      : (bot ? '<span class="ws-off">已配置但未启用</span>' : '<span class="ws-off">未配置</span>');
    var comOpts = '<option value="">不归属社区</option>' + coms.map(function (c) {
      return '<option value="' + esc(c.id) + '"' + (s.community_id === c.id ? ' selected' : '') + '>🏛️ ' + esc(c.name) + '</option>';
    }).join('');
    var adminPart = s.can_manage ? '' +
      '<div class="srv-sec-title">基本设置</div>' +
      '<input class="srv-input" id="wsMName" maxlength="30" value="' + esc(s.name) + '" placeholder="服务器名称">' +
      '<input class="srv-input" id="wsMDesc" maxlength="120" value="' + esc(s.desc || '') + '" placeholder="服务器简介">' +
      '<div class="srv-row-btns"><button class="vh-btn primary" onclick="wsSaveBasics()">保存基本设置</button></div>' +
      '<div class="srv-sec-title">所属社区</div>' +
      '<div class="srv-inline"><select class="srv-input" id="wsMCom">' + comOpts + '</select><button class="vh-btn" onclick="wsSaveCom()">保存归属</button></div>' +
      '<div class="srv-sec-title">邀请码</div>' +
      '<div class="srv-inline"><code class="srv-code" id="wsMInvite">' + esc(s.invite_code || '—') + '</code>' +
      '<button class="vh-btn" onclick="wsCopyCode()">复制</button><button class="vh-btn" onclick="wsRegenInvite()">重置</button></div>' +
      '<div class="srv-sec-title">AI 机器人</div>' +
      '<div class="ws-bot-card"><div class="ws-bot-info">' + botLine + '<div class="ws-bot-note">支持任意 OpenAI 兼容接口，也可以直接接 <b>OpenClaw Gateway</b>：先开启 <code>gateway.http.endpoints.chatCompletions.enabled: true</code>，地址填 <code>http://127.0.0.1:18789/v1/chat/completions</code>，模型填 <code>openclaw</code> 或 <code>openclaw:&lt;agentId&gt;</code>，Key 填 Gateway Token。</div></div>' +
      '<button class="vh-btn primary" onclick="wsOpenBot()">🤖 配置 AI / OpenClaw</button></div>' : '';

    var chManage = s.can_manage ? '<div class="srv-inline"><input class="srv-input" id="wsMNewChan" maxlength="20" placeholder="新频道名（如：闲聊）"><button class="vh-btn primary" onclick="wsAddChannelFromManage()">＋ 加频道</button></div>' : '';
    var memManage = s.can_manage ? '<div class="srv-inline"><input class="srv-input" id="wsMAddMember" maxlength="40" placeholder="用户编码 / 用户 ID"><button class="vh-btn primary" onclick="wsAddMember()">＋ 加成员</button></div>' : '';
    var leaveBtn = (!s.is_owner && s.is_member) ? '<button class="vh-btn" onclick="wsLeaveServer(\'' + esc(s.id) + '\')">退出服务器</button>' : '';
    var danger = s.can_manage ? '<button class="vh-btn srv-danger" onclick="wsDeleteServer(\'' + esc(s.id) + '\')">解散服务器</button>' : '';

    return '<div class="ws-manage" data-server="' + esc(s.id) + '">' +
      '<div class="ws-manage-head"><div class="ws-icon ' + colorOf(s.id) + '">' + esc(initialOf(s.name)) + '</div><div><b>' + esc(s.name) + '</b><div class="srv-desc">' + esc(s.desc || '没有简介') + ' · ' + (s.channels || []).length + ' 个频道 · ' + (s.members || []).length + ' 名成员' + (s.community_name ? ' · 🏛️ ' + esc(s.community_name) : '') + '</div></div></div>' +
      adminPart +
      '<div class="srv-sec-title">频道（' + (s.channels || []).length + '）</div>' +
      '<div class="srv-list">' + chs + '</div>' + chManage +
      '<div class="srv-sec-title">成员（' + (s.members || []).length + '）</div>' +
      '<div class="srv-chips">' + mems + '</div>' + memManage +
      '<div class="srv-danger-row">' + leaveBtn + danger + '</div>' +
      '</div>';
  }

  async function wsAfterChange() {
    await loadServers();
    if (activeId) {
      activeServer = findServer(activeId);
      renderRail(); renderServerSidebar(); wsSyncRail();
    } else renderRail();
    if (manageId) wsOpenManage(manageId);
  }
  async function wsSaveBasics() {
    var name = (($('wsMName') || {}).value || '').trim();
    var desc = (($('wsMDesc') || {}).value || '').trim();
    if (!name) { toastW('请填写服务器名称'); return; }
    var d = await postJSON('api/servers.php?action=update', { id: manageId, name: name, desc: desc });
    if (d.error) { toastW(d.error); return; }
    toastW('服务器设置已保存'); wsAfterChange();
  }
  async function wsSaveCom() {
    var sel = $('wsMCom'); var cid = sel ? sel.value : '';
    var d = await postJSON(cid ? 'api/communities.php?action=add_server' : 'api/communities.php?action=remove_server', cid ? { community_id: cid, server_id: manageId } : { server_id: manageId });
    if (d.error) { toastW(d.error); return; }
    toastW(cid ? '已加入社区' : '已移出社区'); wsAfterChange();
  }
  function wsCopyCode() { var el = $('wsMInvite'); if (el) { if (typeof window.copyText === 'function') window.copyText(el.textContent); else toastW(el.textContent); } }
  async function wsRegenInvite() {
    var d = await postJSON('api/servers.php?action=regen_invite', { id: manageId });
    if (d.error) { toastW(d.error); return; }
    toastW('邀请码已重置'); wsAfterChange();
  }
  async function wsAddChannelFromManage() {
    var inp = $('wsMNewChan'); var name = (inp && inp.value || '').trim();
    if (!name) { toastW('请输入频道名'); return; }
    var d = await postJSON('api/servers.php?action=add_channel', { id: manageId, name: name });
    if (d.error) { toastW(d.error); return; }
    toastW('频道已创建'); wsAfterChange();
  }
  async function wsDeleteChannel(rid) {
    if (typeof confirm === 'function' && !confirm('删除该频道及其消息？')) return;
    var d = await postJSON('api/servers.php?action=delete_channel', { id: manageId, room: rid });
    if (d.error) { toastW(d.error); return; }
    toastW('频道已删除');
    await loadServers();
    if (activeId) {
      activeServer = findServer(activeId);
      var chs = (activeServer && activeServer.channels) || [];
      if (activeRoom === rid || activeCurrentRoom() === rid) {
        if (chs.length) wsSelectChannel(chs[0].id);
        else document.body.classList.remove('in-server-channel');
      }
      renderRail(); renderServerSidebar(); wsSyncRail();
    }
    wsOpenManage(manageId);
  }
  async function wsAddMember() {
    var inp = $('wsMAddMember'); var code = (inp && inp.value || '').trim();
    if (!code) { toastW('请输入用户编码或 ID'); return; }
    var d = await postJSON('api/servers.php?action=add_member', { id: manageId, code: code });
    if (d.error) { toastW(d.error); return; }
    toastW('已添加成员'); wsAfterChange();
  }
  async function wsRemoveMember(uid) {
    var d = await postJSON('api/servers.php?action=remove_member', { id: manageId, user: uid });
    if (d.error) { toastW(d.error); return; }
    toastW('已移除成员'); wsAfterChange();
  }
  async function wsDeleteServer(sid) {
    if (typeof confirm === 'function' && !confirm('确定解散该服务器？所有频道和消息都会被删除。')) return;
    var d = await postJSON('api/servers.php?action=delete', { id: sid });
    if (d.error) { toastW(d.error); return; }
    toastW('服务器已解散');
    if (typeof window.closeSheet === 'function') window.closeSheet();
    manageId = '';
    if (activeId === sid) wsGoHome();
    await loadServers(); renderRail(); wsSyncRail();
  }
  async function wsLeaveServer(sid) {
    if (typeof confirm === 'function' && !confirm('确定退出该服务器？')) return;
    var d = await postJSON('api/servers.php?action=leave', { id: sid });
    if (d.error) { toastW(d.error); return; }
    toastW('已退出服务器');
    if (typeof window.closeSheet === 'function') window.closeSheet();
    manageId = '';
    if (activeId === sid) wsGoHome();
    await loadServers(); renderRail(); wsSyncRail();
  }

  async function bootWorkspace() {
    await loadServers();
    wsSyncRail();
    // 切换视图/关闭视图时刷新 rail 高亮
    var _open = window.openAppView;
    if (typeof _open === 'function' && !_open.__wsWrapped) {
      // openAppView 内部已调用 setRailActive，配合 wsSyncRail 就能处理
    }
  }

  window.wsEnterServer = wsEnterServer;
  window.wsSelectChannel = wsSelectChannel;
  window.wsEnterRoomById = wsEnterRoomById;
  window.wsGoHome = wsGoHome;
  window.wsSyncRail = wsSyncRail;
  window.wsQuickCreateServer = wsQuickCreateServer;
  window.wsCopyInvite = wsCopyInvite;
  window.wsOpenBot = wsOpenBot;
  window.wsAddChannelSheet = wsAddChannelSheet;
  window.wsSubmitChannel = wsSubmitChannel;
  window.wsOpenManage = wsOpenManage;
  window.wsSaveBasics = wsSaveBasics;
  window.wsSaveCom = wsSaveCom;
  window.wsCopyCode = wsCopyCode;
  window.wsRegenInvite = wsRegenInvite;
  window.wsAddChannelFromManage = wsAddChannelFromManage;
  window.wsDeleteChannel = wsDeleteChannel;
  window.wsAddMember = wsAddMember;
  window.wsRemoveMember = wsRemoveMember;
  window.wsDeleteServer = wsDeleteServer;
  window.wsLeaveServer = wsLeaveServer;
  window.goHomeWorkspace = wsGoHome;
  window.wsReload = loadServers;

  // 给 chat.js 调用：房间进入后同步工作区状态
  window.__wsOnRoomEntered = wsOnRoomEntered;

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', bootWorkspace);
  else bootWorkspace();
})();