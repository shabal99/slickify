<?php
declare(strict_types=1);

/** Turns an emailed reply into answers matched to the send's questions. */
final class ReplyParser
{
    /** Remove quoted history, signatures and phone footers. */
    public static function clean(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $out = [];
        foreach (explode("\n", $text) as $line) {
            $t = trim($line);
            if (preg_match('/^On .{0,200}wrote:\s*$/i', $t)
                || preg_match('/^-{2,}\s*Original Message/i', $t)
                || preg_match('/^_{5,}$/', $t)
                || preg_match('/^From:\s.+/i', $t) && count($out) > 0
                || $t === '--'
            ) {
                break;
            }
            if (str_starts_with($t, '>')) {
                continue;
            }
            if (preg_match('/^Sent from my (iPhone|iPad|Android|Galaxy|mobile)/i', $t)) {
                continue;
            }
            $out[] = rtrim($line);
        }
        return trim(preg_replace("/\n{3,}/", "\n\n", implode("\n", $out)));
    }

    /**
     * Split a cleaned reply across the send's questions.
     * @param array<int,array> $questions position => question row (positions start at 1)
     * @return array<int,array{position:int,text:string,confidence:float}>
     */
    public static function split(string $text, array $questions): array
    {
        $text = trim($text);
        if ($text === '') {
            return [];
        }
        $n = count($questions);
        if ($n === 1) {
            return [['position' => array_key_first($questions), 'text' => $text, 'confidence' => 1.0]];
        }

        // Numbered answers: a line starting with "1." "2)" "#3" "Q2:" "Question 1 -" or a bare number.
        $pattern = '/^[ \t]*(?:q(?:uestion)?[ \t]*)?#?([1-' . $n . '])[ \t]*(?:[\.\):\-]+[ \t]*|$)/im';
        if (preg_match_all($pattern, $text, $m, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
            $parts = [];
            $count = count($m);
            for ($i = 0; $i < $count; $i++) {
                $start = $m[$i][0][1] + strlen($m[$i][0][0]);
                $end = $i + 1 < $count ? $m[$i + 1][0][1] : strlen($text);
                $body = trim(substr($text, $start, $end - $start));
                $pos = (int) $m[$i][1][0];
                if ($body !== '' && isset($questions[$pos])) {
                    $parts[$pos] = isset($parts[$pos])
                        ? ['position' => $pos, 'text' => $parts[$pos]['text'] . "\n\n" . $body, 'confidence' => 1.0]
                        : ['position' => $pos, 'text' => $body, 'confidence' => 1.0];
                }
            }
            $preamble = trim(substr($text, 0, $m[0][0][1]));
            if ($parts && mb_strlen($preamble) > 40) {
                // Real content before the first number: keep it, matched by guess.
                $guess = self::guess($preamble, $questions);
                $parts[] = ['position' => $guess['position'], 'text' => $preamble, 'confidence' => $guess['confidence']];
            }
            if ($parts) {
                return array_values($parts);
            }
        }

        $guess = self::guess($text, $questions);
        return [['position' => $guess['position'], 'text' => $text, 'confidence' => $guess['confidence']]];
    }

    /** Best guess by word overlap with each question. Low confidence gets flagged for the family to fix. */
    private static function guess(string $text, array $questions): array
    {
        $words = self::words($text);
        $scores = [];
        foreach ($questions as $pos => $qq) {
            $scores[$pos] = count(array_intersect_key(self::words($qq['text']), $words));
        }
        arsort($scores);
        $top = array_key_first($scores);
        $values = array_values($scores);
        if ($values[0] > 0 && ($values[1] ?? 0) < $values[0]) {
            return ['position' => $top, 'confidence' => 0.6];
        }
        return ['position' => array_key_first($questions), 'confidence' => 0.2];
    }

    private static function words(string $s): array
    {
        static $stop = ['the','and','you','your','what','when','was','were','that','this','with','for','about','from','tell','have','had','did','how','who','where','which','they','them','there','their','are','but','not','all','any','can','one','its','his','her','our','out','into','still','more','most','like','just','then','than','been','would','could'];
        $out = [];
        foreach (preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($s)) as $w) {
            if (mb_strlen($w) >= 3 && !in_array($w, $stop, true)) {
                $out[rtrim($w, 's')] = true;
            }
        }
        return $out;
    }
}
