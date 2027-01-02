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
	/** PROPERTIES */
	public private(set) type_definition $element;
	public private(set) ?type_definition $key;
	private int $operations /** uint32 */;

	/** CONSTRUCTOR */
	public function __construct(type_definition $element, ?type_definition $key, int $operations /** uint32 */)
	{
		$this->element = $element;
		$this->key = $key;
		$this->operations = $operations;
	}

	/** METHODS */
	public function supports(collection_operation $operation): bool
	{
		return ($this->operations & $operation->value) !== 0;
	}

	/** STATIC METHODS */
	/**
	 * A supplemental operation may repeat a role method only with the same bound signature.
	 * Validate at publication, before either source or installed providers grant private access.
	 * @param array<string,mixed> $profile
	 */
	public static function validate(array $profile): void
	{
		foreach ($profile['bindings'] as $family => $name) {
			$roles = type_registry::STANDARD_COLLECTIONS[$family]['roles'] ?? null;
			$contract = $profile['requirements'][$family] ?? null;
			if (!$roles || !is_array($contract['operations'] ?? null) || !is_bool($contract['element_access'] ?? null)
				|| !is_bool($contract['writable_iteration'] ?? null)) {
				throw new \RuntimeException("Invalid collection publication: $name");
			}
			foreach ($roles as $role => $slots) {
				foreach (type_registry::COLLECTION_ROLES[$role][1] as $method => $signature) {
					if (!array_key_exists($method, $contract['operations'])) continue;
					$bound = array_map(static fn($slot) => is_int($slot) ? $slots[$slot] : $slot, $signature);
					if ($contract['operations'][$method] !== $bound) {
						throw new \RuntimeException("Conflicting collection operation: $name::$method");
					}
				}
			}
		}
	}
}
