/**
 * ChatLite 免费 PWA 方案：Cloudflare Workers 反向代理
 *
 * 作用：把 https://你的名字.workers.dev 的请求，转发到 http 虚拟主机，
 *      让浏览器以 HTTPS 访问，从而 PWA 可安装（SW/manifest 同源）。
 *
 * 部署：https://dash.cloudflare.com → Workers & Pages → 创建 Worker → 粘贴本文件 → Deploy
 * 改：BACKEND 里的域名/子目录为你自己的虚拟主机路径
 */
const BACKEND = 'http://ser.27047228666.ahostg.idc001.site/ChatLite';

// 逐跳头（hop-by-hop），不能透传
const HOP = ['connection', 'keep-alive', 'transfer-encoding', 'upgrade', 'proxy-connection', 'te', 'trailer'];

export default {
  async fetch(request) {
    try {
      const url = new URL(request.url);

      // 拼后端地址：保留路径 + 查询串
      let path = url.pathname === '/' ? '/' : url.pathname;
      const target = BACKEND + path + url.search;

      // 构造转发请求头：去掉 host 与逐跳头
      const headers = new Headers(request.headers);
      HOP.forEach(h => headers.delete(h));
      headers.delete('host');

      const init = {
        method: request.method,
        headers,
        redirect: 'manual' // 不自动跟随 302，让浏览器收到 Location 再走同源
      };
      if (!['GET', 'HEAD'].includes(request.method)) {
        init.body = request.body;
      }

      // 服务端 fetch（http/https 均可，不受浏览器混合内容限制）
      const resp = await fetch(target, init);

      // 透传响应头，同样去掉逐跳头
      const out = new Headers(resp.headers);
      HOP.forEach(h => out.delete(h));

      // 兜底：任何静态资源都不缓存太久，页面由后端 no-store 控制
      return new Response(resp.body, {
        status: resp.status,
        statusText: resp.statusText,
        headers: out
      });
    } catch (e) {
      return new Response('ChatLite 代理错误: ' + e.message, { status: 502 });
    }
  }
};
