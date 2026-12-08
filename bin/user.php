<?php

declare(strict_types=1);

/*
 * Administración de usuarios de DarkCert desde la terminal del servidor
 * (también se puede desde la web: Administración → Usuarios).
 *
 *   php bin/user.php create  <usuario> [--role=admin|operador|consulta]
 *                                        Crea un usuario (el primero siempre es admin)
 *   php bin/user.php passwd  <usuario>   Cambia la contraseña y cierra sus sesiones
 *   php bin/user.php role    <usuario> <rol>
 *   php bin/user.php enable  <usuario>   Activa      |  disable <usuario>  Desactiva
 *   php bin/user.php unlock  <usuario>   Quita el bloqueo por intentos fallidos
 *   php bin/user.php delete  <usuario>   Elimina un usuario
 *   php bin/user.php list                Lista usuarios
 *   php bin/user.php log [n]             Últimos n eventos de la bitácora (descifrada)
 *
 * Para scripts: --password-stdin lee la contraseña de la entrada estándar.
 *   printf '%s' "$PASS" | php bin/user.php create admin --password-stdin
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

use DarkCert\Core\Logger;
use DarkCert\Models\AuditLog;
use DarkCert\Models\LoginAttempt;
use DarkCert\Models\User;

$options = [];
$args = [];
foreach (array_slice($argv, 1) as $a) {
    if (str_starts_with($a, '--')) {
        [$k, $v] = array_pad(explode('=', substr($a, 2), 2), 2, '1');
        $options[$k] = $v;
    } else {
        $args[] = $a;
    }
}
$fromStdin = isset($options['password-stdin']);
[$command, $username] = [$args[0] ?? '', strtolower($args[1] ?? '')];

function fail(string $msg): never
{
    fwrite(STDERR, "Error: {$msg}\n");
    exit(1);
}

function readPassword(bool $fromStdin): string
{
    if ($fromStdin) {
        return rtrim((string) stream_get_contents(STDIN), "\r\n");
    }
    $interactive = function_exists('posix_isatty') ? posix_isatty(STDIN) : true;
    $ask = static function (string $prompt) use ($interactive): string {
        fwrite(STDOUT, $prompt);
        if ($interactive) {
            shell_exec('stty -echo 2>/dev/null');
        }
        $value = rtrim((string) fgets(STDIN), "\r\n");
        if ($interactive) {
            shell_exec('stty echo 2>/dev/null');
        }
        fwrite(STDOUT, PHP_EOL);
        return $value;
    };
    $first = $ask('Contraseña (mínimo ' . User::MIN_PASSWORD_LENGTH . ' caracteres, 3 de: minúsculas, mayúsculas, números, símbolos): ');
    if ($first !== $ask('Repite la contraseña: ')) {
        fail('Las contraseñas no coinciden.');
    }
    return $first;
}

/** @return array<string, mixed> */
function mustFind(string $username): array
{
    $username !== '' || fail('Falta el nombre de usuario.');
    $user = User::findForLogin($username);
    $user !== null || fail("El usuario '{$username}' no existe.");
    return $user;
}

function guardLastAdmin(array $user): void
{
    if ($user['role'] === 'admin' && $user['active'] === 1 && User::activeAdmins() <= 1) {
        fail('Es el último administrador activo.');
    }
}

try {
    switch ($command) {
        case 'create':
            $username !== '' || fail('Falta el nombre de usuario.');
            !User::exists($username) || fail("El usuario '{$username}' ya existe.");
            $role = User::count() === 0 ? 'admin' : ($options['role'] ?? 'operador');
            isset(User::ROLES[$role]) || fail('Rol inválido: admin, operador o consulta.');
            User::create($username, readPassword($fromStdin), $role, $options['name'] ?? null);
            Logger::audit('alta_usuario', ['usuario' => $username, 'rol' => $role, 'via' => 'terminal']);
            echo "Usuario '{$username}' creado con rol {$role}.\n";
            break;

        case 'passwd':
            $user = mustFind($username);
            User::setPassword($user['id'], $user['username'], readPassword($fromStdin), false);
            LoginAttempt::clearUser($username);
            Logger::audit('reset_password', ['usuario' => $username, 'via' => 'terminal']);
            echo "Contraseña de '{$username}' actualizada; sus sesiones abiertas se cerraron.\n";
            break;

        case 'role':
            $user = mustFind($username);
            $role = $args[2] ?? '';
            isset(User::ROLES[$role]) || fail('Rol inválido: admin, operador o consulta.');
            if ($role !== 'admin') {
                guardLastAdmin($user);
            }
            User::setRole($user['id'], $role);
            Logger::audit('cambio_rol', ['usuario' => $username, 'antes' => $user['role'], 'ahora' => $role, 'via' => 'terminal']);
            echo "Rol de '{$username}': {$role}.\n";
            break;

        case 'enable':
        case 'disable':
            $user = mustFind($username);
            if ($command === 'disable') {
                guardLastAdmin($user);
            }
            User::setActive($user['id'], $command === 'enable');
            LoginAttempt::clearUser($username);
            Logger::audit($command === 'enable' ? 'usuario_activado' : 'usuario_desactivado', ['usuario' => $username, 'via' => 'terminal']);
            echo "Usuario '{$username}' " . ($command === 'enable' ? 'activado' : 'desactivado') . ".\n";
            break;

        case 'unlock':
            $username !== '' || fail('Falta el nombre de usuario.');
            LoginAttempt::clearUser($username);
            echo "Bloqueo de '{$username}' eliminado.\n";
            break;

        case 'delete':
            $user = mustFind($username);
            guardLastAdmin($user);
            User::delete($username);
            Logger::audit('baja_usuario', ['usuario' => $username, 'via' => 'terminal']);
            echo "Usuario '{$username}' eliminado.\n";
            break;

        case 'list':
            $users = User::all();
            if ($users === []) {
                echo "No hay usuarios. Crea uno con: php bin/user.php create <usuario>\n";
                break;
            }
            printf("%-20s %-10s %-10s %-17s %s\n", 'USUARIO', 'ROL', 'ESTADO', 'CREADO', 'ÚLTIMO ACCESO');
            foreach ($users as $u) {
                printf(
                    "%-20s %-10s %-10s %-17s %s\n",
                    $u['username'],
                    $u['role'],
                    $u['active'] !== 1 ? 'inactivo' : ($u['must_change'] === 1 ? 'temporal' : 'activo'),
                    date('Y-m-d H:i', (int) $u['created_at']),
                    $u['last_login_at'] ? date('Y-m-d H:i', (int) $u['last_login_at']) : '-'
                );
            }
            break;

        case 'log':
            $n = max(1, (int) ($args[1] ?? 50));
            foreach (array_reverse(AuditLog::latest('', $n)) as $r) {
                printf("%s  %-14s %-24s %-15s %s\n", date('Y-m-d H:i:s', $r['created_at']), $r['username'] ?? '-', $r['event'], $r['ip'] ?? '', $r['detail'] ?? '');
            }
            break;

        default:
            echo "Uso: php bin/user.php create|passwd|role|enable|disable|unlock|delete <usuario> | list | log [n]\n";
            exit($command === '' ? 0 : 1);
    }
} catch (InvalidArgumentException $e) {
    fail($e->getMessage());
}
