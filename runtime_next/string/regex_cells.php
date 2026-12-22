<?php
declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/sdk_plan.php';

/** Publish only the configured cell declarations. The installed collection library owns the containers.
 * @return list<string>
 */
function publish_regex_cells(string $dir, string $root): array
{
    [$plan] = sdk_runtime_plan($root);
    $records = $plan['regex_records'] ?? [];
    if (!$records) return [];
    $header = $plan['regex_mode_publication']['header'];
    $keys = [];
    foreach ($records as $name => $record) {
        if ($record['header'] !== $header) throw new \RuntimeException('Inconsistent capture cell header');
        $keys[] = "type:$name";
    }
    $bytes = "#pragma once\n#include <scpp/carriers.hpp>\n" . \Scpp\Api\renderRegexCells($plan);
    if (!is_dir(dirname("$dir/$header"))) mkdir(dirname("$dir/$header"), 0777, true);
    Library_Build::write("$dir/$header", $bytes);
    return $keys;
}
