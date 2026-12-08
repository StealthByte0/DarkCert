<?php

declare(strict_types=1);

namespace DarkCert\Services;

use DarkCert\Core\Logger;
use DarkCert\Core\Session;
use DarkCert\Models\LoginAttempt;
use DarkCert\Models\User;

/**
 * Sesión y permisos. En CADA petición se vuelve a leer al usuario de la base:
 * si lo desactivaron, le cambiaron la contraseña o se la restablecieron, su sesión
 * se cierra de inmediato (session_version), y su rol siempre es el actual.
 */
final class Auth
{
    /** @var array<string, mixed>|null */
    private static ?array $user = null;
    private static bool $loaded = false;

    /**
     * Hash real para que verificar un usuario inexistente cueste lo mismo que uno real:
     * así el tiempo de respuesta no revela qué usuarios existen.
     */
    private static function dummyHash(): string
    {
        $file = storage_path('.dummy_hash');
        $hash = is_file($file) ? trim((string) file_get_contents($file)) : '';
        if ($hash === '' || password_get_info($hash)['algo'] === null) {
            $hash = User::hash(bin2hex(random_bytes(16)));
            file_put_contents($file, $hash, LOCK_EX);
            @chmod($file, 0600);
        }
        return $hash;
    }

    /** @return array<string, mixed>|null */
    public static function user(): ?array
    {
        if (self::$loaded) {
            return self::$user;
        }
        self::$loaded = true;

        $id = Session::get('user_id');
        if (!is_int($id)) {
            return null;
        }
        $user = User::find($id);
        if ($user === null || $user['active'] !== 1 || $user['session_version'] !== Session::get('session_version')) {
            Logger::audit('sesion_revocada', ['motivo' => $user === null ? 'usuario_eliminado' : ($user['active'] !== 1 ? 'desactivado' : 'credenciales_cambiadas')]);
            Session::restart();
            Session::flash('warning', 'Tu sesión se cerró porque cambiaron tu cuenta. Inicia sesión de nuevo.');
            return null;
        }
        return self::$user = $user;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function can(string $role): bool
    {
        return User::level(self::user()['role'] ?? null) >= User::level($role);
    }

    /** @return array{ok: bool, message: string} */
    public static function attempt(string $username, string $password, string $ip): array
    {
        $lockedFor = LoginAttempt::lockedFor($username, $ip);
        if ($lockedFor > 0) {
            Logger::audit('login_bloqueado', ['usuario' => $username]);
            return [
                'ok'      => false,
                'message' => sprintf('Demasiados intentos fallidos. Intenta de nuevo en %d minuto(s).', (int) ceil($lockedFor / 60)),
            ];
        }

        $user = $username !== '' ? User::findForLogin($username) : null;
        $hash = $user['password_hash'] ?? null;
        // Siempre se verifica contra un hash (real o de relleno): mismo costo exista o no el usuario
        $valid = password_verify($password, $hash ?? self::dummyHash()) && $hash !== null && $user['active'] === 1;

        if (!$valid) {
            LoginAttempt::record($username, $ip);
            Logger::audit('login_fallido', ['usuario' => $username, 'motivo' => $user === null ? 'no_existe' : ($user['active'] !== 1 ? 'inactivo' : 'contraseña')]);
            return ['ok' => false, 'message' => 'Usuario o contraseña incorrectos.'];
        }

        LoginAttempt::clearUser($username);
        User::rehashIfNeeded($user['id'], $user['username'], $hash, $password);
        User::touchLogin($user['id']);
        self::startSession($user);
        Logger::audit('login_ok');

        return ['ok' => true, 'message' => ''];
    }

    /** @param array<string, mixed> $user */
    public static function startSession(array $user): void
    {
        Session::regenerate(); // evita fijación de sesión
        Session::set('user_id', $user['id']);
        Session::set('username', $user['username']);
        Session::set('session_version', $user['session_version']);
        self::$user = null;
        self::$loaded = false;
    }

    /** Tras cambiar la propia contraseña: la sesión actual sigue, las demás se cierran. */
    public static function refresh(int $id): void
    {
        $user = User::find($id);
        if ($user !== null) {
            self::startSession($user);
        }
    }

    public static function logout(): void
    {
        Logger::audit('logout');
        Session::destroy();
        self::$user = null;
        self::$loaded = true;
    }
}
