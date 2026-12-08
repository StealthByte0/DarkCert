<?php

declare(strict_types=1);

namespace DarkCert\Services;

use DarkCert\Core\ValidationException;

/**
 * Genera llave privada + CSR.
 *
 * Antes se escribía un archivo de configuración de OpenSSL concatenando lo que el
 * usuario escribía (un salto de línea en "Organización" permitía agregar extensiones
 * arbitrarias) y se ejecutaba con shell_exec. Ahora el Subject va en -subj y los SAN
 * en -addext, ambos con valores validados, y openssl se ejecuta sin shell.
 */
final class CsrService
{
    /**
     * @param array{cn: string, sans: list<string>, key_type: string, digest: string,
     *              C: string, ST: string, L: string, O: string, OU: string, email: string} $data
     * @return array{filename: string, zip: string}
     * @throws ValidationException
     */
    public function generate(array $data): array
    {
        $this->validate($data);

        $ws = new Workspace();
        try {
            $base = Validator::filename(str_replace('*', 'wildcard', $data['cn']));
            $keyFile = $ws->path('private.key');
            $csrFile = $ws->path('request.csr');

            $argv = [(string) config('binaries.openssl'), 'req', '-new', '-utf8', '-nodes'];
            array_push($argv, ...CertTools::newKeyArgs($data['key_type']));
            array_push(
                $argv,
                '-keyout', $keyFile,
                '-out', $csrFile,
                '-subj', CertTools::subject($data['cn'], $data),
                '-addext', 'subjectAltName=' . CertTools::opensslSan($data['cn'], $data['sans']),
                '-' . $data['digest'],
            );

            $result = Process::run($argv);
            if ($result['code'] !== 0 || !$ws->exists('private.key') || !$ws->exists('request.csr')) {
                throw new \RuntimeException('openssl req falló: ' . trim($result['stderr']));
            }
            chmod($keyFile, 0600);

            $verify = Process::run([(string) config('binaries.openssl'), 'req', '-in', $csrFile, '-noout', '-verify']);
            if ($verify['code'] !== 0) {
                throw new \RuntimeException('La CSR generada no pasó la verificación: ' . trim($verify['stderr']));
            }

            $zipPath = $ws->path('bundle.zip');
            $zip = new \ZipArchive();
            if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
                throw new \RuntimeException('No se pudo crear el ZIP');
            }
            $zip->addFile($csrFile, $base . '.csr');
            $zip->addFile($keyFile, $base . '.key');
            $zip->close();

            return ['filename' => $base . '.zip', 'zip' => $ws->read('bundle.zip')];
        } finally {
            $ws->cleanup();
        }
    }

    /** @param array<string, mixed> $data */
    private function validate(array $data): void
    {
        $errors = Validator::subjectErrors($data, true);

        if (!Validator::domain($data['cn'])) {
            $errors['cn'] = 'Nombre de dominio inválido (ej. www.ejemplo.com o *.ejemplo.com).';
        }
        if (($sanError = Validator::sanError($data['sans'])) !== null) {
            $errors['sans'] = $sanError;
        }
        if (!array_key_exists($data['key_type'], Validator::KEY_TYPES)) {
            $errors['key_type'] = 'Tipo de llave no soportado.';
        }
        if (!array_key_exists($data['digest'], Validator::DIGESTS)) {
            $errors['digest'] = 'Algoritmo de firma no soportado.';
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }
    }
}
