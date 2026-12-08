<?php

declare(strict_types=1);

namespace DarkCert\Controllers;

use DarkCert\Core\Controller;
use DarkCert\Core\Logger;
use DarkCert\Core\Response;
use DarkCert\Core\ValidationException;
use DarkCert\Services\BundleService;
use DarkCert\Services\Validator;

/** PFX y P12: ambos son PKCS#12, solo cambia la extensión del archivo final. */
final class Pkcs12Controller extends Controller
{
    public function pfxForm(): Response
    {
        return $this->form('pfx');
    }

    public function p12Form(): Response
    {
        return $this->form('p12');
    }

    public function pfx(): Response
    {
        return $this->build('pfx');
    }

    public function p12(): Response
    {
        return $this->build('p12');
    }

    private function build(string $format): Response
    {
        $old = [
            'output_name' => $this->request->input('output_name'),
            'legacy'      => $this->request->boolean('legacy'),
        ];

        try {
            $password = $this->request->secret('password');
            $errors = [];
            if (($msg = Validator::password($password)) !== null) {
                $errors['password'] = $msg;
            } elseif (!hash_equals($password, $this->request->secret('password_confirmation'))) {
                $errors['password_confirmation'] = 'Las contraseñas no coinciden.';
            }

            $files = $this->readFiles($errors);
            if ($errors !== []) {
                throw new ValidationException($errors);
            }

            $result = (new BundleService())->pkcs12(
                $files['key_file'],
                $this->request->secret('key_passphrase'),
                $files['cert_file'],
                ['inter_file' => $files['inter_file'], 'root_file' => $files['root_file']],
                $password,
                $old['output_name'],
                $format,
                $old['legacy'],
            );
        } catch (ValidationException $e) {
            return $this->form($format, $old, $e->errors(), 422);
        }

        Logger::audit($format . '_generado', ['archivo' => $result['filename'], 'legacy' => $old['legacy']]);
        return Response::download($result['data'], $result['filename'], 'application/x-pkcs12');
    }

    /**
     * @param array<string, string> $errors
     * @return array<string, string>
     */
    private function readFiles(array &$errors): array
    {
        $max = (int) config('uploads.max_pem_bytes');
        $spec = [
            'key_file'   => [['key', 'pem'], true],
            'cert_file'  => [['cer', 'crt', 'pem', 'der'], true],
            'inter_file' => [['cer', 'crt', 'pem', 'der'], false],
            'root_file'  => [['cer', 'crt', 'pem', 'der'], false],
        ];
        $out = [];
        foreach ($spec as $field => [$ext, $required]) {
            $out[$field] = '';
            $file = $this->request->file($field);
            if ($file === null) {
                if ($required) {
                    $errors[$field] = 'Este archivo es obligatorio.';
                }
                continue;
            }
            try {
                $out[$field] = $file->contents($max, $ext);
            } catch (ValidationException $e) {
                $errors += $e->errors();
            }
        }
        return $out;
    }

    /**
     * @param array<string, mixed>  $old
     * @param array<string, string> $errors
     */
    private function form(string $format, array $old = [], array $errors = [], int $status = 200): Response
    {
        return $this->view('pkcs12/form', [
            'title'  => strtoupper($format),
            'format' => $format,
            'old'    => $old + ['output_name' => '', 'legacy' => false],
            'errors' => $errors,
        ], $status);
    }
}
