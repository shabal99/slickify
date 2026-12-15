<?php
declare(strict_types=1);

/**
 * Chooses the questions for a send.
 *
 * Rules (from the product spec):
 * - All questions in one send come from the same era: one fact, one story, one view.
 * - Eras rotate day to day; an era is not repeated within the last 3 sends.
 * - The pick leans toward eras with the thinnest coverage.
 * - Days are deliberately varied: no staying in one era, follow-ups don't pull the era.
 * - At most one family-suggested or follow-up question per send, and it goes first in its category.
 * - Never-sent questions before re-sends; an unanswered question can come back after 30 days.
 */
final class QuestionPicker
{
    private const CATEGORIES = ['fact', 'story', 'view'];
    private const RESEND_AFTER_DAYS = 30;
    /** Foundational questions go out in this order, one per send, until each fact is known. */
    private const FOUNDATION_ORDER = ['children', 'partner', 'siblings', 'grandchildren'];

    /** Life facts of the storyteller being picked for. */
    private static array $facts = [];

    /** @return array{era:string, questions:array<int,array>} */
    public static function pick(array $st, string $kind = 'daily', ?string $forceEra = null): array
    {
        $stId = (int) $st['id'];
        $age = Eras::age((int) $st['birth_year']);
        $history = self::history($stId);
        self::$facts = Facts::forStoryteller($stId);

        $era = $forceEra ?? self::chooseEra($st, $age, $history);

        $categories = $kind === 'gentle' ? ['fact'] : self::CATEGORIES;
        $questions = [];
        $personalUsed = false;
        $foundation = self::foundation($age, $history);
        foreach ($categories as $cat) {
            if ($cat === 'fact' && $foundation) {
                $questions[] = $foundation;
                continue;
            }
            $q = self::pickOne($stId, $age, $era, $cat, $history, !$personalUsed)
                ?? self::pickOne($stId, $age, 'whole_life', $cat, $history, !$personalUsed);
            if ($q) {
                $questions[] = $q;
                $personalUsed = $personalUsed || $q['storyteller_id'] !== null;
            }
        }
        return ['era' => $era, 'questions' => $questions];
    }

    /** Sent/answered history for the storyteller. */
    private static function history(int $stId): array
    {
        $sent = [];
        foreach (all(
            'SELECT sq.question_id, MAX(s.sent_at) AS last_sent
             FROM send_questions sq JOIN sends s ON s.id = sq.send_id
             WHERE s.storyteller_id = ? GROUP BY sq.question_id',
            [$stId]
        ) as $r) {
            $sent[(int) $r['question_id']] = $r['last_sent'];
        }
        $answered = [];
        foreach (all('SELECT DISTINCT question_id FROM answers WHERE storyteller_id = ? AND question_id IS NOT NULL', [$stId]) as $r) {
            $answered[(int) $r['question_id']] = true;
        }
        return ['sent' => $sent, 'answered' => $answered];
    }

    private static function chooseEra(array $st, int $age, array $history): string
    {
        $stId = (int) $st['id'];
        $eligible = Eras::eligible((int) $st['birth_year']);
        $recent = all('SELECT id, era FROM sends WHERE storyteller_id = ? ORDER BY sent_at DESC, id DESC LIMIT 3', [$stId]);

        $recentEras = array_column($recent, 'era');
        $candidates = array_values(array_filter(
            $eligible,
            fn ($e) => !in_array($e, $recentEras, true) && self::hasAvailable($stId, $age, $e, $history)
        ));
        if (!$candidates) {
            $candidates = array_values(array_filter($eligible, fn ($e) => self::hasAvailable($stId, $age, $e, $history)));
        }
        if (!$candidates) {
            return 'whole_life';
        }

        // Thinnest coverage gets the most weight.
        $coverage = Coverage::byEra($stId);
        $weights = [];
        foreach ($candidates as $e) {
            $weights[$e] = 1.0 / (1 + ($coverage[$e] ?? 0));
        }
        return self::weightedRandom($weights);
    }

    private static function weightedRandom(array $weights): string
    {
        $total = array_sum($weights);
        $roll = mt_rand() / mt_getrandmax() * $total;
        foreach ($weights as $key => $w) {
            $roll -= $w;
            if ($roll <= 0) {
                return $key;
            }
        }
        return array_key_last($weights);
    }

    private static function candidates(int $stId, int $age, string $era, string $category): array
    {
        $rows = all(
            "SELECT * FROM questions
             WHERE era = ? AND category = ? AND approved = 1 AND type <> 'foundation'
               AND (storyteller_id IS NULL OR storyteller_id = ?)
               AND (min_age IS NULL OR min_age <= ?)",
            [$era, $category, $stId, $age]
        );
        // Leave out questions about children, grandchildren or a partner until we know they apply.
        return array_values(array_filter($rows, fn ($q) => Facts::allows($q['requires'], self::$facts)));
    }

    /** The next "Getting to know you" question still to ask, if any. */
    private static function foundation(int $age, array $history): ?array
    {
        $rows = [];
        foreach (all("SELECT * FROM questions WHERE type = 'foundation' AND approved = 1 AND storyteller_id IS NULL") as $q) {
            $rows[$q['fact_key']] = $q;
        }
        foreach (self::FOUNDATION_ORDER as $fact) {
            $q = $rows[$fact] ?? null;
            if ($q && Facts::foundationReady($fact, self::$facts, $age) && self::usable($q, $history) > 0) {
                return $q;
            }
        }
        return null;
    }

    private static function usable(array $q, array $history): int
    {
        $id = (int) $q['id'];
        if (isset($history['answered'][$id])) {
            return 0; // answered: never again
        }
        if (!isset($history['sent'][$id])) {
            return $q['storyteller_id'] !== null ? 3 : 2; // family question first, then fresh
        }
        $age = time() - strtotime($history['sent'][$id] . ' UTC');
        return $age > self::RESEND_AFTER_DAYS * 86400 ? 1 : 0;
    }

    private static function pickOne(int $stId, int $age, string $era, string $category, array $history, bool $allowPersonal = true): ?array
    {
        $best = [];
        $bestScore = 0;
        foreach (self::candidates($stId, $age, $era, $category) as $q) {
            $score = !$allowPersonal && $q['storyteller_id'] !== null ? 0 : self::usable($q, $history);
            if ($score > $bestScore) {
                $best = [$q];
                $bestScore = $score;
            } elseif ($score === $bestScore && $score > 0) {
                $best[] = $q;
            }
        }
        return $best ? $best[array_rand($best)] : null;
    }

    private static function hasAvailable(int $stId, int $age, string $era, array $history): bool
    {
        foreach (self::CATEGORIES as $cat) {
            foreach (self::candidates($stId, $age, $era, $cat) as $q) {
                if (self::usable($q, $history) > 0) {
                    return true;
                }
            }
        }
        return false;
    }
}
