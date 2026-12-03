<?php
require_once __DIR__ . '/spotify.php';

/**
 * Saves the user's newest Spotify plays into play_history. Returns how many were new, or null if Spotify refused.
 * Asks Spotify only for plays after the latest one already saved, and the table's unique key
 * (user, track, time) stops any play from being stored twice.
 */
function plays_import(int $uid): ?int {
    $query = ['limit' => 50];
    $st = db()->prepare('SELECT MAX(played_at) FROM play_history WHERE user_id = ?');
    $st->execute([$uid]);
    if ($latest = $st->fetchColumn()) {
        $query['after'] = (strtotime($latest) - 1) * 1000; // one second of overlap, duplicates are ignored
    }
    $res = spotify_api($uid, '/me/player/recently-played', $query);
    return $res === null ? null : plays_save($uid, $res['items'] ?? []);
}

/** Stores Spotify "recently played" items. Returns how many were new. */
function plays_save(int $uid, array $items): int {
    $pdo = db();
    $zone = new DateTimeZone(date_default_timezone_get());
    $insert = $pdo->prepare('INSERT IGNORE INTO play_history (user_id, track_id, played_at) VALUES (?, ?, ?)');
    $new = 0;
    foreach (array_reverse($items) as $item) {
        $t = $item['track'] ?? null;
        if (!$t || empty($t['id']) || empty($item['played_at'])) {
            continue; // local files and episodes have no Spotify track id
        }
        $when = (new DateTime($item['played_at']))->setTimezone($zone)->format('Y-m-d H:i:s');
        try {
            db_transaction(function () use ($insert, $uid, $t, $when, &$new) {
                $insert->execute([$uid, spotify_save_track($t), $when]);
                $new += $insert->rowCount();
            });
        } catch (Throwable $ex) {
            app_log('Could not save a play: ' . $ex->getMessage()); // skipped, the next sync tries again
        }
    }
    return $new;
}
