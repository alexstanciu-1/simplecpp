<?php

declare(strict_types=1);

use scpp\compiler\{entry_target, Module_Loader, Program_Frontend};

require_once __DIR__ . '/../../../boot.php';

// Preparation only. Rebuild the input graph independently for every sample.
$root = $argv[1];
file_put_contents("$root/module.json", '{"entry":"main.phs","general_api":true,"dependencies":{"runtime":{"modules":["numeric"]}}}');
$body = '';
for ($i = 0; $i < 100; ++$i) {
	$body .= 'function read' . $i . '<T>(const vector<T> &$x):T {return $x[0];}'
		. 'function call' . $i . '(const vector<int> &$x):int {return read' . $i . '<int>($x);}'
		. 'function get' . $i . '(const hash<int,string> &$h, string $k):int {return $h[$k];}';
}
file_put_contents("$root/main.phs", $body . 'return 0;');
$input = (new Module_Loader())->load("$root/module.json");
$start = hrtime(true);
$program = (new Program_Frontend())->prepare($input, new entry_target(31));
echo json_encode([(hrtime(true) - $start) / 1e6, memory_get_usage(), memory_get_peak_usage()]), "\n";
