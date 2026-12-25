<?php
declare(strict_types=1);
/** @var array $game */
/** @var array $leaderboard */
/** @var array $comments */
/** @var bool $liked */
/** @var bool $canManage */
/** @var bool $isPreview */
/** @var array $runtimeConfig */
/** @var array|null $user */
/** @var bool $embedMode */
?>
<section class="play-layout">
  <div class="play-stage-card">
    <div class="play-stage-bar">
      <div class="stage-title-wrap">
        <span class="badge badge-mode"><?= e(strtoupper($game['engine_mode'])) ?></span>
        <h1 class="stage-title"><?= e($game['title']) ?></h1>
        <?php if ($isPreview || $game['status'] !== 'published'): ?>
          <span class="badge badge-warn">预览模式 · <?= e(ZG_STATUS_LABELS[$game['status']] ?? $game['status']) ?></span>
        <?php endif; ?>
      </div>
      <div class="stage-controls">
        <?php if ($game['engine_mode'] === '3d'): ?>
          <button type="button" class="btn btn-tonal btn-sm" id="play-cam-btn" title="切换视角 (快捷键 V)">
            <?= zg_icon('camera', 16) ?><span id="play-cam-label">第三人称</span>
          </button>
        <?php endif; ?>
        <button type="button" class="btn btn-tonal btn-sm" id="play-touch-toggle" title="显示或隐藏触控手柄">
          <?= zg_icon('gamepad', 16) ?><span>触控手柄</span>
        </button>
        <button type="button" class="btn btn-tonal btn-sm" id="play-mute-btn" title="静音切换">
          <?= zg_icon('volume', 16) ?><span id="play-mute-label">声音开</span>
        </button>
        <button type="button" class="btn btn-tonal btn-sm" id="play-reset-btn" title="重开本局">
          <?= zg_icon('refresh', 16) ?><span>重来</span>
        </button>
        <button type="button" class="btn btn-tonal btn-sm" id="play-fs-btn" title="全屏游玩">
          <?= zg_icon('expand', 16) ?><span>全屏</span>
        </button>
      </div>
    </div>

    <div class="viewport-wrap" id="play-viewport-wrap">
      <div class="viewport-canvas-host" id="play-canvas-host"></div>

      <div class="hud-overlay">
        <div class="hud-top-left">
          <div class="hud-pill">分数 <strong id="hud-score">0</strong></div>
          <div class="hud-pill">收集 <strong id="hud-coins">0</strong></div>
          <div class="hud-pill">用时 <strong id="hud-time">0.0s</strong></div>
        </div>
        <div class="hud-top-right">
          <span class="hud-pill" id="hud-hint"><?= $game['engine_mode'] === '3d' ? 'WASD 移动 · 空格跳跃 · 右键转视角 · V 切视角' : 'WASD / 方向键移动 · 空格跳跃' ?></span>
        </div>
      </div>

      <div class="game-dialog-overlay" id="game-dialog" hidden>
        <div class="game-dialog-card">
          <div class="game-dialog-text" id="game-dialog-text"></div>
          <button type="button" class="btn btn-primary btn-sm" id="game-dialog-close">继续</button>
        </div>
      </div>

      <div class="touch-controls" id="touch-controls" hidden>
        <div class="touch-pad-left">
          <div class="dpad-grid">
            <span></span>
            <button type="button" class="touch-btn" data-key="up" aria-label="上">▲</button>
            <span></span>
            <button type="button" class="touch-btn" data-key="left" aria-label="左">◀</button>
            <button type="button" class="touch-btn" data-key="down" aria-label="下">▼</button>
            <button type="button" class="touch-btn" data-key="right" aria-label="右">▶</button>
          </div>
        </div>
        <div class="touch-pad-right">
          <?php if ($game['engine_mode'] === '3d'): ?>
            <button type="button" class="touch-btn touch-cam" data-action="cam">视角</button>
          <?php endif; ?>
          <button type="button" class="touch-btn touch-jump" data-key="jump">跳跃</button>
        </div>
      </div>
    </div>

    <div class="play-meta-bar">
      <div class="play-author-info">
        <span class="meta-pill">作者：<?= e($game['author_name']) ?></span>
        <span class="meta-pill"><?= e(ZG_CATEGORIES[$game['category']] ?? $game['category']) ?></span>
        <span class="meta-pill"><?= e(ZG_CAMERA_MODES[$game['camera_mode']] ?? $game['camera_mode']) ?></span>
        <span class="meta-pill">游玩 <strong id="play-count-val"><?= (int) $game['play_count'] ?></strong></span>
      </div>
      <div class="play-action-btns">
        <button type="button" class="btn <?= $liked ? 'btn-primary' : 'btn-tonal' ?> btn-sm" id="play-like-btn" data-slug="<?= e($game['slug']) ?>">
          <?= zg_icon('heart', 16) ?><span id="play-like-count"><?= (int) $game['like_count'] ?></span>
        </button>
        <?php if ($canManage): ?>
          <a class="btn btn-outline btn-sm" href="/studio/<?= (int) $game['id'] ?>">
            <?= zg_icon('wrench', 16) ?><span>在编辑器中打开</span>
          </a>
        <?php endif; ?>
      </div>
    </div>
  </div>

