<?php

declare(strict_types=1);

namespace Core;

class View
{
    public static function render(string $template, array $data = [], ?string $layout = 'layouts/app'): string
    {
        $data['base'] = self::baseUrl();
        extract($data, EXTR_SKIP);

        ob_start();
        include VIEW_PATH . '/' . $template . '.php';
        $content = (string) ob_get_clean();

        if ($layout === null) {
            return $content;
        }

        $data['content'] = $content;
        extract($data, EXTR_SKIP);

        ob_start();
        include VIEW_PATH . '/' . $layout . '.php';
        return (string) ob_get_clean();
    }

    public static function baseUrl(): string
    {
        $base = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
        return $base === '/' ? '' : rtrim($base, '/');
    }

    public static function redirect(string $path): never
    {
        header('Location: ' . self::baseUrl() . $path);
        exit;
    }

    public static function redirectBack(string $fallback = '/'): never
    {
        $referer = $_SERVER['HTTP_REFERER'] ?? '';
        $base = self::baseUrl();
        $hote = parse_url($referer, PHP_URL_HOST);
        $hoteSite = parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST);

        // On ne renvoie que vers une page de notre propre site.
        if ($referer !== '' && $hote !== null && $hote === $hoteSite) {
            header('Location: ' . $referer);
            exit;
        }

        header('Location: ' . $base . $fallback);
        exit;
    }
}
