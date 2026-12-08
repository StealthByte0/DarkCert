<?php

declare(strict_types=1);

namespace DarkCert\Core;

/**
 * Rutas PRIVADAS por defecto y con el rol MÁS ALTO por defecto (admin): una ruta nueva
 * que se agregue sin pensar queda cerrada, no abierta. Las herramientas se declaran dentro
 * de role('operador', ...) y las de consulta dentro de role('consulta', ...).
 */
final class Router
{
    /** @var array<string, array<string, array{handler: array{0: class-string, 1: string}, public: bool, role: string}>> */
    private array $routes = [];
    private string $role = 'admin';

    /** Declara rutas que requieren al menos $role. */
    public function role(string $role, callable $routes): void
    {
        $previous = $this->role;
        $this->role = $role;
        try {
            $routes($this);
        } finally {
            $this->role = $previous;
        }
    }

    /** @param array{0: class-string, 1: string} $handler */
    public function get(string $path, array $handler, bool $public = false): void
    {
        $this->add('GET', $path, $handler, $public);
    }

    /** @param array{0: class-string, 1: string} $handler */
    public function post(string $path, array $handler, bool $public = false): void
    {
        $this->add('POST', $path, $handler, $public);
    }

    /** @param array{0: class-string, 1: string} $handler */
    private function add(string $method, string $path, array $handler, bool $public): void
    {
        $this->routes[$path][$method] = ['handler' => $handler, 'public' => $public, 'role' => $this->role];
    }

    /**
     * @return array{handler: array{0: class-string, 1: string}, public: bool, role: string}
     * @throws HttpException
     */
    public function match(string $method, string $path): array
    {
        if (!isset($this->routes[$path])) {
            throw new HttpException(404, 'La página que buscas no existe.');
        }
        if (!isset($this->routes[$path][$method])) {
            throw new HttpException(405, 'Método no permitido.');
        }
        return $this->routes[$path][$method];
    }
}
