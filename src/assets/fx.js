/* 小左爱装机 · 页面装饰（两层，一个文件）
   ────────────────────────────────────────────────────────────────
   #fx   背景层 z-index 2。秋天的枫叶飘下来：
         一边慢慢下坠、一边打旋，还会「翻面」—— 用 cos 把横向压扁再镜像，
         侧面对着你的时候薄成一条线，这一下最像真的叶子。
         底下补三四团几乎看不见的柔光做景深，不是主角，只是让白底不空。

   #fxc  光标层 z-index 999。一支箭头 —— 形状就是系统箭头那个形状，
         深色实心、3.4px 白边、带一点投影。尖钉在真实指针上，一像素不差。
         悬停链接张 6%，按下收 10%。没有圆环、没有圆点、没有拖尾：
         那三样连着被否了三轮，结论是「看得懂是鼠标」比「有设计感」重要。

   几处刻意的克制：
   - 背景 30fps，叶子是预渲染贴图，每帧只有 drawImage
   - 光标层按脏矩形重绘，通常只清几十像素见方的一小块
   - 标签页切走就停
   - 系统开了「减少动态效果」直接退出：不画东西，也不接管光标
   - dpr 封顶 2
   - 鼠标效果已按需求停用（MOUSE_FX = false）：系统光标照常，只留枫叶飘落。
   这个文件挂掉，页面照常。 */
