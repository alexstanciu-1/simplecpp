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

/** Force different high bytes on replacement. Check backing values across multiple type positions. */
function slot_delivery_cases(): Generator
{
	foreach ([
		'Negative8'=>[17,-100], 'Positive8'=>[0,255], 'Negative16'=>[12,-32000],
		'Positive16'=>[5,65000], 'Negative32'=>[256,-2000000000], 'Positive32'=>[7,4100000000],
		'Signed64'=>[1099511627776,-20000000000], 'StringTag'=>['"first"','"last"'],
	] as $t=>[$a,$b]) {
		$kind = $t==='StringTag'?'string':'int';
		$prefix = "enum $t : $kind {case Old=$a;case Next=$b;}";
		$start = '$x '.$t.'='.$t.'::Old;$y '.$t.'='.$t.'::Next;$v vector<'.$t.'> = [$x,$x,$y];';
		$check = 'enum_value($v[0])==='.$a.' && enum_value($v[1])==='.$b.' && enum_value($v[2])==='.$b;
		$more = $check.' && count($v)===4 && enum_value($v[3])==='.$b;
		$vector = '$w vector<'.$t.'> = [$x,$y];';
		$call = 'probe<'.$t.'>($v,$y);';
		foreach ([
			'write'=>'$v[1]=$y;$v[]=$y;',
			'local'=>'$tmp T=$y;$v[1]=$tmp;$v[]=$tmp;',
			'fill'=>'$v[1]=$y;$v->resize(4,$y);',
			'self'=>'$v[1]=$v[2];$v[]=$v[1];',
			'loop'=>'foreach($v as $i=>&$slot){if($i===1){$slot=$y;}}$v[]=$y;',
			'read'=>'$v[1]=$y;$v->resize(4,$v[1]);',
		] as $op=>$body) {
			yield "deliver_$op/$t"=>[$prefix.'function probe<T>(vector<T> &$v,T $y):void {'.$body.'}',$start.$call,$more];
		}
		$params='(const vector<T> &$w,vector<T> &$v):void ';
		$both=$start.$vector.'probe<'.$t.'>($w,$v);';
		foreach ([
			'transfer'=>'$v[1]=$w[1];$v[]=$w[1];',
			'copy'=>'$v[1]=$w[1];$v->resize(4,$w[1]);',
			'visit'=>'foreach($v as $i=>&$slot){if($i===1){$slot=$w[1];}}$v[]=$w[1];',
		] as $op=>$body) {
			yield "deliver_$op/$t"=>[$prefix.'function probe<T>'.$params.'{'.$body.'}',$both,$more.' && $w[1]===$y'];
		}
		$setter='function inner<T>(T &$out,T $next):void {$out=$next;}';
		$loop='foreach($v as $i=>&$slot){if($i===1){inner<T>($slot,$y);}}';
		yield "deliver_set/$t"=>[$prefix.$setter.'function probe<T>(vector<T> &$v,T $y):void {'.$loop.'}',$start.$call,$check];
		yield "deliver_member/$t"=>[$prefix.$setter.duo('(vector<C> &$v,C $y):void',str_replace('T','C',$loop)),
			$start.'$p Duo<bool,int> = {a:false,b:9};$p->probe<'.$t.'>($v,$y);',$check];
		$helper='function inner<T>(vector<T> &$v,T $y):void {$v[]=$y;}';
		$receiver='$p Duo<'.$t.',bool> = {a:$y,b:true};';
		$method='(vector<A> &$v,C $c):void';
		$invoke='$p->probe<int>($v,1);';
		foreach ([
			'field'=>'$v[1]=$this->a;$v[]=$this->a;',
			'forward'=>'$v[1]=$this->a;inner<A>($v,$this->a);',
			'append'=>'$v[1]=$v[2];inner<A>($v,$v[1]);',
		] as $op=>$body) {
			yield "deliver_$op/$t"=>[$prefix.($op==='field'?'':$helper).duo($method,$body),$start.$receiver.$invoke,$more];
		}
	}
}

