<?php

declare(strict_types=1);

function check_lexical(string $sdk, string $root): void
{
    $provider = "$root/provider";
    $caller = "$root/caller";
    check(mkdir($provider) && mkdir($caller), 'Cannot create lexical fixture');
    $sources = ['lexical.phs', 'platform.phs'];
    foreach ($sources as $source) {
        check(copy(__DIR__ . "/../../../platform/windows/$source", "$provider/$source"), "Cannot copy $source");
    }
    file_put_contents("$provider/module.json", json_encode([
        'name'=>'runtime-filesystem', 'kind'=>'library', 'sources'=>$sources,
    ], JSON_THROW_ON_ERROR));
    $config = "$root/config.json";
    file_put_contents($config, json_encode([
        'runtime_provider'=>'runtime_2', 'cxx'=>'clang', 'flags'=>['-O1'], 'cache'=>"$root/cache",
    ], JSON_THROW_ON_ERROR));
    $build = static function (string $project) use ($sdk, $config): array {
        $json = invoke([PHP_BINARY, '-n', "$sdk/compiler/main.php", 'build', $project,
            "$sdk/compiler/metadata/windows-x86_64.json", "$project-gen", "$project-bin", $config, '--ir-llvm']);
        return json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    };
    $report = $build($provider);
    check($report['exports'] === 3 && is_file($report['archive']), 'Missing lexical archive or exports');
    check(rename($provider, "$root/detached"), 'Cannot detach lexical sources');
    check(copy(__DIR__ . '/lexical_check.phs', "$caller/main.phs"), 'Cannot copy lexical checks');
    file_put_contents("$caller/module.json", json_encode([
        'name'=>'app', 'sources'=>['main.phs'], 'dependencies'=>['runtime-filesystem'=>['path'=>"../provider-bin"]],
    ], JSON_THROW_ON_ERROR));
    $application = $build($caller);
    inspect($application['native']['executable'], '');
    echo "PASS Windows lexical archive, platform flag and 30 byte-preserving path cases\n";
}
