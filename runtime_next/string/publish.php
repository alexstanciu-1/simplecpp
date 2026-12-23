<?php
declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/private_unit.php';
require_once __DIR__ . '/optimization.php';

require_once "$root/compiler/host/sdk.php";

function bind_storage(string $mode, string $dir, string $metadata, array $prepared, bool $collections = false): void
{
    $bytes = @file_get_contents($metadata);
    check($bytes !== false, 'unreadable provider metadata');
    $abi = json_decode($bytes, true);
    check(is_array($abi), 'invalid provider metadata');
    $physical = Installed_Sdk::contract();
    foreach (['identity','profile','size','alignment','storage'] as $key) check(($abi[$key] ?? null) === $physical[$key], $key);
    check(!array_diff(array_keys($abi), ['identity','profile','record','field','size','alignment','storage','roles','optimization']), 'unknown provider attribute');
    sdk_optimization_roles($abi);
    [$program, $unit, $emitter, $body] = $prepared;
    check(is_string($abi['record'] ?? null) && is_string($abi['field'] ?? null) && is_array($abi['roles'] ?? null), 'record, field or roles');
    $record = $abi['record'];
    $field = $abi['field'];
    check(isset($unit->symbols["class:$record"]), 'record');
    $layout = $unit->symbols["class:$record"]->layout;
    check($layout->fields === [$field => 'sequence'] && !$layout->union_words && !$layout->has_optional_fields, 'byte field');
    $owner = $layout->buffer_slot($field);
    $policy = $physical['storage'];
    check($owner !== null && compact_buffer::child($owner) === $policy['element']
        && compact_buffer::extent($owner) === $policy['inline']
        && (compact_buffer::wide($owner) ? 64 : 32) === $policy['counter_bits']
        && compact_buffer::bytes($owner) === $physical['size'], 'byte storage policy');
    $ownerType = Scalar_Cpp::owner_type($owner);
    $methods = [];
    foreach ($program->files as $file) foreach ($file->declaration_nodes as $fn) {
        if ($fn instanceof ast_function_declaration) $methods[$fn->name()] = $fn;
    }
    // Exact source argument contracts. The instance receiver follows explicit arguments in lowered calls.
    $roles = Installed_Sdk::ROLES;
    check(count($abi['roles']) === count($roles), 'role count');
    $cpp = $mode === 'cpp';
    $native = $cpp ? $body . "\nusing Record = scpp_scalar::$layout->name;\n"
        : "#include \"storage.hpp\"\n#include \"compact_buffer.hpp\"\n#include \"inline_buffer.hpp\"\nstruct Record { $ownerType f_$field; };\n";
    $native .= "static_assert(sizeof(Record) == {$abi['size']} && alignof(Record) == {$abi['alignment']} && offsetof(Record, f_$field) == 0);\n";
    $native .= "static auto& storage(auto& r) noexcept { return r.f_$field; }\n";
    $native .= file_get_contents(__DIR__ . '/bridge.inc');
    $api = "#pragma once\n#include <stdint.h>\n#include <stddef.h>\n#ifdef __cplusplus\nextern \"C\" {\n#define SDK_NOEXCEPT noexcept\n#else\n#define SDK_NOEXCEPT\n#endif\n";
    foreach ($physical['operations'] as $binding) {
        $params = [];
        foreach (str_split($binding['arguments']) as $kind) {
            $params[] = match ($kind) {
                'r'=>'const void*', 'f','w','m'=>'void*', 'i','b'=>'int64_t', 'p'=>'const char*', 'n'=>'size_t'
            };
        }
        $api .= $binding['result'] . ' ' . $binding['symbol'] . '(' . implode(', ', $params) . ')'
            . ($binding['nounwind'] ? ' SDK_NOEXCEPT' : '') . ";\n";
    }
    $api .= "#undef SDK_NOEXCEPT\n#ifdef __cplusplus\n}\n#endif\n";

    foreach ($roles as $role => $contract) {
        $id = $abi['roles'][$role] ?? '';
        check(is_string($id), $role);
        $fn = $methods[$id] ?? null;
        $mutates = str_ends_with($contract, 'w');
        $symbol = $unit->symbols[(str_contains($id, '::') ? 'method:' : 'func:') . $id] ?? null;
        check($fn && !$fn->is_async && !$fn->returns_reference && !$fn->exported && isset($symbol->body)
            && !$fn->generic_parameters && $fn->variadic_slot() === null
            && count($fn->parameters) === strlen($contract) - (int)$mutates
            && ($mutates ? $fn->return_type_def() instanceof type_void : $fn->return_type_def() === type_registry::integer()), $role);
        $sig = $symbol->contract;
        check(count($sig->inputs) === strlen($contract) && $sig->void === $mutates && $sig->output === 'i64', $role);
        $args = $params = $types = $guards = [];
        foreach (str_split($contract) as $i => $kind) {
            $param = $fn->parameters[$i] ?? null;
            $input = match ($kind) {'w'=>'place', 'r'=>'view', default=>'value'};
            check($sig->inputs[$i] === $input && ($param === null || $param->effective_default() === null), $role);
            if ($input === 'value') {
                check($param->mode === passing_mode::value && $param->type_def() ===
                    ($kind === 'b' ? type_uint8::instance() : type_registry::integer()), $role);
                if ($kind === 'b') $guards[] = "if (uint64_t(p$i) > UINT8_MAX) scpp_ir::buffer_failure(1);";
                $params[] = "int64_t p$i";
                $types[] = 'int64_t';
                $args[] = "p$i";
            } else {
                check($sig->parameter_types[$i] === $layout->name, $role);
                $const = $kind === 'r' ? 'const ' : '';
                $params[] = $const . "void* p$i";
                $types[] = $const . 'Record*';
                $args[] = ($cpp ? '*' : '') . "static_cast<{$const}Record*>(p$i)";
            }
        }
        $result = $physical['operations'][$role]['result'];
        $name = 'fn_' . $sig->name;
        if (!$cpp) $native .= "extern \"C\" $result $name(" . implode(', ', $types) . ");\n";
        $link = $physical['operations'][$role]['symbol'];
        $entry = "extern \"C\" $result $link(" . implode(', ', $params) . ')';

        $native .= "$entry { " . implode(' ', $guards) . ' return ' . ($cpp ? 'scpp_scalar::' : '') . $name
            . '(' . implode(', ', $args) . "); }\n";
    }
    check(count(array_unique($abi['roles'])) === count($roles), 'duplicate role');
    check($cpp || !$emitter->runtime_calls, 'unexpected adapters');
    if (!$cpp) {
        if (getenv('SANITIZE') === '1') $body = preg_replace('/^define (.*?)( personality| \{)/m', 'define $1 sanitize_address$2', $body);
        Library_Build::write("$dir/storage.ll", $body);
    }
    Library_Build::write("$dir/provider.cpp", "#include \"sdk_text.h\"\n#include \"boot.hpp\"\n" . $native);
    Library_Build::write("$dir/sdk_text.h", $api);
    Library_Build::write("$dir/string.hpp", "#pragma once\n#include \"sdk_text.h\"\n#include <cstdint>\n" . strtr(file_get_contents(__DIR__ . '/client.inc'), ['@size@'=>$abi['size'], '@alignment@'=>$abi['alignment']]));
    $slot = type_registry::STRING_PROVIDER;
    check($slot['profile'] === $abi['profile'] && $slot['size'] === $abi['size']
        && $slot['alignment'] === $abi['alignment']
        && $slot['inline_capacity'] + 1 === $policy['inline'], 'client slot');
    if (!is_dir("$dir/scpp/string")) mkdir("$dir/scpp/string", 0777, true);
    Library_Build::write("$dir/scpp/string/type.hpp", "#pragma once\n#include \"../string.hpp\"\n");
    $prefix = $collections ? "#define SCPP_SDK_SOURCE_EXCEPTIONS 1\n" : '';
    Library_Build::write("$dir/scpp/string.hpp", $prefix . strtr(file_get_contents(__DIR__ . '/facade.inc'),
        ['@size@'=>$slot['size'], '@alignment@'=>$slot['alignment'], '@inline_capacity@'=>$slot['inline_capacity']]));
}

require_once "$root/compiler/host/library.php";
if (realpath($argv[0]) === __FILE__) {
    [, $mode, $dir, $source, $metadata] = $argv;
    $facts = $argv[5] ?? "$root/build/clang/native-layout/facts.json";
    bind_storage($mode, $dir, $metadata, private_unit($source, $facts, $mode));
}
