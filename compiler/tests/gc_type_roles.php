<?php

declare(strict_types=1);

namespace scpp\compiler;

require_once __DIR__ . '/../boot.php';

/** Test publication can expose a positional contract without a source declaration, a layout or a write operation. */
final class projected_pack extends type_definition implements published_collection_application, default_construction_provider
{
	/** PROPERTIES */
	/** Non-owning argument view borrowed from the fixture's published collection. */
	private standard_collection_arguments $arguments;

	/** CONSTRUCTOR */
	public function __construct(standard_collection_arguments $arguments)
	{
		parent::__construct('ProjectedPack');
		$this->arguments = $arguments;
	}

	/** METHODS */
	public function standard_arguments(): standard_collection_arguments
	{
		return $this->arguments;
	}

	public function source_arguments(): ?standard_collection_arguments
	{
		return null;
	}

	public function default_construction(): default_construction
	{
		return default_construction::deferred;
	}

	public function cpp_type(): string
	{
		throw new \LogicException('Projection queried physical storage');
	}
}

function check_role(bool $condition, string $reason): void
{
	if (!$condition) throw new \RuntimeException($reason);
}

$word = type_int64::instance();
$words = Type_Resolution::collection('vector', $word, null);
$strings = Type_Resolution::collection('vector', type_string::instance(), null);
$floats = Type_Resolution::collection('vector', type_float64::instance(), null);
$projection = new projected_pack($words);
check_role(Type_Resolution::published_collection($projection) === $words, 'Publication lost the canonical provider');
check_role(Type_Resolution::supports_variadic_pack($projection), 'Published variadic pack was rejected');
check_role(Type_Resolution::pack_element($projection) === $word, 'Reading an associated type required a writer');
$map = Type_Resolution::collection('hash', $word, type_string::instance());
$keyed = new projected_pack($map);
check_role(!Type_Resolution::supports_variadic_pack($keyed), 'A keyed publication granted a variadic pack');
check_role(!Type_Resolution::authored_callback_hash($keyed), 'Publication invented a source grant');
check_role(default_construction::of($map) === default_construction::collection, 'Map empty construction changed');
check_role(default_construction::of($projection) === default_construction::deferred, 'Publication granted default construction');
check_role(default_construction::of($words) === default_construction::collection, 'Dense empty construction changed');
check_role(default_construction::of($word->buffer_type()) === default_construction::collection, 'Buffer default changed');
check_role(default_construction::of(type_nullable_int64::instance()) === default_construction::absent, 'Optional default changed');
check_role(!type_void::instance()->supports_async_parameter(), 'A void task granted argument storage');

check_role($words->membership_error(type_uint64::instance()) !== null, 'Scalar kind alone granted numeric equality');
check_role($words->membership(type_bool::instance()) === vector_membership::word, 'Boolean comparison lost word equality');
check_role($words->membership(type_float64::instance()) === vector_membership::mixed_numeric, 'Floating needle lost exact comparison');
check_role($floats->membership($word) === vector_membership::mixed_numeric, 'Floating element lost exact comparison');
check_role($floats->membership(type_float64::instance()) === vector_membership::floating, 'Floating equality changed');
check_role($strings->membership(type_string::instance()) === vector_membership::text, 'Text equality changed');
check_role($strings->membership($word) === vector_membership::incompatible, 'Mixed text and word gained equality');
echo "Type role checks passed\n";
