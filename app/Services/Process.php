<?php

declare(strict_types=1);

namespace DarkCert\Services;

/**
 * Ejecuta programas externos (openssl, keytool) de forma segura.
 *
 * - El comando es un ARREGLO de argumentos: proc_open lo ejecuta directamente,
 *   SIN pasar por /bin/sh. No existe forma de inyectar "; rm -rf /" porque no hay
 *   shell que interprete ; | & $() ni comillas.
 * - Las contraseñas se pasan por variables de entorno ($env), no por argumentos:
 *   los argumentos son visibles para cualquier usuario del sistema con `ps`.
 * - Entorno mínimo y límite de tiempo.
 */
final class Process
{
    /**
     * @param list<string>          $argv
     * @param array<string, string> $env
     * @return array{code: int, stdout: string, stderr: string}
     */
    public static function run(array $argv, array $env = [], ?string $cwd = null, ?int $timeout = null): array
    {
        if ($argv === []) {
            throw new \InvalidArgumentException('Comando vacío');
        }
        foreach ($argv as $arg) {
            if (!is_string($arg) || str_contains($arg, "\0")) {
                throw new \InvalidArgumentException('Argumento inválido');
            }
        }

        $timeout ??= (int) config('process_timeout', 60);
        $baseEnv = [
            'PATH' => getenv('PATH') ?: '/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin',
            'LANG' => 'C.UTF-8',
            'HOME' => sys_get_temp_dir(),
        ];
        foreach (['JAVA_HOME', 'OPENSSL_CONF'] as $passthrough) {
            $value = getenv($passthrough);
            if (is_string($value) && $value !== '') {
                $baseEnv[$passthrough] = $value;
            }
        }

        $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $process = proc_open($argv, $descriptors, $pipes, $cwd, array_merge($baseEnv, $env));
        if (!is_resource($process)) {
            return ['code' => 127, 'stdout' => '', 'stderr' => 'No se pudo ejecutar ' . $argv[0]];
        }

        fclose($pipes[0]); // sin stdin: si el programa pide algo interactivo, falla en vez de colgarse
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $stdout = '';
        $stderr = '';
        $code = -1;
        $deadline = microtime(true) + $timeout;

        while (true) {
            $read = [$pipes[1], $pipes[2]];
            $write = null;
            $except = null;
            if (@stream_select($read, $write, $except, 0, 200000) > 0) {
                foreach ($read as $pipe) {
                    $chunk = (string) fread($pipe, 65536);
                    if ($pipe === $pipes[1]) {
                        $stdout .= $chunk;
                    } else {
                        $stderr .= $chunk;
                    }
                }
            }

            $status = proc_get_status($process);
            if (!$status['running']) {
                $stdout .= (string) stream_get_contents($pipes[1]);
                $stderr .= (string) stream_get_contents($pipes[2]);
                $code = (int) $status['exitcode'];
                break;
            }
            if (microtime(true) > $deadline) {
                proc_terminate($process, 9);
                $stderr .= "\nTiempo de ejecución agotado";
                $code = 124;
                break;
            }
            if (feof($pipes[1]) && feof($pipes[2])) {
                usleep(20000);
            }
        }

        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);

        return ['code' => $code, 'stdout' => $stdout, 'stderr' => $stderr];
    }

    /** Ruta absoluta de un ejecutable en el PATH, o null si no existe. */
    public static function which(string $binary): ?string
    {
        if (str_contains($binary, '/')) {
            return is_file($binary) && is_executable($binary) ? $binary : null;
        }
        $path = getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin';
        foreach (explode(PATH_SEPARATOR, $path) as $dir) {
            $candidate = rtrim($dir, '/') . '/' . $binary;
            if ($dir !== '' && is_file($candidate) && is_executable($candidate)) {
                return $candidate;
            }
        }
        return null;
    }
}
