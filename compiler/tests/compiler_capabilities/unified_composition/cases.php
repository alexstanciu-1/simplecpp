<?php

declare(strict_types=1);

// Expectations come from the language contracts. No compiler type registry is consulted.
const PREAMBLE = <<<'PHS'
enum Shade:int { case Blue = 7; case Yellow = 9; }
struct Item {public int $n = 9;}
class Box {public int $n = 17;}
data struct Slot<T> {public T $value; public function read():T {return $this->value;}}
PHS;
const WIDTHS = ['int8','int16','int32','int','byte','uint16','uint32'];

/** Each positive row has an independent runtime assertion. A negative row names its required diagnostic. */
function cases(): Generator
{
	$values = [
		'bool' => ['$x bool=true;', '$r===true'],
		'float64' => ['$x float64=4.5;', '$r===4.5'],
		'string' => ['$x string="a long managed string from the original argument";', '$r==="a long managed string from the original argument"'],
		'?int' => ['$x ?int=0;', '$r!==null && $r===0'],
		'Shade' => ['$x Shade=Shade::Blue;', '$r===Shade::Blue'],
		'Item' => ['$x Item=new Item();', '$r->n===9'],
		'Box' => ['$x Box=new Box();', '$r->n===17'],
		'value<Box>' => ['$x value<Box>=new Box();', '$r->n===17'],
		'shared<Item>' => ['$x shared<Item>=new Item();', '$r->n===9'],
		'weak<Item>' => ['$o shared<Item>=new Item();$x weak<Item>=weak($o);', 'lock($r)->n===9'],
		'Slot<string>' => ['$x Slot<string>={value:"managed text in a generic record"};', '$r->value==="managed text in a generic record"'],
		'vector<int>' => ['$x vector<int>=[9,2];', '$r[0]===9'],
		'vector<vector<int>>' => ['$v vector<int>=[9];$x vector<vector<int>>=[$v];', '$r[0][0]===9'],
		'hash<string,int>' => ['$x hash<string,int>=[];$x[2]="ok";', '$r[2]==="ok"'],
		'json_document' => ['$e ?json_parse_error=null;take($x,$err,$ok)=json_document_parse("{}", $e);if(!$ok){return false;}', 'is_success(json_document_root($r))'],
	];
	foreach (WIDTHS as $width) $values[$width] = ['$x '.$width.'=9;', '(int)$r===9'];
	foreach ($values as $t => [$init,$check]) {
		$init = str_replace('>=','> =',$init);
		yield "method/$t" => ['data struct Duo<A,B> {public A $a; public B $b; public function probe<C>(C $c):C { $x C=$c; return $x; }}',
			$init.'$p Duo<int,string> = {a:1,b:"second"};$r=$p->probe<'.$t.'>($x);',$check];
		$templates = [
			'copy' => ['<T>(T $x):T {$y T=$x; return $y;}', "$t", '$x'],
			'replace' => ['<T>(T $x,T $other):T {$y T=$x; $y=$other; return $y;}', "$t", '$x,$x'],
			'choice' => ['<T>(bool $flag,const T &$x,T $other):T {if ($flag){return $x;} return $other;}', "$t", 'true,$x,$x'],
			'pair' => ['<A,B>(A $a,B $x):B {$p A=$a; $q B=$x; return $q;}', "string,$t", '"first",$x'],
			'branch' => ['<A,B>(A $a,B $x,bool $flag):B {$q B=$x; if ($flag){$p A=$a; return $q;} return $x;}', "int,$t", '6,$x,true'],
			'triple' => ['<A,B,C>(A $a,B $b,C $x):C {$p A=$a; $q B=$b; $r C=$x; $r=$x; return $r;}', "int,string,$t", '12,"second",$x'],
			'repeated' => ['<A,B,C>(A $a,B $b,C $x):C {$p A=$a; $q B=$b; return $x;}', "$t,$t,$t", '$x,$x,$x'],
			'reorder' => ['<A,B,C>(A $a,B $b,C $x):C {return inner<C,A,B>($x,$a,$b);}', "int,string,$t", '12,"second",$x'],
			'loop' => ['<A,B,C>(A $a,B $b,C $x,int $n):C {$z C=$x;while($n>0){$p A=$a;$q B=$b;$z=$x;$n-=1;} return $z;}', "string,int,$t", '"first",12,$x,2'],
		];
		foreach ($templates as $name => [$fn,$types,$args]) {
			$helper = $name === 'reorder' ? 'function inner<X,Y,Z>(X $x,Y $y,Z $z):X {return $x;}' : '';
			yield "$name/$t" => [$helper.'function probe'.$fn, $init.'$r=probe<'.$types.'>('.$args.');', $check];
		}
	}
	foreach (WIDTHS as $t) {
		yield "numeric/$t" => ['data struct Duo<A,B> {public A $a;public B $b; public function probe<C>(C $x):C where C:Integer {$x+=2;return $x;}}',
			'$p Duo<bool,string> = {a:true,b:"hello"};$x '.$t.'=5;$r=$p->probe<'.$t.'>($x);','(int)$r===7 && (int)$x===5'];
		foreach (['+'=>14, '-'=>10, '*'=>24, '/'=>6, '%'=>0] as $op=>$value) {
			foreach ([1,2,3] as $arity) {
				[$extra,$params,$types,$args] = match ($arity) {
					1 => ['','','',''],
					2 => ['A,','A $a,','string,','"word",'],
					3 => ['A,B,','A $a,B $b,','int,string,','3,"word",'],
				};
				$fn = 'function probe<'.$extra.'T>('.$params.'T $x):T where T:Integer { $x '.$op.'=2; return $x; }';
				yield "integer$arity".strtr($op, ["/"=>"div"])."/$t" => [$fn, '$x '.$t.'=12;$r=probe<'.$types.$t.'>('.$args.'$x);', '(int)$r==='.$value.' && (int)$x===12'];
			}
		}
	}
	foreach (['int'=>['1','2'],'string'=>['"a"','"a\0b"']] as $k=>[$first,$second]) {
		foreach (['int'=>'9','string'=>'"a managed value with a long payload"'] as $v=>$value) {
			$setup = '$h hash<'.$v.','.$k.'> = [];$h['.$first.']='.$value.';';
			yield "lookup/$v,$k" => ['function probe<V,K>(const hash<V,K> &$h,K $k):V where K:HashKey {return $h[$k];}',
				$setup.'$r=probe<'.$v.','.$k.'>($h,'.$first.');', '$r==='.$value];
			yield "key/$v,$k" => ['data struct Duo<A,B> {public A $a;public B $b; public function probe<C>(const hash<B,C> &$h,C $k):B where C:HashKey {return $h[$k];}}',
				$setup.'$p Duo<bool,'.$v.'> = {a:true,b:'.$value.'};$r=$p->probe<'.$k.'>($h,'.$first.');','$r==='.$value];
			yield "write/$v,$k" => ['function probe<V,K>(hash<V,K> &$h,K $k,V $v):void where K:HashKey {$h[$k]=$v;}',
				$setup.'probe<'.$v.','.$k.'>($h,'.$second.','.$value.');','count($h)===2 && $h['.$second.']==='.$value];
			yield "insert/$v,$k" => ['function probe<V,K,A>(hash<V,K> &$h,K $k,V $v,A $extra):bool where K:HashKey {$h[$k]=$v;return $h->has($k);}',
				$setup.'$r=probe<'.$v.','.$k.',int>($h,'.$second.','.$value.',1);', '$r && count($h)===2 && $h['.$second.']==='.$value];
		}
	}
	foreach (['int,string,int'=>['1,"b",9','9'],'string,int,string'=>['"a",2,"last"','"last"'],'int,int,int'=>['1,2,3','3']] as $types=>[$args,$expected]) {
		yield "record/$types" => ['data struct Triple<A,B,C> {public A $a; public B $b; public C $c; public function last():C {return $this->c;}} function probe<A,B,C>(A $a,B $b,C $c):Triple<A,B,C> {$t Triple<A,B,C> = {c:$c,b:$b,a:$a};return $t;}',
			'$t=probe<'.$types.'>('.$args.');$r=$t->last();', '$r==='.$expected];
	}
	yield 'assignment/second' => ['function probe<A,B>(A $a,B $before,B $after):B {$p A=$a;$q B=$before;$q=$after;return $q;}',
		'$r=probe<int,string>(1,"before","new long string that must replace the first");','$r==="new long string that must replace the first"'];
	yield 'assignment/first' => ['function probe<A,B>(A $before,A $after,B $b):A {$p B=$b;$q A=$before;$q=$after;return $q;}',
		'$r=probe<int,string>(1,2,"new long string");','$r===2'];
	yield 'iteration/second' => ['function probe<A,B>(A $a,B $b,int $n):B {$q B=$b;while($n>0){$p A=$a;$q=$b;$n-=1;}return $q;}',
		'$r=probe<string,int>("first",42,2);','$r===42'];
	foreach (['int,string'=>['42, "hello"','42'],'string,int'=>['"managed string passed by the caller",42','"managed string passed by the caller"'],'int,int'=>['21,42','21']] as $types=>[$args,$expected]) {
		yield "forward/$types" => ['function inner<X,Y>(X $x,Y $y):Y {return $y;} function probe<A,B>(A $a,B $b):A {$v A=$a;$v=inner<B,A>($b,$a);return $v;}',
			'$r=probe<'.$types.'>('.$args.');','$r==='.$expected];
	}
	foreach (['int'=>['1','1'], 'string'=>['"test"','"test"']] as $t=>[$arg,$expected]) {
		yield "project/$t" => ['data struct Duo<A,B> {public A $a;public B $b; public function probe<C>(C $c):Duo<B,C> {$d Duo<B,C> = {a:$this->b,b:$c}; return $d;}}',
			'$p Duo<bool,string> = {a:true,b:"hello"};$r=$p->probe('.$arg.');','$r->a==="hello" && $r->b==='.$expected];
	}
	yield 'failure/argument' => ['function fail_arg():int {throw new Exception("stop");} function probe<A,B>(A $a,B $b):B {$p A=$a;return $b;}',
		'$x string="a managed string with some extra bytes";try {$r=probe<string,int>($x,fail_arg());return false;}catch(Exception $e){}','$x==="a managed string with some extra bytes"'];
	yield 'overflow/conversion' => ['function probe<A,T>(A $a,T $x):T where T:Integer { $x+=2; return $x; }',
		'$x int8=127;try {probe<string,int8>("first",$x);}finally{echo (int)$x;}','false',[127,'integer_cast_out_of_range']];
	yield 'different/arms' => ['function probe<A,B>(A $a,B $x,B $y,bool $flag):B {if($flag){$p A=$a;return $x;}return $y;}',
		'$x=probe<int,string>(3,"true arm","false arm",true);$y=probe<int,string>(3,"true arm","false arm",false);','$x==="true arm" && $y==="false arm"'];
	yield 'nested/read'  => ['function probe<T>(const vector<vector<T>> &$v):T {return $v[0][0];}', '$row vector<int> = [4];$rows vector<vector<int>> = [$row];$r=probe<int>($rows);','$r===4'];
	yield 'vector/project' => ['function probe<A,B,C>(const vector<A> &$v,B $b,C $c):vector<C> {$out vector<C> = []; foreach($v as $item){$out[]=$c;}return $out;}',
		'$v vector<int> = [1,2];$r=probe<int,string,bool>($v,"b",true);','count($r)===2 && $r[1]'];
	yield 'callback/three' => ['function probe<A,B,C>(A $a,B $b,callback<C,A> $cb):C {return $cb($a);}', '$r=probe<int,string,bool>(5,"b",fn($n)=>$n===5);','$r===true'];
	foreach ([
		'element arithmetic'=>['<T>(T $a):T {return $a+1;}','Unsupported binary operands'],
		'independent integers'=>['<T,U>(T $a,U $b):T where T:Integer,U:Integer {return $a+$b;}','Unsupported binary operands'],
		'implicit key'=>['<V,K>(hash<V,K> &$h):int {return count($h);}','HashKey'],
		'element equality'=>['<T>(T $a,T $b):bool {return $a===$b;}','Unsupported binary operands'],
		'key arithmetic'=>['<T>(T $a):T where T:HashKey {return $a+1;}','Unsupported binary operands'],
		'copy only collection'=>['<T>(vector<T> &$v):int where T:Copyable {return count($v);}','Element'],
		'independent return'=>['<A,B>(A $a,B $b):B {return $a;}','conversion from A to B'],
	] as $id=>[$fn,$error]) yield "reject/$id"=>['function probe'.$fn,'',null,$error];
}

/** Each unequal pair exercises the complete width or identity of its provider. @return array<string,array{string,string}> */
function equality_samples(): array
{
	return ['int'=>['1','4294967297'],'uint32'=>['3','65539'],'int16'=>['-53','203'],
		'byte'=>['11','12'],'bool'=>['false','true'],'string'=>['"managed text same prefix\0a"','"managed text same prefix\0b"'],
		'Shade'=>['Shade::Blue','Shade::Yellow'],'Box'=>['new Box()','new Box()']];
}

/** Equal values, absent alternatives and values that differ only above the low byte. @return array<string,array{string,string}> */
function optional_samples(): array
{
	return ['?int'=>['1','4294967297'],'?uint32'=>['3','65539'],'?int16'=>['null','203'],
		'?byte'=>['254','255'],'?bool'=>['false','null'],'?float64'=>['-0.0','1.75'],'float64'=>['-0.0','-0.125'],
		'?int8'=>['-100','null'],'?uint16'=>['1','257'],'?int32'=>['null','-49000']];
}
