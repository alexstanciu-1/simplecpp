<?php
declare(strict_types=1);
namespace scpp\compiler;

// Compile the private producers after validating the exact collection publication.
// No source or byte-operation entitlement is installed in consumer projects.
function publish_fields(string $dir, string $work, string $mode, array $profile, array $flags): string
{
    $src = "$work/src";
    if (!is_dir($src)) mkdir($src, 0777, true);
    Library_Build::write("$src/module.json", '{"name":"fields","kind":"library","general_api":true,"sources":["fields.phs"]}');
    Library_Build::write("$src/fields.phs", file_get_contents(__DIR__.'/../src/fields/split.phs')
        . "\n" . file_get_contents(__DIR__.'/../src/fields/csv.phs'));
    $session = (new Module_Loader($work, null, Installed_Sdk::fingerprint(), $profile))->load($src);
    $session->bind_value_abi(Installed_Sdk::fingerprint());
    $session->authorize_byte_operations(array_values($session->entry->sources)[0]);
    $program = (new Program_Frontend())->prepare($session, Native_Target::load("$dir/native-layout/facts.json"));
    $units = (new Lowering_Publication($program, []))->finish();
    $unit = $units[$session->entry_key()] ?? null;
    check(isset($unit->symbols['func:split_fields'], $unit->symbols['func:csv_fields']), 'fields unit');
    // Both bridges deliver exactly one compact string buffer. Refuse an ABI
    // change before emitting any pointer-only LLVM declarations.
    $split = $unit->symbols['func:split_fields']->contract;
    $csv = $unit->symbols['func:csv_fields']->contract;
    $layout = $unit->provider_layouts[$split->output] ?? null;
    check($split->record_result && $csv->record_result && $csv->output === $split->output
        && $layout?->fields === ['items'=>'sequence'] && $layout->buffer_slot('items') === 'string'
        && $split->inputs === ['view','view','value','value'] && $split->parameter_types === ['string','string']
        && $csv->inputs === array_fill(0, 4, 'view') && $csv->parameter_types === array_fill(0, 4, 'string'),
        'field producer signatures');
    $llvm = $mode === 'llvm';
    $emitter = $llvm ? new Scalar_Llvm(true) : new Scalar_Cpp(true);
    $emitter->unit($unit);
    $body = $emitter->finish();
    $objects = [];
    if ($llvm) {
        if (getenv('SANITIZE') === '1') {
            $body = preg_replace('/^define (.*?) (personality .*|\\{)$/m', 'define $1 sanitize_address $2', $body);
        }
        Library_Build::write("$work/fields.ll", $body);
        sdk_llvm_command($work, ['clang++', ...$flags, '-c', 'fields.ll', '-o', 'body.o']);
        $objects[] = 'body.o';
        $body = "#define SCPP_FIELDS_LLVM\n" . Scalar_Llvm::runtime_adapters($emitter->runtime_calls);
    }
    $bridge = file_get_contents(__DIR__.'/fields_bridge.cpp');
    foreach (['split_fields', 'csv_fields'] as $name) {
        $signature = $unit->symbols["func:$name"]->contract;
        $bridge = str_replace("fn_$name", 'fn_' . $signature->name, $bridge);
    }
    Library_Build::write("$work/fields.cpp", $body . "\n" . $bridge);
    sdk_llvm_command($work, ['clang++', ...$flags, '-c', 'fields.cpp', '-o', 'bridge.o']);
    sdk_llvm_command($work, ['ld', '-r', ...$objects, 'bridge.o', '-o', 'producers.o']);
    // Hide private function names and generated adapters from application units.
    $symbols = sdk_llvm_command($work, ['nm', '--defined-only', '-g', 'producers.o']);
    $private = [];
    $exports = ['scpp_split_php','scpp_split_cpp','scpp_split_js','scpp_csv'];
    foreach (explode("\n", $symbols) as $row) {
        if (!preg_match('/^\w+ T (.+)$/D', $row, $match)) continue;
        if (in_array($match[1], $exports, true)) {
            $exports = array_diff($exports, [$match[1]]);
        } else {
            $private[] = '--localize-symbol=' . $match[1];
        }
    }
    check(!$exports, 'field exports');
    sdk_llvm_command($work, ['objcopy', ...$private, 'producers.o', 'fields.o']);
    if (!copy("$dir/provider.a", "$work/provider.a")) throw new \RuntimeException('Cannot stage fields');
    sdk_llvm_command($work, ['ar', 'rcs', 'provider.a', 'fields.o']);
    return "$work/provider.a";
}
