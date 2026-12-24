<?php

declare(strict_types=1);
namespace scpp\compiler;

$compiler = dirname(__DIR__, 4);
require_once "$compiler/boot.php";
require_once "$compiler/types/library_record.php";
foreach (['lowering/scalars', 'emit_cpp/unit', 'emit_llvm/unit'] as $file) {
	require_once "$compiler/05_backend/$file.php";
}

function expect_sparse(bool $condition, string $reason): void
{
	if (!$condition) {
		throw new \RuntimeException($reason);
	}
}

/** Pin the nested operation budget without tying the boundary to a source method's incidental cost. */
function check_sparse_budget(structured_unit $unit): void
{
	$key = 'SparseProbe::probe';
	$plan = $unit->algorithms[$key];
	$body = clone $unit->operations[$key];
	$word = new scalar_store(new scalar_place('slot'), 0);
	$markers = array_fill(0, 100, new lowered_label('marker', 0));
	foreach ([160, 161] as $size) {
		$nested = new structured_region('body', array_fill(0, $size, $word));
		$body->instructions = [new structured_region('while', [...$markers, $nested])];
		$accepted = Sparse_Provider_Loop::bindings($plan, $body) !== [];
		expect_sparse($accepted === ($size === 160), "Unexpected guard decision at $size steps");
	}
	$body->instructions = [new structured_region('body', [$word])];
	expect_sparse(!Sparse_Provider_Loop::bindings($plan, $body), 'Guarded a straight-line operation');
}

/** Check the same prepared method through both emitters and the independent optimization controls. */
function check_sparse_emission(string $manifest, bool $guard, bool $direct, bool $borrow, ?string $out = null): void
{
	Generic_Policy::select_sparse($guard, $direct, $borrow);
	$session = (new Module_Loader())->load($manifest);
	$session->configure_library($session->entry->name, []);
	foreach ($session->entry->sources as $source) {
		$session->authorize_buffer_operations($source);
	}
	$program = (new Program_Frontend())->prepare($session, new entry_target(31));
	$units = (new Lowering_Publication($program, []))->finish();
	$unit = reset($units);
	expect_sparse(count($unit->algorithms) === 15, 'Expected thirteen shared table methods and two observers');
	$expected = [
		'SparseProbe::position' => ['eq1' => 'g_key_equal_word', 'hash1' => 'g_key_hash_word'],
		'SparseProbe::probe' => ['eq1' => 'g_key_equal_word'],
	];
	expect_sparse($unit->provider_loops === ($guard ? $expected : []), 'Unexpected provider specialization');
	if ($guard) {
		check_sparse_budget($unit);
	}
	$visit = $unit->operations['SparseProbe::matches'];
	$clear = $unit->operations['SparseProbe::survives_clear'];
	expect_sparse(count($visit->forwarded_storage) === ($borrow ? 0 : 2), 'Wrong visit snapshot count');
	expect_sparse(array_values($clear->forwarded_storage) === ['d0'], 'Clear invalidates the borrowed value');

	$cpp = new Scalar_Cpp(true);
	$llvm = new Scalar_Llvm(true);
	$cpp->unit($unit);
	$llvm->unit($unit);
	$source = $cpp->finish();
	$ir = $llvm->finish();
	if ($out !== null) {
		$id = Lowered_Declarations::symbol($unit->algorithms['SparseProbe::position']->link_name);
		file_put_contents("$out/position.hpp", "#define SCPP_POSITION scpp_g_$id\n");
		file_put_contents("$out/table.cpp", $source);
		file_put_contents("$out/table.ll", $ir);
	}
	expect_sparse(substr_count($source, '[[clang::noinline]] body_') === ($guard ? 2 : 0), 'C++ fallback count');
	expect_sparse(substr_count($ir, 'define internal void @body_') === ($guard ? 2 : 0), 'LLVM fallback count');
	expect_sparse(str_contains($source, 'hash1 == &g_key_hash_word') === $guard, 'C++ paired hash guard');
	expect_sparse(str_contains($ir, 'icmp eq ptr %hash1, @g_key_hash_word') === $guard, 'LLVM paired hash guard');
	expect_sparse(str_contains($source, 'if (!child->copy)') === $direct, 'C++ live transfer');
	expect_sparse(str_contains($ir, 'call void @llvm.memmove.') === $direct, 'LLVM live transfer');
	expect_sparse(str_contains($source, '= scpp_replace_live('), 'Missing managed C++ replacement');
	expect_sparse(str_contains($ir, 'call i64 @scpp_replace_live('), 'Missing managed LLVM replacement');
	expect_sparse(str_contains($source, 'ext_vector_type(16)') && str_contains($source, 'scpp_ir::buffer_failure(1)'),
		'Missing C++ checked group or slot');
	expect_sparse(str_contains($ir, 'load <16 x i8>') && str_contains($ir, 'icmp ult i8'), 'Missing checked group or slot');
}

$dir = sys_get_temp_dir() . '/rt2-backend-' . bin2hex(random_bytes(8));
mkdir($dir);
try
{
	Generic_Policy::select_compact(true);
	$table = file_get_contents(__DIR__ . '/../provider/table.phs');
	$table = str_replace('where K:HashKey', 'where K:HashKey,V:HashKey', $table);
	$table = substr($table, 0, strrpos($table, '}')) . file_get_contents(__DIR__ . '/../provider/visit.inc') . "}\n";
	file_put_contents("$dir/table.phs", $table);
	file_put_contents("$dir/module.json", '{"kind":"library","name":"sparse_lib","sources":["table.phs"]}');
	check_sparse_emission("$dir/module.json", true, true, true, $argv[1] ?? null);
	check_sparse_emission("$dir/module.json", false, true, false);
	check_sparse_emission("$dir/module.json", true, false, true);
}
finally {
	unlink("$dir/table.phs");
	unlink("$dir/module.json");
	rmdir($dir);
}
echo "Sparse lowering and backend checks passed\n";
