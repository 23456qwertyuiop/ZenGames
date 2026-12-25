<?php
declare(strict_types=1);
/** @var array $games */
/** @var array $newestGames */
/** @var string $q */
/** @var string $category */
/** @var string $mode */
/** @var string $sort */
/** @var array $stats */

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
    return $params === [] ? '/' : ('/?' . http_build_query($params));
};
?>
<section class="store-header">
  <div class="store-head-row">
    <div class="store-title-group">
      <h1 class="page-h1">游戏大厅</h1>
      <div class="stat-pills">
        <span class="meta-pill"><?= (int) $stats['games'] ?> 款作品</span>
        <span class="meta-pill"><?= (int) $stats['plays'] ?> 次游玩</span>
        <span class="meta-pill"><?= (int) $stats['creators'] ?> 位开发者</span>
      </div>
    </div>
    <div class="store-head-cta">
      <a class="btn btn-primary" href="/studio">
        <?= zg_icon('plus', 18) ?><span>创建游戏</span>
      </a>
    </div>
  </div>

  <form method="get" action="/" class="search-bar" role="search">
    <span class="search-ico"><?= zg_icon('search', 19) ?></span>
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="搜索游戏名称、标签、作者…" aria-label="搜索游戏">
    <?php if ($category !== 'all'): ?><input type="hidden" name="category" value="<?= e($category) ?>"><?php endif; ?>
    <?php if ($mode !== 'all'): ?><input type="hidden" name="mode" value="<?= e($mode) ?>"><?php endif; ?>
    <?php if ($sort !== 'hot'): ?><input type="hidden" name="sort" value="<?= e($sort) ?>"><?php endif; ?>
    <?php if ($q !== ''): ?>
      <a class="btn btn-outline btn-sm" href="<?= e($buildQuery(['q' => ''])) ?>">清空</a>
    <?php endif; ?>
    <button type="submit" class="btn btn-primary btn-sm">搜索</button>
  </form>

  <div class="filter-bar">
    <div class="filter-group" aria-label="排序方式">
      <?php foreach (['hot' => '最热门', 'newest' => '最新上架', 'featured' => '精选推荐', 'likes' => '最多点赞'] as $k => $label): ?>
        <a class="chip<?= $sort === $k ? ' is-active' : '' ?>" href="<?= e($buildQuery(['sort' => $k])) ?>"><?= e($label) ?></a>
      <?php endforeach; ?>
    </div>
    <div class="filter-group" aria-label="引擎维度">
      <?php foreach (['all' => '全部维度', '3d' => '3D 世界', '2d' => '2D 游戏'] as $k => $label): ?>
        <a class="chip<?= $mode === $k ? ' is-active' : '' ?>" href="<?= e($buildQuery(['mode' => $k])) ?>"><?= e($label) ?></a>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="category-strip" aria-label="游戏分类">
    <a class="cat-chip<?= $category === 'all' ? ' is-active' : '' ?>" href="<?= e($buildQuery(['category' => 'all'])) ?>">全部分类</a>
    <?php foreach (ZG_CATEGORIES as $ck => $clabel): ?>
      <a class="cat-chip<?= $category === $ck ? ' is-active' : '' ?>" href="<?= e($buildQuery(['category' => $ck])) ?>"><?= e($clabel) ?></a>
    <?php endforeach; ?>
  </div>
</section>

