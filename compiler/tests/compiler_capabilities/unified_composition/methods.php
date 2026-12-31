<?php

declare(strict_types=1);

/** Build one open method with a two-parameter receiver and an independent third type. */
function duo(string $signature, string $body, string $constraints = ''): string
{
	return 'data struct Duo<A,B>'.$constraints.' {public A $a;public B $b; public function probe<C>'.$signature.' {'.$body.'}}';
}

/** Three independent types, repeated substitutions, and checked arithmetic with known answers. */
function method_cases(): Generator
{
	$receiver = '$p Duo<bool,string> = {a:false,b:"receiver bytes that outlive the invocation"};';
	$ops = ['plus'=>['+',22,22],'minus'=>['-',2,-2],'times'=>['*',120,120],'divide'=>['/',1,0],'remainder'=>['%',2,10]];
	foreach (WIDTHS as $width) {
		$start = $receiver.'$x '.$width.'=12;$y '.$width.'=10;';
		$call = '$r=$p->probe<'.$width.'>($x);';
		$two = '$r=$p->probe<'.$width.'>($x,$y);';
		foreach ($ops as $name=>[$op,$normal,$reverse]) {
			$forms = [
				'compound'=>['(C $x):C','$x'.$op.'=10;return $x;',$call,$normal],
				'compoundTyped'=>['(C $x):C','$x'.$op.'=(C)10;return $x;',$call,$normal],
				'same'=>['(C $x,C $y):C','return $x'.$op.'$y;',$two,$normal],
				'left'=>['(const C &$x):int','return $x'.$op.'10;',$call,$normal],
				'right'=>['(C $x):int','return 10'.$op.'$x;',$call,$reverse],
				'checked'=>['(C $x):C','return $x'.$op.'10;',$call,$normal],
				'cast'=>['(C $x):C','return (C)($x'.$op.'10);',$call,$normal],
				'local'=>['(C $x,C $y):C','$z C=$x;$z'.$op.'=$y;return $z;',$two,$normal],
			];
			foreach ($forms as $form=>[$signature,$body,$args,$expected]) {
				yield "$form/$name/$width" => [duo($signature.' where C:Integer',$body),
					$start.$args,'(int)$r==='.$expected.' && (int)$x===12 && (int)$y===10'];
			}
		}
		yield "rebind/$width" => [duo('(C $x,C $y,bool $first):C','$z C=$x;if(!$first){$z=$y;}return $z;'),
			$start.'$r=$p->probe($x,$y,false);','(int)$r===10'];
		yield "numberVector/$width" => [duo('(const vector<C> &$xs):C','return $xs[1];'),
			$start.'$v vector<'.$width.'> = [$x,$y];$r=$p->probe<'.$width.'>($v);','(int)$r===10'];
		yield "numberForward/$width" => ['function inner<T>(T $x):T where T:Integer {$x+=10;return $x;}'.duo('(C $x):C where C:Integer','return inner<C>($x);'),
			$start.$call,'(int)$r===22 && (int)$x===12'];
	}
}

/** Enforce independent positions even when nominal types coincide or argument order changes. */
function receiver_cases(): Generator
{
	$values = [
		'int'=>['41','(int)$r===41'],
		'bool'=>['true','$r===true'],
		'string'=>['"managed text more than one word long"','$r==="managed text more than one word long"'],
		'float64'=>['2.25','$r===2.25'],
		'?int'=>['null','$r===null'],
		'int8'=>['-17','(int)$r===-17'],
		'uint16'=>['65535','(int)$r===65535'],
		'uint32'=>['4294967295','(int)$r===4294967295'],
		'Shade'=>['Shade::Yellow','$r===Shade::Yellow'],
		'Item'=>['new Item()','$r->n===9'],
		'value<Box>'=>['new Box()','$r->n===17'],
		'Box'=>['new Box()','$r->n===17'],
		'shared<Item>'=>['new Item()','$r->n===9'],
		'Slot<string>'=>['{value:"contents from an inline managed record"}','$r->value==="contents from an inline managed record"'],
		'vector<int>'=>['[1,2,3]','count($r)===3 && $r[2]===3'],
		'hash<string,int>'=>['[2=>"value"]','$r[2]==="value"'],
	];
	foreach ($values as $t=>[$value,$assert]) {
		$source = '$x '.$t.' = '.$value.';';
		$start = $source.'$p Duo<bool,string> = {a:false,b:"a managed receiver with multiple words"};';
		$first = $source.'$p Duo<'.$t.',string> = {a:$x,b:"another field"};';
		$second = $source.'$p Duo<int,'.$t.'> = {a:1,b:$x};';
		yield "inferred/$t" => [duo('(C $x):C','return $x;'),$start.'$r=$p->probe($x);',$assert];
		yield "borrowed/$t" => [duo('(const C &$x):C','return $x;'),$start.'$r=$p->probe<'.$t.'>($x);',$assert];
		yield "assigned/$t" => [duo('(C $x,C $y):C','$z C=$x;$z=$y;return $z;'),$start.'$r=$p->probe<'.$t.'>($x,$x);',$assert];
		yield "forwarded/$t" => ['function inner<T>(T $x):T {return $x;}'.duo('(C $x):C','return inner<C>($x);'),$start.'$r=$p->probe<'.$t.'>($x);',$assert];
		yield "readFirst/$t" => [duo('(C $unused):A','return $this->a;'),$first.'$r=$p->probe<string>("n");',$assert];
		yield "readSecond/$t" => [duo('(C $unused):B','return $this->b;'),$second.'$r=$p->probe<int>(10);',$assert];
		yield "readLocal/$t" => [duo('(C $c):B','$x B=$this->b; $y C=$c; return $x;'),$second.'$r=$p->probe<string>("temp");',$assert];
		yield "coincident/$t" => [duo('(C $c):C','$x A=$this->a; $y B=$this->b;return $c;'),
			$source.'$p Duo<'.$t.','.$t.'> = {a:$x,b:$x};$r=$p->probe<'.$t.'>($x);',$assert];
	}
}

/** One shared table contract across key positions, field access, calls, presence and mutation. */
function table_cases(): Generator
{
	foreach (['int'=>['1','2'],'string'=>['"x"','"x\0y"']] as $k=>[$first,$next]) {
		foreach (['int'=>['11','23'],'string'=>['"first value in dictionary"','"second value in dictionary"']] as $v=>[$old,$new]) {
			$table = '$h hash<'.$v.','.$k.'> = [];$h['.$first.']='.$old.';';
			$make = '$p Duo<'.$k.','.$v.'> = {a:'.$first.',b:'.$new.'};';
			$input = $make.$table;
			$constraint = ' where A:HashKey';
			$borrow = '(const hash<B,A> &$h,C $unused):';
			$call = '$r=$p->probe<int>($h,7);';
			$byKey = '(const hash<B,A> &$h,A $key,C $unused):';
			$byKeyCall = '$r=$p->probe<int>($h,'.$first.',7);';
			$id = "$v,$k";
			yield "fromField/$id" => [duo($borrow.'B','return $h[$this->a];',$constraint),$input.$call,'$r==='.$old];
			yield "fromArg/$id" => [duo($byKey.'B','return $h[$key];',$constraint),$input.$byKeyCall,'$r==='.$old];
			yield "contains/$id" => [duo($byKey.'bool','return $h->has($key);',$constraint),$input.$byKeyCall,'$r===true'];
			yield "missing/$id" => [duo($borrow.'bool','return $h->has($this->a);',$constraint),
				str_replace('a:'.$first,'a:'.$next,$input).$call,'$r===false'];
			yield "size/$id" => [duo($borrow.'int','return count($h);',$constraint),$input.$call,'$r===1'];
			yield "put/$id" => [duo('(hash<B,A> &$h,A $key,C $unused):B','$h[$key]=$this->b;return $h[$key];',$constraint),
				$input.'$r=$p->probe<int>($h,'.$next.',7);','count($h)===2 && $h['.$first.']==='.$old.' && $r==='.$new];
			yield "erase/$id" => [duo('(hash<B,A> &$h,A $key,C $unused):bool','return $h->remove($key);',$constraint),
				$input.$byKeyCall,'$r && count($h)===0'];
			yield "fromMethod/$id" => [duo('(const hash<C,A> &$h,A $k,C $unused):C','return $h[$k];',$constraint),
				$input.'$r=$p->probe<'.$v.'>($h,'.$first.','.$new.');','$r==='.$old];
			yield "throughFunction/$id" => ['function inner<V,K>(const hash<V,K> &$h,K $k):V where K:HashKey {return $h[$k];}'.
				duo($byKey.'B','return inner<B,A>($h,$key);',$constraint),$input.$byKeyCall,'$r==='.$old];
			yield "throughReceiver/$id" => [
				'data struct Duo<A,B> where A:HashKey {public A $a; public hash<B,A> $h; public function probe<C>(C $unused):B {return $this->h[$this->a];}}',
				$table.'$p Duo<'.$k.','.$v.'> = {a:'.$first.',h:$h};$h['.$first.']='.$new.';$r=$p->probe<int>(7);','$r==='.$old.' && $h['.$first.']==='.$new];
		}
	}
}

/** Mixed widths must select the destination's descriptor even for int intermediates. */
function width_cases(): Generator
{
	foreach (WIDTHS as $width) {
		$start = '$p Duo<int8,uint32> = {a:5,b:4000000000};$x '.$width.'=12;';
		$call = '$r=$p->probe<'.$width.'>($x);';
		$constraints = ' where A:Integer,B:Integer';
		foreach ([
			'localLiteral'=>['$y C=10; return $y;',10],
			'localChecked'=>['$y C=$x+10; return $y;',22],
			'localCast'=>['$y C=(C)10; return $y;',10],
			'localTyped'=>['$y C=$x+(C)10; return $y;',22],
			'localReplaced'=>['$y C=$x; $y=(C)17; return $y;',17],
			'fieldToInt'=>['return (int)$this->b+(int)$this->a+(int)$x;',4000000017],
			'threeUpdates'=>['$a A=$this->a;$b B=$this->b;$a+=1;$b-=1;$x*=2;return (int)$a+(int)$b+(int)$x;',4000000029],
		] as $family=>[$body,$expected]) {
			$return = $expected>127 ? 'int' : 'C';
			yield "$family/$width" => [duo('(C $x):'.$return.' where C:Integer',$body,$constraints),$start.$call,
				'(int)$r==='.$expected.' && (int)$x===12 && (int)$p->b===4000000000'];
		}
	}
}

