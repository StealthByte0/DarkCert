<?php

declare(strict_types=1);

namespace DarkCert\Services;

use DarkCert\Core\ValidationException;

/**
 * Java Keytool en web: las operaciones de CertWizard_v2.sh.
 *
 *   1. Crear JKS (llave + certificado temporal) y su CSR      (CrearKeytool + GenerarSolicitud)
 *   2. CSR desde un JKS existente                             (GenerarSolicitud)
 *   3. Importar el certificado firmado por la CA al JKS       (SobreescribirCertificado)
 *   4. Agregar certificados ROOT/CA a un truststore / cacerts (InsertarCertificados)
 *   5. Convertir PFX/P12 a JKS
 *   6. Inspeccionar un keystore (keytool -list -v)
 *
 * Las contraseñas siempre van con -storepass:env / -keypass:env (nunca visibles en `ps`).
 */
final class KeystoreService
{
    private const ENV_STORE = 'DARKCERT_STORE_PASS';
    private const ENV_SRC = 'DARKCERT_SRC_PASS';

    public function available(): bool
    {
        return Process::which($this->keytool()) !== null;
    }

    private function keytool(): string
    {
        return (string) config('binaries.keytool');
    }

    /** keytool con mensajes en inglés (para interpretar errores de forma estable). */
    private function kt(string ...$args): array
    {
        return [$this->keytool(), '-J-Duser.language=en', '-J-Duser.country=US', ...$args];
    }

    // ------------------------------------------------------------------ 1. crear JKS + CSR

    /**
     * @param array<string, mixed> $d cn, alias, sans, key_type, days, store_password + subject
     * @return array{filename: string, zip: string}
     */
    public function create(array $d): array
    {
        $this->assertAvailable('cn');
        $errors = Validator::subjectErrors($d, false);
        if (!Validator::domain($d['cn'])) {
            $errors['cn'] = 'Nombre de dominio inválido (ej. www.ejemplo.com).';
        }
        if (!Validator::alias($d['alias'])) {
            $errors['alias'] = 'Alias inválido: letras, números, . _ - * (máx. 64).';
        }
        if (($sanError = Validator::sanError($d['sans'])) !== null) {
            $errors['sans'] = $sanError;
        }
        if (!array_key_exists($d['key_type'], Validator::KEY_TYPES)) {
            $errors['key_type'] = 'Tipo de llave no soportado.';
        }
        if (Validator::days((string) $d['days'], 3650) === null) {
            $errors['days'] = 'Vigencia entre 1 y 3650 días.';
        }
        $this->passwordErrors($d, 'store_password', $errors);
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        [$keyalg, $sizeArgs, $sigalg] = match ($d['key_type']) {
            'rsa2048' => ['RSA', ['-keysize', '2048'], 'SHA256withRSA'],
            'rsa3072' => ['RSA', ['-keysize', '3072'], 'SHA256withRSA'],
            'rsa4096' => ['RSA', ['-keysize', '4096'], 'SHA256withRSA'],
            'ecp256'  => ['EC', ['-groupname', 'secp256r1'], 'SHA256withECDSA'],
            'ecp384'  => ['EC', ['-groupname', 'secp384r1'], 'SHA384withECDSA'],
        };
        $san = $this->keytoolSan($d['cn'], $d['sans']);
        $env = [self::ENV_STORE => $d['store_password']];

        $ws = new Workspace();
        try {
            $genArgs = array_merge(
                ['-genkeypair', '-alias', $d['alias'], '-keyalg', $keyalg],
                $sizeArgs,
                ['-sigalg', $sigalg, '-dname', CertTools::javaDname($d['cn'], $d), '-ext', $san, '-validity', (string) $d['days'],
                    '-keystore', $ws->path('out.jks'), '-storetype', 'JKS',
                    '-storepass:env', self::ENV_STORE, '-keypass:env', self::ENV_STORE],
            );
            $this->run($this->kt(...$genArgs), $env, 'No se pudo crear el keystore');

            $this->run($this->kt(
                '-certreq', '-alias', $d['alias'], '-sigalg', $sigalg, '-ext', $san,
                '-keystore', $ws->path('out.jks'), '-file', $ws->path('out.csr'),
                '-storepass:env', self::ENV_STORE, '-keypass:env', self::ENV_STORE,
            ), $env, 'No se pudo generar la CSR');

            $base = Validator::filename(str_replace('*', 'wildcard', $d['cn']));
            return $this->zip($ws, $base . '.zip', ['out.jks' => $base . '.jks', 'out.csr' => $base . '.csr']);
        } finally {
            $ws->cleanup();
        }
    }

    // ------------------------------------------------------------------ 2. CSR desde JKS

