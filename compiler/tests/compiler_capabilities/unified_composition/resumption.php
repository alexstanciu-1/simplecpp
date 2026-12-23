<?php

declare(strict_types=1);

/** Emit one self-checking application per numeric representation, isolating terminal failures. */
function resume_program(string $root, string $name, string $source, ?string $failure = null): void
{
	$dir = "$root/$name";
	mkdir($dir,0777,true);
	file_put_contents("$dir/main.phs", "function identity<T>(T \$x):T {return \$x;}\n".$source);
	file_put_contents("$dir/module.json",'{"entry":"main.phs","general_api":true,"dependencies":{"runtime":{"modules":["numeric"]}}}');
	if ($failure !== null) file_put_contents("$dir/failure","VF $failure\n");
}

/** Derive expected results from literals independent of the compiler's operator metadata. */
function resume_checks(string $root, string $type): int
{
	$ops = ['+'=>15, '-'=>9, '*'=>36, '/'=>4, '**'=>1728];
	if ($type !== 'float') $ops += ['%'=>0, '&'=>0, '|'=>15, '^'=>15, '<<'=>96, '>>'=>1];
	$functions = $calls = '';
	$count = 0;
	foreach ($ops as $op=>$expected) {
		$first = 12;
		if ($op==='**' && in_array($type,['byte','int8'],true)) {
			$first = 2;
			$expected = 8;
		}
		foreach (['yield $x OP $y;', '$tmp TYPE=$x;$tmp OP= $y;yield $tmp;', 'yield identity<TYPE>($x) OP $y;'] as $body) {
			$fn = 'resume_'.++$count;
			$functions .= 'function '.$fn.'(TYPE $x,TYPE $y):Iterator<TYPE> {'.str_replace('OP',$op,$body).'}'."\n";
			$functions .= 'function check_'.$fn.'():bool {$x TYPE='.$first.';$y TYPE=3;$n=0;foreach('.$fn.'($x,$y) as $res){'
				.'if($res!='.$expected.'){return false;}$n++;}return $n===1;}'."\n";
			$calls .= 'if(!check_'.$fn.'()){echo "'.$fn.'";return 1;}'."\n";
		}
	}
	resume_program($root,"resume_$type",str_replace('TYPE',$type,$functions.$calls."return 0;\n"));
	return $count;
}

/** Check ordinary frame lowering and the captured vector cursor, including both operand orders. */
function resume_inputs(string $root): int
{
	$cases=[
		'owner'=>['function f(P $p,int $d):Iterator<int> {yield $p->n OP $d;}','','f(new P(),3)'],
		'item'=>['function f(vector<int> $p):Iterator<int> {foreach($p as $n){yield $n OP 3;}}','$t vector<int> = [13];','f($t)'],
		'text'=>['function f(string $p):Iterator<int> {yield (int)$p OP 3;}','','f("13")'],
		'vector'=>['function f(vector<int> $p):Iterator<int> {yield $p[0] OP $p[1];}','$t vector<int> = [13,3];','f($t)'],
		'nested'=>['function f(vector<int> $p):Iterator<int> {yield ($p[0] / $p[1]) OP ($p[2] % 4);}','$t vector<int> = [39,3,7];','f($t)'],
	];
	$count=0;
	foreach ($cases as $name=>[$declaration,$setup,$call]) {
		$source=$name==='owner'?'class P {public int $n=13;}':'';
		$checks='';
		foreach (['div'=>['/',4],'mod'=>['%',1],'add'=>['+',16]] as $id=>[$operator,$result]) {
			$source.=strtr($declaration,['OP'=>$operator,'function f('=>"function $id("])."\n";
			$invoke=strtr($call,['f('=>"$id("]);
			$checks.='$n=0;foreach('.$invoke.' as $x){if($x!=='.$result.'){return 1;}$n++;}if($n!==1){return 2;}'."\n";
			++$count;
		}
		resume_program($root,"inputs_$name",$source.$setup.$checks."return 0;\n");
	}
	return $count;
}

/** One value is observable before failure. The protected region must finalize exactly once. */
function resume_errors(string $root): int
{
	$source = <<<'PHS'
function stage(TYPE $x,RIGHT $y):Iterator<TYPE> {
	try {yield $x;BODY} finally {echo "F";}
}
$first TYPE=START;$second RIGHT=END;
foreach(stage($first,$second) as $v) {echo "V";}
return 2;
PHS;
	$cases = [
		'div'=>['int','12','0','/','division_by_zero'],
		'mod'=>['int','12','0','%','modulo_by_zero'],
		'pow'=>['int','2','64','**','power_overflow'],
		'negative'=>['int','2','-1','**','power_negative_exponent'],
		'float'=>['float','12.5','0.0','/','division_by_zero'],
		'byte'=>['byte','255','1','+','integer_cast_out_of_range'],
		'small'=>['int8','127','1','+','integer_cast_out_of_range'],
		'mul'=>['int16','200','200','*','integer_cast_out_of_range'],
	];
	$count = 0;
	foreach ($cases as $name=>[$type,$a,$b,$op,$error]) {
		foreach (['call'=>'yield identity<TYPE>($x) OP $y;', 'assign'=>'$x OP= $y;yield $x;', 'local'=>'$tmp TYPE=$x OP $y;yield $tmp;'] as $form=>$body) {
			$program = strtr(str_replace('BODY',$body,$source),['TYPE'=>$type,'RIGHT'=>$type==='float'?'float':'int','OP'=>$op,'START'=>$a,'END'=>$b]);
			resume_program($root,"failure_{$name}_$form",$program,$error);
			++$count;
		}
	}
	foreach (['div'=>['/','division_by_zero'],'mod'=>['%','modulo_by_zero']] as $name=>[$op,$error]) {
		$body = 'function stage(vector<int> $v):Iterator<int> {try {yield $v[0];yield $v[0] '.$op.' $v[1];} finally {echo "F";}}'
			.'$v vector<int> = [12,0];foreach(stage($v) as $x){echo "V";}return 2;';
		resume_program($root,"failure_cursor_$name",$body,$error);
		++$count;
	}
	return $count;
}

$checks = resume_inputs($argv[1]);
foreach (['int','int8','int16','int32','uint16','uint32','byte','float'] as $type) $checks+=resume_checks($argv[1],$type);
$errors = resume_errors($argv[1]);
if ($checks!==261 || $errors!==26) throw new RuntimeException('Unexpected resumption matrix size');
echo "$checks arithmetic and $errors failure cases\n";
