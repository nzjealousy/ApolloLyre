<?php
require_once __DIR__ . '/db.php';

function spotify_configured(): bool {
    $c = app_config();
    return $c['client_id'] !== '' && $c['client_secret'] !== '';
}

/**
 * Where Spotify sends the user back. Uses redirect_uri from config.php when set, otherwise the address the page was
 * opened at (also behind an https tunnel). Spotify only accepts addresses registered in its dashboard, so a spoofed
 * Host header cannot be used to redirect anywhere else.
 */
function spotify_redirect_uri(): string {
    if (app_config()['redirect_uri'] !== '') {
        return app_config()['redirect_uri'];
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    $dir = rtrim(str_replace("\\", '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
    return ($https ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . $dir . '/spotify_callback.php';
}

// Spotify's rate limit is per app, so the wait is kept in one file that every request and user shares.
const SPOTIFY_WAIT_FILE = __DIR__ . '/../logs/spotify_wait.txt';

/** Unix time until which Spotify asked us to wait (0 when it did not). */
function spotify_offline_until(): int {
    return is_file(SPOTIFY_WAIT_FILE) ? (int) file_get_contents(SPOTIFY_WAIT_FILE) : 0;
}

/** True while Spotify's rate limit is in force: no Spotify calls are made until it ends. */
function spotify_offline(): bool {
    return spotify_offline_until() > time();
}

/** Records a 429 answer. Retry-After is seconds or a date; 60 seconds when missing, at most one hour at a time. */
function spotify_rate_limited(?string $retryAfter): void {
    $retryAfter = trim((string) $retryAfter);
    $wait = ctype_digit($retryAfter) ? (int) $retryAfter : (($ts = strtotime($retryAfter)) ? $ts - time() : 60);
    $until = time() + min(3600, max(1, $wait));
    if ($until > spotify_offline_until()) {
        app_log('Spotify rate limit: offline until ' . date('H:i:s', $until)); // also creates the closed logs folder
        file_put_contents(SPOTIFY_WAIT_FILE, (string) $until, LOCK_EX);
    }
}

/**
 * One HTTP call; returns [status, decoded JSON or null]. While Spotify is rate limited, calls to Spotify are not sent
 * and answer [429, null]. Other hosts (Last.fm) are never held back.
 */
function spotify_http(string $method, string $url, array $headers = [], ?array $form = null, ?string $json = null): array {
    $isSpotify = preg_match('~^https://(api|accounts)\.spotify\.com/~', $url) === 1;
    if ($isSpotify && spotify_offline()) {
        return [429, null];
    }
    $retryAfter = null;
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_HEADERFUNCTION => function ($ch, string $line) use (&$retryAfter): int {
            if (stripos($line, 'retry-after:') === 0) {
                $retryAfter = substr($line, 12);
            }
            return strlen($line);
        },
    ]);
    if ($form !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($form));
    }
    if ($json !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $json);
        curl_setopt($ch, CURLOPT_HTTPHEADER, array_merge($headers, ['Content-Type: application/json']));
    }
    $body = curl_exec($ch);
    if ($body === false) {
        app_log('HTTP request failed: ' . curl_error($ch) . ' (' . $method . ' ' . strtok($url, '?') . ')');
    }
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    if ($isSpotify && $status === 429) {
        spotify_rate_limited($retryAfter);
    }
    return [$status, is_string($body) ? json_decode($body, true) : null];
}

/** Token endpoint call (authorization_code or refresh_token grant). */
function spotify_token(array $params): ?array {
    $c = app_config();
    [$status, $json] = spotify_http('POST', 'https://accounts.spotify.com/api/token', [
        'Authorization: Basic ' . base64_encode($c['client_id'] . ':' . $c['client_secret']),
        'Content-Type: application/x-www-form-urlencoded',
    ], $params);
    return $status === 200 && isset($json['access_token']) ? $json : null;
}

function spotify_account(int $uid): ?array {
    $st = db()->prepare('SELECT * FROM spotify_account WHERE user_id = ?');
    $st->execute([$uid]);
    return $st->fetch() ?: null;
}

