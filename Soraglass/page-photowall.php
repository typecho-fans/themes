<?php
/**
 * 光影画廊
 * @package custom
 * Natural-ratio album masonry; ?album= preserves shareable detail URLs.
 */
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

if (!defined('SG_ROOT')) { require_once __DIR__ . '/functions.php'; }
$this->need('header.php');
$sgCatalog = sg_gallery_catalog();
$sgAlbums = $sgCatalog['albums'];
$sgTotal = $sgCatalog['photoTotal'];
$sgOpenId = (string) ($_GET['album'] ?? '');
$sgOpenAlbum = $sgOpenId !== '' ? sg_gallery_album($sgOpenId) : null;
if (!$sgOpenAlbum) { $sgOpenId = ''; }
$sgDetails = $sgAlbums;
if ($sgOpenAlbum && !in_array($sgOpenId, array_column($sgAlbums, 'id'), true)) { $sgDetails[] = $sgOpenAlbum; }
$sgHead = ['title' => (string) $this->title, 'sub' => sg_page_sub($this, '在光里停留，在时间里收藏。'), 'center' => false, 'hidden' => $sgOpenId !== ''];
?>
<main id="sg-main" tabindex="-1" class="sg-main sg-main--wide sg-main--pad" data-sg-page="photowall" data-sg-gallery data-endpoint="<?php echo sg_e(\Typecho\Common::url('/action/sg-gallery', \Widget\Options::alloc()->index)); ?>" data-album-pages="<?php echo $sgCatalog['pages']; ?>">
  <?php sg_page_head($sgHead); ?>
  <div class="sg-gallery-list" data-sg-gallery-list <?php if ($sgOpenId !== '') echo 'hidden'; ?>>
    <?php if ($sgAlbums): ?>
    <div class="sg-curated-heading"><span>光影收藏</span><span><?php echo $sgCatalog['total']; ?> 本相册 · <?php echo $sgTotal; ?> 个瞬间</span></div>
    <div class="sg-curated-grid<?php echo count($sgAlbums) === 1 ? ' sg-curated-grid--one' : (count($sgAlbums) === 2 ? ' sg-curated-grid--two' : ''); ?>">
      <?php foreach ($sgAlbums as $i => $album):
        $featured = !empty($album['featured']);
        $coverWidth = $coverHeight = 0;
        foreach ($album['photos'] as $photo) {
          if ($photo['url'] === $album['cover'] && $photo['width'] > 0 && $photo['height'] > 0) {
            $coverWidth = $photo['width']; $coverHeight = $photo['height']; break;
          }
        }
      ?>
      <a class="sg-curated-album" href="?album=<?php echo sg_e($album['id']); ?>" data-sg-album="<?php echo sg_e($album['id']); ?>">
        <div class="sg-curated-image">
          <?php if ($album['coverThumb'] !== ''): ?><div class="sg-album-stack">
          <?php foreach ([1, 0] as $sgBack): ?><span class="sg-album-paper sg-album-paper--<?php echo $sgBack; ?>" aria-hidden="true"><img src="<?php echo sg_e(sg_lazy_src()); ?>" data-lazy-src="<?php echo sg_e($album['stack'][$sgBack] ?? $album['coverThumb']); ?>" alt="" decoding="async"></span><?php endforeach; ?>
          <div class="sg-album-front">
          <?php endif; ?>
          <?php if ($album['coverThumb'] !== ''): ?><img src="<?php echo sg_e(sg_lazy_src()); ?>" data-lazy-src="<?php echo sg_e($album['coverThumb']); ?>" alt="<?php echo sg_e($album['title']); ?>" decoding="async" <?php if ($coverWidth && $coverHeight) echo 'width="' . $coverWidth . '" height="' . $coverHeight . '"'; ?>><?php else: ?><span class="sg-curated-no-preview">原文件收藏</span><?php endif; ?>
          <?php if ($album['coverThumb'] !== ''): ?><span class="sg-album-open"><?php echo $album['count']; ?> 张照片 · 打开相册</span></div></div><?php endif; ?>
        </div>
        <div class="sg-curated-meta"><div><?php if ($featured): ?><span class="sg-curated-featured">精选相册</span><?php endif; ?><span class="sg-curated-date"><?php echo sg_e($album['date'] ?: '时间未标记'); ?></span><h2><?php echo sg_e($album['title']); ?></h2><?php if ($album['description'] !== ''): ?><p><?php echo sg_e($album['description']); ?></p><?php endif; ?></div><span class="sg-curated-count"><?php echo $album['count']; ?> 张 <span aria-hidden="true">↗</span></span></div>
      </a>
      <?php endforeach; ?>
    </div>
    <button type="button" class="sg-gallery-more" data-gallery-albums-more <?php if ($sgCatalog['pages'] <= 1) echo 'hidden'; ?>>加载更多相册</button>
    <?php else: ?>
    <div class="sg-glass sg-notfound"><span class="sg-notfound-code">空</span><h2>收藏即将开始</h2><p><?php echo isset($GLOBALS['SG_GALLERY_ERROR']) ? sg_e($GLOBALS['SG_GALLERY_ERROR']) : '这里会留给值得记住的瞬间。'; ?></p></div>
    <?php endif; ?>
  </div>
  <p class="sg-gallery-status" data-gallery-status role="status" aria-live="polite" hidden></p>
  <?php foreach ($sgDetails as $album): $sgPhotoPage = $album['id'] === $sgOpenId ? sg_gallery_photos($album['id']) : ['photos' => [], 'pages' => 1]; ?>
  <section class="sg-gallery-detail" data-sg-gallery-detail="<?php echo sg_e($album['id']); ?>" data-loaded="<?php echo $album['id'] === $sgOpenId ? '1' : '0'; ?>" data-photo-pages="<?php echo $sgPhotoPage['pages']; ?>" <?php if ($sgOpenId !== $album['id']) echo 'hidden'; ?>>
    <div class="sg-gallery-detail-head"><div class="sg-gallery-detail-top"><a class="sg-back" href="?" data-sg-gallery-back><?php echo sg_icon_color('arrow-left'); ?>返回画廊</a><span class="sg-gallery-detail-dot" aria-hidden="true"></span><span class="sg-gallery-detail-date"><?php echo sg_e($album['date']); ?></span></div><div class="sg-gallery-detail-row"><div class="sg-gallery-detail-title"><h1><?php echo sg_e($album['title']); ?></h1><?php if ($album['description'] !== ''): ?><p><?php echo sg_e($album['description']); ?></p><?php endif; ?></div><span class="sg-gallery-detail-count">共 <b><?php echo $album['count']; ?></b> 瞬间</span></div></div>
    <div class="sg-gallery-masonry" data-sg-photo-group>
      <?php foreach ($sgPhotoPage['photos'] as $photo): $cap = $photo['caption'] ?: $album['title']; ?>
      <a class="sg-photo<?php echo !$photo['preview'] ? ' sg-photo--file' : ''; ?>" href="<?php echo sg_e($photo['url']); ?>" <?php echo $photo['preview'] ? 'data-sg-photo' : 'target="_blank" rel="noopener noreferrer"'; ?>>
        <?php if ($photo['preview']): ?><img src="<?php echo sg_e(sg_lazy_src()); ?>" data-lazy-src="<?php echo sg_e($photo['thumb']); ?>" alt="<?php echo sg_e($cap); ?>" decoding="async" <?php if ($photo['width'] && $photo['height']) echo 'width="' . $photo['width'] . '" height="' . $photo['height'] . '"'; ?>><?php else: ?><span class="sg-photo-file-label">打开原文件 ↗</span><?php endif; ?>
        <span class="sg-photo-caption"><b><?php echo sg_e($cap); ?></b><?php if ($photo['date']): ?><time><?php echo sg_e($photo['date']); ?></time><?php endif; ?></span>
      </a>
      <?php endforeach; ?>
    </div>
    <button type="button" class="sg-gallery-more" data-gallery-photos-more <?php if ($sgPhotoPage['pages'] <= 1) echo 'hidden'; ?>>加载更多照片</button>
  </section>
  <?php endforeach; ?>
  <script type="application/json" data-gallery-catalog><?php echo json_encode($sgCatalog + ['openAlbum' => $sgOpenAlbum], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
</main>
<?php $this->need('footer.php'); ?>
