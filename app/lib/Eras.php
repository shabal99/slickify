<?php
declare(strict_types=1);

final class Eras
{
    /** key => [label, first age, last age] */
    public const ALL = [
        'early_childhood' => ['Early childhood', 0, 6],
        'childhood'       => ['Childhood', 7, 12],
        'teens'           => ['Teen years', 13, 19],
        'young_adult'     => ['Your twenties', 20, 29],
        'building'        => ['Building years (30 to 44)', 30, 44],
        'middle'          => ['Middle years (45 to 64)', 45, 64],
        'later'           => ['Later life (65+)', 65, 130],
        'whole_life'      => ['Whole life', 0, 130],
    ];

    /** Coverage target: answers per era before it counts as "full". */
    public const TARGET = 30;

    public static function label(string $era): string
    {
        return self::ALL[$era][0] ?? $era;
    }

    /** For sentences: "Today's questions are about your teen years." */
    public static function phrase(string $era): string
    {
        return [
            'early_childhood' => 'your early childhood',
            'childhood'       => 'your childhood',
            'teens'           => 'your teen years',
            'young_adult'     => 'your twenties',
            'building'        => 'your thirties and early forties',
            'middle'          => 'your middle years',
            'later'           => 'life after 65',
            'whole_life'      => 'your life as a whole',
        ][$era] ?? 'your life';
    }

    public static function age(int $birthYear): int
    {
        return (int) gmdate('Y') - $birthYear;
    }

    /** Eras the storyteller has actually lived through (plus whole_life). */
    public static function eligible(int $birthYear): array
    {
        $age = self::age($birthYear);
        $out = [];
        foreach (self::ALL as $key => [, $from]) {
            if ($key === 'whole_life' || $age >= $from) {
                $out[] = $key;
            }
        }
        return $out;
    }

    public static function forAge(int $age): string
    {
        foreach (self::ALL as $key => [, $from, $to]) {
            if ($key !== 'whole_life' && $age >= $from && $age <= $to) {
                return $key;
            }
        }
        return 'later';
    }

    /** Year range for an era, for display ("1958 to 1964"). */
    public static function years(string $era, int $birthYear): string
    {
        if ($era === 'whole_life') {
            return '';
        }
        [, $from, $to] = self::ALL[$era];
        $end = min($birthYear + $to, (int) gmdate('Y'));
        return ($birthYear + $from) . ' to ' . $end;
    }
}
