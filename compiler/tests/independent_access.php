<?php

declare(strict_types=1);

namespace scpp\compiler;

require_once __DIR__ . '/../boot.php';

/** An existing integer slot can be updated without any empty construction operation. */
final class existing_slots implements indexed_mutation_type
{
	use checked_indexed_mutation;
	use collection_keyed_store;

	public function prepare_key(ast_expression $key): void
	{
		if ($key->type_def() !== type_registry::integer()) throw new \LogicException('Expected an integer index');
	}

	public function prepare_index(ast_index_expression $value): void
	{
		$this->prepare_key($value->index);
		$value->settle_element($this->write_type());
	}

	public function write_type(): type_definition
	{
		return type_registry::integer();
	}

	public function lower_cpp_key(ast_expression $syntax, string $key): string
	{
		return $key;
	}

	public function lower_cpp_index(ast_expression $key, string $receiver, string $index): string
	{
		return "$receiver.at($index)";
	}

	public function lower_cpp_write(string $receiver, string $key, string $value): string
	{
		return "$receiver.at($key) = $value";
	}
}

/** An external record source supplies ordinary reads without append or stable slot access. */
final class record_reader implements native_sequence_reader_type
{
	/** PROPERTIES */
	private record_type_definition $element;

	/** CONSTRUCTOR */
	public function __construct(record_type_definition $element)
	{
		$this->element = $element;
	}

	/** METHODS */
	public function collection_element(): type_definition
	{
		return $this->element;
	}

	public function cardinality_result(collection_cardinality $operation): ?type_definition
	{
		return $operation === collection_cardinality::count ? type_registry::integer() : null;
	}

	public function lower_cpp_cardinality(collection_cardinality $operation, string $receiver): string
	{
		if ($operation !== collection_cardinality::count) throw new \LogicException('Only count is admitted');
		return "$receiver.length()";
	}

	public function lower_cpp_element_read(string $receiver, string $index): string
	{
		return "$receiver.fetch($index)";
	}
}

function verify_access(bool $condition, string $message): void
{
	if (!$condition) throw new \RuntimeException($message);
}

$slots = new existing_slots();
verify_access($slots instanceof index_read_type && $slots instanceof index_replace_type
	&& !$slots instanceof indexed_collection_type && !$slots instanceof inserting_index_store_type,
	'Updating an existing slot requires read and replacement only');
$key = new ast_integer_expression(2, 3);
$key->settle_integer(0);
$read = new ast_index_expression(new ast_name_expression('slots', 0, 1), $key, 4);
$slots->prepare_index($read);
verify_access($read->type_def() === type_registry::integer()
	&& $slots->lower_cpp_mutation_read($key, 'slots', 'i') === 'slots.at(i)'
	&& $slots->lower_cpp_replace($key, 'slots', 'i', 'next') === 'slots.at(i) = next;',
	'Existing slot access lost its prepared value or checked read and replacement');

verify_access(is_a(native_sequence_type::class, native_sequence_reader_type::class, true)
	&& is_a(native_sequence_type::class, appendable_collection_type::class, true),
	'Native sequence providers must publish traversal and append together');
$entry = (new Source_Frontend())->prepare(new source_file('independent_access.phs',
	'struct Row { public int $value; } function inspect(vector<Row> $rows): void {} return 0;',
	flavor::php), new entry_target(31));
$vector = $entry->file->functions()[0]->parameters[0]->type_def();
verify_access($vector instanceof native_sequence_type && $vector instanceof native_sequence_reader_type
	&& $vector instanceof appendable_collection_type, 'Published vector lost native traversal or append');
$reader = new record_reader($vector->collection_element());
verify_access(!$reader instanceof native_sequence_type && !$reader instanceof appendable_collection_type,
	'Read access must not grant append');
$walk = Cpp_Record_Encoding::vector_walk($reader, 'rows');
verify_access(str_contains($walk, 'rows.length()') && str_contains($walk, 'rows.fetch(i)')
	&& !str_contains($walk, 'stable_record_elements') && !str_contains($walk, 'scpp_escape_read_slot'),
	'Ordinary traversal must use only the published count and read operations');
$walk = Cpp_Record_Encoding::vector_walk($vector, 'rows');
verify_access(str_contains($walk, 'stable_record_elements') && str_contains($walk, 'scpp_escape_read_slot'),
	'Published vector lost stable record access');

foreach ([type_vector_int64::instance(), type_hash_int64_string::instance(), type_mixed::instance(), type_dynamic::instance()] as $type) {
	verify_access($type instanceof indexed_mutation_type && $type instanceof indexed_collection_type,
		$type->name . ' lost indexed mutation or empty construction');
}

verify_access(!is_a(sequence_filter_source::class, entry_result_builder::class, true)
	&& !is_a(keyed_filter_source::class, keyed_result_builder::class, true)
	&& !is_a(keyed_filter_source::class, entry_result_builder::class, true),
	'Filtering input must not grant result construction');
$sequence = type_vector_int64::instance();
$mapping = type_hash_int64_string::instance();
verify_access($sequence instanceof sequence_filter_source && $sequence instanceof entry_result_builder
	&& $mapping instanceof keyed_filter_source && $mapping instanceof keyed_result_builder,
	'Published vector and hash must retain both filtering and result construction');

echo "Independent access checks passed\n";
