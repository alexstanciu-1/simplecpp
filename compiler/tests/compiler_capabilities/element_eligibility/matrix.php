<?php

declare(strict_types=1);
namespace scpp\compiler;

// On demand. Pass an installed SDK root and a disposable project directory.
// Add --wide for explicitly imported numeric and JSON modules.
// Measure source admission separately from lowering and emission. This probe
// does not link clients. The grouped native tests cover executed operations.
require_once __DIR__ . '/../../../boot.php';
foreach (['05_backend/emit_llvm/program', 'host/sdk', 'host/library', '05_backend/lowering/scalars', '05_backend/emit_cpp/unit', '05_backend/emit_llvm/unit'] as $file)
	require_once __DIR__ . "/../../../$file.php";

[, $sdk, $root] = $argv;
$project = "$root/app";
mkdir($project, recursive: true);
$config = native_toolchain_configuration::from_fields(['cxx'=>'clang++', 'flags'=>[], 'llvm_independent'=>true,
	'sdk'=>['root'=>$sdk, 'sha256'=>trim(file_get_contents("$sdk/current"))]]);
$build = new Library_Build($config, "$config->sdk/native-layout/facts.json", $root, true);
$wide = in_array('--wide', $argv, true);
$manifest = ['name'=>'app', 'general_api'=>true, 'sources'=>['main.phs']];
if ($wide) $manifest['dependencies'] = ['runtime'=>['modules'=>['numeric','json']]];
file_put_contents("$project/module.json", json_encode($manifest, JSON_THROW_ON_ERROR));
Generic_Policy::select_compact(true);
$types = 'struct S {public int $x;} class C {public int $x;} enum E:int {case X=1;} '
	. 'struct Drop {public int $x;public function __destruct(){}} struct Outer {public Drop $d;} '
	. 'struct R {public int $n;public string $s;} ';
$cases = explode(' ', 'int int8 int16 int32 byte uint16 uint32 uint64 float bool string E S C value<C> shared<S> weak<S> '
	. '?int ?float ?bool ?string ?int8 ?int16 ?uint32 ?S vector<int> vector<string> hash<int,string> hash<string,string> '
	. 'text_builder string_parts_builder Exception ?Exception json_document json_pull_reader function<int()> '
	. 'unique<S> Drop Outer ?Drop mixed dynamic ?E R ?R buffer<int> buffer<string,2,64> buffer<R> buffer<?R> buffer<buffer<int>>');
if (in_array('--composition', $argv, true)) {
	$types .= 'struct Document {public text_builder $text;} struct Renamed {public text_builder $other;} '
		. 'struct Parts {public string_parts_builder $items;} struct Nest {public int $id;public Document $doc;} '
		. 'enum Reading {case Idle;case Sample(int);} ';
	$cases = explode(' ', 'S R C value<C> shared<S> weak<S> ?int ?string ?R E Drop buffer<int> float bool text_builder string_parts_builder mixed dynamic '
		. 'Reading Document Exception ?Exception vector<int> hash<int,string> function<int()> unique<S> ?E '
		. 'Renamed Parts Nest vector<vector<Document>> vector<hash<Document,string>> hash<vector<Document>,string>');
}
$operations = [
	'copy'=>'function copyIt<T>(T $x):T{return $x;} function f(@T $x):@T{return copyIt($x);}',
	'buffer'=>'function f(@T $x):@T{$b buffer<@T>; $b->grow_to(1);$b->construct_next($x);return $b->read_initialized(0);}',
	'list'=>'function f(@T $x):@T{$v vector<@T> = []; $v[]=$x; return $v[0];}',
	'map'=>'function f(@T $x):@T{$h hash<@T,int> = []; $h[0]=$x;return $h[0];}',
];
if (in_array('--access', $argv, true)) {
	$operations = [];
	foreach (['list'=>'vector<@T>', 'map'=>'hash<@T,int>'] as $name => $type) {
		$operations["$name-read"] = 'function f(' . $type . ' &$v):void{foreach($v as $k=>$x){}}';
		$operations["$name-reuse"] = 'function f(' . $type . ' &$v,@T $y):void{foreach($v as $y){}}';
		$operations["$name-write"] = 'function f(' . $type . ' &$v,@T $y):void{foreach($v as &$x){$x=$y;}}';
	}
}
$unpublished = $wide ? [] : explode(' ', 'int8 int16 int32 uint16 uint32 uint64 ?int8 ?int16 ?uint32 json_document json_pull_reader');
$denied = ['unique<S>'];
$unexpected = [];
foreach ($cases as $type) {
	foreach ($operations as $name => $body) {
		file_put_contents("$project/main.phs", $types . str_replace('@T', $type, $body) . ' return 0;');
		$expected = !in_array($type, $unpublished, true) && !in_array($type, $denied, true);
		$stage = 'prepare';
		try {
			$session = $build->session($project, "$root/tmp");
			$prepared = (new Program_Frontend())->prepare($session, new entry_target(31));
			$stage = 'lower';
			$units = (new Lowering_Publication($prepared, []))->finish();
			foreach (['cpp'=>Scalar_Cpp::class, 'llvm'=>Scalar_Llvm::class] as $stage => $emit) {
				foreach ($units as $unit) {
					if ($stage === 'llvm') {
						new llvm_source_output($unit, $session->optimization, $session->fixed_operations, true);
						continue;
					}
					$emitter = new $emit(true);
					$emitter->unit($unit);
					$emitter->finish();
				}
			}
			echo "$type $name ok\n";
			if (!$expected) $unexpected[] = "$type $name accepted";
		} catch (diagnostic|diagnostic_group $error) {
			$denial = match (true) {
				in_array($type, $denied, true) => 'Element: unique<S> (Element requires Copyable)',
				str_starts_with($type, 'json_') => "Type $type requires module runtime-json",
				default => 'Type ' . ltrim($type, '?') . ' requires module runtime-numeric',
			};
			if ($expected || $stage !== 'prepare' || !str_contains($error->getMessage(), $denial)) $unexpected[] = "$type $name $stage";
			echo "$type $name $stage ", str_replace("\n", ' ', $error->getMessage()), "\n";
		}
	}
}
if ($unexpected && !in_array("--observe", $argv, true)) throw new \RuntimeException(implode(", ", $unexpected));
