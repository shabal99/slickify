<?php
declare(strict_types=1);

/**
 * Chooses the questions for a send.
 *
 * Rules (from the product spec):
 * - All questions in one send come from the same era: one fact, one story, one view.
 * - Eras rotate day to day; an era is not repeated within the last 3 sends.
 * - The pick leans toward eras with the thinnest coverage.
 * - If the storyteller answered 2+ questions from the last send, stay in that era.
 * - Family-suggested questions for this storyteller go first.
 * - Never-sent questions before re-sends; an unanswered question can come back after 30 days.
 */
final class QuestionPicker
{
    private const CATEGORIES = ['fact', 'story', 'view'];
    private const RESEND_AFTER_DAYS = 30;

    /** @return array{era:string, questions:array<int,array>} */
    public static function pick(array $st, string $kind = 'daily', ?string $forceEra = null): array
    {
        $stId = (int) $st['id'];
        $age = Eras::age((int) $st['birth_year']);
        $history = self::history($stId);

        $era = $forceEra ?? self::chooseEra($st, $age, $history);

        $categories = $kind === 'gentle' ? ['fact'] : self::CATEGORIES;
        $questions = [];
        foreach ($categories as $cat) {
            $q = self::pickOne($stId, $age, $era, $cat, $history)
                ?? self::pickOne($stId, $age, 'whole_life', $cat, $history);
            if ($q) {
                $questions[] = $q;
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

        // On a roll: 2+ answers to the last send keeps the same era (if it still has questions).
        if ($recent) {
            $last = $recent[0];
            $count = (int) one('SELECT COUNT(DISTINCT question_id) c FROM answers WHERE send_id = ?', [$last['id']])['c'];
            if ($count >= 2 && in_array($last['era'], $eligible, true) && self::hasAvailable($stId, $age, $last['era'], $history)) {
                return $last['era'];
            }
        }

        // Approved follow-ups and family questions that haven't gone out yet pull their era forward.
        $lastEra = $recent[0]['era'] ?? null;
        foreach (all(
            "SELECT id, era FROM questions WHERE storyteller_id = ? AND approved = 1 AND type IN ('followup','family') ORDER BY id",
            [$stId]
        ) as $pq) {
            if (!isset($history['sent'][(int) $pq['id']]) && $pq['era'] !== $lastEra && in_array($pq['era'], $eligible, true)) {
                return $pq['era'];
            }
        }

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
        return all(
            "SELECT * FROM questions
             WHERE era = ? AND category = ? AND approved = 1
               AND (storyteller_id IS NULL OR storyteller_id = ?)
               AND (min_age IS NULL OR min_age <= ?)",
            [$era, $category, $stId, $age]
        );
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

    private static function pickOne(int $stId, int $age, string $era, string $category, array $history): ?array
    {
        $best = [];
        $bestScore = 0;
        foreach (self::candidates($stId, $age, $era, $category) as $q) {
            $score = self::usable($q, $history);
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
