<?php
declare(strict_types=1);

/**
 * Badges for storytellers (and a few for family members), plus the day streak and personal best.
 *
 * Badges are worked out from what's in the database, so check() can run any time: after a save,
 * and once a day from cron. Once earned, a badge is never taken away. Streaks never scold:
 * a missed day quietly starts the count again, and the personal best never goes down.
 */
final class Achievements
{
    /** code => [name, how to earn, category, icon] */
    public const BADGES = [
        'first_words'      => ['First Words', 'Answer your first question', 'start', 'book'],
        'acquainted'       => ['Getting Acquainted', 'Answer all the getting-to-know-you questions', 'start', 'hand'],
        'own_voice'        => ['In Your Own Voice', 'Record your first voice answer', 'start', 'mic'],
        'picture_this'     => ['Picture This', 'Add your first photo to a story', 'start', 'photo'],
        'off_the_cuff'     => ['Off the Cuff', 'Tell your first story without a question', 'start', 'pen'],
        'pull_up_chair'    => ['Pull Up a Chair', 'Share your stories with a family member', 'start', 'chair'],
        'stories_10'       => ['Getting Warmed Up', 'Tell 10 stories', 'stories', 'flame'],
        'stories_25'       => ['Storyteller', 'Tell 25 stories', 'stories', 'flame'],
        'stories_50'       => ['Spinning Yarns', 'Tell 50 stories', 'stories', 'flame'],
        'stories_100'      => ['A Century of Stories', 'Tell 100 stories', 'stories', 'shelf'],
        'stories_250'      => ['Living Library', 'Tell 250 stories', 'stories', 'shelf'],
        'stories_365'      => ['A Year of Stories', 'Tell 365 stories', 'stories', 'calendar'],
        'words_1000'       => ['First Thousand', 'Write or record 1,000 words in total', 'words', 'quill'],
        'words_10000'      => ['Short Story', 'Reach 10,000 words', 'words', 'quill'],
        'words_25000'      => ['Novella', 'Reach 25,000 words', 'words', 'book'],
        'words_50000'      => ['Book Length', 'Reach 50,000 words, about a full book', 'words', 'book'],
        'good_rhythm'      => ['Good Rhythm', 'Answer on 3 different days in one week', 'habits', 'calendar'],
        'weeks_4'          => ['Steady Hand', 'Answer at least once a week for 4 weeks in a row', 'habits', 'calendar'],
        'weeks_12'         => ['Season of Stories', 'Answer at least once a week for 12 weeks in a row', 'habits', 'leaf'],
        'weeks_52'         => ['Year-Round', 'Answer at least once a week for 52 weeks in a row', 'habits', 'leaf'],
        'welcome_back'     => ['Welcome Back', 'Answer again after a break of 30 days or more', 'habits', 'door'],
        'ch_early_childhood' => ['Little Ones', 'Fill the Early childhood chapter', 'chapters', 'patch'],
        'ch_childhood'     => ['Schoolyard', 'Fill the Childhood chapter', 'chapters', 'patch'],
        'ch_teens'         => ['Coming of Age', 'Fill the Teen years chapter', 'chapters', 'patch'],
        'ch_young_adult'   => ['Out on My Own', 'Fill the Your twenties chapter', 'chapters', 'patch'],
        'ch_building'      => ['Putting Down Roots', 'Fill the Building years chapter', 'chapters', 'patch'],
        'ch_middle'        => ['The Middle Miles', 'Fill the Middle years chapter', 'chapters', 'patch'],
        'ch_later'         => ['The Long View', 'Fill the Later life chapter', 'chapters', 'patch'],
        'every_chapter'    => ['Every Chapter Started', "Answer at least one question in every chapter you've lived", 'chapters', 'map'],
        'life_complete'    => ['Life Story Complete', "Fill every chapter you've lived", 'chapters', 'quilt'],
        'deep_dive'        => ['Deep Dive', 'Tell a story of 500 words or more', 'depth', 'quill'],
        'tell_me_more'     => ['Tell Me More', 'Answer your first follow-up question', 'depth', 'ear'],
        'curious_minds'    => ['Curious Minds', 'Answer 10 follow-up questions', 'depth', 'ear'],
        'hat_trick'        => ['Hat Trick', 'Answer all three questions from one day', 'depth', 'star'],
        'time_traveller'   => ['Time Traveller', 'Tell stories from 5 different chapters of your life', 'depth', 'clock'],
        'by_request'       => ['By Request', 'Answer a question a family member asked', 'family', 'heart'],
        'listening'        => ["Someone's Listening", 'Get your first comment or heart from family', 'family', 'heart'],
        'fan_club'         => ['Fan Club', 'Get 25 hearts from family', 'family', 'heart'],
        'shared_memory'    => ['Shared Memory', 'A family member adds a story about you', 'family', 'photo'],
        'holiday'          => ['Holiday Memories', 'Tell a story in December', 'occasions', 'gift'],
        'one_year'         => ['One Year with Slickify', 'One year since your first story', 'occasions', 'star'],
        'ready_print'      => ['Ready for Print', 'Your book draft reaches about 100 pages', 'book', 'book'],
    ];

