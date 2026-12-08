<?php

declare(strict_types=1);

namespace DarkCert\Core;

final class View
{
    /**
     * Renderiza app/Views/{$template}.php dentro de un layout.
     *
     * @param array<string, mixed> $data
     */
    public static function render(string $template, array $data = [], ?string $layout = 'layouts/app'): string
    {
        $content = self::capture($template, $data);
        if ($layout === null) {
            return $content;
        }
        return self::capture($layout, $data + ['content' => $content]);
    }

    /** @param array<string, mixed> $data */
    public static function partial(string $template, array $data = []): string
    {
        return self::capture($template, $data);
    }

    /** @param array<string, mixed> $__data */
    private static function capture(string $__template, array $__data): string
    {
        if (!preg_match('#^[a-z0-9_/-]+$#', $__template)) {
            throw new \InvalidArgumentException('Nombre de vista inválido');
        }
        $__file = BASE_PATH . '/app/Views/' . $__template . '.php';
        if (!is_file($__file)) {
            throw new \RuntimeException('Vista no encontrada: ' . $__template);
        }
        extract($__data, EXTR_SKIP);
        ob_start();
        try {
            require $__file;
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        return (string) ob_get_clean();
    }
}
