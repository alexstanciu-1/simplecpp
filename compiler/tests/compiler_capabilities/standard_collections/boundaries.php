<?php
declare(strict_types=1);
namespace scpp\compiler;

// On demand from the checkout root. Supply a pinned collections SDK and fresh scratch directory.
// These observations are a differential audit. Do not freeze known failures as expectations.
require 'compiler/boot.php';
foreach (['host/sdk','host/library','05_backend/lowering/scalars','05_backend/emit_cpp/unit','05_backend/emit_llvm/unit'] as $file) {
	require_once "compiler/$file.php";
}
[, $root, $out] = $argv;
if (!mkdir($out) || !mkdir("$out/app")) throw new \RuntimeException('Expected fresh scratch directory');
$out = realpath($out);
$config = native_toolchain_configuration::from_fields(['cxx'=>'clang++','flags'=>[],
	'sdk'=>['root'=>realpath($root),'sha256'=>trim(file_get_contents("$root/current"))]]);
$builder = new Library_Build($config, "$config->sdk/native-layout/facts.json", $out, true);
file_put_contents("$out/app/module.json", '{"name":"app","general_api":true,"sources":["main.phs"]}');
$cases = ($argv[3] ?? null) === '--builtins' ? require __DIR__ . '/builtins.php' : [
	'A-h-local' => 'async function f():int{$h hash<int,string>=["k"=>2]; await async_sleep_ms(1);return $h["k"];} echo await f();',
	'A-h-loop' => 'async function f():int{$h hash<int,string>=["k"=>2]; foreach($h as $k=>$x){await async_sleep_ms(1);echo $x;} return 2;} echo await f();',
	'A-h-param' => 'async function f(hash<int,string> $v):int{await async_sleep_ms(1);return $v["k"];} $v hash<int,string> = ["k"=>2];echo await f($v);',
	'A-h-return' => 'async function f():hash<int,string>{await async_sleep_ms(1);return ["k"=>2];} $v hash<int,string> = await f();echo $v["k"];',
	'A-plain' => 'async function f(int $i):int{await async_sleep_ms(1);return $i;} echo await f(2);',
	'A-v-literal' => 'async function f():int{return 2;} async function g():int{$v vector<int>=[1,await f()];return $v[1];}echo await g();',
	'A-v-local' => 'async function f():int{$v vector<int>=[2]; await async_sleep_ms(1);return $v[0];} echo await f();',
	'A-v-loop' => 'async function f():int{$v vector<int>=[2]; foreach($v as $x){await async_sleep_ms(1);echo $x;} return 2;} echo await f();',
	'A-v-neutral' => 'async function f(vector<int> $v):int{await async_sleep_ms(1);return 2;} $v vector<int> = [2];echo await f($v);',
	'A-v-nullable' => 'async function f(?vector<int> $v):int{return count($v);} $v ?vector<int>=[2];echo await f($v);',
	'A-v-param' => 'async function f(vector<int> $v):int{await async_sleep_ms(1);return $v[0];} $v vector<int> = [2];echo await f($v);',
	'A-v-param-str' => 'async function f(vector<string> $v):string{await async_sleep_ms(1);return $v[0];} $v vector<string> = ["two"];echo await f($v);',
	'A-v-result' => 'async function f():result<vector<string>>{$v vector<string>=["x"];return $v;} $r = await f(); if(take($v,$e) = $r){echo $v[0];}',
	'A-v-return' => 'async function f():vector<int>{await async_sleep_ms(1);return [2];} $v vector<int> = await f(); echo $v[0];',
	'A-v-string' => 'async function f():vector<string>{await async_sleep_ms(1);return ["aa"];} $v vector<string> = await f();echo $v[0];',
	'A-write' => 'async function f():int{return 2;} async function g():int{$v vector<int>=[1]; $v[0]+=await f();return $v[0];} echo await g();',
	'G-baseline' => 'function gen():Iterator<int> {yield 2;} foreach(gen() as $x){echo $x;}',
	'G-foreach' => 'function gen(vector<int> $v):Iterator<int> {foreach($v as $i){yield $i;}} $v vector<int>=[2];foreach(gen($v) as $x){echo $x;}',
	'G-h-foreach' => 'function gen(hash<int,string> $v):Iterator<int> {foreach($v as $k=>$i){yield $i;}} $h hash<int,string>=["k"=>2];foreach(gen($h) as $x){echo $x;}',
	'G-h-index' => 'function gen(hash<int,string> $v):Iterator<int> {yield $v["k"];} $h hash<int,string>=["k"=>2];foreach(gen($h) as $x){echo $x;}',
	'G-h-neutral' => 'function gen(hash<int,string> $v):Iterator<int> {yield 2;} $h hash<int,string>=["k"=>2];foreach(gen($h) as $x){echo $x;}',
	'G-local' => 'function gen():Iterator<int> {$v vector<int>=[2]; yield 1; yield $v[0];} foreach(gen() as $x){echo $x;}',
	'G-named-key' => 'function gen(vector<int> $v):Iterator<int,int> {foreach($v as $x){yield $x=>3;}} $v vector<int>=[2];foreach(gen($v) as $k=>$x){echo $k,$x;}',
	'G-v-count' => 'function gen(vector<int> $v):Iterator<int> {yield count($v);} $v vector<int>=[2];foreach(gen($v) as $x){echo $x;}',
	'G-v-index' => 'function gen(vector<int> $v):Iterator<int> {yield $v[0];} $v vector<int>=[2];foreach(gen($v) as $x){echo $x;}',
	'G-v-neutral' => 'function gen(vector<int> $v):Iterator<int> {yield 2;} $v vector<int>=[2];foreach(gen($v) as $x){echo $x;}',
	'G-v-string' => 'function gen(vector<string> $v):Iterator<string> {foreach($v as $x){yield $x;}} $v vector<string>=["a"];foreach(gen($v) as $x){echo $x;}',
	'P-bad' => 'function f(int ...$a):int{return 1;} $v vector<string>=["a"];echo f(...$v);',
	'P-default' => 'function size(int $k=3,int ...$a):int{return $k+count($a);} echo size();',
	'P-lambda' => '$sum = fn(int ...$a):int => count($a); echo $sum(1,2);',
	'P-method' => 'class M {public function size(int ...$a):int{return count($a);}} $m=new M();echo $m->size(1,2);',
	'P-no' => 'function size(int ...$a):int{return count($a);} echo size();',
	'P-plain' => 'function f(int ...$a):int{return count($a);} echo f(2,3);',
	'P-readonly' => 'function f(int &...$a):int{return count($a);} echo f(2,3);',
	'P-str' => 'function f(string ...$a):int{return count($a);} echo f("a","b");',
	'P-unpack' => 'function f(int ...$a):int{return count($a);} $v vector<int>=[1,2]; echo f(...$v);',
	'R-control' => 'function size(?vector<int> $v):int{return count($v);} $v ?vector<int>=[2];echo size($v);',
	'R-h' => 'function reset_map(?hash<int,string> &$h):void{$h=null;} $h ?hash<int,string>=["k"=>2];reset_map($h);echo isset($h);',
	'R-h-key' => 'function key(?hash<string,string> &$h):string{$h=null;return "k";} $h ?hash<string,string>=["k"=>"v"];echo isset($h[key($h)]);',
	'R-readonly' => 'function size(const ?vector<int> &$v):int{return count($v);} $v ?vector<int>=[2];echo size($v);',
	'R-v' => 'function reset_list(?vector<int> &$v):void{$v=null;} $v ?vector<int>=[2];reset_list($v);echo isset($v);',
	'W-h-read' => 'function f(read_hash_segment<int,string> $a):int{return count($a);} $v hash<int,string>=["k"=>2]; $w = mt_join(f(segment($v,0,1)));echo $w[0];',
	'W-h-write' => 'function f(hash_segment<int,string> $a):int{foreach($a as $k=>$v){$v+=1;}return count($a);} $v hash<int,string>=["k"=>2]; $w = mt_join(f(segment($v,0,1)));echo $w[0];',
	'W-inline' => '$v vector<int>=[2]; $w vector<int> = parallel {job(read: $a = segment($v,0,1)){return $a[0];}}; echo $w[0];',
	'W-named' => 'function f(read_segment<int> $a):int{return $a[0];} $v vector<int>=[2]; $w = mt_join(f(segment($v,0,1)));echo $w[0];',
	'W-v-string' => 'function f(read_segment<string> $a):int{return 2;} $v vector<string>=["2"]; $w = mt_join(f(segment($v,0,1)));echo $w[0];',
	'W-v-write' => 'function f(segment<int> $a):int{$a[0]=4;return $a[0];} $v vector<int>=[2]; $w = mt_join(f(segment($v,0,1)));echo $w[0];',
];
foreach ($cases as $name => $source) {
	file_put_contents("$out/app/main.phs", $source . ' return 0;');
	$row = ['case'=>$name];
	foreach (['native'=>false, 'sdk'=>true] as $profile => $installed) {
		Generic_Policy::select_compact($installed);
		$stage = 'prepare';
		try {
			$session = $installed ? $builder->session("$out/app", "$out/tmp") : (new Module_Loader())->load("$out/app");
			$program = (new Program_Frontend())->prepare($session, new entry_target(63));
			$stage = 'lower';
			$units = (new Lowering_Publication($program, []))->finish();
			foreach (['cpp'=>Scalar_Cpp::class, 'llvm'=>Scalar_Llvm::class] as $stage => $backend) {
				foreach ($units as $unit) {
					$emitter = new $backend(true);
					$emitter->unit($unit);
					$emitter->finish();
				}
			}
			$row[$profile] = 'emitted';
		} catch (\Throwable $error) {
			$row[$profile] = $stage;
			$row[$profile . '_message'] = preg_replace('/^.*?phs:\\d+:\\d+: /', '', $error->getMessage());
		}
	}
	echo json_encode($row, JSON_THROW_ON_ERROR), "\n";
}
