<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Select the erased table from the prepared key type and stored versus live-only access.
 * Stage 3: keep lookup state and key identity stable across table representations.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::STORAGE, Responsibility::PROVIDERS)]
#[MigrationPending('M12')]
enum lowered_weak_hash: string
{
	case string_observers = 'hash_weak_string';
	case integer_observers = 'hash_weak_integer';
	case owner_observers = 'hash_weak_owner';
	case owner_cache = 'hash_live_weak_owner';
	case string_cache = 'hash_live_weak_string';
	case integer_cache = 'hash_live_weak_integer';

	/** Both source policies use weak value storage. The cache's prepared type publishes live traversal. */
	public static function from_type(type_definition $type): ?self
	{
		if (!$type instanceof hash_type_definition || !$type->value_type instanceof weak_record_type_definition) return null;
		$live = $type instanceof weak_hash_type;
		return match (true) {
			$type->key_type === type_string::instance() => $live ? self::string_cache : self::string_observers,
			$type->key_type instanceof shared_record_type_definition => $live ? self::owner_cache : self::owner_observers,
			Lowered_Declarations::word_hash_key($type->key_type) => $live ? self::integer_cache : self::integer_observers,
			default => null,
		};
	}

	/** Concrete storage types requiring the observer table definition. */
	public static function uses_storage(string $kind): bool
	{
		return in_array($kind, ['weak_identity_flags', 'weak_identity_owners', lowered_hash_storage::string_observer_tables->value, lowered_hash_storage::word_observer_tables->value], true) || self::tryFrom($kind) !== null;
	}

	public function drop(): builtin_drop
	{
		return builtin_drop::from($this->value);
	}

	public function key_slot(): string
	{
		return match ($this) {
			self::owner_cache, self::owner_observers => 'shared',
			self::string_cache, self::string_observers => 'string',
			default => 'i64',
		};
	}

	public function iteration_slot(): builtin_drop
	{
		return in_array($this, [self::string_cache, self::integer_cache, self::owner_cache], true) ? builtin_drop::shared : builtin_drop::weak;
	}
}