    /** Badges family members earn for helping. */
    public const FAMILY_BADGES = [
        'cheerleader'     => ['Cheerleader', "Leave 10 comments on a storyteller's stories", 'helpers', 'heart'],
        'question_master' => ['Question Master', 'Suggest 5 questions that get answered', 'helpers', 'star'],
        'keeper'          => ['Keeper of Stories', 'Add 5 stories about a storyteller', 'helpers', 'key'],
    ];

    public const CATEGORIES = [
        'start' => 'Getting started', 'stories' => 'Stories told', 'words' => 'Words', 'habits' => 'Steady habits',
        'chapters' => 'Chapters', 'depth' => 'Depth and variety', 'family' => 'Family', 'occasions' => 'Special occasions',
        'book' => 'Your book', 'helpers' => 'For helping',
    ];

    private const STREAK_MILESTONES = [3, 7, 14, 30, 50, 100, 365];
    private const WORDS_PER_PAGE = 300;

    // ---------- Storyteller badges ----------

    /** Work out badges and the streak. Returns the codes newly earned. */
    public static function check(int $stId): array
    {
        $st = one('SELECT * FROM storytellers WHERE id = ?', [$stId]);
        if (!$st) {
            return [];
        }
        $own = all(
            "SELECT a.id, a.question_id, a.send_id, a.text_raw, a.audio_path, a.created_at, q.type AS qtype
             FROM answers a LEFT JOIN questions q ON q.id = a.question_id
             WHERE a.storyteller_id = ? AND a.added_by IS NULL ORDER BY a.created_at",
            [$stId]
        );
        $earned = [];
        $n = count($own);
        $words = 0;
        $longest = 0;
        foreach ($own as $a) {
            $w = self::words((string) $a['text_raw']);
            $words += $w;
            $longest = max($longest, $w);
        }
        $earned['first_words'] = $n >= 1;
        foreach ([10, 25, 50, 100, 250, 365] as $k) {
            $earned["stories_$k"] = $n >= $k;
        }
        foreach ([1000, 10000, 25000, 50000] as $k) {
            $earned["words_$k"] = $words >= $k;
        }
        $earned['ready_print'] = $words / self::WORDS_PER_PAGE >= 100;
        $earned['deep_dive'] = $longest >= 500;
        $earned['own_voice'] = (bool) array_filter($own, fn ($a) => $a['audio_path']);
        $earned['off_the_cuff'] = (bool) array_filter($own, fn ($a) => $a['question_id'] === null);
        $followups = count(array_filter($own, fn ($a) => $a['qtype'] === 'followup'));
        $earned['tell_me_more'] = $followups >= 1;
        $earned['curious_minds'] = $followups >= 10;
        $earned['by_request'] = (bool) array_filter($own, fn ($a) => $a['qtype'] === 'family');
        $earned['holiday'] = (bool) array_filter($own, fn ($a) => self::local($a['created_at'], $st)->format('n') === '12');
        $earned['one_year'] = $n > 0 && strtotime($own[0]['created_at'] . ' UTC') <= time() - 365 * 86400;
        $earned['picture_this'] = (bool) one(
            "SELECT m.id FROM media m JOIN answers a ON a.id = m.answer_id WHERE a.storyteller_id = ? AND m.kind = 'image' LIMIT 1",
            [$stId]
        );
        $earned['shared_memory'] = (bool) one('SELECT id FROM answers WHERE storyteller_id = ? AND added_by IS NOT NULL LIMIT 1', [$stId]);
        $hearts = (int) one("SELECT COUNT(*) c FROM reactions r JOIN answers a ON a.id = r.answer_id WHERE a.storyteller_id = ? AND r.kind = 'heart'", [$stId])['c'];
        $anyReaction = (bool) one(
            'SELECT r.id FROM reactions r JOIN answers a ON a.id = r.answer_id WHERE a.storyteller_id = ? AND (? IS NULL OR r.user_id <> ?) LIMIT 1',
            [$stId, $st['user_id'], $st['user_id']]
        );
        $earned['listening'] = $anyReaction;
        $earned['fan_club'] = $hearts >= 25;
        $earned['pull_up_chair'] = (bool) one(
            'SELECT u.id FROM users u WHERE u.account_id = ? AND (? IS NULL OR u.id <> ?) LIMIT 1',
            [$st['account_id'], $st['user_id'], $st['user_id']]
        );

        // Getting acquainted: every getting-to-know-you fact that applies is known.
        $facts = Facts::forStoryteller($stId);
        $age = Eras::age((int) $st['birth_year']);
        $need = ['children', 'partner', 'siblings'];
        if ($age >= 40 && ($facts['children']['answer'] ?? null) === 'yes') {
            $need[] = 'grandchildren';
        }
        $earned['acquainted'] = !array_diff($need, array_keys($facts));

        // Chapters.
        $coverage = Coverage::byEra($stId);
        $lived = array_values(array_filter(Eras::eligible((int) $st['birth_year']), fn ($e) => $e !== 'whole_life'));
        foreach ($lived as $era) {
            $earned["ch_$era"] = ($coverage[$era] ?? 0) >= Eras::TARGET;
        }
        $earned['every_chapter'] = $lived && !array_filter($lived, fn ($e) => ($coverage[$e] ?? 0) < 1);
        $earned['life_complete'] = $lived && !array_filter($lived, fn ($e) => ($coverage[$e] ?? 0) < Eras::TARGET);
        $earned['time_traveller'] = count(array_filter($lived, fn ($e) => ($coverage[$e] ?? 0) >= 1)) >= 5;

        // Hat trick: every question in one send answered.
        $earned['hat_trick'] = (bool) one(
            'SELECT s.id FROM sends s
             JOIN send_questions sq ON sq.send_id = s.id
             LEFT JOIN answers a ON a.send_id = s.id AND a.question_id = sq.question_id AND a.added_by IS NULL
             WHERE s.storyteller_id = ? GROUP BY s.id
             HAVING COUNT(DISTINCT sq.question_id) >= 3 AND COUNT(DISTINCT a.question_id) = COUNT(DISTINCT sq.question_id) LIMIT 1',
            [$stId]
        );

        // Habits, by local day and week.
        $days = array_values(array_unique(array_map(fn ($a) => self::local($a['created_at'], $st)->format('Y-m-d'), $own)));
        $weeks = [];
        foreach ($days as $d) {
            $weeks[(new DateTimeImmutable($d))->format('o-W')][] = $d;
        }
        $earned['good_rhythm'] = (bool) array_filter($weeks, fn ($ds) => count($ds) >= 3);
        $bestWeeks = self::longestRun(array_keys($weeks), 'week');
        $earned['weeks_4'] = $bestWeeks >= 4;
        $earned['weeks_12'] = $bestWeeks >= 12;
        $earned['weeks_52'] = $bestWeeks >= 52;
        $earned['welcome_back'] = false;
        for ($i = 1; $i < count($days); $i++) {
            if ((strtotime($days[$i]) - strtotime($days[$i - 1])) / 86400 >= 30) {
                $earned['welcome_back'] = true;
                break;
            }
        }

        $new = [];
        foreach ($earned as $code => $yes) {
            if ($yes && isset(self::BADGES[$code])
                && q('INSERT IGNORE INTO achievements (storyteller_id, code, earned_at) VALUES (?, ?, ?)', [$stId, $code, now()])->rowCount()) {
                $new[] = $code;
            }
        }
        self::updateStreak($st, $days);
        return $new;
    }

