<?php
declare(strict_types=1);
/** @var string $tab */
/** @var array $stats */
/** @var array $pendingGames */
/** @var array $allGames */
/** @var array $allUsers */
/** @var array $dbSummary */
/** @var array $auditLogs */
/** @var string $csrf */
?>
<section class="section-block">
  <div class="store-head-row">
    <div>
      <h1 class="page-h1">管理与审核后台</h1>
      <p class="muted-note">审核创作者提交的新作品、管理首页精选与上下架、查看用户权限与开发者云数据库用量。</p>
    </div>
    <a class="btn btn-tonal btn-sm" href="/">返回游戏大厅</a>
  </div>

  <div class="kpi-grid">
    <div class="kpi-card">
      <div class="kpi-label">待审核作品</div>
      <div class="kpi-val kpi-warn"><?= (int) $stats['pending'] ?></div>
    </div>
    <div class="kpi-card">
      <div class="kpi-label">已上架作品</div>
      <div class="kpi-val"><?= (int) $stats['published'] ?> / <?= (int) $stats['total_games'] ?></div>
    </div>
    <div class="kpi-card">
      <div class="kpi-label">注册用户</div>
      <div class="kpi-val"><?= (int) $stats['users'] ?></div>
    </div>
    <div class="kpi-card">
      <div class="kpi-label">累计游玩</div>
      <div class="kpi-val"><?= (int) $stats['plays'] ?></div>
    </div>
    <div class="kpi-card">
      <div class="kpi-label">开发者云数据行</div>
      <div class="kpi-val"><?= (int) ($stats['kv_rows'] + $stats['col_rows'] + $stats['lb_rows']) ?></div>
    </div>
  </div>

  <div class="admin-tabs">
    <a class="chip<?= $tab === 'queue' ? ' is-active' : '' ?>" href="/admin?tab=queue">待审核队列（<?= (int) $stats['pending'] ?>）</a>
    <a class="chip<?= $tab === 'games' ? ' is-active' : '' ?>" href="/admin?tab=games">全部作品管理</a>
    <a class="chip<?= $tab === 'users' ? ' is-active' : '' ?>" href="/admin?tab=users">用户与管理员</a>
    <a class="chip<?= $tab === 'databases' ? ' is-active' : '' ?>" href="/admin?tab=databases">开发者数据库监控</a>
    <a class="chip<?= $tab === 'logs' ? ' is-active' : '' ?>" href="/admin?tab=logs">操作日志</a>
  </div>
</section>

<?php if ($tab === 'queue'): ?>
<section class="section-block">
  <?php if ($pendingGames === []): ?>
    <div class="empty-card">
      <p>当前没有待审核的作品。</p>
    </div>
  <?php else: ?>
    <div class="review-list">
      <?php foreach ($pendingGames as $pg): ?>
        <div class="surface-card review-card">
          <div class="review-card-head">
            <div>
              <div class="project-title-row">
                <strong><?= e($pg['title']) ?></strong>
                <span class="badge badge-mode"><?= e(strtoupper($pg['engine_mode'])) ?></span>
                <span class="cat-tag"><?= e(ZG_CATEGORIES[$pg['category']] ?? $pg['category']) ?></span>
              </div>
              <div class="project-meta">
                <span>创作者：<?= e($pg['author_name']) ?>（<?= e($pg['author_zenlc_id']) ?>）</span>
                <span>·</span>
                <span>提交时间：<?= e(fmt_time($pg['updated_at'])) ?></span>
                <span>·</span>
                <span>版本 v<?= (int) $pg['version'] ?></span>
              </div>
            </div>
            <div class="project-actions">
              <a class="btn btn-tonal btn-sm" href="/play/<?= e($pg['slug']) ?>?preview=1" target="_blank" rel="noopener">试玩预览</a>
              <a class="btn btn-outline btn-sm" href="/studio/<?= (int) $pg['id'] ?>" target="_blank" rel="noopener">检查场景与脚本</a>
            </div>
          </div>

          <p class="body-text"><?= e($pg['summary'] !== '' ? $pg['summary'] : '未填写简介') ?></p>

          <form method="post" action="/admin/review" class="review-form">
            <input type="hidden" name="_token" value="<?= e($csrf) ?>">
            <input type="hidden" name="game_id" value="<?= (int) $pg['id'] ?>">
            <input type="text" name="review_note" maxlength="300" placeholder="审核留言或驳回原因（将同步通过 ZenlC 站内信通知作者）">
            <button type="submit" name="decision" value="approve" class="btn btn-primary btn-sm">批准上架</button>
            <button type="submit" name="decision" value="reject" class="btn btn-quiet-danger btn-sm">驳回修改</button>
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
        <th>ID / 作品</th>
        <th>作者</th>
        <th>维度 / 分类</th>
        <th>状态</th>
        <th>游玩 / 点赞</th>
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
          <td>
            <span class="badge badge-status-<?= e($g['status']) ?>"><?= e(ZG_STATUS_LABELS[$g['status']] ?? $g['status']) ?></span>
            <?php if ((int) $g['is_featured'] === 1): ?><span class="badge badge-featured">精选</span><?php endif; ?>
          </td>
          <td><?= (int) $g['play_count'] ?> / <?= (int) $g['like_count'] ?></td>
          <td>
            <div class="table-actions">
              <a class="btn btn-outline btn-xs" href="/studio/<?= (int) $g['id'] ?>">编辑</a>
              <form method="post" action="/admin/game" class="inline-form">
                <input type="hidden" name="_token" value="<?= e($csrf) ?>">
                <input type="hidden" name="game_id" value="<?= (int) $g['id'] ?>">
                <button type="submit" name="action" value="toggle_feature" class="btn btn-tonal btn-xs"><?= (int) $g['is_featured'] === 1 ? '取消精选' : '设为精选' ?></button>
                <?php if ($g['status'] === 'published'): ?>
                  <button type="submit" name="action" value="takedown" class="btn btn-outline btn-xs">下架</button>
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
        <th>作品数</th>
        <th>最近登录</th>
        <th>操作</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($allUsers as $u): ?>
        <tr>
          <td><strong><?= e($u['display_name']) ?></strong><?php if ((int) $u['is_banned'] === 1): ?> <span class="badge badge-status-rejected">已封禁</span><?php endif; ?></td>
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
        <th>已用 / 配额</th>
        <th>调整配额 (KB)</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($dbSummary as $row): ?>
        <tr>
          <td><strong><?= e($row['title']) ?></strong><div class="td-sub"><?= e($row['slug']) ?></div></td>
          <td><?= e($row['author_name']) ?></td>
          <td><?= (int) $row['kv_cnt'] ?> / <?= (int) $row['col_cnt'] ?> / <?= (int) $row['lb_cnt'] ?></td>
          <td><?= number_format(((int) $row['used_bytes']) / 1024, 1) ?> KB / <?= (int) $row['db_quota_kb'] ?> KB</td>
          <td>
            <form method="post" action="/admin/game" class="inline-form quota-form">
              <input type="hidden" name="_token" value="<?= e($csrf) ?>">
              <input type="hidden" name="game_id" value="<?= (int) $row['id'] ?>">
              <input type="hidden" name="action" value="quota">
              <input type="number" name="db_quota_kb" value="<?= (int) $row['db_quota_kb'] ?>" min="256" max="65536" step="256">
              <button type="submit" class="btn btn-tonal btn-xs">保存</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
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
