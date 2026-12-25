<?php
declare(strict_types=1);
/** @var array $game */
/** @var array $studioBootstrap */
$is3d = ($game['engine_mode'] === '3d');
?>
<div class="studio-ide" id="studio-ide" data-engine="<?= e($game['engine_mode']) ?>">
  <div class="studio-toolbar">
    <div class="toolbar-group">
      <a class="btn btn-tonal btn-sm" href="/studio" title="返回开发者工坊">← 工坊</a>
      <input type="text" class="studio-title-input" id="st-title" value="<?= e($game['title']) ?>" maxlength="60" aria-label="游戏名称">
      <span class="badge badge-mode"><?= e(strtoupper($game['engine_mode'])) ?></span>
      <span class="badge badge-status-<?= e($game['status']) ?>" id="st-status-badge"><?= e(ZG_STATUS_LABELS[$game['status']] ?? $game['status']) ?></span>
    </div>

    <div class="toolbar-group toolbar-tools">
      <button type="button" class="tool-btn is-active" data-gizmo="translate" title="移动工具 (W)">
        <?= zg_icon('move', 16) ?><span>移动</span>
      </button>
      <?php if ($is3d): ?>
        <button type="button" class="tool-btn" data-gizmo="rotate" title="旋转工具 (E)">
          <?= zg_icon('rotate', 16) ?><span>旋转</span>
        </button>
      <?php endif; ?>
      <button type="button" class="tool-btn" data-gizmo="scale" title="缩放工具 (R)">
        <?= zg_icon('scale', 16) ?><span>缩放</span>
      </button>
      <label class="snap-toggle" title="网格对齐">
        <input type="checkbox" id="st-snap" checked>
        <span>吸附</span>
      </label>
      <button type="button" class="icon-btn" id="st-undo" title="撤销 (Ctrl+Z)"><?= zg_icon('undo', 16) ?></button>
      <button type="button" class="icon-btn" id="st-redo" title="重做 (Ctrl+Y)"><?= zg_icon('redo', 16) ?></button>
    </div>

    <div class="toolbar-group">
      <button type="button" class="btn btn-primary btn-sm" id="st-playtest-btn">
        <?= zg_icon('play', 16) ?><span id="st-playtest-label">试玩运行</span>
      </button>
      <button type="button" class="btn btn-tonal btn-sm" id="st-capture-btn" title="截取当前画面作为游戏封面">
        <?= zg_icon('camera', 16) ?><span>截封面</span>
      </button>
      <button type="button" class="btn btn-tonal btn-sm" id="st-save-btn">
        <?= zg_icon('save', 16) ?><span>保存</span>
      </button>
      <a class="btn btn-outline btn-sm" href="/api/studio/games/<?= (int) $game['id'] ?>/export" title="导出完整 .zip 游戏包">
        <?= zg_icon('download', 16) ?><span>导出ZIP</span>
      </a>
      <label class="btn btn-outline btn-sm file-trigger" title="导入 .zip 覆盖当前草稿">
        <?= zg_icon('upload', 16) ?><span>导入ZIP</span>
        <input type="file" id="st-import-zip-input" accept=".zip" hidden>
      </label>
      <button type="button" class="btn btn-primary btn-sm" id="st-submit-btn">
        <?= zg_icon('send', 16) ?><span>提交审核</span>
      </button>
    </div>
  </div>

  <div class="studio-workspace">
    <!-- 左侧：层级大纲 + 预制件与素材库 -->
    <aside class="studio-panel studio-left">
      <div class="panel-tabs" data-tab-group="left">
        <button type="button" class="panel-tab is-active" data-tab-target="left-hierarchy">场景大纲</button>
        <button type="button" class="panel-tab" data-tab-target="left-prefabs">预制件</button>
        <button type="button" class="panel-tab" data-tab-target="left-assets">素材库</button>
      </div>

      <div class="panel-pane is-active" id="left-hierarchy">
        <div class="pane-toolbar">
          <input type="search" id="st-hier-search" placeholder="筛选对象…">
          <button type="button" class="btn btn-tonal btn-xs" id="st-dup-btn" title="复制选中">复制</button>
          <button type="button" class="btn btn-quiet-danger btn-xs" id="st-del-btn" title="删除选中">删除</button>
        </div>
        <div class="hierarchy-list" id="st-hierarchy-list"></div>
      </div>

      <div class="panel-pane" id="left-prefabs">
        <div class="pane-hint">点击即可添加到场景中心</div>
        <div class="prefab-grid" id="st-prefab-grid">
          <?php if ($is3d): ?>
            <button type="button" class="prefab-btn" data-add-prefab="box">立方体平台</button>
            <button type="button" class="prefab-btn" data-add-prefab="sphere">球体</button>
            <button type="button" class="prefab-btn" data-add-prefab="cylinder">圆柱/柱子</button>
            <button type="button" class="prefab-btn" data-add-prefab="spawn">出生点</button>
            <button type="button" class="prefab-btn" data-add-prefab="checkpoint">检查点</button>
            <button type="button" class="prefab-btn" data-add-prefab="coin">星币/收集物</button>
            <button type="button" class="prefab-btn" data-add-prefab="bounce">弹跳板</button>
            <button type="button" class="prefab-btn" data-add-prefab="moving">移动平台</button>
            <button type="button" class="prefab-btn" data-add-prefab="hazard">熔岩/陷阱</button>
            <button type="button" class="prefab-btn" data-add-prefab="goal">终点传送门</button>
            <button type="button" class="prefab-btn" data-add-prefab="npc">对话 NPC</button>
            <button type="button" class="prefab-btn" data-add-prefab="tree">装饰树木</button>
            <button type="button" class="prefab-btn" data-add-prefab="light">点光源</button>
          <?php else: ?>
            <button type="button" class="prefab-btn" data-add-prefab="platform">地面/墙体</button>
            <button type="button" class="prefab-btn" data-add-prefab="spawn">出生点</button>
            <button type="button" class="prefab-btn" data-add-prefab="checkpoint">检查点</button>
            <button type="button" class="prefab-btn" data-add-prefab="coin">金币/宝石</button>
            <button type="button" class="prefab-btn" data-add-prefab="bounce">弹簧板</button>
            <button type="button" class="prefab-btn" data-add-prefab="moving">移动平台</button>
            <button type="button" class="prefab-btn" data-add-prefab="hazard">陷阱/熔岩</button>
            <button type="button" class="prefab-btn" data-add-prefab="goal">终点旗/门</button>
            <button type="button" class="prefab-btn" data-add-prefab="npc">对话 NPC</button>
          <?php endif; ?>
        </div>
      </div>

      <div class="panel-pane" id="left-assets">
        <div class="pane-hint">支持上传 3D 模型（.glb）、贴图/封面图片（PNG/JPG/WEBP）与音频（WAV/MP3）。</div>
        <div class="asset-upload-row">
          <label class="btn btn-primary btn-xs file-trigger">
            <?= zg_icon('upload', 14) ?><span>上传素材</span>
            <input type="file" id="st-asset-upload" accept=".glb,.png,.jpg,.jpeg,.webp,.wav,.mp3,.ogg" hidden>
          </label>
          <label class="btn btn-tonal btn-xs file-trigger">
            <span>上传封面图</span>
            <input type="file" id="st-cover-upload" accept=".png,.jpg,.jpeg,.webp" hidden>
          </label>
        </div>
        <div class="asset-list" id="st-asset-list"></div>
      </div>
    </aside>

    <!-- 中间：可视化 3D / 2D 视口 + 实时试玩 + 控制台 -->
    <section class="studio-center">
      <div class="studio-viewport-box" id="st-viewport-box">
        <div class="viewport-canvas-host" id="st-canvas-host"></div>

        <div class="studio-vp-badge" id="st-vp-mode-badge">编辑模式 · <?= $is3d ? 'Three.js 3D 视口（左键选物 · 右键旋转 · 滚轮缩放）' : '2D 可视化舞台（点击选中 · 拖拽移动）' ?></div>

        <div class="hud-overlay" id="st-play-hud" hidden>
          <div class="hud-top-left">
            <div class="hud-pill">试玩分数 <strong id="st-hud-score">0</strong></div>
            <div class="hud-pill">收集 <strong id="st-hud-coins">0</strong></div>
            <div class="hud-pill">用时 <strong id="st-hud-time">0.0s</strong></div>
          </div>
          <div class="hud-top-right">
            <?php if ($is3d): ?>
              <button type="button" class="btn btn-tonal btn-xs" id="st-play-cam-btn">切换视角 (V)</button>
            <?php endif; ?>
            <button type="button" class="btn btn-primary btn-xs" id="st-stop-test-btn">停止试玩</button>
          </div>
        </div>

        <div class="game-dialog-overlay" id="st-game-dialog" hidden>
          <div class="game-dialog-card">
            <div class="game-dialog-text" id="st-game-dialog-text"></div>
            <button type="button" class="btn btn-primary btn-sm" id="st-game-dialog-close">继续</button>
          </div>
        </div>
      </div>

      <div class="studio-console">
        <div class="console-head">
          <span>开发控制台与状态</span>
          <span id="st-save-state" class="muted-inline">未修改</span>
        </div>
        <div class="console-log" id="st-console-log"></div>
      </div>
    </section>

    <!-- 右侧：属性 / 世界与角色 / 逻辑脚本 / 开发者云数据库 -->
    <aside class="studio-panel studio-right">
      <div class="panel-tabs" data-tab-group="right">
        <button type="button" class="panel-tab is-active" data-tab-target="right-props">属性</button>
        <button type="button" class="panel-tab" data-tab-target="right-world">世界</button>
        <button type="button" class="panel-tab" data-tab-target="right-script">脚本</button>
        <button type="button" class="panel-tab" data-tab-target="right-db">数据库</button>
      </div>

      <!-- Tab 1: 选中对象属性 & 作品信息 -->
      <div class="panel-pane is-active" id="right-props">
        <div id="st-obj-inspector">
          <div class="muted-note">在视口或左侧大纲中选择一个对象以编辑属性。</div>
        </div>

        <div class="divider"></div>
        <h3 class="inspector-h3">作品上架信息</h3>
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
            <span>封面底色</span>
            <input type="color" id="st-cover-color" value="<?= e($game['cover_color']) ?>">
          </label>
          <label class="field field-full">
            <span>一句话简介</span>
            <input type="text" id="st-summary" maxlength="200" value="<?= e($game['summary']) ?>" placeholder="展示在首页卡片上的简介">
          </label>
          <label class="field field-full">
            <span>详细说明</span>
            <textarea id="st-description" rows="3" maxlength="2000" placeholder="玩法介绍与操作说明"><?= e($game['description']) ?></textarea>
          </label>
          <label class="field field-full">
            <span>标签（逗号分隔）</span>
            <input type="text" id="st-tags" maxlength="120" value="<?= e($game['tags']) ?>" placeholder="3D,跑酷,联机排行">
          </label>
        </div>
        <?php if ($game['review_note'] !== ''): ?>
          <div class="review-note-box">上次审核反馈：<?= e($game['review_note']) ?></div>
        <?php endif; ?>
      </div>

      <!-- Tab 2: 世界参数、镜头与统一角色 -->
      <div class="panel-pane" id="right-world">
        <h3 class="inspector-h3">相机与视角</h3>
        <div class="form-grid">
          <label class="field field-full">
            <span>默认视角模式</span>
            <select id="st-camera-mode">
              <?php if ($is3d): ?>
                <option value="third_person">第三人称跟随（推荐·统一角色）</option>
                <option value="first_person">第一人称视角</option>
                <option value="top_down">3D 俯视视角</option>
                <option value="fixed">固定机位</option>
              <?php else: ?>
                <option value="side_2d">2D 横版卷轴（含重力跳跃）</option>
                <option value="top_down">2D 俯视角探索（四方向移动）</option>
                <option value="fixed">2D 固定镜头</option>
              <?php endif; ?>
            </select>
          </label>
          <?php if ($is3d): ?>
            <label class="field">
              <span>镜距</span>
              <input type="number" id="st-cam-dist" step="0.5" min="3" max="30">
            </label>
            <label class="field">
              <span>机位高度</span>
              <input type="number" id="st-cam-height" step="0.5" min="1" max="20">
            </label>
            <label class="field field-full check-field">
              <input type="checkbox" id="st-cam-allow-switch">
              <span>允许玩家按 V 自由切换第一/第三人称</span>
            </label>
          <?php endif; ?>
        </div>

        <div class="divider"></div>
        <h3 class="inspector-h3">统一角色（ZenAvatar）</h3>
        <div class="form-grid">
          <label class="field field-full check-field">
            <input type="checkbox" id="st-avatar-use-player">
            <span>使用玩家自己的统一角色外观</span>
          </label>
          <label class="field">
            <span>移动速度</span>
            <input type="number" id="st-avatar-speed" step="0.5" min="1" max="1000">
          </label>
          <label class="field">
            <span>跳跃力度</span>
            <input type="number" id="st-avatar-jump" step="0.5" min="0" max="1500">
          </label>
        </div>

        <div class="divider"></div>
        <h3 class="inspector-h3">环境与物理</h3>
        <div class="form-grid">
          <label class="field">
            <span>天空/背景色</span>
            <input type="color" id="st-world-sky">
          </label>
          <label class="field">
            <span>重力加速度</span>
            <input type="number" id="st-world-gravity" step="1">
          </label>
          <?php if ($is3d): ?>
            <label class="field">
              <span>环境光强度</span>
              <input type="number" id="st-world-ambient" step="0.05" min="0.1" max="2.5">
            </label>
            <label class="field">
              <span>雾浓度</span>
              <input type="number" id="st-world-fog" step="0.002" min="0" max="0.08">
            </label>
          <?php else: ?>
            <label class="field">
              <span>舞台宽度</span>
              <input type="number" id="st-world-width" step="100" min="640" max="6000">
            </label>
            <label class="field">
              <span>舞台高度</span>
              <input type="number" id="st-world-height" step="40" min="480" max="2400">
            </label>
          <?php endif; ?>
        </div>
      </div>

      <!-- Tab 3: 可视化事件 + ZenScript 安全脚本 -->
      <div class="panel-pane" id="right-script">
        <h3 class="inspector-h3">快捷触发规则</h3>
        <div id="st-triggers-list" class="trigger-list"></div>
        <div class="trigger-add-row">
          <select id="st-tr-event">
            <option value="onStart">游戏开始时</option>
            <option value="onCollect">收集物品时</option>
            <option value="onCheckpoint">触碰检查点</option>
            <option value="onGoal">到达终点时</option>
            <option value="onHazard">触碰陷阱时</option>
          </select>
          <select id="st-tr-action">
            <option value="toast">弹出提示</option>
            <option value="dialog">显示对话框</option>
            <option value="sound">播放音效</option>
            <option value="addScore">增加分数</option>
            <option value="submitLeaderboard">提交排行榜</option>
            <option value="saveData">写入云存档</option>
          </select>
          <input type="text" id="st-tr-value" placeholder="参数值（如文本/分值/榜名）">
          <button type="button" class="btn btn-tonal btn-xs" id="st-tr-add-btn">添加规则</button>
        </div>

        <div class="divider"></div>
        <div class="card-title-row">
          <h3 class="inspector-h3">ZenScript 脚本</h3>
          <div class="snippet-row">
            <button type="button" class="btn btn-outline btn-xs" data-insert-snippet="toast">提示</button>
            <button type="button" class="btn btn-outline btn-xs" data-insert-snippet="db">云存档</button>
            <button type="button" class="btn btn-outline btn-xs" data-insert-snippet="lb">排行榜</button>
          </div>
        </div>
        <textarea id="st-script-editor" class="code-editor" rows="12" spellcheck="false"></textarea>
        <div class="pane-hint">
          支持事件：<code>on("start"|"collect"|"checkpoint"|"goal"|"hazard")</code><br>
          内置 SDK：<code>ui.toast(msg)</code> · <code>ui.dialog(msg)</code> · <code>ui.addScore(n)</code> · <code>audio.play("coin"|"jump"|"win"|"hit")</code> · <code>db.set("player", k, v)</code> · <code>leaderboard.submit("main")</code> · <code>player.setSpeed(n)</code>
        </div>
      </div>

      <!-- Tab 4: 开发者专属云数据库 (ZenDB) -->
      <div class="panel-pane" id="right-db">
        <div class="db-quota-box">
          <div class="db-quota-head">
            <strong>ZenDB 专属数据库</strong>
            <span id="db-quota-text">加载中…</span>
          </div>
          <div class="db-key-row">
            <code id="db-api-key"><?= e($game['api_key']) ?></code>
            <button type="button" class="btn btn-tonal btn-xs" id="db-copy-key">复制密钥</button>
            <button type="button" class="btn btn-outline btn-xs" id="db-rotate-key">重置</button>
          </div>
        </div>

        <div class="db-subtabs" data-tab-group="dbsub">
          <button type="button" class="chip is-active" data-tab-target="db-kv-pane">KV 键值</button>
          <button type="button" class="chip" data-tab-target="db-col-pane">集合文档</button>
          <button type="button" class="chip" data-tab-target="db-lb-pane">排行榜</button>
        </div>

        <div class="db-pane is-active" id="db-kv-pane">
          <div class="db-form-row">
            <select id="db-kv-scope">
              <option value="global">global（全局）</option>
              <option value="player">player（我的存档）</option>
            </select>
            <input type="text" id="db-kv-key" placeholder="键名，如 motd">
          </div>
          <div class="db-form-row">
            <input type="text" id="db-kv-val" placeholder="值（文本或 JSON）">
            <button type="button" class="btn btn-primary btn-xs" id="db-kv-save">写入</button>
          </div>
          <div class="db-table-list" id="db-kv-list"></div>
        </div>

        <div class="db-pane" id="db-col-pane">
          <div class="db-form-row">
            <input type="text" id="db-col-name" value="items" placeholder="集合名（如 items）">
            <button type="button" class="btn btn-tonal btn-xs" id="db-col-load">查询</button>
          </div>
          <div class="db-form-row">
            <input type="text" id="db-col-docid" placeholder="文档ID（留空自动生成）">
          </div>
          <textarea id="db-col-json" class="code-editor" rows="3" placeholder='{"name":"星光剑","power":50}'></textarea>
          <button type="button" class="btn btn-primary btn-xs" id="db-col-save">保存文档</button>
          <div class="db-table-list" id="db-col-list"></div>
        </div>

        <div class="db-pane" id="db-lb-pane">
          <div class="db-form-row">
            <input type="text" id="db-lb-name" value="main" placeholder="榜单名（默认 main）">
            <button type="button" class="btn btn-tonal btn-xs" id="db-lb-load">刷新</button>
            <button type="button" class="btn btn-quiet-danger btn-xs" id="db-lb-reset">清空</button>
          </div>
          <div class="db-table-list" id="db-lb-list"></div>
        </div>

        <div class="divider"></div>
        <div class="pane-hint">
          HTTP REST 端点（请求头带 <code>X-Game-Key</code>）：<br>
          <code>GET/POST /api/db/<?= e($game['slug']) ?>/kv</code><br>
          <code>GET/POST /api/db/<?= e($game['slug']) ?>/collections/{name}</code><br>
          <code>GET/POST /api/db/<?= e($game['slug']) ?>/leaderboard/main</code>
        </div>
      </div>
    </aside>
  </div>

  <textarea id="zg-studio-bootstrap" hidden><?= e((string) json_encode($studioBootstrap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?></textarea>
</div>
