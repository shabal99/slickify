<?php
declare(strict_types=1);

/** Weekly email to the subscriber and family: what was told this week. This is the main retention email. */
final class Digest
{
    private const EVERY_SECONDS = 7 * 86400;

    public static function runDue(): int
    {
        $sent = 0;
        foreach (all('SELECT * FROM users WHERE wants_digest = 1') as $user) {
            $since = $user['last_digest_at'] ?? $user['created_at'];
            if (time() - strtotime($since . ' UTC') < self::EVERY_SECONDS) {
                continue;
            }
            try {
                if (self::sendTo($user, $since)) {
                    $sent++;
                }
                q('UPDATE users SET last_digest_at = ? WHERE id = ?', [now(), $user['id']]);
            } catch (Throwable $e) {
                log_line('cron', "digest failed user={$user['id']}: " . $e->getMessage());
            }
        }
        return $sent;
    }

    /** Returns true if an email went out (nothing is sent in a quiet week). */
    public static function sendTo(array $user, string $since): bool
    {
        $sections = [];
        $tellers = all('SELECT * FROM storytellers WHERE account_id = ? AND (user_id IS NULL OR user_id <> ?) ORDER BY id', [$user['account_id'], $user['id']]);
        foreach (array_filter($tellers, fn ($t) => can_see($user, $t)) as $st) {
            $answers = all(
                "SELECT a.*, COALESCE(q.text, a.title) AS question FROM answers a LEFT JOIN questions q ON q.id = a.question_id
                 WHERE a.storyteller_id = ? AND a.created_at > ? AND COALESCE(a.text_raw, '') <> ''
                 ORDER BY CHAR_LENGTH(a.text_raw) DESC",
                [$st['id'], $since]
            );
            if (!$answers) {
                continue;
            }
            $sections[] = [
                'st'        => $st,
                'count'     => count($answers),
                'highlight' => array_slice($answers, 0, 2),
                'overall'   => Coverage::overall($st),
                'badges'    => array_map([Achievements::class, 'name'], Achievements::since((int) $st['id'], $since)),
                'link'      => url('/storytellers/' . $st['id']),
            ];
        }
        if (!$sections) {
            return false;
        }

        $names = implode(' and ', array_map(fn ($s) => first_name($s['st']['name']), $sections));
        $total = array_sum(array_column($sections, 'count'));
        $subject = $total === 1 ? "$names shared a new story this week" : "$names shared $total stories this week";

        $html = Mailer::layout(
            render_partial('emails/digest', ['sections' => $sections, 'user' => $user]),
            'You get this weekly because you follow these stories on Slickify. Turn it off in your account settings.'
        );
        $text = '';
        foreach ($sections as $s) {
            $text .= first_name($s['st']['name']) . " answered {$s['count']} this week. Their story is {$s['overall']}% told.\n"
                . ($s['badges'] ? 'New badges: ' . implode(', ', $s['badges']) . "\n" : '') . "\n";
            foreach ($s['highlight'] as $a) {
                $text .= ($a['question'] ? $a['question'] . "\n" : '') . mb_strimwidth(Protect::plain($a['text_raw']), 0, 400, '...') . "\n\n";
            }
            $text .= "Read everything: {$s['link']}\n\n";
        }
        return Mailer::send($user['email'], $subject, $html, $text, ['tag' => 'digest']);
    }
}
