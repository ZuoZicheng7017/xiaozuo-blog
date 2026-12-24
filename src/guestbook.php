<?php
/* 留言板：/guestbook.html，复用评论系统（固定 slug=guestbook），审核规则完全一致 */

declare(strict_types=1);

require_once __DIR__ . '/inc/tpl.php';

$sum = posts_summary();

echo head(
    '留言板 - ' . e(SITE_NAME),
    '在留言板说点什么，和文章评论走同一套审核。',
    '',
    'website',
    null,
    'guestbook.html'
)
    . topbar('', 'guestbook') . aside('', 'guestbook', $sum) . drawer('', 'guestbook', $sum)
    . '<main class="main" id="main">
  <div class="shell">
    <div class="content">
      <section class="about-card rv">
        <span class="about__eyebrow">' . icon('pen', 12) . 'GUESTBOOK</span>
        <h1>留言板<em>随便坐</em>。</h1>
        <p>不一定要聊某篇文章：想交换友链、提个建议、报个错，或者纯粹路过打个招呼，都可以写在这里。和文章评论一样先过审核，不收邮箱、不建账号。</p>
      </section>

      <section class="cmt" id="comments" data-cmt data-slug="guestbook" data-avatar="assets/avatar.jpg" data-avdir="assets/avatars/">
        <div class="cmt__h">
          <h2>留言</h2>
          <span class="cmt__n" data-cmt-count>—</span>
          <em class="cmt__tip">说点什么，或者只是路过</em>
        </div>

        <form class="cmt__form" data-cmt-form novalidate>
          <p class="cmt__replying" data-cmt-reply hidden>
            <span>正在回复 <b data-cmt-reply-name></b></span>
            <button class="cmt__repx" type="button" data-cmt-reply-x>取消</button>
          </p>
          <div class="cmt__row">
            <label class="cmt__field">
              <span>昵称</span>
              <input type="text" name="name" maxlength="24" autocomplete="nickname"
                     placeholder="怎么称呼你" required>
            </label>
            <span class="cmt__hp" aria-hidden="true">
              <input type="text" name="hp" tabindex="-1" autocomplete="off">
            </span>
          </div>
          <label class="cmt__field cmt__field--body">
            <span>内容</span>
            <textarea name="body" rows="4" maxlength="800" required
                      placeholder="想聊点什么？"></textarea>
          </label>
          <div class="cmt__tools">
            <button class="cmt__emo" type="button" data-cmt-emo aria-expanded="false" aria-label="插入表情">表情</button>
            <div class="cmt__emop" data-cmt-emop hidden>
              <button type="button" data-em="😀" aria-label="开心">😀</button>
              <button type="button" data-em="😄" aria-label="大笑">😄</button>
              <button type="button" data-em="😂" aria-label="笑哭">😂</button>
              <button type="button" data-em="😍" aria-label="喜欢">😍</button>
              <button type="button" data-em="🤔" aria-label="思考">🤔</button>
              <button type="button" data-em="😅" aria-label="尴尬">😅</button>
              <button type="button" data-em="👍" aria-label="点赞">👍</button>
              <button type="button" data-em="👏" aria-label="鼓掌">👏</button>
              <button type="button" data-em="🙏" aria-label="感谢">🙏</button>
              <button type="button" data-em="❤️" aria-label="喜欢">❤️</button>
              <button type="button" data-em="🎉" aria-label="庆祝">🎉</button>
              <button type="button" data-em="🚀" aria-label="很棒">🚀</button>
              <button type="button" data-em="💡" aria-label="灵感">💡</button>
              <button type="button" data-em="🔧" aria-label="动手">🔧</button>
              <button type="button" data-em="✅" aria-label="搞定">✅</button>
            </div>
          </div>
          <div class="cmt__act">
            <span class="cmt__cnt" data-cmt-cnt>0 / 800</span>
            <button class="cmt__send" type="submit" data-cmt-send>发表留言</button>
          </div>
          <p class="cmt__msg" data-cmt-msg role="status" aria-live="polite"></p>
        </form>

        <ol class="cmt__list" data-cmt-list></ol>
        <p class="cmt__empty" data-cmt-empty>还没有留言。第一条可以是你的。</p>
        <button class="cmt__more" type="button" data-cmt-more hidden>加载更多留言</button>
        <p class="cmt__note">昵称旁会显示留言时用的浏览器和大致所在地（按 IP 判断，国内只到省）。完整地址不公开显示，不做行为追踪，也不设 cookie。</p>
      </section>
    </div>
' . rail_index('', $sum) . '
  </div>
</main>
' . search_box() . footer('', $sum) . scripts('', $sum);
