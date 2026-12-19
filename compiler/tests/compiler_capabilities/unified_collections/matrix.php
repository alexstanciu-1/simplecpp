<?php

declare(strict_types=1);

use scpp\compiler\{entry_target, Lowering_Publication, Module_Loader, Program_Frontend, Scalar_Cpp, Scalar_Llvm};

require_once __DIR__ . '/../../../boot.php';
require_once __DIR__ . '/../../../05_backend/lowering/scalars.php';
require_once __DIR__ . '/../../../05_backend/emit_cpp/unit.php';
require_once __DIR__ . '/../../../05_backend/emit_llvm/unit.php';

$root = $argv[1] . '/matrix';
mkdir($root);
file_put_contents("$root/module.json", '{"entry":"main.phs","general_api":true,"dependencies":{"runtime":{"modules":["numeric"]}}}');
$cases = [
	'vector read' => 'const vector<T> &$a):T {return $a[0];}',
	'vector append' => 'vector<T> &$a):void {$a[]=$a[0];}',
	'vector loop' => 'vector<T> &$a):void {$i int = 0; while($i<count($a)) {$a[$i]=$a[0]; $i+=1;}}',
	'vector foreach' => 'const vector<T> &$a):int {$n int=0;foreach($a as $v) {$n+=1;} return $n;}',
	'vector copy' => 'const vector<T> &$a, vector<T> &$b):void {$b[]=$a[0];}',
	'vector forward' => 'const vector<T> &$a):T {return keep<T>($a[0]);}',
	'vector nested' => 'const vector<vector<T>> &$a):T {return $a[0][0];}',
	'hash count' => 'const hash<V,K> &$a):int where K:HashKey {return count($a);}',
	'hash read' => 'const hash<V,K> &$a,K $k):V where K:HashKey {return $a[$k];}',
	'hash presence' => 'const hash<V,K> &$a,K $k):bool where K:HashKey {return $a->has($k);}',
	'hash put' => 'hash<V,K> &$a,K $k,V $v):void where K:HashKey {$a[$k]=$v;}',
	'hash remove' => 'hash<V,K> &$a,K $k):bool where K:HashKey {return $a->remove($k);}',
	'hash foreach' => 'const hash<V,K> &$a):int where K:HashKey {$n int=0;foreach($a as $k=>$v) {$n+=1;} return $n;}',
	'hash fill' => 'hash<V,K> &$a,V $v):void where K:HashKey {foreach($a as $k=>&$x){$x=$v;}}',
	'vector fill' => 'vector<T> &$a,T $v):void {foreach($a as &$x){$x=$v;}}',
	'vector reserve' => 'vector<T> &$a,int $n):void {$a->reserve($n);}',
	'vector exchange' => 'vector<T> &$a,int $i,int $j):void {$x T=$a[$i]; $a[$i]=$a[$j]; $a[$j]=$x;}',
	'vector while append' => 'vector<T> &$a,int $n):void {while($n>0){$a[]=$a[0];$n-=1;}}',
	'hash copy' => 'const hash<V,K> &$a):hash<V,K> where K:HashKey {return $a;}',
];
foreach (['0', 'unified'] as $mode) {
	putenv("SCPP_SHARED_GENERICS=$mode");
	$counts = [];
	foreach ($cases as $name => $body) {
		$hash = str_starts_with($name, 'hash');
		$formals = $hash ? 'V,K' : 'T';
		$header = explode(' where ', explode(' {', $body)[0])[0];
		preg_match_all('/\$\w+/', explode(')', $header)[0], $params);
		$bindings = $hash ? ['int,string', 'int,int', 'string,int', 'string,string', 'vector<int>,int']
			: ['int', 'string', 'vector<int>'];
		foreach ($bindings as $args) {
			$types = array_combine(explode(',', $formals), explode(',', $args));
			$call = (str_contains($header, ':void') ? '' : 'return ') . "probe<$args>(" . implode(',', $params[0]) . ');';
			$code = ($name === 'vector forward' ? 'function keep<T>(T $x):T {return $x;} ' : '')
				. "function probe<$formals>($body function check(" . strtr($header, $types) . " { $call } return 0;";
			file_put_contents("$root/main.phs", $code);
			$p = (new Program_Frontend())->prepare((new Module_Loader())->load("$root/module.json"), new entry_target(31));
			$units = (new Lowering_Publication($p))->finish();
			foreach ([Scalar_Cpp::class, Scalar_Llvm::class] as $backend) {
				$emitter = new $backend(true);
				foreach ($units as $unit) $emitter->unit($unit);
				$emitter->finish();
			}
			$plan = $unit->algorithms['probe'] ?? null;
			$route = $plan ? ($plan->ordinary ? 'ordinary' : 'primitive') : 'specialized';
			$expected = !$mode ? 'specialized' : match ($name) {
				'vector append', 'vector reserve' => 'primitive',
				'hash copy' => $types['V'] === 'int' ? 'primitive' : 'specialized',
				'vector nested' => $args === 'vector<int>' ? 'specialized' : 'ordinary',
				default => 'ordinary',
			};
			if ($expected !== $route) throw new RuntimeException("$mode $name $args expected $expected got $route");
			$counts[$route] = ($counts[$route] ?? 0) + 1;
		}
	}
	echo "$mode ", json_encode($counts), "\n";
}
