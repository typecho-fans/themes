<?php
/**
 * Soraglass · 空璃
 *
 * Typecho 主题：昼夜双景揭幕转场、呼吸渐变光晕、光影画廊、AI 日报、岁候节气、时光机、书签盒与音乐盒。
 * 作者 oyj135，开箱即用，建议搭配配套插件 SoraglassGallery（相册云存储）使用。
 *
 * @package Soraglass
 * @version 1.4.2
 * @since 1.3.0
 * @author oyj135
 * @link https://github.com/oyj135/soraglass
 */
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

if (!defined('SG_ROOT')) {
    require_once __DIR__ . '/functions.php';
}
$this->need('header.php');

$sgHome = rtrim((string) $this->options->siteUrl, '/') . '/';

// 宽幅卡：后台可选「光影画廊 / 最新文章 / 自定义」，默认放相册卡（对齐源站 latestAlbum 海报）
$sgPoster = sg_home_poster($this);
$sgCoverFallback = $sgPoster['cover'] !== '' ? $sgPoster['cover'] : sg_theme_url('dist/img/cover-default.svg');

// 碎语轮播：读 JSON 短记（合并了原来的「杂谈 / 说说」两页）。
// 2026-11-20：全站轮播统一最多 3 张（用户要求超出部分不再显示）。
$sgNotes = array_slice(sg_notes(), 0, 3);
$sgNotesLink = sg_page_url('notes');

// 封面轮播：单独取最近的文章（跳过碎语），不受列表「每页条数上限」影响；
// 同样按全站上限收在 3 张。
$sgSlides = sg_home_slides(5);

