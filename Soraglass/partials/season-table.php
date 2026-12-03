<?php
/**
 * 岁候 · 对照表（2026-11-28 重设计：A 黄道条带 + D 部分减法）
 *
 * 主形态从「12 行宫表」改为黄道条带：一行 12 格、自春分（黄经 0°）起按黄道
 * 次序排开，每格 = 一宫 30°。这是页首轮盘的「摊平读法」——页首是圆、这里是带，
 * 两种读法共用同一句「一条黄道」的概念。
 *
 * 语义上仍是纯 HTML 表格（本页唯一的 SEO 依据，评审稿 §3.2）：
 *   · 视觉隐藏的 thead 提供十二列列头，读屏 / 搜索 / 无 JS 均得到完整文字；
 *   · 每格是一个真实链接；篇数用墨点表达，数值由 title / aria-label 承担；
 *   · 轴线四分点（春分 0° / 夏至 90° / 秋分 180° / 冬至 270°）与轮盘同源。
 *
 * 24 节气表保留 <details> 展开形态，做 D 的减法：
 *   行分隔改目录式点线、零篇退短横、行首编号 01–24（原编号只挂在宫表上，
 *   宫表改条带后编号移到这里，读起来仍是「一条黄道上的第几个刻度」）。
 */
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

$sgSTable = $GLOBALS['SG_SEASON']['table'] ?? ['gongs' => [], 'terms' => []];
?>
<section class="sg-season-table" aria-label="二十四节气与黄道十二宫对照表">
  <header class="sg-table-head">
    <h2 class="sg-table-title">对照表</h2>
    <p class="sg-table-note">宫界落在中气实日上，随年份浮动；篇数按发表日期统计。</p>
  </header>

  <?php /* A 黄道条带：轮盘摊平，春分在左。thead 读屏专用，视觉隐藏。 */ ?>
  <div class="sg-band-scroll">
    <table class="sg-band">
      <caption class="sg-sr-only">十二宫沿黄道的排列，自春分（黄经 0°）起</caption>
      <thead class="sg-sr-only">
        <tr>
          <?php foreach ($sgSTable['gongs'] as $sgRow) : ?>
          <th scope="col"><?php echo sg_e($sgRow['name'] . '宫：' . $sgRow['span'] . '，' . ((int) $sgRow['count']) . ' 篇'); ?></th>
          <?php endforeach; ?>
        </tr>
      </thead>
      <tbody>
        <tr>
          <?php foreach ($sgSTable['gongs'] as $sgRow) : ?>
          <?php
          $sgBandCls = [];
          if ($sgRow['selected']) {
              $sgBandCls[] = 'is-sel';
          }
          if (!empty($sgRow['now'])) {
              $sgBandCls[] = 'is-now';
          }
          $sgBandCount = (int) $sgRow['count'];
          /* 显示层去掉箭头两侧空格：格内空间紧，省出的字宽给宫名与节气名（aria/title 仍用带空格的原文） */
          $sgBandSpan = str_replace(' → ', '→', (string) $sgRow['span']);
          /* 篇数墨点：1 篇一枚实心，封顶 6 枚（再多一格也放不下，数值走 title/aria）；0 篇一枚空心 */
          $sgBandDots = $sgBandCount > 0
              ? str_repeat('<i></i>', min($sgBandCount, 6))
              : '<i class="is-zero"></i>';
          $sgBandSay = $sgBandCount === 0 ? '未落笔' : $sgBandCount . ' 篇';
          ?>
          <td<?php echo $sgBandCls ? ' class="' . implode(' ', $sgBandCls) . '"' : ''; ?>>
            <a class="sg-band-cell" href="<?php echo sg_e($sgRow['url']); ?>"
               title="<?php echo sg_e($sgRow['name'] . '宫 · ' . $sgRow['span'] . ' · ' . $sgBandSay); ?>"
               aria-label="<?php echo sg_e($sgRow['name'] . '宫，' . $sgRow['span'] . '，' . $sgBandSay); ?>">
              <b><?php echo sg_e($sgRow['name']); ?></b>
              <span class="sg-band-span"><?php echo sg_e($sgBandSpan); ?></span>
              <span class="sg-band-dots" aria-hidden="true"><?php echo $sgBandDots; ?></span>
            </a>
          </td>
          <?php endforeach; ?>
        </tr>
      </tbody>
    </table>
    <?php /* 黄经轴：与轮盘同一原点（春分 0°），四分点标节气名，space-between 恰好落在 0/⅓/⅔/末 */ ?>
    <div class="sg-band-axis" aria-hidden="true">
      <span>0° · 春分</span><span>90° · 夏至</span><span>180° · 秋分</span><span>270° · 冬至</span>
    </div>
  </div>

  <?php /* D 减法后的 24 节气表：点线行距、零篇短横、编号 01–24 */ ?>
  <details class="sg-table-more">
    <summary>展开 24 节气</summary>
    <table class="sg-table sg-table-term">
      <caption class="sg-sr-only">二十四节气及其所属宫</caption>
      <thead>
        <tr><th scope="col">节气</th><th scope="col">日期</th><th scope="col">黄经</th><th scope="col">宫</th><th scope="col">篇数</th><th scope="col"><span class="sg-sr-only">打开</span></th></tr>
      </thead>
      <tbody>
        <?php foreach ($sgSTable['terms'] as $sgRow) : ?>
        <tr<?php echo $sgRow['selected'] ? ' class="is-sel"' : ''; ?>>
          <th scope="row"><?php echo sg_e($sgRow['name']); ?></th>
          <td><?php echo sg_e($sgRow['startDate']); ?></td>
          <td class="is-num"><?php echo (int) $sgRow['lon']; ?>°</td>
          <td><?php echo sg_e($sgRow['gongName'] . '宫'); ?></td>
          <td class="is-num"><?php echo (int) $sgRow['count'] > 0 ? (int) $sgRow['count'] : ''; ?></td>
          <td class="is-link"><a href="<?php echo sg_e($sgRow['url']); ?>" aria-label="<?php echo sg_e('查看' . $sgRow['name'] . '的 15 天'); ?>">→</a></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </details>
</section>
