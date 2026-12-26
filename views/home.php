<?php
declare(strict_types=1);
/** @var array $games */
/** @var array $newestGames */
/** @var string $q */
/** @var string $category */
/** @var string $mode */
/** @var string $sort */

$buildQuery = static function (array $override) use ($q, $category, $mode, $sort): string {
    $params = array_merge([
        'q' => $q,
        'category' => $category,
        'mode' => $mode,
        'sort' => $sort,
    ], $override);
    foreach ($params as $k => $v) {
        if ($v === '' || ($k === 'category' && $v === 'all') || ($k === 'mode' && $v === 'all') || ($k === 'sort' && $v === 'hot')) {
            unset($params[$k]);
        }
    }
    return $params === [] ? '/arcade' : ('/arcade?' . http_build_query($params));
};
?>
<section class="store-controls" data-testid="store-controls">
  <div class="store-search-row">
    <form method="get" action="/arcade" class="search-bar" role="search" data-testid="search-form">
      <span class="search-ico"><?= zg_icon('search', 18) ?></span>
      <input type="search" name="q" value="<?= e($q) ?>" placeholder="搜索游戏" aria-label="搜索游戏" data-testid="search-input">
      <?php if ($category !== 'all'): ?><input type="hidden" name="category" value="<?= e($category) ?>"><?php endif; ?>
      <?php if ($mode !== 'all'): ?><input type="hidden" name="mode" value="<?= e($mode) ?>"><?php endif; ?>
      <?php if ($sort !== 'hot'): ?><input type="hidden" name="sort" value="<?= e($sort) ?>"><?php endif; ?>
      <?php if ($q !== ''): ?>
        <a class="btn btn-outline btn-sm" href="<?= e($buildQuery(['q' => ''])) ?>">清空</a>
      <?php endif; ?>
      <button type="submit" class="btn btn-primary btn-sm">搜索</button>
    </form>
    <a class="btn btn-primary" href="/studio" data-testid="create-game-cta">
      <?= zg_icon('plus', 18) ?><span>创建游戏</span>
    </a>
  </div>

  <div class="filter-rail" aria-label="筛选">
    <div class="seg-group" role="group" aria-label="排序">
      <?php foreach (['hot' => '热门', 'rating' => '评分', 'newest' => '最新', 'likes' => '点赞'] as $k => $label): ?>
        <a class="seg-btn<?= $sort === $k ? ' is-active' : '' ?>" href="<?= e($buildQuery(['sort' => $k])) ?>"><?= e($label) ?></a>
      <?php endforeach; ?>
    </div>

    <div class="seg-group" role="group" aria-label="维度">
      <?php foreach (['all' => '全部', '3d' => '3D', '2d' => '2D'] as $k => $label): ?>
        <a class="seg-btn<?= $mode === $k ? ' is-active' : '' ?>" href="<?= e($buildQuery(['mode' => $k])) ?>"><?= e($label) ?></a>
      <?php endforeach; ?>
    </div>

    <div class="category-strip" role="group" aria-label="分类">
      <a class="cat-chip<?= $category === 'all' ? ' is-active' : '' ?>" href="<?= e($buildQuery(['category' => 'all'])) ?>">全部分类</a>
      <?php foreach (ZG_CATEGORIES as $ck => $clabel): ?>
        <a class="cat-chip<?= $category === $ck ? ' is-active' : '' ?>" href="<?= e($buildQuery(['category' => $ck])) ?>"><?= e($clabel) ?></a>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="section-block" data-testid="game-grid-section">
  <?php if ($games === []): ?>
    <div class="empty-card">
      <div class="empty-title"><?= ($q !== '' || $category !== 'all' || $mode !== 'all') ? '暂无匹配作品' : '暂无自制作品' ?></div>
      <div class="empty-actions">
        <?php if ($q !== '' || $category !== 'all' || $mode !== 'all'): ?>
          <a class="btn btn-tonal btn-sm" href="/arcade">全部作品</a>
        <?php endif; ?>
        <a class="btn btn-primary btn-sm" href="/studio">创建游戏</a>
      </div>
    </div>
  <?php else: ?>
    <div class="game-grid" data-testid="game-grid">
      <?php foreach ($games as $g): ?>
        <a class="game-card" href="/play/<?= e($g['slug']) ?>" data-testid="game-card" data-game-slug="<?= e($g['slug']) ?>" data-engine="<?= e($g['engine_mode']) ?>">
          <div class="game-cover" data-bg="<?= e($g['cover_color']) ?>">
            <?php if (!empty($g['cover_url'])): ?>
              <img src="<?= e($g['cover_url']) ?>" alt="<?= e($g['title']) ?>" loading="lazy">
            <?php else: ?>
              <div class="game-cover-placeholder">
                <?= zg_icon($g['engine_mode'] === '3d' ? 'cube' : 'layers', 38) ?>
              </div>
            <?php endif; ?>
            <span class="cover-dim-pill"><?= e(strtoupper($g['engine_mode'])) ?></span>
          </div>
          <div class="game-card-body">
            <div class="game-title"><?= e($g['title']) ?></div>
            <div class="game-card-foot">
              <span class="game-author"><?= e($g['author_name']) ?></span>
              <span class="game-metrics">
                <?php if ((int) ($g['online_count'] ?? 0) > 0): ?>
                  <span class="metric-online"><span class="live-dot"></span><?= (int) $g['online_count'] ?></span>
                <?php endif; ?>
                <?php if ((int) ($g['rating_count'] ?? 0) > 0): ?>
                  <span class="metric-rating"><?= zg_icon('star_filled', 13) ?><?= e(number_format((float) $g['rating_avg'], 1)) ?></span>
                <?php endif; ?>
                <span><?= zg_icon('play', 13) ?><?= (int) $g['play_count'] ?></span>
                <span><?= zg_icon('heart', 13) ?><?= (int) $g['like_count'] ?></span>
              </span>
            </div>
          </div>
        </a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<?php if ($q === '' && $category === 'all' && $mode === 'all' && $sort === 'hot' && $newestGames !== []): ?>
<section class="section-block" data-testid="newest-section">
  <div class="section-head">
    <h2 class="section-title">最新上架</h2>
    <a class="text-link" href="/arcade?sort=newest">全部</a>
  </div>
  <div class="compact-grid">
    <?php foreach ($newestGames as $ng): ?>
      <a class="compact-card" href="/play/<?= e($ng['slug']) ?>" data-game-slug="<?= e($ng['slug']) ?>">
        <div class="compact-thumb" data-bg="<?= e($ng['cover_color']) ?>">
          <?php if (!empty($ng['cover_url'])): ?>
            <img src="<?= e($ng['cover_url']) ?>" alt="<?= e($ng['title']) ?>" loading="lazy">
          <?php else: ?>
            <?= zg_icon($ng['engine_mode'] === '3d' ? 'cube' : 'layers', 22) ?>
          <?php endif; ?>
        </div>
        <div class="compact-meta">
          <div class="compact-title"><?= e($ng['title']) ?></div>
          <div class="compact-sub"><?= e(strtoupper($ng['engine_mode'])) ?> · <?= e($ng['author_name']) ?></div>
        </div>
        <?= zg_icon('play', 16) ?>
      </a>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>