/** One shared vector contract regardless of placement in the parameter list. */
function sequence_cases(): Generator
{
	foreach ([
		'int'=>['11','21','$r===21'],
		'string'=>['"long managed value before replacement"','"managed value after successful replacement"','$r==="managed value after successful replacement"'],
		'bool'=>['false','true','$r===true'],
		'int32'=>['11','21','(int)$r===21'],
		'uint32'=>['11','3000000001','(int)$r===3000000001'],
		'float64'=>['1.5','2.75','$r===2.75'],
		'?int'=>['null','21','$r!==null && $r===21'],
		'Box'=>['new Box()','new Box()','$r->n===17'],
		'vector<int>'=>['[11]','[21]','$r[0]===21'],
	] as $t=>[$old,$new,$check]) {
		$start = '$p Duo<bool,string> = {a:false,b:"receiver"};$x '.$t.' = '.$old.';$y '.$t.' = '.$new.';$xs vector<'.$t.'> = [$x,$y];';
		$ref = 'vector<C> &$xs';
		$read = 'const '.$ref;
		foreach ([
			'getAt'=>["($read,int \$i):C",'return $xs[$i];','$xs,1',$check],
			'getAfter'=>["(int \$i,$read):C",'return $xs[$i];','1,$xs',$check],
			'getLength'=>["($read):int",'return count($xs);','$xs','$r===2'],
			'getLengthAfter'=>["(bool \$b,$read):int",'return count($xs);','true,$xs','$r===2'],
			'getPresence'=>["($read,int \$i):bool",'return $xs->has($i);','$xs,1','$r'],
			'getRelay'=>["($read):C",'return inner<C>($xs);','$xs',$check],
			'getBranch'=>["($read,C \$other):C",'if($xs->has(1)){return $xs[1];}return $other;','$xs,$x',$check],
			'putAt'=>["($ref,C \$v):C",'$xs[0]=$v;return $xs[0];','$xs,$y',$check],
			'putAfter'=>["(C \$v,$ref):C",'$xs[0]=$v;return $xs[0];','$y,$xs',$check],
			'putSelf'=>["($ref):C",'$xs[0]=$xs[1];return $xs[0];','$xs',$check],
			'appendSelf'=>["($ref):C",'$xs[]=$xs[1];return $xs[2];','$xs',$check.' && count($xs)===3'],
			'removeAt'=>["($ref):C",'$xs->remove(0);return $xs[0];','$xs',$check.' && count($xs)===1'],
			'rebuild'=>["($ref,C \$v):C",'$xs->clear();$xs->reserve(3);$xs->resize(3,$v);return $xs[2];','$xs,$y',$check.' && count($xs)===3'],
		] as $id=>[$params,$body,$args,$test]) {
			$helper = $id==='getRelay' ? 'function inner<T>(const vector<T> &$v):T {return $v[1];}' : '';
			yield "$id/$t" => [$helper.duo($params,$body),$start.'$r=$p->probe<'.$t.'>('.$args.');',$test];
		}
	}
}

/** Failure after acquisition must preserve both the original argument and observable cleanup. */
function boundary_cases(): Generator
{
	$receiver = '$p Duo<bool,string> = {a:false,b:"a long string kept alive across a checked failure"};';
	foreach ([
		'methodOverflow'=>['int8',127,'$x+=1;return $x;','integer_cast_out_of_range'],
		'localOverflow'=>['int8',127,'$z C=$x+1;return $z;','integer_cast_out_of_range'],
		'resultOverflow'=>['int8',127,'return $x+1;','integer_cast_out_of_range'],
		'unsignedOverflow'=>['uint32',4294967295,'$x+=1;return $x;','integer_cast_out_of_range'],
		'unsignedUnderflow'=>['byte',0,'$x-=1;return $x;','integer_cast_out_of_range'],
		'zeroDivision'=>['int32',19,'$x/=$x-$x;return $x;','division_by_zero'],
		'zeroRemainder'=>['int16',19,'$x%=$x-$x;return $x;','modulo_by_zero'],
	] as $family=>[$type,$before,$body,$error]) {
		yield "$family/$type" => [duo('(C $x):C where C:Integer','$temp B=$this->b;'.$body),
			$receiver.'$x '.$type.'='.$before.';try {$p->probe<'.$type.'>($x);}finally{echo (int)$x;}',
			'false',[$before,$error]];
	}
	// Same-binder arithmetic preserves width. Signed overflow is outside the native contract.
	foreach (['int8'=>127,'int16'=>32767,'int32'=>2147483647,'int'=>PHP_INT_MAX] as $type=>$max) {
		foreach (['upper'=>[$max-1,'+',$max],'lower'=>[-$max,'-',-$max-1]] as $family=>[$before,$op,$after]) {
			yield "$family/$type" => [duo('(C $x):C where C:Integer','return $x'.$op.'(C)1;'),
				$receiver.'$x '.$type.'='.$before.';$y=$p->probe<'.$type.'>($x);','(int)$y==='.$after.' && (int)$x==='.$before];
		}
	}
	foreach (['byte'=>255,'uint16'=>65535,'uint32'=>4294967295] as $type=>$max) {
		yield "wrap/$type" => [duo('(C $x):C where C:Integer','return $x+(C)1;'),
			$receiver.'$x '.$type.'='.$max.';$y=$p->probe<'.$type.'>($x);','(int)$y===0 && (int)$x==='.$max];
	}
	yield 'resultWidth/flag' => [duo('(C $x,C $y,bool $take):C','$q C=$x;if ($take) {$q=$y;}return $q;'),
		$receiver.'$a=(int)$p->probe<bool>(false,true,true);$b=(int)$p->probe<bool>(true,false,true);','$a===1 && $b===0'];
	foreach ([
		'noInteger'=>['(C $x):C','return $x+1;','Unsupported binary operands'],
		'distinct'=>['(C $x):A','return $x;','conversion from C to A'],
		'wrongKey'=>['(const hash<C,A> &$h,A $k):C','return $h[$k];','HashKey'],
		'noComparison'=>['(C $x,C $y):bool','return $x===$y;','Unsupported binary operands'],
		'implicitAssign'=>['(C $x):C where C:Integer','$z C=$x;$z=$x+1;return $z;','conversion from int64 to C'],
	] as $family=>[$params,$body,$error]) yield "reject/$family" => [duo($params,$body),'',null,$error];
}

/** One method delegates to a second operation whose binders are ordered differently. */
function relay_cases(): Generator
{
	foreach (['int'=>['1','2'],'string'=>['"x"','"x\0y"']] as $k=>[$first,$next]) {
		foreach (['int'=>['11','23'],'string'=>['"first value in dictionary"','"second value in dictionary"']] as $v=>[$old,$new]) {
			$table = '$h hash<'.$v.','.$k.'> = [];$h['.$first.']='.$old.';';
			$make = '$p Duo<'.$k.','.$v.'> = {a:'.$first.',b:'.$new.'};';
			$input = $make.$table;
			$constraint = ' where A:HashKey';
			$id = "$v,$k";
			$tail = '(A $k,const hash<B,A> &$h,C $unused):';
			$call = '$r=$p->probe<bool>('.$first.',$h,true);';
			$fn = 'function inner<K,V>(const hash<V,K> &$h,K $k):';
			$invoke = 'return inner<A,B>($h,$k);';
			yield "lateKey/$id" => [duo($tail.'bool','return $h->has($k);',$constraint),$input.$call,'$r'];
			yield "lateGuard/$id" => [duo($tail.'B','if($h->has($k)){return $h[$k];}return $this->b;',$constraint),$input.$call,'$r==='.$old];
			yield "lateMissing/$id" => [duo($tail.'B','if($h->has($k)){return $h[$k];}return $this->b;',$constraint),
				$input.'$r=$p->probe<bool>('.$next.',$h,false);','$r==='.$new];
			foreach (['relayHas'=>['bool','return $h->has($k);','$r'],
				'relayCount'=>['int','return count($h);','$r===1'],
				'relayLookup'=>['V','return $h[$k];','$r==='.$old],
				'relayFirst'=>['V','foreach($h as $key=>$v){return $v;} return $h[$k];','$r==='.$old],
				'relayFirstKey'=>['V','foreach($h as $key=>$v){return $h[$key];} return $h[$k];','$r==='.$old],
			] as $family=>[$out,$body,$test]) {
				$decl = $fn.$out.' where K:HashKey {'.$body.'}';
				yield "$family/$id" => [$decl.duo($tail.($out==='V'?'B':$out),$invoke,$constraint),$input.$call,$test];
			}
			foreach (['tableSize'=>['int','return count($this->h);','$r===1'],
				'tableHas'=>['bool','return $this->h->has($this->a);','$r'],
				'tableRelay'=>['B','return inner<A,B>($this->h,$this->a);','$r==='.$old],
			] as $family=>[$result,$body,$test]) {
				$helper = $family==='tableRelay' ? $fn.'V where K:HashKey {return $h[$k];}' : '';
				yield "$family/$id" => [$helper.'data struct Duo<A,B> where A:HashKey {public A $a;public hash<B,A> $h; public function probe<C>(C $unused):'.$result.'{'.$body.'}}',
					$table.'$p Duo<'.$k.','.$v.'> = {a:'.$first.',h:$h};$r=$p->probe<int>(4);',$test];
			}
		}
	}
	foreach (['int'=>['42','$r===42'],'string'=>['"long managed value returned through a method"','$r==="long managed value returned through a method"']] as $t=>[$value,$test]) {
		$input = '$p Duo<bool,int> = {a:false,b:42};$v vector<'.$t.'> = ['.$value.'];';
		$call = '$r=$p->probe<'.$t.'>($v);';
		foreach (['vectorSize'=>['int','return count($v);','$r===1'],
			'vectorHas'=>['bool','return $v->has(0);','$r'],
			'vectorGet'=>['T','return $v[0];',$test]] as $family=>[$out,$body,$check]) {
			yield "$family/$t" => ['function inner<T>(const vector<T> &$v):'.$out.'{'.$body.'}'.
				duo('(const vector<C> &$v):'.($out==='T'?'C':$out),'return inner<C>($v);'), $input.$call,$check];
		}
	}
}

