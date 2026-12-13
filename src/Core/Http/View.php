<?php

declare(strict_types=1);

namespace DivingOS\Core\Http;

/**
 * Minimal server-side PHP template renderer. Views live in src/Views/ and
 * are plain .php files using e()/csrf_field()/asset() helpers. A view can
 * be wrapped in a layout (also a view) which receives the rendered content
 * as $content plus the rest of the page data.
 */
final class View
{
    /** @var array<string, string> view name => absolute template path */
    private static array $overrides = [];

    /**
     * Swap a view/layout for a different template file — used by the
     * WordPress plugin to wrap pages in the active theme's header/footer
     * instead of layouts/app's standalone chrome.
     */
    public static function override(string $view, string $file): void
    {
        self::$overrides[$view] = $file;
    }

    public static function render(string $view, array $data = [], ?string $layout = 'layouts/app'): string
    {
        $content = self::renderFile($view, $data);

        if ($layout !== null) {
            return self::renderFile($layout, array_merge($data, ['content' => $content]));
        }

        return $content;
    }

    private static function renderFile(string $view, array $data): string
    {
        $path = self::$overrides[$view] ?? dirname(__DIR__, 2) . '/Views/' . $view . '.php';

        if (!is_file($path)) {
            throw new \RuntimeException("View not found: {$view}");
        }

        extract($data, EXTR_SKIP);
        ob_start();
        require $path;

        return (string) ob_get_clean();
    }
}
