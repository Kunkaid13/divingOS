<?php

declare(strict_types=1);

/**
 * Mirrors the divingOS application code into the WordPress plugin so the
 * plugin always runs the same src/ as the standalone app.
 *
 *   php tools/sync-wp-plugin.php [path/to/wp-content/plugins/divingos]
 *
 * Copied (target folder is wiped first, so deletions propagate):
 *   src/ config/ routes/ database/ -> plugin/{same}
 *   public/assets/                 -> plugin/assets/
 *   composer.json + composer.lock  -> plugin/app-composer.* (reference only)
 *
 * Never touched: the plugin's own files (divingos.php, includes/,
 * templates/, database-wp/, composer.json, vendor/). Run
 * `php composer.phar install --no-dev` inside the plugin afterwards if the
 * app's composer dependencies changed.
 */

$root = dirname(__DIR__);
$target = $argv[1] ?? $root . '/WP/wp-content/plugins/divingos';

if (!is_dir($target) || !is_file($target . '/divingos.php')) {
    fwrite(STDERR, "Plugin not found at {$target}\n");
    exit(1);
}

function rrmdir(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $file) {
        $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
    }
    rmdir($dir);
}

function rcopy(string $from, string $to): int
{
    $count = 0;
    @mkdir($to, 0775, true);
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    foreach ($it as $file) {
        $dest = $to . '/' . substr($file->getPathname(), strlen($from) + 1);
        if ($file->isDir()) {
            @mkdir($dest, 0775, true);
        } else {
            copy($file->getPathname(), $dest);
            $count++;
        }
    }

    return $count;
}

$map = [
    'src' => 'src',
    'config' => 'config',
    'routes' => 'routes',
    'database' => 'database',
    'public/assets' => 'assets',
];

foreach ($map as $from => $to) {
    rrmdir($target . '/' . $to);
    $n = rcopy($root . '/' . $from, $target . '/' . $to);
    echo str_pad($from, 16) . " -> {$to} ({$n} files)\n";
}

// The divingOS theme keeps fallback copies of the design system + nav script
// so it still renders correctly when the plugin is inactive.
$theme = dirname($target, 2) . '/themes/divingos';
if (is_dir($theme)) {
    @mkdir($theme . '/assets/css', 0775, true);
    @mkdir($theme . '/assets/js', 0775, true);
    copy($root . '/public/assets/css/base.css', $theme . '/assets/css/base.css');
    copy($root . '/public/assets/js/app.js', $theme . '/assets/js/app.js');
    echo "theme fallback   -> themes/divingos/assets (base.css, app.js)\n";
}

copy($root . '/composer.json', $target . '/app-composer.json');
copy($root . '/composer.lock', $target . '/app-composer.lock');

echo "Done. If composer dependencies changed, run: php composer.phar install --no-dev (in {$target})\n";
