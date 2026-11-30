<?php
/**
 * 关于
 *
 * @package custom
 *
 * 结构与源站 components/AboutClient.tsx 一致：
 * 横幅图（底部渐变）→ 上提头像 → 「关于我」+ 英文副标题 → 分段控件 → 细线 → 内容卡。
 *
 * 「自我介绍」tab：短签名 / 状态标签 + 关于我 / 正在做 / 喜欢的事 / 联系方式四块轻卡，
 * 后三项支持页面自定义字段覆盖，留空时读取主题设置；精选项目与项目页同源，取 3 个。
 * 英文副标题可被独立页自定义字段 subtitle 覆盖，留空走默认句式。
 *
 * 「研究动态」面板 = 近一年贡献热力图 + 动态时间线，数据全部来自本站数据库：
 *   sg_post_heatmap()  按 table.contents.created 自己分桶（不依赖 DB 日期函数）；
 *                      不含碎语（第一百一十一轮，与首页「年度产出」同口径）
 *   sg_activity_feed() 最近文章 + 分类缩略名 → 文章 / 杂谈 / 说说 三种动作
 */
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

if (!defined('SG_ROOT')) {
    require_once __DIR__ . '/functions.php';
}
$this->need('header.php');

$sgAuthor = sg_opt('sgAuthorName', '博主');
$sgAvatar = sg_opt('sgAvatarUrl', sg_theme_url('dist/img/avatar.svg'));
$sgBanner = sg_field($this, 'cover', sg_opt('sgDefaultCover', sg_placeholder(1015, 1600, 600)));
$sgHome   = rtrim((string) $this->options->siteUrl, '/') . '/';

/* 自我介绍 tab 的结构化模块（第一百一十一轮）：社交行与精选项目全复用现有数据源，
   不加任何新设置项。精选项目与项目页完全同源（项目页正文 JSON → 后台项目 JSON →
   GitHub → 内置示例），项目页不存在时不输出，避免「全部项目」死链。 */
$sgEyebrow       = sg_field($this, 'subtitle', "Hello World, I'm {$sgAuthor}");
$sgAboutSocial   = sg_json('sgSocial', 'social', []);
$sgProjectsUrl   = sg_page_exists('projects') ? sg_page_url('projects') : '';
$sgAboutProjects = $sgProjectsUrl !== ''
    ? array_slice(sg_projects_for_page(null, sg_page_raw_text_by_slug('projects')), 0, 3)
    : [];

$sgAboutSignature = trim(sg_field($this, 'aboutSignature', sg_opt('sgAboutSignature', '')));
$sgAboutStatus = [];
foreach (preg_split('/[\r\n,，|｜]+/u', sg_field($this, 'aboutStatus', sg_opt('sgAboutStatus', ''))) ?: [] as $sgStatusItem) {
    $sgStatusItem = trim($sgStatusItem);
    if ($sgStatusItem !== '') {
        $sgAboutStatus[] = $sgStatusItem;
    }
    if (count($sgAboutStatus) === 4) {
        break;
    }
}
$sgAboutDoing = trim(sg_field($this, 'aboutDoing', sg_opt('sgAboutDoing', '')));
$sgAboutLikes = trim(sg_field($this, 'aboutLikes', sg_opt('sgAboutLikes', '')));
$sgAboutContact = trim(sg_field($this, 'aboutContact', sg_opt('sgAboutContact', '')));
$sgAboutHasContact = $sgAboutContact !== '' || $sgAboutSocial !== [];

/* 第一百一十九轮：竖排格言签 + 便当状态卡组。格言与新增四格（在读/在听/坐标/工具箱）
   只读页面自定义字段，不加后台设置项；留空整块/整格不渲染。正在做/喜欢的事沿用旧字段与主题设置兜底。 */
$sgAboutMotto     = trim(sg_field($this, 'aboutMotto', ''));
$sgAboutReading   = trim(sg_field($this, 'aboutReading', ''));
$sgAboutListening = trim(sg_field($this, 'aboutListening', ''));
$sgAboutPlace     = trim(sg_field($this, 'aboutPlace', ''));
$sgAboutTools     = trim(sg_field($this, 'aboutTools', ''));
$sgBento = array_values(array_filter([
    ['mod' => 'doing',     'icon' => 'code',      'label' => '正在做',   'text' => $sgAboutDoing,     'now' => true],
    ['mod' => 'likes',     'icon' => 'heart',     'label' => '喜欢的事', 'text' => $sgAboutLikes,     'now' => false],
    ['mod' => 'reading',   'icon' => 'book-open', 'label' => '在读',     'text' => $sgAboutReading,   'now' => false],
    ['mod' => 'listening', 'icon' => 'music',     'label' => '在听',     'text' => $sgAboutListening, 'now' => false],
    ['mod' => 'place',     'icon' => 'map-pin',   'label' => '坐标',     'text' => $sgAboutPlace,     'now' => false],
    ['mod' => 'tools',     'icon' => 'settings',  'label' => '工具箱',   'text' => $sgAboutTools,     'now' => false],
], static fn (array $t): bool => $t['text'] !== ''));

