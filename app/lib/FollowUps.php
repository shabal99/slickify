<?php
declare(strict_types=1);

/**
 * Reads a story and suggests up to two follow-up questions about what it left open:
 * people mentioned in passing, events without a why or a feeling, hints of a bigger story.
 * Follow-ups for a family member wait for the account owner's approval; your own go straight in.
 */
final class FollowUps
{
    private const MIN_CHARS = 120;
    private const MAX_PER_STORY = 2;

    public static function queue(int $answerId): void
    {
        if (config('ai.followups', true) && (self::key() !== '' || getenv('SLICKIFY_FAKE_AI'))) {
            Jobs::push('followups', ['answer_id' => $answerId], 60);
        }
    }

    public static function generate(int $answerId): int
    {
        $a = one(
            'SELECT a.*, q.text AS question, COALESCE(q.era, a.era) AS story_era
             FROM answers a LEFT JOIN questions q ON q.id = a.question_id WHERE a.id = ?',
            [$answerId]
        );
        if (!$a || mb_strlen(trim((string) $a['text_raw'])) < self::MIN_CHARS) {
            return 0;
        }
        $st = one('SELECT * FROM storytellers WHERE id = ?', [$a['storyteller_id']]);
        if (!$st) {
            return 0;
        }

        $existing = array_column(all(
            'SELECT text FROM questions WHERE storyteller_id = ? ORDER BY id DESC LIMIT 40',
            [$st['id']]
        ), 'text');

        $json = self::ask(self::prompt($st, $a, $existing));
        $items = is_array($json['questions'] ?? null) ? array_slice($json['questions'], 0, self::MAX_PER_STORY) : [];

        $self = $st['user_id'] !== null;
        $maxAge = Eras::age((int) $st['birth_year']);
        $added = 0;
        foreach ($items as $item) {
            $text = trim(str_replace(['—', '–'], ', ', (string) ($item['text'] ?? '')));
            if (mb_strlen($text) < 10 || mb_strlen($text) > 300 || in_array($text, $existing, true)) {
                continue;
            }
            $category = in_array($item['category'] ?? '', ['fact', 'story', 'view'], true) ? $item['category'] : 'story';
            $age = isset($item['age']) && is_numeric($item['age']) ? (int) $item['age'] : 0;
            $era = $age > 0 && $age <= $maxAge ? Eras::forAge($age) : ($a['story_era'] ?: 'whole_life');
            if (one('SELECT id FROM questions WHERE storyteller_id = ? AND text = ?', [$st['id'], $text])) {
                continue;
            }
            insert('questions', [
                'text'             => $text,
                'category'         => $category,
                'era'              => $era,
                'type'             => 'followup',
                'storyteller_id'   => $st['id'],
                'source_answer_id' => $answerId,
                'approved'         => $self ? 1 : 0,
            ]);
            $added++;
        }
        return $added;
    }

    private static function prompt(array $st, array $a, array $existing): array
    {
        $first = first_name($st['name']);
        $self = $st['user_id'] !== null;
        $age = Eras::age((int) $st['birth_year']);
        $system = "You help a family collect a person's life story. You read one story they told and suggest follow-up questions "
            . "that a warm, curious grandchild would ask next. Good follow-ups pick up something the story left open: a person "
            . "mentioned only in passing, an event with no why or no feeling, a hint of a bigger story, a place or time worth more detail. "
            . "Rules: at most " . self::MAX_PER_STORY . " questions, fewer or none if nothing is worth asking. Each under 25 words, plain and "
            . "kind, addressed directly to the storyteller as \"you\". Never ask about anything already answered in the story. Never repeat or "
            . "closely rephrase an existing question. Avoid prying into trauma, health or money unless the story invites it. Use Canadian "
            . "spelling. Do not use em dashes. Reply with JSON only: {\"questions\":[{\"text\":\"...\",\"category\":\"story|fact|view\","
            . "\"age\":number or null}]}. \"age\" is how old they were at the time the follow-up is about, if you can tell.";
        $user = "Storyteller: $first, born {$st['birth_year']} (now about $age).\n"
            . ($a['question'] ? "They were answering: {$a['question']}\n" : "They told this story without a question.\n")
            . "Their story:\n\"\"\"\n" . mb_substr((string) $a['text_raw'], 0, 8000) . "\n\"\"\"\n\n"
            . ($existing ? "Questions already planned, do not repeat these:\n- " . implode("\n- ", array_slice($existing, 0, 40)) . "\n" : '')
            . ($self ? '' : "Write the questions to $first directly.\n");
        return ['system' => $system, 'user' => $user];
    }

    private static function key(): string
    {
        return (string) config('transcription.openai_api_key', '');
    }

    /** Calls the model and returns decoded JSON. SLICKIFY_FAKE_AI (tests) returns canned JSON instead. */
    private static function ask(array $prompt): array
    {
        if ($fake = getenv('SLICKIFY_FAKE_AI')) {
            return json_decode($fake, true) ?: [];
        }
        $ch = curl_init('https://api.openai.com/v1/chat/completions');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 60,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Authorization: Bearer ' . self::key()],
            CURLOPT_POSTFIELDS     => json_encode([
                'model'           => (string) config('ai.model', 'gpt-5.6-luna'),
                'response_format' => ['type' => 'json_object'],
                'messages'        => [
                    ['role' => 'system', 'content' => $prompt['system']],
                    ['role' => 'user', 'content' => $prompt['user']],
                ],
            ]),
        ]);
        $body = (string) curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($status !== 200) {
            $msg = "Follow-up generation failed (HTTP $status): " . substr($body, 0, 300);
            throw $status >= 400 && $status < 500 && $status !== 429 ? new PermanentJobFailure($msg) : new RuntimeException($msg);
        }
        $content = json_decode($body, true)['choices'][0]['message']['content'] ?? '';
        return json_decode((string) $content, true) ?: [];
    }
}