/** One shared body must preserve live borrows even when two positions use different physical widths. */
function destination_cases(): Generator
{
	yield from invalid_destination_cases();
	$samples = [
		'int8'=>['-100','11'],'int16'=>['-32000','128'],'int32'=>['-2000000000','12345'],'int'=>['-1099511627776','7'],
		'byte'=>['254','0'],'uint16'=>['65000','2'],'uint32'=>['4100000000','72'],'float'=>['-1.25','2.75'],
		'bool'=>['true','false'],'string'=>['"first long managed string for testing"','"second managed string for testing"'],
		'Shade'=>['Shade::Blue','Shade::Yellow'],
	];
	foreach (['W8'=>[-110,8],'W16'=>[-31000,512],'W32'=>[-2000000000,400],'U32'=>[4100000000,15]] as $t=>[$a,$b])
		$samples[$t]=[$t.'::First',$t.'::Second',"enum $t:int {case First=$a;case Second=$b;}"];
	foreach ($samples as $t=>$sample) {
		[$a,$b]=$sample;
		$prefix=($sample[2]??'').'class Duo {public '.$t.' $x='.$a.';public byte $guard=99;}';
		$init='$p=new Duo();$x '.$t.'='.$a.';$y '.$t.'='.$b.';';
		$both='$x===$y && $p->x===$y && $p->guard==99';
		$call='probe<'.$t.'>';
		$write='function probe<T>(T &$out,T $next):void {$out=$next;}';
		$inner='function inner<T>(T &$out,T $next):void {$out=$next;}';
		yield "destForward/$t"=>[$prefix.$inner.'function probe<T>(T $next,T &$out):void {inner<T>($out,$next);}',
			$init.$call.'($y,$x);'.$call.'($y,$p->x);',$both];
		yield "destPrivate/$t"=>[$prefix.$inner.'function probe<T>(T $out,T $next):T {inner<T>($out,$next);return $out;}',
			$init.'$r='.$call.'($x,$y);$s='.$call.'($p->x,$y);','$x===$p->x && $x!==$y && $r===$y && $s===$y && $p->guard==99'];
		yield "destLocal/$t"=>[$prefix.$inner.'function probe<T>(T $old,T $next):T {$out T=$old;inner<T>($out,$next);return $out;}',
			$init.'$r='.$call.'($x,$y);$s='.$call.'($p->x,$y);','$x===$p->x && $x!==$y && $r===$y && $s===$y && $p->guard==99'];
		$swap='function inner<T>(T &$out,T &$next):void {$old T=$out;$out=$next;$next=$old;}';
		yield "destReverse/$t"=>[$prefix.$swap.'function probe<T>(T &$x,T &$y):void {inner<T>($y,$x);}',
			$init.$call.'($p->x,$y);'.$call.'($x,$p->x);','$x=='.$b.' && $p->x=='.$a.' && $y=='.$a.' && $p->guard==99'];
		yield "destCommit/$t"=>[$prefix.'function inner<T>(T $x):T {return $x;}function probe<T>(T &$x,T $y):void {$x=inner<T>($y);}',
			$init.$call.'($x,$y);'.$call.'($p->x,$y);',$both];
		yield "destination/$t"=>[$prefix.$write,$init.$call.'($x,$y);'.$call.'($p->x,$y);',$both];
		yield "destRead/$t"=>[$prefix.'function probe<T>(T &$out,T $next):T {$out=$next;return $out;}',
			$init.'$r='.$call.'($x,$y);$s='.$call.'($p->x,$y);',$both.' && $r===$y && $s===$y'];
		yield "destExchange/$t"=>[$prefix.'function probe<T>(T &$x,T &$y):void {$old T=$x;$x=$y;$y=$old;}',
			$init.$call.'($p->x,$y);'.$call.'($x,$p->x);'.$call.'($x,$x);','$x=='.$b.' && $p->x=='.$a.' && $y=='.$a.' && $p->guard==99'];
		yield "destAlias/$t"=>[$prefix.'function probe<T>(const T &$view,T &$out,T $next):T {$out=$next;return $view;}',
			$init.'$r='.$call.'($x,$x,$y);$s='.$call.'($p->x,$p->x,$y);',$both.' && $r===$y && $s===$y'];
		yield "destSnapshot/$t"=>[$prefix.'function probe<T>(T $old,T &$out,T $next):T {$out=$next;return $old;}',
			$init.'$r='.$call.'($x,$x,$y);$s='.$call.'($p->x,$p->x,$y);',$both.' && $r=='.$a.' && $s=='.$a];
		yield "destConditional/$t"=>[$prefix.'function probe<T>(T &$out,T $next,bool $skip):void {if($skip){return;}$out=$next;}',
			$init.$call.'($p->x,$y,true);if($p->x!==$x){return false;}'.$call.'($p->x,$y,false);'.$call.'($x,$y,false);',$both];
	}
}

/** Managed replacements must keep both the old snapshot and all aliases valid through commit. */
function live_destination_cases(): Generator
{
	foreach ([
		'?int'=>['$x ?int=null;$y ?int=42;','$a===null','$a!==null && $a===42'],
		'?bool'=>['$x ?bool=null;$y ?bool=true;','$a===null','$a!==null && $a===true'],
		'Item'=>['$x Item=new Item();$y Item=new Item();$y->n=41;','$a->n===9','$a->n===41'],
		'Box'=>['$x=new Box();$y=new Box();$y->n=41;','$a->n===17','$a->n===41'],
		'value<Box>'=>['$x value<Box> = new Box();$y value<Box> = new Box();$y->n=41;','$a->n===17','$a->n===41'],
		'shared<Item>'=>['$x shared<Item> = new Item();$y shared<Item> = new Item();$y->n=41;','$a->n===9','$a->n===41'],
		'weak<Item>'=>['$u shared<Item> = new Item();$v shared<Item> = new Item();$v->n=41;$x=weak($u);$y=weak($v);','lock($a)->n===9','lock($a)->n===41'],
		'Slot<string>'=>['$x Slot<string> = {value:"first long managed string"};$y Slot<string> = {value:"second long managed string"};',
			'$a->value==="first long managed string"','$a->value==="second long managed string"'],
		'vector<int>'=>['$x vector<int> = [9];$y vector<int> = [41];','$a[0]===9','$a[0]===41'],
		'vector<string>'=>['$x vector<string> = ["first"];$y vector<string> = ["second"];','$a[0]==="first"','$a[0]==="second"'],
		'vector<vector<int>>'=>['$x vector<vector<int>> = [[9]];$y vector<vector<int>> = [[41]];','$a[0][0]===9','$a[0][0]===41'],
		'hash<string,int>'=>['$x hash<string,int> = [1=>"first"];$y hash<string,int> = [1=>"second"];','$a[1]==="first"','$a[1]==="second"'],
		'json_document'=>['$e ?json_parse_error=null;take($x,$err,$ok)=json_document_parse("{}", $e);if(!$ok){return false;}'.
			'take($y,$err2,$ok2)=json_document_parse("[]", $e);if(!$ok2){return false;}','is_success(json_document_root($a))','is_success(json_document_root($a))'],
	] as $t=>[$init,$old,$new]) {
		$call='probe<'.$t.'>';
		$x=str_replace('$a','$x',$new);
		$y=str_replace('$a','$y',$new);
		foreach ([
			'liveSet'=>['(T &$out,T $next):void {$out=$next;}',$call.'($x,$y);',$y],
			'liveSelf'=>['(T &$out,const T &$from):void {$out=$from;}',$call.'($x,$y);'.$call.'($x,$x);',$y],
			'liveAlias'=>['(const T &$read,T &$out,T $next):T {$out=$next;return $read;}','$a='.$call.'($x,$x,$y);',$new],
			'liveOld'=>['(T $before,T &$out,T $next):T {$out=$next;return $before;}','$a='.$call.'($x,$x,$y);',$old],
			'liveSwap'=>['(T &$out,T &$next):void {$old T=$out;$out=$next;$next=$old;}',$call.'($x,$y);',str_replace('$a','$y',$old)],
		] as $family=>[$decl,$body,$check]) yield "$family/$t"=>['function probe<T>'.$decl,$init.$body,$x.' && '.$check];
	}
}

