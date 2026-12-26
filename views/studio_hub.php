<?php
declare(strict_types=1);
/** @var array|null $user */
/** @var array $myGames */
/** @var array $templates */
/** @var string $csrf */
?>
<section class="section-block" data-testid="studio-hub-header">
  <div class="store-head-row">
    <h1 class="page-h1">开发工坊</h1>
    <div class="hub-top-actions">
      <?php if ($user !== null): ?>
        <form method="post" action="/studio/import-zip" enctype="multipart/form-data" class="inline-form" id="hub-zip-form" data-testid="import-zip-form">
          <input type="hidden" name="_token" value="<?= e($csrf) ?>">
          <label class="btn btn-tonal btn-sm file-trigger">
            <?= zg_icon('upload', 16) ?><span>导入 ZIP</span>
            <input type="file" name="zip" accept=".zip" id="hub-zip-input" hidden>
          </label>
        </form>
      <?php else: ?>
        <a class="btn btn-primary btn-sm" href="/auth/start?next=%2Fstudio">登录创作</a>
      <?php endif; ?>
    </div>
  </div>
</section>

<?php if ($user !== null): ?>
<section class="section-block" data-testid="my-projects-section">
  <div class="section-head">
    <h2 class="section-title">我的项目（<?= count($myGames) ?>）</h2>
  </div>
  <?php if ($myGames === []): ?>
    <div class="empty-card">
      <div class="empty-title">暂无项目</div>
    </div>
  <?php else: ?>
    <div class="project-list" data-testid="project-list">
      <?php foreach ($myGames as $mg): ?>
        <div class="project-row" data-testid="project-row" data-game-id="<?= (int) $mg['id'] ?>" data-status="<?= e($mg['status']) ?>">
          <div class="project-thumb" data-bg="<?= e($mg['cover_color']) ?>">
            <?php if (!empty($mg['cover_url'])): ?>
              <img src="<?= e($mg['cover_url']) ?>" alt="<?= e($mg['title']) ?>">
            <?php else: ?>
              <?= zg_icon($mg['engine_mode'] === '3d' ? 'cube' : 'layers', 22) ?>
            <?php endif; ?>
          </div>
          <div class="project-info">
            <div class="project-title-row">
              <a class="project-title" href="/studio/<?= (int) $mg['id'] ?>"><?= e($mg['title']) ?></a>
              <span class="badge badge-mode"><?= e(strtoupper($mg['engine_mode'])) ?></span>
              <span class="badge badge-status-<?= e($mg['status']) ?>"><?= e(ZG_STATUS_LABELS[$mg['status']] ?? $mg['status']) ?></span>
            </div>
            <div class="project-meta">
              <span>v<?= (int) $mg['version'] ?></span>
              <span>·</span>
              <span>▶ <?= (int) $mg['play_count'] ?></span>
              <?php if ((int) ($mg['rating_count'] ?? 0) > 0): ?>
                <span>·</span>
                <span class="metric-rating">★ <?= e(number_format((float) $mg['rating_avg'], 1)) ?> (<?= (int) $mg['rating_count'] ?>)</span>
              <?php endif; ?>
              <span>·</span>
              <span><?= e(fmt_time($mg['updated_at'])) ?></span>
            </div>
            <?php if ($mg['review_note'] !== ''): ?>
              <div class="review-note-box"><?= e($mg['review_note']) ?></div>
            <?php endif; ?>
          </div>
          <div class="project-actions">
            <a class="btn btn-primary btn-sm" href="/studio/<?= (int) $mg['id'] ?>">编辑</a>
            <a class="btn btn-tonal btn-sm" href="/play/<?= e($mg['slug']) ?>?preview=1">试玩</a>
            <a class="btn btn-outline btn-sm" href="/api/studio/games/<?= (int) $mg['id'] ?>/export">ZIP</a>
            <button type="button" class="btn btn-quiet-danger btn-sm" data-delete-game="<?= (int) $mg['id'] ?>" data-game-title="<?= e($mg['title']) ?>">删除</button>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
<?php endif; ?>

<section class="section-block" data-testid="templates-section">
  <div class="section-head">
    <h2 class="section-title">新建项目</h2>
  </div>
  <div class="template-grid">
    <?php foreach ($templates as $tpl): ?>
      <div class="template-card" data-testid="template-card" data-template-id="<?= e($tpl['id']) ?>">
        <div class="template-head">
          <span class="tpl-dot" data-bg="<?= e($tpl['cover_color']) ?>">
            <?= zg_icon($tpl['engine_mode'] === '3d' ? 'cube' : 'layers', 20) ?>
          </span>
          <div class="tpl-title-col">
            <div class="tpl-name"><?= e($tpl['name']) ?></div>
            <div class="tpl-meta"><?= e(strtoupper($tpl['engine_mode'])) ?> · <?= e(ZG_CATEGORIES[$tpl['category']] ?? $tpl['category']) ?></div>
          </div>
        </div>
        <?php if ($user !== null): ?>
          <form method="post" action="/studio/create" class="tpl-inline-form">
            <input type="hidden" name="_token" value="<?= e($csrf) ?>">
            <input type="hidden" name="template" value="<?= e($tpl['id']) ?>">
            <input type="text" name="title" maxlength="60" placeholder="项目名称" aria-label="项目名称">
            <button type="submit" class="btn btn-primary btn-sm">创建</button>
          </form>
        <?php else: ?>
          <a class="btn btn-tonal btn-sm" href="/auth/start?next=%2Fstudio">创建</a>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
</section>
