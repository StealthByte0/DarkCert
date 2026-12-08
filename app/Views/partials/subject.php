<?php /** @var array $old @var array $errors @var bool $required */
$req = $required ?? false; ?>
<div class="section-title">Datos de la organización</div>
<div class="row">
    <?= text_field($old, $errors, 'C', 'País (C)', ['maxlength' => '2', 'placeholder' => 'MX', 'required' => $req], 'col-md-2') ?>
    <?= text_field($old, $errors, 'ST', 'Estado (ST)', ['maxlength' => '64', 'required' => $req], 'col-md-5') ?>
    <?= text_field($old, $errors, 'L', 'Localidad (L)', ['maxlength' => '64', 'required' => $req], 'col-md-5') ?>
    <?= text_field($old, $errors, 'O', 'Organización (O)', ['maxlength' => '64', 'placeholder' => 'Mi Empresa S.A. de C.V.', 'required' => $req], 'col-md-6') ?>
    <?= text_field($old, $errors, 'OU', 'Unidad organizativa (OU)', ['maxlength' => '64', 'placeholder' => 'Infraestructura', 'required' => $req], 'col-md-6') ?>
    <?= text_field($old, $errors, 'email', 'Correo', ['maxlength' => '128', 'placeholder' => 'ti@ejemplo.com'], 'col-md-6') ?>
</div>
<?php if (!$req): ?><p class="form-text mt-0 mb-3">Los datos de la organización son opcionales; los vacíos no se incluyen en el certificado.</p><?php endif; ?>