/** These diagnoses belong to ordinary binding before any physical convention is chosen. */
function invalid_destination_cases(): Generator
{
	$write='function probe<T>(T &$out,T $next):void {$out=$next;}';
	foreach ([
		'temporary'=>['probe<int>(4,7);','stable variable storage'],
		'cast'=>['$x byte=1;probe<int>((int)$x,7);','stable variable storage'],
		'wrong'=>['$x byte=1;probe<int>($x,7);','exact storage type'],
		'const'=>['function inner(const int &$x):void {probe<int>($x,2);}$a=1;inner($a);','read-only reference'],
		'index'=>['$v vector<int> = [1,2];probe<int>($v[0],3);','stable variable storage'],
		'inline'=>['$v Item=new Item();probe<int>($v->n,4);','stable variable storage'],
		'owner'=>['$v=new Box();probe<float>($v->n,4.0);','exact storage type'],
		'named'=>['$v=1;probe<int>(next:2,out:$v);','Named arguments'],
		'readonly'=>['function inner<T>(const T &$x,T $y):void {$x=$y;}$v=1;inner<int>($v,2);','read-only reference'],
	] as $id=>[$body,$expected]) yield "rejectDestination/$id"=>[$write.$body,'',null,$expected];
}

/** Independently check the declared integer range and the physical place used for commit. */
function integer_destination_cases(): Generator
{
	foreach (WIDTHS as $t) {
		$prefix='class Duo {public '.$t.' $x=12;public byte $guard=99;}';
		$init='$x '.$t.'=12;$p=new Duo();';
		$call='probe<'.$t.'>';
		foreach (['+'=>14,'-'=>10,'*'=>24,'/'=>6,'%'=>0] as $op=>$want) {
			$decl='<T>(T &$x):void where T:Integer { $x '.$op.'=2; }';
			$body=$init.$call.'($x);'.$call.'($p->x);';
			$check='(int)$x==='.$want.' && (int)$p->x==='.$want.' && $p->guard==99';
			$name=str_replace('/','div',$op);
			yield "directWrite$name/$t"=>[$prefix.'function probe'.$decl,$body,$check];
			yield "passWrite$name/$t"=>[$prefix.'function inner'.$decl.'function probe<T>(T &$x):void where T:Integer {inner<T>($x);}',$body,$check];
		}
	}
	foreach ([
		'i8'=>['int8',127,'+=1','integer_cast_out_of_range'],
		'i16'=>['int16',-32768,'-=1','integer_cast_out_of_range'],
		'i32'=>['int32',2147483647,'*=2','integer_cast_out_of_range'],
		'u8'=>['byte',0,'-=1','integer_cast_out_of_range'],
		'u32'=>['uint32',4294967295,'+=1','integer_cast_out_of_range'],
		'divide'=>['int',9,'/=$x-$x','division_by_zero'],
		'remainder'=>['uint16',63248,'%=$x-$x','modulo_by_zero'],
	] as $name=>[$t,$before,$op,$error]) {
		foreach (['local'=>'$x','field'=>'$p->x'] as $where=>$arg) {
			$fn='class Duo {public '.$t.' $x='.$before.';public byte $guard=99;}function probe<T>(T &$x):void where T:Integer {$x'.$op.';}';
			$init='$p=new Duo();$x '.$t.'='.$before.';try{probe<'.$t.'>('.$arg.');}finally{echo (int)'.$arg.';echo (int)$p->guard;}';
			yield "failWrite_$where$name/$t"=>[$fn,$init,'false',[$before.'99',$error]];
		}
	}
}