    /** Badges family members earn. Returns codes newly earned. */
    public static function checkUser(int $userId): array
    {
        $earned = [
            'cheerleader'     => (int) one("SELECT COUNT(*) c FROM reactions WHERE user_id = ? AND kind = 'comment'", [$userId])['c'] >= 10,
            'keeper'          => (int) one('SELECT COUNT(*) c FROM answers WHERE added_by = ?', [$userId])['c'] >= 5,
            'question_master' => (int) one(
                "SELECT COUNT(DISTINCT q.id) c FROM questions q JOIN answers a ON a.question_id = q.id WHERE q.submitted_by = ? AND q.type = 'family'",
                [$userId]
            )['c'] >= 5,
        ];
        $new = [];
        foreach ($earned as $code => $yes) {
            if ($yes && q('INSERT IGNORE INTO achievements (user_id, code, earned_at) VALUES (?, ?, ?)', [$userId, $code, now()])->rowCount()) {
                $new[] = $code;
            }
        }
        return $new;
    }

    /** Once a day from cron: catch anything missed, such as One Year with Slickify. */
    public static function runDaily(): int
    {
        $n = 0;
        foreach (all('SELECT id FROM storytellers') as $r) {
            $n += count(self::check((int) $r['id']));
        }
        foreach (all('SELECT id FROM users') as $r) {
            $n += count(self::checkUser((int) $r['id']));
        }
        return $n;
    }

