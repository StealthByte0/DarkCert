<?php

declare(strict_types=1);

namespace DarkCert\Services;

use DarkCert\Core\ValidationException;

/**
 * Lectura y validación de certificados y llaves subidos por el usuario.
 * Valida el CONTENIDO (no solo la extensión) y normaliza DER -> PEM.
 */
final class CertTools
{
    /**
     * Extrae todos los certificados de un archivo (PEM con uno o varios bloques, o DER).
     *
     * @return list<string> certificados en PEM
     * @throws ValidationException
     */
    public static function certificates(string $data, string $field): array
    {
        $pems = [];
        if (preg_match_all('/-----BEGIN CERTIFICATE-----\s+[A-Za-z0-9+\/=\s]+?-----END CERTIFICATE-----/', $data, $matches)) {
            $pems = $matches[0];
        } elseif (!str_contains($data, '-----BEGIN')) {
            // Probablemente DER (binario): se convierte a PEM
            $pems = ["-----BEGIN CERTIFICATE-----\n" . chunk_split(base64_encode($data), 64, "\n") . "-----END CERTIFICATE-----"];
        }

        $out = [];
        foreach ($pems as $pem) {
            $cert = @openssl_x509_read($pem);
            if ($cert === false) {
                throw ValidationException::field($field, 'El archivo no contiene un certificado X.509 válido.');
            }
            openssl_x509_export($cert, $normalized);
            $out[] = $normalized;
        }
        if ($out === []) {
            throw ValidationException::field($field, 'El archivo no contiene un certificado X.509 válido.');
        }
        return $out;
    }

    /**
     * @return array{key: \OpenSSLAsymmetricKey, pem: string}  pem = bloque original (conserva su cifrado)
     * @throws ValidationException
     */
    public static function privateKey(string $data, string $passphrase, string $field): array
    {
        if (!preg_match('/-----BEGIN ((?:RSA |EC |ENCRYPTED )?PRIVATE KEY)-----.+?-----END \1-----/s', $data, $m)) {
            throw ValidationException::field($field, 'El archivo no contiene una llave privada en formato PEM.');
        }
        $key = @openssl_pkey_get_private($m[0], $passphrase === '' ? null : $passphrase);
        if ($key === false) {
            $encrypted = str_contains($m[0], 'ENCRYPTED') || str_contains($m[0], 'Proc-Type: 4,ENCRYPTED');
            throw ValidationException::field(
                $encrypted ? 'key_passphrase' : $field,
                $encrypted
                    ? 'La llave está cifrada: escribe su contraseña correcta.'
                    : 'La llave privada no es válida.'
            );
        }
        return ['key' => $key, 'pem' => $m[0] . "\n"];
    }

    /** @throws ValidationException */
    public static function assertKeyMatches(string $certPem, \OpenSSLAsymmetricKey $key, string $field): void
    {
        if (!openssl_x509_check_private_key($certPem, $key)) {
            throw ValidationException::field($field, 'La llave privada NO corresponde a este certificado.');
        }
    }

    /**
     * Subject para "openssl -subj" con los campos no vacíos (ya validados con Validator::subjectErrors).
     *
     * @param array<string, mixed> $d
     */
    public static function subject(string $cn, array $d): string
    {
        $subject = '';
        foreach (['C', 'ST', 'L', 'O', 'OU'] as $f) {
            if (($d[$f] ?? '') !== '') {
                $subject .= '/' . $f . '=' . $d[$f];
            }
        }
        if (($d['email'] ?? '') !== '') {
            $subject .= '/emailAddress=' . $d['email'];
        }
        return $subject . '/CN=' . $cn;
    }

    /**
     * Distinguished Name en formato Java/keytool: "CN=..., OU=..., O=..., L=..., ST=..., C=..."
     * (escapa comas y barras invertidas según RFC 2253).
     *
     * @param array<string, mixed> $d
     */
    public static function javaDname(string $cn, array $d): string
    {
        $esc = static fn (string $v): string => addcslashes($v, '\\,+="<>;#');
        $parts = ['CN=' . $esc($cn)];
        foreach (['OU', 'O', 'L', 'ST', 'C'] as $f) {
            if (($d[$f] ?? '') !== '') {
                $parts[] = $f . '=' . $esc((string) $d[$f]);
            }
        }
        if (($d['email'] ?? '') !== '') {
            $parts[] = 'EMAILADDRESS=' . $esc((string) $d['email']);
        }
        return implode(', ', $parts);
    }

    /**
     * Lista de SAN en formato OpenSSL: "DNS:a,DNS:b,IP:1.2.3.4" (el CN siempre incluido).
     *
     * @param list<string> $sans
     */
    public static function opensslSan(string $cn, array $sans): string
    {
        $entries = [];
        foreach (array_unique([$cn, ...$sans]) as $name) {
            $entries[] = (Validator::ip($name) ? 'IP:' : 'DNS:') . $name;
        }
        return implode(',', $entries);
    }

    /** ¿El certificado es de una CA (basicConstraints CA:TRUE)? */
    public static function isCa(string $certPem): bool
    {
        $info = @openssl_x509_parse($certPem);
        $bc = (string) ($info['extensions']['basicConstraints'] ?? '');
        return stripos($bc, 'CA:TRUE') !== false;
    }

    /**
     * Argumentos de "openssl req" para generar una llave nueva del tipo indicado.
     *
     * @return list<string>
     */
    public static function newKeyArgs(string $type): array
    {
        return match ($type) {
            'rsa2048' => ['-newkey', 'rsa:2048'],
            'rsa3072' => ['-newkey', 'rsa:3072'],
            'rsa4096' => ['-newkey', 'rsa:4096'],
            'ecp256'  => ['-newkey', 'ec', '-pkeyopt', 'ec_paramgen_curve:P-256'],
            'ecp384'  => ['-newkey', 'ec', '-pkeyopt', 'ec_paramgen_curve:P-384'],
            default   => throw new \InvalidArgumentException('Tipo de llave no soportado'),
        };
    }

    public static function commonName(string $certPem): string
    {
        $info = openssl_x509_parse($certPem);
        $cn = $info['subject']['CN'] ?? '';
        return is_array($cn) ? (string) end($cn) : (string) $cn;
    }

    /** @return array{subject: string, issuer: string, expires: string}|null */
    public static function summary(string $certPem): ?array
    {
        $info = @openssl_x509_parse($certPem);
        if ($info === false) {
            return null;
        }
        $flatten = static function (array $dn): string {
            $parts = [];
            foreach ($dn as $k => $v) {
                $parts[] = $k . '=' . (is_array($v) ? implode('+', $v) : $v);
            }
            return implode(', ', $parts);
        };
        return [
            'subject' => $flatten($info['subject'] ?? []),
            'issuer'  => $flatten($info['issuer'] ?? []),
            'expires' => date('Y-m-d', (int) ($info['validTo_time_t'] ?? 0)),
        ];
    }
}