/** Borrowed traversals with owned snapshots, early exits and live replacements. */
function loop_cases(): Generator
{
	foreach (['int'=>['1','2','3'],'string'=>['"long managed value one"','"managed value two"','"replacement three"'],
		'bool'=>['true','false','true'],'uint32'=>['4100000000','2','3000000001'],'float64'=>['1.5','2.25','3.5']] as $type=>[$x,$y,$z]) {
		$start = '$p Duo<bool,string> = {a:false,b:"receiver bytes"};$a '.$type.' = '.$x.';$b '.$type.' = '.$y.';$c '.$type.' = '.$z.';';
		$pair = '$xs vector<'.$type.'> = [$a,$b];';
		$ref = '(vector<C> &$xs,C $extra):';
		$read = '(const vector<C> &$xs,C $extra):';
		$call = '$r=$p->probe<'.$type.'>($xs,$c);';
		foreach ([
			'visitFirst'=>[$read.'C','foreach($xs as $v){return $v;}return $extra;','$r===$a'],
			'visitLast'=>[$read.'C','$z C=$extra;foreach($xs as $v){$z=$v;}return $z;','$r===$b'],
			'visitEmpty'=>[$read.'C','foreach($xs as $v){return $v;}return $extra;','$r===$c'],
			'visitCopy'=>[$ref.'C','foreach($xs as $v){$xs[0]=$extra;return $v;}return $extra;','$r===$a && $xs[0]===$c'],
			'visitWrite'=>[$ref.'C','foreach($xs as &$v){$v=$extra;}return $xs[0];','$r===$c && $xs[1]===$c'],
			'visitTotal'=>[$read.'int','$n int=0;foreach($xs as $v){$n+=1;}return $n;','$r===2'],
			'visitKey'=>[$read.'C','$z C=$extra;foreach($xs as $i=>$v){$z=$xs[$i];}return $z;','$r===$b'],
		] as $family=>[$params,$body,$check]) {
			yield "$family/$type" => [duo($params,$body),$start.($family==='visitEmpty'?str_replace('[$a,$b]','[]',$pair):$pair).$call,$check];
		}
	}
	foreach (['int'=>['11','22','33'],'string'=>['"one with a managed payload"','"two managed values"','"managed third replacement"']] as $v=>[$x,$y,$z]) {
		foreach (['int'=>['2','3'],'string'=>['"first key longer than a word"','"second key longer than a word"']] as $k=>[$a,$b]) {
			$input = '$p Duo<'.$k.','.$v.'> = {a:'.$a.',b:'.$z.'};$h hash<'.$v.','.$k.'> = ['.$a.'=>'.$x.','.$b.'=>'.$y.'];';
			$call = '$r=$p->probe<bool>($h,false);';
			$read = '(const hash<B,A> &$h,C $unused):';
			$write = '(hash<B,A> &$h,C $unused):';
			foreach ([
				'scanFirst'=>[$read.'B','foreach($h as $k=>$v){return $v;}return $this->b;','$r==='.$x],
				'scanLast'=>[$read.'B','$z B=$this->b;foreach($h as $k=>$v){$z=$v;}return $z;','$r==='.$y],
				'scanIndex'=>[$read.'B','foreach($h as $k=>$v){return $h[$k];}return $this->b;','$r==='.$x],
				'scanKey'=>[$read.'A','foreach($h as $k=>$v){return $k;}return $this->a;','$r==='.$a],
				'scanWrite'=>[$write.'B','foreach($h as $k=>&$v){$v=$this->b;}return $h[$this->a];','$r==='.$z.' && $h['.$b.']==='.$z],
				'scanTotal'=>[$read.'int','$n int=0;foreach($h as $k=>$v){$n+=1;}return $n;','$r===2'],
			] as $family=>[$params,$body,$check]) yield "$family/$v,$k" => [duo($params,$body,' where A:HashKey'),$input.$call,$check];
		}
	}
}

/** Equality and calculation can occur in the same body. Compare at the prepared operand width. */
function comparison_cases(): Generator
{
	foreach (WIDTHS as $width) {
		$x = '$x '.$width.'=11;$y '.$width.'=12;';
		$start = '$p Duo<bool,string> = {a:false,b:"receiver"};'.$x;
		$typed = '$p Duo<'.$width.',int> = {a:11,b:24};'.$x;
		$call = '$r=$p->probe<'.$width.'>($x,$y);';
		$family = '(C $x,C $y):bool where C:Integer';
		yield "literalCompare/$width" => [duo($family,'return $x!==(C)12;'),$start.$call,'$r'];
		yield "computedCompare/$width" => [duo($family,'return $x+(C)1===$y;'),$start.$call,'$r'];
		yield "computedBranch/$width" => [duo('(C $x,C $y):C where C:Integer','if($x!==$y){return $x+(C)1;}return $x;'),$start.$call,'(int)$r===12'];
		yield "severalComparisons/$width" => [duo($family,'if($this->a!==(A)11){return $x===$y;}if($this->b===(B)24){return $x!==$y;}return $x===$y;',' where A:Integer,B:Integer'),$typed.$call,'$r'];
		yield "freeCompare/$width" => ['function probe<T>(T $x,T $y):bool where T:Integer {return $x+(T)1===$y;}',$x.'$r=probe<'.$width.'>($x,$y);','$r'];
	}
}

/** Equality and hashing use independent promises, even on the same physical value. */
function identity_cases(): Generator
{
	foreach (['Box'=>'new Box()', 'shared<Item>'=>'new Item()', '?Box'=>'new Box()'] as $type=>$new) {
		$start = '$a '.$type.' = '.$new.';$b '.$type.' = '.$new.';$h hash<int,'.$type.'> = [];$h[$a]=71;';
		$init = '$p Duo<int,bool> = {a:72,b:false};';
		$lookup = '(const hash<A,C> &$table,C $k):A where C:HashKey';
		$test = '(const hash<A,C> &$table,C $k):bool where C:HashKey';
		yield "objectRead/$type" => [duo($lookup,'return $table[$k];'),$start.$init.'$r=$p->probe<'.$type.'>($h,$a);','$r===71'];
		yield "objectHas/$type" => [duo($test,'return $table->has($k);'),
			$start.$init.'$r=$p->probe<'.$type.'>($h,$b);','!$r'];
		yield "objectPut/$type" => [duo('(hash<A,C> &$table,C $k):A where C:HashKey','$table[$k]=$this->a;return $table[$k];'),
			$start.$init.'$r=$p->probe<'.$type.'>($h,$b);','$r===72 && $h[$a]===71 && count($h)===2'];
		yield "objectRemove/$type" => [duo('(hash<A,C> &$table,C $k):bool where C:HashKey','return $table->remove($k);'),
			$start.$init.'$r=$p->probe<'.$type.'>($h,$a);','$r && count($h)===0'];
		yield "objectKey/$type" => [duo('(const hash<A,C> &$table,C $k):C where C:HashKey','foreach($table as $key=>$v){return $key;}return $k;'),
			$start.$init.'$r=$p->probe<'.$type.'>($h,$b);','$r===$a && $r!==$b'];
	}
	foreach (['bool'=>['true','false'],'int'=>['1','2'],'byte'=>['255','254'],'int16'=>['-53','513'],
		'uint32'=>['4000000000','4000000001'],'string'=>['"word with embedded\0a"','"word with embedded\0b"'],
		'Shade'=>['Shade::Yellow','Shade::Blue'],'Box'=>['new Box()','new Box()']] as $type=>[$x,$y]) {
		$input = '$x '.$type.'='.$x.';$y '.$type.'='.$y.';$p Duo<int,bool> = {a:1,b:false};';
		$call = '$r=$p->probe<'.$type.'>($x,$y);$s=$p->probe<'.$type.'>($x,$x);';
		$signature = '(const C &$x,const C &$y):bool where C:Element,Equatable';
		yield "compare/$type" => [duo($signature,'return $x===$y;'), $input.$call,'!$r && $s'];
		yield "compareLocal/$type" => [duo($signature,'$z C=$x; return $z!==$y;'),$input.$call,'$r && !$s'];
		yield "compareRelay/$type" => ['function inner<T>(const T &$x,const T &$y):bool where T:Element,Equatable {return $x===$y;}'.
			duo($signature,'return inner<C>($x,$y);'),$input.$call,'!$r && $s'];
	}
}

/** Forward fixed scalar inputs alongside independent abstract inputs, including named order. */
function fixed_cases(): Generator
{
	foreach (['int'=>['11','22'],'byte'=>['254','255'],'string'=>['"long one managed contents"','"managed other"'],'bool'=>['false','true']] as $type=>[$x,$y]) {
		$start = '$a '.$type.'='.$x.';$b '.$type.'='.$y.';$p Duo<int,bool> = {a:1,b:false};';
		$call = '$r=$p->probe<'.$type.'>($a,$b,true);$s=$p->probe<'.$type.'>($a,$b,false);';
		$base = '(C $x,C $y,bool $take):';
		$inner = 'function inner<T>(T $x,T $y,bool $flag):T {if ($flag) {return $x;}return $y;}';
		foreach (['relayFlag'=>'$x,$y,$take','relayFlagNamed'=>'flag:$take,y:$y,x:$x',
			'relayConstant'=>'$x,$y,true','relayNegated'=>'$x,$y,!$take'] as $name=>$args) {
			if ($name === 'relayFlagNamed') {
				yield "$name/$type" => [$inner.duo($base.'C','return inner<C>('.$args.');'),'',null,'Named arguments require'];
				continue;
			}
			$check = match ($name) {
				'relayConstant'=>'$r===$a && $s===$a',
				'relayNegated'=>'$r===$b && $s===$a',
				default=>'$r===$a && $s===$b',
			};
			yield "$name/$type" => [$inner.duo($base.'C','return inner<C>('.$args.');'),$start.$call,$check];
		}
		$inner = 'function inner<T>(const T &$x,const T &$y,bool $flag):bool where T:Element,Equatable {return $flag;}';
		yield "fixedFlag/$type" => [$inner.duo($base.'bool where C:Element,Equatable','return inner<C>($x,$y,$take);'),
			$start.$call,'(int)$r===1 && (int)$s===0'];
		yield "relayEquality/$type" => [str_replace('return $flag;','return $x!==$y;',$inner).
			duo($base.'bool where C:Element,Equatable','return inner<C>($x,$y,$take);'),$start.$call,'$r && $s'];
	}
}

