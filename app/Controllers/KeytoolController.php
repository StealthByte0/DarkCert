<?php

declare(strict_types=1);

namespace DarkCert\Controllers;

use DarkCert\Core\Controller;
use DarkCert\Core\Logger;
use DarkCert\Core\Response;
use DarkCert\Core\ValidationException;
use DarkCert\Services\KeystoreService;
use DarkCert\Services\Validator;

/** Java Keytool (operaciones de CertWizard_v2.sh). */
final class KeytoolController extends Controller
{
    private const STORE_EXT = ['jks', 'keystore', 'p12', 'pfx', 'ks', 'jceks'];
    private const CERT_EXT = ['cer', 'crt', 'pem', 'der'];

    private function service(): KeystoreService
    {
        return new KeystoreService();
    }

    /** @param array<string, mixed> $data */
    private function page(string $op, array $data, int $status = 200): Response
    {
        return $this->view('keytool/' . $op, $data + [
            'title'     => 'Keytool',
            'op'        => $op,
            'available' => $this->service()->available(),
            'old'       => [],
            'errors'    => [],
        ], $status);
    }

    public function index(): Response
    {
        return $this->page('index', ['title' => 'Java Keytool']);
    }

    // ------------------------------------------------------------------ 1. crear

    public function createForm(array $old = [], array $errors = [], int $status = 200): Response
    {
        return $this->page('create', [
            'title'    => 'Crear JKS',
            'old'      => $old + $this->subjectDefaults() + ['cn' => '', 'alias' => '', 'sans' => [], 'key_type' => 'rsa2048', 'days' => '365'],
            'errors'   => $errors,
            'keyTypes' => Validator::KEY_TYPES,
        ], $status);
    }

    public function create(): Response
    {
        $cn = strtolower($this->request->input('cn'));
        $d = $this->subjectInput() + [
            'cn'       => $cn,
            'alias'    => $this->request->input('alias') ?: $cn,
            'sans'     => $this->sansInput(),
            'key_type' => $this->request->input('key_type'),
            'days'     => $this->request->input('days'),
        ];
        try {
            $r = $this->service()->create($d + [
                'store_password'              => $this->request->secret('store_password'),
                'store_password_confirmation' => $this->request->secret('store_password_confirmation'),
            ]);
        } catch (ValidationException $e) {
            return $this->createForm($d, $e->errors(), 422);
        }
        Logger::audit('jks_creado', ['cn' => $cn]);
        return Response::download($r['zip'], $r['filename'], 'application/zip');
    }

    // ------------------------------------------------------------------ 2. CSR desde JKS

    public function csrForm(array $old = [], array $errors = [], int $status = 200): Response
    {
        return $this->page('csr', ['title' => 'CSR desde JKS', 'old' => $old + ['alias' => '', 'sans' => []], 'errors' => $errors], $status);
    }

    public function csr(): Response
    {
        $old = ['alias' => $this->request->input('alias'), 'sans' => $this->sansInput()];
        try {
            $errors = [];
            $files = $this->uploads(['store_file' => [self::STORE_EXT, true, 'pfx']], $errors);
            if ($errors !== []) {
                throw new ValidationException($errors);
            }
            $r = $this->service()->csr(
                $files['store_file'],
                $this->request->file('store_file')?->originalName() ?? '',
                $this->request->secret('store_password'),
                $old['alias'],
                $old['sans'],
            );
        } catch (ValidationException $e) {
            return $this->csrForm($old, $e->errors(), 422);
        }
        Logger::audit('csr_desde_jks', ['alias' => $old['alias']]);
        return Response::download($r['data'], $r['filename'], 'application/pkcs10');
    }

    // ------------------------------------------------------------------ 3. importar firmado

    public function importForm(array $old = [], array $errors = [], int $status = 200): Response
    {
        return $this->page('import', ['title' => 'Importar certificado firmado', 'old' => $old + ['alias' => ''], 'errors' => $errors], $status);
    }

