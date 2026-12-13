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
            'SELECT q.era, COUNT(*) c FROM answers a JOIN questions q ON q.id = a.question_id
             WHERE a.storyteller_id = ? GROUP BY q.era',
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

    public static function overall(array $st): int
    {
        $rows = self::report($st);
        return $rows ? (int) round(array_sum(array_column($rows, 'percent')) / count($rows)) : 0;
    }
}
