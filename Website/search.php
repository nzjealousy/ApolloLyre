<?php
require __DIR__ . '/includes/spotify.php';
$user = require_login();

$connected = (bool) spotify_account($user['id']);
$offline = spotify_offline(); // Spotify rate limited: search the user's own songs instead
$q = trim((string) ($_GET['q'] ?? ''));
$p = min(100, max(1, (int) ($_GET['p'] ?? 1))); // Spotify gives 10 results per request
$pages = 1;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok() && $connected) {
    $sid = (string) ($_POST['spotify_id'] ?? '');
    // Re-fetch the track from Spotify instead of trusting form fields.
    $track = preg_match('/^[A-Za-z0-9]{10,30}$/', $sid) ? spotify_api($user['id'], '/tracks/' . $sid) : null;
    if ($track && isset($track['id'], $track['name'])) {
        library_add_track($user['id'], $track);
        header('Location: search.php?q=' . urlencode($q) . '&p=' . $p . '&added=' . urlencode($track['name']));
        exit;
    }
    $error = spotify_offline() ? 'Spotify is offline for a while, so songs cannot be added from it right now. Try again later.' : 'Could not add that song. Try again.';
    $offline = spotify_offline();
}

// Result rows: id (Spotify track id), title, artists, album, ms, art (thumbnail attribute).
$results = $artists = [];
$inLibrary = [];
if (!$offline && $connected && $q !== '') {
    $res = spotify_api($user['id'], '/search', ['q' => $q, 'type' => $p === 1 ? 'track,artist' : 'track', 'limit' => 10, 'offset' => ($p - 1) * 10]);
    if ($res === null && spotify_offline()) {
        $offline = true; // rate limited just now: fall back to the saved songs below
    } elseif ($res === null) {
        $error = $error ?: 'Spotify search failed. Reconnect Spotify on your profile and try again.';
        $connected = (bool) spotify_account($user['id']);
    } else {
        foreach ($res['tracks']['items'] ?? [] as $t) {
            $results[] = ['id' => $t['id'], 'title' => $t['name'], 'artists' => implode(', ', array_column($t['artists'], 'name')), 'album' => $t['album']['name'] ?? '',
                          'ms' => (int) $t['duration_ms'], 'art' => art_style(spotify_pick_image($t['album'] ?? []))];
        }
        $pages = max($p, min(100, (int) ceil(($res['tracks']['total'] ?? 0) / 10)));
        $artists = array_slice(array_filter($res['artists']['items'] ?? [], fn($a) => is_array($a) && !empty($a['name'])), 0, 5);
    }
}
if ($offline && $q !== '') {
    $like = '%' . addcslashes($q, '%_' . chr(92)) . '%';
    $where = 't.track_id IN (SELECT track_id FROM library_item WHERE user_id = ? UNION SELECT track_id FROM play_history WHERE user_id = ?
                             UNION SELECT pt.track_id FROM playlist_track pt JOIN playlist pl ON pl.playlist_id = pt.playlist_id WHERE pl.user_id = ?)
              AND (t.title LIKE ? OR EXISTS (SELECT 1 FROM track_artist ta JOIN artist a ON a.artist_id = ta.artist_id
                                             WHERE ta.track_id = t.track_id AND a.artist_name LIKE ?))';
    $args = [$user['id'], $user['id'], $user['id'], $like, $like];
    $st = db()->prepare('SELECT COUNT(*) FROM track t WHERE ' . $where);
    $st->execute($args);
    $pages = max(1, min(100, (int) ceil($st->fetchColumn() / 10)));
    $st = db()->prepare('SELECT t.track_id, t.spotify_track_id, t.title, t.album_name, t.duration_ms, t.image_url, ' . artists_sql('t.track_id') . ' AS artists
                         FROM track t WHERE ' . $where . ' ORDER BY t.title, t.track_id LIMIT 10 OFFSET ' . (($p - 1) * 10));
    $st->execute($args);
    foreach ($st->fetchAll() as $r) {
        $results[] = ['id' => $r['spotify_track_id'], 'title' => $r['title'], 'artists' => (string) $r['artists'], 'album' => $r['album_name'],
                      'ms' => (int) $r['duration_ms'], 'art' => art_style($r['image_url'], 't:' . $r['track_id'])];
    }
}
if ($results) {
    $st = db()->prepare('SELECT t.spotify_track_id FROM library_item li JOIN track t ON t.track_id = li.track_id WHERE li.user_id = ?');
    $st->execute([$user['id']]);
    $inLibrary = array_flip($st->fetchAll(PDO::FETCH_COLUMN));
}

