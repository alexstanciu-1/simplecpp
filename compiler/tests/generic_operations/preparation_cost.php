<?php

declare(strict_types=1);
namespace scpp\compiler;

// Focused comparison only. Include frontend collection and publication in each fresh preparation.
require __DIR__ . '/semantic.php';
Generic_Policy::select_projected_locals(true);
Generic_Policy::select_compact(true);
$source = <<<'PHS'
function leaf<T>(T $x):T where T:Integer {return $x+1;}
function relay<T>(T $x):T where T:Integer {return leaf<T>($x);}
echo relay<int>(2);
PHS;
for ($i = 0; $i < 5; ++$i) prepare_operations($source);
$times = [];
for ($i = 0; $i < 51; ++$i) {
	gc_collect_cycles();
	$start = hrtime(true);
	prepare_operations($source);
	$times[] = hrtime(true) - $start;
}
sort($times);
printf("Median %.3f ms, process peak %d bytes\n", $times[25] / 1e6, memory_get_peak_usage());
