<?php
declare(strict_types=1);

/** Handles Postmark's inbound webhook JSON. */
final class Inbound
{
    /** @return string status for logging/tests */
    public static function handle(array $p): string
    {
        $from = (string) ($p['FromFull']['Email'] ?? $p['From'] ?? '');
        $token = self::token($p);
        $toLog = mb_substr((string) ($p['OriginalRecipient'] ?? $p['To'] ?? ''), 0, 255);

        $send = $token ? one('SELECT * FROM sends WHERE token = ?', [$token]) : null;
        if (!$send) {
            insert('inbound_log', ['to_address' => $toLog, 'from_address' => mb_substr($from, 0, 255), 'status' => 'unknown_token']);
            return 'unknown_token';
        }
        $st = one('SELECT * FROM storytellers WHERE id = ?', [$send['storyteller_id']]);
        $questions = Answers::sendQuestions((int) $send['id']);

        $raw = trim((string) ($p['StrippedTextReply'] ?? ''));
        if ($raw === '') {
            $raw = (string) ($p['TextBody'] ?? '');
            if (trim($raw) === '' && !empty($p['HtmlBody'])) {
                $raw = html_entity_decode(strip_tags(preg_replace('/<br\s*\/?>|<\/p>/i', "\n", (string) $p['HtmlBody'])));
            }
        }
        $text = ReplyParser::clean($raw);

        $created = [];
        foreach (ReplyParser::split($text, $questions) as $part) {
            $q = $questions[$part['position']] ?? null;
            $created[] = Answers::addText($st, $q ? (int) $q['id'] : null, (int) $send['id'], 'email', $part['text'], $part['confidence']);
        }

        $firstQuestionId = isset($questions[1]) ? (int) $questions[1]['id'] : null;
        $media = 0;
        foreach ($p['Attachments'] ?? [] as $att) {
            $mime = (string) ($att['ContentType'] ?? '');
            $bytes = base64_decode((string) ($att['Content'] ?? ''), true);
            if ($bytes === false || $bytes === '') {
                continue;
            }
            try {
                if (Answers::isAudio($mime)) {
                    $qid = $created ? (int) one('SELECT question_id FROM answers WHERE id = ?', [$created[0]])['question_id'] : $firstQuestionId;
                    Answers::addVoice($st, $qid ?: null, (int) $send['id'], $bytes, $mime);
                    $media++;
                } elseif (Answers::isImage($mime)) {
                    if (!$created) {
                        $created[] = Answers::addText($st, $firstQuestionId, (int) $send['id'], 'email', '', 0.2);
                    }
                    Answers::addImage($created[0], (int) $st['id'], $bytes, $mime, (string) ($att['Name'] ?? 'photo'));
                    $media++;
                }
            } catch (Throwable $e) {
                log_line('inbound', 'attachment skipped: ' . $e->getMessage());
            }
        }

        $status = ($created || $media) ? 'ok' : 'empty';
        $note = count($created) . ' answers, ' . $media . ' files';
        if ($st && strcasecmp($from, $st['email']) !== 0) {
            $note .= ', from a different address';
        }
        insert('inbound_log', ['to_address' => $toLog, 'from_address' => mb_substr($from, 0, 255), 'status' => $status, 'note' => $note]);
        return $status;
    }

    private static function token(array $p): ?string
    {
        $addresses = [(string) ($p['OriginalRecipient'] ?? '')];
        foreach (['ToFull', 'CcFull', 'BccFull'] as $k) {
            foreach ($p[$k] ?? [] as $r) {
                $addresses[] = (string) ($r['Email'] ?? '');
            }
        }
        $addresses[] = (string) ($p['To'] ?? '');
        foreach ($addresses as $a) {
            if (preg_match('/\b([a-f0-9]{32})(?:\+[^@]*)?@/i', $a, $m)) {
                return strtolower($m[1]);
            }
        }
        return null;
    }
}
