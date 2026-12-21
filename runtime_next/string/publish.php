<?php
declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/private_unit.php';

[, $mode, $dir, $source, $metadata] = $argv;
$abi = json_decode(file_get_contents($metadata), true, flags: JSON_THROW_ON_ERROR);
check($abi['identity'] === 'string' && $abi['profile'] === 'compact_terminated_bytes_v1'
    && $abi['size'] === 16 && $abi['alignment'] === 8, 'profile');
$facts = $argv[5] ?? "$root/build/clang/native-layout/facts.json";
[$program, $unit, $emitter, $body] = private_unit($source,$facts,$mode);
$record = $abi['record'];
$field = $abi['field'];
$layout = $unit->symbols["class:$record"]->layout;
check($layout->fields === [$field => 'sequence'] && $layout->buffer_slot($field) === 'u8'
    && !$layout->union_words && !$layout->has_optional_fields, 'compact byte field');
$methods = [];
foreach ($program->files as $file) foreach ($file->declaration_nodes as $fn) {
    if ($fn instanceof ast_function_declaration) $methods[$fn->name()] = $fn;
}
// Exact source argument contracts. The instance receiver follows explicit arguments in lowered calls.
$roles = ['size'=>'r', 'read'=>'ri', 'compare'=>'rr', 'write'=>'ibw', 'push'=>'bw',
    'append_all'=>'rw', 'append'=>'riiw', 'reserve'=>'iw', 'truncate'=>'iw', 'clear'=>'w'];
check(count($abi['roles']) === count($roles), 'role count');
$cpp = $mode === 'cpp';
$native = $cpp ? $body . "\nusing Record = scpp_scalar::$layout->name;\n"
    : "#include \"storage.hpp\"\n#include \"compact_buffer.hpp\"\nstruct Record { scpp_ir::buffer_owner<uint8_t> f_$field; };\n";
$native .= "static_assert(sizeof(Record) == {$abi['size']} && alignof(Record) == {$abi['alignment']} && offsetof(Record, f_$field) == 0);\n";
$native .= "static auto& storage(auto& r) noexcept { return r.f_$field; }\n";
$native .= file_get_contents(__DIR__ . '/bridge.inc');
$api = '';
foreach ($roles as $role => $contract) {
    $id = $abi['roles'][$role] ?? '';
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
    $result = $mutates ? 'void' : 'int64_t';
    $name = 'fn_' . $sig->name;
    if (!$cpp) $native .= "extern \"C\" $result $name(" . implode(', ', $types) . ");\n";
    $entry = "extern \"C\" $result sdk_text_$role(" . implode(', ', $params) . ')';
    $api .= "$entry;\n";
    $native .= "$entry { " . implode(' ', $guards) . ' return ' . ($cpp ? 'scpp_scalar::' : '') . $name
        . '(' . implode(', ', $args) . "); }\n";
}
if (!$cpp) file_put_contents("$dir/storage.ll", $body);
file_put_contents("$dir/provider.cpp", "#include \"boot.hpp\"\n" . $native);
file_put_contents("$dir/string.hpp", "#pragma once\n#include <cstdint>\n" . $api . strtr(file_get_contents(__DIR__ . '/client.inc'), ['@size@'=>$abi['size'], '@alignment@'=>$abi['alignment']]));
if (!$cpp && $emitter->runtime_calls) file_put_contents("$dir/adapters.cpp", Scalar_Llvm::runtime_adapters($emitter->runtime_calls));
$slot = type_registry::STRING_PROVIDER;
check($slot['size'] > $abi['size'] && $slot['alignment'] === $abi['alignment'], 'client slot');
mkdir("$dir/scpp/string", 0777, true);
file_put_contents("$dir/scpp/string/type.hpp", "#pragma once\n#include \"../string.hpp\"\n");
file_put_contents("$dir/scpp/string.hpp", strtr(file_get_contents(__DIR__ . '/facade.inc'),
    ['@size@'=>$slot['size'], '@alignment@'=>$slot['alignment']]));
