<?php
declare(strict_types=1);

/** How much of each era has been told. Drives the progress bars and the era weighting. */
final class Coverage
{
    /** era => answer count */
    public static function byEra(int $stId): array
    {
        $out = [];
        foreach (all(
            'SELECT COALESCE(q.era, a.era) AS era, COUNT(*) c FROM answers a LEFT JOIN questions q ON q.id = a.question_id
             WHERE a.storyteller_id = ? AND COALESCE(q.era, a.era) IS NOT NULL GROUP BY COALESCE(q.era, a.era)',
            [$stId]
        ) as $r) {
            $out[$r['era']] = (int) $r['c'];
        }
        return $out;
    }

    /** Rows for display: era, label, years, count, percent. */
    public static function report(array $st): array
    {
        $counts = self::byEra((int) $st['id']);
        $rows = [];
        foreach (Eras::eligible((int) $st['birth_year']) as $era) {
            $c = $counts[$era] ?? 0;
            $rows[] = [
                'era'     => $era,
                'label'   => Eras::label($era),
                'years'   => Eras::years($era, (int) $st['birth_year']),
                'count'   => $c,
                'percent' => (int) min(100, round($c / Eras::TARGET * 100)),
            ];
        }
        return $rows;
    }

    /** What to show instead of a percentage: stories told and pages of the book so far. */
    public static function summary(array $st): array
    {
        $stories = (int) one('SELECT COUNT(*) c FROM answers WHERE storyteller_id = ?', [$st['id']])['c'];
        $pages = (int) round(Achievements::totalWords((int) $st['id']) / 300);
        return ['stories' => $stories, 'pages' => $pages, 'text' => self::summaryText($stories, $pages)];
    }

    public static function summaryText(int $stories, int $pages): string
    {
        $s = $stories . ' ' . ($stories === 1 ? 'story' : 'stories');
        if ($pages >= 1) {
            $s .= ' · about ' . $pages . ' ' . ($pages === 1 ? 'page' : 'pages') . ' of the book so far';
        }
        return $s;
    }

    public static function overall(array $st): int
    {
        $rows = self::report($st);
        return $rows ? (int) round(array_sum(array_column($rows, 'percent')) / count($rows)) : 0;
    }
}
