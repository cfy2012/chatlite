/* ChatLite PWA Bootstrap — SW 注册 + 安装提示 + 更新通知 */
(function () {
  if (!('serviceWorker' in navigator)) {
    console.warn('[PWA] Service Worker not supported in this browser');
    return;
  }

  window.addEventListener('load', async () => {
    try {
      const reg = await navigator.serviceWorker.register('./sw.js', { scope: './' });
      console.log('[PWA] SW registered:', reg.scope);

      reg.addEventListener('updatefound', () => {
        const sw = reg.installing;
        if (!sw) return;
        sw.addEventListener('statechange', () => {
          if (sw.state === 'installed' && navigator.serviceWorker.controller) {
            window.dispatchEvent(new CustomEvent('pwa:update-ready', { detail: reg }));
          }
        });
      });

      // Chrome / Edge 安装提示
      window.addEventListener('beforeinstallprompt', (e) => {
        e.preventDefault();
        window.__pwaPromptEvent = e;
        window.__pwaInstallable = true;
        window.dispatchEvent(new CustomEvent('pwa:installable'));
      });

      window.addEventListener('appinstalled', () => {
        console.log('[PWA] App installed');
        window.dispatchEvent(new CustomEvent('pwa:installed'));
      });

      // iOS Safari / 已安装 / 非安全上下文：beforeinstallprompt 不会触发，
      // 主动在加载后展示「如何安装」引导，让用户知道可以加到主屏幕。
      setTimeout(() => {
        if (window.__pwaInstallable) return; // 已有原生安装可用
        const isIos = /iP(hone|ad|od)/.test(navigator.userAgent) ||
          (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
        if (isIos) {
          window.__pwaIos = true;
          window.dispatchEvent(new CustomEvent('pwa:installable'));
        }
      }, 1200);
    } catch (err) {
      console.error('[PWA] SW registration failed:', err);
      window.dispatchEvent(new CustomEvent('pwa:error', { detail: err }));
    }
  });
})();