    /**
     * @param list<string> $sans
     * @return array{filename: string, data: string}
     */
    public function csr(string $storeData, string $storeName, string $password, string $alias, array $sans): array
    {
        $this->assertAvailable('store_file');
        $errors = [];
        if ($alias !== '' && !Validator::alias($alias)) {
            $errors['alias'] = 'Alias inválido.';
        }
        if (($sanError = Validator::sanError($sans)) !== null) {
            $errors['sans'] = $sanError;
        }
        if ($password === '') {
            $errors['store_password'] = 'Escribe la contraseña del keystore.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $ws = new Workspace();
        try {
            $ws->write('in.ks', $storeData);
            $env = [self::ENV_STORE => $password];
            $alias = $this->resolveKeyAlias($ws, $env, $alias);

            $args = ['-certreq', '-alias', $alias, '-keystore', $ws->path('in.ks'), '-file', $ws->path('out.csr'),
                '-storepass:env', self::ENV_STORE, '-keypass:env', self::ENV_STORE];
            if ($sans !== []) {
                array_push($args, '-ext', $this->keytoolSan($sans[0], array_slice($sans, 1)));
            }
            $this->run($this->kt(...$args), $env, 'No se pudo generar la CSR');

            $name = Validator::filename(pathinfo($storeName, PATHINFO_FILENAME) ?: $alias, 'keystore');
            return ['filename' => $name . '.csr', 'data' => $ws->read('out.csr')];
        } finally {
            $ws->cleanup();
        }
    }

    // ------------------------------------------------------------------ 3. importar certificado firmado

    /**
     * Importa la respuesta de la CA (certificado firmado + cadena) sobre la llave del JKS.
     *
     * @param list<string> $chainFiles intermedio / root (opcionales)
     * @return array{filename: string, data: string}
     */
    public function importSigned(string $storeData, string $storeName, string $password, string $alias, string $certData, array $chainFiles): array
    {
        $this->assertAvailable('store_file');
        $errors = [];
        if ($alias !== '' && !Validator::alias($alias)) {
            $errors['alias'] = 'Alias inválido.';
        }
        if ($password === '') {
            $errors['store_password'] = 'Escribe la contraseña del keystore.';
        }
        $chain = [];
        try {
            $chain[] = CertTools::certificates($certData, 'cert_file')[0];
        } catch (ValidationException $e) {
            $errors += $e->errors();
        }
        foreach ($chainFiles as $field => $data) {
            if ($data === '') {
                continue;
            }
            try {
                array_push($chain, ...CertTools::certificates($data, (string) $field));
            } catch (ValidationException $e) {
                $errors += $e->errors();
            }
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $ws = new Workspace();
        try {
            $ws->write('in.ks', $storeData);
            $ws->write('reply.pem', implode('', $chain)); // keytool acepta una secuencia de certificados X.509
            $env = [self::ENV_STORE => $password];
            $alias = $this->resolveKeyAlias($ws, $env, $alias);

            $this->run($this->kt(
                '-importcert', '-trustcacerts', '-noprompt', '-alias', $alias,
                '-file', $ws->path('reply.pem'), '-keystore', $ws->path('in.ks'),
                '-storepass:env', self::ENV_STORE, '-keypass:env', self::ENV_STORE,
            ), $env, 'No se pudo importar el certificado');

            return ['filename' => $this->outputName($storeName, 'keystore.jks'), 'data' => $ws->read('in.ks')];
        } finally {
            $ws->cleanup();
        }
    }

    // ------------------------------------------------------------------ 4. truststore / cacerts

    /**
     * Agrega certificados de confianza (ROOT, CA, servidor) a un truststore o cacerts subido,
     * o crea un truststore nuevo si no se sube ninguno.
     *
     * @param list<string> $certFiles
     * @return array{filename: string, data: string, added: list<string>}
     */
    public function trust(?string $storeData, string $storeName, string $password, array $certFiles): array
    {
        $this->assertAvailable('cert_files');
        $errors = [];
        if (($msg = Validator::password($password, 6)) !== null) {
            $errors['store_password'] = $msg;
        }
        $certs = [];
        foreach ($certFiles as $i => $data) {
            try {
                array_push($certs, ...CertTools::certificates($data, 'cert_files'));
            } catch (ValidationException $e) {
                $errors['cert_files'] = 'El archivo #' . ($i + 1) . ' no contiene un certificado válido.';
            }
        }
        if ($certs === [] && !isset($errors['cert_files'])) {
            $errors['cert_files'] = 'Sube al menos un certificado.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $ws = new Workspace();
        try {
            $env = [self::ENV_STORE => $password];
            $isNew = $storeData === null;
            if (!$isNew) {
                $ws->write('store.ks', $storeData);
            }
            $existing = $isNew ? [] : array_keys($this->listAliases($ws, $env));

            $added = [];
            foreach ($certs as $i => $pem) {
                $alias = $this->uniqueAlias(CertTools::commonName($pem) ?: 'cert', $existing);
                $existing[] = $alias;
                $ws->write("cert{$i}.pem", $pem);
                $args = ['-importcert', '-noprompt', '-alias', $alias, '-file', $ws->path("cert{$i}.pem"),
                    '-keystore', $ws->path('store.ks'), '-storepass:env', self::ENV_STORE];
                if ($isNew) {
                    array_push($args, '-storetype', 'JKS');
                }
                $this->run($this->kt(...$args), $env, 'No se pudo agregar el certificado');
                $added[] = $alias;
            }

            $name = $isNew ? 'truststore.jks' : $this->outputName($storeName, 'cacerts');
            return ['filename' => $name, 'data' => $ws->read('store.ks'), 'added' => $added];
        } finally {
            $ws->cleanup();
        }
    }

    // ------------------------------------------------------------------ 5. PFX -> JKS

    /** @return array{filename: string, data: string} */
    public function fromPfx(string $pfxData, string $pfxPassword, string $jksPassword, string $outputName): array
    {
        $this->assertAvailable('pfx_file');
        $ws = new Workspace();
        try {
            $ws->write('in.pfx', $pfxData);
            if (!$this->pfxOpens($ws->path('in.pfx'), $pfxPassword)) {
                throw ValidationException::field('pfx_password', 'Contraseña del PFX incorrecta o el archivo no es PKCS#12.');
            }
            $this->run($this->kt(
                '-importkeystore', '-noprompt',
                '-srckeystore', $ws->path('in.pfx'), '-srcstoretype', 'PKCS12',
                '-destkeystore', $ws->path('out.jks'), '-deststoretype', 'JKS',
                '-srcstorepass:env', self::ENV_SRC, '-deststorepass:env', self::ENV_STORE,
            ), [self::ENV_SRC => $pfxPassword, self::ENV_STORE => $jksPassword], 'No se pudo convertir el PFX');

            $name = preg_replace('/\.jks$/i', '', Validator::filename($outputName, 'keystore'));
            return ['filename' => $name . '.jks', 'data' => $ws->read('out.jks')];
        } finally {
            $ws->cleanup();
        }
    }

    // ------------------------------------------------------------------ 6. inspeccionar

    public function inspect(string $storeData, string $password): string
    {
        $this->assertAvailable('store_file');
        if ($password === '') {
            throw ValidationException::field('store_password', 'Escribe la contraseña del keystore.');
        }
        $ws = new Workspace();
        try {
            $ws->write('in.ks', $storeData);
            $r = $this->run($this->kt('-list', '-v', '-keystore', $ws->path('in.ks'), '-storepass:env', self::ENV_STORE),
                [self::ENV_STORE => $password], 'No se pudo leer el keystore');
            return mb_substr($r['stdout'], 0, 200000);
        } finally {
            $ws->cleanup();
        }
    }

    // ------------------------------------------------------------------ utilidades

    /**
     * Si no se indicó alias, usa la única entrada con llave privada del keystore.
     *
     * @param array<string, string> $env
     */
    private function resolveKeyAlias(Workspace $ws, array $env, string $alias): string
    {
        $entries = $this->listAliases($ws, $env, 'in.ks');
        if ($alias !== '') {
            if (!isset($entries[strtolower($alias)])) {
                throw ValidationException::field('alias', 'El alias no existe en el keystore. Disponibles: ' . implode(', ', array_keys($entries)));
            }
            return $alias;
        }
        $keys = array_keys(array_filter($entries, static fn ($type) => $type === 'PrivateKeyEntry'));
        if (count($keys) !== 1) {
            throw ValidationException::field(
                'alias',
                $keys === [] ? 'El keystore no tiene ninguna llave privada.' : 'Hay varias llaves; escribe el alias: ' . implode(', ', $keys)
            );
        }
        return $keys[0];
    }

    /**
     * @param array<string, string> $env
     * @return array<string, string> alias (minúsculas) => tipo de entrada
     */
    private function listAliases(Workspace $ws, array $env, string $file = 'store.ks'): array
    {
        $r = $this->run($this->kt('-list', '-keystore', $ws->path($file), '-storepass:env', self::ENV_STORE), $env, 'No se pudo leer el keystore');
        $out = [];
        // Formato: "alias, Dec 7, 2026, PrivateKeyEntry," / "trustedCertEntry,"
        if (preg_match_all('/^(.+?),\s.*?,\s*(PrivateKeyEntry|trustedCertEntry|SecretKeyEntry),\s*$/mi', $r['stdout'], $m, PREG_SET_ORDER)) {
            foreach ($m as $row) {
                $out[strtolower(trim($row[1]))] = $row[2];
            }
        }
        return $out;
    }

    /** @param list<string> $existing */
    private function uniqueAlias(string $cn, array $existing): string
    {
        $base = strtolower(trim(preg_replace('/[^A-Za-z0-9._-]+/', '-', $cn) ?? 'cert', '-.')) ?: 'cert';
        $base = substr($base, 0, 56);
        $alias = $base;
        for ($n = 2; in_array($alias, $existing, true); $n++) {
            $alias = $base . '-' . $n;
        }
        return $alias;
    }

    /** @param list<string> $sans */
    private function keytoolSan(string $cn, array $sans): string
    {
        $entries = [];
        foreach (array_unique([$cn, ...$sans]) as $name) {
            $entries[] = (Validator::ip($name) ? 'ip:' : 'dns:') . $name;
        }
        return 'SAN=' . implode(',', $entries);
    }

    private function outputName(string $uploaded, string $fallback): string
    {
        return Validator::filename($uploaded, $fallback);
    }

    /**
     * @param array<string, mixed>  $d
     * @param array<string, string> $errors
     */
    private function passwordErrors(array $d, string $field, array &$errors): void
    {
        if (($msg = Validator::password((string) $d[$field])) !== null) {
            $errors[$field] = $msg;
        } elseif (!hash_equals((string) $d[$field], (string) ($d[$field . '_confirmation'] ?? ''))) {
            $errors[$field . '_confirmation'] = 'Las contraseñas no coinciden.';
        }
    }

    private function pfxOpens(string $path, string $password): bool
    {
        $openssl = (string) config('binaries.openssl');
        foreach ([[], ['-legacy']] as $extra) { // -legacy: PFX viejos de Windows (RC2)
            $r = Process::run([$openssl, 'pkcs12', '-in', $path, '-noout', '-passin', 'env:' . self::ENV_SRC, ...$extra], [self::ENV_SRC => $password]);
            if ($r['code'] === 0) {
                return true;
            }
        }
        return false;
    }

    private function assertAvailable(string $field): void
    {
        if (!$this->available()) {
            throw ValidationException::field($field, 'keytool no está instalado en el servidor (paquete default-jre-headless u openjdk).');
        }
    }

    /**
     * Ejecuta keytool y traduce sus errores conocidos a mensajes claros por campo.
     *
     * @param list<string>          $argv
     * @param array<string, string> $env
     * @return array{code: int, stdout: string, stderr: string}
     */
    private function run(array $argv, array $env, string $error): array
    {
        $r = Process::run($argv, $env);
        if ($r['code'] === 0) {
            return $r;
        }
        $out = $r['stdout'] . ' ' . $r['stderr'];
        $known = [
            '/password was incorrect|tampered with|Keystore was tampered|keystore password/i' => ['store_password', 'Contraseña del keystore incorrecta.'],
            '/Invalid keystore format|Unrecognized keystore format|toDerInputStream|not a keystore/i' => ['store_file', 'El archivo no es un keystore válido (JKS o PKCS12).'],
            '/Public keys in reply and keystore don.t match|reply does not contain public key/i' => ['cert_file', 'El certificado firmado NO corresponde a la llave de ese alias.'],
            '/Failed to establish chain from reply/i' => ['inter_file', 'No se pudo armar la cadena: sube también el certificado intermedio y el ROOT de la CA.'],
            '/Certificate reply and certificate in keystore are identical/i' => ['cert_file', 'Ese certificado ya está importado en el keystore.'],
            '/Alias <.+> does not exist/i' => ['alias', 'El alias no existe en el keystore.'],
            '/Certificate not imported, alias <.+> already exists/i' => ['alias', 'Ya existe una entrada con ese alias.'],
            '/Input not an X.509 certificate/i' => ['cert_file', 'El archivo no es un certificado X.509 válido.'],
            '/must be at least 6 characters/i' => ['store_password', 'La contraseña debe tener al menos 6 caracteres.'],
        ];
        foreach ($known as $pattern => [$field, $message]) {
            if (preg_match($pattern, $out)) {
                throw ValidationException::field($field, $message);
            }
        }
        throw new \RuntimeException($error . ': ' . trim($out));
    }

    /**
     * @param array<string, string> $files
     * @return array{filename: string, zip: string}
     */
    private function zip(Workspace $ws, string $filename, array $files): array
    {
        $zip = new \ZipArchive();
        if ($zip->open($ws->path('bundle.zip'), \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('No se pudo crear el ZIP');
        }
        foreach ($files as $source => $target) {
            $zip->addFile($ws->path($source), $target);
        }
        $zip->close();
        return ['filename' => $filename, 'zip' => $ws->read('bundle.zip')];
    }
}
