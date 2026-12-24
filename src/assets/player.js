/* 小左爱装机 · 迷你播放器
   歌单来自 Meting 公共接口（网易云），纯前端、无后端、无第三方库。
   换歌单：把 CFG.listId 改成网易云歌单 / 榜单 ID 即可（打开网易云网页版，
   地址里 playlist?id= 后面那串数字）。JS 挂掉页面照常可读。 */
(function () {
  "use strict";

  var d = document;
  if (!d.body) return;

  var CFG = {
    listId: "3778678",          // 网易云「热歌榜」，换成自己的歌单 ID 即可
    max: 24,                    // 最多取多少首
    // 主源：GD Studio 的 music-api。歌单和播放地址分两次请求，
    // 好处是播放地址是网易 CDN 直链、不走中转，比 Meting 少一跳
    gd: {
      list: "https://music-api.gdstudio.xyz/api.php?types=playlist&source=netease&id=",
      url: "https://music-api.gdstudio.xyz/api.php?types=url&source=netease&br=320&id="
    },
    sources: [                  // 备源：Meting 公共实例，按顺序试
      "https://api.injahow.cn/meting/?server=netease&type=playlist&id=",
      "https://api.i-meto.com/meting/api?server=netease&type=playlist&id=",
      "https://meting.qjqq.cn/api?server=netease&type=playlist&id="
    ],
    // 兜底：上面全挂时改走 iTunes 官方搜索（免 key、CORS 开放、国内可访问）
    // 代价是只有 30 秒试听，面板上会标出来
    itunes: {
      kw: ["周杰伦", "陈奕迅", "五月天", "邓紫棋", "林俊杰", "薛之谦",
           "毛不易", "王菲", "张学友", "李荣浩", "陶喆", "孙燕姿"],
      country: "jp",            // cn 区搜不到歌，jp / hk 区才有中文曲库
      per: 12                   // 每个关键词取几首，两个关键词混成一份歌单
    }
  };

  var ICON = {
    note: '<path d="M9 18V6.6l9-2.2V16"/><circle cx="6.6" cy="18" r="2.6"/><circle cx="15.6" cy="16" r="2.6"/>',
    play: '<path d="M8.5 5.4 19 12 8.5 18.6Z" fill="currentColor" stroke="none"/>',
    pause: '<path d="M9 5.6v12.8M15 5.6v12.8" stroke-width="2.6"/>',
    prev: '<path d="M18 5.8v12.4L9.6 12Z" fill="currentColor" stroke="none"/><path d="M6 5.8v12.4" stroke-width="2.2"/>',
    next: '<path d="M6 5.8v12.4L14.4 12Z" fill="currentColor" stroke="none"/><path d="M18 5.8v12.4" stroke-width="2.2"/>',
    vol: '<path d="M4.6 9.6h3.2L12.4 6v12L7.8 14.4H4.6Z"/><path d="M15.6 9.4a3.6 3.6 0 0 1 0 5.2"/><path d="M17.9 6.9a7 7 0 0 1 0 10.2"/>',
    mute: '<path d="M4.6 9.6h3.2L12.4 6v12L7.8 14.4H4.6Z"/><path d="m15.8 9.8 4.2 4.4M20 9.8l-4.2 4.4"/>',
    x: '<path d="M6 6l12 12M18 6 6 18"/>'
  };

  function svg(n, sz, w) {
    return '<svg viewBox="0 0 24 24" width="' + sz + '" height="' + sz + '" fill="none" stroke="currentColor" ' +
      'stroke-width="' + (w || 1.7) + '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
      ICON[n] + "</svg>";
  }

  /* ---------- 结构 ---------- */
  var wrap = d.createElement("div");
  wrap.className = "pl";
  wrap.setAttribute("data-pl", "");
  wrap.innerHTML =
    '<button class="pl__fab" type="button" data-pl-toggle aria-label="打开播放器" aria-expanded="false">' +
      svg("note", 21, 1.8) +
      '<span class="pl__wave" aria-hidden="true"><i></i><i></i><i></i></span>' +
    "</button>" +
    '<section class="pl__panel" data-pl-panel aria-label="音乐播放器">' +
      '<div class="pl__top"><span class="pl__label">正在播放</span>' +
        '<button class="pl__x" type="button" data-pl-close aria-label="收起播放器">' + svg("x", 13, 2) + "</button></div>" +
      '<div class="pl__now">' +
        '<div class="pl__art">' + svg("note", 20, 1.6) + '<img data-pl-cover alt="" width="54" height="54" decoding="async" referrerpolicy="no-referrer"></div>' +
        '<div class="pl__txt"><b class="pl__title" data-pl-title>还没开始</b>' +
          '<span class="pl__artist" data-pl-artist>点一下播放，随便听点</span></div>' +
      "</div>" +
      '<div class="pl__seekwrap"><span class="pl__bar"><i data-pl-fill></i></span>' +
      '<input class="pl__seek" type="range" min="0" max="1000" value="0" step="1" aria-label="播放进度" data-pl-seek></div>' +
      '<div class="pl__times"><span data-pl-cur>0:00</span><span data-pl-dur>0:00</span></div>' +
      '<div class="pl__ctrl">' +
        '<button type="button" data-pl-prev aria-label="上一首">' + svg("prev", 15) + "</button>" +
        '<button class="pl__play" type="button" data-pl-play aria-label="播放">' + svg("play", 17) + "</button>" +
        '<button type="button" data-pl-next aria-label="下一首">' + svg("next", 15) + "</button>" +
        '<button type="button" data-pl-mute aria-label="静音">' + svg("vol", 16) + "</button>" +
        '<input class="pl__vol" type="range" min="0" max="100" value="70" step="1" aria-label="音量" data-pl-vol>' +
      "</div>" +
      '<div class="pl__foot">' +
        '<button class="pl__more" type="button" data-pl-list aria-expanded="false">歌单 <i data-pl-count>0</i></button>' +
        '<span class="pl__tip" data-pl-tip>网易云 · 公共接口</span>' +
      "</div>" +
      '<ol class="pl__list" data-pl-list-box hidden></ol>' +
    "</section>";
  d.body.appendChild(wrap);

  var q = function (s) { return wrap.querySelector(s); };
  var fab = q("[data-pl-toggle]");
  var panel = q("[data-pl-panel]");
  var bPlay = q("[data-pl-play]");
  var bPrev = q("[data-pl-prev]");
  var bNext = q("[data-pl-next]");
  var bMute = q("[data-pl-mute]");
  var bClose = q("[data-pl-close]");
  var bList = q("[data-pl-list]");
  var box = q("[data-pl-list-box]");
  var seek = q("[data-pl-seek]");
  var vol = q("[data-pl-vol]");
  var cover = q("[data-pl-cover]");
  var elTitle = q("[data-pl-title]");
  var elArtist = q("[data-pl-artist]");
  var elCur = q("[data-pl-cur]");
  var elDur = q("[data-pl-dur]");
  var elTip = q("[data-pl-tip]");
  var elCount = q("[data-pl-count]");
  var fill = q("[data-pl-fill]");

  var audio = new Audio();
  audio.preload = "none";

  var st = { list: [], i: -1, loading: null, fails: 0, seeking: false, vol: 0.7, byItunes: false,
             src: "", tried: {} };
  var KEY = "xz-player";

  function recall() {
    try { return JSON.parse(localStorage.getItem(KEY)) || {}; } catch (e) { return {}; }
  }
  function keep() {
    try { localStorage.setItem(KEY, JSON.stringify({ v: st.vol, i: st.i })); } catch (e) {}
  }

  /* ---------- 面板开合 ---------- */
  function setOpen(on) {
    panel.classList.toggle("is-open", on);
    panel.setAttribute("aria-hidden", on ? "false" : "true");
    fab.setAttribute("aria-expanded", on ? "true" : "false");
    fab.setAttribute("aria-label", on ? "收起播放器" : "打开播放器");
    if (on) ensureList();
  }
  function isOpen() { return panel.classList.contains("is-open"); }
  panel.setAttribute("aria-hidden", "true");

  fab.addEventListener("click", function () { setOpen(!isOpen()); });
  bClose.addEventListener("click", function () { setOpen(false); fab.focus(); });
  d.addEventListener("keydown", function (e) {
    if (e.key === "Escape" && isOpen()) { setOpen(false); fab.focus(); }
  });

  /* ---------- 歌单 ---------- */
  function renderList() {
    elCount.textContent = st.list.length;
    var html = "";
    for (var i = 0; i < st.list.length; i++) {
      var t = st.list[i];
      html += '<li data-i="' + i + '"><button type="button"><span class="pl__n">' +
        (i + 1 < 10 ? "0" : "") + (i + 1) + '</span><span class="pl__nm">' + esc(t.name) +
        '</span>' + (t.preview ? '<span class="pl__pv">试听</span>' : '') +
        '<span class="pl__ar">' + esc(t.artist) + "</span></button></li>";
    }
    box.innerHTML = html;
  }
  function esc(s) {
    return String(s == null ? "" : s).replace(/[&<>"]/g, function (c) {
      return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;" }[c];
    });
  }

  box.addEventListener("click", function (e) {
    var li = e.target.closest ? e.target.closest("li[data-i]") : null;
    if (!li) return;
    play(parseInt(li.getAttribute("data-i"), 10));
  });

  function getJSON(url) {
    return fetch(url, { credentials: "omit" }).then(function (r) {
      if (!r.ok) throw new Error("HTTP " + r.status);
      return r.json();
    });
  }

  function shuffle(a) {
    for (var i = a.length - 1; i > 0; i--) {
      var j = Math.floor(Math.random() * (i + 1)), t = a[i];
      a[i] = a[j]; a[j] = t;
    }
    return a;
  }

  function itunesSearch(kw) {
    return getJSON("https://itunes.apple.com/search?media=music&entity=song&country=" +
      CFG.itunes.country + "&limit=" + CFG.itunes.per + "&term=" + encodeURIComponent(kw));
  }

  function loadItunes() {
    var kws = shuffle(CFG.itunes.kw.slice()).slice(0, 2);
    return Promise.all(kws.map(function (k) {
      return itunesSearch(k).catch(function () { return { results: [] }; });
    })).then(function (rs) {
      var out = [], seen = {};
      rs.forEach(function (r) {
        (r.results || []).forEach(function (x) {
          if (!x || !x.previewUrl || !x.trackName || seen[x.trackId]) return;
          seen[x.trackId] = 1;
          out.push({
            name: x.trackName,
            artist: x.artistName || "",
            url: x.previewUrl,
            pic: String(x.artworkUrl100 || "").replace("100x100bb", "300x300bb"),
            preview: true
          });
        });
      });
      if (!out.length) throw new Error("itunes-empty");
      return shuffle(out).slice(0, CFG.max);
    });
  }

  function loadGD() {
    return getJSON(CFG.gd.list + encodeURIComponent(CFG.listId)).then(function (d) {
      var pl = d && d.playlist;
      var tr = (pl && pl.tracks) || [];
      if (!tr.length) throw new Error("gd-empty");
      var arr = [];
      for (var i = 0; i < tr.length && arr.length < CFG.max; i++) {
        var x = tr[i];
        if (!x || !x.name || !x.id) continue;
        var ar = x.ar || x.artists || [];
        var al = x.al || x.album || {};
        arr.push({
          sid: x.id,
          name: x.name,
          artist: (ar[0] && ar[0].name) || "",
          pic: String(al.picUrl || "").replace("http:", "https:")
                 .replace(/\?.*$/, "") + "?param=120y120",
          url: "",
          src: "gd"
        });
      }
      if (!arr.length) throw new Error("gd-empty");
      st.list = arr;
      st.src = "gd";
      renderList();
      elTip.textContent = "网易云 · 歌单同步";
      elTip.style.cursor = "";
      warmBatch(3);
      return arr;
    });
  }

  function ensureList() {
    if (st.list.length) return Promise.resolve(st.list);
    if (st.loading) return st.loading;
    elTip.textContent = "歌单加载中…";
    function walkMeting(k) {
      if (k >= CFG.sources.length) {
        return loadItunes().then(function (arr) {
          st.list = arr;
          st.byItunes = true;
          st.src = "itunes";
          renderList();
          elTip.textContent = "iTunes 试听 · 每首 30 秒";
          elTip.style.cursor = "";
          return arr;
        });
      }
      return getJSON(CFG.sources[k] + encodeURIComponent(CFG.listId)).then(function (data) {
        var arr = (data || []).filter(function (x) { return x && x.url && x.name; })
          .slice(0, CFG.max).map(function (x) {
            return { name: x.name, artist: x.artist || "", url: x.url,
                     pic: x.pic || "", src: "meting" };
          });
        if (!arr.length) throw new Error("empty");
        st.list = arr;
        st.src = "meting";
        renderList();
        elTip.textContent = "网易云 · 公共接口";
        elTip.style.cursor = "";
        return arr;
      }).catch(function () { return walkMeting(k + 1); });
    }

    st.loading = loadGD().catch(function () { return walkMeting(0); });

    st.loading.catch(function () {
      st.loading = null;
      if (window.console && console.warn) {
        console.warn("[player] 三个音源都没取到歌单：GD 的歌单接口、Meting 公共实例、iTunes 搜索");
      }
      elTip.textContent = "音源都没通，点这里重试";
      elTip.style.cursor = "pointer";
      elTip.title = "可能是网络把这些接口拦了，也可能接口临时挂了";
    });
    return st.loading;
  }

  elTip.addEventListener("click", function () {
    if (!st.list.length) {
      elTip.style.cursor = "";
      elTip.title = "";
      st.loading = null;
      ensureList().then(function () { play(0); }).catch(function () {});
      return;
    }
    // 列表在、歌放不出来：清掉当前这首的地址缓存重试
    var t = st.list[st.i];
    if (t) { t._u = ""; }
    st.fails = 0;
    play(st.i);
  });

  /* ---------- 播放 ---------- */
  function fmt(t) {
    if (!isFinite(t) || t <= 0) return "0:00";
    t = Math.floor(t);
    var m = Math.floor(t / 60), s = t % 60;
    return m + ":" + (s < 10 ? "0" : "") + s;
  }

  function paint() {
    var t = st.list[st.i];
    if (!t) return;
    elTitle.innerHTML = esc(t.name) + (t.preview ? '<em class="pl__pv">试听</em>' : "");
    elArtist.textContent = t.artist || "未知歌手";
    elArtist.classList.remove("is-err");
    if (t.pic) {
      cover.onerror = function () { cover.style.display = "none"; };
      cover.src = t.pic;
      cover.style.display = "";
    } else {
      cover.removeAttribute("src");
      cover.style.display = "none";
    }
    var lis = box.children;
    for (var i = 0; i < lis.length; i++) {
      lis[i].classList.toggle("is-on", i === st.i);
    }
  }

  function setPlaying(on) {
    wrap.classList.toggle("is-playing", on);
    bPlay.innerHTML = on ? svg("pause", 17) : svg("play", 17);
    bPlay.setAttribute("aria-label", on ? "暂停" : "播放");
  }

  /* 播放地址：Meting 直接给，GD 要按歌曲 id 再取一次（懒加载，只取当前这首） */
  function resolveUrl(t) {
    if (t.url) return Promise.resolve(t.url);
    if (t._u) return Promise.resolve(t._u);
    if (t.src === "gd") {
      return getJSON(CFG.gd.url + t.sid).then(function (d) {
        var u = d && d.url;
        if (!u) throw new Error("gd-no-url");
        u = String(u).replace("http:", "https:");
        t._u = u;
        return u;
      });
    }
    return Promise.reject(new Error("no-src"));
  }

  function warm(i) {
    var n = st.list[(i + st.list.length) % st.list.length];
    if (n && n.src === "gd" && !n._u) resolveUrl(n).catch(function () {});
  }

  /* GD 的播放地址要单独取一次（1~3 秒），歌单一到就串行预热前几首，
     点播放时就不用干等了。串行是为了不触发对方限流。 */
  function warmBatch(n) {
    var i = 0;
    (function step() {
      if (i >= n || i >= st.list.length) return;
      var t = st.list[i++];
      if (!t || t.src !== "gd" || t._u || t.url) return step();
      resolveUrl(t).then(step, step);
    })();
  }

  function play(i) {
    if (!st.list.length) {
      ensureList().then(function () { play(i); }).catch(function () {});
      return;
    }
    st.i = (i + st.list.length) % st.list.length;
    var t = st.list[st.i];
    var idx = st.i;
    paint();
    keep();
    if (!t.url && !t._u) elArtist.textContent = "正在取播放地址…";
    resolveUrl(t).then(function (u) {
      if (st.i !== idx) return;            // 用户已经切走了
      elArtist.textContent = t.artist || "未知歌手";
      audio.src = u;
      var p = audio.play();
      if (p && p.catch) p.catch(function () { setPlaying(false); });
      warm(st.i + 1);                      // 顺手把下一首的地址备好
    }).catch(function () {
      if (st.i !== idx) return;
      st.fails++;
      if (st.fails > 6) {
        setPlaying(false);
        elArtist.textContent = "连着几首都取不到地址";
        elArtist.classList.add("is-err");
        return;
      }
      setTimeout(function () { play(st.i + 1); }, 200);
    });
  }

  bPlay.addEventListener("click", function () {
    if (!st.list.length) {
      ensureList().then(function () { play(0); }).catch(function () {
        elArtist.textContent = "音源都没通，稍后再试";
        elArtist.classList.add("is-err");
      });
      return;
    }
    if (audio.paused) {
      if (!audio.src) play(st.i < 0 ? 0 : st.i);
      else { var pr = audio.play(); if (pr && pr.catch) pr.catch(function () {}); }
    } else {
      audio.pause();
    }
  });

  bPrev.addEventListener("click", function () {
    if (!st.list.length) return;
    if (audio.currentTime > 4) { audio.currentTime = 0; return; }
    play(st.i - 1);
  });
  bNext.addEventListener("click", function () {
    if (!st.list.length) return;
    st.fails = 0;
    play(st.i + 1);
  });

  audio.addEventListener("play", function () { st.fails = 0; setPlaying(true); });
  audio.addEventListener("waiting", function () { elArtist.textContent = "缓冲中…"; });
  audio.addEventListener("playing", function () {
    var t = st.list[st.i];
    if (t) elArtist.textContent = t.artist || "未知歌手";
  });
  audio.addEventListener("pause", function () { setPlaying(false); });
  audio.addEventListener("loadedmetadata", function () {
    elDur.textContent = fmt(audio.duration);
  });
  audio.addEventListener("timeupdate", function () {
    if (!st.seeking) {
      var d0 = audio.duration;
      seek.value = d0 && isFinite(d0) ? Math.round(audio.currentTime / d0 * 1000) : 0;
      fill.style.width = seek.value / 10 + "%";
      elCur.textContent = fmt(audio.currentTime);
    }
  });
  audio.addEventListener("ended", function () { play(st.i + 1); });
  audio.addEventListener("error", function () {
    if (!st.list.length) return;
    st.fails++;
    if (st.fails > 3) {
      setPlaying(false);
      elArtist.textContent = "这个源暂时播不动，换一首试试";
      elArtist.classList.add("is-err");
      return;
    }
    setTimeout(function () { play(st.i + 1); }, 400);
  });

  seek.addEventListener("input", function () {
    st.seeking = true;
    var d0 = audio.duration;
    if (d0 && isFinite(d0)) elCur.textContent = fmt(seek.value / 1000 * d0);
    fill.style.width = seek.value / 10 + "%";
  });
  seek.addEventListener("change", function () {
    var d0 = audio.duration;
    if (d0 && isFinite(d0)) audio.currentTime = seek.value / 1000 * d0;
    st.seeking = false;
  });

  /* ---------- 音量 ---------- */
  function paintVol() {
    vol.value = Math.round(st.vol * 100);
    audio.volume = st.vol;
    bMute.innerHTML = st.vol === 0 ? svg("mute", 16) : svg("vol", 16);
    bMute.setAttribute("aria-label", st.vol === 0 ? "取消静音" : "静音");
  }
  vol.addEventListener("input", function () {
    st.vol = Math.min(1, Math.max(0, vol.value / 100));
    paintVol();
    keep();
  });
  bMute.addEventListener("click", function () {
    st.vol = st.vol === 0 ? 0.7 : 0;
    paintVol();
    keep();
  });

  /* ---------- 歌单开关 ---------- */
  bList.addEventListener("click", function () {
    var on = box.hidden;
    box.hidden = !on;
    bList.setAttribute("aria-expanded", on ? "true" : "false");
    if (on) ensureList();
  });

  /* ---------- 初始化 ---------- */
  var memo = recall();
  if (typeof memo.v === "number") st.vol = memo.v;
  if (typeof memo.i === "number") st.i = memo.i;
  paintVol();

  // 手机上音量由系统控制，隐藏音量条更干净
  if (window.matchMedia && window.matchMedia("(pointer: coarse)").matches) {
    vol.style.display = "none";
  }
})();
