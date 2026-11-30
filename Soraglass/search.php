<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

if (!defined('SG_ROOT')) {
    require_once __DIR__ . '/functions.php';
}
$this->need('header.php');

/* 搜索结果页（2026-11-29）：不走主循环 —— Typecho 核心搜索只查 post，
   独立页由 lib/search.php 的直查补齐（文章 + 独立页，碎语/密码文排除）。
   条数沿用全站「一页放完、不出分页条」约定（sgPageSize，默认 200）。 */
$sgSearchKw = sg_search_keywords((string) $this->getKeywords());
$sgSearchLimit = (int) sg_opt('sgPageSize', '200');
$sgSearchRows = sg_search_rows($sgSearchKw, $sgSearchLimit > 0 ? $sgSearchLimit : 200);
$sgSearchCards = sg_search_cards($sgSearchRows);
$sgHome = rtrim((string) $this->options->siteUrl, '/') . '/';
?>
<main id="sg-main" tabindex="-1" class="sg-main sg-main--pad" data-sg-page="search">
  <div class="sg-page-head">
    <div class="sg-page-head-row is-centered">
      <div>
        <h1 class="sg-page-title"><?php echo $sgSearchKw !== '' ? '搜索：' . sg_e($sgSearchKw) : '站内搜索'; ?></h1>
        <p class="sg-page-sub"><?php echo $sgSearchCards ? '找到 ' . count($sgSearchCards) . ' 条结果（文章与独立页）' : '暂未找到相关内容'; ?></p>
      </div>
    </div>
  </div>

  <?php /* 结果页内再搜一次：原生 GET 表单，?s= 由核心 302 到搜索路由，无 JS 也可用 */ ?>
  <form class="sg-search-page-form" method="get" action="<?php echo sg_e($sgHome); ?>" role="search">
    <?php echo sg_icon('search'); ?>
    <input type="search" name="s" maxlength="40" placeholder="输入关键词，回车搜索"
      value="<?php echo sg_e($sgSearchKw); ?>" aria-label="搜索关键词" autocomplete="off">
    <button class="sg-btn" type="submit">搜索</button>
  </form>

  <?php if ($sgSearchCards) : ?>
  <section class="sg-reading-list sg-reading-surface" aria-label="搜索结果">
    <?php foreach ($sgSearchCards as $sgSearchCard) : ?>
    <?php echo sg_feature_card_html($sgSearchCard); ?>
    <?php endforeach; ?>
  </section>
  <?php else : ?>
  <div class="sg-glass sg-notfound">
    <span class="sg-notfound-code">0</span>
    <h1>没有匹配的内容</h1>
    <p>换个关键词试试，或者从归档里逛逛。</p>
    <div class="sg-notfound-actions">
      <a class="sg-btn" href="<?php echo sg_e($sgHome); ?>"><?php echo sg_icon_color('arrow-left'); ?>回到首页</a>
      <a class="sg-btn sg-btn--ghost" href="<?php echo sg_e(sg_page_url('archives')); ?>"><?php echo sg_icon_color('folder'); ?>浏览全部归档</a>
    </div>
  </div>
  <?php endif; ?>
</main>
<?php $this->need('footer.php'); ?>