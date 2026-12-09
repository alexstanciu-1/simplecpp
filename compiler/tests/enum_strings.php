<?php

declare(strict_types=1);
require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../05_backend/emit_cpp/program.php';
require_once __DIR__ . '/../host/compilation.php';

use scpp\compiler\{flavor, source_file, Source_Frontend, entry_target, Lowered_Cpp_Program, diagnostic, diagnostic_group,
	dependency_use, ast_enum_declaration, Incremental_Project, type_availability, Program_Preparation, Symbol_Publication};

function verify(bool $condition, string $message): void
{
	if (!$condition) {
		throw new RuntimeException($message);
	}
}

/** Require semantic diagnostics before native compilation. */
function rejects(Closure $action, string $message): void
{
	try {
		$action();
	}
	catch (diagnostic|diagnostic_group $error) {
		verify(str_contains($error->getMessage(), $message), $error->getMessage());
		return;
	}
	throw new RuntimeException('Expected diagnostic: ' . $message);
}

/** Read only emitted native artifacts for incremental/fresh equivalence. @return string[] */
function artifacts(string $directory): array /** array<string,string> */
{
	$files = [];
	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $item) {
		$path = $item->getPathname();
		if (in_array(pathinfo($path, PATHINFO_EXTENSION), ['cpp', 'hpp'], true)) {
			$files[substr($path, strlen($directory) + 1)] = file_get_contents($path);
		}
	}
	ksort($files);
	return $files;
}

/** Remove the isolated proof tree, including emitted bundles. */
function remove_tree(string $path): void
{
	foreach (new DirectoryIterator($path) as $item) {
		if (!$item->isDot()) {
			$item->isDir() ? remove_tree($item->getPathname()) : unlink($item->getPathname());
		}
	}
	rmdir($path);
}

/** Hold only a prepared file or a helper across replacement of the same nominal enum. */
function retained_lookup(dependency_use $operation): void
{
	$directory = sys_get_temp_dir() . '/scpp-enum-retirement-' . bin2hex(random_bytes(8));
	mkdir($directory);
	try {
		$source = static fn(string $case): string => 'enum Color:string {case ' . $case . '="' . $case . '";}'
			. ' $found = enum_try_from_value(Color::class, "Old"); return 0;';
		$path = $directory . '/main.phs';
		file_put_contents($directory . '/module.json', '{"entry":"main.phs","sources":["main.phs"]}');
		file_put_contents($path, $source('Old'));
		$target = new entry_target(31);
		$project = new Incremental_Project($directory, $directory . '/out', $target);
		$project->run();
		$file = $project->session()->entry->entry->ast;
		$ast = WeakReference::create(array_find($file->declaration_nodes, static fn($node) => $node instanceof ast_enum_declaration));
		$type = $ast->get()->definition;
		$helper = $type->helper_function($operation);
		verify($helper === $type->helper_function($operation), 'Live helper identity changed');
		$result = $helper->return_type_def();
		$nullable = $operation === dependency_use::enum_try_from_value;
		verify($result === ($nullable ? $type->nullable : $type), 'Incorrect initial helper result');
		$cpp = $result->cpp_type();
		$identity = WeakReference::create($type);
		$result_identity = WeakReference::create($result);
		$file_identity = WeakReference::create($file);
		unset($type, $result);
		file_put_contents($path, $source('Blue'));
		touch($path, time() + 2);
		$project->run();
		$current = array_find($project->session()->entry->entry->ast->declaration_nodes, static fn($node) => $node instanceof ast_enum_declaration)->definition;
		verify($current !== $identity->get(), 'Reparse reused old nominal identity');
		// Lower the case contract from the retained syntax after its body has been invalidated.
		$old_enum = array_find($file->declaration_nodes, static fn($node) => $node instanceof ast_enum_declaration);
		verify(array_keys($old_enum->cases) === ['Old'], 'Held file contains replacement cases');
		$literal = \scpp\compiler\lowered_constant::enum_case($old_enum->cases['Old']);
		verify($literal->value === 0 && $literal->backing_bytes === 'Old', 'Retired case contract changed');
		unset($old_enum, $file);
		gc_collect_cycles();
		verify($ast->get() === null && $file_identity->get() === null, 'Lookup helper pinned old syntax');
		verify($result_identity->get() === $helper->return_type_def() && $helper->return_type_def()->cpp_type() === $cpp,
			'Retained helper lost result identity or spelling');
		verify(($nullable ? $helper->return_type_def()->dispatch_label_type() : $helper->return_type_def()) === $identity->get(),
			'Retained helper lost its original enum');
		unset($helper);
		gc_collect_cycles();
		verify($result_identity->get() === null && $identity->get() === null, 'Retired types outlived their last owner');

		// The new file uses only try_from_value. Its checked helper has no call-site owner.
		$observed = WeakReference::create($current->from_value_function());
		verify($observed->get() === null, 'Unused checked helper was retained by its enum');
	} finally {
		remove_tree($directory);
	}
}

