<?php

// Builds the add-on's release zip the way XenForo's xf-addon:build-release does, without a
// XenForo install: every file under upload/src/addons/<id>/ plus a hashes.json of their
// SHA-256 sums, which XenForo's Install/Upgrade from archive checks.
// Usage: php deploy/build-release.php <output dir>     Prints the zip's path.

declare(strict_types=1);

$repo_dir = dirname(__DIR__);
$source_dir = $repo_dir . '/TroopTracker';
$output_dir = $argv[1] ?? '';

function fail(string $message): never
{
    fwrite(STDERR, "❌ {$message}\n");
    exit(1);
}

if ($output_dir === '') {
    fail('Usage: php deploy/build-release.php <output dir>');
}
if (!class_exists(ZipArchive::class)) {
    fail('PHP needs the zip extension.');
}

$addon = json_decode((string) file_get_contents("{$source_dir}/addon.json"), true, 512, JSON_THROW_ON_ERROR);
$addon_id = $addon['addon_id'] ?? '';
$version = $addon['version_string'] ?? '';
if (!preg_match('#^[A-Za-z0-9]+/[A-Za-z0-9]+$#', $addon_id)) {
    fail('addon.json has no valid addon_id.');
}
if (!preg_match('/^\d+\.\d+\.\d+(\s?\w+(\s?\d+)?)?$/', $version)) {
    fail("addon.json's version_string \"{$version}\" isn't a version like 1.3.0.");
}

// XenForo leaves these out of a release: development output, old releases, and dot files.
$skipped_folders = ['_output', '_releases', '_build', '_no_upload'];
$zip_root = 'src/addons/' . $addon_id;

$files = [];
$iterator = new RecursiveIteratorIterator(
    new RecursiveCallbackFilterIterator(
        new RecursiveDirectoryIterator($source_dir, FilesystemIterator::SKIP_DOTS),
        function (SplFileInfo $file) use ($source_dir, $skipped_folders): bool {
            if (str_starts_with($file->getFilename(), '.')) {
                return false;
            }
            $relative = substr($file->getPathname(), strlen($source_dir) + 1);
            $top = explode(DIRECTORY_SEPARATOR, $relative)[0];

            return !in_array($top, $skipped_folders, true) && $relative !== 'hashes.json';
        }
    )
);
foreach ($iterator as $file) {
    if ($file->isFile()) {
        $relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($source_dir) + 1));
        $files[$relative] = $file->getPathname();
    }
}
ksort($files, SORT_STRING);

foreach ($files as $relative => $path) {
    if (str_ends_with($relative, '.php')) {
        exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($path) . ' 2>&1', $lint, $status);
        if ($status !== 0) {
            fail("PHP syntax error in TroopTracker/{$relative}");
        }
    }
}

$hashes = [];
foreach ($files as $relative => $path) {
    $hashes["{$zip_root}/{$relative}"] = hash_file('sha256', $path);
}

if (!is_dir($output_dir) && !mkdir($output_dir, 0777, true)) {
    fail("Couldn't create {$output_dir}");
}
$zip_path = rtrim($output_dir, '/') . '/' . str_replace('/', '-', $addon_id) . "-{$version}.zip";
@unlink($zip_path);

$zip = new ZipArchive();
if ($zip->open($zip_path, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
    fail("Couldn't create {$zip_path}");
}
foreach ($files as $relative => $path) {
    $zip->addFile($path, "upload/{$zip_root}/{$relative}");
}
$zip->addFromString(
    "upload/{$zip_root}/hashes.json",
    json_encode($hashes, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)
);
if (!$zip->close()) {
    fail("Couldn't write {$zip_path}");
}

echo $zip_path . PHP_EOL;
