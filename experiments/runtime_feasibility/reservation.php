<?php
declare(strict_types=1);
namespace scpp\compiler;

// Vary only the reservation prelude. Each fixture still uses the ordinary frontend.
function reservation(string $name, string $policy): string
{
    $csv = $name === 'csv_fields';
    if (!$csv && $name !== 'split_fields') return '';
    $count = <<<'PHS'
    $slots = 1;
    {
        $scan = __scpp_bytes($input);
        $limit = __scpp_length($scan);
        $quoted_scan = false;
        for ($j = 0; $j < $limit; ++$j) {
            $c = (int)$scan[$j];
            if ($c === 34) { $quoted_scan = !$quoted_scan; }
            if ($c === 44 && !$quoted_scan) { ++$slots; }
        }
    }
    $fields->reserve($slots);
PHS;
    return match ($policy) {
        'current' => '',
        'sample', 'quoted' => '$capacity = field_capacity($input, ' . ($csv ? 'true' : 'false')
            . '); if ($capacity > 1) { $fields->reserve($capacity); }',
        'small' => '$fields->reserve(8);',
        'estimate' => '$guess = 1; if (strlen($input) > 32) { $guess = 16; } if (strlen($input) > 512) { $guess = 128; } $fields->reserve($guess);',
        'exact' => $csv ? $count : '$fields->reserve(count_commas($input) + 1);',
        default => throw new \InvalidArgumentException($policy),
    };
}