    // ---------- Streaks ----------

    /**
     * Current streak and personal best.
     * Daily schedules count days in a row; other schedules count answered emails in a row.
     * @return array{current:int, best:int, unit:string}
     */
    public static function streak(array $st): array
    {
        $daily = ($st['frequency'] ?? 'daily') === 'daily';
        return [
            'current' => $daily ? self::dayStreak($st) : self::sendStreak((int) $st['id']),
            'best'    => (int) ($st['best_streak'] ?? 0),
            'unit'    => $daily ? 'days' : 'emails',
        ];
    }

    /** Called after each save. Stores the best and, at milestones, a note to show. */
    private static function updateStreak(array $st, array $days): void
    {
        $s = self::streak($st);
        $old = (int) ($st['best_streak'] ?? 0);
        // The best as it stood when this streak began, so "new personal best" is said once per streak.
        $before = $s['current'] <= 1 ? $old : (int) ($st['best_before'] ?? 0);
        $note = null;
        $unit = $s['unit'];
        $what = $unit === 'days' ? "You've told a story {$s['current']} days in a row!" : "You've answered {$s['current']} emails in a row!";
        if ($before >= 3 && $s['current'] === $before + 1) {
            $note = "That's a new personal best: {$s['current']} $unit in a row!";
        } elseif (in_array($s['current'], self::STREAK_MILESTONES, true)) {
            $note = $s['current'] === 7 && $unit === 'days' ? 'A whole week of stories in a row!' : $what;
        }
        $sets = ['best_streak = ?' => max($old, $s['current']), 'best_before = ?' => $before];
        if ($note !== null && (int) ($st['streak_noted'] ?? 0) !== $s['current']) {
            $sets['streak_note = ?'] = $note;
            $sets['streak_noted = ?'] = $s['current'];
        } elseif ($s['current'] <= 1) {
            $sets['streak_noted = ?'] = 0;
        }
        q('UPDATE storytellers SET ' . implode(', ', array_keys($sets)) . ' WHERE id = ?', [...array_values($sets), $st['id']]);
    }

    private static function dayStreak(array $st): int
    {
        $rows = all('SELECT created_at FROM answers WHERE storyteller_id = ? AND added_by IS NULL ORDER BY created_at DESC LIMIT 800', [$st['id']]);
        $days = array_unique(array_map(fn ($r) => self::local($r['created_at'], $st)->format('Y-m-d'), $rows));
        $today = self::local(now(), $st);
        $cursor = $today;
        if (!in_array($cursor->format('Y-m-d'), $days, true)) {
            $cursor = $cursor->modify('-1 day'); // today isn't over yet
        }
        $n = 0;
        while (in_array($cursor->format('Y-m-d'), $days, true)) {
            $n++;
            $cursor = $cursor->modify('-1 day');
        }
        return $n;
    }

    private static function sendStreak(int $stId): int
    {
        $sends = all(
            'SELECT s.id, (SELECT COUNT(*) FROM answers a WHERE a.send_id = s.id AND a.added_by IS NULL) AS answered
             FROM sends s WHERE s.storyteller_id = ? AND s.emailed = 1 ORDER BY s.sent_at DESC, s.id DESC LIMIT 400',
            [$stId]
        );
        $n = 0;
        foreach ($sends as $i => $s) {
            if ((int) $s['answered'] > 0) {
                $n++;
            } elseif ($i > 0) {
                break; // the newest send may still be waiting for an answer
            }
        }
        return $n;
    }

    /** The streak note once, for a page message or the next email. */
    public static function takeNote(int $stId): ?string
    {
        $r = one('SELECT streak_note FROM storytellers WHERE id = ?', [$stId]);
        if (!$r || !$r['streak_note']) {
            return null;
        }
        q('UPDATE storytellers SET streak_note = NULL WHERE id = ?', [$stId]);
        return $r['streak_note'];
    }

    /**
     * What to celebrate after a save or in the next email: new badges and any streak note.
     * Marks them as said, so each is celebrated once.
     */
    public static function celebration(int $stId): ?string
    {
        $codes = self::takeUnannounced($stId);
        $note = self::takeNote($stId);
        $parts = [];
        if ($codes) {
            $names = array_map([self::class, 'name'], $codes);
            $parts[] = count($names) === 1
                ? "You earned a new badge: {$names[0]}."
                : 'You earned ' . count($names) . ' new badges: ' . implode(', ', $names) . '.';
        }
        if ($note) {
            $parts[] = $note;
        }
        return $parts ? implode(' ', $parts) : null;
    }

