<?php

declare(strict_types=1);

use scpp\compiler\{entry_target, Lowering_Publication, Module_Loader, Program_Frontend};

require_once __DIR__.'/cases.php';
require_once __DIR__.'/../../../boot.php';
require_once __DIR__.'/../../../05_backend/lowering/scalars.php';

// Compile one declaration against many different applications in a split module.
// The three positions have independent values even where their types coincide.
const ALGORITHMS = <<<'PHS'
data struct TripleUse<A,B> {
	public A $first;
	public B $second;

	public function select<C>(C $seed,C $later,bool $choose):C {
		$x A=$this->first;
		$y B=$this->second;
		$result C=$seed;
		if ($choose) {$result=$later;}
		return $result;
	}
	public function project<C>(C $value):TripleUse<B,C> {
		$pair TripleUse<B,C> = {second:$value, first:$this->second};
		return $pair;
	}
	public function read():A {return $this->first;}
	public function last():B {return $this->second;}
}
PHS;

/** Distinct inputs and assertions for each storage family. @return array<string,array{string,string}> */
function samples(int $i): array
{
	$word = '"a distinct managed value at position '.$i.'"';
	return [
		'int'=>["$i",'(int)$==='.$i],
		'string'=>[$word,'$==='.$word],
		'bool'=>[$i%2?'true':'false','$==='.($i%2?'true':'false')],
		'float64'=>["$i.25",'$==='.$i.'.25'],
		'int8'=>["-$i",'(int)$===-'.$i],
		'int16'=>['-'.(300+$i),'(int)$===-'.(300+$i)],
		'int32'=>['-'.(80000+$i),'(int)$===-'.(80000+$i)],
		'byte'=>[(string)(220+$i),'(int)$==='. (220+$i)],
		'uint16'=>[(string)(60000+$i),'(int)$==='. (60000+$i)],
		'uint32'=>[(string)(3000000000+$i),'(int)$==='. (3000000000+$i)],
		'?int'=>[$i%2?"$i":'null',$i%2?'$!==null && $==='.$i:'$===null'],
		'Slot<string>'=>['{value:'.$word.'}','$->value==='.$word],
		'Item'=>['new Item()','$->n===9'],
		'Box'=>['new Box()','$->n===17'],
		'vector<int>'=>["[$i,0]",'$[0]==='.$i],
		'hash<string,int>'=>['[1=>'.$word.']','$[1]==='.$word],
	];
}

const TAG_COUNTS = ['Tag255'=>255, 'Tag256'=>256, 'Tag257'=>257, 'Tag513'=>513];

/** Place both sides of the byte boundary in the same split module. */
function tag_declarations(): string
{
	$source = '';
	foreach (TAG_COUNTS as $name=>$count) {
		$source .= "enum $name : string {";
		for ($n=0; $n<$count; ++$n) $source .= "case Entry$n=\"$name-$n\";";
		$source .= "}\n";
	}
	return $source;
}

/** Check the backing bytes independently of tag equality, including indices 256 and 512. @return array{string,string} */
function slot_sample(string $type, int $position): array
{
	if (!isset(TAG_COUNTS[$type])) return samples($position)[$type];
	$n = TAG_COUNTS[$type] - [1=>1, 2=>2, 3=>3, 4=>1][$position];
	return [$type.'::Entry'.$n, 'enum_value($)==="'.$type.'-'.$n.'"'];
}

/** Generate assertion functions so each case starts and ends with fresh owners. */
function application(int $id, string $a, string $b, string $c): string
{
	[$x,$checkX] = slot_sample($a,1);
	[$y,$checkY] = slot_sample($b,2);
	[$s,$checkS] = slot_sample($c,3);
	[$t,$checkT] = slot_sample($c,4);
	$conditions = [];
	foreach (['$first'=>$checkX, '$old'=>$checkS, '$picked'=>$checkT, '$left'=>$checkY, '$right'=>$checkT] as $name=>$test)
		$conditions[] = '('.str_replace('$',$name,$test).')';
	return "function verify$id():bool {\n"
		."\$a $a = $x; \$b $b = $y; \$seed $c = $s; \$later $c = $t;\n"
		."\$pair TripleUse<$a,$b> = {second:\$b,first:\$a};\n"
		."\$first=\$pair->read();\$old=\$pair->select<$c>(\$seed,\$later,false);\n"
		."\$picked=\$pair->select(\$seed,\$later,true);\$next=\$pair->project<$c>(\$picked);\n"
		.'$left=$next->read();$right=$next->last();return '.implode(' && ',$conditions).";}\n";
}

const INTEGER_METHODS = <<<'PHS'
data struct Widths<A,B> where A:Integer,B:Integer {
	public A $first;
	public B $last;

	public function calculate<C>(C $c):int where C:Integer {
		$a A=$this->first;
		$b B=$this->last;
		$a+=1;
		$b-=2;
		$c+=3;
		return (int)$a+2*(int)$b+3*(int)$c;
	}
	public function left<C>(C $c):A where C:Integer {
		$a A=$this->first;
		$a-=(A)1;
		return $a;
	}
	public function right<C>(C $c):B where C:Integer {
		return $this->last+(B)1;
	}
	public function extra<C>(C $c):C where C:Integer {
		$tmp C=$c+2;
		return $tmp;
	}
}
PHS;

