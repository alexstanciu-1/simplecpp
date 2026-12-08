#!/usr/bin/env php
<?php
declare(strict_types=1);
namespace Scpp\Api;
require_once __DIR__ . '/php/input.php';
require_once __DIR__ . '/php/publication.php';
require_once __DIR__ . '/php/target.php';
require_once __DIR__ . '/php/scalars.php';
require_once __DIR__ . '/php/families.php';
require_once __DIR__ . '/php/render.php';
require_once __DIR__ . '/php/render_compiler.php';
require_once __DIR__ . '/php/render_sequences.php';
require_once __DIR__ . '/php/render_modules.php';

function run(array $args): array {
    requireThat(PHP_VERSION_ID >= 80500 && PHP_INT_SIZE === 8, 'The API generator requires 64-bit PHP 8.5 or later');
    $command = $args[0] ?? '';
    if ($command === 'provider-headers' && count($args) === 3) {
        return publicationProviderHeaders(decode(readFile($args[1]), 'metadata'), decode(readFile($args[2]), 'publication'));
    }
    if($command === 'validate-target' && count($args) === 3) {
        $facts = targetFacts(decode(readFile($args[1]), 'target facts'), decode(readFile($args[2]), 'target context'));
        return ['context_id' => $facts['id'], 'target' => $facts['target'], 'standard_library' => $facts['standard_library'], 'status' => 'valid'];
    }
    if ($command === 'emit-compiler-scpp') {
        requireThat(count($args) === 2 || (count($args) === 3 && $args[2] === '--check'),
            'Usage: generate.php emit-compiler-scpp OUTPUT [--check]');
        $cases = [];
        foreach (array_keys(valueKinds()) as $tag => $name) {
            $cases[] = "    case $name = $tag;";
        }
        $source = "// Generated from runtime/src/boxed/value_kinds.def.\nnamespace scpp\\compiler {\nenum value_kind: int {\n"
            . implode("\n", $cases) . "\n}\n}\n";
        $check = count($args) === 3;
        $files = ['types/value_kind.phs' => $source];
        $files['inventory.json'] = encode(['generator' => 'scpp-compiler-declarations', 'version' => 1, 'files' => array_keys($files)]);
        publish($files, $args[1], $check, ['phs', 'json']);
        return ['status' => $check ? 'verified' : 'generated', 'artifacts' => count($files)];
    }
    if ($command === 'emit-compiler') {
        requireThat(in_array(count($args), [6, 7], true), 'Usage: generate.php emit-compiler METADATA PUBLICATION FACTS CONTEXT OUTPUT [--check]');
        $check = count($args) === 7;
        requireThat(!$check || $args[6] === '--check', 'Unknown generator option');
        $facts = targetFacts(decode(readFile($args[3]), 'target facts'), decode(readFile($args[4]), 'target context'));
        $metadata = decode(readFile($args[1]), 'runtime metadata');
        $runtime = prepareRuntime($metadata, decode(readFile($args[2]), 'publication'), $facts);
        $files = renderCompiler($metadata, $facts, $runtime);
        publish($files, $args[5], $check, ['php', 'json']);
        return ['status' => $check ? 'verified':'generated', 'artifacts' => count($files)];
    }
    $emit = in_array($command, ['emit-runtime', 'emit-scalars'], true);
    requireThat(($emit && in_array(count($args), [6, 7], true)) || (!$emit && count($args) === 5 && in_array($command, ['prepare-runtime', 'prepare-scalars', 'prepare-integer-construction'], true)), 'Usage: generate.php emit-runtime|emit-scalars METADATA PUBLICATION FACTS CONTEXT OUTPUT [--check] | validate-target FACTS CONTEXT | prepare-runtime|prepare-scalars|prepare-integer-construction METADATA PUBLICATION FACTS CONTEXT');
    $check = count($args) === 7;
    requireThat(!$check || $args[6] === '--check', 'Unknown generator option');
    $facts = targetFacts(decode(readFile($args[3]), 'target facts'), decode(readFile($args[4]), 'target context'));
    $metadata = decode(readFile($args[1]), 'runtime metadata');
    $publication = decode(readFile($args[2]), 'publication');
    $runtime = in_array($command, ['emit-runtime', 'prepare-runtime'], true);
    $plan = $runtime ? prepareRuntime($metadata, $publication, $facts):prepareScalars($metadata, $publication, $facts, $command === 'prepare-integer-construction');
    if(!$emit) {
        return $plan;
    }
    $files = render($plan);
    publish($files, $args[5], $check);
    return ['status' => $check ? 'verified':'generated', 'artifacts' => count($files)];
}
try {
    echo encode(run(array_slice($argv, 1))), "\n";
}
catch(\Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
