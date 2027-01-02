<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/collection_contract.php';

/**
 * Static promises. Slot numbers refer to the adoption's arguments, never the record's binder order.
 * Stage 3. Resolve the same collection roles for ordinary and symbolic access.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::OPERATIONS, Responsibility::CAPABILITIES)]
#[MigrationPending('M12')]
final class Collection_Roles
{
	/** Result type followed by positional parameter types in each checked traversal method. */
	private const array SPARSE_TRAVERSAL = [
		'iteration_capacity'=>['int'], 'next_live'=>['int', 'int'], 'key_at'=>['K', 'int'], 'value_at'=>['V', 'int'],
	];

	private const array ROLES = type_registry::COLLECTION_ROLES;

	public static function observation(string $role, string $method): bool
	{
		return isset(self::ROLES[$role][1][$method]) && self::ROLES[$role][1][$method][0] !== 'void';
	}

	/**
	 * Stage 3. Resolve the same collection roles for ordinary and symbolic access.
	 * @param list<ast_type_reference> $interfaces
	 */
	#[Migrated('M12')]
	#[Action('collection_role')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_COLLECTION)]
	public static function bind(ast_generic_record_declaration $family, array $interfaces, source_file $source, int $offset): void
	{
		$roles = [];
		$value = $key = null;
		foreach ($interfaces as $interface) {
			$name = $interface->name;
			$args = [];
			for ($child = $interface->first_child; $child; $child = $child->next_sibling) $args[] = $child->spelling();
			if (!isset(self::ROLES[$name]) || isset($roles[$name]) || count($args) !== self::ROLES[$name][0]
				|| !isset($family->generic_parameters[$args[0]]) || (isset($args[1]) && $args[1] !== 'int' && !isset($family->generic_parameters[$args[1]]))) {
				throw new diagnostic($source, $offset, "Invalid generic collection capability: $name");
			}
			$value ??= $args[0];
			$index = $name === 'List' ? 'int' : ($args[1] ?? null);
			$key ??= $index;
			if ($args[0] !== $value || ($index !== null && $index !== $key)
				|| ($name === 'List' && isset($roles['Map'])) || ($name === 'Map' && isset($roles['List']))) {
				throw new diagnostic($source, $offset, 'Conflicting collection capabilities');
			}
			foreach (self::ROLES[$name][1] as $method => $signature) {
				self::require_method($family, $name, $method, $args, $signature);
			}
			$roles[$name] = $args;
		}
		$family->adopt($roles);
	}

	/** @param list<string> $args @param list<int|string> $signature */
	private static function require_method(ast_generic_record_declaration $family, string $name, string $method, array $args, array $signature): void
	{
		$target = $family->method($method);
		$actual = [$target?->return_type_reference?->spelling()];
		foreach ($target?->parameters ?? [] as $parameter) {
			$actual[] = $parameter->mode === passing_mode::reference || $parameter->default_value ? null : $parameter->type_reference->spelling();
		}
		// Primitive aliases resolve to one type. A binder still has to name the adoption's exact argument.
		$canonical = static fn(?string $type): type_definition|string|null => $type === null || isset($family->generic_parameters[$type])
			? $type : (type_registry::resolve($type) ?? $type);
		$expected = array_map(static fn($type) => $canonical(is_int($type) ? $args[$type] : $type), $signature);
		if (!$target || $target->is_private || $target->is_protected || $target->is_static || $target->is_async
			|| $target->returns_reference || $target->generic_parameters || array_map($canonical, $actual) !== $expected) {
			throw new diagnostic($family->source(), $family->byte_start(), "Invalid or missing $name method: $method");
		}
	}

	/** Bind role arguments to the declaration's actual binder names, independently of storage access.
	 * @param list<string> $binders @param array<string,list<string>> $roles
	 */
	public static function missing_standard_role(string $family, array $binders, array $roles): ?string
	{
		foreach (type_registry::STANDARD_COLLECTIONS[$family]['roles'] as $role => $slots) {
			$expected = array_map(static fn($slot) => is_int($slot) ? $binders[$slot] : $slot, $slots);
			if (($roles[$role] ?? null) !== $expected) return $role;
		}
		return null;
	}

	/** Validate the selected source before granting direct access to private storage. */
	public static function bind_source(ast_generic_record_declaration $family): void
	{
		$types = $family->root()->type_availability;
		$name = $types->source_collection;
		$args = array_keys($family->generic_parameters);
		$contract = type_registry::STANDARD_COLLECTIONS[$name] ?? null;
		$projection = $types->collection_projections[$name] ?? null;
		$map = isset($contract['roles']['Map']);
		if (!$contract || $family->name() !== ($types->standard_collections[$name] ?? null)
			|| count($args) !== count($contract['constraints']) || !is_string($projection['values'] ?? null)
			|| $map !== isset($projection['keys']) || ($map && (!is_string($projection['keys']) || $projection['keys'] === $projection['values']))
			|| (!$map && count($family->fields) !== 1) || self::missing_standard_role($name, $args, $family->roles) !== null) {
			throw new diagnostic($family->source(), $family->byte_start(), "Invalid source collection contract: $name");
		}
		$fields = $map ? [$projection['values'], $projection['keys']] : [$projection['values']];
		foreach ($contract['constraints'] as $i => $constraint) {
			$type = $args[$i];
			$member = $family->fields[$fields[$i]] ?? null;
			if (Generic_Capabilities::closure($family->generic_parameters[$type]) !== Generic_Capabilities::closure(Generic_Capabilities::FLAGS[$constraint])
				|| !$member?->is_private || $member->type_reference->spelling() !== "buffer<$type>") {
				throw new diagnostic($family->source(), $family->byte_start(), "Invalid source collection contract: $name");
			}
		}
		foreach ($family->methods as $method) {
			if ($method->is_static || $method->is_private || $method->is_protected || $method->returns_reference || $method->is_async) {
				throw new diagnostic($method->source(), $method->byte_start(), 'Expected public synchronous value method');
			}
			foreach ($method->parameters as $parameter) {
				if ($parameter->mode !== passing_mode::value) throw new diagnostic($method->source(), $method->byte_start(), 'Expected value parameter');
			}
		}
		foreach ($types->collection_methods[$name] as $method => $signature) self::require_method($family, $name, $method, $args, $signature);
		$family->bind_collection($name, $types->collection_access[$name]);
	}

	/** Recheck the same promise when a forwarded receiver acquires a transitive write. */
	public static function verify_observation(ast_function_declaration $method, bool $mutates): void
	{
		if (!$mutates || !$method->generic_method_origin) return;
		$family = $method->parent->generic_origin;
		if (self::source_observation($family, $method->short_name)
			|| self::sparse_traversal_observation($family, $method->short_name)) {
			throw new diagnostic($method->source(), $method->byte_start(), 'Expected a read-only collection operation');
		}
	}

	/** Validate promised effects again once the abstract body has been prepared. */
	public static function source_observation(ast_generic_record_declaration $family, string $name): bool
	{
		if (!$family->standard_family || $family->installed) return false;
		foreach ($family->roles as $role => $_) if (self::observation($role, $name)) return true;
		return in_array($name, $family->root()->type_availability->collection_projections[$family->standard_family]['observe'] ?? [], true);
	}

	/** Match the declaration in the exact source unit authorized by the host. */
	public static function is_sparse_cursor_provider(ast_generic_record_declaration $family): bool
	{
		return $family->name() === 'SparseProbe' && $family->root()->type_availability->sparse_cursor;
	}

	/** Only the common layout supports traversal. Source construction admits additional checked products.
	 * @param list<type_definition> $arguments
	 */
	public static function require_sparse_arguments(ast_generic_record_declaration $family, array $arguments): void
	{
		if (array_any($arguments, static fn(type_definition $type): bool => $type instanceof generic_parameter_type)
			|| Collection_Transport::matches('sparse_cursor', 'common', ...$arguments)) return;
		if (!$family->installed && Collection_Transport::matches('sparse_cursor', 'source', ...$arguments)) return;
		throw new diagnostic($family->source(), $family->byte_start(), $family->installed
			? 'Sparse cursor provider requires integer key and value'
			: 'Sparse source provider does not publish this key and value layout');
	}

	/** The verified source provider promises observations for its synthetic traversal operations. */
	public static function sparse_traversal_observation(ast_generic_record_declaration $family, string $name): bool
	{
		return isset(self::SPARSE_TRAVERSAL[$name]) && self::is_sparse_cursor_provider($family);
	}

	/** Sparse traversal is a checked provider protocol, independent of dense collection roles. */
	public static function sparse_cursor(record_type_definition $type): bool
	{
		$family = $type->application?->origin;
		$integer = type_int64::instance();
		if ($family === null || !self::is_sparse_cursor_provider($family)
			|| !Collection_Transport::matches('sparse_cursor', 'common', ...$type->application->arguments)) return false;
		$fields = $type->declaration->fields;
		$slots = $fields['slots'] ?? null;
		$plan = $fields['plan'] ?? null;
		if (count($fields) !== 2 || !$slots?->is_private || !$plan?->is_private
			|| !($storage = $slots->type_def()) instanceof sparse_buffer_type_definition
			|| !Physical_Storage::compact_header($plan->type_def(), $integer)
			|| !($entry = $storage->element_type) instanceof record_type_definition) return false;
		[$value, $key] = $type->application->arguments;
		if (array_keys($entry->declaration->fields) !== ['key', 'value'] || $storage->components() !== [$key, $value]) return false;
		foreach (self::SPARSE_TRAVERSAL as $name => $signature) {
			$method = $family->method($name);
			if (!$method || $method->is_private || $method->is_protected || $method->is_static || $method->is_async || $method->returns_reference) return false;
			foreach ($method->parameters as $parameter) {
				if ($parameter->mode !== passing_mode::value) return false;
			}
			self::require_method($family, 'sparse cursor', $name, [], $signature);
		}
		return true;
	}

	/** Bind public operations independently of storage grants. Intrinsics keep their own key and result rules. */
	public static function contract(type_definition $type): ?collection_contract
	{
		if ($type instanceof native_index_storage_type) {
			if (!$type->supports_standard_projection()) return null;
			$key = $type->collection_key();
			$operations = Generic_Capabilities::observations($type);
			if ($type instanceof nested_index_storage_type && $type->write_type() === $type->collection_element())
				$operations |= Generic_Capabilities::ELEMENT_ACCESS;
			$operations |= $key === null ? Generic_Capabilities::POSITIONAL : Generic_Capabilities::MAP;
			return new collection_contract(collection_dispatch::intrinsic, $type->collection_element(), $key ?? type_registry::integer(), $operations);
		}
		return self::methods($type);
	}

	/** A nested write needs the exact live element and replacement. For a method provider both the
	 * declaring owner and the consuming publication must authorize access to the same private fields. */
	public static function inline_write(type_definition $type, type_definition $element, type_availability $availability): bool
	{
		$contract = self::contract($type);
		if (!$contract?->allows_element_access() || !$contract->supports(collection_operation::replace)
			|| $contract->element !== $element) return false;
		if ($contract->dispatch === collection_dispatch::intrinsic) return true;
		$origin = $type->application->origin;
		$family = $origin->standard_family;
		if ($family === null || ($availability->standard_collections[$family] ?? null) !== $origin->name()
			|| !(($availability->collection_access[$family] ?? 0) & Generic_Capabilities::ELEMENT_ACCESS)) return false;
		$owner = $origin->root()->type_availability->collection_projections[$family] ?? null;
		$selected = $availability->collection_projections[$family] ?? null;
		return isset($owner['values']) && ($selected['values'] ?? null) === $owner['values']
			&& ($selected['keys'] ?? null) === ($owner['keys'] ?? null);
	}

	/** Only an adopted provider binds calls. Native and weak operations have separate entry points. */
	public static function methods(type_definition $type): ?collection_contract
	{
		// Weak caches expose live locks instead of the backing map's indexed values.
		$roles = self::of($type);
		if (!$roles || $type->application?->weak_cache) return null;
		$arguments = $type->declaration->generic_arguments;
		$key = null;
		foreach ($roles as $role => $slots) {
			$key ??= $role === 'List' ? 'int' : ($slots[1] ?? null);
		}
		$element = $arguments[$roles[array_key_first($roles)][0]];
		$index = $key === 'int' ? type_registry::integer() : ($arguments[$key] ?? null);
		return new collection_contract(collection_dispatch::method, $element, $index, self::mask($type));
	}

	/** Private provider operations require both a bound standard declaration and the requested roles. */
	public static function standard(type_definition $type, int $required /** uint32 */): bool
	{
		return $type instanceof record_type_definition && $type->application?->origin->standard_family !== null
			&& (self::mask($type) & $required) === $required;
	}

	/** Only explicit adoptions dispatch through authored methods. */
	public static function mask(type_definition $type): int /** uint32 */
	{
		return $type instanceof record_type_definition ? ($type->declaration->generic_origin?->role_mask ?? 0) : 0;
	}

	/** @return array<string,list<string>> */
	public static function of(type_definition $type): array
	{
		return $type instanceof record_type_definition ? ($type->declaration->generic_origin?->roles ?? []) : [];
	}
}
