<?php
declare(strict_types=1);
/** @var array $user */
/** @var array $myGames */
/** @var string $csrf */
$av = $user['avatar'];
?>
<section class="section-block" data-testid="account-page">
  <h1 class="page-h1">角色与账号</h1>
  <div class="account-grid">
    <div class="surface-card">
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

        <form method="post" action="/account/avatar" class="form-grid" id="avatar-form" data-testid="avatar-form">
          <input type="hidden" name="_token" value="<?= e($csrf) ?>">
          <label class="field">
            <span>头部</span>
            <input type="color" name="headColor" value="<?= e($av['headColor']) ?>" data-av-bind="head">
          </label>
          <label class="field">
            <span>上衣</span>
            <input type="color" name="torsoColor" value="<?= e($av['torsoColor']) ?>" data-av-bind="torso">
          </label>
          <label class="field">
            <span>手臂</span>
            <input type="color" name="armColor" value="<?= e($av['armColor']) ?>" data-av-bind="arm">
          </label>
          <label class="field">
            <span>腿部</span>
            <input type="color" name="legColor" value="<?= e($av['legColor']) ?>" data-av-bind="leg">
          </label>
          <label class="field">
            <span>面镜</span>
            <input type="color" name="visorColor" value="<?= e($av['visorColor']) ?>" data-av-bind="visor">
          </label>
          <label class="field">
            <span>饰品</span>
            <?php $canCrown = !empty($user['can_wear_crown']); ?>
            <select name="accessory" data-av-bind="accessory">
              <?php foreach (['none' => '无', 'cap' => '鸭舌帽', 'crown' => ($canCrown ? '皇冠（第1名专属）' : '皇冠（仅第1名）'), 'halo' => '光环', 'backpack' => '背包'] as $ak => $al): ?>
                <option value="<?= e($ak) ?>"<?= $av['accessory'] === $ak ? ' selected' : '' ?><?= ($ak === 'crown' && !$canCrown) ? ' disabled' : '' ?>><?= e($al) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label class="field field-full">
            <span>签名</span>
            <input type="text" name="bio" maxlength="200" value="<?= e((string) $user['bio']) ?>">
          </label>
          <div class="field field-full">
            <button type="submit" class="btn btn-primary">保存</button>
          </div>
        </form>
      </div>
    </div>

    <aside class="surface-card">
      <dl class="kv-dl">
        <dt>昵称</dt><dd><?= e($user['display_name']) ?></dd>
        <dt>ID</dt><dd><code><?= e($user['zenlc_id']) ?></code></dd>
        <dt>角色</dt><dd><?= is_admin($user) ? '管理员' : '开发者' ?></dd>
        <dt>主题</dt><dd><?= e($user['theme_key']) ?></dd>
        <dt>作品</dt><dd><?= count($myGames) ?></dd>
      </dl>
      <div class="stack-actions">
        <a class="btn btn-primary btn-sm" href="/studio">开发工坊</a>
        <?php if (is_admin($user)): ?>
          <a class="btn btn-tonal btn-sm" href="/admin">审核后台</a>
        <?php endif; ?>
      </div>
    </aside>
  </div>
</section>