<?php if (!$embedMode): ?>
  <div class="play-lower-grid">
    <div class="surface-card">
      <h2 class="card-title">作品说明</h2>
      <p class="body-text"><?= nl2br(e($game['description'] !== '' ? $game['description'] : $game['summary'])) ?></p>
      <?php if (trim((string) $game['tags']) !== ''): ?>
        <div class="tag-row">
          <?php foreach (array_filter(array_map('trim', explode(',', (string) $game['tags']))) as $t): ?>
            <a class="tag-pill" href="/?q=<?= rawurlencode($t) ?>">#<?= e($t) ?></a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <div class="divider"></div>
      <h2 class="card-title">玩家评论（<?= count($comments) ?>）</h2>
      <?php if ($user !== null): ?>
        <form class="comment-form" id="comment-form" data-slug="<?= e($game['slug']) ?>">
          <textarea name="body" id="comment-input" rows="2" maxlength="500" placeholder="写下你的游玩体验或给开发者的建议…" required></textarea>
          <div class="comment-form-foot">
            <button type="submit" class="btn btn-primary btn-sm">发表评论</button>
          </div>
        </form>
      <?php else: ?>
        <div class="inline-notice">
          <span>登录后即可点赞、发表评论并同步个人统一角色形象。</span>
          <a class="btn btn-tonal btn-sm" href="/auth/start?next=<?= rawurlencode('/play/' . $game['slug']) ?>">ZenlC 登录</a>
        </div>
      <?php endif; ?>

      <div class="comment-list" id="comment-list">
        <?php if ($comments === []): ?>
          <div class="muted-note" id="comment-empty">暂无评论，来留下第一条评价吧。</div>
        <?php else: ?>
          <?php foreach ($comments as $cm): ?>
            <div class="comment-item">
              <div class="comment-head">
                <strong><?= e($cm['author_name']) ?></strong>
                <span><?= e(fmt_time($cm['created_at'])) ?></span>
              </div>
              <div class="comment-body"><?= nl2br(e($cm['body'])) ?></div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>

    <aside class="surface-card">
      <div class="card-title-row">
        <h2 class="card-title"><?= zg_icon('trophy', 18) ?><span>云端排行榜</span></h2>
        <button type="button" class="btn btn-tonal btn-xs" id="lb-refresh-btn" data-slug="<?= e($game['slug']) ?>">刷新</button>
      </div>
      <div class="leaderboard-list" id="leaderboard-list">
        <?php if ($leaderboard === []): ?>
          <div class="muted-note">暂无成绩记录，通关或收集得分即可上榜。</div>
        <?php else: ?>
          <?php foreach ($leaderboard as $i => $row): ?>
            <div class="lb-row">
              <span class="lb-rank"><?= $i + 1 ?></span>
              <span class="lb-name"><?= e($row['player_name']) ?></span>
              <strong class="lb-score"><?= e((string) round((float) $row['score'], 1)) ?></strong>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>

      <div class="divider"></div>
      <h3 class="sub-title">统一角色形象</h3>
      <p class="muted-note">本游戏支持 ZenAvatar 统一角色，你可以自定义外观并在所有兼容游戏中沿用。</p>
      <a class="btn btn-tonal btn-sm btn-block" href="<?= $user !== null ? '/account' : '/auth/start?next=%2Faccount' ?>">自定义我的角色</a>
    </aside>
  </div>
<?php endif; ?>

  <textarea id="zg-play-config" hidden><?= e((string) json_encode($runtimeConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?></textarea>
</section>
