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
        <h1 class="page-h1">躲猫猫 <?= e($season['code']) ?></h1>
        <span class="meta-pill">剩余 <?= (int) $daysLeft ?> 天</span>
        <span class="meta-pill"><span class="live-dot"></span><?= (int) $onlineRacers ?> 人在玩</span>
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
          <span class="muted-inline">赛季分<?= $nextPts ? (' / 晋级 ' . $nextPts) : ' · 最高段位' ?></span>
        </div>

        <div class="rk-stats-row">
          <div class="rk-stat-box">
            <span class="rk-stat-label">排名</span>
            <strong id="rk-my-rank"><?= ($profile && $profile['rank']) ? ('#' . (int) $profile['rank']) : '—' ?></strong>
          </div>
          <div class="rk-stat-box">
            <span class="rk-stat-label">胜场</span>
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
            <?= zg_icon('play', 18) ?><span>开始躲猫猫</span>
          </button>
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

  <!-- 实时 3D 躲猫猫竞技场视图 -->
  <div id="rk-arena-shell" class="play-stage-card rk-arena-shell" hidden data-testid="ranked-arena">
    <div class="play-stage-bar">
      <div class="stage-title-wrap">
        <span class="badge badge-mode" id="rk-role-badge">躲猫猫</span>
        <strong class="stage-title" id="rk-arena-track">糖果小镇</strong>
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
          <div class="hud-pill" id="rk-hud-role-pill"><strong id="rk-hud-role">准备</strong></div>
          <div class="hud-pill">躲藏者 <strong id="rk-hud-alive">4/4</strong></div>
          <div class="hud-pill" id="rk-hud-timer-pill"><strong id="rk-hud-timer">--</strong></div>
        </div>
        <div class="hud-top-right">
          <button type="button" class="btn btn-tonal btn-xs hud-exit-fs" id="rk-hud-cam" hidden>视角</button>
          <button type="button" class="btn btn-tonal btn-xs hud-exit-fs" id="rk-hud-exit-fs" hidden>缩回</button>
          <button type="button" class="btn btn-quiet-danger btn-xs hud-quit-fs" id="rk-hud-quit" hidden>退出</button>
        </div>
      </div>

      <!-- 5秒集结浮层 -->
      <div class="rk-overlay" id="rk-wait-overlay" hidden>
        <div class="rk-modal-card">
          <div class="rk-modal-head">
            <strong id="rk-wait-title">1 / 5</strong>
            <span class="badge badge-mode" id="rk-wait-sec">5s</span>
          </div>
          <div class="rk-slots-grid" id="rk-slots-grid"></div>
          <div class="rk-modal-actions">
            <button type="button" class="btn btn-quiet-danger btn-sm" id="rk-cancel-queue-btn">取消</button>
          </div>
        </div>
      </div>

      <!-- 猎人前 15 秒蒙眼等待遮罩 -->
      <div class="rk-blind-overlay" id="rk-blind-overlay" hidden>
        <div class="rk-blind-box">
          <span class="badge badge-warn">猎人阵营</span>
          <strong id="rk-blind-sec">15s</strong>
          <span>躲藏者正在变身藏匿，倒计时结束出动抓捕</span>
        </div>
      </div>

      <!-- 桌面端底部快捷技能栏 -->
      <div class="rk-desktop-bar" id="rk-desktop-bar" hidden>
        <div id="rk-desk-hider" class="rk-desk-group" hidden>
          <button type="button" class="btn btn-primary btn-xs" id="rk-desk-morph">[E] 变身</button>
          <button type="button" class="btn btn-tonal btn-xs" id="rk-desk-lock">[F] 锁定</button>
        </div>
        <div id="rk-desk-seeker" class="rk-desk-group" hidden>
          <button type="button" class="btn btn-primary btn-xs" id="rk-desk-catch">[左键 / J] 抓捕</button>
          <button type="button" class="btn btn-tonal btn-xs" id="rk-desk-scan">[Q] 扫描</button>
        </div>
      </div>

      <!-- 被抓后自由观战切换条 -->
      <div class="rk-spectate-bar" id="rk-spectate-bar" hidden data-testid="ranked-spectate-bar">
        <span class="badge badge-warn">观战</span>
        <button type="button" class="btn btn-tonal btn-xs" id="rk-spec-prev" aria-label="上一位">◀</button>
        <strong id="rk-spec-name">观战中</strong>
        <button type="button" class="btn btn-tonal btn-xs" id="rk-spec-next" aria-label="下一位">▶</button>
      </div>

      <!-- 结算领奖台 -->
      <div class="rk-overlay" id="rk-result-overlay" hidden>
        <div class="rk-modal-card rk-result-card">
          <div class="rk-modal-head">
            <strong id="rk-result-title">躲猫猫结算</strong>
            <span class="badge badge-mode" id="rk-result-track">—</span>
          </div>
          <div class="rk-modal-sub" id="rk-result-reason"></div>
          <div class="rk-result-list" id="rk-result-list"></div>
          <div class="rk-modal-actions">
            <button type="button" class="btn btn-primary btn-sm" id="rk-rematch-btn">再来一局</button>
            <button type="button" class="btn btn-tonal btn-sm" id="rk-back-lobby-btn">返回榜单</button>
          </div>
        </div>
      </div>

      <!-- 手机端 / 平板 / Flutter App 360° 摇杆 + 阵营专属触控按键 -->
      <div class="touch-controls" id="rk-touch-controls" hidden>
        <div class="touch-pad-left">
          <div class="joy-base" id="rk-joy-base">
            <div class="joy-ring"></div>
            <div class="joy-knob" id="rk-joy-knob"></div>
          </div>
        </div>
        <div class="touch-pad-right">
          <button type="button" class="touch-btn touch-roll" id="rk-morph-btn" hidden>变身</button>
          <button type="button" class="touch-btn touch-cam" id="rk-lock-btn" hidden>锁定</button>
          <button type="button" class="touch-btn touch-cam" id="rk-scan-btn" hidden>扫描</button>
          <button type="button" class="touch-btn touch-catch" id="rk-catch-btn" hidden>抓捕</button>
          <button type="button" class="touch-btn touch-jump" id="rk-jump-btn" data-key="jump">跳</button>
        </div>
      </div>
    </div>
  </div>

  <textarea id="zg-ranked-bootstrap" hidden><?= e((string) json_encode($rankedBootstrap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?></textarea>
</section>