/** Apply the same alias, failure and ownership checks through a receiver with two independent binders. */
function method_destination_cases(): Generator
{
	foreach ([destination_cases(),live_destination_cases(),integer_destination_cases()] as $cases) {
		foreach ($cases as $id=>$row) {
			if ($row[2]===null) continue;
			$record='data struct Duo<A,B> {public A $first;public B $other;public function probe<T>';
			$row[0]=str_replace('Duo','Triple',$row[0]);
			$row[1]=str_replace('Duo','Triple',$row[1]);
			$row[0]=str_replace('function probe<T>',$record,$row[0]).'}';
			$row[1]='$holder Duo<string,int> = {first:"retained receiver for write",other:7};'.str_replace('probe<','$holder->probe<',$row[1]);
			yield 'member_'.$id=>$row;
		}
	}
}

/** Independently writable types can coincide, trade declaration order or use different storage. */
function paired_destination_cases(): Generator
{
	$values=[
		'byte'=>['254','5'],'int16'=>['-29200','500'],'int'=>['-16543','1099511627776'],
		'Shade'=>['Shade::Blue','Shade::Yellow'],'string'=>['"managed text before the operation"','"managed text after the operation"'],
		'bool'=>['false','true'],
	];
	foreach ($values as $a=>[$oldA,$newA]) foreach ($values as $b=>[$oldB,$newB]) {
		$types="$a,$b";
		$before='$x '.$a.'='.$oldA.';$y '.$b.'='.$oldB.';$u '.$a.'='.$newA.';$v '.$b.'='.$newB.';';
		$write='(A &$x,B &$y,A $u,B $v)';
		$call='probe<'.$types.'>($x,$y,$u,$v);';
		$test='$x===$u && $y===$v';
		$fn='function probe<A,B>'.$write;
		$receiver='$p Duo<'.$a.',bool> = {a:$u,b:false};';
		$invoke='$p->probe<'.$b.'>($x,$y,$u,$v);';
		foreach ([
			'pairWrite'=>[':void {$x=$u;$y=$v;}','',$test],
			'pairFirst'=>[':A {$a A=$x;$x=$u;$y=$v;return $a;}','$r=',$test.' && $r=='.$oldA],
			'pairSecond'=>[':B {$x=$u;$y=$v;return $y;}','$r=',$test.' && $r===$v'],
		] as $family=>[$body,$r,$check]) {
			yield "$family/$types"=>[$fn.$body,$before.$r.$call,$check];
			$decl='data struct Duo<A,Z> {public A $a;public Z $b;public function probe<B>'.$write.$body.'}';
			yield "member_$family/$types"=>[$decl,$before.$receiver.$r.$invoke,$check];
		}
		$inner='function inner<T>(T &$out,T $next):void {$out=$next;}';
		$pair='function inner<A,B>'.$write.':void {$x=$u;$y=$v;}';
		foreach ([
			'pairSeparate'=>[$inner,'inner<B>($y,$v);inner<A>($x,$u);'],
			'pairReverse'=>[$pair,'inner<B,A>($y,$x,$v,$u);'],
		] as $family=>[$child,$body]) {
			yield "$family/$types"=>[$child.$fn.':void {'.$body.'}',$before.$call,$test];
			$decl='data struct Duo<A,Z> {public A $a;public Z $b;public function probe<B>'.$write.':void {'.$body.'}}';
			yield "member_$family/$types"=>[$child.$decl,$before.$receiver.$invoke,$test];
		}
	}
}

/** Collection reads commit to an independently selected caller slot only after successful delivery. */
function collection_destination_cases(): Generator
{
	foreach ([
		'int'=>['-53','47'],'uint32'=>['4100000000','7'],'float'=>['1.25','2.75'],'bool'=>['false','true'],
		'string'=>['"long first retained string"','"long second retained string"'],'Shade'=>['Shade::Blue','Shade::Yellow'],
	] as $t=>[$a,$b]) {
		$start='$x '.$t.'='.$a.';$y '.$t.'='.$b.';$v vector<'.$t.'> = [$x,$y];';
		$read='(const vector<T> &$v,T &$out):void ';
		$inner='function inner<T>'.$read.'{$out=$v[1];}';
		$check='$x===$y && $v[0]=='.$a.' && $v[1]===$y';
		foreach ([
			'indexed'=>['','$out=$v[1];'],
			'local'=>['','$s T=$v[1];$out=$s;'],
			'loop'=>['','foreach($v as $item){$out=$item;}'],
			'forward'=>[$inner,'inner<T>($v,$out);'],
		] as $op=>[$helper,$body]) {
			yield "vectorOut_$op/$t"=>[$helper.'function probe<T>'.$read.'{'.$body.'}',$start.'probe<'.$t.'>($v,$x);',$check];
			yield "methodVectorOut_$op/$t"=>[$helper.duo(str_replace('T','C',$read),str_replace('T','C',$body)),
				$start.'$p Duo<bool,int> = {a:false,b:9};$p->probe<'.$t.'>($v,$x);',$check];
		}
	}
	foreach (['int'=>['1','2'],'string'=>['"a"','"a\0b"']] as $k=>[$first,$missing]) {
		foreach (['int'=>['11','23'],'string'=>['"previous value of destination"','"the entry stored in our hash"']] as $v=>[$a,$b]) {
			$init='$x '.$v.'='.$a.';$h hash<'.$v.','.$k.'> = [];$h['.$first.']='.$b.';';
			$decl='(const hash<V,K> &$h,K $key,V &$out):void where K:HashKey ';
			$check='$h['.$first.']==='.$b.' && $x===';
			$inner='function inner<K,V>'.$decl.'{$out=$h[$key];}';
			foreach ([
				'indexed'=>['','$out=$h[$key];',$first,$b],
				'missing'=>['','if($h->has($key)){$out=$h[$key];}',$missing,$a],
				'hit'=>['','if($h->has($key)){$out=$h[$key];}',$first,$b],
				'loop'=>['','foreach($h as $i=>$item){$out=$item;}',$first,$b],
				'forward'=>[$inner,'inner<K,V>($h,$key,$out);',$first,$b],
			] as $op=>[$helper,$body,$key,$want]) {
				foreach (['VK'=>["$v,$k",'V,K'],'KV'=>["$k,$v",'K,V']] as $order=>[$types,$params]) {
					yield "hashOut_$order$op/$v,$k"=>[$helper.'function probe<'.$params.'>'.$decl.'{'.$body.'}',
						$init.'probe<'.$types.'>($h,'.$key.',$x);',$check.$want];
				}
				yield "methodHashOut_$op/$v,$k"=>[$helper.duo('(const hash<C,A> &$h,A $key,C &$out):void',strtr($body,['K'=>'A','V'=>'C']),' where A:HashKey'),
					$init.'$p Duo<'.$k.',int> = {a:'.$first.',b:7};$p->probe<'.$v.'>($h,'.$key.',$x);',$check.$want];
			}
		}
	}
}

