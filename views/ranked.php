<?php
declare(strict_types=1);
/** @var array $season */
/** @var int $daysLeft */
/** @var array|null $profile */
/** @var array $leaderboard */
/** @var int $onlineRacers */
/** @var array $tracks */
/** @var array $rankedBootstrap */
/** @var array|null $user */
$tier = $profile ? $profile['tier'] : RankedController::tierForPoints(1000);
$pts = $profile ? (int) $profile['points'] : 1000;
$nextPts = $tier['next'] ?? null;
?>
<section class="ranked-page" data-testid="ranked-page">
  <!-- 大厅与赛季榜视图 -->
  <div id="rk-lobby-shell" class="rk-lobby-shell">
    <div class="rk-season-bar">
      <div class="rk-season-left">
        <span class="badge badge-mode"><?= e($season['code']) ?></span>
        <h1 class="page-h1"><?= e($season['name']) ?></h1>
        <span class="meta-pill">剩余 <?= (int) $daysLeft ?> 天</span>
        <span class="meta-pill"><span class="live-dot"></span><?= (int) $onlineRacers ?> 人在赛</span>
      </div>
      <div class="rk-track-chips">
        <?php foreach ($tracks as $tr): ?>
          <span class="cat-tag"><?= e($tr['name']) ?></span>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="rk-main-grid">
      <div class="surface-card rk-profile-card" data-testid="ranked-profile-card">
        <div class="rk-3d-stage" id="rk-3d-showcase" data-testid="ranked-3d-showcase"></div>

        <div class="rk-tier-row">
          <span class="rk-tier-pill" data-bg="<?= e($tier['color']) ?>"><?= e($tier['label']) ?></span>
          <strong class="rk-points-big" id="rk-my-points"><?= $pts ?></strong>
          <span class="muted-inline">巅峰分<?= $nextPts ? (' / 晋级 ' . $nextPts) : ' · 最高段位' ?></span>
        </div>

        <div class="rk-stats-row">
          <div class="rk-stat-box">
            <span class="rk-stat-label">赛季排名</span>
            <strong id="rk-my-rank"><?= ($profile && $profile['rank']) ? ('#' . (int) $profile['rank']) : '—' ?></strong>
          </div>
          <div class="rk-stat-box">
            <span class="rk-stat-label">夺冠</span>
            <strong id="rk-my-wins"><?= $profile ? (int) $profile['wins'] : 0 ?></strong>
          </div>
          <div class="rk-stat-box">
            <span class="rk-stat-label">场次</span>
            <strong id="rk-my-played"><?= $profile ? (int) $profile['matches_played'] : 0 ?></strong>
          </div>
          <div class="rk-stat-box">
            <span class="rk-stat-label">连胜</span>
            <strong id="rk-my-streak"><?= $profile ? (int) $profile['streak'] : 0 ?></strong>
          </div>
        </div>

        <div class="rk-queue-actions">
          <button type="button" class="btn btn-primary rk-play-btn" id="rk-queue-btn" data-testid="ranked-queue-btn">
            <?= zg_icon('play', 18) ?><span>开始巅峰匹配（2–5人）</span>
          </button>
          <form class="mp-code-form" id="rk-join-code-form">
            <input type="text" id="rk-join-code-input" maxlength="8" placeholder="对局码" aria-label="对局码">
            <button type="submit" class="btn btn-tonal btn-sm">加入</button>
          </form>
        </div>

        <?php if ($user === null): ?>
          <div class="rk-login-bar">
            <a class="btn btn-outline btn-sm" href="/auth/start?next=%2Franked">登录以记录赛季段位与排行</a>
          </div>
        <?php endif; ?>
      </div>

      <aside class="surface-card rk-lb-card" data-testid="ranked-leaderboard-card">
        <div class="card-title-row">
          <h2 class="card-title"><?= zg_icon('trophy', 18) ?><span><?= e($season['code']) ?> 巅峰榜</span></h2>
          <button type="button" class="btn btn-tonal btn-xs" id="rk-lb-refresh">刷新</button>
        </div>
        <div class="rk-lb-list" id="rk-lb-list">
          <?php if ($leaderboard === []): ?>
            <div class="empty-inline">暂无上榜选手</div>
          <?php else: ?>
            <?php foreach ($leaderboard as $row): ?>
              <div class="lb-row">
                <span class="lb-rank"><?= (int) $row['rank'] ?></span>
                <span class="mp-av-dot" data-bg="<?= e($row['torso_color']) ?>"></span>
                <span class="lb-name"><?= e($row['display_name']) ?></span>
                <span class="rk-mini-tier" data-bg="<?= e($row['tier']['color']) ?>"><?= e($row['tier']['label']) ?></span>
                <strong class="lb-score"><?= (int) $row['points'] ?></strong>
              </div>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </aside>
    </div>
  </div>

  <!-- 实时巅峰赛 3D 竞技场视图 -->
  <div id="rk-arena-shell" class="play-stage-card rk-arena-shell" hidden data-testid="ranked-arena">
    <div class="play-stage-bar">
      <div class="stage-title-wrap">
        <span class="badge badge-mode">巅峰赛</span>
        <strong class="stage-title" id="rk-arena-track">云端竞速赛</strong>
        <code id="rk-arena-code">—</code>
      </div>
      <div class="stage-controls">
        <button type="button" class="btn btn-tonal btn-sm" id="rk-cam-btn">
          <?= zg_icon('camera', 16) ?><span id="rk-cam-label">第三人称</span>
        </button>
        <button type="button" class="btn btn-tonal btn-sm" id="rk-touch-btn">
          <?= zg_icon('gamepad', 16) ?><span>摇杆</span>
        </button>
        <button type="button" class="btn btn-tonal btn-sm" id="rk-fs-btn">
          <?= zg_icon('expand', 16) ?><span>全屏</span>
        </button>
        <button type="button" class="btn btn-quiet-danger btn-sm" id="rk-exit-btn">退出</button>
      </div>
    </div>

    <div class="viewport-wrap" id="rk-viewport-wrap">
      <div class="viewport-canvas-host" id="rk-canvas-host"></div>

      <div class="hud-overlay">
        <div class="hud-top-left">
          <div class="hud-pill">名次 <strong id="rk-hud-rank">1/5</strong></div>
          <div class="hud-pill">进度 <strong id="rk-hud-prog">0%</strong></div>
          <div class="hud-pill" id="rk-hud-timer-pill">时间 <strong id="rk-hud-timer">--</strong></div>
        </div>
        <div class="hud-top-right">
          <button type="button" class="btn btn-tonal btn-xs hud-exit-fs" id="rk-hud-exit-fs" hidden>退出全屏</button>
        </div>
      </div>

      <!-- 等待匹配浮层 -->
      <div class="rk-overlay" id="rk-wait-overlay" hidden>
        <div class="rk-modal-card">
          <div class="rk-modal-head">
            <strong id="rk-wait-title">匹配中（1/5）</strong>
            <code id="rk-wait-code">—</code>
          </div>
          <div class="rk-slots-grid" id="rk-slots-grid"></div>
          <div class="rk-modal-sub" id="rk-wait-sub">2–5 人可开赛</div>
          <div class="rk-modal-actions">
            <button type="button" class="btn btn-primary btn-sm" id="rk-start-now-btn" hidden>立即开赛</button>
            <button type="button" class="btn btn-tonal btn-sm" id="rk-fill-bots-btn" data-testid="ranked-fill-bots">补 AI 对手开赛</button>
            <button type="button" class="btn btn-outline btn-sm" id="rk-copy-code-btn">复制对局码</button>
            <button type="button" class="btn btn-quiet-danger btn-sm" id="rk-cancel-queue-btn">取消</button>
          </div>
        </div>
      </div>

      <!-- 3-2-1-GO 倒计时 -->
      <div class="rk-countdown-banner" id="rk-countdown-banner" hidden>
        <span id="rk-countdown-num">3</span>
      </div>

      <!-- 结算领奖台 -->
      <div class="rk-overlay" id="rk-result-overlay" hidden>
        <div class="rk-modal-card rk-result-card">
          <div class="rk-modal-head">
            <strong id="rk-result-title">巅峰赛结算</strong>
            <span class="badge badge-mode" id="rk-result-track">—</span>
          </div>
          <div class="rk-result-list" id="rk-result-list"></div>
          <div class="rk-modal-actions">
            <button type="button" class="btn btn-primary btn-sm" id="rk-rematch-btn">再来一局</button>
            <button type="button" class="btn btn-tonal btn-sm" id="rk-back-lobby-btn">返回榜单</button>
          </div>
        </div>
      </div>

      <!-- 360° 摇杆 + 翻滚 + 跳跃 -->
      <div class="touch-controls" id="rk-touch-controls" hidden>
        <div class="touch-pad-left">
          <div class="joy-base" id="rk-joy-base">
            <div class="joy-ring"></div>
            <div class="joy-knob" id="rk-joy-knob"></div>
          </div>
        </div>
        <div class="touch-pad-right">
          <button type="button" class="touch-btn touch-roll" id="rk-roll-btn" data-key="roll">翻滚</button>
          <button type="button" class="touch-btn touch-jump" data-key="jump">跳</button>
        </div>
      </div>
    </div>
  </div>

  <textarea id="zg-ranked-bootstrap" hidden><?= e((string) json_encode($rankedBootstrap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?></textarea>
</section>
