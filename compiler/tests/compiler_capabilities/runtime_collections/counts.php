<?php

declare(strict_types=1);

// List the reviewed API, independently of provider metadata and helper symbols.
$api = [
	'RuntimeVector' => ['size', 'capacity', 'has', 'reserve', 'append', 'at', 'replace', 'compact', 'clear', 'resize', 'remove'],
	'RuntimeHash' => ['size', 'key_at', 'value_at', 'position', 'has', 'at', 'reserve', 'replace', 'insert_initial', 'put', 'remove', 'clear'],
];

[, $publication, $symbols, $label] = $argv;
$interfaces = glob("$publication/*/interface.json");
if (count($interfaces) !== 1) throw new RuntimeException("Expected one installed publication for $label");
$records = json_decode(file_get_contents($interfaces[0]), true, flags: JSON_THROW_ON_ERROR)['records'];
if (array_diff_key($records, $api)) throw new RuntimeException("Unexpected exports in $label");
$expected = [];
foreach ($api as $record => $methods) {
	$actual = $records[$record]['methods'];
	if (array_diff(array_keys($actual), $methods) || array_diff($methods, array_keys($actual))) {
		throw new RuntimeException("Wrong method set for $record");
	}
	foreach ($methods as $method) {
		$symbol = $actual[$method]['symbol'];
		if (!str_starts_with($symbol, 'scpp_g_') || isset($expected[$symbol])) {
			throw new RuntimeException("Invalid or repeated symbol for $record::$method");
		}
		$expected[$symbol] = "$record::$method";
	}
}
$nm = file_get_contents($symbols);
preg_match_all('/\bT (scpp_g_\w+)$/m', $nm, $matches);
$defined = array_count_values($matches[1]);
foreach ($expected as $symbol => $method) {
	if (($defined[$symbol] ?? 0) !== 1) throw new RuntimeException("Expected one $method implementation in $label");
}
if (count(array_diff_key($defined, $expected)) !== 3) throw new RuntimeException("Unexpected helper count in $label");
if (preg_match('/\b[TtW] .*fn_Q_\w*Runtime(?:Vector|Hash)\w*/', $nm, $found)) {
	throw new RuntimeException("Concrete implementation in $label: $found[0]");
}
echo "$label exports=", count($expected), " extra-shared=", count(array_diff_key($defined, $expected)), " concrete=0";
if (isset($argv[4])) {
	$files = array_merge(glob("$argv[4]/units/app/*.cpp"), glob("$argv[4]/*.ll"));
	$calls = [];
	$text = '';
	foreach ($files as $file) $text .= file_get_contents($file);
	foreach ($expected as $symbol => $method) {
		$n = preg_match_all('/^\s*(?!extern|declare|define).*\b' . preg_quote($symbol, '/') . '\(/m', $text);
		if ($n) $calls[$method] = $n;
	}
	if (!$calls) throw new RuntimeException("No shared calls emitted in $label");
	if (isset($argv[5])) {
		foreach (['RuntimeVector::append', 'RuntimeVector::at', 'RuntimeHash::put', 'RuntimeHash::at'] as $method) {
			if (($calls[$method] ?? 0) !== (int)$argv[5]) throw new RuntimeException("$label $method site count");
		}
	}
	$hooks = preg_match_all('/^(?:static void (?:acquire|release|copy|drop)_r_Scale|define internal void @g\.(?:copy|drop)\.r_Scale)/m', $text);
	$layouts = preg_match_all('/^@g_buffer_r_Scale[0-9]+ = private constant|^static constexpr scpp_generic::range_value g_element_r_Scale[0-9]+/m', $text);
	if (isset($argv[5]) && ($layouts !== (int)$argv[5] || $hooks)) throw new RuntimeException("Unexpected adapters in $label");
	if (!isset($argv[5]) && !str_ends_with($label, '-depth') && count($calls) !== count($expected)) {
		throw new RuntimeException("Unreached public methods in $label");
	}
	echo " sites=", array_sum($calls), " methods=", count($calls), " scale-hooks=$hooks record-layouts=$layouts";
}
echo "\n";
