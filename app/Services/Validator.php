<?php

declare(strict_types=1);

namespace DarkCert\Services;

/**
 * Validación estricta (lista blanca) de todo lo que llega del formulario.
 * Aunque los comandos ya no pasan por una shell, validar evita inyectar
 * campos extra en el Subject del certificado o nombres de archivo peligrosos.
 */
final class Validator
{
    public const KEY_TYPES = [
        'rsa2048' => 'RSA 2048 bits',
        'rsa3072' => 'RSA 3072 bits',
        'rsa4096' => 'RSA 4096 bits',
        'ecp256'  => 'ECDSA P-256',
        'ecp384'  => 'ECDSA P-384',
    ];

    public const DIGESTS = ['sha256' => 'SHA-256', 'sha384' => 'SHA-384', 'sha512' => 'SHA-512'];

    /** Nombre DNS (permite comodín inicial *.dominio.com). */
    public static function domain(string $value): bool
    {
        if ($value === '' || strlen($value) > 253) {
            return false;
        }
        $host = str_starts_with($value, '*.') ? substr($value, 2) : $value;
        $label = '[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?';
        return (bool) preg_match('/^(?:' . $label . '\.)*' . $label . '$/', $host);
    }

    public static function ip(string $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_IP) !== false;
    }

    /**
     * Campo del Subject (ST, L, O, OU): letras (con acentos), números, espacio y . , - _ & ( ) ' @
     * Excluye / \ = + y saltos de línea, que permitirían inyectar atributos extra.
     */
    public static function dnField(string $value, int $max = 64): bool
    {
        return $value !== ''
            && mb_strlen($value) <= $max
            && (bool) preg_match("/^[\\p{L}\\p{N} .,\\-_&()'@]+$/u", $value);
    }

    public static function country(string $value): bool
    {
        return (bool) preg_match('/^[A-Z]{2}$/', $value);
    }

    public static function email(string $value): bool
    {
        return strlen($value) <= 128
            && filter_var($value, FILTER_VALIDATE_EMAIL) !== false
            && !preg_match('#[/\\\\=+]#', $value);
    }

    /** Nombre de archivo seguro: sin rutas, sin ../, solo [A-Za-z0-9._-]. */
    public static function filename(string $value, string $fallback = 'certificado'): string
    {
        $value = basename(str_replace('\\', '/', $value));
        $value = preg_replace('/[^A-Za-z0-9._-]+/', '_', $value) ?? '';
        $value = trim($value, '._-');
        $value = substr($value, 0, 64);
        return $value !== '' ? $value : $fallback;
    }

    public const MLDSA_LEVELS = [
        'ML-DSA-44' => 'ML-DSA-44 (NIST nivel 2)',
        'ML-DSA-65' => 'ML-DSA-65 (NIST nivel 3, recomendado)',
        'ML-DSA-87' => 'ML-DSA-87 (NIST nivel 5)',
    ];

    /**
     * Valida los campos del Subject (C, ST, L, O, OU, email).
     * Con $requireOrg = true, ST/L/O/OU son obligatorios (CSR para CA pública/corporativa).
     *
     * @param array<string, mixed> $d
     * @return array<string, string>
     */
    public static function subjectErrors(array $d, bool $requireOrg): array
    {
        $errors = [];
        $c = (string) ($d['C'] ?? '');
        if (($requireOrg || $c !== '') && !self::country($c)) {
            $errors['C'] = 'Código de país de 2 letras (ej. MX).';
        }
        foreach (['ST' => 'Estado', 'L' => 'Localidad', 'O' => 'Organización', 'OU' => 'Unidad organizativa'] as $f => $label) {
            $v = (string) ($d[$f] ?? '');
            if (($requireOrg || $v !== '') && !self::dnField($v)) {
                $errors[$f] = "{$label}: usa letras, números, espacios y . , - _ & ( ) ' @ (máx. 64).";
            }
        }
        $email = (string) ($d['email'] ?? '');
        if ($email !== '' && !self::email($email)) {
            $errors['email'] = 'Correo electrónico inválido.';
        }
        return $errors;
    }

    /**
     * Valida nombres alternativos (DNS o IP).
     *
     * @param list<string> $sans
     */
    public static function sanError(array $sans): ?string
    {
        if (count($sans) > 100) {
            return 'Máximo 100 nombres alternativos.';
        }
        foreach ($sans as $i => $san) {
            if (!self::domain($san) && !self::ip($san)) {
                return 'Nombre alternativo #' . ($i + 1) . ' inválido: debe ser un dominio o una IP.';
            }
        }
        return null;
    }

    public static function days(string $value, int $max): ?int
    {
        if (!preg_match('/^[0-9]{1,5}$/', $value)) {
            return null;
        }
        $days = (int) $value;
        return $days >= 1 && $days <= $max ? $days : null;
    }

    /** Alias de un keystore Java. */
    public static function alias(string $value): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9*][A-Za-z0-9._*-]{0,63}$/', $value);
    }

    /** Contraseña para PFX/P12/JKS. */
    public static function password(string $value, int $min = 8): ?string
    {
        if (strlen($value) < $min) {
            return "Mínimo {$min} caracteres.";
        }
        if (strlen($value) > 256) {
            return 'Máximo 256 caracteres.';
        }
        if (preg_match('/[\x00-\x1F\x7F]/', $value)) {
            return 'No se permiten caracteres de control.';
        }
        return null;
    }
}
