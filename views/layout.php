<?php
declare(strict_types=1);
require_once ZG_ROOT . '/views/partials/icons.php';

/** @var string $pageTitle */
/** @var string $content */
/** @var string $theme */
/** @var array|null $user */
/** @var array|null $flash */
/** @var string $csrf */
/** @var bool $isAdmin */
$nav = $nav ?? 'home';
$fullBleed = !empty($fullBleed);
$embedMode = !empty($embedMode);
$extraScripts = $extraScripts ?? [];
?>
<!doctype html>
<html lang="zh-CN" data-theme="<?= e($theme) ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="csrf-token" content="<?= e($csrf) ?>">
  <meta name="theme-color" content="#f3f8fe">
  <title><?= e($pageTitle) ?></title>
  <link rel="icon" type="image/png" sizes="32x32" href="/assets/favicon-32.png">
  <link rel="apple-touch-icon" sizes="180x180" href="/assets/apple-touch-icon.png">
  <link rel="stylesheet" href="/assets/app.css?v=10">
</head>
<body class="zg-body<?= $fullBleed ? ' zg-fullbleed' : '' ?><?= $embedMode ? ' zg-embed' : '' ?><?= !empty($appBack) ? ' zg-app-back' : '' ?>" data-page="<?= e($nav) ?>">
<?php if (!$embedMode): ?>
  <header class="topbar">
    <div class="topbar-inner<?= $fullBleed ? ' topbar-wide' : ' container' ?>">
      <a class="brand" href="/" data-testid="brand-link">
        <img class="brand-logo" src="/assets/logo.png" alt="ZenGames" width="32" height="32">
        <span class="brand-text"><?= e(site_name()) ?></span>
      </a>

      <nav class="main-nav" aria-label="主导航">
        <a class="nav-pill<?= $nav === 'ranked' ? ' is-active' : '' ?>" href="/" data-testid="nav-ranked">
          <?= zg_icon('trophy', 18) ?><span>躲猫猫</span>
        </a>
        <a class="nav-pill<?= $nav === 'arcade' ? ' is-active' : '' ?>" href="/arcade" data-testid="nav-arcade">
          <?= zg_icon('gamepad', 18) ?><span>自制图</span>
        </a>
        <a class="nav-pill<?= $nav === 'studio' ? ' is-active' : '' ?>" href="/studio" data-testid="nav-studio">
          <?= zg_icon('wrench', 18) ?><span>创作</span>
        </a>
        <?php if ($user !== null): ?>
          <a class="nav-pill<?= $nav === 'account' ? ' is-active' : '' ?>" href="/account" data-testid="nav-account">
            <?= zg_icon('user', 18) ?><span>角色</span>
          </a>
        <?php endif; ?>
        <?php if ($isAdmin): ?>
          <a class="nav-pill<?= $nav === 'admin' ? ' is-active' : '' ?>" href="/admin" data-testid="nav-admin">
            <?= zg_icon('shield', 18) ?><span>审核后台</span>
          </a>
        <?php endif; ?>
      </nav>

      <div class="topbar-actions">
        <div class="theme-picker" data-theme-picker>
          <button type="button" class="icon-btn" data-theme-toggle aria-label="主题">
            <?= zg_icon('palette', 18) ?>
          </button>
          <div class="theme-popover" hidden>
            <div class="theme-grid">
              <?php foreach (ZG_THEMES as $tk): ?>
                <button type="button" class="theme-chip<?= $theme === $tk ? ' is-active' : '' ?>" data-set-theme="<?= e($tk) ?>">
                  <span class="theme-dot theme-dot-<?= e($tk) ?>"></span>
                  <span><?= e($tk) ?></span>
                </button>
              <?php endforeach; ?>
            </div>
          </div>
        </div>

        <?php if ($user !== null): ?>
          <a class="user-chip" href="/account" data-testid="user-chip">
            <span class="user-avatar-dot" data-bg="<?= e($user['avatar']['torsoColor'] ?? '#1873d3') ?>"></span>
            <span class="user-chip-name"><?= e($user['display_name']) ?></span>
          </a>
          <form method="post" action="/logout" class="inline-form">
            <input type="hidden" name="_token" value="<?= e($csrf) ?>">
            <button type="submit" class="btn btn-tonal btn-sm" data-testid="logout-btn">退出</button>
          </form>
        <?php else: ?>
          <a class="btn btn-primary btn-sm" href="/auth/start" data-testid="login-btn">登录</a>
        <?php endif; ?>
      </div>
    </div>
  </header>
<?php endif; ?>

  <main class="<?= $fullBleed ? 'studio-shell-main' : 'container main-content' ?>">
    <?php if ($flash !== null): ?>
      <div class="flash-banner flash-<?= e($flash['type'] === 'error' ? 'error' : 'success') ?>" role="status" aria-live="polite" data-testid="flash-banner">
        <span><?= e((string) $flash['message']) ?></span>
      </div>
    <?php endif; ?>

    <?= $content ?>
  </main>

<?php if (!$fullBleed && !$embedMode): ?>
  <footer class="site-footer">
    <div class="container footer-inner">
      <div class="footer-brand">
        <img class="footer-logo" src="/assets/logo.png" alt="ZenGames" width="20" height="20">
        <span><?= e(site_name()) ?></span>
      </div>
      <div class="footer-links">
        <a href="/">躲猫猫</a>
        <a href="/arcade">自制图</a>
        <a href="/studio">创作</a>
        <?php if ($isAdmin): ?><a href="/admin">审核后台</a><?php endif; ?>
      </div>
    </div>
  </footer>

  <nav class="mobile-bottom-nav" aria-label="移动端导航">
    <a class="mb-item<?= $nav === 'ranked' ? ' is-active' : '' ?>" href="/">
      <?= zg_icon('trophy', 20) ?><span>躲猫猫</span>
    </a>
    <a class="mb-item<?= $nav === 'arcade' ? ' is-active' : '' ?>" href="/arcade">
      <?= zg_icon('gamepad', 20) ?><span>自制图</span>
    </a>
    <a class="mb-item<?= $nav === 'studio' ? ' is-active' : '' ?>" href="/studio">
      <?= zg_icon('wrench', 20) ?><span>创作</span>
    </a>
    <a class="mb-item<?= $nav === 'account' ? ' is-active' : '' ?>" href="<?= $user !== null ? '/account' : '/auth/start' ?>">
      <?= zg_icon('user', 20) ?><span><?= $user !== null ? '角色' : '登录' ?></span>
    </a>
    <?php if ($isAdmin): ?>
      <a class="mb-item<?= $nav === 'admin' ? ' is-active' : '' ?>" href="/admin">
        <?= zg_icon('shield', 20) ?><span>后台</span>
      </a>
    <?php endif; ?>
  </nav>
<?php endif; ?>

  <div id="zg-toast-root" class="toast-root" aria-live="polite"></div>

  <script src="/assets/app.js?v=2" defer></script>
<?php foreach ($extraScripts as $sc): ?>
  <script src="<?= e((string) $sc['src']) ?>"<?= !empty($sc['type']) ? ' type="' . e((string) $sc['type']) . '"' : ' defer' ?>></script>
<?php endforeach; ?>
</body>
</html>
