<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../../boot.php';
require_once __DIR__ . '/../../05_backend/emit_cpp/program.php';

/** Collect decision sites while preparing the same source with each physical convention. */
function check_routes(bool $projected, bool $shared): void
{
	Generic_Policy::select_compact($projected);
	Generic_Policy::select_projected_locals($projected);
	putenv('SCPP_GENERIC_VISIBILITY=shared');
	putenv('SCPP_SHARED_GENERICS=' . ($shared ? 'unified' : '0'));
	$source = file_get_contents(__DIR__ . '/counts.phs') . <<<'PHS'

$x int=1;
echo assigned<int>($x,$x),stored<int>($x,$x),added<int>($x,$x),updated<int>($x,$x),
    small<int>($x),large<int>($x),relay<int>($x,$x),forward<int>($x);
return 8;
PHS;
	$events = [];
	$observe = static function (ast_node $site, string $route, string $reason, string $scope, int $line) use (&$events): void {
		if ($site->source()->path !== 'main.phs' || $site->byte_start() < 0 || !$scope || !$line) {
			throw new \RuntimeException("Incomplete route origin for $reason");
		}
		$name = $site instanceof ast_function_declaration ? $site->name() : $site->source_text();
		$events[$route][$reason][$name] = true;
	};
	Generic_Routes::observe($observe, static function () use ($source, &$entry): void {
		$publication = new Symbol_Publication();
		$file = (new Source_Frontend())->collect(new source_file('main.phs', $source, flavor::php),
			$publication, new type_availability(['runtime-numeric'], true));
		$files = ['entry'=>$file];
		$entry = Program_Preparation::prepare('entry', $files, new entry_target(31), $publication->publish($files))->entry;
	});
	$unit = (new Lowering_Publication($entry))->finish()[''];
	$algorithms = array_keys($unit->algorithms);
	sort($algorithms);
	$expected = $projected ? ['small','stored','updated'] : ['relay','small','stored','updated'];
	if ($algorithms !== ($shared ? $expected : [])) throw new \RuntimeException(json_encode($algorithms));
	$actual = [];
	foreach ($entry->file->functions() as $family) {
		if (!$family->is_generic_template()) continue;
		foreach ($entry->file->generic_implementations($family) as $implementation) {
			$actual[$implementation->shared_body ? 'bridge' : 'concrete'][] = $family->name();
		}
	}
	foreach (['bridge','concrete'] as $route) {
		$names = $actual[$route] ?? [];
		$reported = array_keys(array_merge(...array_values($events[$route] ?? [])));
		sort($reported);
		sort($names);
		if ($names !== $reported) throw new \RuntimeException(json_encode([$route,$names,$events]));
	}
	if (!$shared) {
		if (count($events['concrete']['policy.disabled'] ?? []) !== 8) throw new \RuntimeException('Expected eight forced bodies');
		return;
	}
	foreach (['element.value_form'=>['$x=$y','$x+=$y'], 'element.constant_range'=>['200'],
		'plan.child_summary'=>['forward'], 'plan.missing_summary'=>['added','assigned','large']] as $reason => $sites) {
		foreach ($sites as $site) {
			if (!isset($events['declined'][$reason][$site])) throw new \RuntimeException("Missing $reason at $site");
		}
	}
	if ($projected && !isset($events['declined']['plan.scratch_forwarding']['relay'],
		$events['bridge']['function.record']['updated'], $events['bridge']['function.record']['small'])) {
		throw new \RuntimeException('Lost projected forwarding or record bridge evidence');
	}
}

/** A method with a selected result currently loses its summary, unlike a direct field return. */
function check_method_routes(): void
{
	putenv('SCPP_SHARED_GENERICS=unified');
	$source = <<<'PHS'
data struct Duo<A,B> {
    public A $a;
    public B $b;
    public function direct<C>(C $unused):A { return $this->a; }
    public function selected<C>(C $unused):A { return true ? $this->a : $this->a; }
}
$p Duo<int,bool> = {a:1,b:false};
echo $p->direct<int>(4), $p->selected<int>(4);
return 8;
PHS;
	$events = [];
	$observe = static function (ast_node $site, string $route, string $reason) use (&$events): void {
		if ($site instanceof ast_function_declaration) $events[($site->generic_method_origin ?? $site)->short_name][$route][$reason] = true;
	};
	Generic_Routes::observe($observe, static function () use ($source): void {
		$entry = (new Source_Frontend())->prepare(new source_file('main.phs', $source, flavor::php), new entry_target(31));
		(new Lowering_Publication($entry))->finish();
	});
	if (!isset($events['direct']['shared']['plan.bound'], $events['selected']['declined']['method.summary'],
		$events['selected']['concrete']['method.instance']) || isset($events['direct']['concrete'])) {
		throw new \RuntimeException(json_encode($events));
	}
}

foreach ([false, true] as $projected) {
	check_routes($projected, true);
	check_routes($projected, false);
}
check_method_routes();

// An aborted inner observer must restore the outer one. A later unobserved
// preparation must have no access to either observer.
$sample = new source_file('resume.phs', 'function serve<T>(T $x):T {return $x;} echo serve<int>(8);return 8;', flavor::php);
$outer = $inner = 0;
$prepare = static fn() => (new Source_Frontend())->prepare($sample, new entry_target(31));
Generic_Routes::observe(static function () use (&$outer): void {
	++$outer;
}, static function () use ($prepare, &$inner): void {
	try {
		Generic_Routes::observe(static function () use (&$inner): void {
			++$inner;
			throw new \RuntimeException('interrupt');
		}, $prepare);
	} catch (\RuntimeException $error) {
		if ($error->getMessage() !== 'interrupt') throw $error;
	}
	$prepare();
});
$prepare();
if ($outer !== 1 || $inner !== 1) throw new \RuntimeException('Observer escaped preparation');
echo "Shared plans, rejected expressions, forwarding, bridges and forced bodies accounted for\n";
