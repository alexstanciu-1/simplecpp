<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../05_backend/emit_cpp/program.php';
require_once __DIR__ . '/../host/compilation.php';

/** Compare emitted units independently of the directory containing the bundle.
 * @return array<string,string>
 */
function symbolic_units(string $directory): array
{
	$units = [];
	foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory)) as $file) {
		if (in_array($file->getExtension(), ['cpp', 'hpp', 'll'], true)) {
			$units[substr($file->getPathname(), strlen($directory))] = file_get_contents($file->getPathname());
		}
	}
	ksort($units);
	return $units;
}

/** Descriptor names, positions and kinds must follow binder order independently of argument order.
 * @param list<int> $slots
 */
function check_symbolic_abi(Incremental_Project $project, string $name, array $slots /** list<uint32> */): void
{
	$file = $project->session()->entry->sources["$name.phs"]->ast;
	$fn = array_find($file->functions(), static fn(ast_function_declaration $fn): bool => $fn->name() === $name);
	$plan = $fn->shared_plan;
	$expected = [];
	foreach ($slots as $slot) $expected["d$slot"] = [$slot, generic_projection::element];
	if ($plan === null || $plan->needs !== $slots || $file->generic_implementations($fn)) {
		throw new \RuntimeException("Missing shared body or incorrect descriptor demand for $name");
	}
	$actual = array_map(static fn(physical_projection $provider): array => $provider->tuple(), $plan->projections());
	if ($actual !== $expected) throw new \RuntimeException("Unexpected ordered projections for $name");
}

/** Only PHS spells an explicit generic application. Each entry flavor calls the same concrete bridge. */
function check_symbolic_edits(string $root, flavor $flavor, bool $llvm): void
{
	if (!is_dir($root)) mkdir($root, 0777, true);
	$main = 'main.' . $flavor->source_extension();
	$manifest = ['entry'=>$main, 'sources'=>[$main, 'bridge.phs', 'relay.phs', 'leaf.phs']];
	file_put_contents("$root/module.json", json_encode($manifest, JSON_THROW_ON_ERROR));
	file_put_contents("$root/$main", $flavor === flavor::python ? "return run_case(1, \"ok\")\n" : 'return run_case(1, "ok");');
	file_put_contents("$root/bridge.phs", 'function run_case(int $x,string $y):int { return relay<int,string>($x,$y); }');
	file_put_contents("$root/relay.phs", 'function relay<X,Y>(const X &$x, const Y &$y):int { return leaf<Y,X>($y,$x); }');
	$leaf = 'function both<P,Q>(P $p,Q $q):int {return 2;} function sink<T>(T $x):int {return 1;} '
		. 'function other<T>(T $x):int {return 3;} function leaf<A,B>(const A &$a, const B &$b):int { BODY }';
	$project = new Incremental_Project($root, "$root/resident", new entry_target(31), llvm: $llvm);
	$stamp = time();
	$relay = $bridge = null;
	$last = [];
	// Leaf A is relay Y. A change of binder can keep the same descriptor count.
	$edits = [
		['return 1;', [], []],
		['return sink<A>($a);', [0], [1]],
		['return other<A>($a);', [0], [1]],
		['return sink<B>($b);', [1], [0]],
		['return both<B,A>($b,$a);', [0, 1], [0, 1]],
		['return missing($a);', null, null],
		['return 1;', [], []],
	];
	foreach ($edits as $index => [$body, $direct, $forwarded]) {
		file_put_contents("$root/leaf.phs", str_replace('BODY', $body, $leaf));
		touch("$root/leaf.phs", ++$stamp);
		$fresh = "$root/fresh-$index";
		$errors = [];
		foreach ([$project, new Incremental_Project($root, $fresh, new entry_target(31), llvm: $llvm)] as $build) {
			try {
				$report = $build->run();
			}
			catch (diagnostic|diagnostic_group $error) {
				if ($direct !== null || !str_contains($error->getMessage(), 'Unknown function: missing')) throw $error;
				$errors[] = $error->getMessage();
				continue;
			}
			if ($direct === null) throw new \RuntimeException('Missing callee accepted');
			check_symbolic_abi($build, 'leaf', $direct);
			check_symbolic_abi($build, 'relay', $forwarded);
			if ($build === $project) $emitted = array_map(basename(...), $report['emitted_sources']);
		}
		$units = symbolic_units("$root/resident");
		if ($direct === null) {
			if ($errors[0] !== $errors[1] || $last !== $units) throw new \RuntimeException('Failure changed output or diagnostics');
			continue;
		}
		if (!$units || $units !== symbolic_units($fresh)) throw new \RuntimeException("Stale output at $root revision $index");
		$last = $units;
		$expected = $index === 2 ? ['leaf.phs'] : ['bridge.phs', 'leaf.phs', 'relay.phs'];
		if ($index === 0) $expected[] = $main;
		sort($expected);
		sort($emitted);
		if ($emitted !== $expected) throw new \RuntimeException("Unexpected invalidation at $root revision $index");
		$sources = $project->session()->entry->sources;
		$relay ??= $sources['relay.phs']->ast;
		$bridge ??= $sources['bridge.phs']->ast;
		$noop = $project->run();
		if ($relay !== $sources['relay.phs']->ast || $bridge !== $sources['bridge.phs']->ast
			|| $noop['preparation']['prepared'] !== 0 || $noop['emitted_sources']) {
			throw new \RuntimeException("Lost caller reuse at $root revision $index");
		}
	}
}

