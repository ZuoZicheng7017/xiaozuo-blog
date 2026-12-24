/* 后台 Markdown 编辑器增强
   工具栏一键插入 + 常用语法速查 + 编辑/分栏/预览三档视图。
   预览走 preview.php，复用 inc/md.php，和前台显示完全一致。
   不改动原有自动保存、字数统计与图片拖拽/粘贴逻辑。 */
(function () {
  'use strict';

  var ta   = document.getElementById('mdbody');
  var wrap = document.getElementById('mdwrap');
  var bar  = document.getElementById('mdbar');
  var prev = document.getElementById('mdprev');
  var stat = document.getElementById('mdpstat');
  var form = document.querySelector('.aform');
  var csrfEl = form ? form.querySelector('input[name="csrf"]') : null;
  if (!ta || !wrap || !bar) return;

  /* 图片占位与模板都跟着当前年月走，过月后不用改代码 */
  var YM = (function () {
    var d = new Date();
    return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2);
  })();

  /* 常用语法模板。pre/post 是行内包裹；block 是另起一行插入。
     pick 是插入后自动选中的占位文字，直接打字就能替换。 */
  var T = {
    bold:  { pre: '**', post: '**', ph: '加粗文字' },
    italic:{ pre: '*',  post: '*',  ph: '斜体文字' },
    strike:{ pre: '~~', post: '~~', ph: '已废弃内容' },
    code:  { pre: '`',  post: '`',  ph: '代码' },
    h2:    { block: '## 小标题',              pick: '小标题' },
    h3:    { block: '### 小节标题',            pick: '小节标题' },
    ul:    { block: '- 列表项',               pick: '列表项' },
    ol:    { block: '1. 列表项',              pick: '列表项' },
    task:  { block: '- [ ] 待办项',           pick: '待办项' },
    quote: { block: '> 引用一句话',            pick: '引用一句话' },
    callout:{ block: '> [!NOTE]\n> 这里写提醒内容', pick: '这里写提醒内容' },
    fold:  { block: '<details>\n<summary>点开看详细配置</summary>\n\n把折叠起来的内容写在这里。\n\n</details>',
             pick: '点开看详细配置' },
    cb:    { block: '```php\n// 把命令或代码写在这里\n```', pick: '把命令或代码写在这里' },
    link:  { pre: '[', post: '](https://example.com)', ph: '链接文字' },
    img:   { pre: '![', post: '](../assets/img/' + YM + '/图片.png)', ph: '图片说明' },
    table: { block: '| 列一 | 列二 |\n| --- | --- |\n| 内容 | 内容 |' },
    hr:    { block: '---' }
  };

  function apply(kind) {
    var t = T[kind];
    if (!t) return;
    var a = ta.selectionStart, b = ta.selectionEnd, v = ta.value;
    var ins = '', pickA = -1, pickB = -1;

    if (t.pre !== undefined) {
      var sel = v.slice(a, b);
      if (sel === '') sel = t.ph;
      ins = t.pre + sel + t.post;
      ta.value = v.slice(0, a) + ins + v.slice(b);
      pickA = a + t.pre.length;
      pickB = pickA + sel.length;
    } else {
      var lineStart = v.lastIndexOf('\n', a - 1) + 1;
      var beforeOnLine = v.slice(lineStart, a);
      var gap = '';
      if (beforeOnLine.trim() !== '') {
        gap = '\n\n';                       // 行里已有字，先空一行再起块
      } else if (lineStart > 1 && v.charAt(lineStart - 2) !== '\n') {
        gap = '\n';                         // 上一段和这里没空行，补一行
      }
      ins = gap + t.block + '\n';
      ta.value = v.slice(0, a) + ins + v.slice(b);
      if (t.pick) {
        var p = ins.indexOf(t.pick);
        if (p >= 0) { pickA = a + p; pickB = pickA + t.pick.length; }
      }
      if (pickA < 0) pickA = pickB = a + ins.length - 1;
    }

    ta.focus();
    ta.setSelectionRange(pickA, pickB);
    // 让原有字数统计、自动保存和本脚本的预览都跟上
    ta.dispatchEvent(new Event('input', { bubbles: true }));
  }

  function bindTools(root) {
    if (!root) return;
    root.addEventListener('click', function (e) {
      var el = e.target.closest ? e.target.closest('[data-md]') : null;
      if (!el) return;
      e.preventDefault();
      apply(el.getAttribute('data-md'));
    });
  }
  bindTools(bar);
  bindTools(document.querySelector('.mdcheat'));

  /* ---------------- 通用文章模板 ----------------
     只插正文（标题/分类/标签等在表单上半部分填），YYYY-MM 自动替换成当前年月。 */
  var TPL = {
    tutorial: {
      name: '软件 / 工具教程', desc: '适用场景 + 步骤 + 配图 + 常见问题',
      body: [
        '装完或第一次打开 **【软件名】**，很多人会卡在【最常见的那一步】。这篇把从【起点】到【结果】走一遍，步骤能照抄。',
        '',
        '## 先说适用场景',
        '',
        '- **适合**：【适合什么人 / 什么需求】',
        '- **不适合**：【哪些情况没必要用】',
        '- 环境：【系统版本 / 软件版本】',
        '',
        '## 开始操作',
        '',
        '### 第一步：打开入口',
        '',
        '打开【菜单 / 设置路径】，找到【按钮名】，点进去。',
        '',
        '![入口位置](../assets/img/' + YM + '/图片.png)',
        '',
        '### 第二步：完成关键设置',
        '',
        '1. 【动作一】',
        '2. 【动作二】',
        '3. 【动作三】，看到【成功标志】就说明成了',
        '',
        '![完成后的界面](../assets/img/' + YM + '/图片.png)',
        '',
        '> 小提示：这里写最容易踩的坑，比如版本要一致、需要联网、先备份配置。',
        '',
        '## 常用命令 / 参数',
        '',
        '```text',
        '在这里放命令或配置',
        '```',
        '',
        '## 常见问题',
        '',
        '| 现象 | 排查方向 |',
        '| --- | --- |',
        '| 【报错或异常】 | 【怎么查、怎么改】 |',
        '| 【找不到入口】 | 【版本差异说明】 |',
        '',
        '---',
        '',
        '## 小结',
        '',
        '【一句话总结：这篇解决了什么，下一步可以做什么。】'
      ].join('\n')
    },
    setup: {
      name: '环境 / 部署搭建', desc: '前置条件 + 分步安装 + 验证 + 踩坑',
      body: [
        '一台【机器 / 主机】从零搭好 **【目标环境】**，按顺序做完下面几步就行，不用改太多配置。',
        '',
        '## 准备清单',
        '',
        '| 项目 | 版本 / 要求 | 说明 |',
        '| --- | --- | --- |',
        '| 系统 | 【Windows 11 / Linux】 | 【说明】 |',
        '| 工具一 | 【版本号】 | 【用途】 |',
        '| 工具二 | 【版本号】 | 【用途】 |',
        '',
        '> 动手前先把已有数据备份一份，避免覆盖。',
        '',
        '## 第一步：安装【组件一】',
        '',
        '1. 打开【官网 / 下载页】，选【版本】下载。',
        '2. 双击安装，勾选【关键选项】，一路下一步。',
        '3. 打开终端验证：',
        '',
        '```bash',
        '命令 --version',
        '```',
        '',
        '![安装完成](../assets/img/' + YM + '/图片.png)',
        '',
        '## 第二步：配置【组件二】',
        '',
        '编辑配置文件，把下面这段填进去：',
        '',
        '```ini',
        'key = value',
        '```',
        '',
        '## 第三步：跑通整条链路',
        '',
        '启动服务后访问【地址】，看到【成功标志】即完成。',
        '',
        '![跑通后的页面](../assets/img/' + YM + '/图片.png)',
        '',
        '## 踩坑记录',
        '',
        '- **【问题一】**：【原因与解决办法】',
        '- **【问题二】**：【原因与解决办法】',
        '',
        '---',
        '',
        '## 小结',
        '',
        '【环境已经能用，接下来可以接着做……】'
      ].join('\n')
    },
    record: {
      name: '装机 / 硬件记录', desc: '配置清单 + 装机过程 + 使用体验',
      body: [
        '给【谁 / 什么用途】攒了一台机器，预算 **【¥XXXX】**，主要用来【用途】。把配置和装机过程记下来，方便以后升级参考。',
        '',
        '## 配置清单',
        '',
        '| 部件 | 型号 | 价格 | 备注 |',
        '| --- | --- | --- | --- |',
        '| CPU | 【型号】 | ¥【价格】 | 【说明】 |',
        '| 主板 | 【型号】 | ¥【价格】 | 【说明】 |',
        '| 内存 | 【型号】 | ¥【价格】 | 【说明】 |',
        '| 硬盘 | 【型号】 | ¥【价格】 | 【说明】 |',
        '| 显卡 | 【型号】 | ¥【价格】 | 【说明】 |',
        '| 电源 | 【型号】 | ¥【价格】 | 【说明】 |',
        '| 机箱 | 【型号】 | ¥【价格】 | 【说明】 |',
        '| **合计** | — | **¥【总价】** | — |',
        '',
        '![整机照片](../assets/img/' + YM + '/图片.png)',
        '',
        '## 装机过程',
        '',
        '1. 先装 CPU、内存和 M.2 固态，再上主板。',
        '2. 装散热器，注意【硅脂 / 扣具 / 风道方向】。',
        '3. 接线：主板 24pin、CPU 8pin、显卡供电、前置面板。',
        '4. 开机进 BIOS，【开启 XMP / 调整启动顺序 / 更新 BIOS】。',
        '',
        '![内部走线](../assets/img/' + YM + '/图片.png)',
        '',
        '## 系统与使用体验',
        '',
        '- **性能**：【跑分 / 实际表现】',
        '- **温度与噪音**：【待机 / 负载数据】',
        '- **满意的地方**：【优点】',
        '- **可以再改的**：【遗憾或后续升级方向】',
        '',
        '---',
        '',
        '## 小结',
        '',
        '【这台机器值不值，给有类似需求的人一句建议。】'
      ].join('\n')
    },
    review: {
      name: '工具推荐 / 评测', desc: '亮点 + 实测 + 优缺点 + 获取方式',
      body: [
        '【工具名】用了一段时间，最打动我的是 **【最核心的一个亮点】**。这篇不堆参数，只说它适合谁、实际用起来怎么样。',
        '',
        '## 它解决什么问题',
        '',
        '以前【原来的痛点】，现在【用它之后的变化】。',
        '',
        '![界面预览](../assets/img/' + YM + '/图片.png)',
        '',
        '## 几个好用的点',
        '',
        '1. **【亮点一】**：【具体怎么用、省了什么事】',
        '2. **【亮点二】**：【具体场景】',
        '3. **【亮点三】**：【具体场景】',
        '',
        '## 实测体验',
        '',
        '| 项目 | 表现 |',
        '| --- | --- |',
        '| 上手难度 | 【容易 / 需要看文档】 |',
        '| 速度 / 稳定性 | 【实际感受】 |',
        '| 资源占用 | 【数据或感受】 |',
        '',
        '> 注意：【限制、收费点、隐私或兼容性提醒】。',
        '',
        '## 优点与不足',
        '',
        '- **优点**：【一两条】',
        '- **不足**：【一两条，说实在点】',
        '',
        '## 怎么获取',
        '',
        '- 官网：【网址】',
        '- 价格：【免费 / 订阅 / 买断】',
        '',
        '---',
        '',
        '## 小结',
        '',
        '**推荐给**：【人群】；**不建议**：【人群】。'
      ].join('\n')
    },
    fix: {
      name: '问题排查 / 踩坑', desc: '现象 + 原因 + 解决步骤 + 预防',
      body: [
        '遇到 **【报错 / 异常现象】** 折腾了半天，最后定位到【真正原因】。把排查过程记下来，下次直接照着来。',
        '',
        '## 现象',
        '',
        '【什么操作之后出现、具体提示是什么、影响范围】。',
        '',
        '![报错截图](../assets/img/' + YM + '/图片.png)',
        '',
        '## 排查过程',
        '',
        '1. 先检查【最先怀疑的点】 → 【结果】',
        '2. 再看【日志 / 配置项】 → 【结果】',
        '3. 最后确认是【根因】',
        '',
        '```text',
        '关键日志或命令',
        '```',
        '',
        '## 解决办法',
        '',
        '【一步步写清楚怎么改，哪一行改什么】。',
        '',
        '```bash',
        '修复命令',
        '```',
        '',
        '![修复后正常](../assets/img/' + YM + '/图片.png)',
        '',
        '> 提醒：动手前先备份【配置文件 / 数据】，别直接在生产环境试。',
        '',
        '## 怎么避免再踩',
        '',
        '- 【预防办法一】',
        '- 【预防办法二】',
        '',
        '---',
        '',
        '## 小结',
        '',
        '【一句话复盘：以后遇到同类问题先看哪里。】'
      ].join('\n')
    },
    blank: {
      name: '通用长文 / 项目复盘', desc: '引言 + 分节 + 表格 + 结语',
      body: [
        '【用一两句话点出主题：为什么写这篇、读者能带走什么。】',
        '',
        '## 背景',
        '',
        '【事情是怎么来的，当时面对什么情况。】',
        '',
        '## 正文第一部分',
        '',
        '【展开讲第一件事，重点处用 **加粗** 标出来。】',
        '',
        '- 【要点一】',
        '- 【要点二】',
        '- 【要点三】',
        '',
        '![配图](../assets/img/' + YM + '/图片.png)',
        '',
        '## 正文第二部分',
        '',
        '【展开讲第二件事，可以配一张对比表。】',
        '',
        '| 对比项 | 方案 A | 方案 B |',
        '| --- | --- | --- |',
        '| 【维度一】 | 【内容】 | 【内容】 |',
        '| 【维度二】 | 【内容】 | 【内容】 |',
        '',
        '> 这里放一句结论或提醒。',
        '',
        '## 小结',
        '',
        '【收个尾：结论、下一步计划，或留给读者的问题。】'
      ].join('\n')
    }
  };

  var tplBtn = document.getElementById('mdtplbtn');
  var tplMenu = document.getElementById('mdtplmenu');
  if (tplBtn && tplMenu) {
    function tplClose() {
      tplMenu.hidden = true;
      tplBtn.setAttribute('aria-expanded', 'false');
    }
    function tplOpen() {
      tplMenu.hidden = false;
      tplBtn.setAttribute('aria-expanded', 'true');
    }
    tplBtn.addEventListener('click', function (e) {
      e.stopPropagation();
      if (tplMenu.hidden) tplOpen(); else tplClose();
    });
    tplMenu.addEventListener('click', function (e) {
      var el = e.target.closest ? e.target.closest('[data-tpl]') : null;
      if (!el) return;
      e.preventDefault();
      e.stopPropagation();
      var t = TPL[el.getAttribute('data-tpl')];
      tplClose();
      if (!t) return;
      var v = ta.value;
      if (v.trim() !== '') {
        var ok = window.confirm('当前正文已有内容：\n点「确定」用「' + t.name + '」模板替换；\n点「取消」则插入到光标处。');
        if (ok) ta.value = t.body;
        else ta.value = v.slice(0, ta.selectionStart) + t.body + v.slice(ta.selectionEnd);
      } else {
        ta.value = t.body;
      }
      ta.focus();
      ta.setSelectionRange(0, 0);
      ta.dispatchEvent(new Event('input', { bubbles: true }));
      if (stat) stat.textContent = '已插入「' + t.name + '」模板 · 按需替换【】里的内容';
    });
    document.addEventListener('click', function (e) {
      if (!tplMenu.hidden && !tplMenu.contains(e.target) && e.target !== tplBtn) tplClose();
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && !tplMenu.hidden) tplClose();
    });
  }

  /* ---------------- 视图切换 ---------------- */
  var VIEW_KEY = 'xz-admin-md-view';
  var seq = 0;
  var timer = null;

  function render() {
    if (!prev) return;
    var md = ta.value;
    if (md.trim() === '') {
      prev.innerHTML = '<p class="mdprev__empty">正文还是空的，写几句就能看到排版效果。</p>';
      if (stat) stat.textContent = '切到「分栏」或「预览」可实时看到排版效果';
      return;
    }
    var my = ++seq;
    if (stat) stat.textContent = '正在同步预览…';
    var fd = new FormData();
    fd.append('csrf', csrfEl ? csrfEl.value : '');
    fd.append('md', md);
    fetch(window.__MD_PREVIEW_URL || 'preview.php', {
      method: 'POST', body: fd, credentials: 'same-origin'
    }).then(function (r) { return r.json(); }).then(function (j) {
      if (my !== seq) return;
      if (!j || !j.ok) {
        if (stat) stat.textContent = '预览没成功：' + ((j && j.err) || '接口没返回');
        return;
      }
      prev.innerHTML = j.html;
      if (stat) stat.textContent = '已同步 · ' + new Date().toTimeString().slice(0, 8);
    }).catch(function () {
      if (my !== seq) return;
      if (stat) stat.textContent = '预览请求失败，检查网络和登录状态';
    });
  }

  function schedule() {
    clearTimeout(timer);
    timer = setTimeout(render, 320);
  }

  function setView(v) {
    if (v !== 'edit' && v !== 'split' && v !== 'preview') v = 'edit';
    wrap.setAttribute('data-view', v);
    if (prev) prev.hidden = (v === 'edit');
    var btns = document.querySelectorAll('.mdv');
    for (var i = 0; i < btns.length; i++) {
      var on = btns[i].getAttribute('data-view') === v;
      btns[i].classList.toggle('is-on', on);
      btns[i].setAttribute('aria-pressed', on ? 'true' : 'false');
    }
    try { localStorage.setItem(VIEW_KEY, v); } catch (e) {}
    if (v !== 'edit') schedule();
  }

  var views = document.querySelectorAll('.mdv');
  for (var i = 0; i < views.length; i++) {
    views[i].addEventListener('click', function () {
      setView(this.getAttribute('data-view'));
    });
  }
  var saved = 'edit';
  try { saved = localStorage.getItem(VIEW_KEY) || 'edit'; } catch (e) {}
  setView(saved);

  ta.addEventListener('input', schedule);

  /* 快捷键：只在正文里生效，Ctrl/⌘ + S 仍由原脚本负责保存 */
  document.addEventListener('keydown', function (e) {
    if (document.activeElement !== ta) return;
    if (!(e.ctrlKey || e.metaKey) || e.altKey) return;
    var k = (e.key || '').toLowerCase();
    if (k === 'b') { e.preventDefault(); apply('bold'); }
    else if (k === 'i') { e.preventDefault(); apply('italic'); }
    else if (k === 'k') { e.preventDefault(); apply('link'); }
  });
})();
