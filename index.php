<?php

declare(strict_types=1);

use Pluxleaf\Core\AppFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\ResponseEmitter;

$root = __DIR__;

/**
 * FrankenPHP worker threads stay alive across requests: flush the session
 * to storage and wipe superglobal state so the next request (possibly a
 * different user) cannot inherit it. Harmless in classic mode.
 */
function closeSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    $_SESSION = [];
    // session_id() warns once headers are sent; this runs again in the
    // finally block after ResponseEmitter::emit(), by design harmlessly.
    if (!headers_sent()) {
        session_id('');
    }
}

// PHP built-in server: serve existing public assets directly.
if (PHP_SAPI === 'cli-server') {
    $uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $rawConfig = json_decode((string) @file_get_contents($root . '/config.json'), true);
    $base = is_array($rawConfig) && is_string($rawConfig['base_url'] ?? null)
        ? '/' . trim((string) $rawConfig['base_url'], '/')
        : '';
    if ($base === '/') {
        $base = '';
    }
    if ($base !== '' && strpos($uriPath, $base . '/') === 0) {
        $uriPath = substr($uriPath, strlen($base));
    }
    $candidate = realpath($root . '/public' . $uriPath);
    $publicRoot = realpath($root . '/public');
    if ($candidate !== false && $publicRoot !== false
        && is_file($candidate)
        && strpos($candidate, $publicRoot . DIRECTORY_SEPARATOR) === 0) {
        return false;
    }
}

require $root . '/vendor/autoload.php';

$handleRequest = static function () use ($root): void {
    $config = new \Pluxleaf\Core\Config($root);
    $uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $base = $config->baseUrl();
    $relativePath = $uriPath;
    if ($base !== '' && ($relativePath === $base || strpos($relativePath, $base . '/') === 0)) {
        $relativePath = substr($relativePath, strlen($base));
        if ($relativePath === '') {
            $relativePath = '/';
        }
    }
    // Public assets fallback (sub-folder base_url installs reach PHP because
    // Caddy only fast-paths root /assets/*; also covers test mode).
    if (strpos($relativePath, '/assets/') === 0) {
        $assetsRoot = realpath($root . '/public/assets');
        $assetPath = realpath($root . '/public' . $relativePath);
        if (
            $assetsRoot !== false && $assetPath !== false
            && strpos($assetPath, $assetsRoot . DIRECTORY_SEPARATOR) === 0
            && is_file($assetPath)
        ) {
            $ext = strtolower(pathinfo($assetPath, PATHINFO_EXTENSION));
            $mimeMap = [
                'css' => 'text/css; charset=utf-8',
                'js' => 'text/javascript; charset=utf-8',
                'json' => 'application/json; charset=utf-8',
                'svg' => 'image/svg+xml',
                'png' => 'image/png',
                'jpg' => 'image/jpeg',
                'jpeg' => 'image/jpeg',
                'gif' => 'image/gif',
                'webp' => 'image/webp',
                'ico' => 'image/x-icon',
                'woff' => 'font/woff',
                'woff2' => 'font/woff2',
                'ttf' => 'font/ttf',
                'txt' => 'text/plain; charset=utf-8',
            ];
            $mime = $mimeMap[$ext] ?? (@mime_content_type($assetPath) ?: 'application/octet-stream');
            header('Content-Type: ' . $mime);
            header('Content-Length: ' . filesize($assetPath));
            header('Cache-Control: public, max-age=3600');
            readfile($assetPath);
            return;
        }
    }
    // In test mode, serve any existing project file directly (e.g.
    // GET /adminer.php serves adminer.php without passing through Slim).
    if ($config->isTest()) {
        $sensitive = $relativePath === '/config.json'
            || strpos($relativePath, '/storage/') === 0
            || strpos($relativePath, '/vendor/') === 0
            || strpos($relativePath, '/.') === 0;
        $candidate = $root . $relativePath;
        if (!$sensitive && is_file($candidate) && $candidate !== __FILE__) {
            try {
                require $candidate;
            } finally {
                closeSession();
            }
            return;
        }
    }
    // Not installed yet: send everything to the installer.
    if (!is_file($root . '/.install_done')) {
        header('Location: ' . $config->baseUrl() . '/install.php', true, 303);
        return;
    }
    // A fresh app/runtime per request keeps worker-mode requests independent.
    try {
        $app = AppFactory::create($root);
        $request = ServerRequestFactory::createFromGlobals();
        $response = $app->handle($request);
        // Persist the session before emitting: another worker thread may
        // serve this client's next request before an after-emit close ran.
        closeSession();
        (new ResponseEmitter())->emit($response);
    } catch (\Throwable $e) {
        error_log($config->siteName() . ' fatal: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
        if (headers_sent()) {
            // Response already started: log and stop rather than appending a document.
            return;
        }
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        $partial = \Pluxleaf\Helpers\wantsPartialRequest($_SERVER);
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
        if ($partial) {
            echo '<title>Error 500</title><div id="app"><h1>Error 500</h1>'
                . '<p>An unexpected error occurred.</p></div>';
        } else {
            echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Error 500</title></head>'
                . '<body><h1>Error 500</h1><p>An unexpected error occurred.</p></body></html>';
        }
    } finally {
        closeSession();
    }
};

if (function_exists('frankenphp_handle_request') && getenv('FRANKENPHP_WORKER')) {
    $maxRequests = (int) ($_SERVER['MAX_REQUESTS'] ?? 0);
    for ($nbRequests = 0; !$maxRequests || $nbRequests < $maxRequests; ++$nbRequests) {
        try {
            $keepRunning = frankenphp_handle_request($handleRequest);
        } catch (\Throwable $e) {
            error_log((new \Pluxleaf\Core\Config($root))->siteName() . ' worker error: ' . $e->getMessage());
            $keepRunning = true;
        }
        gc_collect_cycles();
        if (!$keepRunning) {
            break;
        }
    }
    return;
}

$handleRequest();
