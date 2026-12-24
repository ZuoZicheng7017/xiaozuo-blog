/* 小左爱装机 · v17
   主题 / 搜索 / tabs / 抽屉 / 目录 / 阅读进度 / 环形回到顶部 / 数字滚动 /
   鼠标光晕 / 随机一篇 / 复制 / 进场。
   v17 加：站内跳转的退场与顶部加载条、悬停预取、主题圆形扩散、
   错峰进场、评论逐条入场、点赞粒子。无库、无依赖，JS 挂掉页面照样能读。 */
(function () {
  "use strict";

  var d = document;
  var $ = function (s, r) { return (r || d).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || d).querySelectorAll(s)); };
  var root = d.documentElement;
  var reduce = window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;

  /* 跨文档 View Transitions 探针。
     直接查 CSS.supports("view-transition-name") 不行 —— Chrome 111 起就有同文档转场，
     这条一直返回 true，但跨文档要 126+ 才认 @view-transition。所以让浏览器
     自己去解析这条 at-rule：解析出来是 CSSViewTransitionRule 才算真的支持。 */
  var VT = (function () {
    if (typeof CSSStyleSheet !== "function") return false;
    try {
      var sh = new CSSStyleSheet();
      sh.replaceSync("@view-transition { navigation: auto }");
      return sh.cssRules.length > 0 && /Transition/.test(sh.cssRules[0].constructor.name);
    } catch (e) { return false; }
  })();
  if (VT) root.classList.add("vt");

  /* 滚动驱动动画探针：进度条交给 CSS，就不再每帧写 style */
  var SD = (function () {
    try { return CSS.supports("animation-timeline", "scroll()"); } catch (e) { return false; }
  })();
  if (SD) root.classList.add("sd");

  /* ---------- 主题 ---------- */
  var tBtn = $("[data-theme-toggle]");
  var meta = $('meta[name="theme-color"]');

  function setTheme(t) {
    root.setAttribute("data-theme", t);
    if (meta) meta.setAttribute("content", t === "dark" ? "#11151a" : "#1199c4");
    try { localStorage.setItem("yb-theme", t); } catch (e) {}
  }
  if (tBtn) {
    tBtn.addEventListener("click", function () {
      var next = root.getAttribute("data-theme") === "dark" ? "light" : "dark";
      /* 从按钮位置画一个圆把新主题「刷」出来。只有 Chrome 支持 View Transition，
         不支持的浏览器直接切 —— 功能一样，只是没有这层过渡。 */
      if (!d.startViewTransition || reduce) { setTheme(next); return; }
      var r = tBtn.getBoundingClientRect();
      var x = r.left + r.width / 2, y = r.top + r.height / 2;
      var far = Math.hypot(Math.max(x, window.innerWidth - x), Math.max(y, window.innerHeight - y));
      /* 顶栏/左栏平时带 view-transition-name（翻页时「框架不动」），
         但换主题的圆是从 root 上刷的，命名过的元素不在 root 快照里，
         会被漏在圆外面瞬切。所以这一下先把名字摘掉，转完再加回来。 */
      root.classList.add("vt-theme");
      try {
        var vt = d.startViewTransition(function () { setTheme(next); });
        vt.ready.then(function () {
          root.animate(
            { clipPath: ["circle(0px at " + x + "px " + y + "px)",
                         "circle(" + far + "px at " + x + "px " + y + "px)"] },
            { duration: 480, easing: "cubic-bezier(.22,.61,.36,1)",
              pseudoElement: "::view-transition-new(root)" }
          );
        }).catch(function () {});
        vt.finished.then(function () { root.classList.remove("vt-theme"); })
          .catch(function () { root.classList.remove("vt-theme"); });
        // 兜底：headless / 标签页被切到后台时 finished 可能一直不 resolve，
        // 名字摘太久会让下一次翻页失去「框架不动」的效果，所以到点强制恢复
        setTimeout(function () { root.classList.remove("vt-theme"); }, 900);
      } catch (e) { root.classList.remove("vt-theme"); setTheme(next); }
    });
  }
  setTheme(root.getAttribute("data-theme") === "dark" ? "dark" : "light");

  /* ---------- 页面切换：加载条、退场、预取 ---------- */
  (function () {
    var bar = d.createElement("div");
    bar.className = "loadbar";
    bar.setAttribute("aria-hidden", "true");
    d.body.appendChild(bar);

    /* 只接站内、同页面的普通左键点击。target=_blank、下载、Ctrl/⌘/Shift、
       已经是当前页（只差 #anchor）这些都不拦，交给浏览器自己处理 */
    function usable(a) {
      if (!a || !a.href) return false;
      if (a.target && a.target !== "_self") return false;
      if (a.hasAttribute("download")) return false;
      var u;
      try { u = new URL(a.href, location.href); } catch (e) { return false; }
      if (u.protocol !== "http:" && u.protocol !== "https:") return false;
      if (u.origin !== location.origin) return false;
      return !(u.pathname === location.pathname && u.search === location.search);
    }

    d.addEventListener("click", function (e) {
      if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
      var t = e.target;
      var a = t && t.closest ? t.closest("a[href]") : null;
      if (!usable(a)) return;
      // 支持跨文档转场时，交给浏览器：它会在两个文档之间做真正的快照过渡，
      // 我们这套「先退场 180ms 再跳」就多余了，硬插反而会打架
      if (VT && !reduce) return;
      var href = a.href;
      e.preventDefault();
      d.body.classList.add("is-loading");
      if (reduce) { location.href = href; return; }
      d.body.classList.add("is-leaving");
      // 180ms 是「看得出来在走」和「别让人等」之间的折中；页面多半已经预取过了
      setTimeout(function () { location.href = href; }, 180);
    }, false);

    /* 悬停预取：略微延迟并限流，鼠标扫过导航不会连发一串整页请求抢带宽 */
    var conn = navigator.connection;
    if (conn && (conn.saveData || /(^|-)2g$/.test(conn.effectiveType || ""))) return;
    var seen = {};
    var busy = 0;
    var hoverTimer = 0;
    function prefetch(u) {
      if (seen[u] || busy >= 1 || d.visibilityState !== "visible") return;
      seen[u] = 1;
      busy++;
      var l = d.createElement("link");
      l.rel = "prefetch";
      l.href = u;
      l.as = "document";
      var done = false;
      function finish() { if (done) return; done = true; busy = Math.max(0, busy - 1); }
      l.onload = l.onerror = finish;
      d.head.appendChild(l);
      setTimeout(finish, 4000);
    }
    d.addEventListener("pointerover", function (e) {
      var t = e.target;
      var a = t && t.closest ? t.closest("a[href]") : null;
      if (!usable(a)) return;
      var u = a.href.split("#")[0];
      if (/\?|\/zuocheng\/|\/api\/|\/comments\/|\.md$/i.test(u)) return;
      clearTimeout(hoverTimer);
      hoverTimer = setTimeout(function () { prefetch(u); }, 90);
    }, { passive: true });
  })();

  /* ---------- 运行天数 ---------- */
  var upCard = $("[data-since]");
  if (upCard) {
    var upD = $("[data-up-days]");
    var upC = $("[data-up-clock]");
    var since = Date.parse(upCard.getAttribute("data-since"));
    var pad2 = function (n) { return n < 10 ? "0" + n : "" + n; };
    var tickUp = function () {
      var t = Math.floor((Date.now() - since) / 1000);
      if (!(t > 0)) t = 0;
      if (upD) upD.textContent = Math.floor(t / 86400);
      if (upC) {
        upC.textContent = pad2(Math.floor(t % 86400 / 3600)) + ":" +
                          pad2(Math.floor(t % 3600 / 60)) + ":" + pad2(t % 60);
      }
    };
    tickUp();
    setInterval(tickUp, 1000);
  }

  /* ---------- 右栏标签页 ---------- */
  var tabs = $$(".tabs button");
  tabs.forEach(function (btn) {
    btn.addEventListener("click", function () {
      var key = btn.getAttribute("data-tab");
      tabs.forEach(function (b) {
        b.classList.toggle("is-on", b === btn);
        b.setAttribute("aria-selected", b === btn ? "true" : "false");
      });
      $$(".tabpane").forEach(function (p) {
        p.classList.toggle("is-on", p.getAttribute("data-pane") === key);
      });
    });
  });

  /* ---------- 抽屉 ----------
     三件事必须同步，否则读屏和键盘会各说各话：
     ① aria-hidden 跟着开关走（原来写死 true，打开后读屏完全看不到抽屉内容）
     ② burger 的 aria-expanded 反映状态
     ③ 焦点移进抽屉，关闭时还给 burger
     另外锁住背景滚动，不然手机上手指一划，底下的正文跟着跑 */
  var burger = $("[data-drawer]");
  var drw = $("#drawer");
  var drawerOpener = null;

  function setDrawer(open) {
    d.body.classList.toggle("nav-open", open);
    if (drw) drw.setAttribute("aria-hidden", open ? "false" : "true");
    if (burger) {
      burger.setAttribute("aria-expanded", open ? "true" : "false");
      burger.setAttribute("aria-label", open ? "关闭菜单" : "打开菜单");
    }
    d.documentElement.classList.toggle("no-scroll", open);
    if (open) {
      // 程序触发（或点击没落焦点）时 activeElement 还停在 body，
      // 记下 body 没意义，关掉后焦点会飘走 —— 兜底回菜单按钮
      drawerOpener = (d.activeElement && d.activeElement !== d.body) ? d.activeElement : burger;
      var first = drw && drw.querySelector("a, button");
      if (first) first.focus();
    } else if (drawerOpener && drawerOpener.focus) {
      drawerOpener.focus();
      drawerOpener = null;
    }
  }

  if (burger) {
    burger.addEventListener("click", function () {
      setDrawer(!d.body.classList.contains("nav-open"));
    });
  }
  $$("[data-drawer-close]").forEach(function (el) {
    el.addEventListener("click", function () { setDrawer(false); });
  });

  /* ---------- 搜索 ---------- */
  var sWrap = $(".search");
  var sInput = $("[data-search-input]");
  var sRes = $("[data-search-res]");
  var idx = window.__IDX || [];
  var curIdx = -1;
  var sOpener = null;   // 打开搜索前焦点在哪，关掉要还回去

  function openSearch() {
    if (!sWrap) return;
    if (!sWrap.classList.contains("is-open")) {
      sOpener = (d.activeElement && d.activeElement !== d.body) ? d.activeElement : $("[data-search]");
    }
    sWrap.classList.add("is-open");
    sWrap.setAttribute("aria-hidden", "false");
    render("");
    if (sInput) sInput.value = "";
    /* 立刻试一次；覆层刚从 visibility:hidden 切过来时这一下可能被忽略，
       下一帧再补一次 —— Ctrl+K 打开后能直接打字 */
    if (sInput) sInput.focus();
    requestAnimationFrame(function () {
      if (sInput && d.activeElement !== sInput) sInput.focus();
    });
  }
  function closeSearch() {
    if (!sWrap || !sWrap.classList.contains("is-open")) return;
    // 先还焦点再隐藏：反过来的话，焦点还在浮层里时设 aria-hidden，
    // Chrome 会把焦点甩到 body，后面再 focus 就容易被后续的隐藏动作盖掉
    if (sOpener && typeof sOpener.focus === "function") sOpener.focus();
    sWrap.classList.remove("is-open");
    sWrap.setAttribute("aria-hidden", "true");
    curIdx = -1;
    sOpener = null;
  }
  function catTags() {
    var cats = [];
    idx.forEach(function (x) { if (cats.indexOf(x.c) < 0) cats.push(x.c); });
    return '<div class="search__tags">' +
      cats.map(function (c) { return '<button type="button" data-q="' + c + '">' + c + "</button>"; }).join("") +
      "</div>";
  }
    function sScore(x, q) {
      var t = (x.t || "").toLowerCase();
      var d = (x.d || "").toLowerCase();
      var c = (x.c || "").toLowerCase();
      var g = (x.g || []).map(function (z) { return String(z).toLowerCase(); });
      var s = 0;
      if (t.indexOf(q) > -1) s += 12;
      g.forEach(function (z) { s += (z === q ? 10 : (z.indexOf(q) > -1 ? 6 : 0)); });
      if (c.indexOf(q) > -1) s += 5;
      if (d.indexOf(q) > -1) s += 4;
      if (t === q) s += 20;
      return s;
    }
    function render(q) {
      if (!sRes) return;
      // 这轮之前有没有结果链接：只在「从无到有」时放一次落下动画。
      // 每敲一个字都重放，结果区会一直在抖，反而看不清
      var had = !!sRes.querySelector("a");
      q = (q || "").trim().toLowerCase();
      var hits = q
        ? idx.map(function (x) { return { x: x, s: sScore(x, q) }; })
            .filter(function (o) { return o.s > 0; })
            .sort(function (a, b) { return b.s - a.s; })
            .map(function (o) { return o.x; })
        : idx.slice();
    if (!q) {
      sRes.innerHTML = '<p class="search__hint">试试这些</p>' + catTags();
      curIdx = -1;
      return;
    }
    var raw = ((sInput && sInput.value) || "").trim();
    var all = sWrap && sWrap.getAttribute("data-search-url");
    var allLink = function (n) {
      if (!all) return "";
      return '<a class="search__all" href="' + all + "?q=" + encodeURIComponent(raw) +
        '">全文搜索看全部 ' + n + ' 条 →</a>';
    };
    if (!hits.length) {
      // 搜不到的时候别只留一句「没有结果」：给分类入口和最近三篇，总有一条走得通
      var latest = idx.slice(0, 3).map(function (x) {
        return '<a href="' + x.u + '"><strong>' + x.t + "</strong><small>" + x.c + " · " + x.d + "</small></a>";
      }).join("");
      sRes.innerHTML = '<p class="search__empty">没有匹配「' + raw.replace(/[<>&]/g, "") + '」的文章。</p>'
        + '<p class="search__hint">换个词，或者从分类进去</p>' + catTags()
        + '<p class="search__hint">最近写的</p><div class="search__latest">' + latest + "</div>"
        + allLink(0);
      curIdx = -1;
      return;
    }
    var shown = hits.slice(0, 8);
    sRes.innerHTML = shown.map(function (x) {
      return '<a href="' + x.u + '"><strong>' + x.t + "</strong><small>" + x.c + " · " + x.d + "</small></a>";
    }).join("") + allLink(hits.length);
    curIdx = 0;
    if (sRes.firstChild) sRes.firstChild.classList.add("is-cur");
    if (!had) {
      sRes.classList.add("is-fresh");
      clearTimeout(sRes._ft);
      sRes._ft = setTimeout(function () { sRes.classList.remove("is-fresh"); }, 420);
    }
  }

  $$("[data-search]").forEach(function (b) {
    b.addEventListener("click", function (e) { e.preventDefault(); openSearch(); });
  });

  /* 站内标签：有 JS 时直接开搜索并填词；无 JS 时 href 仍指向该标签下的首篇 */
  $$("a[data-q]").forEach(function (a) {
    a.addEventListener("click", function (e) {
      if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
      var q = a.getAttribute("data-q");
      if (!q || !sWrap) return;
      e.preventDefault();
      openSearch();
      if (sInput) {
        sInput.value = q;
        sInput.dispatchEvent(new Event("input", { bubbles: true }));
      }
    });
  });
  if (sWrap) {
    sWrap.addEventListener("click", function (e) { if (e.target === sWrap) closeSearch(); });
  }
  if (sInput) sInput.addEventListener("input", function () { render(sInput.value); });
  if (sRes) {
    sRes.addEventListener("click", function (e) {
      var b = e.target.closest("[data-q]");
      if (!b) return;
      if (sInput) { sInput.value = b.getAttribute("data-q"); sInput.focus(); }
      render(sInput ? sInput.value : "");
    });
  }

  d.addEventListener("keydown", function (e) {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === "k") {
      e.preventDefault();
      openSearch();
    } else if (e.key === "Escape") {
      closeSearch();
      if (d.body.classList.contains("nav-open")) setDrawer(false);
    } else if (sWrap && sWrap.classList.contains("is-open") && (e.key === "ArrowDown" || e.key === "ArrowUp")) {
      var links = $$(".search__res a");
      if (!links.length) return;
      e.preventDefault();
      curIdx = e.key === "ArrowDown"
        ? (curIdx + 1) % links.length
        : (curIdx - 1 + links.length) % links.length;
      links.forEach(function (a, i) { a.classList.toggle("is-cur", i === curIdx); });
      links[curIdx].scrollIntoView({ block: "nearest" });
    } else if (sWrap && sWrap.classList.contains("is-open") && e.key === "Enter" && curIdx > -1) {
      var cur = $$(".search__res a")[curIdx];
      if (cur) location.href = cur.getAttribute("href");
    }
  });

  /* ---------- 代码块语法高亮（零依赖，按行着色） ----------
     规则按优先级从注释、字符串到关键字依次排；每个 token 用 textContent 建 span，
     不拼 HTML，正文里就算有 <script> 也不会变成可执行标签。复制仍取 pre.innerText，
     不受 span 影响。没匹配语言的代码块原样显示。 */
  (function () {
    var C = /(?:#[^\n]*|\/\/[^\n]*|\/\*.*?\*\/)/;
    var S = /(?:"(?:\\.|[^"\\])*"|'(?:\\.|[^'\\])*'|`(?:\\.|[^`\\])*`)/;
    var N = /(?:\b\d+(?:\.\d+)?(?:[eE][+-]?\d+)?\b|#[0-9a-fA-F]{3,8}\b)/;
    var K = function (words) { return '\\b(?:' + words + ')\\b'; };

    var RULES = {
      sh: [
        ['c', /#[^\n]*/],
        ['s', /"(?:\\.|[^"\\])*"|'(?:\\.|[^'\\])*'/],
        ['v', /\$\{?[A-Za-z_][A-Za-z0-9_]*\}?|\$[0-9@*?#]/],
        ['k', new RegExp(K('if|then|else|elif|fi|for|in|do|done|while|case|esac|function|return|exit|set|export|local|source|alias'))],
        ['f', new RegExp(K('sudo|apt|apt-get|yum|dnf|pip|pip3|npm|npx|yarn|pnpm|git|node|python|python3|php|composer|curl|wget|tar|unzip|zip|chmod|chown|mkdir|rm|cp|mv|ls|cat|grep|sed|awk|systemctl|service|docker|irm|iex|powershell|pwsh|bash|sh|echo|cd'))],
        ['o', /--?[A-Za-z][A-Za-z0-9-]*|[|&;><=]+/]
      ],
      ps: [
        ['c', /#[^\n]*/],
        ['s', /"(?:\\.|[^"\\])*"|'(?:''|[^'])*'/],
        ['v', /\$[A-Za-z_][A-Za-z0-9_:]*|\$[A-Za-z]/],
        ['k', new RegExp(K('if|else|elseif|foreach|for|while|switch|try|catch|finally|return|throw|function|param|begin|process|end'))],
        ['f', new RegExp(K('irm|iex|Invoke-RestMethod|Invoke-Expression|Invoke-WebRequest|Get-|Set-|New-|Remove-|Start-|Stop-|Write-|Test-|Out-|Add-|Reset-|slmgr'), 'i')],
        ['o', /-[A-Za-z][A-Za-z0-9-]*|[|&;><=]+/]
      ],
      php: [
        ['c', C],
        ['s', S],
        ['v', /\$[A-Za-z_][A-Za-z0-9_]*/],
        ['k', new RegExp(K('abstract|and|array|as|break|case|catch|class|clone|const|continue|declare|default|do|echo|else|elseif|empty|end|extends|final|finally|fn|for|foreach|function|global|goto|if|implements|include|instanceof|interface|isset|list|match|namespace|new|or|print|private|protected|public|readonly|require|return|static|switch|throw|trait|try|unset|use|var|while|yield|true|false|null'))],
        ['f', /[A-Za-z_][A-Za-z0-9_]*(?=\s*\()/],
        ['o', /->|=>|[=<>!+\-*\/%&|?:]+/]
      ],
      js: [
        ['c', C],
        ['s', S],
        ['k', new RegExp(K('async|await|break|case|catch|class|const|continue|debugger|default|delete|do|else|export|extends|finally|for|from|function|if|import|in|instanceof|let|new|of|return|static|super|switch|this|throw|try|typeof|var|void|while|with|yield|true|false|null|undefined'))],
        ['n', N],
        ['f', /[A-Za-z_$][A-Za-z0-9_$]*(?=\s*\()/],
        ['o', /=>|[=<>!+\-*\/%&|?:]+/]
      ],
      json: [
        ['s', S],
        ['k', /\b(?:true|false|null)\b/],
        ['n', N],
        ['o', /[:,\{\}\[\]]/]
      ],
      html: [
        ['c', /<!--[\s\S]*?-->/],
        ['t', /<\/?[A-Za-z][A-Za-z0-9:.-]*/],
        ['s', S],
        ['a', /\b[A-Za-z_:][A-Za-z0-9_:.-]*(?=\s*=)/],
        ['o', /\/?>/]
      ],
      css: [
        ['c', C],
        ['s', S],
        ['a', /[A-Za-z-]+(?=\s*:)/],
        ['v', /--[A-Za-z0-9-]+|\$[A-Za-z0-9-]+/],
        ['n', N],
        ['k', new RegExp(K('important|media|supports|keyframes|import|root|and|not|only'))]
      ],
      py: [
        ['c', /#[^\n]*/],
        ['s', S],
        ['k', new RegExp(K('and|as|assert|async|await|break|class|continue|def|del|elif|else|except|False|finally|for|from|global|if|import|in|is|lambda|None|nonlocal|not|or|pass|raise|return|True|try|while|with|yield|self|cls'))],
        ['n', N],
        ['f', /[A-Za-z_][A-Za-z0-9_]*(?=\s*\()/],
        ['o', /[=<>!+\-*\/%&|?:]+/]
      ],
      sql: [
        ['c', C],
        ['s', S],
        ['k', new RegExp(K('SELECT|FROM|WHERE|INSERT|INTO|VALUES|UPDATE|SET|DELETE|CREATE|DROP|ALTER|TABLE|INDEX|JOIN|LEFT|RIGHT|INNER|OUTER|ON|AS|AND|OR|NOT|NULL|IS|IN|LIKE|ORDER|BY|GROUP|HAVING|LIMIT|OFFSET|DISTINCT|PRIMARY|KEY|UNIQUE|DEFAULT|BEGIN|COMMIT|ROLLBACK|COUNT|SUM|AVG|MAX|MIN'), 'i')],
        ['n', N],
        ['o', /[=<>!+\-*\/]+/]
      ],
      yaml: [
        ['c', /#[^\n]*/],
        ['s', S],
        ['a', /^[ \t-]*[A-Za-z0-9_.-]+(?=\s*:)/],
        ['k', /\b(?:true|false|null|yes|no|on|off)\b/i],
        ['n', N]
      ]
    };
    var ALIAS = {
      bash: 'sh', shell: 'sh', zsh: 'sh', console: 'sh', cmd: 'sh', bat: 'sh',
      powershell: 'ps', ps1: 'ps', pwsh: 'ps',
      javascript: 'js', jsx: 'js', ts: 'js', typescript: 'js', node: 'js',
      jsonc: 'json', htm: 'html', xml: 'html', svg: 'html', vue: 'html',
      python: 'py', py3: 'py', yml: 'yaml', mysql: 'sql', sqlite: 'sql', scss: 'css', less: 'css'
    };

    function paint(line, rules, frag) {
      var re = new RegExp(rules.map(function (r) {
        return '(' + (typeof r[1] === 'string' ? r[1] : r[1].source) + ')';
      }).join('|'), 'g');
      var last = 0, m;
      while ((m = re.exec(line)) !== null) {
        if (m[0] === '') { re.lastIndex++; continue; }
        if (m.index > last) frag.appendChild(d.createTextNode(line.slice(last, m.index)));
        var kind = 'o';
        for (var i = 0; i < rules.length; i++) {
          if (m[i + 1] !== undefined) { kind = rules[i][0]; break; }
        }
        var sp = d.createElement('span');
        sp.className = 'tok-' + kind;
        sp.textContent = m[0];
        frag.appendChild(sp);
        last = re.lastIndex;
      }
      if (last < line.length) frag.appendChild(d.createTextNode(line.slice(last)));
    }

    $$('.code pre code').forEach(function (code) {
      if (code.getAttribute('data-hl')) return;
      code.setAttribute('data-hl', '1');
      var cls = (code.className || '').match(/lang-([a-z0-9+#-]+)/i);
      if (!cls) return;
      var key = cls[1].toLowerCase();
      key = ALIAS[key] || key;
      if (!RULES[key]) return;
      var src = code.textContent;
      if (src.length > 20000) return;   // 超大代码块不折腾，直接原样显示
      var frag = d.createDocumentFragment();
      src.split('\n').forEach(function (line, i) {
        if (i) frag.appendChild(d.createTextNode('\n'));
        paint(line, RULES[key], frag);
      });
      code.textContent = '';
      code.appendChild(frag);
    });
  })();

  /* ---------- 代码复制 ---------- */
  $$(".code__cp").forEach(function (btn) {
    btn.addEventListener("click", function () {
      var box = btn.closest(".code");
      var pre = box && box.querySelector("pre");
      if (!pre) return;
      var txt = pre.innerText;
      var done = function () {
        var old = btn.textContent;
        btn.textContent = "已复制";
        setTimeout(function () { btn.textContent = old; }, 1400);
      };
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(txt).then(done, function () {});
      } else {
        var ta = d.createElement("textarea");
        ta.value = txt;
        d.body.appendChild(ta);
        ta.select();
        try { d.execCommand("copy"); done(); } catch (e) {}
        d.body.removeChild(ta);
      }
    });
  });

  /* ---------- 长代码块：展开 / 收起 ---------- */
  $$(".code__more").forEach(function (btn) {
    var label = btn.getAttribute("data-more") || btn.textContent;
    btn.setAttribute("aria-expanded", "false");
    btn.addEventListener("click", function () {
      var box = btn.closest(".code");
      if (!box) return;
      var open = box.classList.toggle("is-open");
      btn.textContent = open ? "收起" : label;
      btn.setAttribute("aria-expanded", open ? "true" : "false");
      /* 收起后这一块会突然变矮，如果它已经滚出屏幕上方，就把块顶回到栏下，
         否则读者会莫名其妙落到后面的正文里 */
      if (!open) {
        var r = box.getBoundingClientRect();
        if (r.top < 0) {
          window.scrollBy({ top: r.top - 76, behavior: reduce ? "auto" : "smooth" });
        }
      }
    });
  });

  /* ---------- 滚动：进度、环形按钮、目录、顶栏 ---------- */
  var barBox = $(".readbar");
  var barIn = $(".readbar span");
  var top = $("[data-top]");
  var topBar = $(".totop__bar");
  var topH = $("[data-topbar]");
  var tocLinks = $$(".toc a");
  /* 桌面右栏和移动端折叠目录各有一份链接，标题元素要去重后再参与计算 */
  var heads = [];
  tocLinks.forEach(function (a) {
    var el = d.getElementById(a.getAttribute("href").slice(1));
    if (el && heads.indexOf(el) < 0) heads.push(el);
  });
  var RING = 109.3;

  var heroMain = $(".hero__main");
  var artHero = $(".article__hero img");

  function onScroll() {
    var y = window.scrollY || d.documentElement.scrollTop;
    if (heroMain && y < 620) heroMain.style.setProperty("--py", (y * 0.055).toFixed(1) + "px");
    // 文章头图：往上走一点点，制造「读下去」的纵深感。
    // 位移必须小于 scale(1.08) 多出来的 10px，否则上边缘会露白
    if (artHero && y < 220) artHero.style.translate = "0 " + (y * 0.045).toFixed(1) + "px";
    var h = d.documentElement.scrollHeight - window.innerHeight;
    var p = h > 0 ? Math.min(1, y / h) : 0;

    // 顶部进度：写 --p 给顶栏里的小圆环上色，文字显示整数百分比
    if (barBox) barBox.style.setProperty("--p", (p * 100).toFixed(1));
    if (barIn) barIn.textContent = Math.round(p * 100) + "%";
    if (top) top.classList.toggle("is-on", y > 500);
    if (topBar) topBar.style.strokeDashoffset = (RING * (1 - p)).toFixed(2);
    if (topH) topH.classList.toggle("is-stuck", y > 50);

    if (heads.length) {
      var at = -1;
      heads.forEach(function (el, i) { if (el.getBoundingClientRect().top <= 96) at = i; });
      var cur = at >= 0 ? heads[at] : null;
      tocLinks.forEach(function (a) {
        var el = d.getElementById(a.getAttribute("href").slice(1));
        a.classList.toggle("is-on", el === cur);
      });
    }
  }

  var tick = null;
  window.addEventListener("scroll", function () {
    if (tick) return;
    tick = setTimeout(function () { tick = null; onScroll(); }, 40);
  }, { passive: true });
  onScroll();

  if (top) {
    top.addEventListener("click", function () {
      window.scrollTo({ top: 0, behavior: reduce ? "auto" : "smooth" });
    });
  }

  /* ---------- 数字滚动 ---------- */
  var nums = $$("[data-num]");
  function countTo(el) {
    var raw = el.getAttribute("data-num");
    var target = parseFloat(raw) || 0;
    var dec = raw.indexOf(".") > -1 ? 1 : 0;          // 字数这类带小数的保留一位
    function fmt(v) { return dec ? v.toFixed(1) : String(Math.round(v)); }
    if (reduce || target === 0) { el.textContent = fmt(target); return; }
    var t0 = Date.now(), dur = 860;
    (function step() {
      var k = Math.min(1, (Date.now() - t0) / dur);
      var e = 1 - Math.pow(1 - k, 3);
      el.textContent = fmt(target * e);
      if (k < 1) setTimeout(step, 16);
      else el.textContent = fmt(target);
    })();
  }
  if ("IntersectionObserver" in window && nums.length) {
    var nio = new IntersectionObserver(function (es) {
      es.forEach(function (e) {
        if (e.isIntersecting) { countTo(e.target); nio.unobserve(e.target); }
      });
    }, { threshold: .4 });
    nums.forEach(function (el) { el.textContent = "0"; nio.observe(el); });
  }

  /* ---------- 鼠标光晕：已停用（鼠标效果换回系统默认） ----------
     原本只是把指针位置写进 --mx / --my，CSS 并没有用到，属于空开销。
     要恢复就从 .backup-1203/app.js 取回这一段。 */

  /* ---------- 随机一篇 ---------- */
  $$("[data-random]").forEach(function (b) {
    b.addEventListener("click", function () {
      if (!idx.length) return;
      var here = location.pathname.split("/").pop() || "index.html";
      var pool = idx.filter(function (x) { return x.u.split("/").pop() !== here; });
      var pick = pool[Math.floor(Math.random() * pool.length)] || idx[0];
      b.classList.add("is-out");
      setTimeout(function () { location.href = pick.u; }, 220);
    });
  });

  /* ---------- 图片淡入 ----------
     还没加载完的先挂 .imgfx（CSS 里 opacity:0），加载完摘掉、由 CSS 浮出来。
     只碰「未完成」的图：缓存里就有的、脚本没跑起来的，都照常直接显示。 */
  $$("img").forEach(function (im) {
    if (im.complete && im.naturalWidth) return;
    im.classList.add("imgfx");
    function done() { im.classList.remove("imgfx"); }
    im.addEventListener("load", done, { once: true });
    im.addEventListener("error", done, { once: true });
    if (im.complete) done();                 // 加监听的工夫已经好了 / 已经坏了
  });

  /* ---------- 进场 ---------- */
  var rvs = $$(".rv");
  if ("IntersectionObserver" in window && rvs.length && !reduce) {
    var io = new IntersectionObserver(function (es) {
      es.forEach(function (e) {
        if (e.isIntersecting) { e.target.classList.add("in"); io.unobserve(e.target); }
      });
    }, { rootMargin: "0px 0px -6% 0px", threshold: 0.05 });
    rvs.forEach(function (el) { io.observe(el); });
  } else {
    rvs.forEach(function (el) { el.classList.add("in"); });
  }

  /* 错峰进场：容器上写 data-stagger，里面的直接子元素按顺序依次浮起。
     序号用 --i 传下去，CSS 里算延迟；封顶 8，免得第十个之后等太久 */
  var stgs = $$("[data-stagger]");
  if (stgs.length) {
    stgs.forEach(function (box) {
      Array.prototype.forEach.call(box.children, function (c, i) {
        c.style.setProperty("--i", Math.min(i, 8));
      });
    });
    if ("IntersectionObserver" in window && !reduce) {
      var sio = new IntersectionObserver(function (es) {
        es.forEach(function (e) {
          if (e.isIntersecting) { e.target.classList.add("in"); sio.unobserve(e.target); }
        });
      }, { rootMargin: "0px 0px -4% 0px", threshold: 0.12 });
      stgs.forEach(function (b) { sio.observe(b); });
    } else {
      stgs.forEach(function (b) { b.classList.add("in"); });
    }
  }


  /* ---------- 评论 ---------- */
  var cBox = $("[data-cmt]");
  if (cBox) {
    var cSlug = cBox.getAttribute("data-slug");
    var cList = $("[data-cmt-list]");
    var cEmpty = $("[data-cmt-empty]");
    var cCount = $("[data-cmt-count]");
    var cForm = $("[data-cmt-form]");
    var cMsg = $("[data-cmt-msg]");
    var cSend = $("[data-cmt-send]");
    var cCnt = $("[data-cmt-cnt]");
    var cArea = cForm ? cForm.querySelector("textarea") : null;
    var cMore = $("[data-cmt-more]");
    var cEmoBtn = $("[data-cmt-emo]");
    var cEmoBox = $("[data-cmt-emop]");
    var cmtPage = 1;
    var cmtSize = 20;
    var cmtHasMore = false;
    // 引用式回复：只记被回复的那条，不做楼中楼（嵌套会把审核和计数都搅乱）
    var cRepBar = $("[data-cmt-reply]");
    var cRepName = $("[data-cmt-reply-name]");
    var reTo = null;
    // 文章页在 posts/ 下，接口路径由生成器写进 data-api
    var API = cBox.getAttribute("data-api") || "comments/api.php";
    // 头像目录，同样由生成器写进 data-avdir（文章页在 posts/ 下，不能写死）
    var AV_DIR = cBox.getAttribute("data-avdir") || "../assets/avatars/";
    var offline = location.protocol === "file:";
    var total = 0;

    /* 站内新回复提醒：不收邮箱、不建账号，只在浏览器里记住自己发过的评论 id。
       有人回复了其中一条，就给那条标「回复了你」，并在计数处提示未读数。 */
    var MY_KEY = "xz-my-cmts";
    var READ_KEY = "xz-cmt-read";
    function idsOf(k) {
      try { var a = JSON.parse(localStorage.getItem(k) || "[]"); return Array.isArray(a) ? a : []; }
      catch (e) { return []; }
    }
    function saveIds(k, a) {
      try { localStorage.setItem(k, JSON.stringify(a.slice(-60))); } catch (e) {}
    }
    var myCmts = idsOf(MY_KEY);
    var readCmts = idsOf(READ_KEY);
    var unread = [];
    function markRead() {
      readCmts = readCmts.concat(unread);
      saveIds(READ_KEY, readCmts);
      unread = [];
      if (cCount) cCount.textContent = total > 0 ? total + " 条" : "0 条";
    }

    var pad2 = function (n) { return n < 10 ? "0" + n : "" + n; };

    function when(t) {
      var s = Math.floor(Date.now() / 1000) - t;
      if (s < 60) return "刚刚";
      if (s < 3600) return Math.floor(s / 60) + " 分钟前";
      if (s < 86400) return Math.floor(s / 3600) + " 小时前";
      if (s < 604800) return Math.floor(s / 86400) + " 天前";
      var d = new Date(t * 1000);
      return d.getFullYear() + "-" + pad2(d.getMonth() + 1) + "-" + pad2(d.getDate()) +
             " " + pad2(d.getHours()) + ":" + pad2(d.getMinutes());
    }

    /* 头像。站主用真人图，其他人按昵称生成一个方块头像。
       为什么不接 Gravatar/DiceBear：站点不引外链，也不该因为一条评论就把
       读者的 IP 交给第三方。生成的头像是「稳定随机」—— 同一个昵称永远同一张，
       换个昵称才换脸，不然读者会以为换了个人。 */
    function avatar(c) {
      var el = document.createElement("span");
      el.className = "cmt__av";
      el.setAttribute("aria-hidden", "true");

      if (c.au) {
        var src = cBox.getAttribute("data-avatar") || "";
        if (src) {
          var im = document.createElement("img");
          im.src = src;
          im.alt = "";
          im.loading = "lazy";
          el.className = "cmt__av cmt__av--owner";
          el.title = "站主";
          el.appendChild(im);
          return el;
        }
      }

      el.appendChild(avFace(c.n || "?"));
      return el;
    }

    /* 头像：DiceBear 的 Open Peeps（作者 Pablo Stanley，CC0 1.0 公有领域）。
       24 张预先下好的 SVG 放在 assets/avatars/01.svg ~ 24.svg。
       为什么换成真图：像素格、几何色块、单字都试过，前两种在 30px 下十六个人
       长得几乎一样；手绘人物的发型、肤色、表情差别大，扫一眼就能分清谁是谁。
       全部是本地文件：不请求第三方接口，不把读者 IP 交出去，断网也能显示。 */
    var AV_N = 48;
    var avTaken = {};      // 本次渲染已占用的头像，尽量一页之内不撞脸

    function avIndex(name) {
      var s = (name || "").trim() || "?";
      var h = 2166136261;
      for (var i = 0; i < s.length; i++) {
        h ^= s.charCodeAt(i);
        h = Math.imul(h, 16777619) >>> 0;
      }
      var want = (h || 7) % AV_N;
      // 按 hash 先占位，占了就往后找空位 —— 同一个昵称每次都是同一张脸，
      // 只有「已经有人用了」才会顺延
      for (var k = 0; k < AV_N; k++) {
        var c = (want + k) % AV_N;
        if (!avTaken[c]) return c;
      }
      return want;
    }

    function avFace(name) {
      var i = avIndex(name);
      avTaken[i] = 1;
      var im = document.createElement("img");
      im.src = AV_DIR + pad2(i + 1) + ".svg";
      im.alt = "";
      im.loading = "lazy";
      im.decoding = "async";
      return im;
    }

    function node(c, no, fresh) {
      var li = document.createElement("li");
      li.className = "cmt__i" + (fresh ? " is-new" : "");

      var av = avatar(c);

      var body = document.createElement("div");
      body.className = "cmt__body";

      var meta = document.createElement("p");
      meta.className = "cmt__meta";
      var who = document.createElement("b");
      who.textContent = c.n;
      meta.appendChild(who);
      // 作者身份由登录态决定（服务端写 au:1），不靠昵称 —— 否则谁都能自称站主，
      // 而 au 会跳过审核，那等于把审核关掉了
      if (c.au) {
        var own = document.createElement("span");
        own.className = "cmt__tag cmt__tag--own";
        own.textContent = "博主";
        meta.appendChild(own);
      }
      // 「回复 @某人」：只显示一句，正文里不用再手打 @
      if (c.re && c.re.n) {
        var rp = document.createElement("span");
        rp.className = "cmt__rep";
        rp.textContent = "回复 @" + c.re.n;
        meta.appendChild(rp);
        // 这条回复的是「我」发过的评论，标出来提醒
        if (myCmts.indexOf(c.re.id) > -1) {
          var ping = document.createElement("span");
          ping.className = "cmt__tag cmt__tag--ping";
          ping.textContent = "回复了你";
          meta.appendChild(ping);
          li.classList.add("is-reply-me");
          unread.push(c.id);
        }
      }
      // 浏览器和属地是提交时服务器记的，老评论没有这两个字段
      if (c.ua) {
        var dev = document.createElement("span");
        dev.className = "cmt__tag";
        dev.textContent = c.ua;
        dev.title = "评论时用的浏览器和系统";
        meta.appendChild(dev);
      }
      if (c.gl) {
        var geo = document.createElement("span");
        geo.className = "cmt__tag cmt__tag--geo";
        geo.textContent = c.gl;
        geo.title = "评论时网络所在的大致位置";
        meta.appendChild(geo);
      }
      var dot = document.createElement("span");
      dot.textContent = "·";
      var tm = document.createElement("time");
      tm.dateTime = new Date(c.t * 1000).toISOString();
      tm.textContent = when(c.t);
      var fl = document.createElement("span");
      fl.className = "cmt__floor";
      fl.textContent = "#" + no;
      meta.appendChild(dot); meta.appendChild(tm); meta.appendChild(fl);

      var reBtn = document.createElement("button");
      reBtn.type = "button";
      reBtn.className = "cmt__act";
      reBtn.textContent = "回复";
      reBtn.addEventListener("click", function () { setReply(c); });
      meta.appendChild(reBtn);

      // 正文用 textContent：存的是纯文本，不解析任何标签
      var tx = document.createElement("p");
      tx.className = "cmt__tx";
      tx.textContent = c.b;

      body.appendChild(meta); body.appendChild(tx);
      li.appendChild(av); li.appendChild(body);
      return li;
    }

    function setReply(c) {
      reTo = c ? { id: c.id, n: c.n } : null;
      if (cRepBar) cRepBar.hidden = !reTo;
      if (reTo && cRepName) cRepName.textContent = "@" + reTo.n;
      if (reTo && cArea) cArea.focus();
      if (c) markRead();
    }

    function setCount(n) {
      total = n;
      var fresh = 0;
      unread.forEach(function (id) { if (readCmts.indexOf(id) < 0) fresh++; });
      if (cCount) cCount.textContent = (n > 0 ? n + " 条" : "0 条") + (fresh > 0 ? " · " + fresh + " 条新回复" : "");
      if (cEmpty) cEmpty.style.display = n > 0 ? "none" : "";
    }

    function setMore(on) {
      cmtHasMore = !!on;
      if (!cMore) return;
      cMore.hidden = !cmtHasMore;
      if (cmtHasMore) {
        cMore.textContent = "加载更多评论（还有 "
          + Math.max(0, total - (cList ? cList.children.length : 0)) + " 条）";
      }
    }

    function appendItems(items, startNo) {
      if (!cList) return;
      items.forEach(function (c, i) {
        if (cList.querySelector('[data-cmt-id="' + c.id + '"]')) return;
        var el = node(c, startNo + i, false);
        el.setAttribute("data-cmt-id", c.id);
        // 序号交给 CSS 算延迟，列表就自上而下一条条浮出来（封顶 10，长了不等）
        el.style.setProperty("--i", Math.min(i, 10));
        cList.appendChild(el);
      });
    }

    function draw(items, t, more) {
      if (!cList) return;
      cList.innerHTML = "";
      avTaken = {};
      unread = [];
      appendItems(items, 1);
      setCount(typeof t === "number" ? t : items.length);
      setMore(more);
    }

    function note(text, kind) {
      if (!cMsg) return;
      cMsg.textContent = text || "";
      cMsg.className = "cmt__msg" + (kind ? " is-" + kind : "");
    }

    function offlineNote() {
      cBox.classList.add("is-off");
      if (cEmpty) {
        cEmpty.textContent = "评论要靠 PHP 接口，本地直接打开文件时用不了。" +
          "把整个文件夹传到主机后，这里会自动生效。";
      }
      if (cSend) cSend.disabled = true;
      setCount(0);
    }

    if (offline) {
      offlineNote();
    } else {
      fetch(API + "?slug=" + encodeURIComponent(cSlug) + "&page=1&size=" + cmtSize, { credentials: "same-origin" })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          if (!j || !j.ok) throw new Error("读取失败");
          cmtPage = 1;
          draw(j.items || [], j.total, j.has_more);
        })
        .catch(function () { offlineNote(); });
    }

    if (cMore) {
      cMore.addEventListener("click", function () {
        if (!cmtHasMore || offline) return;
        cMore.disabled = true;
        var next = cmtPage + 1;
        fetch(API + "?slug=" + encodeURIComponent(cSlug) + "&page=" + next + "&size=" + cmtSize,
          { credentials: "same-origin" })
          .then(function (r) { return r.json(); })
          .then(function (j) {
            if (!j || !j.ok) throw new Error("读取失败");
            cmtPage = next;
            appendItems(j.items || [], (cList ? cList.children.length : 0) + 1);
            setCount(j.total);
            setMore(j.has_more);
          })
          .catch(function () { note("加载失败，稍后再试。", "err"); })
          .then(function () { cMore.disabled = false; });
      });
    }

    if (cArea && cCnt) {
      // 名字不能叫 tick：滚动节流用的也是 tick，同名会把它覆盖掉
      var countChars = function () {
        cCnt.textContent = cArea.value.length + " / 800";
        cCnt.classList.toggle("is-near", cArea.value.length > 700);
      };
      cArea.addEventListener("input", countChars);
      countChars();
    }

    // 表情：插在光标处，纯文本，不改数据结构也不放宽审核词库
    if (cEmoBtn && cEmoBox && cArea) {
      cEmoBtn.addEventListener("click", function () {
        var open = cEmoBox.hidden;
        cEmoBox.hidden = !open;
        cEmoBtn.setAttribute("aria-expanded", open ? "true" : "false");
      });
      cEmoBox.addEventListener("click", function (e) {
        var btn = e.target.closest("[data-em]");
        if (!btn) return;
        var em = btn.getAttribute("data-em") || "";
        var st = cArea.selectionStart, en = cArea.selectionEnd;
        var v = cArea.value;
        if (v.length + em.length > 800) return;
        cArea.value = v.slice(0, st) + em + v.slice(en);
        var pos = st + em.length;
        cArea.focus();
        cArea.setSelectionRange(pos, pos);
        cArea.dispatchEvent(new Event("input", { bubbles: true }));
        cEmoBox.hidden = true;
        cEmoBtn.setAttribute("aria-expanded", "false");
      });
      d.addEventListener("click", function (e) {
        if (!cEmoBox.hidden && !cEmoBox.contains(e.target) && e.target !== cEmoBtn) {
          cEmoBox.hidden = true;
          cEmoBtn.setAttribute("aria-expanded", "false");
        }
      });
    }

    var cRepX = $("[data-cmt-reply-x]");
    if (cRepX) {
      cRepX.addEventListener("click", function () { setReply(null); });
    }

    if (cForm) {
      cForm.addEventListener("submit", function (e) {
        e.preventDefault();
        if (offline) { note("本地预览不执行 PHP，传上去就能用。", "warn"); return; }

        var fd = new FormData(cForm);
        var name = (fd.get("name") || "").toString().trim();
        var body = (fd.get("body") || "").toString().trim();
        if (!name) { note("先填个昵称。", "warn"); return; }
        if (body.length < 2) { note("内容太短了，至少写两个字。", "warn"); return; }

        cSend.disabled = true;
        cSend.textContent = "发送中…";
        note("");

        fetch(API, {
          method: "POST",
          credentials: "same-origin",
          headers: { "Content-Type": "application/json" },
          body: JSON.stringify((function () {
            var p = { slug: cSlug, name: name, body: body, hp: (fd.get("hp") || "").toString() };
            if (reTo) p.re = reTo;
            return p;
          })())
        })
          .then(function (r) {
            return r.text().then(function (t) {
              try { return JSON.parse(t); }
              catch (err) { throw new Error("接口没有返回 JSON，PHP 可能没跑起来"); }
            });
          })
          .then(function (j) {
            if (!j.ok) throw new Error(j.err || "提交失败");
            if (j.dup) {
              cForm.reset();
              setReply(null);
              if (cCnt) cCnt.textContent = "0 / 800";
              note("这条已经发过了。", "ok");
              return;
            }
            if (j.pending) {
              // 进了待审：列表里不该出现，只说一句收到
              cForm.reset();
              setReply(null);
              if (cCnt) cCnt.textContent = "0 / 800";
              note("已收到，审核后显示。", "ok");
              return;
            }
            var it = j.item;
            myCmts.push(it.id);
            saveIds(MY_KEY, myCmts);
            markRead();
            if (cmtHasMore && cList) {
              // 还有未加载的页：重拉已加载的页，避免楼层号错位或同一条出现两遍
              cmtPage = 1;
              fetch(API + "?slug=" + encodeURIComponent(cSlug) + "&page=1&size=" + cmtSize,
                { credentials: "same-origin" })
                .then(function (r) { return r.json(); })
                .then(function (j2) {
                  if (j2 && j2.ok) draw(j2.items || [], j2.total, j2.has_more);
                })
                .catch(function () {});
            } else {
              cList.appendChild(node(it, total + 1, true));
              setCount(total + 1);
              setMore(false);
            }
            if (cEmpty) cEmpty.style.display = "none";
            cForm.reset();
            setReply(null);
            if (cCnt) cCnt.textContent = "0 / 800";
            note("发出去了，谢谢。", "ok");
            if (cList.lastChild) {
              cList.lastChild.scrollIntoView({ block: "nearest", behavior: "smooth" });
            }
          })
          .catch(function (err) {
            note(err.message || "提交失败，稍后再试。", "err");
            cBox.classList.add("is-err");
          })
          .then(function () {
            cSend.disabled = false;
            cSend.textContent = "发表评论";
          });
      });
    }
  }

  /* ---------- 正文图片：点开看大图 ---------- */
  (function () {
    var imgs = $$(".prose .fig img, .prose p > img");
    if (!imgs.length) return;

    var box = d.createElement("div");
    box.className = "lb";
    box.setAttribute("role", "dialog");
    box.setAttribute("aria-modal", "true");
    box.setAttribute("aria-label", "查看大图");
    box.innerHTML = '<button class="lb__x" type="button" aria-label="关闭">' +
      '<svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" ' +
      'stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18"/></svg></button>' +
      '<img alt=""><div class="lb__cap"></div>';
    d.body.appendChild(box);

    var big = box.querySelector("img");
    var cap = box.querySelector(".lb__cap");
    var btn = box.querySelector(".lb__x");
    var opener = null;

    function open(src, alt, from) {
      big.src = src;
      big.alt = alt || "";
      cap.textContent = alt || "";
      opener = from || null;
      box.classList.add("is-on");
      d.documentElement.style.overflow = "hidden";
      btn.focus();
    }
    function close() {
      box.classList.remove("is-on");
      d.documentElement.style.removeProperty("overflow");
      if (opener) opener.focus();
    }

    imgs.forEach(function (img) {
      img.setAttribute("tabindex", "0");
      img.setAttribute("role", "button");
      // 取 src 属性而不是 currentSrc：正文图带 srcset，currentSrc 可能是 640 的缩略图，
      // 点开看大图必须回到原图
      var go = function () {
        open(img.getAttribute("src") || img.currentSrc, img.getAttribute("alt"), img);
      };
      img.addEventListener("click", go);
      img.addEventListener("keydown", function (e) {
        if (e.key === "Enter" || e.key === " ") { e.preventDefault(); go(); }
      });
    });

    box.addEventListener("click", function (e) { if (e.target !== big) close(); });
    btn.addEventListener("click", close);
    d.addEventListener("keydown", function (e) {
      if (e.key === "Escape" && box.classList.contains("is-on")) close();
    });
  })();

  /* ---------- 点赞 ---------- */
  /* 点下去溅几颗小点。用 span + CSS 动画，不画 canvas，
     动画结束就删掉，点一百次也不会在 DOM 里堆垃圾 */
  function burst(btn) {
    if (reduce) return;
    for (var i = 0; i < 7; i++) {
      var s = d.createElement("span");
      s.className = "likebtn__spark";
      var ang = (-90 + (i - 3) * 24) * Math.PI / 180;
      var dist = 16 + Math.random() * 13;
      s.style.setProperty("--dx", (Math.cos(ang) * dist).toFixed(1) + "px");
      s.style.setProperty("--dy", (Math.sin(ang) * dist).toFixed(1) + "px");
      s.style.animationDelay = (i * 16) + "ms";
      btn.appendChild(s);
      (function (sp) {
        setTimeout(function () { if (sp.parentNode) sp.parentNode.removeChild(sp); }, 900);
      })(s);
    }
  }

  $$("[data-like]").forEach(function (btn) {
    btn.addEventListener("click", function () {
      if (btn.classList.contains("is-on") || btn.disabled) return;
      var api = window.__LIKE_API || "api/stat.php";
      btn.disabled = true;
      fetch(api, {
        method: "POST",
        credentials: "same-origin",
        headers: { "Content-Type": "application/x-www-form-urlencoded;charset=UTF-8" },
        body: "slug=" + encodeURIComponent(btn.getAttribute("data-like"))
      }).then(function (r) {
        return r.json();
      }).then(function (d) {
        if (d && d.l != null) {
          var b = btn.querySelector("[data-likes]");
          if (b) b.textContent = d.l;
        }
        btn.classList.add("is-on");
        btn.setAttribute("aria-pressed", "true");
        btn.disabled = false;
        burst(btn);
      }).catch(function () {
        btn.disabled = false;
      });
    });
  });

  /* ---------- 复制指定文本（引用格式） ---------- */
  function copyPlain(txt, btn) {
    var tx = btn.querySelector("span");
    var label = tx ? tx.textContent : "";
    function done() {
      btn.classList.add("is-on");
      if (tx) tx.textContent = "已复制";
      setTimeout(function () {
        btn.classList.remove("is-on");
        if (tx) tx.textContent = label;
      }, 1600);
    }
    function fallback() {
      var ta = d.createElement("textarea");
      ta.value = txt;
      ta.setAttribute("readonly", "");
      ta.style.cssText = "position:fixed;top:-40px;left:0;opacity:0";
      d.body.appendChild(ta);
      ta.select();
      try { d.execCommand("copy"); done(); } catch (e) {}
      d.body.removeChild(ta);
    }
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(txt).then(done, fallback);
    } else {
      fallback();
    }
  }
  $$("[data-copy-text]").forEach(function (btn) {
    btn.addEventListener("click", function () {
      copyPlain(btn.getAttribute("data-copy-text") || "", btn);
    });
  });

  /* ---------- 稍后读：只存本机浏览器，不上传、不建账号 ---------- */
  (function () {
    var KEY = "xz-later";
    var box = $("[data-later]");
    var list = $("[data-later-list]");
    var clear = $("[data-later-clear]");
    var toggles = $$("[data-later-toggle]");

    function load() {
      try { var a = JSON.parse(localStorage.getItem(KEY) || "[]"); return Array.isArray(a) ? a : []; }
      catch (e) { return []; }
    }
    function save(a) {
      try { localStorage.setItem(KEY, JSON.stringify(a.slice(-50))); } catch (e) {}
    }
    function sync() {
      var items = load();
      toggles.forEach(function (b) {
        var slug = b.getAttribute("data-later-toggle");
        var on = items.some(function (x) { return x.s === slug; });
        b.setAttribute("aria-pressed", on ? "true" : "false");
        b.classList.toggle("is-on", on);
        var tx = b.querySelector("span");
        if (tx) tx.textContent = on ? "已收藏" : "稍后读";
      });
      if (!box || !list) return;
      list.innerHTML = "";
      if (!items.length) { box.hidden = true; return; }
      box.hidden = false;
      items.slice().reverse().forEach(function (x) {
        var li = d.createElement("li");
        li.className = "later__i";
        var a = d.createElement("a");
        a.href = x.u || "#";
        a.textContent = x.t || x.s;
        a.addEventListener("click", function () { d.body.classList.remove("nav-open"); });
        var del = d.createElement("button");
        del.type = "button";
        del.className = "later__del";
        del.textContent = "×";
        del.setAttribute("aria-label", "移除 " + (x.t || x.s));
        del.addEventListener("click", function () {
          save(load().filter(function (y) { return y.s !== x.s; }));
          sync();
        });
        li.appendChild(a);
        li.appendChild(del);
        list.appendChild(li);
      });
    }
    toggles.forEach(function (b) {
      b.addEventListener("click", function () {
        var slug = b.getAttribute("data-later-toggle") || "";
        if (!slug) return;
        var on = b.getAttribute("aria-pressed") === "true";
        var items = load().filter(function (x) { return x.s !== slug; });
        if (!on) {
          items.push({
            s: slug,
            t: b.getAttribute("data-later-title") || slug,
            u: b.getAttribute("data-later-url") || ""
          });
        }
        save(items);
        sync();
      });
    });
    if (clear) clear.addEventListener("click", function () { save([]); sync(); });
    sync();
  })();

  /* ---------- 复制这篇的地址 ---------- */
  $$("[data-copy-link]").forEach(function (btn) {
    var tx = btn.querySelector("span");
    var label = tx ? tx.textContent : "";
    btn.addEventListener("click", function () {
      /* 取当前地址，不写死域名：预览、换域名、本地看都对得上 */
      var url = location.origin + location.pathname;
      function done() {
        btn.classList.add("is-on");
        if (tx) tx.textContent = "已复制";
        setTimeout(function () {
          btn.classList.remove("is-on");
          if (tx) tx.textContent = label;
        }, 1600);
      }
      function fallback() {
        var ta = d.createElement("textarea");
        ta.value = url;
        ta.setAttribute("readonly", "");
        ta.style.cssText = "position:fixed;top:-40px;left:0;opacity:0";
        d.body.appendChild(ta);
        ta.select();
        try { d.execCommand("copy"); done(); } catch (e) {}
        d.body.removeChild(ta);
      }
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(url).then(done, fallback);
      } else {
        fallback();
      }
    });
  });

  /* ---------- 分享二维码 ----------
     qrcode.min.js 只在文章页加载（scripts() 的 $qr 开关）。库没加载成功、
     或者浏览器不给 canvas，就保留模板里那行纯文本地址，页面照样能读。 */
  $$("[data-share-qr]").forEach(function (box) {
    var url = location.origin + location.pathname;
    if (typeof QRCode === "undefined") return;
    try {
      box.innerHTML = "";
      new QRCode(box, {
        text: url,
        width: 104, height: 104,
        colorDark: "#1f2a30", colorLight: "#ffffff",
        correctLevel: QRCode.CorrectLevel.M
      });
    } catch (e) {
      box.innerHTML = '<a class="sharebox__url" href="' + url + '">' + url + "</a>";
    }
  });

  /* ---------- 有用 / 没用 ----------
     后端用 session 防重复计数，前端用 localStorage 记住自己投过哪个，
     刷新后按钮仍是「已记下」，不会看着像还能再点一次。 */
  $$("[data-fb]").forEach(function (box) {
    var slug = box.getAttribute("data-slug") || "";
    var btns = box.querySelectorAll("[data-fb-vote]");
    var q = box.querySelector("[data-fb-q]");
    var key = "xz-fb-" + slug;
    var saved = "";
    try { saved = localStorage.getItem(key) || ""; } catch (e) {}

    function lock(kind) {
      box.classList.add("is-voted");
      Array.prototype.forEach.call(btns, function (b) {
        b.disabled = true;
        if (b.getAttribute("data-fb-vote") === kind) {
          b.classList.add("is-on");
          b.setAttribute("aria-pressed", "true");
        }
      });
      if (q) q.textContent = kind === "u" ? "记下了，谢谢" : "记下了，我再去补补";
    }
    if (saved === "u" || saved === "n") { lock(saved); return; }

    Array.prototype.forEach.call(btns, function (btn) {
      btn.addEventListener("click", function () {
        if (box.classList.contains("is-voted") || btn.disabled) return;
        var kind = btn.getAttribute("data-fb-vote");
        var api = window.__LIKE_API || "api/stat.php";
        btn.disabled = true;
        fetch(api, {
          method: "POST",
          credentials: "same-origin",
          headers: { "Content-Type": "application/x-www-form-urlencoded;charset=UTF-8" },
          body: "slug=" + encodeURIComponent(slug) + "&kind=" + encodeURIComponent(kind)
        }).then(function (r) { return r.json(); }).then(function (dj) {
          if (dj && dj.u != null) {
            var u = box.querySelector("[data-fb-u]"), n = box.querySelector("[data-fb-n]");
            if (u) u.textContent = dj.u;
            if (n) n.textContent = dj.n;
          }
          var chosen = dj && dj.voted ? dj.voted : kind;
          try { localStorage.setItem(key, chosen); } catch (e) {}
          lock(chosen);
        }).catch(function () { btn.disabled = false; });
      });
    });
  });

  /* ---------- 正文字号 ----------
     三档跟着 html[data-fsz] 走，CSS 里改 .prose 的字号和行宽。
     存 localStorage，和主题一样下次进来还是这个大小。 */
  (function () {
    var btns = $$("[data-fsz]");
    if (!btns.length) return;
    var cur = root.getAttribute("data-fsz") || "m";

    function apply(v) {
      cur = v === "s" || v === "l" ? v : "m";
      if (cur === "m") root.removeAttribute("data-fsz");
      else root.setAttribute("data-fsz", cur);
      btns.forEach(function (b) {
        b.setAttribute("aria-pressed", b.getAttribute("data-fsz") === cur ? "true" : "false");
      });
      try { localStorage.setItem("xz-fsz", cur); } catch (e) {}
    }

    btns.forEach(function (b) {
      // 已经是当前档再点一下，回到标准 —— 三档里「中」是默认值
      b.addEventListener("click", function () {
        var v = b.getAttribute("data-fsz");
        apply(v === cur && v !== "m" ? "m" : v);
      });
    });
    apply(cur);
  })();

  /* ---------- 阅读位置记忆 ----------
     长文读到一半关掉、下次再进来还要从头滚，是件很烦的事。
     做法：滚动停下 400ms 后记一次位置；进来时如果记的位置已经过了一屏，
     就直接跳回去，并在右上角留一张小条说明「跳了」，点一下就能从头读。 */
  (function () {
    if (!$(".prose") || !d.querySelector(".article")) return;
    var key = "xz-pos:" + location.pathname;
    var max = function () { return d.documentElement.scrollHeight - window.innerHeight; };
    var timer = null;

    function store() {
      if (max() < 900) return;                 // 短文章不用记
      try { localStorage.setItem(key, String(Math.round(window.scrollY))); } catch (e) {}
    }

    d.addEventListener("scroll", function () {
      if (timer) return;
      timer = setTimeout(function () { timer = null; store(); }, 400);
    }, { passive: true });

    var saved = 0;
    try { saved = parseInt(localStorage.getItem(key), 10) || 0; } catch (e) {}
    // 有锚点就用锚点，别抢浏览器定位；记的位置太靠前（第一屏）也不折腾
    if (!location.hash && saved > window.innerHeight * 0.9 && saved < max() - 300) {
      window.scrollTo({ top: saved, behavior: "instant" });

      var tip = d.createElement("div");
      tip.className = "postip";
      tip.setAttribute("role", "status");
      tip.innerHTML = '<span>已回到上次读到的位置</span>'
        + '<button type="button">从头读</button>';
      d.body.appendChild(tip);
      requestAnimationFrame(function () { tip.classList.add("is-in"); });

      var hide = function () {
        tip.classList.remove("is-in");
        setTimeout(function () { tip.remove(); }, 400);
      };
      tip.querySelector("button").addEventListener("click", function () {
        window.scrollTo({ top: 0, behavior: reduce ? "auto" : "smooth" });
        hide();
      });
      setTimeout(hide, 7000);
    }
  })();

  /* ---------- 离线阅读（PWA） ----------
     sw.js 的地址由模板按页面层级算好（文章页在 /posts/ 下，不能写死相对路径）。
     注册失败静默跳过：不支持或 http 非安全上下文时，页面照常是普通网页。 */
  if ("serviceWorker" in navigator && location.protocol !== "file:") {
    window.addEventListener("load", function () {
      navigator.serviceWorker.register(window.__SW || "sw.js").catch(function () {});
    });
  }

  /* ---------- 快捷键帮助（按 ? 弹出） ---------- */
  (function () {
    var wrap = null;
    var rows = [
      ["Ctrl / ⌘ + K", "打开站内搜索"],
      ["Esc", "关闭搜索 / 抽屉 / 这个面板"],
      ["?", "显示快捷键"],
      ["T", "切换深浅色"],
      ["A− / A / A+", "文章正文调字号（文章页）"]
    ];
    function inField(t) {
      if (!t) return false;
      var tag = t.tagName ? t.tagName.toLowerCase() : "";
      return tag === "input" || tag === "textarea" || tag === "select" || t.isContentEditable;
    }
    function close() {
      if (!wrap) return;
      wrap.remove();
      wrap = null;
    }
    function open() {
      if (wrap) return;
      wrap = d.createElement("div");
      wrap.className = "keys";
      wrap.innerHTML =
        '<div class="keys__bg" data-keys-close></div>' +
        '<div class="keys__card" role="dialog" aria-modal="true" aria-label="快捷键">' +
        '<div class="keys__h"><b>快捷键</b><span>KEYBOARD</span>' +
        '<button type="button" data-keys-close aria-label="关闭">×</button></div>' +
        '<ul class="keys__l">' + rows.map(function (r) {
          return '<li><kbd>' + r[0] + "</kbd><span>" + r[1] + "</span></li>";
        }).join("") + "</ul>" +
        '<p class="keys__f">在输入框里打字时不会触发</p></div>';
      d.body.appendChild(wrap);
      wrap.addEventListener("click", function (e) {
        if (e.target.closest("[data-keys-close]")) close();
      });
      var x = wrap.querySelector("[data-keys-close]");
      if (x && x.tagName === "BUTTON") x.focus();
    }
    d.addEventListener("keydown", function (e) {
      if (e.key === "Escape") { close(); return; }
      if (e.ctrlKey || e.metaKey || e.altKey || inField(e.target)) return;
      if (e.key === "?") { e.preventDefault(); open(); return; }
      if ((e.key === "t" || e.key === "T") && tBtn) {
        e.preventDefault();
        tBtn.click();
      }
    });
  })();

  /* ---------- 年份 / 当前月份周次 ---------- */
  $$("[data-year]").forEach(function (el) { el.textContent = new Date().getFullYear(); });
  var wk = $$("[data-now-week]");
  if (wk.length) {
    var now = new Date();
    var label = (now.getMonth() + 1) + " 月 · 第 " + (Math.floor((now.getDate() - 1) / 7) + 1) + " 周";
    wk.forEach(function (el) { el.textContent = label; });
  }
})();
