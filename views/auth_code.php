<?php
declare(strict_types=1);
/** @var int $attemptsLeft */
/** @var string $csrf */
?>
<section class="auth-center">
  <div class="surface-card auth-card">
    <h1 class="card-title">输入 ZenlC 授权码</h1>
    <p class="muted-note">请将 ZenlC 授权页面显示的 8 位串码（格式如 <code>XXXX-XXXX</code>）粘贴至下方完成登录。</p>
    <form method="post" action="/auth/exchange" class="stack-form">
      <input type="hidden" name="_token" value="<?= e($csrf) ?>">
      <label class="field">
        <span>8 位授权码</span>
        <input type="text" name="code" class="code-input" maxlength="12" autocomplete="one-time-code" placeholder="XXXX-XXXX" required autofocus>
      </label>
      <div class="muted-note">剩余尝试次数：<?= (int) $attemptsLeft ?></div>
      <button type="submit" class="btn btn-primary">验证并登录</button>
      <a class="btn btn-tonal" href="/auth/start">重新发起 ZenlC 授权</a>
    </form>
  </div>
</section>