/** Receiver and callee independently choose binder order and result transport. */
function chain_cases(): Generator
{
	foreach (['int'=>['10','11'],'string'=>['"long independent first value"','"managed second value"'],
		'byte'=>['254','255'],'bool'=>['false','true']] as $type=>[$x,$y]) {
		$start = '$x '.$type.'='.$x.';$y '.$type.'='.$y.';$p Duo<bool,'.$type.'> = {a:false,b:$x};';
		$body = 'data struct Duo<A,B> {public A $a;public B $b;';
		$callee = 'public function pick<T>(T $x,T $y,bool $first):T {if ($first){return $x;}return $y;}';
		$call = '$r=$p->probe<'.$type.'>($x,$y,true);';
		foreach ([
			'chainPass'=>['return $this->pick<C>($x,$y,$first);','$r===$x'],
			'chainConstant'=>['return $this->pick<C>($x,$y,false);','$r===$y'],
			'chainNot'=>['return $this->pick<C>($x,$y,!$first);','$r===$y'],
			'chainReversed'=>['return $this->pick<C>($y,$x,$first);','$r===$y'],
			'chainNested'=>['return $this->pick<C>($this->pick<C>($y,$x,$first),$x,$first);','$r===$y'],
		] as $family=>[$invoke,$test]) {
			yield "$family/$type" => [$body.$callee.'public function probe<C>(C $x,C $y,bool $first):C {'.$invoke.'}}',$start.$call,$test];
		}
		yield "chainReceiver/$type" => [$body.'public function pick():B {return $this->b;} public function probe<C>(C $x,C $y,bool $first):B {return $this->pick();}}',
			$start.$call,'$r===$x'];
		yield "chainArgument/$type" => [$body.'public function probe<C>(Slot<C> $s):C {return $s->read();}}',
			$start.'$s Slot<'.$type.'> = {value:$y};$r=$p->probe<'.$type.'>($s);','$r===$y'];
		yield "chainCompare/$type" => [$body.'public function pick<T>(const T &$x,const T &$y):bool where T:Element,Equatable {return $x!==$y;}
			public function probe<C>(C $x,C $y,bool $first):bool where C:Element,Equatable {return $this->pick<C>($x,$y);}}',
			$start.$call,'$r'];
		yield "chainVector/$type" => [$body.'public function pick<T>(const vector<T> &$v):T {return $v[1];}
			public function probe<C>(const vector<C> &$v):C {return $this->pick<C>($v);}}',
			$start.'$v vector<'.$type.'> = [$x,$y];$r=$p->probe<'.$type.'>($v);','$r===$y'];
	}
}

/** An integer-backed enum can occupy a compact record field and a different vector slot. */
function enum_cases(): Generator
{
	foreach (['SmallTag'=>[':int',7],'LargeTag'=>[':int',12345678],'SignedTag'=>['',-129],
		'ByteTag'=>[':byte',255],'WideTag'=>[':uint32',4294967295],'TextTag'=>[':string','"N tag with a long string value"']] as $type=>[$backing,$n]) {
		$zero = $backing===':string'?'"zero"':'0';
		$prefix = 'enum '.$type.$backing.' {case Zero='.$zero.';case N='.$n.';}';
		$start = '$x '.$type.' = '.$type.'::N;$z '.$type.' = '.$type.'::Zero;$p Duo<'.$type.',bool> = {a:$x,b:false};';
		$test = '$r===$x && '.($backing===':string'?'':'(int)').'enum_value($r)==='.$n;
		$call = '$r=$p->probe<'.$type.'>($x);';
		$vector = '$xs vector<'.$type.'> = [$z,$x,$z];$r=$p->probe<'.$type.'>($xs);';
		yield "enumInput/$type" => [$prefix.duo('(C $x):C','return $x;'),$start.$call,$test];
		yield "enumField/$type" => [$prefix.duo('(C $x):A','return $this->a;'),$start.$call,$test];
		yield "enumMatch/$type" => [$prefix.duo('(C $x,C $z):bool where C:Element,Equatable','$c C=$x; return $c!==$z;'),
			$start.'$r=$p->probe<'.$type.'>($x,$z);','$r'];
		yield "enumVector/$type" => [$prefix.duo('(const vector<C> &$xs):C','return $xs[1];'),$start.$vector,$test];
		yield "enumTraversal/$type" => [$prefix.duo('(const vector<C> &$xs):C','$out C=$xs[2];foreach($xs as $k=>$v){$out=$v;}return $out;'),
			$start.str_replace('[$z,$x,$z]','[$z,$z,$x]',$vector),$test];
		$first = 'function inner<T>(const vector<T> &$v):T {return $v[1];}';
		yield "enumFirst/$type" => [$prefix.str_replace('inner','probe',$first), '$x '.$type.' = '.$type.'::N;$z '.$type.' = '.$type.'::Zero;'.str_replace('$p->','',$vector),$test];
		yield "enumRelay/$type" => [$prefix.$first.duo('(const vector<C> &$xs):C','return inner<C>($xs);'),$start.$vector,$test];
		yield "enumNested/$type" => [$prefix.'data struct Duo<A,B> {public A $a;public B $b;
			public function pick<U>(const vector<U> &$xs):U {return $xs[1];}
			public function probe<C>(const vector<C> &$xs):C {return $this->pick<C>($xs);}}',$start.$vector,$test];
		yield "enumFree/$type" => [$prefix.'function probe<T>(T $x):T {return $x;}','$x '.$type.' = '.$type.'::N;$r=probe<'.$type.'>($x);',$test];
	}
}

/** Side-effect-only methods need a borrowed place and no result storage. */
function mutation_cases(): Generator
{
	foreach (['int'=>['1','2'],'bool'=>['false','true'],'uint32'=>['1','4000000000'],'string'=>['"long live old value"','"managed new value"']] as $type=>[$x,$y]) {
		$start = '$a '.$type.' = '.$x.';$b '.$type.' = '.$y.';$p Duo<bool,int> = {a:false,b:2};$v vector<'.$type.'> = [$a,$b];';
		$call = '$p->probe<'.$type.'>($v,$b);';
		foreach ([
			'setItem'=>['$v[0]=$b;','$v[0]===$b && count($v)===2'],
			'appendItem'=>['$v[]=$b;return;','count($v)===3 && $v[2]===$b'],
			'repeatItem'=>['$v->clear();$v->resize(4,$b);','count($v)===4 && $v[3]===$b'],
			'truncate'=>['$v->clear();','count($v)===0'],
			'fillItems'=>['foreach($v as &$x){$x=$b;}','$v[0]===$b && $v[1]===$b'],
			'swapItems'=>['$x C=$v[0];$v[0]=$v[1];$v[1]=$x;','$v[0]===$b && $v[1]===$a'],
			'reserveItems'=>['$v->reserve(30);','$v->capacity()>=30 && count($v)===2'],
			'skipEmpty'=>['if($v->has(0)){$v[0]=$b;return;}$v[]=$b;','$v[0]===$b && count($v)===2'],
		] as $family=>[$body,$check]) yield "$family/$type" => [duo('(vector<C> &$v,C $b):void',$body),$start.$call,$check];
	}
	foreach (['int'=>['1','2'],'string'=>['"one long key"','"two long keys"']] as $k=>[$a,$b]) {
		foreach (['int'=>['11','22'],'string'=>['"long first value"','"long second value"']] as $v=>[$x,$y]) {
			$start = '$p Duo<'.$k.','.$v.'> = {a:'.$a.',b:'.$y.'};$t hash<'.$v.','.$k.'> = ['.$a.'=>'.$x.'];';
			$call = '$p->probe<int>($t,'.$b.',12);';
			foreach ([
				'setKey'=>['$t[$k]=$this->b;','count($t)===2 && $t['.$b.']==='.$y],
				'copyKey'=>['$t[$k]=$t[$this->a];','count($t)===2 && $t['.$b.']==='.$x],
				'clearKey'=>['$t->remove($this->a);','count($t)===0'],
				'updateValues'=>['foreach($t as $key=>&$value){$value=$this->b;}','$t['.$a.']==='.$y],
			] as $family=>[$body,$check]) yield "$family/$v,$k" => [duo('(hash<B,A> &$t,A $k,C $unused):void',$body,' where A:HashKey'),$start.$call,$check];
		}
	}
}

/** Independently projected vectors need only the descriptors used by their operations. */
function layout_cases(): Generator
{
	foreach (['int'=>['1','2'],'bool'=>['false','true'],'uint32'=>['3','4100000000'],'string'=>['"long one"','"managed text twenty bytes"']] as $type=>[$x,$y]) {
		$start = '$p Duo<'.$type.',int> = {a:'.$x.',b:10};$x '.$type.' = '.$x.';$y '.$type.' = '.$y.';'.
			'$xs vector<'.$type.'> = [$x,$y];$ys vector<string> = ["a","second independent element","last"];';
		$input = $start.'$r=$p->probe<string>($xs,$ys);';
		$params = '(const vector<A> &$xs,const vector<C> &$ys):';
		yield "twoCounts/$type" => [duo($params.'int','return count($xs)+count($ys);'),$input,'$r===5'];
		yield "twoReads/$type" => [duo($params.'A','$t C=$ys[1];return $xs[1];'),$input,'$r===$y'];
		yield "secondRead/$type" => [duo($params.'C','return $ys[1];'),$input,'$r==="second independent element"'];
		yield "bothReads/$type" => [duo($params.'Duo<C,A>','$q Duo<C,A> = {b:$xs[1],a:$ys[1]};return $q;'),
			$input,'$r->a==="second independent element" && $r->b===$y'];
		yield "forwardCount/$type" => ['function inner<T>(const vector<T> &$v):int {return count($v);}'.
			duo('(const vector<C> &$v):int','return inner<C>($v);'), $start.'$r=$p->probe<'.$type.'>($xs);','$r===2'];
	}
}

