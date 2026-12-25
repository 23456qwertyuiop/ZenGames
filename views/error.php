<?php
declare(strict_types=1);
/** @var int $status */
/** @var string $heading */
/** @var string $message */
?>
<section class="auth-center">
  <div class="surface-card auth-card">
    <div class="badge badge-mode">HTTP <?= (int) $status ?></div>
    <h1 class="page-h1"><?= e($heading) ?></h1>
    <p class="body-text"><?= e($message) ?></p>
    <div class="empty-actions">
      <a class="btn btn-primary" href="/">返回首页</a>
      <a class="btn btn-tonal" href="/studio">开发者工坊</a>
    </div>
  </div>
</section>
