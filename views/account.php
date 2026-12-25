<?php
declare(strict_types=1);
/** @var array $user */
/** @var array $myGames */
/** @var string $csrf */
$av = $user['avatar'];
?>
<section class="section-block">
  <h1 class="page-h1">统一角色与个人中心</h1>
  <div class="account-grid">
    <div class="surface-card">
      <h2 class="card-title">自定义 ZenAvatar 统一角色</h2>
      <p class="muted-note">你的角色配色与饰品将同步应用在所有支持统一角色的 3D 与 2D 游戏中。</p>

      <div class="avatar-editor-wrap">
        <div class="avatar-preview-stage" id="avatar-preview-stage">
          <div class="av-figure">
            <div class="av-accessory av-acc-<?= e($av['accessory']) ?>" id="av-prev-acc"></div>
            <div class="av-head" id="av-prev-head" data-bg="<?= e($av['headColor']) ?>">
              <div class="av-visor" id="av-prev-visor" data-bg="<?= e($av['visorColor']) ?>"></div>
            </div>
            <div class="av-body-row">
              <div class="av-arm" id="av-prev-arm-l" data-bg="<?= e($av['armColor']) ?>"></div>
              <div class="av-torso" id="av-prev-torso" data-bg="<?= e($av['torsoColor']) ?>"></div>
              <div class="av-arm" id="av-prev-arm-r" data-bg="<?= e($av['armColor']) ?>"></div>
            </div>
            <div class="av-legs-row">
              <div class="av-leg" id="av-prev-leg-l" data-bg="<?= e($av['legColor']) ?>"></div>
              <div class="av-leg" id="av-prev-leg-r" data-bg="<?= e($av['legColor']) ?>"></div>
            </div>
          </div>
          <div class="av-nameplate"><?= e($user['display_name']) ?></div>
        </div>

        <form method="post" action="/account/avatar" class="form-grid" id="avatar-form">
          <input type="hidden" name="_token" value="<?= e($csrf) ?>">
          <label class="field">
            <span>头部颜色</span>
            <input type="color" name="headColor" value="<?= e($av['headColor']) ?>" data-av-bind="head">
          </label>
          <label class="field">
            <span>上衣颜色</span>
            <input type="color" name="torsoColor" value="<?= e($av['torsoColor']) ?>" data-av-bind="torso">
          </label>
          <label class="field">
            <span>手臂颜色</span>
            <input type="color" name="armColor" value="<?= e($av['armColor']) ?>" data-av-bind="arm">
          </label>
          <label class="field">
            <span>腿部颜色</span>
            <input type="color" name="legColor" value="<?= e($av['legColor']) ?>" data-av-bind="leg">
          </label>
          <label class="field">
            <span>眼罩/面镜色</span>
            <input type="color" name="visorColor" value="<?= e($av['visorColor']) ?>" data-av-bind="visor">
          </label>
          <label class="field">
            <span>头饰/饰品</span>
            <select name="accessory" data-av-bind="accessory">
              <?php foreach (['none' => '无饰品', 'cap' => '鸭舌帽', 'crown' => '金色皇冠', 'halo' => '星光光环', 'backpack' => '探索背包'] as $ak => $al): ?>
                <option value="<?= e($ak) ?>"<?= $av['accessory'] === $ak ? ' selected' : '' ?>><?= e($al) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label class="field field-full">
            <span>个人签名</span>
            <input type="text" name="bio" maxlength="200" value="<?= e((string) $user['bio']) ?>" placeholder="介绍一下你自己">
          </label>
          <div class="field field-full">
            <button type="submit" class="btn btn-primary">保存角色外观与资料</button>
          </div>
        </form>
      </div>
    </div>

    <aside class="surface-card">
      <h2 class="card-title">账号信息</h2>
      <dl class="kv-dl">
        <dt>昵称</dt><dd><?= e($user['display_name']) ?></dd>
        <dt>ZenlC ID</dt><dd><code><?= e($user['zenlc_id']) ?></code></dd>
        <dt>身份</dt><dd><?= is_admin($user) ? '平台管理员' : '玩家 / 开发者' ?></dd>
        <dt>主题</dt><dd><?= e($user['theme_key']) ?></dd>
        <dt>我的作品</dt><dd><?= count($myGames) ?> 款</dd>
      </dl>
      <div class="stack-actions">
        <a class="btn btn-primary btn-sm" href="/studio">前往开发者工坊</a>
        <?php if (is_admin($user)): ?>
          <a class="btn btn-tonal btn-sm" href="/admin">打开管理后台</a>
        <?php endif; ?>
      </div>
    </aside>
  </div>
</section>
