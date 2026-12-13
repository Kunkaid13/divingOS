<?php

declare(strict_types=1);

/**
 * Publishes a divingOS release that live sites pick up through
 * Dashboard → Updates (see WP/wp-content/plugins/divingos/includes/Updater.php).
 *
 *   php tools/release.php 0.3.0                       bump versions + build zips only
 *   php tools/release.php 0.3.0 --publish             ...and create the GitHub release
 *   php tools/release.php 0.3.0 --publish --notes="Feed can be switched off"
 *
 * --publish needs a GitHub token with "Contents: read and write" on the repo,
 * in the GITHUB_TOKEN environment variable (never commit it).
 * Push your commits first: the release tag is created on the remote main branch.
 */

$root = dirname(__DIR__);
$repo = getenv('DIVINGOS_GITHUB_REPO') ?: 'Kunkaid13/divingOS';
$php = PHP_BINARY;

$args = array_slice($argv, 1);
$version = null;
$publish = false;
$notes = null;
foreach ($args as $arg) {
    if ($arg === '--publish') {
        $publish = true;
    } elseif (str_starts_with($arg, '--notes=')) {
        $notes = substr($arg, 8);
    } elseif ($version === null) {
        $version = ltrim($arg, 'vV');
    }
}

if ($version === null || !preg_match('/^\d+\.\d+\.\d+$/', $version)) {
    fwrite(STDERR, "Usage: php tools/release.php X.Y.Z [--publish] [--notes=\"...\"]\n");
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

if (!$publish) {
    echo "\nBuilt dist/divingos-plugin.zip and dist/divingos-theme.zip for {$version}.\n";
    echo "Commit and push, then publish with --publish, or create release v{$version} by hand on GitHub\n";
    echo "and attach both zips (names must stay divingos-plugin.zip and divingos-theme.zip).\n";
    exit(0);
}

// 3. Create the GitHub release and upload both zips.
$token = getenv('GITHUB_TOKEN');
if (!$token) {
    fwrite(STDERR, "Set GITHUB_TOKEN to publish (a token with Contents: read and write on {$repo}).\n");
    exit(1);
}

if ($notes === null) {
    $previous = trim((string) shell_exec('git -C ' . escapeshellarg($root) . ' describe --tags --abbrev=0 2>' . (PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null')));
    $range = $previous !== '' ? escapeshellarg($previous . '..HEAD') : '-20';
    $notes = trim((string) shell_exec('git -C ' . escapeshellarg($root) . ' log --pretty=format:"- %s" ' . $range));
}

function github(string $method, string $url, string $token, ?string $body = null, string $contentType = 'application/json'): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'Accept: application/vnd.github+json',
            'Authorization: Bearer ' . $token,
            'User-Agent: divingOS-release',
            'X-GitHub-Api-Version: 2022-11-28',
            'Content-Type: ' . $contentType,
        ],
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_TIMEOUT => 300,
    ]);
    $response = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    if ($response === false) {
        fwrite(STDERR, "Request to {$url} failed: {$error}\n");
        exit(1);
    }

    return [$code, json_decode((string) $response, true)];
}

[$code, $release] = github('POST', "https://api.github.com/repos/{$repo}/releases", $token, json_encode([
    'tag_name' => 'v' . $version,
    'target_commitish' => 'main',
    'name' => 'divingOS ' . $version,
    'body' => $notes,
    'draft' => false,
    'prerelease' => false,
]));
if ($code !== 201) {
    fwrite(STDERR, "Creating the release failed (HTTP {$code}): " . ($release['message'] ?? '') . "\n");
    exit(1);
}

$uploadBase = preg_replace('/\{.*$/', '', (string) $release['upload_url']);
foreach (['divingos-plugin.zip', 'divingos-theme.zip'] as $asset) {
    [$code, $result] = github('POST', $uploadBase . '?name=' . $asset, $token, file_get_contents($root . '/dist/' . $asset), 'application/zip');
    if ($code !== 201) {
        fwrite(STDERR, "Uploading {$asset} failed (HTTP {$code}): " . ($result['message'] ?? '') . "\n");
        exit(1);
    }
    echo "Uploaded {$asset}\n";
}

echo "\nPublished {$release['html_url']}\n";
echo "Live sites will offer the update within ~12 hours, or straight away via Settings → divingOS → Check for updates now.\n";
