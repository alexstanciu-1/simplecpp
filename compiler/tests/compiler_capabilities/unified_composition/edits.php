<?php

declare(strict_types=1);

use scpp\compiler\{diagnostic, diagnostic_group, entry_target, Incremental_Project};

require_once __DIR__ . '/../../../boot.php';

[, $root, $backend, $policy] = $argv;
putenv("SCPP_GENERIC_VISIBILITY=$policy");
$app = "$root/app";
mkdir($app, 0777, true);
$methods = ($argv[4] ?? '') === '--methods';
$manifest = json_decode(file_get_contents(__DIR__ . '/module.json'),true);
if ($methods) {
	$manifest['dependencies'] = ['runtime'=>['modules'=>['numeric']]];
	$manifest['sources'][] = 'helper.phs';
	$helper = 'function same<T>(const T &$x,const T &$y,bool $flag):bool where T:Element,Equatable {return $flag;}';
	$helper .= 'function peek<T>(const vector<T> &$v,T $fallback):T {return $fallback;}';
	file_put_contents("$app/helper.phs",$helper);
}
file_put_contents("$app/module.json", json_encode($manifest));
$ops = file_get_contents(__DIR__ . ($methods ? '/methods.inc' : '/ops.phs'));
if ($methods) $ops .= 'data struct Compare<A,B> {public A $a;public B $b;
	public function compare<C>(const C &$x,const C &$y,bool $flag):bool where C:Element,Equatable {return same<C>($x,$y,$flag);}
}';
if ($methods) $ops .= 'data struct Window<A,B> {
	public vector<A> $items; public B $flag;
	public function inner<C>(A $fallback,C $tag):A {return peek<A>($this->items,$fallback);}
	public function read<C>(A $fallback,C $tag):A {return $this->inner<C>($fallback,$tag);}
}';
file_put_contents("$app/ops.phs", $ops);
$main = file_get_contents(__DIR__ . ($methods ? '/method_workload.inc' : '/main.phs'));
if ($methods) $main = '$p Compare<int,bool> = {a:1,b:false};$s="alpha";$t="beta";echo $p->compare<string>($s,$t,false);'.$main;
if ($methods) $main = '$items vector<string> = ["first","second"];$w Window<string,int> = {items:$items,flag:1};echo $w->read<bool>("empty",false);'.$main;
$make = fn(string $name) => new Incremental_Project($app, "$root/$name", new entry_target(31), llvm: $backend === 'llvm');
$read = static function (string $dir) use ($backend): array {
	$files = [];
	if ($backend === 'llvm') {
		$manifest = json_decode(file_get_contents("$dir/llvm-manifest.json"), true, flags: JSON_THROW_ON_ERROR);
		foreach ($manifest['sources'] as $name => $path) $files[basename($name)] = file_get_contents("$dir/$path");
	} else {
		foreach (glob("$dir/units/app/*.cpp") as $path) $files[basename($path)] = file_get_contents($path);
		$files['entry.cpp'] = file_get_contents("$dir/entry.cpp");
	}
	ksort($files);
	return $files;
};
if (in_array($argv[4] ?? '', ['--permutations', '--byte-text', '--ranges', '--literal-views'], true)) {
	$text_probe = $argv[4] === '--byte-text';
	$range_probe = $argv[4] === '--ranges';
	$dir = __DIR__.'/runtime_composition/'.($text_probe ? 'byte_text' : ($range_probe ? 'buffer_range' : 'permutations'));
	copy("$dir/module.json", "$app/module.json");
	copy("$dir/main.phs", "$app/main.phs");
	$ops = file_get_contents("$dir/ops.phs");
	$project = $make('resident');
	$before = [];
	$changes = $text_probe ? [
		[$ops, null],
		[str_replace('$next=16;', '$next=32;', $ops), null],
		[str_replace('function capacity()', 'function missing_capacity()', $ops), 'capacity'],
		[$ops, null],
		[str_replace('private buffer<byte>', 'public buffer<byte>', $ops), null],
		[str_replace('->grow_to(', '->unknown_reserve(', $ops), 'unknown_reserve'],
		[$ops, null],
	] : [
		[$ops, null],
		[str_replace('$b->grow_to(13);', '', $ops), null],
		[str_replace('$c->grow_to(17);', '', $ops), null],
		[str_replace('reserve_all<C,A,B>($c,$a,$b)', 'reserve_all<B,C,A>($b,$c,$a)', $ops), null],
		[str_replace('function reserve_all<A,B,C>', 'function reserve_all<A,B,B>', $ops), 'Duplicate generic type parameter'],
		[$ops, null],
		[str_replace('function reserve_all', 'function removed_leaf', $ops), 'reserve_all'],
		[$ops, null],
	];
	if ($range_probe) $changes = [
		[$ops, null],
		[str_replace('compare_range(0,$b,0,$n)', 'compare_range(0,$b,0,0)', $ops), null],
		[str_replace('->compare_range(', '->unknown_compare(', $ops), 'unknown_compare'],
		[$ops, null],
		[str_replace('$this->items->grow_and_copy_from(4,0,$other->items,0,1);', '$this->items->clear();', $ops), null],
		[str_replace('->grow_and_copy_from(', '->unknown_range(', $ops), 'unknown_range'],
		[$ops, null],
		[str_replace('transfer<B>($b,$b,1,0,1)', 'transfer<B>($b,$b,0,0,0)', $ops), null],
		[$ops, null],
	];
	if ($argv[4] === '--literal-views') {
		file_put_contents("$app/main.phs", 'return probe("a\0b","z");');
		$source = 'function probe(string $s,string $t):int {return $s <=> "a\0b";}';
		$changes = [
			[$source, null],
			[str_replace('"a\0b"', '$t', $source), null],
			[str_replace('$s <=> "a\0b"', '"a\0" <=> $s', $source), null],
			[str_replace('$s <=> "a\0b"', 'strlen("a\0b")', $source), null],
			['function probe(string $s,string $t):int {$s .= "a\0";return strlen($s);}', null],
			['function probe(string $s,string $t):int {$s .= "";return strlen($s);}', null],
			['function probe(string $s,string $t):int {return strlen($s . "xy");}', null],
			['function probe(string $s,string $t):int {return strlen("xy" . $s);}', null],
			['function probe(string $s,string $t):int {return strlen($t . $s);}', null],
			[str_replace('$s <=> "a\0b"', 'missing($s)', $source), 'missing'],
			[str_replace('$s <=> "a\0b"', '"x" <=> "y"', $source), null],
			[$source, null],
		];
	}
	foreach ($changes as $i => [$text, $error]) {
		file_put_contents("$app/ops.phs", $text);
		touch("$app/ops.phs", time()+$i+1);
		$errors = [];
		foreach ([$project, $make("fresh$i")] as $compiler) {
			try {
				$compiler->run();
			} catch (diagnostic|diagnostic_group $e) {
				$errors[] = $e->getMessage();
			}
		}
		$files = $read("$root/resident");
		if ($error !== null) {
			if (count($errors) !== 2 || $errors[0] !== $errors[1] || !str_contains($errors[0], $error) || $before !== $files)
				throw new RuntimeException("Unexpected composition failure $backend $i ".implode(' ', $errors));
		} elseif ($errors || !$files || $files !== $read("$root/fresh$i") || $project->run()['emitted_sources']
			|| !str_contains(implode('', $files), $argv[4] === '--literal-views' ? 'fn_probe' : ($text_probe ? 'fn_exercise' : 'scpp_g_reorder'))) {
			throw new RuntimeException("Stale composition $backend $i ".implode(' ', $errors));
		}
		$before = $files;
	}
	echo count($changes), " $backend $argv[4] edits passed\n";
	exit(0);
}
if (($argv[4] ?? '') === '--slots' || ($argv[4] ?? '') === '--buffers') {
	$buffers = $argv[4] === '--buffers';
	// PHP, C++ and JS can supply references. The Python declaration uses an ordinary value.
	$steps=0;
	foreach ([
		'phs'=>'function exchange(TYPE &$x,TYPE $next):TYPE {$x=$next;return $x;}',
		'cpp'=>'TYPE exchange(TYPE &x,TYPE next){x=next;return x;}',
		'js'=>'function exchange(&x:TYPE,next:TYPE):TYPE {x=next;return x;}',
		'py'=>"def exchange(x: TYPE, next: TYPE) -> TYPE:\n    return next\n",
	] as $ext=>$source) {
		$api="change.$ext";
		file_put_contents("$app/module.json",json_encode(['entry'=>'main.phs','sources'=>['main.phs',$api],'general_api'=>true,'dependencies'=>['runtime'=>['modules'=>['numeric']]]]));
		$project=$make("resident-$ext");
		$before=[];
		$last='';
		$compact = $buffers && getenv("SCPP_COMPACT_BUFFER") === "1";
		$types = $buffers ? ['byte','int','buffer<int>','string','missing','buffer<string>','int','int']
			: ['byte','int','int8','float','bool','Wide','Small','Wide','missing','Wide','byte'];
		if ($compact) $types = ["byte","int","string","missing","string","byte","byte","byte","byte","byte,0,64","byte,0,32","byte,0,64","byte,23,64","byte,4,32","byte,128,64","byte"];
		// Hold the producer fixed while the consumer alternates copying and consuming its argument.
		$moveStep = count($types) + 1;
		if ($compact) array_push($types, 'byte,23,64', 'byte,23,64', 'byte,23,64');
		foreach ($types as $i=>$type) {
			if ($compact) putenv("SCPP_COMPACT_BUFFER=" . ($i === 6 ? "0" : "1"));
			$enum=in_array($type,['Wide','Small','missing'],true);
			$t=$enum?'Scale':$type;
			[$start,$next]=match ($t) {
				'Scale'=>['Scale::Low','Scale::High'], 'float'=>['1.5','2.25'], 'bool'=>['false','true'], default=>['1','7'],
			};
			$decl=$enum?'enum Scale:int {case Low=1;case High='.($type==='Small'?17:1099511627776).';}':'';
			$main=$decl.'class Holder {public '.$t.' $x='.$start.';} $p=new Holder();$next '.$t.'='.$next.';$r=exchange($p->x,$next);if($r!==$next){return 1;}return 0;';
			if ($buffers) {
				$t = $type === 'missing' ? 'buffer<int>' : "buffer<$type>";
				$argument = $i === $moveStep ? 'move($b)' : '$b';
				$main = '$a '.$t.'; $b '.$t.'; $result=exchange($a,'.$argument.'); return $result->initialized_count();';
			}
			$apiText=$type==='missing'?'':str_replace('TYPE',$t,$source);
			foreach (['main.phs'=>$main,$api=>$apiText] as $name=>$content) {
				if ($name===$api && $last===$content) continue;
				file_put_contents("$app/$name",$content);
				touch("$app/$name",time()+$steps+1);
			}
			$last=$apiText;
			$errors=[];
			foreach ([$project,$make("fresh-$ext-$i")] as $compiler) {
				try {
					$compiler->run();
				} catch (diagnostic|diagnostic_group $e) {
					$errors[]=$e->getMessage();
				}
			}
			$files=$read("$root/resident-$ext");
			$expected=$type==='missing'?'exchange':($type==='Small' && $ext!=='py'?'Unavailable reference storage conversion':null);
			if ($expected!==null) {
				if (count($errors)!==2 || $errors[0]!==$errors[1] || !str_contains($errors[0],$expected) || $before!==$files)
					throw new RuntimeException("Unexpected $ext $type $backend diagnostic or publication ".implode(' ',$errors));
			} elseif ($errors || !$files || $files!==$read("$root/fresh-$ext-$i") || $project->run()['emitted_sources']) {
				throw new RuntimeException("Stale $ext $type $backend edit $i ".implode(' ',$errors));
			}
			$before=$files;
			++$steps;
		}
	}
	echo "$steps $backend $argv[4] edits passed\n";
	exit(0);
}
$project = $make('resident');
$needle = $methods ? 'scpp_g_Q_6_Choice_member_' : 'scpp_g_choose_arg';
$changes = $methods ? [
	['main', $main],
	['main', '$p Choice<bool,string> = {first:true,last:"ok"}; $b uint16=65525;echo $p->increment($b);'],
	['main', '$p Choice<bool,string> = {first:true,last:"ok"}; echo $p->increment<string>("bad");'],
	['main', $main],
	['ops', str_replace('$q C=$x;', '$z B=$this->last;$q C=$x;', $ops)],
	['main', 'return 0;'],
	['main', $main],
	['ops', str_replace('$q C=$x;', '$z A=$this->first;$q C=$x;', $ops)],
	['ops', str_replace('$x+=10;', '$x-=10;', $ops)],
	['ops', $ops],
	['helper', str_replace('return $flag;', 'return $x===$y;', $helper)],
	['helper', str_replace('return $flag;', 'return $x!==$y;', $helper)],
	['helper', $helper],
	['helper', str_replace('return $fallback;', 'return $v[0];', $helper)],
	['helper', str_replace('return $fallback;', 'return $v[1];', $helper)],
	['helper', $helper],
	['ops', str_replace('return peek<A>($this->items,$fallback);','return $this->items[0];', $ops)],
	['ops', $ops],
] : [
	['main', $main],
	['main', 'echo choose_arg<string,int>("arg",41,false);'],
	['main', 'echo choose_arg<string,int>("arg","bad",false);'],
	['main', $main],
	['ops', str_replace('$p A=$a; return $q;', 'return $q;', $ops)],
	['main', 'return 0;'],
	['main', $main],
	['ops', $ops],
];
if ($methods) {
	// A member read can become the only checked delivery in a transitive caller. Reusing the
	// same signatures with an exact borrow must diagnose and leave the last good units intact.
	$fields = $ops . 'class EditBox {public int $id=27;}
		data struct Carrier<A> {
			public A $item;
			public function leaf<C>(C $unused,A $fallback):A {return $fallback;}
			public function relay<C>(C $tag,A $fallback):A {return $this->leaf<C>($tag,$fallback);}
		}
		function read_slot<T>(const T &$value):T {return $value;}';
	$use = '$e EditBox=new EditBox();$c Carrier<EditBox> = {item:$e};$r=$c->relay<bool>(false,$e);' . $main;
	$changes[] = ['ops',$fields];
	$changes[] = ['main',$use];
	$changes[] = ['ops',str_replace('return $fallback;', 'return $this->item;', $fields)];
	$changes[] = ['ops',str_replace('return $fallback;', 'return read_slot<A>($this->item);', $fields)];
	$changes[] = ['main',str_replace(['$e EditBox=', 'Carrier<EditBox>'], ['$e ?EditBox=', 'Carrier<?EditBox>'], $use)];
	$changes[] = ['ops',$fields];
	$changes[] = ['main',$main];
	$changes[] = ['ops',$ops];

	// Keep the declaration and its users in different units. First change only the embedded
	// default value, then its signedness, physical width and the generator frame using it.
	$definition = $helper.'enum Shifted : int {case Low=1;case High=19;}';
	$forward = $ops.'function project_width<T>(const T &$v):T {return $v;}
		function write_width(Shifted &$v,Shifted $next=Shifted::High):void {$v=$next;}
		function resume_width(Shifted $v):Iterator<Shifted> {
			$x Shifted=$v;yield $x;write_width($x);yield project_width<Shifted>($x);
		}';
	$invoke = '$default=function(Shifted $v=Shifted::High):Shifted {return $v;};
		$x Shifted=Shifted::Low;write_width($x);
		foreach(resume_width($x) as $value){echo $value===$default();}'.$main;
	$changes[] = ['helper',$definition];
	$changes[] = ['ops',$forward];
	$changes[] = ['main',$invoke];
	foreach ([38,-127,-300,90000,1099511627776,19] as $high) {
		$changes[] = ['helper',str_replace('High=19','High='.$high,$definition)];
	}
	$changes[] = ['main',$main];
	$changes[] = ['ops',$ops];
	$changes[] = ['helper',$helper];

	// Only the enum declaration changes. Its last tag crosses the byte boundary in
	// both directions while the calling unit and generic method keep their source.
	$tags = static function (int $count) use ($helper): string {
		$text = $helper.'enum Evolving : string {';
		for ($n=1; $n<$count; ++$n) $text .= "case Entry$n=\"value$n\";";
		return $text.'case Last="end";}';
	};
	$changes[] = ['helper',$tags(256)];
	$changes[] = ['ops',$ops.'data struct TagPair<A,B> {public A $first;public B $other;
		public function read<C>(C $unused):A {return $this->first;}}'];
	$changes[] = ['main','$pair TagPair<Evolving,byte> = {first:Evolving::Last,other:99};
		echo enum_value($pair->read<bool>(false));'.$main];
	foreach ([257,513,255,256] as $count) $changes[] = ['helper',$tags($count)];
	$changes[] = ['main',$main];
	$changes[] = ['ops',$ops];
	$changes[] = ['helper',$helper];

	// Change only the physical needs of a leaf. Neither its public signature nor the
	// intermediate caller changes when the chosen address moves between parameters.
	$definition = $helper.'enum EvolvingWidth : int {case Low=1;case High=19;}
		function write_leaf<T>(T &$a,T &$b,T $v):void {return;}
		function push_leaf<T>(vector<T> &$v,T $next):void {$v->clear();}';
	$forward = $ops.'class MutableBox {public EvolvingWidth $x=EvolvingWidth::Low;public byte $guard=99;}
		function write_outer<T>(T &$a,T &$b,T $v):void {write_leaf<T>($b,$a,$v);}';
	$invoke = '$h=new MutableBox();$i EvolvingWidth=EvolvingWidth::Low;$j EvolvingWidth=EvolvingWidth::High;
		$v vector<EvolvingWidth> = [$i];write_outer<EvolvingWidth>($i,$h->x,$j);
		push_leaf<EvolvingWidth>($v,$j);echo enum_value($i);echo enum_value($h->x);'.$main;
	$changes[] = ['helper',$definition];
	$changes[] = ['ops',$forward];
	$changes[] = ['main',$invoke];
	foreach (['$a=$v;','$b=$v;','$a=$v;$b=$v;'] as $body) {
		$mutate = str_replace(['{return;}','$v->clear();'],['{'.$body.'}','$v[]=$next;'],$definition);
		$changes[] = ['helper',$mutate];
	}
	foreach ([-129,70000,1099511627776,19] as $high)
		$changes[] = ['helper',str_replace('High=19','High='.$high,$mutate)];
	$changes[] = ['helper',$definition];
	$changes[] = ['main',$main];
	$changes[] = ['ops',$ops];
	$changes[] = ['helper',$helper];

	// A table lookup needs only the canonical value. Writing also needs the retained slot.
	$definition = $helper.'function edit_table<V,K>(hash<V,K> &$h,K $k,V $next):V where K:HashKey {return $h[$k];}';
	$forward = $ops.'data struct Editable<A,B> where A:HashKey {
		public A $key; public B $flag;
		public function relay<C>(hash<C,A> &$h,C $next):C {return edit_table<C,A>($h,$this->key,$next);}
	}';
	$invoke = '$obj Editable<string,bool> = {key:"x",flag:true};$x uint32=4100000000;$y uint32=19;
		$tbl hash<uint32,string> = ["x"=>$x];echo $obj->relay<uint32>($tbl,$y);'.$main;
	$table_start = count($changes);
	$changes[] = ['helper',$definition];
	$changes[] = ['ops',$forward];
	$changes[] = ['main',$invoke];
	$changes[] = ['helper',str_replace('return $h[$k];','$h[$k]=$next;return $h[$k];',$definition)];
	$changes[] = ['helper',$definition];
	$changes[] = ['main',$main];
	$changes[] = ['ops',$ops];
	$changes[] = ['helper',$helper];

	// Move the same borrowed table between declaration positions and retarget the caller.
	$definition = 'function late_entry<T,K>(K $key,T $next,hash<T,K> &$h):T where K:HashKey {return $h[$key];}';
	$invoke = '$h hash<int32,int> = [];$x int32=-10;$h[4]=$x;echo (int)late_entry<int32,int>(4,$x,$h);'.$main;
	$changes[] = ['ops',$ops.$definition];
	$changes[] = ['main',$invoke];
	$changes[] = ['ops',$ops.str_replace('return $h[$key];','$h[$key]=$next;return $h[$key];',$definition)];
	$changes[] = ['main',$main];
	$changes[] = ['ops',$ops.str_replace('K $key,T $next,hash<T,K> &$h','hash<T,K> &$h,K $key,T $next',$definition)];
	$changes[] = ['main',str_replace('(4,$x,$h)','($h,4,$x)',$invoke)];
	$changes[] = ['main',$main];
	$changes[] = ['ops',$ops];
}
foreach ($changes as $i => [$path, $text]) {
	file_put_contents("$app/$path.phs", $text);
	touch("$app/$path.phs", time() + $i + 1);
	$before = $i ? $read("$root/resident") : [];
	$errors = [];
	foreach ([$project, $make("fresh$i")] as $compiler) {
		try {
			$compiler->run();
		} catch (diagnostic|diagnostic_group $error) {
			$errors[] = $error->getMessage();
		}
	}
	$files = $read("$root/resident");
	if ($methods && $i >= $table_start+2 && $i <= $table_start+4) {
		if (!preg_match('/scpp_g_Q_8_Editable_member_5_relay\(([^)]*d0[^)]*)\)/',implode("\n",$files),$signature)
			|| str_contains($signature[1],'entry_table0') !== ($i===$table_start+3))
			throw new RuntimeException("Unexpected transitive table slot $backend $policy $i");
	}
	if ($methods && $i >= 12) {
		// Header-only use, indexed helper, header-only again, then direct field indexing.
		if (!preg_match('/scpp_g_Q_6_Window_member_4_read\(([^)]*d0[^)]*)\)/',implode("\n",$files),$signature)
			|| str_contains($signature[1],'stride0') !== in_array($i,[13,14,16],true))
			throw new RuntimeException("Unexpected transitive stride $backend $policy $i");
	}
	if ($methods && $i >= 19 && $i <= 23 && str_contains(implode('', $files),'g_element_required') !== in_array($i,[20,21],true)) {
		throw new RuntimeException("Unexpected required delivery $backend $policy $i");
	}
	if ($i === 2 || $i === 21) {
		$expected = $i === 2 ? 'string' : 'Reference argument requires exact storage type EditBox';
		if (count($errors) !== 2 || $errors[0] !== $errors[1] || !str_contains($errors[0], $expected)
			|| $files !== $before) throw new RuntimeException("Unexpected diagnostic or publication $backend $policy");
	} elseif ($errors || !$files || $files !== $read("$root/fresh$i") || $project->run()['emitted_sources']
		|| str_contains(implode('', $files), $needle) !== ($i !== 5)) {
		throw new RuntimeException("Composition mismatch $backend $policy $i " . implode(' ', $errors));
	}
}
echo count($changes), " $backend $policy composition edits passed\n";
