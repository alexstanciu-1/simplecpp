<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../05_backend/emit_cpp/program.php';

/** Keep the same authored owner operations on both implementation routes. */
function operations_source(string $source, bool $shared): string
{
	return $shared ? $source : preg_replace('/^function (\w+)</m', '#[Specialize] function $1<', $source);
}

// The old item's destructor must see item 2 already published. Its own write of
// item 3 must survive the outer assignment. An expired weak observer cannot revive item 1.
$source = <<<'PHS'
	class Registry {
		public ?Item $current = null;
		public int $observed = 0;
	}
	class Item {
		public int $id;
		public weak<Registry> $registry;
		public weak<Item> $watch;
		public function __construct(int $id) { $this->id = $id; }
		public function __destruct() {
			echo "D", $this->id;
			if ($this->id === 1) {
				if (lock($this->watch) !== null) { echo "alive"; }
				$owner = lock($this->registry);
				if ($owner !== null && $owner->current !== null) {
					$owner->observed = $owner->current->id;
					$owner->current = new Item(3);
				}
			}
		}
	}
	function publish<T>(T &$target, const T &$incoming):void { $target = $incoming; }
	function snapshot<T>(const T &$value):T { return $value; }
	function stage<T>(T &$target, const T &$incoming):void { $target = snapshot<T>($incoming); }
	function run(bool $staged):int {
		$owner = new Registry();
		$owner->current = new Item(1);
		$owner->current->registry = weak($owner);
		$watch = weak($owner->current);
		$owner->current->watch = $watch;
		if ($staged) { stage<?Item>($owner->current, $owner->current); }
		else { publish<?Item>($owner->current, $owner->current); }
		if (lock($watch) === null || $owner->observed !== 0) { return 1; }
		echo "A";
		$incoming ?Item = new Item(2);
		if ($staged) { stage<?Item>($owner->current, $incoming); }
		else { publish<?Item>($owner->current, $incoming); }
		if ($owner->observed !== 2 || $owner->current->id !== 3 || lock($watch) !== null) { return 2; }
		echo "R", $owner->current->id;
		$incoming = null;
		$owner->current = null;
		return 8;
	}
	if (run(false) !== 8) { return 3; }
	echo "|";
	return run(true);
	PHS;
$expected = 'AD1R3D2D3|AD1R3D2D3';
if (($argv[1] ?? null) === '--llvm') {
	require_once __DIR__ . '/physical_operations_llvm.php';
	if ($argc !== 5) throw new \RuntimeException('Expected --llvm WORK STAGED_RUNTIME_2_ROOT LLVM_SDK_ROOT');
	verify_llvm_operations($argv[2], $argv[3], $argv[4], $source, $expected);
	return;
}

$fixtures = [];
putenv('SCPP_GENERIC_VISIBILITY=shared');
foreach (['concrete'=>0, 'shared'=>1] as $route => $shared) {
	$body = operations_source($source, (bool)$shared);
	$entry = (new Source_Frontend())->prepare(new source_file('operations.phs', $body, flavor::php), new entry_target(31));
	$unit = (new Lowering_Publication($entry))->finish()[''];
	$calls = 0;
	foreach ($unit->symbols as $symbol) $calls += count($symbol->body->shared_calls ?? []);
	if ($calls !== 4 * $shared || array_keys($unit->algorithms) !== ($shared ? ['publish', 'snapshot', 'stage'] : [])) {
		throw new \RuntimeException("Expected both aliased and distinct calls on the $route route");
	}
	$emitter = new Scalar_Cpp(cross_unit: true, entry_digits: $entry->target->digits);
	$emitter->unit($unit);
	$fixtures[$route] = ['cpp'=>$emitter->finish_standalone(), 'stdout_hex'=>bin2hex($expected), 'stderr'=>''];
}
if (isset($argv[1])) file_put_contents($argv[1], json_encode($fixtures, JSON_THROW_ON_ERROR));
echo "Concrete and shared owner replacement lowered\n";
