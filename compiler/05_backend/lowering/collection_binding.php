<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * A visit reads through an authored call or selects a checked slot in a published buffer.
 * Stage 3: bind the provider independently of the lifetime of the delivered item.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::PROVIDERS, Responsibility::STORAGE)]
#[MigrationPending('M12')]
final class collection_binding
{
	/** PROPERTIES */
	public private(set) ast_instance_field|ast_collection_call $provider;

	/** CONSTRUCTOR */
	private function __construct(ast_instance_field|ast_collection_call $provider)
	{
		$this->provider = $provider;
	}

	/** STATIC METHODS */
	/** An owned visit needs an independent value. Null denotes a prepared live borrow.
	 * Shared signatures reserve the copy before concrete output storage is selected. */
	public static function snapshot_read(ast_foreach_statement $loop): ?ast_collection_call
	{
		if ($loop->mode !== iteration_delivery::owned) return null;
		return ($loop->keys_only ? $loop->key_call : $loop->item_call)
			?? throw new \LogicException('Unbound collection iteration read');
	}

	/** A reusable owned output copies from a checked slot and retains its own lifetime. */
	public static function iteration(ast_foreach_statement $loop, bool $record_output): self
	{
		$read = self::snapshot_read($loop);
		if ($record_output && !$read) throw new \LogicException('Borrowed iteration cannot own an output');
		return new self($read && !$record_output ? $read : self::values($loop->source_value));
	}

	/** Fixed bytes use their intrinsic read and have no collection provider. */
	public static function scan(prepared_collection_scan $scan): ?self
	{
		if (!$scan->read) return null;
		return new self($scan->delivery === scan_delivery::read ? $scan->read : self::values($scan->source));
	}

	/** Resolve only the field granted by the current generation's validated projection. */
	public static function values(ast_expression $source): ast_instance_field
	{
		$type = $source->member_type();
		$profile = $type->collection_projection($source->root()->type_availability);
		$name = $profile['values'] ?? throw new \LogicException('Missing collection values projection');
		return $type->declaration->fields[$name] ?? throw new \LogicException('Missing projected collection field');
	}
}