/** Changing the executing binder must restore its own width even when the ABI is unchanged. */
function check_integer_edits(string $root, flavor $flavor, bool $llvm): void
{
	if (!is_dir($root)) mkdir($root, 0777, true);
	$main = 'main.' . $flavor->source_extension();
	$manifest = ['entry'=>$main, 'sources'=>[$main, 'bridge.phs', 'width.phs'], 'dependencies'=>['runtime'=>['modules'=>['numeric']]]];
	file_put_contents("$root/module.json", json_encode($manifest, JSON_THROW_ON_ERROR));
	file_put_contents("$root/$main", $flavor === flavor::python ? "return run_width()\n" : 'return run_width();');
	file_put_contents("$root/bridge.phs", 'function run_width():int {$x byte = 250; $y int8 = 120; return width<byte,int8>($x,$y);}');
	$leaf = 'function width<A,B>(const A &$a,const B &$b):int where A:Integer,B:Integer {return BODY;}';
	$project = new Incremental_Project($root, "$root/resident", new entry_target(31), llvm: $llvm);
	$stamp = time();
	$last = [];
	$original = null;
	foreach (['($a+$a)+100*($b+$b)', '($b+$b)+100*($a+$a)', '($b+10)+($a+10)', '$a+$b', null, '($a+$a)+100*($b+$b)'] as $index => $body) {
		file_put_contents("$root/width.phs", $body === null ? '' : str_replace('BODY', $body, $leaf));
		touch("$root/width.phs", ++$stamp);
		$fresh = "$root/fresh-$index";
		$errors = [];
		foreach ([$project, new Incremental_Project($root, $fresh, new entry_target(31), llvm: $llvm)] as $build) {
			try {
				$build->run();
			}
			catch (diagnostic|diagnostic_group $error) {
				if ($index !== 3 && $index !== 4) throw $error;
				$errors[] = $error->getMessage();
				continue;
			}
			if ($index === 3 || $index === 4) throw new \RuntimeException('Expected an invalid Integer edit');
			$file = $build->session()->entry->sources['width.phs']->ast;
			$fn = array_find($file->functions(), static fn(ast_function_declaration $fn): bool => $fn->name() === 'width');
			if (!$fn->shared_plan) throw new \RuntimeException('Lost shared Integer body');
		}
		$units = symbolic_units("$root/resident");
		if ($errors) {
			if ($errors[0] !== $errors[1] || $last !== $units) throw new \RuntimeException('Stale Integer failure');
			continue;
		}
		if (!str_contains(implode('', $units), $llvm ? 'call void @scpp_g_width(' : 'scpp_g_width(&g_element_')) {
			throw new \RuntimeException("No shared call at $root revision $index");
		}
		if (!$units || $units !== symbolic_units($fresh) || $units === $last) throw new \RuntimeException("Stale width at $root revision $index");
		$original ??= $units;
		$last = $units;
	}
	if ($last !== $original || $project->run()['emitted_sources']) throw new \RuntimeException('Integer recovery changed output');
}

putenv('SCPP_SHARED_GENERICS=unified');
putenv('SCPP_GENERIC_VISIBILITY=shared');
foreach (['cpp', 'llvm'] as $backend) {
	foreach ([flavor::php, flavor::cpp, flavor::js, flavor::python] as $flavor) {
		$compact = Generic_Policy::select_compact(true);
		$projected = Generic_Policy::select_projected_locals(true);
		check_integer_edits("$argv[1]/integer/$backend/$flavor->name", $flavor, $backend === 'llvm');
		Generic_Policy::select_projected_locals($projected);
		Generic_Policy::select_compact($compact);
		check_symbolic_edits("$argv[1]/$backend/$flavor->name", $flavor, $backend === 'llvm');
	}
}
echo "Incremental symbolic projections passed\n";