    // ---------- Reading ----------

    /** @return array<string, string> code => earned_at */
    public static function earned(int $stId): array
    {
        $out = [];
        foreach (all('SELECT code, earned_at FROM achievements WHERE storyteller_id = ? ORDER BY earned_at, id', [$stId]) as $r) {
            $out[$r['code']] = $r['earned_at'];
        }
        return $out;
    }

    public static function earnedByUser(int $userId): array
    {
        $out = [];
        foreach (all('SELECT code, earned_at FROM achievements WHERE user_id = ? ORDER BY earned_at, id', [$userId]) as $r) {
            $out[$r['code']] = $r['earned_at'];
        }
        return $out;
    }

    /** Badges not yet mentioned in an email, marked as mentioned. */
    public static function takeUnannounced(int $stId): array
    {
        $codes = array_column(all('SELECT code FROM achievements WHERE storyteller_id = ? AND announced = 0 ORDER BY id', [$stId]), 'code');
        q('UPDATE achievements SET announced = 1 WHERE storyteller_id = ? AND announced = 0', [$stId]);
        return array_values(array_filter($codes, fn ($c) => isset(self::BADGES[$c])));
    }

    /** Badges a storyteller earned since a time, for the family digest. */
    public static function since(int $stId, string $since): array
    {
        return array_column(all('SELECT code FROM achievements WHERE storyteller_id = ? AND earned_at > ? ORDER BY id', [$stId, $since]), 'code');
    }

    /** Badges that apply to this storyteller (chapters they haven't lived are left out). */
    public static function catalogueFor(array $st): array
    {
        $lived = Eras::eligible((int) $st['birth_year']);
        return array_filter(self::BADGES, fn ($b, $code) => !str_starts_with($code, 'ch_') || in_array(substr($code, 3), $lived, true), ARRAY_FILTER_USE_BOTH);
    }

    public static function name(string $code): string
    {
        return (self::BADGES[$code] ?? self::FAMILY_BADGES[$code] ?? [$code])[0];
    }

    // ---------- Helpers ----------

    /** Words the storyteller has written or said, across all their stories. */
    public static function totalWords(int $stId): int
    {
        $n = 0;
        foreach (all('SELECT text_raw FROM answers WHERE storyteller_id = ?', [$stId]) as $r) {
            $n += self::words((string) $r['text_raw']);
        }
        return $n;
    }

    /** "You've told a story 5 days in a row..." or null when there's nothing to say. */
    public static function streakMessage(array $st): ?string
    {
        $s = self::streak($st);
        $best = max($s['best'], $s['current']);
        $unit = $s['unit'] === 'days' ? 'days' : 'emails';
        $did = $s['unit'] === 'days' ? "You've told a story" : "You've answered";
        if ($s['current'] >= 2 && $s['current'] >= $best) {
            return "$did {$s['current']} $unit in a row. That's your best yet, keep it going!";
        }
        if ($s['current'] >= 2) {
            return "$did {$s['current']} $unit in a row, and your personal best is $best. Keep up the great work!";
        }
        if ($s['current'] === 1) {
            return $s['unit'] === 'days' ? 'Lovely to hear from you. Share again tomorrow to start a streak!' : 'Lovely to hear from you. Answer the next email to start a streak!';
        }
        if ($best >= 2) {
            return "Welcome back! Your personal best is $best $unit in a row.";
        }
        return null;
    }

    private static function words(string $text): int
    {
        $text = trim((string) preg_replace(Protect::MARKER, 'x', $text));
        return $text === '' ? 0 : count(preg_split('/\s+/u', $text));
    }

    private static function local(string $utc, array $st): DateTimeImmutable
    {
        try {
            $tz = new DateTimeZone((string) $st['timezone']);
        } catch (Throwable) {
            $tz = new DateTimeZone((string) config('default_timezone', 'UTC'));
        }
        return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone($tz);
    }

    /** Longest run of consecutive ISO weeks ("2026-07") in a sorted list. */
    private static function longestRun(array $weeks, string $unit): int
    {
        $best = 0;
        $run = 0;
        $prev = null;
        foreach ($weeks as $w) {
            [$y, $n] = array_map('intval', explode('-', $w));
            $monday = (new DateTimeImmutable())->setISODate($y, $n);
            $run = $prev && $monday->modify('-7 days')->format('o-W') === $prev->format('o-W') ? $run + 1 : 1;
            $best = max($best, $run);
            $prev = $monday;
        }
        return $best;
    }
}
