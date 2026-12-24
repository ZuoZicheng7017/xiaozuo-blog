/* 小左爱装机 · 离线阅读
   ────────────────────────────────────────────────────────────────
   network-first：有网时永远走网络拿最新页面，顺手存一份；断网才用缓存。
   文章是 PHP 现场拼的，改一次就变一次，绝不能让旧缓存把新文章卡住 ——
   所以这里不用 cache-first，也不预缓存整站。

   另存一份「已缓存页面清单」（最多 80 条），断网打开没存过的页面时，
   兜底页会列出已经缓存过的文章，点一下就能读。

   不缓存：接口 / 后台 / 数据目录 / 评论 / Markdown 下载 / 带查询串的地址 /
   feed 和 sitemap。这些要么要实时，要么带密钥，存下来反而会出错。 */

var CACHE = "xz-offline-v2";
var INDEX = "xz-cached-list";
var LIMIT = 80;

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
  if (p === "/feed.xml" || p === "/atom.xml" || p === "/feed.json" ||
      p === "/sitemap.xml") return false;
  return true;
}

function loadIndex() {
  return caches.open(INDEX).then(function (c) {
    return c.match("list").then(function (r) { return r ? r.json() : []; });
  }).catch(function () { return []; });
}

function saveIndex(list) {
  return caches.open(INDEX).then(function (c) {
    return c.put("list", new Response(JSON.stringify(list), {
      headers: { "Content-Type": "application/json; charset=utf-8" }
    }));
  });
}

function pruneIndex(u, title) {
  return loadIndex().then(function (list) {
    if (!Array.isArray(list)) list = [];
    list = list.filter(function (x) { return x && x.u !== u; });
    list.unshift({ u: u, t: Date.now(), title: title || u });
    var dropped = list.slice(LIMIT);
    list = list.slice(0, LIMIT);
    return saveIndex(list).then(function () {
      if (!dropped.length) return;
      return caches.open(CACHE).then(function (c) {
        return Promise.all(dropped.map(function (x) {
          return c.delete(self.location.origin + x.u);
        }));
      }).catch(function () {});
    });
  }).catch(function () {});
}

function esc(s) {
  return String(s).replace(/[&<>"']/g, function (c) {
    return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c];
  });
}

function offlinePage(list) {
  var items = "";
  (list || []).slice(0, 12).forEach(function (x) {
    items += '<li><a href="' + esc(x.u) + '">' + esc(x.title || x.u) + "</a></li>";
  });
  return "<!doctype html><html lang=\"zh-CN\"><meta charset=\"utf-8\">" +
    "<meta name=\"viewport\" content=\"width=device-width,initial-scale=1\">" +
    "<title>暂时离线</title><body style=\"font:15px/1.9 system-ui;" +
    "padding:40px;max-width:560px;margin:auto;color:#50606a\">" +
    "<h1 style=\"font-size:20px;color:#1f2a30\">这一页还没存下来</h1>" +
    "<p>网络暂时不通，浏览器里也没有这一页的缓存。下面这些页面已经存过，点开就能读：</p>" +
    (items ? '<ul style="padding-left:20px">' + items + "</ul>" :
      "<p>回首页试试，或者等有网再打开。</p>") +
    "</body></html>";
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
        var isDoc = (res.headers.get("Content-Type") || "").indexOf("text/html") !== -1;
        if (isDoc) {
          copy.text().then(function (html) {
            var m = /<title[^>]*>([^<]+)<\/title>/i.exec(html);
            var title = m ? m[1].trim() : url.pathname;
            var saved = new Response(html, {
              status: 200,
              headers: { "Content-Type": "text/html; charset=utf-8" }
            });
            return caches.open(CACHE).then(function (c) { return c.put(req, saved); })
              .then(function () { return pruneIndex(url.pathname, title); });
          }).catch(function () {});
        } else {
          caches.open(CACHE).then(function (c) { return c.put(req, copy); })
            .catch(function () {});
        }
      }
      return res;
    }).catch(function () {
      return caches.match(req).then(function (hit) {
        if (hit) return hit;
        return loadIndex().then(function (list) {
          return new Response(offlinePage(list), {
            status: 200,
            headers: { "Content-Type": "text/html; charset=utf-8" }
          });
        });
      });
    })
  );
});
