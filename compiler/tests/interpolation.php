<?php

declare(strict_types=1);
require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../05_backend/emit_cpp/program.php';
require_once __DIR__ . '/../host/syntax.php';
require_once __DIR__ . '/../host/compilation.php';

use scpp\compiler\{flavor, source_file, Source_Frontend, entry_target, Project_Compiler,
	Incremental_Preparation, prepared_program, prepared_entry, Lowered_Cpp_Program, Program_Frontend, diagnostic, diagnostic_group};

function verify(bool $ok, string $message): void
{
	if (!$ok) {
		throw new RuntimeException($message);
	}
}

/** Verify the expected source diagnostic at an invalid call. */
function rejects(Closure $action, string $message): string
{
	try {
		$action();
	}
	catch (diagnostic|diagnostic_group $error) {
		verify(str_contains($error->getMessage(), $message), $error->getMessage());
		return $error->getMessage();
	}
	throw new RuntimeException('Expected rejection: ' . $message);
}

// PHP bootstrap extraction must preserve the output on both kinds of unsuccessful search.
$span_end = 123;
verify(\scpp\compiler\regex_find_span('/\Gx/', 'é!x', 2, $span_end) === -1 && $span_end === 123, 'Anchored miss');
foreach ([['/[/', 0], ['/./u', 1], ['//', -1], ['//', 99]] as [$pattern, $offset]) {
	try {
		\scpp\compiler\regex_find_span($pattern, 'é', $offset, $span_end);
	} catch (RuntimeException $error) {
		verify($span_end === 123, 'Failed span search modified end');
		continue;
	}
	throw new RuntimeException('Expected span search error');
}
verify(\scpp\compiler\regex_find_span('//', 'é', 2, $span_end) === 2 && $span_end === 2, 'Empty match at EOF');

/** Exercise the public virtual reset through the same base type as a preparation traversal. */
function reset_expression(scpp\compiler\ast_expression $node): void
{
	$node->reset_preparation();
}

