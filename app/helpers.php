<?php
declare(strict_types=1);

// ---------- Database ----------

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', config('db.host'), config('db.name'));
        $pdo = new PDO($dsn, config('db.user'), config('db.pass'), [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        $pdo->exec("SET time_zone = '+00:00'");
    }
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

function one(string $sql, array $params = []): ?array
{
    $row = q($sql, $params)->fetch();
    return $row === false ? null : decrypt_row($row);
}

function all(string $sql, array $params = []): array
{
    return array_map('decrypt_row', q($sql, $params)->fetchAll());
}

/** Encrypted values (stories, comments, protected details) come back readable. */
function decrypt_row(array $row): array
{
    foreach ($row as $k => $v) {
        if (is_string($v) && str_starts_with($v, Crypto::PREFIX)) {
            $row[$k] = Crypto::dec($v);
        }
    }
    return $row;
}

/** Encrypt the free-text fields in an answer insert (title, AI versions). */
function encrypt_story_fields(array $fields): array
{
    foreach (['title', 'text_raw', 'text_original', 'ai_polished', 'ai_enhanced'] as $k) {
        if (array_key_exists($k, $fields)) {
            $fields[$k] = Crypto::enc($fields[$k]);
        }
    }
    return $fields;
}

/** A question's "Need ideas?" prompts. */
function question_prompts(array $q): array
{
    $p = json_decode((string) ($q['prompts'] ?? ''), true);
    return is_array($p) ? array_values(array_filter(array_map('strval', $p), fn ($s) => trim($s) !== '')) : [];
}

/** "Good morning", "Good afternoon" or "Good evening" in the storyteller's own time zone. */
function greeting(array $st): string
{
    try {
        $tz = new DateTimeZone((string) ($st['timezone'] ?? 'UTC'));
    } catch (Throwable) {
        $tz = new DateTimeZone('UTC');
    }
    $h = (int) (new DateTimeImmutable('now', $tz))->format('G');
    $part = $h >= 4 && $h < 12 ? 'morning' : ($h >= 12 && $h < 17 ? 'afternoon' : 'evening');
    return 'Good ' . $part . ', ' . first_name((string) $st['name']) . '!';
}

function enc(?string $plain): ?string
{
    return Crypto::enc($plain);
}

function insert(string $table, array $data): int
{
    $cols = array_keys($data);
    $sql = sprintf(
        'INSERT INTO %s (%s) VALUES (%s)',
        $table,
        implode(',', $cols),
        implode(',', array_fill(0, count($cols), '?'))
    );
    q($sql, array_values($data));
    return (int) db()->lastInsertId();
}

// ---------- General ----------

function e(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = ''): string
{
    return rtrim((string) config('app_url'), '/') . '/' . ltrim($path, '/');
}

/** URL for a file in public/ with its modification time attached, so browsers and the offline cache pick up changes. */
function asset(string $path): string
{
    $file = ROOT . '/public/' . ltrim($path, '/');
    return '/' . ltrim($path, '/') . (is_file($file) ? '?v=' . filemtime($file) : '');
}

function storage_path(string $sub = ''): string
{
    return rtrim((string) config('storage_path'), '/') . ($sub !== '' ? '/' . ltrim($sub, '/') : '');
}

function now(): string
{
    return gmdate('Y-m-d H:i:s');
}

function random_token(int $bytes = 16): string
{
    return bin2hex(random_bytes($bytes));
}

function log_line(string $file, string $message): void
{
    file_put_contents(storage_path('logs/' . $file . '.log'), '[' . now() . '] ' . $message . "\n", FILE_APPEND | LOCK_EX);
}

function first_name(string $name): string
{
    $parts = preg_split('/\s+/', trim($name));
    return $parts[0] ?? $name;
}

function valid_email(string $email): bool
{
    return (bool) filter_var($email, FILTER_VALIDATE_EMAIL);
}

// ---------- HTTP ----------

function redirect(string $path): never
{
    header('Location: ' . (str_starts_with($path, 'http') ? $path : url($path)));
    exit;
}

function abort(int $code, string $message = ''): never
{
    http_response_code($code);
    $titles = [403 => 'Not allowed', 404 => 'Not found', 419 => 'Page expired', 429 => 'Too many requests'];
    view('error', ['code' => $code, 'title' => $titles[$code] ?? 'Error', 'message' => $message]);
    exit;
}

function view(string $name, array $data = [], string $layout = 'layout'): void
{
    extract($data, EXTR_SKIP);
    ob_start();
    require ROOT . '/app/views/' . $name . '.php';
    $content = ob_get_clean();
    require ROOT . '/app/views/' . $layout . '.php';
}

function render_partial(string $name, array $data = []): string
{
    extract($data, EXTR_SKIP);
    ob_start();
    require ROOT . '/app/views/' . $name . '.php';
    return (string) ob_get_clean();
}

function post(string $key, string $default = ''): string
{
    $v = $_POST[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function flash(?string $message = null): ?string
{
    if ($message !== null) {
        $_SESSION['flash'] = $message;
        return null;
    }
    $m = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $m;
}

// ---------- Sessions, CSRF, auth ----------

const SESSION_DAYS = 30;

/**
 * Sessions last 30 days from the last visit: every page load pushes the expiry out again.
 * They're stored in storage/sessions so the server's default clean-up (about 24 minutes) can't end them early.
 */
function start_session(): void
{
    $lifetime = SESSION_DAYS * 86400;
    $secure = str_starts_with((string) config('app_url'), 'https://');
    ini_set('session.gc_maxlifetime', (string) $lifetime);
    ini_set('session.gc_probability', '1');
    ini_set('session.gc_divisor', '100');
    ini_set('session.use_strict_mode', '1');
    session_save_path(storage_path('sessions'));
    session_name('slk');
    $params = ['path' => '/', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax'];
    session_set_cookie_params(['lifetime' => $lifetime] + $params);
    session_start();

    if (isset($_SESSION['last_seen']) && time() - (int) $_SESSION['last_seen'] > $lifetime) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    $_SESSION['last_seen'] = time();
    // Renew the cookie on every visit so it only expires after 30 days of no activity.
    setcookie(session_name(), session_id(), ['expires' => time() + $lifetime] + $params);
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = random_token(32);
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    $sent = $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        abort(419, 'Your session expired. Go back, refresh the page and try again.');
    }
}

function current_user(): ?array
{
    static $user = false;
    if ($user === false) {
        $id = $_SESSION['user_id'] ?? null;
        $user = $id ? one('SELECT * FROM users WHERE id = ?', [$id]) : null;
        if ($user) {
            $user['is_storyteller'] = (bool) one('SELECT id FROM storytellers WHERE user_id = ? LIMIT 1', [$user['id']]);
        }
    }
    return $user;
}

function require_user(): array
{
    $user = current_user();
    if (!$user) {
        $_SESSION['after_login'] = $_SERVER['REQUEST_URI'] ?? '/dashboard';
        redirect('/login');
    }
    return $user;
}

function require_owner(): array
{
    $user = require_user();
    if ($user['role'] !== 'owner') {
        abort(403, 'Only the account owner can change this.');
    }
    return $user;
}

function login_user(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['id'];
    remember_session_gens();
    q('UPDATE users SET last_login_at = ? WHERE id = ?', [now(), $user['id']]);
    Devices::signedIn('user', (int) $user['id']);
}

/** Storyteller sign-in from an emailed link. */
function login_storyteller(int $storytellerId): void
{
    session_regenerate_id(true);
    $_SESSION['storyteller_id'] = $storytellerId;
    remember_session_gens();
    Devices::signedIn('storyteller', $storytellerId);
}

/** Record the current "sign out everywhere" generation for whoever is signed in here. */
function remember_session_gens(): void
{
    if (!empty($_SESSION['user_id'])) {
        $_SESSION['user_gen'] = (int) (one('SELECT session_gen FROM users WHERE id = ?', [$_SESSION['user_id']])['session_gen'] ?? 0);
    }
    if (!empty($_SESSION['storyteller_id'])) {
        $_SESSION['storyteller_gen'] = (int) (one('SELECT session_gen FROM storytellers WHERE id = ?', [$_SESSION['storyteller_id']])['session_gen'] ?? 0);
    }
}

/** Drop any sign-in that "sign out everywhere" has ended since this session began. */
function check_session_gens(): void
{
    if (!empty($_SESSION['user_id'])) {
        $u = one('SELECT session_gen FROM users WHERE id = ?', [$_SESSION['user_id']]);
        if (!$u || (int) $u['session_gen'] !== (int) ($_SESSION['user_gen'] ?? 0)) {
            unset($_SESSION['user_id'], $_SESSION['user_gen']);
        }
    }
    if (!empty($_SESSION['storyteller_id'])) {
        $s = one('SELECT session_gen FROM storytellers WHERE id = ?', [$_SESSION['storyteller_id']]);
        if (!$s || (int) $s['session_gen'] !== (int) ($_SESSION['storyteller_gen'] ?? 0)) {
            unset($_SESSION['storyteller_id'], $_SESSION['storyteller_gen']);
        }
    }
}

/**
 * Who can see a storyteller: the account owner always; family members only with an access row.
 * The owner sets access per person; a storyteller can remove anyone's access to their own stories.
 */
function can_see(array $user, array $st): bool
{
    if ((int) $user['account_id'] !== (int) $st['account_id']) {
        return false;
    }
    if ($user['role'] === 'owner' || (int) ($st['user_id'] ?? 0) === (int) $user['id']) {
        return true;
    }
    return (bool) one('SELECT 1 FROM storyteller_access WHERE storyteller_id = ? AND user_id = ?', [$st['id'], $user['id']]);
}

/** Storytellers the user can see, in order. */
function visible_storytellers(array $user): array
{
    return array_values(array_filter(
        all('SELECT * FROM storytellers WHERE account_id = ? ORDER BY id', [$user['account_id']]),
        fn ($st) => can_see($user, $st)
    ));
}

function grant_access(int $stId, int $userId, ?int $by = null): void
{
    q('INSERT IGNORE INTO storyteller_access (storyteller_id, user_id, granted_by) VALUES (?, ?, ?)', [$stId, $userId, $by]);
}

/** A storyteller the logged-in user is allowed to see, or 404 (same answer as "doesn't exist"). */
function account_storyteller(int $id): array
{
    $user = require_user();
    $st = one('SELECT * FROM storytellers WHERE id = ?', [$id]);
    if (!$st || !can_see($user, $st)) {
        abort(404);
    }
    return $st;
}

/** Storyteller signed in through an answer link (no password, scoped to themselves). */
function session_storyteller(): ?array
{
    $id = $_SESSION['storyteller_id'] ?? null;
    return $id ? one('SELECT * FROM storytellers WHERE id = ?', [$id]) : null;
}

// ---------- Rate limiting (simple, file based) ----------

function rate_limited(string $key, int $max, int $windowSeconds): bool
{
    $file = storage_path('logs/rl_' . hash('sha256', $key));
    $now = time();
    $hits = is_file($file) ? array_filter(
        array_map('intval', explode(',', (string) file_get_contents($file))),
        fn ($t) => $t > $now - $windowSeconds
    ) : [];
    if (count($hits) >= $max) {
        return true;
    }
    $hits[] = $now;
    file_put_contents($file, implode(',', $hits), LOCK_EX);
    return false;
}
