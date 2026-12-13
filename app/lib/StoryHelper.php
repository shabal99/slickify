<?php
declare(strict_types=1);

/**
 * "Help me write this up": two optional versions of a story the storyteller can choose from.
 * - polished: the same words, tidied (spelling, punctuation, paragraphs, filler words).
 * - enhanced: short or point-form answers turned into full sentences, using only what they said.
 * Nothing is ever applied automatically. The original is always kept.
 */
final class StoryHelper
{
    public static function generate(array $answer, ?string $question): array
    {
        $text = trim((string) $answer['text_original'] ?: (string) $answer['text_raw']);
        if ($text === '') {
            return [];
        }
        $system = "You help an older person write up a story from their own life, in their own voice. You return two versions of what they wrote.\n"
            . "\"polished\": keep their words and the order they said them. Only fix spelling, punctuation and capitals, split into paragraphs, "
            . "and remove filler such as um, uh, you know, like, and repeated false starts. Do not reword, summarize or add anything.\n"
            . "\"enhanced\": if the answer is short, in point form or in fragments, turn it into flowing first-person sentences that read like a "
            . "story told aloud. You may join ideas, add small linking words, and put things in a sensible order. You must NOT add any fact, name, "
            . "place, date, number, event, feeling, opinion or detail that they did not state. No invented colour or scenery. If their answer is "
            . "already well written, the enhanced version should be only slightly smoother than the polished one.\n"
            . "Both versions: first person, as the storyteller. Keep their tone, humour and quirks. Use Canadian spelling. Do not use em dashes. "
            . "The text may contain markers like [[private:12]]. Each stands for a private detail. Keep every marker exactly as written, "
            . "in the right place, in both versions. Never guess what it hides. "
            . "Do not include the question. Reply with JSON only: {\"polished\":\"...\",\"enhanced\":\"...\"}";
        $user = ($question ? "The question they were answering: $question\n\n" : "They told this story without a question.\n\n")
            . "What they wrote or said:\n\"\"\"\n" . mb_substr($text, 0, 12000) . "\n\"\"\"";

        $json = Ai::json($system, $user, 'SLICKIFY_FAKE_AI_HELP', 90);
        $clean = fn ($s) => trim(preg_replace(['/\s*—\s*/u', '/\s*–\s*/u'], [', ', ' - '], (string) $s));
        $polished = $clean($json['polished'] ?? '');
        $enhanced = $clean($json['enhanced'] ?? '');
        if ($polished === '' && $enhanced === '') {
            throw new RuntimeException('The AI returned nothing usable');
        }
        q('UPDATE answers SET ai_polished = ?, ai_enhanced = ?, ai_at = ? WHERE id = ?', [enc($polished ?: null), enc($enhanced ?: null), now(), $answer['id']]);
        return ['polished' => $polished, 'enhanced' => $enhanced];
    }

    /** Use one version. 'original' switches back to exactly what they first wrote. */
    public static function choose(array $answer, string $which): bool
    {
        $original = $answer['text_original'] ?? $answer['text_raw'];
        $text = match ($which) {
            'polished' => $answer['ai_polished'],
            'enhanced' => $answer['ai_enhanced'],
            'original' => $original,
            default    => null,
        };
        if ($text === null || $text === '') {
            return false;
        }
        q(
            'UPDATE answers SET text_original = COALESCE(text_original, text_raw), text_raw = ?, version_used = ?, edited_at = ? WHERE id = ?',
            [enc($text), $which, now(), $answer['id']]
        );
        return true;
    }
}
