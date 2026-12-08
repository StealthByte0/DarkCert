<?php /** @var array<string, array<string, string>> $commands */ ?>
<?= \DarkCert\Core\View::partial('partials/page_head', ['icon' => 'terminal', 'heading' => 'Comandos', 'sub' => 'Comandos de OpenSSL y Java keytool listos para copiar.']) ?>
<?php foreach ($commands as $group => $items): ?>
    <div class="panel">
        <div class="section-title"><?= e($group) ?></div>
        <?php foreach ($items as $label => $cmd): ?>
            <div class="mb-3">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <span class="small"><?= e($label) ?></span>
                    <button type="button" class="btn btn-ghost js-copy" data-copy="<?= e($cmd) ?>"><?= icon('copy', 'me-1') ?>Copiar</button>
                </div>
                <code class="codeblock"><?= e($cmd) ?></code>
            </div>
        <?php endforeach; ?>
    </div>
<?php endforeach; ?>
