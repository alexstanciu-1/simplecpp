<?php
declare(strict_types=1);
namespace scpp\compiler;

require 'compiler/boot.php';
require_once __DIR__.'/reservation.php';
foreach (['host/sdk','host/library','05_backend/lowering/scalars','05_backend/emit_cpp/unit','05_backend/emit_llvm/unit'] as $file) {
    require_once "compiler/$file.php";
}
[, $root, $out, $target] = $argv;
$config = native_toolchain_configuration::from_fields(['cxx'=>'clang++','flags'=>[],
    'sdk'=>['root'=>realpath($root),'sha256'=>trim(file_get_contents("$root/current"))]]);
$builder = new Library_Build($config,"$config->sdk/native-layout/facts.json",$out,$target === 'll');
file_put_contents("$out/module.json",'{"name":"app","general_api":true,"sources":["main.phs"]}');
$source = file_get_contents(__DIR__.'/algorithms.phs');
if (getenv('FIELD_POLICY') === 'installed') {
    preg_match('/function field_checksum\(.*?\n}/s', $source, $checksum);
    $source = $checksum[0] . "\n" . file_get_contents(__DIR__ . '/installed.phs');
} elseif (getenv('BYTE_VIEWS')) {
    $variants = file_get_contents(__DIR__.'/views.phs');
    if (getenv('BYTE_VIEWS') === '2') $variants .= "\n" . file_get_contents(__DIR__.'/output.phs');
    if (getenv('FIELD_POLICY') === 'first') $variants .= "\n" . file_get_contents(__DIR__.'/split_first.phs');
    preg_match_all('/function view_(\w+)(\(.*?\n})/s', $variants, $matches, PREG_SET_ORDER);
    foreach ($matches as [, $name, $body]) {
        if ($policy = getenv('FIELD_POLICY')) {
            if ($policy === 'first') $policy = $name === 'split_fields' ? 'current' : 'quoted';
            if ($policy === 'quoted' && $name === 'csv_fields') {
                $block = '            $field string = "";' . "\n" . '            $quoted = false;';
                $body = str_replace($block, '            $quoted = false;' . "\n" . file_get_contents(__DIR__.'/quoted.phs')
                    . '            $field string = "";', $body);
            }
            $owner = '$fields vector<string> = [];';
            $body = str_replace($owner, $owner . "\n    " . reservation($name, $policy), $body);
        }
        $source = preg_replace_callback("/function $name\\(.*?\\n}/s", static fn() => "function $name$body", $source);
    }
    if (in_array(getenv('FIELD_POLICY'), ['sample','quoted','first'], true)) $source .= "\n" . file_get_contents(__DIR__.'/reserve.phs');
    if (getenv('CHECK_LIFETIME')) {
        $source = str_replace('if ($kind === 1)', 'if ($kind >= 10) { return checked_bytes($kind, $input); } if ($kind === 1)', $source);
        $source .= "\n" . file_get_contents(__DIR__.'/bounds.phs');
        if (getenv('BYTE_VIEWS') === '2') {
            $source .= "\n" . file_get_contents(__DIR__.'/inspect.phs');
            $source = str_replace('return field_checksum($fields);',
                'if ($request >= 0) { return inspect_field($fields, $request); } return field_checksum($fields);', $source);
            foreach ([2=>'split_fields', 4=>'csv_fields', 8=>'split_ranges'] as $kind => $name) {
                $base = 100000 * $kind;
                $source = str_replace("function $name(", "function $name(int \$request, ", $source);
                $source = str_replace("return $name(\$input);", "return $name(-1, \$input);", $source);
                $source = str_replace('if ($kind >= 10)',
                    "if (\$kind >= $base && \$kind < $base + 100000) { return $name(\$kind - $base, \$input); } if (\$kind >= 10)", $source);
            }
        }
    }
}
// Vary only the number of observations after construction. Retain the same
// field producer and ordinary input/cleanup paths for all three measurements.
if (getenv('DELIVERY') === '1') {
    $source = str_replace('return field_checksum($fields);', <<<'PHS'
if ($passes === 0) { return count($fields); }
    $score = 0;
    for ($pass = 0; $pass < $passes; ++$pass) {
        $score += field_checksum($fields);
    }
    return $score;
PHS, $source, $replacements);
    if ($replacements !== 3) throw new \RuntimeException('Expected three measured field producers');
    foreach ([2=>'split_fields', 4=>'csv_fields', 8=>'split_ranges'] as $kind => $name) {
        $source = str_replace("function $name(", "function $name(int \$passes, ", $source);
        $dispatch = [];
        foreach ([0=>1, 10=>0, 20=>8] as $offset => $passes) {
            $id = $kind + $offset;
            $dispatch[] = "if (\$kind === $id) { return $name($passes, \$input); }";
        }
        $source = str_replace("if (\$kind === $kind) { return $name(\$input); }", implode("\n    ", $dispatch), $source);
    }
}
file_put_contents("$out/main.phs",$source.' return 0;');
Generic_Policy::select_compact(true);
$session = $builder->session($out,"$out/tmp");
if (getenv('BYTE_VIEWS') && getenv('FIELD_POLICY') !== 'installed') $session->authorize_byte_operations($session->entry->entry);
$program = (new Program_Frontend())->prepare($session,new entry_target(63));
$i = 0;
foreach ((new Lowering_Publication($program,[]))->finish() as $unit) {
    $emitter = $target === 'll' ? new Scalar_Llvm(true) : new Scalar_Cpp(true);
    $emitter->unit($unit);
    file_put_contents("$out/unit".($i++).".$target",$target === 'll' ? $emitter->finish($session->optimization) : $emitter->finish());
}
