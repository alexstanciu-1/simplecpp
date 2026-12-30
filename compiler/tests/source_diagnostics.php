<?php

declare(strict_types=1);

use scpp\compiler\{diagnostic, diagnostic_group, entry_target, flavor, Program_Frontend, Program_Preparation,
	source_file, Source_Frontend, type_availability, type_registry};

require_once __DIR__ . '/../boot.php';

/** The marker identifies the attempted operation independently of the rendered diagnostic. */
function reject_at(string $marked, string $message, type_availability $availability = new type_availability()): void
{
	[$before, $after] = explode('@', $marked);
	$source = new source_file('client.phs', $before . $after, flavor::php);
	try {
		$file = (new Source_Frontend())->collect($source, availability: $availability);
		Program_Preparation::prepare('main', ['main' => $file], new entry_target(31));
	}
	catch (diagnostic|diagnostic_group $failure) {
		$errors = $failure instanceof diagnostic_group ? $failure->diagnostics : [$failure];
		$error = $errors[0];
		if ((count($errors) !== 1) || ($error->source !== $source) || ($error->offset !== strlen($before))
			|| ($error->message_text !== $message)) {
			throw $failure;
		}
		return;
	}
	throw new RuntimeException("Expected $message in $marked");
}

$library = (new type_availability())->with_library('records', []);
$exports = (new Source_Frontend())->collect(new source_file('exports.phs',
	'export data struct Box<T> {public T $value;} export data struct Point {public int $value;}', flavor::php), availability: $library);
foreach (['class:Box', 'class:Point'] as $name) {
	if (!$exports->declarations[$name]->exported) throw new RuntimeException('Library must export ' . $name);
}
reject_at('export @data class Point {}', 'Expected data struct export', $library);
reject_at('export @struct Point {}', 'Expected individual function export', $library);
reject_at('@export data struct Box<T> {public T $value;}', 'Expected a library module for export');

foreach (['json_document', 'json_pull_reader'] as $name) {
	$reason = "Type $name requires module runtime-json";
	$signature = "function consume(\n    @$name \$x):void {}\nreturn 0;";
	reject_at($signature, $reason);
	reject_at("function nested(vector<@$name> \$x):void {}\nreturn 0;", $reason);
	reject_at("namespace App {\n@use $name as Handle;\nreturn 0; }", $reason);

	$selected = new type_availability(['runtime-json']);
	if (type_registry::resolve($name) === null) {
		reject_at($signature, "Type $name is not published by installed module runtime-json", $selected);
		// A diagnostic hint must never reserve the name in a reduced publication.
		$text = "struct $name { public int \$value; }\n" . str_replace('@', '', $signature);
		(new Source_Frontend())->prepare(new source_file('local.phs', $text, flavor::php), new entry_target(31));
		(new Program_Frontend())->prepare_sources('main', [
			'main' => new source_file('main', "namespace App; use $name as call_it; return call_it();", flavor::php),
			'lib' => new source_file('lib', "function $name():int {return 1;}", flavor::php),
		], new entry_target(31));
	}
	else {
		$source = new source_file('enabled.phs', str_replace('@', '', $signature), flavor::php);
		$file = (new Source_Frontend())->collect($source, availability: $selected);
		Program_Preparation::prepare('main', ['main' => $file], new entry_target(31));
	}
}
reject_at('function f(@json_unrelated $x):void {} return 0;', 'Unknown or unsupported parameter type: json_unrelated');
reject_at('function f(?@uint32 $x):void {} return 0;', 'Type uint32 requires module runtime-numeric');

$record = "struct S { public int \$value; }\n";
$cause = 'unique<S> (Element requires Copyable)';
reject_at($record . 'function f<T>():int {return 1;} f<@unique<S>>(); return 0;',
	"Generic argument must satisfy implicit Element: $cause");
reject_at($record . 'function f<T>(T $x):int {return 1;} function g(unique<S> $x):int {return f(@$x);} return 0;',
	"Generic argument must satisfy implicit Element: $cause");
reject_at($record . 'data struct Box<T>{public T $item;} function g(Box<@unique<S>> $x):void {} return 0;',
	"Generic record argument must satisfy implicit Element: $cause");
reject_at($record . 'function g(buffer<@unique<S>> $x):void {} return 0;',
	"Buffer element must satisfy Element: $cause");
reject_at('function f<T>():int where T: HashKey {return 1;} f<@float>(); return 0;',
	'Generic argument must satisfy HashKey: float64 (missing hash key policy)');
reject_at('function f<T>():int where T: Integer {return 1;} f<@string>(); return 0;',
	'Generic argument must satisfy Integer: string (requires an arithmetic integer type)');
reject_at('function f<T>(T $x):void where T: Copyable { $slots buffer<@T>; } return 0;',
	'Buffer element must satisfy Element: T');
