<?php
declare(strict_types=1);
namespace scpp\compiler;

// Restrict the optional artifact to the qualified synchronous observation ABI.
// Build the dependency closure once per publication, never in the consuming compiler.
function sdk_optimization_roles(array $metadata): array
{
    $roles = $metadata['optimization'] ?? [];
    check(is_array($roles) && array_is_list($roles), 'optimization roles');
    $symbols = [];
    foreach ($roles as $role) {
        check(in_array($role, ['size', 'read'], true) && !isset($symbols[$role]), 'unknown or duplicate optimization role');
        $symbols[$role] = $role === 'size' ? 'scpp_string_size' : 'scpp_string_at';
    }
    return $symbols;
}

function sdk_llvm_command(string $dir, array $command, ?string $input = null): string
{
    $result = Native_Build::execute($command, $dir, $input);
    if ($result->exit_code !== 0) throw new \RuntimeException("SDK optimizer $command[0]: $result->stderr");
    return $result->stdout;
}

// opt already removed unrelated operations. Admit only the small leaf profile.
// Private bytes travel with the definition. Calls to the boot archive keep the
// original failure type, file, line and message even in an unrelated consumer.
function sdk_llvm_observation(string $dir, string $symbol): array
{
    $ir = sdk_llvm_command($dir, ['opt-18', '-passes=internalize,globaldce,default<O2>,globaldce',
        "-internalize-public-api-list=$symbol", 'observations.bc', '-S', '-o', '-']);
    check(preg_match_all('/^define /m', $ir) === 1 && preg_match(
        '/^define [^\n]*i64 @' . $symbol . '\(([^)]*)\)[^\n]*\{\n(.*?)^\}/ms', $ir, $match) === 1,
        'unexpected optimizer closure');
    $args = preg_replace('/\b(nocapture|noundef|readonly) /', '', $match[1]);
    $size = $symbol === 'scpp_string_size';
    check($args === ($size ? 'ptr %0' : 'ptr %0, i64 %1'), 'observation signature');
    $code = preg_replace(['/ #[0-9]+/', '/, ![\w.]+ ![0-9]+/', '/[ \t]+; preds =[^\n]*/'], '', $match[2]);
    $names = [];
    $body = '';
    preg_match_all('/^@([.\w]+) = private unnamed_addr constant (\[\d+ x i8\] c".*")/m', $ir, $globals, PREG_SET_ORDER);
    foreach ($globals as $i => $global) {
        $name = "@sdk.$symbol.$i";
        $names['@' . $global[1]] = $name;
        $body .= "$name = private unnamed_addr constant $global[2]\n";
    }
    $body .= "define available_externally i64 @$symbol($args)" . ($size ? ' nounwind' : '')
        . " {\n" . strtr($code, $names) . "}\n";
    $declarations = [];
    preg_match_all('/^declare (.*?@([.\w]+)\([^)]*\))/m', $ir, $deps, PREG_SET_ORDER);
    foreach ($deps as $dep) {
        if (!str_contains($code, '@' . $dep[2] . '(')) continue;
        check(in_array($dep[2], ['llvm.usub.sat.i64', 'scpp_buffer_failure', 'scpp_cleanup_throw', 'scpp_byte_bounds_failure'], true),
            'unexpected observation dependency');
        $declarations[$dep[2]] = 'declare ' . str_replace(' noundef', '', $dep[1]);
    }
    ksort($declarations);
    sdk_llvm_command($dir, ['llvm-as-18', '-o', '/dev/null', '-'], implode("\n", $declarations) . "\n" . $body);
    $entry = ['body'=>$body, 'declarations'=>$declarations];
    $entry['digest'] = hash('sha256', json_encode($entry, JSON_THROW_ON_ERROR));
    return $entry;
}

function sdk_publish_optimization(string $dir, string $mode, array $flags, array $symbols): void
{
    $compile = ['clang++', ...$flags, '-emit-llvm', '-c'];
    sdk_llvm_command($dir, [...$compile, '-include', __DIR__ . '/optimization_boot.hpp', 'provider.cpp', '-o', 'provider.bc']);
    sdk_llvm_command($dir, [...$compile, __DIR__ . '/llvm_client.cpp', '-o', 'client.bc']);
    // The full client also pins unrelated helpers through llvm.compiler.used.
    $entries = array_map(static fn(string $symbol): string => "--func=$symbol", array_values($symbols));
    sdk_llvm_command($dir, ['llvm-extract-18', ...$entries, 'client.bc', '-o', 'selected.bc']);
    $extras = $mode === 'llvm' ? ['storage.ll'] : [];
    sdk_llvm_command($dir, ['llvm-link-18', 'provider.bc', 'selected.bc', ...$extras, '-o', 'observations.bc']);
    $bodies = [];
    foreach ($symbols as $symbol) $bodies[$symbol] = sdk_llvm_observation($dir, $symbol);
    $index = ['schema'=>1, 'target'=>library_package::target(), 'provider'=>Installed_Sdk::fingerprint(),
        'llvm'=>18, 'bodies'=>$bodies];
    Library_Build::write("$dir/optimization.json", json_encode($index, JSON_THROW_ON_ERROR));
}
