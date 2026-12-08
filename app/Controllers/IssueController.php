<?php

declare(strict_types=1);

namespace DarkCert\Controllers;

use DarkCert\Core\Controller;
use DarkCert\Core\Logger;
use DarkCert\Core\Response;
use DarkCert\Core\ValidationException;
use DarkCert\Services\IssuerService;
use DarkCert\Services\Validator;

/** Emisión: self-signed, CA local, firma con CA (servidor / cliente mTLS) y post-cuántico. */
final class IssueController extends Controller
{
    // ------------------------------------------------------------------ self-signed

    public function selfSignedForm(array $old = [], array $errors = [], int $status = 200): Response
    {
        return $this->view('issue/selfsigned', [
            'title'    => 'Self-signed',
            'old'      => $old + $this->subjectDefaults() + ['cn' => '', 'sans' => [], 'key_type' => 'rsa2048', 'days' => '365'],
            'errors'   => $errors,
            'keyTypes' => Validator::KEY_TYPES,
        ], $status);
    }

    public function selfSigned(): Response
    {
        $d = $this->subjectInput() + [
            'cn'       => strtolower($this->request->input('cn')),
            'sans'     => $this->sansInput(),
            'key_type' => $this->request->input('key_type'),
            'days'     => $this->request->input('days'),
        ];
        try {
            $r = (new IssuerService())->selfSigned($d);
        } catch (ValidationException $e) {
            return $this->selfSignedForm($d, $e->errors(), 422);
        }
        Logger::audit('selfsigned_generado', ['cn' => $d['cn'], 'dias' => $d['days']]);
        return Response::download($r['zip'], $r['filename'], 'application/zip');
    }

    // ------------------------------------------------------------------ CA local

    public function caForm(array $old = [], array $errors = [], int $status = 200): Response
    {
        return $this->view('issue/ca', [
            'title'    => 'CA local',
            'old'      => $old + $this->subjectDefaults() + ['name' => '', 'key_type' => 'rsa4096', 'days' => '3650'],
            'errors'   => $errors,
            'keyTypes' => Validator::KEY_TYPES,
        ], $status);
    }

    public function ca(): Response
    {
        $d = $this->subjectInput() + [
            'name'         => $this->request->input('name'),
            'key_type'     => $this->request->input('key_type'),
            'days'         => $this->request->input('days'),
            'key_password' => $this->request->secret('key_password'),
        ];
        try {
            if ($d['key_password'] !== '' && !hash_equals($d['key_password'], $this->request->secret('key_password_confirmation'))) {
                throw ValidationException::field('key_password_confirmation', 'Las contraseñas no coinciden.');
            }
            $r = (new IssuerService())->rootCa($d);
        } catch (ValidationException $e) {
            unset($d['key_password']);
            return $this->caForm($d, $e->errors(), 422);
        }
        Logger::audit('ca_generada', ['nombre' => $d['name'], 'llave_cifrada' => $d['key_password'] !== '']);
        return Response::download($r['zip'], $r['filename'], 'application/zip');
    }

    // ------------------------------------------------------------------ firma con CA

    public function signForm(array $old = [], array $errors = [], int $status = 200): Response
    {
        return $this->view('issue/sign', [
            'title'    => 'Firmar con CA',
            'old'      => $old + $this->subjectDefaults() + ['type' => 'server', 'cn' => '', 'sans' => [], 'key_type' => 'rsa2048', 'days' => '825'],
            'errors'   => $errors,
            'keyTypes' => Validator::KEY_TYPES,
        ], $status);
    }

    public function sign(): Response
    {
        $type = $this->request->input('type') === 'client' ? 'client' : 'server';
        $d = $this->subjectInput() + [
            'type'     => $type,
            'cn'       => $type === 'server' ? strtolower($this->request->input('cn')) : $this->request->input('cn'),
            'sans'     => $this->sansInput(),
            'key_type' => $this->request->input('key_type'),
            'days'     => $this->request->input('days'),
        ];
        try {
            $errors = [];
            $p12 = $this->request->secret('p12_password');
            if ($p12 !== '' && !hash_equals($p12, $this->request->secret('p12_password_confirmation'))) {
                $errors['p12_password_confirmation'] = 'Las contraseñas no coinciden.';
            }
            $files = $this->uploads([
                'ca_cert' => [['crt', 'cer', 'pem', 'der'], true],
                'ca_key'  => [['key', 'pem'], true],
            ], $errors);
            if ($errors !== []) {
                throw new ValidationException($errors);
            }
            $r = (new IssuerService())->signWithCa($d + [
                'ca_cert'         => $files['ca_cert'],
                'ca_key'          => $files['ca_key'],
                'ca_key_password' => $this->request->secret('ca_key_password'),
                'p12_password'    => $p12,
            ]);
        } catch (ValidationException $e) {
            return $this->signForm($d, $e->errors(), 422);
        }
        Logger::audit('firmado_con_ca', ['tipo' => $type, 'cn' => $d['cn']]);
        return Response::download($r['zip'], $r['filename'], 'application/zip');
    }

    // ------------------------------------------------------------------ post-cuántico

    public function pqForm(array $old = [], array $errors = [], int $status = 200): Response
    {
        return $this->view('issue/pq', [
            'title'     => 'Post-cuántico',
            'old'       => $old + ['cn' => '', 'sans' => [], 'mldsa' => 'ML-DSA-65', 'days' => '365', 'ca_name' => 'DarkCert PQ Root CA'],
            'errors'    => $errors,
            'levels'    => Validator::MLDSA_LEVELS,
            'supported' => (new IssuerService())->pqSupported(),
        ], $status);
    }

    public function pq(): Response
    {
        $d = [
            'cn'      => strtolower($this->request->input('cn')),
            'sans'    => $this->sansInput(),
            'mldsa'   => $this->request->input('mldsa'),
            'days'    => $this->request->input('days'),
            'ca_name' => $this->request->input('ca_name'),
        ];
        try {
            $r = (new IssuerService())->pqHybrid($d);
        } catch (ValidationException $e) {
            return $this->pqForm($d, $e->errors(), 422);
        }
        Logger::audit('pq_hibrido_generado', ['cn' => $d['cn'], 'nivel' => $d['mldsa']]);
        return Response::download($r['zip'], $r['filename'], 'application/zip');
    }
}
