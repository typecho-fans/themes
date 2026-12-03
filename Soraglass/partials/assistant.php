<?php
/**
 * AI 助手面板（2026-11-29 第一百二十三轮）。
 *
 * 形态对齐 partials/search.php：原生 <dialog> + showModal()，焦点圈定 / Esc /
 * 焦点归还交给平台。差异只有两点：
 *   1. 面板是靠右下停靠的卡片（不是居中），与右侧竖排按钮组的视觉重量衔接；
 *   2. 节点挂在 footer.php（#sg-main 之外），PJAX 换页不替换 —— 对话与滚动位置跨页保留。
 *
 * data-sg-ai-url：同源端点（?sg-assistant=chat）。线上 rewrite 未开也成立，
 * 因为请求落在站点根 index.php 上，由 functions.php 的 themeInit 分发。
 * data-sg-ai-cid：当前文章/独立页 id，用于「就这篇提问」；首页与归档为 0。
 * data-sg-ai-left：服务端算好的今日剩余次数（首屏快照，之后由 SSE meta 刷新）。
 */
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

if (!sg_assistant_enabled()) {
    return;
}
$sgAiCid = 0;
if ($this->is('post') || $this->is('page')) {
    $sgAiCid = (int) $this->cid;
}
$sgAiUrl = sg_page_url('') . '?sg-assistant=chat';
$sgAiLeft = sg_assistant_left();
?>
<dialog class="sg-assistant" id="sg-assistant" data-sg-assistant aria-label="AI 助手"
  data-sg-ai-url="<?php echo sg_e($sgAiUrl); ?>"
  data-sg-ai-cid="<?php echo (int) $sgAiCid; ?>"
  data-sg-ai-quota="<?php echo (int) $sgAiLeft; ?>">
  <div class="sg-assistant-panel">
    <header class="sg-assistant-head">
      <span class="sg-assistant-mark" aria-hidden="true"><?php echo sg_icon('sparkles'); ?></span>
      <span class="sg-assistant-title">空璃问答</span>
      <span class="sg-assistant-left" data-sg-ai-left>今日剩余 <?php echo (int) $sgAiLeft; ?> 次</span>
      <button class="sg-assistant-clear" type="button" data-sg-ai-clear>清空</button>
      <button class="sg-assistant-close" type="button" data-sg-ai-close aria-label="关闭助手">Esc</button>
    </header>

    <div class="sg-assistant-log" data-sg-ai-log role="log" aria-live="polite"></div>

    <p class="sg-assistant-status" data-sg-ai-status role="status" aria-live="polite"></p>

    <form class="sg-assistant-form" data-sg-ai-form>
      <textarea class="sg-assistant-input" data-sg-ai-input rows="1" maxlength="500"
        placeholder="问问本站的文章、项目或页面…" enterkeyhint="send" spellcheck="false"
        aria-label="输入问题"></textarea>
      <button class="sg-assistant-send" type="submit" data-sg-ai-send>发送</button>
      <button class="sg-assistant-stop" type="button" data-sg-ai-stop hidden>停止</button>
    </form>

    <p class="sg-assistant-tip">回答仅依据站内内容生成，可能不完整；引用标题可点开原文。</p>
  </div>
</dialog>
