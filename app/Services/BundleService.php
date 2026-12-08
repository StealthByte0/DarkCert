<?php

declare(strict_types=1);

namespace DarkCert\Services;

use DarkCert\Core\ValidationException;

/**
 * Empaquetado de certificados: PKCS#12 (.pfx / .p12) y PEM.
 */
final class BundleService
{
    /**
     * @param list<string> $chainFiles contenido de intermedio/root (pueden venir vacíos)
     * @return array{filename: string, data: string}
     * @throws ValidationException
     */
    public function pkcs12(
        string $keyData,
        string $keyPassphrase,
        string $certData,
        array $chainFiles,
        string $password,
        string $outputName,
        string $extension,
        bool $legacy,
    ): array {
        [$certPem, $key, $chainPems] = $this->load($keyData, $keyPassphrase, $certData, $chainFiles);

        $ws = new Workspace();
        try {
            openssl_pkey_export($key, $plainKey); // solo vive en el workspace privado y se borra al terminar
            $ws->write('key.pem', $plainKey);
            $ws->write('cert.pem', $certPem);

            $friendly = CertTools::commonName($certPem) ?: 'certificate';
            $argv = [
                (string) config('binaries.openssl'), 'pkcs12', '-export',
                '-inkey', $ws->path('key.pem'),
                '-in', $ws->path('cert.pem'),
                '-out', $ws->path('out.p12'),
                '-name', $friendly,
                // La contraseña viaja por variable de entorno, no en la línea de comandos.
                '-passout', 'env:DARKCERT_P12_PASS',
            ];
            if ($chainPems !== []) {
                $ws->write('chain.pem', implode('', $chainPems));
                array_push($argv, '-certfile', $ws->path('chain.pem'));
            }
            if ($legacy) {
                // Compatibilidad con Windows Server 2016 / Java 8 y anteriores
                array_push($argv, '-certpbe', 'PBE-SHA1-3DES', '-keypbe', 'PBE-SHA1-3DES', '-macalg', 'sha1');
            }

            $result = Process::run($argv, ['DARKCERT_P12_PASS' => $password]);
            if ($result['code'] !== 0 || !$ws->exists('out.p12')) {
                throw new \RuntimeException('openssl pkcs12 falló: ' . trim($result['stderr']));
            }

            // Verifica que el archivo generado abre con la contraseña
            $check = Process::run(
                [(string) config('binaries.openssl'), 'pkcs12', '-in', $ws->path('out.p12'), '-noout', '-passin', 'env:DARKCERT_P12_PASS'],
                ['DARKCERT_P12_PASS' => $password]
            );
            if ($check['code'] !== 0) {
                throw new \RuntimeException('El PKCS#12 generado no pasó la verificación: ' . trim($check['stderr']));
            }

            $name = Validator::filename($outputName, Validator::filename(str_replace('*', 'wildcard', $friendly)));
            return ['filename' => preg_replace('/\.(pfx|p12)$/i', '', $name) . '.' . $extension, 'data' => $ws->read('out.p12')];
        } finally {
            $ws->cleanup();
        }
    }

    /**
     * PEM combinado: llave + certificado + intermedio + root (mismo orden que la versión original).
     *
     * @param list<string> $chainFiles
     * @return array{filename: string, data: string}
     * @throws ValidationException
     */
    public function pem(
        string $keyData,
        string $keyPassphrase,
        string $certData,
        array $chainFiles,
        string $outputName,
        bool $includeKey,
    ): array {
        [$certPem, , $chainPems, $keyPem] = $this->load($keyData, $keyPassphrase, $certData, $chainFiles);

        $data = ($includeKey ? $keyPem : '') . $certPem . implode('', $chainPems);
        $fallback = Validator::filename(str_replace('*', 'wildcard', CertTools::commonName($certPem)));
        $name = preg_replace('/\.pem$/i', '', Validator::filename($outputName, $fallback));

        return ['filename' => $name . '.pem', 'data' => $data];
    }

    /**
     * @param list<string> $chainFiles
     * @return array{0: string, 1: \OpenSSLAsymmetricKey, 2: list<string>, 3: string}
     * @throws ValidationException
     */
    private function load(string $keyData, string $keyPassphrase, string $certData, array $chainFiles): array
    {
        $errors = [];
        $key = $keyPem = $certPem = null;
        $chainPems = [];

        try {
            ['key' => $key, 'pem' => $keyPem] = CertTools::privateKey($keyData, $keyPassphrase, 'key_file');
        } catch (ValidationException $e) {
            $errors += $e->errors();
        }
        try {
            $certPem = CertTools::certificates($certData, 'cert_file')[0];
        } catch (ValidationException $e) {
            $errors += $e->errors();
        }
        foreach ($chainFiles as $field => $data) {
            if ($data === '') {
                continue;
            }
            try {
                array_push($chainPems, ...CertTools::certificates($data, (string) $field));
            } catch (ValidationException $e) {
                $errors += $e->errors();
            }
        }
        if ($errors === [] && $certPem !== null && $key !== null) {
            try {
                CertTools::assertKeyMatches($certPem, $key, 'key_file');
            } catch (ValidationException $e) {
                $errors += $e->errors();
            }
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return [$certPem, $key, $chainPems, $keyPem];
    }
}
