<?php
require_once __DIR__ . '/spotify.php';

const COVER_MAX_BYTES = 1024 * 1024;

/**
 * Downloads one picture from Spotify's image CDN (not the Web API, so the rate limit does not apply) into
 * uploads/covers/<sha1 of the URL>.jpg. Only https://i.scdn.co/image/... JPEGs up to 1 MB are kept; a failed or
 * partial download never leaves a file. Returns true when the saved copy exists.
 */
function cover_save(string $url): bool {
    if (cover_local($url) !== null) {
        return true;
    }
    if (!preg_match('~^https://i\.scdn\.co/image/[A-Za-z0-9]+$~', $url)) {
        return false;
    }
    if (!is_dir(COVER_DIR) && !mkdir(COVER_DIR, 0755, true)) {
        return false;
    }
    // Only <sha1>.jpg may be fetched from this folder, so nothing in it can run as a script.
    if (!is_file(COVER_DIR . '/.htaccess')) {
        file_put_contents(COVER_DIR . '/.htaccess', "<FilesMatch \"^(?![0-9a-f]{40}\\.jpg$)\">\n    Require all denied\n</FilesMatch>\n");
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT => 6,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_NOPROGRESS => false,
        CURLOPT_PROGRESSFUNCTION => fn($ch, $dlTotal, $dlNow) => $dlNow > COVER_MAX_BYTES ? 1 : 0, // stop oversized downloads
    ]);
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    $ok = $status === 200 && is_string($body) && $body !== '' && strlen($body) <= COVER_MAX_BYTES
        && (new finfo(FILEINFO_MIME_TYPE))->buffer($body) === 'image/jpeg' && @getimagesizefromstring($body);
    if (!$ok) {
        app_log('Cover download failed (' . ($error ?: 'status ' . $status) . '): ' . $url);
        return false;
    }
    $file = COVER_DIR . '/' . sha1($url) . '.jpg';
    $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (file_put_contents($tmp, $body) !== strlen($body) || !rename($tmp, $file)) {
        @unlink($tmp);
        return false;
    }
    return true;
}

/**
 * Saves the copies still missing for every known cover and artist photo, for up to $seconds (0 = no limit).
 * Returns [saved, failed].
 */
function covers_fill(int $seconds): array {
    $urls = db()->query('SELECT image_url FROM track WHERE image_url <> "" UNION SELECT image_url FROM artist WHERE image_url <> ""')
        ->fetchAll(PDO::FETCH_COLUMN);
    shuffle($urls); // a picture that keeps failing cannot hold up the others
    $started = time();
    $saved = $failed = 0;
    foreach ($urls as $url) {
        if ($seconds > 0 && time() - $started >= $seconds) {
            break;
        }
        if (cover_local($url) === null) {
            cover_save($url) ? $saved++ : $failed++;
        }
    }
    return [$saved, $failed];
}

/** Looks up one artist. Returns [status, photo URL or null]. */
function artist_photo(int $uid, array $artist): array {
    if (str_starts_with($artist['spotify_artist_id'], 'name:')) { // known by name only (history import)
        $r = spotify_call($uid, 'GET', '/search', ['q' => $artist['artist_name'], 'type' => 'artist', 'limit' => 5]);
        foreach (($r[1]['artists']['items'] ?? []) as $a) {
            if (mb_strtolower($a['name'] ?? '') === mb_strtolower($artist['artist_name'])) {
                return [$r[0], spotify_pick_image($a)];
            }
        }
        return [$r[0] ?? 0, null];
    }
    $r = spotify_call($uid, 'GET', '/artists/' . $artist['spotify_artist_id']);
    return [$r[0] ?? 0, $r ? spotify_pick_image($r[1] ?? []) : null];
}

/**
 * Pictures for the thumbnails a page has on screen. $keys are "t:<track id>" or "a:<artist id>"; only the user's own
 * songs and artists are answered. Unknown ones are asked from Spotify, one request each (no batches), for up to
 * $seconds. Returns [[key => URL (the saved copy when there is one) or ""], true when Spotify asked to slow down,
 * refused, or is offline]; a key left out was not reached. An empty image_url records "Spotify has none".
 */
function images_lookup(int $uid, array $keys, int $seconds = 10): array {
    $mine = 'SELECT track_id FROM play_history WHERE user_id = ? UNION SELECT track_id FROM library_item WHERE user_id = ?
             UNION SELECT pt.track_id FROM playlist_track pt JOIN playlist p ON p.playlist_id = pt.playlist_id WHERE p.user_id = ?';
    $find = [
        't' => db()->prepare("SELECT t.track_id, t.spotify_track_id, t.image_url FROM track t
                              WHERE t.track_id = ? AND t.track_id IN ($mine)"),
        'a' => db()->prepare("SELECT a.artist_id, a.spotify_artist_id, a.artist_name, a.image_url FROM artist a
                              WHERE a.artist_id = ? AND EXISTS (SELECT 1 FROM track_artist ta WHERE ta.artist_id = a.artist_id AND ta.track_id IN ($mine))"),
    ];
    $offline = spotify_offline(); // lookups pause; the answer asks the page to try again later
    $connected = !$offline && spotify_account($uid);
    $found = [];
    $started = time();
    foreach (array_slice(array_unique($keys), 0, 20) as $key) {
        if (!preg_match('~^([ta]):(\d+)$~', $key, $m)) {
            continue;
        }
        [, $type, $id] = $m;
        $find[$type]->execute([$id, $uid, $uid, $uid]);
        if (!($row = $find[$type]->fetch())) {
            continue;
        }
        $url = $row['image_url'];
        if ($url === null) {
            if (!$connected || time() - $started >= $seconds) {
                continue;
            }
            if ($type === 'a') {
                [$status, $url] = artist_photo($uid, $row);
            } else {
                $r = spotify_call($uid, 'GET', '/tracks/' . $row['spotify_track_id']);
                $status = $r[0] ?? 0;
                if ($status === 200 && isset($r[1]['id'])) {
                    // keep our id (Spotify may answer with a re-linked one); this also fixes artists and length
                    db_transaction(fn() => spotify_save_track(['id' => $row['spotify_track_id']] + $r[1]));
                    $url = spotify_pick_image($r[1]['album'] ?? []);
                }
            }
            if (!in_array($status, [200, 400, 404], true)) {
                app_log("Image lookup stopped: Spotify status $status");
                return [$found, true];
            }
            $url ??= '';
            $kind = $type === 't' ? 'track' : 'artist';
            db()->prepare("UPDATE $kind SET image_url = ? WHERE {$kind}_id = ?")->execute([$url, $id]);
            if ($url !== '') {
                cover_save($url); // keep a copy for when Spotify cannot be reached
            }
        }
        $found[$key] = art_url_ok($url) ? (cover_local($url) ?? $url) : '';
    }
    return [$found, $offline];
}