(function () {
  "use strict";

  var d = document, root = d.documentElement, body = d.body;
  if (!body) return;
  if (!window.requestAnimationFrame) return;
  if (window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches) return;

  /* 鼠标效果总开关：false = 用回系统默认光标，不画自绘箭头 / 放大镜，
     落叶也不跟着鼠标做视差偏移；true = 恢复下面那一整套自定义光标。
     背景枫叶照常飘落，跟这个开关无关，改一个布尔值就能来回切。 */
  var MOUSE_FX = false;

  var TAU = Math.PI * 2;
  var fine = !!(window.matchMedia && window.matchMedia("(hover: hover) and (pointer: fine)").matches);

  /* ---------- 调色 ----------
     leaf: 叶子两端的渐变（[亮面, 暗面]）
     c:    背景柔光的颜色
     ink:  光标那个点的颜色
     g:    暗色底整体亮一档 */
  var PAL = {
    light: {
      leaf: [
        ["#e0613a", "#a83126"],   /* 枫红 */
        ["#e79a3e", "#c2641f"],   /* 金橙 */
        ["#d95a43", "#94322a"],   /* 砖红 */
        ["#d4722f", "#a0451c"],   /* 橘褐 */
        ["#c14a38", "#8a2a22"]    /* 深红 */
      ],
      edge: "rgba(96,42,26,.22)",  /* 浅底上的一圈暗边，叶片才立得住 */
      c: "8,116,164",
      ink: "26,36,50",             /* 光标：墨色。比纯黑软，比蓝色不抢 */
      g: .92
    },
    dark: {
      leaf: [
        ["#ff9a70", "#f06a45"],
        ["#ffc276", "#f0993a"],
        ["#ff8f78", "#e2563c"],
        ["#ffd08a", "#eeaa48"],
        ["#f2a184", "#d05c3e"]
      ],
      edge: "rgba(255,186,150,.20)", /* 深底上改成亮边，暗边会显脏 */
      c: "132,212,246",
      ink: "238,244,251",           /* 深底上反过来，一颗近白的小点 */
      g: 1.04
    }
  };
  var themeName = "light";
  function pal() { return PAL[themeName]; }
  function readTheme() { themeName = root.getAttribute("data-theme") === "dark" ? "dark" : "light"; }
  readTheme();

  var dpr = Math.min(2, window.devicePixelRatio || 1);
  var W = 0, H = 0;

  /* 文章页在长文里读字，叶子比首页再淡一档。首页要好看，正文要好读，
     两件事不冲突，只是不该用同一个浓度 */
  var READING = !!d.querySelector(".prose");

  function rnd(a, b) { return a + Math.random() * (b - a); }
  function cv(size) {
    var c = d.createElement("canvas");
    c.width = c.height = size;
    return c;
  }

  /* ================================================================
     贴图
     ================================================================ */

  /* 枫叶。轮廓是 18 个顶点绕一圈：9 个尖（顶上一片最大，往下递减）
     夹 9 个缺口，顶点之间用二次曲线连、控制点往叶心收 0.78，
     于是每条边都向内凹 —— 尖的地方更尖，缺口也尖，才不是普通的锯齿星。
     再补一条渐变、几根叶脉、一圈很淡的暗边（白底上叶片才立得住）。 */
  function mkLeaf(c1, c2, edge) {
    var S = 128, C = S / 2, R = S * .455;
    var c = cv(S), g = c.getContext("2d");
    if (!g) return c;

    /* [角度(0=正上, 顺时针为正), 半径比例]
       底下那两个裂片调过两轮：一开始给到 141°/.30，往下伸得太长，
       看着像蜘蛛腿。现在压到 130°、半径 .38 —— 往横里展，才像枫叶。
       底部缺口 158°/.09 收得很深，叶柄从缺口里出来。 */
    var V = [
      [0, 1.00], [15, .40], [33, .82], [48, .34],
      [66, .64], [82, .28], [101, .46], [118, .22],
      [130, .38], [158, .09],
      [-130, .38], [-118, .22], [-101, .46], [-82, .28],
      [-66, .64], [-48, .34], [-33, .82], [-15, .40]
    ];

    function pt(a, r) {
      var t = (a - 90) * Math.PI / 180;
      return [C + Math.cos(t) * R * r, C + Math.sin(t) * R * r];
    }
    function bay(a, b) {   // 两点连线往叶心压，画出内凹的边
      var m0 = (a[0] + b[0]) / 2, m1 = (a[1] + b[1]) / 2, k = .78;
      return [C + (m0 - C) * k, C + (m1 - C) * k];
    }

    var p, i, a, b, cp;
    g.beginPath();
    p = pt(V[0][0], V[0][1]);
    g.moveTo(p[0], p[1]);
    for (i = 1; i < V.length; i++) {
      a = pt(V[i - 1][0], V[i - 1][1]);
      b = pt(V[i][0], V[i][1]);
      cp = bay(a, b);
      g.quadraticCurveTo(cp[0], cp[1], b[0], b[1]);
    }
    /* 最后一片收到顶端的尖，跟起点接上 */
    a = pt(V[V.length - 1][0], V[V.length - 1][1]);
    cp = bay(a, p);
    g.quadraticCurveTo(cp[0], cp[1], p[0], p[1]);
    g.closePath();

    var lg = g.createLinearGradient(C - R * .75, C - R * .85, C + R * .75, C + R * .65);
    lg.addColorStop(0, c1);
    lg.addColorStop(.55, c1);
    lg.addColorStop(1, c2);
    g.fillStyle = lg;
    g.fill();

    /* 叶脉：从叶心往顶裂和两个大侧裂各引一根，很淡 */
    g.save();
    g.clip();
    g.strokeStyle = "rgba(255,246,232,.34)";
    g.lineWidth = 1.5;
    g.lineCap = "round";
    var veinTo = [[0, .86], [33, .70], [-33, .70], [66, .50], [-66, .50], [105, .40], [-105, .40]];
    for (i = 0; i < veinTo.length; i++) {
      var e = pt(veinTo[i][0], veinTo[i][1]);
      g.beginPath();
      g.moveTo(C, C + R * .10);
      g.lineTo(e[0], e[1]);
      g.stroke();
    }
    g.restore();

    /* 叶柄：短一点，太长像被钉在杆子上 */
    g.strokeStyle = c2;
    g.lineWidth = 2;
    g.lineCap = "round";
    g.beginPath();
    g.moveTo(C, C + R * .06);
    g.lineTo(C, C + R * .40);
    g.stroke();

    /* 一圈极淡的边，浅色底上让叶片有轮廓，不至于糊成一团；
       深色底上换成暖亮边（见 PAL.edge），否则像一块脏斑 */
    g.strokeStyle = edge || "rgba(96,42,26,.22)";
    g.lineWidth = 1;
    g.beginPath();
    p = pt(V[0][0], V[0][1]);
    g.moveTo(p[0], p[1]);
    for (i = 1; i < V.length; i++) {
      a = pt(V[i - 1][0], V[i - 1][1]);
      b = pt(V[i][0], V[i][1]);
      cp = bay(a, b);
      g.quadraticCurveTo(cp[0], cp[1], b[0], b[1]);
    }
    a = pt(V[V.length - 1][0], V[V.length - 1][1]);
    cp = bay(a, p);
    g.quadraticCurveTo(cp[0], cp[1], p[0], p[1]);
    g.stroke();

    return c;
  }

  /* 景深用的柔光：只有颜色往外化开，没有边界 */
  function mkOrb(rgb) {
    var S = 160, R = S / 2, C = S / 2;
    var c = cv(S), g = c.getContext("2d");
    if (!g) return c;
    var grd = g.createRadialGradient(C, C, 0, C, C, R);
    grd.addColorStop(0, "rgba(" + rgb + ",.42)");
    grd.addColorStop(.32, "rgba(" + rgb + ",.28)");
    grd.addColorStop(.66, "rgba(" + rgb + ",.11)");
    grd.addColorStop(1, "rgba(" + rgb + ",0)");
    g.fillStyle = grd;
    g.beginPath(); g.arc(C, C, R, 0, TAU); g.fill();
    return c;
  }

  /* 光标箭头。形状就是系统箭头那个形状 —— 试过错、试过圆点、试过圆环，
     最后发现「一个能一眼看出是鼠标的东西」才不别扭。
     尖在贴图的 (TIP, TIP)，绘制时按它对齐真实指针，差一像素都能感觉到。
     深浅两件事一次做完：先描 3.4px 白边（深色照片上就是亮边），
     再填实色，最后加一点投影（白底上才有轮廓，深底上看不见也无害）。 */
  var TIP = 12;
  function mkArrow(rgb) {
    var S = 56;
    var c = cv(S), g = c.getContext("2d");
    if (!g) return c;
    /* 12 个点描出箭头：左边一条直线，右边两个缺口（箭身和两个尾翼） */
    var V = [[0, 0], [0, 17], [4.4, 13.1], [7.1, 19.2], [9.9, 17.9], [7.1, 12], [12.6, 11.7]];
    function path() {
      g.beginPath();
      g.moveTo(TIP + V[0][0], TIP + V[0][1]);
      for (var i = 1; i < V.length; i++) g.lineTo(TIP + V[i][0], TIP + V[i][1]);
      g.closePath();
    }
    g.lineJoin = "round";
    g.lineCap = "round";
    g.shadowColor = "rgba(16,24,36,.34)";
    g.shadowBlur = 3.2;
    g.shadowOffsetY = 1;
    g.strokeStyle = "#fff";
    g.lineWidth = 3.0;
    path();
    g.stroke();
    g.shadowColor = "transparent";
    g.fillStyle = "rgba(" + rgb + ",1)";
    path();
    g.fill();
    /* 沿着实色再收一道 1px，边缘才不吃白边的毛 */
    g.strokeStyle = "rgba(" + rgb + ",1)";
    g.lineWidth = 1;
    path();
    g.stroke();
    return c;
  }

  /* 放大镜：正文图片点开能看大图，指针得自己说明这件事。
     跟箭头用同一套描边（3px 白边 + 实色 + 投影），不然两个光标像两套系统。 */
  var ZH = 19;   /* 镜头中心，也是热点：指着哪个像素就放大哪个 */
  function mkZoom(rgb) {
    var S = 56, c = cv(S), g = c.getContext("2d");
    if (!g) return c;
    var R = 8.6, hx = R * .70, hl = 7.6;

    function lens() { g.beginPath(); g.arc(ZH, ZH, R, 0, TAU); }
    function tail() {
      g.beginPath();
      g.moveTo(ZH + hx, ZH + hx);
      g.lineTo(ZH + hx + hl, ZH + hx + hl);
    }

    g.lineJoin = "round";
    g.lineCap = "round";
    g.shadowColor = "rgba(16,24,36,.34)";
    g.shadowBlur = 3.2;
    g.shadowOffsetY = 1;

    /* 白边先垫：镜圈描粗 6px、镜柄 9px，深色照片上才立得起来 */
    g.strokeStyle = "#fff";
    g.lineWidth = 6; lens(); g.stroke();
    g.lineWidth = 9; tail(); g.stroke();

    g.shadowColor = "transparent";
    g.strokeStyle = "rgba(" + rgb + ",1)";
    g.lineWidth = 2.8; lens(); g.stroke();
    g.lineWidth = 5.0; tail(); g.stroke();
    return c;
  }

  var spLeaf = [], spOrb = null, spArrow = null, spZoom = null;

  function buildSprites() {
    readTheme();
    var p = pal();
    spLeaf = p.leaf.map(function (c) { return mkLeaf(c[0], c[1], p.edge); });
    spOrb = mkOrb(p.c);
    spArrow = mkArrow(p.ink);
    spZoom = mkZoom(p.ink);
  }

  /* ================================================================
     背景层：枫叶
     ================================================================ */

  var fx = d.createElement("canvas");
  fx.id = "fx";
  fx.setAttribute("aria-hidden", "true");
  var fxg = fx.getContext && fx.getContext("2d");
  if (fxg) body.insertBefore(fx, body.firstChild); else fx = null;

  var parts = [], orbs = [];
  var fRaf = 0, fLast = 0, fLive = true;
  var mx = 0, my = 0, tx = 0, ty = 0;

  function newLeaf(anywhere) {
    /* 最小 38：再小就只剩一块橙色，看不清是叶子 —— 宁可少几片，
       也要每一片都认得出来。手机上整片缩到七成：窄屏里 70px 的叶子
       压在一行字上就是一整块，显得脏 */
    var small = W < 620;
    var big = rnd(38, 78);
    var s = big * (small ? .72 : 1);
    return {
      x: rnd(-30, W + 30),
      y: anywhere ? rnd(-H * .15, H) : rnd(-160, -40),
      s: s,
      /* 大叶子离镜头近，压淡一点；小叶子远，反而清楚 —— 拉开层次 */
      a: (big > 56 ? rnd(.38, .52) : rnd(.52, .74)) * (small ? .88 : 1) * (READING ? .60 : 1),
      vy: rnd(9, 22) * (big > 56 ? 1.3 : .85),
      vx: rnd(-5, 5),
      rot: rnd(0, TAU),
      rv: rnd(-.38, .38),
      sw: rnd(6, 22),        /* 左右摆的幅度（px/s） */
      sp: rnd(.4, .95),      /* 摆的频率 */
      ph: rnd(0, TAU),
      fp: rnd(0, TAU),       /* 翻面的相位 */
      fv: rnd(.3, .8),       /* 翻面的速度：慢一点，别老薄成一条线 */
      k: (Math.random() * spLeaf.length) | 0
    };
  }

  function seed() {
    /* 数量：屏宽 / 36。1280 宽约 36 片，之前是 18 —— 疏了看着像
       偶尔飞来一只，密到这个程度才像一场秋天。上限 42 是给 2K 屏的，
       再多就开始挡字了。 */
    var n = Math.round(W / (W < 620 ? 28 : 36));
    n = Math.max(15, Math.min(fine ? 42 : 18, n));
    parts = [];
    for (var i = 0; i < n; i++) parts.push(newLeaf(true));

    /* 柔光只在够宽的屏上出现，三四团，很远 */
    orbs = [];
    if (W > 760) {
      var m = Math.min(4, Math.max(3, Math.round(W / 460)));
      for (var j = 0; j < m; j++) {
        orbs.push({
          x: rnd(0, W), y: rnd(0, H),
          z: rnd(240, 420),
          vy: rnd(-6, -2),
          a: rnd(.05, .10),
          ph: rnd(0, TAU)
        });
      }
    }
  }

  function fxResize() {
    W = window.innerWidth;
    H = window.innerHeight;
    dpr = Math.min(2, window.devicePixelRatio || 1);
    fx.width = Math.round(W * dpr);
    fx.height = Math.round(H * dpr);
    fxg.setTransform(dpr, 0, 0, dpr, 0, 0);
    seed();
  }

  var ACC = 1 / 30;

  function fxFrame(t) {
    fRaf = requestAnimationFrame(fxFrame);
    if (!fLive) return;
    if (!fLast) { fLast = t; return; }
    var dt = (t - fLast) / 1000;
    if (dt < ACC) return;
    fLast = t;
    if (dt > .2) dt = .2;

    mx += (tx - mx) * .05;
    my += (ty - my) * .05;

    fxg.setTransform(dpr, 0, 0, dpr, 0, 0);
    fxg.clearRect(0, 0, W, H);

    var gain = pal().g;
    var i, p;

    for (i = 0; i < orbs.length; i++) {
      p = orbs[i];
      p.ph += .12 * dt;
      p.y += p.vy * dt;
      if (p.y < -p.z) { p.y = H + p.z; p.x = rnd(0, W); }
      fxg.globalAlpha = Math.min(1, p.a * gain);
      fxg.drawImage(spOrb, p.x - p.z / 2, p.y - p.z / 2, p.z, p.z);
    }

    for (i = 0; i < parts.length; i++) {
      p = parts[i];
      p.ph += p.sp * dt;
      p.fp += p.fv * dt;
      p.rot += p.rv * dt;
      p.x += (p.vx + Math.sin(p.ph) * p.sw) * dt;
      p.y += p.vy * dt;

      if (p.y > H + p.s) {           /* 落到底了：从顶上再放一片 */
        p.y = -p.s - rnd(8, 90);
        p.x = rnd(-30, W + 30);
        p.k = (Math.random() * spLeaf.length) | 0;
      }
      if (p.x < -p.s - 20) p.x = W + p.s;
      else if (p.x > W + p.s + 20) p.x = -p.s;

      /* 翻面：cos 从 1 走到 -1 再回来，横向被压扁、过零时镜像。
         最低留 .42 —— 之前留到 .10，叶片在侧面那几秒就是一道毛刺，
         截图里最难看的就是它 */
      var fl = Math.cos(p.fp);
      var sxv = (fl < 0 ? -1 : 1) * Math.max(.42, Math.abs(fl));
      var dz = p.s / 120;

      fxg.save();
      fxg.translate(p.x + mx * dz, p.y + my * dz);
      fxg.rotate(p.rot);
      fxg.scale(sxv, 1);
      fxg.globalAlpha = Math.min(1, p.a * gain);
      fxg.drawImage(spLeaf[p.k], -p.s / 2, -p.s / 2, p.s, p.s);
      fxg.restore();
    }
    fxg.globalAlpha = 1;
  }

  /* ================================================================
     光标层
     ================================================================ */

  var cxc = null, cg = null;
  if (MOUSE_FX && fine) {
    cxc = d.createElement("canvas");
    cxc.id = "fxc";
    cxc.setAttribute("aria-hidden", "true");
    cg = cxc.getContext && cxc.getContext("2d");
    if (cg) body.appendChild(cxc); else cxc = null;
  }

  var P = {
    x: -200, y: -200, seen: false, down: false, a: 0,
    /* "" 普通箭头 / "hit" 可点（链接、按钮、卡片封面）/ "zoom" 可放大的图 / "text" 输入框 */
    mode: ""
  };
  /* 箭头整体缩放：悬停可点元素时明显张一档，按下收一收。缓动一下别硬跳 */
  var cur = { s: 1 };
  var cRaf = 0, cLive = true, dirty = null;

  function cResize() {
    if (!cg) return;
    cxc.width = Math.round(W * dpr);
    cxc.height = Math.round(H * dpr);
    cg.setTransform(dpr, 0, 0, dpr, 0, 0);
    dirty = null;
  }

  function clearDirty() {
    if (!dirty || !cg) return;
    cg.clearRect(dirty.x0, dirty.y0, dirty.x1 - dirty.x0, dirty.y1 - dirty.y0);
    dirty = null;
  }

  function cFrame(now) {
    cRaf = requestAnimationFrame(cFrame);
    if (!cLive || !cg) return;

    /* 缩放：可点元素 1.26、按下 0.90。位置永远等于真实指针，绝不缓动 ——
       箭头缓动就点不准，这是光标和使用体验的唯一硬指标。
       1.26 是量出来的：19px 高的箭头张到 24px，一眼看得出，又不至于变成另一个形状 */
    var ts = P.down ? .90 : (P.mode === "hit" ? 1.26 : 1);
    cur.s += (ts - cur.s) * .30;

    P.a += ((P.seen && !d.hidden ? 1 : 0) - P.a) * .2;

    if (P.a < .01) { clearDirty(); return; }
    clearDirty();

    /* 输入框里交回系统的 I 型光标，两个光标叠在一起最难看 */
    if (P.mode === "text") return;

    var x0 = 1e9, y0 = 1e9, x1 = -1e9, y1 = -1e9;
    function box(x, y, r) {
      if (x - r < x0) x0 = x - r;
      if (y - r < y0) y0 = y - r;
      if (x + r > x1) x1 = x + r;
      if (y + r > y1) y1 = y + r;
    }

    var S = 56;
    cg.save();
    cg.translate(P.x, P.y);
    cg.globalAlpha = P.a;
    if (P.mode === "zoom") {
      /* 放大镜的热点是镜头中心，不是尖 */
      cg.drawImage(spZoom, -ZH, -ZH, S, S);
      box(P.x, P.y, S);
    } else {
      cg.scale(cur.s, cur.s);
      cg.drawImage(spArrow, -TIP, -TIP, S, S);
      box(P.x, P.y, S);
    }
    cg.restore();

    dirty = { x0: x0 - 2, y0: y0 - 2, x1: x1 + 2, y1: y1 + 2 };
  }

  /* 可点：链接、按钮、卡片封面、标签；正文图另走放大镜 */
  var HIT = "a,button,summary,label,[role=button],.chip,.tag,.tbtn,.likebtn,.totop";

  /* 用命中测试判断，而不是只听 pointerover：滚动、动态插入、
     浮层盖上都算得准 */
  function modeAt(x, y) {
    var el = d.elementFromPoint(x, y);
    if (!el || el.nodeType !== 1) return "";
    if (el.closest(".lb")) return "zoom";            /* 大图已打开：再点就关 */
    if (el.closest(".prose .fig img, .prose p > img")) return "zoom";
    var f = el.closest("input,textarea");
    if (f) {
      if (f.tagName === "TEXTAREA") return "text";
      var ty = (f.type || "text").toLowerCase();
      return (ty === "button" || ty === "submit" || ty === "reset" ||
        ty === "checkbox" || ty === "radio" || ty === "range") ? "hit" : "text";
    }
    if (el.closest(HIT)) return "hit";
    return "";
  }

  if (cg) {
    /* class 在这里才加：本文件跑通了，才敢把系统光标藏起来 */
    root.classList.add("fx-cur");

    window.addEventListener("pointermove", function (e) {
      if (e.pointerType === "touch") return;
      P.x = e.clientX;
      P.y = e.clientY;
      P.seen = true;
      P.mode = modeAt(P.x, P.y);
    }, { passive: true });

    /* 滚动之后指针底下的东西换了，光标形态也要跟着换 */
    window.addEventListener("scroll", function () {
      if (P.seen) P.mode = modeAt(P.x, P.y);
    }, { passive: true });

    window.addEventListener("pointerdown", function (e) {
      if (e.pointerType === "touch") return;
      P.down = true;
    }, { passive: true });

    window.addEventListener("pointerup", function () { P.down = false; }, { passive: true });
    window.addEventListener("blur", function () { P.down = false; P.seen = false; }, { passive: true });
    window.addEventListener("pointerleave", function () { P.seen = false; }, { passive: true });
  }

  /* ================================================================
     公共
     ================================================================ */

  function resizeAll() {
    W = window.innerWidth;
    H = window.innerHeight;
    dpr = Math.min(2, window.devicePixelRatio || 1);
    if (fx) fxResize();
    cResize();
  }

  if (window.MutationObserver) {
    new MutationObserver(function () { buildSprites(); })
      .observe(root, { attributes: true, attributeFilter: ["data-theme"] });
  }

  if (MOUSE_FX && fine) {
    window.addEventListener("mousemove", function (e) {
      tx = (e.clientX / (W || 1) - .5) * 16;
      ty = (e.clientY / (H || 1) - .5) * 12;
    }, { passive: true });
  }

  var rt = 0;
  window.addEventListener("resize", function () {
    clearTimeout(rt);
    rt = setTimeout(resizeAll, 180);
  }, { passive: true });

  d.addEventListener("visibilitychange", function () {
    fLive = !d.hidden;
    fLast = 0;
    if (d.hidden) clearDirty();
  });

  buildSprites();
  W = window.innerWidth;
  H = window.innerHeight;
  if (fx) { fxResize(); fRaf = requestAnimationFrame(fxFrame); }
  cResize();
  if (cg) cRaf = requestAnimationFrame(cFrame);
})();