<section class="section-block">
  <div class="section-head">
    <h2 class="section-title">
      <?php if ($q !== ''): ?>
        搜索“<?= e($q) ?>”的结果（<?= count($games) ?>）
      <?php elseif ($category !== 'all'): ?>
        <?= e(ZG_CATEGORIES[$category] ?? $category) ?>
      <?php else: ?>
        <?= e(['hot' => '热门与全部游戏', 'newest' => '最新上架游戏', 'featured' => '编辑精选', 'likes' => '高赞作品'][$sort] ?? '全部游戏') ?>
      <?php endif; ?>
    </h2>
    <span class="section-sub"><?= count($games) ?> 款可玩</span>
  </div>

  <?php if ($games === []): ?>
    <div class="empty-card">
      <p>当前筛选条件下暂无已上架游戏。</p>
      <div class="empty-actions">
        <a class="btn btn-tonal" href="/">查看全部游戏</a>
        <a class="btn btn-primary" href="/studio">成为开发者发布新作</a>
      </div>
    </div>
  <?php else: ?>
    <div class="game-grid">
      <?php foreach ($games as $g): ?>
        <article class="game-card">
          <a class="game-cover-link" href="/play/<?= e($g['slug']) ?>">
            <div class="game-cover" data-bg="<?= e($g['cover_color']) ?>">
              <?php if (!empty($g['cover_url'])): ?>
                <img src="<?= e($g['cover_url']) ?>" alt="<?= e($g['title']) ?>" loading="lazy">
              <?php else: ?>
                <div class="game-cover-placeholder">
                  <?= zg_icon($g['engine_mode'] === '3d' ? 'cube' : 'layers', 38) ?>
                  <span class="cover-title-mark"><?= e($g['title']) ?></span>
                </div>
              <?php endif; ?>
              <div class="cover-badges">
                <span class="badge badge-mode"><?= e(strtoupper($g['engine_mode'])) ?></span>
                <?php if ((int) $g['is_featured'] === 1): ?>
                  <span class="badge badge-featured">精选</span>
                <?php endif; ?>
                <?php if ((int) $g['is_official'] === 1): ?>
                  <span class="badge badge-official">官方</span>
                <?php endif; ?>
              </div>
            </div>
          </a>
          <div class="game-card-body">
            <div class="game-card-top">
              <a class="game-title" href="/play/<?= e($g['slug']) ?>"><?= e($g['title']) ?></a>
              <span class="cat-tag"><?= e(ZG_CATEGORIES[$g['category']] ?? $g['category']) ?></span>
            </div>
            <p class="game-summary"><?= e($g['summary'] !== '' ? $g['summary'] : '打开即玩，支持统一角色体验。') ?></p>
            <div class="game-card-foot">
              <span class="game-author"><?= e($g['author_name']) ?></span>
              <div class="game-metrics">
                <span title="游玩次数"><?= zg_icon('play', 14) ?><?= (int) $g['play_count'] ?></span>
                <span title="点赞数"><?= zg_icon('heart', 14) ?><?= (int) $g['like_count'] ?></span>
              </div>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<?php if ($q === '' && $category === 'all' && $mode === 'all' && $sort === 'hot' && $newestGames !== []): ?>
<section class="section-block">
  <div class="section-head">
    <h2 class="section-title">最新上架</h2>
    <a class="text-link" href="/?sort=newest">查看全部最新</a>
  </div>
  <div class="compact-grid">
    <?php foreach ($newestGames as $ng): ?>
      <a class="compact-card" href="/play/<?= e($ng['slug']) ?>">
        <div class="compact-thumb" data-bg="<?= e($ng['cover_color']) ?>">
          <?php if (!empty($ng['cover_url'])): ?>
            <img src="<?= e($ng['cover_url']) ?>" alt="<?= e($ng['title']) ?>" loading="lazy">
          <?php else: ?>
            <?= zg_icon($ng['engine_mode'] === '3d' ? 'cube' : 'layers', 24) ?>
          <?php endif; ?>
        </div>
        <div class="compact-meta">
          <div class="compact-title"><?= e($ng['title']) ?></div>
          <div class="compact-sub">
            <span><?= e(strtoupper($ng['engine_mode'])) ?></span>
            <span>·</span>
            <span><?= e(ZG_CATEGORIES[$ng['category']] ?? $ng['category']) ?></span>
            <span>·</span>
            <span><?= e($ng['author_name']) ?></span>
          </div>
        </div>
        <span class="btn btn-tonal btn-xs">游玩</span>
      </a>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>
