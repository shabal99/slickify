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
        if (config('ai.followups', true) && (Ai::key() !== '' || getenv('SLICKIFY_FAKE_AI'))) {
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
            $text = trim(preg_replace('/\s*[—–]\s*/u', ', ', (string) ($item['text'] ?? '')));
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
                'prompts'          => self::ideas($item['ideas'] ?? null),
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
            . "closely rephrase an existing question. Markers like [[private:12]] hide private details: never ask about them or guess them. Avoid prying into trauma, health or money unless the story invites it. Use Canadian "
            . "spelling. Do not use em dashes. Only ask about children, grandchildren or a spouse if the story or the family facts show "
            . "they have them, and use their names when you know them. Ask only about things they could remember or would have been told. "
            . "For each question also give 3 short \"ideas\": prompts of under 15 words that help them think of what to say. "
            . "Reply with JSON only: {\"questions\":[{\"text\":\"...\",\"category\":\"story|fact|view\","
            . "\"age\":number or null,\"ideas\":[\"...\",\"...\",\"...\"]}]}. \"age\" is how old they were at the time the follow-up is about, if you can tell.";
        $family = Facts::summary((int) $st['id']);
        $user = "Storyteller: $first, born {$st['birth_year']} (now about $age).\n" . ($family !== '' ? "$family\n" : '')
            . ($a['question'] ? "They were answering: {$a['question']}\n" : "They told this story without a question.\n")
            . "Their story:\n\"\"\"\n" . mb_substr((string) $a['text_raw'], 0, 8000) . "\n\"\"\"\n\n"
            . ($existing ? "Questions already planned, do not repeat these:\n- " . implode("\n- ", array_slice($existing, 0, 40)) . "\n" : '')
            . ($self ? '' : "Write the questions to $first directly.\n");
        return ['system' => $system, 'user' => $user];
    }

    /** Up to three short prompts from the AI, cleaned, as JSON for questions.prompts. */
    private static function ideas(mixed $raw): ?string
    {
        if (!is_array($raw)) {
            return null;
        }
        $ideas = [];
        foreach (array_slice($raw, 0, 3) as $i) {
            $i = trim(preg_replace('/\s*[—–]\s*/u', ', ', (string) $i));
            if ($i !== '' && mb_strlen($i) <= 150) {
                $ideas[] = $i;
            }
        }
        return $ideas ? json_encode($ideas) : null;
    }

    private static function ask(array $prompt): array
    {
        return Ai::json($prompt['system'], $prompt['user']);
    }
}
