<?php

declare(strict_types=1);

namespace DarkCert\Core;

/**
 * Idioma de la interfaz (es | en), con traducción del HTML ya generado: el español es el idioma
 * fuente de las vistas; en inglés se traduce el HTML ya armado comparando cada texto (y algunos
 * atributos visibles) contra lang/en.php. Los mensajes con números o nombres se traducen con
 * los patrones de lang/en_patterns.php.
 *
 * Nunca se traduce lo que va dentro de <script>, <style>, <pre>, <code> ni <textarea>
 * (comandos, contenido de keystores) ni los valores de los campos.
 */
final class I18n
{
    public const LANGS = ['es' => 'Español', 'en' => 'English'];
    private const COOKIE = 'darkcert_lang';

    /** @var array<string, string>|null */
    private static ?array $dict = null;
    /** @var array<string, string>|null */
    private static ?array $patterns = null;
    private static ?string $forced = null;

    public static function lang(): string
    {
        if (self::$forced !== null) {
            return self::$forced;
        }
        $cookie = $_COOKIE[self::COOKIE] ?? '';
        if (is_string($cookie) && isset(self::LANGS[$cookie])) {
            return $cookie;
        }
        // Sin preferencia guardada: la del navegador (español si lo pide, si no inglés)
        $accept = (string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? 'es');
        return preg_match('/^\s*es\b/i', $accept) || $accept === '' ? 'es' : 'en';
    }

    public static function set(string $lang, bool $https): void
    {
        if (!isset(self::LANGS[$lang])) {
            return;
        }
        setcookie(self::COOKIE, $lang, [
            'expires'  => time() + 400 * 86400,
            'path'     => config('base_path', '') ?: '/',
            'secure'   => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        $_COOKIE[self::COOKIE] = $lang;
    }

    /** Para generar archivos (SERVER-CONFIG.txt) en un idioma concreto. */
    public static function force(?string $lang): void
    {
        self::$forced = $lang !== null && isset(self::LANGS[$lang]) ? $lang : null;
    }

    /** Traduce un texto suelto (mensajes armados en PHP o JavaScript). */
    public static function t(string $text): string
    {
        return self::lang() === 'es' ? $text : (self::lookup($text) ?? $text);
    }

    /** Traduce el HTML ya armado. */
    public static function html(string $html): string
    {
        if (self::lang() === 'es' || $html === '') {
            return $html;
        }
        $html = preg_replace('/<html lang="es"/', '<html lang="en"', $html, 1) ?? $html;
        // Aparta <script>, <pre>, <code>... con un marcador que parece etiqueta: así el texto pegado a
        // ellos («Recibes <code>.csr</code> y...») queda delimitado y también se traduce.
        $blocks = [];
        $p = preg_replace_callback('#<(script|style|pre|code|textarea)\b.*?</\1>#is', static function (array $m) use (&$blocks): string {
            $token = '<!--i18n:' . count($blocks) . '-->';
            $blocks[$token] = $m[0];
            return $token;
        }, $html) ?? $html;

        // Texto entre etiquetas
        $p = preg_replace_callback('/>([^<>]+)</u', static function (array $m): string {
            $text = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $tr = self::lookup($text, true);
            if ($tr === null) {
                return $m[0];
            }
            preg_match('/^\s*/u', $m[1], $a);
            preg_match('/\s*$/u', $m[1], $z);
            return '>' . $a[0] . htmlspecialchars($tr, ENT_QUOTES, 'UTF-8') . $z[0] . '<';
        }, $p) ?? $p;
        // Atributos visibles
        $p = preg_replace_callback('/\b(placeholder|title|aria-label|alt|data-confirm|data-loading|data-i18n-[a-z]+)="([^"]*)"/u', static function (array $m): string {
            $tr = self::lookup(html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'), true);
            return $tr === null ? $m[0] : $m[1] . '="' . htmlspecialchars($tr, ENT_QUOTES, 'UTF-8') . '"';
        }, $p) ?? $p;
        return strtr($p, $blocks);
    }

    private static function lookup(string $text, bool $report = false): ?string
    {
        $key = trim((string) preg_replace('/\s+/u', ' ', $text));
        if ($key === '' || !preg_match('/\p{L}/u', $key)) {
            return null;
        }
        $dict = self::dict();
        if (array_key_exists($key, $dict)) {
            return $dict[$key];
        }
        // «Texto · DarkCert» (títulos) y «Texto · 3» (contadores): se traduce la parte fija
        if (preg_match('/^(.+) · (DarkCert|\d+)$/u', $key, $m) && ($head = self::lookup($m[1])) !== null) {
            return $head . ' · ' . $m[2];
        }
        foreach (self::patterns() as $regex => $replacement) {
            if (preg_match($regex, $key)) {
                return (string) preg_replace($regex, $replacement, $key);
            }
        }
        if ($report) {
            self::reportMiss($key);
        }
        return null;
    }

    /** @return array<string, string> */
    private static function dict(): array
    {
        return self::$dict ??= (array) require BASE_PATH . '/lang/en.php';
    }

    /** @return array<string, string> */
    private static function patterns(): array
    {
        return self::$patterns ??= (array) require BASE_PATH . '/lang/en_patterns.php';
    }

    /** Solo para pruebas: DARKCERT_I18N_MISSES=archivo anota los textos que no tienen traducción. */
    private static function reportMiss(string $key): void
    {
        $file = getenv('DARKCERT_I18N_MISSES');
        if (is_string($file) && $file !== '') {
            @file_put_contents($file, $key . "\n", FILE_APPEND | LOCK_EX);
        }
    }
}