/** One shared table policy can service two borrowed hashes of the same symbolic type. */
function paired_cases(): Generator
{
	foreach (['int'=>['1','2'],'string'=>['"long one key"','"long two key"']] as $k=>[$a,$b]) {
		foreach (['int'=>['11','22'],'string'=>['"first value is managed"','"second value is managed"']] as $v=>[$x,$y]) {
			$h = 'hash<'.$v.','.$k.'>';
			$begin = '$p Duo<'.$k.','.$v.'> = {a:'.$a.',b:'.$y.'};$src '.$h.' = ['.$a.'=>'.$x.','.$b.'=>'.$y.'];$dst '.$h.' = ['.$a.'=>'.$y.'];';
			$input = $begin.'$r=$p->probe<int>($src,$dst,7);';
			foreach ([
				'tableCopy'=>['$dst[$this->a]=$src[$this->a];return $dst[$this->a];','$r==='.$x.' && $dst['.$a.']==='.$x],
				'tableFlip'=>['$x B=$dst[$this->a];$dst[$this->a]=$src[$this->a];return $x;','$r==='.$y.' && $dst['.$a.']==='.$x],
				'tableMerge'=>['foreach($src as $k=>$v){$dst[$k]=$v;}return $dst[$this->a];','$r==='.$x.' && count($dst)===2 && $dst['.$b.']==='.$y],
				'tableChoose'=>['if($dst->has($this->a)){return $dst[$this->a];}return $src[$this->a];','$r==='.$y],
			] as $family=>[$body,$check]) yield "$family/$v,$k" => [duo('(const hash<B,A> &$src,hash<B,A> &$dst,C $n):B',$body,' where A:HashKey'),$input,$check];
		}
	}
}

/** Box fields are optional storage. Shared binding checks the field descriptor before an exact borrow can be prepared. */
function box_borrow_diagnostic(bool $strict_descriptors, string $bindings): string
{
	if (!$strict_descriptors) return 'Reference argument requires exact storage type Box';
	return "Unavailable descriptor for Duo::probe<$bindings> because the record cannot provide the required field operations (plan.record_provider at ";
}

/** Equality follows each independent binder through local comparisons and forwarded calls. */
function predicate_cases(bool $strict_descriptors): Generator
{
	$types = equality_samples();
	$constraints = ' where A:Element,Equatable,B:Element,Equatable';
	$params = '(const A &$a,const B &$b,const C &$x,const C &$y):bool where C:Element,Equatable';
	$equal = 'function inner<T>(const T &$x,const T &$y):bool where T:Element,Equatable {return $x===$y;}';
	$keys = array_keys($types);
	foreach ($keys as $i=>$a) {
		$b = $keys[($i+3)%count($keys)];
		$c = $keys[($i+6)%count($keys)];
		$start = '$a '.$a.'='.$types[$a][0].';$d '.$a.'='.$types[$a][1].';$b '.$b.'='.$types[$b][0].';$e '.$b.'='.$types[$b][1].
			';$x '.$c.'='.$types[$c][0].';$y '.$c.'='.$types[$c][1].';$p Duo<'.$a.','.$b.'> = {a:$a,b:$b};';
		$call = '$p->probe<'.$c.'>';
		$runs = $start.'$r='.$call.'($a,$b,$x,$x);$s='.$call.'($a,$e,$x,$x);$t='.$call.'($d,$b,$x,$x);$u='.$call.'($a,$b,$x,$y);';
		foreach ([
			'compareThree'=>'if($this->a!==$a){return false;}if($this->b!==$b){return false;}return $x===$y;',
			'compareAnd'=>'return $x===$y && $this->a===$a && $this->b===$b;',
			'compareOr'=>'return !($this->a!==$a || $x!==$y || $this->b!==$b);',
			'compareForward'=>'if(!inner<B>($this->b,$b)){return false;}if(!inner<A>($a,$this->a)){return false;}return inner<C>($x,$y);',
			'compareMixed'=>'if($this->b!==$b){return false;}if(!inner<C>($x,$y)){return false;}return inner<A>($a,$this->a);',
		] as $family=>$body) {
			$fn = (str_contains($body,'inner')?$equal:'').duo($params,$body,$constraints);
			if (($a==='Box' && str_contains($body,'inner<A>')) || ($b==='Box' && str_contains($body,'inner<B>'))) {
				// A bare class in a struct has optional storage. Retain the original mismatch and its exact counterpart.
				$bindings = $a === 'Box' ? 'A=Box, B=int16, C=string' : 'A=bool_t, B=Box, C=int16';
				yield "$family/$a,$b,$c" => [$fn.$runs,'',null,box_borrow_diagnostic($strict_descriptors,$bindings)];
				$optional = str_replace([' Box=', '<Box,', ',Box>'], [' ?Box=', '<?Box,', ',?Box>'], $runs);
				yield "$family/optional-$a,$b,$c" => [$fn,$optional,'$r && !$s && !$t && !$u'];
			} else yield "$family/$a,$b,$c" => [$fn,$runs,'$r && !$s && !$t && !$u'];
		}
	}
}

/** By-value replacement must leave caller storage unchanged even when both arguments alias. */
function replacement_cases(): Generator
{
	foreach ([
		'int'=>['5','7','$==5','$==7'],
		'byte'=>['128','255','(int)$===128','(int)$===255'],
		'bool'=>['false','true','!$','$'],
		'string'=>['"managed original value"','"managed replacement value"','$==="managed original value"','$==="managed replacement value"'],
		'Shade'=>['Shade::Blue','Shade::Yellow','$===Shade::Blue','$===Shade::Yellow'],
		'?int'=>['null','9','$===null','$!==null && $===9'],
		'vector<int>'=>['[1,2]','[3,4]','$[0]===1','$[0]===3'],
		'hash<string,int>'=>['[1=>"long owned original"]','[1=>"long replacement"]','$[1]==="long owned original"','$[1]==="long replacement"'],
		'Slot<string>'=>['{value:"long owned original"}','{value:"long replacement"}','$->value==="long owned original"','$->value==="long replacement"'],
		'Box'=>['new Box()','new Box()','$->n===12','$->n===33'],
	] as $t=>[$one,$two,$before,$after]) {
		$start = '$a '.$t.' = '.$one.';$b '.$t.' = '.$two.';'.($t==='Box'?'$a->n=12;$b->n=33;':'');
		$receiver = '$p Duo<bool,int> = {a:false,b:17};';
		$check = static fn(string $name,string $pattern): string => '('.str_replace('$',$name,$pattern).')';
		$test = $check('$a',$before).' && '.$check('$b',$after).' && '.$check('$r',$after).' && '.$check('$s',$before);
		$invoke = '$p->probe<'.$t.'>';
		$calls = '$r='.$invoke.'($a,$b);$s='.$invoke.'($a,$a);';
		foreach ([
			'writeParameter'=>'$x=$y;return $x;',
			'writeLocal'=>'$z C=$x;$z=$y;return $z;',
			'writeTwice'=>'$old C=$x;$x=$y;$y=$old;return $x;',
			'writeSelf'=>'$z C=$y;$z=$z;return $z;',
		] as $family=>$body) yield "$family/$t" => [duo('(C $x,C $y):C',$body),$start.$receiver.$calls,$test];
		yield "writeFree/$t" => ['function probe<T>(T $x,T $y):T {$x=$y;return $x;}',$start.str_replace('$p->','',$calls),$test];
		yield "writeSecond/$t" => ['function probe<A,B>(A $first,B $x,B $y):B {$x=$y;return $x;}',
			$start.'$r=probe<int,'.$t.'>(0,$a,$b);$s=probe<int,'.$t.'>(0,$a,$a);',$test];
	}
}

/** Control flow and fixed scalar locals use the ordinary prepared operators inside methods. */
function control_cases(): Generator
{
	foreach (['int'=>['1','2'],'bool'=>['false','true'],'uint32'=>['3','4100000000'],'string'=>['"long one"','"managed text twenty bytes"']] as $type=>[$x,$y]) {
		$start = '$p Duo<bool,int> = {a:false,b:2};$x '.$type.' = '.$x.';$y '.$type.' = '.$y.';$xs vector<'.$type.'> = [$x,$y];';
		$input = $start.'$r=$p->probe<'.$type.'>($xs,$y);';
		$params = '(const vector<C> &$xs,C $y):';
		foreach ([
			'countSet'=>['int','$n int=0;$n=count($xs);return $n;','$r===2'],
			'countLocal'=>['C','$n int=count($xs);$n=$n-1;return $xs[$n];','$r===$y'],
			'localFlag'=>['C','$ok bool=$xs->has(1);if($ok){return $xs[1];}return $xs[0];','$r===$y'],
			'localInvert'=>['C','$ok bool=$xs->has(3);$ok=!$ok;if($ok){return $xs[0];}return $y;','$r===$x'],
			'guardRead'=>['bool where C:Element,Equatable','return $xs->has(3) && $xs[3]===$y;','!$r'],
			'guardSkip'=>['bool where C:Element,Equatable','return $xs->has(1) || $xs[9]!==$y;','$r'],
			'guardTry'=>['bool where C:Element,Equatable','return $xs->has(1) && $xs[1]===$y;','$r'],
			'loopIndex'=>['C','$i int=0;$last C=$y;while($i<count($xs)){$last=$xs[$i];$i+=1;}return $last;','$r===$y'],
			'loopExit'=>['C','foreach($xs as $i=>$v){if ($i===1){return $v;}}return $xs[0];','$r===$y'],
			'loopStop'=>['C','$a C=$y;foreach($xs as $i=>$v){$a=$v;break;}return $a;','$r===$x'],
			'loopSkip'=>['C','$a C=$y;foreach($xs as $i=>$v){if($i===1){continue;}$a=$v;}return $a;','$r===$x'],
		] as $family=>[$signature,$body,$check]) yield "$family/$type" => [duo($params.$signature,$body),$input,$check];
	}
}

