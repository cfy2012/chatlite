/* ChatLite 文件节日特效加载器（build v）
 * 后端扫描 festivals/*.html，按文件头 chatlite-festival 元数据判断是否处于生效时间。
 * 有生效文件 -> 把文件里的 HTML/CSS/JS 注入首页 #homeSeasonSlot（或 global 模式挂到 body）；
 * 没有文件 -> 什么都不做，首页保持普通。
 */
(function () {
  var loaded = false;

  function ensureGlobalBox() {
    var box = document.getElementById('festivalGlobal');
    if (!box) {
      box = document.createElement('div');
      box.id = 'festivalGlobal';
      box.className = 'festival-global';
      document.body.appendChild(box);
    }
    return box;
  }

  function mountFestival(f, wishes) {
    var root;
    if (f.mode === 'global') {
      root = ensureGlobalBox();
    } else {
      root = document.getElementById('homeSeasonSlot');
      if (!root) {
        root = document.createElement('div');
        root.id = 'homeSeasonSlot';
        root.className = 'home-season-slot';
        var sidebar = document.getElementById('sidebar') || document.querySelector('.sidebar');
        if (sidebar) {
          var footer = sidebar.querySelector('.sidebar-footer');
          if (footer) sidebar.insertBefore(root, footer); else sidebar.appendChild(root);
        } else {
          document.body.appendChild(root);
        }
      }
    }
    // 防止同一节日重复注入
    if (root.querySelector('[data-festival-mounted="' + f.id + '"]')) return;
    var stage = document.createElement('div');
    stage.className = 'festival-mount festival-' + f.id;
    stage.setAttribute('data-festival-mounted', f.id);
    root.appendChild(stage);

    var doc;
    try {
      doc = new DOMParser().parseFromString(f.html || '', 'text/html');
    } catch (e) { return; }

    // head 里的 style/link 一起注入（放到挂载点里，样式同样全局生效）
    doc.head.querySelectorAll('style,link[rel="stylesheet"]').forEach(function (node) {
      stage.appendChild(document.importNode(node, true));
    });

    var scripts = [];
    Array.prototype.forEach.call(doc.body.childNodes, function (node) {
      if (node.nodeType === 1 && node.tagName === 'SCRIPT') {
        scripts.push(node);
      } else if (node.nodeType === 1 || node.nodeType === 3) {
        stage.appendChild(document.importNode(node, true));
      }
    });
    // 注入上下文：内联脚本可以读 id / wishes
    window.__CFL = { id: f.id, title: f.title, desc: f.desc, wishes: wishes || [] };
    scripts.forEach(function (old) {
      var s = document.createElement('script');
      Array.prototype.forEach.call(old.attributes || [], function (a) {
        try { s.setAttribute(a.name, a.value); } catch (e) {}
      });
      if (old.src) {
        s.async = false;
        s.src = old.src;
        stage.appendChild(s);
      } else {
        s.textContent = old.textContent;
        stage.appendChild(s);
      }
    });
    window.__CFL = null;
  }

  function boot() {
    var slot = document.getElementById('homeSeasonSlot');
    if (slot) slot.innerHTML = '';
    var g = document.getElementById('festivalGlobal');
    if (g) g.innerHTML = '';
    // 清掉可能遗留的旧版右下角圣诞树/雪花
    var oldTree = document.getElementById('xmasSideTree'); if (oldTree) oldTree.remove();
    var oldSnow = document.getElementById('xmasSnow'); if (oldSnow) oldSnow.remove();
    var oldModal = document.getElementById('xmasModal'); if (oldModal) oldModal.remove();
    var oldCflxSnow = document.getElementById('cflxSnow'); if (oldCflxSnow) oldCflxSnow.remove();
    document.querySelectorAll('.cflx-modal, .cfx-overlay, .cfx-float').forEach(function (n) { n.remove(); });
    try { document.body.classList.remove('cfx-lock'); } catch (e) {}
    // 重置 Christmas 文件自己的加载标记，允许删除文件后重新上传立即再挂载
    try { delete window.__cflxLoaded; delete window.__cfxLoaded; } catch (e) { window.__cflxLoaded = false; window.__cfxLoaded = false; }

    fetch('api/events.php?action=active', { cache: 'no-store', credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (!d || !Array.isArray(d.festivals) || !d.festivals.length) return;
        var wishes = Array.isArray(d.wishes) ? d.wishes : [];
        d.festivals.forEach(function (f) {
          if (!f || !f.html) return;
          mountFestival(f, wishes);
        });
      })
      .catch(function () { /* 没有节日文件或接口不可用时保持普通界面 */ });
  }

  window.ChatLiteFestival = {
    boot: boot,
    wish: function (eventId, text, ornament) {
      return fetch('api/events.php?action=wish', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ event_id: eventId, text: text, ornament: ornament })
      }).then(function (r) {
        return r.json().catch(function () { return { error: '服务器返回异常（' + r.status + '）' }; });
      });
    }
  };

  if (!loaded) {
    loaded = true;
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', boot);
    } else {
      boot();
    }
  }
})();