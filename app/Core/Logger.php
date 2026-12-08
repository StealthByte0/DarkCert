<?php

declare(strict_types=1);

namespace DarkCert\Core;

use DarkCert\Models\AuditLog;

/**
 * Auditoría (quién hizo qué y cuándo) en la base cifrada, y errores en storage/logs/error.log.
 * Nunca registra contraseñas, llaves ni contenido de certificados.
 */
final class Logger
{
    /** @param array<string, scalar|null> $context */
    public static function audit(string $event, array $context = []): void
    {
        $userId = Session::get('user_id');
        try {
            AuditLog::add(
                is_int($userId) ? $userId : null,
                is_string($u = Session::get('username')) ? $u : null,
                $event,
                $context,
                PHP_SAPI === 'cli' && !isset($_SERVER['REMOTE_ADDR']) ? 'cli' : Request::fromGlobals()->ip(),
            );
        } catch (\Throwable $e) {
            self::error('No se pudo escribir la bitácora', ['event' => $event, 'error' => $e->getMessage()]);
        }
    }

    /** @param array<string, scalar|null> $context */
    public static function error(string $message, array $context = []): void
    {
        $line = json_encode(
            ['time' => date('c'), 'event' => $message] + $context,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
        );
        $path = storage_path('logs/error.log');
        $isNew = !is_file($path);
        file_put_contents($path, $line . PHP_EOL, FILE_APPEND | LOCK_EX);
        if ($isNew) {
            @chmod($path, 0600);
        }
    }
}
