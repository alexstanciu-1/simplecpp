<?php

declare(strict_types=1);

use scpp\compiler\{diagnostic, diagnostic_group, entry_target, Lowering_Publication, Module_Loader, Program_Frontend, Scalar_Cpp, Scalar_Llvm};

require_once __DIR__.'/cases.php';
$compiler = $argv[2] ?? dirname(__DIR__,3);
require_once "$compiler/boot.php";
require_once "$compiler/05_backend/lowering/scalars.php";
require_once "$compiler/05_backend/emit_cpp/unit.php";
require_once "$compiler/05_backend/emit_llvm/unit.php";

$root = $argv[1];
if (!is_dir($root)) mkdir($root,0777,true);
$manifest = '{"entry":"main.phs","general_api":true,"dependencies":{"runtime":{"modules":["numeric","json"]}}}';
file_put_contents("$root/module.json",$manifest);
$verify = ($argv[3] ?? '') === '--verify';
$counts = $rows = $groups = $unexpected = [];
$recordFallbacks = ['?int','Item','value<Box>','Slot<string>','vector<int>','vector<vector<int>>','hash<string,int>'];
foreach (cases() as $id=>$row) {
	if (!$verify && isset($argv[3]) && !preg_match($argv[3],$id)) continue;
	[$fn,$setup,$test] = $row;
	// A receiver with two parameters plus a method parameter is legal today.
	// Keep direct three-parameter proposals visible separately from executable coverage.
	$limit = preg_match('/^(?:triple|repeated|reorder|loop|integer3.*|insert|record|vector|callback)\//',$id);
	$expected = $limit ? 'arity' : ($test === null ? 'rejected' : 'shared');
	if (str_starts_with($id,'method/') && in_array(substr($id,7),$recordFallbacks,true)) $expected='specialized';
	if (str_starts_with($id,'numeric/') || str_starts_with($id,'key/')) $expected='specialized';
	$body = $test === null ? '' : 'function check():bool {'.$setup.'return '.$test.';} if(!check()){return 1;}';
	file_put_contents("$root/main.phs",PREAMBLE."\n$fn\n$body\nreturn 0;");
	$stage = 'prepare';
	$message = '';
	try {
		$program = (new Program_Frontend())->prepare((new Module_Loader())->load("$root/module.json"),new entry_target(31));
		$stage = 'lower';
		$units = (new Lowering_Publication($program))->finish();
		$shared = [];
		foreach ($units as $unit) $shared += $unit->algorithms;
		foreach (['cpp'=>Scalar_Cpp::class,'llvm'=>Scalar_Llvm::class] as $stage=>$backend) {
			foreach ($units as $unit) {
				$emitter = new $backend(true);
				$emitter->unit($unit);
				$emitter->finish();
			}
		}
		$status = $test === null ? 'invalid-accepted' : (isset($shared[str_contains($fn,'function probe<C>') ? 'Duo::probe' : 'probe']) ? 'shared' : 'specialized');
		if (str_contains($fn,'function inner<') && !isset($shared['inner'])) $status='specialized';
		if ($test !== null) {
			$n = count($rows);
			$groups[explode('/',$id)[0]][] = [preg_replace('/\b(probe|inner|check|Duo|Triple|last|fail_arg)\b/', '$1_'.$n, "$fn\nfunction check():bool {".$setup.'return '.$test.';}'),$n,$id];
		}
	} catch (Throwable $e) {
		$message = preg_replace('/\s+/',' ',$e->getMessage());
		$status = $stage;
		if ($limit && $stage === 'prepare' && ($e instanceof diagnostic || $e instanceof diagnostic_group)
			&& str_ends_with($message,str_starts_with($id,'record/') ? 'at most two type parameters' : 'Expected >')) $status='arity';
		if ($test === null && $stage === 'prepare' && ($e instanceof diagnostic || $e instanceof diagnostic_group)
			&& stripos($message,$row[3])!==false) $status='rejected';
	}
	if ($expected !== $status) $unexpected[] = "$id expected $expected, saw $status $message";
	$counts[$status]=($counts[$status]??0)+1;
	$rows[]=[$id,$status,$message];
}
$fp=fopen("$root/results.csv",'w');
foreach ($rows as $record) fputcsv($fp,$record,escape:'');
fclose($fp);
foreach ($groups as $key=>$group) {
	$dir="$root/".strtr($key,['*'=>'mul','%'=>'mod','+'=>'plus','-'=>'minus']);
	if (!is_dir($dir)) mkdir($dir);
	$source=PREAMBLE."\n";
	foreach ($group as [$program,$n,$id]) $source.=$program."\n";
	foreach ($group as [,$n,$id]) $source.='if(!check_'.$n.'()){echo "'.$id.'";return 1;}'."\n";
	file_put_contents("$dir/main.phs",$source."return 0;");
	file_put_contents("$dir/module.json",$manifest);
}
echo json_encode($counts),"\n";
if ($verify && ($unexpected || count($rows)!==372)) throw new RuntimeException(implode("\n",$unexpected) ?: "Unexpected matrix size");
