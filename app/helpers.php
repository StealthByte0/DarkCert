<?php

declare(strict_types=1);

use DarkCert\Core\Config;
use DarkCert\Core\Csrf;

/** Escapa texto para HTML. Úsalo SIEMPRE al imprimir datos en las vistas. */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function config(string $key, mixed $default = null): mixed
{
    return Config::get($key, $default);
}

function storage_path(string $path = ''): string
{
    $base = rtrim((string) config('storage_path'), '/');
    return $path === '' ? $base : $base . '/' . ltrim($path, '/');
}

function base_path(string $path = ''): string
{
    return $path === '' ? BASE_PATH : BASE_PATH . '/' . ltrim($path, '/');
}

/** URL interna de la app (respeta base_path si vive en un subdirectorio). */
function url(string $path = '/'): string
{
    return config('base_path', '') . '/' . ltrim($path, '/');
}

function asset(string $path): string
{
    return url('assets/' . ltrim($path, '/'));
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(Csrf::token()) . '">';
}

/**
 * Íconos SVG en línea (sin fuentes ni CDNs externos, compatible con la CSP).
 */
function icon(string $name, string $class = 'me-2'): string
{
    $paths = [
        'home'     => '<path d="M3 11l9-8 9 8"/><path d="M5 10v11h5v-6h4v6h5V10"/>',
        'doc'      => '<path d="M6 2h9l5 5v15H6z"/><path d="M15 2v5h5"/>',
        'list'     => '<path d="M8 6h13M8 12h13M8 18h13"/><circle cx="4" cy="6" r="1"/><circle cx="4" cy="12" r="1"/><circle cx="4" cy="18" r="1"/>',
        'box'      => '<path d="M12 2l9 5v10l-9 5-9-5V7z"/><path d="M3 7l9 5 9-5M12 12v10"/>',
        'coffee'   => '<path d="M4 8h13v6a5 5 0 01-5 5H9a5 5 0 01-5-5z"/><path d="M17 10h2a2 2 0 010 4h-2M8 2v3M12 2v3"/>',
        'lock'     => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 018 0v4"/>',
        'layers'   => '<path d="M12 3l9 5-9 5-9-5z"/><path d="M3 13l9 5 9-5"/>',
        'send'     => '<path d="M22 2L11 13"/><path d="M22 2l-7 20-4-9-9-4z"/>',
        'terminal' => '<path d="M4 17l6-6-6-6"/><path d="M12 19h8"/>',
        'shield'   => '<path d="M12 2l8 4v6c0 5-3.5 9-8 10-4.5-1-8-5-8-10V6z"/>',
        'menu'     => '<path d="M3 6h18M3 12h18M3 18h18"/>',
        'logout'   => '<path d="M9 21H5V3h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/>',
        'download' => '<path d="M12 3v12"/><path d="M7 10l5 5 5-5"/><path d="M5 21h14"/>',
        'copy'     => '<rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15V5a2 2 0 012-2h10"/>',
        'key'      => '<circle cx="7.5" cy="15.5" r="4.5"/><path d="M10.7 12.3L21 2M17 6l3 3M14.5 8.5l2 2"/>',
        'crown'    => '<path d="M3 18h18M4 18L3 7l5 4 4-7 4 7 5-4-1 11"/>',
        'pen'      => '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 013 3L7 19l-4 1 1-4z"/>',
        'atom'     => '<circle cx="12" cy="12" r="1.5"/><ellipse cx="12" cy="12" rx="10" ry="4"/><ellipse cx="12" cy="12" rx="10" ry="4" transform="rotate(60 12 12)"/><ellipse cx="12" cy="12" rx="10" ry="4" transform="rotate(120 12 12)"/>',
        'user'     => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/>',
        'upload'   => '<path d="M12 21V9"/><path d="M7 14l5-5 5 5"/><path d="M5 3h14"/>',
        'search'   => '<circle cx="11" cy="11" r="7"/><path d="M21 21l-5-5"/>',
        'plus'     => '<path d="M12 5v14M5 12h14"/>',
        'users'    => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.5 3-5.5 6.5-5.5s6.5 2 6.5 5.5"/><path d="M16 4.5a3.5 3.5 0 010 7M18 14.6c2 .6 3.5 2.4 3.5 5.4"/>',
        'eye'      => '<path d="M1.5 12S5.5 5 12 5s10.5 7 10.5 7-4 7-10.5 7S1.5 12 1.5 12z"/><circle cx="12" cy="12" r="3"/>',
        'power'    => '<path d="M12 3v9"/><path d="M6.3 6.6a8 8 0 1011.4 0"/>',
        'edit'     => '<path d="M4 20h4L19 9l-4-4L4 16z"/>',
    ];
    $svg = $paths[$name] ?? $paths['doc'];

    return '<svg class="icon ' . e($class) . '" viewBox="0 0 24 24" width="18" height="18" fill="none" '
        . 'stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . $svg . '</svg>';
}

/** Clase CSS de Bootstrap para un campo con error. */
function invalid(array $errors, string $field): string
{
    return isset($errors[$field]) ? ' is-invalid' : '';
}

/** Mensaje de error de un campo (ya escapado). */
function field_error(array $errors, string $field): string
{
    return isset($errors[$field]) ? '<div class="invalid-feedback d-block">' . e($errors[$field]) . '</div>' : '';
}

/**
 * Campo de formulario con etiqueta, error y valor previo (las contraseñas nunca se rellenan).
 *
 * @param array<string, mixed>  $old
 * @param array<string, string> $errors
 * @param array<string, string|bool> $attrs
 */
function text_field(array $old, array $errors, string $name, string $label, array $attrs = [], string $col = 'col-md-6', string $help = ''): string
{
    $type = (string) ($attrs['type'] ?? 'text');
    unset($attrs['type']);
    $required = !empty($attrs['required']);
    $html = '';
    foreach ($attrs as $k => $v) {
        $html .= $v === true ? ' ' . e($k) : ($v === false ? '' : ' ' . e($k) . '="' . e((string) $v) . '"');
    }
    $value = $type === 'password' ? '' : (string) ($old[$name] ?? '');
    return '<div class="' . e($col) . ' mb-3">'
        . '<label for="' . e($name) . '" class="form-label">' . e($label)
        . ($required ? ' <span class="req">*</span>' : '') . '</label>'
        . '<input type="' . e($type) . '" class="form-control' . invalid($errors, $name) . '" id="' . e($name) . '" name="' . e($name) . '"'
        . ($type === 'password' ? ' autocomplete="new-password"' : ' value="' . e($value) . '"') . $html . '>'
        . field_error($errors, $name)
        . ($help !== '' ? '<div class="form-text">' . e($help) . '</div>' : '')
        . '</div>';
}

/** Traduce un texto suelto al idioma de la interfaz (ver I18n). */
function t(string $text): string
{
    return \DarkCert\Core\I18n::t($text);
}

/** Enlace para cambiar de idioma y volver a la misma página. */
function lang_url(string $lang, string $back): string
{
    return url('/idioma') . '?l=' . rawurlencode($lang) . '&volver=' . rawurlencode($back);
}
