<?php
declare(strict_types=1);
/** @var array $game */
/** @var array $studioBootstrap */
$is3d = ($game['engine_mode'] === '3d');
?>
<div class="studio-ide" id="studio-ide" data-testid="studio-ide" data-engine="<?= e($game['engine_mode']) ?>" data-game-id="<?= (int) $game['id'] ?>">
  <div class="studio-toolbar" data-testid="studio-toolbar">
    <div class="toolbar-group">
      <a class="btn btn-tonal btn-sm" href="/studio" aria-label="返回开发工坊">←</a>
      <input type="text" class="studio-title-input" id="st-title" value="<?= e($game['title']) ?>" maxlength="60" aria-label="游戏名称" data-testid="studio-title-input">
      <span class="badge badge-mode"><?= e(strtoupper($game['engine_mode'])) ?></span>
      <span class="badge badge-status-<?= e($game['status']) ?>" id="st-status-badge" data-testid="studio-status-badge"><?= e(ZG_STATUS_LABELS[$game['status']] ?? $game['status']) ?></span>
    </div>

    <div class="toolbar-group toolbar-tools" role="toolbar" aria-label="变换工具">
      <button type="button" class="tool-btn is-active" data-gizmo="translate" data-testid="tool-translate">
        <?= zg_icon('move', 15) ?><span>移动</span>
      </button>
      <?php if ($is3d): ?>
        <button type="button" class="tool-btn" data-gizmo="rotate" data-testid="tool-rotate">
          <?= zg_icon('rotate', 15) ?><span>旋转</span>
        </button>
      <?php endif; ?>
      <button type="button" class="tool-btn" data-gizmo="scale" data-testid="tool-scale">
        <?= zg_icon('scale', 15) ?><span>缩放</span>
      </button>
      <label class="snap-toggle">
        <input type="checkbox" id="st-snap" checked>
        <span>吸附</span>
      </label>
      <button type="button" class="icon-btn" id="st-undo" aria-label="撤销" data-testid="studio-undo"><?= zg_icon('undo', 16) ?></button>
      <button type="button" class="icon-btn" id="st-redo" aria-label="重做" data-testid="studio-redo"><?= zg_icon('redo', 16) ?></button>
    </div>

    <div class="toolbar-group">
      <button type="button" class="btn btn-primary btn-sm" id="st-playtest-btn" data-testid="studio-playtest-btn">
        <?= zg_icon('play', 15) ?><span id="st-playtest-label">试玩</span>
      </button>
      <button type="button" class="btn btn-tonal btn-sm" id="st-capture-btn" data-testid="studio-capture-btn">
        <?= zg_icon('camera', 15) ?><span>封面</span>
      </button>
      <button type="button" class="btn btn-tonal btn-sm" id="st-save-btn" data-testid="studio-save-btn">
        <?= zg_icon('save', 15) ?><span>保存</span>
      </button>
      <a class="btn btn-outline btn-sm" href="/api/studio/games/<?= (int) $game['id'] ?>/export" data-testid="studio-export-btn">
        <?= zg_icon('download', 15) ?><span>导出</span>
      </a>
      <label class="btn btn-outline btn-sm file-trigger" data-testid="studio-import-btn">
        <?= zg_icon('upload', 15) ?><span>导入</span>
        <input type="file" id="st-import-zip-input" accept=".zip" hidden>
      </label>
      <button type="button" class="btn btn-primary btn-sm" id="st-submit-btn" data-testid="studio-submit-btn">
        <?= zg_icon('send', 15) ?><span id="st-submit-label"><?= $game['status'] === 'published' ? '更新上架' : '发布上架' ?></span>
      </button>
    </div>
  </div>

  <div class="studio-workspace">
    <!-- 左侧：大纲 / 预制件 / 素材 -->
    <aside class="studio-panel studio-left" aria-label="场景与素材">
      <div class="panel-tabs" data-tab-group="left">
        <button type="button" class="panel-tab is-active" data-tab-target="left-hierarchy">大纲</button>
        <button type="button" class="panel-tab" data-tab-target="left-prefabs">预制件</button>
        <button type="button" class="panel-tab" data-tab-target="left-assets">素材</button>
      </div>

      <div class="panel-pane is-active" id="left-hierarchy">
        <div class="pane-toolbar">
          <input type="search" id="st-hier-search" placeholder="筛选" aria-label="筛选场景对象">
          <button type="button" class="btn btn-tonal btn-xs" id="st-dup-btn">复制</button>
          <button type="button" class="btn btn-quiet-danger btn-xs" id="st-del-btn">删除</button>
        </div>
        <div class="hierarchy-list" id="st-hierarchy-list" data-testid="hierarchy-list"></div>
      </div>

      <div class="panel-pane" id="left-prefabs">
        <div class="prefab-grid" id="st-prefab-grid" data-testid="prefab-grid">
          <?php if ($is3d): ?>
            <button type="button" class="prefab-btn" data-add-prefab="box">+ 立方体</button>
            <button type="button" class="prefab-btn" data-add-prefab="sphere">+ 球体</button>
            <button type="button" class="prefab-btn" data-add-prefab="cylinder">+ 圆柱</button>
            <button type="button" class="prefab-btn" data-add-prefab="spawn">+ 出生点</button>
            <button type="button" class="prefab-btn" data-add-prefab="checkpoint">+ 检查点</button>
            <button type="button" class="prefab-btn" data-add-prefab="coin">+ 星币</button>
            <button type="button" class="prefab-btn" data-add-prefab="bounce">+ 弹跳板</button>
            <button type="button" class="prefab-btn" data-add-prefab="moving">+ 移动台</button>
            <button type="button" class="prefab-btn" data-add-prefab="hazard">+ 陷阱</button>
            <button type="button" class="prefab-btn" data-add-prefab="goal">+ 终点门</button>
            <button type="button" class="prefab-btn" data-add-prefab="npc">+ NPC</button>
            <button type="button" class="prefab-btn" data-add-prefab="tree">+ 树木</button>
            <button type="button" class="prefab-btn" data-add-prefab="light">+ 点光源</button>
          <?php else: ?>
            <button type="button" class="prefab-btn" data-add-prefab="platform">+ 平台/墙</button>
            <button type="button" class="prefab-btn" data-add-prefab="spawn">+ 出生点</button>
            <button type="button" class="prefab-btn" data-add-prefab="checkpoint">+ 检查点</button>
            <button type="button" class="prefab-btn" data-add-prefab="coin">+ 金币</button>
            <button type="button" class="prefab-btn" data-add-prefab="bounce">+ 弹簧板</button>
            <button type="button" class="prefab-btn" data-add-prefab="moving">+ 移动台</button>
            <button type="button" class="prefab-btn" data-add-prefab="hazard">+ 陷阱</button>
            <button type="button" class="prefab-btn" data-add-prefab="goal">+ 终点</button>
            <button type="button" class="prefab-btn" data-add-prefab="npc">+ NPC</button>
          <?php endif; ?>
        </div>
      </div>

      <div class="panel-pane" id="left-assets">
        <div class="asset-upload-row">
          <label class="btn btn-primary btn-xs file-trigger">
            <?= zg_icon('upload', 14) ?><span>上传 .glb / 图 / 音</span>
            <input type="file" id="st-asset-upload" accept=".glb,.png,.jpg,.jpeg,.webp,.wav,.mp3,.ogg" hidden>
          </label>
          <label class="btn btn-tonal btn-xs file-trigger">
            <span>上传封面</span>
            <input type="file" id="st-cover-upload" accept=".png,.jpg,.jpeg,.webp" hidden>
          </label>
        </div>
        <div class="asset-list" id="st-asset-list" data-testid="asset-list"></div>
      </div>
    </aside>

    <!-- 中间：可视化 3D / 2D 视口 + 控制台 -->
    <section class="studio-center">
      <div class="studio-viewport-box" id="st-viewport-box" data-testid="studio-viewport">
        <div class="viewport-canvas-host" id="st-canvas-host"></div>

        <div class="hud-overlay" id="st-play-hud" hidden>
          <div class="hud-top-left">
            <div class="hud-pill">分数 <strong id="st-hud-score">0</strong></div>
            <div class="hud-pill">收集 <strong id="st-hud-coins">0</strong></div>
            <div class="hud-pill"><strong id="st-hud-time">0.0s</strong></div>
          </div>
          <div class="hud-top-right">
            <?php if ($is3d): ?>
              <button type="button" class="btn btn-tonal btn-xs" id="st-play-cam-btn">切视角</button>
            <?php endif; ?>
            <button type="button" class="btn btn-primary btn-xs" id="st-stop-test-btn">停止</button>
          </div>
        </div>

        <div class="game-dialog-overlay" id="st-game-dialog" hidden>
          <div class="game-dialog-card">
            <div class="game-dialog-text" id="st-game-dialog-text"></div>
            <button type="button" class="btn btn-primary btn-sm" id="st-game-dialog-close">继续</button>
          </div>
        </div>
      </div>

      <div class="studio-console" data-testid="studio-console">
        <div class="console-head">
          <span>控制台</span>
          <span id="st-save-state" class="muted-inline">已同步</span>
        </div>
        <div class="console-log" id="st-console-log"></div>
      </div>
    </section>

    <!-- 右侧：属性 / 世界 / 脚本 / 数据库 -->
    <aside class="studio-panel studio-right" aria-label="检查器">
      <div class="panel-tabs" data-tab-group="right">
        <button type="button" class="panel-tab is-active" data-tab-target="right-props">属性</button>
        <button type="button" class="panel-tab" data-tab-target="right-world">世界</button>
        <button type="button" class="panel-tab" data-tab-target="right-script">脚本</button>
        <button type="button" class="panel-tab" data-tab-target="right-db">数据库</button>
      </div>

      <div class="panel-pane is-active" id="right-props">
        <div id="st-obj-inspector" data-testid="object-inspector"></div>

        <div class="divider"></div>
        <h3 class="inspector-h3">作品信息</h3>
        <div class="form-grid">
          <label class="field">
            <span>分类</span>
            <select id="st-category">
              <?php foreach (ZG_CATEGORIES as $ck => $cl): ?>
                <option value="<?= e($ck) ?>"<?= $game['category'] === $ck ? ' selected' : '' ?>><?= e($cl) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label class="field">
            <span>底色</span>
            <input type="color" id="st-cover-color" value="<?= e($game['cover_color']) ?>">
          </label>
          <label class="field field-full">
            <span>简介</span>
            <input type="text" id="st-summary" maxlength="200" value="<?= e($game['summary']) ?>">
          </label>
          <label class="field field-full">
            <span>详情</span>
            <textarea id="st-description" rows="2" maxlength="2000"><?= e($game['description']) ?></textarea>
          </label>
          <label class="field field-full">
            <span>标签</span>
            <input type="text" id="st-tags" maxlength="120" value="<?= e($game['tags']) ?>">
          </label>
        </div>
        <?php if ($game['review_note'] !== ''): ?>
          <div class="review-note-box"><?= e($game['review_note']) ?></div>
        <?php endif; ?>
      </div>

      <div class="panel-pane" id="right-world">
        <h3 class="inspector-h3">镜头</h3>
        <div class="form-grid">
          <label class="field field-full">
            <span>视角模式</span>
            <select id="st-camera-mode">
              <?php if ($is3d): ?>
                <option value="third_person">第三人称跟随</option>
                <option value="first_person">第一人称</option>
                <option value="top_down">俯视</option>
                <option value="fixed">固定</option>
              <?php else: ?>
                <option value="side_2d">2D 横版</option>
                <option value="top_down">2D 俯视</option>
                <option value="fixed">2D 固定</option>
              <?php endif; ?>
            </select>
          </label>
          <?php if ($is3d): ?>
            <label class="field">
              <span>镜距</span>
              <input type="number" id="st-cam-dist" step="0.5" min="3" max="30">
            </label>
            <label class="field">
              <span>高度</span>
              <input type="number" id="st-cam-height" step="0.5" min="1" max="20">
            </label>
            <label class="field field-full check-field">
              <input type="checkbox" id="st-cam-allow-switch">
              <span>允许玩家切换视角</span>
            </label>
          <?php endif; ?>
        </div>

        <div class="divider"></div>
        <h3 class="inspector-h3">ZenAvatar</h3>
        <div class="form-grid">
          <label class="field field-full check-field">
            <input type="checkbox" id="st-avatar-use-player">
            <span>沿用玩家自定义角色</span>
          </label>
          <label class="field">
            <span>移速</span>
            <input type="number" id="st-avatar-speed" step="0.5" min="1" max="1000">
          </label>
          <label class="field">
            <span>跳跃</span>
            <input type="number" id="st-avatar-jump" step="0.5" min="0" max="1500">
          </label>
        </div>

        <div class="divider"></div>
        <h3 class="inspector-h3">环境</h3>
        <div class="form-grid">
          <label class="field">
            <span>背景色</span>
            <input type="color" id="st-world-sky">
          </label>
          <label class="field">
            <span>重力</span>
            <input type="number" id="st-world-gravity" step="1">
          </label>
          <?php if ($is3d): ?>
            <label class="field">
              <span>环境光</span>
              <input type="number" id="st-world-ambient" step="0.05" min="0.1" max="2.5">
            </label>
            <label class="field">
              <span>雾浓度</span>
              <input type="number" id="st-world-fog" step="0.002" min="0" max="0.08">
            </label>
          <?php else: ?>
            <label class="field">
              <span>宽</span>
              <input type="number" id="st-world-width" step="100" min="640" max="6000">
            </label>
            <label class="field">
              <span>高</span>
              <input type="number" id="st-world-height" step="40" min="480" max="2400">
            </label>
          <?php endif; ?>
        </div>

        <div class="divider"></div>
        <h3 class="inspector-h3">联机</h3>
        <div class="form-grid">
          <label class="field field-full check-field">
            <input type="checkbox" id="st-mp-enabled">
            <span>启用多人联机</span>
          </label>
          <label class="field field-full check-field">
            <input type="checkbox" id="st-mp-chat">
            <span>启用房间聊天</span>
          </label>
          <label class="field field-full">
            <span>房间人数上限</span>
            <input type="number" id="st-mp-max" min="2" max="32" step="1">
          </label>
        </div>
      </div>

      <div class="panel-pane" id="right-script">
        <h3 class="inspector-h3">事件规则</h3>
        <div id="st-triggers-list" class="trigger-list"></div>
        <div class="trigger-add-row">
          <div class="form-grid">
            <select id="st-tr-event" aria-label="触发事件">
              <option value="onStart">开始</option>
              <option value="onCollect">收集</option>
              <option value="onCheckpoint">检查点</option>
              <option value="onGoal">终点</option>
              <option value="onHazard">陷阱</option>
            </select>
            <select id="st-tr-action" aria-label="执行动作">
              <option value="toast">提示</option>
              <option value="dialog">对话框</option>
              <option value="sound">音效</option>
              <option value="addScore">加分</option>
              <option value="submitLeaderboard">上榜</option>
              <option value="saveData">存云端</option>
            </select>
          </div>
          <div class="db-form-row">
            <input type="text" id="st-tr-value" placeholder="参数值" aria-label="规则参数">
            <button type="button" class="btn btn-tonal btn-xs" id="st-tr-add-btn">添加</button>
          </div>
        </div>

        <div class="divider"></div>
        <h3 class="inspector-h3">ZenScript</h3>
        <div class="snippet-wrap">
          <button type="button" class="btn btn-outline btn-xs" data-insert-snippet="toast">+ ui.toast</button>
          <button type="button" class="btn btn-outline btn-xs" data-insert-snippet="dialog">+ ui.dialog</button>
          <button type="button" class="btn btn-outline btn-xs" data-insert-snippet="audio">+ audio.play</button>
          <button type="button" class="btn btn-outline btn-xs" data-insert-snippet="db">+ db.set</button>
          <button type="button" class="btn btn-outline btn-xs" data-insert-snippet="lb">+ leaderboard</button>
        </div>
        <textarea id="st-script-editor" class="code-editor" rows="13" spellcheck="false" aria-label="ZenScript 代码编辑器"></textarea>
      </div>

      <div class="panel-pane" id="right-db">
        <div class="db-quota-box">
          <div class="db-quota-head">
            <strong>ZenDB</strong>
            <span id="db-quota-text">—</span>
          </div>
          <div class="db-key-row">
            <code id="db-api-key"><?= e($game['api_key']) ?></code>
            <button type="button" class="btn btn-tonal btn-xs" id="db-copy-key">复制</button>
            <button type="button" class="btn btn-outline btn-xs" id="db-rotate-key">重置</button>
          </div>
        </div>

        <div class="db-subtabs" data-tab-group="dbsub">
          <button type="button" class="chip is-active" data-tab-target="db-kv-pane">KV</button>
          <button type="button" class="chip" data-tab-target="db-col-pane">集合</button>
          <button type="button" class="chip" data-tab-target="db-lb-pane">排行</button>
          <button type="button" class="chip" data-tab-target="db-api-pane">端点</button>
        </div>

        <div class="db-pane is-active" id="db-kv-pane">
          <div class="db-form-row">
            <select id="db-kv-scope" aria-label="作用域">
              <option value="global">global</option>
              <option value="player">player</option>
            </select>
            <input type="text" id="db-kv-key" placeholder="key" aria-label="键名">
          </div>
          <div class="db-form-row">
            <input type="text" id="db-kv-val" placeholder="value / JSON" aria-label="键值">
            <button type="button" class="btn btn-primary btn-xs" id="db-kv-save">写入</button>
          </div>
          <div class="db-table-list" id="db-kv-list"></div>
        </div>

        <div class="db-pane" id="db-col-pane">
          <div class="db-form-row">
            <input type="text" id="db-col-name" value="items" placeholder="集合名" aria-label="集合名">
            <button type="button" class="btn btn-tonal btn-xs" id="db-col-load">查询</button>
          </div>
          <input type="text" id="db-col-docid" placeholder="doc_id" aria-label="文档ID">
          <textarea id="db-col-json" class="code-editor" rows="3" placeholder='{"name":"item","power":10}' aria-label="文档JSON"></textarea>
          <button type="button" class="btn btn-primary btn-xs" id="db-col-save">保存文档</button>
          <div class="db-table-list" id="db-col-list"></div>
        </div>

        <div class="db-pane" id="db-lb-pane">
          <div class="db-form-row">
            <input type="text" id="db-lb-name" value="main" placeholder="榜单名" aria-label="榜单名">
            <button type="button" class="btn btn-tonal btn-xs" id="db-lb-load">刷新</button>
            <button type="button" class="btn btn-quiet-danger btn-xs" id="db-lb-reset">清空</button>
          </div>
          <div class="db-table-list" id="db-lb-list"></div>
        </div>

        <div class="db-pane" id="db-api-pane">
          <div class="endpoint-list">
            <div class="endpoint-row">
              <code>/api/db/<?= e($game['slug']) ?>/kv</code>
              <button type="button" class="btn btn-tonal btn-xs" data-copy-text="<?= e(site_url() . '/api/db/' . $game['slug'] . '/kv') ?>">复制</button>
            </div>
            <div class="endpoint-row">
              <code>/api/db/<?= e($game['slug']) ?>/collections/items</code>
              <button type="button" class="btn btn-tonal btn-xs" data-copy-text="<?= e(site_url() . '/api/db/' . $game['slug'] . '/collections/items') ?>">复制</button>
            </div>
            <div class="endpoint-row">
              <code>/api/db/<?= e($game['slug']) ?>/leaderboard/main</code>
              <button type="button" class="btn btn-tonal btn-xs" data-copy-text="<?= e(site_url() . '/api/db/' . $game['slug'] . '/leaderboard/main') ?>">复制</button>
            </div>
          </div>
        </div>
      </div>
    </aside>
  </div>

  <textarea id="zg-studio-bootstrap" hidden><?= e((string) json_encode($studioBootstrap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?></textarea>
</div>
