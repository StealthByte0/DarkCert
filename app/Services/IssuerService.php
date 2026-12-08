<?php

declare(strict_types=1);

namespace DarkCert\Services;

use DarkCert\Core\ValidationException;

/**
 * Emisión de certificados (las funciones de Certkit-Blackforge, versión web):
 * self-signed, CA local, firma con CA (servidor o cliente mTLS) y híbridos post-cuánticos.
 *
 * Todo corre en un Workspace privado y se entrega como ZIP; nada queda en el servidor.
 */
final class IssuerService
{
    private function openssl(): string
    {
        return (string) config('binaries.openssl');
    }

    // ------------------------------------------------------------------ self-signed

    /**
     * @param array<string, mixed> $d cn, sans, key_type, days + subject
     * @return array{filename: string, zip: string}
     */
    public function selfSigned(array $d): array
    {
        $errors = $this->commonErrors($d, 3650);
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $ws = new Workspace();
        try {
            $this->run([
                $this->openssl(), 'req', '-x509', '-new', '-utf8', '-nodes',
                ...CertTools::newKeyArgs($d['key_type']),
                '-keyout', $ws->path('server.key'), '-out', $ws->path('server.crt'),
                '-days', (string) $d['days'], '-sha256',
                '-subj', CertTools::subject($d['cn'], $d),
                '-addext', 'subjectAltName=' . CertTools::opensslSan($d['cn'], $d['sans']),
                '-addext', 'basicConstraints=critical,CA:FALSE',
                '-addext', 'keyUsage=critical,' . $this->leafKeyUsage($d['key_type']),
                '-addext', 'extendedKeyUsage=serverAuth',
            ], 'No se pudo generar el certificado self-signed');

            $base = $this->baseName($d['cn']);
            return $this->zip($ws, $base . '.zip', [
                'server.crt' => $base . '.crt',
                'server.key' => $base . '.key',
            ]);
        } finally {
            $ws->cleanup();
        }
    }

    // ------------------------------------------------------------------ CA local

