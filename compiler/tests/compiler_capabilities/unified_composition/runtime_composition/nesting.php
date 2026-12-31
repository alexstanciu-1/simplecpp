<?php

declare(strict_types=1);

// Emission probes retain exact known blockers. Only executable programs enter the sanitizer runner.
$root = $argv[1];
$compiler = $argv[2] ?? 'compiler';
$reference = realpath($compiler) !== realpath(__DIR__ . '/../../../..');
$local = 'Unsupported scalar lowering: scpp\\compiler\\ast_local_declaration';
$nested_table = $reference ? 'specialized' : 'shared';
$regex = str_contains(file_get_contents("$compiler/generated/types/vectors.php"),'class type_vector_vector_string ');
$cases = [
	'vector<int>' => ['emit','shared'],
	'vector<vector<int>>' => ['emit','shared'],
	'vector<vector<vector<int>>>' => ['emit','shared'],
	'vector<vector<S>>' => ['emit','shared'],
	'vector<vector<C>>' => ['emit','shared'],
	'hash<hash<int,string>,int>' => ['emit',$nested_table],
	'vector<vector<string>>' => ['emit',$regex ? 'Unsupported scalar lowering: scpp\\compiler\\ast_function_declaration' : 'shared'],
	'hash<vector<S>,string>' => [$local, $reference ? 'Unavailable collection parameter storage' : $local],
	'vector<hash<int,int>>' => ['Unsupported vector element','Unsupported vector element'],
	'vector<hash<vector<S>,string>>' => ['Unsupported vector element','Unsupported vector element'],
	'vector<hash<vector<int>,string>>' => ['Unsupported vector element','Unsupported vector element'],
	'hash<int8,int>' => ['Unavailable runtime specialization','Unavailable runtime specialization'],
];
$cases_live = [
	'vector<vector<int>>' => ['', '[[17]]', '$y[0][0]', 'shared'],
	'vector<vector<vector<int>>>' => ['', '[[[17]]]', '$y[0][0][0]', 'shared'],
	'vector<vector<S>>' => ['$s S = {n:17};', '[[$s]]', '$y[0][0]->n', 'shared'],
	'hash<hash<int,string>,int>' => ['', '[0=>["x"=>17]]', '$y[0]["x"]', $nested_table],
];
$programs = [];
foreach ($cases as $type => [$empty,$round]) {
	$programs[] = [$type,false,'','[]','count($x)',0,$empty];
	$programs[] = [$type,true,'','[]','count($y)',0,$round];
}
foreach ($cases_live as $type => [$init,$value,$read,$route]) $programs[] = [$type,true,$init,$value,$read,17,$route];
$manifest = '{"entry":"main.phs","sources":["main.phs"],"general_api":true,"dependencies":{"runtime":{"modules":["numeric"]}}}';
if ($reference) putenv('SCPP_SHARED_GENERICS=unified');
putenv('SCPP_GENERIC_VISIBILITY=visible');
foreach ($programs as $n => [$type,$pass,$init,$value,$read,$expected,$route]) {
	$declarations = ($expected ? 'data ' : '').'struct S { public int $n; } class C { public int $n; } ';
	$source = $declarations.'function echo_value<T>(T $x): T { return $x; } function test(): int { '
		.$init.'$x '.$type.' = '.$value.'; '.($pass ? '$y=echo_value<'.$type.'>($x);' : '')
		.'return '.$read.'; } return test() - '.$expected.';';
	$ok = in_array($route,['emit','shared','specialized'],true);
	$dir = $root.($ok ? '/run/' : '/blocked/')."case$n";
	mkdir($dir,0777,true);
	file_put_contents("$dir/main.phs",$source);
	file_put_contents("$dir/module.json",$manifest);
	foreach (['cpp','llvm'] as $backend) {
		$output = "$root/$backend$n";
		$cmd = [PHP_BINARY,"$compiler/tools/lowered_ir.php",$backend,"$dir/module.json",$output];
		$lines = [];
		exec(implode(' ',array_map(escapeshellarg(...),$cmd)).' 2>&1',$lines,$exit);
		$message = implode("\n",$lines);
		if ($ok ? $exit !== 0 : ($exit !== 1 || !str_contains($message,$route))) throw new RuntimeException("$type $backend $route $message");
		if ($ok && $pass) {
			$file = glob("$output/*/main.".($backend === 'cpp' ? 'cpp' : 'll'))[0];
			$text = file_get_contents($file);
			if (str_contains($text,'scpp_g_echo_value') !== ($route === 'shared')
				|| str_contains($text,'generic_internal_10_echo_value') !== ($route === 'specialized'))
				throw new RuntimeException("Unexpected route $backend $type");
		}
		echo "$n $backend $type $route\n";
	}
}
