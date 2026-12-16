<?php

declare(strict_types=1);
require_once ($argv[1] ?? __DIR__ . '/../boot.php');
require_once __DIR__ . '/../05_backend/emit_cpp/program.php';
use scpp\compiler\{Lowered_Cpp_Program, value_conversion, Source_Frontend, entry_target, flavor, source_file, diagnostic, diagnostic_group, type_registry, Incremental_Project};

/** Compare admission and the selected checked conversion on the complete source path for this storage context. */
function implicit_body(string $source, string $target, string $context): ?int
{
	$is_result = str_starts_with($source, 'result');
	$input = $is_result ? '' : "$source &\$v";
	$prefix = $is_result ? "function produce(): $source { throw new Exception(\"producer\"); } " : '';
	$init = $is_result ? "\$v $source = produce(); " : '';
	$parameters = $input === '' ? "$target &\$x" : "$input, $target &\$x";
	$body = $prefix . match ($context) {
		'init' => "function f($input): $target { $init\$x $target = \$v; return \$x; }",
		'assign' => "function f($parameters): void { $init\$x = \$v; }",
		'arg' => "function sink($target \$x): void {} function f($input): void { {$init}sink(\$v); }",
		'return' => "function f($input): $target { {$init}return \$v; }",
	};
	try {
		$entry = (new Source_Frontend())->prepare(new source_file('implicit', $body . 'return 8;', flavor::php), new entry_target(31));
	} catch (diagnostic|diagnostic_group $error) {
		return null;
	}
	$functions = $entry->file->functions();
	$first = $functions[array_key_last($functions)]->body()->statements[(int)$is_result];
	return match ($context) {
		'init' => $first->initialization(),
		'arg' => $first->value->conversion(0),
		default => $first->conversion(),
	};
}

foreach (['mixed', 'dynamic'] as $box) {
	if (implicit_body($box, '?vector<string>', 'arg') !== null) throw new RuntimeException("Box supplied an unsupported vector payload");
	foreach (['init', 'assign', 'arg', 'return'] as $context) {
		$conversion = implicit_body($box, '?string', $context);
		if ($conversion === null || ($conversion === value_conversion::boxed_nullable_argument) !== ($context === 'arg')) {
			throw new RuntimeException("Unexpected boxed null handling in $context");
		}
	}
	// The lowered call preserves a missing value. Typed writes take the checked payload path.
	$source = "function sink(?string \$x):void {} function f($box &\$v):void {sink(\$v);} "
		. "function make($box &\$v):?string {\$x ?string = \$v; \$x = \$v; return \$v;} return 8;";
	$entry = (new Source_Frontend())->prepare(new source_file('nullable-box', $source, flavor::php), new entry_target(31));
	$cpp = Lowered_Cpp_Program::standalone($entry);
	if (substr_count($cpp, 'box.kind() == scpp::boxed_kind::null') !== 1
		|| !str_contains($cpp, "boxed_{$box}_typed_destination_string(")
		|| !str_contains($cpp, "boxed_{$box}_assignment_string(")) {
		throw new RuntimeException('Unexpected lowered nullable conversion for ' . $box);
	}
}

// Passing a carrier across numeric domains is a separate choice from converting a plain payload.
if (implicit_body('result<int>', '?float', 'arg') !== null || implicit_body('result<int>', 'result<bool>', 'arg') !== null) {
	throw new RuntimeException('Call accepted a different carrier payload type');
}

foreach ([
	['$r result<int> = 0; is_int($r);', 'is_int requires a type with a PHP kind'],
	['function sink(int &$value): void {} $r result<int> = 0; sink($r);', 'Reference argument requires exact storage type'],
	['function sink(const vector<string> &$value): void {} $v vector<string> = []; $r result<vector<string>> = $v; sink($r);',
		'Reference argument requires exact storage type'],
	['$r result<float> = 0.0; $x = $r ?? 1;', 'Coalescing requires a nullable payload'],
	['$r result<int> = 0; $n nullable<int> = 1; $x = $r ?? $n;', 'Coalescing requires a nullable payload'],
	['$r result_or_false<int> = false_sentinel; $x = $r ?? 1;', 'Coalescing requires a nullable payload'],
	['$v vector<string> = []; $r result<vector<string>> = $v; foreach ($r as &$item) {}',
		'Writable foreach requires a named local or parameter of vector or hash type'],
] as [$source, $expected]) {
	try {
		(new Source_Frontend())->prepare(new source_file('result-boundary', $source . ' return 8;', flavor::php), new entry_target(31));
	} catch (diagnostic|diagnostic_group $error) {
		if (!str_contains($error->getMessage(), $expected)) throw $error;
		continue;
	}
	throw new RuntimeException('Expected Result boundary diagnostic: ' . $expected);
}

