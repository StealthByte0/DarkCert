<?php /** @var bool $available @var string $op */ use DarkCert\Core\View;
$ops = require __DIR__ . '/_ops.php'; ?>
<?= View::partial('partials/page_head', ['icon' => 'coffee', 'heading' => 'Java Keytool', 'sub' => 'Las operaciones de CertWizard, en web. Para Tomcat, WebLogic, JBoss, Spring Boot y cualquier app Java.']) ?>
<?php if (!$available): ?>
    <div class="alert alert-warning"><strong>keytool no está instalado en el servidor.</strong> Instala Java (por ejemplo <code>apt install default-jre-headless</code>) para usar estas opciones.</div>
<?php endif; ?>

<div class="panel">
    <div class="section-title">Flujo típico</div>
    <ol class="flow">
        <li><strong>1. Crear JKS</strong>Llave + CSR. Envía el .csr a tu CA.</li>
        <li><strong>2. La CA firma</strong>Te regresa el certificado (.cer) y su cadena.</li>
        <li><strong>3. Importar</strong>Sube el JKS y el .cer; descargas el JKS listo.</li>
        <li><strong>4. Confianza</strong>Agrega ROOT y CA al cacerts de los clientes Java.</li>
    </ol>
</div>

<div class="row g-3">
    <?php foreach ($ops as $key => [$ico, $name, $desc]): ?>
        <div class="col-md-6 col-xl-4">
            <a class="tool-card" href="<?= e(url('/keytool/' . $key)) ?>">
                <span class="tool-icon"><?= icon($ico, '') ?></span>
                <span><h6><?= e($name) ?></h6><p><?= e($desc) ?></p></span>
            </a>
        </div>
    <?php endforeach; ?>
</div>
