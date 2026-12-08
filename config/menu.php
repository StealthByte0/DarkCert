<?php

declare(strict_types=1);

// Menú de la app: lo usan la barra lateral y el dashboard.
// [ruta, ícono, nombre, descripción, rol mínimo (por defecto operador)]
use DarkCert\Services\Auth;

$menu = [
    'Solicitudes' => [
        ['/csr', 'doc', 'CSR', 'Solicitud de firma (.csr) + llave privada (.key) para un dominio.'],
        ['/csr/san', 'list', 'CSR con SAN', 'Varios dominios, subdominios o IPs en un solo certificado.'],
    ],
    'Emisión' => [
        ['/selfsigned', 'shield', 'Self-signed', 'Certificado de servidor autofirmado, con SAN, para laboratorio o uso interno.'],
        ['/ca', 'crown', 'CA local', 'Crea tu propia autoridad certificadora raíz (con llave cifrada opcional).'],
        ['/sign', 'pen', 'Firmar con CA', 'Certificado de servidor o de cliente (mTLS) firmado por tu CA.'],
        ['/pq', 'atom', 'Post-cuántico', 'Híbrido ECDSA + ML-DSA (FIPS 204) con TLS 1.3 X25519MLKEM768.'],
    ],
    'Formatos' => [
        ['/pfx', 'box', 'PFX', 'Llave + certificado + cadena en PKCS#12 (.pfx) para IIS / Windows.'],
        ['/p12', 'lock', 'P12', 'El mismo PKCS#12 con extensión .p12.'],
        ['/pem', 'layers', 'PEM', 'Todo en un PEM para Apache, Nginx, HAProxy.'],
    ],
    'Java Keytool' => [
        ['/keytool', 'coffee', 'Keytool', 'Crear JKS, CSR, importar el firmado, cacerts, PFX a JKS.'],
    ],
    'Referencia' => [
        ['/openssl', 'terminal', 'Comandos', 'Comandos de OpenSSL y keytool listos para copiar.', 'consulta'],
    ],
    'Administración' => [
        ['/admin/usuarios', 'users', 'Usuarios', 'Altas, roles, contraseñas temporales y desbloqueos.', 'admin'],
        ['/admin/bitacora', 'list', 'Bitácora', 'Quién hizo qué y cuándo (accesos, certificados, cambios).', 'admin'],
    ],
];

// Solo lo que el rol del usuario puede usar
$visible = [];
foreach ($menu as $group => $items) {
    $items = array_values(array_filter($items, static fn (array $i): bool => Auth::can($i[4] ?? 'operador')));
    if ($items !== []) {
        $visible[$group] = $items;
    }
}
return $visible;
