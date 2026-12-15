<?php
// Cron entry point. Run every 5 minutes:
//   */5 * * * * php /home/slickify.com/app/cron/run.php >> /home/slickify.com/app/storage/logs/cron-out.log 2>&1
// Individual tasks: php cron/run.php send|jobs|digest
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';

if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}

// One run at a time.
$lock = fopen(storage_path('logs/cron.lock'), 'c');
if (!flock($lock, LOCK_EX | LOCK_NB)) {
    exit(0);
}

$task = $argv[1] ?? 'all';
$out = [];
if ($task === 'all' || $task === 'send') {
    $out[] = 'sent=' . DailySender::runDue();
}
if ($task === 'all' || $task === 'jobs') {
    $out[] = 'jobs=' . Jobs::run(30);
}
if ($task === 'all' || $task === 'digest') {
    $out[] = 'digests=' . Digest::runDue();
}
// Badges, once a day: catches anything a save didn't, such as One Year with Slickify.
if ($task === 'all' || $task === 'achievements') {
    $marker = storage_path('logs/achievements-day');
    if ($task === 'achievements' || @file_get_contents($marker) !== gmdate('Y-m-d')) {
        file_put_contents($marker, gmdate('Y-m-d'));
        $out[] = 'badges=' . Achievements::runDaily();
    }
}
log_line('cron', implode(' ', $out));
echo '[' . now() . '] ' . implode(' ', $out) . "\n";