/** Side effects still need the callee's physical providers when no value is returned. */
function effect_cases(): Generator
{
	foreach (['int'=>['1','2'],'bool'=>['false','true'],'uint32'=>['3','4100000000'],'string'=>['"long one"','"managed text twenty bytes"']] as $type=>[$x,$y]) {
		$start = '$p Duo<bool,int> = {a:false,b:2};$x '.$type.' = '.$x.';$y '.$type.' = '.$y.';$xs vector<'.$type.'> = [$x,$x];';
		$input = $start.'$p->probe<'.$type.'>($xs,$y);';
		$params = '(vector<C> &$xs,C $y):void';
		foreach ([
			'push'=>['$v[]=$item;','count($xs)===3 && $xs[2]===$y'],
			'update'=>['$v[0]=$item;','$xs[0]===$y && $xs[1]===$x'],
			'rebuildAll'=>['$v->clear();$v->resize(4,$item);','count($xs)===4 && $xs[3]===$y'],
			'visitAll'=>['foreach($v as &$z){$z=$item;}','$xs[0]===$y && $xs[1]===$y'],
		] as $family=>[$body,$check]) {
			$helper = 'function inner<T>(vector<T> &$v,T $item):void {'.$body.'}';
			yield "effect_$family/$type" => [$helper.duo($params,'inner<C>($xs,$y);'),$input,$check];
			yield "nested_$family/$type" => ['data struct Duo<A,B> {public A $a;public B $b; public '.$helper.
				' public function probe<C>'.$params.' {if($xs->has(1)){$this->inner<C>($xs,$y);return;}}}',$input,$check];
		}
	}
	foreach (['int'=>['1','2'],'string'=>['"key number one"','"key number two"']] as $k=>[$a,$b]) {
		foreach (['int'=>['5','7'],'string'=>['"managed overwrite one"','"different second"']] as $t=>[$x,$y]) {
			$source = '$p Duo<'.$k.','.$t.'> = {a:'.$a.',b:'.$y.'};$h hash<'.$t.','.$k.'> = ['.$a.'=>'.$x.'];';
			$inner = 'function inner<V,K>(hash<V,K> &$h,K $k,V $v):void where K:HashKey {$h[$k]=$v;}';
			yield "effect_table/$k,$t" => [$inner.duo('(hash<B,A> &$h,A $k,C $unused):void','inner<B,A>($h,$k,$this->b);',' where A:HashKey'),
				$source.'$p->probe<int>($h,'.$b.',8);','count($h)===2 && $h['.$b.']==='.$y.' && $h['.$a.']==='.$x];
		}
	}
}

/** Receiver collections retain independent storage after the original input is changed. */
function field_cases(): Generator
{
	foreach (['int'=>['1','2'],'bool'=>['false','true'],'uint32'=>['3','4100000000'],'string'=>['"long one"','"managed text twenty bytes"']] as $type=>[$x,$y]) {
		$start = '$x '.$type.' = '.$x.';$y '.$type.' = '.$y.';$v vector<'.$type.'> = [$x,$y];'.
			'$p Duo<'.$type.',bool> = {items:$v,ready:true};$v[1]=$x;';
		$input = $start.'$r=$p->probe<int>(10);';
		$prefix = 'data struct Duo<A,B> { public vector<A> $items; public B $ready; public function probe<C>(C $c):';
		foreach ([
			'fieldSize'=>['int','return count($this->items);','$r===2'],
			'fieldHas'=>['bool','return $this->items->has(1);','$r'],
			'fieldRead'=>['A','return $this->items[1];','$r===$y'],
			'fieldLast'=>['A','return $this->items[count($this->items)-1];','$r===$y'],
			'fieldLoop'=>['A','foreach($this->items as $i=>$v){if ($i===1){return $v;}}return $this->items[0];','$r===$y'],
			'fieldRelay'=>['A','return inner<A>($this->items);','$r===$y'],
			'fieldSet'=>['A','$this->items[0]=$this->items[1];return $this->items[0];','$r===$y && $p->items[0]===$y'],
			'fieldPush'=>['int','$this->items[]=$this->items[1];return count($this->items);','$r===3 && $p->items[2]===$y'],
			'fieldClear'=>['int','$this->items->clear();return count($this->items);','$r===0 && count($p->items)===0'],
		] as $family=>[$result,$body,$check]) {
			$helper = $family==='fieldRelay'?'function inner<T>(const vector<T> &$v):T {return $v[1];}':'';
			yield "$family/$type" => [$helper.$prefix.$result.'{'.$body.'}}',$input,$check.' && $v[1]===$x'];
		}
	}
}

/** One method can receive two independent hash policies. The role order is V,K at each call. */
function policy_cases(): Generator
{
	$values = ['int'=>['1','7'],'string'=>['"managed text before"','"managed text after"']];
	foreach ($values as $a=>[$key]) foreach ($values as $b=>[$old,$new]) foreach ($values as $c=>[$third]) {
		$source = '$p Duo<'.$a.','.$b.'> = {a:'.$key.',b:'.$new.'};$first hash<'.$b.','.$a.'> = ['.$key.'=>'.$old.'];'.
			'$second hash<'.$b.','.$c.'> = ['.$third.'=>'.$new.'];$key '.$c.' = '.$third.';';
		$call = '$r=$p->probe<'.$c.'>($first,$second,$key);';
		$put='function inner<V,K>(hash<V,K> &$h,K $k,V $v):void where K:HashKey {$h[$k]=$v;}';
		$writable='(hash<B,A> &$first,hash<B,C> &$second,C $key):void where C:HashKey';
		yield "policyRelay/$a,$b,$c" => [$put.duo($writable,'inner<B,A>($first,$this->a,$second[$key]);',' where A:HashKey'),
			$source.substr($call,3),'$first['.$key.']==='.$new.' && $second[$key]==='.$new];
		yield "policyReverse/$a,$b,$c" => [$put.duo($writable,'inner<B,C>($second,$key,$first[$this->a]);',' where A:HashKey'),
			$source.substr($call,3),'$second[$key]==='.$old.' && $first['.$key.']==='.$old];
		$head = '(hash<B,A> &$first,const hash<B,C> &$second,C $key):';
		$lookup = 'function inner<V,K>(const hash<V,K> &$h,K $k):V where K:HashKey {return $h[$k];}';
		foreach ([
			'policyRead'=>['B','$v B=$first[$this->a];return $second[$key];','$r==='.$new],
			'policyCopy'=>['B','$first[$this->a]=$second[$key];return $first[$this->a];','$r==='.$new.' && $first['.$key.']==='.$new],
			'policyVisit'=>['B','foreach($second as $k=>$v){$first[$this->a]=$second[$k];}return $first[$this->a];','$r==='.$new],
			'policyCount'=>['int','return count($first)+count($second);','$r===2'],
			'policyHas'=>['bool','return $first->has($this->a) && $second->has($key);','$r'],
			'policyForward'=>['B','$v B=inner<B,A>($first,$this->a);return inner<B,C>($second,$key);','$r==='.$new],
		] as $family=>[$result,$body,$check]) {
			$helper = $family==='policyForward'?$lookup:'';
			yield "$family/$a,$b,$c" => [$helper.duo($head.$result.' where C:HashKey',$body,' where A:HashKey'),$source.$call,$check];
		}
	}
}

/** Interleave traversal, storage and forwarding. Parameter order cannot change either policy. */
function bridge_cases(bool $words = false): Generator
{
	$values = $words ? [
		'int32'=>['-1999999999','1111111111'],'uint32'=>['4100000000','1'],'uint16'=>['65535','1'],
		'Shade'=>['Shade::Blue','Shade::Yellow'],'bool'=>['true','false'],
	] : ['int'=>['11','22'],'string'=>['"managed value before"','"managed value after"']];
	foreach (['int'=>['1','2'],'string'=>['"long one key"','"long two key"']] as $k=>[$a,$b]) {
		foreach ($values as $v=>[$x,$y]) {
			$locals = '';
			if ($words) {
				$locals = '$x '.$v.'='.$x.';$y '.$v.'='.$y.';';
				[$x,$y] = ['$x','$y'];
			}
			$start = $locals.'$p Duo<'.$k.',bool> = {a:'.$a.',b:false};$h hash<'.$v.','.$k.'> = ['.$a.'=>'.$x.','.$b.'=>'.$y.'];';
			foreach ([true,false] as $first) {
				$name = $first?'table':'vector';
				foreach ([
					'collect'=>['C','foreach($h as $k=>$value){$v[]=$value;}','count($v)===3 && $v[1]==='.$x.' && $v[2]==='.$y],
					'collectKeys'=>['A','foreach($h as $k=>$value){$v[]=$k;}','count($v)===3 && $v[1]==='.$a.' && $v[2]==='.$b],
					'replaceItem'=>['C','$v[0]=$h[$this->a];','$v[0]==='.$x],
					'replaceEntry'=>['C','$h[$this->a]=$v[0];','$h['.$a.']==='.$y],
					'copyLoop'=>['C','foreach($v as $item){$h[$this->a]=$item;}','$h['.$a.']==='.$y],
					'borrowedCall'=>['C','inner<C>($v,$h[$this->a]);','count($v)===2 && $v[1]==='.$x],
					'policyCall'=>['C','$v[]=inner<C,A>($h,$this->a);','count($v)===2 && $v[1]==='.$x],
					'resizeFrom'=>['C','$v->resize(3,$h[$this->a]);','count($v)===3 && $v[2]==='.$x],
				] as $family=>[$element,$body,$check]) {
					$hash = 'hash<C,A> &$h';
					$vector = 'vector<'.$element.'> &$v';
					$helper = match ($family) {
						'borrowedCall'=>'function inner<T>(vector<T> &$v,T $x):void {$v[]=$x;}',
						'policyCall'=>'function inner<V,K>(const hash<V,K> &$h,K $key):V where K:HashKey {return $h[$key];}',
						default=>'',
					};
					$params = '('.($first?$hash.','.$vector:$vector.','.$hash).'):void';
					$init = $element==='C'?$v.'> = ['.$y:$k.'> = ['.$b;
					$input = $start.'$v vector<'.$init.'];$p->probe<'.$v.'>('.($first?'$h,$v':'$v,$h').');';
					yield $family.'_'.$name."/$k,$v" => [$helper.duo($params,$body,' where A:HashKey'),$input,$check];
				}
			}
		}
	}
}