/** A live traversal slot has the container's width even when a scalar local of that type is wider. */
function iteration_destination_cases(bool $nested = false): Generator
{
	$values=[
		'int'=>['-53','47'],'uint16'=>['65000','1'],'int32'=>['-1800000000','22'],'uint32'=>['4100000000','7'],
		'float'=>['1.25','2.75'],'bool'=>['false','true'],'string'=>['"long first retained string"','"long second retained string"'],
		'Shade'=>['Shade::Blue','Shade::Yellow'],
		'TinyTag'=>['TinyTag::X','TinyTag::Y','enum TinyTag:int8 {case X=-117;case Y=100;}'],
		'BigTag'=>['BigTag::X','BigTag::Y','enum BigTag:uint32 {case X=4100000000;case Y=100;}'],
		'ByteTag'=>['ByteTag::X','ByteTag::Y','enum ByteTag:byte {case X=252;case Y=100;}'],
	];
	foreach ($values as $t=>$sample) {
		[$a,$b]=$sample;
		$before='$x '.$t.'='.$a.';$y '.$t.'='.$b.';';
		$invoke='probe<'.$t.'>';
		$writer='function inner<T>(T &$out,T $next):void {$out=$next;}';
		foreach (['vector'=>'vector<'.$t.'> = [$x,$x];','hash'=>'hash<'.$t.',int> = [0=>$x,1=>$x];'] as $name=>$decl) {
			if ($name==='hash' && $t==='float') continue;
			if ($nested) {
				if ($name==='hash' && !in_array($t,['int','string'],true)) continue;
				$kind=$name==='vector'?'vector<T>':'hash<T,int>';
				$setup=$before.'$v '.$decl;
				$check='$v[0]===$y && $v[1]===$x';
				$sig='('.$kind.' &$v,T $next):void';
				$body='foreach($v as &$z){inner<T>($z,$next);break;}';
				$free=$name==='hash'?'probe<T,K>'.str_replace(',int>',',K>',$sig).' where K:HashKey':'probe<T>'.$sig;
				$call=$name==='hash'?'probe<'.$t.',int>':$invoke;
				yield "walk_{$name}free/$t"=>[($sample[2]??'').$writer.'function '.$free.'{'.$body.'}',
					$setup.$call.'($v,$y);',$check];
				yield "walk_{$name}method/$t"=>[($sample[2]??'').$writer.duo(str_replace('T','C',$sig),str_replace('T','C',$body)),
					$setup.'$p Duo<bool,int> = {a:false,b:9};$p->probe<'.$t.'>($v,$y);',$check];
				continue;
			}
			$init=$before.'$v '.$decl.'foreach($v as &$z){';
			foreach ([
				'set'=>['function probe<T>(T &$out,T $next):void {$out=$next;}',$invoke.'($z,$y);'],
				'observe'=>['function probe<T>(T &$out,const T &$view,T $next):T {$out=$next;return $view;}',
					'if('.$invoke.'($z,$z,$y)!==$y){return false;}'],
				'forward'=>[$writer.'function probe<T>(T $next,T &$out):void {inner<T>($out,$next);}',$invoke.'($y,$z);'],
				'swap'=>['function probe<T>(T &$x,T &$y):void {$t T=$x;$x=$y;$y=$t;}',
					'$tmp '.$t.'=$y;'.$invoke.'($z,$tmp);if($tmp!==$x){return false;}'],
			] as $family=>[$fn,$use]) {
				yield "slot_$name$family/$t"=>[($sample[2]??'').$fn,$init.$use.'if($z!==$y){return false;}break;}','$v[0]===$y && $v[1]===$x'];
			}
		}
	}
}

