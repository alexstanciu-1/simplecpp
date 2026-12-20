<?php

declare(strict_types=1);

/** Integer enums include computed widths, explicit signed and unsigned widths and string tags. @return array<string,list<string>> */
function storage_samples(): array
{
	$types = [
		'byte'=>['11','243'], 'int8'=>['-53','47'], 'int16'=>['-278','700'],
		'uint16'=>['100','64000'], 'int32'=>['-100001','1999999'], 'uint32'=>['1','4000000000'],
		'int'=>['-53','1099511627776'], 'bool'=>['false','true'], 'float'=>['-1.5','2.25'],
	];
	foreach ([
		'Small'=>['int','7','219'], 'Signed'=>['int','-129','7'], 'Medium'=>['int','9','4096'],
		'Wide'=>['int','-1234567','70000'], 'Full'=>['int','-100','1099511627776'],
		'Tiny'=>['int8','-103','17'], 'Fixed'=>['uint32','1000','4294967295'],
		'Letter'=>['byte','7','254'], 'Tag'=>['string','"left"','"right"'],
	] as $name=>[$type,$a,$b]) {
		$types[$name]=["$name::Low","$name::High","enum $name : $type { case Low = $a; case High = $b; }"];
	}
	return $types;
}

/** All sites in a unit target the same functions, including calls with two aliases of one live slot. */
const REFERENCE_HELPERS = <<<'PHS'
function write_slot(TYPE &$out,TYPE $next):void { $out=$next; }
function replace_and_see(const TYPE &$view, TYPE &$out, TYPE $next):bool {
	write_slot($out,$next);
	return $view===$next;
}
function forward(const TYPE &$view, TYPE &$out, TYPE $next):bool {
	return replace_and_see(out:$out,next:$next,view:$view);
}
function change(TYPE &$v,TYPE $next):TYPE { $v=$next;return $next; }
function observe_next(const TYPE &$view,TYPE $y):bool {return $view===$y;}
function copy_it<T>(const T &$v):T {return $v;}
function copied<T>(T $v):T {return $v;}
function twice<T>(const T &$v):T {return copy_it<T>($v);}
function equal<T>(const T &$x,const T &$y):bool where T:Element,Equatable {return $x===$y;}
function apply<T>(T $v,callback<T,T> $f):T {return $f($v);}
function apply_const<T>(const T &$v,callback<T,const T&> $f):T {return $f($v);}
function apply_pair<T>(T $x,const T &$y,callback<T,T,const T&> $f):T {return $f($x,$y);}
function echo_value(TYPE $x):TYPE {return $x;}
function echo_const(const TYPE &$x):TYPE {return $x;}
function second(TYPE $x,const TYPE &$y):TYPE {return $y;}
function assign_value<T>(T &$x,T $y):void {$x=$y;}
PHS;

const REFERENCE_EXTRAS = <<<'PHS'
function local_copy(TYPE $x,TYPE $y,bool $take):bool {
	if($take){$x=$y;}
	return forward($x,$x,$y) && $x===$y;
}
function &identity_ref(TYPE &$v):TYPE {return $v;}
function produce(TYPE $v):result<TYPE> {return $v;}
function use_it(callback<bool,const TYPE&,TYPE&,TYPE> $f,TYPE &$x,TYPE $y):bool {return $f($x,$x,$y);}
function overwrite(TYPE &$x,TYPE $y):void {$x=$y;throw new Exception("done");}
function items(TYPE $a,TYPE $b):Iterator<TYPE> {yield $a;yield $b;}
function frames(TYPE $a,TYPE $b):Iterator<TYPE> {
	$x TYPE=$a;
	for($i=0;$i<2;$i++){yield $x;$x=$b;}
}
function after_write(TYPE $x,TYPE $y):Iterator<TYPE> {
	$local TYPE=$x;
	if($local!==$y){yield $local;}
	write_slot($local,$y);
	yield copy_it<TYPE>($local);
}
function change_input(TYPE $x,TYPE $y):Iterator<TYPE> {
	yield $x;
	write_slot($x,$y);
	yield $x;
}
function omitted(TYPE $x=HIGH):TYPE {return $x;}
function &via_callback(callback<TYPE&,TYPE&> $cb,TYPE &$x):TYPE {return $cb($x);}
function &via_direct(TYPE &$x):TYPE {return identity_ref($x);}
function run_it(callback_view<void> $fn):void {$fn();}
function from_generic(TYPE $x):Iterator<TYPE> {yield copy_it<TYPE>($x);}
PHS;

