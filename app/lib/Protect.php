<?php
declare(strict_types=1);

/**
 * Protected details: words a storyteller marks as private inside a story.
 * The words are stored encrypted in protected_details, and the story keeps a marker like [[private:12]].
 * - "only_me": shown to the storyteller only.
 * - "family": shown to the storyteller and to family with access, inside the app.
 * Either way they never go to the AI, into emails, or into the book as readable text,
 * except a "family" detail in the family's own book draft view.
 */
final class Protect
{
    public const MARKER = '/\[\[private:(\d+)\]\]/';
    private const FIELDS = ['text_raw', 'text_original', 'ai_polished', 'ai_enhanced'];

    /** Number of details auto-protected by the last autoMask() call (for page messages). */
    public static int $lastMasked = 0;

    public static function add(array $answer, string $words, string $visibility = 'only_me'): ?int
    {
        $words = trim($words);
        if ($words === '' || mb_strlen($words) > 500) {
            return null;
        }
        $answer = one('SELECT * FROM answers WHERE id = ?', [$answer['id']]); // fresh, decrypted
        $found = false;
        foreach (self::FIELDS as $f) {
            if ($answer[$f] !== null && str_contains($answer[$f], $words)) {
                $found = true;
            }
        }
        if (!$found) {
            return null;
        }
        $id = insert('protected_details', [
            'answer_id'      => $answer['id'],
            'storyteller_id' => $answer['storyteller_id'],
            'value'          => enc($words),
            'visibility'     => $visibility === 'family' ? 'family' : 'only_me',
        ]);
        self::rewrite($answer, fn (string $t) => str_replace($words, "[[private:$id]]", $t));
        return $id;
    }

    public static function remove(array $detail): void
    {
        $answer = one('SELECT * FROM answers WHERE id = ?', [$detail['answer_id']]);
        if ($answer) {
            self::rewrite($answer, fn (string $t) => str_replace("[[private:{$detail['id']}]]", (string) $detail['value'], $t));
        }
        q('DELETE FROM protected_details WHERE id = ?', [$detail['id']]);
    }

    public static function setVisibility(array $detail, string $visibility): void
    {
        q('UPDATE protected_details SET visibility = ? WHERE id = ?', [$visibility === 'family' ? 'family' : 'only_me', $detail['id']]);
    }

    private static function rewrite(array $answer, callable $fn): void
    {
        $sets = [];
        $vals = [];
        foreach (self::FIELDS as $f) {
            if ($answer[$f] !== null && $answer[$f] !== '') {
                $new = $fn($answer[$f]);
                if ($new !== $answer[$f]) {
                    $sets[] = "$f = ?";
                    $vals[] = enc($new);
                }
            }
        }
        if ($sets) {
            q('UPDATE answers SET ' . implode(', ', $sets) . ' WHERE id = ?', [...$vals, $answer['id']]);
        }
    }

    /** Hide card numbers and Canadian SINs automatically. Returns how many were protected. */
    public static function autoMask(int $answerId): int
    {
        self::$lastMasked = 0;
        $a = one('SELECT * FROM answers WHERE id = ?', [$answerId]);
        if (!$a || !$a['text_raw']) {
            return 0;
        }
        preg_match_all('/(?<![\d-])\d(?:[ -]?\d){8,18}(?![\d-])/', $a['text_raw'], $m);
        $count = 0;
        foreach (array_unique($m[0]) as $candidate) {
            $digits = preg_replace('/\D/', '', $candidate);
            $len = strlen($digits);
            $sin = $len === 9 && !in_array($digits[0], ['0', '8'], true) && self::luhn($digits);
            $card = $len >= 13 && $len <= 19 && self::luhn($digits);
            if (($sin || $card) && self::add($a, $candidate, 'only_me')) {
                $count++;
            }
        }
        return self::$lastMasked = $count;
    }

    private static function luhn(string $digits): bool
    {
        $sum = 0;
        $alt = false;
        for ($i = strlen($digits) - 1; $i >= 0; $i--) {
            $n = (int) $digits[$i];
            if ($alt) {
                $n *= 2;
                if ($n > 9) {
                    $n -= 9;
                }
            }
            $sum += $n;
            $alt = !$alt;
        }
        return $sum % 10 === 0;
    }

    /** Protected details referenced in a text, by id. */
    private static function detailsFor(string $text): array
    {
        if (!preg_match_all(self::MARKER, $text, $m)) {
            return [];
        }
        $ids = implode(',', array_map('intval', array_unique($m[1])));
        $out = [];
        foreach (all("SELECT * FROM protected_details WHERE id IN ($ids)") as $d) {
            $out[(int) $d['id']] = $d;
        }
        return $out;
    }

    /**
     * Story text as safe HTML.
     * $mode: 'teller' (shows everything, highlighted), 'family' (shows family-visible details), 'hidden' (shows none).
     */
    public static function html(?string $text, string $mode): string
    {
        $text = (string) $text;
        $details = self::detailsFor($text);
        $html = nl2br(e($text));
        return preg_replace_callback(self::MARKER, function ($m) use ($details, $mode) {
            $d = $details[(int) $m[1]] ?? null;
            $lock = '<svg class="lock" width="12" height="12" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M7 10V7a5 5 0 0 1 10 0v3h1a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1V11a1 1 0 0 1 1-1h1zm2 0h6V7a3 3 0 0 0-6 0v3z"/></svg>';
            if ($d && ($mode === 'teller' || ($mode === 'family' && $d['visibility'] === 'family'))) {
                $who = $d['visibility'] === 'family' ? 'Protected: you and family can see this' : 'Protected: only you can see this';
                return '<span class="protected" title="' . ($mode === 'teller' ? $who : 'Protected detail') . '">' . $lock . e($d['value']) . '</span>';
            }
            return '<span class="private-chip" title="The storyteller has kept this private">' . $lock . 'private detail</span>';
        }, $html) ?? $html;
    }

    /** Plain text with every protected detail hidden (emails). */
    public static function plain(?string $text): string
    {
        return (string) preg_replace(self::MARKER, '[private detail]', (string) $text);
    }
}
