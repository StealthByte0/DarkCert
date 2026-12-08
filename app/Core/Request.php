<?php

declare(strict_types=1);

namespace DarkCert\Core;

final class Request
{
    /**
     * @param array<string, mixed> $post
     * @param array<string, mixed> $files
     * @param array<string, mixed> $server
     */
    public function __construct(
        private readonly array $post,
        private readonly array $files,
        private readonly array $server,
    ) {
    }

    public static function fromGlobals(): self
    {
        return new self($_POST, $_FILES, $_SERVER);
    }

    public function method(): string
    {
        return strtoupper((string) ($this->server['REQUEST_METHOD'] ?? 'GET'));
    }

    public function isPost(): bool
    {
        return $this->method() === 'POST';
    }

    /** Ruta normalizada, sin query string ni base_path. Siempre empieza con "/". */
    public function path(): string
    {
        $path = (string) parse_url((string) ($this->server['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        $base = (string) config('base_path', '');
        if ($base !== '' && str_starts_with($path, $base)) {
            $path = substr($path, strlen($base));
        }
        $path = '/' . trim($path, '/');
        return $path;
    }

    /** Texto enviado por POST. Rechaza arreglos (evita errores de tipo con name[]=). */
    public function input(string $key, string $default = ''): string
    {
        $value = $this->post[$key] ?? $default;
        return is_string($value) ? trim($value) : $default;
    }

    /** Parámetro de la URL (?clave=valor). */
    public function query(string $key, string $default = ''): string
    {
        parse_str((string) parse_url((string) ($this->server['REQUEST_URI'] ?? ''), PHP_URL_QUERY), $query);
        $value = $query[$key] ?? $default;
        return is_string($value) ? trim($value) : $default;
    }

    /** Contraseñas: sin trim, porque los espacios pueden ser parte de ellas. */
    public function secret(string $key): string
    {
        $value = $this->post[$key] ?? '';
        return is_string($value) ? $value : '';
    }

    public function boolean(string $key): bool
    {
        return in_array($this->post[$key] ?? null, ['1', 'on', 'true'], true);
    }

    /** @return list<string> */
    public function inputList(string $key): array
    {
        $value = $this->post[$key] ?? [];
        if (!is_array($value)) {
            return [];
        }
        $out = [];
        foreach ($value as $item) {
            if (is_string($item) && trim($item) !== '') {
                $out[] = trim($item);
            }
        }
        return $out;
    }

    public function file(string $key): ?UploadedFile
    {
        $file = $this->files[$key] ?? null;
        if (!is_array($file) || !isset($file['error']) || is_array($file['error'])) {
            return null;
        }
        if ((int) $file['error'] === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        return new UploadedFile($key, $file);
    }

    public function ip(): string
    {
        // X-Forwarded-For solo cuenta si la petición viene de un proxy de DARKCERT_TRUSTED_PROXIES;
        // de cualquier otro lado lo puede falsificar quien sea.
        $remote = (string) ($this->server['REMOTE_ADDR'] ?? '0.0.0.0');
        if (!self::isTrustedProxy($remote)) {
            return $remote;
        }
        // Se recorre de derecha a izquierda: la primera IP que no sea un proxy de confianza es el cliente
        $chain = array_map('trim', explode(',', (string) ($this->server['HTTP_X_FORWARDED_FOR'] ?? '')));
        foreach (array_reverse($chain) as $hop) {
            if (filter_var($hop, FILTER_VALIDATE_IP) === false) {
                break;
            }
            if (!self::isTrustedProxy($hop)) {
                return $hop;
            }
        }
        return $remote;
    }

    public function isHttps(): bool
    {
        if ((!empty($this->server['HTTPS']) && $this->server['HTTPS'] !== 'off')
            || (int) ($this->server['SERVER_PORT'] ?? 0) === 443) {
            return true;
        }
        return self::isTrustedProxy((string) ($this->server['REMOTE_ADDR'] ?? ''))
            && strtolower(trim((string) ($this->server['HTTP_X_FORWARDED_PROTO'] ?? ''))) === 'https';
    }

    /** ¿La IP está en DARKCERT_TRUSTED_PROXIES (IPs o rangos CIDR separados por coma)? Vacío = ninguno. */
    public static function isTrustedProxy(string $ip): bool
    {
        $bin = @inet_pton($ip);
        if ($bin === false) {
            return false;
        }
        foreach (explode(',', (string) getenv('DARKCERT_TRUSTED_PROXIES')) as $entry) {
            $entry = trim($entry);
            if ($entry === '') {
                continue;
            }
            [$net, $bits] = array_pad(explode('/', $entry, 2), 2, null);
            $netBin = @inet_pton($net);
            if ($netBin === false || strlen($netBin) !== strlen($bin)) {
                continue;
            }
            $max = strlen($bin) * 8;
            $bits = $bits === null ? $max : (ctype_digit($bits) ? min((int) $bits, $max) : -1);
            if ($bits < 0) {
                continue;
            }
            $bytes = intdiv($bits, 8);
            $rest = $bits % 8;
            if (substr($bin, 0, $bytes) !== substr($netBin, 0, $bytes)) {
                continue;
            }
            if ($rest === 0) {
                return true;
            }
            $mask = (0xFF << (8 - $rest)) & 0xFF;
            if ((ord($bin[$bytes]) & $mask) === (ord($netBin[$bytes]) & $mask)) {
                return true;
            }
        }
        return false;
    }

    /** Detecta cuando el POST superó post_max_size (PHP descarta todo el cuerpo). */
    public function exceededPostMaxSize(): bool
    {
        return $this->isPost()
            && $this->post === []
            && $this->files === []
            && (int) ($this->server['CONTENT_LENGTH'] ?? 0) > 0;
    }
}
