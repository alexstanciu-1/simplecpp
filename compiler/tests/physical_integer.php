<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../05_backend/emit_cpp/program.php';

/** Keep the same numeric module visibility for successful and rejected applications. */
function integer_entry(string $source): prepared_entry
{
	$publication = new Symbol_Publication();
	$file = (new Source_Frontend())->collect(new source_file('main.phs', $source, flavor::php),
		$publication, new type_availability(['runtime-numeric'], true));
	$files = ['entry'=>$file];
	return Program_Preparation::prepare('entry', $files, new entry_target(31), $publication->publish($files))->entry;
}

/** Reject arithmetic lacking a shared Integer domain before lowering an application. */
function reject_integer(string $source, string $reason): void
{
	try {
		integer_entry($source);
	} catch (diagnostic|diagnostic_group $error) {
		if (!str_contains($error->getMessage(), $reason)) throw $error;
		return;
	}
	throw new \RuntimeException("Expected $reason");
}

Generic_Policy::select_compact(true);
Generic_Policy::select_projected_locals(true);
putenv('SCPP_GENERIC_VISIBILITY=shared');
reject_integer('function cross<T,U>(T $a,U $b):int where T:Integer,U:Integer {return $a+$b;}
	echo cross<byte,byte>((byte)1,(byte)2);', 'Unsupported binary operands');
$numeric = 'function number<T>(T $x):int where T:Integer {return (int)$x;}';
reject_integer($numeric . ' enum Small:int {case A=1;} echo number<Small>(Small::A);', 'must satisfy Integer: Small');
reject_integer($numeric . ' $word uint64=stable_hash_string_u64("a"); echo number<uint64>($word);', 'must satisfy Integer: uint64');

$fixtures = [];
$source = file_get_contents(__DIR__ . '/physical_integer/main.phs');
$specialized = preg_replace('/^function (\w+)</m', '#[Specialize] function $1<', $source);
foreach (['concrete'=>$specialized, 'shared'=>$source] as $route => $body) {
	$entry = integer_entry($body);
	$unit = (new Lowering_Publication($entry))->finish()[''];
	$algorithms = array_keys($unit->algorithms);
	sort($algorithms);
	$expected = ['apply', 'combine', 'divide', 'mixed_width', 'narrow', 'step'];
	if ($algorithms !== ($route === 'shared' ? $expected : [])) {
		throw new \RuntimeException("Wrong integer implementations on $route route");
	}
	$emitter = new Scalar_Cpp(cross_unit: true, entry_digits: 31);
	$emitter->unit($unit);
	$cpp = $emitter->finish_standalone();
	if ($route === 'shared') {
		foreach (['apply', 'divide', 'narrow'] as $name) {
			$calls = $unit->operations[$name]->shared_calls;
			if (count($calls) !== 1 || $calls[0]->name !== 'step' || count($calls[0]->bindings) !== 2
				|| array_column($calls[0]->bindings, 'name') !== ['d0', 'slot1']
				|| array_column($calls[0]->bindings, 'role') !== [descriptor_role::parameter, descriptor_role::parameter]) {
				throw new \RuntimeException("Expected one RHS call on the counter's slot in $name");
			}
		}
		foreach (['u8, &g_element_i8', 'i8, &g_element_u8'] as $order) {
			if (substr_count($cpp, "scpp_g_combine(&g_element_$order,") !== 1) {
				throw new \RuntimeException("Lost independent integer descriptors for $order");
			}
		}
	}
	$fixtures[$route] = ['cpp'=>$cpp, 'stdout_hex'=>bin2hex('253|3|54|25398|2'), 'stderr'=>''];
}
if (isset($argv[1])) file_put_contents($argv[1], json_encode($fixtures, JSON_THROW_ON_ERROR));
echo "Integer descriptor order, nested width and RHS calls passed\n";
