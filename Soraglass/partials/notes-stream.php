<?php
/**
 * 「碎语」页 —— page-notes.php 与两个维护旧地址的兼容页（chatter / moments）共用。
 *
 * 2026-11-22 重构（第六十一轮定稿）：
 *   结构 = 全站标准 sg_page_head 页头（大标题 + 副标题压壁纸、居中，与项目/归档等独立页同款；
 *          miraii moments 的概览面板已按用户要求整块移除）+ 三列响应式卡片网格：
 *   卡片 = 头像/昵称 + 具体日期 + 右上角年月日两行（2026-11-28 按用户要求：原来只给
 *   「N 天前」和日数，看不到年月；现在年月小字 + 日数大字，相对时间收进 title）+
 *   浅色气泡正文（超 10 行可展开）+ 图片栅格（灯箱）+ 尾部标签/心情/地点（不输出原文链接）。
 *   筛选/排序沿用 notes.ts 契约（单组 data-sg-tl-month 承接全部卡片）。
 *
 * 变量通过 $GLOBALS 传（Typecho 的 need() 是独立作用域，普通变量进不来）。
 */
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

$sgNotes = sg_notes(0);
$sgHead = $GLOBALS['SG_NOTES_HEAD'] ?? [];
$sgHead = array_merge([
    'title'       => '碎语',
    'sub'         => '短句与随想 · 想到什么写什么',
], is_array($sgHead) ? $sgHead : []);
/* 兼容已有 subtitle 字段，只移除指定的旧合并说明，不改后台内容。 */
$sgHead['sub'] = trim(str_replace('杂谈与说说合并后的', '', (string) $sgHead['sub']));

$sgHome = rtrim((string) $this->options->siteUrl, '/') . '/';

/* 标签胶囊：按出现次数排序，最多 8 个 */
$sgTagCount = [];
foreach ($sgNotes as $sgNote) {
    $sgTag = (string) ($sgNote['tag'] ?? '');
    if ($sgTag !== '') {
        $sgTagCount[$sgTag] = ($sgTagCount[$sgTag] ?? 0) + 1;
    }
}
arsort($sgTagCount);
$sgTags = array_slice(array_keys($sgTagCount), 0, 8);

/* 卡片作者栏：头像与名字取主题设置，没填头像就用内置的（头像/昵称被卡片引用，
   2026-11-22 曾在重写时丢失定义导致整页 Undefined variable 警告，已回补） */
