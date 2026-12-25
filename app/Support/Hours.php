<?php

namespace App\Support;

/** One-hour slots, stored as a JSON list of start hours (0-23). Older rows hold them as strings. */
class Hours
{
    /** @return list<int> */
    public static function list(?string $json): array
    {
        $hours = array_filter((array) json_decode($json ?? '[]', true), 'is_numeric');
        $hours = array_unique(array_map('intval', $hours));
        sort($hours);

        return $hours;
    }

    /** Joins neighbouring slots: [8, 9, 14] reads "08:00–10:00, 14:00–15:00". */
    public static function label(?string $json): string
    {
        $hours = self::list($json);
        if (count($hours) === 24) {
            return 'all day';
        }

        $ranges = [];
        foreach ($hours as $hour) {
            $last = array_key_last($ranges);
            if ($last !== null && $ranges[$last][1] === $hour) {
                $ranges[$last][1]++;
            } else {
                $ranges[] = [$hour, $hour + 1];
            }
        }

        return implode(', ', array_map(
            fn ($range) => sprintf('%02d:00–%02d:00', $range[0], $range[1] % 24),
            $ranges
        ));
    }
}
