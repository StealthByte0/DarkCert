<?php

declare(strict_types=1);

namespace DarkCert\Services;

use DarkCert\Core\Database;
use DarkCert\Core\Logger;
use DarkCert\Models\User;

/**
 * Primer arranque: si no hay ningún usuario, crea el administrador inicial.
 *
 * - NO hay contraseña por defecto: se genera una aleatoria en cada instalación.
 * - Se escribe en storage/keys/admin-inicial.txt (0600): solo se lee desde el servidor.
 * - El admin queda con "contraseña temporal": al entrar tiene que cambiarla, y en ese
 *   momento el archivo se borra.
 */
final class InitialAdmin
{
    public static function filePath(): string
    {
        return storage_path('keys/admin-inicial.txt');
    }

    public static function username(): string
    {
        return strtolower((string) (config('initial_admin') ?: 'admin'));
    }

    public static function ensure(): void
    {
        if (User::count() > 0) {
            return;
        }
        $pdo = Database::connection();
        $pdo->exec('BEGIN IMMEDIATE'); // si llegan dos peticiones a la vez, solo una crea el admin
        try {
            if (User::count() > 0) {
                $pdo->exec('ROLLBACK');
                return;
            }
            $password = User::temporaryPassword();
            User::create(self::username(), $password, 'admin', 'Administrador', null, null, true);
            self::writeFile($password);
            $pdo->exec('COMMIT');
        } catch (\Throwable $e) {
            $pdo->exec('ROLLBACK');
            @unlink(self::filePath());
            throw $e;
        }
        Logger::audit('alta_usuario', ['usuario' => self::username(), 'rol' => 'admin', 'via' => 'primer_arranque']);
        // Al log del servidor solo va DÓNDE está la contraseña, nunca la contraseña
        error_log('DarkCert: se creó el usuario "' . self::username() . '". Su contraseña inicial está en ' . self::filePath());
    }

    public static function pending(): bool
    {
        return is_file(self::filePath());
    }

    /** Se llama cuando el admin inicial cambia su contraseña. */
    public static function consume(string $username): void
    {
        if ($username === self::username()) {
            @unlink(self::filePath());
        }
    }

    private static function writeFile(string $password): void
    {
        $file = self::filePath();
        $dir = dirname($file);
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new \RuntimeException('No se pudo crear ' . $dir);
        }
        $old = umask(0077);
        try {
            $ok = file_put_contents($file, "Usuario:    " . self::username() . "\nContraseña: {$password}\n\n"
                . "Es temporal: al entrar DarkCert te pedirá cambiarla y este archivo se borrará.\n", LOCK_EX);
        } finally {
            umask($old);
        }
        if ($ok === false) {
            throw new \RuntimeException('No se pudo escribir ' . $file);
        }
        @chmod($file, 0600);
    }
}
