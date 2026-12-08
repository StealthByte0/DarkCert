<?php

declare(strict_types=1);

namespace DarkCert\Core;

use PDO;

/**
 * SQLite propia de DarkCert (storage/darkcert.sqlite, 0600, fuera de public/).
 * Datos personales y hashes de contraseña van cifrados (ver Crypto).
 * Migraciones versionadas con PRAGMA user_version.
 */
final class Database
{
    private static ?PDO $pdo = null;

    public static function connection(): PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }

        $path = storage_path('darkcert.sqlite');
        $isNew = !is_file($path);

        $pdo = new PDO('sqlite:' . $path, null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        $pdo->exec('PRAGMA journal_mode = WAL');
        $pdo->exec('PRAGMA busy_timeout = 5000');
        $pdo->exec('PRAGMA secure_delete = ON'); // lo borrado se sobrescribe en el archivo

        if ($isNew) {
            @chmod($path, 0600);
        }
        self::$pdo = $pdo;
        self::migrate($pdo);

        return $pdo;
    }

    private static function migrate(PDO $pdo): void
    {
        if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() >= 2) {
            return;
        }

        $pdo->exec('BEGIN IMMEDIATE');
        try {
            $version = (int) $pdo->query('PRAGMA user_version')->fetchColumn(); // otra petición pudo migrar
            if ($version < 1) {
                $pdo->exec(
                    'CREATE TABLE IF NOT EXISTS users (
                        id            INTEGER PRIMARY KEY AUTOINCREMENT,
                        username      TEXT NOT NULL UNIQUE COLLATE NOCASE,
                        password_hash TEXT NOT NULL,
                        created_at    INTEGER NOT NULL,
                        last_login_at INTEGER
                    )'
                );
            }
            if ($version < 2) {
                self::migrateV2($pdo);
            }
            $pdo->exec('PRAGMA user_version = 2');
            $pdo->exec('COMMIT');
        } catch (\Throwable $e) {
            $pdo->exec('ROLLBACK');
            throw $e;
        }
    }

    /** v2: roles y administración de usuarios, bitácora en la base y cifrado. */
    private static function migrateV2(PDO $pdo): void
    {
        $columns = array_column($pdo->query('PRAGMA table_info(users)')->fetchAll(), 'name');
        $add = [
            'name'            => 'TEXT',
            'email'           => 'TEXT',
            'role'            => "TEXT NOT NULL DEFAULT 'operador'",
            'active'          => 'INTEGER NOT NULL DEFAULT 1',
            'must_change'     => 'INTEGER NOT NULL DEFAULT 0',
            'session_version' => 'INTEGER NOT NULL DEFAULT 1',
            'created_by'      => 'INTEGER',
            'updated_at'      => 'INTEGER',
        ];
        foreach ($add as $column => $type) {
            if (!in_array($column, $columns, true)) {
                $pdo->exec("ALTER TABLE users ADD COLUMN {$column} {$type}");
            }
        }
        // Los usuarios que ya existían se crearon desde la terminal del servidor: son administradores
        $pdo->exec("UPDATE users SET role = 'admin'");

        // Cifra los hashes que estaban en claro
        $rows = $pdo->query('SELECT id, username, password_hash FROM users')->fetchAll();
        $update = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
        foreach ($rows as $row) {
            if (!Crypto::isEncrypted($row['password_hash'])) {
                $update->execute([Crypto::encrypt($row['password_hash'], self::ctx('password_hash', $row['username'])), $row['id']]);
            }
        }

        // Intentos de login: usuario e IP como índice ciego (ya no se guardan en claro)
        $pdo->exec('DROP TABLE IF EXISTS login_attempts');
        $pdo->exec(
            'CREATE TABLE login_attempts (
                id           INTEGER PRIMARY KEY AUTOINCREMENT,
                user_idx     TEXT NOT NULL,
                ip_idx       TEXT NOT NULL,
                attempted_at INTEGER NOT NULL
            )'
        );
        $pdo->exec('CREATE INDEX idx_attempts_user ON login_attempts (user_idx, attempted_at)');
        $pdo->exec('CREATE INDEX idx_attempts_ip ON login_attempts (ip_idx, attempted_at)');

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS audit_log (
                id         INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id    INTEGER,
                username   TEXT,
                event      TEXT NOT NULL,
                detail     TEXT,
                ip         TEXT,
                created_at INTEGER NOT NULL
            )'
        );
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_audit_time ON audit_log (created_at)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_audit_event ON audit_log (event, created_at)');
    }

    /** Contexto de cifrado de una columna de users, ligado al usuario dueño. */
    public static function ctx(string $column, string $username): string
    {
        return 'users.' . $column . '|' . strtolower($username);
    }
}
