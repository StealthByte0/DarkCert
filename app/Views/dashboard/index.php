<?php /** @var string|null $opensslVersion @var bool $keytool @var bool $pq @var string $username */
$menu = require BASE_PATH . '/config/menu.php'; ?>
<div class="panel">
    <div class="radar-hero">
        <div class="radar" aria-hidden="true">
            <div class="radar-sweep"></div>
            <span class="blip b1"></span>
            <span class="blip b2<?= $keytool ? '' : ' warn' ?>"></span>
            <span class="blip b3"></span>
            <span class="blip b4<?= $pq ? '' : ' warn' ?>"></span>
            <span class="blip b5"></span>
            <div class="radar-core"></div>
        </div>
        <div>
            <h1 class="hud-title">DarkCert</h1>
            <p class="hud-sub mb-4">
                Generador de certificados SSL/TLS: CSR, CA propia, mTLS, post-cuántico, formatos y Java keytool, sin recordar comandos.
                Todo se procesa en una carpeta temporal privada que se borra al terminar.
            </p>
            <ul class="hud-stats">
                <li><span class="k">Operador</span><span class="v"><?= e($username) ?></span></li>
                <li><span class="k">OpenSSL</span>
                    <?= $opensslVersion ? '<span class="s-ok">● ' . e($opensslVersion) . '</span>' : '<span class="s-warn">● no encontrado</span>' ?></li>
                <li><span class="k">Java keytool</span>
                    <?= $keytool ? '<span class="s-ok">● en línea</span>' : '<span class="s-warn">● no instalado</span>' ?></li>
                <li><span class="k">Post-cuántico</span>
                    <?= $pq ? '<span class="s-ok">● ML-DSA / ML-KEM listo</span>' : '<span class="s-warn">● requiere OpenSSL 3.5+</span>' ?></li>
                <li><span class="k">Almacenamiento</span><span class="v">sin llaves en disco</span></li>
            </ul>
        </div>
    </div>
</div>

<?php foreach ($menu as $group => $items): ?>
    <div class="section-title mt-4"><?= e($group) ?></div>
    <div class="row g-3">
        <?php foreach ($items as [$path, $ico, $name, $desc]): ?>
            <div class="col-md-6 col-xl-4">
                <a class="tool-card" href="<?= e(url($path)) ?>">
                    <span class="tool-icon"><?= icon($ico, '') ?></span>
                    <span><h6><?= e($name) ?></h6><p><?= e($desc) ?></p></span>
                </a>
            </div>
        <?php endforeach; ?>
    </div>
<?php endforeach; ?>
