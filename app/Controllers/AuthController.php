<?php

declare(strict_types=1);

namespace DarkCert\Controllers;

use DarkCert\Core\Controller;
use DarkCert\Core\I18n;
use DarkCert\Core\Response;
use DarkCert\Core\Session;
use DarkCert\Core\View;
use DarkCert\Services\Auth;
use DarkCert\Services\InitialAdmin;

final class AuthController extends Controller
{
    public function showLogin(): Response
    {
        if (Auth::check()) {
            return $this->redirect('/');
        }
        return $this->loginPage();
    }

    public function login(): Response
    {
        $username = mb_substr($this->request->input('username'), 0, 64);
        $result = Auth::attempt($username, $this->request->secret('password'), $this->request->ip());

        if ($result['ok']) {
            return $this->redirect('/');
        }
        return $this->loginPage($result['message'], $username, 401);
    }

    public function logout(): Response
    {
        Auth::logout();
        Session::start($this->request->isHttps());
        Session::flash('success', 'Sesión cerrada. ¡Hasta luego!');
        return $this->redirect('/login');
    }

    /** Cambia el idioma (cookie) y regresa a la página donde estaba. */
    public function language(): Response
    {
        I18n::set($this->request->query('l'), $this->request->isHttps());
        $back = $this->request->query('volver');
        // Solo rutas locales: evita redirecciones abiertas (//evil.com, \\evil.com, http://...)
        if (!preg_match('#^/[A-Za-z0-9/_-]*$#', $back) || str_starts_with($back, '//')) {
            $back = '/';
        }
        return $this->redirect($back);
    }

    // ------------------------------------------------------------------ vistas

    private function loginPage(string $error = '', string $username = '', int $status = 200): Response
    {
        $html = View::render('auth/login', [
            'title'    => 'Iniciar sesión',
            'error'    => $error,
            'username' => $username,
            'flash'    => Session::pullFlash(),
            'initial'  => InitialAdmin::pending() ? [
                'user' => InitialAdmin::username(),
                'file' => str_replace(BASE_PATH . '/', '', InitialAdmin::filePath()),
            ] : null,
        ], 'layouts/auth');
        return Response::html($html, $status);
    }
}