    /**
     * @param array<string, mixed> $d name, key_type, days, key_password + subject
     * @return array{filename: string, zip: string}
     */
    public function rootCa(array $d): array
    {
        $errors = Validator::subjectErrors($d, false);
        if (!Validator::dnField($d['name'], 64)) {
            $errors['name'] = "Nombre de la CA: letras, números, espacios y . , - _ & ( ) ' @ (máx. 64).";
        }
        if (!array_key_exists($d['key_type'], Validator::KEY_TYPES)) {
            $errors['key_type'] = 'Tipo de llave no soportado.';
        }
        if (Validator::days((string) $d['days'], 7300) === null) {
            $errors['days'] = 'Vigencia entre 1 y 7300 días (20 años).';
        }
        if ($d['key_password'] !== '' && ($msg = Validator::password($d['key_password'])) !== null) {
            $errors['key_password'] = $msg;
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $ws = new Workspace();
        try {
            $this->run([
                $this->openssl(), 'req', '-x509', '-new', '-utf8', '-nodes',
                ...CertTools::newKeyArgs($d['key_type']),
                '-keyout', $ws->path('ca.key'), '-out', $ws->path('ca.crt'),
                '-days', (string) $d['days'], '-sha256',
                '-subj', CertTools::subject($d['name'], $d),
                '-addext', 'basicConstraints=critical,CA:TRUE',
                '-addext', 'keyUsage=critical,keyCertSign,cRLSign',
                '-addext', 'subjectKeyIdentifier=hash',
            ], 'No se pudo generar la CA');

            if ($d['key_password'] !== '') {
                // Llave de la CA cifrada con AES-256: si se filtra el archivo, no sirve sin la contraseña
                $this->run(
                    [$this->openssl(), 'pkey', '-in', $ws->path('ca.key'), '-out', $ws->path('ca-enc.key'), '-aes256', '-passout', 'env:DARKCERT_KEY_PASS'],
                    'No se pudo cifrar la llave de la CA',
                    ['DARKCERT_KEY_PASS' => $d['key_password']]
                );
            }

            $base = $this->baseName($d['name']);
            return $this->zip($ws, $base . '.zip', [
                'ca.crt' => $base . '.crt',
                ($d['key_password'] !== '' ? 'ca-enc.key' : 'ca.key') => $base . '.key',
            ]);
        } finally {
            $ws->cleanup();
        }
    }

    // ------------------------------------------------------------------ firma con CA

    /**
     * Certificado de servidor o de cliente (mTLS) firmado por una CA subida por el usuario.
     *
     * @param array<string, mixed> $d type, cn, sans, key_type, days, ca_cert, ca_key, ca_key_password, p12_password + subject
     * @return array{filename: string, zip: string}
     */
    public function signWithCa(array $d): array
    {
        $isClient = $d['type'] === 'client';
        $errors = $this->commonErrors($d, 825, !$isClient);
        if (!in_array($d['type'], ['server', 'client'], true)) {
            $errors['type'] = 'Tipo de certificado inválido.';
        }
        if ($d['p12_password'] !== '' && ($msg = Validator::password($d['p12_password'])) !== null) {
            $errors['p12_password'] = $msg;
        }

        $caPem = null;
        $caKey = null;
        try {
            $caPem = CertTools::certificates($d['ca_cert'], 'ca_cert')[0];
            if (!CertTools::isCa($caPem)) {
                $errors['ca_cert'] = 'Ese certificado no es de una CA (no tiene basicConstraints CA:TRUE).';
            }
        } catch (ValidationException $e) {
            $errors += $e->errors();
        }
        try {
            $caKey = CertTools::privateKey($d['ca_key'], $d['ca_key_password'], 'ca_key')['key'];
        } catch (ValidationException $e) {
            $errors += array_combine(
                array_map(static fn ($k) => $k === 'key_passphrase' ? 'ca_key_password' : $k, array_keys($e->errors())),
                $e->errors()
            );
        }
        if ($errors === [] && $caPem !== null && $caKey !== null) {
            try {
                CertTools::assertKeyMatches($caPem, $caKey, 'ca_key');
            } catch (ValidationException $e) {
                $errors += $e->errors();
            }
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $ws = new Workspace();
        try {
            openssl_pkey_export($caKey, $plainCaKey);
            $ws->write('ca.crt', $caPem);
            $ws->write('ca.key', $plainCaKey);

            $this->run([
                $this->openssl(), 'req', '-new', '-utf8', '-nodes',
                ...CertTools::newKeyArgs($d['key_type']),
                '-keyout', $ws->path('leaf.key'), '-out', $ws->path('leaf.csr'),
                '-subj', CertTools::subject($d['cn'], $d),
            ], 'No se pudo generar la llave del certificado');

            $ext = [
                'basicConstraints=critical,CA:FALSE',
                'keyUsage=critical,' . $this->leafKeyUsage($d['key_type']),
                'extendedKeyUsage=' . ($isClient ? 'clientAuth' : 'serverAuth'),
                'subjectKeyIdentifier=hash',
                'authorityKeyIdentifier=keyid',
            ];
            if (!$isClient || $d['sans'] !== []) {
                $ext[] = 'subjectAltName=' . ($isClient && !Validator::domain($d['cn'])
                    ? CertTools::opensslSan($d['sans'][0], array_slice($d['sans'], 1))
                    : CertTools::opensslSan($d['cn'], $d['sans']));
            }
            $ws->write('ext.cnf', implode("\n", $ext) . "\n");

            $this->run([
                $this->openssl(), 'x509', '-req', '-in', $ws->path('leaf.csr'),
                '-CA', $ws->path('ca.crt'), '-CAkey', $ws->path('ca.key'),
                // Serial aleatorio de 128 bits: no se escriben archivos .srl
                '-set_serial', '0x' . bin2hex(random_bytes(16)),
                '-days', (string) $d['days'], '-sha256',
                '-extfile', $ws->path('ext.cnf'),
                '-out', $ws->path('leaf.crt'),
            ], 'La CA no pudo firmar el certificado');

            $this->run(
                [$this->openssl(), 'verify', '-CAfile', $ws->path('ca.crt'), $ws->path('leaf.crt')],
                'El certificado firmado no verifica contra la CA'
            );

            $base = $this->baseName($d['cn']);
            $files = [
                'leaf.crt' => $base . '.crt',
                'leaf.key' => $base . '.key',
                'ca.crt'   => 'ca.crt',
            ];

            if ($d['p12_password'] !== '') {
                // Para importar en navegadores / sistemas operativos (mTLS)
                $this->run([
                    $this->openssl(), 'pkcs12', '-export',
                    '-inkey', $ws->path('leaf.key'), '-in', $ws->path('leaf.crt'), '-certfile', $ws->path('ca.crt'),
                    '-name', $d['cn'], '-out', $ws->path('leaf.p12'), '-passout', 'env:DARKCERT_P12_PASS',
                ], 'No se pudo generar el .p12', ['DARKCERT_P12_PASS' => $d['p12_password']]);
                $files['leaf.p12'] = $base . '.p12';
            }

            return $this->zip($ws, $base . '.zip', $files);
        } finally {
            $ws->cleanup();
        }
    }

    // ------------------------------------------------------------------ post-cuántico

    public function pqSupported(): bool
    {
        static $supported = null;
        if ($supported === null) {
            $r = Process::run([$this->openssl(), 'list', '-signature-algorithms'], [], null, 10);
            $supported = $r['code'] === 0 && str_contains($r['stdout'], 'ML-DSA-65');
        }
        return $supported;
    }

    /**
     * Dual-stack: para el mismo dominio, una cadena clásica (ECDSA P-384) y otra post-cuántica (ML-DSA),
     * cada una con su CA. El servidor carga ambas; TLS 1.3 negocia X25519MLKEM768 + la firma que soporte el cliente.
     *
     * @param array<string, mixed> $d cn, sans, mldsa, days, ca_name
     * @return array{filename: string, zip: string}
     */
    public function pqHybrid(array $d): array
    {
        if (!$this->pqSupported()) {
            throw ValidationException::field('cn', 'El OpenSSL del servidor no soporta ML-DSA (se requiere OpenSSL 3.5 o superior).');
        }
        $errors = [];
        if (!Validator::domain($d['cn'])) {
            $errors['cn'] = 'Nombre de dominio inválido.';
        }
        if (($sanError = Validator::sanError($d['sans'])) !== null) {
            $errors['sans'] = $sanError;
        }
        if (!array_key_exists($d['mldsa'], Validator::MLDSA_LEVELS)) {
            $errors['mldsa'] = 'Nivel ML-DSA no soportado.';
        }
        if (Validator::days((string) $d['days'], 825) === null) {
            $errors['days'] = 'Vigencia entre 1 y 825 días.';
        }
        if (!Validator::dnField($d['ca_name'], 48)) {
            $errors['ca_name'] = "Nombre de la CA: letras, números, espacios y . , - _ & ( ) ' @ (máx. 48).";
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $ws = new Workspace();
        try {
            $san = CertTools::opensslSan($d['cn'], $d['sans']);
            $chains = [
                'classic' => [['-algorithm', 'EC', '-pkeyopt', 'ec_paramgen_curve:P-384'], ['-sha384'], $d['ca_name'] . ' (ECDSA)'],
                'pq'      => [['-algorithm', $d['mldsa']], [], $d['ca_name'] . ' (' . $d['mldsa'] . ')'],
            ];
            $files = [];
            foreach ($chains as $prefix => [$gen, $md, $caName]) {
                $this->issuePqChain($ws, $prefix, $gen, $md, $caName, $d['cn'], $san, (int) $d['days']);
                foreach (['ca.crt', 'server.crt', 'server.key', 'fullchain.pem'] as $f) {
                    $files[$prefix . '-' . $f] = $prefix . '/' . $f;
                }
            }
            $ws->write('README.txt', $this->pqReadme($d['cn'], $d['mldsa']));
            $files['README.txt'] = 'SERVER-CONFIG.txt';

            return $this->zip($ws, 'pq-hybrid-' . $this->baseName($d['cn']) . '.zip', $files);
        } finally {
            $ws->cleanup();
        }
    }

    /**
     * @param list<string> $gen
     * @param list<string> $md
     */
    private function issuePqChain(Workspace $ws, string $p, array $gen, array $md, string $caName, string $cn, string $san, int $days): void
    {
        $o = $this->openssl();
        $this->run([$o, 'genpkey', ...$gen, '-out', $ws->path("$p-ca.key")], 'No se pudo generar la llave de la CA');
        $this->run([$o, 'genpkey', ...$gen, '-out', $ws->path("$p-server.key")], 'No se pudo generar la llave del servidor');
        $this->run([
            $o, 'req', ...$md, '-x509', '-new', '-utf8', '-key', $ws->path("$p-ca.key"), '-out', $ws->path("$p-ca.crt"),
            '-days', '3650', '-subj', '/O=' . $caName . '/CN=' . $caName,
            '-addext', 'basicConstraints=critical,CA:TRUE',
            '-addext', 'keyUsage=critical,keyCertSign,cRLSign',
            '-addext', 'subjectKeyIdentifier=hash',
        ], 'No se pudo generar la CA');
        $this->run([$o, 'req', ...$md, '-new', '-key', $ws->path("$p-server.key"), '-out', $ws->path("$p-server.csr"), '-subj', '/CN=' . $cn], 'No se pudo generar la CSR');
        $ws->write("$p-ext.cnf", "basicConstraints=critical,CA:FALSE\nkeyUsage=critical,digitalSignature\nextendedKeyUsage=serverAuth\n"
            . "subjectKeyIdentifier=hash\nauthorityKeyIdentifier=keyid\nsubjectAltName={$san}\n");
        $this->run([
            $o, 'x509', ...$md, '-req', '-in', $ws->path("$p-server.csr"),
            '-CA', $ws->path("$p-ca.crt"), '-CAkey', $ws->path("$p-ca.key"),
            '-set_serial', '0x' . bin2hex(random_bytes(16)), '-days', (string) $days,
            '-extfile', $ws->path("$p-ext.cnf"), '-out', $ws->path("$p-server.crt"),
        ], 'No se pudo firmar el certificado');
        $this->run([$o, 'verify', '-CAfile', $ws->path("$p-ca.crt"), $ws->path("$p-server.crt")], 'La cadena no verifica');
        $ws->write("$p-fullchain.pem", $ws->read("$p-server.crt") . $ws->read("$p-ca.crt"));
    }

    private function pqReadme(string $cn, string $mldsa): string
    {
        $alg = strtolower(str_replace('-', '', $mldsa));
        if (\DarkCert\Core\I18n::lang() === 'en') {
            return $this->pqReadmeEn($cn, $mldsa, $alg);
        }
        return <<<TXT
        DarkCert - Certificado híbrido post-cuántico para {$cn}

        classic/  ECDSA P-384   -> clientes actuales
        pq/       {$mldsa}  -> clientes con soporte ML-DSA (FIPS 204)
        Intercambio de llaves TLS 1.3 híbrido: X25519MLKEM768 (ML-KEM, FIPS 203)

        ## Prueba rápida con OpenSSL >= 3.5
        openssl s_server -accept 8443 -www \\
          -cert  pq/server.crt      -key  pq/server.key      -cert_chain  pq/ca.crt \\
          -dcert classic/server.crt -dkey classic/server.key -dcert_chain classic/ca.crt \\
          -groups X25519MLKEM768:X25519

        openssl s_client -connect localhost:8443 -CAfile pq/ca.crt -sigalgs {$alg} -groups X25519MLKEM768 </dev/null
        openssl s_client -connect localhost:8443 -CAfile classic/ca.crt -sigalgs ecdsa_secp384r1_sha384 </dev/null

        ## nginx (compilado con OpenSSL >= 3.5)
        ssl_protocols TLSv1.3;
        ssl_certificate     pq/fullchain.pem;
        ssl_certificate_key pq/server.key;
        ssl_certificate     classic/fullchain.pem;
        ssl_certificate_key classic/server.key;
        ssl_ecdh_curve X25519MLKEM768:X25519:secp384r1;

        ## Apache httpd (mod_ssl con OpenSSL >= 3.5)
        SSLCertificateFile    pq/fullchain.pem
        SSLCertificateKeyFile pq/server.key
        SSLCertificateFile    classic/fullchain.pem
        SSLCertificateKeyFile classic/server.key
        SSLOpenSSLConfCmd Groups X25519MLKEM768:X25519:secp384r1

        NOTA: los navegadores todavía no confían en CAs ML-DSA; hoy la cadena PQ es para
        servicios internos, mTLS o laboratorio. El intercambio de llaves híbrido sí lo
        soportan Chrome y Firefox.
        TXT;
    }

    private function pqReadmeEn(string $cn, string $mldsa, string $alg): string
    {
        return <<<TXT
        DarkCert - Post-quantum hybrid certificate for {$cn}

        classic/  ECDSA P-384   -> current clients
        pq/       {$mldsa}  -> clients with ML-DSA support (FIPS 204)
        Hybrid TLS 1.3 key exchange: X25519MLKEM768 (ML-KEM, FIPS 203)

        ## Quick test with OpenSSL >= 3.5
        openssl s_server -accept 8443 -www \\
          -cert  pq/server.crt      -key  pq/server.key      -cert_chain  pq/ca.crt \\
          -dcert classic/server.crt -dkey classic/server.key -dcert_chain classic/ca.crt \\
          -groups X25519MLKEM768:X25519

        openssl s_client -connect localhost:8443 -CAfile pq/ca.crt -sigalgs {$alg} -groups X25519MLKEM768 </dev/null
        openssl s_client -connect localhost:8443 -CAfile classic/ca.crt -sigalgs ecdsa_secp384r1_sha384 </dev/null

        ## nginx (built with OpenSSL >= 3.5)
        ssl_protocols TLSv1.3;
        ssl_certificate     pq/fullchain.pem;
        ssl_certificate_key pq/server.key;
        ssl_certificate     classic/fullchain.pem;
        ssl_certificate_key classic/server.key;
        ssl_ecdh_curve X25519MLKEM768:X25519:secp384r1;

        ## Apache httpd (mod_ssl with OpenSSL >= 3.5)
        SSLCertificateFile    pq/fullchain.pem
        SSLCertificateKeyFile pq/server.key
        SSLCertificateFile    classic/fullchain.pem
        SSLCertificateKeyFile classic/server.key
        SSLOpenSSLConfCmd Groups X25519MLKEM768:X25519:secp384r1

        NOTE: browsers do not trust ML-DSA CAs yet; today the PQ chain is for internal
        services, mTLS or labs. The hybrid key exchange is supported by Chrome and Firefox.
        TXT;
    }

    // ------------------------------------------------------------------ utilidades

    /**
     * @param array<string, mixed> $d
     * @return array<string, string>
     */
    private function commonErrors(array $d, int $maxDays, bool $cnIsDomain = true): array
    {
        $errors = Validator::subjectErrors($d, false);
        if ($cnIsDomain && !Validator::domain($d['cn'])) {
            $errors['cn'] = 'Nombre de dominio inválido (ej. www.ejemplo.com).';
        } elseif (!$cnIsDomain && !Validator::dnField($d['cn'], 64) && !Validator::email($d['cn'])) {
            $errors['cn'] = "Nombre del cliente: letras, números, espacios y . , - _ & ( ) ' @ (máx. 64).";
        }
        if (($sanError = Validator::sanError($d['sans'])) !== null) {
            $errors['sans'] = $sanError;
        }
        if (!array_key_exists($d['key_type'], Validator::KEY_TYPES)) {
            $errors['key_type'] = 'Tipo de llave no soportado.';
        }
        if (Validator::days((string) $d['days'], $maxDays) === null) {
            $errors['days'] = "Vigencia entre 1 y {$maxDays} días.";
        }
        return $errors;
    }

    private function leafKeyUsage(string $keyType): string
    {
        return str_starts_with($keyType, 'ec') ? 'digitalSignature' : 'digitalSignature,keyEncipherment';
    }

    private function baseName(string $name): string
    {
        return Validator::filename(str_replace('*', 'wildcard', $name));
    }

    /**
     * @param list<string>          $argv
     * @param array<string, string> $env
     */
    private function run(array $argv, string $error, array $env = []): void
    {
        $r = Process::run($argv, $env);
        if ($r['code'] !== 0) {
            throw new \RuntimeException($error . ': ' . trim($r['stderr']));
        }
    }

    /**
     * @param array<string, string> $files nombre en workspace => nombre dentro del ZIP
     * @return array{filename: string, zip: string}
     */
    private function zip(Workspace $ws, string $filename, array $files): array
    {
        $zipPath = $ws->path('bundle.zip');
        $zip = new \ZipArchive();
        if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('No se pudo crear el ZIP');
        }
        foreach ($files as $source => $target) {
            $zip->addFile($ws->path($source), $target);
        }
        $zip->close();
        return ['filename' => $filename, 'zip' => $ws->read('bundle.zip')];
    }
}
