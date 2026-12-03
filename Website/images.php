<?php
define('APP_API', true); // background request: errors are answered as JSON
require __DIR__ . '/includes/images.php';
$user = require_login();
session_write_close(); // do not block other pages while Spotify answers

[$images, $wait] = images_lookup($user['id'], explode(',', is_string($_GET['ids'] ?? null) ? $_GET['ids'] : ''));

header('Content-Type: application/json');
echo json_encode(['images' => (object) $images, 'wait' => $wait]);
