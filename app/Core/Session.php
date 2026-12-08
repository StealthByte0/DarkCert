<?php

declare(strict_types=1);

namespace DarkCert\Core;

final class Session
{
    private static bool $https = false;

    public static function start(bool $https): void
    {
        self::$https = $https;
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        ini_set('session.use_strict_mode', '1');   // rechaza IDs de sesión inventados
        ini_set('session.use_only_cookies', '1');  // nunca el ID en la URL
        ini_set('session.use_trans_sid', '0');

        session_name((string) config('session.name', 'darkcert_sid'));
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => config('base_path', '') ?: '/',
            'secure'   => $https,
            'httponly' => true,      // JavaScript no puede leer la cookie
            'samesite' => 'Strict',  // la cookie no viaja en peticiones de otros sitios
        ]);
        session_start();

        self::enforceTimeouts();
    }

    private static function enforceTimeouts(): void
    {
        $now = time();
        $idle = (int) config('session.idle_timeout', 1800);
        $absolute = (int) config('session.absolute_timeout', 28800);

        $last = (int) ($_SESSION['_last_activity'] ?? $now);
        $created = (int) ($_SESSION['_created'] ?? $now);

        if (isset($_SESSION['user_id']) && ($now - $last > $idle || $now - $created > $absolute)) {
            self::destroy();
            session_start();
            self::flash('warning', 'Tu sesión expiró por inactividad. Inicia sesión de nuevo.');
        }

        $_SESSION['_created'] ??= $now;
        $_SESSION['_last_activity'] = $now;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public static function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public static function forget(string $key): void
    {
        unset($_SESSION[$key]);
    }

    /** Nuevo ID de sesión (al iniciar sesión) para evitar fijación de sesión. */
    public static function regenerate(): void
    {
        session_regenerate_id(true);
        $_SESSION['_created'] = time();
        unset($_SESSION['_csrf']);
    }

    public static function destroy(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires'  => time() - 42000,
                'path'     => $params['path'],
                'secure'   => $params['secure'],
                'httponly' => true,
                'samesite' => 'Strict',
            ]);
            session_destroy();
        }
    }

    /** Cierra la sesión actual y abre una nueva vacía (para poder dejar un mensaje flash). */
    public static function restart(): void
    {
        self::destroy();
        self::start(self::$https);
        self::regenerate();
    }

    public static function flash(string $type, string $message): void
    {
        $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
    }

    /** @return list<array{type: string, message: string}> */
    public static function pullFlash(): array
    {
        $messages = $_SESSION['_flash'] ?? [];
        unset($_SESSION['_flash']);
        return is_array($messages) ? $messages : [];
    }
}
