<?php
declare(strict_types=1);
/** @var array $game */
/** @var array $leaderboard */
/** @var array $comments */
/** @var bool $liked */
/** @var array $rating */
/** @var bool $canManage */
/** @var bool $isPreview */
/** @var array $runtimeConfig */
/** @var array|null $user */
/** @var bool $embedMode */
$av = $user !== null ? $user['avatar'] : default_avatar();
?>
<section class="play-layout" data-testid="play-page" data-game-slug="<?= e($game['slug']) ?>" data-engine="<?= e($game['engine_mode']) ?>">
  <div class="play-stage-card">
    <div class="play-stage-bar">
      <div class="stage-title-wrap">
        <span class="badge badge-mode"><?= e(strtoupper($game['engine_mode'])) ?></span>
        <h1 class="stage-title"><?= e($game['title']) ?></h1>
        <?php if ($isPreview || $game['status'] !== 'published'): ?>
          <span class="badge badge-status-<?= e($game['status']) ?>"><?= e(ZG_STATUS_LABELS[$game['status']] ?? $game['status']) ?></span>
        <?php endif; ?>
      </div>
      <div class="stage-controls">
        <?php if (!empty($mpEnabled)): ?>
          <button type="button" class="btn btn-tonal btn-sm" id="mp-toggle-btn" data-testid="mp-toggle-btn">
            <span class="live-dot" id="mp-live-dot" hidden></span>
            <span id="mp-toggle-label">联机</span>
          </button>
        <?php endif; ?>
        <?php if ($game['engine_mode'] === '3d'): ?>
          <button type="button" class="btn btn-tonal btn-sm" id="play-cam-btn" data-testid="cam-switch-btn" aria-label="切换视角">
            <?= zg_icon('camera', 16) ?><span id="play-cam-label">第三人称</span>
          </button>
        <?php endif; ?>
        <button type="button" class="btn btn-tonal btn-sm" id="play-touch-toggle" data-testid="touch-toggle-btn" aria-label="触控手柄">
          <?= zg_icon('gamepad', 16) ?><span>手柄</span>
        </button>
        <button type="button" class="btn btn-tonal btn-sm" id="play-mute-btn" data-testid="mute-btn" aria-label="音效">
          <?= zg_icon('volume', 16) ?><span id="play-mute-label">声音</span>
        </button>
        <button type="button" class="btn btn-tonal btn-sm" id="play-reset-btn" data-testid="reset-btn" aria-label="重开">
          <?= zg_icon('refresh', 16) ?><span>重来</span>
        </button>
        <button type="button" class="btn btn-tonal btn-sm" id="play-fs-btn" data-testid="fullscreen-btn" aria-label="全屏">
          <?= zg_icon('expand', 16) ?><span>全屏</span>
        </button>
      </div>
    </div>

    <div class="viewport-wrap" id="play-viewport-wrap" data-testid="play-viewport">
      <div class="viewport-canvas-host" id="play-canvas-host"></div>

      <div class="hud-overlay">
        <div class="hud-top-left">
          <div class="hud-pill" data-testid="hud-score-pill">分数 <strong id="hud-score">0</strong></div>
          <div class="hud-pill" data-testid="hud-coins-pill">收集 <strong id="hud-coins">0</strong></div>
          <div class="hud-pill" data-testid="hud-time-pill"><strong id="hud-time">0.0s</strong></div>
        </div>
        <div class="hud-top-right">
          <div class="hud-pill hud-mp-pill" id="hud-mp-pill" hidden>
            <span class="live-dot"></span>
            <span id="hud-mp-room">—</span>
          </div>
          <button type="button" class="btn btn-tonal btn-xs hud-exit-fs" id="hud-exit-fs-btn" hidden>退出全屏</button>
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
          <div class="joy-base" id="joy-base" data-testid="virtual-joystick" aria-label="虚拟摇杆">
            <div class="joy-ring"></div>
            <div class="joy-knob" id="joy-knob"></div>
          </div>
        </div>
        <div class="touch-pad-right">
          <?php if ($game['engine_mode'] === '3d'): ?>
            <button type="button" class="touch-btn touch-cam" data-action="cam">视角</button>
            <button type="button" class="touch-btn touch-roll" data-key="roll">翻滚</button>
          <?php endif; ?>
          <button type="button" class="touch-btn touch-jump" data-key="jump">跳</button>
        </div>
      </div>
    </div>

    <?php if (!empty($mpEnabled)): ?>
    <div class="mp-panel" id="mp-panel" data-testid="mp-panel" hidden>
      <div id="mp-lobby-view" class="mp-lobby-view">
        <div class="mp-lobby-actions">
          <button type="button" class="btn btn-primary btn-sm" id="mp-quick-join-btn" data-testid="mp-quick-join">快速匹配</button>
          <button type="button" class="btn btn-tonal btn-sm" id="mp-create-private-btn" data-testid="mp-create-private">创建私密房</button>
          <form class="mp-code-form" id="mp-code-form">
            <input type="text" id="mp-code-input" maxlength="8" placeholder="房间码" aria-label="房间码">
            <button type="submit" class="btn btn-outline btn-sm">加入</button>
          </form>
          <button type="button" class="btn btn-tonal btn-sm" id="mp-refresh-rooms-btn">刷新</button>
        </div>
        <div class="mp-rooms-list" id="mp-rooms-list" data-testid="mp-rooms-list"></div>
      </div>

      <div id="mp-active-view" class="mp-active-view" hidden>
        <div class="mp-active-head">
          <div class="mp-room-meta">
            <span class="live-dot"></span>
            <strong id="mp-room-name">房间</strong>
            <code id="mp-room-code">—</code>
            <span id="mp-room-count" class="muted-inline">1/16</span>
          </div>
          <div class="mp-active-actions">
            <button type="button" class="btn btn-tonal btn-xs" id="mp-copy-invite-btn" data-testid="mp-copy-invite">复制邀请链接</button>
            <button type="button" class="btn btn-quiet-danger btn-xs" id="mp-leave-btn" data-testid="mp-leave">断开</button>
          </div>
        </div>
        <div class="mp-active-grid">
          <div class="mp-roster" id="mp-roster" data-testid="mp-roster"></div>
          <?php if (!empty($mpChat)): ?>
          <div class="mp-chat-box">
            <div class="mp-chat-log" id="mp-chat-log" data-testid="mp-chat-log"></div>
            <form class="mp-chat-form" id="mp-chat-form" data-testid="mp-chat-form">
              <input type="text" id="mp-chat-input" maxlength="200" placeholder="房间消息" aria-label="房间聊天" autocomplete="off">
              <button type="submit" class="btn btn-primary btn-xs">发送</button>
            </form>
          </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
    <?php endif; ?>

    <div class="play-meta-bar">
      <div class="play-stat-line">
        <strong><?= e($game['author_name']) ?></strong>
        <span class="sep">·</span>
        <span><?= e(ZG_CATEGORIES[$game['category']] ?? $game['category']) ?></span>
        <span class="sep">·</span>
        <span>游玩 <strong id="play-count-val"><?= (int) $game['play_count'] ?></strong></span>
        <span class="sep" id="play-wk-sep"<?= (int) ($rating['weekly_rating_count'] ?? 0) > 0 ? '' : ' hidden' ?>>·</span>
        <span id="play-wk-stat"<?= (int) ($rating['weekly_rating_count'] ?? 0) > 0 ? '' : ' hidden' ?>>近7天 <strong id="play-wk-val" class="<?= ((int) ($rating['weekly_rating_count'] ?? 0) > 0 && (float) ($rating['weekly_rating_avg'] ?? 0) < 2.0) ? 'rating-low' : 'rating-val' ?>"><?= e(number_format((float) ($rating['weekly_rating_avg'] ?? 0), 1)) ?>★</strong></span>
      </div>
      <div class="play-action-btns">
        <?php if ($game['status'] === 'published'): ?>
          <div class="rate-box" id="play-rate-box"
               data-slug="<?= e($game['slug']) ?>"
               data-user-stars="<?= (int) ($rating['user_stars'] ?? 0) ?>"
               data-avg="<?= e((string) ($rating['rating_avg'] ?? 0)) ?>"
               data-count="<?= (int) ($rating['rating_count'] ?? 0) ?>"
               data-testid="rate-box">
            <div class="rate-stars" role="group" aria-label="给游戏打分">
              <?php for ($s = 1; $s <= 5; $s++): ?>
                <button type="button"
                        class="rate-star-btn<?= $s <= (int) ($rating['user_stars'] ?? 0) ? ' is-filled' : '' ?>"
                        data-rate-star="<?= $s ?>"
                        data-testid="rate-star-<?= $s ?>"
                        aria-label="<?= $s ?> 星"><?= zg_icon('star', 16) ?></button>
              <?php endfor; ?>
            </div>
            <span class="rate-score" id="play-rate-summary" data-testid="rate-summary"><?= (int) ($rating['rating_count'] ?? 0) > 0 ? (e(number_format((float) $rating['rating_avg'], 1)) . ' (' . (int) $rating['rating_count'] . ')') : '未评分' ?></span>
          </div>
        <?php endif; ?>
        <button type="button" class="btn <?= $liked ? 'btn-primary' : 'btn-tonal' ?> btn-sm" id="play-like-btn" data-slug="<?= e($game['slug']) ?>" data-testid="like-btn">
          <?= zg_icon('heart', 16) ?><span id="play-like-count"><?= (int) $game['like_count'] ?></span>
        </button>
        <?php if ($canManage): ?>
          <a class="btn btn-outline btn-sm" href="/studio/<?= (int) $game['id'] ?>" data-testid="edit-in-studio-btn">
            <?= zg_icon('wrench', 16) ?><span>编辑</span>
          </a>
        <?php endif; ?>
      </div>
    </div>
  </div>