/** One generic value with a known key must preserve the same table policy across calls. */
function fixed_key_cases(): Generator
{
	foreach (['int'=>['1','2'],'string'=>['"x"','"x\0y"']] as $k=>[$first,$next]) {
		foreach (['int'=>['11','23'],'string'=>['"first value in dictionary"','"second value in dictionary"']] as $v=>[$old,$new]) {
			$table='$h hash<'.$v.','.$k.'> = [];$h['.$first.']='.$old.';';
			$borrow='(const hash<T,'.$k.'> &$h,'.$k.' $key):';
			$mutable='(hash<T,'.$k.'> &$h,'.$k.' $key,T $next):';
			$walk='(hash<T,'.$k.'> &$h,T $next):void';
			$setter='function inner<T>(T &$target,T $next):void {$target=$next;}';
			$reader='function inner<V,K>(const hash<V,K> &$h,K $key):V where K:HashKey {return $h[$key];}';
			$get='$r=probe<'.$v.'>($h,'.$first.');';
			$push='$r=probe<'.$v.'>($h,'.$next.','.$new.');';
			$apply='probe<'.$v.'>($h,'.$new.');';
			$changed='$h['.$first.']==='.$new.' && count($h)===1';
			foreach ([
				'count'=>['','(const hash<T,'.$k.'> &$h):int','return count($h);','$r=probe<'.$v.'>($h);','$r===1'],
				'lookup'=>['',$borrow.'T','return $h[$key];',$get,'$r==='.$old],
				'forward'=>[$reader,$borrow.'T','return inner<T,'.$k.'>($h,$key);',$get,'$r==='.$old],
				'has'=>['',$borrow.'bool','return $h->has($key);',$get,'$r'],
				'insert'=>['',$mutable.'T','$h[$key]=$next;return $h[$key];',$push,'count($h)===2 && $r==='.$new.' && $h['.$first.']==='.$old],
				'remove'=>['','(hash<T,'.$k.'> &$h,'.$k.' $key):bool','return $h->remove($key);',$get,'$r && count($h)===0'],
				'walk'=>['',$walk,'foreach($h as &$slot){$slot=$next;}',$apply,$changed],
				'alias'=>[$setter,$walk,'foreach($h as &$slot){inner<T>($slot,$next);}',$apply,$changed],
				'revisit'=>['',$walk,'foreach($h as $key=>$slot){$h[$key]=$next;}',$apply,$changed],
			] as $op=>[$helper,$signature,$body,$use,$check]) {
				yield "fixed_$op/$v,$k"=>[$helper.'function probe<T>'.$signature.'{'.$body.'}',$table.$use,$check];
			}
		}
	}
}

/** Independently vary the canonical value, retained word, key layout and receiver. */
function table_word_cases(): Generator
{
	$values=[
		'int8'=>['-108','53'], 'int16'=>['-11000','19006'], 'int32'=>['-1999999999','1111111111'],
		'uint16'=>['65200','3'], 'uint32'=>['4100000000','1'], 'bool'=>['true','false'],
		'Shade'=>['Shade::Blue','Shade::Yellow'],
		'SignedTag'=>['SignedTag::X','SignedTag::Y','enum SignedTag:int {case X=-117;case Y=100;}'],
		'LargeTag'=>['LargeTag::X','LargeTag::Y','enum LargeTag:uint32 {case X=4100000000;case Y=100;}'],
	];
	foreach (['int'=>['1','2'],'string'=>['"x"','"x\0y"']] as $k=>[$first,$next]) {
		foreach ($values as $t=>$sample) {
			[$old,$new]=$sample;
			$init='$x '.$t.'='.$old.';$y '.$t.'='.$new.';$h hash<'.$t.','.$k.'> = [];$h['.$first.']=$x;';
			$view='(const hash<T,K> &$h,K $key):';
			$write='(hash<T,K> &$h,K $key,T $next):';
			$walk='(hash<T,K> &$h,T $next):void';
			$read='function inner<T,K>'.$view.'T where K:HashKey {return $h[$key];}';
			$put='function inner<T>(T &$slot,T $next):void {$slot=$next;}';
			$changed='$h['.$first.']===$y && count($h)===1';
			foreach ([
				'lookup'=>['',$view.'T','return $h[$key];',$first,'$r===$x'],
				'forward'=>[$read,$view.'T','return inner<T,K>($h,$key);',$first,'$r===$x'],
				'local'=>['',$view.'T','$item T=$h[$key];return $item;',$first,'$r===$x'],
				'insert'=>['',$write.'T','$h[$key]=$next;return $h[$key];',$next.',$y','count($h)===2 && $r===$y && $h['.$first.']===$x'],
				'replace'=>['',$write.'T','$h[$key]=$next;return $h[$key];',$first.',$y','$r===$y && '.$changed],
				'walk'=>['',$walk,'foreach($h as &$slot){$slot=$next;}','$y',$changed],
				'alias'=>[$put,$walk,'foreach($h as &$slot){inner<T>($slot,$next);}','$y',$changed],
				'revisit'=>['',$walk,'foreach($h as $key=>$slot){$h[$key]=$next;}','$y',$changed],
				'snapshot'=>['','(const hash<T,K> &$h,T $out):T','foreach($h as $slot){$out=$slot;}return $out;','$y','$r===$x'],
			] as $op=>[$helper,$signature,$body,$args,$check]) {
				$prefix=($sample[2]??'').$helper;
				$use=str_ends_with($signature,':void')?'':'$r=';
				yield "entries_$op/$t,$k"=>[$prefix.'function probe<T,K>'.$signature.' where K:HashKey {'.$body.'}',
					$init.$use.'probe<'.$t.','.$k.'>($h,'.$args.');',$check];
				yield "memberEntries_$op/$t,$k"=>[$prefix.duo(strtr($signature,['T'=>'C','K'=>'A']),strtr($body,['T'=>'C','K'=>'A']),' where A:HashKey'),
					$init.'$p Duo<'.$k.',int> = {a:'.$first.',b:7};'.$use.'$p->probe<'.$t.'>($h,'.$args.');',$check];
			}
		}
	}
}

