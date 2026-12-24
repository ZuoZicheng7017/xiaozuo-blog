<?php
/* 关于页：/about.html */

declare(strict_types=1);

require_once __DIR__ . '/inc/tpl.php';

$sum = posts_summary();

echo head(
    '关于本站 - ' . e(SITE_NAME),
    '关于小左爱装机：写什么、不写什么，以及这个站为什么这么简单。',
    '',
    'website',
    null,
    'about.html'
)
    . topbar('', 'about') . aside('', 'about', $sum) . drawer('', 'about', $sum)
    . '<main class="main" id="main">
  <div class="shell">
    <div class="content">
      <section class="about-card rv">
        <span class="about__eyebrow">' . icon('spark', 12) . 'ABOUT</span>
        <h1>写下来，才知道<em>自己会不会</em>。</h1>
        <p>' . SITE_NAME . '是一个普通的个人博客，只有三类：<b>教程</b>是把一件事拆成能照着做的步骤，<b>分享</b>是最近用到、读到、踩到的东西，<b>记录</b>是还没有结论的过程。</p>
        <p>站名里带着「装机」，是因为最早一批文章都在写装机器。后来范围松了：写脚本、调样式、修东西、看书，都会往这里放。分类不打算再细分，翻起来反而快。</p>
        <p>更新不频繁，凑不出日更。写下来的判断标准只有一条：这件事做完之后，我自己下次还想再翻一遍。</p>

        <div class="caps">
          <div class="cap">
            <h2>先做完再写<span>01</span></h2>
            <p>每篇都从一次真实的动手开始：跑通过、量过、出过错也解决过，才动笔。没做完的先归到「记录」，正文里会写明还没有结论。<em>代价：慢，也追不上热点。</em></p>
          </div>
          <div class="cap">
            <h2>只记数字，不记人<span>02</span></h2>
            <p>页面底部的阅读数和赞只有一个总数，不存 IP、不存浏览器信息、不接第三方统计。评论同样只留昵称、正文和时间。<em>代价：不知道谁读过。</em></p>
          </div>
          <div class="cap">
            <h2>步骤能照抄<span>03</span></h2>
            <p>命令、路径、参数、检查项全写在正文里，不塞进附件和视频。<em>代价：文章会偏长。</em></p>
          </div>
        </div>

        <p>站点跑在一台免费主机上，PHP 现场拼页面，没有数据库、没有框架、没有 CDN。文章都是我一个人写的，存在 <code>content/</code> 的 markdown 里。这里没有注册，没有投稿，读者能做的只有读和评论。</p>
        <p>站本身也在改：换了什么、快了多少，都记在<a href="updates.html">站点更新</a>里。</p>
      </section>
    </div>
' . rail_index('', $sum) . '
  </div>
</main>
' . search_box() . footer('', $sum) . scripts('', $sum);
