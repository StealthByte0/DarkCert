<?php

declare(strict_types=1);

/*
 * Configuración de DarkCert.
 * Las variables de entorno DARKCERT_* sobrescriben los valores marcados.
 */

return [
    'app_name' => 'DarkCert',
    'version'  => '5.0.0',

    // DARKCERT_DEBUG=1 muestra errores detallados. Nunca en producción.
    'debug' => getenv('DARKCERT_DEBUG') === '1',

    // Si la app vive en un subdirectorio (p. ej. https://servidor/darkcert), pon '/darkcert'.
    'base_path' => rtrim((string) (getenv('DARKCERT_BASE_PATH') ?: ''), '/'),

    // Carpeta con base de datos, logs y temporales. Debe quedar FUERA de public/.
    'storage_path' => getenv('DARKCERT_STORAGE') ?: dirname(__DIR__) . '/storage',

    // Llave maestra que cifra la base (por defecto storage/keys/master.key). En producción
    // conviene ponerla FUERA del volumen de datos, para que un respaldo de la base no la incluya.
    'master_key_file' => getenv('DARKCERT_MASTER_KEY') ?: '',

    // Usuario administrador que se crea solo en el primer arranque (si no hay ninguno).
    // Su contraseña es aleatoria y se escribe en storage/keys/admin-inicial.txt (0600).
    'initial_admin' => getenv('DARKCERT_ADMIN_USER') ?: 'admin',

    'session' => [
        'name'             => 'darkcert_sid',
        'idle_timeout'     => 1800,   // 30 min sin actividad cierra la sesión
        'absolute_timeout' => 28800,  // 8 h máximo por sesión
    ],

    'login' => [
        'max_attempts' => 5,    // intentos fallidos permitidos...
        'window'       => 900,  // ...en esta ventana (segundos) antes de bloquear
    ],

    'uploads' => [
        'max_pem_bytes' => 64 * 1024,   // llaves y certificados
        'max_pfx_bytes' => 1024 * 1024, // contenedores PFX/P12
    ],

    // Tiempo máximo para openssl/keytool (segundos)
    'process_timeout' => 60,

    'binaries' => [
        'openssl' => getenv('DARKCERT_OPENSSL') ?: 'openssl',
        'keytool' => getenv('DARKCERT_KEYTOOL') ?: 'keytool',
    ],

    // Valores sugeridos en los formularios (se pueden cambiar en cada solicitud)
    'csr_defaults' => [
        'C'     => 'MX',
        'ST'    => '',
        'L'     => '',
        'O'     => '',
        'OU'    => '',
        'email' => '',
    ],
];