const REFERENCE_RECORD = <<<'PHS'
KIND NAME {
	public TYPE $x=LOW;
	public byte $guard=99;
METHOD
}
PHS;

const REFERENCE_INSPECT = <<<'PHS'
	public function inspect(TYPE $a,TYPE $b):bool {
		$this->x=$a;
		if(!observe_next($this->x,$a)){return false;}
		write_slot($this->x,$b);
		if($this->x!==$b || $this->guard!=99){return false;}
		if(!forward($this->x,$this->x,$a) || $this->x!==$a){return false;}
		return observe_next($this->x,change($this->x,$b)) && $this->x===$b && $this->guard==99;
	}
PHS;

/** Each isolated function has fresh storage. Failure prints the first case name. */
function reference_checks(string $type): Generator
{
	yield 'local' => 'if(!local_copy($a,$b,false)||!local_copy($a,$b,true)||$a!=LOW){return 1;}';
	yield 'original' => '$t TYPE=$a; if(!replace_and_see($t,$t,$b) || $t!==$b){return 1;}';
	yield 'capture' => '$x TYPE=$a;$f=function() use (&$x,$b):bool { return replace_and_see($x,$x,$b); }; if(!$f()||$x!==$b){return 1;}';
	yield 'closure' => '$f=function(TYPE &$x,TYPE $y):bool { return replace_and_see($x,$x,$y); }; if(!$f($a,$b)||$a!==$b){return 1;}';
	yield 'take' => 'if(take($x)=produce($a)){if(!replace_and_see($x,$x,$b)||$x!==$b){return 1;}}else{return 2;}';
	yield 'nullable' => '$v ?TYPE=$a;$x TYPE=$v;if(!replace_and_see($x,$x,$b)||$x!==$b){return 1;}';
	yield 'early' => '$x TYPE=$a;if($x===$a){if(!replace_and_see($x,$x,$b)){return 1;}}if($x!==$b){return 2;}';
	yield 'assign' => '$x TYPE=$b;$x=$a;if(!replace_and_see($x,$x,$b)||$x!==$b){return 1;}';
	yield 'mutate' => '$x TYPE=$a; $y TYPE=$b; try { overwrite($x,$y); } catch (Exception $e) { if($x!==$y){return 1;} }';
	yield 'readonly' => '$x TYPE=$a;if(!observe_next($x,change($x,$b))||$x!==$b){return 1;}';
	yield 'conditional' => '$x TYPE=$a===$b?$b:$a;if(!replace_and_see($x,$x,$b)||$x!==$b){return 1;}';
	yield 'origin' => '$v =& identity_ref($a);$q =& identity_ref($v);write_slot($q,$b);if($a!==$b || $v!==$b){return 1;}';
	yield 'callback' => 'if(!use_it(replace_and_see(...),$a,$b)||$a!==$b){return 1;}';
	yield 'while' => '$x TYPE=$a;$n=0;while($n<2){if(!replace_and_see($x,$x,$b)){return 1;}$n+=1;}if($x!==$b){return 1;}';
	yield 'fromref' => '$x TYPE=identity_ref($a);if(!replace_and_see($x,$x,$b)||$x!==$b){return 1;}';
	yield 'arrow' => '$c=fn(TYPE $x):TYPE=>$x; if($c($a)!==$a||$c($b)!==$b){return 1;}';
	yield 'default' => '$c=function(TYPE $x=HIGH):TYPE{return $x;}; if($c()!==$b || $c($a)!==$a){return 1;}';
	yield 'named' => 'if(omitted()!==$b||omitted($a)!==$a){return 1;}';
	yield 'cref' => '$v =& via_callback(identity_ref(...),$a);if(!replace_and_see($v,$a,$b)||$v!==$b){return 1;}';
	yield 'lref' => '$cb=function &(TYPE &$x):TYPE{return $x;};$v =& $cb($a); if(!replace_and_see($v,$a,$b)||$v!==$b){return 1;}';
	yield 'read' => '$cb=function &(TYPE &$x):TYPE{return $x;};$v TYPE=$cb($a);if($v!==$a){return 1;}';
	yield 'relay' => '$v =& via_direct($a);if(!replace_and_see($v,$a,$b)||$v!==$b){return 1;}';
	yield 'cap' => '$cb=function() use (&$a,$b):bool {
		$fn=function() use (&$a,$b):bool {return replace_and_see($a,$a,$b);}; return $fn();};
		if(!$cb()||$a!==$b){return 1;}';
	yield 'view' => '$cb=function() use (&$a,$b):void {write_slot($a,$b);}; run_it($cb);if($a!==$b){return 1;}';
	foreach (['frames','after_write','change_input'] as $factory) {
		yield $factory => '$n=0;foreach('.$factory.'($a,$b) as $x){
			if(($n===0&&$x!==$a)||($n===1&&$x!==$b)){return 1;} $n++;
		}if($n!==2||$a!=LOW){return 2;}';
	}
	yield 'generic' => '$x TYPE=$a; $y=copy_it<TYPE>($x);if(!replace_and_see($y,$y,$b)||$y!==$b||$x!==$a){return 1;}';
	yield 'resume' => '$n=0;foreach(items($a,$b) as $x){
		if(($n===0 && $x!==$a)||($n===1 && $x!==$b)){return 1;}
		if(!replace_and_see($x,$x,$b)){return 2;}$n++;
	}if($n!==2){return 3;}';
	foreach (['field'=>'$p->x','local'=>'$x'] as $name=>$value) {
		foreach ([
			'view'=>'copy_it<TYPE>(VAL)', 'snapshot'=>'copied<TYPE>(VAL)', 'forward'=>'twice<TYPE>(VAL)',
			'callback'=>'apply<TYPE>(VAL,echo_value(...))','lambda'=>'apply<TYPE>(VAL,fn($n)=>$n)',
			'callback_view'=>'apply_const<TYPE>(VAL,echo_const(...))','pair'=>'apply_pair<TYPE>($b,VAL,second(...))',
		] as $family=>$call) {
			yield $family.'_'.$name => '$x TYPE=$a;$r='.str_replace('VAL',$value,$call).';if($r!==$a){return 1;}';
		}
		yield 'equal_'.$name => '$x TYPE=$a;if(!equal<TYPE>('.$value.',$a)||equal<TYPE>('.$value.',$b)){return 1;}';
		yield 'write_'.$name => '$x TYPE=$a;assign_value<TYPE>('.$value.',$b);if('.$value.'!==$b){return 1;}';
		yield 'yield_'.$name => '$x TYPE=$a;$n=0;foreach(from_generic('.$value.') as $y){if($y!==$a){return 1;}$n++;}if($n!==1){return 2;}';
	}
	// The collection publication boundary is independent of the scalar reference contract.
	$containers=[];
	if (!in_array($type,['byte','int8','int16'],true)) $containers['vector']='vector<TYPE> = [$a,$a]';
	if (!in_array($type,['float','int8','int16'],true)) $containers['hash']='hash<TYPE,int> = [0=>$a,1=>$a]';
	foreach ($containers as $name=>$declaration) {
		$start='$v '.$declaration.';';
		yield $name.'_copy' => $start.'foreach($v as $x){
			if(!replace_and_see($x,$x,$b)){return 1;}break;
		}if($v[0]!==$a||$v[1]!==$a){return 2;}';
	}
}

