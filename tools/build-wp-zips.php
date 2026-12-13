<?php

declare(strict_types=1);

/**
 * Builds installable WordPress packages:
 *   dist/divingos-plugin.zip  (Plugins → Add New → Upload Plugin)
 *   dist/divingos-theme.zip   (Appearance → Themes → Add New → Upload Theme)
 *
 *   php tools/build-wp-zips.php
 *
 * Run tools/sync-wp-plugin.php first so the plugin carries the latest app code.
 * Each zip has a single top-level "divingos/" folder, as WordPress expects.
 */

$root = dirname(__DIR__);
$wpContent = $root . '/WP/wp-content';
$dist = $root . '/dist';
@mkdir($dist, 0775, true);

$packages = [
    'divingos-plugin.zip' => $wpContent . '/plugins/divingos',
    'divingos-theme.zip' => $wpContent . '/themes/divingos',
];

// Never ship these (dev/VCS clutter, reference-only copies).
$exclude = '#(^|/)(\.git|\.github|\.idea|\.vscode|node_modules|tests?|docs?)(/|$)|(^|/)(\.DS_Store|Thumbs\.db|phpunit\.xml(\.dist)?|app-composer\.(json|lock))$#i';

foreach ($packages as $zipName => $source) {
    if (!is_dir($source)) {
        fwrite(STDERR, "Missing {$source}\n");
        exit(1);
    }
    $zipPath = $dist . '/' . $zipName;
    @unlink($zipPath);

    $zip = new ZipArchive();
    if ($zip->open($zipPath, ZipArchive::CREATE) !== true) {
        fwrite(STDERR, "Cannot create {$zipPath}\n");
        exit(1);
    }

    $count = 0;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($source) + 1));
        // Only filter app-level clutter; vendor packages keep their own src even if named tests/docs.
        $isVendor = str_starts_with($relative, 'vendor/');
        if ($file->isDir() || (!$isVendor && preg_match($exclude, $relative)) || ($isVendor && preg_match('#/(\.git|tests?|docs?)/#i', $relative))) {
            continue;
        }
        $zip->addFile($file->getPathname(), 'divingos/' . $relative);
        $count++;
    }
    $zip->close();

    printf("%-22s %5d files  %6.2f MB  %s\n", $zipName, $count, filesize($zipPath) / 1048576, $zipPath);
}
