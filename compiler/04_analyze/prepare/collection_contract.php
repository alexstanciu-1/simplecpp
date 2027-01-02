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

/** A provider either owns intrinsic key checking or binds adopted methods through ordinary calls. */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::OPERATIONS)]
#[MigrationPending('M12')]
enum collection_dispatch
{
	case intrinsic;
	case method;
}

/** The index consumer requests a value, a guarded lookup or a place. A requested place still needs its own grant. */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::OPERATIONS, Responsibility::EVALUATION)]
#[MigrationPending('M12')]
enum collection_index_intent
{
	case read;
	case presence;
	case coalesce;
	case readonly_reference;
	case writable;

	/** A coalescing destination must preserve its selected slot through the update. */
	public static function of(ast_index_expression $syntax, expression_use $use): self
	{
		$parent = $syntax->parent;
		if ($parent instanceof ast_isset_expression && !$parent->success_query) return self::presence;
		if ($use->selects_slot()) return $use === expression_use::readonly_reference ? self::readonly_reference : self::writable;
		if ($parent instanceof ast_binary_expression && $parent->operator === binary_operator::coalesce && $parent->left === $syntax)
			return self::coalesce;
		return self::read;
	}
}

/**
 * Associated types and public operations of an intrinsic provider or a closed or symbolic application.
 * For Store<K,V> implementing Map<V,K>, element binds V and key binds K. A role without an index leaves key absent.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::OPERATIONS, Responsibility::CAPABILITIES)]
#[MigrationPending('M12')]
final class collection_contract
{
	/** PROPERTIES */
	public private(set) collection_dispatch $dispatch;
	public private(set) type_definition $element;
	public private(set) ?type_definition $key;
	private int $operations /** uint32 */;
	private int $grants /** uint32 */;

	/** CONSTRUCTOR */
	public function __construct(collection_dispatch $dispatch, type_definition $element, ?type_definition $key,
		int $operations /** uint32 */)
	{
		$this->dispatch = $dispatch;
		$this->element = $element;
		$this->key = $key;
		$this->grants = $operations & (Generic_Capabilities::ELEMENT_ACCESS | Generic_Capabilities::WRITABLE_ITERATION);
		$this->operations = $operations & ~$this->grants;
	}

	/** METHODS */
	public function supports(collection_operation $operation): bool
	{
		return ($this->operations & $operation->value) !== 0;
	}

	/** Insertion and replacement alone provide no indexed read method. */
	public function reads_by_method(): bool
	{
		return $this->dispatch === collection_dispatch::method
			&& ($this->supports(collection_operation::positional) || $this->supports(collection_operation::keyed));
	}

	/** A public write method cannot expose an address inside the receiver. */
	public function allows_element_access(): bool
	{
		return ($this->grants & Generic_Capabilities::ELEMENT_ACCESS) !== 0;
	}

	/** Writable iteration lends a scoped binding independently of general indexed address access. */
	public function allows_writable_iteration(): bool
	{
		return ($this->grants & Generic_Capabilities::WRITABLE_ITERATION) !== 0;
	}

	/** Plain assignment may insert even when the provider offers no read or replacement method. */
	public function store_method(): ?string
	{
		if ($this->dispatch !== collection_dispatch::method) return null;
		if ($this->supports(collection_operation::insert)) return 'put';
		return $this->supports(collection_operation::replace) ? 'replace' : null;
	}

	/** A named list can write an eager read back by key. Conditional and nested updates need scoped access. */
	public function mutation_method(bool $conditional, bool $named): ?string
	{
		if (!$this->reads_by_method() || !$this->supports(collection_operation::replace)) return null;
		if (!$this->allows_element_access() && ($conditional || !$named || !$this->supports(collection_operation::positional))) return null;
		return $conditional && $this->supports(collection_operation::insert) ? 'put' : 'replace';
	}

	/** An adopted Map promises has. A published shortcut additionally requires an always-present payload. */
	public function presence_method(?string $published): ?string
	{
		if (!$this->reads_by_method()) return null;
		if ($published !== null && !Resolved_Value::allows_absence($this->element)) return $published;
		return $this->supports(collection_operation::keyed) ? 'has' : null;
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
