<?php

declare(strict_types=1);

namespace DarkCert\Core;

abstract class Controller
{
    public function __construct(protected readonly Request $request)
    {
    }

    /** @param array<string, mixed> $data */
    protected function view(string $template, array $data = [], int $status = 200): Response
    {
        $data += [
            'title'       => config('app_name'),
            'currentPath' => $this->request->path(),
            'username'    => Session::get('username'),
            'user'        => \DarkCert\Services\Auth::user(),
            'flash'       => Session::pullFlash(),
            'errors'      => [],
            'old'         => [],
        ];
        return Response::html(View::render($template, $data), $status);
    }

    protected function redirect(string $path): Response
    {
        return Response::redirect($path);
    }

    /**
     * Lee y valida archivos subidos.
     *
     * @param array<string, array{0: list<string>, 1: bool, 2?: string}> $spec campo => [extensiones, obligatorio, 'pem'|'pfx']
     * @param array<string, string> $errors
     * @return array<string, string> contenido por campo ('' si no se subió)
     */
    protected function uploads(array $spec, array &$errors): array
    {
        $out = [];
        foreach ($spec as $field => $rule) {
            [$extensions, $required] = $rule;
            $max = (int) config('uploads.' . (($rule[2] ?? 'pem') === 'pfx' ? 'max_pfx_bytes' : 'max_pem_bytes'));
            $out[$field] = '';
            $file = $this->request->file($field);
            if ($file === null) {
                if ($required) {
                    $errors[$field] = 'Este archivo es obligatorio.';
                }
                continue;
            }
            try {
                $out[$field] = $file->contents($max, $extensions);
            } catch (ValidationException $e) {
                $errors += $e->errors();
            }
        }
        return $out;
    }

    /** @return array{C: string, ST: string, L: string, O: string, OU: string, email: string} */
    protected function subjectInput(): array
    {
        return [
            'C'     => strtoupper($this->request->input('C')),
            'ST'    => $this->request->input('ST'),
            'L'     => $this->request->input('L'),
            'O'     => $this->request->input('O'),
            'OU'    => $this->request->input('OU'),
            'email' => $this->request->input('email'),
        ];
    }

    /** @return array<string, string> valores sugeridos del Subject */
    protected function subjectDefaults(): array
    {
        return (array) config('csr_defaults') + ['C' => '', 'ST' => '', 'L' => '', 'O' => '', 'OU' => '', 'email' => ''];
    }

    /** @return list<string> */
    protected function sansInput(): array
    {
        return array_values(array_map('strtolower', $this->request->inputList('sans')));
    }
}
