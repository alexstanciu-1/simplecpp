<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Select the erased table from the prepared key type and stored versus live-only access. */
enum lowered_weak_hash: string
{
	case string_observers = 'hash_weak_string';
	case integer_observers = 'hash_weak_integer';
	case string_cache = 'hash_live_weak_string';
	case integer_cache = 'hash_live_weak_integer';

	/** Both source policies use weak value storage. The cache's prepared type publishes live traversal. */
	public static function from_type(type_definition $type): ?self
	{
		if (!$type instanceof hash_type_definition || !$type->value_type instanceof weak_record_type_definition) return null;
		$live = $type instanceof weak_hash_type;
		return match ($type->key_type) {
			type_string::instance() => $live ? self::string_cache : self::string_observers,
			type_int64::instance() => $live ? self::integer_cache : self::integer_observers,
			default => null,
		};
	}

	public function drop(): builtin_drop
	{
		return builtin_drop::from($this->value);
	}

	public function key_slot(): string
	{
		return $this === self::string_observers || $this === self::string_cache ? 'string' : 'i64';
	}

	public function iteration_slot(): builtin_drop
	{
		return $this === self::string_cache || $this === self::integer_cache ? builtin_drop::shared : builtin_drop::weak;
	}
}
