<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Stack representation of a concrete runtime value, verified by the generated native bridge. */
class Native_Layout
{
	/** PROPERTIES */
	public readonly string $type;
	public readonly string $drop;
	/** @var array<int,Owner_Layout> */
	public readonly array $members;

	/** CONSTRUCTOR */
	public function __construct(public readonly string $prefix, public readonly int $bytes)
	{
		$this->type = "[$bytes x i8]";
		$this->drop = $prefix . '_drop';
		$this->members = [];
	}

	/** METHODS */
	public function slot(Function_Plan $plan): Plan_Value
	{
		$value = $plan->temporary(Plan_Kind::address, $this);
		$plan->slots[] = $value;
		return $value;
	}

	/** Construct the native default in fresh storage. */
	public function initialize(Function_Plan $plan, Plan_Value $slot): void
	{
		$plan->steps[] = new Plan_Native($this->prefix . '_default', [$slot]);
	}

	/** STATIC METHODS */
	/** Published concrete runtime vectors admitted by the current element operations. */
	public static function vector(type_definition $type): ?string
	{
		if (!$type instanceof vector_type_definition) return null;
		if ($type instanceof application_collection_type) {
			$element = $type->write_type();
			if ($element instanceof shared_record_type_definition && $element->payload->declaration->kind === record_kind::class_type) return 'vector_record';
			return $element instanceof record_type_definition ? 'vector_record' : null;
		}
		return match ($type->write_type()) {
			type_int64::instance() => 'vector_int64', type_bool::instance() => 'vector_bool_t', type_float64::instance() => 'vector_float64',
			type_string::instance() => 'vector_string',
			default => null,
		};
	}

	/** Select the available element and key operations for this concrete collection. */
	public static function collection(type_definition $type): ?string
	{
		if ($type instanceof hash_type_definition) {
			if (self::record_map($type)) return 'hash_record';
			if ($type->key_type === type_string::instance() && $type->write_type() === type_int64::instance()) return 'hash_int64_string';
			if ($type->key_type === type_string::instance() && $type->write_type() === type_bool::instance()) return 'hash_bool_string';
			if ($type->key_type === type_string::instance() && $type->write_type() === type_string::instance()) return 'hash_string_string';
			if ($type->key_type === type_int64::instance() && $type->write_type() === type_string::instance()) return 'hash_string_int64';
			// The private ABI stores scalar booleans as canonical integer words.
			if ($type->key_type === type_int64::instance() && in_array($type->write_type(), [type_int64::instance(), type_bool::instance()], true)) return 'hash_int64_int64';
			return null;
		}
		return self::vector($type);
	}

	public static function record_map(type_definition $type): bool
	{
		if (!$type instanceof hash_type_definition || !in_array($type->key_type, [type_string::instance(), type_int64::instance()], true)) return false;
		$element = $type->write_type();
		return $element instanceof record_type_definition || ($element instanceof shared_record_type_definition && $element->payload->declaration->kind === record_kind::class_type);
	}

	/** Runtime false-sentinel values own their state through a pointer-sized native slot. */
	public static function carrier(type_definition $type): ?string
	{
		if (!$type instanceof carrier_type_definition) return null;
		if ($type->family === 'nullable') return match ($type->payload_type) {
			type_int64::instance() => 'nullable_int64', type_string::instance() => 'nullable_string',
			type_bool::instance() => 'nullable_bool', type_float64::instance() => 'nullable_float64', default => null,
		};
		if ($type->family !== 'result_or_false') return null;
		$payload = $type->payload_type;
		$name = $payload === type_string::instance() ? 'string' : ($payload === type_int64::instance() ? 'int64' : self::vector($payload));
		return in_array($name, ['int64', 'string', 'vector_int64', 'vector_string'], true) ? 'false_' . $name : null;
	}

	public static function managed(type_definition $type): bool
	{
		return $type instanceof boxed_type_definition || $type instanceof type_exception || $type === type_string::instance() || ($type instanceof vector_type_definition && !$type instanceof application_collection_type && self::vector($type) !== null) || self::carrier($type) !== null;
	}
}