// Two independently prepared generations remain eligible for whole-file emission.
$frontend = new Source_Frontend();
$prepare_color = static fn(string $case) => $frontend->prepare(new source_file('colors',
	'enum Color:string {case ' . $case . '="v";} echo enum_name(Color::' . $case . ');return 0;', flavor::php),
	new entry_target(31));
$old = $prepare_color('Old');
$new = $prepare_color('Blue');
foreach ([[$new, 'Blue', 'Old'], [$old, 'Old', 'Blue']] as [$prepared, $own, $other]) {
	$output = Lowered_Cpp_Program::standalone($prepared);
	verify(str_contains($output, '"' . $own . '"') && !str_contains($output, '"' . $other . '"'), 'Whole-file cases changed');
}
$type = array_find($old->file->declaration_nodes, static fn($node) => $node instanceof ast_enum_declaration)->definition;
$carrier = $type->nullable;
$observer = WeakReference::create($carrier);
verify($carrier === $type->nullable, 'Live nullable identity changed');
unset($carrier);
verify($observer->get() === null, 'Enum retained an unused nullable');
$try = WeakReference::create($type->helper_function(dependency_use::enum_try_from_value));
verify($try->get() === null, 'Enum retained an unused nullable lookup helper');

retained_lookup(dependency_use::enum_try_from_value);
retained_lookup(dependency_use::enum_from_value);

