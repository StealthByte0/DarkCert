<?php

declare(strict_types=1);

namespace DarkCert\Models;

use DarkCert\Core\Crypto;
use DarkCert\Core\Database;

/**
 * Bitácora de auditoría en la base. El detalle y la IP van cifrados; el evento y el
 * usuario quedan en claro para poder filtrar. Nunca se registran contraseñas ni llaves.
 */
final class AuditLog
{
    private const RETENTION_DAYS = 365;

    /** @param array<string, scalar|null> $context */
    public static function add(?int $userId, ?string $username, string $event, array $context, string $ip): void
    {
        $id = bin2hex(random_bytes(8)); // ata el cifrado a esta fila
        $detail = $context === [] ? null : json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        $pdo = Database::connection();
        $pdo->prepare('INSERT INTO audit_log (user_id, username, event, detail, ip, created_at) VALUES (?, ?, ?, ?, ?, ?)')->execute([
            $userId,
            $username === null ? null : mb_substr($username, 0, 64),
            mb_substr($event, 0, 64),
            $detail === null ? null : $id . ':' . Crypto::encrypt($detail, 'audit_log.detail|' . $id),
            $id . ':' . Crypto::encrypt($ip, 'audit_log.ip|' . $id),
            time(),
        ]);
        if (random_int(1, 200) === 1) {
            $pdo->prepare('DELETE FROM audit_log WHERE created_at < ?')->execute([time() - self::RETENTION_DAYS * 86400]);
        }
    }

    /** @return list<array{id: int, created_at: int, username: ?string, event: string, detail: ?string, ip: ?string}> */
    public static function latest(string $event = '', int $limit = 500): array
    {
        $sql = 'SELECT id, created_at, username, event, detail, ip FROM audit_log'
            . ($event !== '' ? ' WHERE event = ?' : '') . ' ORDER BY id DESC LIMIT ' . max(1, min($limit, 5000));
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($event !== '' ? [$event] : []);
        return array_map(static function (array $r): array {
            $r['id'] = (int) $r['id'];
            $r['created_at'] = (int) $r['created_at'];
            $r['detail'] = self::open($r['detail'], 'audit_log.detail');
            $r['ip'] = self::open($r['ip'], 'audit_log.ip');
            return $r;
        }, $stmt->fetchAll());
    }

    /** @return list<array{event: string, n: int}> */
    public static function events(): array
    {
        return Database::connection()->query('SELECT event, COUNT(*) AS n FROM audit_log GROUP BY event ORDER BY n DESC')->fetchAll();
    }

    private static function open(?string $value, string $context): ?string
    {
        if ($value === null || !str_contains($value, ':')) {
            return null;
        }
        [$id, $cipher] = explode(':', $value, 2);
        return Crypto::tryDecrypt($cipher, $context . '|' . $id);
    }
}
