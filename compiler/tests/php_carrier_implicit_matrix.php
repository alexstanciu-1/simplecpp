<?php

declare(strict_types=1);
require_once ($argv[1] ?? __DIR__ . '/../boot.php');
require_once __DIR__ . '/../05_backend/emit_cpp/program.php';
use scpp\compiler\{Lowered_Cpp_Program, value_conversion, Source_Frontend, entry_target, flavor, source_file, diagnostic, diagnostic_group, type_registry};

/** Compare admission and the selected checked conversion on the complete source path for this storage context. */
function implicit_body(string $source, string $target, string $context): ?int
{
	$body = match ($context) {
		'init' => "function f($source &\$v): $target { \$x $target = \$v; return \$x; }",
		'assign' => "function f($source &\$v, $target &\$x): void { \$x = \$v; }",
		'arg' => "function sink($target \$x): void {} function f($source &\$v): void { sink(\$v); }",
		'return' => "function f($source &\$v): $target { return \$v; }",
	};
	try {
		$entry = (new Source_Frontend())->prepare(new source_file('implicit', $body . 'return 8;', flavor::php), new entry_target(31));
	} catch (diagnostic|diagnostic_group $error) {
		return null;
	}
	$functions = $entry->file->functions();
	$first = $functions[array_key_last($functions)]->body()->statements[0];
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

foreach (['int', 'bool', 'string', 'float', 'mixed', 'dynamic'] as $payload) {
	foreach (['nullable', 'result', 'result_or_false', 'result_or_bool'] as $family) {
		$carrier = type_registry::specialize($family, type_registry::resolve($payload));
		if ($carrier === null) continue;
		foreach (['init', 'assign', 'arg', 'return'] as $context) {
			$copy = implicit_body("$family<$payload>", "$family<$payload>", $context);
			if ($copy === null || $copy !== value_conversion::identity) throw new RuntimeException("State copy failed in $context");
		}
		if (!$carrier->accepts_empty()) {
			foreach ([$payload, "?$payload"] as $input) {
				if ($input[0] === '?' && type_registry::specialize('nullable', type_registry::resolve($payload)) === null) continue;
				if (implicit_body($input, "$family<$payload>", 'arg') !== null) throw new RuntimeException("Implicit result argument from $input");
			}
			foreach (['nullable', 'result', 'result_or_false', 'result_or_bool'] as $other) {
				if ($other === $family || type_registry::specialize($other, type_registry::resolve($payload)) === null) continue;
				$conversion = implicit_body("$family<$payload>", "$other<$payload>", 'arg');
				$expected = $other === 'nullable' && $carrier->implicit_extraction();
				if (($conversion !== null) !== $expected || ($conversion !== null && !($conversion & value_conversion::EXTRACT))) {
					throw new RuntimeException("Unexpected carrier call from $family<$payload> to $other<$payload>");
				}
			}
		}
		foreach (['bool', 'int', 'byte', 'float', 'string', 'mixed', 'dynamic'] as $target) {
			foreach (['init', 'assign', 'arg', 'return'] as $context) {
				$expected = $carrier->implicit_extraction() && implicit_body($payload, $target, $context) !== null;
				$conversion = implicit_body("$family<$payload>", $target, $context);
				if (($conversion !== null) !== $expected || ($conversion !== null && !($conversion & value_conversion::EXTRACT))) {
					throw new RuntimeException("Unexpected implicit $context from $family<$payload> to $target");
				}
			}
		}
	}
}
