<?php
$root = __DIR__ . '/watheeq';
$out  = __DIR__ . '/watheeq_live_update_v7.7.zip';
$ver  = '7.7';

$skipPrefixes = [
    '.git/', 'node_modules/', 'vendor/', 'tests/',
    'storage/framework/views/', 'storage/framework/cache/', 'storage/framework/sessions/',
    'storage/logs/',
];
$skipFiles = ['phpunit.xml', '.phpunit.result.cache', '.env', '.env.production', '.DS_Store'];

$zip = new ZipArchive();
if ($zip->open($out, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) { exit(1); }

$count = 0;
$it = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::LEAVES_ONLY
);
foreach ($it as $file) {
    $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
    foreach ($skipPrefixes as $p) { if (str_starts_with($rel, $p)) { continue 2; } }
    if (in_array($rel, $skipFiles, true)) { continue; }
    if (str_starts_with($rel, '.env.') && !in_array($rel, ['.env.example', '.env.production.example'], true)) { continue; }
    $zip->addFile($file->getPathname(), $rel);
    $count++;
}
$zip->close();

echo "v$ver entries: $count\n";
echo "size: " . number_format(filesize($out)) . " bytes\n";