<?php if (!$embedMode): ?>
  <div class="play-lower-grid">
    <div class="surface-card">
      <?php $desc = trim((string) ($game['description'] !== '' ? $game['description'] : $game['summary'])); ?>
      <?php if ($desc !== ''): ?>
        <h2 class="card-title">简介</h2>
        <p class="body-text"><?= nl2br(e($desc)) ?></p>
        <div class="divider"></div>
      <?php endif; ?>

      <div class="card-title-row">
        <h2 class="card-title">评论（<?= count($comments) ?>）</h2>
        <?php if ($user === null): ?>
          <a class="btn btn-tonal btn-xs" href="/auth/start?next=<?= rawurlencode('/play/' . $game['slug']) ?>">登录评论</a>
        <?php endif; ?>
      </div>

      <?php if ($user !== null): ?>
        <form class="comment-form" id="comment-form" data-slug="<?= e($game['slug']) ?>" data-testid="comment-form">
          <textarea name="body" id="comment-input" rows="2" maxlength="500" placeholder="写评论" aria-label="评论内容" required></textarea>
          <div class="comment-form-foot">
            <button type="submit" class="btn btn-primary btn-sm">发布</button>
          </div>
        </form>
      <?php endif; ?>

      <div class="comment-list" id="comment-list" data-testid="comment-list">
        <?php if ($comments === []): ?>
          <div class="empty-inline" id="comment-empty">暂无评论</div>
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

    <aside class="play-side-col">
      <div class="surface-card">
        <div class="card-title-row">
          <h2 class="card-title"><?= zg_icon('trophy', 18) ?><span>排行榜</span></h2>
          <button type="button" class="btn btn-tonal btn-xs" id="lb-refresh-btn" data-slug="<?= e($game['slug']) ?>">刷新</button>
        </div>
        <div class="leaderboard-list" id="leaderboard-list" data-testid="leaderboard-list">
          <?php if ($leaderboard === []): ?>
            <div class="empty-inline">暂无记录</div>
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
      </div>

      <a class="surface-card avatar-mini-card" href="<?= $user !== null ? '/account' : '/auth/start?next=%2Faccount' ?>" data-testid="avatar-shortcut">
        <div class="av-mini-fig">
          <span class="av-mini-head" data-bg="<?= e($av['headColor']) ?>"></span>
          <span class="av-mini-torso" data-bg="<?= e($av['torsoColor']) ?>"></span>
          <span class="av-mini-legs" data-bg="<?= e($av['legColor']) ?>"></span>
        </div>
        <div class="av-mini-info">
          <strong><?= e($user !== null ? $user['display_name'] : 'ZenAvatar') ?></strong>
          <span>自定义角色</span>
        </div>
        <?= zg_icon('palette', 18) ?>
      </a>
    </aside>
  </div>
<?php endif; ?>

  <textarea id="zg-play-config" hidden><?= e((string) json_encode($runtimeConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?></textarea>
</section>
