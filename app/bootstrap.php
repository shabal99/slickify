<?php
declare(strict_types=1);

define('ROOT', dirname(__DIR__));

$configFile = getenv('SLICKIFY_CONFIG') ?: ROOT . '/config.php';
if (!is_file($configFile)) {
    http_response_code(500);
    exit("Missing config.php. Copy config.example.php to config.php and fill it in.\n");
}
$GLOBALS['config'] = require $configFile;

date_default_timezone_set('UTC');
mb_internal_encoding('UTF-8');

ini_set('display_errors', config('debug') ? '1' : '0');
error_reporting(E_ALL);
set_error_handler(function (int $no, string $msg, string $file, int $line): bool {
    throw new ErrorException($msg, 0, $no, $file, $line);
});

spl_autoload_register(function (string $class): void {
    $file = ROOT . '/app/lib/' . $class . '.php';
    if (is_file($file)) {
        require $file;
    }
});

require ROOT . '/app/helpers.php';

foreach (['uploads', 'logs', 'mail', 'sessions'] as $dir) {
    $path = storage_path($dir);
    if (!is_dir($path)) {
        mkdir($path, 0750, true);
    }
}

function config(string $key, mixed $default = null): mixed
{
    $value = $GLOBALS['config'];
    foreach (explode('.', $key) as $part) {
        if (!is_array($value) || !array_key_exists($part, $value)) {
            return $default;
        }
        $value = $value[$part];
    }
    return $value;
}