$page = 'search';
$title = 'Search';
require __DIR__ . '/includes/app_top.php';
?>
      <div class="page-head">
        <div>
          <h1><?= $q !== '' ? 'Results for "' . e($q) . '"' : ($offline ? 'Search your songs' : 'Search Spotify') ?></h1>
          <p><?= $offline ? 'Spotify is offline for a while, so this searches the songs you already have: your library, listening history and playlists.' : 'Songs and artists from Spotify. Add songs to your library.' ?></p>
        </div>
        <a href="library.php" class="btn btn-ghost">Back to library</a>
      </div>

<?php if (!$connected && !$offline): ?>
      <?php connect_panel('Connect your Spotify account to search and add songs.'); ?>
<?php else: ?>
<?php if ($error): ?>
      <div class="form-error" role="alert"><?= e($error) ?></div>
<?php elseif (isset($_GET['added'])): ?>
      <p class="status" role="status">Added "<?= e((string) $_GET['added']) ?>" to your library.</p>
<?php endif; ?>

<?php if ($artists): ?>
      <details class="panel fold" open>
        <summary><h2 id="artists-title">Artists</h2></summary>
        <ul>
<?php foreach ($artists as $a): ?>
          <li class="row">
            <span class="thumb-sm thumb-round"<?= art_style(spotify_pick_image($a)) ?> aria-hidden="true"></span>
            <strong class="grow" title="<?= e($a['name']) ?>"><?= e($a['name']) ?></strong>
            <a class="btn btn-ghost btn-sm" href="search.php?q=<?= e(urlencode('artist:"' . str_replace('"', '', $a['name']) . '"')) ?>" aria-label="Songs by <?= e($a['name']) ?>">Songs by</a>
          </li>
<?php endforeach; ?>
        </ul>
      </details>
<?php endif; ?>

<?php if ($q === ''): ?>
      <div class="panel"><p class="muted">Type a song or artist in the search bar at the top and press Enter.</p></div>
<?php elseif (!$results && !$error): ?>
      <div class="panel"><p class="muted"><?= $offline ? 'None of your saved songs match' : 'No songs found for' ?> "<?= e($q) ?>".</p></div>
<?php elseif ($results): ?>
      <div class="table-wrap">
        <table class="data-table library-table">
          <caption class="sr-only"><?= $offline ? 'Your saved songs that match' : 'Spotify search results' ?></caption>
          <thead>
            <tr>
              <th scope="col">#</th>
              <th scope="col">Title</th>
              <th scope="col">Album</th>
              <th scope="col">Time</th>
              <th scope="col"><span class="sr-only">Actions</span></th>
            </tr>
          </thead>
          <tbody>
<?php foreach ($results as $n => $t): ?>
            <tr>
              <td><?= ($p - 1) * 10 + $n + 1 ?></td>
              <td>
                <div class="cell-title">
                  <span class="thumb-sm"<?= $t['art'] ?> aria-hidden="true"></span>
                  <div>
                    <strong title="<?= e($t['title']) ?>"><?= e($t['title']) ?></strong>
                    <div class="muted"><?= e($t['artists']) ?></div>
                  </div>
                </div>
              </td>
              <td class="muted"><?= e($t['album']) ?></td>
              <td class="muted"><?= fmt_duration($t['ms']) ?></td>
              <td>
<?php if (isset($inLibrary[$t['id']])): ?>
                <button type="button" class="btn btn-ghost btn-sm" disabled>Added</button>
<?php elseif (!$offline): // adding asks Spotify for the song, so it waits while offline ?>
                <form action="search.php?q=<?= e(urlencode($q)) ?>&amp;p=<?= $p ?>" method="post">
                  <?= csrf_field() ?>
                  <input type="hidden" name="spotify_id" value="<?= e($t['id']) ?>">
                  <button type="submit" class="btn btn-ghost btn-sm" aria-label="Add <?= e($t['title']) ?>">Add</button>
                </form>
<?php endif; ?>
              </td>
            </tr>
<?php endforeach; ?>
          </tbody>
        </table>
      </div>
<?php endif; ?>
<?php if ($pages > 1): $link = fn(int $n) => 'search.php?' . http_build_query(['q' => $q, 'p' => $n]); ?>
      <nav class="pager" aria-label="Search result pages">
        <?php if ($p > 1): ?><a class="btn btn-ghost btn-sm" href="<?= e($link($p - 1)) ?>">Previous</a><?php else: ?><span></span><?php endif; ?>
        <span class="muted">Page <?= $p ?> of <?= $pages ?></span>
        <?php if ($p < $pages): ?><a class="btn btn-ghost btn-sm" href="<?= e($link($p + 1)) ?>">Next</a><?php else: ?><span></span><?php endif; ?>
      </nav>
<?php endif; ?>
<?php endif; ?>
<?php require __DIR__ . '/includes/app_bottom.php'; ?>
