/* ChatLite Service Worker — 离线缓存 + 安装提示 */
const VERSION = 'chatlite-v67';
const STATIC_CACHE = `${VERSION}-static`;
const RUNTIME_CACHE = `${VERSION}-runtime`;

const PRECACHE_URLS = [
  './',
  './index.php',
  './login.php',
  './admin.php',
  './friends.html',
  './moments.html',
  './favorites.html',
  './preview.html',
  './manifest.json',
  './assets/logo.jpg',
  './assets/backgrounds/bg_bird_pattern.jpg',
  './assets/icons/bird-logo.png',
  './assets/css/style.css',
  './assets/css/app.css',
  './assets/css/discord.css',
  './assets/css/themes/default.css',
  './assets/css/themes/dark.css',
  './assets/css/themes/warm.css',
  './assets/css/themes/nature.css',
  './assets/css/themes/ocean.css',
  './assets/css/themes/sunset.css',
  './assets/js/auth.js',
  './assets/js/pwd.js',
  './assets/js/chat.js',
  './assets/js/social.js',
  './assets/js/discord.js',
  './assets/js/sidebar.js',
  './assets/js/admin.js',
  './assets/js/pwa.js'
];

self.addEventListener('install', event => {
  event.waitUntil((async () => {
    const cache = await caches.open(STATIC_CACHE);
    await Promise.all(PRECACHE_URLS.map(u => cache.add(u).catch(() => {})));
    await self.skipWaiting();
  })());
});

self.addEventListener('activate', event => {
  event.waitUntil((async () => {
    const keys = await caches.keys();
    await Promise.all(
      keys.filter(k => !k.startsWith(VERSION)).map(k => caches.delete(k))
    );
    await self.clients.claim();
  })());
});

// 监听来自页面的 SKIP_WAITING 请求
self.addEventListener('message', event => {
  if (event.data && event.data.type === 'SKIP_WAITING') self.skipWaiting();
});

self.addEventListener('fetch', event => {
  const req = event.request;
  if (req.method !== 'GET') return;
  const url = new URL(req.url);

  // API 永远走网络（兼容根目录与子目录部署）
  if (url.pathname.indexOf('/api/') !== -1) return;

  // 静态资源：缓存优先（cache-first）
  if (/\.(?:css|js|png|jpg|jpeg|svg|webp|ico|woff2?|webmanifest|json)$/.test(url.pathname)) {
    event.respondWith(
      caches.match(req).then(cached => {
        const network = fetch(req).then(resp => {
          if (resp && resp.status === 200) {
            const copy = resp.clone();
            caches.open(STATIC_CACHE).then(c => c.put(req, copy));
          }
          return resp;
        }).catch(() => cached);
        return cached || network;
      })
    );
    return;
  }

  // HTML 页面：网络优先，离线回退到缓存的 index.php / login.php
  if (req.headers.get('accept') && req.headers.get('accept').includes('text/html')) {
    event.respondWith(
      fetch(req).then(resp => {
        const copy = resp.clone();
        caches.open(RUNTIME_CACHE).then(c => c.put(req, copy));
        return resp;
      }).catch(() => caches.match(req).then(c => c || caches.match('./index.php') || caches.match('./login.php')))
    );
  }
});