/** Force a sign change through a table reference. The stored word can be wider than T. */
function table_integer_cases(): Generator
{
	foreach (['int32','uint16','uint32','int'] as $t) {
		foreach (['int'=>'7','string'=>'"a key"'] as $k=>$key) {
			foreach (['direct','forward','method','bridge'] as $mode) {
				$member=$mode==='method' || $mode==='bridge';
				$forward=$mode==='forward' || $mode==='bridge';
				foreach (['plus'=>[1,'+=2',3],'minus'=>[3,'-=2',1],'times'=>[4,'*=2',8],'div'=>[8,'/=2',4],'mod'=>[5,'%=2',1]] as $op=>[$start,$calc,$expected]) {
					if ($t==='int32' && $op==='plus') [$start,$expected]=[-1,1];
					if ($t==='int32' && $op==='minus') [$start,$expected]=[1,-1];
					$helper=$forward?'function inner<T>(T &$slot):void where T:Integer {$slot'.$calc.';}':'';
					$body='foreach($h as &$slot){'.($forward?'inner<T>($slot);':'$slot'.$calc.';').'}';
					$fn=$member?duo('(hash<C,A> &$h):void where C:Integer',str_replace('<T>','<C>',$body),' where A:HashKey'):
						'function probe<T,K>(hash<T,K> &$h):void where T:Integer,K:HashKey {'.$body.'}';
					$setup='$x '.$t.'='.$start.';$h hash<'.$t.','.$k.'> = ['.$key.'=>$x];';
					$setup.=$member?'$p Duo<'.$k.',int> = {a:'.$key.',b:42};$p->probe<'.$t.'>($h);':'probe<'.$t.','.$k.'>($h);';
					yield "adjust_{$mode}_$op/$t,$k"=>[$helper.$fn,$setup,'(int)$h['.$key.']==='.$expected];
				}
			}
		}
	}
	foreach (['int32'=>[2147483647,'+=1'],'uint16'=>[0,'-=1'],'uint32'=>[4100000000,'*=2']] as $t=>[$start,$calc]) {
		foreach (['direct','forward'] as $mode) {
			$helper=$mode==='direct'?'':'function inner<T>(T &$slot):void where T:Integer {$slot'.$calc.';}';
			$body='foreach($h as &$slot){'.($helper?'inner<T>($slot);':'$slot'.$calc.';').'}';
			$fn=$helper.'function probe<T,K>(hash<T,K> &$h):void where T:Integer,K:HashKey {'.$body.'}';
			$setup='$x '.$t.'='.$start.';$h hash<'.$t.',int> = [7=>$x];try{probe<'.$t.',int>($h);}finally{echo (int)$h[7];}';
			yield "reject_adjust_{$mode}_$t/int"=>[$fn,$setup,'false',[(string)$start,'integer_cast_out_of_range']];
		}
	}
}

