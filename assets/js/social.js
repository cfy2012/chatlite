/* ============================================================
   ChatLite Social v2
   朋友圈 / 发现 / 通讯录 / 我 / GitHub Pages 游戏库 / 社区站点
   依赖：chat.js（toast、effectiveAvatar、openDM、switchTheme、openDrawer）
   ============================================================ */
(function () {
  'use strict';

  const $v = id => document.getElementById(id);
  const VIEWS = ['discover', 'moments', 'games', 'miniapps', 'community', 'contacts', 'me', 'favorites', 'servers', 'mine', 'api', 'points'];
  const THEME_LIST = ['default', 'dark', 'warm', 'nature', 'ocean', 'sunset'];
  const state = {
    view: null,
    games: null,
    gamesMeta: { cats: {}, canManage: false },
    gameCat: '全部',
    gameQuery: '',
    sites: null,
    sitesMeta: { canManage: false },
    moments: [],
    momentPage: 1,
    momentHasMore: false,
    friends: [],
    applies: [],
    composeImgs: [],
    favs: [],
    favPage: 1,
    favTotal: 0,
    favHasMore: false,
    favLoading: false,
  };

  function escS(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, c => ({
      '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    }[c]));
  }

  function toastS(msg) {
    if (typeof window.toast === 'function') window.toast(msg);
    else console.log('[social]', msg);
  }

  async function getJSON(url, opts) {
    const r = await fetch(url, Object.assign({ cache: 'no-store' }, opts || {}));
    return r.json();
  }
  function postJSON(url, body) {
    return getJSON(url, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body || {}) });
  }

  function pad2(n) { return n < 10 ? '0' + n : '' + n; }

  function timeText(s) {
    if (!s) return '';
    const t = new Date(String(s).replace(/-/g, '/'));
    if (isNaN(t)) return '';
    const diff = (Date.now() - t.getTime()) / 1000;
    if (diff < 60) return '刚刚';
    if (diff < 3600) return Math.floor(diff / 60) + ' 分钟前';
    if (diff < 86400) return Math.floor(diff / 3600) + ' 小时前';
    if (diff < 86400 * 7) return Math.floor(diff / 86400) + ' 天前';
    return (t.getMonth() + 1) + '月' + t.getDate() + '日 ' + pad2(t.getHours()) + ':' + pad2(t.getMinutes());
  }

  function avatarUrl(u) {
    const id = u.id || u.user_id || '';
    const a = u.avatar || '';
    if (typeof window.effectiveAvatar === 'function') return window.effectiveAvatar(id, a) || '';
    if (!a) return '';
    return a.indexOf('preset_') === 0 ? 'assets/avatars/' + a : 'uploads/avatars/' + a;
  }

  function avatarHtml(u, cls, initial) {
    const url = avatarUrl(u);
    const ch = escS((u.name || initial || '?').charAt(0));
    if (url) {
      return `<div class="${cls}"><img src="${escS(url)}" alt="" onerror="this.remove()"><span class="av-fallback">${ch}</span></div>`;
    }
    return `<div class="${cls}"><span class="av-fallback">${ch}</span></div>`;
  }

  function showEmpty(icon, text) {
    return `<div class="site-empty"><span class="se-icon">${icon}</span>${text}</div>`;
  }

  // ---------- 视图框架 ----------
  const BACK_SVG = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M15 18l-6-6 6-6"/></svg>';

  function setHead(title, actions) {
    const head = $v('viewHead');
    if (!head) return;
    head.innerHTML =
      `<button class="vh-back" onclick="closeAppView()" title="返回聊天">${BACK_SVG}</button>` +
      `<div class="vh-title">${escS(title)}</div>` +
      `<div class="vh-actions">${actions || ''}</div>`;
  }

  function setTabActive(tab) {
    document.querySelectorAll('.tabbar-btn').forEach(b => {
      b.classList.toggle('active', b.dataset.tab === tab);
    });
  }

  function setUrlView(name) {
    try {
      const u = new URL(location.href);
      if (name) u.searchParams.set('view', name);
      else u.searchParams.delete('view');
      history.replaceState(null, '', u.pathname + u.search + u.hash);
    } catch (e) {}
  }

  function openAppView(name) {
    // 「我」页面已升级为服务器中心：旧入口 / 书签统一落到服务器视图
    if (name === 'me') name = 'servers';
    if (name === 'home') name = 'servers';
    if (!VIEWS.includes(name)) name = 'discover';
    if (typeof closeDrawer === 'function') { try { closeDrawer(); } catch (e) {} }
    state.view = name;
    const layer = $v('viewLayer');
    if (!layer) return;
    layer.hidden = false;
    document.body.classList.add('view-open');
    // 手机端保留当前房间状态：关闭视图后可回到原聊天，左侧 Dock 始终可切换
    const tabMap = { contacts: 'contacts', discover: 'discover', me: 'servers', servers: 'servers', mine: 'servers', points: '' };
    setTabActive(tabMap[name] !== undefined ? tabMap[name] : (name === 'favorites' ? 'servers' : 'discover'));
    if (typeof window.setRailActive === 'function') window.setRailActive(name === 'mine' ? 'servers' : name);
    setUrlView(name);
    const body = $v('viewBody');
    body.scrollTop = 0;
    if (name === 'points') renderPoints();
    else if (name === 'discover') renderDiscover();
    else if (name === 'moments') renderMoments();
    else if (name === 'games') renderGames();
    else if (name === 'miniapps') renderMiniApps();
    else if (name === 'community') renderCommunity();
    else if (name === 'contacts') renderContacts();
    else if (name === 'me') renderMe();
    else if (name === 'favorites') renderFavorites();
    else if (name === 'servers') renderServers();
    else if (name === 'mine') renderMineView();
    else if (name === 'api') renderApiView();
  }

  function closeAppView() {
    const layer = $v('viewLayer');
    if (layer) layer.hidden = true;
    document.body.classList.remove('view-open');
    state.view = null;
    setTabActive('chat');
    if (typeof window.setRailActive === 'function') window.setRailActive('chat');
    if (typeof window.wsSyncRail === 'function') { try { window.wsSyncRail(); } catch (e) {} }
    setUrlView('');
  }

  function appSwitchTab(tab) {
    if (tab === 'chat') {
      if (typeof window.goHomeWorkspace === 'function') { window.goHomeWorkspace(); return; }
      closeAppView();
      document.body.classList.remove('mobile-room-selected');
      const roomsTab = document.querySelector('.sidebar-tab[data-pane="rooms"]');
      if (roomsTab && typeof switchSidePane === 'function') switchSidePane('rooms', roomsTab);
      return;
    }
    if (tab === 'me' || tab === 'servers') openAppView('servers');
    else if (tab === 'contacts' || tab === 'discover') openAppView(tab);
  }

  // ---------- 发现 ----------
  function renderDiscover() {
    setHead('发现', '');
    const body = $v('viewBody');
    body.innerHTML = `
      <div class="view-inner">
        <div class="discover-grid">
          <button class="discover-item" onclick="openPointsCenter()">
            <span class="di-icon">🪙</span>
            <span class="di-body"><span class="di-title">积分中心</span><span class="di-sub">签到 · 任务 · 商店 · 明细</span></span>
            <span class="di-arrow">›</span>
          </button>
          <button class="discover-item" onclick="openAppView('moments')">
            <span class="di-icon">🖼️</span>
            <span class="di-body"><span class="di-title">朋友圈</span><span class="di-sub">全员动态 · 点赞 · 评论</span></span>
            <span class="di-arrow">›</span>
          </button>
          <button class="discover-item" onclick="openAppView('games')">
            <span class="di-icon">🎮</span>
            <span class="di-body"><span class="di-title">游戏中心</span><span class="di-sub">GitHub Pages 开源游戏</span></span>
            <span class="di-arrow">›</span>
          </button>
          <button class="discover-item" onclick="openAppView('community')">
            <span class="di-icon">🌐</span>
            <span class="di-body"><span class="di-title">社区广场</span><span class="di-sub">收录大家的个人站点</span></span>
            <span class="di-arrow">›</span>
          </button>
          <button class="discover-item" onclick="openAppView('contacts')">
            <span class="di-icon">👥</span>
            <span class="di-body"><span class="di-title">通讯录</span><span class="di-sub">好友与新的朋友</span></span>
            <span class="di-arrow">›</span>
          </button>
        </div>
        <div class="section-label">快捷入口</div>
        <div class="me-list">
          <button class="me-row" onclick="openAppView('favorites')">
            <span class="mr-icon">⭐</span><span class="mr-label">我的收藏</span><span class="mr-arrow">›</span>
          </button>
          <button class="me-row" onclick="openRoomDetail()">
            <span class="mr-icon">⚙️</span><span class="mr-label">当前房间设置</span><span class="mr-arrow">›</span>
          </button>
          <a class="me-row" href="${escS(window.GITHUB_URL || 'https://github.com/cfy2012')}" target="_blank" rel="noopener" style="text-decoration:none">
            <span class="mr-icon">🐙</span><span class="mr-label">GitHub 开源主页</span><span class="mr-val">Star / Fork</span><span class="mr-arrow">›</span>
          </a>
          ${USER.isAdmin ? `<a class="me-row" href="admin.php" target="_blank" style="text-decoration:none"><span class="mr-icon">🛠️</span><span class="mr-label">管理后台</span><span class="mr-arrow">›</span></a>` : ''}
        </div>
      </div>`;
  }

  // ---------- 朋友圈 ----------
  function renderMoments() {
    setHead('朋友圈', '<button class="vh-btn primary" onclick="openComposer()">＋ 发布</button>');
    const me = { id: USER.id, name: USER.name, avatar: USER.avatar };
    const body = $v('viewBody');
    body.innerHTML = `
      <div class="moments-cover">
        <div class="cover-user">
          ${avatarHtml(me, 'cover-avatar')}
          <div>
            <div class="cover-name">${escS(USER.name)}</div>
            <div class="cover-bio">${escS(USER.bio || '记录这一刻，也看看朋友们的近况。')}</div>
          </div>
        </div>
      </div>
      <div class="moments-quick">
        <button class="moment-compose" onclick="openComposer()">
          <span class="mc-cam">📷</span>
          <span>分享这一刻的想法…</span>
        </button>
      </div>
      <div class="moments-feed" id="momentFeedList">
        <div class="tiny-empty">加载中…</div>
      </div>`;
    loadMoments(true);
  }

  async function loadMoments(reset) {
    if (reset) { state.momentPage = 1; state.moments = []; }
    try {
      const d = await getJSON('api/moments.php?action=list&page=' + state.momentPage);
      if (d.error) { toastS(d.error); return; }
      if (reset) state.moments = [];
      state.moments = state.moments.concat(d.moments || []);
      state.momentHasMore = !!d.has_more;
      renderMomentFeed();
    } catch (e) {
      const el = $v('momentFeedList');
      if (el) el.innerHTML = showEmpty('📡', '加载失败，请稍后重试');
    }
  }

  function renderMomentFeed() {
    const wrap = $v('momentFeedList');
    if (!wrap) return;
    if (!state.moments.length) {
      wrap.innerHTML = showEmpty('🌱', '还没有动态，发第一条吧<br><span style="font-size:12px;opacity:.8">所有登录用户可见，评论会通知作者</span>');
      return;
    }
    wrap.innerHTML = state.moments.map(momentCard).join('') +
      (state.momentHasMore ? '<div style="text-align:center;padding:6px 0 16px"><button class="vh-btn" onclick="loadMoreMoments()">加载更多</button></div>' : '');
  }

  function momentCard(m) {
    const likes = m.likes || [];
    const liked = likes.indexOf(USER.id) !== -1;
    const imgs = (m.images || []).filter(Boolean);
    const cls = imgs.length === 1 ? 'n1' : (imgs.length === 2 ? 'n2' : (imgs.length === 4 ? 'n4' : ''));
    const imgsHtml = imgs.length ? `<div class="m-imgs ${cls}">${imgs.map(u =>
      `<img src="${escS(u)}" alt="" loading="lazy" onerror="this.remove()" onclick="openViewLightbox(this.src)">`).join('')}</div>` : '';
    const link = m.link && m.link.url ? `
      <a class="m-link" href="${escS(m.link.url)}" target="_blank" rel="noopener">
        <div class="sc-icon" style="width:38px;height:38px;flex-shrink:0">🌐<img src="${escS(m.link.icon || '')}" alt="" onerror="this.remove()"></div>
        <div class="ml-body">
          <div class="ml-title">${escS(m.link.title || m.link.url)}</div>
          <div class="ml-desc">${escS(m.link.desc || m.link.url)}</div>
        </div>
      </a>` : '';
    const likesHtml = likes.length ? `<div class="m-block"><span style="color:var(--danger)">❤️</span> ${likes.length} 人赞过</div>` : '';
    const comments = m.comments || [];
    const commentsHtml = comments.length ? `<div class="m-block">${comments.map(c =>
      `<div class="c"><b>${escS(c.name)}</b>：${escS(c.content)}</div>`).join('')}</div>` : '';
    const del = m.user_id === USER.id ? `<button class="m-del" onclick="deleteMomentById('${escS(m.id)}')">删除</button>` : '';
    const self = { id: m.user_id, name: m.name, avatar: m.avatar };
    return `
      <article class="moment-card" data-id="${escS(m.id)}">
        ${avatarHtml(self, 'm-av')}
        <div class="m-main">
          <div class="m-name">${escS(m.name)}</div>
          ${m.content ? `<div class="m-text">${escS(m.content)}</div>` : ''}
          ${imgsHtml}
          ${link}
          <div class="m-meta"><span>${timeText(m.time)}</span>${del}</div>
          <div class="m-interact">
            <button class="${liked ? 'on' : ''}" onclick="toggleMomentLike('${escS(m.id)}',this)">
              <span>${liked ? '❤️' : '🤍'}</span><span class="cnt">${likes.length || ''}</span>
            </button>
            <button onclick="toggleMomentComment('${escS(m.id)}')">💬 评论${comments.length ? ' (' + comments.length + ')' : ''}</button>
          </div>
          ${likesHtml}
          ${commentsHtml}
          <div class="m-cbox" id="mc-${escS(m.id)}">
            <input type="text" maxlength="100" placeholder="写下你的评论…" onkeydown="if(event.key==='Enter')sendMomentComment('${escS(m.id)}',this)">
            <button onclick="sendMomentComment('${escS(m.id)}',this)">发送</button>
          </div>
        </div>
      </article>`;
  }

  async function toggleMomentLike(id, btn) {
    try {
      const d = await postJSON('api/moments.php?action=like', { id });
      if (d.error) { toastS(d.error); return; }
      btn.classList.toggle('on', !!d.liked);
      btn.querySelector('span').textContent = d.liked ? '❤️' : '🤍';
      btn.querySelector('.cnt').textContent = (d.likes || []).length || '';
      const card = btn.closest('.moment-card');
      let block = card.querySelector('.m-block');
      if ((d.likes || []).length) {
        if (!block) {
          block = document.createElement('div');
          block.className = 'm-block';
          btn.closest('.m-interact').after(block);
        }
        block.innerHTML = `<span style="color:var(--danger)">❤️</span> ${d.likes.length} 人赞过`;
      } else if (block && block.querySelector('span')) {
        block.remove();
      }
    } catch (e) { toastS('操作失败'); }
  }

  function toggleMomentComment(id) {
    const box = $v('mc-' + id);
    if (!box) return;
    box.classList.toggle('show');
    if (box.classList.contains('show')) {
      const input = box.querySelector('input');
      if (input) input.focus();
    }
  }

  async function sendMomentComment(id, btn) {
    const box = btn.parentElement;
    const input = box.querySelector('input');
    const content = (input.value || '').trim();
    if (!content) { toastS('请输入评论'); return; }
    try {
      const d = await postJSON('api/moments.php?action=comment', { id, content });
      if (d.error) { toastS(d.error); return; }
      const y = $v('viewBody').scrollTop;
      await loadMoments(true);
      $v('viewBody').scrollTop = y;
      toastS('评论成功');
    } catch (e) { toastS('评论失败'); }
  }

  async function deleteMomentById(id) {
    if (!confirm('确认删除这条动态？')) return;
    try {
      const d = await postJSON('api/moments.php?action=delete', { id });
      if (d.error) { toastS(d.error); return; }
      const y = $v('viewBody').scrollTop;
      await loadMoments(true);
      $v('viewBody').scrollTop = y;
      toastS('已删除');
    } catch (e) { toastS('删除失败'); }
  }

  function loadMoreMoments() {
    state.momentPage++;
    loadMoments(false);
  }

  // ---------- 发布动态 ----------
  function openComposer() {
    state.composeImgs = [];
    const mask = openSheet('发布动态', `
      <textarea id="composeText" maxlength="500" placeholder="这一刻的想法…"></textarea>
      <div class="compose-imgs" id="composePreview"></div>
      <div class="compose-tools">
        <button class="ct-btn" type="button" onclick="document.getElementById('composeFile').click()" title="添加图片">＋</button>
        <input type="file" id="composeFile" accept="image/*" multiple style="display:none" onchange="appComposeUpload(this)">
        <span class="ct-count" id="composeCount">0 / 9</span>
      </div>
      <div class="hash-badge" style="margin-top:14px;background:var(--accent-light);color:var(--accent);display:flex;gap:6px;padding:9px 10px;border-radius:10px;font-size:11.5px">
        <span>📢</span><span>所有登录用户都会看到你发布的动态；图片会自动压缩为上传尺寸。</span>
      </div>
      <div class="sheet-actions">
        <button type="button" onclick="closeSheet()">取消</button>
        <button type="button" class="primary" id="composeSubmit" onclick="publishMoment()">发布</button>
      </div>`);
    const ta = mask.querySelector('#composeText');
    if (ta) setTimeout(() => ta.focus(), 80);
  }

  async function appComposeUpload(input) {
    const files = Array.from(input.files || []);
    input.value = '';
    for (const file of files) {
      if (state.composeImgs.length >= 9) { toastS('最多 9 张图片'); break; }
      if (file.size > 5 * 1024 * 1024) { toastS('单张图片不能超过 5MB'); continue; }
      const fd = new FormData();
      fd.append('image', file);
      try {
        const r = await fetch('api/upload.php?action=image', { method: 'POST', body: fd });
        const d = await r.json();
        if (d.error) { toastS(d.error); continue; }
        state.composeImgs.push(d.url);
      } catch (e) { toastS('上传失败'); }
    }
    renderComposePreview();
  }

  function renderComposePreview() {
    const wrap = $v('composePreview');
    if (!wrap) return;
    wrap.innerHTML = state.composeImgs.map((u, i) =>
      `<div class="ci"><img src="${escS(u)}" alt=""><button type="button" onclick="removeComposeImg(${i})">×</button></div>`).join('');
    const c = $v('composeCount');
    if (c) c.textContent = state.composeImgs.length + ' / 9';
  }

  function removeComposeImg(i) {
    state.composeImgs.splice(i, 1);
    renderComposePreview();
  }

  async function publishMoment() {
    const ta = $v('composeText');
    const content = ta ? ta.value.trim() : '';
    if (!content && !state.composeImgs.length) { toastS('写点什么或加张图吧'); return; }
    const btn = $v('composeSubmit');
    if (btn) { btn.disabled = true; btn.textContent = '发布中…'; }
    try {
      const d = await postJSON('api/moments.php?action=post', { content, images: state.composeImgs });
      if (d.error) { toastS(d.error); if (btn) { btn.disabled = false; btn.textContent = '发布'; } return; }
      closeSheet();
      toastS('发布成功 🎉');
      if (state.view === 'moments') loadMoments(true);
      else openAppView('moments');
    } catch (e) {
      toastS('发布失败');
      if (btn) { btn.disabled = false; btn.textContent = '发布'; }
    }
  }

  // ---------- 游戏中心 ----------
  function renderGames() {
    setHead('游戏中心', '<button class="vh-btn" onclick="openGameDocs()" title="游戏接入文档">📖 文档</button><button class="vh-btn primary" id="gameAddBtn" onclick="openGameForm()">＋ 新建游戏</button>');
    $v('viewBody').innerHTML = `
      <div class="view-inner">
        <div class="online-battle">
          <div class="ob-icon">⚔️</div>
          <div class="ob-body">
            <div class="ob-title">联机对战</div>
            <div class="ob-sub">五子棋 / 国际象棋 / 黑白棋，邀请在线好友</div>
          </div>
          <button class="vh-btn primary" onclick="openInviteModal()">邀请好友</button>
        </div>
        <div id="gameEventBanner"></div>
        <div class="game-toolbar">
          <div class="game-search">
            <span>🔍</span>
            <input type="text" id="gameSearchInput" placeholder="搜索游戏…" oninput="filterGameList(this.value)">
          </div>
        </div>
        <div class="game-cats" id="gameCats"></div>
        <div class="game-grid" id="gameGrid"><div class="tiny-empty">加载中…</div></div>
        <div class="hash-badge" style="margin-top:16px;background:var(--bg);color:var(--text-secondary);border:1px dashed var(--border);padding:10px;border-radius:10px;font-size:11.5px;display:flex;gap:6px">
          <span>ℹ️</span><span>游戏均托管在作者的 GitHub Pages，点卡片直接在站内打开，右上角可新窗口运行。</span>
        </div>
      </div>`;
    loadGames();
  }

  async function loadGames(force) {
    if (state.games && !force) { renderGameList(); return; }
    try {
      const d = await getJSON('api/games.php?action=list');
      if (d.error) { toastS(d.error); return; }
      state.games = d.games || [];
      state.gamesMeta.cats = d.categories || {};
      state.gamesMeta.canManage = !!d.can_manage;
      try {
        const ev = await getJSON('api/events.php?action=active');
        state.freeGameEvent = (ev.events || []).find(e => e.type === 'free_games') || null;
      } catch (e) { state.freeGameEvent = null; }
      const addBtn = $v('gameAddBtn');
      if (addBtn) addBtn.style.display = '';
      renderGameEventBanner();
      renderGameList();
    } catch (e) {
      const g = $v('gameGrid');
      if (g) g.innerHTML = showEmpty('📡', '游戏库加载失败');
    }
  }

  function renderGameEventBanner() {
    const box = $v('gameEventBanner');
    if (!box) return;
    const ev = state.freeGameEvent;
    if (!ev) { box.innerHTML = ''; return; }
    const endTxt = ev.end ? ' · 至 ' + String(ev.end).slice(5, 16) : '';
    box.innerHTML = `<div class="game-promo-banner">
      <div class="gpb-ico">🎮</div>
      <div class="gpb-txt"><b>${escS(ev.title || '游戏限免')}</b><span>${escS(ev.desc || '活动期间所有小游戏免费畅玩')}${escS(endTxt)}</span></div>
      <button type="button" class="gpb-btn" onclick="filterGameList('')">畅玩全部 →</button>
    </div>`;
  }

  function renderGameList() {
    const cats = $v('gameCats');
    const grid = $v('gameGrid');
    if (!cats || !grid) return;
    const names = ['全部'].concat(Object.keys(state.gamesMeta.cats));
    cats.innerHTML = names.map(c =>
      `<button class="cat-chip ${state.gameCat === c ? 'active' : ''}" data-cat="${escS(c)}" onclick="setGameCat(this.dataset.cat)">${escS(c)}</button>`).join('');
    let list = state.games || [];
    if (state.gameCat !== '全部') list = list.filter(g => (g.cat || '其他') === state.gameCat);
    const q = state.gameQuery.trim().toLowerCase();
    if (q) list = list.filter(g => ((g.name || '') + ' ' + (g.desc || '') + ' ' + (g.cat || '')).toLowerCase().indexOf(q) !== -1);
    if (!list.length) {
      grid.innerHTML = showEmpty('🕹️', '没有找到游戏，换个关键词试试');
      return;
    }
    grid.innerHTML = list.map(g => `
      <div class="game-card" onclick="openGameById('${escS(g.id)}')">
        ${state.gamesMeta.canManage ? `<button class="gc-del" onclick="event.stopPropagation();deleteGameById('${escS(g.id)}')" title="删除">×</button>` : ''}
        <div class="gc-icon">${escS(g.icon || '🎮')}</div>
        <div class="gc-name">${escS(g.name)}</div>
        <div class="gc-desc">${escS(g.desc || '')}</div>
        <div class="gc-foot"><span class="gc-tag">${escS(g.cat || '其他')}</span><span>${state.freeGameEvent ? '🎉 限免中' : '🪙 10 / 次'}</span></div>
      </div>`).join('');
  }

  function setGameCat(c) {
    state.gameCat = c;
    renderGameList();
  }
  function filterGameList(v) {
    state.gameQuery = v || '';
    renderGameList();
  }

  async function openGameById(id) {
    const g = (state.games || []).find(x => x.id === id);
    if (!g) { toastS('游戏不存在'); return; }
    // build t: 积分入场 / 限免活动
    try {
      const pay = await postJSON('api/economy.php?action=game_access', { game: id });
      if (pay.error) { toastS(pay.error); return; }
      if (pay.free) toastS('🎉 ' + (pay.reason || '限免中') + '，免费畅玩');
      else if (pay.cost) toastS('已花费 ' + pay.cost + ' 积分入场，剩余 ' + pay.coins + ' 积分');
    } catch (e) { /* 经济接口异常时不阻断游戏本体 */ }
    const overlay = $v('gameOverlay');
    const frame = $v('gameFrame');
    const title = $v('gameTitle');
    const open = $v('gameOpenLink');
    const repo = $v('gameRepoLink');
    if (title) title.textContent = g.icon + ' ' + g.name;
    if (open) open.href = g.url;
    if (repo) {
      repo.href = g.repo || g.url;
      repo.style.display = g.repo ? 'flex' : 'none';
    }
    const loading = $v('gameLoading');
    if (loading) loading.style.display = 'flex';
    if (frame) {
      frame.onload = () => { if (loading) loading.style.display = 'none'; };
      frame.src = g.url;
    }
    overlay.hidden = false;
  }

  function closeGameOverlay() {
    const overlay = $v('gameOverlay');
    const frame = $v('gameFrame');
    if (frame) { frame.onload = null; frame.src = 'about:blank'; }
    if (overlay) overlay.hidden = true;
    if (document.fullscreenElement) {
      try { document.exitFullscreen(); } catch (e) {}
    }
  }

  function reloadGame() {
    const frame = $v('gameFrame');
    if (!frame || !frame.src) return;
    const src = frame.src;
    const loading = $v('gameLoading');
    if (loading) loading.style.display = 'flex';
    frame.src = 'about:blank';
    setTimeout(() => { frame.src = src; }, 60);
  }

  function toggleGameFullscreen() {
    const overlay = $v('gameOverlay');
    if (!overlay) return;
    if (!document.fullscreenElement) {
      if (overlay.requestFullscreen) overlay.requestFullscreen().catch(() => {});
    } else {
      try { document.exitFullscreen(); } catch (e) {}
    }
  }

  function openGameForm() {
    openSheet('新建游戏 / 接入托管网址', `
      <label>游戏名称</label>
      <input type="text" id="ngName" maxlength="30" placeholder="例如：我的像素小游戏">
      <label>游戏地址（GitHub Pages / 任意 https 站点）</label>
      <input type="url" id="ngUrl" placeholder="https://你的名字.github.io/game/">
      <label>源码仓库（可选）</label>
      <input type="url" id="ngRepo" placeholder="https://github.com/你/仓库">
      <label>图标（一个 emoji，可留空）</label>
      <input type="text" id="ngIcon" maxlength="4" placeholder="🎮">
      <label>分类</label>
      <input type="text" id="ngCat" maxlength="8" placeholder="益智 / 动作 / 休闲">
      <label>一句话简介</label>
      <input type="text" id="ngDesc" maxlength="80" placeholder="玩法一句话说清楚">
      <div class="hash-badge" style="margin-top:12px;background:var(--bg);color:var(--text-secondary);border:1px dashed var(--border);padding:10px;border-radius:10px;font-size:11.5px;display:flex;gap:6px">
        <span>ℹ️</span><span>游戏必须允许 iframe 嵌入；提交后所有登录用户都能看到。想用接口批量接入或自己写脚本？<a href="javascript:void(0)" onclick="closeSheet();openGameDocs()" style="color:var(--accent);font-weight:600">查看接入文档 →</a></span>
      </div>
      <div class="sheet-actions">
        <button type="button" onclick="closeSheet()">取消</button>
        <button type="button" class="primary" id="ngSubmit" onclick="submitGame()">发布到游戏中心</button>
      </div>`);
  }

  function openGameDocs() {
    openSheet('📖 游戏库接入文档', `
      <div style="max-height:56vh;overflow:auto;font-size:12.5px;line-height:1.75;color:var(--text-primary)">
        <p style="margin:0 0 8px"><b>接口 1 · 获取列表</b><br><code style="background:rgba(255,255,255,.08);padding:2px 6px;border-radius:5px">GET api/games.php?action=list</code></p>
        <p style="margin:0 0 8px"><b>接口 2 · 添加游戏（登录后可用，每人最多 30 个）</b><br><code style="background:rgba(255,255,255,.08);padding:2px 6px;border-radius:5px">POST api/games.php?action=add</code></p>
        <pre style="background:#111214;border:1px solid rgba(255,255,255,.08);border-radius:8px;padding:10px;overflow:auto;font-size:11.5px;line-height:1.55;white-space:pre-wrap">{
  "name": "像素冒险",
  "url": "https://you.github.io/pixel-game/",
  "icon": "👾",
  "cat": "动作",
  "desc": "横版小游戏",
  "repo": "https://github.com/you/pixel-game"
}</pre>
        <p style="margin:8px 0 4px"><b>JS 调用示例</b></p>
        <pre style="background:#111214;border:1px solid rgba(255,255,255,.08);border-radius:8px;padding:10px;overflow:auto;font-size:11.5px;line-height:1.55;white-space:pre-wrap">fetch('api/games.php?action=add', {
  method: 'POST',
  headers: {'Content-Type':'application/json'},
  body: JSON.stringify({
    name:'像素冒险',
    url:'https://you.github.io/pixel-game/',
    icon:'👾', cat:'动作', desc:'横版小游戏'
  })
}).then(r=>r.json()).then(console.log)</pre>
        <p style="margin:8px 0 4px"><b>接口 3 · 删除（仅管理员）</b><br><code style="background:rgba(255,255,255,.08);padding:2px 6px;border-radius:5px">POST api/games.php?action=delete</code> · body: {"id":"游戏ID"}</p>
        <p style="margin:8px 0 4px"><b>接入要求</b></p>
        <ul style="margin:0;padding-left:18px">
          <li>地址必须为 <b>HTTPS</b>，并允许 iframe 嵌入（不要设置 <code>X-Frame-Options: DENY</code> 或 CSP <code>frame-ancestors</code> 限制）。</li>
          <li><b>GitHub Pages 托管：</b>推送游戏文件到仓库 → Settings → Pages → 选择分支保存 → 把生成的 <code>https://用户名.github.io/仓库名/</code> 填到「游戏地址」。</li>
          <li>单文件 HTML 游戏也可以直接放到本站 <code>games/</code> 目录再填写地址。</li>
          <li>重复 URL 会被拒绝；分类可填新名字自动创建。</li>
        </ul>
        <p style="margin:8px 0 4px"><b>机器可读文档</b><br><code style="background:rgba(255,255,255,.08);padding:2px 6px;border-radius:5px">GET api/games.php?action=docs</code> 返回完整 JSON 说明。</p>
      </div>
      <div class="sheet-actions">
        <button type="button" onclick="closeSheet()">关闭</button>
        <button type="button" class="primary" onclick="closeSheet();openGameForm()">＋ 新建游戏</button>
      </div>`);
  }

  async function submitGame() {
    const name = $v('ngName').value.trim();
    const url = $v('ngUrl').value.trim();
    if (!name || !url) { toastS('名称和地址都要填'); return; }
    const btn = $v('ngSubmit');
    btn.disabled = true; btn.textContent = '添加中…';
    try {
      const d = await postJSON('api/games.php?action=add', {
        name, url,
        repo: $v('ngRepo').value.trim(),
        icon: $v('ngIcon').value.trim(),
        cat: $v('ngCat').value.trim(),
        desc: $v('ngDesc').value.trim(),
      });
      if (d.error) { toastS(d.error); btn.disabled = false; btn.textContent = '添加'; return; }
      closeSheet();
      toastS('已加入游戏库');
      loadGames(true);
    } catch (e) {
      toastS('添加失败');
      btn.disabled = false; btn.textContent = '添加';
    }
  }

  async function deleteGameById(id) {
    if (!confirm('从游戏库移除这个游戏？')) return;
    try {
      const d = await postJSON('api/games.php?action=delete', { id });
      if (d.error) { toastS(d.error); return; }
      toastS('已移除');
      loadGames(true);
    } catch (e) { toastS('操作失败'); }
  }

  // 兼容旧入口：顶栏 / URL ?view=games 都会调到这里
  function toggleGames() { openAppView('games'); }

  // ---------- 社区广场 ----------
  function renderCommunity() {
    setHead('社区广场', '<button class="vh-btn primary" onclick="openSiteForm()">＋ 发布站点</button>');
    $v('viewBody').innerHTML = `
      <div class="view-inner">
        <div class="hash-badge" style="background:var(--accent-light);color:var(--accent);padding:11px 12px;border-radius:12px;font-size:12px;line-height:1.6;display:flex;gap:7px">
          <span>🌐</span><span>把你的 GitHub Pages 或个人项目域名贴进来，自动抓标题、识别仓库，并同步发一条朋友圈。</span>
        </div>
        <div class="site-grid" id="siteGrid" style="margin-top:14px"><div class="tiny-empty">加载中…</div></div>
      </div>`;
    loadSites();
  }

  async function loadSites() {
    try {
      const d = await getJSON('api/sites.php?action=list');
      if (d.error) { toastS(d.error); return; }
      state.sites = d.sites || [];
      state.sitesMeta.canManage = !!d.can_manage;
      renderSites();
    } catch (e) {
      const g = $v('siteGrid');
      if (g) g.innerHTML = showEmpty('📡', '加载失败');
    }
  }

  function renderSites() {
    const grid = $v('siteGrid');
    if (!grid) return;
    if (!state.sites.length) {
      grid.innerHTML = showEmpty('🚀', '还没有人发布站点<br><span style="font-size:12px">贴一个域名，成为第一个</span>');
      return;
    }
    grid.innerHTML = state.sites.map(s => {
      const canDel = s.mine || state.sitesMeta.canManage;
      return `
        <div class="site-card">
          <div class="sc-head">
            <div class="sc-icon">🌐<img src="${escS(s.icon || '')}" alt="" loading="lazy" onerror="this.remove()"></div>
            <div class="sc-t">
              <div class="sc-title">${escS(s.title)}</div>
              <div class="sc-host">${escS(s.host)}</div>
            </div>
          </div>
          <div class="sc-desc">${escS(s.desc || '作者还没有写简介，点进去看看吧。')}</div>
          <div class="sc-owner">
            <span class="so-av">${s.avatar ? `<img src="${escS(avatarUrl({ id: s.owner_id, avatar: s.avatar }))}" alt="">` : escS((s.owner || '?').charAt(0))}</span>
            <span>${escS(s.owner)}</span>
            <span style="margin-left:auto">★ ${s.stars}</span>
          </div>
          <div class="sc-actions">
            <a class="mini-pill primary" href="${escS(s.url)}" target="_blank" rel="noopener">访问</a>
            ${s.repo ? `<a class="mini-pill" href="${escS(s.repo)}" target="_blank" rel="noopener">源码</a>` : ''}
            <button class="mini-pill" onclick="starSite('${escS(s.id)}',this)">${s.starred ? '★ 已赞' : '☆ 点赞'}</button>
            ${canDel ? `<button class="mini-pill danger" onclick="deleteSite('${escS(s.id)}')">删除</button>` : ''}
          </div>
        </div>`;
    }).join('');
  }

  function openSiteForm() {
    openSheet('发布我的站点', `
      <label>站点地址</label>
      <input type="url" id="nsUrl" placeholder="https://yourname.github.io/my-project/">
      <div class="hint">支持 GitHub Pages、Vercel、Netlify 等公网地址。只贴域名也行，会自动补 https://。</div>
      <label>标题（可选，留空自动抓取）</label>
      <input type="text" id="nsTitle" maxlength="80" placeholder="例如：Memoria OS 掌机项目">
      <label>简介（可选）</label>
      <input type="text" id="nsDesc" maxlength="160" placeholder="一句话介绍你的项目">
      <div class="sheet-actions">
        <button type="button" onclick="closeSheet()">取消</button>
        <button type="button" class="primary" id="nsSubmit" onclick="submitSite()">发布</button>
      </div>`);
  }

  async function submitSite() {
    const url = $v('nsUrl').value.trim();
    if (!url) { toastS('请填写站点地址'); return; }
    const btn = $v('nsSubmit');
    btn.disabled = true; btn.textContent = '抓取标题中…';
    try {
      const d = await postJSON('api/sites.php?action=add', {
        url,
        title: $v('nsTitle').value.trim(),
        desc: $v('nsDesc').value.trim(),
      });
      if (d.error) { toastS(d.error); btn.disabled = false; btn.textContent = '发布'; return; }
      closeSheet();
      toastS('站点已发布到社区 🎉');
      loadSites();
    } catch (e) {
      toastS('发布失败，请检查地址');
      btn.disabled = false; btn.textContent = '发布';
    }
  }

  async function starSite(id, btn) {
    try {
      const d = await postJSON('api/sites.php?action=star', { id });
      if (d.error) { toastS(d.error); return; }
      btn.textContent = d.starred ? '★ 已赞' : '☆ 点赞';
      const card = btn.closest('.site-card');
      const meta = card.querySelector('.sc-owner span:last-child');
      if (meta) meta.textContent = '★ ' + d.stars;
    } catch (e) { toastS('操作失败'); }
  }

  async function deleteSite(id) {
    if (!confirm('确认从社区移除这个站点？')) return;
    try {
      const d = await postJSON('api/sites.php?action=delete', { id });
      if (d.error) { toastS(d.error); return; }
      toastS('已移除');
      loadSites();
    } catch (e) { toastS('操作失败'); }
  }

  // ---------- 通讯录 ----------
  function renderContacts() {
    setHead('通讯录', '<button class="vh-btn primary" onclick="openAddFriendModal()">＋ 添加</button>');
    $v('viewBody').innerHTML = '<div class="view-inner"><div class="tiny-empty">加载中…</div></div>';
    loadContacts();
  }

  async function loadContacts() {
    try {
      const [f, a] = await Promise.all([
        getJSON('api/friends.php?action=list'),
        getJSON('api/friends.php?action=list_apply')
      ]);
      state.friends = f.friends || [];
      state.applies = a.applies || [];
      renderContactsList();
    } catch (e) {
      $v('viewBody').innerHTML = '<div class="view-inner">' + showEmpty('📡', '加载失败') + '</div>';
    }
  }

  function renderContactsList() {
    const body = $v('viewBody');
    const applies = state.applies.map(a => `
      <div class="contact-row">
        <div class="cr-av">${escS((a.from_name || '?').charAt(0))}</div>
        <div class="cr-info">
          <div class="cr-name">${escS(a.from_name)}</div>
          <div class="cr-sub">${escS(a.msg || '请求加你为好友')}</div>
        </div>
        <div class="cr-actions">
          <button class="mini-pill primary" onclick="acceptFriendReq('${escS(a.id)}')">同意</button>
          <button class="mini-pill" onclick="rejectFriendReq('${escS(a.id)}')">拒绝</button>
        </div>
      </div>`).join('');
    const friends = state.friends.map(f => `
      <div class="contact-row">
        ${avatarHtml(f, 'cr-av')}
        <div class="cr-info">
          <div class="cr-name">${escS(f.name)}</div>
          <div class="cr-sub">ID: ${escS(f.code || f.id)}</div>
        </div>
        <div class="cr-actions">
          <button class="mini-pill primary" onclick="openDM('${escS(f.id)}')">发消息</button>
        </div>
      </div>`).join('');
    body.innerHTML = `
      <div class="view-inner">
        ${state.applies.length ? `<div class="section-label">新的朋友</div>${applies}` : ''}
        <div class="section-label">我的好友 · ${state.friends.length}</div>
        ${state.friends.length ? friends : showEmpty('👋', '还没有好友<br><span style="font-size:12px">点右上角「添加」找同学</span>')}
      </div>`;
  }

  async function acceptFriendReq(id) {
    try {
      const d = await postJSON('api/friends.php?action=accept', { id });
      if (d.error) { toastS(d.error); return; }
      toastS('已同意');
      loadContacts();
    } catch (e) { toastS('操作失败'); }
  }
  async function rejectFriendReq(id) {
    try {
      const d = await postJSON('api/friends.php?action=reject', { id });
      if (d.error) { toastS(d.error); return; }
      toastS('已拒绝');
      loadContacts();
    } catch (e) { toastS('操作失败'); }
  }

  // ---------- 我 ----------
  // ---------- 我的收藏（应用内视图，不再跳独立页） ----------
  function favTime(s) {
    const t = new Date(String(s || '').replace(/-/g, '/'));
    if (isNaN(t)) return '';
    const now = new Date();
    const sameDay = t.toDateString() === now.toDateString();
    const hm = pad2(t.getHours()) + ':' + pad2(t.getMinutes());
    if (sameDay) return hm;
    return (t.getMonth() + 1) + '-' + t.getDate() + ' ' + hm;
  }
  function favTypeLabel(type) {
    return ({ text: '文字', image: '图片', voice: '语音', file: '文件', location: '位置', emoji: '表情' })[type] || (type || '文字');
  }
  function favBodyHtml(f) {
    const type = f.type || 'text';
    const meta = f.meta || {};
    if (type === 'image') {
      const url = meta.url || f.content || '';
      if (!url) return escS(f.content || '[图片]');
      return `<img src="${escS(url)}" alt="图片" onerror="this.style.display='none'" onclick="openViewLightbox('${escS(url)}')">`;
    }
    if (type === 'voice') {
      const url = meta.url || f.content || '';
      const dur = meta.duration ? `（${meta.duration}″）` : '';
      if (!url) return '🎤 语音 ' + escS(dur);
      return `<div class="fav-voice-tip">🎤 语音 ${escS(dur)}</div><audio controls preload="none" src="${escS(url)}"></audio>`;
    }
    if (type === 'file') {
      const url = meta.url || f.content || '';
      const name = meta.name || f.content || 'file';
      const size = meta.size ? ` · ${escS(meta.size)}` : '';
      if (!url) return escS(name) + size;
      return `<a class="fav-file-link" href="${escS(url)}" target="_blank" rel="noopener">📎 ${escS(name)}<span>${size}</span></a>`;
    }
    return escS(f.content || '');
  }
  function favCardHtml(f) {
    const type = f.type || 'text';
    const room = f.room === 'lobby' ? '大厅' : (f.room || '未知');
    return `<div class="fav-card">
      <div class="fav-head">
        <span class="fav-tag ${escS(type)}">${escS(favTypeLabel(type))}</span>
        <span class="fav-sender">${escS(f.sender_name || '匿名')}</span>
        <span class="fav-room">@ ${escS(room)}</span>
        <span class="fav-time">${escS(favTime(f.created_at))}</span>
      </div>
      <div class="fav-body">${favBodyHtml(f)}</div>
      <div class="fav-acts">
        <button type="button" onclick="favOpenRoom('${escS(f.room || 'lobby')}')">↗ 打开所在房间</button>
        <button type="button" class="del" onclick="favDelete('${escS(f.id)}')">🗑 取消收藏</button>
      </div>
    </div>`;
  }
  function renderFavorites() {
    setHead('我的收藏', '<button class="vh-btn" onclick="loadFavorites(true)">🔄 刷新</button>');
    const body = $v('viewBody');
    body.innerHTML = `<div class="view-inner">
      <div class="fav-toolbar">
        <div class="fav-total" id="favTotalText">加载中…</div>
        <button type="button" class="vh-btn danger" onclick="favClearAll()">🗑 清空</button>
      </div>
      <div class="fav-list" id="favListView"></div>
      <div class="fav-more-wrap" id="favMoreWrap"></div>
    </div>`;
    loadFavorites(true);
  }
  async function loadFavorites(reset) {
    if (state.favLoading) return;
    if (reset) { state.favPage = 1; state.favs = []; }
    state.favLoading = true;
    const list = $v('favListView');
    const total = $v('favTotalText');
    const more = $v('favMoreWrap');
    if (reset && list) list.innerHTML = showEmpty('⏳', '正在加载收藏…');
    try {
      const d = await getJSON('api/favorites.php?action=list&page=' + state.favPage + '&size=20');
      if (!d || d.error) { if (list) list.innerHTML = showEmpty('⚠️', (d && d.error) || '加载失败'); return; }
      const items = d.items || [];
      state.favTotal = d.total || 0;
      state.favs = reset ? items : state.favs.concat(items);
      state.favHasMore = items.length >= 20;
      if (total) total.textContent = '共 ' + state.favTotal + ' 条收藏';
      if (list) {
        if (!state.favs.length) {
          list.innerHTML = showEmpty('⭐', '还没有收藏<br><span style="font-size:11.5px;color:#6d6f78">聊天中长按/右键消息选「收藏」即可出现在这里</span>');
        } else {
          list.innerHTML = state.favs.map(favCardHtml).join('');
        }
      }
      if (more) {
        more.innerHTML = state.favHasMore
          ? '<button type="button" class="fav-load-more" onclick="loadFavorites(false)">加载更多</button>'
          : '';
      }
      if (state.favHasMore) state.favPage++;
    } catch (e) {
      if (list) list.innerHTML = showEmpty('⚠️', '加载收藏失败');
    } finally {
      state.favLoading = false;
    }
  }
  function favOpenRoom(room) {
    closeAppView();
    try { if (typeof window.switchRoom === 'function') window.switchRoom(room || 'lobby'); } catch (e) {}
  }
  async function favDelete(id) {
    try {
      const d = await postJSON('api/favorites.php?action=delete', { id });
      if (d.error) { toastS(d.error); return; }
      toastS('已取消收藏');
      loadFavorites(true);
    } catch (e) { toastS('操作失败'); }
  }
  async function favClearAll() {
    if (!state.favTotal) { toastS('还没有收藏'); return; }
    if (!window.confirm('确定清空全部 ' + state.favTotal + ' 条收藏？不可恢复。')) return;
    try {
      const d = await postJSON('api/favorites.php?action=clear', {});
      if (d.error) { toastS(d.error); return; }
      toastS('已清空 ' + (d.cleared || 0) + ' 条');
      loadFavorites(true);
    } catch (e) { toastS('操作失败'); }
  }

  function renderMe() {
    setHead('我', '');
    const theme = localStorage.getItem('chat_theme') || 'default';
    const me = { id: USER.id, name: USER.name, avatar: USER.avatar };
    $v('viewBody').innerHTML = `
      <div class="view-inner">
        <div class="me-card">
          ${avatarHtml(me, 'mc-av')}
          <div style="min-width:0">
            <div class="mc-name">${escS(USER.name)}</div>
            <div class="mc-sub">ID: ${escS(USER.code)}</div>
            <div class="mc-bio">${escS(USER.bio || '这个人很懒，还没有写签名。')}</div>
          </div>
        </div>
        <div class="me-list">
          <button class="me-row" onclick="openDrawer('me')"><span class="mr-icon">✏️</span><span class="mr-label">编辑资料 / 修改密码</span><span class="mr-arrow">›</span></button>
          <button class="me-row" onclick="openAppView('community')"><span class="mr-icon">🚀</span><span class="mr-label">我的站点</span><span class="mr-val" id="mySiteCount">—</span><span class="mr-arrow">›</span></button>
          <button class="me-row" onclick="openAppView('servers')"><span class="mr-icon">🖥️</span><span class="mr-label">服务器中心</span><span class="mr-arrow">›</span></button>
          <button class="me-row" onclick="openAppView('api')"><span class="mr-icon">🔌</span><span class="mr-label">开放 API</span><span class="mr-val">给其它项目接入</span><span class="mr-arrow">›</span></button>
          <button class="me-row" onclick="openAppView('favorites')"><span class="mr-icon">⭐</span><span class="mr-label">我的收藏</span><span class="mr-arrow">›</span></button>
        </div>
        <div class="section-label">主题</div>
        <div class="me-list">
          <div class="theme-dots" id="meThemeDots">
            ${THEME_LIST.map(t => `<button class="theme-dot ${t === theme ? 'active' : ''}" data-theme="${t}" title="${t}" onclick="setThemeFromMe('${t}')"></button>`).join('')}
          </div>
        </div>
        <div class="section-label">开源</div>
        <div class="me-list">
          <a class="me-row" href="${escS(window.GITHUB_URL || 'https://github.com/cfy2012')}" target="_blank" rel="noopener" style="text-decoration:none">
            <span class="mr-icon">🐙</span><span class="mr-label">GitHub 主页</span><span class="mr-val">@${escS(window.GITHUB_USER || 'cfy2012')}</span><span class="mr-arrow">›</span>
          </a>
          <a class="me-row" href="${escS(window.REPO_URL || 'https://github.com/cfy2012/chatlite')}" target="_blank" rel="noopener" style="text-decoration:none">
            <span class="mr-icon">⭐</span><span class="mr-label">给 ChatLite 点 Star</span><span class="mr-arrow">›</span>
          </a>
          ${USER.isAdmin ? `<a class="me-row" href="admin.php" target="_blank" style="text-decoration:none"><span class="mr-icon">🛠️</span><span class="mr-label">管理后台</span><span class="mr-arrow">›</span></a>` : ''}
          <button class="me-row" onclick="doLogout()"><span class="mr-icon">🚪</span><span class="mr-label" style="color:var(--danger)">退出登录</span><span class="mr-arrow">›</span></button>
        </div>
        <div class="tiny-empty" style="padding-top:18px">ChatLite v${escS(window.APP_VERSION || '2.0.0')} · MIT License</div>
      </div>`;
    loadMySiteCount();
  }

  async function loadMySiteCount() {
    const el = $v('mySiteCount');
    if (!el) return;
    try {
      const d = await getJSON('api/sites.php?action=list');
      const mine = (d.sites || []).filter(s => s.mine).length;
      el.textContent = mine + ' 个';
    } catch (e) { el.textContent = '—'; }
  }

  function setThemeFromMe(theme) {
    if (!THEME_LIST.includes(theme)) return;
    if (typeof switchTheme === 'function') switchTheme(theme);
    document.querySelectorAll('.theme-dot').forEach(d => d.classList.toggle('active', d.dataset.theme === theme));
    toastS('主题已切换');
  }

  // ---------- 弹层 ----------
  function openSheet(title, inner) {
    closeSheet();
    const mask = document.createElement('div');
    mask.className = 'sheet-mask';
    mask.id = 'sheetMask';
    mask.innerHTML = `<div class="sheet" role="dialog" aria-modal="true">
      <div class="sheet-head"><div class="sheet-title">${escS(title)}</div><button class="sheet-close" type="button" aria-label="关闭">×</button></div>
      ${inner}
    </div>`;
    mask.addEventListener('click', e => { if (e.target === mask) closeSheet(); });
    mask.querySelector('.sheet-close').addEventListener('click', closeSheet);
    document.body.appendChild(mask);
    return mask;
  }

  function closeSheet() {
    const m = $v('sheetMask');
    if (m) m.remove();
  }

  // ---------- 图片灯箱 ----------
  function openViewLightbox(url) {
    closeViewLightbox();
    const d = document.createElement('div');
    d.id = 'viewLightbox';
    d.style.cssText = 'position:fixed;inset:0;z-index:600;background:rgba(6,8,16,.92);display:flex;align-items:center;justify-content:center;padding:20px;cursor:zoom-out';
    d.innerHTML = `<img src="${escS(url)}" alt="" style="max-width:100%;max-height:100%;border-radius:12px">`;
    d.addEventListener('click', closeViewLightbox);
    document.body.appendChild(d);
  }
  function closeViewLightbox() {
    const d = $v('viewLightbox');
    if (d) d.remove();
  }

  // ---------- 服务器（Discord 式：频道分组 + 服主管理面板） ----------
  const srvState = { list: [], plaza: [], communities: [], canCreateCommunity: false, events: [], wallet: null, sel: '', showCreate: false, tab: 'plaza', loading: false, bot: null };
  const apiState = { tokens: [], newToken: '' };

  // ---------- 主页（全站发现：横幅 + 圣诞树 + 社区 + 服务器广场） ----------
  function openHome() {
    openAppView('servers');
  }
  function renderServers() {
    srvState.showCreate = false; srvState.sel = '';
    setHead('主页', '<button class="vh-btn" onclick="openPointsCenter()">🪙 积分</button><button class="vh-btn primary" onclick="openAppView(\'mine\')">🏠 我的</button>');
    const me = { id: USER.id, name: USER.name, avatar: USER.avatar };
    $v('viewBody').innerHTML = `
      <div class="view-inner home-hub" id="homeHub">
        <section class="home-hero">
          <div class="home-hero-main">
            ${avatarHtml(me, 'home-hero-av')}
            <div class="home-hero-txt">
              <div class="home-hello">${escS(USER.name)}，欢迎回来 <span class="srv-hero-status"><i></i>在线</span></div>
              <div class="home-hello-sub"><span class="srv-role-pill" id="srvRolePill">${escS(USER.roleName || '')}</span><span id="srvQuotaLine">加载中…</span></div>
            </div>
            <div class="home-hero-actions">
              <button class="srv-coin-pill" onclick="openPointsCenter()" title="打开积分中心"><span>🪙</span><b id="srvCoinCount">—</b><i>积分</i></button>
              <button class="home-mine-btn" onclick="openAppView('mine')">🏠 我的</button>
            </div>
          </div>
          <div class="home-hero-stats">
            <div><b id="srvStatTotal">0</b><span>全站服务器</span></div>
            <div><b id="srvStatOwned">0</b><span>我创建的</span></div>
            <div><b id="srvStatJoined">0</b><span>我加入的</span></div>
            <div><b id="srvStatFriends">–</b><span>好友私信</span></div>
          </div>
        </section>
        <div id="srvEventBanner"></div>
        <div id="homeFestivalBox"></div>
        <section class="home-block">
          <div class="home-block-head">
            <div><h3>🏛️ 社区</h3><p>VIP / 版主创建的圈子，社区里可以收多个服务器</p></div>
            <button class="vh-btn" onclick="openAppView('community')">全部社区 →</button>
          </div>
          <div id="homeCommunities" class="home-com-grid"><div class="tiny-empty">社区加载中…</div></div>
        </section>
        <section class="home-block">
          <div class="home-block-head">
            <div><h3>🖥️ 服务器广场</h3><p>看看大家都有什么服务器，加入后就能进频道聊天</p></div>
            <button class="vh-btn" onclick="openAppView('mine')">🏠 我的服务器 / 群聊</button>
          </div>
          <div id="srvRoot" class="home-srv-grid"><div class="tiny-empty">服务器加载中…</div></div>
        </section>
      </div>`;
    loadSrvFriendsStat();
    loadEventsBanner();
    loadFestivalHome();
    Promise.all([loadEconomy(), loadCommunities(), loadMyServers(), loadPlaza()]).then(drawHome);
  }
  function srvSwitchTab(tab) {
    // 兼容旧调用：广场 → 主页；我的/社区各自进入独立页面
    if (tab === 'mine') { openAppView('mine'); return; }
    if (tab === 'communities') { openAppView('community'); return; }
    openAppView('servers');
  }
  function srvOpenCreate() {
    srvState.showCreate = true;
    if (state.view === 'mine') { drawMineServers(); return; }
    openAppView('mine');
  }
  function openMineServer(id) {
    srvState.sel = id;
    openAppView('mine');
  }
  function refreshMineIfOpen() {
    if (state.view === 'mine') loadMineRooms();
  }
  async function loadEventsBanner() {
    try { const d = await getJSON('api/events.php?action=active'); srvState.events = d.events || []; } catch (e) { srvState.events = []; }
    const box = $v('srvEventBanner');
    if (!box) return;
    const free = srvState.events.find(e => e.type === 'free_games');
    const xmas = srvState.events.find(e => e.type === 'christmas');
    if (!free && !xmas) { box.innerHTML = ''; return; }
    box.innerHTML = `<div class="srv-event-banner">${free ? `<span>🎮 <b>${escS(free.title)}</b>：${escS(free.desc || '')}（至 ${escS((free.end || '').slice(5, 16))}）</span>` : ''}${xmas ? `<span>🎄 <b>${escS(xmas.title)}</b>：${escS(xmas.desc || '')}</span>` : ''}</div>`;
  }
  async function loadFestivalHome() {
    const box = $v('homeFestivalBox');
    if (!box) return;
    try {
      const d = await getJSON('api/events.php?action=active');
      const list = d.festivals || [];
      if (!list.length) { box.innerHTML = ''; return; }
      const f = list[0];
      box.innerHTML = `<div class="home-festival-card">
        <div class="hfc-tree">🎄</div>
        <div class="hfc-txt"><b>${escS(f.title || '节日活动')}</b><span>${escS(f.desc || '节日限定特效已上线，来看看大家留下的祝福。')}</span></div>
        <button type="button" class="hfc-btn" onclick="openFestivalFromHome()">去逛逛 →</button>
      </div>`;
    } catch (e) { box.innerHTML = ''; }
  }
  function openFestivalFromHome() {
    if (typeof window.__cfxOpen === 'function') { try { window.__cfxOpen(); return; } catch (e) {} }
    toastS('节日特效还在加载，稍等一秒再点');
  }
  function drawHomeCommunities() {
    const box = $v('homeCommunities');
    if (!box) return;
    const coms = srvState.communities || [];
    if (!coms.length) {
      box.innerHTML = `<div class="home-empty-card"><span>🏛️</span><div><b>还没有社区</b><p>${srvState.canCreateCommunity ? '你可以创建第一个社区，把多个服务器收进同一个圈子里。' : 'VIP / 版主可以创建社区，一个社区可以包含多个服务器。'}</p></div>${srvState.canCreateCommunity ? '<button class="vh-btn primary" onclick="openCommunityForm()">＋ 新建社区</button>' : ''}</div>`;
      return;
    }
    box.innerHTML = coms.slice(0, 8).map(c => `<div class="home-com-card">
      <div class="hcc-icon">🏛️</div>
      <div class="hcc-body"><b>${escS(c.name)} ${c.is_owner ? '<span class="srv-badge owner">创建者</span>' : ''}</b><span>${escS(c.desc || '这个社区还没有简介')}</span><i>🏠 ${c.server_count || 0} 个服务器</i></div>
    </div>`).join('');
  }
  function drawHome() {
    const root = $v('srvRoot');
    if (!root) return;
    drawHomeCommunities();
    const list = srvState.plaza || [];
    const cards = list.map(s => {
      const first = (s.channels || [])[0];
      return `<div class="srv-card home-srv-card">
        <div class="srv-head">
          <div class="srv-icon">${escS((s.name || 'S').charAt(0).toUpperCase())}</div>
          <div class="srv-meta">
            <div class="srv-name">${escS(s.name)} ${s.community_name ? `<span class="srv-badge com">🏛️ ${escS(s.community_name)}</span>` : ''}${s.is_owner ? '<span class="srv-badge owner">我的</span>' : ''}</div>
            <div class="srv-desc">${escS(s.desc || '没有简介')}</div>
            <div class="srv-plaza-meta"><span># ${s.channels_count || 0} 频道</span><span>👥 ${s.members_count || 0} 人</span></div>
          </div>
          <div class="srv-head-btns">
            ${s.is_member
              ? (first ? `<button class="vh-btn primary srv-enter" onclick="serverEnterRoom('${escS(first.id)}')">进入</button>` : `<button class="vh-btn" onclick="openMineServer('${escS(s.id)}')">管理</button>`)
              : `<button class="vh-btn primary srv-enter" onclick="serverJoinOpen('${escS(s.id)}')">＋ 加入</button>`}
            ${s.can_manage ? `<button class="vh-btn" onclick="openMineServer('${escS(s.id)}')">⚙</button>` : ''}
          </div>
        </div>
      </div>`;
    }).join('');
    root.innerHTML = cards || `<div class="home-empty-card"><span>🖥️</span><div><b>广场上还没有服务器</b><p>建一个自己的服务器，开几个频道，邀请朋友进来聊天。</p></div><button class="vh-btn primary" onclick="openAppView('mine');setTimeout(function(){try{srvOpenCreate();}catch(e){}},120)">＋ 新建服务器</button></div>`;
  }

  // ---------- 我的（管理我的服务器 / 群聊 / 社区） ----------
  function renderMineView() {
    setHead('我的', '<button class="vh-btn" onclick="openAppView(\'servers\')">← 回主页</button><button class="vh-btn primary" onclick="srvOpenCreate()">＋ 新建服务器</button>');
    const me = { id: USER.id, name: USER.name, avatar: USER.avatar };
    $v('viewBody').innerHTML = `
      <div class="view-inner mine-page" id="mineRoot">
        <section class="mine-profile">
          ${avatarHtml(me, 'mine-av')}
          <div class="mine-profile-info">
            <div class="mine-name">${escS(USER.name)} <span class="mine-role-pill">${escS(srvState.wallet ? srvState.wallet.role_name : (USER.roleName || '用户'))}</span></div>
            <div class="mine-id">ID: ${escS(USER.code)} <span id="mineQuota">…</span></div>
          </div>
          <div class="mine-profile-btns">
            <button class="vh-btn" onclick="openPointsCenter()">🪙 积分中心</button>
            <button class="vh-btn" onclick="openDrawer('me')">✏️ 资料</button>
            ${USER.isAdmin ? `<a class="vh-btn" href="admin.php" target="_blank">🛠️ 管理后台</a>` : ''}
          </div>
        </section>
        <section class="mine-block">
          <div class="home-block-head"><div><h3>🖥️ 我的服务器</h3><p>管理服务器资料、频道、成员、AI 机器人和所属社区</p></div><button class="vh-btn" onclick="srvOpenCreate()">＋ 新建</button></div>
          <div id="mineServers"><div class="tiny-empty">加载中…</div></div>
        </section>
        <section class="mine-block">
          <div class="home-block-head"><div><h3>💬 我的群聊</h3><p>群主可换群头像、改归属、清空消息或删除群聊</p></div><button class="vh-btn" onclick="openCreateRoomModal()">＋ 新建群聊</button></div>
          <div id="mineRooms"><div class="tiny-empty">群聊加载中…</div></div>
        </section>
        <section class="mine-block" id="mineComWrap" hidden>
          <div class="home-block-head"><div><h3>🏛️ 我管理的社区</h3><p>社区可以收纳多个服务器</p></div><button class="vh-btn primary" onclick="openCommunityForm()">＋ 新建社区</button></div>
          <div id="mineComs"></div>
        </section>
      </div>`;
    Promise.all([loadEconomy(), loadCommunities(), loadMyServers()]).then(() => {
      const w = srvState.wallet;
      const q = $v('mineQuota');
      if (q && w) q.textContent = '· 建群聊 ' + (w.room_cost ? w.room_cost + ' 积分' : '免费') + ' · 建服务器 ' + (w.server_cost ? w.server_cost + ' 积分' : '免费');
      drawMineServers();
      drawMineComs();
    });
    loadMineRooms();
  }
  async function loadMineRooms() {
    try { const d = await getJSON('api/sidebar.php'); srvState.mineRooms = d.rooms || []; } catch (e) { srvState.mineRooms = []; }
    drawMineRooms();
  }
  function drawMineRooms() {
    const box = $v('mineRooms');
    if (!box) return;
    const list = (srvState.mineRooms || []).filter(r => r.id !== 'lobby' && (r.owner_id === USER.id || USER.isAdmin));
    if (!list.length) {
      box.innerHTML = '<div class="home-empty-card"><span>💬</span><div><b>你还没有自己的群聊</b><p>点「新建群聊」创建一个，建群会按你的身份扣积分。</p></div><button class="vh-btn primary" onclick="openCreateRoomModal()">＋ 新建群聊</button></div>';
      return;
    }
    box.innerHTML = list.map(r => {
      const avUrl = r.avatar_url || (r.avatar ? 'uploads/avatars/' + encodeURIComponent(r.avatar) : '');
      const avHtml = avUrl ? `<img src="${escS(avUrl)}" alt="">` : (r.locked ? '🔒' : '💬');
      const isOwner = r.owner_id === USER.id;
      const parents = (r.parents || []).join(' · ') || '主服务器';
      return `<div class="mine-room-row">
        <div class="mine-room-av">${avHtml}</div>
        <div class="mine-room-info">
          <b>${escS(r.name)} ${isOwner ? '<span class="srv-badge owner">群主</span>' : '<span class="srv-badge">管理</span>'}${r.locked ? ' <span class="srv-badge">🔒</span>' : ''}</b>
          <span>🧭 ${escS(parents)} · ${escS(r.desc || '群聊')}</span>
        </div>
        <div class="mine-room-btns">
          <button class="vh-btn" onclick="enterRoomFromMine('${escS(r.id)}')">进入</button>
          <label class="vh-btn mine-av-btn">换头像<input type="file" accept="image/*" style="display:none" onchange="uploadRoomAvatar(this,'${escS(r.id)}')"></label>
          <button class="vh-btn primary" onclick="openRoomDetailById('${escS(r.id)}')">管理</button>
        </div>
      </div>`;
    }).join('');
  }
  function enterRoomFromMine(id) {
    if (typeof closeAppView === 'function') closeAppView();
    setTimeout(() => {
      const el = document.querySelector('.room-item[data-room="' + id + '"]');
      if (el && typeof window.switchRoom === 'function') { window.switchRoom(id); return; }
      toastS('请先在左栏切换到它所属的圈子，再点这个群聊');
    }, 80);
  }
  function drawMineComs() {
    const wrap = $v('mineComWrap'), box = $v('mineComs');
    if (!wrap || !box) return;
    const coms = (srvState.communities || []).filter(c => c.can_manage);
    if (!coms.length && !srvState.canCreateCommunity) { wrap.hidden = true; return; }
    wrap.hidden = false;
    box.innerHTML = coms.length ? coms.map(c => `<div class="mine-com-row">
      <span class="mcr-icon">🏛️</span>
      <div><b>${escS(c.name)}</b><i>${escS(c.desc || '还没有简介')} · ${c.server_count || 0} 个服务器</i></div>
      ${c.is_owner ? '<span class="srv-badge owner">创建者</span>' : '<span class="srv-badge">管理员</span>'}
    </div>`).join('') : '<div class="side-empty" style="padding:14px">你还没有可管理的社区</div>';
  }
  function drawMineServers() {
    const root = $v('mineServers');
    if (!root) return;
    const w = srvState.wallet;
    const list = srvState.list || [];
    const manageableComs = (srvState.communities || []).filter(c => c.can_manage);
    const comSelect = manageableComs.length ? `<select class="srv-input" id="srvNewCommunity"><option value="">不归属社区</option>${manageableComs.map(c => `<option value="${escS(c.id)}">🏛️ ${escS(c.name)}</option>`).join('')}</select>` : '';
    const createBox = srvState.showCreate ? `
      <div class="srv-card srv-form">
        <div class="srv-form-title">新建服务器 ${w ? `<span class="srv-form-cost">🪙 ${w.server_cost ? w.server_cost + ' 积分' : '管理员免费'} · 数量不限，自由创建</span>` : ''}</div>
        <input class="srv-input" id="srvNewName" maxlength="30" placeholder="服务器名称（必填）">
        <input class="srv-input" id="srvNewDesc" maxlength="120" placeholder="简介（可选）">
        <input class="srv-input" id="srvNewChan" maxlength="20" placeholder="第一个频道名（默认：大厅）">
        ${comSelect}
        <div class="srv-row-btns"><button class="vh-btn primary" onclick="serverCreate()">创建</button><button class="vh-btn" onclick="serverToggleCreate()">取消</button></div>
      </div>` : '';
    const joinBox = `
      <div class="srv-card srv-join">
        <div class="srv-join-title">🔑 通过邀请码加入服务器</div>
        <div class="srv-inline">
          <input class="srv-input" id="srvJoinCode" maxlength="32" placeholder="输入服务器邀请码">
          <button class="vh-btn primary" onclick="serverJoin()">加入</button>
        </div>
      </div>`;
    const cards = list.map(srvCardMine).join('');
    root.innerHTML = createBox + joinBox + (cards || '<div class="home-empty-card"><span>🖥️</span><div><b>你还没有服务器</b><p>点「＋ 新建」花积分创建一个（也可以去主页广场加入别人的）。</p></div><button class="vh-btn primary" onclick="srvOpenCreate()">＋ 新建服务器</button></div>');
  }
  async function loadEconomy() {
    try { srvState.wallet = await getJSON('api/economy.php?action=wallet'); } catch (e) { srvState.wallet = null; }
    updateWalletUI();
  }
  function updateWalletUI() {
    const w = srvState.wallet;
    if (!w) return;
    const set = (id, v) => { const el = $v(id); if (el) el.textContent = String(v); };
    set('srvCoinCount', w.coins);
    set('srvRolePill', w.role_name + (w.vip_active ? ' · VIP生效中' : ''));
    set('srvQuotaLine', '数量不限 · 建群聊 ' + (w.room_cost ? w.room_cost + ' 积分' : '免费') + ' · 建服务器 ' + (w.server_cost ? w.server_cost + ' 积分' : '免费'));
    set('srvStatOwned', w.owned_servers);
  }
  async function loadMyServers() {
    try { const d = await getJSON('api/servers.php?action=list'); srvState.list = d.servers || []; } catch (e) { srvState.list = []; }
  }
  async function loadPlaza() {
    try { const d = await getJSON('api/servers.php?action=directory'); srvState.plaza = d.servers || []; } catch (e) { srvState.plaza = []; }
    const setTxt = (id, v) => { const el = $v(id); if (el) el.textContent = String(v); };
    setTxt('srvStatTotal', (srvState.plaza || []).length);
    const joined = (srvState.plaza || []).filter(s => s.is_member).length;
    setTxt('srvStatJoined', joined);
  }
  async function loadCommunities() {
    try {
      const d = await getJSON('api/communities.php?action=list');
      srvState.communities = d.communities || [];
      srvState.canCreateCommunity = !!d.can_create;
    } catch (e) { srvState.communities = []; srvState.canCreateCommunity = false; }
  }
  async function loadServers() {
    await Promise.all([loadMyServers(), loadEconomy(), loadPlaza(), loadCommunities()]);
    drawServers();
    if (typeof window.wsReload === 'function') { try { await window.wsReload(); } catch (e) {} }
  }
  async function loadSrvFriendsStat() {
    const el = $v('srvStatFriends');
    if (!el) return;
    try { const d = await getJSON('api/sidebar.php'); el.textContent = ((d && d.friends) || []).length; } catch (e) { el.textContent = '–'; }
  }
  function serverOpenMessages() {
    if (document.body.classList.contains('view-open')) closeAppView();
    if (typeof window.backToRoomList === 'function' && window.innerWidth <= 880) { try { window.backToRoomList(); } catch (e) {} }
    const roomsTab = document.querySelector('.sidebar-tab[data-pane="rooms"]');
    if (roomsTab && typeof window.switchSidePane === 'function') window.switchSidePane('rooms', roomsTab);
    if (window.innerWidth <= 880) toastS('在左侧「私信」标签里点好友即可发消息');
  }
  // ---------- 积分中心（独立界面：概览 / 任务 / 商店 / 明细） ----------
  const pointsState = { tab: 'overview' };
  function openPointsCenter() {
    pointsState.tab = 'overview';
    openAppView('points');
  }
  function pointsSwitchTab(tab) {
    if (!['overview', 'tasks', 'shop', 'ledger'].includes(tab)) tab = 'overview';
    pointsState.tab = tab;
    if (!srvState.wallet) { loadEconomy().then(renderPointsBody); return; }
    renderPointsBody();
    const body = $v('viewBody'); if (body) body.scrollTop = 0;
  }
  function pointsRefresh() {
    loadEconomy().then(() => { renderPointsBody(); toastS('积分数据已刷新'); });
  }
  function renderPoints() {
    setHead('积分中心', '<button class="vh-btn" onclick="pointsRefresh()">⟳ 刷新</button>');
    const body = $v('viewBody');
    body.innerHTML = '<div class="view-inner pts-page" id="ptsRoot"><div class="tiny-empty">积分中心加载中…</div></div>';
    body.scrollTop = 0;
    loadEconomy().then(() => { renderPointsBody(); });
  }
  function renderPointsBody() {
    const root = $v('ptsRoot');
    if (!root) return;
    const w = srvState.wallet;
    if (!w) { root.innerHTML = showEmpty('📡', '积分数据加载失败，请稍后刷新'); return; }
    const tasks = w.tasks || [];
    const shop = w.shop || [];
    const ledger = w.ledger || [];
    const undone = tasks.filter(t => !t.claimed).length;
    const tab = pointsState.tab;
    const isVipPlus = parseInt(w.effective_role, 10) <= 3;
    const isAdminRole = parseInt(w.effective_role, 10) <= 1;

    // 成长线 / 身份权益卡
    const promo = w.promo || {};
    const pDays = Math.min(promo.days || 0, promo.need_days || 7), pTasks = Math.min(promo.tasks || 0, promo.need_tasks || 10), pStreak = Math.min(promo.best_streak || 0, promo.need_streak || 3);
    let sideCard = '';
    if (!isVipPlus && !promo.done) {
      sideCard = `
        <div class="pts-card">
          <div class="pts-panel-head"><h4>🌱 成长线 · 自动升级 VIP</h4><span>全部完成自动升级</span></div>
          <div class="pts-promo">
            <div class="pts-promo-row"><span>注册天数</span><div class="pts-bar"><i style="width:${Math.round(pDays * 100 / (promo.need_days || 7))}%"></i></div><b>${promo.days || 0}/${promo.need_days || 7}</b></div>
            <div class="pts-promo-row"><span>累计每日任务</span><div class="pts-bar"><i style="width:${Math.round(pTasks * 100 / (promo.need_tasks || 10))}%"></i></div><b>${promo.tasks || 0}/${promo.need_tasks || 10}</b></div>
            <div class="pts-promo-row"><span>连续签到（历史最高）</span><div class="pts-bar"><i style="width:${Math.round(pStreak * 100 / (promo.need_streak || 3))}%"></i></div><b>${promo.best_streak || 0}/${promo.need_streak || 3}</b></div>
            <div class="pts-note">三条全部完成后自动升级为 VIP，可创建社区，建群聊 / 建服务器也更便宜。也可以去商店买 7 天 VIP 体验卡。</div>
          </div>
        </div>`;
    } else {
      sideCard = `
        <div class="pts-card">
          <div class="pts-panel-head"><h4>${isAdminRole ? '👑 管理员权益' : (isVipPlus ? '✨ VIP / 版主权益' : '🌱 身份与权益')}</h4><span>当前身份：${escS(w.role_name)}${w.vip_active ? ' · VIP 生效中' : ''}</span></div>
          <div class="pts-rights">
            <div><span>建群聊</span><b>${w.room_cost ? w.room_cost + ' 积分' : '免费'}</b></div>
            <div><span>建服务器</span><b>${w.server_cost ? w.server_cost + ' 积分' : '免费'}</b></div>
            <div><span>创建社区</span><b>${w.can_create_community ? '可以' : '需 VIP / 版主'}</b></div>
            <div><span>服务器数量</span><b>不限</b></div>
          </div>
          <div class="pts-note">${isAdminRole ? '管理员建群、建服不花积分，还可以在后台管理主服务器与大厅规则。' : (isVipPlus ? '你是高身份用户：建群建服享受折扣，还可以创建社区。' : '积分不能充值，保持签到和活跃就能慢慢升级。')}</div>
        </div>`;
    }

    // 各面板内容
    let panel = '';
    if (tab === 'overview') {
      panel = `
        <div class="pts-grid">
          <div class="pts-card">
            <div class="pts-panel-head"><h4>🌱 怎么获得积分</h4><span>积分不能充值</span></div>
            <div class="pts-ways">
              <div class="pts-way"><span class="pw-ico">📅</span><div><b>每日签到</b><i>连续签到奖励更高，今天签到可得 +${w.checked_in_today ? 0 : w.next_checkin_reward} 积分</i></div><button class="pts-mini-btn" onclick="doDailyCheckin()" ${w.checked_in_today ? 'disabled' : ''}>${w.checked_in_today ? '已签到' : '去签到'}</button></div>
              <div class="pts-way"><span class="pw-ico">✅</span><div><b>每日任务</b><i>发言、玩游戏等日常任务，每天 0 点刷新</i></div><button class="pts-mini-btn" onclick="pointsSwitchTab('tasks')">做任务${undone ? '（' + undone + '）' : ''}</button></div>
              <div class="pts-way"><span class="pw-ico">🎮</span><div><b>玩游戏</b><i>游戏中心每局消耗积分，节假日限免时免费玩</i></div><button class="pts-mini-btn" onclick="openAppView('games')">去游戏中心</button></div>
              <div class="pts-way"><span class="pw-ico">💡</span><div><b>花积分的地方</b><i>建群聊 ${w.room_cost ? w.room_cost + ' 积分' : '免费'} · 建服务器 ${w.server_cost ? w.server_cost + ' 积分' : '免费'} · 商店兑换</i></div><button class="pts-mini-btn" onclick="pointsSwitchTab('shop')">看商店</button></div>
            </div>
          </div>
          ${sideCard}
        </div>`;
    } else if (tab === 'tasks') {
      const taskHtml = tasks.map(t => {
        const can = !t.claimed && (t.key !== 'chat' || t.need);
        return `<div class="pts-task ${t.claimed ? 'done' : ''}">
          <span class="pts-task-ico">${t.claimed ? '✅' : (t.key === 'chat' ? '💬' : (t.key === 'game' ? '🎮' : '🎯'))}</span>
          <div class="pts-task-info"><b>${escS(t.title)}</b><span>${escS(t.desc)}</span></div>
          <button class="pts-claim-btn ${can ? 'ready' : ''}" ${t.claimed || !can ? 'disabled' : ''} onclick="claimTaskReward('${escS(t.key)}')">${t.claimed ? '已领取' : (t.key === 'chat' && !t.need ? '未发言' : '+' + t.reward + ' 积分')}</button>
        </div>`;
      }).join('') || '<div class="tiny-empty">今天没有任务</div>';
      panel = `<div class="pts-card"><div class="pts-panel-head"><h4>✅ 每日任务</h4><span>每天 0 点刷新 · 完成后手动领取</span></div><div class="pts-tasks">${taskHtml}</div></div>`;
    } else if (tab === 'shop') {
      const shopHtml = shop.map(it => {
        const enough = w.coins >= it.price;
        return `<div class="pts-shop-item">
          <div class="pts-shop-icon">${escS(it.icon || '🎁')}</div>
          <div class="pts-shop-info"><b>${escS(it.name)}</b><span>${escS(it.desc)}</span></div>
          <button class="pts-buy-btn ${enough ? '' : 'poor'}" onclick="buyShopItem('${escS(it.id)}')">🪙 ${it.price}${enough ? '' : ' · 积分不足'}</button>
        </div>`;
      }).join('') || '<div class="tiny-empty">商店暂时没有商品</div>';
      panel = `<div class="pts-card"><div class="pts-panel-head"><h4>🛒 积分商店</h4><span>当前 ${w.coins} 积分 · 不可充值，只能靠活跃获得</span></div><div class="pts-shop-list">${shopHtml}</div></div>`;
    } else {
      const ledgerHtml = ledger.slice(0, 100).map(l => `<div class="pts-ledger-row">
        <span class="pl-ico">${l.amount >= 0 ? '➕' : '➖'}</span>
        <div class="pl-main"><b>${escS(l.reason)}</b><i>${escS((l.time || '').slice(0, 16))}</i></div>
        <span class="pl-amt ${l.amount >= 0 ? 'plus' : 'minus'}">${l.amount >= 0 ? '+' : ''}${l.amount}</span>
      </div>`).join('') || '<div class="tiny-empty">还没有积分记录，签到或做任务后就会出现在这里</div>';
      panel = `<div class="pts-card"><div class="pts-panel-head"><h4>🧾 收支明细</h4><span>最近 ${Math.min(ledger.length, 100)} 条记录</span></div><div class="pts-ledger">${ledgerHtml}</div></div>`;
    }

    root.innerHTML = `
      <section class="pts-hero">
        <div class="pts-hero-top">
          <div class="pts-coin-badge"><span>🪙</span></div>
          <div class="pts-balance">
            <small>我的积分</small>
            <div class="pts-balance-num"><b id="ptsCoinNum">${w.coins}</b><span>积分</span></div>
            <div class="pts-role-line"><span class="pts-role-pill">${escS(w.role_name)}${w.vip_active ? ' · VIP 生效中' : ''}</span><i>积分不能充值，只能通过签到 / 任务 / 活动获得</i></div>
          </div>
          <button class="pts-checkin-btn ${w.checked_in_today ? 'done' : ''}" onclick="doDailyCheckin()" ${w.checked_in_today ? 'disabled' : ''}>${w.checked_in_today ? '✅ 今日已签到 · 连续 ' + w.streak + ' 天' : '📅 立即签到 +' + w.next_checkin_reward + ' 积分'}</button>
        </div>
        <div class="pts-stats">
          <div><b>${w.earned || 0}</b><span>累计获得</span></div>
          <div><b>${w.spent || 0}</b><span>累计花费</span></div>
          <div><b>${w.streak || 0} 天</b><span>连续签到</span></div>
          <div><b>${w.owned_servers || 0} 个</b><span>我的服务器</span></div>
        </div>
      </section>
      <div class="pts-tabs">
        <button class="pts-tab ${tab === 'overview' ? 'active' : ''}" onclick="pointsSwitchTab('overview')">📊 概览</button>
        <button class="pts-tab ${tab === 'tasks' ? 'active' : ''}" onclick="pointsSwitchTab('tasks')">✅ 每日任务${undone ? '<em>' + undone + '</em>' : ''}</button>
        <button class="pts-tab ${tab === 'shop' ? 'active' : ''}" onclick="pointsSwitchTab('shop')">🛒 积分商店</button>
        <button class="pts-tab ${tab === 'ledger' ? 'active' : ''}" onclick="pointsSwitchTab('ledger')">🧾 收支明细</button>
      </div>
      ${panel}`;
  }
  async function doDailyCheckin() {
    const d = await postJSON('api/economy.php?action=checkin', {});
    if (d.error) { toastS(d.error); if (d.wallet) { srvState.wallet = d.wallet; updateWalletUI(); } return; }
    srvState.wallet = d.wallet; updateWalletUI();
    toastS('签到成功！+' + d.reward + ' 积分（连续 ' + d.streak + ' 天）');
    if (state.view === 'points') renderPointsBody();
    else if ($v('tasksSheetRoot')) openTasksSheet();
  }
  async function claimTaskReward(key) {
    const d = await postJSON('api/economy.php?action=claim_task', { task: key });
    if (d.error) { toastS(d.error); return; }
    srvState.wallet = d.wallet; updateWalletUI();
    toastS('任务奖励 +' + d.reward + ' 积分');
    if (state.view === 'points') renderPointsBody();
    else openTasksSheet();
  }
  // 旧入口兼容：不再弹混杂的弹层，统一打开独立的积分中心界面
  function openTasksSheet() {
    pointsState.tab = 'tasks';
    if (state.view === 'points') { if (!srvState.wallet) loadEconomy().then(renderPointsBody); else renderPointsBody(); }
    else openAppView('points');
  }
  async function buyShopItem(itemId) {
    if (typeof confirm === 'function' && !confirm('确认用积分购买该商品？')) return;
    const d = await postJSON('api/economy.php?action=buy', { item: itemId });
    if (d.error) { toastS(d.error); if (d.wallet) { srvState.wallet = d.wallet; updateWalletUI(); } return; }
    srvState.wallet = d.wallet; updateWalletUI();
    toastS('购买成功：' + d.item.name);
    if (state.view === 'points') renderPointsBody();
    else openShopSheet();
  }
  function openShopSheet() {
    pointsState.tab = 'shop';
    if (state.view === 'points') { if (!srvState.wallet) loadEconomy().then(renderPointsBody); else renderPointsBody(); }
    else openAppView('points');
  }
  // ---------- 社区（版主+） ----------
  function openCommunityForm() {
    openSheet('新建社区（VIP / 版主及以上）', `
      <label>社区名称</label>
      <input type="text" id="comNewName" maxlength="30" placeholder="例如：ACG 联合社区">
      <label>社区简介（可选）</label>
      <input type="text" id="comNewDesc" maxlength="120" placeholder="一句话介绍你的社区">
      <div class="srv-row-btns"><button class="vh-btn primary" onclick="createCommunity()">创建社区</button></div>`);
  }
  async function createCommunity() {
    const name = (($v('comNewName') || {}).value || '').trim();
    const desc = (($v('comNewDesc') || {}).value || '').trim();
    if (!name) { toastS('请填写社区名称'); return; }
    const d = await postJSON('api/communities.php?action=create', { name, desc });
    if (d.error) { toastS(d.error); return; }
    closeSheet(); toastS('社区已创建');
    loadCommunities().then(drawServers);
  }
  async function serverSetCommunity(id) {
    const sel = $v('srvEditCommunity');
    const cid = sel ? sel.value : '';
    const d = await postJSON('api/communities.php?action=add_server', { community_id: cid, server_id: id });
    if (d.error) { toastS(d.error); return; }
    toastS(cid ? '已加入社区' : '已移出社区'); loadServers();
  }
  // ---------- 服务器创建 / 加入 / 管理 ----------
  function serverToggleCreate() { srvState.showCreate = !srvState.showCreate; drawServers(); }
  async function serverCreate() {
    const n = ($v('srvNewName') || {}).value || '';
    const ds = ($v('srvNewDesc') || {}).value || '';
    const ch = ($v('srvNewChan') || {}).value || '';
    const csel = $v('srvNewCommunity');
    const cid = csel ? csel.value : '';
    if (!n.trim()) { toastS('请填写服务器名称'); return; }
    const d = await postJSON('api/servers.php?action=create', { name: n.trim(), desc: ds.trim(), channel: ch.trim(), community_id: cid });
    if (d.error) { toastS(d.error); if (d.code === 'coins' && srvState.wallet) { srvState.wallet.coins = d.coins; updateWalletUI(); } return; }
    toastS('服务器已创建' + (d.cost ? '（已花费 ' + d.cost + ' 积分）' : ''));
    srvState.showCreate = false;
    srvState.sel = d.server.id;
    await loadServers();
    if (typeof window.wsEnterServer === 'function') window.wsEnterServer(d.server.id);
  }
  async function serverJoin() {
    const c = ($v('srvJoinCode') || {}).value || '';
    if (!c.trim()) { toastS('请输入邀请码'); return; }
    const d = await postJSON('api/servers.php?action=join', { code: c.trim() });
    if (d.error) { toastS(d.error); return; }
    toastS('已加入服务器：' + (d.server && d.server.name || ''));
    await loadServers();
    if (d.server && d.server.id && typeof window.wsEnterServer === 'function') window.wsEnterServer(d.server.id);
  }
  async function serverJoinOpen(id) {
    const d = await postJSON('api/servers.php?action=join_open', { id });
    if (d.error) { toastS(d.error); return; }
    toastS('已加入服务器：' + ((d.server && d.server.name) || ''));
    if (typeof window.wsReload === 'function') { try { await window.wsReload(); } catch (e) {} }
    if (d.room_id) serverEnterRoom(d.room_id);
    else loadServers();
  }
  function serverSelect(id) {
    if (state.view === 'mine') { srvState.sel = (srvState.sel === id ? '' : id); drawMineServers(); }
    else { srvState.sel = id; openAppView('mine'); }
  }
  function serverCopyInvite(id) {
    const s = srvState.list.find(x => x.id === id);
    if (!s || !s.invite_code) { toastS('没有可用邀请码'); return; }
    const txt = s.invite_code;
    if (typeof window.copyText === 'function') window.copyText(txt); else toastS('邀请码：' + txt);
  }
  async function serverUpdate(id) {
    const n = ($v('srvEditName') || {}).value || '';
    const ds = ($v('srvEditDesc') || {}).value || '';
    const d = await postJSON('api/servers.php?action=update', { id, name: n.trim(), desc: ds.trim() });
    if (d.error) { toastS(d.error); return; }
    toastS('已保存'); loadServers();
  }
  async function serverRegenInvite(id) {
    const d = await postJSON('api/servers.php?action=regen_invite', { id });
    if (d.error) { toastS(d.error); return; }
    toastS('邀请码已重置'); loadServers();
  }
  async function serverAddChannel(id) {
    const n = ($v('srvNewChannel') || {}).value || '';
    if (!n.trim()) { toastS('请输入频道名'); return; }
    const d = await postJSON('api/servers.php?action=add_channel', { id, name: n.trim() });
    if (d.error) { toastS(d.error); return; }
    toastS('频道已创建'); loadServers();
    if (typeof window.sidebarRefresh === 'function') window.sidebarRefresh(true);
  }
  async function serverDeleteChannel(sid, rid) {
    if (typeof confirm === 'function' && !confirm('删除该频道及其消息？')) return;
    const d = await postJSON('api/servers.php?action=delete_channel', { id: sid, room: rid });
    if (d.error) { toastS(d.error); return; }
    toastS('频道已删除'); loadServers();
    if (typeof window.sidebarRefresh === 'function') window.sidebarRefresh(true);
  }
  async function serverAddMember(id) {
    const code = ($v('srvAddMemberCode') || {}).value || '';
    if (!code.trim()) { toastS('请输入用户编码或 ID'); return; }
    const d = await postJSON('api/servers.php?action=add_member', { id, code: code.trim() });
    if (d.error) { toastS(d.error); return; }
    toastS('已添加成员'); loadServers();
  }
  async function serverRemoveMember(id, uid) {
    const d = await postJSON('api/servers.php?action=remove_member', { id, user: uid });
    if (d.error) { toastS(d.error); return; }
    toastS('已移除成员'); loadServers();
  }
  async function serverDelete(id) {
    if (typeof confirm === 'function' && !confirm('确定解散该服务器？所有频道和消息都会被删除。')) return;
    const d = await postJSON('api/servers.php?action=delete', { id });
    if (d.error) { toastS(d.error); return; }
    toastS('服务器已解散'); srvState.sel = ''; loadServers();
    if (typeof window.sidebarRefresh === 'function') window.sidebarRefresh(true);
  }
  async function serverLeave(id) {
    const d = await postJSON('api/servers.php?action=leave', { id });
    if (d.error) { toastS(d.error); return; }
    toastS('已退出服务器'); srvState.sel = ''; loadServers();
    if (typeof window.sidebarRefresh === 'function') window.sidebarRefresh(true);
  }
  function serverEnterRoom(rid) {
    // 服务器频道 → 进入 Discord 式服务器工作区（侧栏切为频道列表）
    if (typeof window.wsEnterRoomById === 'function') { window.wsEnterRoomById(rid); return; }
    if (typeof window.closeAppView === 'function') window.closeAppView();
    if (typeof window.switchRoom === 'function') window.switchRoom(rid);
  }
  // ---------- AI 机器人配置 ----------
  async function openBotSheet(serverId) {
    const d = await getJSON('api/bots.php?action=get&server_id=' + encodeURIComponent(serverId));
    if (d.error) { toastS(d.error); return; }
    const b = d.bot || { enabled: false, endpoint: '', model: '', trigger: 'AI:', system: '', api_key_set: false, api_key_hint: '' };
    openSheet('AI 机器人（OpenAI 兼容接口）', `
      <div class="bot-form" data-server="${escS(serverId)}">
        <div class="bot-note">在频道里发送以触发词开头的消息（例如 <code>AI: 你好</code>），机器人会调用你配置的接口回复。算力走你自己的 API 或本地模型（如 Ollama / LM Studio / llama.cpp）。<br><b>OpenClaw：</b>Gateway 原生兼容 OpenAI 接口：先在配置里开启 <code>gateway.http.endpoints.chatCompletions.enabled: true</code>；地址填 <code>http://127.0.0.1:18789/v1/chat/completions</code>，模型填 <code>openclaw</code>（默认 main 智能体）或 <code>openclaw:&lt;agentId&gt;</code>，API Key 填 <code>gateway.auth.token</code> / <code>OPENCLAW_GATEWAY_TOKEN</code>。ChatLite 会自动带上 user 会话键，让同一频道保持上下文。</div>
        <div class="bot-presets"><button type="button" class="vh-btn primary" onclick="botPresetOpenClaw()">⚡ 一键填入 OpenClaw 预设</button><span>OpenClaw Gateway 需先在本机/内网启动（默认端口 18789）</span></div>
        <label class="api-check"><input type="checkbox" id="botEnabled" ${b.enabled ? 'checked' : ''}> 启用 AI 机器人</label>
        <label>接口地址（OpenAI 兼容 /v1/chat/completions）</label>
        <input type="url" id="botEndpoint" value="${escS(b.endpoint || '')}" placeholder="https://api.openai.com/v1/chat/completions">
        <label>模型名</label>
        <input type="text" id="botModel" value="${escS(b.model || '')}" placeholder="gpt-4o-mini / qwen2.5 / deepseek-chat">
        <label>API Key${b.api_key_set ? '（已保存 ' + escS(b.api_key_hint) + '，留空则保持不变）' : '（本地模型可留空）'}</label>
        <input type="password" id="botApiKey" placeholder="${b.api_key_set ? '留空保持不变' : 'sk-...'}" autocomplete="off">
        <label>触发词</label>
        <input type="text" id="botTrigger" maxlength="12" value="${escS(b.trigger || 'AI:')}">
        <label>人设提示词（可选）</label>
        <input type="text" id="botSystem" maxlength="300" value="${escS(b.system || '')}" placeholder="你是本服务器的 AI 助手…">
        <div class="srv-row-btns"><button class="vh-btn primary" onclick="botSave('${escS(serverId)}')">保存 AI 配置</button></div>
      </div>`);
  }
  function botPresetOpenClaw() {
    const set = (id, v) => { const el = $v(id); if (el) el.value = v; };
    const en = $v('botEnabled'); if (en) en.checked = true;
    set('botEndpoint', 'http://127.0.0.1:18789/v1/chat/completions');
    set('botModel', 'openclaw');
    const tr = $v('botTrigger'); if (tr && !tr.value.trim()) tr.value = 'AI:';
    const sys = $v('botSystem'); if (sys && !sys.value.trim()) sys.value = '你是通过 OpenClaw Gateway 接入的 AI 助手，请用简洁中文回答。';
    const key = $v('botApiKey'); if (key) { key.placeholder = '填 OpenClaw gateway.auth.token（或 OPENCLAW_GATEWAY_TOKEN）'; key.focus(); }
    toastS('已填入 OpenClaw 预设（需先在 Gateway 开启 chatCompletions 端点），填好 Gateway Token 后保存');
  }
  async function botSave(serverId) {
    const payload = {
      server_id: serverId,
      enabled: !!($v('botEnabled') || {}).checked,
      endpoint: (($v('botEndpoint') || {}).value || '').trim(),
      model: (($v('botModel') || {}).value || '').trim(),
      trigger: (($v('botTrigger') || {}).value || 'AI:').trim() || 'AI:',
      system: (($v('botSystem') || {}).value || '').trim(),
      api_key: (($v('botApiKey') || {}).value || '').trim(),
      keep_key: true,
    };
    if (payload.enabled && !payload.endpoint) { toastS('请填写接口地址'); return; }
    const d = await postJSON('api/bots.php?action=save', payload);
    if (d.error) { toastS(d.error); return; }
    toastS('AI 机器人配置已保存'); closeSheet();
  }
  // ---------- 渲染服务器中心 ----------
  function srvCardMine(s) {
    const open = srvState.sel === s.id;
    const chs = (s.channels || []).map(c => `
      <div class="srv-item">
        <button class="srv-item-main" onclick="serverEnterRoom('${escS(c.id)}')"># ${escS(c.name)}${c.locked ? ' 🔒' : ''}</button>
        ${s.can_manage && (s.channels || []).length > 1 ? `<button class="srv-mini danger" onclick="serverDeleteChannel('${escS(s.id)}','${escS(c.id)}')">删除</button>` : ''}
      </div>`).join('') || '<div class="tiny-empty">还没有频道</div>';
    const mems = (s.members || []).map(m => `
      <span class="srv-chip">${m.role === 'owner' ? '👑 ' : ''}${escS(m.name)}${s.can_manage && m.role !== 'owner' ? ` <button class="srv-chip-x" onclick="serverRemoveMember('${escS(s.id)}','${escS(m.id)}')" title="移除">×</button>` : ''}</span>`).join('');
    const manageable = (srvState.communities || []).filter(c => c.can_manage);
    const comOptions = `<option value="">不归属社区</option>` + manageable.map(c => `<option value="${escS(c.id)}" ${s.community_id === c.id ? 'selected' : ''}>${escS(c.name)}</option>`).join('');
    const detail = open ? `
      <div class="srv-detail">
        ${s.can_manage ? `
          <div class="srv-sec-title">基本设置</div>
          <input class="srv-input" id="srvEditName" maxlength="30" value="${escS(s.name)}" placeholder="服务器名称">
          <input class="srv-input" id="srvEditDesc" maxlength="120" value="${escS(s.desc || '')}" placeholder="简介">
          <button class="vh-btn primary" onclick="serverUpdate('${escS(s.id)}')">保存设置</button>
          <div class="srv-sec-title">所属社区</div>
          <div class="srv-inline">
            <select class="srv-input" id="srvEditCommunity">${comOptions}</select>
            <button class="vh-btn" onclick="serverSetCommunity('${escS(s.id)}')">保存归属</button>
          </div>
          <div class="srv-sec-title">AI 机器人</div>
          <div class="srv-inline">
            <span class="srv-desc" style="flex:1">接入自己的 OpenAI 兼容模型，消息以触发词开头自动回复</span>
            <button class="vh-btn" onclick="openBotSheet('${escS(s.id)}')">🤖 配置 AI</button>
          </div>
          <div class="srv-sec-title">邀请码</div>
          <div class="srv-inline">
            <code class="srv-code">${escS(s.invite_code || '—')}</code>
            <button class="vh-btn" onclick="serverCopyInvite('${escS(s.id)}')">复制</button>
            <button class="vh-btn" onclick="serverRegenInvite('${escS(s.id)}')">重置</button>
          </div>` : ''}
        <div class="srv-sec-title">频道（${(s.channels || []).length}）</div>
        <div class="srv-list">${chs}</div>
        ${s.can_manage ? `<div class="srv-inline"><input class="srv-input" id="srvNewChannel" maxlength="20" placeholder="新频道名"><button class="vh-btn primary" onclick="serverAddChannel('${escS(s.id)}')">＋ 加频道</button></div>` : ''}
        <div class="srv-sec-title">成员（${(s.members || []).length}）</div>
        <div class="srv-chips">${mems}</div>
        ${s.can_manage ? `<div class="srv-inline"><input class="srv-input" id="srvAddMemberCode" maxlength="40" placeholder="用户编码 / 用户 ID"><button class="vh-btn primary" onclick="serverAddMember('${escS(s.id)}')">＋ 加成员</button></div>` : ''}
        <div class="srv-danger-row">
          ${s.is_owner || s.can_manage ? `<button class="vh-btn srv-danger" onclick="serverDelete('${escS(s.id)}')">解散服务器</button>` : ''}
          ${!s.is_owner && s.is_member ? `<button class="vh-btn" onclick="serverLeave('${escS(s.id)}')">退出服务器</button>` : ''}
        </div>
      </div>` : '';
    const firstCh = (s.channels || [])[0];
    return `<div class="srv-card${open ? ' open' : ''}">
      <div class="srv-head">
        <div class="srv-icon">${escS((s.name || 'S').charAt(0).toUpperCase())}</div>
        <div class="srv-meta">
          <div class="srv-name">${escS(s.name)} ${s.is_owner ? '<span class="srv-badge owner">👑 服主</span>' : '<span class="srv-badge">成员</span>'}${s.community_name ? `<span class="srv-badge com">🏛️ ${escS(s.community_name)}</span>` : ''}</div>
          <div class="srv-desc">${escS(s.desc || '这个人很懒，没有写简介')} · ${(s.channels || []).length} 频道 · ${(s.members || []).length} 人</div>
        </div>
        <div class="srv-head-btns">
          ${firstCh ? `<button class="vh-btn primary srv-enter" onclick="serverEnterRoom('${escS(firstCh.id)}')">进入</button>` : ''}
          <button class="vh-btn" onclick="serverSelect('${escS(s.id)}')">${open ? '收起' : (s.can_manage ? '管理' : '查看')}</button>
        </div>
      </div>
      ${detail}
    </div>`;
  }
  function drawServers() {
    if (state.view === 'mine') { drawMineServers(); drawMineComs(); }
    else if (state.view === 'servers') { drawHome(); }
  }  // ---------- 开放 API（令牌 + 文档） ----------
  function renderApiView() {
    setHead('开放 API', '');
    $v('viewBody').innerHTML = '<div class="view-inner" id="apiRoot"><div class="tiny-empty">加载中…</div></div>';
    loadTokens();
  }
  function apiBaseUrl() {
    const u = location.origin + location.pathname.replace(/[^/]*$/, '');
    return u + 'api/open.php';
  }
  async function loadTokens() {
    try {
      const d = await getJSON('api/tokens.php?action=list');
      apiState.tokens = d.tokens || [];
    } catch (e) { apiState.tokens = []; }
    drawApiView();
  }
  async function apiTokCreate() {
    const n = ($v('apiTokName') || {}).value || '';
    const rd = !!($v('apiScopeRead') || {}).checked;
    const wr = !!($v('apiScopeWrite') || {}).checked;
    if (!n.trim()) { toastS('请填写令牌名称'); return; }
    if (!rd && !wr) { toastS('至少勾选一个权限'); return; }
    const scopes = [];
    if (rd) scopes.push('read');
    if (wr) scopes.push('write');
    const d = await postJSON('api/tokens.php?action=create', { name: n.trim(), scopes });
    if (d.error) { toastS(d.error); return; }
    apiState.newToken = d.token;
    toastS('令牌已创建，请立即复制保存（只显示一次）');
    loadTokens();
  }
  async function apiTokRevoke(id) {
    const d = await postJSON('api/tokens.php?action=revoke', { id });
    if (d.error) { toastS(d.error); return; }
    toastS('令牌已撤销'); loadTokens();
  }
  function apiCopy(text, okMsg) {
    if (typeof window.copyText === 'function') window.copyText(text);
    else toastS(okMsg || '已复制');
  }
  function apiCopyNewToken() { if (apiState.newToken) apiCopy(apiState.newToken, '令牌已复制'); }
  function apiHideNewToken() { apiState.newToken = ''; drawApiView(); }
  function drawApiView() {
    const root = $v('apiRoot');
    if (!root) return;
    const base = apiBaseUrl();
    const tokBox = apiState.newToken ? `
      <div class="api-newtok">
        <div class="api-newtok-title">🔑 新令牌（只显示这一次，请立即保存）</div>
        <code id="apiNewTokVal">${escS(apiState.newToken)}</code>
        <div class="srv-row-btns">
          <button class="vh-btn primary" onclick="apiCopyNewToken()">复制令牌</button>
          <button class="vh-btn" onclick="apiHideNewToken()">我已保存</button>
        </div>
      </div>` : '';
    const rows = (apiState.tokens || []).map(t => `
      <div class="api-tok-row${t.revoked ? ' revoked' : ''}">
        <div class="api-tok-main">
          <div class="api-tok-name">${escS(t.name)} <span class="srv-badge">${(t.scopes || []).join(' + ')}</span></div>
          <div class="api-tok-meta"><code>${escS(t.prefix)}</code> · 创建 ${escS(t.created_at)}${t.last_used_at ? ' · 最近使用 ' + escS(t.last_used_at) : ' · 未使用'}${t.revoked ? ' · 已撤销' : ''}</div>
        </div>
        ${t.revoked ? '' : `<button class="vh-btn srv-danger" onclick="apiTokRevoke('${escS(t.id)}')">撤销</button>`}
      </div>`).join('') || '<div class="tiny-empty">还没有创建令牌</div>';
    root.innerHTML = `
      <div class="srv-card srv-form">
        <div class="srv-form-title">🔌 创建 API 令牌</div>
        <input class="srv-input" id="apiTokName" maxlength="30" placeholder="令牌名称，例如：我的博客机器人">
        <label class="api-check"><input type="checkbox" id="apiScopeRead" checked> 读取（房间 / 服务器 / 消息）</label>
        <label class="api-check"><input type="checkbox" id="apiScopeWrite" checked> 写入（发消息 / 建频道）</label>
        <div class="srv-row-btns"><button class="vh-btn primary" onclick="apiTokCreate()">生成令牌</button></div>
      </div>
      ${tokBox}
      <div class="section-label">我的令牌</div>
      <div class="api-tok-list">${rows}</div>
      <div class="section-label">接口文档 · Open API v1</div>
      <div class="srv-card api-doc">
        <div class="api-endpoint"><b>基础地址</b><code>${escS(base)}</code></div>
        <div class="api-endpoint"><b>认证</b>请求头 <code>Authorization: Bearer &lt;令牌&gt;</code> 或 <code>X-API-Key</code></div>
        <div class="api-endpoint"><b>GET/POST ?action=ping</b>健康检查（无需令牌）</div>
        <div class="api-endpoint"><b>?action=me</b>当前令牌对应的用户</div>
        <div class="api-endpoint"><b>?action=rooms</b>我能看到的房间列表（需 read）</div>
        <div class="api-endpoint"><b>?action=servers</b>我的服务器与频道（需 read）</div>
        <div class="api-endpoint"><b>?action=messages&room=大厅ID&limit=30&since=0</b>拉取消息（需 read）</div>
        <div class="api-endpoint"><b>POST ?action=send</b>JSON：<code>{"room":"房间ID","content":"你好"}</code>（需 write）</div>
        <div class="api-endpoint"><b>POST ?action=create_channel</b>JSON：<code>{"name":"新频道","server_id":"可选"}</code>（需 write）</div>
        <div class="api-note">限流：每个令牌 60 秒 120 次；请求体上限 64KB；撤销令牌立即失效；所有调用写入审计日志。跨域请在服务端环境变量 <code>CHATLITE_API_ORIGINS</code> 配置来源白名单。<br><b>OpenClaw 双向接入：</b>① 服务器 AI 机器人配置里点「一键填入 OpenClaw 预设」，ChatLite → OpenClaw Gateway；② 给 OpenClaw 一个这里的 API 令牌，让 OpenClaw 智能体通过本 API 读频道/发消息，实现 OpenClaw → ChatLite。</div>
        <pre class="api-curl">curl -H "Authorization: Bearer YOUR_TOKEN" \\
  "${escS(base)}?action=rooms"</pre>
      </div>`;
  }

  // ---------- 小程序平台（iframe 沙箱 + postMessage SDK） ----------
  const miniState = { apps: [], current: null, bound: false };
  function miniBindBridge() {
    if (miniState.bound) return;
    miniState.bound = true;
    window.addEventListener('message', async (e) => {
      const d = e.data;
      if (!d || d.__chatlite !== 'req') return;
      const fr = document.getElementById('miniAppFrame');
      if (!fr || e.source !== fr.contentWindow) return;
      const app = miniState.current;
      const reply = (ok, data, error) => {
        try { fr.contentWindow.postMessage({ __chatlite: 'res', id: d.id, ok, data, error }, '*'); } catch (err) {}
      };
      try {
        if (d.action === 'ready') { reply(true, { ok: true }); return; }
        if (!app) { reply(false, null, '小程序未就绪'); return; }
        if (d.action === 'getUser') {
          reply(true, { name: USER.name, code: USER.code, avatar: USER.avatar || '' }); return;
        }
        if (d.action === 'getCoins') {
          const w = await getJSON('api/economy.php?action=wallet');
          reply(true, { coins: w.coins || 0 }); return;
        }
        if (d.action === 'spend') {
          const amount = parseInt(d.amount, 10) || 0;
          const reason = String(d.reason || '小程序消费').slice(0, 40);
          if (amount < 1 || amount > 100) { reply(false, null, '金额需在 1~100 积分'); return; }
          if (!confirm('小程序「' + app.name + '」请求花费 ' + amount + ' 积分：' + reason + '\n确认支付？')) { reply(false, null, '用户取消支付'); return; }
          const r = await postJSON('api/economy.php?action=app_spend', { app: app.id, amount, reason });
          if (r.error) { reply(false, null, r.error); return; }
          reply(true, { coins: r.coins }); return;
        }
        if (d.action === 'sendToChat') {
          const text = String(d.text || '').slice(0, 500);
          if (!text) { reply(false, null, '内容为空'); return; }
          const r = await postJSON('api/chat.php?action=send', { room: 'lobby', msg: '🧩 [' + app.name + '] ' + text });
          if (r.error) { reply(false, null, r.error); return; }
          toastS('已发送到大厅'); reply(true, { ok: true }); return;
        }
        if (d.action === 'close') { closeMiniApp(); reply(true, { ok: true }); return; }
        reply(false, null, '未知操作');
      } catch (err) { reply(false, null, String(err)); }
    });
  }
  async function openMiniApp(id) {
    const app = (miniState.apps || []).find(a => a.id === id);
    if (!app) { toastS('小程序不存在'); return; }
    miniBindBridge();
    miniState.current = app;
    let ov = document.getElementById('miniAppOverlay');
    if (!ov) {
      ov = document.createElement('div');
      ov.id = 'miniAppOverlay';
      ov.className = 'mini-overlay';
      ov.innerHTML = `<div class="mini-shell">
        <div class="mini-bar"><span class="mini-title" id="miniTitle"></span><button class="mini-close" onclick="closeMiniApp()" title="关闭">✕</button></div>
        <iframe id="miniAppFrame" class="mini-frame" sandbox="allow-scripts allow-forms allow-popups allow-modals" referrerpolicy="no-referrer"></iframe>
      </div>`;
      document.body.appendChild(ov);
    }
    document.getElementById('miniTitle').textContent = (app.icon || '🧩') + ' ' + app.name;
    const fr = document.getElementById('miniAppFrame');
    fr.src = app.url;
    ov.hidden = false;
    document.body.classList.add('mini-open');
  }
  function closeMiniApp() {
    const ov = document.getElementById('miniAppOverlay');
    const fr = document.getElementById('miniAppFrame');
    if (fr) fr.src = 'about:blank';
    if (ov) ov.hidden = true;
    document.body.classList.remove('mini-open');
    miniState.current = null;
  }
  function renderMiniApps() {
    setHead('小程序平台', '<button class="vh-btn primary" onclick="openMiniAppForm()">＋ 发布小程序</button>');
    $v('viewBody').innerHTML = `
      <div class="view-inner">
        <div class="srv-tip">轻量小程序平台：把任意 https 网页 / 小游戏做成微应用，在沙箱 iframe 里运行；引入 <code>assets/js/miniapp-sdk.js</code> 后可读取用户昵称、查询/扣除积分、向大厅发消息。算力和文件都走你自己的托管地址，不占 ChatLite 服务器。</div>
        <div class="mini-grid" id="miniGrid"><div class="tiny-empty">加载中…</div></div>
        <div class="srv-card api-doc" style="margin-top:14px">
          <div class="section-label" style="margin-top:0">SDK 快速开始</div>
          <pre class="api-curl">&lt;script src="${escS(location.origin + location.pathname.replace(/[^/]*$/, ''))}assets/js/miniapp-sdk.js"&gt;&lt;/script&gt;
&lt;script&gt;
  const user = await ChatLite.getUser();
  const { coins } = await ChatLite.getCoins();
  await ChatLite.requestSpend(5, '买道具'); // 宿主弹出确认
  await ChatLite.sendToChat('我在小程序里拿到了高分！');
&lt;/script&gt;</pre>
          <div class="api-note">宿主（ChatLite）会对每次扣费弹出确认，单次最多 100 积分；iframe 不开启 same-origin，拿不到你的登录 Cookie。</div>
        </div>
      </div>`;
    loadMiniApps();
  }
  async function loadMiniApps() {
    let d = null;
    try { d = await getJSON('api/apps.php?action=list'); } catch (e) {}
    miniState.apps = (d && d.apps) || [];
    const grid = $v('miniGrid');
    if (!grid) return;
    if (!miniState.apps.length) { grid.innerHTML = '<div class="site-empty"><span class="se-icon">🧩</span>还没有小程序，点右上角「＋ 发布小程序」上架第一个吧</div>'; return; }
    grid.innerHTML = miniState.apps.map(a => `<div class="mini-card">
      <div class="mini-card-icon">${escS(a.icon || '🧩')}</div>
      <div class="mini-card-name">${escS(a.name)}</div>
      <div class="mini-card-desc">${escS(a.desc || '')}</div>
      <div class="mini-card-meta"><span>${escS(a.category || '工具')}</span><span>by ${escS(a.author_name || '匿名')}</span></div>
      <div class="mini-card-btns">
        <button class="vh-btn primary" onclick="openMiniApp('${escS(a.id)}')">打开</button>
        ${a.can_delete ? `<button class="vh-btn srv-danger" onclick="deleteMiniApp('${escS(a.id)}')">删除</button>` : ''}
      </div>
    </div>`).join('');
  }
  function openMiniAppForm() {
    openSheet('发布小程序', `
      <label>小程序名称</label>
      <input type="text" id="maName" maxlength="24" placeholder="例如：我的像素时钟">
      <label>图标（一个 emoji）</label>
      <input type="text" id="maIcon" maxlength="4" placeholder="🧩" value="🧩">
      <label>分类</label>
      <input type="text" id="maCat" maxlength="10" placeholder="工具 / 游戏 / 生活" value="工具">
      <label>简介</label>
      <input type="text" id="maDesc" maxlength="100" placeholder="一句话介绍它能做什么">
      <label>访问地址（https 网页，可托管在 GitHub Pages）</label>
      <input type="url" id="maUrl" placeholder="https://你的名字.github.io/my-app/">
      <div class="srv-row-btns"><button class="vh-btn primary" onclick="submitMiniApp()">发布上架</button></div>`);
  }
  async function submitMiniApp() {
    const name = (($v('maName') || {}).value || '').trim();
    const icon = (($v('maIcon') || {}).value || '🧩').trim() || '🧩';
    const category = (($v('maCat') || {}).value || '工具').trim() || '工具';
    const desc = (($v('maDesc') || {}).value || '').trim();
    const url = (($v('maUrl') || {}).value || '').trim();
    if (!name) { toastS('请填写小程序名称'); return; }
    if (!/^https?:\/\//i.test(url)) { toastS('请填写 https/http 开头的地址'); return; }
    const d = await postJSON('api/apps.php?action=create', { name, icon, category, desc, url });
    if (d.error) { toastS(d.error); return; }
    closeSheet(); toastS('小程序已上架 🎉'); loadMiniApps();
  }
  async function deleteMiniApp(id) {
    if (typeof confirm === 'function' && !confirm('确定下架并删除这个小程序？')) return;
    const d = await postJSON('api/apps.php?action=delete', { id });
    if (d.error) { toastS(d.error); return; }
    toastS('已删除'); loadMiniApps();
  }

  // ---------- 初始化 ----------
  function bootSocial() {
    window.GITHUB_URL = window.GITHUB_URL || 'https://github.com/cfy2012';
    window.REPO_URL = window.REPO_URL || 'https://github.com/cfy2012/chatlite';
    window.APP_VERSION = window.APP_VERSION || '2.0.0';
    const params = new URLSearchParams(location.search);
    const v = params.get('view');
    if (v && VIEWS.includes(v)) setTimeout(() => openAppView(v), 120);

    // 默认密码提醒
    try {
      if (sessionStorage.getItem('cl_pwd_default') === '1') {
        sessionStorage.removeItem('cl_pwd_default');
        setTimeout(() => {
          toastS('你正在使用默认密码，请到「我 → 编辑资料 / 修改密码」立即修改');
        }, 900);
      }
    } catch (e) {}
  }

  // ---------- 导出到全局 ----------
  Object.assign(window, {
    appSwitchTab, openAppView, closeAppView,
    toggleGames, openGameById, closeGameOverlay, reloadGame, toggleGameFullscreen,
    setGameCat, filterGameList, openGameForm, openGameDocs, submitGame, deleteGameById,
    renderCommunity, openSiteForm, submitSite, starSite, deleteSite,
    renderContacts, loadContacts, acceptFriendReq, rejectFriendReq,
    renderFavorites, loadFavorites, favOpenRoom, favDelete, favClearAll,
    renderServers, loadServers, serverToggleCreate, serverCreate, serverJoin, serverSelect,
    openHome, openMineServer, refreshMineIfOpen, renderMineView, loadMineRooms, openFestivalFromHome,
    serverCopyInvite, serverUpdate, serverRegenInvite, serverAddChannel, serverDeleteChannel,
    serverAddMember, serverRemoveMember, serverDelete, serverLeave, serverEnterRoom,
    serverOpenMessages, loadSrvFriendsStat,
    srvSwitchTab, srvOpenCreate, openTasksSheet, doDailyCheckin, claimTaskReward,
    openShopSheet, buyShopItem, openPointsCenter, pointsSwitchTab, pointsRefresh, renderPointsBody, openCommunityForm, createCommunity, serverSetCommunity,
    serverJoinOpen, openBotSheet, botSave, botPresetOpenClaw,
    renderMiniApps, loadMiniApps, openMiniApp, closeMiniApp, openMiniAppForm, submitMiniApp, deleteMiniApp,
    renderApiView, loadTokens, apiTokCreate, apiTokRevoke, apiCopyNewToken, apiHideNewToken,
    openComposer, appComposeUpload, removeComposeImg, publishMoment,
    toggleMomentLike, toggleMomentComment, sendMomentComment, deleteMomentById, loadMoreMoments,
    setThemeFromMe, openSheet, closeSheet, openViewLightbox, closeViewLightbox,
  });

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', bootSocial);
  else bootSocial();
})();
