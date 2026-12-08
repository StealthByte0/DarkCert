<?php

declare(strict_types=1);

namespace DarkCert\Controllers;

use DarkCert\Core\Controller;
use DarkCert\Core\HttpException;
use DarkCert\Core\Logger;
use DarkCert\Core\Response;
use DarkCert\Core\Session;
use DarkCert\Models\AuditLog;
use DarkCert\Models\LoginAttempt;
use DarkCert\Models\User;
use DarkCert\Services\Auth;

/**
 * Administración de usuarios (solo rol admin; lo exige el router).
 * Alta con contraseña temporal que se muestra UNA vez y se cambia
 * al entrar, roles, activar/desactivar, restablecer y bitácora.
 */
final class AdminController extends Controller
{
    /** @param array{username: string, password: string, action: string}|null $temporary */
    public function users(?array $temporary = null): Response
    {
        $users = User::all();
        $byRole = [];
        foreach ($users as $u) {
            if ($u['active'] === 1) {
                $byRole[$u['role']] = ($byRole[$u['role']] ?? 0) + 1;
            }
        }
        $names = array_column($users, 'username', 'id');
        return $this->view('admin/users', [
            'title'     => 'Usuarios y roles',
            'users'     => $users,
            'byRole'    => $byRole,
            'names'     => $names,
            'me'        => Auth::user(),
            'temporary' => $temporary,
        ]);
    }

    public function createForm(array $old = [], array $errors = [], int $status = 200): Response
    {
        return $this->view('admin/user_form', [
            'title'  => 'Nuevo usuario',
            'isNew'  => true,
            'old'    => $old + ['id' => 0, 'username' => '', 'name' => '', 'email' => '', 'role' => 'operador'],
            'errors' => $errors,
            'me'     => Auth::user(),
        ], $status);
    }

    public function editForm(array $old = [], array $errors = [], int $status = 200): Response
    {
        $user = $old === [] ? $this->findOr404($this->request->query('id')) : $old;
        return $this->view('admin/user_form', [
            'title'  => 'Editar ' . $user['username'],
            'isNew'  => false,
            'old'    => $user,
            'errors' => $errors,
            'me'     => Auth::user(),
        ], $status);
    }

    public function save(): Response
    {
        $me = (array) Auth::user();
        $rawId = $this->request->input('id');
        $id = $rawId === '' || $rawId === '0' ? 0 : (int) $this->findOr404($rawId)['id'];
        $d = [
            'name'  => mb_substr($this->request->input('name'), 0, 100),
            'email' => mb_substr($this->request->input('email'), 0, 254),
            'role'  => $this->request->input('role'),
        ];
        $errors = [];
        if ($d['name'] === '') {
            $errors['name'] = 'El nombre es obligatorio.';
        }
        if ($d['email'] !== '' && !filter_var($d['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Correo inválido.';
        }
        if (!isset(User::ROLES[$d['role']])) {
            $errors['role'] = 'Rol inválido.';
        }

        if ($id > 0) {
            $user = $this->findOr404((string) $id);
            if ($d['role'] !== $user['role']) {
                if ($user['id'] === $me['id']) {
                    $errors['role'] = 'No puedes cambiar tu propio rol.';
                } elseif ($user['role'] === 'admin' && $user['active'] === 1 && User::activeAdmins() <= 1) {
                    $errors['role'] = 'Es el último administrador activo.';
                }
            }
            if ($errors !== []) {
                return $this->editForm($d + $user, $errors, 422);
            }
            User::updateProfile($user['id'], $user['username'], $d['name'], $d['email'] ?: null);
            if ($d['role'] !== $user['role']) {
                User::setRole($user['id'], $d['role']);
                Logger::audit('cambio_rol', ['usuario' => $user['username'], 'antes' => $user['role'], 'ahora' => $d['role']]);
            }
            Logger::audit('usuario_editado', ['usuario' => $user['username']]);
            Session::flash('success', "Usuario {$user['username']} actualizado.");
            return $this->redirect('/admin/usuarios');
        }

        $d['username'] = strtolower($this->request->input('username'));
        if (($e = User::usernameError($d['username'])) !== null) {
            $errors['username'] = $e;
        } elseif (User::exists($d['username'])) {
            $errors['username'] = 'Ese usuario ya existe.';
        }
        if ($errors !== []) {
            return $this->createForm($d, $errors, 422);
        }
        $temp = User::temporaryPassword();
        User::create($d['username'], $temp, $d['role'], $d['name'], $d['email'] ?: null, $me['id'], true);
        Logger::audit('alta_usuario', ['usuario' => $d['username'], 'rol' => $d['role']]);
        // La contraseña temporal se muestra en ESTA respuesta y no se guarda en ningún lado (ni en la sesión)
        return $this->users(['username' => $d['username'], 'password' => $temp, 'action' => 'creado']);
    }

    public function toggle(): Response
    {
        $me = (array) Auth::user();
        $user = $this->findOr404($this->request->input('id'));
        if ($user['id'] === $me['id']) {
            Session::flash('danger', 'No puedes desactivar tu propia cuenta.');
            return $this->redirect('/admin/usuarios');
        }
        $activate = $user['active'] !== 1;
        if (!$activate && $user['role'] === 'admin' && User::activeAdmins() <= 1) {
            Session::flash('danger', 'Es el último administrador activo.');
            return $this->redirect('/admin/usuarios');
        }
        User::setActive($user['id'], $activate);
        if ($activate) {
            LoginAttempt::clearUser($user['username']);
        }
        Logger::audit($activate ? 'usuario_activado' : 'usuario_desactivado', ['usuario' => $user['username']]);
        Session::flash('success', "Usuario {$user['username']} " . ($activate ? 'activado.' : 'desactivado. Sus sesiones abiertas se cerraron.'));
        return $this->redirect('/admin/usuarios');
    }

    public function reset(): Response
    {
        $me = (array) Auth::user();
        $user = $this->findOr404($this->request->input('id'));
        if ($user['id'] === $me['id']) {
            Session::flash('danger', 'Para cambiar tu propia contraseña usa Mi perfil.');
            return $this->redirect('/admin/usuarios');
        }
        $temp = User::temporaryPassword();
        User::setPassword($user['id'], $user['username'], $temp, true); // también cierra sus sesiones
        LoginAttempt::clearUser($user['username']);
        Logger::audit('reset_password', ['usuario' => $user['username']]);
        return $this->users(['username' => $user['username'], 'password' => $temp, 'action' => 'restablecido']);
    }

    public function audit(): Response
    {
        $event = $this->request->query('evento');
        $events = AuditLog::events();
        if ($event !== '' && !in_array($event, array_column($events, 'event'), true)) {
            $event = '';
        }
        return $this->view('admin/audit', [
            'title'  => 'Bitácora',
            'rows'   => AuditLog::latest($event, 500),
            'events' => $events,
            'event'  => $event,
        ]);
    }

    /** @return array<string, mixed> */
    private function findOr404(string $id): array
    {
        // Solo dígitos: "1 OR 1=1" o "1abc" no se convierten en 1
        $user = preg_match('/^[1-9]\d{0,9}$/', $id) ? User::find((int) $id) : null;
        if ($user === null) {
            throw new HttpException(404, 'Ese usuario no existe.');
        }
        return $user;
    }
}
