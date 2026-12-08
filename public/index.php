<?php

declare(strict_types=1);

/*
 * Front controller: ÚNICO archivo PHP accesible desde la web.
 * Todo lo demás (app/, config/, storage/) queda fuera de la carpeta pública.
 */

// Servidor de desarrollo de PHP (php -S): sirve archivos estáticos de public/ directamente.
if (PHP_SAPI === 'cli-server') {
    $path = parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH);
    $file = realpath(__DIR__ . '/' . ltrim((string) $path, '/'));
    if ($file !== false && is_file($file) && str_starts_with($file, __DIR__ . '/assets/')) {
        return false;
    }
}

require dirname(__DIR__) . '/app/bootstrap.php';

(new DarkCert\Core\App())->run();
