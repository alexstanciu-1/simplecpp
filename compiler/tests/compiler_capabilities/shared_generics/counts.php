<?php

declare(strict_types=1);

use scpp\compiler\{entry_target, Lowering_Publication, Module_Loader, Program_Frontend, Scalar_Cpp, Scalar_Llvm};

require_once __DIR__ . '/../specialize.php';
require_once __DIR__ . '/../../../boot.php';
require_once __DIR__ . '/../../../05_backend/lowering/scalars.php';
require_once __DIR__ . '/../../../05_backend/emit_cpp/unit.php';
require_once __DIR__ . '/../../../05_backend/emit_llvm/unit.php';

// The comparison helper leaves existing attributes, ordinary methods and quoted examples alone.
$sample = <<<'PHS'
function free_call<T>(T $x):T {return $x;}
data struct Box<T> {
    public T $value;
    private function read():T {return $this->value;}
    #[Specialize] public function take<U>(U $x):U {return $x;}
}
class Plain { public function example():string {return "function quoted<T>";} }
// function comment<T>
PHS;
$reference = specialize_fixture($sample);
if (substr_count($reference, '#[Specialize]') !== 3 || !str_contains($reference, '#[Specialize] private function read')
	|| !str_contains($reference, '#[Specialize] function free_call') || specialize_fixture($reference) !== $reference)
	throw new RuntimeException('Invalid explicit specialization fixture');

$root = $argv[1] . '/counts';
mkdir($root);
file_put_contents("$root/module.json", '{"entry":"main.phs","general_api":true,"dependencies":{"runtime":{"modules":["numeric"]}}}');
foreach (['int float string int', 'int int8 int16 int32 byte uint16 uint32', 'int int8 int16 int32 byte uint16 uint32', 'int int int int int int int', 'pairs'] as $row => $shape) {
	$types = explode(' ', $shape);
	$constraints = $row === 2 ? 'Copyable, Equatable, Movable, DefaultConstructible' : 'Copyable';
	$s = 'function relay<T>(T $x):T where T: ' . $constraints . ' {return $x;} '
		. 'function outer<T>(T $x):T where T: ' . $constraints . ' {return relay<T>($x);} ';
	foreach ($types as $i => $t) $s .= "function check$i($t \$x):$t {return outer<$t>(\$x);} ";
	if ($shape === 'pairs') {
		$types = ['int int', 'int string', 'string int', 'string string', 'int int'];
		$s = 'function second<A,B>(A $a,B $b):B {return $b;} function pick<T,U>(T $x,U $y):T {return second<U,T>($y,$x);} ';
		foreach ($types as $i => $pair) {
			[$a, $b] = explode(' ', $pair);
			$s .= "function check$i($a \$x,$b \$y):$a {return pick<$a,$b>(\$x,\$y);} ";
		}
	}
	foreach ([0, 1] as $mode) {
		file_put_contents("$root/main.phs", ($mode ? $s : specialize_fixture($s)) . 'return 0;');
		$program = (new Program_Frontend())->prepare((new Module_Loader())->load("$root/module.json"), new entry_target(31));
		$units = (new Lowering_Publication($program))->finish();
		$count = count(array_unique($types));
		$bindings = $prepared = 0;
		foreach ($program->files as $file) foreach ($file->functions() as $fn) {
			foreach ($file->generic_implementations($fn) as $binding) {
				++$bindings;
				if ($binding->optional_body() !== null) ++$prepared;
			}
		}
		if ($bindings !== ($mode ? 0 : 2*$count) || $prepared !== ($mode ? 0 : 2*$count)) throw new RuntimeException("unexpected $bindings bindings, $prepared concrete bodies");
		$calls = $algorithms = $descriptors = 0;
		foreach ($units as $unit) {
			$algorithms += count($unit->algorithms);
			$descriptors += count($unit->descriptors);
			foreach ($unit->symbols as $symbol) $calls += count($symbol->body->shared_calls ?? []);
		}
		// Pairs carry two physical Element descriptors and their two copy providers.
		$kinds = [5, 11, 11, 2, 4][$row];
		if ($calls !== $mode * count($types) || $algorithms !== 2 * $mode || $descriptors !== $mode * $kinds) {
			throw new RuntimeException("Unexpected calls $calls, algorithms $algorithms, descriptors $descriptors");
		}
		foreach ([Scalar_Cpp::class, Scalar_Llvm::class] as $backend) {
			$text = '';
			foreach ($units as $unit) {
				$emitter = new $backend(true);
				$emitter->unit($unit);
				$text .= $emitter->finish();
			}
			$shared = preg_match_all('/^(?:extern "C" (?:__attribute__[(][(]always_inline[)][)] )?void |define void @)scpp_g_.*\{$/m', $text);
			$typed = preg_match_all('/^.*fn_Q_.*_generic_.*\) (?:personality [^{]+)?\{$/m', $text);
			if ($shared !== 2*$mode || $typed !== ($mode ? 0 : $bindings)) throw new RuntimeException("Unexpected $backend counts $typed, $shared");
			echo "$backend row $row mode $mode calls $calls shared $shared typed $typed instances $bindings prepared $prepared descriptors $descriptors bytes ", strlen($text), "\n";
		}
	}
}

// Mutual recursion has no base case in this shape. Verify closure without executing it.
file_put_contents("$root/main.phs", <<<'PHS'
function cycle<T>(const T &$x):T {return recur<T>($x);}
function recur<U>(U $x):U {return cycle<U>($x);}
function check(int $x):int {return cycle<int>($x);}
return 0;
PHS);
$program = (new Program_Frontend())->prepare((new Module_Loader())->load("$root/module.json"), new entry_target(31));
foreach ((new Lowering_Publication($program))->finish() as $unit) {
	if (count($unit->algorithms) !== 2) throw new RuntimeException('Lost recursive algorithms');
	foreach ($unit->algorithms as $plan) {
		if ($plan->needs !== [0] || array_keys($plan->projections()) !== ['d0'] || count($plan->edges) !== 1) throw new RuntimeException('Missing transitive descriptor');
	}
}

// A worker must reject a reference further down an otherwise by-value chain.
$worker = <<<'PHS'
function borrowed<T>(const T &$x):T {return $x;}
function relay<T>(T $x):T {return borrowed<T>($x);}
$n vector<int> = [3];
$jobs vector<int> = parallel {
    job (read: $seg = segment($n,0,1)) {return relay<int>($seg[0]);}
};
return 0;
PHS;
foreach ([specialize_fixture($worker), $worker] as $source) {
	file_put_contents("$root/main.phs", $source);
	try {
		(new Program_Frontend())->prepare((new Module_Loader())->load("$root/module.json"), new entry_target(31));
		throw new RuntimeException('Worker accepted a forwarded borrow');
	} catch (scpp\compiler\diagnostic|scpp\compiler\diagnostic_group $error) {
		if (!str_contains($error->getMessage(), 'worker helper requires scalar or segment parameters')) throw $error;
	}
}