/** Saves tokens for a user. $refresh may be null on a refresh grant, which keeps the stored one. */
function spotify_store(int $uid, string $spotifyUser, array $tok, ?string $refresh): void {
    db()->prepare('INSERT INTO spotify_account (user_id, spotify_user_id, access_token, refresh_token, token_expires_at)
                   VALUES (?, ?, ?, ?, ?)
                   ON DUPLICATE KEY UPDATE spotify_user_id = VALUES(spotify_user_id), access_token = VALUES(access_token),
                       refresh_token = VALUES(refresh_token), token_expires_at = VALUES(token_expires_at)')
        ->execute([$uid, $spotifyUser, $tok['access_token'], $refresh, date('Y-m-d H:i:s', time() + (int) ($tok['expires_in'] ?? 3600))]);
}

/** Any call to the Spotify Web API as this user, refreshing the token when it is about to expire. Returns [status, JSON] or null. */
function spotify_call(int $uid, string $method, string $path, array $query = [], ?array $body = null): ?array {
    $acc = spotify_account($uid);
    if (!$acc) {
        return null;
    }
    if (spotify_offline()) {
        return [429, null];
    }
    if (strtotime($acc['token_expires_at']) < time() + 60) {
        $tok = spotify_token(['grant_type' => 'refresh_token', 'refresh_token' => $acc['refresh_token']]);
        if (!$tok && spotify_offline()) {
            return [429, null]; // the refresh itself was rate limited: keep the connection
        }
        if (!$tok) {
            db()->prepare('DELETE FROM spotify_account WHERE user_id = ?')->execute([$uid]);
            return null;
        }
        $acc['refresh_token'] = $tok['refresh_token'] ?? $acc['refresh_token'];
        $acc['access_token'] = $tok['access_token'];
        spotify_store($uid, $acc['spotify_user_id'], $tok, $acc['refresh_token']);
    }
    $url = 'https://api.spotify.com/v1' . $path . ($query ? '?' . http_build_query($query) : '');
    return spotify_http($method, $url, ['Authorization: Bearer ' . $acc['access_token']], null, $body === null ? null : json_encode($body));
}

/** GET on the Spotify Web API as this user. JSON on success, null on any failure. */
function spotify_api(int $uid, string $path, array $query = []): ?array {
    $r = spotify_call($uid, 'GET', $path, $query);
    return $r !== null && $r[0] === 200 ? $r[1] : null;
}

/** Picks the ~300px cover from a Spotify album object (images come largest first). */
function spotify_pick_image(array $album): ?string {
    $imgs = $album['images'] ?? [];
    $url = $imgs[1]['url'] ?? $imgs[0]['url'] ?? null;
    return is_string($url) && strlen($url) <= 255 && str_starts_with($url, 'https://') ? $url : null;
}

/** Placeholder Spotify id for an artist known only by name (history exports have no artist ids). */
function artist_name_id(string $name): string {
    return 'name:' . md5(mb_strtolower($name));
}

/** Saves a Spotify track and its artists (no library entry). Run inside a transaction. Returns the local track_id. */
function spotify_save_track(array $t): int {
    $pdo = db();
    $pdo->prepare('INSERT INTO track (spotify_track_id, title, album_name, duration_ms, image_url) VALUES (?, ?, ?, ?, ?)
                   ON DUPLICATE KEY UPDATE title = VALUES(title), album_name = VALUES(album_name), duration_ms = VALUES(duration_ms),
                       image_url = COALESCE(VALUES(image_url), image_url)')
        ->execute([$t['id'], mb_substr($t['name'], 0, 255), mb_substr($t['album']['name'] ?? '', 0, 255), (int) ($t['duration_ms'] ?? 0), spotify_pick_image($t['album'] ?? [])]);
    $st = $pdo->prepare('SELECT track_id FROM track WHERE spotify_track_id = ?');
    $st->execute([$t['id']]);
    $trackId = (int) $st->fetchColumn();

    foreach ($t['artists'] ?? [] as $a) {
        // An artist created by name from a history import takes over the real Spotify id instead of becoming a second row.
        $st = $pdo->prepare('SELECT 1 FROM artist WHERE spotify_artist_id = ?');
        $st->execute([$a['id']]);
        if (!$st->fetch()) {
            $pdo->prepare('UPDATE artist SET spotify_artist_id = ? WHERE spotify_artist_id = ?')->execute([$a['id'], artist_name_id($a['name'])]);
        }
        $pdo->prepare('INSERT INTO artist (spotify_artist_id, artist_name) VALUES (?, ?)
                       ON DUPLICATE KEY UPDATE artist_name = VALUES(artist_name)')
            ->execute([$a['id'], mb_substr($a['name'], 0, 255)]);
        $st = $pdo->prepare('SELECT artist_id FROM artist WHERE spotify_artist_id = ?');
        $st->execute([$a['id']]);
        $pdo->prepare('INSERT IGNORE INTO track_artist (track_id, artist_id) VALUES (?, ?)')->execute([$trackId, (int) $st->fetchColumn()]);
    }
    return $trackId;
}

/** Adds a Spotify track (as returned by the API) to a user's library. Returns the local track_id. */
function library_add_track(int $uid, array $t): int {
    return db_transaction(function () use ($uid, $t) {
        $trackId = spotify_save_track($t);
        db()->prepare('INSERT INTO library_item (user_id, track_id)
                       SELECT ?, ? FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM library_item WHERE user_id = ? AND track_id = ?)')
            ->execute([$uid, $trackId, $uid, $trackId]);
        return $trackId;
    });
}
