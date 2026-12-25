<?php
declare(strict_types=1);
/** @var array|null $user */
/** @var array $myGames */
/** @var array $templates */
/** @var string $csrf */
?>
<section class="section-block">
  <div class="store-head-row">
    <div>
      <h1 class="page-h1">开发者工坊</h1>
      <p class="muted-note">支持 3D（Three.js + GLB 模型）与 2D 双模式可视化开发、内置开发者云数据库与 ZIP 包导入导出。提交审核通过后即可上架首页。</p>
    </div>
    <?php if ($user === null): ?>
      <a class="btn btn-primary" href="/auth/start?next=%2Fstudio">使用 ZenlC 登录开始创作</a>
    <?php endif; ?>
  </div>
</section>

<section class="section-block">
  <div class="section-head">
    <h2 class="section-title">选择模板快速新建</h2>
    <span class="section-sub">开箱即用的 2D / 3D 工程</span>
  </div>
  <div class="template-grid">
    <?php foreach ($templates as $tpl): ?>
      <div class="template-card">
        <div class="template-head">
          <span class="tpl-dot" data-bg="<?= e($tpl['cover_color']) ?>">
            <?= zg_icon($tpl['engine_mode'] === '3d' ? 'cube' : 'layers', 20) ?>
          </span>
          <div>
            <div class="tpl-name"><?= e($tpl['name']) ?></div>
            <div class="tpl-meta"><?= e(strtoupper($tpl['engine_mode'])) ?> · <?= e(ZG_CATEGORIES[$tpl['category']] ?? $tpl['category']) ?></div>
          </div>
        </div>
        <p class="tpl-summary"><?= e($tpl['summary']) ?></p>
        <?php if ($user !== null): ?>
          <form method="post" action="/studio/create" class="tpl-form">
            <input type="hidden" name="_token" value="<?= e($csrf) ?>">
            <input type="hidden" name="template" value="<?= e($tpl['id']) ?>">
            <input type="text" name="title" maxlength="60" placeholder="输入游戏名称（可留空自动命名）">
            <button type="submit" class="btn btn-primary btn-sm">创建并打开编辑器</button>
          </form>
        <?php else: ?>
          <a class="btn btn-tonal btn-sm" href="/auth/start?next=%2Fstudio">登录后创建</a>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<section class="section-block two-col-cards">
  <div class="surface-card">
    <h2 class="card-title"><?= zg_icon('upload', 18) ?><span>导入 .zip 游戏包</span></h2>
    <p class="muted-note">支持导入从 ZenGames 导出的 <code>.zengame.zip</code> 或标准 <code>.zip</code> 游戏包（含 <code>manifest.json</code>、<code>scene.json</code>、<code>assets/</code> 与初始 <code>db_seed.json</code>）。</p>
    <?php if ($user !== null): ?>
      <form method="post" action="/studio/import-zip" enctype="multipart/form-data" class="stack-form">
        <input type="hidden" name="_token" value="<?= e($csrf) ?>">
        <input type="file" name="zip" accept=".zip" required>
        <button type="submit" class="btn btn-primary btn-sm">上传并导入到我的项目</button>
      </form>
    <?php else: ?>
      <a class="btn btn-tonal btn-sm" href="/auth/start?next=%2Fstudio">登录后导入 ZIP</a>
    <?php endif; ?>
  </div>

  <div class="surface-card">
    <h2 class="card-title"><?= zg_icon('database', 18) ?><span>内置开发者云服务（ZenDB）</span></h2>
    <ul class="clean-list">
      <li><strong>KV 云存档</strong>：每个游戏独立隔离，支持全局配置与玩家个人存档读写。</li>
      <li><strong>集合文档表</strong>：结构化 JSON 集合存储，可在编辑器内可视化增删改查。</li>
      <li><strong>云端排行榜</strong>：内置高分排序与防回退写入，一行 ZenScript 即可调用。</li>
      <li><strong>专属 API Key</strong>：每个项目自动签发 <code>zgk_</code> 密钥与独立配额。</li>
    </ul>
  </div>
</section>

<?php if ($user !== null): ?>
<section class="section-block">
  <div class="section-head">
    <h2 class="section-title">我的游戏项目（<?= count($myGames) ?>）</h2>
  </div>
  <?php if ($myGames === []): ?>
    <div class="empty-card">
      <p>你还没有创建游戏，从上方选择一个 3D 或 2D 模板立即开始吧。</p>
    </div>
  <?php else: ?>
    <div class="project-list">
      <?php foreach ($myGames as $mg): ?>
        <div class="project-row">
          <div class="project-thumb" data-bg="<?= e($mg['cover_color']) ?>">
            <?php if (!empty($mg['cover_url'])): ?>
              <img src="<?= e($mg['cover_url']) ?>" alt="<?= e($mg['title']) ?>">
            <?php else: ?>
              <?= zg_icon($mg['engine_mode'] === '3d' ? 'cube' : 'layers', 24) ?>
            <?php endif; ?>
          </div>
          <div class="project-info">
            <div class="project-title-row">
              <a class="project-title" href="/studio/<?= (int) $mg['id'] ?>"><?= e($mg['title']) ?></a>
              <span class="badge badge-mode"><?= e(strtoupper($mg['engine_mode'])) ?></span>
              <span class="badge badge-status-<?= e($mg['status']) ?>"><?= e(ZG_STATUS_LABELS[$mg['status']] ?? $mg['status']) ?></span>
            </div>
            <div class="project-meta">
              <span>分类：<?= e(ZG_CATEGORIES[$mg['category']] ?? $mg['category']) ?></span>
              <span>·</span>
              <span>版本 v<?= (int) $mg['version'] ?></span>
              <span>·</span>
              <span>游玩 <?= (int) $mg['play_count'] ?></span>
              <span>·</span>
              <span>更新于 <?= e(fmt_time($mg['updated_at'])) ?></span>
            </div>
            <?php if ($mg['review_note'] !== ''): ?>
              <div class="review-note-box">审核反馈：<?= e($mg['review_note']) ?></div>
            <?php endif; ?>
          </div>
          <div class="project-actions">
            <a class="btn btn-primary btn-sm" href="/studio/<?= (int) $mg['id'] ?>">进入编辑器</a>
            <a class="btn btn-tonal btn-sm" href="/play/<?= e($mg['slug']) ?>?preview=1">试玩预览</a>
            <a class="btn btn-outline btn-sm" href="/api/studio/games/<?= (int) $mg['id'] ?>/export">导出 ZIP</a>
            <button type="button" class="btn btn-quiet-danger btn-sm" data-delete-game="<?= (int) $mg['id'] ?>" data-game-title="<?= e($mg['title']) ?>">删除</button>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
<?php endif; ?>
