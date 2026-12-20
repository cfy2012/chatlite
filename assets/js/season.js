/**
 * ChatLite 节日事件前端（build t）
 * 目前支持圣诞许愿树：主页立一棵大圣诞树 + 全屏飘雪 + 挂祝福/装饰。
 * 活动日期、标题、开关由管理后台「金币/活动」配置，无需重新部署。
 */
(function () {
  var evt = null;
  var wishes = [];
  var ornaments = ['⭐', '🔔', '🎁', '❄️', '🦌', '⛄', '🍬', '🎀'];
  var reduced = false;
  try { reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches; } catch (e) {}

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  async function boot() {
    try {
      var res = await fetch('api/events.php?action=active', { cache: 'no-store' });
      var d = await res.json();
      evt = (d.events || []).find(function (e) { return e.type === 'christmas'; });
      wishes = d.wishes || [];
    } catch (e) { return; }
    if (!evt) return;
    if (evt.config && Array.isArray(evt.config.ornaments) && evt.config.ornaments.length) ornaments = evt.config.ornaments;
    injectTree();
    startSnow();
    if (!sessionStorage.getItem('xmas_tree_min')) {
      var t = document.getElementById('xmasSideTree');
      if (t) t.classList.remove('minimized');
    }
  }

  function treeSvg(cls) {
    return '<svg class="' + cls + '" viewBox="0 0 220 280" aria-hidden="true">'
      + '<defs><linearGradient id="xg1" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#2fbf71"/><stop offset="1" stop-color="#0f7a46"/></linearGradient></defs>'
      + '<ellipse cx="110" cy="264" rx="62" ry="10" fill="rgba(0,0,0,.28)"/>'
      + '<rect x="96" y="228" width="28" height="32" rx="6" fill="#8b5a2b"/>'
      + '<polygon points="110,26 54,116 166,116" fill="url(#xg1)"/>'
      + '<polygon points="110,80 40,178 180,178" fill="url(#xg1)"/>'
      + '<polygon points="110,136 26,238 194,238" fill="url(#xg1)"/>'
      + '<polygon points="110,8 116,24 133,24 119,33 124,50 110,40 96,50 101,33 87,24 104,24" fill="#ffd54a"/>'
      + '<circle cx="110" cy="26" r="22" fill="rgba(255,213,74,.25)"/>'
      + '<g fill="#ffe08a"><circle cx="86" cy="96" r="3.5"/><circle cx="134" cy="108" r="3.5"/><circle cx="72" cy="154" r="3.5"/><circle cx="146" cy="160" r="3.5"/><circle cx="62" cy="212" r="3.5"/><circle cx="160" cy="210" r="3.5"/></g>'
      + '</svg>';
  }

  function injectTree() {
    var tree = document.createElement('div');
    tree.id = 'xmasSideTree';
    tree.className = 'xmas-tree minimized';
    tree.innerHTML = ''
      + '<button class="xmas-min-btn" type="button" title="收起 / 展开圣诞树">' + '🎄' + '</button>'
      + '<button class="xmas-tree-btn" type="button" onclick="openXmasModal()" title="打开圣诞许愿树">'
      + treeSvg('xmas-tree-svg')
      + '<span class="xmas-tree-orn o1">⭐</span><span class="xmas-tree-orn o2">🔔</span><span class="xmas-tree-orn o3">🎁</span><span class="xmas-tree-orn o4">❄️</span><span class="xmas-tree-orn o5">🎀</span>'
      + '<span class="xmas-tree-label">' + esc(evt.title || '圣诞许愿树') + '</span>'
      + '</button>';
    document.body.appendChild(tree);
    tree.querySelector('.xmas-min-btn').addEventListener('click', function (e) {
      e.stopPropagation();
      tree.classList.toggle('minimized');
      try { sessionStorage.setItem('xmas_tree_min', tree.classList.contains('minimized') ? '1' : ''); } catch (err) {}
    });

    var modal = document.createElement('div');
    modal.id = 'xmasModal';
    modal.className = 'xmas-modal';
    modal.hidden = true;
    modal.innerHTML = ''
      + '<div class="xmas-modal-box">'
      + '<button class="xmas-modal-close" type="button" onclick="closeXmasModal()">✕</button>'
      + '<div class="xmas-modal-head"><h2>🎄 ' + esc(evt.title || '圣诞快乐') + '</h2><p>' + esc(evt.desc || '') + '</p></div>'
      + '<div class="xmas-stage" id="xmasStage">'
      + treeSvg('xmas-big-svg')
      + '<div class="xmas-wish-tags" id="xmasWishTags"></div>'
      + '</div>'
      + '<div class="xmas-form">'
      + '<input type="text" id="xmasWishText" maxlength="80" placeholder="写一句圣诞祝福，挂到树上…">'
      + '<div class="xmas-orn-row" id="xmasOrnRow">' + ornaments.map(function (o, i) {
        return '<button type="button" class="xmas-orn' + (i === 0 ? ' active' : '') + '" data-orn="' + esc(o) + '" onclick="pickXmasOrn(this)">' + esc(o) + '</button>';
      }).join('') + '</div>'
      + '<button class="xmas-submit" type="button" onclick="submitXmasWish()">挂上圣诞树 ✨</button>'
      + '</div>'
      + '<div class="xmas-wish-list" id="xmasWishList"></div>'
      + '</div>';
    modal.addEventListener('click', function (e) { if (e.target === modal) window.closeXmasModal(); });
    document.body.appendChild(modal);
    renderWishes();
  }

  function renderWishes() {
    var tags = document.getElementById('xmasWishTags');
    var list = document.getElementById('xmasWishList');
    if (!tags || !list) return;
    // 树上挂最近 10 条祝福
    var slots = [
      { l: 20, t: 26 }, { l: 68, t: 20 }, { l: 12, t: 44 }, { l: 76, t: 42 }, { l: 30, t: 58 },
      { l: 64, t: 60 }, { l: 16, t: 74 }, { l: 72, t: 78 }, { l: 44, t: 38 }, { l: 46, t: 84 }
    ];
    var recent = wishes.slice(0, 10);
    tags.innerHTML = recent.map(function (w, i) {
      var s = slots[i % slots.length];
      return '<button type="button" class="xmas-tag" style="left:' + s.l + '%;top:' + s.t + '%" title="' + esc(w.name + '：' + w.text) + '" onclick="alert(' + JSON.stringify((w.ornament || '⭐') + ' ' + w.name + '：' + w.text).replace(/"/g, '&quot;') + ')"><span>' + esc(w.ornament || '⭐') + '</span><i>' + esc(w.text.slice(0, 8)) + (w.text.length > 8 ? '…' : '') + '</i></button>';
    }).join('');
    if (!wishes.length) {
      list.innerHTML = '<div class="xmas-empty">还没有人挂祝福，来当第一个吧 🎅</div>';
      return;
    }
    list.innerHTML = '<div class="xmas-list-title">🎁 树上的祝福（' + wishes.length + '）</div>' + wishes.map(function (w) {
      return '<div class="xmas-wish-item"><span class="xw-orn">' + esc(w.ornament || '⭐') + '</span><div><b>' + esc(w.name) + '</b><p>' + esc(w.text) + '</p><i>' + esc((w.time || '').slice(5, 16)) + '</i></div></div>';
    }).join('');
  }

  async function refreshWishes() {
    try {
      var d = await fetch('api/events.php?action=active', { cache: 'no-store' }).then(function (r) { return r.json(); });
      wishes = d.wishes || [];
      renderWishes();
    } catch (e) {}
  }

  window.openXmasModal = function () {
    var m = document.getElementById('xmasModal');
    if (!m) return;
    m.hidden = false;
    document.body.classList.add('xmas-open');
    refreshWishes();
  };
  window.closeXmasModal = function () {
    var m = document.getElementById('xmasModal');
    if (!m) return;
    m.hidden = true;
    document.body.classList.remove('xmas-open');
  };
  window.pickXmasOrn = function (btn) {
    document.querySelectorAll('#xmasOrnRow .xmas-orn').forEach(function (b) { b.classList.toggle('active', b === btn); });
  };
  window.submitXmasWish = async function () {
    var inp = document.getElementById('xmasWishText');
    var txt = (inp && inp.value || '').trim();
    if (!txt) { if (typeof toastS === 'function') toastS('先写一句祝福吧'); else if (typeof toast === 'function') toast('先写一句祝福吧'); return; }
    var ornBtn = document.querySelector('#xmasOrnRow .xmas-orn.active');
    var orn = ornBtn ? ornBtn.dataset.orn : '⭐';
    var btn = document.querySelector('.xmas-submit');
    if (btn) { btn.disabled = true; btn.textContent = '正在挂上圣诞树…'; }
    try {
      var res = await fetch('api/events.php?action=wish', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ event_id: evt.id, text: txt, ornament: orn })
      });
      var d = await res.json();
      if (d.error) { if (typeof toastS === 'function') toastS(d.error); else alert(d.error); }
      else {
        if (inp) inp.value = '';
        if (typeof toastS === 'function') toastS('祝福已挂上圣诞树 🎄');
        wishes.unshift(d.wish);
        renderWishes();
      }
    } catch (e) {
      if (typeof toastS === 'function') toastS('提交失败，请稍后再试');
    }
    if (btn) { btn.disabled = false; btn.textContent = '挂上圣诞树 ✨'; }
  };

  function startSnow() {
    if (reduced) return;
    var cv = document.createElement('canvas');
    cv.id = 'xmasSnow';
    cv.className = 'xmas-snow';
    document.body.appendChild(cv);
    var ctx = cv.getContext('2d');
    var flakes = [];
    var w = 0, h = 0, dpr = Math.min(window.devicePixelRatio || 1, 2);
    function resize() {
      w = window.innerWidth; h = window.innerHeight;
      cv.width = w * dpr; cv.height = h * dpr;
      cv.style.width = w + 'px'; cv.style.height = h + 'px';
      ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    }
    resize();
    window.addEventListener('resize', resize);
    var count = Math.min(90, Math.max(36, Math.round(w / 16)));
    for (var i = 0; i < count; i++) {
      flakes.push({ x: Math.random() * w, y: Math.random() * h, r: 1 + Math.random() * 2.6, s: 0.4 + Math.random() * 1.2, drift: -0.35 + Math.random() * 0.7, a: 0.35 + Math.random() * 0.55, ph: Math.random() * 6.28 });
    }
    var last = performance.now();
    function tick(now) {
      var dt = Math.min(32, now - last) / 16.67; last = now;
      ctx.clearRect(0, 0, w, h);
      for (var i = 0; i < flakes.length; i++) {
        var f = flakes[i];
        f.y += f.s * dt; f.x += (f.drift + Math.sin((now / 1800) + f.ph) * 0.35) * dt;
        if (f.y > h + 8) { f.y = -8; f.x = Math.random() * w; }
        if (f.x < -10) f.x = w + 8; if (f.x > w + 10) f.x = -8;
        ctx.beginPath(); ctx.fillStyle = 'rgba(255,255,255,' + f.a + ')';
        ctx.arc(f.x, f.y, f.r, 0, 6.2832); ctx.fill();
      }
      requestAnimationFrame(tick);
    }
    requestAnimationFrame(tick);
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
  else boot();
})();