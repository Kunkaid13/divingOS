<?php

declare(strict_types=1);

/**
 * Prepares a divingOS version for live sites, which update straight from the
 * GitHub repository (see WP/wp-content/plugins/divingos/includes/Updater.php).
 *
 *   php tools/release.php 0.3.1
 *
 * Sets the plugin and theme Version to 0.3.1, syncs the app code into the
 * plugin and builds dist/ zips. Then commit and push to main: sites see the
 * higher version on GitHub and offer the update in Dashboard → Updates.
 */

$root = dirname(__DIR__);
$php = PHP_BINARY;

$args = array_slice($argv, 1);
$version = null;
foreach ($args as $arg) {
    if ($version === null) {
        $version = ltrim($arg, 'vV');
    }
}

if ($version === null || !preg_match('/^\d+\.\d+\.\d+$/', $version)) {
    fwrite(STDERR, "Usage: php tools/release.php X.Y.Z\n");
    exit(1);
}

// 1. Stamp the version into the plugin and theme headers.
$stamps = [
    $root . '/WP/wp-content/plugins/divingos/divingos.php' => [
        '/^( \* Version:\s+)\S+/m' => '${1}' . $version,
        "/define\\('DIVINGOS_VERSION', '[^']*'\\);/" => "define('DIVINGOS_VERSION', '{$version}');",
    ],
    $root . '/WP/wp-content/themes/divingos/style.css' => [
        '/^(Version:\s+)\S+/m' => '${1}' . $version,
    ],
    $root . '/WP/wp-content/themes/divingos/functions.php' => [
        "/define\\('DIVINGOS_THEME_VERSION', '[^']*'\\);/" => "define('DIVINGOS_THEME_VERSION', '{$version}');",
    ],
];
foreach ($stamps as $file => $patterns) {
    $text = file_get_contents($file);
    foreach ($patterns as $pattern => $replacement) {
        $text = preg_replace($pattern, $replacement, $text, 1, $count);
        if ($count !== 1) {
            fwrite(STDERR, "Could not find the version line ({$pattern}) in {$file}\n");
            exit(1);
        }
    }
    file_put_contents($file, $text);
}
echo "Version set to {$version}\n";

// 2. Sync app code into the plugin and build the zips.
foreach (['sync-wp-plugin.php', 'build-wp-zips.php'] as $tool) {
    passthru(escapeshellarg($php) . ' ' . escapeshellarg($root . '/tools/' . $tool), $code);
    if ($code !== 0) {
        fwrite(STDERR, "{$tool} failed\n");
        exit(1);
    }
}

echo "\nVersion {$version} is ready (zips in dist/ if you ever need a manual install).\n";
echo "Commit and push to main; live sites pick it up from GitHub:\n";
echo "  git add -A && git commit -m \"divingOS {$version}\" && git push origin main\n";
