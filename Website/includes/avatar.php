<?php
require_once __DIR__ . '/db.php';

const AVATAR_DIR = __DIR__ . '/../uploads/avatars';
const AVATAR_MAX_BYTES = 2 * 1024 * 1024;
const AVATAR_SIZE = 256;

function avatar_file(int $uid): string {
    return AVATAR_DIR . '/' . $uid . '.jpg'; // named by user id only, never by anything the user typed
}

/** Public address of the user's photo (with a version so a new photo shows at once), or null when there is none. */
function avatar_url(int $uid): ?string {
    return is_file(avatar_file($uid)) ? 'uploads/avatars/' . $uid . '.jpg?v=' . filemtime(avatar_file($uid)) : null;
}

/** The round avatar: the photo when there is one, otherwise the first letter of the name. */
function avatar_html(int $uid, string $name, string $extraClass = ''): string {
    $url = avatar_url($uid);
    $style = $url ? ' style="background-image:url(\'' . e($url) . '\')"' : '';
    return '<span class="avatar' . ($url ? ' has-photo' : '') . ($extraClass ? ' ' . e($extraClass) : '') . '"' . $style . ' aria-hidden="true">'
        . e(strtoupper(mb_substr($name, 0, 1))) . '</span>';
}

function avatar_delete(int $uid): void {
    if (is_file(avatar_file($uid))) {
        unlink(avatar_file($uid));
    }
}

/**
 * Checks an uploaded image and saves it as a 256 px square JPEG. Re-encoding drops hidden data such as GPS position.
 * Returns an error message, or null when the photo was saved.
 */
function avatar_save(int $uid, string $path): ?string {
    if (!function_exists('imagecreatefromstring')) {
        return 'Photo upload is not available: the server has no image support (GD) enabled.';
    }
    if (filesize($path) > AVATAR_MAX_BYTES) {
        return 'The photo is larger than 2 MB.';
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
    $size = getimagesize($path);
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) || !$size) {
        return 'Use a JPG, PNG or WebP photo.';
    }
    [$w, $h] = $size;
    if (min($w, $h) < 64 || max($w, $h) > 4096) {
        return 'The photo must be at least 64 px and at most 4096 px on each side.';
    }
    $src = @imagecreatefromstring((string) file_get_contents($path));
    if (!$src) {
        return 'That file could not be read as an image.';
    }
    if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
        $angle = [3 => 180, 6 => -90, 8 => 90][(int) (@exif_read_data($path)['Orientation'] ?? 1)] ?? 0; // phone photos
        if ($angle) {
            $src = imagerotate($src, $angle, 0);
            [$w, $h] = [imagesx($src), imagesy($src)];
        }
    }
    $side = min($w, $h);
    $out = imagecreatetruecolor(AVATAR_SIZE, AVATAR_SIZE);
    imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255)); // transparent PNG areas become white
    imagecopyresampled($out, $src, 0, 0, intdiv($w - $side, 2), intdiv($h - $side, 2), AVATAR_SIZE, AVATAR_SIZE, $side, $side);

    if (!is_dir(AVATAR_DIR) && !mkdir(AVATAR_DIR, 0755, true)) {
        return 'The photo folder could not be created.';
    }
    // Only <number>.jpg may be fetched from this folder, and nothing in it can run as a script.
    $rules = AVATAR_DIR . '/.htaccess';
    if (!is_file($rules)) {
        file_put_contents($rules, "<FilesMatch \"^(?!\\d+\\.jpg$)\">\n    Require all denied\n</FilesMatch>\n");
    }
    $tmp = AVATAR_DIR . '/' . $uid . '.tmp';
    imagejpeg($out, $tmp, 85);
    rename($tmp, avatar_file($uid));
    return null;
}