/** An open function can place a borrowed collection before or after its key or value. */
function position_cases(): Generator
{
	foreach (['int'=>['1','7'],'uint32'=>['4100000000','113'],'string'=>['"long first value for copy"','"managed value after reallocation"'],'Shade'=>['Shade::Blue','Shade::Yellow']] as $t=>[$one,$two]) {
		$setup='$x '.$t.'='.$one.';$y '.$t.'='.$two.';$v vector<'.$t.'> = [$y];';
		foreach ([
			'append'=>['T $x,vector<T> &$v','void','$v[]=$x;','$x,$v','count($v)===2 && $v[1]===$x'],
			'get'=>['int $i,const vector<T> &$v','T','return $v[$i];','0,$v','$r===$y'],
			'put'=>['int $i,T $x,vector<T> &$v','T','$v[$i]=$x;return $v[$i];','0,$x,$v','$r===$x && $v[0]===$x'],
			'fill'=>['T $x,vector<T> &$v','void','$v->resize(3,$x);','$x,$v','count($v)===3 && $v[2]===$x'],
		] as $family=>[$args,$return,$body,$use,$check]) {
			$call=($return==='void'?'':'$r=').'probe<'.$t.'>('.$use.');';
			yield "late_$family/$t"=>['function probe<T>('.$args.'):'.$return.' {'.$body.'}',$setup.$call,$check];
		}
	}
	foreach (['int'=>'7','string'=>'"a key"'] as $k=>$key) {
		foreach (['int'=>['1','7'],'uint32'=>['4100000000','113'],'string'=>['"long first value for copy"','"managed value after reallocation"'],'Shade'=>['Shade::Blue','Shade::Yellow']] as $t=>[$one,$two]) {
			$values='$x '.$t.'='.$one.';$y '.$t.'='.$two.';$key '.$k.'='.$key.';';
			$setup=$values.'$h hash<'.$t.','.$k.'> = [$key=>$x];$v vector<'.$t.'> = [$y];';
			$invoke='probe<'.$t.','.$k.'>';
			$put='function inner<V,K>(hash<V,K> &$h,K $k,V $v):void where K:HashKey {$h[$k]=$v;}';
			$get='function inner<V,K>(const hash<V,K> &$h,K $k):V where K:HashKey {return $h[$k];}';
			foreach ([
				'get'=>['','K $k,const hash<V,K> &$h','V','return $h[$k];','$key,$h','$r===$x'],
				'put'=>['','V $v,hash<V,K> &$h,K $k','void','$h[$k]=$v;','$y,$h,$key','$h[$key]===$y'],
				'last'=>['','K $k,V $v,hash<V,K> &$h','V','$h[$k]=$v;return $h[$k];','$key,$y,$h','$r===$y && $h[$key]===$y'],
				'relay'=>[$get,'K $k,const hash<V,K> &$h','V','return inner<V,K>($h,$k);','$key,$h','$r===$x'],
				'via'=>[$put,'K $k,V $v,hash<V,K> &$h','void','inner<V,K>($h,$k,$v);','$key,$y,$h','$h[$key]===$y'],
				'from'=>['','K $k,const hash<V,K> &$h,vector<V> &$v','void','$v[]=$h[$k];','$key,$h,$v','count($v)===2 && $v[1]===$x'],
				'to'=>['','K $k,const vector<V> &$v,hash<V,K> &$h','void','$h[$k]=$v[0];','$key,$v,$h','$h[$key]===$y'],
				'tableFirst'=>['','hash<V,K> &$h,K $k,const vector<V> &$v','void','$h[$k]=$v[0];','$h,$key,$v','$h[$key]===$y'],
				'vectorFirst'=>['','vector<V> &$v,const hash<V,K> &$h,K $k','void','$v[]=$h[$k];','$v,$h,$key','count($v)===2 && $v[1]===$x'],
			] as $family=>[$helper,$args,$return,$body,$use,$check]) {
				$call=($return==='void'?'':'$r=').$invoke.'('.$use.');';
				yield "place_$family/$t,$k"=>[$helper.'function probe<V,K>('.$args.'):'.$return.' where K:HashKey {'.$body.'}',$setup.$call,$check];
			}
		}
	}
}

/** Read a full table entry through reordered arguments into a field with independent storage. */
function mixed_delivery_cases(): Generator
{
	$values=[
		'int'=>['-53','47'],'uint32'=>['4100000000','7'],'uint16'=>['65535','5'],'int32'=>['-2000000000','7'],
		'bool'=>['true','false'],'string'=>['"long first retained string"','"long second retained string"'],
		'Shade'=>['Shade::Blue','Shade::Yellow'],
		'SignedDelivery'=>['SignedDelivery::Low','SignedDelivery::High','enum SignedDelivery:int {case Low=-102;case High=19;}'],
	];
	foreach (['int'=>'7','string'=>'"a\0b"'] as $k=>$key) {
		foreach ($values as $t=>$sample) {
			[$one,$two]=$sample;
			$init='$x '.$t.'='.$one.';$y '.$t.'='.$two.';$key '.$k.'='.$key.';';
			$init.='$p=new Destination();$h hash<'.$t.','.$k.'> = [$key=>$y];';
			$decl=($sample[2]??'').'class Destination {public '.$t.' $x='.$one.';public byte $guard=99;}';
			$check='$p->x===$y && $h[$key]===$y && $p->guard==99';
			$put='function inner<T>(T &$slot,T $next):void {$slot=$next;}';
			$read='function inner<T,K>(const hash<T,K> &$h,K $k):T where K:HashKey {return $h[$k];}';
			$get='function inner<V,K>(V &$out,const hash<V,K> &$h,K $k):void where K:HashKey {$out=$h[$k];}';
			foreach ([
				'direct'=>['','$out=$h[$k];'],
				'local'=>['','$v V=$h[$k];$out=$v;'],
				'loop'=>['','foreach($h as $value){$out=$value;}'],
				'read'=>[$read,'$out=inner<V,K>($h,$k);'],
				'write'=>[$put,'inner<V>($out,$h[$k]);'],
				'pass'=>[$get,'inner<V,K>($out,$h,$k);'],
				'reverse'=>[str_replace('inner<V,K>','inner<K,V>',$get),'inner<K,V>($out,$h,$k);'],
			] as $family=>[$helper,$body]) {
				$signature='(V &$out,const hash<V,K> &$h,K $k):void';
				$fn='function probe<V,K>'.$signature.' where K:HashKey {'.$body.'}';
				$call='probe<'.$t.','.$k.'>($p->x,$h,$key);';
				yield "fetch_$family/$t,$k"=>[$decl.$helper.$fn,$init.$call,$check];
				$record=duo(strtr($signature,['V'=>'C','K'=>'A']),strtr($body,['V'=>'C','K'=>'A']),' where A:HashKey');
				$call='$obj Duo<'.$k.',int> = {a:$key,b:12};$obj->probe<'.$t.'>($p->x,$h,$key);';
				yield "project_$family/$t,$k"=>[$decl.$helper.$record,$init.$call,$check];
			}
		}
	}
}
