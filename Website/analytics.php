<?php
require __DIR__ . '/includes/db.php';
require __DIR__ . '/includes/stats.php';
require __DIR__ . '/includes/genres.php';
$user = require_login();
$uid = $user['id'];

// Only this calendar year counts, so a period never reaches back before 1 January.
$year = date('Y');
$periods = ['7d' => '7 days', '30d' => '30 days', 'year' => 'This year'];
$period = array_key_exists($_GET['period'] ?? '', $periods) ? $_GET['period'] : '30d';
// "30 days" is the previous calendar month; the other periods run up to now. $until is exclusive.
[$from, $until] = match ($period) {
    '7d' => ['today -6 days', STATS_NO_END],
    '30d' => ['first day of last month', date('Y-m-01 00:00:00')],
    default => ['first day of January', STATS_NO_END],
};
$since = stats_since(date('Y-m-d 00:00:00', strtotime($from)));
$end = min(strtotime($until), strtotime('tomorrow'));
$days = max(1, (int) round(($end - strtotime($since)) / 86400)); // days counted, for the daily average

$totals = stats_totals($uid, $since, $until);
$avgMinutes = $totals['hours'] * 60 / $days;
// The chart's bars follow the period: days, weeks or months.
[$chart, $chartUnit] = match ($period) {
    '7d' => [stats_week($uid), 'day'],
    '30d' => [stats_weeks($uid, $since, $until), 'week'],
    default => [stats_months($uid), 'month'],
};
$genres = stats_genres($uid, $since, 5, $until);
$artists = stats_top_artists($uid, $since, 5, false, $until);
$leastArtists = stats_top_artists($uid, $since, 5, true, $until);
$topSongs = stats_top_tracks($uid, $since, 5, false, $until);
$leastSongs = stats_top_tracks($uid, $since, 5, true, $until);
$timeOfDay = stats_time_of_day($uid, $since, $until);
if ($period === '7d') {
    $order = array_flip(['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun']);
    usort($chart, fn($a, $b) => $order[$a[0]] <=> $order[$b[0]]);
}
$empty = $totals['plays'] === 0;

