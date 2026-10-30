<?php

namespace Tests\Support;

/**
 * Reads a PICT-generated suite from ktpm/cases/<model>_<suite>.tsv and exposes
 * each row as a PHPUnit data set. The suite is picked with the KTPM_SUITE env
 * var (2way, 3way, random, full); 2way is the default.
 */
trait ProvidesPictCases
{
    /**
     * @return array<string, array{0: array<string, string>}>
     */
    protected static function pictCases(string $model): array
    {
        $suite = getenv('KTPM_SUITE') ?: '2way';
        $path = dirname(__DIR__, 2)."/ktpm/cases/{$model}_{$suite}.tsv";
        $lines = array_values(array_filter(explode("\n", file_get_contents($path))));
        $header = explode("\t", array_shift($lines));

        $cases = [];
        foreach ($lines as $i => $line) {
            $row = array_combine($header, explode("\t", $line));
            $label = sprintf('%s#%02d %s', $suite, $i + 1, implode(',', $row));
            $cases[$label] = [$row];
        }

        return $cases;
    }
}