/** Retain the selected owner until the last use, even when a later argument replaces the variable. */
function selection_checks(): Generator
{
	foreach (['plain','generic','method'] as $mode) {
		$ordinary = $mode==='plain';
		$t = $ordinary?'TYPE':'T';
		$bind = $ordinary?'':'<TYPE>';
		$call = $mode==='method'?'$d->':'';
		$declarations = <<<'PHS'
class Probe {public TYPE $x=LOW;}
function rebind(Probe &$p,TYPE $next):TYPE {$p=new Probe();$p->x=$next;return $next;}
function update(Probe &$p,TYPE $next):TYPE {$p->x=$next;return $next;}
function replace_owner(Probe &$p,TYPE $next):TYPE {$p=new Probe();return $next;}
function fail_arg(Probe &$p):TYPE {$p=new Probe();throw new Exception("interrupted");}
PHS;
		$setup = '';
		if ($mode==='method') {
			$declarations .= 'data struct Duo<A,B> {public A $a;public B $b;';
			$setup = '$d Duo<int,string> = {a:1,b:"hi"};';
		}
		foreach (['view'=>'const '.$t.' &$v','snapshot'=>$t.' $v'] as $name=>$param) {
			$declarations .= ($mode==='method'?'public ':'').'function pick_'.$name.($ordinary?'':'<T>').
				'('.$param.','.$t.' $dummy):'.$t.' {return $v;}';
		}
		$prefix=($mode==='method'?'public ':'').'function ';
		$suffix=$ordinary?'':'<T>';
		$declarations.=$prefix.'store_view'.$suffix.'('.$t.' &$out,'.$t.' $next):'.$t.' {$out=$next;return $out;}';
		$declarations.=$prefix.'store_old'.$suffix.'('.$t.' &$out,'.$t.' $next):'.$t.' {$old '.$t.'=$out;$out=$next;return $old;}';
		if ($mode==='method') $declarations .= '}';
		$checks = [];
		foreach (['read'=>'$p->x,$b','rebind'=>'$p->x,rebind($p,$b)','borrow'=>'$x,$b',
			'observe'=>'$p->x,update($p,$b)','swap'=>'$p->x,update($p,$b)'] as $case=>$args) {
			$fn=$call.($case==='swap'?'pick_snapshot':'pick_view').$bind;
			$checks[$case]=$setup.'$x TYPE=$a;$r='.$fn.'('.$args.');if($r!=='.($case==='observe'?'$b':'$a').'){return 1;}';
		}
		$write=$call.'store_view'.$bind;
		$read=$call.'store_old'.$bind;
		$checks['store_rebind']=$setup.'$keep=$p;$r='.$write.'($p->x,replace_owner($p,$b));if($p->x!==$a||$r!==$b||$keep->x!==$b){return 1;}';
		$checks['store_last']=$setup.'$r='.$write.'($p->x,replace_owner($p,$b));if($p->x!==$a||$r!==$b){return 1;}';
		$checks['store_prior']=$setup.'$r='.$read.'($p->x,update($p,$b));if($r!==$b||$p->x!==$b){return 1;}';
		$checks['store_throw']=$setup.'$keep=$p;try{'.$write.'($p->x,fail_arg($p));return 1;}catch(Exception $e){if($p->x!==$a||$keep->x!==$a){return 2;}}';
		$checks['store_alias']=$setup.'$keep=$p;$r='.$read.'($p->x,$b);if($r!==$a||$keep->x!==$b){return 1;}';
		yield $mode=>[$declarations,$checks];
	}
}

