<?php

declare(strict_types=1);
require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../05_backend/emit_cpp/program.php';
require_once __DIR__ . '/../host/compilation.php';
use scpp\compiler\{flavor, source_file, Source_Frontend, entry_target, ast_function_declaration, Cpp_Headers, Cpp_Emitter, Lowered_Cpp_Program, cpp_bundle_lowering, diagnostic, diagnostic_group, Incremental_Project};

function verify(bool $condition, string $message): void
{
	if (!$condition) throw new RuntimeException($message);
}

/** Require the expected frontend diagnostic or manifest validation error before native compilation. */
function rejects(Closure $action, string $message, bool $manifest = false): string
{
	try {
		$action();
	}
	catch (RuntimeException $error) {
		if (!$manifest && !($error instanceof diagnostic || $error instanceof diagnostic_group)) throw $error;
		verify(str_contains($error->getMessage(), $message), $error->getMessage());
		return $error->getMessage();
	}
	throw new RuntimeException('Missing diagnostic: ' . $message);
}

/** @return string[] Native artifacts only; ignore host metadata paths. */
function artifacts(string $directory): array /** array<string,string> */
{
	$files = [];
	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $item) {
		$path = $item->getPathname();
		if (in_array(pathinfo($path, PATHINFO_EXTENSION), ['hpp', 'cpp'], true)) $files[substr($path, strlen($directory) + 1)] = file_get_contents($path);
	}
	ksort($files);
	return $files;
}

/**
 * Additional artifacts for the outlined proof, built from the successful session's resolved result types.
 * @return array{headers:list<string>,files:object}
 */
function publish_task_payloads(Incremental_Project $project): array
{
	$session = $project->session();
	$publisher = new Cpp_Headers();
	$emitter = new Cpp_Emitter($publisher, $session->cpp_namespace);
	$headers = [];
	foreach ($session->files() as $file) {
		foreach ($file->declaration_nodes as $node) {
			if (!($node instanceof ast_function_declaration) || !$node->is_async) continue;
			$type = $node->return_type_def();
			$key = $type->concrete_identity();
			$headers[$key] ??= 'units/' . $publisher->publish_value_header($type, $emitter, $session->cpp_namespace);
		}
	}
	ksort($headers);
	return ['headers' => array_values($headers), 'files' => (object) $publisher->files()];
}

function remove_tree(string $path): void
{
	foreach (new DirectoryIterator($path) as $item) {
		if (!$item->isDot()) $item->isDir() ? remove_tree($item->getPathname()) : unlink($item->getPathname());
	}
	rmdir($path);
}

