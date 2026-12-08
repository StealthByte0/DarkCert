<?php

declare(strict_types=1);

namespace DarkCert\Models;

use DarkCert\Core\Crypto;
use DarkCert\Core\Database;

/**
 * Bloqueo por fuerza bruta: cuenta intentos fallidos por usuario y por IP dentro de una
 * ventana de tiempo. Usuario e IP se guardan como índice ciego (HMAC), nunca en claro.
 */
final class LoginAttempt
{
    private static function userIdx(string $username): string
    {
        return Crypto::blindIndex('login_user', strtolower(mb_substr($username, 0, 64)));
    }

    private static function ipIdx(string $ip): string
    {
        return Crypto::blindIndex('login_ip', $ip);
    }

    public static function record(string $username, string $ip): void
    {
        Database::connection()
            ->prepare('INSERT INTO login_attempts (user_idx, ip_idx, attempted_at) VALUES (?, ?, ?)')
            ->execute([self::userIdx($username), self::ipIdx($ip), time()]);
    }

    /**
     * Segundos que faltan para poder intentar de nuevo (0 = no bloqueado).
     * Límite por usuario (frena ataques a una cuenta) y un límite 4 veces mayor
     * por IP (frena barridos de usuarios sin bloquear a toda una oficina tras NAT).
     */
    public static function lockedFor(string $username, string $ip): int
    {
        $window = (int) config('login.window', 900);
        $max = (int) config('login.max_attempts', 5);
        $since = time() - $window;
        $pdo = Database::connection();

        $pdo->prepare('DELETE FROM login_attempts WHERE attempted_at < ?')->execute([$since]);

        $wait = 0;
        foreach ([['user_idx', self::userIdx($username), $max], ['ip_idx', self::ipIdx($ip), $max * 4]] as [$column, $value, $limit]) {
            $stmt = $pdo->prepare(
                "SELECT COUNT(*) AS n, MIN(attempted_at) AS first FROM login_attempts WHERE {$column} = ? AND attempted_at >= ?"
            );
            $stmt->execute([$value, $since]);
            $row = $stmt->fetch();
            if ((int) $row['n'] >= $limit) {
                $wait = max($wait, (int) $row['first'] + $window - time(), 1);
            }
        }
        return $wait;
    }

    public static function clearUser(string $username): void
    {
        Database::connection()->prepare('DELETE FROM login_attempts WHERE user_idx = ?')->execute([self::userIdx($username)]);
    }
}
