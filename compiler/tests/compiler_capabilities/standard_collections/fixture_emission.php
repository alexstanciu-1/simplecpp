<?php
declare(strict_types=1);
namespace scpp\compiler;

// One profile and consumer per process. No native compiler, linker or application invocation.
require 'compiler/boot.php';
foreach (['06_native/target','host/sdk','host/library','05_backend/lowering/scalars','05_backend/emit_cpp/unit','05_backend/emit_llvm/unit'] as $file) {
	require_once "compiler/$file.php";
}

/** Inspect settled source facts without entering a runtime binding's private ABI graph.
 * Synthetic views can retain other syntax, so only walk a node's own children.
 * @return array<string,int> */
function surface_types(prepared_program $program): array
{
	$stats = ['facts'=>0, 'applied'=>0, 'native'=>0, 'vector'=>0, 'hash'=>0];
	$seen = [];
	$types = [];
	$check = function (type_definition $type) use (&$check, &$types, &$stats): void {
		$id = spl_object_id($type);
		if (isset($types[$id])) return;
		$types[$id] = true;
		if ($type instanceof vector_type_definition || ($type instanceof hash_type_definition && !$type instanceof weak_hash_type)) {
			++$stats['native'];
			++$stats[$type instanceof vector_type_definition ? 'vector' : 'hash'];
		}
		if ($type instanceof record_type_definition && ($family = $type->application?->origin->standard_family)) {
			++$stats['applied'];
			++$stats[$family];
		}
		$children = match (true) {
			$type instanceof record_type_definition => $type->application?->arguments ?? [],
			$type instanceof record_handle_definition => [$type->payload],
			$type instanceof dense_storage_type => [$type->element_type],
			$type instanceof hash_type_definition => [$type->value_type, $type->key_type],
			$type instanceof carrier_type_definition => [$type->payload_type],
			$type instanceof generator_type_definition => [$type->iteration_value_type(), $type->iteration_key_type()],
			$type instanceof callback_type_definition => [$type->result, ...$type->inputs],
			$type instanceof owned_callable_type, $type instanceof lambda_type_definition => [$type->signature],
			default => [],
		};
		foreach ($children as $child) if ($child) $check($child);
	};
	$walk = function (ast_node $node) use (&$walk, &$seen, &$stats, $check): void {
		$id = spl_object_id($node);
		if (isset($seen[$id])) return;
		$seen[$id] = true;
		// Read initialized storage only. Templates and unevaluated syntax need no forced resolution.
		foreach (get_mangled_object_vars($node) as $key => $value) {
			$field = substr(strrchr("\0" . $key, "\0"), 1);
			if ($value instanceof type_definition && in_array($field, ['type_def', 'return_type_def'], true)) {
				++$stats['facts'];
				$check($value);
			}
			foreach (is_array($value) ? $value : [$value] as $child) {
				if ($child instanceof ast_node && $child->parent === $node) $walk($child);
			}
		}
	};
	foreach ($program->files as $file) {
		$walk($file);
		$file->visit_implementations($walk);
	}
	return $stats;
}

[, $app, $out, $backend, $root, $reference] = $argv;
$installed = $root !== '-';
$llvm = $backend === 'llvm';
Generic_Policy::select_compact($installed);
if ($installed) {
	$config = native_toolchain_configuration::from_fields(['cxx'=>'clang++','flags'=>[],
		'sdk'=>['root'=>$root,'sha256'=>trim(file_get_contents("$root/current"))]]);
	$builder = new Library_Build($config, "$config->sdk/native-layout/facts.json", $out, $llvm);
}
$facts = $installed ? $config->sdk : $reference . '/' . trim(file_get_contents("$reference/current"));
$target = Native_Target::load("$facts/native-layout/facts.json");
$stage = 'load';
try {
	$session = $installed ? $builder->session($app, $out) : (new Module_Loader())->load($app);
	$stage = 'prepare';
	$program = (new Program_Frontend())->prepare($session, $target);
	$stage = 'surface';
	$surface = surface_types($program);
	$stage = 'lower';
	$units = (new Lowering_Publication($program, []))->finish();
	$stage = 'emit';
	$calls = [];
	foreach ($units as $unit) {
		$emitter = $llvm ? new Scalar_Llvm(true) : new Scalar_Cpp(true);
		$emitter->unit($unit);
		$emitter->finish();
		if ($llvm) $calls += $emitter->runtime_calls;
	}
	$stage = 'adapters';
	if ($calls) Scalar_Llvm::runtime_adapters($calls);
	echo json_encode(['stage'=>'ok','units'=>count($units),'surface'=>$surface], JSON_THROW_ON_ERROR);
} catch (\Throwable $error) {
	echo json_encode(['stage'=>$stage,'error'=>$error::class,'message'=>str_replace($app . '/', '', $error->getMessage()),
		'origin'=>basename($error->getFile()) . ':' . $error->getLine()], JSON_THROW_ON_ERROR);
}
