<?php

declare(strict_types=1);

use scpp\compiler\{diagnostic, diagnostic_group, entry_target, Incremental_Project};

require_once __DIR__ . '/../../../boot.php';

[, $root, $backend, $policy] = $argv;
putenv("SCPP_GENERIC_VISIBILITY=$policy");
$app = "$root/app";
mkdir($app, 0777, true);
copy(__DIR__ . '/module.json', "$app/module.json");
$ops = file_get_contents(__DIR__ . '/ops.phs');
file_put_contents("$app/ops.phs", $ops);
$main = <<<'PHS'
function valid(int $n):bool { return $n > 0; }
function ident(int $n):int { return $n; }
$x vector<int> = [2];
$out = map_values<int,bool>($x,valid(...));
echo $out[0];
PHS;
$make = fn(string $name) => new Incremental_Project($app, "$root/$name", new entry_target(31), llvm: $backend === 'llvm');
$read = static function (string $dir) use ($backend): array {
    $files = [];
    if ($backend === 'llvm') {
        $manifest = json_decode(file_get_contents("$dir/llvm-manifest.json"), true, flags: JSON_THROW_ON_ERROR);
        foreach ($manifest['sources'] as $name => $path) $files[basename($name)] = file_get_contents("$dir/$path");
    } else {
        foreach (glob("$dir/units/app/*.cpp") as $path) $files[basename($path)] = file_get_contents($path);
        $files['entry.cpp'] = file_get_contents("$dir/entry.cpp");
    }
    ksort($files);
    return $files;
};
$project = $make('resident');
foreach ([
    ['main', $main],
    ['main', str_replace('int,bool>($x,valid', 'int,int>($x,ident', $main)],
    ['main', str_replace('valid(...', 'ident(...', $main)],
    ['main', $main],
    ['ops', str_replace('$out[] = $project($item);', '$out[] = $project($item); $out[] = $project($item);', $ops)],
    ['main', 'return 0;'],
    ['main', $main],
    ['ops', $ops],
] as $i => [$path, $text]) {
    file_put_contents("$app/$path.phs", $text);
    touch("$app/$path.phs", time() + $i + 1);
    $before = $i ? $read("$root/resident") : [];
    $errors = [];
    foreach ([$project, $make("fresh$i")] as $compiler) {
        try {
            $compiler->run();
        } catch (diagnostic|diagnostic_group $error) {
            $errors[] = $error->getMessage();
        }
    }
    $files = $read("$root/resident");
    if ($i === 2) {
        if (count($errors) !== 2 || $errors[0] !== $errors[1] || !str_contains($errors[0], 'Callback target signature mismatch')
            || $files !== $before) throw new RuntimeException("Unexpected diagnostic or publication $backend $policy");
    } elseif ($errors || !$files || $files !== $read("$root/fresh$i") || $project->run()['emitted_sources']
        || str_contains(implode('', $files), 'scpp_g_map_values') !== ($i !== 5)) {
        throw new RuntimeException("Callback mismatch $backend $policy $i " . implode(' ', $errors));
    }
}
echo "$backend $policy callback edits passed\n";