/** Assemble one executable per representation. @param list<string> $sample */
function reference_group(string $root,string $name,string $type,array $sample,string $helpers,iterable $checks): int
{
	$dir="$root/$name";
	mkdir($dir,0777,true);
	$program=($sample[2]??'')."\n".$helpers."\n";
	$run='';
	$count=0;
	foreach ($checks as $case=>$body) {
		$program.='function check_'.$case.'():int {$p=new Probe();$a TYPE=LOW;$b TYPE=HIGH;'.$body.
			(str_starts_with($name,'slots_')?'if($p->guard!=99){return 4;}':'').'return 0;}'."\n";
		$run.='if(check_'.$case.'()!==0){echo "'.$name.'/'.$case.'";return 1;}'."\n";
		++$count;
	}
	file_put_contents("$dir/main.phs",strtr($program.$run."return 0;\n",['TYPE'=>$type,'LOW'=>$sample[0],'HIGH'=>$sample[1]]));
	file_put_contents("$dir/module.json",'{"entry":"main.phs","general_api":true,"dependencies":{"runtime":{"modules":["numeric"]}}}');
	return $count;
}

/** A separate unit isolates each width conflict so earlier failures cannot mask later results. */
function reference_helpers(bool $inspect, bool $isolate=false): string
{
	$record=str_replace('METHOD',$inspect?REFERENCE_INSPECT:'',REFERENCE_RECORD);
	return REFERENCE_HELPERS."\n".($isolate?'':REFERENCE_EXTRAS)."\n".strtr($record,['KIND'=>'class','NAME'=>'Probe'])."\n".
		strtr($record,['KIND'=>'struct','NAME'=>'InlineProbe']);
}

