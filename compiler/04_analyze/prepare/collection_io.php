<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../../types/collection_abi.php';

/**
 * Select published collection signatures and preserve the source argument contract.
 * Stage 3. Keep provider storage substitution at the bridge to native calls.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::OPERATIONS, Responsibility::TYPES)]
#[MigrationPending('M12')]
final class Collection_IO extends runtime_function
{
	/** PROPERTIES */
	public private(set) collection_abi $abi;
	public private(set) ?owned_callable_type $callback = null;

	/** CONSTRUCTOR */
	/** Preserve the generated source contract while replacing native collection storage and dispatch.
	 * @param list<type_definition>|null $rules */
	public function __construct(public private(set) runtime_function $binding, \Closure $resolve, string $symbol,
		?array $rules /** list<type_definition>|null */ = null)
	{
		$params = $rules ?? $binding->parameters;
		if ($binding instanceof regex_callback_function) {
			$this->abi = collection_abi::callback;
			$row = $binding->callback->signature->inputs[0];
			if ($row instanceof native_index_storage_type) $row = $resolve($row);
			$this->callback = callable_signature_index::element(new callback_type_definition(type_registry::string(), [$row]));
			if ($binding->table) $params[0] = $resolve($params[0], $this->callback);
			else $params[1] = $this->callback;
		} else $this->abi = $rules === null ? collection_abi::signature($binding) : collection_abi::ordered_rules;
		foreach ($params as $i => $type) {
			if ($type instanceof native_index_storage_type) {
				$params[$i] = $resolve($type);
			}
		}
		$result = $binding->return_type_def();
		$payload = $result->result_protocol()?->payload_type;
		if ($payload instanceof native_index_storage_type) {
			$result = aggregate_result_type_definition::of($result->family, $resolve($payload));
		}
		elseif ($result instanceof native_index_storage_type) $result = $resolve($result);
		parent::__construct($binding->name(), $params, $result,
			$symbol, '', $binding->adapter_flavor, $binding->required_parameters,
			reference_mask: $binding->reference_mask, const_reference_mask: $binding->const_reference_mask, retains_receiver: false, required_module: $binding->required_module,
			free_receiver: $binding->free_receiver, value_tail_types: $binding->value_tail_types, borrowed_local: $binding->borrowed_local,
			parameter_names: $binding->parameter_names, exact_arguments: $binding->exact_arguments,
			php_argument_labels: $binding->php_argument_labels, php_exact_inputs: $binding->php_exact_inputs);
	}

	/** STATIC METHODS */
	/** The selected subject determines the result storage. The row selection stays independent. */
	public static function renderer(regex_callback_function $binding, \Closure $resolve): self
	{
		$subject = $binding->parameters[$binding->table ? 1 : 2];
		$collection = $subject instanceof native_index_storage_type ? $subject : null;
		$key = $collection?->collection_key();
		// Native callback writers require the exact published text collection, including its key representation.
		$published = $collection !== null && $collection === type_registry::specialize($collection->collection_family(), type_registry::string(), $key);
		$shape = match (true) {
			$subject === type_registry::string() => 'scalar',
			$published && $key === null => 'list',
			$published && $key->signed_word_scalar() => 'word',
			$published && $key->scalar_kind() === value_kind::string => 'text',
			default => throw new \LogicException('Unpublished callback subject'),
		};
		return new self($binding, $resolve, 'scpp_callback_' . $shape);
	}

	/** @param array<string,mixed> $profile @return array<string,array<int,string>> */
	public static function profile(array $profile, bool $legacy = true): array
	{
		$authored = in_array($profile['role_profile'] ?? null, ['collections-v3', 'numeric-v4', 'builders-v5'], true);
		$operations = self::operations($profile['native'], $legacy, $authored);
		// Withdrawing an authored overload cannot restore a retired projection,
		// even through an older native key naming its entire overload group.
		if ($authored) {
			foreach (Authored_Roles::catalog($profile['role_profile']) as $key => $_) {
				if (!str_starts_with($key, 'overload:')) continue;
				[$source, $arity] = runtime_overloads::published_variant($key);
				if (isset($operations[$source->role_key()][$arity])) throw new \RuntimeException("Conflicting SDK field provider: $key");
			}
		}
		return $operations;
	}

	/**
	 * Publish exact source roles and arities only after the SDK transport has been validated.
	 * @param string[] $native
	 * @return array<string,array<int,string>>
	 */
	#[Migrated('M12')]
	#[Action('collection_operations')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_COLLECTION)]
	public static function operations(array $native /** array<string,string> */, bool $legacy = true, bool $authored_join = false): array /** array<string,array<uint32,string>> */
	{
		$operations = [];
		$transport = new collection_transport_validation($legacy, $authored_join);
		foreach ($native as $key => $symbol)
		{
			[$fn, $selected] = is_string($key) && str_starts_with($key, 'overload:') ? runtime_overloads::published_variant($key)
				: [is_string($key) ? runtime_functions::resolve($key) : null, null];
			if (!is_string($symbol) || !preg_match('/^[a-zA-Z_][a-zA-Z_0-9]*$/D', $symbol)) {
				throw new \RuntimeException('Invalid collection ABI operation');
			}
			$variants = [];
			if ($fn instanceof runtime_overloads) {
				foreach ($fn->by_arity as $group) {
					foreach ($group as $variant) {
						$selector = $variant->parameters[$fn->argument_index];
						if ($selector instanceof native_index_storage_type) {
							$variants[$variant->role_key()] = $variant;
						}
					}
				}
			} elseif ($fn instanceof runtime_function) {
				$variants[] = $fn;
			}
			if (!$variants) throw new \RuntimeException('Invalid collection ABI operation');
			foreach ($variants as $variant) {
				$transport->accept($variant, $symbol);
				$role = $variant->role_key();
				$last = $selected ?? count($variant->parameters);
				for ($arity = $selected ?? $variant->required_parameters; $arity <= $last; ++$arity) {
					if (($operations[$role][$arity] ?? $symbol) !== $symbol) throw new \RuntimeException('Incompatible collection ABI signature');
					$operations[$role][$arity] = $symbol;
				}
			}
		}
		$transport->finish();
		return $operations;
	}

	public static function published(runtime_function $binding, type_availability $availability, ?int $arity = null): bool
	{
		$role = $binding->role_key();
		if ($arity === null) return isset($availability->collection_io[$role]) || isset($availability->authored_aliases[$role]);
		return isset($availability->collection_io[$role][$arity]) || isset($availability->authored_aliases[$role][$arity]);
	}

	/** Select a published overload by the complete application. All applied records share one PHP class. */
	public static function select(record_type_definition $record, runtime_overloads $group, int $arity,
		type_availability $availability): ?runtime_function
	{
		$native = Type_Resolution::published_collection($record);
		if ($native === null) return null;
		$binding = $group->by_arity[$arity][$native::class] ?? null;
		if ($binding === null || $binding->parameters[$group->argument_index] !== $native) return null;
		return self::published($binding, $availability, $arity) ? $binding : null;
	}
}
