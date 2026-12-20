/* ChatLite 每人一棵圣诞树：首次当日登录选背景与树样式，装扮后出现在朋友圈 */
(function () {
  'use strict';

  var state = {
    active: false, today: '', mine: null, others: [], configuredToday: false,
    loaded: false, loading: null
  };
  var BG_LIST = [
    { k: 'aurora', label: '极光夜空' },
    { k: 'snow', label: '雪地黄昏' },
    { k: 'cabin', label: '暖炉木屋' },
    { k: 'galaxy', label: '银河星空' }
  ];
  var TREE_LIST = [
    { k: 'classic', label: '经典红金' },
    { k: 'frost', label: '粉雪糖霜' },
    { k: 'gold', label: '金色流光' },
    { k: 'crystal', label: '冰蓝水晶' }
  ];
  var ORN_LIST = [
    { k: 'gift-red', label: '红金礼盒' },
    { k: 'gift-blue', label: '冰蓝礼盒' }
  ];
  var GIFT_SPOTS = [
    [40, 35, -6], [60, 38, 6], [29, 48, 5], [71, 50, -5],
    [38, 58, -4], [63, 60, 4], [23, 68, 5], [77, 69, -5],
    [48, 46, -7], [54, 70, 6], [18, 58, -5], [82, 60, 5]
  ];
  var setupBg = 'aurora', setupTree = 'classic';
  var detailUid = null, detailOrn = 'gift-red';

  function $(id) { return document.getElementById(id); }
  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
    });
  }
  function toast(msg) { if (typeof window.toast === 'function') window.toast(msg); }
  function apiGet(url) {
    return fetch(url, { cache: 'no-store', credentials: 'same-origin' }).then(function (r) { return r.json(); });
  }
  function apiPost(url, body) {
    return fetch(url, {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(body || {})
    }).then(function (r) { return r.json(); });
  }
  function shortDate(s) {
    s = String(s || '');
    if (!s) return '';
    var p = s.split(' ')[0].split('-');
    return p.length >= 3 ? (parseInt(p[1], 10) + '月' + parseInt(p[2], 10) + '日') : s;
  }
  function shortTime(s) {
    s = String(s || '');
    if (!s) return '';
    var t = new Date(s.replace(/-/g, '/'));
    if (isNaN(t)) return s;
    var d = new Date();
    var sameDay = t.getFullYear() === d.getFullYear() && t.getMonth() === d.getMonth() && t.getDate() === d.getDate();
    function pad(n) { return n < 10 ? '0' + n : '' + n; }
    return sameDay ? ('今天 ' + pad(t.getHours()) + ':' + pad(t.getMinutes()))
      : ((t.getMonth() + 1) + '月' + t.getDate() + '日 ' + pad(t.getHours()) + ':' + pad(t.getMinutes()));
  }

  function treeSvg(style) {
    var k = ['classic', 'frost', 'gold', 'crystal'].indexOf(style) >= 0 ? style : 'classic';
    return '<img class="xtree xst-' + k + '" src="assets/xmas/tree-' + k + '.png?v=20261221b" alt="" draggable="false">';
  }

  function giftKind(w) {
    var o = String((w && w.ornament) || '');
    return (o === 'gift-blue' || o === '❄️' || o === 'gift_blue') ? 'blue' : 'red';
  }
  function giftSrc(w) { return 'assets/xmas/gift-' + giftKind(w) + '.png?v=20261221b'; }

  function giftsLayerHtml(gifts, uid) {
    if (!gifts || !gifts.length) return '';
    var list = gifts.slice(-12);
    return '<div class="xcs-gift-layer">' + list.map(function (w, i) {
      var s = GIFT_SPOTS[i % GIFT_SPOTS.length];
      var wid = esc(w.id || ('g' + i));
      return '<span class="xcs-gift-slot" style="left:' + s[0] + '%;top:' + s[1] + '%">' +
        '<span class="xcs-gift-swing" style="--sway:' + s[2] + 'deg;animation-delay:-' + (i * 0.37).toFixed(2) + 's">' +
        '<span class="xcs-gift-string"></span>' +
        '<button type="button" class="xcs-gift-box" title="点开礼物" aria-label="点开礼物" onclick="event.stopPropagation();Xmas.openGift(\'' + esc(uid || '') + '\',\'' + wid + '\')">' +
        '<img src="' + giftSrc(w) + '" alt="礼物" draggable="false"></button>' +
        '</span></span>';
    }).join('') + '</div>';
  }

  function sceneHtml(bg, tree, greeting, extra, gifts, uid) {
    return '<div class="xcs-scene xbg-' + esc(bg || 'aurora') + ' ' + (extra || '') + '">' +
      '<div class="xcs-snow"></div><div class="xcs-stars"></div><div class="xcs-ground"></div>' +
      '<div class="xcs-tree-wrap"><div class="xcs-tree-stage">' + treeSvg(tree) + giftsLayerHtml(gifts, uid) + '</div></div>' +
      (greeting ? '<div class="xcs-greeting">' + esc(greeting) + '</div>' : '') +
      '</div>';
  }

  function getTree(uid) {
    if (state.mine && state.mine.uid === uid) return state.mine;
    for (var i = 0; i < state.others.length; i++) {
      if (state.others[i].uid === uid) return state.others[i];
    }
    return null;
  }

  function load(force) {
    if (state.loading && !force) return state.loading;
    state.loading = apiGet('api/events.php?action=xmas_get').then(function (d) {
      state.loading = null;
      if (!d || d.error) return state;
      state.active = !!d.active;
      state.today = d.today || '';
      state.mine = d.mine || null;
      state.others = d.others || [];
      state.configuredToday = !!d.configured_today;
      state.loaded = true;
      syncDom();
      return state;
    }).catch(function () { state.loading = null; state.loaded = true; return state; });
    return state.loading;
  }

  function syncDom() {
    var home = document.querySelector('[data-xcs-home]');
    if (home && home.parentNode) paintHome(home.parentNode);
    var mRoot = $('xmasMomentSection');
    if (mRoot && state.loaded) paintMoments(mRoot);
    var tv = $('xmasTreeOverlay');
    if (tv && !tv.hidden) renderDetail();
  }

  /* ================= 主页卡片 ================= */
  function mountHome(box) {
    if (!box) return;
    box.innerHTML = '<div class="xcs-home-card" data-xcs-home></div>';
    paintHome(box);
    load();
  }
  function paintHome(box) {
    if (!box) return;
    var mine = state.mine;
    var configured = state.configuredToday && mine;
    var bg = mine ? mine.bg : 'aurora';
    var tree = mine ? mine.tree : 'classic';
    var status = configured
      ? (mine.greeting ? '今日寄语：' + mine.greeting : '今天已经装扮好，去朋友圈看看大家的树')
      : '今天还没装扮，先选个背景和树的样子吧';
    box.innerHTML = '<div class="xcs-home-card" data-xcs-home>' +
      '<div class="xcs-home-preview">' + sceneHtml(bg, tree, '', 'xcs-home-scene', mine ? mine.wishes : [], mine ? mine.uid : '') + '</div>' +
      '<div class="xcs-home-txt"><b>🎄 ' + (mine ? esc(mine.name) + '的圣诞树' : '我的圣诞树') + '</b><span>' + esc(status) + '</span></div>' +
      '<button type="button" class="hfc-btn" onclick="' + (configured ? 'Xmas.goMoments()' : 'Xmas.openSetup()') + '">' +
      (configured ? '去朋友圈看 →' : '装扮我的树 →') + '</button></div>';
  }

  /* ================= 朋友圈里的圣诞树 ================= */
  function renderMomentsSection() {
    var root = $('xmasMomentSection');
    if (!root) return;
    if (!state.loaded) root.innerHTML = '<div class="xcs-m-loading">🎄 正在摆圣诞树…</div>';
    load(true).then(function () { paintMoments(root); });
  }
  function paintMoments(root) {
    if (!root) return;
    if (!state.active) { root.innerHTML = ''; return; }
    var mine = state.mine;
    var mineHtml;
    if (mine) {
      var configured = state.configuredToday;
      mineHtml = '<div class="xcs-mine-card" onclick="Xmas.openTree(\'' + esc(mine.uid) + '\')">' +
        sceneHtml(mine.bg, mine.tree, mine.greeting, 'xcs-mine-scene', mine.wishes, mine.uid) +
        '<div class="xcs-mine-foot"><div class="xcs-mine-info"><b>' + esc(mine.name) + ' 的圣诞树</b>' +
        '<span>' + (configured ? '今天已装扮' : '上次装扮 ' + esc(shortDate(mine.date))) + ' · 🎁 ' + (mine.wishes || []).length + ' 份礼物</span></div>' +
        '<button type="button" class="xcs-btn-soft" onclick="event.stopPropagation();Xmas.openSetup()">🎨 换装扮</button></div></div>';
    } else {
      mineHtml = '<div class="xcs-mine-empty"><div class="xcs-empty-tree">🎄</div>' +
        '<div><b>今天还没有你的圣诞树</b><span>选个背景和树的样子，它会出现在朋友圈里</span></div>' +
        '<button type="button" class="xcs-btn-main" onclick="Xmas.openSetup()">去装扮</button></div>';
    }
    var others = state.others || [];
    var othersHtml = '';
    if (others.length) {
      othersHtml = '<div class="xcs-m-head"><b>🎄 朋友们的圣诞树</b><span>点一下进树里挂礼物、拆礼物</span></div>' +
        '<div class="xcs-others">' + others.map(function (o) {
          return '<div role="button" tabindex="0" class="xcs-other-card" onclick="Xmas.openTree(\'' + esc(o.uid) + '\')">' +
            sceneHtml(o.bg, o.tree, '', 'xcs-other-scene', o.wishes, o.uid) +
            '<span class="xcs-other-foot"><b>' + esc(o.name) + '</b><i>🎁 ' + (o.wishes || []).length + '</i></span>' +
            '</div>';
        }).join('') + '</div>';
    }
    root.innerHTML = '<div class="xcs-m-wrap">' +
      '<div class="xcs-m-head"><b>🎄 圣诞树</b><span>每人一棵 · 点树上的礼物盒就能拆开</span></div>' +
      mineHtml + othersHtml + '</div><div class="xcs-m-divider"></div>';
  }

  /* ================= 装扮弹窗 ================= */
  function ensureSetup() {
    if ($('xmasSetupOverlay')) return;
    var div = document.createElement('div');
    div.className = 'xcs-overlay';
    div.id = 'xmasSetupOverlay';
    div.hidden = true;
    div.innerHTML = '<div class="xcs-modal" role="dialog" aria-modal="true" aria-label="装扮圣诞树">' +
      '<div class="xcs-modal-head"><div><b>🎄 给你的圣诞树挑个样子</b><span>每天第一次登进来都可以换一次</span></div>' +
      '<button type="button" class="xcs-x" onclick="Xmas.closeSetup()" title="关闭">✕</button></div>' +
      '<div class="xcs-setup-preview" id="xmasSetupPreview"></div>' +
      '<div class="xcs-pick-sec"><div class="xcs-pick-title">① 选背景</div><div class="xcs-bg-pick" id="xmasBgPick"></div></div>' +
      '<div class="xcs-pick-sec"><div class="xcs-pick-title">② 选树的样子</div><div class="xcs-tree-pick" id="xmasTreePick"></div></div>' +
      '<div class="xcs-greet-row"><input type="text" id="xmasGreetInput" maxlength="40" placeholder="③ 今日寄语（可不填，比如：圣诞快乐，今晚一起开黑）" oninput="Xmas.previewSetup()"></div>' +
      '<div class="xcs-modal-foot"><span>选好后会出现在朋友圈，朋友还能点进你的树挂祝福</span>' +
      '<button type="button" class="xcs-btn-main" id="xmasSetupSave" onclick="Xmas.saveSetup()">保存并去朋友圈 ✨</button></div></div>';
    div.addEventListener('click', function (e) { if (e.target === div) closeSetup(); });
    document.body.appendChild(div);
  }
  function openSetup() {
    ensureSetup();
    var m = state.mine;
    setupBg = (m && m.bg) || setupBg || 'aurora';
    setupTree = (m && m.tree) || setupTree || 'classic';
    var input = $('xmasGreetInput');
    if (input) input.value = (m && m.greeting) || '';
    renderSetupPickers();
    previewSetup();
    var ov = $('xmasSetupOverlay');
    if (ov) ov.hidden = false;
    document.body.classList.add('xcs-modal-open');
  }
  function closeSetup() {
    var ov = $('xmasSetupOverlay');
    if (ov) ov.hidden = true;
    document.body.classList.remove('xcs-modal-open');
  }
  function renderSetupPickers() {
    var bgs = $('xmasBgPick');
    if (bgs) {
      bgs.innerHTML = BG_LIST.map(function (b) {
        return '<button type="button" class="xcs-bg-opt xbg-' + b.k + (b.k === setupBg ? ' active' : '') + '" onclick="Xmas.pickBg(\'' + b.k + '\')">' +
          '<span class="xcs-bg-thumb"></span><b>' + b.label + '</b></button>';
      }).join('');
    }
    var ts = $('xmasTreePick');
    if (ts) {
      ts.innerHTML = TREE_LIST.map(function (t) {
        return '<button type="button" class="xcs-tree-opt' + (t.k === setupTree ? ' active' : '') + '" onclick="Xmas.pickTree(\'' + t.k + '\')">' +
          treeSvg(t.k) + '<b>' + t.label + '</b></button>';
      }).join('');
    }
  }
  function previewSetup() {
    var p = $('xmasSetupPreview');
    if (!p) return;
    var input = $('xmasGreetInput');
    var greet = input ? input.value.trim() : '';
    p.innerHTML = sceneHtml(setupBg, setupTree, greet, 'xcs-setup-scene');
  }
  function pickBg(k) { setupBg = k; renderSetupPickers(); previewSetup(); }
  function pickTree(k) { setupTree = k; renderSetupPickers(); previewSetup(); }
  function saveSetup() {
    var btn = $('xmasSetupSave');
    if (btn) { btn.disabled = true; btn.textContent = '正在装扮…'; }
    var input = $('xmasGreetInput');
    var greeting = input ? input.value.trim() : '';
    apiPost('api/events.php?action=xmas_save', { bg: setupBg, tree: setupTree, greeting: greeting }).then(function (d) {
      if (!d || d.error) throw new Error((d && d.error) || '保存失败');
      state.mine = d.tree;
      state.configuredToday = true;
      state.active = true;
      state.loaded = true;
      closeSetup();
      toast('🎄 圣诞树装扮好了，已放进朋友圈');
      syncDom();
      goMoments();
    }).catch(function (e) {
      toast((e && e.message) || '保存失败，稍后再试');
    }).then(function () {
      if (btn) { btn.disabled = false; btn.textContent = '保存并去朋友圈 ✨'; }
    });
  }
  function goMoments() {
    if (typeof window.openAppView === 'function') window.openAppView('moments');
    setTimeout(function () {
      var sec = $('xmasMomentSection');
      if (sec && sec.scrollIntoView) sec.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }, 180);
  }

  /* ================= 别人的树 / 挂祝福 ================= */
  function ensureDetail() {
    if ($('xmasTreeOverlay')) return;
    var div = document.createElement('div');
    div.className = 'xcs-overlay';
    div.id = 'xmasTreeOverlay';
    div.hidden = true;
    div.innerHTML = '<div class="xcs-modal xcs-detail" role="dialog" aria-modal="true" aria-label="圣诞树">' +
      '<div class="xcs-modal-head"><div><b id="xmasDetailTitle">圣诞树</b><span id="xmasDetailSub"></span></div>' +
      '<button type="button" class="xcs-x" onclick="Xmas.closeTree()" title="关闭">✕</button></div>' +
      '<div class="xcs-detail-body"><div class="xcs-detail-art" id="xmasDetailArt"></div>' +
      '<div class="xcs-detail-side" id="xmasDetailSide"></div></div></div>';
    div.addEventListener('click', function (e) { if (e.target === div) closeTree(); });
    document.body.appendChild(div);
  }
  function openTree(uid) {
    detailUid = uid;
    detailOrn = 'gift-red';
    ensureDetail();
    renderDetail();
    var ov = $('xmasTreeOverlay');
    if (ov) ov.hidden = false;
    document.body.classList.add('xcs-modal-open');
  }
  function closeTree() {
    var ov = $('xmasTreeOverlay');
    if (ov) ov.hidden = true;
    document.body.classList.remove('xcs-modal-open');
    detailUid = null;
  }
  function renderDetail() {
    var t = getTree(detailUid);
    if (!t) { closeTree(); return; }
    var isSelf = !!(state.mine && state.mine.uid === t.uid);
    var title = $('xmasDetailTitle'), sub = $('xmasDetailSub');
    if (title) title.textContent = (isSelf ? '我的圣诞树' : t.name + ' 的圣诞树');
    if (sub) sub.textContent = isSelf ? '朋友送你的礼物会挂在树上轻轻晃，点开就能拆' : (t.greeting || '点树上的礼物盒拆礼物，也可以给 TA 挂一个');
    var art = $('xmasDetailArt');
    if (art) art.innerHTML = sceneHtml(t.bg, t.tree, t.greeting, 'xcs-detail-scene', t.wishes, t.uid);
    var side = $('xmasDetailSide');
    if (!side) return;
    var wishes = (t.wishes || []).slice().reverse();
    var formHtml;
    if (isSelf) {
      formHtml = '<div class="xcs-self-tip">这是你的圣诞树。别人送你的礼物会挂在这棵树上轻轻晃，点一下礼物盒就能像拆信一样打开 🎁 想换样子点下面按钮。</div>' +
        '<button type="button" class="xcs-btn-main xcs-btn-wide" onclick="Xmas.closeTree();Xmas.openSetup()">🎨 重新装扮</button>';
    } else {
      formHtml = '<div class="xcs-wish-form">' +
        '<div class="xcs-orn-row"><span>选个礼物盒</span><div class="xcs-orn-list xcs-gift-list">' +
        ORN_LIST.map(function (o) {
          return '<button type="button" class="xcs-orn xcs-orn-gift' + (o.k === detailOrn ? ' active' : '') + '" data-orn="' + o.k + '" onclick="Xmas.pickOrn(\'' + o.k + '\')" title="' + o.label + '" aria-label="' + o.label + '">' +
            '<img src="assets/xmas/gift-' + (o.k === 'gift-blue' ? 'blue' : 'red') + '.png?v=20261221b" alt="' + o.label + '" draggable="false"></button>';
        }).join('') + '</div></div>' +
        '<div class="xcs-wish-input"><input type="text" id="xmasWishText" maxlength="60" placeholder="写句话和礼物一起挂到 TA 的树上…" onkeydown="if(event.key===\'Enter\')Xmas.submitWish()">' +
        '<button type="button" id="xmasWishBtn" onclick="Xmas.submitWish()">送礼物 🎁</button></div>' +
        '<div class="xcs-wish-msg" id="xmasWishMsg"></div></div>';
    }
    var listHtml = '<div class="xcs-detail-wishes"><div class="xcs-wish-head"><b>🎁 树上挂着的礼物</b><span>' + (wishes.length ? '共 ' + wishes.length + ' 份' : '') + '</span></div>' +
      (wishes.length
        ? wishes.map(function (w) {
            return '<div class="xcs-wish-item"><img class="xcs-wish-gift" src="' + giftSrc(w) + '" alt="礼物" draggable="false">' +
              '<div class="xcs-wish-body"><div>' + esc(w.text || '') + '</div><i>' + esc(w.from_name || '朋友') + ' · ' + esc(shortTime(w.time)) + '</i></div></div>';
          }).join('')
        : '<div class="xcs-wish-empty">树上还空空的，来挂第一份礼物吧 ✨</div>') + '</div>';
    side.innerHTML = formHtml + listHtml;
  }
  function pickOrn(o) {
    detailOrn = o;
    var btns = document.querySelectorAll('#xmasDetailSide .xcs-orn');
    Array.prototype.forEach.call(btns, function (b) { b.classList.toggle('active', b.getAttribute('data-orn') === o); });
  }
  function submitWish() {
    var t = getTree(detailUid);
    if (!t) return;
    var input = $('xmasWishText'), btn = $('xmasWishBtn'), msg = $('xmasWishMsg');
    var text = input ? input.value.trim() : '';
    if (!msg || !btn) return;
    msg.className = 'xcs-wish-msg'; msg.textContent = '';
    if (!text) { msg.textContent = '先写一句祝福吧'; return; }
    btn.disabled = true; btn.textContent = '正在挂礼物…';
    apiPost('api/events.php?action=xmas_wish', { target_uid: t.uid, text: text, ornament: detailOrn }).then(function (d) {
      if (!d || d.error) throw new Error((d && d.error) || '提交失败');
      t.wishes = t.wishes || [];
      t.wishes.push(d.wish);
      renderDetail();
      var m2 = $('xmasWishMsg');
      if (m2) { m2.className = 'xcs-wish-msg ok'; m2.textContent = '礼物挂好了！正在 TA 的树上轻轻晃悠 🎁'; }
      var r = $('xmasMomentSection');
      if (r) paintMoments(r);
      var hp = document.querySelector('[data-xcs-home]');
      if (hp && hp.parentNode) paintHome(hp.parentNode);
    }).catch(function (e) {
      msg.textContent = (e && e.message) || '提交失败，稍后再试';
      if (btn) { btn.disabled = false; btn.textContent = '送礼物 🎁'; }
    }).then(function () {
      var b2 = $('xmasWishBtn');
      if (b2 && !b2.disabled) { /* 成功后已重绘 */ }
    });
  }

  /* ================= 树上礼物：纸张撑开弹窗 ================= */
  function ensureGift() {
    if ($('xmasGiftOverlay')) return;
    var div = document.createElement('div');
    div.className = 'xcs-gift-overlay';
    div.id = 'xmasGiftOverlay';
    div.hidden = true;
    div.innerHTML = '<div class="xcs-paper" role="dialog" aria-modal="true" aria-label="圣诞礼物">' +
      '<span class="xcs-paper-tape"></span>' +
      '<button type="button" class="xcs-paper-x" onclick="Xmas.closeGift()" title="收起">✕</button>' +
      '<div class="xcs-paper-kicker">🎄 挂在你圣诞树上的礼物</div>' +
      '<div class="xcs-paper-head"><img id="xcsGiftImg" src="assets/xmas/gift-red.png?v=20261221b" alt="礼物" draggable="false">' +
      '<div><b id="xcsGiftTitle">来自朋友的礼物</b><span id="xcsGiftTime"></span></div></div>' +
      '<div class="xcs-paper-text" id="xcsGiftText"></div>' +
      '<div class="xcs-paper-line"></div>' +
      '<button type="button" class="xcs-paper-btn" onclick="Xmas.closeGift()">收下这份祝福 🎁</button>' +
      '</div>';
    div.addEventListener('click', function (e) { if (e.target === div) closeGift(); });
    document.body.appendChild(div);
  }
  function openGift(uid, wishId) {
    var t = getTree(uid);
    if (!t) { toast('这棵圣诞树找不到了'); return; }
    var w = null;
    var ws = t.wishes || [];
    for (var i = 0; i < ws.length; i++) {
      if (String(ws[i].id || '') === String(wishId || '')) { w = ws[i]; break; }
    }
    if (!w) { toast('这份礼物找不到了'); return; }
    ensureGift();
    var img = $('xcsGiftImg'), title = $('xcsGiftTitle'), time = $('xcsGiftTime'), text = $('xcsGiftText');
    if (img) img.src = giftSrc(w);
    if (title) title.textContent = '来自 ' + (w.from_name || '朋友') + ' 的圣诞礼物';
    if (time) time.textContent = shortTime(w.time) + ' · 挂在 ' + (t.name || 'TA') + ' 的树上';
    if (text) text.textContent = w.text || '圣诞快乐呀，送你个小礼物！';
    var ov = $('xmasGiftOverlay');
    if (!ov) return;
    ov.hidden = false;
    var paper = ov.querySelector('.xcs-paper');
    if (paper) {
      paper.style.animation = 'none';
      void paper.offsetWidth;
      paper.style.animation = '';
    }
    document.body.classList.add('xcs-modal-open');
  }
  function closeGift() {
    var ov = $('xmasGiftOverlay');
    if (ov) ov.hidden = true;
    var treeOv = $('xmasTreeOverlay'), setupOv = $('xmasSetupOverlay');
    var treeOpen = treeOv && !treeOv.hidden;
    var setupOpen = setupOv && !setupOv.hidden;
    if (!treeOpen && !setupOpen) document.body.classList.remove('xcs-modal-open');
  }

  /* ================= 自动弹窗 / 初始化 ================= */
  function autoPrompt() {
    load().then(function (s) {
      if (!s || !s.active || s.configuredToday) return;
      var key = 'chatlite_xmas_auto_' + (s.today || '');
      try {
        if (localStorage.getItem(key) === '1') return;
        localStorage.setItem(key, '1');
      } catch (e) {}
      setTimeout(function () {
        if (!$('xmasSetupOverlay') || $('xmasSetupOverlay').hidden) openSetup();
      }, 800);
    });
  }

  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') return;
    if ($('xmasGiftOverlay') && !$('xmasGiftOverlay').hidden) closeGift();
    else if ($('xmasTreeOverlay') && !$('xmasTreeOverlay').hidden) closeTree();
    else if ($('xmasSetupOverlay') && !$('xmasSetupOverlay').hidden) closeSetup();
  });

  window.Xmas = {
    state: state,
    load: load,
    mountHome: mountHome,
    renderMomentsSection: renderMomentsSection,
    openSetup: openSetup,
    closeSetup: closeSetup,
    pickBg: pickBg,
    pickTree: pickTree,
    previewSetup: previewSetup,
    saveSetup: saveSetup,
    goMoments: goMoments,
    openTree: openTree,
    closeTree: closeTree,
    pickOrn: pickOrn,
    submitWish: submitWish,
    openGift: openGift,
    closeGift: closeGift
  };

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', autoPrompt);
  else setTimeout(autoPrompt, 300);
})();