    public function import(): Response
    {
        $old = ['alias' => $this->request->input('alias')];
        try {
            $errors = [];
            $files = $this->uploads([
                'store_file' => [self::STORE_EXT, true, 'pfx'],
                'cert_file'  => [self::CERT_EXT, true],
                'inter_file' => [self::CERT_EXT, false],
                'root_file'  => [self::CERT_EXT, false],
            ], $errors);
            if ($errors !== []) {
                throw new ValidationException($errors);
            }
            $r = $this->service()->importSigned(
                $files['store_file'],
                $this->request->file('store_file')?->originalName() ?? '',
                $this->request->secret('store_password'),
                $old['alias'],
                $files['cert_file'],
                ['inter_file' => $files['inter_file'], 'root_file' => $files['root_file']],
            );
        } catch (ValidationException $e) {
            return $this->importForm($old, $e->errors(), 422);
        }
        Logger::audit('jks_certificado_importado', ['archivo' => $r['filename']]);
        return Response::download($r['data'], $r['filename'], 'application/octet-stream');
    }

    // ------------------------------------------------------------------ 4. truststore / cacerts

    public function trustForm(array $errors = [], int $status = 200): Response
    {
        return $this->page('trust', ['title' => 'Truststore / cacerts', 'errors' => $errors], $status);
    }

    public function trust(): Response
    {
        try {
            $errors = [];
            $files = $this->uploads([
                'store_file' => [[...self::STORE_EXT, ''], false, 'pfx'],
                'root_file'  => [self::CERT_EXT, false],
                'inter_file' => [self::CERT_EXT, false],
                'cert_file'  => [self::CERT_EXT, false],
            ], $errors);
            if ($errors !== []) {
                throw new ValidationException($errors);
            }
            $certs = array_values(array_filter([$files['root_file'], $files['inter_file'], $files['cert_file']], static fn ($c) => $c !== ''));
            $password = $this->request->secret('store_password') ?: 'changeit';
            $r = $this->service()->trust(
                $files['store_file'] !== '' ? $files['store_file'] : null,
                $this->request->file('store_file')?->originalName() ?? '',
                $password,
                $certs,
            );
        } catch (ValidationException $e) {
            $errors = $e->errors();
            if (isset($errors['cert_files'])) {
                $errors['root_file'] = $errors['cert_files'];
            }
            return $this->trustForm($errors, 422);
        }
        Logger::audit('truststore_actualizado', ['archivo' => $r['filename'], 'agregados' => implode(',', $r['added'])]);
        return Response::download($r['data'], $r['filename'], 'application/octet-stream');
    }

    // ------------------------------------------------------------------ 5. PFX -> JKS

    public function pfxForm(array $old = [], array $errors = [], int $status = 200): Response
    {
        return $this->page('pfx', ['title' => 'PFX a JKS', 'old' => $old + ['output_name' => ''], 'errors' => $errors], $status);
    }

    public function pfx(): Response
    {
        $old = ['output_name' => $this->request->input('output_name')];
        try {
            $errors = [];
            $jksPassword = $this->request->secret('jks_password');
            if (($msg = Validator::password($jksPassword)) !== null) {
                $errors['jks_password'] = $msg;
            } elseif (!hash_equals($jksPassword, $this->request->secret('jks_password_confirmation'))) {
                $errors['jks_password_confirmation'] = 'Las contraseñas no coinciden.';
            }
            $pfxPassword = $this->request->secret('pfx_password');
            if ($pfxPassword === '') {
                $errors['pfx_password'] = 'Escribe la contraseña del PFX.';
            }
            $files = $this->uploads(['pfx_file' => [['pfx', 'p12'], true, 'pfx']], $errors);
            if ($errors !== []) {
                throw new ValidationException($errors);
            }
            $r = $this->service()->fromPfx($files['pfx_file'], $pfxPassword, $jksPassword, $old['output_name']);
        } catch (ValidationException $e) {
            return $this->pfxForm($old, $e->errors(), 422);
        }
        Logger::audit('jks_desde_pfx', ['archivo' => $r['filename']]);
        return Response::download($r['data'], $r['filename'], 'application/octet-stream');
    }

    // ------------------------------------------------------------------ 6. inspeccionar

    public function inspectForm(array $errors = [], int $status = 200, string $listing = ''): Response
    {
        return $this->page('inspect', ['title' => 'Inspeccionar keystore', 'errors' => $errors, 'listing' => $listing], $status);
    }

    public function inspect(): Response
    {
        try {
            $errors = [];
            $files = $this->uploads(['store_file' => [[...self::STORE_EXT, ''], true, 'pfx']], $errors);
            if ($errors !== []) {
                throw new ValidationException($errors);
            }
            $listing = $this->service()->inspect($files['store_file'], $this->request->secret('store_password'));
        } catch (ValidationException $e) {
            return $this->inspectForm($e->errors(), 422);
        }
        return $this->inspectForm([], 200, $listing);
    }
}
