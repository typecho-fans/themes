<?php
/**
 * 站内搜索面板（2026-11-29）：原生 <dialog> + showModal()，焦点圈定 / Esc 关闭 /
 * 焦点归还全部交给平台（不手写 focus-trap）。
 * dialog 本体是全屏 scrim（同抽屉），遮罩点击关闭由 search.ts 的 target===dialog
 * 判定承担 —— closedby="any" 只认元素边界外的点击，对全屏 dialog 永不触发。
 *
 * 节点常驻 body 尾部（nav.php 末尾 need），在 [data-sg-nav]/[data-sg-sheet] 之外 ——
 * PJAX 换页不会替换它，打开状态与输入内容跨页保留。
 *
 * data-sg-search-url：完整结果页地址模板（__SGKW__ 占位），PHP 路由算好、JS 只替换关键词，
 * 避免前端硬编码 /search/ 路径在自定义路由下失效。
 */
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

$sgSearchHome = rtrim((string) $this->options->siteUrl, '/') . '/';
$sgSearchAllUrl = sg_search_page_url('__SGKW__');
?>
<dialog class="sg-search" id="sg-search" data-sg-search aria-label="站内搜索"
  data-sg-search-url="<?php echo sg_e($sgSearchAllUrl); ?>">
  <div class="sg-search-panel">
    <form class="sg-search-form" data-sg-search-form method="get" action="<?php echo sg_e($sgSearchHome); ?>" role="search">
      <?php echo sg_icon('search'); ?>
      <input class="sg-search-input" data-sg-search-input type="search" name="s" maxlength="40"
        placeholder="搜索文章与独立页…" autocomplete="off" spellcheck="false" enterkeyhint="search"
        role="combobox" aria-expanded="false" aria-controls="sg-search-list" aria-autocomplete="list" autofocus>
      <button class="sg-search-close" type="button" data-sg-search-close aria-label="关闭搜索">Esc</button>
    </form>
    <ul class="sg-search-list" id="sg-search-list" data-sg-search-list role="listbox" aria-label="搜索结果" hidden></ul>
    <p class="sg-search-status" data-sg-search-status role="status" aria-live="polite">输入关键词开始搜索</p>
    <div class="sg-search-foot">
      <span class="sg-search-keys" aria-hidden="true"><kbd>↑</kbd><kbd>↓</kbd>选择<kbd>Enter</kbd>打开<kbd>Esc</kbd>关闭</span>
      <a class="sg-search-all" data-sg-search-all href="#" hidden>查看全部结果<?php echo sg_icon_color('angle-right'); ?></a>
    </div>
  </div>
</dialog>