<?php

declare(strict_types=1);

namespace DarkCert\Controllers;

use DarkCert\Core\Controller;
use DarkCert\Core\Logger;
use DarkCert\Core\Response;
use DarkCert\Core\Session;
use DarkCert\Models\LoginAttempt;
use DarkCert\Models\User;
use DarkCert\Services\Auth;
use DarkCert\Services\InitialAdmin;

/** Perfil propio: nombre, correo y cambio de contraseña. */
final class ProfileController extends Controller
{
    /** @param array<string, string> $errors */
    public function show(array $errors = [], array $old = [], int $status = 200): Response
    {
        $me = (array) Auth::user();
        return $this->view('profile/index', [
            'title'  => 'Mi perfil',
            'me'     => $me,
            'old'    => $old + ['name' => $me['name'] ?? '', 'email' => $me['email'] ?? ''],
            'errors' => $errors,
        ], $status);
    }

    public function save(): Response
    {
        $me = (array) Auth::user();
        $old = ['name' => mb_substr($this->request->input('name'), 0, 100), 'email' => mb_substr($this->request->input('email'), 0, 254)];
        $errors = [];
        if ($old['name'] === '') {
            $errors['name'] = 'Escribe tu nombre.';
        }
        if ($old['email'] !== '' && !filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Correo inválido.';
        }
        if ($errors !== []) {
            return $this->show($errors, $old, 422);
        }
        User::updateProfile($me['id'], $me['username'], $old['name'], $old['email'] ?: null);
        Logger::audit('perfil_actualizado');
        Session::flash('success', 'Datos actualizados.');
        return $this->redirect('/perfil');
    }

    public function password(): Response
    {
        $me = (array) Auth::user();
        $ip = $this->request->ip();
        $current = $this->request->secret('current_password');
        $new = $this->request->secret('new_password');
        $errors = [];

        // La contraseña actual cuenta para el bloqueo por fuerza bruta, igual que el login
        if (LoginAttempt::lockedFor($me['username'], $ip) > 0) {
            Auth::logout();
            Session::start($this->request->isHttps());
            Session::flash('danger', 'Demasiados intentos fallidos. Tu sesión se cerró.');
            return $this->redirect('/login');
        }
        $row = User::findForLogin($me['username']);
        if ($row === null || $row['password_hash'] === null || !password_verify($current, $row['password_hash'])) {
            LoginAttempt::record($me['username'], $ip);
            Logger::audit('cambio_password_fallido');
            $errors['current_password'] = 'La contraseña actual no es correcta.';
        } elseif (($e = User::passwordError($new, $me['username'])) !== null) {
            $errors['new_password'] = $e;
        } elseif (hash_equals($current, $new)) {
            $errors['new_password'] = 'La nueva contraseña debe ser distinta de la actual.';
        } elseif (!hash_equals($new, $this->request->secret('new_password_confirmation'))) {
            $errors['new_password_confirmation'] = 'Las contraseñas no coinciden.';
        }
        if ($errors !== []) {
            return $this->show($errors, [], 422);
        }

        User::setPassword($me['id'], $me['username'], $new, false); // cierra sus otras sesiones
        Auth::refresh($me['id']);                                  // esta sigue abierta, con ID nuevo
        LoginAttempt::clearUser($me['username']);
        InitialAdmin::consume($me['username']);
        Logger::audit('cambio_password');
        Session::flash('success', 'Contraseña actualizada. Se cerraron tus otras sesiones abiertas.');
        return $this->redirect($me['must_change'] === 1 ? '/' : '/perfil');
    }
}