foreach (['int', 'bool', 'string', 'float', 'mixed', 'dynamic'] as $payload) {
	foreach (['nullable', 'result', 'result_or_false', 'result_or_bool'] as $family) {
		$carrier = type_registry::specialize($family, type_registry::resolve($payload));
		if ($carrier === null) continue;
		if ($payload === 'bool' && str_starts_with($family, 'result_or_')) {
			if (implicit_body("$family<bool>", 'bool', 'init') !== null) throw new RuntimeException('Overlapping sentinel admitted');
			continue;
		}
		foreach (['init', 'assign', 'arg', 'return'] as $context) {
			$copy = implicit_body("$family<$payload>", "$family<$payload>", $context);
			$whole = $family === 'nullable' || $context === 'init' || $context === 'return';
			if ($copy !== ($whole ? value_conversion::identity : null)) throw new RuntimeException("State copy failed in $context");
		}
		if (!$carrier->accepts_empty()) {
			foreach ([$payload, "?$payload"] as $input) {
				if ($input[0] === '?' && type_registry::specialize('nullable', type_registry::resolve($payload)) === null) continue;
				if (implicit_body($input, "$family<$payload>", 'arg') !== null) throw new RuntimeException("Implicit result argument from $input");
			}
			foreach (['nullable', 'result', 'result_or_false', 'result_or_bool'] as $other) {
				if ($other === $family || type_registry::specialize($other, type_registry::resolve($payload)) === null) continue;
				$conversion = implicit_body("$family<$payload>", "$other<$payload>", 'arg');
				$expected = false;
				if (($conversion !== null) !== $expected || ($conversion !== null && !($conversion & value_conversion::EXTRACT))) {
					throw new RuntimeException("Unexpected carrier call from $family<$payload> to $other<$payload>");
				}
			}
		}
		foreach (['bool', 'int', 'byte', 'float', 'string', 'mixed', 'dynamic'] as $target) {
			foreach (['init', 'assign', 'arg', 'return'] as $context) {
				$expected = $carrier->implicit_extraction() && ($family === 'nullable'
					? implicit_body($payload, $target, $context) !== null : $context === 'init' && $payload === $target);
				$conversion = implicit_body("$family<$payload>", $target, $context);
				$box_nullable = $family === 'nullable' && in_array($target, ['mixed', 'dynamic'], true);
				$wrong_transport = $conversion !== null && ($box_nullable
					? $conversion !== value_conversion::box_nullable
					: !($conversion & value_conversion::EXTRACT));
				if (($conversion !== null) !== $expected || $wrong_transport) {
					throw new RuntimeException("Unexpected implicit $context from $family<$payload> to $target");
				}
			}
		}
	}
}

/** Compare a retained nullable-key use with a fresh project after a provider change. */
function verify_nullable_key_recovery(): void
{
	$root = sys_get_temp_dir() . '/scpp-nullable-key-' . bin2hex(random_bytes(8));
	mkdir($root);
	try {
		file_put_contents("$root/module.json", '{"sources":["main.phs","provider.phs"]}');
		file_put_contents("$root/main.phs", <<<'PHS'
$names hash<int,string> = ["" => 42];
$key = lookup_key();
if ($key !== null) { echo $names[$key]; }
PHS);
		$stamp = time();
		$provider = static function (string $body) use ($root, &$stamp): void {
			file_put_contents("$root/provider.phs", $body);
			touch("$root/provider.phs", ++$stamp);
		};
		$provider('function lookup_key(): ?string { return ""; }');
		$retained = new Incremental_Project($root, "$root/out", new entry_target(31));
		$nullable_string = type_registry::specialize('nullable', type_registry::resolve('string'));
		if (!$nullable_string->implicit_extraction()) {
			try {
				$retained->run();
			} catch (diagnostic|diagnostic_group $error) {
				if (!str_contains($error->getMessage(), 'Hash key requires string')) throw $error;
				return;
			}
			throw new RuntimeException('Nullable key accepted with explicit-only extraction metadata');
		}
		$retained->run();
		$entry = $retained->session()->entry->entry->ast;
		$provider('function lookup_key(): ?int { return 0; }');
		$fresh = new Incremental_Project($root, "$root/fresh", new entry_target(31));
		foreach ([$retained, $fresh] as $project) {
			try {
				$project->run();
				throw new RuntimeException('Nullable key accepted after its provider changed to int');
			} catch (diagnostic|diagnostic_group $error) {
				if (!str_contains($error->getMessage(), 'Hash key requires string')) throw $error;
			}
		}
		$provider('function lookup_key(): ?string { return null; }');
		$retained->run();
		$fresh->run();
		foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/out", FilesystemIterator::SKIP_DOTS)) as $file) {
			if (!in_array($file->getExtension(), ['hpp', 'cpp'], true)) continue;
			$suffix = substr($file->getPathname(), strlen("$root/out"));
			if (file_get_contents($file->getPathname()) !== file_get_contents("$root/fresh$suffix")) {
				throw new RuntimeException("Nullable key recovery differs for $suffix");
			}
		}
		if ($retained->session()->entry->entry->ast !== $entry || $retained->run()['preparation']['prepared'] !== 0) {
			throw new RuntimeException('Nullable key recovery did not retain and reuse the caller');
		}
	} finally {
		$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
		foreach ($files as $item) {
			if ($item->isDir()) rmdir($item->getPathname());
			else unlink($item->getPathname());
		}
		rmdir($root);
	}
}

verify_nullable_key_recovery();