/** Exercise three independent widths, preserving high bits and signedness. */
function integers(int $id, string $a, string $b, string $c): string
{
	$origin = ['int8'=>-100,'int16'=>-30000,'int32'=>-2000000000,'int'=>-5000000000,
		'byte'=>200,'uint16'=>60000,'uint32'=>4100000000];
	$x = $origin[$a]+1;
	$y = $origin[$b]+2;
	$z = $origin[$c]+3;
	$result = ($x+1)+2*($y-2)+3*($z+3);
	return "function verify$id():bool {\n"
		."\$pair Widths<$a,$b> = {first:$x,last:$y};\$c $c=$z;\n"
		."\$total=\$pair->calculate<$c>(\$c);\$x=\$pair->left(\$c);\$y=\$pair->right<$c>(\$c);\$z=\$pair->extra(\$c);\n"
		."return \$total===$result && (int)\$x===".($x-1).' && (int)$y==='.($y+1).' && (int)$z==='.($z+2)
		." && (int)\$c===$z && (int)\$pair->first===$x && (int)\$pair->last===$y;}\n";
}

const PREDICATE_METHODS = <<<'PHS'
data struct Checks<A,B> where A:Element,Equatable,B:Element,Equatable {
	public A $first;
	public B $last;

	public function all<C>(const A &$a,const B &$b,const C &$x,const C &$y):bool where C:Element,Equatable {
		return $a===$this->first && $b===$this->last && $x===$y;
	}
	public function any<C>(const A &$a,const B &$b,const C &$x,const C &$y):bool where C:Element,Equatable {
		return $x!==$y || $this->last!==$b || $a!==$this->first;
	}
	public function both<C>(const A &$a,const B &$b,const C &$x,const C &$y):bool where C:Element,Equatable {
		if ($a!==$this->first) {return false;}
		return $this->last===$b && $x===$y;
	}
	public function invert<C>(const A &$a,const B &$b,const C &$x,const C &$y):bool where C:Element,Equatable {
		return !$this->any<C>($a,$b,$x,$y);
	}
}
PHS;

/** Check each false arm independently, including repeated physical types and forwarded operations. */
function predicates(int $id, string $a, string $b, string $c): string
{
	$values = equality_samples() + optional_samples();
	$body = "function verify$id():bool {\n";
	foreach (['a'=>$a,'b'=>$b,'c'=>$c] as $name=>$type) {
		foreach ($values[$type] as $position=>$value) $body .= '$'.$name.$position." $type=$value;";
	}
	$body .= '$pair Checks<'.$a.','.$b.'> = {first:$a0,last:$b0};';
	foreach (['all','any','both','invert'] as $method) {
		foreach (['$a0,$b0,$c0,$c0','$a1,$b0,$c0,$c0','$a0,$b1,$c0,$c0','$a0,$b0,$c0,$c1'] as $different=>$args) {
			$true = ($method==='any') === ($different!==0);
			$body .= 'if('.($true?'!':'').'$pair->'.$method.'<'.$c.'>('.$args.')){return false;}'."\n";
		}
	}
	return $body."return true;}\n";
}

[, $root, $from, $length] = $argv;
[$types,$methods,$build] = match ($argv[4] ?? '') {
	'' => [array_keys(samples(1)),ALGORITHMS,application(...)],
	'--tags' => [array_keys(TAG_COUNTS),tag_declarations().ALGORITHMS,application(...)],
	'--integers' => [WIDTHS,INTEGER_METHODS,integers(...)],
	'--optional' => [array_keys(optional_samples()),PREDICATE_METHODS,predicates(...)],
	'--predicates' => [array_keys(equality_samples()),PREDICATE_METHODS,predicates(...)],
};
$size = count($types);
if ($length < 1 || $from < 0 || $from+$length > $size**3) throw new InvalidArgumentException('Out of range');
if (!is_dir($root)) mkdir($root,0777,true);
file_put_contents("$root/module.json",'{"entry":"main.phs","sources":["main.phs","types.phs"],"general_api":true,"dependencies":{"runtime":{"modules":["numeric"]}}}');
file_put_contents("$root/types.phs",PREAMBLE."\n" . $methods);
$main = $checks = '';
for ($id=(int)$from; $id<$from+$length; ++$id) {
	$a = $types[intdiv($id,$size*$size)];
	$b = $types[intdiv($id,$size)%$size];
	$c = $types[$id%$size];
	$main .= $build($id,$a,$b,$c);
	$checks .= "if(!verify$id()){echo \"$id $a $b $c\";return 1;}\n";
}
file_put_contents("$root/main.phs",$main.$checks."return 0;\n");
$program = (new Program_Frontend())->prepare((new Module_Loader())->load("$root/module.json"), new entry_target(31));
$owners = $concrete = 0;
foreach ((new Lowering_Publication($program))->finish() as $unit) $owners += count($unit->algorithms);
foreach ($program->files as $file) foreach ($file->generic_methods() as $method) if (!$method->shared_body) ++$concrete;
echo "$from $length $owners $concrete\n";
if (getenv('SCPP_SHARED_GENERICS') !== '0' && ($owners !== 4 || $concrete)) throw new RuntimeException('Implementation count changed');
