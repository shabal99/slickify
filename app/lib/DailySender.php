<?php
declare(strict_types=1);

final class DailySender
{
    private const FREQUENCY_DAYS = ['daily' => 1, 'every_other_day' => 2, 'weekly' => 7];
    private const GENTLE_AFTER_UNANSWERED_SENDS = 3;
    private const STALLED_DAYS = 14;

    /** Called by cron every few minutes. Returns number of emails sent. */
    public static function runDue(): int
    {
        $sent = 0;
        foreach (all("SELECT * FROM storytellers WHERE status = 'active'") as $st) {
            try {
                if (self::isDue($st)) {
                    self::send($st);
                    $sent++;
                }
                self::checkStalled($st);
            } catch (Throwable $e) {
                log_line('cron', "send failed storyteller={$st['id']}: " . $e->getMessage());
            }
        }
        return $sent;
    }

    public static function localNow(array $st): DateTimeImmutable
    {
        try {
            $tz = new DateTimeZone($st['timezone']);
        } catch (Throwable) {
            $tz = new DateTimeZone((string) config('default_timezone', 'UTC'));
        }
        return new DateTimeImmutable('now', $tz);
    }

    public static function isDue(array $st): bool
    {
        $local = self::localNow($st);
        if ((int) $local->format('G') < (int) $st['send_hour']) {
            return false;
        }
        if ($st['last_sent_on'] === null) {
            return true;
        }
        $days = (int) (new DateTimeImmutable($st['last_sent_on'], $local->getTimezone()))
            ->diff(new DateTimeImmutable($local->format('Y-m-d'), $local->getTimezone()))->format('%r%a');
        return $days >= (self::FREQUENCY_DAYS[$st['frequency']] ?? 1);
    }

    /** Sends unanswered since the last answer (or since signup). */
    private static function unansweredStreak(array $st): int
    {
        $since = $st['last_answer_at'] ?? '1970-01-01';
        return (int) one('SELECT COUNT(*) c FROM sends WHERE storyteller_id = ? AND emailed = 1 AND sent_at > ?', [$st['id'], $since])['c'];
    }

    /** Create a send, email it, and return the send id. */
    public static function send(array $st, ?string $kind = null): int
    {
        $kind ??= self::unansweredStreak($st) >= self::GENTLE_AFTER_UNANSWERED_SENDS ? 'gentle' : 'daily';
        $pick = QuestionPicker::pick($st, $kind);
        if (!$pick['questions']) {
            throw new RuntimeException('No questions available');
        }

        $sendId = self::createSend($st, $pick, $kind, true);
        $send = one('SELECT * FROM sends WHERE id = ?', [$sendId]);
        self::email($st, $send, $pick['questions']);

        q('UPDATE storytellers SET last_sent_on = ? WHERE id = ?', [self::localNow($st)->format('Y-m-d'), $st['id']]);
        return $sendId;
    }

    /** "Answer another" on the web: a fresh set from a different era, no email. */
    public static function extra(array $st): ?string
    {
        $pick = QuestionPicker::pick($st, 'extra');
        if (!$pick['questions']) {
            return null;
        }
        $id = self::createSend($st, $pick, 'extra', false);
        return one('SELECT token FROM sends WHERE id = ?', [$id])['token'];
    }

    private static function createSend(array $st, array $pick, string $kind, bool $emailed): int
    {
        db()->beginTransaction();
        $sendId = insert('sends', [
            'storyteller_id' => $st['id'],
            'era'            => $pick['era'],
            'kind'           => $kind,
            'token'          => random_token(16),
            'emailed'        => $emailed ? 1 : 0,
            'sent_at'        => now(),
        ]);
        foreach (array_values($pick['questions']) as $i => $question) {
            insert('send_questions', ['send_id' => $sendId, 'question_id' => $question['id'], 'position' => $i + 1]);
        }
        db()->commit();
        return $sendId;
    }

    public static function replyAddress(array $send): string
    {
        return $send['token'] . '@' . config('postmark.inbound_domain');
    }

