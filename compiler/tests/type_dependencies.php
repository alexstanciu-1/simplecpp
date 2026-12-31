<?php

declare(strict_types=1);

namespace scpp\compiler;

require_once __DIR__ . '/../tools/type_dependency_scan.php';

/** @param array[] $expected All sites, including repeated uses within a single scope. */
function check_sites(string $source, array $expected /** list<array{uint64,string,string,string}> */): void
{
	$actual = type_dependency_sites($source);
	if ($actual !== $expected) {
		throw new \RuntimeException("Expected " . var_export($expected, true) . "\nFound " . var_export($actual, true));
	}
}

check_sites(<<<'SOURCE'
<?php
namespace scpp\compiler;
use scpp\compiler\{type_int64 as Number, vector_type_definition as Sequence};
final class Probe
{
	private ?Sequence $items;
	public function inspect(Number $value): bool
	{
		$kind = \scpp\compiler\type_string::class;
		if ($this->items instanceof Sequence) {
			return $value === Number /* canonical */ ::instance();
		}
		return $value === Number::instance();
	}
}
$generated = type_hash_int64_string::instance();
SOURCE, [
	[3, '<file>', 'import', 'type_int64'],
	[3, '<file>', 'import', 'vector_type_definition'],
	[6, 'Probe', 'hint', 'vector_type_definition'],
	[7, 'Probe::inspect', 'hint', 'type_int64'],
	[9, 'Probe::inspect', 'class-constant', 'type_string::class'],
	[10, 'Probe::inspect', 'instanceof', 'vector_type_definition'],
	[11, 'Probe::inspect', 'static-call', 'type_int64::instance'],
	[13, 'Probe::inspect', 'static-call', 'type_int64::instance'],
	[16, '<file>', 'static-call', 'type_hash_int64_string::instance'],
]);

check_sites(<<<'SOURCE'
<?php
function accepts(type_definition $type): bool
{
	return $type->is_hash_of_string() || is_vector($type)
		|| $type === type_registry::integer()
		|| $type === type_registry::resolve('string')
		|| $type->name === 'vector<int>';
}
function is_vector(type_definition $type): bool
{
	return $type instanceof vector_type_definition;
}
SOURCE, [
	[4, 'accepts', 'predicate', 'is_hash_of_string'],
	[4, 'accepts', 'predicate', 'is_vector'],
	[5, 'accepts', 'registry', 'type_registry::integer'],
	[6, 'accepts', 'registry', 'type_registry::resolve(string)'],
	[7, 'accepts', 'name', 'vector<int>'],
	[11, 'is_vector', 'instanceof', 'vector_type_definition'],
]);

// A brace emitted after interpolation is data, even when it occupies a complete token.
check_sites(<<<'SOURCE'
<?php
class Emitter {
	public function first($id) { return "{$id}{"; }
	public function second($type) { return $type instanceof vector_type_definition; }
}
SOURCE, [[4, 'Emitter::second', 'instanceof', 'vector_type_definition']]);

// A generator fragment may omit the PHP opening tag.
check_sites('function build(): ?weak_hash_type { return new weak_hash_type($key); }', [
	[1, 'build', 'hint', 'weak_hash_type'],
	[1, 'build', 'new', 'weak_hash_type'],
]);

// The earlier file's import cannot turn an ordinary user class into a concrete type.
check_sites(<<<'SOURCE'
<?php
/** @var type_vector_string $example */
function visit(type_definition $type, type_definition $peer, string $label): bool
{
	// $type instanceof vector_type_definition
	$example = 'type_string::instance()';
	$message = "is_hash_of_string() for $label";
	diagnose($type->name, 'string');
	if ($type === $peer) return true;
	$other = Number::instance();
	return $type instanceof iterable_type && $type->iteration_value_type() === $other;
}
SOURCE, []);

echo "Type dependency scanner checks passed\n";
