<?php
/** 文章页目录：竖轨 + 滚动高亮 + 阅读百分比；移动端由 article.ts 挂浮动开关。 */
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

?>
<section class="sg-glass sg-toc" data-sg-toc hidden>
  <header class="sg-toc-head">
    <h3 class="sg-side-title"><?php echo sg_icon_color('book-open'); ?>目录</h3>
    <span class="sg-toc-percent" data-sg-toc-percent>0%</span>
  </header>
  <span class="sg-toc-rail" aria-hidden="true"></span>
  <div class="sg-toc-list-wrap" data-sg-toc-list></div>
</section>
