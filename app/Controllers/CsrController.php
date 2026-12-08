<?php

declare(strict_types=1);

namespace DarkCert\Controllers;

use DarkCert\Core\Controller;
use DarkCert\Core\Logger;
use DarkCert\Core\Response;
use DarkCert\Core\ValidationException;
use DarkCert\Services\CsrService;
use DarkCert\Services\Validator;

/** CSR simple (CERT) y CSR con múltiples nombres (SAN). */
final class CsrController extends Controller
{
    public function simpleForm(): Response
    {
        return $this->form('simple');
    }

    public function sanForm(): Response
    {
        return $this->form('san');
    }

    public function simple(): Response
    {
        return $this->generate('simple');
    }

    public function san(): Response
    {
        return $this->generate('san');
    }

    private function generate(string $mode): Response
    {
        $sans = $mode === 'san' ? $this->request->inputList('sans') : [];
        $cn = $mode === 'san' ? (string) array_shift($sans) : $this->request->input('cn');

        $data = [
            'cn'       => strtolower($cn),
            'sans'     => array_map('strtolower', $sans),
            'key_type' => $this->request->input('key_type', 'rsa2048'),
            'digest'   => $this->request->input('digest', 'sha256'),
            'C'        => strtoupper($this->request->input('C')),
            'ST'       => $this->request->input('ST'),
            'L'        => $this->request->input('L'),
            'O'        => $this->request->input('O'),
            'OU'       => $this->request->input('OU'),
            'email'    => $this->request->input('email'),
        ];

        try {
            $result = (new CsrService())->generate($data);
        } catch (ValidationException $e) {
            $errors = $e->errors();
            if ($mode === 'san' && isset($errors['cn'])) {
                $errors['sans'] = 'El primer nombre (DNS principal) es inválido.';
            }
            return $this->form($mode, $data, $errors, 422);
        }

        Logger::audit('csr_generada', ['cn' => $data['cn'], 'sans' => count($data['sans']), 'key' => $data['key_type']]);
        return Response::download($result['zip'], $result['filename'], 'application/zip');
    }

    /**
     * @param array<string, mixed>  $old
     * @param array<string, string> $errors
     */
    private function form(string $mode, array $old = [], array $errors = [], int $status = 200): Response
    {
        $defaults = (array) config('csr_defaults');
        $old += [
            'cn' => '', 'sans' => [], 'key_type' => 'rsa2048', 'digest' => 'sha256',
            'C' => $defaults['C'] ?? 'MX', 'ST' => $defaults['ST'] ?? '', 'L' => $defaults['L'] ?? '',
            'O' => $defaults['O'] ?? '', 'OU' => $defaults['OU'] ?? '', 'email' => $defaults['email'] ?? '',
        ];
        if ($mode === 'san' && $old['cn'] !== '') {
            array_unshift($old['sans'], $old['cn']);
        }

        return $this->view('csr/form', [
            'title'    => $mode === 'san' ? 'CSR con SAN' : 'CSR',
            'mode'     => $mode,
            'old'      => $old,
            'errors'   => $errors,
            'keyTypes' => Validator::KEY_TYPES,
            'digests'  => Validator::DIGESTS,
        ], $status);
    }
}
