<?php /** @var string $op @var bool $available */
$ops = require BASE_PATH . '/app/Views/keytool/_ops.php'; ?>
<div class="d-flex flex-wrap gap-2 mb-4">
    <a class="btn btn-ghost" href="<?= e(url('/keytool')) ?>"><?= icon('coffee', 'me-1') ?>Keytool</a>
    <?php foreach ($ops as $key => [$ico, $name]): ?>
        <a class="btn btn-ghost<?= $op === $key ? ' active-op' : '' ?>" href="<?= e(url('/keytool/' . $key)) ?>"><?= e($name) ?></a>
    <?php endforeach; ?>
</div>
<?php if (!$available): ?>
    <div class="alert alert-warning">
        <strong>keytool no está instalado en el servidor.</strong> Instala Java (por ejemplo <code>apt install default-jre-headless</code>)
        para usar estas opciones.
    </div>
<?php endif; ?>
