<?php
declare(strict_types=1);
/** @var string $tab */
/** @var array $stats */
/** @var array $pendingGames */
/** @var array $allGames */
/** @var array $allUsers */
/** @var array $dbSummary */
/** @var array $seasons */
/** @var array $auditLogs */
/** @var string $csrf */
?>
<section class="section-block" data-testid="admin-page" data-tab="<?= e($tab) ?>">
  <div class="store-head-row">
    <h1 class="page-h1">审核与管理</h1>
    <div class="admin-tabs">
      <a class="chip<?= $tab === 'queue' ? ' is-active' : '' ?>" href="/admin?tab=queue" data-testid="admin-tab-queue">待审（<?= (int) $stats['pending'] ?>）</a>
      <a class="chip<?= $tab === 'games' ? ' is-active' : '' ?>" href="/admin?tab=games" data-testid="admin-tab-games">作品</a>
      <a class="chip<?= $tab === 'users' ? ' is-active' : '' ?>" href="/admin?tab=users" data-testid="admin-tab-users">用户</a>
      <a class="chip<?= $tab === 'databases' ? ' is-active' : '' ?>" href="/admin?tab=databases" data-testid="admin-tab-databases">数据库</a>
      <a class="chip<?= $tab === 'ranked' ? ' is-active' : '' ?>" href="/admin?tab=ranked" data-testid="admin-tab-ranked">赛季</a>
      <a class="chip<?= $tab === 'logs' ? ' is-active' : '' ?>" href="/admin?tab=logs" data-testid="admin-tab-logs">日志</a>
    </div>
  </div>

  <div class="kpi-grid">
    <div class="kpi-card">
      <div class="kpi-label">待审核</div>
      <div class="kpi-val kpi-warn"><?= (int) $stats['pending'] ?></div>
    </div>
    <div class="kpi-card">
      <div class="kpi-label">已上架 / 总数</div>
      <div class="kpi-val"><?= (int) $stats['published'] ?> / <?= (int) $stats['total_games'] ?></div>
    </div>
    <div class="kpi-card">
      <div class="kpi-label">用户</div>
      <div class="kpi-val"><?= (int) $stats['users'] ?></div>
    </div>
    <div class="kpi-card">
      <div class="kpi-label">游玩</div>
      <div class="kpi-val"><?= (int) $stats['plays'] ?></div>
    </div>
    <div class="kpi-card">
      <div class="kpi-label">ZenDB 行数</div>
      <div class="kpi-val"><?= (int) ($stats['kv_rows'] + $stats['col_rows'] + $stats['lb_rows']) ?></div>
    </div>
  </div>
</section>

<?php if ($tab === 'queue'): ?>
<section class="section-block">
  <?php if ($pendingGames === []): ?>
    <div class="empty-card">
      <div class="empty-title">待审核队列为空</div>
    </div>
  <?php elseif ($tab === 'ranked'): ?>
<section class="section-block surface-card">
  <h2 class="card-title">开启新赛季</h2>
  <form method="post" action="/admin/season" class="review-form">
    <input type="hidden" name="_token" value="<?= e($csrf) ?>">
    <input type="text" name="code" maxlength="12" placeholder="赛季代号（如 S2）" required>
    <input type="text" name="name" maxlength="40" placeholder="赛季名称（如 S2 星海争霸季）" required>
    <input type="number" name="days" value="30" min="7" max="180" aria-label="持续天数">
    <button type="submit" class="btn btn-primary btn-sm">切换新赛季</button>
  </form>
  <div class="divider"></div>
  <div class="table-scroll">
    <table class="data-table">
      <thead>
        <tr>
          <th>代号</th>
          <th>名称</th>
          <th>状态</th>
          <th>参赛人数</th>
          <th>对局数</th>
          <th>起止时间</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($seasons as $s): ?>
          <tr>
            <td><code><?= e($s['code']) ?></code></td>
            <td><strong><?= e($s['name']) ?></strong></td>
            <td><span class="badge <?= (int) $s['is_active'] === 1 ? 'badge-status-published' : 'badge-status-draft' ?>"><?= (int) $s['is_active'] === 1 ? '当前' : '历史' ?></span></td>
            <td><?= (int) $s['player_cnt'] ?></td>
            <td><?= (int) $s['match_cnt'] ?></td>
            <td><?= e(fmt_time($s['starts_at'])) ?> ~ <?= e(fmt_time($s['ends_at'])) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php else: ?>
    <div class="review-list">
      <?php foreach ($pendingGames as $pg): ?>
        <div class="surface-card review-card" data-testid="review-card" data-game-id="<?= (int) $pg['id'] ?>">
          <div class="review-card-head">
            <div>
              <div class="project-title-row">
                <strong><?= e($pg['title']) ?></strong>
                <span class="badge badge-mode"><?= e(strtoupper($pg['engine_mode'])) ?></span>
              </div>
              <div class="project-meta">
                <span><?= e($pg['author_name']) ?></span>
                <span>·</span>
                <span><?= e(ZG_CATEGORIES[$pg['category']] ?? $pg['category']) ?></span>
                <span>·</span>
                <span>v<?= (int) $pg['version'] ?></span>
                <span>·</span>
                <span><?= e(fmt_time($pg['updated_at'])) ?></span>
              </div>
            </div>
            <div class="project-actions">
              <a class="btn btn-tonal btn-sm" href="/play/<?= e($pg['slug']) ?>?preview=1" target="_blank" rel="noopener">试玩</a>
              <a class="btn btn-outline btn-sm" href="/studio/<?= (int) $pg['id'] ?>" target="_blank" rel="noopener">源码</a>
            </div>
          </div>

          <?php if (trim((string) $pg['summary']) !== ''): ?>
            <p class="body-text"><?= e($pg['summary']) ?></p>
          <?php endif; ?>

          <form method="post" action="/admin/review" class="review-form">
            <input type="hidden" name="_token" value="<?= e($csrf) ?>">
            <input type="hidden" name="game_id" value="<?= (int) $pg['id'] ?>">
            <input type="text" name="review_note" maxlength="300" placeholder="审核意见（可选）" aria-label="审核意见">
            <button type="submit" name="decision" value="approve" class="btn btn-primary btn-sm">批准上架</button>
            <button type="submit" name="decision" value="reject" class="btn btn-quiet-danger btn-sm">驳回</button>
          </form>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
