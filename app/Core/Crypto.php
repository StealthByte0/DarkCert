<?php

declare(strict_types=1);

namespace DarkCert\Core;

/**
 * Cifrado de la base de datos con libsodium (XChaCha20-Poly1305, AEAD).
 *
 * - La llave maestra vive en un archivo aparte (storage/keys/master.key, 0600, o la ruta de
 *   DARKCERT_MASTER_KEY): un respaldo o robo de la base sola no revela nada.
 * - Cada valor se cifra con un "contexto" (tabla.columna|dueño) como dato asociado: un valor
 *   cifrado copiado a otra fila u otra columna NO descifra (no se puede, por ejemplo, copiar el
 *   hash de la contraseña de un admin a otro usuario).
 * - Para buscar sin descifrar (IP, usuario en intentos de login) se usa un HMAC con una subllave
 *   derivada ("índice ciego"): permite comparar, pero no revela el valor.
 *
 * Si se pierde la llave maestra, los datos cifrados no se pueden recuperar:
 * respáldala por separado. Las contraseñas se restablecen con bin/user.php passwd.
 */
final class Crypto
{
    private const PREFIX = 'v1:';

    private static ?string $key = null;

    public static function keyPath(): string
    {
        return (string) (config('master_key_file') ?: storage_path('keys/master.key'));
    }

    private static function key(): string
    {
        if (self::$key !== null) {
            return self::$key;
        }
        $file = self::keyPath();
        if (!is_file($file)) {
            if (self::databaseHasEncryptedData()) {
                // Nunca generar otra llave en silencio: dejaría la base ilegible sin avisar
                throw new \RuntimeException('Falta la llave maestra (' . $file . ') y la base ya tiene datos cifrados. Restaura el respaldo de la llave.');
            }
            self::createKey($file);
        }
        $raw = base64_decode(trim((string) file_get_contents($file)), true);
        if ($raw === false || strlen($raw) !== SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES) {
            throw new \RuntimeException('La llave maestra no es válida: ' . $file);
        }
        return self::$key = $raw;
    }

    /** Lectura directa (sin migrar) para saber si ya hay datos cifrados con una llave anterior. */
    private static function databaseHasEncryptedData(): bool
    {
        $db = storage_path('darkcert.sqlite');
        if (!is_file($db)) {
            return false;
        }
        $pdo = new \PDO('sqlite:' . $db, null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
        if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 2) {
            return false; // base vieja sin cifrar: la migración usará la llave nueva
        }
        return (int) $pdo->query("SELECT COUNT(*) FROM users WHERE password_hash LIKE 'v1:%'")->fetchColumn() > 0;
    }

    /** Crea la llave de forma atómica: si dos peticiones llegan a la vez, solo una gana. */
    private static function createKey(string $file): void
    {
        $dir = dirname($file);
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new \RuntimeException('No se pudo crear ' . $dir);
        }
        $old = umask(0077);
        try {
            $tmp = $file . '.' . bin2hex(random_bytes(6)) . '.tmp';
            file_put_contents($tmp, base64_encode(sodium_crypto_aead_xchacha20poly1305_ietf_keygen()) . "\n");
            @link($tmp, $file); // falla si otro proceso ya la creó: se usa la suya
            @unlink($tmp);
        } finally {
            umask($old);
        }
        @chmod($file, 0600);
    }

    public static function encrypt(?string $plain, string $context): ?string
    {
        if ($plain === null || $plain === '') {
            return null;
        }
        $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $cipher = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($plain, $context, $nonce, self::key());
        return self::PREFIX . base64_encode($nonce . $cipher);
    }

    /** @throws \RuntimeException si el valor fue alterado, movido de fila o la llave cambió */
    public static function decrypt(?string $value, string $context): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!self::isEncrypted($value)) {
            throw new \RuntimeException('Valor cifrado con formato desconocido');
        }
        $raw = base64_decode(substr($value, strlen(self::PREFIX)), true);
        $n = SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES;
        $plain = $raw === false || strlen($raw) <= $n ? false
            : sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(substr($raw, $n), $context, substr($raw, 0, $n), self::key());
        if ($plain === false) {
            throw new \RuntimeException('No se pudo descifrar un valor de la base (¿cambió la llave maestra?)');
        }
        return $plain;
    }

    /** Igual que decrypt(), pero devuelve null en vez de fallar (para datos que solo se muestran). */
    public static function tryDecrypt(?string $value, string $context): ?string
    {
        try {
            return self::decrypt($value, $context);
        } catch (\RuntimeException) {
            return null;
        }
    }

    public static function isEncrypted(?string $value): bool
    {
        return is_string($value) && str_starts_with($value, self::PREFIX);
    }

    /** Índice ciego: HMAC-SHA256 con una subllave por propósito. Determinista, no reversible. */
    public static function blindIndex(string $purpose, string $value): string
    {
        $subkey = hash_hmac('sha256', 'darkcert-blind-index|' . $purpose, self::key(), true);
        return hash_hmac('sha256', $value, $subkey);
    }
}
