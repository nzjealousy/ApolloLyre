<?php
// One-time download of every known cover and artist photo into uploads/covers/ (later ones are saved by the sync).
// Command line only: C:\xampp\php\php.exe includes\covers_download.php
// The includes folder is closed to the web, and the check below refuses any other way of running it.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/images.php';

[$saved, $failed] = covers_fill(0);
$files = glob(COVER_DIR . '/*.jpg') ?: [];
echo "Saved $saved, failed $failed (details in logs/app.log). Folder: " . count($files) . ' pictures, '
    . round(array_sum(array_map('filesize', $files)) / 1048576, 1) . " MB.\n";
