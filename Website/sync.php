<?php
define('APP_API', true); // background request: errors are answered as JSON
require __DIR__ . '/includes/plays.php';
require __DIR__ . '/includes/genres.php';
require __DIR__ . '/includes/playlist_sync.php';
require __DIR__ . '/includes/images.php';
$user = require_login();

// Pages call this after they load, so the slow requests never delay a page view. At most once every 10 minutes per session.
// While Spotify is rate limited the sync waits, and runs on the first page view after the limit ends.
$due = isset($_GET['check']) && !spotify_offline() && spotify_account($user['id']) && ($_SESSION['sync_checked'] ?? 0) < time() - 600;
if ($due) {
    $_SESSION['sync_checked'] = time();
}
session_write_close(); // release the session lock before the slow part

$imported = $playlists = 0;
if ($due) {
    $imported = plays_import($user['id']) ?? 0;
    genres_fill($user['id']);
    $playlists = playlists_pull($user['id']);
    covers_fill(10); // copies of covers found since the last sync
}

header('Content-Type: application/json');
echo json_encode(['imported' => $imported, 'playlists' => $playlists]);
