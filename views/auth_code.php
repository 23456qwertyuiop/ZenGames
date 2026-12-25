<?php
declare(strict_types=1);
/** @var int $attemptsLeft */
/** @var string $csrf */
?>
<section class="auth-center" data-testid="auth-code-page">
  <div class="surface-card auth-card">
    <h1 class="card-title">输入 ZenlC 授权码</h1>
    <form method="post" action="/auth/exchange" class="stack-form">
      <input type="hidden" name="_token" value="<?= e($csrf) ?>">
      <label class="field">
        <span>8 位串码（剩余 <?= (int) $attemptsLeft ?> 次）</span>
        <input type="text" name="code" class="code-input" maxlength="12" autocomplete="one-time-code" placeholder="XXXX-XXXX" required autofocus>
      </label>
      <button type="submit" class="btn btn-primary">登录</button>
      <a class="btn btn-tonal" href="/auth/start">重新授权</a>
    </form>
  </div>
</section>