$fixtures = [];
$target = new entry_target(31);
foreach ([flavor::cpp, flavor::php, flavor::js] as $flavor) {
	$prepare = static fn(string $source) => (new Source_Frontend())->prepare(new source_file('main', $source, $flavor), $target);
	$prepared = $prepare('echo "old"; return 8;');
	$node = $prepared->body()->statements[0]->values[0];
	$type = scpp\compiler\type_registry::string();
	verify($node instanceof scpp\compiler\ast_string_expression && $node->type_def() === $type && $node->bytes() === 'old',
		'Expected a prepared string literal');
	reset_expression($node);
	foreach (['type_def' => 'Expression type is not settled', 'bytes' => 'String is not decoded'] as $read => $expected) {
		try {
			$node->$read();
		}
		catch (LogicException $error) {
			verify($error->getMessage() === $expected, 'Unexpected reset diagnostic: ' . $error->getMessage());
			continue;
		}
		throw new RuntimeException('Reset left ' . $read . ' available');
	}
	$node->settle_bytes("new\0bytes");
	verify($node->type_def() === $type && $node->constant() === null && !$node->constant_known()
		&& $node->bytes() === "new\0bytes", 'String re-preparation retained stale facts');
	$decl = static fn(string $name, string $type, string $v) => match ($flavor) {
		flavor::cpp => "$type $name = $v;", flavor::php => '$' . "$name $type = $v;", flavor::js => "let $name: $type = $v;",
	};
	$var = static fn(string $name) => ($flavor === flavor::php ? '$' : '') . $name;
	$field = static fn(string $name) => match ($flavor) {
		flavor::php => '{$' . $name . '}', flavor::js => '${' . $name . '}', flavor::cpp => '{' . $name . '}',
	};
	$quote = static fn(string $text) => match ($flavor) {
		flavor::php => '"' . $text . '"', flavor::js => '`' . $text . '`', flavor::cpp => 'f"' . $text . '"',
	};
	$param = match ($flavor) {
		flavor::cpp => 'string greet(string who)', flavor::php => 'function greet(string $who): string',
		flavor::js => 'function greet(who: string): string',
	};
	$main = $param . '{return ' . $quote('Hi ' . $field('who') . '!') . ';}'
		. $decl('who', 'string', '"é\0"') . $decl('i', 'int', '-12') . $decl('b', 'byte', '255')
		. $decl('f', 'float', '-0.0') . $decl('ok', 'bool', 'true')
		. $decl('snap', 'string', $quote(implode('|', array_map($field, ['who', 'i', 'b', 'f', 'ok', 'who']))))
		. $var('who') . ' = ' . $quote('[' . $field('who') . ']') . ';'
		. 'echo ' . $var('snap') . ', greet(' . $var('who') . ');';
	[$escape, $bytes] = match ($flavor) {
		flavor::php => ['"\$i $i/{$i}x"', '$i -12/-12x'],
		flavor::js => ['`\${i} \` ${i}x`', '${i} ` -12x'],
		flavor::cpp => ['f"{{i}} {{{i}}}"', '{i} {-12}'],
	};
	$main .= 'echo ' . $escape . '; return 8;';
	$entry = $prepare($main);
	$report = \scpp\compiler\Syntax_Inspection::file($entry->file);
	$prepared = \scpp\compiler\Compilation_Inspection::program($entry);
	verify(str_contains(json_encode($report, JSON_THROW_ON_ERROR), '"interpolated_string"')
		&& str_contains(json_encode($prepared, JSON_THROW_ON_ERROR), '"format_bool_t"'), 'Interpolation inspection missing');
	foreach ($entry->body()->references as $ref) {
		if ($ref instanceof \scpp\compiler\ast_interpolation_name) {
			verify(substr($main, $ref->byte_start(), $ref->byte_end() - $ref->byte_start()) === $ref->name, 'Name span mismatch');
		}
	}
	$cpp = Lowered_Cpp_Program::standalone($entry);
	verify(str_contains($cpp, 'scpp::str::format_bool(') && str_contains($cpp, 'scpp::str::format_float64('), 'Expected generated casts');
	$fixtures[$flavor->name] = ['cpp' => $cpp, 'stdout_hex' => bin2hex("é\0|-12|255|-0|true|é\0Hi [é\0]!" . $bytes)];
	$null = $decl('x', 'null', 'null') . 'echo ' . $quote($field('x')) . '; return 8;';
	$fixtures[$flavor->name . '-null'] = ['cpp' => Lowered_Cpp_Program::standalone($prepare($null)), 'stdout_hex' => bin2hex('null')];
	foreach (['mixed' => '1', 'dynamic' => '1', 'vector<int>' => '[]'] as $type => $value) {
		if ($flavor === flavor::php && $type === 'mixed') continue;
		rejects(fn() => $prepare($decl('x', $type, $value) . 'echo ' . $quote($field('x')) . '; return 8;'), 'conversion');
	}
	if ($flavor === flavor::php) {
		$rows = <<<'SCPP'
$names hash<string,string> = ["name"=>"Ada"];
$nums hash<int,string> = ["year"=>2026];
$row mixed = ["ok"=>false, "n"=>1.5, "zero"=>0, "empty"=>"", "name"=>"Ada"];
SCPP;
		$template = <<<'SCPP'
"Hello {$names['name']} {$nums['year']} {$row['ok']}/{$row['n']}/{$row['zero']}/{$row['empty']}/{$row['name']}"
SCPP;
		$emit = static fn(string $body) => Lowered_Cpp_Program::standalone($prepare($body . 'return 8;'));
		$insertion = <<<'SCPP'
echo "{$row['key']}"; return 8;
SCPP;
		rejects(fn() => $prepare('$row dynamic=[];' . $insertion), 'Keyed interpolation requires a hash or mixed row');
		$wrong_key = '$row hash<string,int>=[];' . $insertion;
		try {
			$prepare($wrong_key);
			throw new RuntimeException('String interpolation key accepted by integer-key hash');
		}
		catch (diagnostic $error) {
			verify(str_contains($error->getMessage(), 'Hash key requires int64') && $error->offset === strpos($wrong_key, "'key'"),
				'Expected ordinary key diagnostic at the interpolation key');
		}
		$stream = $emit($rows . "echo $template;");
		verify(substr_count($stream, '.at(') === 2 && substr_count($stream, '.source_require(') === 5
			&& strrpos($stream, '.source_require(') < strpos($stream, 'scpp::echo_string('), 'Echo repeated or delayed a lookup');
		$message = 'Hello Ada 2026 false/1.5/0//Ada';
		$fixtures['php-keys'] = ['cpp' => $emit($rows . "echo $template; " . '$copy = ' . "$template; echo " . '$copy;'),
			'stdout_hex' => bin2hex($message . $message)];
		foreach (['typed-miss' => ['$row hash<string,string> = ["ok"=>"good"];', 'catch_out_of_range'],
			'mixed-miss' => ['$row mixed = ["ok"=>"good"];', 'catch_out_of_range'],
			'mixed-null' => ['$row mixed = ["ok"=>"good", "bad"=>null];', 'catch_runtime_error'],
			'mixed-table' => ['$row mixed = ["ok"=>"good", "bad"=>[]];', 'catch_runtime_error']] as $case => [$source, $exception]) {
			$bad = <<<'SCPP'
echo "prefix {$row['ok']} middle {$row['bad']}";
SCPP;
			$fixtures['php-' . $case] = $case === 'mixed-null'
				? ['cpp' => $emit($source . $bad), 'stdout_hex' => bin2hex('prefix good middle null')]
				: ['cpp' => $emit($source . $bad), 'stdout_hex' => '',
				$exception => match ($case) {
					'typed-miss' => 'hash_missing_key',
					'mixed-miss' => 'boxed_missing_key',
					default => 'boxed_scalar_kind',
				}];
		}
	}
	$plain = match ($flavor) {
		flavor::php => "'\$missing'", flavor::js => '"${missing}"', flavor::cpp => '"{missing}"',
	};
	$fixtures[$flavor->name . '-plain'] = ['cpp' => Lowered_Cpp_Program::standalone($prepare("echo $plain; return 8;")),
		'stdout_hex' => bin2hex(substr($plain, 1, -1))];
	$single = $decl('v', 'string', '"abc"') . $decl('copy', 'string', $quote($field('v')))
		. $var('v') . ' = "changed"; echo ' . $var('copy') . '; return 8;';
	$fixtures[$flavor->name . '-single'] = ['cpp' => Lowered_Cpp_Program::standalone($prepare($single)), 'stdout_hex' => bin2hex('abc')];
	$legacy_name = $flavor === flavor::php ? '$v' : $field('v');
	rejects(fn() => $prepare('global ' . $decl('v', 'int', '1') . 'echo ' . $quote($legacy_name) . '; return 8;'), 'Unknown interpolation local');
	$nonfinite = $decl('v', 'float', '1e300 * 1e300') . 'echo ' . $quote($field('v')) . '; return 8;';
	$fixtures[$flavor->name . '-nonfinite'] = ['cpp' => Lowered_Cpp_Program::standalone($prepare($nonfinite)),
		'stdout_hex' => bin2hex('inf')];
	$unknown = 'echo ' . $quote('é ' . $field('missing')) . '; return 8;';
	try {
		$prepare($unknown);
		throw new RuntimeException('Unknown interpolation accepted');
	}
	catch (diagnostic $error) {
		verify($error->offset === strpos($unknown, $flavor === flavor::php ? '$missing' : 'missing'), 'Wrong interpolation diagnostic position');
	}
	if ($flavor !== flavor::php) {
		foreach (['x[0]', 'x()', 'x + 1', 'x.y'] as $unsupported) {
			rejects(fn() => $prepare('echo ' . $quote($field($unsupported)) . '; return 8;'), 'interpolation');
		}
	}
	$function = static fn(string $type, string $name, string $body) => ($flavor === flavor::cpp
		? "$type $name()" : "function $name(): $type") . '{' . $body . '}';

	$dir = sys_get_temp_dir() . '/scpp-interpolation-' . bin2hex(random_bytes(8));
	mkdir($dir);
	try {
		$lib = "$dir/lib." . $flavor->source_extension();
		file_put_contents("$dir/module.json", '{}');
		$init = match ($flavor) {
			flavor::php => '$v = word();', flavor::cpp => 'auto v = word();', flavor::js => 'let v = word();',
		};
		file_put_contents("$dir/main." . $flavor->source_extension(), $init . 'echo ' . $quote('[' . $field('v') . ']') . '; return 8;');
		$valid = $function('bool', 'word', 'return false;');
		$compiler = new Project_Compiler();
		$session = null;
		$root = null;
		$revision = time();
		foreach ([$valid, $function('float', 'word', 'return 8.25;'), $function('dynamic', 'word', 'return 8;'),
			'retry', null, $function('string', 'word', 'return "é\0";'), $valid] as $step => $body) {
			if ($body !== 'retry') {
				if ($body === null) {
					unlink($lib);
				}
				else {
					file_put_contents($lib, $body);
					touch($lib, ++$revision);
				}
				$session = $compiler->frontend($dir, $session);
			}
			$root ??= $session->entry->entry->ast;
			verify($session->entry->entry->ast === $root, 'Unchanged caller was reparsed');
			if (in_array($step, [2, 3, 4], true)) {
				$error = $step === 4 ? 'Unknown function' : 'conversion';
				$actual = rejects(fn() => Incremental_Preparation::prepare($session, $target), $error);
				$sources = array_map(static fn($file) => $file->source(), $session->files());
				$expected = rejects(fn() => (new Program_Frontend())->prepare_sources($session->entry_key(), $sources, $target), $error);
				verify($actual === $expected, 'Incremental and fresh diagnostics differ');
				continue;
			}
			Incremental_Preparation::prepare($session, $target);
			$files = $session->files();
			$code = Lowered_Cpp_Program::emit(new prepared_program($session->entry_key(), $files, new prepared_entry($root, $target), $session))->files;
			$sources = array_map(static fn($file) => $file->source(), $files);
			$fresh = (new Program_Frontend())->prepare_sources($session->entry_key(), $sources, $target);
			verify($code === Lowered_Cpp_Program::emit($fresh)->files, 'Incremental and fresh interpolation lowering differ');
			$fixtures[$flavor->name . '-incremental-' . $step] = ['files' => $code, 'stdout_hex' => bin2hex([0 => '[false]', 1 => '[8.25]', 5 => "[é\0]", 6 => '[false]'][$step])];
		}
	}
	finally {
		foreach (glob($dir . '/*') as $file) {
			unlink($file);
		}
		rmdir($dir);
	}
}
if (isset($argv[1])) {
	file_put_contents($argv[1], json_encode($fixtures, JSON_THROW_ON_ERROR));
}
echo "Scalar interpolation and incremental recovery passed\n";