/** Equality follows ordinary whole-value semantics for absence, signed zero, and dissimilar payloads. */
function optional_cases(): Generator
{
	foreach (['int'=>['1','4294967297'],'bool'=>['false','true'],'byte'=>['254','255'],'int8'=>['-1','1'],
		'int16'=>['-53','203'],'int32'=>['-49000','49000'],'uint16'=>['1','257'],'uint32'=>['3','65539'],'float64'=>['-0.0','1.75']] as $type=>[$left,$right]) {
		$optional = '?'.$type;
		$start = '$none '.$optional.'=null;$a '.$optional.'='.$left.';$b '.$optional.'='.$right.';';
		$input = '$p Duo<bool,int> = {a:false,b:11};';
		$script = '$r=CALL($none,$none);$s=CALL($a,$none);$t=CALL($none,$b);$u=CALL($a,$a);$v=CALL($a,$b);';
		$test = '$r && !$s && !$t && $u && !$v';
		$signature = '(const C &$x,const C &$y):bool where C:Element,Equatable';
		$fn = 'function inner<T>(const T &$x,const T &$y):bool where T:Element,Equatable {return $x===$y;}';
		$call = str_replace('CALL','$p->probe<'.$optional.'>',$script);
		yield "optionalEquals/$type" => [duo($signature,'return $x===$y;'),$input.$start.$call,$test];
		yield "optionalNot/$type" => [duo($signature,'return !($x!==$y);'),$input.$start.$call,$test];
		yield "optionalRelay/$type" => [$fn.duo($signature,'return inner<C>($x,$y);'),$input.$start.$call,$test];
		yield "optionalFree/$type" => [str_replace('inner','probe',$fn),$start.str_replace('CALL','probe<'.$optional.'>',$script),$test];
	}
	foreach (['float64','?float64'] as $type) {
		$setup = '$p Duo<bool,int> = {a:false,b:1};$x '.$type.' = -0.0;$y '.$type.' = 0.0;$z '.$type.' = 1.25;';
		yield "nanEquals/$type" => [duo('(const C &$x,const C &$y):bool where C:Element,Equatable','return $x===$y;'),
			$setup.'$inf float=1e300 * 1e300;$n '.$type.'=$inf-$inf;$r=$p->probe<'.$type.'>($n,$n);$s=$p->probe<'.$type.'>($x,$n);','!$r && !$s'];
		yield "zeroEquals/$type" => [duo('(C $x,C $y):bool where C:Element,Equatable','return $x===$y;'),
			$setup.'$r=$p->probe<'.$type.'>($x,$y);$s=$p->probe<'.$type.'>($y,$z);','$r && !$s'];
	}
}

/** Collection ownership can stay in a receiver through multiple calls. */
function indirect_cases(): Generator
{
	foreach (['int'=>['1','7'],'string'=>['"long independent input key"','"managed value after reallocation"']] as $type=>[$x,$y]) {
		foreach (['int'=>'2','string'=>'"a separate long key"'] as $key=>$k) {
			$init = '$p Duo<'.$key.','.$type.'> = {key:'.$k.',values:$v};';
			foreach ([
				'indirectTable'=>['hash<B,A>','hash<'.$type.','.$key.'> = ['.$k.'=>'.$y.']','return $this->values[$this->key];'],
				'indirectRead'=>['vector<B>','vector<'.$type.'> = ['.$x.','.$y.']','return $this->values[1];'],
				'indirectWrite'=>['vector<B>','vector<'.$type.'> = ['.$x.','.$y.']','$this->values[0]=$this->values[1];return $this->values[0];'],
				'indirectLoop'=>['vector<B>','vector<'.$type.'> = ['.$x.','.$y.']','foreach($this->values as $k=>$v){if($k===1){return $v;}}return $this->values[0];'],
			] as $family=>[$shape,$contents,$action]) {
				$head = 'data struct Duo<A,B> where A:HashKey {public A $key; public '.$shape.' $values;';
				$tail = 'public function inner<C>(C $unused):B {'.$action.'} public function probe<C>(C $unused):B {return $this->inner<C>($unused);}}';
				$before = '$v '.$contents.';'.$init.'$r=$p->probe<bool>(false);';
				$after = '$r==='.$y.($family==='indirectWrite'?' && $p->values[0]==='.$y.' && $v[0]==='.$x:'');
				yield "$family/$type,$key" => [$head.$tail,$before,$after];
				$chain = str_replace('public function probe', 'public function relay<C>(C $c):B {return $this->inner<C>($c);} public function probe',str_replace('return $this->inner<C>($unused);','return $this->relay<C>($unused);',$tail));
				yield "deep$family/$type,$key" => [$head.$chain,$before,$after];
				if ($family==='indirectWrite') {
					$write = 'public function inner<C>(C $unused):void {$this->values[0]=$this->values[1];}
						public function probe<C>(C $unused):void {$this->inner<C>($unused);} }';
					yield "indirectVoid/$type,$key" => [$head.$write,str_replace('$r=','',$before),'$p->values[0]==='.$y.' && $v[0]==='.$x];
				}
			}
		}
	}
}

/** One method demands table policy, comparison, value transfer and checked arithmetic together. */
function combined_cases(): Generator
{
	foreach (['int'=>'73','string'=>'"a key shared across method calls"'] as $key=>$k) {
		foreach (['int'=>['1','7'],'string'=>['"long independent original value"','"managed value after reallocation"']] as $type=>[$x,$y]) {
			foreach (WIDTHS as $width) {
				$init = '$p Duo<'.$key.','.$type.'> = {a:'.$k.',b:'.$y.'};$i '.$width.'=1;$h hash<'.$type.','.$key.'> = ['.$k.'=>'.$x.'];'.
					'$v vector<'.$type.'> = ['.$x.','.$y.'];';
				$call = '$r=$p->probe<'.$width.'>($v,$h,$i);';
				$signature = '(vector<B> &$v,hash<B,A> &$h,C $i):';
				$constraints = ' where A:HashKey,B:Element,Equatable';
				$equal = 'function inner<T>(const T &$x,const T &$y):bool where T:Element,Equatable {return $x===$y;}';
				foreach ([
					'readCompare'=>['bool','$a B=$v[(int)$i];$b B=$h[$this->a];return $a===$this->b && $b!==$a;','$r'],
					'readBranch'=>['C','$a B=$v[(int)$i];if($a===$this->b && $h->has($this->a)){$i+=10;}return $i;','(int)$r===11'],
					'keyAndWidth'=>['B','if($h->has($this->a)){$i-=1;$v[(int)$i]=$this->b;}return $v[0];','$r==='.$y.' && $v[0]==='.$y],
					'compareTransfer'=>['B','$a B=$v[(int)$i];if(inner<B>($a,$this->b)){$h[$this->a]=$a;}return $h[$this->a];','$r==='.$y.' && $h['.$k.']==='.$y],
				] as $family=>[$result,$body,$check]) {
					$helper = $family==='compareTransfer'?$equal:'';
					yield "$family/$key,$type,$width" => [$helper.duo($signature.$result.' where C:Integer',$body,$constraints),
						$init.$call,$check.' && (int)$i===1'];
				}
			}
		}
	}
}

/** One open receiver sees either required or optional class arguments. Copies of the entire record preserve empty fields. */
function presence_cases(bool $strict_descriptors): Generator
{
	$compare = 'function inner<T>(const T &$x,const T &$y):bool where T:Element,Equatable {return $x===$y;}';
	$value = 'function inner<T>(T $x,T $y):bool where T:Element,Equatable {return $x===$y;}';
	$forward = 'function inner<T>(T $x):T {return $x;}';
	$head = 'data struct Duo<A,B> where A:Element,Equatable,B:Element,Equatable {public A $a;public B $b;';
	foreach (['Box','?Box'] as $binding) foreach (['live','empty'] as $state) {
		$start = '$expected '.$binding.'=new Box();$p Duo<'.$binding.',int> = {a:$expected,b:23};';
		if ($state==='empty') $start .= '$p->a=null;'.($binding==='?Box'?'$expected=null;':'');
		$call = '$r=$p->probe<bool>(false,$expected);';
		foreach ([
			'borrow'=>[$compare,'bool','return inner<A>($this->a,$expected);'],
			'viaBorrow'=>[$compare,'bool','return $this->more<C>($unused,$expected);',
				'public function more<C>(C $unused,const A &$expected):bool {return inner<A>($this->a,$expected);}'],
			'compare'=>['','bool','return $this->a===$expected;'],
			'left'=>['','bool','if($this->b!==$this->b){$tmp A=$this->a;}return $this->a===$expected;'],
			'right'=>['','bool','if($this->b!==$this->b){$tmp A=$this->a;}return $expected===$this->a;'],
			'self'=>['','bool','if($this->b!==$this->b){$tmp A=$this->a;}return $this->a===$this->a;'],
			'argument'=>[$value,'bool','return inner<A>($this->a,$expected);'],
			'result'=>['','A','return $this->a;'],
			'forward'=>[$forward,'A','return inner<A>($this->a);'],
			'local'=>['','A','$tmp A=$this->a;return $tmp;'],
			'replace'=>['','A','$tmp A=$expected;$tmp=$this->a;return $tmp;'],
			'viaResult'=>['','A','return $this->more<C>($unused);','public function more<C>(C $unused):A {return $this->a;}'],
			'raw'=>['','Duo<A,B>','return {a:$this->a,b:$this->b};'],
			'mixedUse'=>['','Duo<A,B>','$tmp A=$expected;if($this->b!==$this->b){$tmp=$this->a;}return {a:$this->a,b:$this->b};'],
		] as $family=>$parts) {
			[$helper,$result,$body]=$parts;
			$fn = $helper.$head.($parts[3]??'').'public function probe<C>(C $unused,const A &$expected):'.$result.' {'.$body.'}}';
			$id = "presence_$family/$state,$binding";
			if ($binding==='Box' && in_array($family,['borrow','viaBorrow'],true)) {
				yield $id => [$fn.$start.$call,'',null,box_borrow_diagnostic($strict_descriptors,'A=Box, B=int64, C=bool_t')];
				continue;
			}
			$missing = $binding==='Box' && $state==='empty';
			if ($missing && !in_array($family,['compare','left','right','self'],true) && $result!=='Duo<A,B>') {
				yield "empty_$family/Box" => [$fn,$start.'echo "before";'.$call,'false',['before','ownership_empty_access']];
				continue;
			}
			$expect = match ($result) {
				'bool'=>$missing && $family!=='self'?'!$r':'$r',
				'A'=>'$r===$expected',
				default=>'$r->b===23 && $r->a==='.($state==='empty'?'null':'$expected'),
			};
			yield $id => [$fn,$start.$call,$expect];
		}
	}
}

