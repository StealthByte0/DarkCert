<?php

// Mensajes con partes variables (números, usuarios). Expresión regular => reemplazo.

return [
    '/^Vigencia entre 1 y (\\d+) días\\.$/u' => 'Validity between 1 and $1 days.',
    '/^Máximo (\\d+) días\\.$/u' => 'Maximum $1 days.',
    '/^Mínimo (\\d+) caracteres\\.$/u' => 'At least $1 characters.',
    '/^Demasiados intentos fallidos\\. Intenta de nuevo en (\\d+) minuto\\(s\\)\\.$/u' => 'Too many failed attempts. Try again in $1 minute(s).',
    '/^Contraseña temporal de (.+) \\(creado\\)$/u' => 'Temporary password for $1 (created)',
    '/^Contraseña temporal de (.+) \\(restablecido\\)$/u' => 'Temporary password for $1 (reset)',
    '/^¿Activar a (.+)\\?$/u' => 'Enable $1?',
    '/^¿Desactivar a (.+)\\?$/u' => 'Disable $1?',
    '/^¿Generar una contraseña temporal nueva para (.+)\\? La actual deja de servir y se cierran sus sesiones\\.$/u' => 'Generate a new temporary password for $1? The current one stops working and their sessions are closed.',
    '/^Usuario (.+) activado\\.$/u' => 'User $1 enabled.',
    '/^Usuario (.+) desactivado\\. Sus sesiones abiertas se cerraron\\.$/u' => 'User $1 disabled. Their open sessions were closed.',
    '/^Usuario (.+) actualizado\\.$/u' => 'User $1 updated.',
    '/^Usuarios \\((\\d+)\\)$/u' => 'Users ($1)',
    '/^Editar (\\S+)$/u' => 'Edit $1',
    '/^por (\\S+)$/u' => 'by $1',
    '/^(\\S+) · Administrador$/u' => '$1 · Administrator',
    '/^(\\S+) · Operador$/u' => '$1 · Operator',
    '/^(\\S+) · Consulta$/u' => '$1 · Viewer',
    '/^Error (\\d+)$/u' => 'Error $1',
    '/^Extensión no permitida\\. Usa: (.+)$/u' => 'Extension not allowed. Use: $1',
    '/^El archivo es demasiado grande \\(máximo (\\d+) KB\\)\\.$/u' => 'The file is too large (max. $1 KB).',
    '/^Nombre alternativo #(\\d+) inválido: debe ser un dominio o una IP\\.$/u' => 'Alternative name #$1 is invalid: it must be a domain or an IP.',
    '/^El archivo #(\\d+) no contiene un certificado válido\\.$/u' => 'File #$1 does not contain a valid certificate.',
    '/^El alias no existe en el keystore\\. Disponibles: (.+)$/u' => 'The alias does not exist in the keystore. Available: $1',
    '/^Hay varias llaves; escribe el alias: (.+)$/u' => 'There are several keys; enter the alias: $1',
];