<?php elseif ($tab === 'games'): ?>
<section class="section-block surface-card table-scroll">
  <table class="data-table">
    <thead>
      <tr>
        <th>作品</th>
        <th>作者</th>
        <th>维度</th>
        <th>状态</th>
        <th>游玩 / 赞</th>
        <th>操作</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($allGames as $g): ?>
        <tr>
          <td>
            <a href="/play/<?= e($g['slug']) ?>?preview=1"><strong><?= e($g['title']) ?></strong></a>
            <div class="td-sub">#<?= (int) $g['id'] ?> · <?= e($g['slug']) ?></div>
          </td>
          <td><?= e($g['author_name']) ?></td>
          <td><?= e(strtoupper($g['engine_mode'])) ?> · <?= e(ZG_CATEGORIES[$g['category']] ?? $g['category']) ?></td>
          <td><span class="badge badge-status-<?= e($g['status']) ?>"><?= e(ZG_STATUS_LABELS[$g['status']] ?? $g['status']) ?></span></td>
          <td><?= (int) $g['play_count'] ?> / <?= (int) $g['like_count'] ?></td>
          <td>
            <div class="table-actions">
              <a class="btn btn-outline btn-xs" href="/studio/<?= (int) $g['id'] ?>">编辑</a>
              <form method="post" action="/admin/game" class="inline-form">
                <input type="hidden" name="_token" value="<?= e($csrf) ?>">
                <input type="hidden" name="game_id" value="<?= (int) $g['id'] ?>">
                <button type="submit" name="action" value="toggle_feature" class="btn btn-tonal btn-xs"><?= (int) $g['is_featured'] === 1 ? '取消精选' : '精选' ?></button>
                <?php if ($g['status'] === 'published'): ?>
                  <button type="submit" name="action" value="takedown" class="btn btn-outline btn-xs">下架</button>
                <?php elseif ($tab === 'ranked'): ?>
<section class="section-block surface-card">
  <h2 class="card-title">开启新赛季</h2>
  <form method="post" action="/admin/season" class="review-form">
    <input type="hidden" name="_token" value="<?= e($csrf) ?>">
    <input type="text" name="code" maxlength="12" placeholder="赛季代号（如 S2）" required>
    <input type="text" name="name" maxlength="40" placeholder="赛季名称（如 S2 星海争霸季）" required>
    <input type="number" name="days" value="30" min="7" max="180" aria-label="持续天数">
    <button type="submit" class="btn btn-primary btn-sm">切换新赛季</button>
  </form>
  <div class="divider"></div>
  <div class="table-scroll">
    <table class="data-table">
      <thead>
        <tr>
          <th>代号</th>
          <th>名称</th>
          <th>状态</th>
          <th>参赛人数</th>
          <th>对局数</th>
          <th>起止时间</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($seasons as $s): ?>
          <tr>
            <td><code><?= e($s['code']) ?></code></td>
            <td><strong><?= e($s['name']) ?></strong></td>
            <td><span class="badge <?= (int) $s['is_active'] === 1 ? 'badge-status-published' : 'badge-status-draft' ?>"><?= (int) $s['is_active'] === 1 ? '当前' : '历史' ?></span></td>
            <td><?= (int) $s['player_cnt'] ?></td>
            <td><?= (int) $s['match_cnt'] ?></td>
            <td><?= e(fmt_time($s['starts_at'])) ?> ~ <?= e(fmt_time($s['ends_at'])) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php else: ?>
                  <button type="submit" name="action" value="publish" class="btn btn-primary btn-xs">上架</button>
                <?php endif; ?>
                <button type="submit" name="action" value="delete" class="btn btn-quiet-danger btn-xs" data-confirm="确定永久删除此游戏及其云数据吗？">删除</button>
              </form>
            </div>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</section>