$legacy = in_array('--legacy-cpp', $argv, true);
$backend = $legacy ? cpp_bundle_lowering::current : cpp_bundle_lowering::lowered_ir;
$fixtures = [];
foreach ([flavor::cpp, flavor::php, flavor::js] as $flavor) {
	$signature = static fn(string $name): string => $flavor === flavor::cpp ? "int $name()" : "function $name(): int";
	$failure = $flavor === flavor::cpp ? 'class Failure : Exception {};' : 'class Failure extends Exception {}';
	$local = match ($flavor) {
		flavor::php => '$value = await read_value();return $value;',
		flavor::cpp => 'int value = await read_value();return value;',
		flavor::js => 'let value:int = await read_value();return value;',
	};
	$child = 'async ' . $signature('read_value') . '{await async_sleep_ms(1);return 4294967297;}';
	$parent = 'async ' . $signature('report') . '{return await read_value();}';
	$main = 'echo "before:", await report(), ":after";return 8;';
	$prepare = static fn(string $source) => (new Source_Frontend())->prepare(new source_file('async', $source, $flavor), new entry_target(31));
	rejects(fn() => $prepare($child . 'read_value();return 8;'), 'Async call requires await');
	rejects(fn() => $prepare('await async_sleep_ms(1);return 8;'), 'requires an async function');
	rejects(fn() => $prepare(str_replace('async_sleep_ms(1)', 'async_sleep_ms("bad")', $child) . 'return 8;'), 'int64 milliseconds');
	$prepare(str_replace('int', 'float', $child) . 'return 8;');

	$prepare($child . 'if (false && await read_value()) {return 1;}return 0;');
	$prepare($child . 'async ' . $signature('nested') . '{return 1 + await read_value();}return 0;');

	$prepare($child . 'await read_value();return 0;');
	$prepare($child . 'if (await read_value()) {return 1;}return 0;');

	$catch = static fn(string $type): string => 'catch (' . match ($flavor) {
		flavor::php => $type . ' $e', flavor::cpp => $type . ' e', flavor::js => 'e:' . $type,
	} . ')';
	$protected = 'try {return await read_value();}';
	$fallback = $protected . $catch('Failure') . '{return 7;}';
	foreach (['return await read_value();', 'await async_sleep_ms(1);return 0;'] as $handler) {
		$prepare($failure . $child . 'async ' . $signature('report') . '{' . $protected
			. $catch('Failure') . '{' . $handler . '}}return 0;');
	}
	$prepare($child . 'async ' . $signature('report') . '{' . $protected . 'finally {echo 1;}}return 0;');

	$directory = sys_get_temp_dir() . '/scpp-async-' . bin2hex(random_bytes(8)); mkdir($directory);
	try {
		$paths = array_map(fn($name) => $name . '.' . $flavor->source_extension(), ['main', 'parent', 'child']);
		file_put_contents("$directory/module.json", json_encode(['entry' => $paths[0], 'sources' => $paths]));
		file_put_contents("$directory/$paths[0]", $main);
		file_put_contents("$directory/$paths[1]", $parent);
		$target = new entry_target(31);
		$project = new Incremental_Project($directory, "$directory/out", $target, lowering: $backend);
		$caller = null;
		$steps = [
			[$child, null],
			[str_replace('4294967297', '4294967299', $child), null],
			[$signature('read_value') . '{return 9;}', 'Await requires an async function'],
			['', 'Unknown'],
			[$child, null],
			[$child, null],
			[$failure . 'async ' . $signature('read_value') . '{throw new Failure();}', null],
		];
		$throwing = $steps[6][0];
		$loud = str_replace('return 4294967297;', 'echo "R";return 4294967297;', $child);
		$conditions = 'if (false && await read_value()) {return 90;}if (true || await read_value()) {echo "S";}';
		$taken = 'if (true && await read_value()) {echo "A";}if (false || await read_value()) {echo "B";}return 7;';
		$initial = match ($flavor) {
			flavor::php => '$n int = 9;', flavor::cpp => 'int n = 9;', flavor::js => 'let n:int = 9;',
		};
		$name = $flavor === flavor::php ? '$n' : 'n';
		$ordinary = $initial . 'await read_value();echo "D";if (await read_value()) {'
			. $name . ' = await read_value();}return ' . $name . ';';
		$types = $failure . str_replace('Failure', 'OtherFailure', $failure);
		$delayed = $types . str_replace('return 4294967297;', 'echo "T";throw new Failure();', $child);
		$resume = 'async ' . $signature('recover') . '{await async_sleep_ms(1);return 11;}';
		$short = [
			// Parent body, child, diagnostic, stdout after the caller's prefix, exception, rebuilt objects.
			[$conditions . 'return 7;', $throwing, null, 'S7:after', false, 1],
			[$conditions . $taken, $loud, null, 'SRARB7:after', false, 2],
			[$conditions . $taken, $signature('read_value') . '{return 9;}', 'Await requires an async function', '', false, 0],
			[$conditions . $taken, $child, null, 'SAB7:after', false, 1],
			[$conditions . $taken, $throwing, null, 'S', true, 1],
			['if (false || await read_value()) {return 99;}return 0;', $throwing, null, '', true, 1],
			[$conditions . $taken, str_replace('4294967297', '0', $loud), null, 'SRR7:after', false, 2],
			[$ordinary, $child, null, 'D4294967297:after', false, 2],
			[$ordinary, str_replace('4294967297', '0', $loud), null, 'RDR9:after', false, 1],
			[$ordinary, $throwing, null, '', true, 1],
			[$ordinary, $signature('read_value') . '{return 1;}', 'Await requires an async function', '', false, 0],
			[$ordinary, $loud, null, 'RDRR4294967297:after', false, 1],
			['return await read_value();', $types . $child, null, '4294967297:after', false, 2],
			[$fallback, $types . $child, null, '4294967297:after', false, 2],
			[$fallback, $delayed, null, 'T7:after', false, 1],
			[str_replace($catch('Failure'), $catch('OtherFailure'), $fallback), $delayed, null, 'T', true, 2],
			[$protected . $catch('Failure') . '{echo "R";throw;}', $delayed, null, 'TR', true, 2],
			[$protected . $catch('Failure') . '{echo "C";}return await recover();', $delayed . $resume, null, 'TC11:after', false, 2],
			[str_replace($catch('Failure'), $catch('MissingFailure'), $fallback), $delayed, 'Throw and catch require', '', false, 0],
			[$fallback, $delayed, null, 'T7:after', false, 2],
		];
		foreach ($short as $case) $steps[] = [$case[1], $case[2]];
		foreach ($steps as $i => [$source, $error]) {
			$case = $short[$i - 7] ?? null;
			if ($case !== null) {
				$body = 'async ' . $signature('report') . '{' . $case[0] . '}';
				if (file_get_contents("$directory/$paths[1]") !== $body) {
					file_put_contents("$directory/$paths[1]", $body);
					touch("$directory/$paths[1]", time() + $i);
				}
			}
			if ($i === 5) {
				file_put_contents("$directory/$paths[1]", 'async ' . $signature('report') . '{' . $local . '}');
				touch("$directory/$paths[1]", time() + $i);
			}
			file_put_contents("$directory/$paths[2]", $source); touch("$directory/$paths[2]", time() + $i);
			$fresh = new Incremental_Project($directory, "$directory/fresh", $target, lowering: $backend);
			if ($error !== null) {
				rejects(fn() => $project->run(), $error);
				rejects(fn() => $project->run(), $error);
				rejects(fn() => $fresh->run(), $error);
				continue;
			}
			$start = hrtime(true);
			$project->run();
			$elapsed = (hrtime(true) - $start) / 1e6;
			$fresh->run();
			$caller ??= $project->session()->entry->entry->ast;
			verify($caller === $project->session()->entry->entry->ast, 'Entry reparsed');
			$files = artifacts("$directory/out");
			$fresh_files = artifacts("$directory/fresh");
			verify($files === $fresh_files, 'Fresh build differs');
			foreach ($files as $path => $text) {
				verify(!preg_match($legacy ? '/\btemplate\s*<|async_core\.hpp/' : '/async_core\.hpp/', $text), 'Unexpected template or scheduler include');
				verify(!str_contains($text, '::scpp::async::wait_for('), 'Blocking call used a retired runtime bridge');
			}
			verify($project->run()['preparation']['prepared'] === 0, 'No-op prepared bodies');
			$fixtures[$flavor->name . '_' . $i] = ['files' => $files, 'fresh_files' => $fresh_files, 'compiler_ms' => $elapsed,
				'objects' => $case[5] ?? ($i === 0 ? 4 : 1),
				'exit' => ($case[4] ?? ($i === 6)) ? 1 : 8, 'stderr' => ($case[4] ?? ($i === 6)) ? "Exception\n" : '',
				'stdout_hex' => bin2hex('before:' . ($case[3] ?? ($i === 6 ? '' : ($i === 1 ? '4294967299' : '4294967297') . ':after')))];
		}
		// Independent parameter project. Keep each successful generation for native/fresh execution.
		$parameter = static fn(string $n, string $type = 'int'): string => match ($flavor) {
			flavor::php => $type . ' $' . $n, flavor::js => $n . ':' . $type, flavor::cpp => $type . ' ' . $n,
		};
		$v = static fn(string $n): string => ($flavor === flavor::php ? '$' : '') . $n;
		$fn = static fn(string $n, array $params): string => str_replace('()', '(' . implode(',', array_map($parameter, $params)) . ')', $signature($n));
		$sum = 'async ' . $fn('sum', ['x','y']) . '{await async_sleep_ms(1);return ' . $v('x') . '+' . $v('y') . ';}';
		$mark = $fn('mark', ['x']) . '{echo "M";return ' . $v('x') . ';}';
		$args = 'mark(' . $v('v') . '),mark(true)';
		$report = $mark . 'async ' . $fn('report', ['v']) . '{if (false && await sum(' . $args . ')) {return 0;}return await sum(' . $args . ');}';
		$entry = 'echo await report(4294967297);return 8;';
		$n = $v('n');
		$loop_report = $mark . 'async ' . $fn('report', ['v']) . '{' . str_replace('9;', '0;', $initial)
			. 'while (' . $n . '<2 && await sum(1,0)) {mark(' . $n . ');' . $n . '++;}'
			. 'do {await sum(1,0);' . $n . '+=1;} while (await sum(0,0));'
			. 'for (; ' . $n . '<6 && await sum(1,0);' . $n . '++) {'
			. 'if (' . $n . '==3) {continue;}if (' . $n . '==5) {break;}await sum(1,0);mark(' . $n . ');}'
			. 'return ' . $v('v') . '+' . $n . ';}';
		$extra = str_replace($parameter('y') . ')', $parameter('y') . ',' . $parameter('z') . ')', $sum);
		$fixed = str_replace($args, $args . ',0', $report);
		$never = 'async ' . $signature('forever') . '{for (;;) {}}';
		$infinite = $prepare($never . 'return 0;');
		$native = $legacy ? (new Cpp_Emitter())->emit($infinite) : Lowered_Cpp_Program::standalone($infinite);
		verify(str_contains($native, $legacy ? 'co_return' : 'fn_forever('), 'Infinite async body must still publish its callable');
		$reference = match ($flavor) {
			flavor::php => 'int &$x', flavor::cpp => 'int &x', flavor::js => '&x:int',
		};
		rejects(fn() => $prepare('async ' . str_replace('()', '(' . $reference . ')', $signature('bad')) . '{return 1;}return 0;'), 'Async parameters require');
		$default_sig = $fn('read_value', ['x','y']);
		$defaults = static fn(string $x, string $y): string => str_replace(
			[$parameter('x'), $parameter('y')], [$parameter('x') . $x, $parameter('y') . $y], $default_sig);
		$body = '{await async_sleep_ms(1);return ' . $v('x') . '+' . $v('y') . ';}';
		$reader = static fn(string $x): string => 'async ' . $defaults($x, '=false') . $body;
		$default_report = 'async ' . $signature('report') . '{echo await read_value(42), ",";return await read_value();}';
		$default_entry = 'echo await read_value(), ",", await read_value(42), ",", await report();return 8;';
		rejects(fn() => $prepare('async ' . $defaults('=7', '') . $body . 'return 0;'), 'Required parameter follows optional parameter');
		$bytes = "abcdefghijklmnopqrstuvwxyz\0XYZ";
		$literal = '"abcdefghijklmnopqrstuvwxyz\0XYZ"';
		$text = $v('text');
		$declare_text = match ($flavor) {
			flavor::php => "$text string", flavor::cpp => "string $text", flavor::js => "let $text:string",
		};
		$owned_params = implode(',', [$parameter('text', 'string') . '=' . $literal, $parameter('enabled', 'bool') . '=true',
			$parameter('marker', 'uint8') . '=65', $parameter('scale', 'float64') . '=2.5']);
		$owned_child = $failure . 'async ' . str_replace('()', '(' . $owned_params . ')', $signature('read_value'))
			. '{await async_sleep_ms(1);echo ' . $text . ';if (' . $v('enabled') . ' && '
			. $v('scale') . '>2.0) {' . $text . '="modified";return ' . $v('marker') . ';}throw new Failure();}';
		$owned_parent = 'async ' . str_replace('()', '(' . $parameter('text', 'string') . ')', $signature('report'))
			. '{try {return await read_value(' . $text . ',false,66,3.0);}' . $catch('Failure') . '{echo ' . $text . ';return 7;}}';
		$owned_entry = $declare_text . '=' . $literal . ';echo await read_value(' . $text . '),await report(' . $text . '),' . $text . ';'
			. 'try {echo await read_value(' . $text . ',false);}' . $catch('Failure') . '{echo "caught";}echo await read_value();return 8;';
		$owned_output = $bytes . '65' . $bytes . $bytes . '7' . $bytes . $bytes . 'caught' . $bytes . '65';
		$void_sig = static fn(string $sig): string => $flavor === flavor::cpp ? preg_replace('/^int /', 'void ', $sig) : str_replace('): int', '): void', $sig);
		$notify_sig = $fn('notify', ['x']);
		$notify_body = '{await async_sleep_ms(1);echo ' . $v('x') . ';';
		$notify = 'async ' . $void_sig($notify_sig) . $notify_body . 'if (' . $v('x') . ') {return;}}';
		$int_notify = 'async ' . $notify_sig . $notify_body . 'return 3;}';
		$relay = 'async ' . $void_sig($signature('relay')) . '{await notify(1);}';
		rejects(fn() => $prepare('async ' . $void_sig($signature('invalid')) . '{return 1;}return 0;'), 'Void function cannot return a value');
		$discard = 'await relay();await notify(0);return 8;';
		$consume = 'await relay();echo await notify(0);return 8;';
		$bool_sig = static fn(string $sig): string => str_replace('void', 'bool', $void_sig($sig));
		$bool_child = 'async ' . $bool_sig($notify_sig) . '{await async_sleep_ms(1);return ' . $v('x') . '>0;}';
		$bool_parent = 'async ' . $bool_sig($signature('relay')) . '{return await notify(1);}';
		$bool_entry = match ($flavor) {
			flavor::php => '$ok bool', flavor::cpp => 'bool ok', flavor::js => 'let ok:bool',
		} . '=await relay();if (' . $v('ok') . ') {echo "T";}await notify(0);return 8;';
		$decl = static fn(string $type, string $name, string $init): string => match ($flavor) {
			flavor::php => '$' . "$name $type = $init;", flavor::cpp => "$type $name=$init;", flavor::js => "let $name:$type = $init;",
		};
		$results_child = $results_parent = $results_entry = '';
		$samples = [
			['string', $literal, ''], ['vector<int>', '[31]', '[0]'], ['hash<int,int>', '[4 => 32]', '[4]'],
			['nullable<int>', '33', ''], ['mixed', '34', '[0]'], ['dynamic', '35', '[0]'],
		];
		foreach ($samples as $k => [$type, $init, $index]) {
			$sig = static fn(string $name): string => $flavor === flavor::cpp ? "$type $name()" : "function $name(): $type";
			$boxed = in_array($type, ['mixed', 'dynamic'], true);
			if ($boxed) {
				$results_child .= $sig("make$k") . '{' . $decl($type, 'item', '[]') . $v('item') . "[0]=$init;return " . $v('item') . ';}';
				$init = "make$k()";
			}
			$results_child .= 'async ' . $sig("leaf$k") . '{' . $decl($type, 'item', $init)
				. 'await async_sleep_ms(1);return ' . $v('item') . ';}';
			$results_parent .= 'async ' . $sig("relay$k") . "{return await leaf$k();}";
			$results_entry .= $decl($type, "value$k", "await relay$k()") . 'echo '
				. ($boxed ? '(int)' : '') . ($k === 3 ? '(' : '') . $v("value$k") . $index . ($k === 3 ? ' ?? 0)' : '') . ';';
			if ($boxed) {
				$results_entry .= $decl($type, "copy$k", $v("value$k")) . $v("copy$k") . '[0]=9;echo (int)' . $v("value$k") . '[0];';
			}
		}
		$results_entry .= 'return 8;';
		$results_output = $bytes . '3132333434359';
		$enum_decl = $flavor === flavor::php ? 'enum TokenKind {case Word=7;}' : 'enum TokenKind {Word=7,}';
		$enum_case = $flavor === flavor::js ? 'TokenKind.Word' : 'TokenKind::Word';
		$enum_sig = static fn(string $name): string => $flavor === flavor::cpp
			? "async TokenKind $name()" : "async function $name():TokenKind";
		$enum_child = $enum_decl . $enum_sig('read_kind') . "{await async_sleep_ms(1);return $enum_case;}";
		$enum_parent = $enum_sig('relay') . '{return await read_kind();}';
		$enum_entry = $decl('TokenKind', 'kind', 'await relay()') . 'echo enum_value(' . $v('kind') . ');return 8;';
		$second_child = str_replace(['TokenKind', 'read_kind'], ['OtherKind', 'read_other'], $enum_child);
		$second_parent = str_replace(['TokenKind', 'relay', 'read_kind'], ['OtherKind', 'relay_other', 'read_other'], $enum_parent);
		$two_entries = str_replace('return 8;', '', $enum_entry)
			. str_replace(['TokenKind', 'relay()', $v('kind')], ['OtherKind', 'relay_other()', $v('other')], $enum_entry);

		[$point, $guard, $make, $relay_point, $access, $empty_point, $empty_guard] = match ($flavor) {
			flavor::php => ['struct Point {public int $x;public string $label;}', 'struct Guard {public function __destruct(){echo "D";}}',
				'async function makePoint(bool $fail):Point', 'async function relayPoint(bool $fail):Point', '->', '$p Point;', '$g Guard;'],
			flavor::cpp => ['struct Point {int x;string label;};', 'struct Guard {public: ~Guard(){echo "D";}};',
				'async Point makePoint(bool fail)', 'async Point relayPoint(bool fail)', '->', 'Point p;', 'Guard g;'],
			flavor::js => ['struct Point {x:int;label:string;}', 'struct Guard {public destructor(){echo "D";}}',
				'async function makePoint(fail:bool):Point', 'async function relayPoint(fail:bool):Point', '.', 'let p:Point;', 'let g:Guard;'],
		};
		$z = match ($flavor) {
			flavor::php => 'public float $z;', flavor::cpp => 'float z;', flavor::js => 'z:float;',
		};
		$ctor = match ($flavor) {
			flavor::php => 'public function __construct(){}', flavor::cpp => 'Point(){}', flavor::js => 'constructor(){}',
		};
		$label = 'heap-backed Point label across await';
		$p = $v('p') . $access;
		$q = $v('q') . $access;
		$point_factory = $flavor === flavor::cpp ? 'Point buildPoint()' : 'function buildPoint():Point';
		$point_child = $failure . $point . $guard . $point_factory . '{' . $empty_point . $p . 'x=7;' . $p . 'label="' . $label . '";return ' . $v('p') . ';}'
			. $make . '{' . $empty_guard . $decl('Point', 'p', 'buildPoint()') . 'await async_sleep_ms(1);if (' . $v('fail') . ') {throw new Failure();}return ' . $v('p') . ';}';
		$point_parent = $relay_point . '{return await makePoint(' . $v('fail') . ');}';
		$point_entry = $decl('Point', 'p', 'await relayPoint(false)') . $decl('Point', 'q', $v('p'))
			. $q . 'x=9;' . $q . 'label[0]=88;echo ' . $p . 'x,' . $q . 'x,(int)' . $p . 'label[0],(int)' . $q . 'label[0];'
			. 'try {await relayPoint(true);}' . $catch('Failure') . '{echo "caught";}return 8;';
		$typed_fn = static fn(string $name, string $type, bool $flag = false): string => match ($flavor) {
			flavor::php => 'function ' . $name . '(' . ($flag ? 'bool $fail' : '') . '):' . $type,
			flavor::cpp => $type . ' ' . $name . '(' . ($flag ? 'bool fail' : '') . ')',
			flavor::js => 'function ' . $name . '(' . ($flag ? 'fail:bool' : '') . '):' . $type,
		};
		// Both bridges take the same owned arguments. Only the callee mutates its Point copy.
		$arg_list = implode(',', [$parameter('p', 'Point'), $parameter('kind', 'TokenKind'), $parameter('fail', 'bool')]);
		$arg_signature = static fn(string $name): string => 'async ' . str_replace('()', '(' . $arg_list . ')', $typed_fn($name, 'int'));
		$arg_leaf = $failure . $guard . $point . $enum_decl . $arg_signature('mutatePoint') . '{' . $empty_guard
			. 'await async_sleep_ms(1);' . $p . 'x=9;' . $p . 'label="X heap-backed string owned by the frame";if (' . $v('fail') . ') {throw new Failure();}'
			. 'return ' . $p . 'x+(int)' . $p . 'label[0]+enum_value(' . $v('kind') . ');}';
		$arg_relay = $arg_signature('forwardPoint') . '{return await mutatePoint(' . $v('p') . ',' . $v('kind') . ',' . $v('fail') . ');}';
		$arg_entry = $empty_point . $p . 'x=7;' . $p . 'label="' . $label . '";';
		foreach (['mutatePoint', 'forwardPoint'] as $name) {
			$call = $name . '(' . $v('p') . ',' . $enum_case . ',';
			$arg_entry .= 'echo await ' . $call . 'false);try {await ' . $call . 'true);}' . $catch('Failure') . '{echo "C";}'
				. 'echo ' . $p . 'x,(int)' . $p . 'label[0];';
		}
		$arg_entry .= 'return 8;';
		// The same Point with a required constructor can be an owned parameter and an async result.
		[$required_ctor, $constructed_point] = match ($flavor) {
			flavor::php => ['public function __construct(int $n) {$this->x=$n;}', '$p Point(7);'],
			flavor::cpp => ['Point(int n) {this->x=n;}', 'Point p(7);'],
			flavor::js => ['constructor(n:int) {this.x=n;}', 'let p:Point(7);'],
		};
		$constructed_decl = str_replace('{', '{' . $required_ctor, $point);
		$arg_output = 'D104DC7104D104DC7104';
		$families = [];
		foreach (['points' => 'vector<Point>', 'owner' => 'shared<Point>'] as $name => $type) {
			$factory = $name === 'points'
				? $decl($type, 'item', '[buildPoint()]')
				: $decl($type, 'item', 'new Point()') . $v('item') . $access . 'x=7;';
			$leaf = $typed_fn('build_' . $name, $type) . '{' . $factory . 'return ' . $v('item') . ';}'
				. 'async ' . $typed_fn('leaf_' . $name, $type, true) . '{' . $decl($type, 'item', 'build_' . $name . '()')
				. 'await async_sleep_ms(1);if (' . $v('fail') . ') {throw new Failure();}return ' . $v('item') . ';}';
			$relay_source = 'async ' . $typed_fn('get_' . $name, $type, true) . '{return await leaf_' . $name . '(' . $v('fail') . ');}';
			$families[$name] = [$leaf, $relay_source];
		}
		[$vector_leaf, $vector_relay] = $families['points'];
		[$owner_leaf, $owner_relay] = $families['owner'];
		$owner_leaf .= 'async ' . $typed_fn('emptyOwner', 'shared<Point>') . '{return null;}';
		$vec_checks = $decl('vector<Point>', 'items', 'await get_points(false)') . $decl('vector<Point>', 'dup', $v('items'))
			. $decl('Point', 'replacement', 'buildPoint()') . $v('replacement') . $access . 'x=42;'
			. $v('dup') . '[0]=' . $v('replacement') . ';' . $decl('Point', 'a', $v('items') . '[0]')
			. $decl('Point', 'b', $v('dup') . '[0]') . $v('dup') . $access . 'clear();'
			. 'echo ' . $v('a') . $access . 'x,":",' . $v('b') . $access . 'x,":",count(' . $v('items') . ');'
			. 'try {await get_points(true);}' . $catch('Failure') . '{echo "V";}';
		$owner_checks = $decl('shared<Point>', 'first', 'await get_owner(false)') . $decl('shared<Point>', 'alias', $v('first'))
			. $decl('weak<Point>', 'watch', 'weak(' . $v('first') . ')') . $v('alias') . $access . 'x=19;'
			. 'if (' . $v('alias') . ' === ' . $v('first') . ') {echo ' . $v('first') . $access . 'x;}'
			. $v('first') . '=null;if (lock(' . $v('watch') . ') !== null) {echo "L";}'
			. $v('alias') . '=null;if (lock(' . $v('watch') . ') === null) {echo "X";}'
			. $decl('shared<Point>', 'empty_result', 'await emptyOwner()') . 'if (' . $v('empty_result') . ' === null) {echo "E";}'
			. 'try {await get_owner(true);}' . $catch('Failure') . '{echo "S";}';
		$common = $failure . $point . $point_factory . '{' . $empty_point . $p . 'x=7;return ' . $v('p') . ';}';
		$both = $vector_relay . $owner_relay;
		$all_leaf = $common . $vector_leaf . $owner_leaf;
		$checks = $vec_checks . $owner_checks . 'return 8;';
		$three_parent = $both . 'async ' . $typed_fn('get_value', 'Point') . '{return await leaf_value();}';
		$three_leaf = $all_leaf . 'async ' . $typed_fn('leaf_value', 'Point') . '{return buildPoint();}';
		$three_entry = $decl('Point', 'value_result', 'await get_value()') . 'echo ' . $v('value_result') . $access . 'x;' . $checks;
		// A self link supplies the external strong owner until the live-result caller releases it.
		$link = match ($flavor) {
			flavor::php => 'public shared<Guard> $keep;', flavor::cpp => 'public: shared<Guard> keep;', flavor::js => 'keep:shared<Guard>;',
		};
		$tracked = preg_replace('/\{/', '{' . $link, $guard, 1);
		$observer = 'weak<Guard>';
		$strong = 'shared<Guard>';
		$keep = $p . 'keep';
		$watch = $v('watch');
		$pin = match ($flavor) {
			flavor::php => 'function pin(shared<Guard> $p):void', flavor::cpp => 'void pin(shared<Guard> p)', flavor::js => 'function pin(p:shared<Guard>):void',
		};
		$weak_leaf = $tracked . $pin . '{' . $keep . '=' . $v('p') . ';}' . 'async ' . $typed_fn('observe', $observer, true) . '{'
			. $decl($strong, 'p', 'new Guard()') . $decl($observer, 'watch', 'weak(' . $v('p') . ')')
			. 'if (lock(' . $watch . ') === ' . $v('p') . ') {echo "L";}await async_sleep_ms(1);'
			. 'if (' . $v('fail') . ') {' . $v('p') . '=null;echo "X";}else {pin(' . $v('p') . ');}return ' . $watch . ';}';
		$weak_empty = 'async ' . $typed_fn('emptyWatch', $observer) . '{' . $decl($strong, 'p', 'null') . 'return weak(' . $v('p') . ');}';
		$weak_parent = 'async ' . $typed_fn('relayWatch', $observer, true) . '{return await observe(' . $v('fail') . ');}';
		$weak_entry = $decl($observer, 'watch', 'await relayWatch(false)') . $decl($strong, 'p', 'lock(' . $watch . ')')
			. 'if (' . $v('p') . ' === ' . $keep . ') {echo "I";}' . $keep . '=null;' . $v('p') . '=null;'
			. $decl($observer, 'expired', 'await relayWatch(true)') . $decl($observer, 'emptyWatchResult', 'await emptyWatch()');
		foreach (['expired','emptyWatchResult'] as $name) {
			$weak_entry .= 'if (lock(' . $v($name) . ') === null) {echo "N";}if (' . $v($name) . $access . 'is_empty()) {echo "E";}';
		}
		$weak_entry .= 'return 8;';
		$hash = 'hash<Point,string>';
		$hash_leaf = $common . 'async ' . $typed_fn('buildTable', $hash) . '{'
			. $decl($hash, 'table', '["key" => buildPoint()]') . 'await async_sleep_ms(1);return ' . $v('table') . ';}';
		$hash_parent = 'async ' . $typed_fn('getTable', $hash) . '{return await buildTable();}';
		$hash_entry = $decl($hash, 'original', 'await getTable()') . $decl($hash, 'copy', $v('original'))
			. $decl('Point', 'p', $v('copy') . '["key"]') . $p . 'x=42;' . $v('copy') . '["key"]=' . $v('p') . ';'
			. $decl('Point', 'a', $v('original') . '["key"]') . $decl('Point', 'b', $v('copy') . '["key"]')
			. 'echo ' . $v('a') . $access . 'x,":",' . $v('b') . $access . 'x;return 8;';
		$edited_hash = str_replace([$point, 'x=7;'], [str_replace('{', '{' . $z, $point), 'x=8;'], $hash_leaf);
		$point_leaf_only = 'async ' . $typed_fn('leafPoint', 'Point') . '{await async_sleep_ms(1);return buildPoint();}';
		$point_relay_only = 'async ' . $typed_fn('readPoint', 'Point') . '{return await leafPoint();}';
		$point_read = $decl('Point', 'valueResult', 'await readPoint()') . 'echo ' . $v('valueResult') . $access . 'x;';
		$combined_relay = $point_relay_only . $hash_parent;
		$group_child = $group_parent = $group_entry = $group_output = '';
		// Each public result crosses both a suspending call and a blocking call.
		$cases = [
			['null', 'null', '1'], ['byte', '255', '255'], ['float', '2.5', '2'],
			['int8', '-8', '-8'], ['int16', '-16', '-16'], ['int32', '-32', '-32'],
			['uint16', '65535', '65535'], ['uint32', '4294967295', '4294967295'],
		];
		foreach (['nullable', 'result', 'result_or_false', 'result_or_bool'] as $family) {
			foreach (['bool' => 'false', 'int' => '21', 'string' => '"text"', 'vector<string>' => $v('items')] as $payload => $init) {
				if ($family === 'nullable' && $payload === 'int') continue; // Already published.
				$cases[] = ["$family<$payload>", $init, '1'];
			}
		}
		$cases[] = ['result_or_false<bool>', 'false_sentinel', '0'];
		foreach ($cases as $k => [$type, $init, $expected]) {
			$is_carrier = str_contains($type, '<');
			$is_vector = str_contains($type, 'vector<');
			$leaf = "produce$k";
			$relay_name = "forward$k";
			$item = $v("received$k");
			$group_child .= 'async ' . $typed_fn($leaf, $type) . '{' . ($is_vector ? $decl('vector<string>', 'items', '["first"]') : '')
				. $decl($type, 'item', $init) . 'await async_sleep_ms(1);return ' . $v('item') . ';}';
			$group_parent .= 'async ' . $typed_fn($relay_name, $type) . "{return await $leaf();}";
			$group_entry .= $decl($type, "received$k", "await $relay_name()") . 'echo '
				. ($is_carrier ? "(int)isset($item)" : ($type === 'null' ? "(int)($item === null)" : "(int)$item")) . ',"|";';
			$group_output .= $expected . '|';
			if ($is_vector && str_starts_with($type, 'nullable')) {
				$group_entry .= $decl('vector<string>', 'copy', $item) . $v('copy') . '[0]="edited";'
					. $decl('vector<string>', 'original', $item) . 'echo ' . $v('original') . '[0];';
				$group_output .= 'first';
			}
		}
		$group_entry .= 'return 8;';
		$byte_child = 'async ' . $typed_fn('sample', 'byte') . '{await async_sleep_ms(1);return 17;}';
		$byte_parent = 'async ' . $typed_fn('relaySample', 'uint8') . '{return await sample();}';
		$byte_entry = $decl('int', 'answer', 'await relaySample()') . 'echo ' . $v('answer') . ';return 8;';
		$float_child = 'async ' . $typed_fn('sample', 'float') . '{await async_sleep_ms(1);return 18.5;}';
		$float_parent = 'async ' . $typed_fn('relaySample', 'float64') . '{return await sample();}';

		$collection_parameters = implode(',', [$parameter('items','vector<Point>'), $parameter('map',$hash),
			$parameter('numbers','vector<int>'), $parameter('first','shared<Point>'), $parameter('watch','weak<Point>')]);
		$collection_sig = static fn(string $name): string => 'async ' . str_replace('()', '(' . $collection_parameters . ')', $signature($name));
		$collection_args = implode(',', array_map($v, ['items','map','numbers','first','watch']));
		$collection_child = $common . $collection_sig('consumeValues') . '{await async_sleep_ms(1);'
			. 'if (lock(' . $v('watch') . ') !== ' . $v('first') . ') {return 0;}'
			. $v('first') . $access . 'x=9;return count(' . $v('items') . ')+count(' . $v('map') . ')+count(' . $v('numbers') . ');}';
		$collection_parent = $collection_sig('passValues') . '{return await consumeValues(' . $collection_args . ');}';
		$collection_entry = $decl('vector<Point>','items','[buildPoint()]') . $decl($hash,'map','["k" => buildPoint()]')
			. $decl('vector<int>','numbers','[7,8]') . $decl('shared<Point>','first','new Point()')
			. $decl('weak<Point>','watch','weak(' . $v('first') . ')') . 'echo await passValues(' . $collection_args . '),'
			. $v('first') . $access . 'x;return 8;';
		$nested_waits = 'if (false && await sample()) {return 0;}'
			. 'echo mark(1 + await sample()),":",mark(await sample());return 8;';
		$choice_leaf = 'async ' . $signature('yesValue') . '{await async_sleep_ms(1);echo "Y";return 1;}'
			. 'async ' . $signature('noValue') . '{await async_sleep_ms(1);echo "N";return 2;}';
		$choice_parent = 'async ' . $signature('choose') . '{return !await yesValue() ? await yesValue() : await noValue();}';
		$block_parent = 'async ' . $signature('choose') . '{{echo "B";await noValue();}return 3;}';
		$ns = static fn(string $name, string $body): string => "namespace $name { $body }";
		$root = $flavor === flavor::cpp ? '::' : '\\';
		$sep = match ($flavor) {
			flavor::cpp => '::', flavor::js => '.', flavor::php => '\\'
		};
		$job = $signature('job') . '{return 4;}';
		$shadow = $fn('async_wait', ['x']) . '{return 10+' . $v('x') . ';}';
		$nested = 'async ' . $signature('relayJob') . '{await async_sleep_ms(1);return async_wait(job());}';
		$near = $ns('Jobs', 'echo await relayJob(),' . $root . 'Other' . $sep . 'sibling();return 8;' . $nested);
		$sibling = $ns('Other', 'async ' . $job . $signature('sibling') . '{return async_wait(job());}');
		$rooted = $ns('Jobs', $shadow . 'async ' . $job . 'echo ' . $root . 'async_wait(job());return 0;');
		$prepare($rooted);
		rejects(fn() => $prepare($ns('Jobs', 'async ' . $job . 'echo ' . $root . 'Missing' . $sep . 'async_wait(job());return 0;')), 'Unknown');
		rejects(fn() => $prepare('use function Missing' . $sep . 'async_wait; return async_wait(job());' . 'async ' . $job), 'Unknown function import');
		rejects(fn() => $prepare('return async_wait(3);'), 'one direct async call');
		rejects(fn() => $prepare('return async_wait();'), 'one direct async call');
		rejects(fn() => $prepare($job . 'return async_wait(job());'), 'requires an async function');
		rejects(fn() => $prepare('async ' . $job . 'return await async_wait(job());'), 'Await requires an async function');
		$prepare('async ' . $void_sig($signature('flush')) . '{return;}async_wait(flush());return 0;');
		rejects(fn() => $prepare('async ' . $void_sig($signature('flush')) . '{return;}echo async_wait(flush());return 0;'), 'Void call');
		$root_job = 'async ' . $job;
		$import_entry = $ns('Jobs', 'use function Other' . $sep . 'async_wait;'
			. 'echo async_wait(1),' . $root . 'async_wait(' . $root . 'job());return 8;');
		$root_shadow_entry = $ns('Jobs', 'echo ' . $root . 'async_wait(3);return 8;');
		$choice_entry = 'echo await choose();return 8;';
		$left_child = 'async ' . $signature('leftValue') . '{await async_sleep_ms(1);echo "A";return 2;}';
		$right_child = 'async ' . $signature('rightValue') . '{await async_sleep_ms(1);echo "B";return 3;}';
		// Both arithmetic operands emit the same marker; their distinct values still prove once-only evaluation.
		$numbers = str_replace(['leftValue', 'rightValue', '"A"', '"B"'], ['numberOne', 'numberTwo', '"E"', '"E"'], $left_child . $right_child);
		$pair = $fn('pair', ['x','y']) . '{echo "F";return ' . $v('x') . '*10+' . $v('y') . ';}';
		$ordered_call = 'pair(await leftValue(),await rightValue())';
		$eager = $pair . 'async ' . $signature('compute') . '{if (false && ' . $ordered_call . ') {return 0;}'
			. 'echo ' . $ordered_call . ',":";return await numberOne()+await numberTwo();}';
		$eager_main = 'echo await compute();return 8;';
		$mutate = 'async ' . str_replace('()', '(' . $parameter('p', 'shared<Point>') . ')', $signature('change'))
			. '{await async_sleep_ms(1);' . $p . 'x=9;return 4;}';
		$snapshot = $pair . 'async ' . $signature('observe') . '{' . $decl('shared<Point>', 'p', 'new Point()') . $p . 'x=7;'
			. $decl('int', 'seen', 'pair(' . $p . 'x,await change(' . $v('p') . '))')
			. 'echo ' . $p . 'x,":";return ' . $v('seen') . ';}';
		$snapshot_main = 'echo await observe();return 8;';
		$narrow = str_replace($parameter('x') . ',', $parameter('x', 'byte') . ',', $pair);
		$narrow_parent = $narrow . 'async ' . $signature('compute') . '{return ' . $ordered_call . ';}';
		$large = str_replace('return 2;', 'return 256;', $left_child);
		$nested_parent = $pair . 'async ' . $signature('compute') . '{'
			. $decl('int', 'n', 'await numberOne()+await numberTwo()')
			. $v('n') . '=pair(' . $v('n') . ',pair(await leftValue(),await rightValue()));'
			. 'if (true || ' . $ordered_call . ') {echo ":";}if (true && ' . $ordered_call . ') {echo ":";}'
			. 'pair(await leftValue(),await rightValue());return ' . $v('n') . ';}';
		$strings = 'async ' . $typed_fn('textPart', 'string') . '{await async_sleep_ms(1);return "heap-backed string long enough to allocate";}';
		$text_pair = str_replace('()', '(' . $parameter('s', 'string') . ',' . $parameter('n') . ')', $signature('render'))
			. '{echo ' . $v('s') . ';return ' . $v('n') . ';}';
		$text_parent = $text_pair . 'async ' . $signature('compute') . '{return render(await textPart(),await rightValue());}';
		$guard_child = $guard . 'async ' . $typed_fn('temporaryOwner', 'shared<Guard>') . '{await async_sleep_ms(1);return new Guard();}';
		$lifetime = $pair . 'async ' . $signature('compute') . '{return pair(await temporaryOwner() !== null,await rightValue());}';
		$accept_owner = str_replace('()', '(' . $parameter('p', 'shared<Guard>') . ',' . $parameter('n') . ')', $signature('finish'))
			. '{echo "F";return ' . $v('n') . ';}';
		$throw_child = 'async ' . $signature('failLater') . '{await async_sleep_ms(1);echo "T";throw new Failure();}';
		$unwind = $accept_owner . 'async ' . $signature('compute') . '{try {return finish(await temporaryOwner(),await failLater());}'
			. $catch('Failure') . '{echo "C";return 7;}}';
		$ternary = $mark . $accept_owner . 'async ' . $signature('compute') . '{try {'
			. $decl('int', 'selected', 'mark(await leftValue()) ? finish(await temporaryOwner(),await rightValue())'
				. ' : finish(await temporaryOwner(),await failLater())')
			. 'echo "X";return ' . $v('selected') . ';}' . $catch('Failure') . '{echo "C";return 7;}}';
		$ternary_leaf = $failure . $guard_child . $throw_child . $left_child . $right_child;
		$later_tests = $pair . 'async ' . $signature('compute') . '{if (false) {return 1;}'
			. 'else if (' . $ordered_call . ' == 24) {return 2;}'
			. 'else if (' . $ordered_call . ' == 23) {return 3;}else {return 4;}}';
		$while_tests = $pair . 'async ' . $signature('compute') . '{' . $decl('int', 'n', '0')
			. 'while (' . $v('n') . '+21 < ' . $ordered_call . ') {' . $v('n') . '++;'
			. 'if (' . $v('n') . '==1) {continue;}echo ":";}return ' . $v('n') . ';}';
		$post_test = $pair . 'async ' . $signature('compute') . '{' . $decl('int', 'n', '0')
			. 'do {' . $v('n') . '++;echo ' . $v('n') . ';if (' . $v('n') . '==1) {continue;}'
			. 'if (' . $v('n') . '==3) {break;}} while (' . $v('n') . '+20 < ' . $ordered_call . ');return ' . $v('n') . ';}';
		$for_test = $pair . 'async ' . $signature('compute') . '{' . $decl('int', 'n', '0')
			. 'for (;pair(0,0),' . $ordered_call . ',' . $v('n') . '+21 < ' . $ordered_call . ';' . $v('n') . '++) {'
			. 'echo ' . $v('n') . ';if (' . $v('n') . '==0) {continue;}echo ":";}return ' . $v('n') . ';}';
		$for_init = $pair . 'async ' . $signature('compute') . '{' . $decl('int', 'n', '0')
			. 'for (' . rtrim($decl('int', 'start', $ordered_call), ';') . ',pair(' . $v('start') . ',await rightValue()),'
			. $v('n') . '=' . $ordered_call . ';' . $v('n') . '<25;' . $v('n') . '++) {'
			. 'echo ' . $v('start') . ',' . $v('n') . ';continue;}return ' . $v('n') . ';}';
		$for_update = $pair . 'async ' . $signature('compute') . '{' . $decl('int', 'n', '0')
			. 'for (;' . $v('n') . '<' . $ordered_call . ';pair(0,0),' . $ordered_call . ','
			. $v('n') . '=' . $v('n') . '+await leftValue()) {echo ' . $v('n') . ';'
			. 'if (' . $v('n') . '==0) {continue;}if (' . $v('n') . '==4) {break;}}return ' . $v('n') . ';}';
		$items_field = match ($flavor) {
			flavor::php => 'public vector<int> $items;', flavor::cpp => 'public: vector<int> items;', flavor::js => 'items:vector<int>;',
		};
		$box = str_replace('Guard', 'Box', $guard);
		$box = preg_replace('/\{/', '{' . $items_field, $box, 1);
		$items = $typed_fn('items', 'vector<int>') . '{' . $decl('vector<int>', 'data', '[1,2,3]') . 'return ' . $v('data') . ';}';
		$box_factory = $typed_fn('makeBox', 'shared<Box>') . '{' . $decl('shared<Box>', 'p', 'new Box()')
			. $p . 'items=items();return ' . $v('p') . ';}';
		$change_items = 'async ' . str_replace('()', '(' . $parameter('p', 'shared<Box>') . ')', $signature('replaceItems'))
			. '{await async_sleep_ms(1);' . $decl('vector<int>', 'data', '[4,5,6]') . $p . 'items=' . $v('data') . ';return 0;}';
		$each = static fn(string $receiver): string => 'foreach (' . $receiver . ' as ' . $v('item') . ')';
		$walk = 'async ' . $signature('compute') . '{' . $decl('vector<int>', 'localItems', '[8]')
			. 'foreach (' . $v('localItems') . ' as ' . $v('key') . '=>' . $v('item') . ') {await async_sleep_ms(1);echo ' . $v('key') . ',' . $v('item') . ';}'
			. $each('items()') . '{await async_sleep_ms(1);echo ' . $v('item') . ';}'
			. $decl('shared<Box>', 'p', 'makeBox()') . $each($p . 'items') . '{echo ' . $v('item') . ';if (' . $v('item') . '==1) {'
			. 'await replaceItems(' . $v('p') . ');' . $v('p') . '=null;continue;}break;}echo "B";'
			. 'try {' . $each('makeBox()' . $access . 'items') . '{await failLater();}}' . $catch('Failure') . '{echo "C";}return 7;}';
		$walk_leaf = $failure . $throw_child . $box . $items . $box_factory . $change_items;
		$original = 'first original heap-backed string across await';
		$replacement = 'second replacement heap-backed string across await';
		$string_leaf = str_replace(['vector<int>', '[1,2,3]', '[4,5,6]'],
			['vector<string>', '["' . $original . '","old"]', '["new","' . $replacement . '"]'], $box . $items . $box_factory . $change_items);
		$string_walk = 'async ' . $signature('compute') . '{' . $decl('shared<Box>', 'p', 'makeBox()')
			. 'foreach (' . $p . 'items as ' . $v('key') . '=>' . $v('item') . ') {if (' . $v('key') . '==0) {await replaceItems(' . $v('p') . ');}'
			. 'echo ' . $v('item') . ',"|";}return 7;}';
		// The loop element becomes the only owner when the source vector is cleared.
		$entry_record = 'struct Entry {' . $link . '}' . ($flavor === flavor::cpp ? ';' : '');
		$records = $typed_fn('records', 'vector<Entry>') . '{' . str_replace('Guard', 'Entry', $empty_guard)
			. $v('g') . $access . 'keep=new Guard();' . $decl('vector<Entry>', 'data', '[' . $v('g') . ']') . 'return ' . $v('data') . ';}';
		$record_loop = $decl('vector<Entry>', 'data', 'records()') . $each($v('data')) . '{' . $v('data') . $access . 'clear();';
		$record_walk = 'async ' . $signature('compute') . '{{' . $record_loop . 'await async_sleep_ms(1);'
			. 'if (' . $v('item') . $access . 'keep !== null) {echo "L";}break;}}echo "B";try {'
			. $record_loop . 'await failLater();}}' . $catch('Failure') . '{echo "C";}return 7;}';
		$record_leaf = $failure . $throw_child . $guard . $entry_record . $records;
		$keyed_walk = 'foreach (' . $p . 'items as ' . $v('key') . '=>' . $v('item') . ') {';
		$table_setup = $decl('int', 'item', '0') . $decl('shared<Box>', 'p', 'makeBox()');
		$initial_table = $decl('TABLE', 'data', '[]') . $v('data') . '[0]=10;' . $v('data') . '[1]=20;' . $v('data') . '[2]=30;';
		$table_factory = $typed_fn('items', 'TABLE') . '{' . $initial_table . 'return ' . $v('data') . ';}';
		$table_leaf = str_replace('vector<int>', 'TABLE', $box) . $table_factory . $box_factory;
		$change_table = 'async ' . str_replace('()', '(' . $parameter('p', 'shared<Box>') . ')', $signature('changeTable'))
			. '{await async_sleep_ms(1);';
		$hash_walk_leaf = str_replace('TABLE', 'hash<int,int>', $table_leaf) . $change_table . $p . 'items' . $access . 'remove(1);return 0;}';
		$hash_walk = 'async ' . $signature('compute') . '{' . $table_setup . $keyed_walk . 'await changeTable(' . $v('p') . ');'
			. 'echo ' . $v('key') . ',' . $v('item') . ';}return 7;}';
		$boxed_leaf = $table_leaf . $change_table . $p . 'items=3;return 0;}';
		$boxed_walk = 'async ' . $signature('compute') . '{' . $table_setup . $keyed_walk . 'await changeTable(' . $v('p') . ');'
			. $v('p') . '=null;echo (int)' . $v('key') . ',' . $v('item') . ';}return 7;}';
		[$field, $next] = match ($flavor) {
			flavor::php => ['public int $position=0;', 'public function next(int &$value):bool'],
			flavor::cpp => ['int position=0;', 'bool next(int &value)'],
			flavor::js => ['position:int=0;', 'next(&value:int):bool'],
		};
		$position = $v('this') . $access . 'position';
		$counter = 'struct Counter implements Iterator<int>{' . $field . $next . '{if (' . $position . '>=2) {'
			. $v('value') . '=99;return false;}' . $v('value') . '=' . $position . ';' . $position . '++;return true;}}'
			. ($flavor === flavor::cpp ? ';' : '');
		$counter_factory = $typed_fn('counter', 'Counter') . '{' . str_replace('Point', 'Counter', $empty_point) . 'return ' . $v('p') . ';}';
		$counter_walk = 'async ' . $signature('compute') . '{' . $decl('int', 'item', '8') . $each('counter()')
			. '{await async_sleep_ms(1);echo ' . $v('item') . ';}return ' . $v('item') . ';}';

		$switch_walk = $mark . 'async ' . $signature('compute') . '{'
			. $decl('shared<Point>', 'p', 'new Point()') . $decl('vector<int>', 'data', '[]') . $decl('int', 'n', '0')
			. 'while (' . $v('n') . '<2) {switch (mark(' . $v('n') . ')) {case 0:' . $empty_guard
			. $v('data') . '[]=4;' . $decl('int', 'step', 'await leftValue()') . $v('data') . '[0]=5;'
			. $v('data') . '[0]+=' . $v('step') . ';' . $v('data') . '[0]++;' . $p . 'x+=2;'
			. 'case 1:' . $p . 'x++;echo "F";break;default:echo "X";}echo "L";' . $v('n') . '++;}'
			. 'echo ' . $v('data') . '[0];return ' . $p . 'x;}';
		$switch_leaf = $point . $guard . $left_child;

		$current_field = str_replace(['vector<int>', 'items'], ['shared<Point>', 'current'], $items_field);
		$swap = 'async ' . str_replace('()', '(' . $parameter('p', 'shared<Box>') . ')', $signature('swapPoint'))
			. '{await async_sleep_ms(1);' . $p . 'current=new Point();return 8;}';
		$write_leaf = str_replace($items_field, $items_field . $current_field, $walk_leaf) . $left_child . $right_child . $point . $swap;
		$removed_element = str_replace('[4,5,6]', '[]', $write_leaf);
		$writes = $pair . $mark . 'async ' . $signature('compute') . '{'
			. $decl('shared<Box>', 'p', 'makeBox()') . $decl('shared<Point>', 'q', 'new Point()')
			. $decl('int', 'n', '1') . $v('n') . '+=' . $ordered_call . ';echo ' . $v('n') . ';'
			. $p . 'items[mark(0)]+=pair(await replaceItems(' . $v('p') . '),0);echo ' . $p . 'items[0];'
			. $p . 'items[await leftValue()]=' . $ordered_call . ';'
			. $p . 'items[await leftValue()]++;' . $p . 'items[]=' . $ordered_call . ';echo ' . $p . 'items[2],' . $p . 'items[3];'
			. $v('q') . $access . 'x=' . $ordered_call . ';' . $v('q') . $access . 'x+=await leftValue();'
			. 'try {' . $p . 'items[0]=await failLater();}' . $catch('Failure') . '{echo ' . $p . 'items[0];}'
			. 'echo ' . $v('q') . $access . 'x;' . $p . 'current=' . $v('q') . ';'
			. $p . 'current' . $access . 'x=await swapPoint(' . $v('p') . ');'
			. 'echo ' . $p . 'current' . $access . 'x;return ' . $v('q') . $access . 'x;}';
		$grid = str_replace('Point', 'fixed_array<fixed_array<byte,3>,3>', $empty_point);
		$grid_write = $pair . 'async ' . $signature('compute') . '{' . $grid
			. $v('p') . '[await leftValue()][0]=' . $ordered_call . ';echo (int)' . $v('p') . '[2][0];'
			. $v('p') . '[0][await rightValue()]=' . $ordered_call . ';return 0;}';
		$boxed_write = $pair . 'async ' . $signature('compute') . '{' . $decl('mixed', 'table', '[]')
			. $v('table') . '[-1]=' . $ordered_call . ';return 0;}';

		$join = 'await textPart() ' . ($flavor === flavor::php ? '.' : '+') . ' await textPart()';
		$text = 'heap-backed string long enough to allocate';
		$choose_text = $text_pair . 'async ' . $signature('compute') . '{'
			. $decl('string', 'label', 'true ? ' . $join . ' : "fallback"')
			. 'echo ' . $v('label') . ';return render(' . $join . ',await rightValue());}';
		$destructor = substr($guard, strpos($guard, '{') + 1, strrpos($guard, '}') - strpos($guard, '{') - 1);
		$record_decl = preg_replace('/\{/', '{' . str_replace('~Guard', '~Point', $destructor), $constructed_decl, 1);
		$build_record = str_replace('()', '(' . $parameter('n') . ',' . $parameter('m') . ')', $typed_fn('buildRecord', 'Point'))
			. '{' . $constructed_point . 'echo "K";return ' . $v('p') . ';}';
		$record_sources = $record_decl . $build_record . $left_child . $right_child . $failure . $throw_child;
		$good_arm = 'buildRecord(await leftValue(),await rightValue())';
		$failing_arm = 'buildRecord(await leftValue(),await failLater())';
		$record_case = static fn(string $choice): string => 'async ' . $signature('compute') . '{try {'
			. $decl('Point', 'p', $choice) . 'echo "X";return ' . $p . 'x;}' . $catch('Failure') . '{echo "C";return 0;}}';
		$choose_record = $record_case("true ? $good_arm : $failing_arm");

		$consume_record = str_replace('()', '(' . $parameter('p', 'Point') . ',' . $parameter('n') . ')', $signature('inspectRecord'))
			. '{echo "U";return ' . $p . 'x+' . $v('n') . ';}';
		$build_owned = str_replace(['buildRecord', $parameter('n')], ['buildOwned', $parameter('g', 'shared<Guard>')], $build_record);
		$nested_record = $consume_record . 'async ' . $signature('compute')
			. '{return inspectRecord(buildOwned(await temporaryOwner(),await rightValue()),await leftValue());}';

		$maybe = 'async ' . $typed_fn('maybe', 'nullable<int>') . '{await async_sleep_ms(1);echo "L";return null;}';
		$lazy = $pair . 'async ' . $signature('compute') . '{' . $decl('nullable<int>', 'n', '0')
			. $v('n') . '??=' . $ordered_call . ';echo (' . $v('n') . ' ?? await failLater());'
			. $v('n') . '=null;' . $v('n') . '??=' . $ordered_call . ';echo (' . $v('n') . ' ?? await failLater());'
			. 'await async_sleep_ms(pair(await leftValue(),0));return (await maybe()) ?? ' . $ordered_call . ';}';
		$lazy_sources = $maybe . $left_child . $right_child . $failure . $throw_child;

		$selections = $pair . 'async ' . $signature('compute') . '{switch (' . $ordered_call . ') {'
			. 'case 23:echo "S";break;default:echo "X";}'
			. 'echo match(true){default=>await failLater(),' . $ordered_call . '==24=>await failLater(),'
			. $ordered_call . '==23=>await leftValue()};return match(' . $ordered_call
			. '){23=>' . $ordered_call . ',default=>throw new Failure()};}';

		$async_items = 'async ' . $typed_fn('asyncItems', 'vector<int>') . '{await async_sleep_ms(1);echo "I";return items();}';
		$operand_sites = $pair . 'async ' . $signature('compute') . '{'
			. $decl('shared<Point>', 'p', 'new Point(' . $ordered_call . ')') . 'echo ' . $p . 'x;'
			. $each('await asyncItems()') . '{echo ' . $v('item') . ';}'
			. 'return (await asyncItems())[await leftValue()];}';

		$list_sites = $pair . 'async ' . $signature('compute') . '{'
			. $decl('vector<int>', 'numbers', '[await leftValue(),' . $ordered_call . ',await rightValue()]')
			. $decl('hash<int,int>', 'table', '[await leftValue()=>' . $ordered_call . ']')
			. $decl('fixed_array<fixed_array<byte,2>,1>', 'grid', '[[await rightValue(),' . $ordered_call . ']]')
			. 'echo ' . $v('numbers') . '[1],' . $v('table') . '[2],(int)' . $v('grid') . '[0][0];return (int)' . $v('grid') . '[0][1];}';
		$large_list = $pair . 'async ' . $signature('compute') . '{'
			. $decl('vector<int>', 'numbers', '[' . str_repeat('0,', 512) . $ordered_call . ']')
			. 'return ' . $v('numbers') . '[512];}';

		$partial_input = 'async ' . $signature('compute') . '{try {'
			. $decl('hash<Point,int>', 'table', '[0=>' . $good_arm . ',await failLater()=>' . $good_arm . ']')
			. 'return 0;}' . $catch('Failure') . '{echo "C";return 7;}}';

		$problem = str_replace('()', '(' . $parameter('n') . ')', $typed_fn('problem', 'Failure'))
			. '{echo "E";return new Failure();}';
		$lazy_throw = $pair . 'async ' . $signature('compute') . '{try {return match(true){true=>4,'
			. 'default=>throw problem(' . $ordered_call . ')};}' . $catch('Failure') . '{echo "C";return 7;}}';

		$add_to = str_replace('()', '(' . $reference . ',' . $parameter('n') . ')', $signature('addTo'))
			. '{' . $v('x') . '+=' . $v('n') . ';return ' . $v('x') . ';}';
		$method = match ($flavor) {
			flavor::php => 'public function add(int $n):int', flavor::cpp => 'int add(int n)', flavor::js => 'add(n:int):int',
		} . '{' . $v('this') . $access . 'x+=' . $v('n') . ';return ' . $v('this') . $access . 'x;}';
		$call_sources = str_replace($point, str_replace('{', '{' . $method, $point), $write_leaf);
		$repeat = $flavor === flavor::php ? 'str_repeat("a",await rightValue())' : '"a".repeat(await rightValue())';
		$calls = $add_to . $pair . 'async ' . $signature('compute') . '{'
			. $decl('int', 'n', '1') . 'echo addTo(' . $v('n') . ',addTo(' . $v('n') . ',await rightValue()));'
			. $decl('shared<Box>', 'p', 'makeBox()') . $decl('shared<Point>', 'q', 'new Point()') . $p . 'current=' . $v('q') . ';'
			. 'echo ' . $p . 'current' . $access . 'add(pair(await swapPoint(' . $v('p') . '),await leftValue()));'
			. 'echo ' . $p . 'current' . $access . 'x,' . $v('q') . $access . 'x;'
			. $decl('hash<int,int>', 'table', '[2=>0]') . $v('table') . $access . 'remove(await leftValue());'
			. 'echo count(' . $v('table') . '),' . $repeat . ';return ' . $v('n') . ';}';

		$empty_receiver = $pair . 'async ' . $signature('compute') . '{' . $decl('shared<Point>', 'q', 'null')
			. 'return ' . $v('q') . $access . 'add(pair(await leftValue(),await rightValue()));}';

		// Keep the embedded layout in a different source from the async producer.
		$nested_point = str_replace('Guard', 'Inner', str_replace('echo "D";',
			'if (' . $v('this') . $access . 'x===99) {echo "D";}', $guard));
		$field = match ($flavor) {
			flavor::php => 'public int $x;', flavor::cpp => 'int x;', flavor::js => 'x:int;',
		};
		$nested_point = substr_replace($nested_point, $field, strpos($nested_point, '{') + 1, 0);
		$envelope = match ($flavor) {
			flavor::php => 'struct Envelope {public Inner $item;}',
			flavor::cpp => 'struct Envelope {Inner item;};',
			flavor::js => 'struct Envelope {item:Inner;}',
		};
		$nested_local = str_replace('Point', 'Envelope', $empty_point);
		$member = $p . 'item' . $access . 'x';
		$nested_factory = $envelope . 'async ' . $typed_fn('packet', 'Envelope', true) . '{' . $nested_local
			. 'await async_sleep_ms(1);if (' . $v('fail') . ') {' . $member . '=99;throw new Failure();}'
			. $member . '=7;return ' . $v('p') . ';}';
		$nested_entry = $decl('Envelope', 'p', 'await packet(false)') . 'echo ' . $member . ';'
			. 'try {await packet(true);}' . $catch('Failure') . '{echo "C";}return 8;';
		$class_decl = str_replace('struct Point', 'class Ticket', $point);
		if ($flavor === flavor::cpp) $class_decl = str_replace('{', '{public:', $class_decl);
		$owner_fn = static fn(string $name, string $type): string => 'async ' . str_replace('()',
			'(' . $parameter('p', $type) . ')', $typed_fn($name, $type));
		$class_functions = $owner_fn('retain', 'Ticket') . '{await async_sleep_ms(1);return ' . $v('p') . ';}'
			. $owner_fn('maybeTicket', 'nullable<Ticket>') . '{return ' . $v('p') . ';}';
		$class_entry = $decl('Ticket', 'p', 'new Ticket()') . $decl('Ticket', 'q', 'await retain(' . $v('p') . ')')
			. $q . 'x=11;echo ' . $p . 'x;' . $decl('nullable<Ticket>', 'absent', 'await maybeTicket(null)')
			. 'if (' . $v('absent') . '===null) {echo "N";}return 8;';

		$require_ticket = 'async ' . $typed_fn('requiredTicket', 'Ticket')
			. '{return await maybeTicket(null);}';
		$missing_ticket = 'await requiredTicket();return 8;';

		$handler_fn = 'async ' . $typed_fn('handle', 'int', true) . '{'
			. $decl('Failure', 'original', 'new Failure()') . 'try {try {throw ' . $v('original') . ';}'
			. $catch('Failure') . '{' . $empty_guard . 'echo "H";' . $v('e') . '=new Failure();'
			. 'await async_sleep_ms(1);echo await rightValue();if (' . $v('fail') . ') {throw ' . $v('e') . ';}throw;}'
			. $catch('Exception') . '{echo "wrong";return 0;}}' . $catch('Failure') . '{'
			. 'if (' . $v('e') . '===' . $v('original') . ') {return 1;}return 2;}}';
		$unmatched = 'async ' . $signature('unmatched') . '{try {throw new OtherFailure();}'
			. $catch('Failure') . '{return await rightValue();}}';
		$handler_entry = 'echo await handle(false),await handle(true);try {await unmatched();}'
			. $catch('OtherFailure') . '{echo "U";}return 8;';
		$handler_replacement = 'try {await handle(false);}' . $catch('OtherFailure') . '{echo "R";}return 8;';
		$handler_leaf = $guard . $failure . str_replace('Failure', 'OtherFailure', $failure) . $right_child;

		$final_loop = 'async ' . $signature('loops') . '{' . $decl('int', 'n', '0')
			. 'while (' . $n . '<3) {try {' . $empty_guard . $n . '+=1;await rightValue();'
			. 'if (' . $n . '===2) {continue;}if (' . $n . '===3) {break;}echo "T";}finally {echo "F";}echo "X";}'
			. 'return ' . $n . ';}';
		$final_return = 'async ' . $typed_fn('finish', 'int', true) . '{try {try {' . $empty_guard
			. 'if (' . $v('fail') . ') {throw new Failure();}return await rightValue();}finally {echo "I";}}finally {echo "O";}}';
		$final_entry = 'echo await loops(),await finish(false);try {await finish(true);}'
			. $catch('Failure') . '{echo "C";}return 8;';
		$final_sources = $guard . $failure . $right_child;
		$suspending_final = str_replace('echo "I";', 'echo "I";await rightValue();', $final_return);
		$replaced_return = 'async ' . $typed_fn('owned', 'shared<Guard>') . '{try {return new Guard();}'
			. 'finally {await rightValue();throw new Failure();}}';
		$replaced_entry = 'try {await owned();}' . $catch('Failure') . '{echo "C";}return 8;';

		$packet = 'async ' . $typed_fn('packetValue', 'Point') . '{' . $constructed_point
			. $p . 'label="payload long enough for owned string storage";await async_sleep_ms(1);echo "P";return ' . $v('p') . ';}';
		$packet_relay = 'async ' . $typed_fn('relayPacket', 'Point') . '{' . $decl('int', 'n', '0')
			. 'for (;;) {try {' . $empty_guard . 'if (' . $n . '===0) {' . $n . '++;continue;}return await packetValue();}'
			. 'finally {await rightValue();echo "F";}}}';
		$packet_entry = $decl('Point', 'p', 'await relayPacket()') . 'echo ' . $p . 'x,' . $p . 'label;return 8;';
		$packet_leaf = $constructed_decl . $guard . $right_child . $packet;
		$packet_output = 'DBFPDBF7payload long enough for owned string storage';
		$guard_failure = 'async ' . $signature('runtimeFailure') . '{try {' . $decl('vector<int>', 'items', '[]')
			. 'return ' . $v('items') . '[await rightValue()];}' . $catch('Exception')
			. '{echo "wrong";return 0;}finally {await rightValue();echo "F";}}';
		$guard_entry = 'await runtimeFailure();return 8;';

		$numbered_final = 'async ' . $signature('compute') . '{' . $decl('int', 'n', '0')
			. 'for (; ' . $n . '<3;' . $n . '++) {for (;;) {try {try {if (' . $n . '===0) {continue 2;}break 2;}'
			. 'finally {await rightValue();echo "I";}}finally {echo "O";}}}return ' . $n . ';}';

		$exception_final = 'async ' . $typed_fn('exceptionExit', 'void', true)
			. '{try {throw new Failure();}finally {await rightValue();if (' . $v('fail') . ') {throw new OtherFailure();}'
			. 'try {throw new OtherFailure();}' . $catch('OtherFailure') . '{echo "L";}}}';
		$exception_entry = 'try {await exceptionExit(false);}' . $catch('Failure') . '{echo "O";}'
			. 'try {await exceptionExit(true);}' . $catch('OtherFailure') . '{echo "R";}return 8;';

		$project = new Incremental_Project($directory, "$directory/params", $target, lowering: $backend);
		$steps = [
			[$report, $sum, $entry, null, 'MM4294967298', 4],
			[$report, $extra, $entry, 'Argument count mismatch', '', 0],
			[$fixed, $extra, $entry, null, 'MM4294967298', 2],
			[$fixed, '', $entry, 'Unknown', '', 0],
			[$report, $sum, $entry, null, 'MM4294967298', 2],
			[$report, $sum, 'echo await sum(10,2);' . $entry, null, '12MM4294967298', 3],
			[$report, $sum, $entry, null, 'MM4294967298', 3],
			[$loop_report, $sum, $entry, null, 'MMM4294967302', 1],
			[$loop_report, $extra, $entry, 'Argument count mismatch', '', 0],
			[$loop_report, str_replace('1);return', '0);return', $sum), $entry, null, 'MMM4294967302', 1],
			[$default_report, $reader('=7'), $default_entry, null, '7,42,42,7', 3],
			[$default_report, $reader('=4294967297'), $default_entry, null, '4294967297,42,42,4294967297', 2],
			[$default_report, $reader(''), $default_entry, 'Argument count mismatch', '', 0],
			[$default_report, $reader('=7'), $default_entry, null, '7,42,42,7', 2],
			// Writing the same arguments explicitly should keep every native artifact reusable.
			[str_replace(['read_value()', 'read_value(42)'], ['read_value(7,false)', 'read_value(42,false)'], $default_report),
				$reader('=7'), str_replace(['read_value()', 'read_value(42)'], ['read_value(7,false)', 'read_value(42,false)'], $default_entry),
				null, '7,42,42,7', 0],
			[$owned_parent, $owned_child, $owned_entry, null, $owned_output, 3],
			[$owned_parent, str_replace('=65', '=256', $owned_child), $owned_entry, 'range', '', 0],
			[$owned_parent, str_replace('=65', '=64', $owned_child), $owned_entry, null, str_replace('65', '64', $owned_output), 1],
			[$relay, $int_notify, $consume, null, '103', 3],
			[$relay, $notify, $consume, 'Void call cannot be used as a value', '', 0],
			[$relay, $notify, $discard, null, '10', 3],
			[$relay, $int_notify, $consume, null, '103', 3],
			[$relay, $failure . 'async ' . $void_sig($notify_sig) . '{throw new Failure();}',
				'try {await relay();}' . $catch('Failure') . '{echo "caught";}return 8;', null, 'caught', 3],
			[$bool_parent, $bool_child, $bool_entry, null, 'T', 3],
			[$bool_parent, $notify, $bool_entry, 'Void call cannot be used as a value', '', 0],
			[$bool_parent, str_replace('>0;', '<0;', $bool_child), $bool_entry, null, '', 1],
			[$results_parent, $results_child, $results_entry, null, $results_output, 3],
			[$results_parent, '', $results_entry, 'Unknown', '', 0],
			[$results_parent, str_replace('[31]', '[41]', $results_child), $results_entry, null, str_replace('31', '41', $results_output), 1],
			[$enum_parent, $enum_child, $enum_entry, null, '7', 3],
			[$enum_parent, str_replace('=7', '=512', $enum_child), $enum_entry, null, '512', 3],
			[$enum_parent, str_replace($enum_decl, '', $enum_child), $enum_entry, 'Unknown', '', 0],
			[$enum_parent, $enum_child, $enum_entry, null, '7', 3],
			[$bool_parent, $bool_child, $bool_entry, null, 'T', 3],
			[$enum_parent . $second_parent, $enum_child . $second_child, $two_entries, null, '77', 3],
			[$enum_parent, $enum_child, $enum_entry, null, '7', 3],
			[$point_parent, $point_child, $point_entry, null, 'D7910488Dcaught', 3],
			[$point_parent, str_replace('x=7;', 'x=8;', $point_child), $point_entry, null, 'D8910488Dcaught', 1],
			[$point_parent, str_replace($point, '', $point_child), $point_entry, 'Unknown', '', 0],
			[$point_parent, $point_child, $point_entry, null, 'D7910488Dcaught', 1],
			[$point_parent, str_replace($point, str_replace('{', '{' . $z, $point), $point_child), $point_entry, null, 'D7910488Dcaught', 3],
			[$point_parent, str_replace([$point, $empty_point], [$constructed_decl, $constructed_point], $point_child), $point_entry, null, 'D7910488Dcaught', 3],
			[$point_parent, $point_child, $point_entry, null, 'D7910488Dcaught', 3],
			[$enum_parent, $enum_child, $enum_entry, null, '7', 3],
			[$both, $all_leaf, $checks, null, '7:42:1V19LXES', 3],
			[$both, str_replace('x=7;', 'x=8;', $all_leaf), $checks, null, '8:42:1V19LXES', 1],
			[$both, $common . $vector_leaf, $checks, 'Unknown', '', 0],
			[$both, $all_leaf, $checks, null, '7:42:1V19LXES', 1],
			[$vector_relay, $common . $vector_leaf, $vec_checks . 'return 8;', null, '7:42:1V', 3],
			[$both, $all_leaf, $checks, null, '7:42:1V19LXES', 3],
			[$three_parent, $three_leaf, $three_entry, null, '77:42:1V19LXES', 3],
			[$both, str_replace($point, str_replace('{', '{' . $ctor, $point), $all_leaf), $checks, null, '7:42:1V19LXES', 3],
			[$weak_parent, $weak_leaf . $weak_empty, $weak_entry, null, 'LIDLDXNNE', 3],
			[$weak_parent, str_replace('"X"', '"Y"', $weak_leaf) . $weak_empty, $weak_entry, null, 'LIDLDYNNE', 1],
			[$weak_parent, $tracked . $weak_empty, $weak_entry, 'Unknown', '', 0],
			[$weak_parent, $weak_leaf . $weak_empty, $weak_entry, null, 'LIDLDXNNE', 1],
			[$hash_parent, $hash_leaf, $hash_entry, null, '7:42', 3],
			[$hash_parent, $edited_hash, $hash_entry, null, '8:42', 3],
			[$hash_parent, str_replace($point, '', $hash_leaf), $hash_entry, 'Unknown', '', 0],
			[$hash_parent, $hash_leaf, $hash_entry, null, '7:42', 3],
			[$group_parent, $group_child, $group_entry, 'requires module runtime-numeric', '', 0],
			[$group_parent, $group_child, $group_entry, null, $group_output, 3, true],
			[$group_parent, str_replace('produce3()', 'missingWidth()', $group_child), $group_entry, 'Unknown', '', 0, true],
			[$group_parent, str_replace('-8;', '-7;', $group_child), $group_entry, null, str_replace('-8|', '-7|', $group_output), 1, true],
			[$group_parent, $group_child, $group_entry, 'requires module runtime-numeric', '', 0, false],
			[$group_parent, $group_child, $group_entry, null, $group_output, 1, true],
			[$byte_parent, $byte_child, $byte_entry, null, '17', 3],
			[$byte_parent, '', $byte_entry, 'Unknown', '', 0],
			[$float_parent, $float_child, $byte_entry, null, '18', 3],
			['', '', 'return 8;', null, '', 3],
			[$byte_parent, $byte_child, $byte_entry, null, '17', 3],
			['', $byte_child, str_replace('relaySample()', 'sample()', $byte_entry), null, '17', 3],
			['', '', 'return 8;', null, '', 2],
			[$byte_parent, $byte_child, $byte_entry, null, '17', 3],
			[$combined_relay, $hash_leaf . $point_leaf_only, $point_read . $hash_entry, null, '77:42', 3],
			[$combined_relay, $edited_hash . $point_leaf_only, $point_read . $hash_entry, null, '88:42', 3],
			[$combined_relay, str_replace($point, '', $hash_leaf) . $point_leaf_only, $point_read . $hash_entry, 'Unknown', '', 0],
			[$combined_relay, $hash_leaf . $point_leaf_only, $point_read . $hash_entry, null, '77:42', 3],
			[$hash_parent, $hash_leaf, $hash_entry, null, '7:42', 3],
			[$point_relay_only, $common . $point_leaf_only, $point_read . 'return 8;', null, '7', 3],
			['', '', 'return 8;', null, '', 3],
			[$combined_relay, $hash_leaf . $point_leaf_only, $point_read . $hash_entry, null, '77:42', 3],
			[$combined_relay, $hash_leaf . $point_leaf_only, $point_read . $hash_entry, null, '77:42', 3, false, 'grouped'],
			[$combined_relay, str_replace('x=7;', 'x=8;', $hash_leaf) . $point_leaf_only, $point_read . $hash_entry, null, '88:42', 1],
			[$combined_relay, $edited_hash . $point_leaf_only, $point_read . $hash_entry, null, '88:42', 4],
			[$combined_relay, str_replace($point, '', $hash_leaf) . $point_leaf_only, $point_read . $hash_entry, 'Unknown', '', 0],
			[$combined_relay, $hash_leaf . $point_leaf_only, $point_read . $hash_entry, null, '77:42', 4],
			[$combined_relay, $hash_leaf . $point_leaf_only, $point_read . $hash_entry, null, '77:42', 2, false, 'inline'],
			[$byte_parent, $byte_child, $byte_entry, null, '17', 4, false, 'grouped'],
			['', $byte_child, str_replace('relaySample()', 'sample()', $byte_entry), null, '17', 3],
			['', '', 'return 8;', null, '', 2],
			[$byte_parent, $byte_child, $byte_entry, null, '17', 4],
			[$enum_parent, $enum_child, $enum_entry, null, '7', 4],
			[$three_parent, $three_leaf, $three_entry, null, '77:42:1V19LXES', 4],
			[$weak_parent, $weak_leaf . $weak_empty, $weak_entry, null, 'LIDLDXNNE', 4],
			[$group_parent, $group_child, $group_entry, null, $group_output, 4, true, 'grouped'],
			[$relay, $notify, $discard, null, '10', 4],
			[$relay, $notify, $discard, 'async_task_methods must be inline or grouped', '', 0, false, 'invalid'],
			[$relay, $notify, $discard, null, '10', 2, false, 'inline'],
			[$arg_relay, $arg_leaf, $arg_entry, null, $arg_output, 3],
			[$arg_relay, str_replace('Word=7', 'Word=512', $arg_leaf), $arg_entry, null, str_replace('D104D', 'D609D', $arg_output), 3],
			[$arg_relay, str_replace($point, '', $arg_leaf), $arg_entry, 'Unknown', '', 0],
			[$arg_relay, str_replace($point, str_replace('{', '{' . $z, $point), $arg_leaf), $arg_entry, null, $arg_output, 3],
			[$arg_relay, $arg_leaf, $arg_entry, null, $arg_output, 4, false, 'grouped'],
			[$arg_relay, str_replace($point, $constructed_decl, $arg_leaf), str_replace($empty_point, $constructed_point, $arg_entry), null, $arg_output, 3],

			[$collection_parent, $collection_child, $collection_entry, null, '49', 3],
			[$collection_parent, str_replace('consumeValues(', 'missingValues(', $collection_child), $collection_entry, 'Unknown', '', 0],
			[$collection_parent, str_replace('x=9;', 'x=6;', $collection_child), $collection_entry, null, '46', 1],
			[$mark, $byte_child, $nested_waits, null, 'M18:M17', 4],
			[$mark, '', $nested_waits, 'Unknown', '', 0],
			[$mark, str_replace('17;', '18;', $byte_child), $nested_waits, null, 'M19:M18', 1],
			[$choice_parent, $choice_leaf, $choice_entry, null, 'YN2', 4],
			[$choice_parent, str_replace('noValue()', 'missing()', $choice_leaf), $choice_entry, 'Unknown', '', 0],
			[$choice_parent, str_replace('return 1;', 'return 0;', $choice_leaf), $choice_entry, null, 'YY0', 1],
			[$block_parent, $choice_leaf, $choice_entry, null, 'BN3', 2],
			[$block_parent, '', $choice_entry, 'Unknown', '', 0],
			[$block_parent, str_replace('echo "N";', 'echo "R";', $choice_leaf), $choice_entry, null, 'BR3', 1],
			[$ns('Jobs', 'async ' . $job), $sibling, $near, null, '44', 3],
			[$ns('Jobs', 'async ' . $job . $shadow), $sibling, $near, 'Async call requires await', '', 0],
			[$ns('Jobs', $job . $shadow), $sibling, $near, null, '144', 2],
			[$ns('Jobs', $job), $sibling, $near, 'requires an async function', '', 0],
			[$ns('Jobs', 'async ' . $job), $sibling, $near, null, '44', 2],
			[$root_job, $ns('Other', $shadow), $import_entry, null, '114', 3],
			[$root_job, $ns('Other', ''), $import_entry, 'Unknown function import', '', 0],
			[$root_job, $ns('Other', str_replace('10+', '20+', $shadow)), $import_entry, null, '214', 1],
			[$shadow, $ns('Other', ''), $root_shadow_entry, null, '13', 3],
			[$eager, $left_child . $right_child . $numbers, $eager_main, null, 'ABF23:EE5', 4],
			[$eager, $left_child, $eager_main, 'Unknown', '', 0],
			[$eager, $left_child . str_replace('return 3;', 'return 4;', $right_child) . $numbers, $eager_main, null, 'ABF24:EE5', 1],
			[$snapshot, $point . $mutate, $snapshot_main, null, 'F9:74', 3],
			[$narrow_parent, $large . $right_child, $eager_main, null, 'A', 3],
			[$narrow_parent, $left_child . $right_child, $eager_main, null, 'ABF23', 1],
			[$nested_parent, $left_child . $right_child . $numbers, $eager_main, null, 'EEABFF:ABF:ABF73', 2],
			[$text_parent, $strings . $right_child, $eager_main, null, 'Bheap-backed string long enough to allocate3', 3],
			[$lifetime, $guard_child . $right_child, $eager_main, null, 'DBF13', 3],
			[$unwind, $failure . $guard_child . $throw_child, $eager_main, null, 'TDC7', 2],
			[str_replace('if (false)', 'if (true)', $later_tests), $left_child . $right_child, $eager_main, null, '1', 3],
			[$later_tests, $left_child . $right_child, $eager_main, null, 'ABFABF3', 1],
			[$later_tests, $left_child, $eager_main, 'Unknown', '', 0],
			[$later_tests, $left_child . str_replace('return 3;', 'return 4;', $right_child), $eager_main, null, 'ABF2', 1],
			[$later_tests, $left_child . str_replace('return 3;', 'return 5;', $right_child), $eager_main, null, 'ABFABF4', 1],
			[$while_tests, $left_child . $right_child, $eager_main, null, 'ABFABF:ABF2', 2],
			[$while_tests, $left_child, $eager_main, 'Unknown', '', 0],
			[$while_tests, $left_child . str_replace('return 3;', 'return 1;', $right_child), $eager_main, null, 'ABF0', 1],
			[$post_test, $left_child . $right_child, $eager_main, null, '1ABF2ABF33', 2],
			[$post_test, $left_child, $eager_main, 'Unknown', '', 0],
			[$post_test, $left_child . str_replace('return 3;', 'return 1;', $right_child), $eager_main, null, '1ABF1', 1],
			[$for_test, $left_child . $right_child, $eager_main, null, 'FABFABF0FABFABF1:FABFABF2', 2],
			[$for_test, $left_child, $eager_main, 'Unknown', '', 0],
			[$for_test, $left_child . str_replace('return 3;', 'return 1;', $right_child), $eager_main, null, 'FABFABF0', 1],
			[$for_init, $left_child . $right_child, $eager_main, null, 'ABFBFABF2323232425', 2],
			[$for_init, $left_child, $eager_main, 'Unknown', '', 0],
			[$for_init, $left_child . str_replace('return 3;', 'return 5;', $right_child), $eager_main, null, 'ABFBFABF25', 1],
			[$for_update, $left_child . $right_child, $eager_main, null, 'ABF0FABFAABF2FABFAABF44', 2],
			[$for_update, $left_child, $eager_main, 'Unknown', '', 0],
			[$for_update, str_replace('return 2;', 'return 0;', $left_child) . str_replace('return 3;', 'return 0;', $right_child), $eager_main, null, 'ABF0', 1],
			[str_replace('<' . $ordered_call, '<3', $for_update), $left_child . $right_child, $eager_main, null, '0FABFA2FABFA4', 2],
			[$ternary, $ternary_leaf, $eager_main, null, 'AMBFDX3', 3],
			[$ternary, str_replace($throw_child, '', $ternary_leaf), $eager_main, 'Unknown', '', 0],
			[$ternary, str_replace('return 2;', 'return 0;', $ternary_leaf), $eager_main, null, 'AMTDC7', 1],
			[str_replace('await failLater()', 'await rightValue()', $ternary), str_replace('return 2;', 'return 0;', $ternary_leaf), $eager_main, null, 'AMBFDX3', 2],
			[$walk, $walk_leaf, $eager_main, null, '0812315DBTDC7', 3],
			[$walk, str_replace($change_items, '', $walk_leaf), $eager_main, 'Unknown', '', 0],
			[$walk, str_replace('[4,5,6]', '[4,9,6]', $walk_leaf), $eager_main, null, '0812319DBTDC7', 1],
			[$string_walk, $string_leaf, $eager_main, null, "$original|$replacement|D7", 2],
			[$record_walk, $record_leaf, $eager_main, null, 'LDBTDC7', 2],
			[$record_walk, str_replace($records, '', $record_leaf), $eager_main, 'Unknown', '', 0],
			[$record_walk, str_replace('echo "T"', 'echo "R"', $record_leaf), $eager_main, null, 'LDBRDC7', 1],
			[$hash_walk, $hash_walk_leaf, $eager_main, null, '010230D7', 2],
			[$boxed_walk, str_replace('TABLE', 'mixed', $boxed_leaf), $eager_main, null, '010D', 2],
			[$boxed_walk, str_replace('TABLE', 'dynamic', $boxed_leaf), $eager_main, null, '010D', 2],
			[$counter_walk, $counter . $counter_factory, $eager_main, null, '011', 2],
			[$counter_walk, $counter, $eager_main, 'Unknown', '', 0],
			[$counter_walk, str_replace('>=2', '>=3', $counter) . $counter_factory, $eager_main, null, '0122', 1],
			[$switch_walk, $switch_leaf, $eager_main, null, 'MADFLMFL84', 2],
			[$switch_walk, $point . $guard, $eager_main, 'Unknown', '', 0],
			[$switch_walk, str_replace('return 2;', 'return 3;', $switch_leaf), $eager_main, null, 'MADFLMFL94', 1],
			[$writes, $write_leaf, $eager_main, null, 'ABF24MF1AABFAABF2423ABFAT1250D8', 2],
			[$writes, str_replace($change_items, '', $write_leaf), $eager_main, 'Unknown', '', 0],
			[$writes, str_replace('return 3;', 'return 4;', $write_leaf), $eager_main, null, 'ABF25MF1AABFAABF2524ABFAT1260D8', 1],
			[$grid_write, $left_child . $right_child, $eager_main, null, 'AABF23B', 2],
			[$boxed_write, $left_child . $right_child, $eager_main, null, '', 1],
			[$writes, $removed_element, $eager_main, null, 'ABF24MFD', 2],
			[$choose_text, $strings . $right_child, $eager_main, null, $text . $text . 'B' . $text . $text . '3', 3],
			[$choose_record, $record_sources, $eager_main, null, 'ABKXD7', 3],
			[$choose_record, str_replace($build_record, '', $record_sources), $eager_main, 'Unknown', '', 0],
			[$choose_record, str_replace('echo "K"', 'echo "R"', $record_sources), $eager_main, null, 'ABRXD7', 1],
			[str_replace('true ?', 'false ?', $choose_record), $record_sources, $eager_main, null, 'ATC0', 2],
			[$record_case("true ? (false ? $failing_arm : $good_arm) : $failing_arm"), $record_sources, $eager_main, null, 'ABKXD7', 1],
			[$nested_record, $record_sources . $guard_child . $build_owned, $eager_main, null, 'BKDAUDD9', 3],
			[$lazy, $lazy_sources, $eager_main, null, '0ABF23AFLABF23', 3],
			[$lazy, str_replace($right_child, '', $lazy_sources), $eager_main, 'Unknown', '', 0],
			[$lazy, str_replace('return null;', 'return 7;', $lazy_sources), $eager_main, null, '0ABF23AFL7', 1],
			[$selections, $lazy_sources, $eager_main, null, 'ABFSABFABFA2ABFABF23', 2],
			[$operand_sites, $constructed_decl . $items . $async_items . $left_child . $right_child, $eager_main, null, 'ABF23I123IA3', 3],
			[$list_sites, $left_child . $right_child, $eager_main, null, 'AABFBAABFBABF2323323', 3],
			[$large_list, $left_child . $right_child, $eager_main, null, 'ABF23', 1],
			[$partial_input, $record_sources, $eager_main, null, 'ABKTDC7', 2],
			[$lazy_throw, $problem . $failure . $left_child . $right_child, $eager_main, null, '4', 2],
			[str_replace('true=>4', 'false=>4', $lazy_throw), $problem . $failure . $left_child . $right_child, $eager_main, null, 'ABFEC7', 1],
			[$calls, $call_sources, $eager_main, null, 'B8AF82082A0BaaaD8', 2],
			[$calls, str_replace($swap, '', $call_sources), $eager_main, 'Unknown', '', 0],
			[$calls, str_replace('return 8;', 'return 9;', $call_sources), $eager_main, null, 'B8AF92092A0BaaaD8', 1],
			[$empty_receiver, $call_sources, $eager_main, null, '', 2],
			[str_replace('echo addTo(' . $v('n'), 'echo addTo(1', $calls), $call_sources, $eager_main, 'stable variable storage', '', 0],
			[$nested_factory, $failure . $nested_point, $nested_entry, null, '7DC', 4],
			[$nested_factory, $failure . str_replace($field, $field . str_replace('float', 'fixed_array<byte,4>', $z), $nested_point), $nested_entry, null, '7DC', 4],
			[$nested_factory, $failure, $nested_entry, 'Unsupported instance field type', '', 0],
			[$nested_factory, $failure . $nested_point, $nested_entry, null, '7DC', 4],
			[$class_functions, $class_decl, $class_entry, null, '11N', 4],
			[$class_functions . $require_ticket, $class_decl, $missing_ticket, null, '', 2],
			[$class_functions . str_replace('await maybeTicket(null)', 'null', $require_ticket), $class_decl,
				$missing_ticket, 'Required object cannot be null', '', 0],
			[str_replace('struct Envelope {', 'struct Envelope ' . ($flavor === flavor::cpp ? ': Inner' : 'extends Inner') . ' {',
				$nested_factory), $failure . $nested_point, $nested_entry, null, '7DC', 4],
			[$nested_factory, $failure . str_replace('public', 'private', $nested_point), $nested_entry, 'Inaccessible destructor', '', 0],
			[$nested_factory, $failure . $nested_point, $nested_entry, null, '7DC', 3],
			[$handler_fn . $unmatched, $handler_leaf, $handler_entry, null, 'HB3D1HB3D2U', 4],
			[$handler_fn . $unmatched, str_replace($right_child, '', $handler_leaf), $handler_entry, 'Unknown', '', 0],
			[$handler_fn . $unmatched, str_replace('return 3;', 'return 4;', $handler_leaf), $handler_entry, null, 'HB4D1HB4D2U', 1],
			[$handler_fn . $unmatched, str_replace('return 3;', 'throw new OtherFailure();', $handler_leaf),
				$handler_replacement, null, 'HBDR', 3],
			[$final_loop . $final_return, $final_sources, $final_entry, null, 'BTDFXBDFBDF3BDIO3DIOC', 3],
			[$final_loop . $final_return, str_replace($right_child, '', $final_sources), $final_entry, 'Unknown', '', 0],
			[$final_loop . $final_return, str_replace('return 3;', 'return 4;', $final_sources), $final_entry, null, 'BTDFXBDFBDF3BDIO4DIOC', 1],
			[$final_loop . $suspending_final, $final_sources, $final_entry, null, 'BTDFXBDFBDF3BDIBO3DIBOC', 2],
			[$replaced_return, $final_sources, $replaced_entry, null, 'BDC', 3],
			[$replaced_return, str_replace($right_child, '', $final_sources), $replaced_entry, 'Unknown', '', 0],
			[$replaced_return, str_replace('echo "B";', 'echo "E";', $final_sources), $replaced_entry, null, 'EDC', 1],
			[$guard_failure, $right_child, $guard_entry, null, 'BBF', 4],
			[$packet_relay, $packet_leaf, $packet_entry, null, $packet_output, 4],
			[$packet_relay, str_replace($packet, '', $packet_leaf), $packet_entry, 'Unknown', '', 0],
			[$packet_relay, str_replace('echo "P";', 'echo "Q";', $packet_leaf), $packet_entry, null,
				str_replace('P', 'Q', $packet_output), 1],
			[$numbered_final, $right_child, $eager_main, null, 'BIOBIO1', 4],
			[$exception_final, $handler_leaf, $exception_entry, null, 'BLOBR', 4],
		];
		foreach ($steps as $i => [$body,$leaf,$caller,$error,$stdout,$objects]) {
			if (isset($steps[$i][6])) {
				$options = isset($steps[$i][7]) ? ['async_task_methods' => $steps[$i][7]] : [];
				$config = json_encode($options + ['entry' => $paths[0], 'sources' => $paths,
					'dependencies' => ['runtime' => ['modules' => $steps[$i][6] ? ['numeric'] : []]]]);
				if (file_get_contents("$directory/module.json") !== $config) {
					file_put_contents("$directory/module.json", $config);
					touch("$directory/module.json", time() + 60 + $i);
				}
			}
			foreach ([$caller,$body,$leaf] as $j => $text) {
				$path = "$directory/$paths[$j]";
				if (file_get_contents($path) === $text) continue;
				file_put_contents($path, $text); touch($path, time() + 60 + $i);
			}
			$fresh = new Incremental_Project($directory, "$directory/fresh-params", $target, lowering: $backend);
			if ($error !== null) {
				$invalid_mode = ($steps[$i][7] ?? null) === 'invalid';
				$diagnostic = rejects(fn() => $project->run(), $error, $invalid_mode);
				verify($diagnostic === rejects(fn() => $project->run(), $error, $invalid_mode), "Diagnostic changed on retry at step $i");
				verify($diagnostic === rejects(fn() => $fresh->run(), $error, $invalid_mode), "Diagnostic differs from fresh compilation at step $i");
				continue;
			}
			$start = hrtime(true); $project->run(); $ms = (hrtime(true) - $start) / 1e6;
			$fresh->run();
			$files = artifacts("$directory/params");
			$fresh_files = artifacts("$directory/fresh-params");
			verify($files === $fresh_files, 'Async parameter artifacts differ from fresh compilation');
			if ($legacy) {
				foreach ($files as $path => $text) {
					if (str_ends_with($path, '.hpp') && str_contains($text, 'report_wait(')) {
						verify(!str_contains($text, 'async_'), 'Blocking-only export leaks async declarations');
					}
				}
				$tasks = array_filter($files, static fn(string $text): bool => str_contains($text, 'struct promise_type final'));
				$group = 'units/async_methods.cpp';
				$grouped = $project->session()->group_async_methods;
				verify(isset($files[$group]) === ($grouped && $tasks !== []), 'Grouped unit demand differs');
				foreach ($tasks as $task) verify(str_contains($task, '#include <scpp/async/frame.hpp>') !== $grouped, 'Task linkage differs');
				$manifest = json_decode(file_get_contents("$directory/params/manifest.json"), true);
				verify(in_array($group, $manifest['translation_units'], true) === isset($files[$group]), 'Grouped native input differs');
				$expected = match ($body) {
					$group_parent => 23, $three_parent => 3, $combined_relay => 2, $point_relay_only => 1, $enum_parent . $second_parent, $both => 2,
					$bool_parent, $weak_parent, $hash_parent, $byte_parent, $float_parent, $enum_parent, $point_parent, $vector_relay => 1,
					'' => $leaf === '' ? 0 : 1, default => null,
				};
				if ($expected !== null) verify(count($tasks) === $expected, "Task count $i: " . count($tasks));
				$all = implode("\n", $files);
				if ($caller === $near) verify(str_contains($all, 'co_return Jobs_ns_job_wait();') === ($body === $ns('Jobs', 'async ' . $job)),
					'Explicit wait in a coroutine must select the watched producer blocking bridge');
				verify(str_contains($all, 'sum_wait(') === ($i === 5), 'Blocking bridge demand differs');
				if ($i === 15 || $i === 17) verify(str_contains($all, 'read_value_(static_cast<::scpp::string&&>('), 'Blocking bridge must transfer its owned string');
				verify(!preg_match('/\btemplate\s*</', $all), 'App emits a template');
			}
			$runtime_error = match (true) {
				$caller === $missing_ticket || $body === $empty_receiver => "ownership_empty_access\n",
				$body === $boxed_write => "packed_integer_key_limit\n",
				$caller === $guard_entry || $body === $grid_write || $leaf === $removed_element => "sequence_index_out_of_range\n",
				$body === $boxed_walk => "boxed_expected_container\n",
				$leaf === ($large . $right_child) => "integer_cast_out_of_range\n",
				default => '',
			};
			$fixtures[$flavor->name . 'params_' . $i] = ['files' => $files, 'fresh_files' => $fresh_files, 'compiler_ms' => $ms,
				'objects' => $objects, 'exit' => $runtime_error === '' ? 8 : 1,
				'stderr' => $runtime_error, 'stdout_hex' => bin2hex($stdout)];
			if ($legacy && $i >= 74 && $i <= 81 && isset($argv[1])) {
				$publication = publish_task_payloads($project);
				verify($publication == publish_task_payloads($fresh), 'Payload publication differs from fresh compilation');
				$fixtures[$flavor->name . 'params_' . $i]['payloads'] = $publication;
			}
		}
	} finally {
		remove_tree($directory);
	}
}
if (isset($argv[1])) file_put_contents($argv[1], json_encode($fixtures, JSON_THROW_ON_ERROR));
echo "Async cross-file incremental recovery passed\n";
