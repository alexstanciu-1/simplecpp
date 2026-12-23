<?php
declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../../boot.php';

$root = $argv[1];
mkdir($root);
file_put_contents("$root/module.json", '{"name":"app","general_api":true,"sources":["main.phs"]}');
$bind = '$v = __scpp_bytes($s); ';
$tail = 'return __scpp_length($v);';
$cases = [
	'ordinary app' => $bind . $tail,
	'mutable owner' => $bind . $tail,
	'alias' => $bind . $tail,
	'temporary' => '$v = __scpp_bytes($s . "x"); ' . $tail,
	'copy' => $bind . '$x = $v; ' . $tail,
	'rebind' => $bind . '$v = __scpp_bytes($s); ' . $tail,
	'escape' => $bind . 'return $v;',
	'write' => $bind . '$v[0] = $s[0]; ' . $tail,
	'global write' => $bind . '\$outside = "new"; ' . $tail,
	'owner write' => $bind . '$s = ""; ' . $tail,
	'capture' => $bind . '$f = fn():byte => $v[0]; ' . $tail,
	'call' => $bind . '$i = unknown(); ' . $tail,
	'output alias' => $bind . '__scpp_push($s, $v[0]); ' . $tail,
	'implicit narrowing' => $bind . '$out string = ""; __scpp_push($out, 256); ' . $tail,
	'wrong needle' => $bind . 'return __scpp_find_byte($v, 255, 0);',
	'wrong offset' => $bind . 'return __scpp_find_byte($v, $v[0], $v[0]);',
	'wrong region' => $bind . 'return (int)__scpp_matches($v, $s, 0);',
	'valid' => $bind . '$w = __scpp_slice($v, 0, 0); return __scpp_length($w);',
];
foreach ($cases as $name => $case) {
	$parameter = $name === 'mutable owner' ? 'string &$s' : 'const string &$s';
	if ($name === 'alias') $parameter .= ', string &$other';
	file_put_contents("$root/main.phs", "global \$outside string = \"old\"; function unknown():int {return 1;} function test($parameter):int { $case } return 0;");
	$session = (new Module_Loader())->load("$root/module.json");
	if ($name !== 'ordinary app') $session->authorize_byte_operations($session->entry->entry);
	try {
		(new Program_Frontend())->prepare($session, new entry_target(31));
		if ($name !== 'valid') throw new \RuntimeException("Unexpected admission of $name");
	} catch (diagnostic|diagnostic_group $e) {
		if ($name === 'valid') throw $e;
		echo "$name ", $e->getMessage(), "\n";
	}
}