    private static function email(array $st, array $send, array $questions): void
    {
        $first = first_name($st['name']);
        $link = url('/a/' . $send['token']);
        $gentle = $send['kind'] === 'gentle';
        $subject = $gentle ? "$first, just one quick question today" : "$first, three questions for today";

        $celebrate = Achievements::celebration((int) $st['id']);
        $html = Mailer::layout(render_partial('emails/daily', [
            'celebrate' => $celebrate,
            'first'     => $first,
            'questions' => $questions,
            'link'      => $link,
            'gentle'    => $gentle,
            'eraPhrase' => Eras::phrase($send['era']),
            'pauseLink' => $link . '/pause',
        ]), '');

        $lines = [];
        foreach (array_values($questions) as $i => $qq) {
            $ideas = question_prompts($qq);
            $lines[] = ($i + 1) . '. ' . $qq['text'] . ($ideas ? "\n   Ideas: " . implode(' ', $ideas) : '');
        }
        $how = "Two ways to answer:\n"
            . "1. Reply to this email." . ($gentle ? '' : " Start your answer with the question's number so we know which one it's for.") . "\n"
            . "2. Answer online or record your voice: $link\n\n"
            . "Want help writing it up? Open the link, go to My stories and choose 'Help me write this up'. "
            . "You'll see a tidied version and a fuller version of your story, and you decide which to use.\n";
        $text = $gentle
            ? "Hi $first,\n\nJust one today, and a sentence or two is plenty:\n\n{$questions[0]['text']}\n"
              . (question_prompts($questions[0]) ? 'Ideas: ' . implode(' ', question_prompts($questions[0])) . "\n" : '') . "\n$how"
            : "Hi $first,\n\nPick one, or more if you're in the mood.\n\n" . implode("\n\n", $lines) . "\n\n$how"
              . "\nSomething else on your mind? Tell any story: $link/tell\n";

        if ($celebrate) {
            $text = preg_replace_callback('/^(Hi [^\n]*\n\n)/', fn ($m) => $m[1] . $celebrate . "\n\n", $text, 1);
        }
        $text .= "\nFewer emails or a break? $link/pause\n";
        Mailer::send($st['email'], $subject, $html, $text, [
            'reply_to' => self::replyAddress($send),
            'tag'      => 'daily',
            'headers'  => [
                'List-Unsubscribe'      => '<' . url('/u/' . $send['token']) . '>',
                'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
            ],
        ]);
    }

    /** Two weeks of silence: tell the family once, so someone can nudge in person. */
    public static function checkStalled(array $st): void
    {
        $lastActivity = $st['last_answer_at'] ?? $st['created_at'];
        $silentFor = time() - strtotime($lastActivity . ' UTC');
        if ($silentFor < self::STALLED_DAYS * 86400) {
            return;
        }
        if ($st['stalled_alert_at'] !== null && strtotime($st['stalled_alert_at'] . ' UTC') > strtotime($lastActivity . ' UTC')) {
            return; // already alerted for this quiet spell
        }
        $hasSends = one('SELECT id FROM sends WHERE storyteller_id = ? AND emailed = 1 LIMIT 1', [$st['id']]);
        if (!$hasSends) {
            return;
        }
        $first = first_name($st['name']);
        $owners = all("SELECT * FROM users WHERE account_id = ? AND role = 'owner' AND id <> ?", [$st['account_id'], (int) ($st['user_id'] ?? 0)]);
        foreach ($owners as $owner) {
            $html = Mailer::layout(render_partial('emails/stalled', ['first' => $first, 'link' => url('/storytellers/' . $st['id'])]));
            $text = "$first hasn't answered a question in two weeks. That's normal, and a quick phone call or visit usually gets things going again. "
                . "You could also switch to fewer emails or suggest a question you know they'd enjoy: " . url('/storytellers/' . $st['id']);
            Mailer::send($owner['email'], "$first has been quiet for two weeks", $html, $text, ['tag' => 'stalled']);
        }
        q('UPDATE storytellers SET stalled_alert_at = ? WHERE id = ?', [now(), $st['id']]);
    }
}
