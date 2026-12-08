<?php

declare(strict_types=1);

/*
 * Arranque de la aplicación: autoloader PSR-4, configuración, manejo de errores.
 * Lo usan tanto el front controller (public/index.php) como los scripts de bin/.
 */

define('BASE_PATH', dirname(__DIR__));

spl_autoload_register(static function (string $class): void {
    $prefix = 'DarkCert\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
    $file = BASE_PATH . '/app/' . $relative . '.php';
    if (is_file($file)) {
        require $file;
    }
});

require BASE_PATH . '/app/helpers.php';

DarkCert\Core\Config::load(require BASE_PATH . '/config/config.php');

// Nunca mostrar errores al usuario fuera de modo debug: van al log.
error_reporting(E_ALL);
ini_set('display_errors', config('debug') ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', storage_path('logs/php-error.log'));

foreach (['logs', 'tmp'] as $dir) {
    $path = storage_path($dir);
    if (!is_dir($path)) {
        mkdir($path, 0700, true);
    }
}
