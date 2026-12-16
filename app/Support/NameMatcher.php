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

        return ($x[0] === $y[0] && self::family(end($x)) === self::family(end($y))) || self::leading($x, $y);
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