<?php elseif ($tab === 'users'): ?>
<section class="section-block surface-card table-scroll">
  <table class="data-table">
    <thead>
      <tr>
        <th>用户</th>
        <th>ZenlC ID</th>
        <th>角色</th>
        <th>作品</th>
        <th>最近登录</th>
        <th>操作</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($allUsers as $u): ?>
        <tr>
          <td><strong><?= e($u['display_name']) ?></strong><?php if ((int) $u['is_banned'] === 1): ?> <span class="badge badge-status-rejected">封禁</span><?php endif; ?></td>
          <td><code><?= e($u['zenlc_id']) ?></code></td>
          <td><?= e($u['role']) ?></td>
          <td><?= (int) $u['game_count'] ?></td>
          <td><?= e(fmt_time($u['last_login_at'])) ?></td>
          <td>
            <form method="post" action="/admin/user" class="inline-form">
              <input type="hidden" name="_token" value="<?= e($csrf) ?>">
              <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
              <button type="submit" name="action" value="toggle_admin" class="btn btn-tonal btn-xs"><?= $u['role'] === 'admin' ? '撤销管理' : '设为管理' ?></button>
              <button type="submit" name="action" value="toggle_ban" class="btn btn-quiet-danger btn-xs"><?= (int) $u['is_banned'] === 1 ? '解封' : '封禁' ?></button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</section>
<?php elseif ($tab === 'databases'): ?>
<section class="section-block surface-card table-scroll">
  <table class="data-table">
    <thead>
      <tr>
        <th>游戏</th>
        <th>作者</th>
        <th>KV / 集合 / 排行</th>
        <th>用量 / 配额</th>
        <th>配额 (KB)</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($dbSummary as $row): ?>
        <tr>
          <td><strong><?= e($row['title']) ?></strong><div class="td-sub"><?= e($row['slug']) ?></div></td>
          <td><?= e($row['author_name']) ?></td>
          <td><?= (int) $row['kv_cnt'] ?> / <?= (int) $row['col_cnt'] ?> / <?= (int) $row['lb_cnt'] ?></td>
          <td><?= number_format(((int) $row['used_bytes']) / 1024, 1) ?> / <?= (int) $row['db_quota_kb'] ?> KB</td>
          <td>
            <form method="post" action="/admin/game" class="inline-form quota-form">
              <input type="hidden" name="_token" value="<?= e($csrf) ?>">
              <input type="hidden" name="game_id" value="<?= (int) $row['id'] ?>">
              <input type="hidden" name="action" value="quota">
              <input type="number" name="db_quota_kb" value="<?= (int) $row['db_quota_kb'] ?>" min="256" max="65536" step="256" aria-label="数据库配额">
              <button type="submit" class="btn btn-tonal btn-xs">保存</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</section>
<?php elseif ($tab === 'ranked'): ?>
<section class="section-block surface-card">
  <h2 class="card-title">开启新赛季</h2>
  <form method="post" action="/admin/season" class="review-form">
    <input type="hidden" name="_token" value="<?= e($csrf) ?>">
    <input type="text" name="code" maxlength="12" placeholder="赛季代号（如 S2）" required>
    <input type="text" name="name" maxlength="40" placeholder="赛季名称（如 S2 星海争霸季）" required>
    <input type="number" name="days" value="30" min="7" max="180" aria-label="持续天数">
    <button type="submit" class="btn btn-primary btn-sm">切换新赛季</button>
  </form>
  <div class="divider"></div>
  <div class="table-scroll">
    <table class="data-table">
      <thead>
        <tr>
          <th>代号</th>
          <th>名称</th>
          <th>状态</th>
          <th>参赛人数</th>
          <th>对局数</th>
          <th>起止时间</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($seasons as $s): ?>
          <tr>
            <td><code><?= e($s['code']) ?></code></td>
            <td><strong><?= e($s['name']) ?></strong></td>
            <td><span class="badge <?= (int) $s['is_active'] === 1 ? 'badge-status-published' : 'badge-status-draft' ?>"><?= (int) $s['is_active'] === 1 ? '当前' : '历史' ?></span></td>
            <td><?= (int) $s['player_cnt'] ?></td>
            <td><?= (int) $s['match_cnt'] ?></td>
            <td><?= e(fmt_time($s['starts_at'])) ?> ~ <?= e(fmt_time($s['ends_at'])) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php else: ?>
<section class="section-block surface-card table-scroll">
  <table class="data-table">
    <thead>
      <tr>
        <th>时间</th>
        <th>操作人</th>
        <th>动作</th>
        <th>目标</th>
        <th>详情</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($auditLogs as $log): ?>
        <tr>
          <td><?= e(fmt_time($log['created_at'])) ?></td>
          <td><?= e((string) ($log['actor_name'] ?? '系统')) ?></td>
          <td><code><?= e($log['action']) ?></code></td>
          <td><?= e($log['target_type']) ?> #<?= e($log['target_id']) ?></td>
          <td><?= e($log['detail']) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</section>
<?php endif; ?>
