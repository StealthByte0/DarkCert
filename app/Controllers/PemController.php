<?php

declare(strict_types=1);

namespace DarkCert\Controllers;

use DarkCert\Core\Controller;
use DarkCert\Core\Logger;
use DarkCert\Core\Response;
use DarkCert\Core\ValidationException;
use DarkCert\Services\BundleService;

final class PemController extends Controller
{
    public function form(array $old = [], array $errors = [], int $status = 200): Response
    {
        return $this->view('pem/form', [
            'title'  => 'PEM',
            'old'    => $old + ['output_name' => '', 'include_key' => true],
            'errors' => $errors,
        ], $status);
    }

    public function build(): Response
    {
        $old = [
            'output_name' => $this->request->input('output_name'),
            'include_key' => $this->request->boolean('include_key'),
        ];
        $max = (int) config('uploads.max_pem_bytes');
        $ext = ['cer', 'crt', 'pem', 'der'];

        try {
            $errors = [];
            $files = [];
            foreach (['key_file' => [['key', 'pem'], true], 'cert_file' => [$ext, true], 'inter_file' => [$ext, false], 'root_file' => [$ext, false]] as $field => [$allowed, $required]) {
                $files[$field] = '';
                $file = $this->request->file($field);
                if ($file === null) {
                    if ($required) {
                        $errors[$field] = 'Este archivo es obligatorio.';
                    }
                    continue;
                }
                try {
                    $files[$field] = $file->contents($max, $allowed);
                } catch (ValidationException $e) {
                    $errors += $e->errors();
                }
            }
            if ($errors !== []) {
                throw new ValidationException($errors);
            }

            $result = (new BundleService())->pem(
                $files['key_file'],
                $this->request->secret('key_passphrase'),
                $files['cert_file'],
                ['inter_file' => $files['inter_file'], 'root_file' => $files['root_file']],
                $old['output_name'],
                $old['include_key'],
            );
        } catch (ValidationException $e) {
            return $this->form($old, $e->errors(), 422);
        }

        Logger::audit('pem_generado', ['archivo' => $result['filename'], 'con_llave' => $old['include_key']]);
        return Response::download($result['data'], $result['filename'], 'application/x-pem-file');
    }
}
