/* 小左爱装机 · 离线阅读
   ────────────────────────────────────────────────────────────────
   network-first：有网时永远走网络拿最新页面，顺手存一份；断网才用缓存。
   文章是 PHP 现场拼的，改一次就变一次，绝不能让旧缓存把新文章卡住 ——
   所以这里不用 cache-first，也不预缓存整站。

   不缓存：接口 / 后台 / 数据目录 / 评论 / Markdown 下载 / 带查询串的地址 /
   feed 和 sitemap。这些要么要实时，要么带密钥，存下来反而会出错。 */

var CACHE = "xz-offline-v1";

self.addEventListener("install", function () {
  self.skipWaiting();
});

self.addEventListener("activate", function (e) {
  e.waitUntil(
    caches.keys().then(function (keys) {
      return Promise.all(keys.filter(function (k) {
        return k.indexOf("xz-offline-") === 0 && k !== CACHE;
      }).map(function (k) { return caches.delete(k); }));
    }).then(function () { return self.clients.claim(); })
  );
});

function cacheable(url, req) {
  if (req.method !== "GET") return false;
  if (url.origin !== self.location.origin) return false;
  var p = url.pathname;
  if (p.indexOf("/api/") === 0 || p.indexOf("/zuocheng/") === 0 ||
      p.indexOf("/data/") === 0 || p.indexOf("/comments/") === 0 ||
      p.indexOf("/md/") === 0 || p === "/indexnow.php") return false;
  if (url.search) return false;                   // 搜索、分页、带密钥的地址
  if (p === "/feed.xml" || p === "/sitemap.xml") return false;
  return true;
}

self.addEventListener("fetch", function (e) {
  var req = e.request;
  var url;
  try { url = new URL(req.url); } catch (err) { return; }
  if (!cacheable(url, req)) return;

  e.respondWith(
    fetch(req).then(function (res) {
      if (res && res.status === 200 && res.type === "basic") {
        var copy = res.clone();
        caches.open(CACHE).then(function (c) { return c.put(req, copy); })
          .catch(function () {});
      }
      return res;
    }).catch(function () {
      return caches.match(req).then(function (hit) {
        if (hit) return hit;
        return new Response(
          '<!doctype html><html lang="zh-CN"><meta charset="utf-8">' +
          '<title>暂时离线</title><body style="font:15px/1.9 system-ui;' +
          'padding:40px;max-width:560px;margin:auto;color:#50606a">' +
          '<h1 style="font-size:20px;color:#1f2a30">这一页还没存下来</h1>' +
          '<p>网络暂时不通，浏览器里也没有这一页的缓存。回到首页试试，' +
          '或者等有网再打开。</p></body></html>',
          { status: 200, headers: { "Content-Type": "text/html; charset=utf-8" } }
        );
      });
    })
  );
});
