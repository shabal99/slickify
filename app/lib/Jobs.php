<?php
declare(strict_types=1);

/** Tiny database-backed job queue, worked by cron. */
final class Jobs
{
    private const MAX_ATTEMPTS = 3;

    public static function push(string $type, array $payload, int $delaySeconds = 0): int
    {
        return insert('jobs', [
            'type'      => $type,
            'payload'   => json_encode($payload),
            'run_after' => gmdate('Y-m-d H:i:s', time() + $delaySeconds),
        ]);
    }

    public static function run(int $limit = 20): int
    {
        $done = 0;
        for ($i = 0; $i < $limit; $i++) {
            $job = one("SELECT * FROM jobs WHERE status = 'pending' AND run_after <= ? ORDER BY id LIMIT 1", [now()]);
            if (!$job) {
                break;
            }
            // Claim it; skip if another worker got there first.
            $claimed = q("UPDATE jobs SET status = 'running', attempts = attempts + 1 WHERE id = ? AND status = 'pending'", [$job['id']])->rowCount();
            if (!$claimed) {
                continue;
            }
            try {
                $payload = json_decode($job['payload'], true) ?: [];
                match ($job['type']) {
                    'transcribe' => Transcriber::transcribe((int) $payload['answer_id']),
                    'followups'  => FollowUps::generate((int) $payload['answer_id']),
                    'facts'      => Facts::fromAnswer((int) $payload['answer_id']),
                    'conversation' => Companion::process((int) $payload['conversation_id']),
                    default      => throw new RuntimeException('Unknown job type ' . $job['type']),
                };
                q("UPDATE jobs SET status = 'done', last_error = NULL WHERE id = ?", [$job['id']]);
                $done++;
            } catch (Throwable $e) {
                $attempts = (int) $job['attempts'] + 1;
                $final = $attempts >= self::MAX_ATTEMPTS || $e instanceof PermanentJobFailure;
                q(
                    'UPDATE jobs SET status = ?, last_error = ?, run_after = ? WHERE id = ?',
                    [$final ? 'failed' : 'pending', mb_substr($e->getMessage(), 0, 1000), gmdate('Y-m-d H:i:s', time() + 600 * $attempts), $job['id']]
                );
                if ($final && $job['type'] === 'transcribe') {
                    q("UPDATE answers SET transcript_status = 'failed' WHERE id = ?", [(json_decode($job['payload'], true)['answer_id'] ?? 0)]);
                }
                log_line('jobs', "job {$job['id']} ({$job['type']}) failed: " . $e->getMessage());
            }
        }
        return $done;
    }
}
