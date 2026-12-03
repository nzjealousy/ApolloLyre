<?php
require_once __DIR__ . '/db.php';

/**
 * All stats take the user id and a "since" datetime string (plays at or after it). Only plays from the current
 * calendar year are counted: an earlier "since" is moved up to 1 January. Older plays stay in the database.
 */

// "until" is exclusive; the default means up to now.
const STATS_NO_END = '9999-12-31 00:00:00';

/** 1 January of this year, 00:00. */
function stats_year_start(): string {
    return date('Y-01-01 00:00:00');
}

/** $since, but never before 1 January of this year. */
function stats_since(string $since): string {
    return max($since, stats_year_start());
}

function stats_totals(int $uid, string $since, string $until = STATS_NO_END): array {
    $since = stats_since($since);
    $st = db()->prepare('SELECT COUNT(*) AS plays, COALESCE(SUM(t.duration_ms), 0) AS ms
                         FROM play_history ph JOIN track t ON t.track_id = ph.track_id
                         WHERE ph.user_id = ? AND ph.played_at >= ? AND ph.played_at < ?');
    $st->execute([$uid, $since, $until]);
    $row = $st->fetch();
    $st = db()->prepare('SELECT COUNT(DISTINCT ta.artist_id) FROM play_history ph
                         JOIN track_artist ta ON ta.track_id = ph.track_id
                         WHERE ph.user_id = ? AND ph.played_at >= ? AND ph.played_at < ?');
    $st->execute([$uid, $since, $until]);
    return ['plays' => (int) $row['plays'], 'hours' => $row['ms'] / 3600000, 'artists' => (int) $st->fetchColumn()];
}

/** Artists by play count: the most played, or with $least the least played (among artists played at least once). */
function stats_top_artists(int $uid, string $since, int $limit, bool $least = false, string $until = STATS_NO_END): array {
    $since = stats_since($since);
    $st = db()->prepare('SELECT a.artist_name, a.image_url AS art, a.artist_id AS art_id, COUNT(*) AS plays
                         FROM play_history ph
                         JOIN track_artist ta ON ta.track_id = ph.track_id
                         JOIN artist a ON a.artist_id = ta.artist_id
                         WHERE ph.user_id = ? AND ph.played_at >= ? AND ph.played_at < ?
                         GROUP BY a.artist_id, a.artist_name, a.image_url
                         ORDER BY ' . ($least ? 'plays ASC, MAX(ph.played_at) ASC' : 'plays DESC') . ', a.artist_name LIMIT ' . $limit);
    $st->execute([$uid, $since, $until]);
    return $st->fetchAll();
}

/**
 * Songs by play count (most, or with $least least played). The same title by the same artists counts as one song,
 * because Spotify lists one song under several ids (single, album, region).
 */
function stats_top_tracks(int $uid, string $since, int $limit, bool $least = false, string $until = STATS_NO_END): array {
    $since = stats_since($since);
    // Count per track id first (fast), then merge ids that are the same song.
    $st = db()->prepare('SELECT t.title, x.artists, MAX(NULLIF(t.image_url, "")) AS art,
                                MIN(CASE WHEN t.image_url IS NULL THEN t.track_id END) AS art_id, SUM(p.n) AS plays
                         FROM (SELECT track_id, COUNT(*) AS n, MAX(played_at) AS last_played FROM play_history
                               WHERE user_id = ? AND played_at >= ? AND played_at < ? GROUP BY track_id) p
                         JOIN track t ON t.track_id = p.track_id
                         LEFT JOIN (SELECT ta.track_id, GROUP_CONCAT(a.artist_name ORDER BY a.artist_name SEPARATOR ", ") AS artists
                                    FROM track_artist ta JOIN artist a ON a.artist_id = ta.artist_id GROUP BY ta.track_id) x ON x.track_id = p.track_id
                         GROUP BY t.title, x.artists
                         ORDER BY ' . ($least ? 'plays ASC, MAX(p.last_played) ASC' : 'plays DESC') . ', t.title LIMIT ' . $limit);
    $st->execute([$uid, $since, $until]);
    return $st->fetchAll();
}

/** Genres by plays: each genre in an artist's list ("pop, rock") counts on its own. */
function stats_genres(int $uid, string $since, int $limit, string $until = STATS_NO_END): array {
    $st = db()->prepare('SELECT a.genre, COUNT(*) AS plays
                         FROM play_history ph
                         JOIN track_artist ta ON ta.track_id = ph.track_id
                         JOIN artist a ON a.artist_id = ta.artist_id
                         WHERE ph.user_id = ? AND ph.played_at >= ? AND ph.played_at < ? AND a.genre <> ""
                         GROUP BY a.genre');
    $st->execute([$uid, stats_since($since), $until]);
    $plays = [];
    foreach ($st->fetchAll(PDO::FETCH_KEY_PAIR) as $list => $n) {
        foreach (array_map('trim', explode(',', $list)) as $g) {
            $plays[$g] = ($plays[$g] ?? 0) + $n;
        }
    }
    uksort($plays, fn($a, $b) => $plays[$b] <=> $plays[$a] ?: strcmp($a, $b));
    $out = [];
    foreach (array_slice($plays, 0, $limit, true) as $g => $n) {
        $out[] = ['genre' => (string) $g, 'plays' => $n];
    }
    return $out;
}

/** First day shown in stats_week(): 6 days ago, or 1 January in the first days of the year. */
function stats_week_start(): int {
    return max(strtotime('today -6 days'), strtotime(stats_year_start()));
}

/** Plays per day from stats_week_start() to today (7 days, fewer early in January), oldest first: [['Mon', 3], ...]. */
function stats_week(int $uid): array {
    $first = stats_week_start();
    $st = db()->prepare('SELECT DATE(played_at) AS d, COUNT(*) FROM play_history
                         WHERE user_id = ? AND played_at >= ? GROUP BY DATE(played_at)');
    $st->execute([$uid, date('Y-m-d', $first)]);
    $counts = $st->fetchAll(PDO::FETCH_KEY_PAIR);
    $out = [];
    for ($ts = $first; $ts <= strtotime('today'); $ts = strtotime('+1 day', $ts)) {
        $out[] = [date('D', $ts), (int) ($counts[date('Y-m-d', $ts)] ?? 0)];
    }
    return $out;
}

/**
 * Plays per week from $since up to (not including) $until, oldest first: [['Week 1', 40, 'Week 1 (1 Oct to 7 Oct)'], ...]; the third value
 * is the hover text. Weeks start at $since, so the last one can be shorter than 7 days.
 */
function stats_weeks(int $uid, string $since, string $until): array {
    $since = stats_since($since);
    $st = db()->prepare('SELECT DATE(played_at) AS d, COUNT(*) FROM play_history
                         WHERE user_id = ? AND played_at >= ? AND played_at < ? GROUP BY DATE(played_at)');
    $st->execute([$uid, $since, $until]);
    $counts = $st->fetchAll(PDO::FETCH_KEY_PAIR);
    $end = strtotime($until);
    $out = [];
    for ($start = strtotime($since); $start < $end; $start = strtotime('+7 days', $start)) {
        $n = 0;
        for ($d = $start; $d < min($end, strtotime('+7 days', $start)); $d = strtotime('+1 day', $d)) {
            $n += (int) ($counts[date('Y-m-d', $d)] ?? 0);
        }
        $week = 'Week ' . (count($out) + 1);
        $last = min(strtotime('+6 days', $start), strtotime('-1 day', $end));
        $out[] = [$week, $n, $week . ' (' . date('j M', $start) . ' to ' . date('j M', $last) . ')'];
    }
    return $out;
}

/** Plays per month of this year, January to the current month: [['Jan', 12], ...]. */
function stats_months(int $uid): array {
    $st = db()->prepare('SELECT DATE_FORMAT(played_at, "%Y-%m") AS m, COUNT(*) FROM play_history
                         WHERE user_id = ? AND played_at >= ? GROUP BY m');
    $st->execute([$uid, stats_year_start()]);
    $counts = $st->fetchAll(PDO::FETCH_KEY_PAIR);
    $out = [];
    for ($m = 1; $m <= (int) date('n'); $m++) {
        $ts = mktime(0, 0, 0, $m, 1, (int) date('Y'));
        $out[] = [date('M', $ts), (int) ($counts[date('Y-m', $ts)] ?? 0)];
    }
    return $out;
}

/** Plays by time of day. Morning 05-10, Noon 11-13, Afternoon 14-17, Evening 18-21, Night 22-23, Late 00-04. */
function stats_time_of_day(int $uid, string $since, string $until = STATS_NO_END): array {
    $since = stats_since($since);
    $st = db()->prepare('SELECT HOUR(played_at) AS h, COUNT(*) FROM play_history
                         WHERE user_id = ? AND played_at >= ? AND played_at < ? GROUP BY h');
    $st->execute([$uid, $since, $until]);
    $byHour = $st->fetchAll(PDO::FETCH_KEY_PAIR);
    $buckets = ['Morning' => [5, 10], 'Noon' => [11, 13], 'Afternoon' => [14, 17], 'Evening' => [18, 21], 'Night' => [22, 23], 'Late' => [0, 4]];
    $out = [];
    foreach ($buckets as $label => [$from, $to]) {
        $n = 0;
        for ($h = $from; $h <= $to; $h++) {
            $n += (int) ($byHour[$h] ?? 0);
        }
        $out[] = [$label, $n];
    }
    return $out;
}

/** Bar height as a CSS percentage of the tallest bar ("0%" when there are no plays at all). */
function bar_pct(int $n, int $max): string {
    return ($max > 0 && $n > 0 ? max(3, (int) round($n / $max * 100)) : 0) . '%';
}

/** Chart bars as HTML. $short maps a label to a short phone label. */
function chart_html(array $data, array $short = []): string {
    $max = max(array_column($data, 1) ?: [0]);
    $html = '';
    foreach ($data as $row) {
        [$label, $n] = $row;
        $text = isset($short[$label]) ? '<span class="full">' . e($label) . '</span><span class="short">' . e($short[$label]) . '</span>' : e($label);
        $html .= '<div title="' . e($row[2] ?? $label) . ': ' . $n . ' plays"><i style="--v:' . bar_pct($n, $max) . '"></i>' . $text . '</div>';
    }
    return $html;
}