$sgAuthor = trim((string) sg_opt('sgAuthorName', ''));
if ($sgAuthor === '') {
    $sgAuthor = (string) sg_opt('sgNavTitle', 'Sonora');
}
$sgAvatar = sg_media((string) sg_opt('sgAvatarUrl', ''), sg_theme_url('dist/img/avatar.svg'));
?>
<main id="sg-main" tabindex="-1" class="sg-main sg-main--pad" data-sg-page="notes" data-sg-notes>
  <?php /* 页头：全站标准 sg_page_head（2026-11-22 第六十一轮，概览面板按要求移除） */ ?>
  <?php sg_page_head($sgHead); ?>

  <?php if (trim((string) $this->content) !== '') : ?>
  <div class="sg-prose" style="margin:2rem auto 0;max-width:62rem"><?php $this->content(); ?></div>
  <?php endif; ?>

  <?php if ($sgNotes) : ?>
  <div class="sg-notes-bar">
    <?php if (count($sgTags) > 1) : ?>
    <div class="sg-notes-tags" role="group" aria-label="按标签筛选">
      <button class="sg-notes-tag is-active" type="button" data-sg-notes-tag="">全部<span><?php echo count($sgNotes); ?></span></button>
      <?php foreach ($sgTags as $sgTagName) : ?>
      <button class="sg-notes-tag" type="button" data-sg-notes-tag="<?php echo sg_e($sgTagName); ?>"><?php echo sg_e($sgTagName); ?><span><?php echo (int) $sgTagCount[$sgTagName]; ?></span></button>
      <?php endforeach; ?>
    </div>
    <?php else : ?>
    <div class="sg-notes-tags"><span class="sg-notes-count">共 <?php echo count($sgNotes); ?> 条</span></div>
    <?php endif; ?>

    <div class="sg-notes-sort" role="group" aria-label="排序">
      <button class="is-active" type="button" data-sg-notes-sort="desc" aria-pressed="true">最新</button>
      <button type="button" data-sg-notes-sort="asc" aria-pressed="false">最早</button>
    </div>
  </div>

  <?php /* 响应式卡片网格：单一分组承接 notes.ts 契约
     （data-sg-tl-month/items/item），卡片按时间倒序/升序、标签筛选全部照旧。
     2026-11-29：modules/notes.ts 接管后加 .is-masonry，按实测高度跨行排成
     瀑布流（见 article.css 同名注释），避免一行里有大图卡就把同排短卡
     下方撑出空白；无 JS 时退回行优先栅格。排序/筛选仍是 appendChild 重排。 */ ?>
  <section class="sg-moments-section" data-sg-tl-month="all">
    <div class="sg-moments-grid" data-sg-tl-items>
    <?php foreach ($sgNotes as $sgNote) : ?>
    <?php
    $sgBody  = trim((string) ($sgNote['body'] ?? ''));
    if ($sgBody === '') {
        $sgBody = (string) ($sgNote['text'] ?? '');
    }
    $sgTag   = (string) ($sgNote['tag'] ?? '');
    $sgPlace = (string) ($sgNote['location'] ?? '');
    $sgMood  = (string) ($sgNote['mood'] ?? '');
    $sgImgs  = is_array($sgNote['images'] ?? null) ? array_values($sgNote['images']) : [];
    $sgTs    = (int) ($sgNote['ts'] ?? 0);
    $sgCover = $sgImgs[0] ?? (string) ($sgNote['cover'] ?? '');
    /* 2026-11-28 用户要求卡片显示年月日：昵称下方给具体日期，右上角年月小字 + 日数大字。
       相对时间（sg_time_ago）不再直接展示，收进 title 作为悬停补充；无效时间戳沿用 0 回显。 */
    $sgAgo     = sg_time_ago($sgTs);
    $sgDateNum = $sgTs > 0 ? date('Y-m-d', $sgTs) : '';
    $sgYear    = $sgTs > 0 ? date('Y', $sgTs) : '';
    $sgMonth   = $sgTs > 0 ? date('n', $sgTs) : '';
    $sgDay     = $sgTs > 0 ? date('j', $sgTs) : '';
    $sgDateCn  = $sgTs > 0 ? date('Y 年 n 月 j 日', $sgTs) : '';
    $sgDateTitle = $sgAgo !== '' ? $sgDateCn . ' · ' . $sgAgo : $sgDateCn;
    ?>
    <article class="sg-moment" data-sg-tl-item data-ts="<?php echo $sgTs; ?>" data-tag="<?php echo sg_e($sgTag); ?>">
      <?php /* 2026-11-28 卡片内的 header/footer 换成 div：语义地标只留给页面级结构，
         十几张卡的 header/footer 会流进读屏的地标列表（P2-7）。 */ ?>
      <div class="sg-moment-head">
        <img class="sg-moment-avatar" src="<?php echo sg_e($sgAvatar); ?>" alt="" referrerpolicy="no-referrer" loading="lazy">
        <div class="sg-moment-who">
          <b><?php echo sg_e($sgAuthor); ?></b>
          <time class="sg-moment-ago" datetime="<?php echo sg_e($sgDateNum); ?>" title="<?php echo sg_e($sgDateTitle); ?>"><?php echo sg_e($sgDateCn); ?></time>
        </div>
        <time class="sg-moment-day" datetime="<?php echo sg_e($sgDateNum); ?>" title="<?php echo sg_e($sgDateTitle); ?>">
          <span class="sg-moment-day-ym"><?php echo sg_e($sgYear . '.' . str_pad($sgMonth, 2, '0', STR_PAD_LEFT)); ?></span>
          <b aria-hidden="true"><?php echo sg_e($sgDay); ?></b>
          <span class="sg-sr-only"><?php echo sg_e($sgDateCn); ?></span>
        </time>
      </div>
      <?php if ($sgBody !== '') : ?>
      <div class="sg-moment-bubble"><?php echo nl2br(sg_e($sgBody)); ?></div>
      <?php endif; ?>
      <?php if ($sgImgs) : ?>
      <?php /* 1 张大图、2 张并排、3 张一行、4 张 2×2、其余九宫格；全部走全局灯箱。 */ ?>
      <?php
      $sgGrid = count($sgImgs);
      $sgSize = $sgGrid === 1 ? 'is-one' : ($sgGrid === 2 ? 'is-two' : ($sgGrid === 4 ? 'is-four' : 'is-many'));
      ?>
      <div class="sg-moment-media <?php echo $sgSize; ?>" data-sg-photo-group>
        <?php foreach ($sgImgs as $sgImgIndex => $sgImg) : ?>
        <a class="sg-photo" href="<?php echo sg_e($sgImg); ?>" data-sg-photo>
          <img src="<?php echo sg_e($sgImg); ?>" alt="<?php echo sg_e('碎语配图 ' . ((int) $sgImgIndex + 1)); ?>" loading="lazy" referrerpolicy="no-referrer">
        </a>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
      <?php if ($sgTag !== '' || $sgPlace !== '' || $sgMood !== '') : ?>
      <div class="sg-moment-foot">
        <?php if ($sgTag !== '') : ?><span class="sg-tl-tag">#<?php echo sg_e($sgTag); ?></span><?php endif; ?>
        <?php if ($sgMood !== '') : ?><span class="sg-moment-mood"><?php echo sg_e($sgMood); ?></span><?php endif; ?>
        <?php if ($sgPlace !== '') : ?><span class="sg-moment-loc"><?php echo sg_icon_color('pin'); ?><?php echo sg_e($sgPlace); ?></span><?php endif; ?>
      </div>
      <?php endif; ?>
    </article>
    <?php endforeach; ?>
    </div>
  </section>
    <p class="sg-filter-empty" data-sg-notes-empty hidden>没有匹配的碎语，换个词试试。</p>
  <?php else : ?>
  <div class="sg-glass sg-notfound">
    <span class="sg-notfound-code">空</span>
    <h1>还没有碎语</h1>
    <p>写一篇文章、勾上「碎语」分类（缩略名 <code>notes</code>）并发布，这里就会按时间排起来。</p>
    <div class="sg-notfound-actions">
      <a class="sg-btn" href="<?php echo sg_e($sgHome); ?>"><?php echo sg_icon_color('arrow-left'); ?>回到首页</a>
    </div>
  </div>
  <?php endif; ?>
</main>
