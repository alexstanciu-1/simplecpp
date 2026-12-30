<?php

declare(strict_types=1);
namespace scpp\compiler;

$root = __DIR__ . '/compiler';
require_once "$root/boot.php";
require_once "$root/metadata/sdk_target.php";
require_once "$root/05_backend/lowering/scalars.php";
require_once "$root/05_backend/emit_llvm_2/target.php";
require_once "$root/05_backend/emit_llvm_2/renderer.php";
require_once "$root/06_native/target.php";

set_exception_handler(static function (\Throwable $error): never {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
});

$facts = Sdk_Target::path();
if ($argc === 2 && str_starts_with($argv[1], '--embedded-target=')) {
    Llvm2_Target::select_embedded(substr($argv[1], strlen('--embedded-target=')));
    $facts = "$root/generated/target.json";
    Llvm2_Target::facts($facts);
} elseif ($argc !== 1) {
    throw new \RuntimeException('Invalid canonical text publisher arguments');
}
Generic_Policy::select_compact(true);
$session = (new Module_Loader(null, null, Llvm2_Target::abi(), [], false))->load(__DIR__ . '/string/module.json');
$session->select_scalar_target();
$services = $session->services;
unset($services['canonical-string']);
$services['exceptions'] = 'catalog';
$session->bind_value_abi(Llvm2_Target::abi(), services: $services);
$program = (new Program_Frontend())->prepare($session, Native_Target::load($facts));
$units = (new Lowering_Publication($program))->finish();
$unit = reset($units);
$contract = Llvm2_Target::facts()['text'];
$record = $contract['record'];
if (!isset($unit->symbols["class:$record"])) throw new \RuntimeException("Missing private storage record");
$layout = $unit->symbols["class:$record"]->layout;
$key = $layout->buffer_slot($contract['field']);
$shape = type_registry::STRING_PROVIDER;
if (count($units) !== 1 || !$key || $layout->fields !== [$contract['field']=>'sequence']
    || $layout->indices[$contract['field']] !== 0 || $layout->union_words || $layout->has_optional_fields
    || compact_buffer::child($key) !== 'u8' || compact_buffer::extent($key) !== $contract['inline']
    || $shape['inline_capacity'] + 1 !== $contract['inline'] || $shape['alignment'] !== 8
    || (compact_buffer::wide($key) ? 64 : 32) !== $contract['counter_bits']
    || compact_buffer::bytes($key) !== $shape['size']) {
    throw new \RuntimeException('Incompatible canonical text layout');
}
$builder = $contract['builder'];
$builder_layout = ($unit->symbols['class:' . $builder['record']] ?? throw new \RuntimeException('Missing private builder record'))->layout;
$builder_key = $builder_layout->buffer_slot($builder['field']);
$builder_shape = type_registry::NATIVE_STORAGE['text_builder'];
if (!$builder_key || $builder_layout->fields !== [$builder['field']=>'sequence'] || $builder_layout->indices[$builder['field']] !== 0
    || $builder_layout->union_words || $builder_layout->has_optional_fields || compact_buffer::child($builder_key) !== 'u8'
    || compact_buffer::extent($builder_key) !== 0 || !compact_buffer::wide($builder_key) || $builder_shape['alignment'] !== 8
    || compact_buffer::bytes($builder_key) !== $builder_shape['size']) {
    throw new \RuntimeException('Incompatible canonical text builder layout');
}
$parts = $contract['parts_builder'];
$parts_layout = ($unit->symbols['class:' . $parts['record']] ?? throw new \RuntimeException('Missing private parts builder record'))->layout;
$parts_key = $parts_layout->buffer_slot($parts['field']);
$parts_shape = type_registry::NATIVE_STORAGE['string_parts_builder'];
if (!$parts_key || $parts_layout->fields !== [$parts['field']=>'sequence', 'length'=>'i64']
    || $parts_layout->indices !== [$parts['field']=>0, 'length'=>1] || $parts_layout->union_words || $parts_layout->has_optional_fields
    || compact_buffer::child($parts_key) !== $layout->name || compact_buffer::extent($parts_key) !== 0 || !compact_buffer::wide($parts_key)
    || $parts_shape['alignment'] !== 8 || compact_buffer::bytes($parts_key) + 8 !== $parts_shape['size']) {
    throw new \RuntimeException('Incompatible canonical parts builder layout');
}
$functions = [];
$records = [];
foreach ($program->files as $file) foreach ($file->declaration_nodes as $declaration) {
    if ($declaration instanceof ast_function_declaration) $functions[$declaration->name()] = $declaration;
    if ($declaration instanceof ast_record_declaration) $records[$declaration->name()] = $declaration->definition;
}
$text_type = $records[$record];
$cell = 'OptionalBufferTextCell';
$cell_type = $records[$cell] ?? throw new \RuntimeException('Missing private compact buffer text cell');
$cell_layout = ($unit->symbols["class:$cell"] ?? throw new \RuntimeException('Missing compact buffer text cell layout'))->layout;
$data = $cell_type->declaration->fields['data'] ?? null;
Llvm2_Target::owner_control();
if ($cell_layout->fields !== ['data'=>$layout->name] || $cell_layout->indices !== ['data'=>0]
    || !$cell_layout->managed_value || $cell_layout->has_optional_fields || $cell_layout->owned_subobjects
    || $cell_layout->owned_base || $cell_layout->union_words || $cell_type->base() !== null
    || !$data?->is_private || !$data->is_readonly || $data->type_def() !== $text_type
    || $cell_type->declaration->method('__destruct') !== null) {
    throw new \RuntimeException('Incompatible compact buffer text cell layout');
}
$cell_roles = ['compact_buffer_text_pack'=>0, 'compact_buffer_text_unpack'=>1];
$signatures = $contract['roles'] + array_fill_keys(array_keys($cell_roles), ['place', 'view']) + [
    'format_query_binary64'=>['place', 'value'],
    'format_json_publication_binary64'=>['place', 'value'],
	'builder_append'=>['place', 'view'], 'builder_snapshot'=>['place', 'view'],
	'builder_append_int'=>['place', 'value'], 'builder_take'=>['place', 'place'],
	'builder_reserve'=>['place', 'value'], 'builder_capacity'=>['view'], 'builder_byte_len'=>['view'],
	'builder_clear'=>['place'],
	'parts_append'=>['place', 'view'], 'parts_snapshot'=>['place', 'view'],
	'parts_append_int'=>['place', 'value'], 'parts_reserve'=>['place', 'value'],
	'parts_capacity'=>['view'], 'parts_count'=>['view'], 'parts_byte_len'=>['view'], 'parts_clear'=>['place'],
];
$builder_inputs = ['builder_append'=>0, 'builder_snapshot'=>1, 'builder_append_int'=>0, 'builder_take'=>1,
	'builder_reserve'=>0, 'builder_capacity'=>0, 'builder_byte_len'=>0, 'builder_clear'=>0];
