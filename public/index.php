<?php
declare(strict_types=1);

// Local dev server: let it serve static files directly.
if (PHP_SAPI === 'cli-server' && is_file(__DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH))) {
    return false;
}

require __DIR__ . '/../app/bootstrap.php';

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; connect-src 'self' https://api.openai.com; img-src 'self' data:; media-src 'self' blob:; style-src 'self'; script-src 'self'; frame-ancestors 'none'; form-action 'self'");
header('Permissions-Policy: microphone=(self), camera=(), geolocation=()');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = '/' . trim((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');

// One-click unsubscribe from mail apps (RFC 8058): no session or CSRF; the secret token is the authority.
if (preg_match('#^/u/([a-f0-9]{32})$#', $path, $um)) {
    $send = one('SELECT * FROM sends WHERE token = ?', [$um[1]]);
    if (!$send) {
        http_response_code(404);
        exit;
    }
    if ($method === 'POST') {
        require_once ROOT . '/app/routes/web.php';
        change_delivery(one('SELECT * FROM storytellers WHERE id = ?', [$send['storyteller_id']]), 'pause', 'one-click');
        exit('Paused');
    }
    redirect('/a/' . $um[1] . '/pause');
}

// Webhooks: no session, no CSRF, authenticated by a shared key.
if ($path === '/webhooks/postmark') {
    require ROOT . '/app/routes/webhooks.php';
    exit;
}

start_session();
check_session_gens();
if ($method === 'POST') {
    csrf_check();
}

$routes = require ROOT . '/app/routes/web.php';

try {
    foreach ($routes as [$m, $pattern, $handler]) {
        if ($m !== $method) {
            continue;
        }
        if (preg_match('#^' . $pattern . '$#', $path, $params)) {
            $params = array_filter($params, 'is_string', ARRAY_FILTER_USE_KEY);
            $handler(...$params);
            exit;
        }
    }
    abort(404);
} catch (Throwable $e) {
    log_line('error', $e::class . ': ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine());
    if (config('debug')) {
        throw $e;
    }
    abort(500, 'Something went wrong on our end. Please try again.');
}
