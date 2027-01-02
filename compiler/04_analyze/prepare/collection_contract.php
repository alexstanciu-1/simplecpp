<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Public operations promised by collection adoptions. Address and writable traversal grants stay with the provider. */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::OPERATIONS, Responsibility::CAPABILITIES)]
#[MigrationPending('M12')]
enum collection_operation: int /** uint32 */
{
	case count = Generic_Capabilities::COUNTABLE;
	case iterate = Generic_Capabilities::ITERABLE;
	case iterate_keys = Generic_Capabilities::KEY_ITERABLE;
	case positional = Generic_Capabilities::POSITIONAL;
	case keyed = Generic_Capabilities::MAP;
	case append = Generic_Capabilities::APPEND;
	case replace = Generic_Capabilities::REPLACE;
	case insert = Generic_Capabilities::INSERT;
}

/**
 * Associated types and public operations of one applied record, including open applications.
 * For Store<K,V> implementing Map<V,K>, element binds V and key binds K. A role without an index leaves key absent.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::OPERATIONS, Responsibility::CAPABILITIES)]
#[MigrationPending('M12')]
final class collection_contract
{
	public private(set) type_definition $element;
	public private(set) ?type_definition $key;
	private int $operations /** uint32 */;

	public function __construct(type_definition $element, ?type_definition $key, int $operations /** uint32 */)
	{
		$this->element = $element;
		$this->key = $key;
		$this->operations = $operations;
	}

	public function supports(collection_operation $operation): bool
	{
		return ($this->operations & $operation->value) !== 0;
	}
}