$sgHeat = sg_post_heatmap();
$sgFeed = sg_activity_feed(12);
$sgContrib = array_sum($sgHeat);

// 一年热力图按「周」切片：从 52 周前的周日开始，每 7 天一周，DOM 顺序即列顺序
$sgToday = strtotime(date('Y-m-d'));
$sgStart = strtotime('-' . (364 + (int) date('w')) . ' days', $sgToday);
$sgWeeks = [];
$sgWeek = [];
for ($sgDay = $sgStart; $sgDay <= $sgToday; $sgDay += 86400) {
    $sgWeek[] = $sgDay;
    if (count($sgWeek) === 7) {
        $sgWeeks[] = $sgWeek;
        $sgWeek = [];
    }
}
if ($sgWeek) {
    $sgWeeks[] = array_pad($sgWeek, 7, null);
}
?>
<main id="sg-main" tabindex="-1" class="sg-main sg-main--narrow" data-sg-page="about" data-sg-grid>
  <article class="sg-glass sg-about">

    <div class="sg-about-banner">
      <img src="<?php echo sg_e($sgBanner); ?>" alt="<?php echo sg_e((string) $this->title); ?>">
      <div class="sg-about-veil"></div>
    </div>

    <div class="sg-about-inner">
      <div class="sg-about-avatar">
        <img src="<?php echo sg_e($sgAvatar); ?>" alt="<?php echo sg_e($sgAuthor); ?>">
      </div>

      <div class="sg-about-head">
        <div class="sg-about-title">
          <h1><?php echo sg_e((string) $this->title); ?></h1>
          <p class="sg-about-eyebrow"><?php echo sg_e($sgEyebrow); ?></p>
          <?php if ($sgAboutSignature !== '') : ?>
          <p class="sg-about-signature"><?php echo sg_e($sgAboutSignature); ?></p>
          <?php endif; ?>
          <?php if ($sgAboutStatus) : ?>
          <ul class="sg-about-status" aria-label="当前状态">
            <?php foreach ($sgAboutStatus as $sgStatusItem) : ?>
            <li><?php echo sg_e($sgStatusItem); ?></li>
            <?php endforeach; ?>
          </ul>
          <?php endif; ?>
        </div>

        <div class="sg-seg" data-sg-seg="tab" role="tablist" aria-label="关于页分区">
          <button class="sg-seg-btn is-active" type="button" role="tab" data-sg-seg-btn="intro" aria-selected="true">自我介绍</button>
          <button class="sg-seg-btn" type="button" role="tab" data-sg-seg-btn="activity" aria-selected="false">研究动态</button>
        </div>
      </div>

      <hr class="sg-about-rule">

      <div class="sg-about-panel" data-sg-seg-panel="tab:intro">
        <?php /* 编辑式正文：直接落在玻璃大卡上，印章标题 + 一二三墨块编号（第一百一十二轮） */ ?>
        <section class="sg-about-intro">
          <h2 class="sg-about-block-title"><span class="sg-about-seal" aria-hidden="true">璃</span>关于我</h2>
          <div class="sg-prose sg-about-prose" data-sg-article><?php $this->content(); ?></div>
          <?php if (trim((string) $this->content) === '') : ?>
          <p class="sg-about-empty">这个页面还没有正文。到后台「管理 → 独立页面」编辑它，内容会原样渲染在这里。</p>
          <?php endif; ?>
        </section>

        <?php if ($sgAboutMotto !== '') : ?>
        <section class="sg-about-motto" aria-label="座右铭">
          <span class="sg-about-motto-note" aria-hidden="true">座右铭</span>
          <p class="sg-about-motto-text"><?php echo sg_e($sgAboutMotto); ?></p>
          <span class="sg-about-motto-seal" aria-hidden="true">印</span>
        </section>
        <?php endif; ?>

        <?php if ($sgBento) : ?>
        <div class="sg-about-bento">
          <?php foreach ($sgBento as $sgCell) : ?>
          <article class="sg-about-tile sg-about-tile--<?php echo sg_e($sgCell['mod']); ?>">
            <span class="sg-about-tile-mark" aria-hidden="true"><?php echo sg_icon_color($sgCell['icon']); ?></span>
            <h2 class="sg-about-tile-title"><span class="sg-about-tile-icon" aria-hidden="true"><?php echo sg_icon_color($sgCell['icon']); ?></span><?php echo sg_e($sgCell['label']); ?><?php if ($sgCell['now']) : ?><span class="sg-about-now" aria-hidden="true"></span><?php endif; ?></h2>
            <p><?php echo nl2br(sg_e($sgCell['text'])); ?></p>
          </article>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <?php if ($sgAboutHasContact) : ?>
        <?php /* 翻面名片（119 轮起，120 轮改 hover 前后翻转）：正面身份、背面联系方式 + 社交。
                 悬停 / 聚焦（键盘 Tab、触屏点按）绕 X 轴翻面，纯 CSS 驱动；
                 非活跃面 visibility:hidden 移出 Tab 顺序与无障碍树；reduced-motion 直接换面。 */ ?>
        <section class="sg-about-flip" tabindex="0" aria-label="作者名片，悬停或聚焦翻面查看联系方式">
          <div class="sg-about-flip-inner">
            <div class="sg-about-flip-face sg-about-flip-face--front">
              <h2 class="sg-about-flip-name"><span class="sg-about-seal" aria-hidden="true">信</span><?php echo sg_e($sgAuthor); ?></h2>
              <?php if ($sgAboutSignature !== '') : ?>
              <p class="sg-about-signature"><?php echo sg_e($sgAboutSignature); ?></p>
              <?php endif; ?>
              <p class="sg-about-flip-hint">悬停 / 点按翻面 · 联系方式</p>
            </div>
            <div class="sg-about-flip-face sg-about-flip-face--back">
              <div class="sg-about-contact-copy">
                <h2 class="sg-about-block-title"><span class="sg-about-seal sg-about-seal--quiet" aria-hidden="true">信</span>联系方式</h2>
                <?php if ($sgAboutContact !== '') : ?>
                <p><?php echo nl2br(sg_e($sgAboutContact)); ?></p>
                <?php endif; ?>
              </div>
              <?php if ($sgAboutSocial) : ?>
              <div class="sg-about-pills">
                <?php foreach ($sgAboutSocial as $sgSocialItem) : ?>
                <?php if (!is_array($sgSocialItem)) { continue; } ?>
                <a class="sg-about-pill <?php echo sg_e(sg_social_brand_class($sgSocialItem)); ?>" href="<?php echo sg_e(sg_value($sgSocialItem, 'url', '#')); ?>" target="_blank" rel="noopener noreferrer" title="<?php echo sg_e(sg_value($sgSocialItem, 'name', '链接')); ?>" aria-label="<?php echo sg_e(sg_value($sgSocialItem, 'name', '链接')); ?>">
                  <?php echo sg_social_svg(sg_social_icon($sgSocialItem)); ?>
                  <span><?php echo sg_e(sg_value($sgSocialItem, 'name', '链接')); ?></span>
                </a>
                <?php endforeach; ?>
              </div>
              <?php endif; ?>
            </div>
          </div>
        </section>
        <?php endif; ?>

        <?php if ($sgAboutProjects) : ?>
        <section class="sg-about-projects">
          <div class="sg-about-projects-head">
            <h2 class="sg-about-projects-title">精选项目</h2>
            <a class="sg-about-projects-more" href="<?php echo sg_e($sgProjectsUrl); ?>">全部项目 →</a>
          </div>
          <div class="sg-about-projects-grid">
            <?php foreach ($sgAboutProjects as $sgAboutProject) : ?>
            <?php
              if (!is_array($sgAboutProject)) { continue; }
              $sgProjName = trim((string) sg_value($sgAboutProject, 'name', ''));
              if ($sgProjName === '') { continue; }
              $sgProjDesc = trim((string) sg_value($sgAboutProject, 'description', ''));
              if ($sgProjDesc === '') { $sgProjDesc = trim((string) sg_value($sgAboutProject, 'note', '')); }
              $sgProjHref = trim((string) sg_value($sgAboutProject, 'githubUrl', ''));
              if ($sgProjHref === '') { $sgProjHref = trim((string) sg_value($sgAboutProject, 'url', '')); }
              $sgProjBlank = preg_match('~^https?://~i', $sgProjHref) === 1;
              if ($sgProjHref === '') { $sgProjHref = $sgProjectsUrl; }
            ?>
            <a class="sg-about-project" href="<?php echo sg_e($sgProjHref); ?>"<?php echo $sgProjBlank ? ' target="_blank" rel="noopener noreferrer"' : ''; ?>>
              <b><?php echo sg_e($sgProjName); ?></b>
              <?php if ($sgProjDesc !== '') : ?><span><?php echo sg_e($sgProjDesc); ?></span><?php endif; ?>
            </a>
            <?php endforeach; ?>
          </div>
        </section>
        <?php endif; ?>
      </div>

      <div class="sg-about-panel" data-sg-seg-panel="tab:activity" hidden>
        <section class="sg-heat">
          <h3 class="sg-heat-title">
            <?php echo sg_icon_color('chart'); ?>
            <span class="sg-heat-count"><?php echo (int) $sgContrib; ?></span> contributions in the last year
          </h3>

          <div class="sg-heat-scroll" data-sg-heat>
            <div class="sg-heat-inner">
              <div class="sg-heat-months" aria-hidden="true">
                <?php foreach ($sgWeeks as $sgWeekDays) : ?>
                <?php $sgFirst = $sgWeekDays[0]; ?>
                <span><?php echo ($sgFirst !== null && (int) date('j', $sgFirst) <= 7) ? date('M', $sgFirst) : ''; ?></span>
                <?php endforeach; ?>
              </div>

              <div class="sg-heat-body">
                <div class="sg-heat-weekdays" aria-hidden="true">
                  <span></span><span>Mon</span><span></span><span>Wed</span><span></span><span>Fri</span><span></span>
                </div>

                <div class="sg-heat-grid" role="img" aria-label="近一年发文热力图，共 <?php echo (int) $sgContrib; ?> 篇">
                  <?php foreach ($sgWeeks as $sgWeekDays) : ?>
                    <?php foreach ($sgWeekDays as $sgTs) : ?>
                      <?php if ($sgTs === null) : ?>
                        <i class="sg-heat-cell is-blank" aria-hidden="true"></i>
                      <?php else : ?>
                        <?php
                          $sgKey = date('Y-m-d', $sgTs);
                          $sgNum = (int) ($sgHeat[$sgKey] ?? 0);
                          $sgLevel = $sgNum === 0 ? 0 : ($sgNum === 1 ? 1 : ($sgNum === 2 ? 2 : ($sgNum === 3 ? 3 : 4)));
                        ?>
                        <i class="sg-heat-cell" data-level="<?php echo $sgLevel; ?>" role="img" aria-label="<?php echo sg_e($sgKey . '：' . $sgNum . ' 篇'); ?>" title="<?php echo sg_e($sgKey . '：' . $sgNum . ' 篇'); ?>"></i>
                      <?php endif; ?>
                    <?php endforeach; ?>
                  <?php endforeach; ?>
                </div>
              </div>
            </div>
          </div>

          <div class="sg-heat-legend">
            <span>Less</span>
            <i class="sg-heat-cell" data-level="0"></i>
            <i class="sg-heat-cell" data-level="1"></i>
            <i class="sg-heat-cell" data-level="2"></i>
            <i class="sg-heat-cell" data-level="3"></i>
            <i class="sg-heat-cell" data-level="4"></i>
            <span>More</span>
          </div>
        </section>

        <?php if ($sgFeed) : ?>
        <div class="sg-timeline">
          <?php foreach ($sgFeed as $sgItem) : ?>
          <?php
            $sgKind = $sgItem['kind'];
            $sgIsMoment = $sgKind === '说说';
            $sgTone = $sgIsMoment ? 'is-pink' : ($sgKind === '杂谈' ? 'is-purple' : 'is-indigo');
          ?>
          <a class="sg-timeline-node" href="<?php echo sg_e($sgItem['url']); ?>">
            <span class="sg-timeline-dot" aria-hidden="true"></span>
            <span class="sg-timeline-card">
              <span class="sg-timeline-who">
                <img class="sg-timeline-avatar" src="<?php echo sg_e($sgAvatar); ?>" alt="">
                <span class="sg-timeline-names">
                  <b><?php echo sg_e($sgAuthor); ?></b>
                  <em class="<?php echo $sgTone; ?>"><?php echo sg_e($sgItem['action'] . ' ' . $sgKind); ?></em>
                </span>
              </span>

              <?php if (!$sgIsMoment && $sgItem['title'] !== '') : ?>
              <span class="sg-timeline-sep" aria-hidden="true"></span>
              <span class="sg-timeline-title">《<?php echo sg_e($sgItem['title']); ?>》</span>
              <?php else : ?>
              <span class="sg-timeline-title is-empty"></span>
              <?php endif; ?>

              <time class="sg-timeline-time" datetime="<?php echo sg_e($sgItem['date']); ?>"><?php echo sg_e($sgItem['date']); ?></time>
            </span>
          </a>
          <?php endforeach; ?>
        </div>
        <?php if (sg_page_exists('archives')) : ?>
        <a class="sg-timeline-more" href="<?php echo sg_e(sg_page_url('archives')); ?>">查看全部动态 →</a>
        <?php endif; ?>
        <?php else : ?>
        <p class="sg-about-empty">还没有发布过文章，这里会显示最近 12 条动态。</p>
        <?php endif; ?>
      </div>
    </div>
  </article>
</main>
<?php $this->need('footer.php'); ?>
