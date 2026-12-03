<?php
// Error handling: problems are written to logs/app.log with a short reference id, and the visitor sees a plain message
// with that id instead of a stack trace. Included first by db.php, so every page is covered.

const LOG_FILE = __DIR__ . '/../logs/app.log';

ini_set('display_errors', '0');
ini_set('log_errors', '1');

/** Appends one line to logs/app.log (the folder is created on first use and closed to web access). */
function app_log(string $message): void {
    $dir = dirname(LOG_FILE);
    if (!is_dir($dir) && @mkdir($dir, 0755, true)) {
        @file_put_contents($dir . '/.htaccess', "Require all denied\n");
    }
    @error_log(date('c') . ' ' . str_replace("\n", ' | ', $message) . "\n", 3, LOG_FILE);
}

/** Sends the error page (or JSON for background requests such as sync.php) and stops. */
function app_fail(int $status, string $message, string $ref = ''): never {
    if (!headers_sent()) {
        http_response_code($status);
    }
    $suffix = $ref !== '' ? ' Reference: ' . $ref . '.' : '';
    if (defined('APP_API')) {
        header('Content-Type: application/json');
        echo json_encode(['error' => $message . $suffix]);
    } else {
        echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">'
            . '<title>Something went wrong | Apollo Lyre</title><link rel="stylesheet" href="style.css"></head>'
            . '<body class="error-page"><main class="error-card"><h1>Something went wrong</h1><p>'
            . htmlspecialchars($message . $suffix, ENT_QUOTES, 'UTF-8')
            . '</p><p><a class="btn btn-primary" href="index.php">Back to the start</a></p></main></body></html>';
    }
    exit;
}

set_exception_handler(function (Throwable $ex): void {
    $ref = bin2hex(random_bytes(3));
    app_log("[$ref] " . get_class($ex) . ': ' . $ex->getMessage() . ' at ' . $ex->getFile() . ':' . $ex->getLine()
        . ' on ' . ($_SERVER['REQUEST_METHOD'] ?? 'CLI') . ' ' . ($_SERVER['REQUEST_URI'] ?? '') . ' | ' . $ex->getTraceAsString());
    app_fail(500, 'The page could not be completed. Please try again in a moment.', $ref);
});

// Warnings and notices are logged, not shown.
set_error_handler(function (int $no, string $str, string $file, int $line): bool {
    if (error_reporting() & $no) {
        app_log("PHP [$no] $str at $file:$line");
    }
    return true;
});

// Fatal errors do not reach the exception handler, so catch them as the script ends.
register_shutdown_function(function (): void {
    $err = error_get_last();
    if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        $ref = bin2hex(random_bytes(3));
        app_log("[$ref] FATAL {$err['message']} at {$err['file']}:{$err['line']}");
        app_fail(500, 'The page could not be completed. Please try again in a moment.', $ref);
    }
});
