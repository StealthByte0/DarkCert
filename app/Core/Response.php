<?php

declare(strict_types=1);

namespace DarkCert\Core;

final class Response
{
    /** @param array<string, string> $headers */
    public function __construct(
        private string $body = '',
        private int $status = 200,
        private array $headers = [],
    ) {
    }

    public static function html(string $html, int $status = 200): self
    {
        return new self(I18n::html($html), $status, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    public static function redirect(string $path, int $status = 302): self
    {
        return new self('', $status, ['Location' => url($path)]);
    }

    /**
     * Descarga de un archivo generado en memoria. Los archivos sensibles
     * (llaves, PFX, JKS) nunca se guardan en una carpeta pública.
     */
    public static function download(string $contents, string $filename, string $mime = 'application/octet-stream'): self
    {
        $safe = preg_replace('/[^A-Za-z0-9._-]/', '_', $filename) ?: 'archivo';
        return new self($contents, 200, [
            'Content-Type'        => $mime,
            'Content-Disposition' => 'attachment; filename="' . $safe . '"; filename*=UTF-8\'\'' . rawurlencode($safe),
            'Content-Length'      => (string) strlen($contents),
        ]);
    }

    public function status(): int
    {
        return $this->status;
    }

    public function header(string $name): ?string
    {
        return $this->headers[$name] ?? null;
    }

    public function send(bool $https): void
    {
        http_response_code($this->status);

        foreach ($this->securityHeaders($https) + $this->headers as $name => $value) {
            header($name . ': ' . $value);
        }
        echo $this->body;
    }

    /** @return array<string, string> */
    private function securityHeaders(bool $https): array
    {
        $headers = [
            // Solo recursos propios: sin scripts inline, sin CDNs, sin iframes.
            'Content-Security-Policy' => "default-src 'self'; script-src 'self'; style-src 'self'; "
                . "img-src 'self' data:; font-src 'self'; connect-src 'self'; form-action 'self'; "
                . "frame-ancestors 'none'; base-uri 'none'; object-src 'none'",
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options'        => 'DENY',
            'Referrer-Policy'        => 'no-referrer',
            'Permissions-Policy'     => 'camera=(), microphone=(), geolocation=()',
            // Llaves y contraseñas no deben quedar en caché del navegador ni de proxies.
            'Cache-Control'          => 'no-store, max-age=0',
            'Pragma'                 => 'no-cache',
        ];
        if ($https) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }
        return $headers;
    }
}