// 正文文章列表（2026-11-17 第三轮重写）：直接查库（sg_home_articles），
// 碎语隔离写进 SQL 子查询，绕开 Widget_Archive —— 线上两个问题（置顶碎语重复、
// 行内过滤失效）都出在 Archive 列表上下文；2026-11-18 视觉改造取 6 篇：
// 三列两行 / 两列三行 / 移动单列都整行收尾（置顶优先）。
$sgHomeListLimit = 6;
$sgHomeListHtml = '';
foreach (sg_home_articles($sgHomeListLimit) as $sgHomeCard) {
    $sgHomeListHtml .= sg_feature_card_html($sgHomeCard);
}
?>
<main id="sg-main" tabindex="-1" class="sg-main sg-main--home" data-sg-page="index">
  <?php /* 100vh 全屏图片首屏：参考 Fomalhaut #page-header.full_page。命名空间 .sg-front*，与首页主区 .sg-hero* 隔离。 */ ?>
  <?php $this->need('partials/home-front.php'); ?>


  <?php
  /* 2026-11-16 首页重构：正文两栏 —— 左侧主内容（轮播 / 文章列表 / 歌词 / 三卡 / 日报），
     右侧五卡（作者 / 音乐 / 日历 / 春节倒计时 / 小站资讯），对齐 Fomalhaut 74% : 26%。
     所有既有模块 HTML 全部保留，只是换到新容器里，不删任何内容。 */
  ?>
  <div class="sg-home-body"<?php echo $sgHomeListHtml === '' ? ' id="sg-home-content" tabindex="-1"' : ''; ?>>
    <div class="sg-home-main">
      <div class="sg-stack">
        <?php
        /* 个人刊物：封面轮播全宽，右栏内容已移到旁边的 sg-home-aside。 */
        ?>
        <div class="sg-hero">
        <section class="sg-glass sg-post-carousel sg-hero-cover" data-sg-carousel data-sg-interval="8000" data-sg-hover>
          <?php if ($sgSlides) : ?>
            <?php foreach ($sgSlides as $sgSlideIndex => $sgSlide) : ?>
              <article class="sg-post-slide<?php echo $sgSlideIndex === 0 ? ' is-active' : ''; ?>" data-sg-slide>
                <a class="sg-slide-media" href="<?php echo sg_e($sgSlide['url']); ?>" tabindex="-1" aria-hidden="true">
                  <img class="sg-slide-cover" src="<?php echo sg_e($sgSlide['cover']); ?>" alt="" <?php echo $sgSlideIndex === 0 ? '' : 'loading="lazy"'; ?>>
                </a>
                <a class="sg-slide-body" href="<?php echo sg_e($sgSlide['url']); ?>">
                  <time class="sg-slide-date"><?php echo sg_e($sgSlide['date']); ?></time>
                  <h2 class="sg-slide-title"><?php echo sg_e($sgSlide['title']); ?></h2>
                  <span class="sg-slide-desc"><?php echo sg_e($sgSlide['desc']); ?></span>
                </a>
              </article>
            <?php endforeach; ?>
          <?php else : ?>
            <article class="sg-post-slide is-active" data-sg-slide>
              <div class="sg-slide-media"><img class="sg-slide-cover" src="<?php echo sg_e($sgCoverFallback); ?>" alt=""></div>
              <div class="sg-slide-body">
                <h2 class="sg-slide-title">还没有文章，去后台写下第一篇吧</h2>
                <span class="sg-slide-desc">发布后这里会自动变成封面轮播。</span>
              </div>
            </article>
          <?php endif; ?>
          <div class="sg-dots" data-sg-dots></div>
        </section>
        </div>

        <?php
        /* 首页主要阅读入口：精选文章紧随首屏，供首屏 CTA 直接定位；卡片仍复用归档样式。 */
        ?>
        <?php if ($sgHomeListHtml !== '') : ?>
        <section class="sg-home-latest" id="sg-home-content" tabindex="-1" aria-labelledby="sg-home-featured-title">
          <div class="sg-home-section-head">
            <h2 class="sg-home-section-title" id="sg-home-featured-title"><?php echo sg_icon_color('book-open'); ?>精选文章</h2>
          </div>
          <div class="sg-home-grid">
            <?php echo $sgHomeListHtml; ?>
          </div>
        </section>
        <?php endif; ?>

        <?php /* 歌词条与分类作为阅读入口后的辅助探索内容。 */ ?>
        <?php $this->need('partials/lyric-bar.php'); ?>

        <?php /* 分类入口芯片卡：提供扫视锚点与归档入口；无分类时整卡不输出。 */ ?>
        <?php $sgHomeCates = sg_home_categories(6); ?>
        <?php if ($sgHomeCates) : ?>
        <section class="sg-glass sg-home-cates" aria-label="分类入口">
          <div class="sg-home-cates-grid">
            <?php foreach ($sgHomeCates as $sgHomeCate) : ?>
              <?php if ($sgHomeCate['url'] !== '') : ?>
              <a class="sg-home-cate" href="<?php echo sg_e($sgHomeCate['url']); ?>">
              <?php else : ?>
              <span class="sg-home-cate">
              <?php endif; ?>
                <?php echo sg_icon_color('folder'); ?>
                <span class="sg-home-cate-name"><?php echo sg_e($sgHomeCate['name']); ?></span>
                <span class="sg-home-cate-count">(<?php echo (int) $sgHomeCate['count']; ?>)</span>
                <?php echo sg_icon_color('angle-right'); ?>
              <?php echo $sgHomeCate['url'] !== '' ? '</a>' : '</span>'; ?>
            <?php endforeach; ?>
          </div>
        </section>
        <?php endif; ?>

        <?php
        /* 第二行起：相册卡、碎语卡 ≥1024px 并排两列（2026-11-18 视觉改造拆暗色连块），
           更窄时各占整行。昼夜切换卡已移除——模式切换统一在右侧悬浮按钮组里。 */
        ?>
        <div class="sg-home-stories">
          <a class="sg-poster-wide" href="<?php echo sg_e($sgPoster['link'] !== '' ? $sgPoster['link'] : $sgHome); ?>" data-sg-hover>
            <img src="<?php echo sg_e($sgPoster['cover']); ?>" alt="" loading="lazy" referrerpolicy="no-referrer">
            <span class="sg-veil"></span>
            <div class="sg-poster-body">
              <span class="sg-poster-kicker"><?php echo sg_icon_color('image'); ?><?php echo sg_e($sgPoster['kicker']); ?></span>
              <h3><?php echo sg_e($sgPoster['title']); ?></h3>
              <p><?php echo sg_e($sgPoster['desc']); ?></p>
            </div>
          </a>

          <div class="sg-glass sg-chatter" data-sg-carousel data-sg-hover>
            <?php if ($sgNotes) : ?>
              <?php foreach ($sgNotes as $sgNoteIndex => $sgNote) : ?>
                <?php $sgNote['active'] = $sgNoteIndex === 0; ?>
                <?php echo sg_note_slide($sgNote); ?>
              <?php endforeach; ?>
            <?php else : ?>
              <article class="sg-chatter-slide is-active" data-sg-slide>
                <div class="sg-chatter-body sg-chatter-body--empty">
                  <span class="sg-chatter-meta">
                    <span class="sg-chip--tag"><?php echo sg_icon_color('tag'); ?>碎语</span>
                    <time>空空如也</time>
                  </span>
                  <h3>还没有碎语</h3>
                  <p>后台「碎语 JSON」里写两条随手记，这里就会活起来。</p>
                  <a class="sg-chatter-link" href="<?php echo sg_e($sgNotesLink); ?>">
                    去看看<?php echo sg_icon_color('arrow-up-right'); ?>
                  </a>
                </div>
              </article>
            <?php endif; ?>
            <span class="sg-dots" data-sg-dots></span>
          </div>
        </div>

        <?php $this->need('partials/briefing.php'); ?>
      </div>
    </div>

    <?php /* 右侧五卡：作者 → 音乐 → 日历 → 春节倒计时 → 小站资讯。命名空间 .sg-h*，兼顾现有 .sg-hero-side 压缩样式。 */ ?>
    <aside class="sg-home-aside" aria-label="站点侧栏">
      <section class="sg-glass sg-card-pad sg-profile" data-sg-hover><?php $this->need('partials/card-profile.php'); ?></section>
      <section class="sg-glass sg-player-card" data-sg-hover><?php $this->need('partials/player.php'); ?></section>
      <div class="sg-sidebar-data" data-sg-sidebar-data>
      <?php
      $sgSideCfg = sg_sidebar_cfg();
      $sgSidePublic = [
          'timezone' => $sgSideCfg['timezone'], 'detail' => $sgSideCfg['detail'],
          'mode' => $sgSideCfg['mode'], 'weather' => $sgSideCfg['weather'],
          'endpoint' => sg_sidebar_endpoint(), 'fallbackDates' => sg_sidebar_date()['fallbackDates'],
          'initial' => ['location' => $sgSideCfg['mode'] === 'site' && $sgSideCfg['site'] ? ['status' => 'site', 'label' => $sgSideCfg['site']['label']] : ['status' => 'unavailable'],
              'weather' => ['status' => $sgSideCfg['weather'] ? 'unavailable' : 'disabled'],
              'sun' => sg_sidebar_sun($sgSideCfg['site']), 'generatedAt' => time()],
      ];
      ?>
      <script type="application/json" data-sg-sidebar-config><?php echo json_encode($sgSidePublic, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG); ?></script>
      <?php $this->need('partials/side-calendar.php'); ?>
      <?php $this->need('partials/side-zi.php'); ?>
      <?php $this->need('partials/side-countdown.php'); ?>
      <?php $this->need('partials/side-welcome.php'); ?>
      </div>
      <?php $this->need('partials/side-webinfo.php'); ?>
    </aside>
  </div>
</main>
<?php $this->need('footer.php'); ?>