/** Fill arguments are evaluated even when resizing shrinks the destination. */
function fill_cases(): Generator
{
	$head = 'data struct Duo<A,B> {public A $a;public B $b; public function probe<C>(vector<A> &$v,C $unused):void {';
	foreach (['Box','?Box'] as $binding) foreach (['live','empty'] as $state) {
		$start = '$expected '.$binding.'=new Box();$p Duo<'.$binding.',int> = {a:$expected,b:23};$v vector<'.$binding.'> = [$expected];';
		if ($state==='empty') $start .= '$p->a=null;'.($binding==='?Box'?'$expected=null;':'');
		$call = '$p->probe<bool>($v,false);';
		foreach ([
			'append'=>['$v[]=$this->a;','count($v)===2 && $v[1]===$expected'],
			'write'=>['$v[0]=$this->a;','$v[0]===$expected'],
			'resize'=>['$v->resize(3,$this->a);','count($v)===3 && $v[2]===$expected'],
			'shrink'=>['$v->resize(0,$this->a);','count($v)===0'],
			'forward'=>['inner<A>($v,$this->a);','count($v)===2 && $v[1]===$expected'],
		] as $family=>[$body,$expected]) {
			$helper = $family==='forward'?'function inner<T>(vector<T> &$v,T $x):void {$v[]=$x;}':'';
			$fn = $helper.$head.$body.'}}';
			if ($state==='empty' && $binding==='Box') {
				yield "emptyFill_$family/Box" => [$fn,$start.'echo "before";'.$call,'false',['before','ownership_empty_access']];
			} else yield "fill_$family/$state,$binding" => [$fn,$start.$call,$expected];
		}
	}
}

/** Forward tables and vectors through methods with different parameter orders. */
function reordered_cases(): Generator
{
	foreach (['int'=>['1','7'],'string'=>['"alpha"','"beta"']] as $k=>[$a,$b]) {
		foreach (['int'=>['11','22'],'string'=>['"managed value before"','"managed value after"']] as $v=>[$x,$y]) {
			$prefix = '$p Duo<'.$k.',bool> = {a:'.$a.',b:false};$h hash<'.$v.','.$k.'> = ['.$a.'=>'.$x.','.$b.'=>'.$y.'];';
			$prefix .= '$v vector<'.$v.'> = ['.$x.','.$y.'];';
			$read = 'function inner<V,K>(const hash<V,K> &$h,K $key):V where K:HashKey {return $h[$key];}';
			$copy = 'function inner<V,K>(hash<V,K> &$h,K $key,V $item):void where K:HashKey {$h[$key]=$item;}';
			$index = 'function inner<T>(const vector<T> &$v,int $i):T {return $v[$i];}';
			$sibling = 'public function inner<C>(const hash<C,A> &$h,A $key):C {return $h[$key];}';
			foreach ([
				'getTable'=>[$read,'return inner<C,A>($h,$this->a);','$r==='.$x],
				'putTable'=>[$copy,'inner<C,A>($h,$this->a,$v[1]);return $h[$this->a];','$r==='.$y.' && $h['.$a.']==='.$y],
				'getVector'=>[$index,'return inner<C>($v,1);','$r==='.$y],
				'getMethod'=>['','return $this->inner<C>($h,$this->a);','$r==='.$x,$sibling],
				'getNested'=>[$read,'$v[1]=inner<C,A>($h,$this->a);return $v[1];','$r==='.$x.' && $v[1]==='.$x],
			] as $family=>$parts) {
				[$helper,$body,$check]=$parts;
				foreach (['tableFirst'=>['hash<C,A> &$h,vector<C> &$v','$h,$v'],
					'vectorFirst'=>['vector<C> &$v,hash<C,A> &$h','$v,$h']] as $name=>[$parameters,$args]) {
					$fn=$helper.'data struct Duo<A,B> where A:HashKey {public A $a;public B $b;'.($parts[3]??'').
						'public function probe<C>('.$parameters.'):C {'.$body.'}}';
					yield $family."/$name,$k,$v" => [$fn,$prefix.'$r=$p->probe<'.$v.'>('.$args.');',$check];
				}
			}
		}
	}
}

/** Through a free function that receives a record by value or by reference. */
function record_input_cases(): Generator
{
	foreach (['Box','?Box'] as $binding) foreach (['live','empty'] as $state) {
		$start = '$expected '.$binding.'=new Box();$p Duo<'.$binding.',int> = {a:$expected,b:23};';
		if ($state==='empty') $start .= '$p->a=null;'.($binding==='?Box'?'$expected=null;':'');
		foreach (['copy'=>'Duo<A,B> $p','view'=>'const Duo<A,B> &$p'] as $mode=>$param) {
			$record='data struct Duo<A,B> where A:Element,Equatable {public A $a;public B $b;}';
			foreach ([
				'direct'=>['A','return $p->a;'],
				'relay'=>['A','return inner<A>($p->a);','function inner<T>(T $x):T {return $x;}'],
				'local'=>['A','$tmp A=$p->a;return $tmp;'],
				'compare'=>['bool','return $p->a===$expected;'],
				'raw'=>['Duo<A,B>','return {a:$p->a,b:$p->b};'],
				'whole'=>['Duo<A,B>','return $p;'],
				'rebuild'=>['Duo<A,B>','return {a:$expected,b:$p->b};'],
				'mixed'=>['Duo<A,B>','if($p->a!==$p->a){$tmp A=$p->a;}return {a:$p->a,b:$p->b};'],
			] as $family=>$parts) {
				[$result,$body]=$parts;
				$fn=$record.($parts[2]??'').'function probe<A,B>('.$param.',const A &$expected):'.$result.' where A:Element,Equatable {'.$body.'}';
				$call='$r=probe<'.$binding.',int>($p,$expected);';
				$missing=$binding==='Box' && $state==='empty';
				$id="input_{$family}_$mode/$state,$binding";
				if ($missing && $result==='A') {
					yield "empty_{$family}_$mode/$binding" => [$fn,$start.'echo "before";'.$call,'false',['before','ownership_empty_access']];
					continue;
				}
				yield $id=>[$fn,$start.$call,match ($result) {
					'A'=>'$r===$expected','bool'=>$missing?'!$r':'$r',
					default=>'$r->b===23 && $r->a==='.($missing && $family!=='rebuild'?'null':'$expected'),
				}];
			}
		}
	}
}

/** Exercise matching scalar and sequence slots and the wider storage control separately. */
function enum_mutation_cases(bool $wide=false): Generator
{
	$types=$wide?['AutoSmall'=>['int',1,7],'AutoSigned'=>['int',-300,5],'AutoMedium'=>['int',8,987654],
		'StringCode'=>['string','"low"','"high"']]:['ByteCode'=>['byte',7,245],'I8Code'=>['int8',-100,51],'I16Code'=>['int16',-500,17],
		'U16Code'=>['uint16',3,65530],'I32Code'=>['int32',-1000001,170000],'U32Code'=>['uint32',5,4000000000],
		'FullCode'=>['int',-1,1099511627776]];
	foreach ($types as $type=>[$backing,$a,$b]) {
		$prefix='enum '.$type.':'.$backing.' {case Low='.$a.';case High='.$b.';}';
		$start='$a '.$type.'='.$type.'::Low;$b '.$type.'='.$type.'::High;$p Duo<bool,int> = {a:false,b:2};$v vector<'.$type.'> = [$a,$b];';
		$call='$p->probe<'.$type.'>($v,$b);';
		foreach ([
			'update'=>['$v[0]=$b;','$v[0]===$b && $v[1]===$b'],
			'append'=>['$v[]=$b;','count($v)===3 && $v[2]===$b'],
			'fill'=>['$v->resize(7,$b);','count($v)===7 && $v[6]===$b && $v[0]===$a'],
			'visit'=>['foreach($v as &$x){$x=$b;}','$v[0]===$b && $v[1]===$b'],
			'swap'=>['$x C=$v[0];$v[0]=$v[1];$v[1]=$x;','$v[0]===$b && $v[1]===$a'],
			'relay'=>['inner<C>($v,$b);','count($v)===3 && $v[0]===$b && $v[2]===$a'],
		] as $family=>[$body,$check]) {
			$helper=$family==='relay'?'function inner<T>(vector<T> &$v,T $b):void {$v[]=$v[0];$v[0]=$b;}':'';
			yield "enum_{$family}/$type" => [$prefix.$helper.duo('(vector<C> &$v,C $b):void',$body),$start.$call,$check];
		}
	}
}
