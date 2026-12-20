/**
 * ChatLite 小程序 SDK（在 iframe 微应用里引入）
 * 用法：
 *   <script src="https://你的chatlite/assets/js/miniapp-sdk.js"></script>
 *   const user = await ChatLite.getUser();
 *   const coins = await ChatLite.getCoins();
 *   const res = await ChatLite.requestSpend(5, '买道具'); // 会弹出用户确认
 *   ChatLite.sendToChat('来自小程序的分享');
 */
(function () {
  if (window.ChatLite && window.ChatLite.__sdk) return;
  var pending = {};
  var seq = 0;
  window.addEventListener('message', function (e) {
    var d = e.data;
    if (!d || d.__chatlite !== 'res' || !d.id) return;
    var p = pending[d.id];
    if (!p) return;
    delete pending[d.id];
    if (d.ok) p.resolve(d.data);
    else p.reject(new Error(d.error || '请求失败'));
  });
  function call(action, payload) {
    return new Promise(function (resolve, reject) {
      var id = 'c' + (++seq) + '_' + Date.now();
      pending[id] = { resolve: resolve, reject: reject };
      // 向父窗口（ChatLite 宿主）发消息；targetOrigin 用 *，宿主会校验来源窗口
      window.parent.postMessage(Object.assign({ __chatlite: 'req', id: id, action: action }, payload || {}), '*');
      setTimeout(function () {
        if (pending[id]) { delete pending[id]; reject(new Error('请求超时')); }
      }, 15000);
    });
  }
  window.ChatLite = {
    __sdk: true,
    getUser: function () { return call('getUser'); },
    getCoins: function () { return call('getCoins'); },
    requestSpend: function (amount, reason) { return call('spend', { amount: amount, reason: reason || '小程序消费' }); },
    sendToChat: function (text) { return call('sendToChat', { text: text }); },
    close: function () { return call('close'); },
    ready: function () { return call('ready'); }
  };
  try { window.parent.postMessage({ __chatlite: 'ready' }, '*'); } catch (e) {}
})();