// Listening history panel: the plays in this period, newest first, with a song or artist filter.
const HISTORY_PER_PAGE = 10;
$hq = trim((string) ($_GET['hq'] ?? ''));
$where = 'ph.user_id = ? AND ph.played_at >= ? AND ph.played_at < ?';
$hargs = [$uid, $since, $until];
if ($hq !== '') {
    $like = '%' . addcslashes($hq, '%_' . chr(92)) . '%';
    $where .= ' AND (t.title LIKE ? OR EXISTS (SELECT 1 FROM track_artist ta JOIN artist a ON a.artist_id = ta.artist_id
                                               WHERE ta.track_id = t.track_id AND a.artist_name LIKE ?))';
    array_push($hargs, $like, $like);
}
$st = db()->prepare('SELECT COUNT(*) FROM play_history ph JOIN track t ON t.track_id = ph.track_id WHERE ' . $where);
$st->execute($hargs);
$historyTotal = (int) $st->fetchColumn();
$historyPages = max(1, (int) ceil($historyTotal / HISTORY_PER_PAGE));
$historyPage = min($historyPages, max(1, (int) ($_GET['hp'] ?? 1)));
$historyOffset = ($historyPage - 1) * HISTORY_PER_PAGE;
$st = db()->prepare('SELECT ph.played_at, t.track_id, t.title, t.duration_ms, t.image_url AS art, ' . artists_sql('t.track_id') . ' AS artists
                     FROM play_history ph JOIN track t ON t.track_id = ph.track_id
                     WHERE ' . $where . '
                     ORDER BY ph.played_at DESC, ph.play_id DESC LIMIT ' . HISTORY_PER_PAGE . ' OFFSET ' . $historyOffset);
$st->execute($hargs);
$history = $st->fetchAll();

/** Link to a page of the history list, keeping the period and the filter. */
$historyLink = fn(int $n) => 'analytics.php?' . http_build_query(array_filter(['period' => $period, 'hq' => $hq, 'hp' => $n > 1 ? $n : null])) . '#history';

/** A list of artists or songs with their play counts. $ranked numbers the rows (for the top lists). */
function stat_list(array $rows, bool $songs, bool $ranked): void {
    if (!$rows) {
        echo '<p class="muted">No plays in this period.</p>';
        return;
    }
    echo '<ol>';
    foreach ($rows as $i => $r) {
        $name = $songs ? $r['title'] : $r['artist_name'];
        echo '<li class="row">' . ($ranked ? '<span class="muted">' . ($i + 1) . '</span>' : '')
            . '<span class="thumb-sm' . ($songs ? '' : ' thumb-round') . '"' . art_style($r['art'], ($songs ? 't:' : 'a:') . $r['art_id']) . ' aria-hidden="true"></span>'
            . '<div class="grow"><strong title="' . e($name) . '">' . e($name) . '</strong>'
            . ($songs ? '<div class="muted">' . e($r['artists'] ?? '') . '</div>' : '') . '</div>'
            . '<span class="muted">' . number_format((int) $r['plays']) . ' plays</span></li>';
    }
    echo '</ol>';
}

$page = 'analytics';
$title = 'Listening Analytics';
require __DIR__ . '/includes/app_top.php';
?>
      <div class="page-head">
        <div>
          <h1>Listening Analytics</h1>
          <p>Your listening habits in <?= $year ?>, summarised. Plays from earlier years are not counted. <a class="accent" href="import_history.php">Import older history</a></p>
        </div>
        <nav class="pills" aria-label="Time period">
<?php foreach ($periods as $key => $label): ?>
          <a class="pill" href="analytics.php?period=<?= $key ?>"<?= $period === $key ? ' aria-current="page"' : '' ?>><?= $label ?></a>
<?php endforeach; ?>
        </nav>
      </div>

      <div class="grid-stats">
        <div class="panel stat-card"><span class="label">Total songs played</span><span class="value"><?= number_format($totals['plays']) ?></span></div>
        <div class="panel stat-card"><span class="label">Listening hours</span><span class="value"><?= number_format($totals['hours'], 1) ?></span></div>
        <div class="panel stat-card"><span class="label">Unique artists</span><span class="value"><?= number_format($totals['artists']) ?></span></div>
        <div class="panel stat-card"><span class="label">Avg. daily minutes</span><span class="value"><?= number_format($avgMinutes) ?></span></div>
      </div>

<?php if ($empty): ?>
      <div class="panel"><p class="muted">No plays in this period yet. Once Spotify is connected, your listening is imported every 10 minutes while the app is open.</p></div>
<?php endif; ?>

      <div class="split stretch">
        <section class="panel" aria-labelledby="over-time-title">
          <h2 id="over-time-title">Listening over time</h2>
          <div class="chart" style="--chart-h:240px" role="img" aria-label="Songs played per <?= $chartUnit ?> in <?= $year ?>">
            <?= chart_html($chart) ?>
          </div>
        </section>

        <section class="panel" aria-labelledby="genres-title">
          <h2 id="genres-title">Top genres</h2>
<?php if (!$genres): ?>
          <p class="muted"><?= genres_configured() ? 'No genre data for this period yet. Genres are looked up from Last.fm during the sync.' : 'Genres come from Last.fm. Add a free API key as lastfm_key in includes/config.php to turn them on.' ?></p>
<?php else: $maxGenre = (int) $genres[0]['plays']; foreach ($genres as $g): ?>
          <div class="meter"><?= e($g['genre']) ?><i style="--v:<?= bar_pct((int) $g['plays'], $maxGenre) ?>"></i></div>
<?php endforeach; endif; ?>
        </section>
      </div>

      <div class="split split-even stretch">
        <section class="panel" aria-labelledby="artists-title">
          <h2 id="artists-title">Most played artists</h2>
          <?php stat_list($artists, false, true); ?>
        </section>

        <section class="panel" aria-labelledby="least-artists-title">
          <h2 id="least-artists-title">Least played artists</h2>
          <?php stat_list($leastArtists, false, false); ?>
        </section>
      </div>

      <div class="split split-even stretch">
        <section class="panel" aria-labelledby="songs-title">
          <h2 id="songs-title">Most played songs</h2>
          <?php stat_list($topSongs, true, true); ?>
        </section>

        <section class="panel" aria-labelledby="least-songs-title">
          <h2 id="least-songs-title">Least played songs</h2>
          <?php stat_list($leastSongs, true, false); ?>
        </section>
      </div>

      <div class="split split-single">
        <section class="panel" aria-labelledby="time-title">
          <h2 id="time-title">Listening by time of day</h2>
<?php if ($empty): ?>
          <p class="muted">No plays in this period.</p>
<?php else: ?>
          <div class="chart" style="--chart-h:200px" role="img" aria-label="Songs played by time of day">
            <?= chart_html($timeOfDay, ['Morning' => 'Morn', 'Afternoon' => 'Aft', 'Evening' => 'Eve']) ?>
          </div>
<?php endif; ?>
        </section>
      </div>

      <section class="panel" id="history" aria-labelledby="history-title">
        <div class="panel-head">
          <h2 id="history-title">Listening history</h2>
          <span class="muted"><?= number_format($historyTotal) ?> plays in this period</span>
        </div>
        <form class="topbar-search" action="analytics.php#history" method="get" role="search">
          <input type="hidden" name="period" value="<?= e($period) ?>">
          <label class="sr-only" for="history-q">Filter your history by song or artist</label>
          <input type="search" id="history-q" name="hq" value="<?= e($hq) ?>" placeholder="Filter by song or artist" autocomplete="off">
        </form>
<?php if (!$history): ?>
        <p class="muted"><?= $hq !== '' ? 'No plays match "' . e($hq) . '".' : 'No plays in this period yet.' ?></p>
<?php else: ?>
        <div class="table-wrap">
          <table class="data-table library-table">
            <caption class="sr-only">Your listening history</caption>
            <thead>
              <tr>
                <th scope="col">#</th>
                <th scope="col">Song</th>
                <th scope="col">Played</th>
                <th scope="col">Length</th>
              </tr>
            </thead>
            <tbody>
<?php foreach ($history as $i => $h): ?>
              <tr>
                <td><?= $historyOffset + $i + 1 ?></td>
                <td>
                  <div class="cell-title">
                    <span class="thumb-sm"<?= art_style($h['art'], 't:' . $h['track_id']) ?> aria-hidden="true"></span>
                    <div>
                      <strong title="<?= e($h['title']) ?>"><?= e($h['title']) ?></strong>
                      <div class="muted"><?= e($h['artists'] ?? '') ?></div>
                    </div>
                  </div>
                </td>
                <td class="muted"><?= e(date('j M Y, g:i a', strtotime($h['played_at']))) ?></td>
                <td class="muted"><?= fmt_duration((int) $h['duration_ms']) ?></td>
              </tr>
<?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <nav class="pager" aria-label="History pages">
<?php if ($historyPage > 1): ?>
          <a class="btn btn-ghost btn-sm" href="<?= e($historyLink($historyPage - 1)) ?>">Previous</a>
<?php else: ?>
          <span></span>
<?php endif; ?>
          <span class="muted">Page <?= $historyPage ?> of <?= $historyPages ?></span>
<?php if ($historyPage < $historyPages): ?>
          <a class="btn btn-ghost btn-sm" href="<?= e($historyLink($historyPage + 1)) ?>">Next</a>
<?php else: ?>
          <span></span>
<?php endif; ?>
        </nav>
<?php endif; ?>
      </section>
<?php require __DIR__ . '/includes/app_bottom.php'; ?>
