<?php

declare(strict_types=1);

namespace DarkCert\Core;

use DarkCert\Services\Auth;
use DarkCert\Services\InitialAdmin;
use DarkCert\Services\Workspace;

/**
 * Kernel HTTP. Aquí se aplican, en UN solo lugar y para TODAS las rutas:
 *   1. Autenticación (rutas privadas por defecto)
 *   2. Cambio obligatorio de contraseña temporal
 *   3. Autorización por rol (admin > operador > consulta)
 *   4. Validación CSRF en todo POST
 *   5. Manejo de errores sin filtrar detalles internos
 */
final class App
{
    /** Lo único que puede hacer alguien con contraseña temporal. */
    private const ALLOWED_WITH_TEMP_PASSWORD = ['/perfil', '/perfil/password', '/logout'];

    public function run(): void
    {
        $request = Request::fromGlobals();
        Session::start($request->isHttps());

        try {
            $response = $this->handle($request);
        } catch (HttpException $e) {
            $response = $this->errorPage($request, $e->status(), $e->getMessage());
        } catch (\Throwable $e) {
            Logger::error('Excepción no controlada', [
                'type'    => $e::class,
                'message' => $e->getMessage(),
                'at'      => $e->getFile() . ':' . $e->getLine(),
            ]);
            $message = config('debug') ? $e->getMessage() : 'Ocurrió un error inesperado. Revisa storage/logs/error.log.';
            $response = $this->errorPage($request, 500, $message);
        }

        $response->send($request->isHttps());
        Workspace::collectGarbage();
    }

    private function handle(Request $request): Response
    {
        $router = new Router();
        (require BASE_PATH . '/config/routes.php')($router);

        $route = $router->match($request->method(), $request->path());
        InitialAdmin::ensure(); // primer arranque: crea el admin con contraseña aleatoria

        if (!$route['public']) {
            $user = Auth::user();
            if ($user === null) {
                if ($request->isPost()) {
                    throw new HttpException(401, 'Tu sesión terminó. Inicia sesión de nuevo.');
                }
                return Response::redirect('/login');
            }
            if ($user['must_change'] === 1 && !in_array($request->path(), self::ALLOWED_WITH_TEMP_PASSWORD, true)) {
                if ($request->isPost()) {
                    throw new HttpException(403, 'Primero cambia tu contraseña temporal.');
                }
                Session::flash('info', 'Antes de seguir, cambia tu contraseña temporal.');
                return Response::redirect('/perfil');
            }
            if (!Auth::can($route['role'])) {
                Logger::audit('acceso_denegado', ['ruta' => $request->path(), 'requiere' => $route['role']]);
                throw new HttpException(403, 'Tu rol no tiene permiso para esta sección. Pídeselo a un administrador.');
            }
        }

        if ($request->isPost()) {
            if ($request->exceededPostMaxSize()) {
                throw new HttpException(413, 'Los archivos enviados son demasiado grandes.');
            }
            if (!Csrf::valid($request->input('_csrf'))) {
                Logger::audit('csrf_rechazado', ['ruta' => $request->path()]);
                throw new HttpException(419, 'El formulario expiró o no es válido. Recarga la página e intenta de nuevo.');
            }
        }

        [$class, $method] = $route['handler'];
        /** @var Controller $controller */
        $controller = new $class($request);
        return $controller->$method();
    }

    private function errorPage(Request $request, int $status, string $message): Response
    {
        $html = View::render('errors/error', [
            'title'    => 'Error ' . $status,
            'status'   => $status,
            'message'  => $message,
            'loggedIn' => Session::get('user_id') !== null,
        ], 'layouts/auth');
        return Response::html($html, $status);
    }
}