$fixtures=[];
foreach([flavor::cpp, flavor::php, flavor::js] as $flavor) {
	$sep=$flavor===flavor::js?'.':'::';
	$enum=static function(string $value='"a\\0b"',string $name='Binary')use($flavor):string {
		return $flavor===flavor::php?'enum Kind:string {case Empty="";case '.$name.'='.$value.';case Zero="0";case Zeros="00";case Long="a long string that needs heap storage";}'
			:'enum Kind:string {Empty="",'.$name.'='.$value.',Zero="0",Zeros="00",Long="a long string that needs heap storage"}';
	};
	$prepare=static fn(string $source)=>(new Source_Frontend())->prepare(new source_file('string-enum',$source,$flavor),new entry_target(31));
	$body='';$expected='';
	foreach(['Empty'=>'','Binary'=>"a\0b",'Zero'=>'0','Zeros'=>'00','Long'=>'a long string that needs heap storage'] as $name=>$value) {
		$body.='echo enum_name(enum_from_value(Kind'.$sep.'class,enum_value(Kind'.$sep.$name.'))),":",enum_value(Kind'.$sep.$name.'),"|";';
		$expected.=$name.':'.$value.'|';
	}
	$start=hrtime(true);$cpp=Lowered_Cpp_Program::standalone($prepare($enum().$body.'return 8;'));
	$fixtures[$flavor->name]=['cpp'=>$cpp,'stdout_hex'=>bin2hex($expected),'compiler_ms'=>(hrtime(true)-$start)/1e6];

	$lookup = 'enum_try_from_value(Kind' . $sep . 'class,';
	$source = match ($flavor) {
		flavor::php => 'function input(string $v):string {echo "!";return $v;} $hit ?Kind=',
		flavor::cpp => 'string input(string v) {echo "!";return v;} ?Kind hit=',
		flavor::js => 'function input(v:string):string {echo "!";return v;} let hit:?Kind=',
	};
	$hit = $flavor === flavor::php ? '$hit' : 'hit';
	$source .= $lookup . 'input("00"));'
		. 'echo enum_name(' . $hit . ' ?? Kind' . $sep . 'Empty);'
		. 'if (' . $lookup . 'input("missing")) !== null) {return 3;}'
		. 'echo enum_name(enum_from_value(Kind' . $sep . 'class,"0"));return 8;';
	$cpp = Lowered_Cpp_Program::standalone($prepare($enum() . $source));
	$fixtures[$flavor->name . '_nullable'] = ['cpp' => $cpp, 'stdout_hex' => bin2hex('!Zeros!Zero')];
	rejects(fn() => $prepare($enum() . $lookup . '1);return 8;'), 'enum_try_from_value requires a string');
	$integers = $flavor === flavor::php ? 'enum Kind {case One=1;}' : 'enum Kind {One=1}';
	rejects(fn() => $prepare($integers . $lookup . '"1");return 8;'), 'enum_try_from_value requires a string-backed enum');
	$many = 'enum Kind:string {';
	for ($index = 0; $index < 257; $index++) {
		$many .= ($flavor === flavor::php ? 'case ' : '') . 'Case' . $index . '= "value' . $index . '"' . ($flavor === flavor::php ? ';' : ',');
	}
	$storage = match ($flavor) {
		flavor::php => 'struct EnumStorage {public Kind $kind = Kind::Case256;} $value EnumStorage; echo enum_name($value->kind);',
		flavor::cpp => 'struct EnumStorage {Kind kind = Kind::Case256;}; EnumStorage value; echo enum_name(value->kind);',
		flavor::js => 'struct EnumStorage {kind:Kind = Kind.Case256;} let value:EnumStorage; echo enum_name(value.kind);',
	};
	$wide = Lowered_Cpp_Program::standalone($prepare($many . '}' . $storage . 'return 8;'));
	$wide .= "\nstatic_assert(sizeof(scpp_scalar::r_EnumStorage::f_kind) == 2);\n";
	$fixtures[$flavor->name . '_wide_tags'] = ['cpp' => $wide, 'stdout_hex' => bin2hex('Case256')];
	foreach(['"a"','"A\\0b"','"missing"'] as $index=>$input) {
		$fixtures[$flavor->name.'_miss_'.$index]=['cpp'=>Lowered_Cpp_Program::standalone($prepare($enum().'enum_from_value(Kind'.$sep.'class,'.$input.');return 8;')),
			'stdout_hex'=>'','catch_runtime_error'=>'Invalid value for enum helper'];
	}
	rejects(fn()=>$prepare($enum('"0"').'return 8;'),'Duplicate enum value');
	rejects(fn()=>$prepare($enum('1').'return 8;'),'String-backed enum requires string literals');
	rejects(fn()=>$prepare(str_replace(':string',':int',$enum()).'return 8;'),'Integer-backed enum requires integer literals');
	foreach(['1','true','null'] as $input) rejects(fn()=>$prepare($enum().'enum_from_value(Kind'.$sep.'class,'.$input.');return 8;'),'enum_from_value requires a string');
	// Ordinary field/default/signature paths retain nominal enum identity, not backing strings.
	$record=match($flavor) {
		flavor::php=>'struct Box {public Kind $kind=Kind::Binary; public function __construct(Kind $v=Kind::Binary){$this->kind=$v;} public function get(Kind $fallback=Kind::Empty):Kind{return $this->kind;}} $b Box;echo enum_value($b->get());',
		flavor::cpp=>'struct Box {Kind kind=Kind::Binary; Box(Kind v=Kind::Binary){this->kind=v;} Kind get(Kind fallback=Kind::Empty){return this->kind;}}; Box b;echo enum_value(b->get());',
		flavor::js=>'struct Box {kind:Kind=Kind.Binary; constructor(v:Kind=Kind.Binary){this.kind=v;} get(fallback:Kind=Kind.Empty):Kind{return this.kind;}} let b:Box;echo enum_value(b.get());',
	};
	$fixtures[$flavor->name.'_fields']=['cpp'=>Lowered_Cpp_Program::standalone($prepare($enum().$record.'return 8;')),'stdout_hex'=>bin2hex("a\0b")];
	$directory=sys_get_temp_dir().'/scpp-string-enum-'.bin2hex(random_bytes(8));mkdir($directory);
	try {
		$main=$directory.'/main.'.$flavor->source_extension();$provider=$directory.'/kind.'.$flavor->source_extension();
		file_put_contents($directory.'/module.json',json_encode(['entry'=>basename($main),'sources'=>[basename($main),basename($provider)]]));
		file_put_contents($main,'echo enum_name(enum_from_value(Kind'.$sep.'class,enum_value(Kind'.$sep.'Binary))),":",'
			. 'enum_value(Kind'.$sep.'Binary),":",enum_name('.$lookup.'"a\\0b") ?? Kind'.$sep.'Empty);return 8;');
		$project=new Incremental_Project($directory,$directory.'/out',new entry_target(31));$stamp=time();$caller=null;
		foreach(['"a\\0b"','"é"',null,'"recovered"','"0"','"final"'] as $index=>$literal) {
			file_put_contents($provider,$literal===null?'':$enum($literal));touch($provider,++$stamp);
			$fresh=new Incremental_Project($directory,$directory.'/fresh',new entry_target(31));
			$error=$literal===null?'enum_from_value target must be an enum':($literal==='"0"'?'Duplicate enum value':null);
			if($error!==null) {
				rejects(fn()=>$project->run(),$error);rejects(fn()=>$project->run(),$error);rejects(fn()=>$fresh->run(),$error);continue;
			}
			$project->run();$fresh->run();$caller??=$project->session()->entry->entry->ast;
			verify($caller===$project->session()->entry->entry->ast,'Caller reparsed');
			$files=artifacts($directory.'/out');verify($files===artifacts($directory.'/fresh'),'Fresh differs');
			$payload=$index===0?"a\0b":substr($literal,1,-1);
			$fixtures[$flavor->name.'_edit_'.$index]=['files'=>$files,'stdout_hex'=>bin2hex('Binary:'.$payload.($index===0?':Binary':':Empty'))];
			verify($project->run()['preparation']['prepared']===0,'No-op prepares');
		}
	} finally {
		remove_tree($directory);
	}
}
if(isset($argv[1]))file_put_contents($argv[1],json_encode($fixtures,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT));
echo "String enums: exact bytes, fields/defaults and incremental/fresh recovery passed\n";
