<?php
declare(strict_types=1);
require_once __DIR__ . '/../boot.php';
use scpp\compiler\{ast_interpolation_name, Stringable_Contract, Source_Frontend, entry_target, flavor, source_file, type_registry, value_conversion};

$code = 'class Label implements Stringable { public override function to_string():string {return "L";} }
class Lookalike { public function to_string():string {return "L";} } return 0;';
$file = (new Source_Frontend())->prepare(new source_file('main', $code, flavor::php), new entry_target(31))->file;
$scope = $file->scope->parent;
$nominal = $scope->stringable->methods['to_string'];
foreach (['Label' => $nominal, 'Lookalike' => null] as $name => $expected) {
	if (Stringable_Contract::target($file->declarations['class:' . $name]->type_definition(), $scope) !== $expected) {
		throw new RuntimeException("Wrong nominal formatting target for $name");
	}
}
foreach (['string', 'int', 'bool', 'byte', 'float', 'text_builder', 'string_parts_builder'] as $name) {
	$type = type_registry::resolve($name);
	$target = Stringable_Contract::target($type, $scope);
	if ($target === null || $target !== $type->runtime_method('to_string') || $target->return_type_def() !== type_registry::string()) {
		throw new RuntimeException("Wrong native formatting target for $name");
	}
}
if (Stringable_Contract::target(type_registry::specialize('vector', type_registry::integer()), $scope) !== null) {
	throw new RuntimeException('Collection formatting must await the collection contract');
}
$entry = (new Source_Frontend())->prepare(new source_file('main',
	'class Label implements Stringable { public override function to_string():string {return "L";} } '
	. '$label = new Label(); $flag = false; echo $label, (string)$label, "$label", (string)$flag, "$flag";',
	flavor::php), new entry_target(31));
$echo = $entry->body()->statements[2];
$parts = static fn($expression) => array_values(array_filter($expression->parts, static fn($part) => $part instanceof ast_interpolation_name));
$formatter = $echo->text_formats[0]->formatter;
if ($formatter === null || $formatter !== $echo->values[1]->text_format->formatter
	|| $formatter !== $parts($echo->values[2])[0]->text_format->formatter) {
	throw new RuntimeException('All three consumers must retain the same resolved Stringable method');
}
if ($echo->values[3]->text_format->conversion !== value_conversion::format_bool_t
	|| $parts($echo->values[4])[0]->text_format->conversion !== value_conversion::format_bool_t) {
	throw new RuntimeException('Owned text consumers must retain the same scalar formatter');
}
foreach (['echo $v;', 'echo "<$v>";', '$s=(string)$v;'] as $consumer) {
	$source = 'class Lookalike {public function to_string():string{return "L";}} $v=new Lookalike();' . $consumer;
	try {
		(new Source_Frontend())->prepare(new source_file('main', $source, flavor::php), new entry_target(31));
		throw new RuntimeException("Accepted an implicit formatter without opt-in: $consumer");
	} catch (\scpp\compiler\diagnostic $e) {
		if (!str_contains($e->getMessage(), 'Lookalike')) throw $e;
	}
}
