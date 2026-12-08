<?php

declare(strict_types=1);

namespace DarkCert\Models;

use DarkCert\Core\Crypto;
use DarkCert\Core\Database;

/**
 * Usuarios de DarkCert. Nombre, correo y hash de contraseña se guardan cifrados;
 * el nombre de usuario queda en claro porque es la llave de búsqueda.
 */
final class User
{
    public const MIN_PASSWORD_LENGTH = 12;

    /** rol => [nombre, descripción, nivel] */
    public const ROLES = [
        'admin'    => ['Administrador', 'Todas las herramientas, usuarios y bitácora.', 3],
        'operador' => ['Operador', 'Genera, firma y convierte certificados y keystores.', 2],
        'consulta' => ['Consulta', 'Solo ve el inicio y la referencia de comandos.', 1],
    ];

    private const COLUMNS = 'id, username, name, email, role, active, must_change, session_version, created_by, created_at, updated_at, last_login_at';

    public static function level(?string $role): int
    {
        return self::ROLES[$role][2] ?? 0;
    }

    /** @return array<string, mixed>|null sin el hash */
    public static function find(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT ' . self::COLUMNS . ' FROM users WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row === false ? null : self::decode($row);
    }

    /** @return array<string, mixed>|null con 'password_hash' ya descifrado (null si no se pudo descifrar) */
    public static function findForLogin(string $username): ?array
    {
        $stmt = Database::connection()->prepare('SELECT ' . self::COLUMNS . ', password_hash FROM users WHERE username = ?');
        $stmt->execute([$username]);
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }
        $row = self::decode($row);
        $row['password_hash'] = Crypto::tryDecrypt($row['password_hash'], Database::ctx('password_hash', $row['username']));
        return $row;
    }

    public static function exists(string $username): bool
    {
        $stmt = Database::connection()->prepare('SELECT 1 FROM users WHERE username = ?');
        $stmt->execute([$username]);
        return $stmt->fetchColumn() !== false;
    }

    public static function count(): int
    {
        return (int) Database::connection()->query('SELECT COUNT(*) FROM users')->fetchColumn();
    }

    public static function activeAdmins(): int
    {
        return (int) Database::connection()->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND active = 1")->fetchColumn();
    }

    /** @return list<array<string, mixed>> */
    public static function all(): array
    {
        $rows = Database::connection()
            ->query('SELECT ' . self::COLUMNS . ' FROM users ORDER BY active DESC, username')
            ->fetchAll();
        return array_map(self::decode(...), $rows);
    }

    public static function create(
        string $username,
        string $password,
        string $role,
        ?string $name = null,
        ?string $email = null,
        ?int $createdBy = null,
        bool $mustChange = false,
    ): int {
        $username = strtolower($username);
        if (($error = self::usernameError($username)) !== null || ($error = self::passwordError($password, $username)) !== null) {
            throw new \InvalidArgumentException($error);
        }
        if (!isset(self::ROLES[$role])) {
            throw new \InvalidArgumentException('Rol inválido.');
        }
        $now = time();
        Database::connection()->prepare(
            'INSERT INTO users (username, password_hash, name, email, role, active, must_change, session_version, created_by, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, 1, ?, 1, ?, ?, ?)'
        )->execute([
            $username,
            Crypto::encrypt(self::hash($password), Database::ctx('password_hash', $username)),
            Crypto::encrypt($name, Database::ctx('name', $username)),
            Crypto::encrypt($email, Database::ctx('email', $username)),
            $role,
            $mustChange ? 1 : 0,
            $createdBy,
            $now,
            $now,
        ]);
        return (int) Database::connection()->lastInsertId();
    }

    public static function updateProfile(int $id, string $username, ?string $name, ?string $email): void
    {
        Database::connection()->prepare('UPDATE users SET name = ?, email = ?, updated_at = ? WHERE id = ?')->execute([
            Crypto::encrypt($name, Database::ctx('name', $username)),
            Crypto::encrypt($email, Database::ctx('email', $username)),
            time(),
            $id,
        ]);
    }

    public static function setRole(int $id, string $role): void
    {
        if (!isset(self::ROLES[$role])) {
            throw new \InvalidArgumentException('Rol inválido.');
        }
        Database::connection()->prepare('UPDATE users SET role = ?, updated_at = ? WHERE id = ?')->execute([$role, time(), $id]);
    }

    /** Cambia la contraseña y cierra todas las sesiones abiertas del usuario. */
    public static function setPassword(int $id, string $username, string $password, bool $mustChange): void
    {
        if (($error = self::passwordError($password, $username)) !== null) {
            throw new \InvalidArgumentException($error);
        }
        Database::connection()->prepare(
            'UPDATE users SET password_hash = ?, must_change = ?, session_version = session_version + 1, updated_at = ? WHERE id = ?'
        )->execute([Crypto::encrypt(self::hash($password), Database::ctx('password_hash', $username)), $mustChange ? 1 : 0, time(), $id]);
    }

    /** Activa o desactiva; al desactivar se cierran sus sesiones. */
    public static function setActive(int $id, bool $active): void
    {
        Database::connection()->prepare(
            'UPDATE users SET active = ?, session_version = session_version + 1, updated_at = ? WHERE id = ?'
        )->execute([$active ? 1 : 0, time(), $id]);
    }

    public static function delete(string $username): bool
    {
        $stmt = Database::connection()->prepare('DELETE FROM users WHERE username = ?');
        $stmt->execute([$username]);
        return $stmt->rowCount() > 0;
    }

    public static function touchLogin(int $id): void
    {
        Database::connection()->prepare('UPDATE users SET last_login_at = ? WHERE id = ?')->execute([time(), $id]);
    }

    /** Re-hashea si cambió el algoritmo recomendado (p. ej. tras actualizar PHP). */
    public static function rehashIfNeeded(int $id, string $username, string $hash, string $password): void
    {
        if (password_needs_rehash($hash, self::algorithm())) {
            Database::connection()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                ->execute([Crypto::encrypt(self::hash($password), Database::ctx('password_hash', $username)), $id]);
        }
    }

    public static function hash(string $password): string
    {
        return password_hash($password, self::algorithm());
    }

    private static function algorithm(): string
    {
        return defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
    }

    public static function usernameError(string $username): ?string
    {
        return preg_match('/^[a-z][a-z0-9._-]{2,31}$/', $username)
            ? null
            : 'Usuario: 3 a 32 caracteres, minúsculas, números, punto, guion o guion bajo; empieza con letra.';
    }

    /** Política: 12+ caracteres, 3 de 4 tipos y sin contener el usuario. */
    public static function passwordError(string $password, string $username = ''): ?string
    {
        if (mb_strlen($password) < self::MIN_PASSWORD_LENGTH) {
            return 'La contraseña debe tener al menos ' . self::MIN_PASSWORD_LENGTH . ' caracteres.';
        }
        if (strlen($password) > 1024) {
            return 'La contraseña es demasiado larga.';
        }
        $classes = (int) preg_match('/[a-z]/', $password) + (int) preg_match('/[A-Z]/', $password)
            + (int) preg_match('/\d/', $password) + (int) preg_match('/[^a-zA-Z\d]/', $password);
        if ($classes < 3) {
            return 'Usa al menos 3 de: minúsculas, mayúsculas, números y símbolos.';
        }
        if ($username !== '' && stripos($password, $username) !== false) {
            return 'La contraseña no puede contener el nombre de usuario.';
        }
        return null;
    }

    /** 16 caracteres legibles con los 4 tipos; se muestra una sola vez. */
    public static function temporaryPassword(): string
    {
        $sets = ['abcdefghijkmnpqrstuvwxyz', 'ABCDEFGHJKLMNPQRSTUVWXYZ', '23456789', '#%+=@!?'];
        $chars = [];
        foreach ($sets as $set) {
            $chars[] = $set[random_int(0, strlen($set) - 1)];
        }
        $all = implode('', $sets);
        while (count($chars) < 16) {
            $chars[] = $all[random_int(0, strlen($all) - 1)];
        }
        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
        }
        return implode('', $chars);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function decode(array $row): array
    {
        foreach (['id', 'active', 'must_change', 'session_version', 'created_by', 'created_at', 'updated_at', 'last_login_at'] as $k) {
            $row[$k] = $row[$k] === null ? null : (int) $row[$k];
        }
        $row['name'] = Crypto::tryDecrypt($row['name'], Database::ctx('name', $row['username']));
        $row['email'] = Crypto::tryDecrypt($row['email'], Database::ctx('email', $row['username']));
        return $row;
    }
}
