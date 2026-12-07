<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../compiler/boot.php';
use scpp\compiler\{Project_Compiler, Incremental_Preparation, entry_target};

// Pass a temporary directory. Each case contains the same 128 helper declarations.
$root = $argv[1];
$target = new entry_target(31);
$cases = [];
foreach ([0, 1, 129] as $reachable) {
	$app = "$root/case$reachable";
	if (!mkdir($app)) throw new RuntimeException("Cannot create $app");
	file_put_contents("$app/module.json", '{"name":"app"}');
	file_put_contents("$app/main.phs", 'return 0;');
	$source = '';
	for ($i = 0; $i < 128; ++$i) {
		$next = $i === 127 ? '1' : 'h' . ($i + 1) . '()';
		$source .= "function h$i():int {return $next;}\n";
	}
	$result = $reachable === 129 ? 'h0()' : '1';
	$source .= "function worker(segment<int> \$s):int {return $result;}";
	$launch = $reachable ? '$r=mt_join(worker(segment($v,0,1)));return $r[0];' : 'return 0;';
	file_put_contents("$app/base.phs", $source . 'function launch(vector<int> &$v):int {' . $launch . '}');
	$cases[$reachable] = ['compiler' => new Project_Compiler(), 'session' => null, 'edit' => [], 'noop' => []];
}

function cpu_us(): int
{
	$r = getrusage();
	return ($r['ru_utime.tv_sec'] + $r['ru_stime.tv_sec']) * 1000000 + $r['ru_utime.tv_usec'] + $r['ru_stime.tv_usec'];
}

for ($i = 0; $i < 14; ++$i) {
	foreach (($i % 2 ? [129, 1, 0] : [0, 1, 129]) as $reachable) {
		$app = "$root/case$reachable";
		$case = &$cases[$reachable];
		file_put_contents("$app/edit.phs", "function quiet():int {return $i;}");
		touch("$app/edit.phs", time() + $i);
		clearstatcache();
		foreach (['edit', 'noop'] as $mode) {
			$session = $case['compiler']->frontend($app, $case['session']);
			$start = cpu_us();
			$counts = Incremental_Preparation::prepare($session, $target);
			$elapsed = cpu_us() - $start;
			if ($i >= 2) {
				if ($counts->prepared !== ($mode === 'edit' ? 1 : 0)) throw new LogicException('Unexpected prepared body count');
				$case[$mode][] = $elapsed;
			}
			$case['session'] = $session;
		}
		unset($case);
	}
}
foreach ($cases as $reachable => $case) {
	foreach (['edit', 'noop'] as $mode) {
		$samples = $case[$mode];
		sort($samples);
		echo $reachable, ' reachable bodies, ', $mode, ': ', ($samples[5] + $samples[6]) / 2, " us median preparation CPU\n";
	}
}