$parts_inputs = ['parts_append'=>0, 'parts_snapshot'=>1, 'parts_append_int'=>0, 'parts_reserve'=>0,
	'parts_capacity'=>0, 'parts_count'=>0, 'parts_byte_len'=>0, 'parts_clear'=>0];
$wordReferences = [];
$viewTypes = [];
$results = [];
// Only the trusted JSON publisher can resolve this declaration.
$calls = ['r2.format_json_binary64'=>[1=>'format_json_binary64'], 'r2.format_query_binary64'=>[1=>'format_query_binary64'],
    Runtime_Requirements::JSON_PUBLICATION_FLOAT=>[1=>'format_json_publication_binary64']];
foreach ($contract['binding']['string_functions'] as $binding) {
    if (!isset($binding['roles'])) continue;
    $adapters = $binding['adapters'] ?? [$binding];
    if (isset($binding['overloads'])) {
        $variants = [];
        foreach ($adapters as $adapter) foreach ($binding['overloads'] as $arity => $row) {
            foreach ($row as $input => $types) {
                if (count($types) !== $arity || $types[0] !== $input) throw new \RuntimeException("Invalid text overload $input");
                $role = $binding['roles'][$arity][$input] ?? throw new \RuntimeException("Missing text overload $input");
                $variants[] = ['symbol'=>$adapter['symbol'] . '.' . $role, 'roles'=>[$role], 'parameters'=>$types] + $adapter;
            }
        }
        $adapters = $variants;
    }
    foreach ($adapters as $adapter) {
        $parameters = $adapter['parameters'] ?? $binding['parameters'];
        $arity = count($parameters);
        $required = $adapter['required_parameters'] ?? $binding['required_parameters'] ?? $arity;
        $roles = $adapter['roles'] ?? $binding['roles'];
        $service = $adapter['symbol'];
        if (count($roles) !== $arity - $required + 1) throw new \RuntimeException("Incomplete text call $service");
        foreach ($roles as $offset => $role) {
            $count = $required + $offset;
            $result = $adapter['result'] ?? $binding['result'];
            if (isset($results[$role]) && $results[$role] !== $result) throw new \RuntimeException("Conflicting result $role");
            $results[$role] = $result;
            $expected = $result === 'string' ? ['place'] : [];
            foreach (array_slice($parameters, 0, $count) as $slot => $param) {
                if (in_array($slot, $adapter['reference_parameters'] ?? [], true)) {
                    if ($param !== 'int64') throw new \RuntimeException("Unsupported text output $role");
                    $wordReferences[$role][count($expected)] = true;
                    $expected[] = 'place';
                    continue;
                }
                if ($param === 'nullable<int64>') {
                    $viewTypes[$role][count($expected)] = type_registry::specialize('nullable', type_registry::integer())
                        ?? throw new \RuntimeException("Missing nullable parameter $role");
                }
                $expected[] = match ($param) {'string','nullable<int64>'=>'view', 'int64','float64','bool_t'=>'value'};
            }
            if (isset($signatures[$role]) && $signatures[$role] !== $expected) throw new \RuntimeException("Conflicting role $role");
            $signatures[$role] = $expected;
            if (isset($calls[$service][$count]) && $calls[$service][$count] !== $role)
                throw new \RuntimeException("Conflicting text call $service/$count");
            $calls[$service][$count] = $role;
        }
    }
}
$roles = [];
foreach ($signatures as $name=>$inputs) {
    $fn = $functions[$name] ?? throw new \RuntimeException("Missing text role $name");
    $s = $unit->symbols["func:$name"]->contract;
    $result = $results[$name] ?? null;
    $type = $s->void ? type_void::instance() : type_registry::integer();
    $output = 'i64';
    if ($result !== null && !in_array($result, ['string','int64','bool_t'], true)) {
        $type = $fn->return_type_def();
        if (carrier_storage::of($type) !== carrier_storage::split || $type->family . '_' . $type->payload_type->name !== $result)
            throw new \RuntimeException("Incompatible text result $name");
        $output = carrier_storage::direct_name($type);
    }
    if ($fn->is_async || count($fn->parameters) !== count($inputs)
        || $fn->return_type_def() !== $type)
        throw new \RuntimeException("Invalid declaration of $name");
    if ($s->inputs !== $inputs || $s->void !== in_array('place', $inputs, true)
        || $s->return_origin !== null || $s->output !== $output) throw new \RuntimeException("Incompatible text role $name");
    foreach ($inputs as $i=>$input) {
        $param = $fn->parameters[$i];
        $mode = match ($input) {'value'=>passing_mode::value, 'place'=>passing_mode::reference, 'view'=>passing_mode::readonly_reference};
        $word = $input === 'value' || isset($wordReferences[$name][$i]);
        if ($param->mode !== $mode || $param->effective_default() !== null
            || ($word && $param->type_def() !== type_registry::integer()))
            throw new \RuntimeException("Invalid argument mode or type for $name");
        $view = $viewTypes[$name][$i] ?? null;
        $record_slot = ($builder_inputs[$name] ?? null) === $i ? $builder_layout->name : $layout->name;
        if (($parts_inputs[$name] ?? null) === $i) $record_slot = $parts_layout->name;
        $slot = $view ? carrier_storage::direct_name($view) : ($word ? 'i64' : $record_slot);
        if (isset($cell_roles[$name])) {
            $actual = $param->type_def();
            if ($cell_roles[$name] === $i) {
                if (!$actual instanceof shared_record_type_definition || $actual->required || $actual->payload !== $cell_type)
                    throw new \RuntimeException("Invalid shared compact buffer text argument for $name");
                $slot = 'shared';
            } elseif ($actual !== $text_type) {
                throw new \RuntimeException("Invalid canonical storage argument for $name");
            }
        }
        if (($view && $param->type_def() !== $view) || ($s->parameter_types[$i] ?? 'i64') !== $slot)
            throw new \RuntimeException("Invalid parameter for $name");
    }
    $roles[$name] = ['name'=>'r2.' . $s->name, 'inputs'=>$s->inputs, 'void'=>$s->void, 'output'=>$output];
}
$ir = (new Llvm2_Renderer(true))->render($unit, 'string/storage.phs');
if (isset($unit->requirements->all()['canonical-string'])) throw new \RuntimeException('Recursive string dependency');
$package = json_encode(['abi'=>Llvm2_Target::abi(), 'key'=>$key, 'builder_key'=>$builder_key, 'parts_builder_key'=>library_value::parts_builder->fields()['parts'], 'roles'=>$roles, 'calls'=>$calls, 'ir'=>$ir], JSON_THROW_ON_ERROR);
$file = "$root/generated/text.json";
file_put_contents("$file.tmp", $package);
rename("$file.tmp", $file);
file_put_contents("$file.sha256", hash('sha256', $package));
