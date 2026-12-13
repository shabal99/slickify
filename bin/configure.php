<?php
// Interactive setup for config.php. Safe to re-run: current values are offered as defaults,
// so you can fill in Postmark now and the database later (or the other way round).
// Usage: php bin/configure.php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}

$root = dirname(__DIR__);
$file = $root . '/config.php';
$config = is_file($file) ? require $file : require $root . '/config.example.php';
$interactive = function_exists('posix_isatty') ? posix_isatty(STDIN) : true;

function ask(string $label, string $current, bool $secret = false): string
{
    global $interactive;
    $shown = $current === '' ? '' : ($secret ? ' [keep current: ...' . substr($current, -4) . ']' : " [$current]");
    echo $label . $shown . ': ';
    if ($secret && $interactive) {
        shell_exec('stty -echo');
    }
    $line = fgets(STDIN);
    if ($secret && $interactive) {
        shell_exec('stty echo');
        echo "\n";
    }
    $line = $line === false ? '' : trim($line);
    return $line === '' ? $current : $line;
}

function placeholder(string $v): bool
{
    return $v === '' || str_starts_with($v, 'your-') || str_starts_with($v, 'change-me') || str_starts_with($v, 'generate-');
}

echo "\nSlickify setup. Press Enter to keep the value in brackets.\n\n";

echo "Site\n";
$config['app_url'] = rtrim(ask('  Site URL', $config['app_url']), '/');
$config['debug'] = false;
$config['contact_email'] = ask('  Contact email for privacy/terms pages', $config['contact_email'] ?? 'hello@slickify.com');

echo "\nDatabase (from CyberPanel > Databases)\n";
$config['db']['host'] = ask('  Host', $config['db']['host']);
$config['db']['name'] = ask('  Database name', $config['db']['name']);
$config['db']['user'] = ask('  Username', $config['db']['user']);
$config['db']['pass'] = ask('  Password', placeholder($config['db']['pass']) ? '' : $config['db']['pass'], true);

echo "\nPostmark (Servers > Slickify > API Tokens)\n";
$config['mail_driver'] = 'postmark';
$token = ask('  Server API token', placeholder($config['postmark']['server_token']) ? '' : $config['postmark']['server_token'], true);
$config['postmark']['server_token'] = $token;
$config['postmark']['from'] = ask('  From address', $config['postmark']['from']);
$config['postmark']['inbound_domain'] = ask('  Inbound reply domain', $config['postmark']['inbound_domain']);
if (placeholder($config['postmark']['webhook_key'])) {
    $config['postmark']['webhook_key'] = bin2hex(random_bytes(24));
}

echo "\nVoice transcription (optional, press Enter to skip)\n";
$config['transcription']['openai_api_key'] = ask('  OpenAI API key', $config['transcription']['openai_api_key'], true);
// whisper-1 and the gpt-4o transcribe models shut down on Feb 26, 2027.
if (in_array($config['transcription']['model'] ?? '', ['', 'whisper-1', 'gpt-4o-transcribe', 'gpt-4o-mini-transcribe'], true)) {
    $config['transcription']['model'] = 'gpt-transcribe';
}

$config['ai'] = ($config['ai'] ?? []) + ['model' => 'gpt-5.6-luna', 'followups' => true];

$newKey = false;
if (empty($config['encryption_key'])) {
    $config['encryption_key'] = base64_encode(random_bytes(32));
    $newKey = true;
}
$config['storage_path'] = $root . '/storage';

// Write it
$php = "<?php\n// Written by bin/configure.php on " . gmdate('Y-m-d H:i') . " UTC. Never commit this file.\nreturn "
    . var_export($config, true) . ";\n";
file_put_contents($file, $php);
chmod($file, 0640);
echo "\nSaved config.php (permissions 640).\n";

// Check the Postmark token
if (!placeholder($token)) {
    $ch = curl_init('https://api.postmarkapp.com/server');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_HTTPHEADER     => ['Accept: application/json', 'X-Postmark-Server-Token: ' . $token],
    ]);
    $body = (string) curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $server = json_decode($body, true);
    if ($status === 200 && isset($server['Name'])) {
        echo "Postmark token works (server: {$server['Name']}).\n";
        if (!empty($server['InboundDomain']) && $server['InboundDomain'] !== $config['postmark']['inbound_domain']) {
            echo "  Note: Postmark's inbound domain is {$server['InboundDomain']}, not {$config['postmark']['inbound_domain']}.\n";
        }
    } elseif ($status === 0) {
        echo "WARNING: couldn't reach Postmark to check the token. Check the server's internet access.\n";
    } else {
        echo "WARNING: Postmark rejected the token (HTTP $status). Check you copied the Server API token, not the Account token.\n";
    }
}

// Check the database
if (!placeholder($config['db']['pass'])) {
    try {
        new PDO(
            sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', $config['db']['host'], $config['db']['name']),
            $config['db']['user'],
            $config['db']['pass']
        );
        echo "Database connection works. Next: php bin/setup.php\n";
    } catch (Throwable $e) {
        echo "WARNING: could not connect to the database: " . $e->getMessage() . "\n";
    }
}

echo "\nPostmark inbound webhook URL (Servers > Slickify > Inbound stream > Settings):\n";
echo '  ' . $config['app_url'] . '/webhooks/postmark?key=' . $config['postmark']['webhook_key'] . "\n\n";

if ($newKey) {
    echo "\n  ENCRYPTION KEY (new)\n  " . $config['encryption_key'] . "\n"
        . "  Save this in your password manager now. Stories are encrypted with it,\n"
        . "  and without it they cannot be recovered. It lives in config.php: keep that file\n"
        . "  out of database backups.\n";
}
