<?php

declare(strict_types=1);

namespace DarkCert\Services;

/**
 * Carpeta temporal PRIVADA para una sola petición (permisos 0700, nombre aleatorio,
 * fuera de public/). Se borra al terminar, pase lo que pase.
 *
 * Reemplaza el comportamiento original de escribir private.key, temp.pfx, etc.
 * dentro de la carpeta web con nombres fijos (descargables por cualquiera y
 * pisables entre usuarios simultáneos).
 */
final class Workspace
{
    private string $dir;

    public function __construct()
    {
        $root = storage_path('tmp');
        if (!is_dir($root)) {
            mkdir($root, 0700, true);
        }
        $old = umask(0077);
        try {
            $this->dir = $root . '/ws_' . bin2hex(random_bytes(16));
            if (!mkdir($this->dir, 0700)) {
                throw new \RuntimeException('No se pudo crear el espacio de trabajo temporal');
            }
        } finally {
            umask($old);
        }
    }

    public function path(string $name): string
    {
        if (!preg_match('/^[A-Za-z0-9._-]+$/', $name) || str_starts_with($name, '.')) {
            throw new \InvalidArgumentException('Nombre de archivo temporal inválido');
        }
        return $this->dir . '/' . $name;
    }

    public function write(string $name, string $contents): string
    {
        $path = $this->path($name);
        if (file_put_contents($path, $contents, LOCK_EX) === false) {
            throw new \RuntimeException('No se pudo escribir el archivo temporal');
        }
        chmod($path, 0600);
        return $path;
    }

    public function read(string $name): string
    {
        $data = @file_get_contents($this->path($name));
        if ($data === false) {
            throw new \RuntimeException('No se generó el archivo esperado');
        }
        return $data;
    }

    public function exists(string $name): bool
    {
        return is_file($this->path($name)) && filesize($this->path($name)) > 0;
    }

    public function cleanup(): void
    {
        if (!is_dir($this->dir)) {
            return;
        }
        foreach (scandir($this->dir) ?: [] as $file) {
            if ($file !== '.' && $file !== '..') {
                @unlink($this->dir . '/' . $file);
            }
        }
        @rmdir($this->dir);
    }

    public function __destruct()
    {
        $this->cleanup();
    }

    /** Borra espacios de trabajo huérfanos (p. ej. si PHP murió a mitad de una petición). */
    public static function collectGarbage(int $maxAgeSeconds = 3600): void
    {
        foreach (glob(storage_path('tmp') . '/ws_*', GLOB_ONLYDIR) ?: [] as $dir) {
            if (filemtime($dir) < time() - $maxAgeSeconds) {
                foreach (glob($dir . '/*') ?: [] as $file) {
                    @unlink($file);
                }
                @rmdir($dir);
            }
        }
    }
}
