<?php

namespace App\Support;

/**
 * Loose comparison of a name as printed in the schedule with an applicant's full name. The
 * schedule often drops middle names or adds a title, so two names are "alike" when their first
 * and last words agree, or when one opens the other. A match is only ever a suggestion: an admin confirms it.
 */
class NameMatcher
{
    private const TITLES = ['د', 'د.', 'م', 'م.', 'ا', 'ا.', 'ا.د', 'ا.د.', 'الدكتور', 'الدكتوره', 'المهندس', 'المهندسه', 'الاستاذ', 'الاستاذه'];

    /** @return list<string> normalised words, without titles, compound first names joined */
    public static function words(?string $name): array
    {
        $normalised = ArabicNameNormaliser::normalise($name);
        // the hamza is written or dropped freely: أحمد/احمد are already one, so are مؤمن/مومن and فائز/فايز
        $normalised = str_replace(['ؤ', 'ئ', 'ء'], ['و', 'ي', ''], $normalised);
        $normalised = preg_replace('/\bعبد\s+/u', 'عبد', $normalised);
        $normalised = preg_replace('/\bابو\s+/u', 'ابو', $normalised);
        $words = array_values(array_filter(preg_split('/[\s\/]+/u', $normalised), fn ($word) => $word !== '' && ! in_array($word, self::TITLES, true)));

        return array_map(fn ($word) => preg_replace('/^(د\.|م\.|ا\.)/u', '', $word), $words);
    }

    public static function alike(?string $a, ?string $b): bool
    {
        $x = self::words($a);
        $y = self::words($b);
        if (count($x) < 2 || count($y) < 2) {
            return false;
        }

        if ($x[0] === $y[0] && self::family(end($x)) === self::family(end($y))) {
            return true;
        }

        return self::leading($x, $y) || self::misspelt($x, $y);
    }

    /**
     * The schedule sometimes misspells a family name by one letter ("قسوع" for "قشوع"). The names
     * still agree when the first name and the father's name are the same and the family names
     * differ by a single letter.
     *
     * @param  list<string>  $x
     * @param  list<string>  $y
     */
    private static function misspelt(array $x, array $y): bool
    {
        if (count($x) < 3 || count($y) < 3 || $x[0] !== $y[0] || $x[1] !== $y[1]) {
            return false;
        }
        $a = mb_str_split(self::family(end($x)));
        $b = mb_str_split(self::family(end($y)));
        if (min(count($a), count($b)) < 4 || abs(count($a) - count($b)) > 1) {
            return false;
        }
        while ($a !== [] && $b !== [] && $a[0] === $b[0]) {
            array_shift($a);
            array_shift($b);
        }
        while ($a !== [] && $b !== [] && end($a) === end($b)) {
            array_pop($a);
            array_pop($b);
        }

        return count($a) <= 1 && count($b) <= 1;
    }

    /**
     * A match sure enough to make without asking: three names agree. Either the first, father's
     * and family names are the same, or one name opens the other, or the family name differs by
     * one letter. First and family name alone (alike) is only a suggestion.
     */
    public static function confident(?string $a, ?string $b): bool
    {
        $x = self::words($a);
        $y = self::words($b);
        if (count($x) < 3 || count($y) < 3) {
            return false;
        }
        if ($x[0] === $y[0] && $x[1] === $y[1] && self::family(end($x)) === self::family(end($y))) {
            return true;
        }

        return self::leading($x, $y) || self::misspelt($x, $y);
    }

    /**
     * The schedule cuts long names short ("انس عبد الغني محمد عبد الق"), so the last word is lost.
     * Two names also agree when the shorter one, three words or more, opens the longer one.
     *
     * @param  list<string>  $x
     * @param  list<string>  $y
     */
    private static function leading(array $x, array $y): bool
    {
        $short = min(count($x), count($y));

        return $short >= 3 && array_slice($x, 0, $short) === array_slice($y, 0, $short);
    }

    /** The family name with or without the article: "الفهد" and "فهد" agree. */
    private static function family(string $word): string
    {
        return mb_strlen($word) > 3 && str_starts_with($word, 'ال') ? mb_substr($word, 2) : $word;
    }
}