$root=$argv[1];
$samples=storage_samples();
$total=0;
$diagnostic = in_array('--conflicts', $argv, true);
foreach ($samples as $type=>$sample) {
	$compact = isset($sample[2]) && $type!=='Full';
	$checks = iterator_to_array(reference_checks($type));
	$checks['struct_field'] = '$q InlineProbe;if(!$q->inspect($a,$b)){return 1;}';
	$checks['class_field'] = 'if(!$p->inspect($a,$b)){return 1;}';
	$checks['owner'] = 'if(!forward($p->x,$p->x,$b)||$p->x!==$b){return 1;}';
	foreach (['vector'=>'vector<TYPE> = [$a,$a]','hash'=>'hash<TYPE,int> = [0=>$a,1=>$a]'] as $name=>$declaration) {
		if (!isset($checks[$name.'_copy'])) continue;
		foreach ([
			'write'=>'$cb=function() use (&$x,$b):void {$x=$b;};$cb();',
			'borrow'=>'$cb=function() use (&$x,$b):void {$x=$b;};run_it($cb);',
			'nested'=>'$cb=function() use (&$x,$b):void {$nested=function() use (&$x,$b):void {$x=$b;};$nested();};$cb();',
			'copy'=>'$cb=function() use ($x):TYPE {return $x;};$x=$b;if($cb()!==$a){return 3;}',
		] as $family=>$action) {
			$checks[$name.'_capture_'.$family]='$v '.$declaration.';foreach($v as &$x){'.$action.
				'if($x!==$b){return 1;}break;}if($v[0]!==$b||$v[1]!==$a){return 2;}';
		}
		$checks[$name.'_live']='$v '.$declaration.';foreach($v as &$x){
			if(!forward($x,$x,$b)){return 1;}break;
		}if($v[0]!==$b||$v[1]!==$a){return 2;}';
	}
	$conflicts=[];
	if ($compact) {
		$conflicts=['struct_field','class_field','owner','view_field','forward_field','callback_view_field','pair_field','equal_field','write_field'];
	}
	if (in_array($type,['bool','uint16','int32','uint32','Tiny','Fixed','Letter'],true)) $conflicts[]='vector_live';
	$selection=array_fill_keys($conflicts,true);
	if ($diagnostic) {
		foreach (array_intersect_key($checks,$selection) as $case=>$body) {
			$inspect=in_array($case,['struct_field','class_field'],true);
			$total+=reference_group($root,"slots_{$type}_$case",$type,$sample,reference_helpers($inspect,true),[$case=>$body]);
		}
	} else {
		$total+=reference_group($root,"slots_$type",$type,$sample,reference_helpers(!$compact),array_diff_key($checks,$selection));
	}
}
if (!$diagnostic) foreach (selection_checks() as $mode=>[$definitions,$checks]) {
	foreach (['byte'=>$samples['byte'],'int'=>$samples['int'],'string'=>['"long one stays here"','"this is a second long value"']] as $type=>$sample) {
		$total+=reference_group($root,"selection_{$mode}_$type",$type,$sample,$definitions,$checks);
	}
}
if ($total !== ($diagnostic?79:1127)) throw new RuntimeException('Unexpected reference matrix size');
echo "$total reference cases\n";
