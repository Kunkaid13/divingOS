<?php

declare(strict_types=1);

/**
 * Prepares a phone-app version that installed apps can update to.
 *
 *   php tools/release-app.php 0.3.0 "What's new, in a sentence or two."
 *
 * Sets the version, builds the release APK and puts it in mobile/release/ with
 * latest.json, which the app reads from the main branch on GitHub. Then commit
 * and push to main: the app offers the update (menu → App updates).
 *
 * The APK is signed with ~/.android/debug.keystore on this computer. Keep a
 * backup of that file: Android refuses updates signed with any other key, so
 * without it every phone would have to uninstall the app and lose its data.
 */

$root = dirname(__DIR__);
$android = $root . '/mobile/android';
$release = $root . '/mobile/release';
$gradle = $android . '/app/build.gradle.kts';

function fail(string $message): never
{
    fwrite(STDERR, $message . "\n");
    exit(1);
}

$version = ltrim($argv[1] ?? '', 'vV');
$notes = trim($argv[2] ?? '');
if (!preg_match('/^\d+\.\d+\.\d+$/', $version) || $notes === '') {
    fail('Usage: php tools/release-app.php X.Y.Z "What\'s new"');
}

// 1. Version. Android compares versionCode, so it goes up with every new version name.
$text = file_get_contents($gradle);
if (!preg_match('/versionCode = (\d+)/', $text, $code) || !preg_match('/versionName = "([^"]+)"/', $text, $name)) {
    fail("Could not find the version in {$gradle}");
}
if (version_compare($version, $name[1], '<')) {
    fail("The app is already at {$name[1]}.");
}
$versionCode = (int) $code[1] + ($version === $name[1] ? 0 : 1);
file_put_contents($gradle, str_replace([$code[0], $name[0]], ["versionCode = {$versionCode}", "versionName = \"{$version}\""], $text));

// 2. Build.
$windows = PHP_OS_FAMILY === 'Windows';
chdir($android);
passthru(($windows ? '.\\gradlew.bat' : './gradlew') . ' assembleRelease --console=plain -q', $exit);
$apk = $android . '/app/build/outputs/apk/release/app-release.apk';
if ($exit !== 0 || !is_file($apk)) {
    fail('The build failed.');
}

// 3. The key must be the one the previous release was signed with.
$properties = str_replace(['\\:', '\\\\'], [':', '/'], (string) @file_get_contents($android . '/local.properties'));
$sdk = preg_match('/^sdk\.dir=(.+)$/m', $properties, $m) ? trim($m[1]) : (string) getenv('ANDROID_HOME');
$signers = glob($sdk . '/build-tools/*/lib/apksigner.jar') ?: fail('apksigner was not found in the Android SDK.');
$java = getenv('JAVA_HOME') ? getenv('JAVA_HOME') . '/bin/java' : 'java';
$report = (string) shell_exec('"' . $java . '" -jar "' . end($signers) . '" verify --print-certs "' . $apk . '"');
if (!preg_match('/certificate SHA-256 digest: ([0-9a-f]{64})/', $report, $m)) {
    fail("The APK's signature could not be checked.");
}
$signer = $m[1];
$latest = is_file($release . '/latest.json') ? json_decode((string) file_get_contents($release . '/latest.json'), true) : null;
if ($latest !== null && $latest['signer'] !== $signer) {
    fail("This APK is signed with a different key than version {$latest['versionName']}. Phones would refuse it. Restore the original debug.keystore first.");
}

// 4. Publish folder: the newest APK and its description.
@mkdir($release, 0775, true);
array_map('unlink', glob($release . '/*.apk') ?: []);
$file = "divingos-{$version}.apk";
copy($apk, $release . '/' . $file);
file_put_contents($release . '/latest.json', json_encode([
    'versionCode' => $versionCode,
    'versionName' => $version,
    'notes' => $notes,
    'file' => $file,
    'size' => filesize($apk),
    'sha256' => hash_file('sha256', $apk),
    'signer' => $signer,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");

echo "App {$version} (build {$versionCode}) is ready in mobile/release/. Commit and push to main to publish it.\n";
